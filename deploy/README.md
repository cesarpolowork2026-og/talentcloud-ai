# Despliegue en un VPS

TalentCloud AI en **un solo servidor** con Docker Compose: aplicación, cola, planificador, base de datos, servidor web con HTTPS y, desde la unidad II, los tres microservicios (documentos, análisis y matching). Pensado para un servidor de 4 GB de RAM con 2 GB de swap (ver «Recursos medidos»).

```
Internet ──► Caddy (HTTPS, puertos 80/443) ──► app (PHP-FPM) ──► db (PostgreSQL 17 + pgvector)
                                                  ├─► queue (cola de trabajos) ──► documentos, analisis, matching
                                                  └─► scheduler (tareas diarias)            matching ──► analisis
```

Solo Caddy se publica a internet. La base de datos, la cola, el planificador y los microservicios viven en la red interna de Docker; cada microservicio exige su clave (`X-Api-Key`) y no arranca sin ella. Para probar todo en un equipo propio, sin servidor ni `.env`, está `docker-compose.local.yml` (ver el README de la raíz).

La base de datos usa la imagen `pgvector/pgvector:pg17` (PostgreSQL 17 con la extensión pgvector), donde se guardan los embeddings de CV y requisitos.

| Archivo | Para qué sirve |
| --- | --- |
| `docker-compose.prod.yml` | Los ocho servicios del servidor, con límites de memoria |
| `docker-compose.local.yml` | Todo el sistema en un equipo propio, con Mailpit y claves de desarrollo (solo en `127.0.0.1`) |
| `.env.example` | Plantilla de configuración (se copia a `.env`, que no se sube a GitHub) |
| `respaldo.sh` | Copia de la base y de los CV |
| `../talentcloud/Dockerfile` | Imágenes `app` y `web` |
| `../talentcloud-documentos/Dockerfile`, `../talentcloud-ai/Dockerfile`, `../talentcloud-matching/Dockerfile` | Imágenes `documentos`, `analisis` (con el modelo dentro) y `matching` |
| `../.github/workflows/despliegue.yml` | Opcional: construye las imágenes en GitHub y, si se pide, actualiza el servidor |
| `PLAN_MIGRACION_GCP.md` | Plan de migración a una máquina virtual de Google Compute Engine |

## 1. Preparar el servidor (una sola vez)

Ubuntu 24.04 LTS o Debian 13, con 4 GB de RAM.

```bash
ssh root@<IP>

# Usuario sin privilegios y acceso solo con clave SSH
adduser talentcloud && usermod -aG sudo talentcloud
mkdir -p /home/talentcloud/.ssh && cp ~/.ssh/authorized_keys /home/talentcloud/.ssh/
chown -R talentcloud:talentcloud /home/talentcloud/.ssh
sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/; s/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
systemctl restart ssh

# Firewall: solo SSH y web
ufw allow 22/tcp && ufw allow 80/tcp && ufw allow 443/tcp && ufw --force enable

# 2 GB de swap, para absorber picos de memoria
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab

# Docker
curl -fsSL https://get.docker.com | sh
usermod -aG docker talentcloud
```

Antes de cerrar la sesión de `root`, comprobar desde otra terminal que `ssh talentcloud@<IP>` funciona.

## 2. Configurar

```bash
ssh talentcloud@<IP>
git clone https://github.com/cesarpolowork2026-og/talentcloud-ai.git talentcloud
cd talentcloud/deploy
cp .env.example .env
chmod 600 .env        # solo el usuario talentcloud puede leer las claves
```

En `.env`, completar como mínimo:

| Variable | Valor |
| --- | --- |
| `SITE_ADDRESS` y `APP_URL` | Con un dominio propio, ese dominio (en la demostración, `talentcloudia.online`; se pueden listar varias direcciones separadas por comas). Sin dominio, con la IP `203.0.113.10`, usar `203-0-113-10.sslip.io` y `https://203-0-113-10.sslip.io`. |
| `APP_KEY` | `php -r 'echo "base64:".base64_encode(random_bytes(32));'` (o con Docker: `docker run --rm php:8.2-cli php -r '...'`) |
| `DB_PASSWORD` | `openssl rand -base64 24` |
| `IA_API_KEY`, `IA_MATCHING_API_KEY`, `DOCUMENTOS_API_KEY` | Tres claves distintas, cada una con `openssl rand -hex 32`. Compose se niega a arrancar si falta alguna. |
| `MAIL_*` | Un SMTP real (por ejemplo Gmail con una contraseña de aplicación). `MAIL_FROM_ADDRESS` **no puede quedar vacío**: sin remitente, cada aviso por correo falla en la cola. |

