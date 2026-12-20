"""Identificador de la petición (cabecera X-Request-Id) para seguir una operación entre servicios.

Si quien llama lo envía, se usa ese; si no, se genera uno. Se guarda en una variable de contexto, aparece en
cada línea del registro (`[peticion=…]`), se devuelve en la respuesta y se reenvía a los servicios que se llamen.
"""

import logging
import re
import uuid
from contextvars import ContextVar, Token

CABECERA = "X-Request-Id"
_VALIDO = re.compile(r"^[A-Za-z0-9._-]{1,64}$")
_actual: ContextVar[str | None] = ContextVar("peticion_id", default=None)


def desde_cabecera(valor: str | None) -> str:
    """El identificador recibido si es razonable (no se escribe texto arbitrario en los registros); si no, uno nuevo."""
    return valor if valor is not None and _VALIDO.fullmatch(valor) else str(uuid.uuid4())


def fijar(identificador: str) -> Token[str | None]:
    return _actual.set(identificador)


def restablecer(token: Token[str | None]) -> None:
    _actual.reset(token)


def actual() -> str | None:
    return _actual.get()


_TRACEPARENT = re.compile(r"^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$")
_CLOUD_TRACE = re.compile(r"^([0-9a-fA-F]{32})/")
_traza: ContextVar[str | None] = ContextVar("traza", default=None)


def traza_desde_cabeceras(traceparent: str | None, cloud_trace: str | None) -> str | None:
    """Identificador de la traza distribuida (W3C `traceparent` o `X-Cloud-Trace-Context` de Google), si es válido."""
    for patron, valor in ((_TRACEPARENT, traceparent), (_CLOUD_TRACE, cloud_trace)):
        coincide = patron.match((valor or "").strip())
        if coincide and coincide.group(1).strip("0"):
            return coincide.group(1).lower()
    return None


def fijar_traza(traza: str | None) -> Token[str | None]:
    return _traza.set(traza)


def restablecer_traza(token: Token[str | None]) -> None:
    _traza.reset(token)


def traceparent_saliente() -> str | None:
    """`traceparent` para continuar la traza en otro servicio: la misma traza con un tramo nuevo."""
    traza = _traza.get()
    return None if traza is None else f"00-{traza}-{uuid.uuid4().hex[:16]}-01"


def instalar_en_registros() -> None:
    """Añade el atributo `peticion` a cada registro de logging ("-" fuera de una petición)."""
    fabrica = logging.getLogRecordFactory()
    if getattr(fabrica, "con_peticion", False):
        return

    def crear(*args: object, **kwargs: object) -> logging.LogRecord:
        registro = fabrica(*args, **kwargs)
        registro.peticion = _actual.get() or "-"
        return registro

    crear.con_peticion = True  # type: ignore[attr-defined]
    logging.setLogRecordFactory(crear)
