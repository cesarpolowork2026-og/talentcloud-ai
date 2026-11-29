# Seguridad, secretos y permisos

Qué secretos usa TalentCloud AI, dónde se guardan, quién puede leerlos y cómo se cambian. **Este documento no contiene ningún valor**: los reales están solo en el `.env` del servidor, en Secret Manager o en los secretos de GitHub.

## Reglas

- La configuración entra por variables de entorno. Cada carpeta tiene un `.env.example` con todas sus variables comentadas y los secretos **vacíos**: `talentcloud/`, `deploy/`, `talentcloud-documentos/`, `talentcloud-ai/` y `talentcloud-matching/`. Los `.env` reales no se versionan (`.gitignore`).
- En Laravel las variables se leen solo desde `config/` (un test lo vigila).
- Un secreto nunca va en una imagen, en el repositorio, en la línea de comandos ni en un registro.
- Cada microservicio tiene **su propia clave** (`X-Api-Key`, comparada en tiempo constante). Con `*_ENTORNO=production` no arranca sin ella y apaga `/docs`.
- Las claves se generan al azar: `openssl rand -hex 32` (o `-base64 32`).

## Secretos

| Secreto | Quién lo usa | Dónde se guarda | Quién puede leerlo | Cómo se cambia |
| --- | --- | --- | --- | --- |
| `APP_KEY` | Laravel: cifra la sesión y las cookies | `deploy/.env` del servidor (permiso 600) | El usuario `talentcloud` del servidor (y `root`) | Generar otra (`deploy/README.md`, paso 2) y poner la anterior en `APP_PREVIOUS_KEYS` para que lo ya cifrado se siga leyendo; `up -d app queue scheduler`. Cierra las sesiones abiertas. |
| `DB_PASSWORD` | Laravel y PostgreSQL | `deploy/.env` | Ídem | `ALTER USER talentcloud PASSWORD '…'` dentro del contenedor `db`, luego el `.env` y `up -d app queue scheduler`. (`POSTGRES_PASSWORD` solo se aplica al crear la base.) |
| `IA_API_KEY` | Laravel la envía; **análisis** la exige (`TALENTCLOUD_AI_API_KEY`); **matching** la usa para llamar a análisis (`MATCHING_ANALISIS_API_KEY`) | `deploy/.env` (Compose la reparte a los tres) | Ídem | Nueva clave en el `.env` y `docker compose -f docker-compose.prod.yml up -d`: los dos lados leen la misma variable y cambian a la vez. |
| `IA_MATCHING_API_KEY` | Laravel la envía; **matching** la exige (`MATCHING_API_KEY`) | `deploy/.env` | Ídem | Igual que la anterior. |
| `DOCUMENTOS_API_KEY` (contenedor) | Laravel la envía; el contenedor **documentos** del servidor la exige | `deploy/.env` | Ídem | Igual que la anterior. |
| `documentos-api-key` (Cloud Run) | **documentos** en Cloud Run; Laravel la envía si `DOCUMENTOS_URL` apunta a Cloud Run | Secret Manager (proyecto `moonlit-cistern-510915-s2`) y, copiada, en `deploy/.env` | La cuenta `talentcloud-documentos` (solo ese secreto) y el propietario del proyecto | `gcloud secrets versions add documentos-api-key --data-file=-`, volver a desplegar Cloud Run y actualizar el `.env` (`deploy/CLOUD_RUN.md`). |
| `MAIL_PASSWORD` | Laravel, para enviar los avisos | `deploy/.env` | El usuario `talentcloud` | Crear una clave nueva en el proveedor de correo, revocar la anterior y `up -d app queue scheduler`. |
| `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Laravel, pagos en modo de prueba | `deploy/.env` (vacíos mientras la pasarela está apagada) | El usuario `talentcloud` | En el panel de Stripe; solo claves `sk_test_`. |
| `SERVIDOR_CLAVE_SSH`, `SERVIDOR_HOST`, `SERVIDOR_USUARIO`, `SERVIDOR_HUELLA` | Flujo `despliegue` de GitHub Actions | Secretos del repositorio en GitHub | Nadie los puede volver a leer; los administradores del repositorio pueden reemplazarlos | Crear otro par de claves solo para el despliegue, cambiar `~/.ssh/authorized_keys` del servidor y el secreto. |
| `GITHUB_TOKEN` | Publicar las imágenes en ghcr.io | Lo crea GitHub en cada ejecución y caduca al terminar | — | No se gestiona. |

**Sin secreto guardado:**

- **Artifact Registry:** GitHub Actions entra con **Workload Identity Federation**. GitHub firma un token de identidad para la ejecución y Google lo cambia por un acceso de minutos a la cuenta `publicador-imagenes`, solo para este repositorio (`deploy/ARTIFACT_REGISTRY.md`). No hay ningún archivo de claves que pueda filtrarse; las cuentas de servicio tienen **0 claves** creadas.
- **Desarrollo:** las claves de `deploy/docker-compose.local.yml` (`local-…-no-secreta`) son conocidas a propósito, y por eso esa pila solo publica en `127.0.0.1`.

## Permisos mínimos en Google Cloud

Revisado el 29-11-2026 con `gcloud projects get-iam-policy` y las políticas de cada recurso:

| Cuenta | Para qué | Permisos | Sobre qué |
| --- | --- | --- | --- |
| `talentcloud-documentos` | Identidad de Cloud Run | `secretmanager.secretAccessor` | Solo el secreto `documentos-api-key`; ningún rol en el proyecto |
| `publicador-imagenes` | Publicar imágenes desde GitHub | `artifactregistry.writer` | Solo el repositorio `talentcloud` |
| Grupo `github` de Workload Identity | Usar la cuenta anterior | `iam.workloadIdentityUser` | Solo ejecuciones del repositorio `cesarpolowork2026-og/talentcloud-ai` |
| `nodos-gke-lab` (laboratorio de Kubernetes) | Nodos de GKE | `container.defaultNodeServiceAccount` + `artifactregistry.reader` | Proyecto / repositorio `talentcloud` (se crea con el laboratorio) |

## Red

- En `deploy/docker-compose.prod.yml` solo `web` (Caddy) publica puertos (80 y 443). La base, la aplicación y los tres microservicios solo se alcanzan desde la red interna de Docker.
- Desde internet, el 29-11-2026: `https://talentcloudia.online` responde 200; los puertos 8001, 8002, 8003, 8080, 5432, 9000 y 8025 del servidor no responden (`curl -m 5`, sin conexión). **Repetir tras desplegar la Unidad II (WP-15)**, que es cuando los microservicios llegan al servidor.
- El servidor solo admite SSH con clave, sin `root` (`deploy/README.md`, paso 1).
- Cloud Run es público a propósito (la aplicación está en OVH, sin identidad de Google): lo protege la clave `X-Api-Key`, con el tráfico en https.

