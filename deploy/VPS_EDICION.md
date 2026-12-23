# TalentCloud AI · edición VPS

Versión de TalentCloud AI para un solo servidor virtual (OVH, Ubuntu 24.04, 4 GB de RAM y 2 GB de swap), publicada en **https://web.talentcloudia.online**. Corre el mismo código que la versión de Google Cloud y AWS (https://talentcloudia.online), pero con una arquitectura distinta, dimensionada para lo que ofrece un VPS y sostenible con un costo fijo mensual.

## Qué cambia respecto de la nube

| Aspecto | Nube (Google Cloud + AWS) | Edición VPS |
| --- | --- | --- |
| Cómputo | Cloud Run con autoescalado (1–3 instancias) y una VM de workers | 5 contenedores en un servidor, una instancia de cada uno |
| Lectura de CV | Microservicio en AWS Lambda con respaldo en Cloud Run | Lector local de PDF y DOCX dentro de la aplicación |
| Matching | Microservicios de análisis y matching con embeddings (MiniLM, 384 dimensiones) | Análisis básico: coincidencia exacta de competencias del catálogo, con el fragmento del CV como evidencia |
| Base de datos | Cloud SQL administrado, IP privada, copias automáticas y PITR | PostgreSQL 17 en un contenedor, con copia diaria propia de 7 días |
| Archivos | Bucket privado de Cloud Storage | Volumen de Docker en el disco del servidor |
| HTTPS | Balanceador global con certificados gestionados | Caddy con Let's Encrypt |
| Secretos | Secret Manager | Archivo `.env` del servidor (fuera del repositorio, permisos 600) |
| Observabilidad | Cloud Monitoring, Cloud Logging, CloudWatch y 5 alertas | `docker compose logs`, `docker stats` y la copia de OVH |
| Despliegue | GitHub Actions sin claves (WIF y OIDC) | `git pull` y `docker compose up -d --build` en el servidor |
| Costo | Por uso (≈ S/ 20 al día con todo encendido) | Fijo: el plan mensual del VPS |

El análisis básico es el motor de la Unidad I. En la evaluación de la sección 14 del informe acertó el 80,7 % de los requisitos, frente al 89,0 % del matching con IA, y tampoco produjo falsos “Coincide” (solo dos casos “Revisar” marcados como “Coincide”). Lo que pierde es la similitud semántica: un requisito que el CV describe con otras palabras queda como “No encontrado” y el reclutador lo revisa. La decisión sigue siendo del reclutador, igual que en la nube.

## Servicios y memoria

| Contenedor | Para qué | Límite de memoria |
| --- | --- | --- |
| `db` | PostgreSQL 17 (imagen con pgvector, que las migraciones crean) | 512 MB |
| `app` | Laravel con PHP-FPM | 448 MB |
| `queue` | Un worker para lectura de CV, análisis básico y avisos | 256 MB |
| `scheduler` | Tareas programadas (limpiezas, avisos de vencimiento) | 128 MB |
| `web` | Caddy: HTTPS y archivos estáticos | 64 MB |
| **Total** | | **≈ 1,4 GB** de 3,8 GB útiles |

La edición en la nube necesitaba 8 contenedores y unos 4,2 GB de topes en este mismo servidor; el modelo de análisis por sí solo ocupaba 1,9 GB.

## Instalación y actualización

Desde `~/talentcloud/deploy` en el servidor:

```bash
git pull
docker compose -f docker-compose.vps.yml up -d --build
docker compose -f docker-compose.vps.yml exec -T --user www-data app php artisan migrate --force
docker compose -f docker-compose.vps.yml exec -T --user www-data app php artisan optimize
```

Valores del `.env` propios de esta edición (el resto, como en `.env.example`):

- `SITE_ADDRESS=web.talentcloudia.online` y `APP_URL=https://web.talentcloudia.online`
- `AVISOS_DEMORA_MINUTOS=2`
- `PAGOS_PASARELA=` vacío: los planes se solicitan y el administrador los asigna
- `DEMO_PASSWORD`: contraseña de las cuentas de demostración, solo en el servidor

El compose fija `IA_HABILITADA=false`, `MATCHING_ENGINE=fake`, `DOCUMENTOS_HABILITADO=false` y `ARCHIVOS_DRIVER=local`, aunque el `.env` diga otra cosa.

Datos de demostración (una sola vez, en una base vacía):

```bash
docker compose -f docker-compose.vps.yml exec -T --user www-data app php artisan db:seed --class=DemoSeeder --force
```

## Copias de seguridad

```bash
ARCHIVO_COMPOSE=docker-compose.vps.yml ./respaldo.sh
```

Guarda la base y los CV en `~/respaldos` durante 7 días. Programada cada noche con cron:

```
30 2 * * * cd /home/ubuntu/talentcloud/deploy && ARCHIVO_COMPOSE=docker-compose.vps.yml ./respaldo.sh >> /home/ubuntu/respaldo.log 2>&1
```

## Volver a la versión anterior

La edición VPS usa su propio proyecto de Compose (`talentcloud-vps`) y sus propios volúmenes, así que la versión anterior (`talentcloud-prod`, commit `e33f5b7`) conserva su base y sus archivos intactos en `talentcloud-prod_pgdata` y `talentcloud-prod_storage`. El `docker-compose.prod.yml` actual ya no sirve para ella (pide las claves de los microservicios), así que se vuelve con el código de entonces:

```bash
docker compose -f docker-compose.vps.yml down
git checkout e33f5b7
cp .env.antes-vps .env
docker compose -f docker-compose.prod.yml up -d
```

Para apagar la versión anterior sin su archivo de Compose: `docker compose -p talentcloud-prod down` (sin `-v`, que borraría sus volúmenes).
