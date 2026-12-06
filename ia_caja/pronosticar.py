"""El pronóstico de cada mañana, para el sistema.

Lo llama Libraries/IA/Pronostico.php (la tarea programada de cada mañana o el botón "Calcular ahora" de Reportes).
Recibe por la entrada estándar, en JSON:
    {"noche": "2026-12-04",                       el último día con ventas que se conoce (ayer)
     "dias": [{"fecha": "2026-11-20", "presas": 312}, ...],   solo los días que el local abrió, en orden
     "nivel": 0.7,                                 con qué nivel se calcula cuánto preparar (de 0.5 a 0.9)
     "modelo": "E:/modelos-ia/chronos-2"}          la carpeta del modelo
y devuelve por la salida estándar, en JSON, lo que dicen dos métodos para cada uno de los 7 días siguientes:
    - chronos2: Chronos-2 sin calendario, el que menos se equivocó en la comparación con las ventas de 2025: lo más
      probable (p50), el rango del 80 % (p10 a p90) y las presas al nivel pedido (preparar);
    - regla7: el promedio de los últimos 7 días, la regla de siempre, con la que se compara en Reportes.
Si el modelo no se puede usar, devuelve igual la regla, con "ok": false y el motivo en "error".
No usa internet ni la base de datos: todo lo que necesita le llega en la entrada.

Con --prueba <carpeta del modelo> no lee nada: pronostica 4 semanas de ventas inventadas y dice si el modelo funciona
(lo usa el instalador, herramientas/instalar_ia.ps1, para saberlo el mismo día y no recién con 14 días de ventas).
"""

import contextlib
import json
import os
import sys
import time
from datetime import date, timedelta
from pathlib import Path

import numpy as np

from metodos import Historia, promedio_7_dias

# Sin internet y sin barras de progreso al cargar el modelo (lo que escribe el programa es solo para quien lo lee)
os.environ.setdefault("HF_HUB_OFFLINE", "1")
os.environ.setdefault("HF_HUB_DISABLE_TELEMETRY", "1")
os.environ.setdefault("HF_HUB_DISABLE_PROGRESS_BARS", "1")
os.environ.setdefault("TRANSFORMERS_VERBOSITY", "error")

# Días que se pronostican cada vez
DIAS = 7
# Días de calendario de ventas que hacen falta: con menos, el modelo no le ganaba a la regla de siempre
MINIMO_DIAS = 14
# Los niveles del rango: 1 de cada 10 días se vende menos que p10 y 1 de cada 10, más que p90
NIVELES_RANGO = (0.1, 0.5, 0.9)


class EntradaInvalida(ValueError):
    pass


def leer_entrada(texto):
    """La historia, los días a pronosticar, el nivel y la carpeta del modelo, revisados."""
    try:
        datos = json.loads(texto)
        noche = date.fromisoformat(datos["noche"])
        fechas = [date.fromisoformat(dia["fecha"]) for dia in datos["dias"]]
        presas = [float(dia["presas"]) for dia in datos["dias"]]
        nivel = round(float(datos["nivel"]), 1)
        carpeta = str(datos.get("modelo", ""))
    except (ValueError, KeyError, TypeError) as error:
        raise EntradaInvalida(f"La entrada no se entiende: {error}") from None
    if not fechas:
        raise EntradaInvalida("No llegó ningún día de ventas.")
    if any(not np.isfinite(p) or p < 0 for p in presas):
        raise EntradaInvalida("Las presas de cada día tienen que ser un número de 0 para arriba.")
    if any(b <= a for a, b in zip(fechas, fechas[1:])):
        raise EntradaInvalida("Los días tienen que llegar en orden y sin repetirse.")
    if fechas[-1] > noche:
        raise EntradaInvalida("Llegaron días posteriores a la noche.")
    if (noche - fechas[0]).days + 1 < MINIMO_DIAS:
        raise EntradaInvalida(f"Hacen falta {MINIMO_DIAS} días de ventas.")
    if not 0.5 <= nivel <= 0.9:
        raise EntradaInvalida("El nivel para preparar tiene que estar entre 0.5 y 0.9.")
    objetivos = [noche + timedelta(days=k) for k in range(1, DIAS + 1)]
    return Historia(fechas, presas), objetivos, nivel, carpeta


def regla(historia, objetivos):
    """El promedio de los últimos 7 días que abrió (la regla de siempre), para cada día."""
    valores = promedio_7_dias(historia, objetivos)
    return [{"fecha": f.isoformat(), "p50": round(float(v), 1)} for f, v in zip(objetivos, valores)]


