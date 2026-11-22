"""Identificador de la petición (cabecera X-Request-Id) para seguir una operación entre servicios.

Si quien llama lo envía, se usa ese; si no, se genera uno. Se guarda en una variable de contexto, aparece en
cada línea del registro (`[peticion=…]`) y se devuelve en la respuesta. Es el mismo módulo que en los otros dos
microservicios.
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
