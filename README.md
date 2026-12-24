# TalentCloud AI

Plataforma SaaS para gestionar la selección de talento: la empresa publica vacantes con sus requisitos, recibe postulaciones, revisa los currículos frente a esos requisitos, agenda entrevistas, registra evaluaciones y decide. El sistema ayuda y muestra su evidencia; la decisión es siempre del reclutador.

Proyecto de la asignatura *Aplicaciones en la Nube* (versión final, Unidad III): aplicación web en Laravel, tres microservicios en Python con un componente de IA evaluado (matching semántico explicable) y despliegue **multicloud**: Google Cloud (web, base de datos, archivos, IA y colas) y AWS (lectura de los CV en Lambda), con integración y despliegue continuos en GitHub Actions.

- Aplicación en la nube: https://talentcloudia.online
- Edición de un solo servidor en un VPS, sin IA ni pagos (rama `edicion-vps`): https://web.talentcloudia.online
- API REST de vacantes abiertas: https://talentcloudia.online/api/v1/vacantes (documentación interactiva en https://talentcloudia.online/api/docs)

## Qué incluye

**Usuarios:** administrador SaaS, empresa, reclutador y postulante.

**Módulos:** empresas y planes, vacantes con requisitos, candidatos, CV, catálogo de competencias, postulaciones en un tablero por etapas, entrevistas, evaluaciones, notas internas, portal y bolsa pública de empleos, avisos por correo y campana, exportación a Excel y paneles (dashboard) según el perfil.

**Matching con IA y su respaldo:** el servicio de matching califica cada requisito como «Coincide», «Revisar» o «No encontrado» con el fragmento del CV como evidencia: la coincidencia exacta manda y la similitud semántica (modelo multilingüe de 384 dimensiones) solo cubre lo que el CV no nombra. Su evaluación está en [`talentcloud-matching/evaluacion/RESULTADOS.md`](talentcloud-matching/evaluacion/RESULTADOS.md) (89,0 % de exactitud frente a 80,7 % del análisis básico, sin falsos «Coincide»). Si la IA no responde, la aplicación usa el análisis básico de la unidad I:

**Análisis básico (sin IA):** el sistema extrae el texto de cada CV (PDF o Word) y busca en él cada competencia pedida por la vacante, o sus sinónimos del catálogo. Para cada requisito indica si aparece, con el fragmento del CV como evidencia, y avisa de los obligatorios que faltan. Es una ayuda para revisar: que una competencia no aparezca no significa que la persona no la tenga, y el sistema nunca mueve ni descarta a nadie.

| Pedido del enunciado | Dónde está |
| --- | --- |
| Cuatro roles | `talentcloud/app/Enums/Rol.php` y `talentcloud/app/Policies/` |
| Módulos de la aplicación | `talentcloud/app/Livewire/` |
| Extracción del texto del CV | `talentcloud/app/Services/Cvs/Extraccion/` |
| Análisis de requisitos con evidencia textual | `talentcloud/app/Services/Postulaciones/AnalisisBasicoDeRequisitos.php` |
| Aislamiento entre empresas (multi-tenant) | `talentcloud/app/Tenancy/` |
| API REST inicial | `talentcloud/routes/api.php` y `talentcloud/docs/API.md` |

## Arquitectura

```
Navegador ──HTTPS──► Caddy ──► Laravel 12 + Livewire ──► PostgreSQL 17 + pgvector
                                  │
                                  ├── cola de trabajos (lectura de CV, análisis, matching, correos, avisos)
                                  │     ├──► MS1 documentos  (PDF/DOCX → texto)
                                  │     ├──► MS2 análisis    (CV → competencias y embeddings)
                                  │     └──► MS3 matching ──► MS2 análisis
                                  └── planificador (tareas diarias, avisos de vencimiento de planes)
```

En la nube, la web corre en Cloud Run detrás de un balanceador HTTPS; los workers, en un grupo de VM; análisis y matching, en Cloud Run interno; la base, en Cloud SQL (PostgreSQL 17 + pgvector, IP privada); los archivos, en Cloud Storage; y el microservicio de documentos, en **AWS Lambda**, con una réplica en Cloud Run como respaldo. Detalle: [`deploy/nube/README.md`](deploy/nube/README.md).

Los microservicios no tienen base de datos ni se publican a internet: Laravel les envía lo que necesitan, con su clave (`X-Api-Key`) y un `X-Request-Id` que aparece en los registros de todos. Si alguno no responde, la aplicación sigue con su respaldo (lector de CV local o análisis básico).

Capas: pantalla (Livewire) → servicio (reglas de negocio) → repositorio → modelo. Cada empresa solo ve sus datos: la aplicación filtra por empresa en cada consulta y la base de datos impide relacionar filas de empresas distintas.

