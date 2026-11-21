# syntax=docker/dockerfile:1.7
# Microservicio de matching de TalentCloud. Sin modelo ni PyTorch: los vectores los genera el de análisis.
#
#   docker build -t talentcloud/matching:2.0.0 .
#   docker run -p 8002:8080 -e MATCHING_API_KEY=… -e MATCHING_ANALISIS_URL=http://analisis:8080 \
#              -e MATCHING_ANALISIS_API_KEY=… talentcloud/matching:2.0.0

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
    MATCHING_ENTORNO=production \
    PORT=8080

USER talentcloud
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD python -c "import os, urllib.request; urllib.request.urlopen(f'http://127.0.0.1:{os.environ[\"PORT\"]}/health', timeout=4)"

# El registro de peticiones lo hace la aplicación (sin cuerpos), así que se omite el de uvicorn.
CMD ["sh", "-c", "exec uvicorn talentcloud_matching.main:app --host 0.0.0.0 --port ${PORT} --workers 1 --no-access-log"]
