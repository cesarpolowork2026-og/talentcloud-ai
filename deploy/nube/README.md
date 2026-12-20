# Despliegue en la nube: Google Cloud + AWS con GitHub Actions

Manual técnico de despliegue de TalentCloud AI en dos nubes. Toda la infraestructura se crea con comandos `gcloud` y
`aws` idempotentes (este directorio), ejecutados por flujos de GitHub Actions sin claves guardadas en GitHub.

## Qué corre en cada nube

```
                         ┌──────────────────────────── Google Cloud (southamerica-west1, Santiago) ───────────────────────────┐
 Usuario ─► DNS ─► IP global ─► Balanceador HTTPS + Cloud Armor ─► Cloud Run «web» (Caddy + PHP-FPM, Laravel)
                                                                    │   │                     │
                                       red privada (VPC talentcloud) │   │ IAM + X-Api-Key     │ GCS (CV y fotos)
                                                                    ▼   ▼                     ▼
                                      Cloud SQL PostgreSQL 17     Cloud Run «analisis» ◄── Cloud Run «matching»     bucket privado
                                      (solo IP privada, PITR)     (IA, MiniLM)              Cloud Run «documentos» (respaldo)
                                                                    ▲
                                      Workers (MIG, Container-Optimized OS): colas ia/default y programador
                                      Cloud NAT (salida a Resend y AWS) · Secret Manager · Artifact Registry · Logging/Monitoring
                         └───────────────────────────────────────────────────────────────────────────────────────────────────┘
                                                                    │ HTTPS + X-Api-Key (traza distribuida)
                         ┌──────────── AWS (us-east-2) ─────────────▼────────┐
                         │ Lambda «talentcloud-documentos» (Function URL)    │  PDF/DOCX → texto (principal)
                         │ ECR (imagen) · CloudWatch Logs                    │
                         └───────────────────────────────────────────────────┘
```

| Nube | Componente | Papel |
| --- | --- | --- |
| Google Cloud | Cloud Run `web` | Aplicación Laravel (pantallas, reglas de negocio, multiempresa) |
| Google Cloud | Cloud Run `analisis`, `matching` | IA: lee el CV y califica cada requisito (entrada interna) |
| Google Cloud | Cloud Run `documentos` | Respaldo del lector de CV si AWS falla |
| Google Cloud | Cloud SQL, Cloud Storage | Datos y archivos (CV en el bucket; en la base, solo metadatos) |
| Google Cloud | MIG de workers | Colas (IA, avisos) y tareas programadas |
| AWS | Lambda `talentcloud-documentos` | Lector de CV **principal** (multicloud real: un flujo de negocio cruza las dos nubes) |

Si la Lambda no responde, Laravel prueba el servicio de documentos de Cloud Run y, al final, su lector local; el
registro de cada lectura dice qué plataforma la resolvió (`plataforma: aws | gcp`).

## Archivos

| Archivo | Qué hace |
| --- | --- |
| `config.sh` | Nombres, región, tamaños y límites (sin secretos) |
| `laravel.env`, `laravel.secretos` | Variables de Laravel en la nube y qué secreto llena cada una |
| `plantillas/*.yaml` | Servicios de Cloud Run, el Job de migraciones y el cloud-init de los workers (YAML declarativo) |
| `renderizar.py` | Completa las plantillas con los valores del despliegue (IP de la base, URL de los servicios…) |
| `arranque-gcp.sh`, `arranque-aws.sh` | **Una vez, en local:** cuentas de GitHub sin claves (WIF/OIDC) y secretos |
| `infraestructura.sh` | Red, NAT, Cloud SQL, bucket, registro, cuentas de servicio y permisos mínimos |
| `balanceador.sh` | Balanceador HTTPS, certificados gestionados, Cloud Armor, redirección http→https |
| `monitoreo.sh` + `monitoreo/` | Métricas de registros, alertas por correo, chequeo de /login y el panel |
| `desplegar.sh` | Microservicios, migraciones, web, workers y verificación de una versión |
| `lambda.sh` | Crea o actualiza la Lambda y su Function URL |
| `reposo.sh` | Pausa (sin borrar nada) y reanuda lo que cobra por hora |
| `apagado.sh`, `apagado-aws.sh` | Respaldo final y borrado de lo que cobra por hora |

Todos aceptan `SECO=1`: muestran los comandos que cambiarían algo sin ejecutarlos.

## Flujos de GitHub Actions

| Flujo | Cuándo | Cuenta (sin claves) | Aprobación |
| --- | --- | --- | --- |
| `nube · infraestructura` | A mano: `cimientos`, `balanceador`, `monitoreo` | `tc-infraestructura` | Sí (entorno `infraestructura`) |
| `nube · despliegue` | Cada push a `main` que toque el producto, o a mano | `tc-despliegue` + rol de AWS | No (entorno `produccion`) |
| `nube · reposo` | A mano: `pausar` o `reanudar` | `tc-infraestructura` | Sí |
| `nube · apagado` | A mano, escribiendo `APAGAR` | `tc-infraestructura` | Sí |

`nube · despliegue`: pruebas (las mismas del CI) → imágenes con la etiqueta del commit (Artifact Registry y ECR) →
microservicios y Lambda → migraciones (Job con el usuario dueño del esquema) → web y workers → verificación. Cada
ejecución deja en su resumen las imágenes publicadas (digest) y el resultado de cada comprobación: es la evidencia
del despliegue.

