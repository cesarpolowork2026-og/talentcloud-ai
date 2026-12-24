# Seguridad, secretos y permisos en la nube

Este documento explica qué secretos usa TalentCloud AI en producción (Google Cloud `talentcloud-prod-2026` y AWS `us-east-2`), dónde se guardan, quién puede leerlos y cómo se cambian. **No contiene ningún valor.** Los valores reales están solo en Secret Manager, en la configuración de la Lambda y en los secretos del repositorio de GitHub. Este documento reemplaza la versión de la Unidad II, que describía el servidor de OVH.

## Reglas

- La configuración entra por variables de entorno. Cada carpeta tiene un `.env.example` con los secretos **vacíos**, y los `.env` reales no se versionan.
- Los secretos de producción se **generan en la propia nube** con `deploy/nube/arranque-gcp.sh` (`openssl rand`) y pasan directo a Secret Manager por la entrada estándar. Nunca se imprimen ni se escriben en un archivo. La única excepción es la clave SMTP de Resend: la entrega el proveedor y se copia una sola vez desde el `.env` local.
- Un secreto nunca va en una imagen, en el repositorio, en la línea de comandos ni en un registro.
- Cada microservicio tiene **su propia clave** (`X-Api-Key`, comparada en tiempo constante). Con `*_ENTORNO=production` no arranca sin ella y apaga `/docs`.
- Los secretos se guardan solo en `southamerica-west1` (replicación gestionada por el usuario).
- En Laravel las variables se leen solo desde `config/`, y un test lo vigila.

## Los 11 secretos de Secret Manager

| Secreto | Variable en la aplicación | Quién lo usa | Cuentas que lo pueden leer |
| --- | --- | --- | --- |
| `app-key` | `APP_KEY` | Laravel: cifra sesión y cookies | `tc-web`, `tc-workers`, `tc-migraciones` |
| `db-app` | `DB_PASSWORD` | Usuario `talentcloud_app` de Cloud SQL (solo datos) | `tc-web`, `tc-workers`, `tc-migraciones` |
| `db-migraciones` | `DB_PASSWORD` del job | Usuario `talentcloud_migraciones` (dueño del esquema), solo en el Cloud Run Job de migraciones | `tc-migraciones` |
| `mail-password` | `MAIL_PASSWORD` | Envío de correos por Resend | `tc-web`, `tc-workers`, `tc-migraciones` |
| `clave-analisis` | `IA_API_KEY` | Laravel y matching llaman al servicio de análisis, que la exige | `tc-web`, `tc-workers`, `tc-migraciones`, `tc-analisis`, `tc-matching` |
| `clave-matching` | `IA_MATCHING_API_KEY` | Laravel llama al servicio de matching, que la exige | `tc-web`, `tc-workers`, `tc-migraciones`, `tc-matching` |
| `clave-documentos-aws` | `DOCUMENTOS_API_KEY` | Laravel llama a la Lambda de documentos en AWS, que la exige | `tc-web`, `tc-workers`, `tc-migraciones` y `tc-despliegue` (la copia a la Lambda al desplegar) |
| `clave-documentos-gcp` | `DOCUMENTOS_RESPALDO_API_KEY` | Laravel llama a la réplica de documentos en Cloud Run (respaldo) | `tc-web`, `tc-workers`, `tc-migraciones`, `tc-documentos` |
| `demo-password` | `DEMO_PASSWORD` | Contraseña de las cuentas de demostración que crea la siembra | `tc-migraciones` |
| `stripe-clave` | `STRIPE_SECRET` | Laravel crea los pagos en Stripe (clave de modo de prueba: no mueve dinero real) | `tc-web`, `tc-workers`, `tc-migraciones` |
| `stripe-webhook` | `STRIPE_WEBHOOK_SECRET` | Comprobar la firma de los avisos de Stripe en `POST /stripe/webhook` | `tc-web`, `tc-workers`, `tc-migraciones` |

La correspondencia entre variable y secreto está en `deploy/nube/laravel.secretos`. Cloud Run monta los secretos como variables, siempre en su versión más reciente. Las VM de los workers los leen al arrancar con su propia identidad. Los permisos se otorgan **por secreto**, no por proyecto (`deploy/nube/infraestructura.sh`).

Fuera de Secret Manager:

- **AWS Lambda:** la clave `DOCUMENTOS_API_KEY` vive en la configuración de la función. El flujo de despliegue la copia desde `clave-documentos-aws` (`deploy/nube/lambda.sh`).
- **GitHub:** guarda un solo secreto, `AWS_ROL_GITHUB`, que es el ARN del rol que asume el despliegue y no es una credencial. Lo demás son variables (`NUBE_ACTIVA`, proveedor de Workload Identity, cuentas de servicio).
- **Stripe:** no tiene claves en la nube, porque la pasarela está apagada en producción. Las pruebas de pago se hacen en local con claves `sk_test_`.

## Acceso sin claves guardadas

- **GitHub → Google Cloud:** usa Workload Identity Federation. GitHub firma un token OIDC por ejecución y Google lo cambia por un acceso de minutos, solo para el repositorio `cesarpolowork2026-og/talentcloud-ai`:
  - el entorno `infraestructura` actúa como `tc-infraestructura`;
  - el entorno `produccion` actúa como `tc-despliegue`.
- **GitHub → AWS:** usa OIDC. El flujo asume el rol `talentcloud-github-despliegue`, cuya política solo permite publicar en el repositorio ECR `talentcloud-documentos` y actualizar la Lambda.
- **Cuentas de servicio:** ninguna tiene claves JSON creadas.