def chronos(historia, objetivos, nivel, carpeta):
    """Chronos-2 sin calendario: lo más probable, el rango y las presas al nivel pedido, para cada día."""
    if not (Path(carpeta) / "model.safetensors").is_file():
        raise FileNotFoundError(f"No está el modelo en {carpeta}.")
    import metodos_chronos

    niveles = sorted(set(NIVELES_RANGO) | {nivel})
    pronostico = metodos_chronos.crear(carpeta, con_calendario=False, niveles=tuple(niveles))(historia, objetivos)
    tabla = np.array([np.asarray(pronostico[n], dtype=float) for n in niveles])  # un renglón por nivel
    if not np.isfinite(tabla).all():
        raise ValueError("El modelo devolvió valores que no son números.")
    # Cada día, los niveles en orden (si el modelo diera dos cruzados, se reordenan) y nunca menos de 0 presas
    tabla = np.clip(np.sort(tabla, axis=0), 0, None)
    fila = {n: tabla[i] for i, n in enumerate(niveles)}
    return [{"fecha": f.isoformat(), "p10": round(float(fila[0.1][k]), 1), "p50": round(float(fila[0.5][k]), 1),
             "preparar": round(float(fila[nivel][k]), 1), "p90": round(float(fila[0.9][k]), 1)}
            for k, f in enumerate(objetivos)]


def calcular(texto):
    """Todo el pronóstico de una noche, a partir de la entrada en JSON. Devuelve lo que se escribe en la salida."""
    inicio = time.perf_counter()
    try:
        historia, objetivos, nivel, carpeta = leer_entrada(texto)
    except EntradaInvalida as error:
        return {"ok": False, "error": str(error), "chronos2": [], "regla7": [], "segundos": 0.0}
    respuesta = {"ok": True, "error": "", "chronos2": [], "regla7": regla(historia, objetivos)}
    try:
        respuesta["chronos2"] = chronos(historia, objetivos, nivel, carpeta)
    except Exception as error:  # el modelo no está, no carga o falla: queda la regla y se dice por qué
        respuesta["ok"] = False
        respuesta["error"] = f"No se pudo usar el modelo: {error}"
    respuesta["segundos"] = round(time.perf_counter() - inicio, 1)
    return respuesta


def prueba(carpeta):
    """¿Funciona el modelo de esta carpeta? Pronostica 4 semanas inventadas: 300 presas cada día y 420 los domingos.
    Devuelve (ok, frase)."""
    noche = date.today() - timedelta(days=1)
    fechas = [noche - timedelta(days=k) for k in range(27, -1, -1)]
    dias = [{"fecha": f.isoformat(), "presas": 420 if f.weekday() == 6 else 300} for f in fechas]
    respuesta = calcular(json.dumps({"noche": noche.isoformat(), "dias": dias, "nivel": 0.7, "modelo": carpeta}))
    if not respuesta["ok"]:
        return False, f"El pronóstico de prueba no salió: {respuesta['error']}"
    p50 = [dia["p50"] for dia in respuesta["chronos2"]]
    domingo = [dia["p50"] for dia in respuesta["chronos2"] if date.fromisoformat(dia["fecha"]).weekday() == 6]
    otros = [dia["p50"] for dia in respuesta["chronos2"] if date.fromisoformat(dia["fecha"]).weekday() != 6]
    if len(p50) != DIAS or len(domingo) != 1 or not otros or domingo[0] <= max(otros):
        return False, f"El pronóstico de prueba salió raro (se esperaba más el domingo): {p50}"
    return True, (f"El modelo funciona: con 4 semanas inventadas pronosticó de {min(p50):.0f} a {max(p50):.0f} presas"
                  f" (el domingo, {domingo[0]:.0f}) en {respuesta['segundos']} s.")


def main():
    if len(sys.argv) == 3 and sys.argv[1] == "--prueba":
        sys.stdout.reconfigure(encoding="utf-8")
        with contextlib.redirect_stdout(sys.stderr):
            ok, frase = prueba(sys.argv[2])
        print(frase)
        sys.exit(0 if ok else 1)
    texto = sys.stdin.buffer.read().decode("utf-8")
    salida = sys.stdout
    # Lo que escriban las librerías mientras cargan el modelo va al canal de errores: la salida es solo el JSON
    with contextlib.redirect_stdout(sys.stderr):
        respuesta = calcular(texto)
    salida.buffer.write(json.dumps(respuesta, ensure_ascii=True).encode("ascii"))
    salida.flush()


if __name__ == "__main__":
    main()