## Comprobaciones

`pruebas/seguridad/verificar.sh`, con la pila local encendida (`docker compose -f deploy/docker-compose.local.yml up -d`):

1. Cada microservicio acepta su clave y responde **401** sin clave o con la clave de cualquiera de los otros dos (12 casos).
2. Ninguno publica puertos en el equipo.
3. Ninguno corre como root (uid 10001, usuario `talentcloud` de cada `Dockerfile`).

Resultado del 29-11-2026: las 18 comprobaciones correctas; con una clave equivocada, el guion lo señala y termina con 1.

**Búsqueda de secretos en el historial de git** (las 202 versiones de todas las ramas):

```bash
docker run --rm -v "$PWD:/repo" zricethezav/gitleaks:v8.21.2 detect --source /repo --redact --report-path /repo/gitleaks.json
```

0 hallazgos. Los únicos 5 avisos eran falsos positivos: en `talentcloud/x.html`, una página guardada por accidente y retirada en `e33f5b7`, aparecían los `wire:key="notificacion-<uuid>"` de Livewire. Están anotados en `.gitleaksignore`. El token CSRF de esa página era de una sesión local caducada.

**Privacidad en los registros:** una prueba por servicio comprueba que el registro no contiene el texto recibido:

- documentos: `test_el_registro_no_contiene_el_nombre_del_archivo_ni_el_texto`.
- análisis: `test_registra_cada_peticion_con_su_identificador_y_sin_el_cuerpo`, que busca un fragmento del CV en todas las líneas.
- matching: `test_el_registro_no_contiene_datos_del_cv_ni_de_la_vacante`.

Se registran solo metadatos (ruta, código, tiempos, tamaños) y el `X-Request-Id`.

## Pendientes y riesgos conocidos

- **Cuentas por defecto con Editor.** Google crea dos cuentas en el proyecto que tienen el rol **Editor** sobre todo él: la de Compute Engine (`…-compute@developer`) y la de App Engine (`…@appspot`). TalentCloud no usa ninguna: Cloud Run, GitHub y GKE tienen sus propias cuentas. Lo recomendable es quitarles Editor; queda pendiente porque cambia permisos del proyecto entero.
- **`app` y `web` arrancan como root**, igual que en las imágenes oficiales de PHP-FPM y Caddy. PHP-FPM atiende las peticiones con `www-data`; Caddy usa root para abrir los puertos 80 y 443. Ninguno de los dos publica nada más que el 80 y el 443 de `web`.
- El laboratorio de GKE usa http sin certificado porque es temporal y se borra el mismo día.
