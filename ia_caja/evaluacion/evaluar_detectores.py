"""Compara los controles de la caja con descuadres simulados (módulo IA, paso 5).

Los controles que marcan un cierre "para revisar":
  - tolerancia: la diferencia del cajón pasa la tolerancia de Configuración (Bs 5), como hace el sistema;
  - ventas bajas: se vendieron más de un 10 % menos presas que el límite de abajo del rango del pronóstico, como hace
    el sistema (RevisionCierre::ventasBajas);
  - puntaje robusto: alguna de las 10 variables del cierre queda a más de 3.5 dispersiones de su mediana (el puntaje
    z modificado de Iglewicz y Hoaglin, 1993, con la misma mediana y la misma dispersión que usa la IA para explicar):
    la regla simple contra la que se compara la IA. Desde la revisión independiente, también con los mismos cortes que
    la IA (CORTES_ROBUSTO: el corte sale de los puntajes de los cierres con los que aprendió), porque con 3.5 fijo la
    comparación no era pareja; esa parte se agregó después de ver los resultados y el informe la da como exploratoria;
  - la IA: el bosque de aislamiento del servicio, con su mismo código (app.entrenar_modelo y app.opiniones), con varios
    cortes (CORTES), para elegir uno con un criterio escrito antes de ver los resultados (CRITERIO).

Con qué: los cierres normales salen de días reales: las ventas, las presas, los descuentos y la hora de la primera y
de la última venta de cada día (cierres_desde_volcado.py), y el pronóstico de cada noche, calculado con pronosticar.py
(el del sistema) con las ventas hasta esa noche. Lo que la versión 1 no anotaba se SIMULA con los supuestos de abajo y
el informe lo dice: la parte por QR, las anuladas, las salidas del cajón, la diferencia del cajón de un cierre normal
(casi siempre 0; a veces unos pocos Bs, dentro de la tolerancia) y la hora de abrir y de cerrar la caja. Los
descuadres son SIMULADOS (TIPOS): siete formas de quedarse con dinero o de equivocarse, de Bs 20 a 400 (MONTOS); en
cinco de ellas el cajón cuadra.

Cómo (así tiene que correr en el local: la IA aprende sola cada noche desde el paso 6; antes solo aprendía si alguien
se lo pedía): cada día de prueba, la IA aprende con todos los cierres anteriores (desde 15) y opina del cierre de ese
día; ese cierre se evalúa normal y con cada descuadre. Todo se repite con otras simulaciones de lo que no está en los
datos y con otras semillas del bosque. Se mide qué parte de los cierres normales marca cada control (falsas alarmas,
también por mes), qué parte de cada descuadre marca y qué parte marca solo por el descuadre (el mismo día, sin el
descuadre, no lo marcaba), la precisión y el F1 si 1 de cada 10 cierres tuviera un descuadre, y si se nombra la
variable que corresponde a lo que pasó. Además: qué pasa si se aprende de cierres con descuadres que nadie vio
(contaminación) y cómo le va según los días.

Uso:
  python evaluar_detectores.py --cierres <cierres.csv> --modelos <carpeta con chronos-2> --salida <carpeta>
         [--pronosticos <archivo>] [--repeticiones 10] [--prueba-desde AAAA-MM-DD] [--prueba-hasta AAAA-MM-DD]
         [--corte "<nombre>"] [--corte-robusto "<nombre>"]
Con --corte o --corte-robusto no se elige: se evalúa ese corte, fijado de antemano (para confirmar con datos que no
se usaron al elegir). Por ejemplo: --corte "percentil 95" --corte-robusto máximo.
"""

import argparse
import csv
import hashlib
import json
import platform
import sys
import time as reloj
from datetime import date, datetime, time, timedelta
from decimal import ROUND_HALF_UP, Decimal
from pathlib import Path

import numpy as np

AQUI = Path(__file__).resolve().parent
sys.path.insert(0, str(AQUI.parent))
import app  # noqa: E402  el servicio de IA de la caja: el mismo bosque, el mismo corte y la misma explicación
import pronosticar  # noqa: E402  el pronóstico de cada noche del sistema

# Lo que hace hoy el sistema al cerrar
TOLERANCIA = 5.00            # Configuración, tolerancia de la caja (Bs)
MARGEN_VENTAS_BAJAS = 0.10   # RevisionCierre::MARGEN_VENTAS_BAJAS
NIVEL = 0.7                  # el nivel del pronóstico para preparar (no cambia p10 ni p50)
# Las variables de un cierre, en el orden del servicio (si el servicio cambia, esta evaluación se detiene)
NOMBRES = ["diferencia_relativa", "cantidad_tickets", "ticket_promedio", "descuentos_bs", "anuladas", "parte_qr",
           "salidas_bs", "ventas_vs_pronostico", "duracion_turno_horas", "hora_cierre"]
UMBRAL_ROBUSTO = 3.5         # Iglewicz y Hoaglin (1993)

# Lo que la versión 1 no anotaba y se simula en los cierres normales (supuestos; el informe los dice)
QR_BETA = (5, 15)                                    # la parte de lo vendido que entra por QR: media 25 %
ANULADAS_MEDIA = 0.3                                 # ventas anuladas por día (errores corregidos al momento)
SALIDAS_MEDIA = 0.8                                  # salidas del cajón por día
SALIDAS_MONTOS = (20, 30, 50, 80, 100, 150)          # Bs de cada salida
DIF_CERO = 0.7                                       # parte de los cierres normales que cuadran justo
DIF_PEQUENAS = (-3, -2, -1, -0.5, 0.5, 1, 2, 3)      # los demás: unos pocos Bs, dentro de la tolerancia
MINUTOS_ANTES = (15, 45)                             # se abre la caja entre 15 y 45 minutos antes de la primera venta
MINUTOS_DESPUES = (15, 45)                           # y se cierra entre 15 y 45 minutos después de la última

# Los descuadres simulados: clave -> (qué pasó, el cajón cuadra)
TIPOS = {
    "faltante": ("Falta dinero en el cajón", False),
    "sobrante": ("Sobra dinero en el cajón", False),
    "sin_registrar": ("Ventas cobradas y no registradas", True),
    "anulada_despues": ("Ventas anuladas después de entregar", True),
    "descuento_falso": ("Un descuento que no se dio", True),
    "salida_falsa": ("Una salida del cajón que no salió", True),
    "qr_falso": ("Un pago en efectivo anotado como QR", True),
}
MONTOS = (20, 50, 100, 200, 400)
CUADRA = [t for t, (_, cuadra) in TIPOS.items() if cuadra]
# Lo que debería nombrar la IA en cada descuadre
ESPERADA = {
    "faltante": {"diferencia_relativa-"},
    "sobrante": {"diferencia_relativa+"},
    "sin_registrar": {"ventas_vs_pronostico-", "cantidad_tickets-"},
    "anulada_despues": {"anuladas+"},
    "descuento_falso": {"descuentos_bs+"},
    "salida_falsa": {"salidas_bs+"},
    "qr_falso": {"parte_qr+"},
}