## Una cuenta de servicio por componente

| Cuenta | Componente | Permisos además de sus secretos |
| --- | --- | --- |
| `tc-web` | Web en Cloud Run | `cloudsql.client`; `storage.objectUser` **solo** en el bucket de archivos |
| `tc-workers` | VM de colas y programador | Lo mismo que `tc-web`, más `artifactregistry.reader` en el repositorio `talentcloud`, `logging.logWriter` y `monitoring.metricWriter` |
| `tc-migraciones` | Cloud Run Job de migraciones y siembra | `cloudsql.client`; `storage.objectUser` en el bucket |
| `tc-analisis`, `tc-matching`, `tc-documentos` | Microservicios en Cloud Run | Ninguno: solo leen su clave |
| `tc-despliegue` | Flujo `nube · despliegue` | `artifactregistry.writer` en `talentcloud`; `iam.serviceAccountUser` solo sobre las seis cuentas anteriores; lectura de `clave-documentos-aws` |
| `tc-infraestructura` | Flujo de infraestructura y de apagado | Crea y borra los recursos del proyecto |
| `nodos-gke-lab` | Nodos del laboratorio de Kubernetes | `container.defaultNodeServiceAccount` + `artifactregistry.reader`. Se conserva sin uso tras borrar el clúster |

## Red

- **Web:** Cloud Run con ingreso `internal-and-cloud-load-balancing`. Solo se llega desde el balanceador HTTPS global con certificados administrados (`talentcloudia.online`; `www` y `nube`, el dominio de prueba hasta el 22-12-2026, redirigen al principal); la URL `run.app` directa no responde.
- **Análisis, matching y documentos en Cloud Run:** ingreso `internal`, no se alcanzan desde internet. Además exigen su `X-Api-Key`.
- **Cloud SQL (PostgreSQL 17):** sin IP pública (`--no-assign-ip`). Solo se llega por la VPC privada con `--ssl-mode=ENCRYPTED_ONLY`. Tiene protección contra borrado y copias de seguridad automáticas con recuperación a un punto en el tiempo (7 días).
- **VM de workers:** sin IP pública. Salen a internet por Cloud NAT y el SSH entra solo por IAP (regla `talentcloud-iap-ssh`).
- **Lambda de AWS:** URL de función pública por HTTPS (`--auth-type NONE`). La protege la `X-Api-Key`, que la función exige en cada petición salvo `/health`. No guarda los archivos: recibe el CV, devuelve el texto y lo descarta.
- **Cloud Armor:** está apagado porque la prueba gratuita tiene cuota 0 para sus políticas; anotado en el plan de migración.

## Comprobaciones

- **Claves de los microservicios:** `pruebas/seguridad/verificar.sh` comprueba que cada servicio acepta su clave y responde **401** sin clave o con la de otro (12 casos). En la nube, el humo del despliegue verifica que la Lambda responde 401 sin clave. En el laboratorio de GKE se repitió la prueba: 401 sin clave y 200 con clave (evidencia EV-13 de la entrega).
- **Contenedores sin root:** los tres microservicios corren con uid 10001 (comprobado también en GKE, evidencia EV-15).
- **Secretos en el historial de git:** gitleaks (`zricethezav/gitleaks:v8.21.2`) dio **0 hallazgos**. Los únicos avisos eran falsos positivos de Livewire, anotados en `.gitleaksignore`.
- **Privacidad en los registros:** hay una prueba por servicio que comprueba que el registro no contiene el texto del CV ni de la vacante. Solo se registran metadatos (ruta, código, tiempos, tamaños) y el `X-Request-Id`.

## Cómo se cambia un secreto

1. Agregar una versión nueva sin mostrar el valor, por ejemplo:
   ```bash
   openssl rand -hex 24 | tr -d '\r\n' | gcloud secrets versions add clave-matching --data-file=- --project=talentcloud-prod-2026
   ```
   En Git Bash hace falta `tr -d '\r\n'`: un `\r` final dejó una clave inválida en el laboratorio de GKE.
2. Volver a ejecutar `nube · despliegue`. Cloud Run toma la versión más reciente, los workers la leen al reiniciar y la Lambda recibe la copia de `clave-documentos-aws`. Los dos lados de cada clave cambian en el mismo despliegue.
3. Casos especiales:
   - **`app-key`:** poner la anterior en `APP_PREVIOUS_KEYS` para que lo ya cifrado se siga leyendo. Cambiarla cierra las sesiones abiertas.
   - **`db-app` / `db-migraciones`:** primero `gcloud sql users set-password`, luego la versión nueva del secreto y el despliegue.
   - **`mail-password`:** crear la clave nueva en Resend y revocar la anterior.
4. Deshabilitar la versión anterior (`gcloud secrets versions disable`) cuando el humo del despliegue pase.

## Pendientes y riesgos conocidos

- **Contraseña de la demo:** se mostró durante la preparación de la sustentación. Hay que rotarla después del 31-12-2026, o borrar las cuentas de demostración al apagar la nube.
- **Cuentas por defecto con Editor:** Google da el rol Editor a la cuenta por defecto de Compute Engine. TalentCloud no la usa, porque cada componente tiene la suya. Quitarle Editor queda como mejora.
- **Cloud Armor apagado:** el balanceador no tiene reglas de WAF ni límite de peticiones por IP. Los límites de la aplicación (inicio de sesión, registros, recuperación de contraseña) siguen activos.
- **URL pública de la Lambda:** depende solo de la clave. Una mejora sería autenticarla con IAM firmando las peticiones con SigV4.