Qué es cada secreto, quién lo usa y cómo se cambia: [`docs/seguridad/secretos.md`](../docs/seguridad/secretos.md).

## 3. Obtener las imágenes

Hay dos formas; la primera es la que se usa en el servidor de demostración.

**A. Construir en el propio servidor** (la imagen del servidor web incluye la compilación de la interfaz; tarda unos minutos la primera vez y menos con la caché):

```bash
cd ~/talentcloud/deploy
COMPOSE_PARALLEL_LIMIT=1 DOCKER_BUILDKIT=1 docker compose -f docker-compose.prod.yml build
```

La imagen `analisis` descarga PyTorch y el modelo (unos 3 GB): en un servidor pequeño conviene traerla ya construida (forma B).

**B. Construirlas en GitHub** (útil si el servidor es más pequeño):

1. En GitHub: **Actions → despliegue → Run workflow** (deja "desplegar" sin marcar la primera vez).
2. En el servidor, iniciar sesión en el registro con un token personal que tenga el permiso `read:packages`:
   ```bash
   echo <TOKEN> | docker login ghcr.io -u <usuario-de-github> --password-stdin
   docker compose -f docker-compose.prod.yml pull
   ```

El mismo flujo publica las cinco imágenes también en Artifact Registry de Google Cloud (para Cloud Run y Kubernetes), sin claves guardadas: ver [`ARTIFACT_REGISTRY.md`](ARTIFACT_REGISTRY.md).

El microservicio de documentos puede usarse desde Cloud Run en lugar del contenedor local (cambiando `DOCUMENTOS_URL`): ver [`CLOUD_RUN.md`](CLOUD_RUN.md).

## 4. Arrancar

```bash
cd ~/talentcloud/deploy
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml exec -T app php artisan migrate --force
curl -s https://<SITE_ADDRESS>/up            # debe responder 200
```

### Datos de demostración

Para cargar los datos de demostración (volcado de `../talentcloud/database/esquema/`):

```bash
C="docker compose -f docker-compose.prod.yml"
$C exec -T db psql -U talentcloud -d talentcloud -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
$C exec -T db psql -U talentcloud -d talentcloud -v ON_ERROR_STOP=1 < ../talentcloud/database/esquema/talentcloud_completa.sql
$C exec -T app php artisan optimize:clear
```

> **Seguridad:** en el volcado todas las cuentas de demostración usan la contraseña `password`, y el servidor es público. Antes de exponerlo hay que cambiarlas (por ejemplo, una contraseña distinta por cuenta). Ejemplo para una cuenta:
> ```bash
> $C exec -T app php artisan tinker --execute="App\Models\User::where('email','admin@talentcloud.ai')->first()->forceFill(['password'=>bcrypt('NUEVA-CLAVE-LARGA')])->save();"
> ```
Un volcado lleva las filas de los CV pero no sus archivos, así que hay que recrearlos para que la descarga del CV original funcione en los datos de demostración:

```bash
$C exec -T app php artisan talentcloud:regenerar-cvs-demo      # ~10 s para los 2 261 CV
```

Los genera desde el texto guardado con el mismo generador de la siembra, solo para candidatos `@correo.com`, y nunca pisa un archivo que ya existe. Es seguro repetirlo.

### Prueba de humo

Tras arrancar, comprobar que todo responde y que no hay errores:

```bash
C="docker compose -f docker-compose.prod.yml"
$C ps                                                         # los ocho servicios en "Up" (db, app y los microservicios "healthy")
curl -s -o /dev/null -w "%{http_code}
" https://<SITE_ADDRESS>/up        # 200
curl -s https://<SITE_ADDRESS>/api/v1/salud                  # {"estado":"ok","base_de_datos":true,"version":"v1"}
$C exec -T db psql -U talentcloud -d talentcloud -tAc "select count(*) from failed_jobs"   # 0
```

Después, iniciar sesión con una cuenta de la tabla de la raíz, subir un CV y comprobar que pasa a «procesado» y que la ficha de la postulación muestra qué requisitos aparecen en él.

### Recursos medidos

Medidos el 22 y 23 de octubre de 2026 en el servidor de demostración (4 GB de RAM), con los datos de demostración (2 261 CV):