# Los cortes de la IA que se comparan: desde qué puntaje un cierre es distinto, a partir de los puntajes de los
# cierres con los que aprendió
CORTES = {
    "máximo": lambda p: float(np.max(p)),
    "percentil 97.5": lambda p: float(np.quantile(p, 0.975)),
    "percentil 95": lambda p: float(np.quantile(p, 0.95)),
    "percentil 90": lambda p: float(np.quantile(p, 0.90)),
    "mediana + 3 MAD": lambda p: float(np.median(p) + 3 * app.escala_robusta(np.asarray(p, dtype=float))),
    "0.5 (Liu et al.)": lambda p: 0.5,
}
# Los mismos cortes para el puntaje robusto (agregado después de la revisión independiente): salen de los puntajes
# robustos de los cierres con los que aprendió (el 0.5 es propio del puntaje de Liu et al.)
CORTES_ROBUSTO = {n: regla for n, regla in CORTES.items() if n != "0.5 (Liu et al.)"}
MINIMO_ENTRENO = app.MINIMO_CIERRES
PREVALENCIA = 0.10           # para la precisión y el F1: 1 de cada 10 cierres con un descuadre
CIERRES_POR_MES = 30
MAX_FALSAS_POR_MES = 2.0
EMPATE = 0.02                # dos cortes que detectan a menos de 2 puntos se consideran iguales
CRITERIO = ("Entre los cortes probados, el que más descuadres con el cajón cuadrado detecta (las cinco formas, los "
            "cinco montos, en promedio de las repeticiones), siempre que la IA sola no marque más de "
            f"{MAX_FALSAS_POR_MES:.0f} cierres normales por mes ({MAX_FALSAS_POR_MES / CIERRES_POR_MES * 100:.1f} %). "
            f"Si dos quedan a menos de {EMPATE * 100:.0f} puntos, el que marca menos cierres normales. Si ninguno "
            "cumple, el máximo (el de antes del paso 5).")
# Contaminación: la IA aprende con ENTRENO_FIJO cierres, de los que algunos tienen un descuadre que nadie vio
ENTRENO_FIJO = 45
CONTAMINADOS = (0, 1, 3, 5)
MONTO_CONTAMINACION = 200
CRITERIO_CONTAMINACION = ("Si con 3 cierres con el mismo descuadre entre los que aprende la IA detecta ese descuadre "
                          "al menos 10 puntos menos que sin ninguno (promedio de las cinco formas con el cajón "
                          "cuadrado), la IA deja de aprender de los cierres marcados que nadie revisó.")


# ---------------------------------------------------------------------------------------------------------------
# Los datos


def redondear(valor, decimales):
    """Como round() de PHP: la mitad se aleja del cero (round() de Python redondea la mitad al par)."""
    return float(Decimal(repr(float(valor))).quantize(Decimal(1).scaleb(-decimales), rounding=ROUND_HALF_UP))


def leer_cierres(archivo):
    """Los cierres reales de cierres_desde_volcado.py, en orden de fecha."""
    with open(archivo, encoding="utf-8") as f:
        filas = list(csv.DictReader(f))
    if not filas:
        raise ValueError(f"{archivo} no tiene cierres.")
    cierres = []
    for f in filas:
        cierres.append({"fecha": date.fromisoformat(f["fecha"]), "ventas": int(f["ventas"]), "bs": float(f["bs"]),
                        "presas": int(f["presas"]), "descuentos_bs": float(f["descuentos_bs"]),
                        "primera": time.fromisoformat(f["primera"]), "ultima": time.fromisoformat(f["ultima"]),
                        "anuladas": int(f["anuladas"]) if f.get("anuladas") not in (None, "") else None,
                        "qr_bs": float(f["qr_bs"]) if f.get("qr_bs") not in (None, "") else None})
    cierres.sort(key=lambda c: c["fecha"])
    if any(b["fecha"] <= a["fecha"] for a, b in zip(cierres, cierres[1:])):
        raise ValueError(f"{archivo} repite una fecha.")
    return cierres


def huella_del_modelo(carpeta_modelo):
    """Con qué modelo se pronosticó: la huella de su config.json y el tamaño de sus pesos (o la carpeta, si no están)."""
    carpeta = Path(carpeta_modelo)
    config, pesos = carpeta / "config.json", carpeta / "model.safetensors"
    if config.exists() and pesos.exists():
        return hashlib.sha256(config.read_bytes()).hexdigest()[:16] + f"-{pesos.stat().st_size}"
    return str(carpeta)


def huella_de_la_noche(dias, modelo):
    """La huella de lo que se le da al modelo una noche: las ventas hasta esa noche, el nivel y el modelo."""
    return hashlib.sha256(json.dumps({"dias": dias, "nivel": NIVEL, "modelo": modelo}, sort_keys=True)
                          .encode("utf-8")).hexdigest()[:16]


def pronosticos_por_noche(cierres, carpeta_modelo, archivo, avisar=print):
    """p10, p50 y p90 de cada día, calculados la noche anterior con pronosticar.py (el del sistema) y las ventas hasta
    esa noche, desde que hay MINIMO_DIAS días de ventas. Se guardan en `archivo` con la huella de lo que se le dio al
    modelo (las ventas hasta esa noche, el nivel y el modelo); si ya están ahí con la misma huella, se leen: con otras
    ventas u otro modelo se vuelven a calcular."""
    guardados = {}
    if archivo.exists():
        with open(archivo, encoding="utf-8") as f:
            for fila in csv.DictReader(f):
                guardados[date.fromisoformat(fila["fecha"])] = (date.fromisoformat(fila["noche"]), float(fila["p10"]),
                                                                float(fila["p50"]), float(fila["p90"]), fila.get("huella"))
    primero = cierres[0]["fecha"]
    modelo = huella_del_modelo(carpeta_modelo)
    resultado, huellas, nuevos = {}, {}, 0
    for cierre in cierres:
        noche = cierre["fecha"] - timedelta(days=1)
        if (noche - primero).days + 1 < pronosticar.MINIMO_DIAS:
            continue
        dias = [{"fecha": c["fecha"].isoformat(), "presas": c["presas"]} for c in cierres if c["fecha"] <= noche]
        huella = huella_de_la_noche(dias, modelo)
        huellas[cierre["fecha"]] = huella
        guardado = guardados.get(cierre["fecha"])
        if guardado and guardado[0] == noche and guardado[4] == huella:
            resultado[cierre["fecha"]] = guardado[:4]
            continue
        respuesta = pronosticar.calcular(json.dumps({"noche": noche.isoformat(), "dias": dias, "nivel": NIVEL,
                                                     "modelo": str(carpeta_modelo)}))
        if not respuesta["ok"] or not respuesta["chronos2"]:
            raise RuntimeError(f"No se pudo pronosticar la noche del {noche:%d/%m/%Y}: {respuesta['error']}")
        manana = respuesta["chronos2"][0]
        if manana["fecha"] != cierre["fecha"].isoformat():
            raise RuntimeError(f"El pronóstico de la noche del {noche:%d/%m/%Y} no empieza al día siguiente.")
        resultado[cierre["fecha"]] = (noche, manana["p10"], manana["p50"], manana["p90"])
        nuevos += 1
        if nuevos % 10 == 0:
            avisar(f"  pronósticos calculados: {nuevos}")
    with open(archivo, "w", newline="", encoding="utf-8") as f:
        escritor = csv.writer(f)
        escritor.writerow(["fecha", "noche", "p10", "p50", "p90", "huella"])
        for fecha, (noche, p10, p50, p90) in sorted(resultado.items()):
            escritor.writerow([fecha.isoformat(), noche.isoformat(), p10, p50, p90, huellas[fecha]])
    return resultado, nuevos


