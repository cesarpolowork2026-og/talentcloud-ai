"""Token de identidad de Google para llamar a un servicio de Cloud Run protegido con IAM (`roles/run.invoker`).

Lo emite el servidor de metadatos de Cloud Run para la cuenta de servicio de este servicio (sin archivo de clave).
Dura una hora; se guarda 50 minutos por audiencia. Solo se pide para URLs https://*.run.app: una credencial de
Google nunca se envía a otro host. Si no se puede obtener, la llamada sale sin él y el servicio de análisis responde
401/403, que se trata como «análisis no disponible» (Laravel usa su respaldo).
"""

import logging
import threading
import time
from urllib.parse import urlsplit

import httpx

logger = logging.getLogger("talentcloud_matching.identidad")

METADATOS = "http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/identity"
SEGUNDOS_EN_CACHE = 3000


def audiencia(url: str) -> str | None:
    partes = urlsplit(url)
    host = (partes.hostname or "").lower()
    if partes.scheme != "https" or not host.endswith(".run.app"):
        return None
    return f"https://{host}"


class TokenDeIdentidad:
    def __init__(self, transporte: httpx.BaseTransport | None = None) -> None:
        self._cliente = httpx.Client(timeout=3.0, transport=transporte)
        self._guardados: dict[str, tuple[str, float]] = {}
        self._candado = threading.Lock()

    def para(self, audiencia_del_servicio: str) -> str | None:
        with self._candado:
            guardado = self._guardados.get(audiencia_del_servicio)
            if guardado is not None and guardado[1] > time.monotonic():
                return guardado[0]
        try:
            respuesta = self._cliente.get(
                METADATOS,
                params={"audience": audiencia_del_servicio, "format": "full"},
                headers={"Metadata-Flavor": "Google"},
            )
        except httpx.HTTPError as error:
            logger.warning("Servidor de metadatos inaccesible: %s", type(error).__name__)
            return None
        token = respuesta.text.strip()
        if respuesta.status_code != 200 or not token:
            logger.warning("No se pudo obtener el token de identidad (%d)", respuesta.status_code)
            return None
        with self._candado:
            self._guardados[audiencia_del_servicio] = (token, time.monotonic() + SEGUNDOS_EN_CACHE)
        return token

    def cerrar(self) -> None:
        self._cliente.close()
