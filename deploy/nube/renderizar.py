"""Renderiza una plantilla de deploy/nube/plantillas con los valores del despliegue.

Uso: python3 renderizar.py plantilla salida

- ${NOMBRE} se reemplaza por la variable de entorno NOMBRE (si falta, se detiene: nada se despliega a medias).
- Una línea que solo contiene {{entorno_laravel}}, {{secretos_laravel}} o {{archivo_entorno}} se expande con la
  sangría de esa línea:
    {{entorno_laravel}}  -> lista `env` de Cloud Run con laravel.env (valores entre comillas JSON, válidas en YAML)
    {{secretos_laravel}} -> lista `env` de Cloud Run con laravel.secretos (secretKeyRef, versión latest)
    {{archivo_entorno}}  -> laravel.env como KEY=valor (para `docker --env-file` en los workers)
    {{lista_secretos}}   -> laravel.secretos como VARIABLE=secreto
- ENTORNO_EXTRA / SECRETOS_EXTRA (KEY=valor;KEY=valor) agregan o reemplazan variables (p. ej. el usuario del Job).
"""

import json
import os
import re
import sys
from pathlib import Path

DIR = Path(__file__).resolve().parent
VARIABLE = re.compile(r"\$\{([A-Z0-9_]+)\}")


def sustituir(texto: str, origen: str) -> str:
    def valor(m: re.Match[str]) -> str:
        nombre = m.group(1)
        if nombre not in os.environ:
            sys.exit(f"Falta la variable {nombre} (usada en {origen})")
        return os.environ[nombre]

    return VARIABLE.sub(valor, texto)


def leer_pares(archivo: Path, extra: str) -> dict[str, str]:
    pares: dict[str, str] = {}
    for linea in archivo.read_text(encoding="utf-8").splitlines():
        linea = linea.strip()
        if not linea or linea.startswith("#"):
            continue
        clave, _, valor = linea.partition("=")
        pares[clave] = sustituir(valor, archivo.name)
    for par in filter(None, os.environ.get(extra, "").split(";")):
        clave, _, valor = par.partition("=")
        pares[clave] = valor
    return pares


def main() -> None:
    plantilla, salida = Path(sys.argv[1]), Path(sys.argv[2])
    texto = plantilla.read_text(encoding="utf-8")
    # Las variables de Laravel solo se leen (y se exigen) si la plantilla las usa.
    usa_laravel = re.search(r"\{\{(entorno_laravel|secretos_laravel|archivo_entorno|lista_secretos)\}\}", texto)
    entorno = leer_pares(DIR / "laravel.env", "ENTORNO_EXTRA") if usa_laravel else {}
    secretos = leer_pares(DIR / "laravel.secretos", "SECRETOS_EXTRA") if usa_laravel else {}

    bloques = {
        "entorno_laravel": [
            line
            for clave, valor in entorno.items()
            for line in (f"- name: {clave}", f"  value: {json.dumps(valor, ensure_ascii=False)}")
        ],
        "secretos_laravel": [
            line
            for clave, secreto in secretos.items()
            for line in (
                f"- name: {clave}",
                "  valueFrom:",
                "    secretKeyRef:",
                f"      name: {secreto}",
                "      key: latest",
            )
        ],
        "archivo_entorno": [f"{clave}={valor}" for clave, valor in entorno.items()],
        "lista_secretos": [f"{clave}={secreto}" for clave, secreto in secretos.items()],
    }

    resultado = []
    for linea in texto.splitlines():
        bloque = re.fullmatch(r"(\s*)\{\{(\w+)\}\}\s*", linea)
        if bloque and bloque.group(2) in bloques:
            sangria = bloque.group(1)
            resultado.extend(sangria + b for b in bloques[bloque.group(2)])
        else:
            resultado.append(sustituir(linea, plantilla.name))

    salida.write_text("\n".join(resultado) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