def cierre_normal(dia, pronostico, azar):
    """Un cierre normal de ese día: lo real del día y lo simulado (los supuestos de arriba), con lo que anota el
    sistema al cerrar. Las horas se cuentan en minutos enteros, como TIMESTAMPDIFF en la base."""
    qr = dia["qr_bs"] if dia["qr_bs"] is not None else round(dia["bs"] * float(azar.beta(*QR_BETA)), 2)
    anuladas = dia["anuladas"] if dia["anuladas"] is not None else int(azar.poisson(ANULADAS_MEDIA))
    salidas = float(sum(int(azar.choice(SALIDAS_MONTOS)) for _ in range(int(azar.poisson(SALIDAS_MEDIA)))))
    diferencia = 0.0 if azar.random() < DIF_CERO else float(azar.choice(DIF_PEQUENAS))
    apertura = datetime.combine(dia["fecha"], dia["primera"]) - timedelta(minutes=float(azar.uniform(*MINUTOS_ANTES)))
    cierre = datetime.combine(dia["fecha"], dia["ultima"]) + timedelta(minutes=float(azar.uniform(*MINUTOS_DESPUES)))
    apertura, cierre = apertura.replace(microsecond=0), cierre.replace(microsecond=0)
    minutos = lambda desde, hasta: int((hasta - desde).total_seconds() // 60)  # noqa: E731
    noche, p10, p50, _ = pronostico
    return {"fecha": dia["fecha"], "noche": noche, "cantidad_tickets": dia["ventas"], "total_vendido": dia["bs"],
            "ventas_qr": qr, "diferencia": diferencia, "descuentos_bs": dia["descuentos_bs"], "anuladas": anuladas,
            "total_salidas": salidas, "presas": dia["presas"], "p10": p10, "p50": p50,
            "duracion_turno_horas": minutos(apertura, cierre) / 60,
            "hora_cierre": minutos(datetime.combine(dia["fecha"], time()), cierre) / 60}


def con_descuadre(c, tipo, monto):
    """El mismo cierre con un descuadre simulado de `monto` Bs. En los que el cajón cuadra, quien se queda con el
    dinero lo saca justo: lo contado es lo que debe haber, y lo que cambia es lo que anota el sistema."""
    d = dict(c)
    if tipo == "faltante":
        d["diferencia"] = c["diferencia"] - monto
    elif tipo == "sobrante":
        d["diferencia"] = c["diferencia"] + monto
    elif tipo in ("sin_registrar", "anulada_despues"):
        # Unas ventas en efectivo por más o menos ese monto (del tamaño de las de ese día) que no se cuentan: no se
        # registraron o se anularon después de entregar la comida; sus presas tampoco salen como vendidas
        promedio = c["total_vendido"] / c["cantidad_tickets"]
        k = min(c["cantidad_tickets"] - 1, max(1, round(monto / promedio)))
        d["cantidad_tickets"] = c["cantidad_tickets"] - k
        d["total_vendido"] = round(c["total_vendido"] - k * promedio, 2)
        d["presas"] = c["presas"] - round(k * c["presas"] / c["cantidad_tickets"])
        if tipo == "anulada_despues":
            d["anuladas"] = c["anuladas"] + k
    elif tipo == "descuento_falso":
        d["descuentos_bs"] = c["descuentos_bs"] + monto
        d["total_vendido"] = round(c["total_vendido"] - monto, 2)
    elif tipo == "salida_falsa":
        d["total_salidas"] = c["total_salidas"] + monto
    elif tipo == "qr_falso":
        d["ventas_qr"] = round(c["ventas_qr"] + monto, 2)
    else:
        raise ValueError(f"No se conoce el descuadre {tipo}.")
    return d


def variables(c):
    """Las variables de un cierre como las arma el sistema (Caja::variablesIA), en el orden del servicio."""
    tickets, vendido = int(c["cantidad_tickets"]), float(c["total_vendido"])
    efectivo = redondear(vendido - float(c["ventas_qr"]), 2)
    p50 = float(c["p50"]) if c["p50"] is not None else 0.0
    return [
        redondear(c["diferencia"] / efectivo, 4) if efectivo > 0 else 0,
        tickets,
        redondear(vendido / tickets, 2) if tickets > 0 else 0,
        redondear(c["descuentos_bs"], 2),
        int(c["anuladas"]),
        redondear(float(c["ventas_qr"]) / vendido, 4) if vendido > 0 else 0,
        redondear(c["total_salidas"], 2),
        redondear(c["presas"] / p50, 4) if p50 > 0 else 1,
        redondear(c["duracion_turno_horas"], 2),
        redondear(c["hora_cierre"], 2),
    ]


def pasa_tolerancia(c):
    """Como el cierre (CajaModel::cerrarCajaAbierta): en centavos; la tolerancia justa no se marca."""
    return abs(redondear(c["diferencia"] * 100, 0)) > redondear(TOLERANCIA * 100, 0)


def ventas_bajas(c):
    """Como RevisionCierre::ventasBajas: más de un 10 % por debajo del límite de abajo del rango."""
    return c["p10"] is not None and c["presas"] < c["p10"] * (1 - MARGEN_VENTAS_BAJAS)


# ---------------------------------------------------------------------------------------------------------------
# La evaluación


def puntajes_robustos(filas, mediana, escala):
    """El puntaje robusto de cada cierre: a cuántas dispersiones de su mediana queda su variable más lejana (con la
    misma mediana y la misma dispersión con que la IA dice qué variable se alejó)."""
    return np.max(np.abs((np.asarray(filas, dtype=float) - np.asarray(mediana, dtype=float))
                         / np.asarray(escala, dtype=float)), axis=1)


def evaluar_dia(entreno, cierre, semilla):
    """La IA aprende con `entreno` y opina del cierre normal y de cada descuadre; también los otros controles (el
    puntaje robusto con 3.5 y con los cortes que salen de lo aprendido, como la IA). Una fila por versión del cierre,
    con lo que dijo cada control, y los cortes de la IA de ese día."""
    aprendido = [variables(c) for c in entreno]
    guardado = app.entrenar_modelo(aprendido, semilla)
    cortes = {nombre: regla(guardado["puntajes"]) for nombre, regla in CORTES.items()}
    mediana, escala = guardado["mediana"], guardado["escala"]
    z_aprendido = puntajes_robustos(aprendido, mediana, escala)
    cortes_robusto = {nombre: regla(z_aprendido) for nombre, regla in CORTES_ROBUSTO.items()}
    versiones = [("normal", 0, cierre)] + [(t, m, con_descuadre(cierre, t, m)) for t in TIPOS for m in MONTOS]
    filas = [variables(c) for _, _, c in versiones]
    resultado = []
    for (tipo, monto, c), z, (puntaje, _, variable) in zip(versiones, puntajes_robustos(filas, mediana, escala),
                                                           app.opiniones(guardado, filas)):
        resultado.append({"tipo": tipo, "monto": monto, "puntaje": puntaje, "variable": variable,
                          "tolerancia": pasa_tolerancia(c), "ventas_bajas": ventas_bajas(c),
                          "z": float(z), "robusto": bool(z > UMBRAL_ROBUSTO),
                          **{f"ia:{n}": puntaje > corte for n, corte in cortes.items()},
                          **{f"rob:{n}": bool(z > corte) for n, corte in cortes_robusto.items()}})
    return resultado, cortes


def normales_de(cierres, pronosticos, repeticion):
    """Los cierres normales de una repetición: los días con pronóstico, con lo simulado de esa repetición."""
    azar = np.random.default_rng(1000 + repeticion)
    return [cierre_normal(d, pronosticos[d["fecha"]], azar) for d in cierres if d["fecha"] in pronosticos]


def evaluar(cierres, pronosticos, repeticiones, prueba_desde=None, prueba_hasta=None, avisar=print):
    """Cada día de prueba, con lo aprendido de todos los cierres anteriores. Devuelve las filas (con la repetición,
    la fecha y con cuántos cierres aprendió) y los cortes de cada día."""
    filas, cortes_por_dia = [], []
    for r in range(repeticiones):
        normales = normales_de(cierres, pronosticos, r)
        inicio = reloj.perf_counter()
        for i in range(MINIMO_ENTRENO, len(normales)):
            fecha = normales[i]["fecha"]
            if (prueba_desde and fecha < prueba_desde) or (prueba_hasta and fecha > prueba_hasta):
                continue
            dia, cortes = evaluar_dia(normales[:i], normales[i], semilla=42 + r)
            for fila in dia:
                fila.update(repeticion=r, fecha=fecha, entreno=i)
            filas.extend(dia)
            cortes_por_dia.append({"repeticion": r, "fecha": fecha, "entreno": i, **cortes})
        avisar(f"  repetición {r + 1} de {repeticiones}: {reloj.perf_counter() - inicio:.0f} s")
    return filas, cortes_por_dia


def contaminacion(cierres, pronosticos, repeticiones, corte, tipos=CUADRA, monto=MONTO_CONTAMINACION, corte_robusto=None):
    """Se aprende con los primeros ENTRENO_FIJO cierres, de los que k tienen el mismo descuadre (que nadie vio), y se
    opina de los siguientes, normales y con ese descuadre (siempre esos días: no mira --prueba-desde ni --prueba-hasta).
    {(tipo, k): {"ia": {...}, "robusto": {...}}} en promedio de las repeticiones, con "detecta" (marca con el
    descuadre), "solo" (marca con el descuadre y no sin él) y "falsas" (marca sin el descuadre); el robusto, solo si se
    da su corte."""
    sumas = {}
    for r in range(repeticiones):
        normales = normales_de(cierres, pronosticos, r)
        if len(normales) <= ENTRENO_FIJO:
            return {}
        entreno, prueba = normales[:ENTRENO_FIJO], normales[ENTRENO_FIJO:]
        for t in tipos:
            for k in CONTAMINADOS:
                azar = np.random.default_rng(5000 + 100 * r + k)
                cuales = set(int(i) for i in azar.choice(ENTRENO_FIJO, size=k, replace=False))
                aprende = [variables(con_descuadre(c, t, monto) if i in cuales else c) for i, c in enumerate(entreno)]
                guardado = app.entrenar_modelo(aprende, semilla=42 + r)
                filas_normal = [variables(c) for c in prueba]
                filas_con = [variables(con_descuadre(c, t, monto)) for c in prueba]
                limite_ia = CORTES[corte](guardado["puntajes"])
                marcas = {"ia": ([p > limite_ia for p, _, _ in app.opiniones(guardado, filas_normal)],
                                 [p > limite_ia for p, _, _ in app.opiniones(guardado, filas_con)])}
                if corte_robusto is not None:
                    limite = CORTES_ROBUSTO[corte_robusto](puntajes_robustos(aprende, guardado["mediana"], guardado["escala"]))
                    marcas["robusto"] = ([z > limite for z in puntajes_robustos(filas_normal, guardado["mediana"], guardado["escala"])],
                                         [z > limite for z in puntajes_robustos(filas_con, guardado["mediana"], guardado["escala"])])
                for detector, (sin, con) in marcas.items():
                    suma = sumas.setdefault((t, k), {}).setdefault(detector, {"detecta": 0.0, "solo": 0.0, "falsas": 0.0})
                    suma["detecta"] += float(np.mean(con)) / repeticiones
                    suma["solo"] += float(np.mean([a and not b for a, b in zip(con, sin)])) / repeticiones
                    suma["falsas"] += float(np.mean(sin)) / repeticiones
    return sumas


# ---------------------------------------------------------------------------------------------------------------
# Las cuentas


def controles(cortes, cortes_robusto=CORTES_ROBUSTO):
    """Los controles que se miden: los de siempre, la IA y el puntaje robusto con cada corte, y el sistema completo
    (tolerancia, ventas bajas y la IA, o el puntaje robusto en su lugar)."""
    lista = {"tolerancia": lambda f: f["tolerancia"], "ventas bajas": lambda f: f["ventas_bajas"],
             "tolerancia + ventas bajas": lambda f: f["tolerancia"] or f["ventas_bajas"],
             "puntaje robusto": lambda f: f["robusto"]}
    for n in cortes:
        lista[f"IA, {n}"] = (lambda nombre: lambda f: f[f"ia:{nombre}"])(n)
    for n in cortes_robusto:
        lista[f"robusto, {n}"] = (lambda nombre: lambda f: f[f"rob:{nombre}"])(n)
    lista["sistema con el puntaje robusto"] = lambda f: f["tolerancia"] or f["ventas_bajas"] or f["robusto"]
    for n in cortes:
        lista[f"sistema con la IA, {n}"] = (lambda nombre: lambda f: f["tolerancia"] or f["ventas_bajas"] or f[f"ia:{nombre}"])(n)
    for n in cortes_robusto:
        lista[f"sistema con el robusto, {n}"] = (lambda nombre: lambda f: f["tolerancia"] or f["ventas_bajas"] or f[f"rob:{nombre}"])(n)
    return lista


def medir(filas, control, repeticiones):
    """Las cuentas de un control: por repetición y en promedio. Además de qué parte de cada descuadre marca, qué parte
    marca solo por el descuadre: ese mismo día, sin el descuadre, no lo marcaba."""
    por_rep = []
    for r in range(repeticiones):
        de_r = [f for f in filas if f["repeticion"] == r]
        if not de_r:
            continue
        normales = [control(f) for f in de_r if f["tipo"] == "normal"]
        normal_del_dia = {f["fecha"]: control(f) for f in de_r if f["tipo"] == "normal"}
        por_tipo = {t: float(np.mean([control(f) for f in de_r if f["tipo"] == t])) for t in TIPOS}
        solo = {t: float(np.mean([control(f) and not normal_del_dia[f["fecha"]] for f in de_r if f["tipo"] == t])) for t in TIPOS}
        por_monto = {(t, m): float(np.mean([control(f) for f in de_r if f["tipo"] == t and f["monto"] == m]))
                     for t in TIPOS for m in MONTOS}
        por_rep.append({"falsas": float(np.mean(normales)), "normales": len(normales), "por_tipo": por_tipo,
                        "por_monto": por_monto, "solo_tipo": solo,
                        "cajon": float(np.mean([por_tipo[t] for t in TIPOS if t not in CUADRA])),
                        "cuadra": float(np.mean([por_tipo[t] for t in CUADRA])),
                        "solo_cuadra": float(np.mean([solo[t] for t in CUADRA])),
                        "todos": float(np.mean(list(por_tipo.values())))})
    promedio = {
        "falsas": float(np.mean([p["falsas"] for p in por_rep])),
        "falsas_min": float(min(p["falsas"] for p in por_rep)), "falsas_max": float(max(p["falsas"] for p in por_rep)),
        "falsas_por_rep": [round(p["falsas"] * p["normales"]) for p in por_rep],
        "por_tipo": {t: float(np.mean([p["por_tipo"][t] for p in por_rep])) for t in TIPOS},
        "solo_tipo": {t: float(np.mean([p["solo_tipo"][t] for p in por_rep])) for t in TIPOS},
        "por_monto": {k: float(np.mean([p["por_monto"][k] for p in por_rep])) for k in por_rep[0]["por_monto"]},
        "cajon": float(np.mean([p["cajon"] for p in por_rep])),
        "cuadra": float(np.mean([p["cuadra"] for p in por_rep])),
        "solo_cuadra": float(np.mean([p["solo_cuadra"] for p in por_rep])),
        "cuadra_min": float(min(p["cuadra"] for p in por_rep)), "cuadra_max": float(max(p["cuadra"] for p in por_rep)),
        "todos": float(np.mean([p["todos"] for p in por_rep])),
    }
    for clave in ("cuadra", "todos"):
        promedio[f"precision_{clave}"] = precision(promedio[clave], promedio["falsas"])
        promedio[f"f1_{clave}"] = f1(promedio[f"precision_{clave}"], promedio[clave])
    return promedio


def precision(deteccion, falsas, prevalencia=PREVALENCIA):
    """De los cierres marcados, qué parte tiene de verdad un descuadre, si `prevalencia` de los cierres lo tiene."""
    marcados = prevalencia * deteccion + (1 - prevalencia) * falsas
    return prevalencia * deteccion / marcados if marcados > 0 else 0.0


def f1(prec, deteccion):
    return 2 * prec * deteccion / (prec + deteccion) if prec + deteccion > 0 else 0.0


def wilson(p, n, z=1.96):
    """El intervalo del 95 % de una proporción p medida en n casos (Wilson): (desde, hasta)."""
    if n <= 0:
        return 0.0, 1.0
    centro = (p + z * z / (2 * n)) / (1 + z * z / n)
    margen = z * np.sqrt(p * (1 - p) / n + z * z / (4 * n * n)) / (1 + z * z / n)
    return max(0.0, float(centro - margen)), min(1.0, float(centro + margen))


def elegir_corte(medidas, cortes, prefijo="IA, "):
    """El corte según CRITERIO, y por qué (de la IA; con prefijo "robusto, ", el del puntaje robusto)."""
    # "No más de 2 por mes": 2 justos cumplen. El promedio de las repeticiones puede quedar un pelo arriba solo por el
    # redondeo de la computadora (40 de 600 cierres daba 0.06666666666666668 contra un tope de 0.06666666666666667)
    tope = MAX_FALSAS_POR_MES / CIERRES_POR_MES + 1e-9
    cumplen = [n for n in cortes if medidas[f"{prefijo}{n}"]["falsas"] <= tope]
    if not cumplen:
        return "máximo", "ningún corte cumple el tope de falsas alarmas: queda el máximo"
    mejor = max(medidas[f"{prefijo}{n}"]["cuadra"] for n in cumplen)
    cerca = [n for n in cumplen if medidas[f"{prefijo}{n}"]["cuadra"] >= mejor - EMPATE - 1e-12]
    elegido = min(cerca, key=lambda n: (medidas[f"{prefijo}{n}"]["falsas"], list(cortes).index(n)))
    return elegido, (f"cumplen el tope: {', '.join(cumplen)}; detectan a menos de {EMPATE * 100:.0f} puntos del mejor: "
                     f"{', '.join(cerca)}; de esos, el que marca menos cierres normales")


def nombra_bien(filas, corte, detector="ia"):
    """En los descuadres que detecta ese control (la IA o, con detector "rob", el puntaje robusto) con ese corte, qué
    parte de las veces la variable que se nombra (la más lejos de lo habitual) es la esperada."""
    resultado = {}
    for t in TIPOS:
        detectados = [f for f in filas if f["tipo"] == t and f[f"{detector}:{corte}"]]
        resultado[t] = (float(np.mean([f["variable"] in ESPERADA[t] for f in detectados])) if detectados else None, len(detectados))
    return resultado


def por_entreno(filas, control, tramos=((15, 29), (30, 44), (45, 59), (60, 89), (90, 10_000))):
    """Falsas alarmas y detección con el cajón cuadrado según con cuántos cierres aprendió: (desde, hasta, días
    normales, falsas, cuadra, primer día, último día, con cuántos aprendió de verdad: menos y más). Cada tramo son
    otros días: mezcla cuántos cierres aprendió con qué días le tocaron."""
    resultado = []
    for desde, hasta in tramos:
        de_tramo = [f for f in filas if desde <= f["entreno"] <= hasta]
        if not de_tramo:
            continue
        normales = [control(f) for f in de_tramo if f["tipo"] == "normal"]
        cuadra = [control(f) for f in de_tramo if f["tipo"] in CUADRA]
        fechas, entrenos = [f["fecha"] for f in de_tramo], [f["entreno"] for f in de_tramo]
        resultado.append((desde, hasta, len(normales), float(np.mean(normales)), float(np.mean(cuadra)),
                          min(fechas), max(fechas), min(entrenos), max(entrenos)))
    return resultado


# ---------------------------------------------------------------------------------------------------------------
# El informe


def pct(valor):
    return "-" if valor is None else f"{valor * 100:.1f} %"


def por_mes(valor):
    return f"{valor * CIERRES_POR_MES:.1f}"


def escribir_informe(salida, datos):
    m, cortes, elegido, rob = datos["medidas"], datos["cortes"], datos["elegido"], datos["elegido_rob"]
    ia_e, rob_e = f"IA, {elegido}", f"robusto, {rob}"
    sis_ia, sis_rob = f"sistema con la IA, {elegido}", f"sistema con el robusto, {rob}"
    lineas = []
    w = lineas.append
    w("Controles de la caja con descuadres SIMULADOS (módulo IA, paso 5)")
    w("=" * 66)
    w(f"Cierres: {datos['n_cierres']} días reales del {datos['desde']:%d/%m/%Y} al {datos['hasta']:%d/%m/%Y} "
      f"({datos['archivo']}, huella SHA-256 {datos['huella']}); con pronóstico de la noche anterior: {datos['n_pronostico']}.")
    w(f"Días de prueba: {datos['n_prueba']} (cada uno con lo aprendido de todos los cierres anteriores, desde "
      f"{MINIMO_ENTRENO}) x {datos['repeticiones']} repeticiones. Cada día: el cierre normal y 35 con un descuadre "
      f"(7 formas x 5 montos: {', '.join(f'Bs {x}' for x in MONTOS)}).")
    w("")
    w("Agregado después de la revisión independiente, con estos mismos datos (no estaba en los criterios escritos antes:")
    w("es exploratorio y se confirma con días que no se usaron): el puntaje robusto con los mismos cortes que la IA, lo")
    w("que cada control marca solo por el descuadre y, en la contaminación, el puntaje robusto, las falsas alarmas y")
    w("cada forma por separado.")
    w("")
    w("Qué es real y qué es simulado")
    w("  Real (de las ventas de cada día): cuántas ventas, lo vendido, las presas, los descuentos, la hora de la primera y")
    w("  de la última venta, y el pronóstico de cada noche (Chronos-2 con pronosticar.py, el mismo del sistema).")
    w("  Simulado en los cierres normales (la versión 1 no lo anotaba): la parte por QR (media 25 %), las anuladas (media")
    w(f"  {ANULADAS_MEDIA} por día), las salidas del cajón (media {SALIDAS_MEDIA} por día, de Bs 20 a 150), la diferencia del cajón")
    w(f"  ({DIF_CERO * 100:.0f} % justo 0 y el resto de Bs 0.50 a 3, dentro de la tolerancia) y la hora de abrir y cerrar")
    w("  (15 a 45 minutos antes de la primera venta y después de la última).")
    w("  Simulados, todos los descuadres: " + "; ".join(f"{i + 1}. {d.lower()}" + ("" if c else " (el cajón NO cuadra)")
                                                     for i, (_, (d, c)) in enumerate(TIPOS.items())) + ".")
    w("  El puntaje robusto: a cuántas dispersiones de su mediana queda la variable más lejana del cierre (con 3.5 fijo,")
    w("  el de Iglewicz y Hoaglin; o con un corte que sale de los cierres aprendidos, como la IA).")
    w("")
    w("1. Cierres normales que marca cada control (falsas alarmas)")
    w(f"   {'control':<44} {'normales marcados':>18} {'por mes':>8} {'entre repeticiones':>20}")
    for nombre, med in m.items():
        w(f"   {nombre:<44} {pct(med['falsas']):>18} {por_mes(med['falsas']):>8} "
          f"{pct(med['falsas_min']) + ' a ' + pct(med['falsas_max']):>20}")
    w("")
    principales = list(dict.fromkeys(["tolerancia", "ventas bajas", "puntaje robusto", rob_e, "IA, máximo", ia_e, sis_rob, sis_ia]))
    cortos = {"tolerancia": "toler.", "ventas bajas": "v.bajas", "puntaje robusto": "rob.3.5", rob_e: "rob.eleg",
              "IA, máximo": "IA máx", ia_e: "IA eleg", sis_rob: "sist.rob", sis_ia: "sist.IA"}
    for titulo, clave, clave_cuadra in (("2. Qué parte de cada descuadre marca cada control (promedio de los cinco montos)", "por_tipo", "cuadra"),
                                        ("2b. Qué parte marca solo por el descuadre (ese mismo día, sin el descuadre, no lo marcaba)", "solo_tipo", "solo_cuadra")):
        w(titulo)
        w(f"   {'descuadre':<38}" + "".join(f"{cortos[n]:>10}" for n in principales))
        for t, (desc, cuadra) in TIPOS.items():
            w(f"   {desc + ('' if cuadra else ' *'):<38}" + "".join(f"{pct(m[n][clave][t]):>10}" for n in principales))
        w(f"   {'con el cajón cuadrado (5 formas)':<38}" + "".join(f"{pct(m[n][clave_cuadra]):>10}" for n in principales))
        w("")
    w(f"   * el cajón no cuadra. rob.3.5: el puntaje robusto con 3.5; rob.eleg: con el corte que elige el mismo criterio ({rob});")
    w(f"   IA eleg: la IA con el corte elegido ({elegido}); sist.: la tolerancia, las ventas bajas y ese control.")
    w("   En 2b, lo que no puede ver un control (las ventas bajas no ven un descuento falso) queda en 0: en 2 aparece como")
    w("   lo que ese control marca de todos modos en los días normales.")
    w("")
    w("3. Por monto, con el cajón cuadrado: el sistema de antes (IA, máximo), con la IA elegida y con el robusto elegido")
    w(f"   {'descuadre':<38} {'control':<10}" + "".join(f"{'Bs ' + str(x):>9}" for x in MONTOS))
    for t in CUADRA:
        for n, corto in (("sistema con la IA, máximo", "antes"), (sis_ia, "sist.IA"), (sis_rob, "sist.rob")):
            w(f"   {TIPOS[t][0]:<38} {corto:<10}" + "".join(f"{pct(m[n]['por_monto'][(t, x)]):>9}" for x in MONTOS))
    w("")
    w("3b. El detector solo, por monto: ¿marca más cuanto más grande es el descuadre?")
    w(f"   {'descuadre':<38} {'control':<10}" + "".join(f"{'Bs ' + str(x):>9}" for x in MONTOS))
    for t in TIPOS:
        for n, corto in ((ia_e, "IA eleg"), (rob_e, "rob.eleg")):
            w(f"   {TIPOS[t][0]:<38} {corto:<10}" + "".join(f"{pct(m[n]['por_monto'][(t, x)]):>9}" for x in MONTOS))
    w("   El bosque se satura en el borde de lo que aprendió: pasado el mayor valor aprendido de una variable, un descuadre")
    w("   más grande no sube su puntaje (un faltante de Bs 20 y uno de Bs 40,000 pueden dar el mismo). El robusto crece con")
    w("   el monto.")
    w("")
    w(f"4. Si 1 de cada {round(1 / PREVALENCIA)} cierres tuviera un descuadre (con el cajón cuadrado): precisión (de los")
    w("   marcados, cuántos tienen un descuadre), lo que marca, lo que marca solo por el descuadre y F1")
    w(f"   {'control':<44} {'precisión':>10} {'marca':>10} {'solo por él':>12} {'F1':>8}")
    filas4 = (["puntaje robusto"] + [f"robusto, {n}" for n in datos["cortes_robusto"]] + [f"IA, {n}" for n in cortes]
              + ["sistema con el puntaje robusto", "sistema con la IA, máximo", sis_ia, sis_rob])
    for nombre in dict.fromkeys(filas4):
        med = m[nombre]
        w(f"   {nombre:<44} {pct(med['precision_cuadra']):>10} {pct(med['cuadra']):>10} {pct(med['solo_cuadra']):>12} {med['f1_cuadra']:>8.2f}")
    w("")
    w("5. El corte de la IA")
    w("   Criterio, escrito antes de ver los resultados: " + CRITERIO)
    if datos["fijado"]:
        w(f"   Corte fijado de antemano (--corte): {elegido}. No se eligió con estos datos.")
    else:
        w(f"   Resultado: {elegido} ({datos['por_que']}).")
    w(f"   Con el corte elegido, la IA sola marca {pct(m[ia_e]['falsas'])} de los cierres normales "
      f"({por_mes(m[ia_e]['falsas'])} por mes) y detecta {pct(m[ia_e]['cuadra'])} de los descuadres con "
      f"el cajón cuadrado (entre repeticiones, de {pct(m[ia_e]['cuadra_min'])} a {pct(m[ia_e]['cuadra_max'])}; "
      f"solo por el descuadre, {pct(m[ia_e]['solo_cuadra'])}); con el máximo, {pct(m['IA, máximo']['falsas'])} y "
      f"{pct(m['IA, máximo']['cuadra'])}.")
    w(f"   El sistema completo con el corte elegido marca {pct(m[sis_ia]['falsas'])} de los "
      f"cierres normales ({por_mes(m[sis_ia]['falsas'])} por mes).")
    desde, hasta = wilson(m[ia_e]["falsas"], datos["n_prueba"])
    dentro = [n for n in cortes if n != elegido and desde <= m[f"IA, {n}"]["falsas"] <= hasta]
    w(f"   Cuánto se puede confiar: con {datos['n_prueba']} días de prueba, {pct(m[ia_e]['falsas'])} de falsas alarmas tiene un")
    w(f"   intervalo del 95 % de {pct(desde)} a {pct(hasta)} (Wilson, con los días como unidad: las repeticiones vuelven a usar")
    w(f"   los mismos días). Por repetición: {', '.join(str(x) for x in m[ia_e]['falsas_por_rep'])} cierres normales marcados.")
    if dentro:
        w(f"   Dentro de ese intervalo también quedan: {', '.join(dentro)}; con estos días no se distinguen del elegido.")
    w("")
    w("5b. El puntaje robusto con el mismo criterio (agregado después de la revisión; exploratorio)")
    if datos["fijado_rob"]:
        w(f"   Corte fijado de antemano (--corte-robusto): {rob}. No se eligió con estos datos.")
    else:
        w(f"   Resultado: {rob} ({datos['por_que_rob']}).")
    w(f"   El robusto solo marca {pct(m[rob_e]['falsas'])} de los cierres normales ({por_mes(m[rob_e]['falsas'])} por mes) y")
    w(f"   {pct(m[rob_e]['cuadra'])} de los descuadres con el cajón cuadrado (solo por el descuadre, {pct(m[rob_e]['solo_cuadra'])});")
    w(f"   la IA con su corte, {pct(m[ia_e]['falsas'])}, {pct(m[ia_e]['cuadra'])} y {pct(m[ia_e]['solo_cuadra'])}. El sistema completo con")
    w(f"   el robusto marca {pct(m[sis_rob]['falsas'])} de los normales ({por_mes(m[sis_rob]['falsas'])} por mes) y "
      f"{pct(m[sis_rob]['cuadra'])} de esos descuadres.")
    if rob == "máximo":
        w("   Ojo: el corte máximo depende de un solo cierre: un día raro y legítimo lo sube mientras siga entre lo aprendido.")
    w("")
    w("6. ¿Se nombra lo que pasó? (la variable más lejos de lo habitual, en los descuadres que detecta cada uno)")
    w(f"   {'descuadre':<38} {'IA eleg':>16} {'rob.eleg':>16}   se espera")
    for t in TIPOS:
        partes = []
        for clave in ("nombra", "nombra_rob"):
            parte, cuantos = datos[clave][t]
            partes.append(f"{pct(parte)} ({cuantos})")
        w(f"   {TIPOS[t][0]:<38} {partes[0]:>16} {partes[1]:>16}   {', '.join(sorted(ESPERADA[t]))}")
    w("   Entre paréntesis, cuántos detectó. La variable que se nombra es la más alejada de su mediana: no es lo que miró")
    w("   el bosque para decidir (en el robusto, sí es lo que lo hizo marcar).")
    w("")
    conta = datos["contaminacion"]
    w(f"7. Si se aprende de cierres con descuadres que nadie vio ({ENTRENO_FIJO} cierres, de los que k tienen el mismo descuadre")
    w(f"   de Bs {MONTO_CONTAMINACION}; se opina de los {datos['n_contaminacion']} siguientes, siempre esos días)")
    if conta:
        for detector, nombre in (("ia", f"La IA (corte: {elegido})"), ("robusto", f"El puntaje robusto (corte: {rob})")):
            if detector not in conta[(CUADRA[0], 0)]:
                continue
            w(f"   {nombre:<38}" + "".join(f"{'k = ' + str(k):>10}" for k in CONTAMINADOS))
            for t in CUADRA:
                w(f"   {'  ' + TIPOS[t][0]:<38}" + "".join(f"{pct(conta[(t, k)][detector]['detecta']):>10}" for k in CONTAMINADOS))
            for clave, rotulo in (("detecta", "  promedio, marca"), ("solo", "  promedio, solo por el descuadre"),
                                  ("falsas", "  falsas alarmas (sin descuadre)")):
                w(f"   {rotulo:<38}" + "".join(f"{pct(float(np.mean([conta[(t, k)][detector][clave] for t in CUADRA]))):>10}"
                                               for k in CONTAMINADOS))
            bajan = [f"{TIPOS[t][0].lower()} ({pct(conta[(t, 0)][detector]['detecta'])} a {pct(conta[(t, 5)][detector]['detecta'])})"
                     for t in CUADRA if conta[(t, 0)][detector]["detecta"] - conta[(t, 5)][detector]["detecta"] >= 0.10 - 1e-12]
            w("     Con k = 5 baja 10 puntos o más: " + ("; ".join(bajan) if bajan else "ninguna forma") + ".")
        w("   Criterio, escrito antes (sobre la IA): " + CRITERIO_CONTAMINACION)
        w(f"   Resultado: con k = 3 detecta {pct(datos['contaminacion_promedio'][3])} contra "
          f"{pct(datos['contaminacion_promedio'][0])} con k = 0: {datos['contaminacion_decision']}")
        w("   El promedio incluye dos formas que casi no se ven (ventas sin registrar y QR): mirar también cada forma.")
    else:
        w(f"   No se pudo medir: hacen falta más de {ENTRENO_FIJO} cierres con pronóstico.")
    w("")
    w("8. Según los días de prueba (cada tramo son otros días: mezcla con cuántos cierres aprendió con qué días le tocaron)")
    w(f"   {'aprendió con':<14} {'días':<25} {'IA eleg: marca normales / cuadrado':>36} {'rob.eleg: normales / cuadrado':>32}")
    for fila, fila_rob in zip(datos["tramos"], datos["tramos_rob"]):
        _, _, n, falsas, cuadra, primero, ultimo, menos, mas = fila
        w(f"   {f'{menos} a {mas}':<14} {f'{n} ({primero:%d/%m} al {ultimo:%d/%m})':<25} "
          f"{pct(falsas) + ' / ' + pct(cuadra):>36} {pct(fila_rob[3]) + ' / ' + pct(fila_rob[4]):>32}")
    w("")
    w("9. Límites")
    w("   - Los descuadres son simulados y también parte de los cierres normales: el resultado depende de esos supuestos")
    w("     (sobre todo de cuánto varían el QR, las anuladas y las salidas en un día normal). Con el sistema en el local,")
    w("     las revisiones (\"Era cierto\" / \"Falsa alarma\") dan la precisión real de cada aviso.")
    w("   - Los cierres son de un solo local y unos pocos meses, y los cortes se eligieron con estos mismos días: se")
    w("     confirman con otros (--corte y --corte-robusto, con días que no se usaron).")
    w("   - La tolerancia ve siempre lo que falta o sobra en el cajón, por chico que sea. Con el cajón cuadrado, lo que")
    w("     ve cada forma fuera de la caja: las ventas sin registrar y las anuladas después de entregar dejan presas de")
    w("     menos en el conteo del pollo y de las bebidas; un descuento o una salida que no se dieron, el comprobante y la")
    w("     revisión de cada uno; un pago en efectivo anotado como QR, comparar el QR con el extracto. Esta evaluación no")
    w("     puede decir nada del QR: Bs 400 en un día de Bs 5,000 mueven la parte por QR unos 8 puntos, lo mismo que ya")
    w("     varía de un día a otro en la simulación.")
    w("   - Las ventas sin registrar y las anuladas se simulan con ventas enteras del tamaño de las de ese día: con Bs 20")
    w("     es 1 venta (unos Bs 31 en promedio) y con Bs 50, 1 o 2.")
    w("   - En este sistema solo el administrador anula, con motivo y con su nombre: \"anuladas después de entregar\" es")
    w("     una anulación pedida por quien cobró (o del propio administrador) después de que la comida salió.")
    w("   - La contaminación usa siempre los primeros 45 cierres para aprender y los siguientes para opinar.")
    w("")
    w(f"Tiempo: {datos['segundos']:.0f} s. Archivos: resumen.csv (cada control), detalle.csv (cada cierre evaluado),")
    w("pronosticos_por_noche.csv y como_se_obtuvo.txt.")
    (salida / "informe.txt").write_text("\n".join(lineas) + "\n", encoding="utf-8")
    return lineas


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    if app.VARIABLES != NOMBRES:
        sys.exit("Las variables del servicio (app.VARIABLES) no son las que arma esta evaluación: hay que ponerla al día.")
    parser = argparse.ArgumentParser(description="Compara los controles de la caja con descuadres simulados.")
    parser.add_argument("--cierres", required=True, help="CSV de cierres_desde_volcado.py")
    parser.add_argument("--modelos", required=True, help="carpeta que tiene adentro chronos-2")
    parser.add_argument("--salida", required=True, help="carpeta donde se escriben los resultados")
    parser.add_argument("--pronosticos", help="CSV de los pronósticos por noche (si ya se calcularon)")
    parser.add_argument("--repeticiones", type=int, default=10)
    parser.add_argument("--prueba-desde", type=date.fromisoformat)
    parser.add_argument("--prueba-hasta", type=date.fromisoformat)
    parser.add_argument("--corte", choices=list(CORTES), help="evaluar este corte de la IA sin elegir (confirmación)")
    parser.add_argument("--corte-robusto", choices=list(CORTES_ROBUSTO),
                        help="evaluar este corte del puntaje robusto sin elegir (confirmación)")
    args = parser.parse_args()
    if args.repeticiones < 1:
        sys.exit("--repeticiones tiene que ser 1 o más.")

    inicio = reloj.perf_counter()
    salida = Path(args.salida)
    salida.mkdir(parents=True, exist_ok=True)
    archivo = Path(args.cierres)
    cierres = leer_cierres(archivo)
    print(f"Cierres reales: {len(cierres)} ({cierres[0]['fecha']:%d/%m/%Y} a {cierres[-1]['fecha']:%d/%m/%Y})")
    destino = Path(args.pronosticos) if args.pronosticos else salida / "pronosticos_por_noche.csv"
    if args.pronosticos and destino.resolve() != (salida / "pronosticos_por_noche.csv").resolve() and destino.exists():
        (salida / "pronosticos_por_noche.csv").write_bytes(destino.read_bytes())
        destino = salida / "pronosticos_por_noche.csv"
    print("Pronóstico de cada noche (Chronos-2, con pronosticar.py)...")
    pronosticos, nuevos = pronosticos_por_noche(cierres, Path(args.modelos) / "chronos-2", destino)
    print(f"  {len(pronosticos)} noches ({nuevos} calculadas ahora)")
    if len(pronosticos) <= MINIMO_ENTRENO:
        sys.exit(f"Hacen falta más de {MINIMO_ENTRENO} cierres con pronóstico.")
    print("Evaluando día por día...")
    filas, _ = evaluar(cierres, pronosticos, args.repeticiones, args.prueba_desde, args.prueba_hasta)
    if not filas:
        sys.exit("No hay días de prueba en ese período.")
    lista = controles(CORTES, CORTES_ROBUSTO)
    medidas = {nombre: medir(filas, control, args.repeticiones) for nombre, control in lista.items()}
    if args.corte:
        elegido, por_que, fijado = args.corte, "fijado de antemano", True
    else:
        (elegido, por_que), fijado = elegir_corte(medidas, CORTES), False
    if args.corte_robusto:
        elegido_rob, por_que_rob, fijado_rob = args.corte_robusto, "fijado de antemano", True
    else:
        (elegido_rob, por_que_rob), fijado_rob = elegir_corte(medidas, CORTES_ROBUSTO, prefijo="robusto, "), False
    print(f"Corte de la IA: {elegido}; del puntaje robusto: {elegido_rob}")
    print("Contaminación...")
    conta = contaminacion(cierres, pronosticos, args.repeticiones, elegido, corte_robusto=elegido_rob)
    promedio_conta = {k: float(np.mean([conta[(t, k)]["ia"]["detecta"] for t in CUADRA])) for k in CONTAMINADOS} if conta else {}
    decision = ""
    if conta:
        decision = ("baja 10 puntos o más: la IA deja de aprender de los cierres marcados que nadie revisó."
                    if promedio_conta[0] - promedio_conta[3] >= 0.10 - 1e-12 else
                    "baja menos de 10 puntos: no hace falta cambiar de qué aprende la IA.")
    fechas = sorted({f["fecha"] for f in filas})
    datos = {"medidas": medidas, "cortes": CORTES, "cortes_robusto": CORTES_ROBUSTO, "elegido": elegido,
             "por_que": por_que, "fijado": fijado, "elegido_rob": elegido_rob, "por_que_rob": por_que_rob,
             "fijado_rob": fijado_rob, "n_cierres": len(cierres), "desde": cierres[0]["fecha"], "hasta": cierres[-1]["fecha"],
             "archivo": archivo.name, "huella": hashlib.sha256(archivo.read_bytes()).hexdigest()[:16],
             "n_pronostico": len(pronosticos), "n_prueba": len(fechas), "repeticiones": args.repeticiones,
             "nombra": nombra_bien(filas, elegido), "nombra_rob": nombra_bien(filas, elegido_rob, detector="rob"),
             "contaminacion": conta, "contaminacion_promedio": promedio_conta,
             "contaminacion_decision": decision, "n_contaminacion": max(0, len(pronosticos) - ENTRENO_FIJO),
             "tramos": por_entreno(filas, lista[f"IA, {elegido}"]), "tramos_rob": por_entreno(filas, lista[f"robusto, {elegido_rob}"]),
             "segundos": reloj.perf_counter() - inicio}

    with open(salida / "resumen.csv", "w", newline="", encoding="utf-8") as f:
        escritor = csv.writer(f)
        escritor.writerow(["control", "normales_marcados", "por_mes", "deteccion_cajon", "deteccion_cuadra",
                           "solo_por_el_descuadre_cuadra", "deteccion_todos", "precision_cuadra", "f1_cuadra",
                           "precision_todos", "f1_todos"]
                          + [f"deteccion_{t}" for t in TIPOS] + [f"solo_{t}" for t in TIPOS])
        for nombre, med in medidas.items():
            escritor.writerow([nombre, f"{med['falsas']:.4f}", f"{med['falsas'] * CIERRES_POR_MES:.2f}", f"{med['cajon']:.4f}",
                               f"{med['cuadra']:.4f}", f"{med['solo_cuadra']:.4f}", f"{med['todos']:.4f}",
                               f"{med['precision_cuadra']:.4f}", f"{med['f1_cuadra']:.4f}", f"{med['precision_todos']:.4f}",
                               f"{med['f1_todos']:.4f}"]
                              + [f"{med['por_tipo'][t]:.4f}" for t in TIPOS] + [f"{med['solo_tipo'][t]:.4f}" for t in TIPOS])
    with open(salida / "detalle.csv", "w", newline="", encoding="utf-8") as f:
        marcas = ["tolerancia", "ventas_bajas", "robusto"] + [f"ia:{n}" for n in CORTES] + [f"rob:{n}" for n in CORTES_ROBUSTO]
        columnas = ["repeticion", "fecha", "entreno", "tipo", "monto", "puntaje", "variable", "z"] + marcas
        escritor = csv.DictWriter(f, fieldnames=columnas, extrasaction="ignore")
        escritor.writeheader()
        for fila in filas:
            escritor.writerow({**fila, "fecha": fila["fecha"].isoformat(), "puntaje": f"{fila['puntaje']:.4f}",
                               "z": f"{fila['z']:.4f}", **{k: int(fila[k]) for k in marcas}})
    lineas = escribir_informe(salida, datos)
    with open(salida / "como_se_obtuvo.txt", "w", encoding="utf-8") as f:
        f.write(f"Orden: python {' '.join(sys.argv)}\n")
        f.write(f"Python {platform.python_version()} en {platform.platform()}; numpy {np.__version__}; "
                f"scikit-learn {__import__('sklearn').__version__}\n")
        f.write(f"El bosque: {app.ARBOLES} árboles, semilla 42 + repetición; las simulaciones: semilla 1000 + repetición\n")
        f.write(f"Cierres: {archivo} (huella SHA-256 {datos['huella']})\n")
        f.write(f"Pronósticos: {len(pronosticos)} noches, {nuevos} calculadas en esta corrida (las demás, del archivo, con la misma huella)\n")
        f.write(f"Terminó en {datos['segundos']:.0f} s\n")
    print("\n".join(lineas))


if __name__ == "__main__":
    main()
