"""Lee el campo `archivo` de un multipart/form-data sin pasar del tamaño permitido y sin tocar el disco."""

from collections.abc import AsyncGenerator

from fastapi import Request
from starlette.datastructures import UploadFile
from starlette.formparsers import MultiPartException, MultiPartParser

from talentcloud_documentos.errores import ArchivoDemasiadoGrande, SinArchivo

CAMPO = "archivo"
# Lo que ocupan los separadores y las cabeceras del multipart alrededor del archivo.
MARGEN_MULTIPART = 64 * 1024


class _ParserEnMemoria(MultiPartParser):
    # Starlette pasa a un archivo temporal en disco las partes de más de 1 MB. Aquí el cuerpo ya está acotado y
    # leído en memoria, así que se sube ese umbral para que el CV nunca se escriba en disco.
    spool_max_size = 64 * 1024 * 1024


async def leer_archivo(request: Request, max_bytes: int) -> bytes:
    if not request.headers.get("content-type", "").startswith("multipart/form-data"):
        raise SinArchivo
    tope = max_bytes + MARGEN_MULTIPART

    # Antes de leer: si quien llama declara un cuerpo mayor, ni se empieza.
    declarado = request.headers.get("content-length", "")
    if declarado.isdigit() and int(declarado) > tope:
        raise ArchivoDemasiadoGrande

    # Y mientras se lee, por si no lo declara o declara menos.
    cuerpo = bytearray()
    async for trozo in request.stream():
        cuerpo += trozo
        if len(cuerpo) > tope:
            raise ArchivoDemasiadoGrande

    async def flujo() -> AsyncGenerator[bytes, None]:
        yield bytes(cuerpo)

    try:
        formulario = await _ParserEnMemoria(request.headers, flujo(), max_files=1, max_fields=10).parse()
    except MultiPartException as error:
        raise SinArchivo from error
    try:
        archivo = formulario.get(CAMPO)
        if not isinstance(archivo, UploadFile):
            raise SinArchivo
        datos = await archivo.read()
    finally:
        await formulario.close()

    if len(datos) > max_bytes:
        raise ArchivoDemasiadoGrande
    return datos