## Organización del equipo

El trabajo se organizó con una adaptación de Scrum; el reparto de tareas y el backlog por sprint están en [`TAREAS.md`](TAREAS.md).

## Carpetas

| Carpeta | Contenido |
| --- | --- |
| `talentcloud/` | Aplicación Laravel 12 (PHP 8.2, Livewire 3, Tailwind 3) |
| `talentcloud-documentos/` | Microservicio de documentos (Python 3.11, FastAPI): recibe el CV en PDF o DOCX y devuelve su texto |
| `talentcloud-ai/` | Microservicio de análisis (Python 3.11, FastAPI): lee el CV y genera embeddings con el modelo de IA |
| `talentcloud-matching/` | Microservicio de matching (Python 3.11, FastAPI): califica cada requisito con evidencia y motivo |
| `docs/api/` | Especificaciones OpenAPI de las cuatro API y colección de Postman |
| `docs/seguridad/` | Secretos, permisos y comprobaciones de seguridad |
| `pruebas/` | Comprobaciones sobre la pila completa en Docker |
| `deploy/` | Despliegue en un servidor con Docker Compose y copias de seguridad |
| `.github/workflows/` | Pruebas automáticas y construcción de imágenes |

Cada carpeta tiene su propio `README.md` con más detalle.

## Cómo ejecutarlo

Hay dos caminos: **todo con Docker** (para probarlo) o **desarrollo** (para cambiar el código).

### A. Todo con Docker

Solo hace falta Docker (con Compose v2) y unos 8 GB libres en disco; no se necesita PHP, Composer, Node ni Python.

```bash
git clone https://github.com/cesarpolowork2026-og/talentcloud-ai.git && cd talentcloud-ai
docker compose -f deploy/docker-compose.local.yml up --build -d
docker compose -f deploy/docker-compose.local.yml exec --user www-data app php artisan migrate --seed
# Abrir http://localhost:8080 (aplicación) y http://localhost:8025 (correos, Mailpit)
```

La primera construcción tarda varios minutos (la imagen de análisis incluye el modelo de IA). `docker compose -f deploy/docker-compose.local.yml ps` debe mostrar los servicios `healthy`. Las claves de ese archivo son valores de desarrollo conocidos: por eso solo se publica en `127.0.0.1`. Si el 8080 o el 8025 ya están ocupados, se cambian al arrancar: `PUERTO_WEB=8090 PUERTO_CORREO=8026 docker compose -f deploy/docker-compose.local.yml up -d`. Para apagarlo, `down` (y `down -v` para borrar también la base y los CV).

| Servicio | Carpeta | Puerto en la red de Docker | Función |
| --- | --- | --- | --- |
| `web` | `talentcloud/` (Caddy) | 80 → `localhost:8080` | Archivos estáticos y paso a PHP-FPM |
| `app`, `queue`, `scheduler` | `talentcloud/` | 9000 | Laravel, la cola (`ia`, `default`) y las tareas programadas |
| `documentos` | `talentcloud-documentos/` | 8080 | MS1: PDF o DOCX → texto |
| `analisis` | `talentcloud-ai/` | 8080 | MS2: análisis del CV y embeddings (modelo de IA) |
| `matching` | `talentcloud-matching/` | 8080 | MS3: calificación de cada requisito; llama a `analisis` |
| `db` | — | 5432 | PostgreSQL 17 + pgvector |
| `mailpit` | — | 8025 → `localhost:8025` | Bandeja de los correos enviados |

### B. Desarrollo

Requisitos: PHP 8.2 (con `pdo_pgsql`, `intl`, `zip`, `gd` y OPcache), Composer 2, Node 22 y Docker.

```bash
cd talentcloud
docker compose up -d              # PostgreSQL 17 (puerto 5433) y Mailpit
cp .env.example .env              # completar DB_PASSWORD
composer install && npm install
php artisan key:generate
php artisan migrate:fresh --seed  # estructura y datos de demostración
composer dev                      # http://localhost:8000 y los tres microservicios (8001 a 8003)
```

