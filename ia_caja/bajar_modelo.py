"""Baja el modelo Chronos-2 del pronóstico del pollo y comprueba que sea exactamente el que se evaluó.

Se corre una sola vez, al instalar la IA en la PC del local (con internet; lo hace herramientas/instalar_ia.ps1):
después el sistema lo usa sin internet. Baja una revisión fija de amazon/chronos-2 desde Hugging Face (licencia
Apache 2.0) y comprueba el tamaño y la huella SHA-256 de cada archivo: si algo no coincide, no lo deja como modelo.
Si el modelo ya está y coincide, no baja nada.

Uso, con el Python de la IA:
    venv\\Scripts\\python.exe -B bajar_modelo.py --carpeta <carpeta de los modelos>     (deja <carpeta>\\chronos-2)
    venv\\Scripts\\python.exe -B bajar_modelo.py --carpeta <carpeta> --desde <otra carpeta>
Con --desde no usa internet: copia el modelo de esa carpeta (la del kit de instalación: <otra carpeta>\\chronos-2),
con la misma comprobación de tamaño y huella.
Termina con 0 si el modelo quedó bien y con 1 si no.
"""

import argparse
import hashlib
import os
import shutil
import sys
from pathlib import Path

# El modelo que ganó la comparación de métodos (el mismo de la evaluación): una revisión fija y lo que pesa y la huella
# de cada archivo, tal como los publica Hugging Face
REPOSITORIO = "amazon/chronos-2"
REVISION = "29ec3766d36d6f73f0696f85560a422f50e8498c"
CARPETA = "chronos-2"
ARCHIVOS = {
    "config.json": (1067, "ef1143bfdc9c0376d9a056eefca46cb4b1ec3d0ffacd541ff56feb40fb708031"),
    "model.safetensors": (477930472, "ddcda3c7508bf2528087723e98a20707cc04b7f370ae275a9fd88078ddba4f42"),
}


def huella(ruta):
    h = hashlib.sha256()
    with open(ruta, "rb") as archivo:
        for bloque in iter(lambda: archivo.read(1 << 20), b""):
            h.update(bloque)
    return h.hexdigest()


def problemas(carpeta):
    """Lo que no coincide en una carpeta del modelo (vacío si está bien)."""
    faltas = []
    for nombre, (tamano, esperada) in ARCHIVOS.items():
        ruta = Path(carpeta) / nombre
        if not ruta.is_file():
            faltas.append(f"falta {nombre}")
        elif ruta.stat().st_size != tamano or huella(ruta) != esperada:
            faltas.append(f"{nombre} no es el esperado")
    return faltas


def bajar(carpeta_modelos, desde=None):
    """Deja el modelo en <carpeta_modelos>/chronos-2. Devuelve (ok, mensaje).

    Con "desde" no se usa internet: se copia de esa carpeta (<desde>/chronos-2, o <desde> si los archivos están ahí)."""
    destino = Path(carpeta_modelos) / CARPETA
    if destino.is_dir() and not problemas(destino):
        return True, f"El modelo ya está en {destino} y es el esperado: no se bajó nada."
    # Se baja (o se copia) a una carpeta aparte y, solo si todo coincide, ocupa su lugar: un corte a mitad de camino
    # no deja un modelo roto ni borra uno que estaba
    temporal = Path(carpeta_modelos) / (CARPETA + ".bajando")
    shutil.rmtree(temporal, ignore_errors=True)
    temporal.mkdir(parents=True)
    if desde:
        origen = Path(desde) / CARPETA
        if not origen.is_dir():
            origen = Path(desde)
        try:
            for nombre in ARCHIVOS:
                shutil.copyfile(origen / nombre, temporal / nombre)
        except OSError as error:  # no está la carpeta, falta un archivo, se llenó el disco...
            shutil.rmtree(temporal, ignore_errors=True)
            return False, f"No se pudo copiar el modelo desde {origen}: {error}"
    else:
        os.environ["HF_HUB_DISABLE_TELEMETRY"] = "1"
        # La descarga por bloques (Xet) iba a 0.13 MB/s en las pruebas; la normal, a 4 MB/s
        os.environ["HF_HUB_DISABLE_XET"] = "1"
        try:
            from huggingface_hub import snapshot_download

            snapshot_download(repo_id=REPOSITORIO, revision=REVISION, local_dir=str(temporal), allow_patterns=list(ARCHIVOS))
        except Exception as error:  # sin internet, Hugging Face no responde, se cortó...
            shutil.rmtree(temporal, ignore_errors=True)
            return False, f"No se pudo bajar el modelo ({REPOSITORIO}): {error}"
    faltas = problemas(temporal)
    if faltas:
        shutil.rmtree(temporal, ignore_errors=True)
        cual = f"Lo que hay en {origen}" if desde else "Lo que se bajó"
        return False, cual + " no es el modelo esperado (" + "; ".join(faltas) + "): no se usó."
    # Lo que Hugging Face deja para sí al bajar (no lo necesita el sistema)
    shutil.rmtree(temporal / ".cache", ignore_errors=True)
    if destino.exists():
        shutil.rmtree(destino)
    temporal.rename(destino)
    como = f"copiado de {origen}" if desde else "bajado"
    return True, f"Modelo {como} en {destino} ({ARCHIVOS['model.safetensors'][0] / 1e6:.0f} MB) y comprobado: es el esperado."


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    opciones = argparse.ArgumentParser(description="Baja el modelo Chronos-2 del pronóstico y comprueba su huella.")
    opciones.add_argument("--carpeta", required=True, help="la carpeta de los modelos (carpeta_modelos_ia)")
    opciones.add_argument("--desde", help="sin internet: la carpeta de donde copiarlo (la del kit de instalación)")
    elegido = opciones.parse_args()
    ok, mensaje = bajar(elegido.carpeta, elegido.desde)
    print(mensaje)
    sys.exit(0 if ok else 1)


if __name__ == "__main__":
    main()
