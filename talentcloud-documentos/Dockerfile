# syntax=docker/dockerfile:1.7
# Microservicio de documentos de TalentCloud: PDF o DOCX → texto. Sin modelo ni base de datos; no escribe en disco.
#
#   docker build -t talentcloud/documentos:2.0.0 .
#   docker run -p 8003:8080 -e DOCUMENTOS_API_KEY=… talentcloud/documentos:2.0.0

ARG PYTHON_VERSION=3.11

# — Construcción: entorno virtual con las dependencias bloqueadas —
FROM python:${PYTHON_VERSION}-slim AS construccion

COPY --from=ghcr.io/astral-sh/uv:0.12 /uv /bin/uv
ENV UV_COMPILE_BYTECODE=1 \
    UV_LINK_MODE=copy \
    UV_PYTHON_DOWNLOADS=never

WORKDIR /app

# Primero solo las dependencias: esta capa se reutiliza mientras no cambien pyproject.toml ni uv.lock.
COPY pyproject.toml uv.lock README.md ./
RUN --mount=type=cache,target=/root/.cache/uv \
    uv sync --frozen --no-dev --no-install-project

COPY src ./src
RUN --mount=type=cache,target=/root/.cache/uv \
    uv sync --frozen --no-dev --no-editable

# — Ejecución: solo el entorno, con un usuario sin privilegios —
FROM python:${PYTHON_VERSION}-slim AS ejecucion

RUN useradd --system --uid 10001 --no-create-home talentcloud

WORKDIR /app
COPY --from=construccion /app/.venv /app/.venv

ENV PATH=/app/.venv/bin:$PATH \
    PYTHONUNBUFFERED=1 \
    PYTHONDONTWRITEBYTECODE=1 \
    DOCUMENTOS_ENTORNO=production \
    PORT=8080

USER talentcloud
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD python -c "import os, urllib.request; urllib.request.urlopen(f'http://127.0.0.1:{os.environ[\"PORT\"]}/health', timeout=4)"

# El registro de peticiones lo hace la aplicación (sin cuerpos ni nombres de archivo), así que se omite el de uvicorn.
CMD ["sh", "-c", "exec uvicorn talentcloud_documentos.main:app --host 0.0.0.0 --port ${PORT} --workers 1 --no-access-log"]

# — AWS Lambda (servicio principal de documentos en la nube): la misma imagen con Lambda Web Adapter, que traduce
#   los eventos de Lambda (Function URL) a HTTP hacia uvicorn. Sin cambios en el código.
#   docker build --target lambda --provenance=false -t talentcloud/documentos:lambda .
#   (--provenance=false: Lambda no acepta índices de imagen con atestaciones)
FROM ejecucion AS lambda
COPY --from=public.ecr.aws/awsguru/aws-lambda-adapter:0.9.1 /lambda-adapter /opt/extensions/lambda-adapter
ENV AWS_LWA_PORT=8080 \
    AWS_LWA_READINESS_CHECK_PATH=/health

# — Por defecto (sin --target): la imagen de Cloud Run y de Docker Compose, sin el adaptador de Lambda —
FROM ejecucion AS final