Los microservicios necesitan [uv](https://docs.astral.sh/uv/) y Python 3.11; cada uno explica su configuración en su
`README.md`. Para arrancarlos a mano, cada uno en su carpeta:

```bash
cd talentcloud-documentos && uv sync && uv run uvicorn talentcloud_documentos.main:app --app-dir src --port 8003
cd talentcloud-ai && uv sync --extra ml && uv run uvicorn talentcloud_ai.main:app --app-dir src --port 8001
cd talentcloud-matching && uv sync && uv run uvicorn talentcloud_matching.main:app --app-dir src --port 8002
```

En `talentcloud/.env`, `IA_HABILITADA=true`, `MATCHING_ENGINE=http` y `DOCUMENTOS_HABILITADO=true` los activan. Con ellos apagados la aplicación funciona igual, con el lector de CV local y el análisis básico.

Los correos que envía la aplicación se ven en http://localhost:8025 (Mailpit).

## Cuentas de demostración

Todas usan la contraseña `password` en local. Los datos son sintéticos: personas, empresas, teléfonos, correos y CV son ficticios.

| Cuenta | Rol |
| --- | --- |
| `admin@talentcloud.ai` | Administrador SaaS |
| `admin@nimbus.com` | Empresa (Nimbus Corp) |
| `marta@nimbus.com` | Reclutador (Nimbus Corp) |
| `marco@correo.com` | Postulante |

La lista completa está en [`talentcloud/README.md`](talentcloud/README.md#datos-de-demostración). En la nube, la contraseña de la demostración es otra: se genera en Secret Manager y no está en el repositorio.

## Base de datos

- 35 tablas (22 del negocio) y 72 migraciones: `talentcloud/database/migrations/`.
- Volcados de PostgreSQL en `talentcloud/database/esquema/`:
  - `talentcloud_esquema.sql`: solo la estructura.
  - `talentcloud_completa.sql`: estructura y datos de demostración.
- Cómo restaurarlos: [`talentcloud/database/esquema/LEEME.md`](talentcloud/database/esquema/LEEME.md).

## API REST

Rutas públicas de solo lectura bajo `/api/v1`: `GET /salud`, `GET /vacantes` (con búsqueda, filtro por modalidad y paginación) y `GET /vacantes/{id}`. Límite de 60 peticiones por minuto por dirección IP.

```bash
curl "https://talentcloudia.online/api/v1/vacantes?modalidad=remoto&por_pagina=2"
```

La documentación interactiva de las cuatro API (la pública y los tres microservicios) está en `/api/docs`, con Swagger UI. El contrato escrito, con ejemplos y el manejo de errores, está en [`talentcloud/docs/API.md`](talentcloud/docs/API.md). Las especificaciones OpenAPI y la colección de Postman, con pruebas para newman, están en [`docs/api/`](docs/api/).

## Despliegue

**Producción (Unidad III):** Google Cloud (`southamerica-west1`) y AWS (`us-east-2`), desplegados con GitHub Actions y `gcloud`/`aws`, sin claves guardadas (Workload Identity Federation y OIDC). Guía, guiones y flujos: [`deploy/nube/README.md`](deploy/nube/README.md) y `.github/workflows/nube-*.yml`. Un *push* a `main` que toca el producto ejecuta pruebas, publica las imágenes, migra la base, despliega los servicios y termina con una prueba de humo. El monitoreo (registros, métricas, panel y cinco alertas) se crea con `deploy/nube/monitoreo.sh`.

**Laboratorio de Kubernetes:** GKE Autopilot con los manifiestos de `deploy/k8s/` ([`deploy/KUBERNETES.md`](deploy/KUBERNETES.md)). **Etapa anterior (unidades I y II):** pila Docker Compose para un servidor ([`deploy/README.md`](deploy/README.md)). Secretos y permisos: [`docs/seguridad/secretos.md`](docs/seguridad/secretos.md) (se verifican con `bash pruebas/seguridad/verificar.sh`).

## Pruebas y calidad

```bash
cd talentcloud && composer check      # Pint + Larastan (nivel 6) + Pest
```

La aplicación tiene 795 pruebas automáticas (Pest) contra PostgreSQL, con 3 112 aserciones; las de Stripe en modo de prueba se activan a pedido. Además hay scripts de Playwright para recorridos en navegador real en `talentcloud/tests/e2e/`. Cada microservicio tiene su suite de pytest: documentos (40), análisis (121) y matching (82), con 97–99 % de cobertura. La prueba de carga (k6) está en `pruebas/carga/`. La colección de Postman de `docs/api/` prueba las cuatro API con newman.

## Pagos

Starter y Pro se contratan en línea con Stripe en **modo de prueba**, también en la nube: el pago recorre todo el flujo (Checkout, aviso firmado y cambio de plan), pero no se cobra dinero real y la pantalla lo avisa. Enterprise se solicita y lo aplica el administrador SaaS desde «Empresas», igual que cualquier plan cuando la pasarela está apagada (`PAGOS_PASARELA` vacío, por defecto en local). Más detalle en [`talentcloud/README.md`](talentcloud/README.md#pagos-con-stripe-modo-de-prueba).

## Estado final

- **Unidad I:** aplicación web completa en Laravel con análisis básico de requisitos.
- **Unidad II:** IA como servicios independientes (documentos, análisis y matching), API documentada y contenedores.
- **Unidad III:** migración a Google Cloud + AWS, seguridad, observabilidad, prueba de carga y evaluación experimental del matching.