| Medición | Resultado |
| --- | --- |
| Memoria de los contenedores en reposo | app 56 MB, db 83 MB, queue 46 MB, scheduler 44 MB, web 14 MB (unos 244 MB en total) |
| Tiempo hasta el primer byte de las páginas principales | de 144 a 248 ms (mediana de 3 cargas) |
| Tiempo de carga completa de las páginas principales | de 206 a 401 ms |

Medidos el 22 de noviembre de 2026 con `docker-compose.local.yml` (las mismas imágenes y los tres microservicios), con la demostración sembrada:

| Medición | Resultado |
| --- | --- |
| Tamaño de las imágenes | analisis 2,93 GB (incluye PyTorch y el modelo), app 884 MB, documentos 241 MB, matching 216 MB, web 93 MB |
| Construcción desde cero | unos 12 minutos (la mayor parte, la imagen de análisis) |
| Arranque hasta `healthy` | unos 50 s (el modelo de análisis tarda en cargar) |
| `migrate --seed` con los tres microservicios | 31 s |
| Memoria en reposo | analisis 982 MB, app 106 MB, documentos 58 MB, db 49 MB, queue 49 MB, scheduler 46 MB, matching 46 MB, web 12 MB (unos 1,35 GB en total) |

Los límites de memoria del `docker-compose.prod.yml` suman 4,2 GB, algo más que la RAM del servidor (3,8 GB útiles): son topes, no reservas, y en reposo el total ronda 1,35 GB. Los 2 GB de swap cubren un pico. Hay que volver a medir en el servidor con carga real antes de desplegar.

## 5. Actualizar

Cada cambio nuevo en `main`:

- **Desde GitHub:** *Actions → despliegue → Run workflow*, con "desplegar" marcado. Requiere cuatro secretos en *Settings → Secrets and variables → Actions*: `SERVIDOR_HOST` (IP), `SERVIDOR_USUARIO` (`talentcloud`), `SERVIDOR_CLAVE_SSH` (clave privada de un par creado solo para esto) y `SERVIDOR_HUELLA` (salida de `ssh-keyscan -t ed25519 <IP>`).
- **A mano:** `git pull`, luego los comandos `pull`, `migrate` y `up -d` del paso 4.

Las migraciones corren con el código nuevo antes de reemplazar los contenedores, así que deben ser compatibles con la versión anterior. Una migración ya aplicada no se edita: se crea otra.

## 6. Copias de seguridad

```bash
chmod +x ~/talentcloud/deploy/respaldo.sh
crontab -e     # añadir:  30 2 * * * /home/talentcloud/talentcloud/deploy/respaldo.sh >> /home/talentcloud/respaldo.log 2>&1
```

Guarda la base (`base-AAAA-MM-DD.sql.gz`) y los CV (`cvs-AAAA-MM-DD.tar.gz`) en `~/respaldos`, durante 7 días. Para restaurar la base: `gunzip -c base-….sql.gz | docker compose -f docker-compose.prod.yml exec -T db psql -U talentcloud -d talentcloud`. OVH añade además su copia diaria del servidor entero.

## Diagnóstico

```bash
docker compose -f docker-compose.prod.yml ps                 # estado de cada servicio
docker compose -f docker-compose.prod.yml logs -f app queue  # registros
docker stats --no-stream                                     # memoria por contenedor
free -h                                                      # memoria y swap del servidor
```

- **Un servicio se reinicia solo:** probablemente superó su límite de memoria. `docker inspect <contenedor> --format '{{.State.OOMKilled}}'` lo confirma.
- **HTTPS no se emite:** los puertos 80 y 443 deben estar abiertos y `SITE_ADDRESS` debe apuntar a la IP del servidor.
- **Un microservicio no responde:** la aplicación sigue con su respaldo (lector de CV local o análisis básico) y lo anota como `WARNING` en el registro de `queue`. `talentcloud:recalcular-matching --solo-basicos` rehace después los matching básicos. Con el contenedor de análisis **detenido**, cada matching tarda unos 30 s en pasar al básico: Docker tarda unos 4 s en responder que el nombre `analisis` no existe, y eso se repite en cada reintento.
- **Ver la base con pgAdmin:** la base no está publicada. Entrar con `docker compose -f docker-compose.prod.yml exec db psql -U talentcloud -d talentcloud`, o crear un túnel SSH hacia el contenedor.