## Primera vez

1. **Arranque (local, una vez):** `SECO=1 bash deploy/nube/arranque-gcp.sh`, revisar, y sin `SECO`. Igual con
   `arranque-aws.sh` (sesión de administrador de AWS). Crea las cuentas de GitHub, la federación y los secretos.
2. **GitHub:** crear los entornos `infraestructura` (con revisores obligatorios) y `produccion`; guardar el ARN del
   rol de AWS como secreto `AWS_ROL_GITHUB` (contiene el número de cuenta) y crear la variable `NUBE_ACTIVA=false`.
3. **nube · infraestructura → cimientos** (primero en seco). Cloud SQL tarda 10–15 minutos.
4. **nube · despliegue** (a mano la primera vez). Después, `NUBE_ACTIVA=true`: desde ahí cada push a `main` despliega.
5. **nube · infraestructura → balanceador.** Registrar en DonDominio `A nube → <IP del balanceador>`. El
   certificado se activa solo cuando el DNS apunta a la IP (15–60 minutos).
6. **nube · infraestructura → monitoreo** (alertas a talentcloudia@gmail.com y el panel).
7. **nube · despliegue → solo verificar.**

## Operación

- **Actualizar:** push a `main` (con `NUBE_ACTIVA=true`; al apagar, se vuelve a `false`). Cloud Run crea una revisión nueva y pasa el tráfico solo si arranca bien; los
  workers se reemplazan de a una VM (primero la nueva).
- **Volver atrás:** `gcloud run services update-traffic web --to-revisions=<revisión anterior>=100` (inmediato) o
  volver a ejecutar el despliegue de un commit anterior. Si la versión nueva trajo una migración que la anterior no
  tolera, primero se restaura la base (abajo).
- **Respaldo:** Cloud SQL hace un respaldo diario (7 días) y guarda registros de transacciones para recuperar a
  cualquier minuto de los últimos 7 días (RPO ≤ 5 min). Los CV se pueden recuperar 7 días después de borrados.
- **Restaurar:** `gcloud sql instances clone talentcloud-pg talentcloud-pg-restaurada --point-in-time=<fecha ISO>`,
  comprobar y cambiar `DB_HOST`.
- **Sembrar la demo:** `gcloud run jobs execute migraciones --region=southamerica-west1 --wait --args=php,artisan,db:seed,--force`.
  Las cuentas son las del README de `talentcloud/`, pero con la contraseña del secreto `demo-password` (el repositorio y
  la URL son públicos): `gcloud secrets versions access latest --secret=demo-password --project=talentcloud-prod-2026`.
- **Reposo:** `nube · reposo` → `pausar` deja los workers en 0 VM, `web` y `analisis` sin instancias mínimas, Cloud SQL
  detenido (conserva datos y respaldos) y las alertas desactivadas; el gasto baja de ≈ PEN 0,70/h a ≈ PEN 0,15/h
  (quedan el balanceador, Cloud Armor y los discos). Mientras dure, la aplicación no responde y `NUBE_ACTIVA` sigue en
  `false`. `reanudar` enciende la base primero, luego Cloud Run y los workers, comprueba `/login` y reactiva las
  alertas (unos 5 min; la primera petición al análisis carga el modelo).
- **Registros:** Cloud Logging (`severity>=ERROR`), Error Reporting y el panel «TalentCloud AI · producción».
  La Lambda escribe en CloudWatch Logs (`/aws/lambda/talentcloud-documentos`).

## Seguridad

- Sin claves en GitHub: Workload Identity Federation (Google) y OIDC (AWS) entregan credenciales temporales solo a
  este repositorio y a su entorno. El repositorio es público: los registros nunca muestran secretos.
- Una cuenta de servicio por pieza con permisos mínimos; la base solo tiene IP privada y exige TLS; la aplicación usa
  un usuario que solo lee y escribe datos (no puede cambiar el esquema).
- Microservicios con entrada interna + IAM `run.invoker` + `X-Api-Key`; la web solo acepta el balanceador.
- HTTPS con certificados gestionados, redirección de http y HSTS. Cloud Armor (límites por IP en el inicio de sesión,
  los registros y Livewire) está listo pero apagado (`CLOUD_ARMOR=0`): la prueba gratuita de facturación tiene cuota 0
  de políticas de seguridad. Mientras tanto limitan los intentos la propia aplicación (5 por correo+IP y 20 por IP en el
  inicio de sesión, 5 solicitudes de contraseña cada 10 min, límites de registro).
- AWS confía solo en el *subject* inmutable del repositorio (`dueño@id/repositorio@id`) y su entorno `produccion`.

## Costos (aproximados, hasta el 31-12)

Cloud SQL ≈ PEN 90; `web` y `analisis` siempre encendidos ≈ PEN 90–120; balanceador y Cloud Armor ≈ PEN 40–60;
VM de workers ≈ PEN 15; NAT, registro, bucket y secretos ≈ PEN 10. Total ≈ PEN 240–320. Lambda, ECR y GitHub Actions
entran en sus capas gratuitas. Presupuestos con alertas: GCP PEN 400 (50/75/90 %), AWS USD 20 + monitor de anomalías.
