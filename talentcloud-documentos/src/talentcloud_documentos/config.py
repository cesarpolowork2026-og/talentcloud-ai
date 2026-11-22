"""Configuración del servicio, leída de variables de entorno con el prefijo DOCUMENTOS_."""

from functools import lru_cache
from typing import Literal

from pydantic import Field, SecretStr
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="DOCUMENTOS_", env_file=".env", extra="ignore")

    entorno: Literal["local", "testing", "production"] = "local"

    # Clave que debe enviar Laravel (cabecera X-Api-Key).
    api_key: SecretStr | None = None

    # Tamaño máximo del archivo: el mismo tope que la subida de CV en Laravel (CV_MAX_KB).
    max_kb: int = Field(default=5120, ge=1, le=51_200)

    log_level: str = "INFO"

    @property
    def es_produccion(self) -> bool:
        return self.entorno == "production"

    @property
    def max_bytes(self) -> int:
        return self.max_kb * 1024


@lru_cache
def obtener_settings() -> Settings:
    return Settings()
