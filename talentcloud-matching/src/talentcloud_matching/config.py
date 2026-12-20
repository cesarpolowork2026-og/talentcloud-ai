"""Configuración del servicio, leída de variables de entorno con el prefijo MATCHING_."""

from functools import lru_cache
from typing import Literal

from pydantic import SecretStr
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="MATCHING_", env_file=".env", extra="ignore")

    entorno: Literal["local", "testing", "production"] = "local"

    # Clave que debe enviar Laravel (cabecera X-Api-Key). Distinta de la del servicio de análisis.
    api_key: SecretStr | None = None

    # Microservicio de análisis (talentcloud-ai): lee el CV y genera los vectores.
    analisis_url: str = "http://127.0.0.1:8001"
    analisis_api_key: SecretStr | None = None
    analisis_timeout: float = 20.0
    # En Cloud Run, el servicio de análisis exige un token de identidad (IAM run.invoker) además de la clave.
    # Solo se pide y se envía si la URL es https://*.run.app.
    autenticacion_iam: bool = False
    # Los umbrales están calibrados para este modelo: con otro, los vectores no se usan.
    modelo_esperado: str = "paraphrase-multilingual-MiniLM-L12-v2"

    log_level: str = "INFO"

    @property
    def es_produccion(self) -> bool:
        return self.entorno == "production"


@lru_cache
def obtener_settings() -> Settings:
    return Settings()
