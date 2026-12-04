"""Compara los métodos de pronóstico con ventas pasadas, noche por noche (evaluación con origen móvil).

Cada noche del período de prueba, cada método pronostica las presas de los 7 días siguientes con lo que se sabía
esa noche, y después se compara con lo que se vendió. Se repite dándole a cada método solo los últimos 28 y 14 días,
que es como empezará el local, y con toda la historia. Todos los números se miden sobre los mismos días: las noches y
plazos que tienen todos los métodos en todos los escenarios. "Mañana" es el primer día que el local abrió después de
cada noche.

El rango de cada pronóstico (del 10 % al 90 %: debería acertar 8 de cada 10 días) sale de los errores que el mismo
método tuvo en las noches anteriores, solo de días que ya habían pasado esa noche y, con poca historia, de pronósticos
hechos dentro de esa historia; un método que da su propio rango (Chronos-2) usa el suyo.

Uso:
  python comparar_metodos.py <ventas_por_dia.csv> [--desde AAAA-MM-DD] [--fechas <fechas.csv>]
         [--metodos a,b,c] [--salida <carpeta>] [--modelos <carpeta con los modelos de Chronos-2>]
"""

import argparse
import csv
import sys
from bisect import bisect_right
from datetime import date, timedelta
from pathlib import Path

import numpy as np
from scipy import stats

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from calendario import ANIOS_REVISADOS, DIAS, Calendario, cargar_fechas  # noqa: E402
from metodos import METODOS, Historia, Metodo  # noqa: E402

HORIZONTE = 7  # días que se pronostican cada noche
NIVELES = (0.1, 0.5, 0.7, 0.9)  # 0.1 y 0.9: el rango del 80 %; 0.7: un ejemplo de cuánto preparar con margen
ERRORES_PARA_RANGO = 14  # errores anteriores que hacen falta para dar un rango
VENTANA_ERRORES = 56  # el rango usa los errores de las últimas 8 semanas
DIAS_ANTES_DE_PROBAR = 42  # la prueba empieza cuando hay 6 semanas de historia (todos los métodos pueden)
BASE = "promedio_7_dias"
ESCENARIOS = (("toda la historia", None), ("solo los últimos 28 días", 28), ("solo los últimos 14 días", 14))


def leer_serie(archivo):
    """Las fechas y presas de los días con ventas, y los días sin ventas (el local no abrió)."""
    abiertos, cerrados = [], []
    with open(archivo, newline="", encoding="utf-8-sig") as f:
        for fila in csv.DictReader(f):
            dia = date.fromisoformat(fila["fecha"])
            if int(fila["ventas"]) > 0:
                abiertos.append((dia, float(fila["presas"])))
            else:
                cerrados.append(dia)
    abiertos.sort()
    return [d for d, _ in abiertos], np.array([p for _, p in abiertos]), cerrados


def pronosticar(clave, fechas, presas, ventana, calendario):
    """Los pronósticos del método en cada noche en que puede: uno por cada día de los 7 siguientes que el local
    abrió, con lo que se vendió de verdad. Con `ventana`, el método ve solo esos últimos días."""
    metodo = METODOS[clave]
    if ventana and ventana < metodo.minimo_dias:
        return []
    real = dict(zip(fechas, presas))
    registros = []
    for i in range(len(fechas) - 1):
        noche = fechas[i]
        if (noche - fechas[0]).days + 1 < metodo.minimo_dias:
            continue
        historia = Historia(fechas[:i + 1], presas[:i + 1])
        if ventana:
            historia = historia.recortar(ventana)
        objetivos = [noche + timedelta(days=h) for h in range(1, HORIZONTE + 1)]
        resultado = metodo.funcion(historia, objetivos, calendario)
        propio = isinstance(resultado, dict)
        for k, dia in enumerate(objetivos):
            if dia in real:
                cuantiles = {n: float(resultado[n][k]) for n in NIVELES} if propio else None
                registros.append({"noche": noche, "fecha": dia, "h": k + 1, "real": float(real[dia]),
                                  "punto": cuantiles[0.5] if propio else float(resultado[k]), "cuantiles": cuantiles})
    agregar_rangos(registros, ventana)
    return registros


def agregar_rangos(registros, ventana=None):
    """El rango de cada pronóstico que no trae uno propio: el pronóstico por los cuantiles de la razón
    real / pronosticado de los pronósticos anteriores del mismo método, al mismo plazo, cuyo día ya había pasado esa
    noche (y, con `ventana`, hechos dentro de esos últimos días: un local con solo esa historia no tendría errores
    de antes). Los cuantiles se toman con la regla de Weibull, que con pocos errores no achica el rango."""
    for h in range(1, HORIZONTE + 1):
        del_plazo = sorted((r for r in registros if r["h"] == h), key=lambda r: r["fecha"])
        dias = [r["fecha"] for r in del_plazo]
        razones = [r["real"] / r["punto"] if r["punto"] > 0 else np.nan for r in del_plazo]
        for r in del_plazo:
            if r["cuantiles"] is not None:
                continue
            hasta = bisect_right(dias, r["noche"])
            desde = max(0, hasta - VENTANA_ERRORES)
            if ventana:
                # Su noche (h días antes de su día) tiene que caer dentro de los últimos `ventana` días
                desde = max(desde, bisect_right(dias, r["noche"] - timedelta(days=ventana - h)))
            previas = [x for x in razones[desde:hasta] if np.isfinite(x)]
            if len(previas) >= ERRORES_PARA_RANGO:
                r["cuantiles"] = {n: r["punto"] * q for n, q in zip(NIVELES, np.quantile(previas, NIVELES, method="weibull"))}


def claves_de_prueba(resultados, desde):
    """Las (noche, plazo) del período de prueba que tienen todos los métodos en todos los escenarios en que pueden."""
    conjuntos = [{(r["noche"], r["h"]) for r in regs if r["fecha"] >= desde} for regs in resultados.values()]
    conjuntos = [c for c in conjuntos if c]
    return set.intersection(*conjuntos) if conjuntos else set()


def claves_de_manana(fechas, claves):
    """De las claves de prueba, las de "mañana": para cada noche, el siguiente día que el local abrió (mañana, o
    pasado mañana si mañana no abrió). Una noche cuyo siguiente día con ventas cae antes del período de prueba no
    entra, aunque sus pronósticos de más días sí."""
    siguiente = {a: (b - a).days for a, b in zip(fechas, fechas[1:])}
    return {(noche, h) for noche, h in claves if siguiente.get(noche) == h}


def medir(regs):
    """Error medio (presas), error % (todo lo que se equivocó sobre todo lo vendido) y sesgo (+: pronostica de más)."""
    real = np.array([r["real"] for r in regs])
    error = np.array([r["punto"] for r in regs]) - real
    return {"n": len(regs), "mae": float(np.abs(error).mean()), "wape": float(np.abs(error).sum() / real.sum()),
            "sesgo": float(error.sum() / real.sum())}


def medir_rango(regs):
    """Cuántas veces lo vendido cayó dentro del rango del 80 % (con la prueba binomial contra el 80 %) y su ancho."""
    reales = np.array([r["real"] for r in regs])
    bajo = np.array([r["cuantiles"][0.1] for r in regs])
    alto = np.array([r["cuantiles"][0.9] for r in regs])
    aciertos = int(np.sum((reales >= bajo) & (reales <= alto)))
    return {"n": len(regs), "aciertos": aciertos, "cobertura": aciertos / len(regs),
            "p": float(stats.binomtest(aciertos, len(regs), 0.8).pvalue), "ancho": float(np.mean(alto - bajo))}


def preparar(regs, nivel=None):
    """Si cada noche se preparara lo pronosticado para mañana (o ese nivel del rango): presas que sobran y que
    faltan por día, y en cuántos días faltó."""
    lista = np.array([r["punto"] if nivel is None else r["cuantiles"][nivel] for r in regs])
    real = np.array([r["real"] for r in regs])
    return {"n": len(regs), "sobra": float(np.maximum(lista - real, 0).mean()),
            "falta": float(np.maximum(real - lista, 0).mean()), "dias_falta": int(np.sum(real > lista))}


def rezagos_newey_west(n):
    """Cuántos días atrás se mira al corregir que el error de un día se parece al de los anteriores: la regla
    habitual, 4 (n / 100)^(2/9) hacia abajo (3 con 47 días)."""
    return int(4 * (n / 100) ** (2 / 9))


def varianza_de_largo_plazo(d, rezagos):
    """La varianza que cuenta para el promedio de d cuando un día se parece a los anteriores (Newey y West, 1987,
    con los pesos de Bartlett, que nunca la dejan negativa). Con 0 rezagos es la varianza de siempre."""
    n = len(d)
    centrada = d - d.mean()
    auto = [float(centrada[k:] @ centrada[:n - k]) / n for k in range(rezagos + 1)]
    return auto[0] + 2 * sum((1 - k / (rezagos + 1)) * auto[k] for k in range(1, rezagos + 1))


def diebold_mariano(error_base, error_metodo, rezagos=None):
    """¿El método se equivoca menos que la base, o la diferencia puede ser azar? Prueba de Diebold y Mariano (1995)
    sobre el error absoluto de mañana. El error de un día se parece al del día anterior, así que hay menos días
    independientes de los que parece: la varianza es la de Newey y West. Lleva además la corrección de Harvey,
    Leybourne y Newbold (1997) para pocos datos; con 0 rezagos es la prueba t pareada.
    Devuelve el estadístico (positivo: el método se equivoca menos), su valor p, cuántas presas menos se equivoca por
    día con su intervalo del 95 % y los rezagos usados; o None si no se puede probar."""
    d = np.abs(np.asarray(error_base, dtype=float)) - np.abs(np.asarray(error_metodo, dtype=float))
    n = len(d)
    if n < 10 or np.allclose(d, d[0]):
        return None
    rezagos = rezagos_newey_west(n) if rezagos is None else rezagos
    # Dividir entre n - 1 y no entre n es la corrección de Harvey, Leybourne y Newbold con plazo de un día
    error_estandar = np.sqrt(varianza_de_largo_plazo(d, rezagos) / (n - 1))
    estadistico = d.mean() / error_estandar
    margen = stats.t.ppf(0.975, df=n - 1) * error_estandar
    return {"estadistico": float(estadistico), "p": float(2 * stats.t.sf(abs(estadistico), df=n - 1)),
            "mejora": float(d.mean()), "bajo": float(d.mean() - margen), "alto": float(d.mean() + margen), "rezagos": rezagos}


def holm(pvalores):
    """Corrección de Holm: cada valor p ajustado porque se hacen varias comparaciones a la vez."""
    orden = sorted(pvalores, key=pvalores.get)
    ajustados, maximo = {}, 0.0
    for i, clave in enumerate(orden):
        maximo = max(maximo, min(1.0, (len(orden) - i) * pvalores[clave]))
        ajustados[clave] = maximo
    return ajustados


def sumar_chronos(carpeta):
    """Suma a la comparación los modelos de Chronos-2 que estén en la carpeta (necesitan torch y
    chronos-forecasting): el grande con y sin el calendario, para ver si el calendario ayuda, y el chico."""
    from metodos_chronos import crear

    variantes = (("chronos2", "chronos-2", True, "Chronos-2 (Amazon) con calendario"),
                 ("chronos2_sin_calendario", "chronos-2", False, "Chronos-2 sin calendario"),
                 ("chronos2_chico", "chronos-2-small", True, "Chronos-2 chico con calendario"))
    for clave, sub, con_calendario, nombre in variantes:
        if (carpeta / sub / "model.safetensors").exists():
            METODOS[clave] = Metodo(nombre, crear(carpeta / sub, con_calendario, NIVELES), 7, "modelo fundacional")
    if not any(c.startswith("chronos2") for c in METODOS):
        sys.exit(f"No hay modelos de Chronos-2 en {carpeta} (se buscan chronos-2 y chronos-2-small, con su model.safetensors).")


def presas(x):
    return f"{x:,.0f}"


def porcentaje(x, signo=False):
    return f"{100 * x:+.1f} %" if signo else f"{100 * x:.1f} %"


def veredicto(prueba, p_ajustado):
    if prueba is None:
        return "-"
    if p_ajustado >= 0.05:
        return f"no se puede decir (p = {p_ajustado:.2f})"
    return f"{'sí, mejor' if prueba['estadistico'] > 0 else 'no, peor'} (p = {p_ajustado:.3f})"


def diferencia(prueba):
    """Cuántas presas menos se equivoca por día (negativo: más), con su intervalo del 95 %."""
    if prueba is None:
        return "-"
    return f"{prueba['mejora']:+.1f} (de {prueba['bajo']:+.1f} a {prueba['alto']:+.1f})"


def tabla(filas, alinear):
    anchos = [max(len(str(f[i])) for f in filas) for i in range(len(filas[0]))]
    lineas = []
    for k, fila in enumerate(filas):
        celdas = [str(c).ljust(a) if al == "<" else str(c).rjust(a) for c, a, al in zip(fila, anchos, alinear)]
        lineas.append("  ".join(celdas).rstrip())
        if k == 0:
            lineas.append("  ".join("-" * a for a in anchos))
    return lineas


def main():
    # En UTF-8 también cuando la salida va a un archivo (en Windows, si no, sale con otra codificación)
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    parser = argparse.ArgumentParser(description="Compara los métodos de pronóstico de presas por día.")
    parser.add_argument("serie", help="CSV con fecha, ventas y presas por día (el que escribe serie_desde_volcado.py)")
    parser.add_argument("--desde", type=date.fromisoformat, help="primer día del período de prueba")
    parser.add_argument("--fechas", help="CSV con más feriados o fechas especiales (fecha, nombre, tipo), sabidas de antemano")
    parser.add_argument("--metodos", help="solo estos métodos, separados por comas")
    parser.add_argument("--salida", help="carpeta donde guardar el informe y los pronósticos")
    parser.add_argument("--modelos", help="carpeta con los modelos de Chronos-2 (chronos-2 y chronos-2-small): los suma a la comparación")
    args = parser.parse_args()

    if args.modelos:
        sumar_chronos(Path(args.modelos))
    fechas, valores, cerrados = leer_serie(args.serie)
    claves = args.metodos.split(",") if args.metodos else list(METODOS)
    for c in claves:
        if c not in METODOS:
            sys.exit(f"No existe el método {c}. Hay: {', '.join(METODOS)}.")
    if BASE not in claves:
        claves.insert(0, BASE)
    calendario = Calendario(cargar_fechas(args.fechas) if args.fechas else None)
    desde = args.desde or fechas[0] + timedelta(days=DIAS_ANTES_DE_PROBAR)

    resultados = {}
    for nombre, ventana in ESCENARIOS:
        for c in claves:
            regs = pronosticar(c, fechas, valores, ventana, calendario)
            if any(r["fecha"] >= desde for r in regs):
                resultados[(nombre, c)] = regs
    comunes = claves_de_prueba(resultados, desde)
    if not comunes:
        sys.exit(f"No hay días para probar desde el {desde:%d/%m/%Y}: los datos llegan hasta el {fechas[-1]:%d/%m/%Y}.")
    de_manana = claves_de_manana(fechas, comunes)
    orden_clave = lambda r: (r["noche"], r["h"])  # noqa: E731
    prueba = {k: sorted((r for r in regs if (r["noche"], r["h"]) in comunes), key=orden_clave) for k, regs in resultados.items()}
    manana = {k: [r for r in regs if (r["noche"], r["h"]) in de_manana] for k, regs in prueba.items()}
    dias_prueba = sorted(r["fecha"] for r in manana[(ESCENARIOS[0][0], BASE)])

    informe = [
        "Comparación de métodos de pronóstico de las presas que se venden por día",
        f"Datos: {Path(args.serie).name}, {len(fechas)} días con ventas, del {fechas[0]:%d/%m/%Y} al {fechas[-1]:%d/%m/%Y}"
        + (f" ({len(cerrados)} días sin ventas no se pronostican)" if cerrados else ""),
        f"Prueba: {len(dias_prueba)} noches, pronosticando del {dias_prueba[0]:%d/%m/%Y} al {dias_prueba[-1]:%d/%m/%Y}; "
        "todos los métodos y escenarios sobre los mismos días.",
    ]
    especiales = [d for d in (fechas[0] + timedelta(days=i) for i in range((fechas[-1] - fechas[0]).days + 1)) if calendario.que_es(d)]
    if especiales:
        informe.append("Feriados y fechas especiales en los datos: " + ", ".join(
            f"{d:%d/%m/%Y} {calendario.nombre(d)} ({DIAS[d.weekday()]})" for d in especiales))
    sin_revisar = sorted({d.year for d in fechas} - set(ANIOS_REVISADOS))
    if sin_revisar:
        informe.append(f"OJO: los feriados de {', '.join(map(str, sin_revisar))} no se revisaron con los decretos de ese año.")
    informe.append("No están los feriados departamentales (falta la ciudad del local); se suman con --fechas.")

    resumen = []
    for nombre, ventana in ESCENARIOS:
        aqui = [c for c in claves if (nombre, c) in resultados]
        if BASE not in aqui:
            continue
        informe += ["", f"== Con {nombre} =="]
        errores = {c: np.array([r["punto"] - r["real"] for r in manana[(nombre, c)]]) for c in aqui}
        pruebas = {c: diebold_mariano(errores[BASE], errores[c]) for c in aqui if c != BASE}
        ajustados = holm({c: p["p"] for c, p in pruebas.items() if p is not None})
        orden = sorted(aqui, key=lambda c: medir(manana[(nombre, c)])["wape"])
        filas = [("Método", "Mañana: error medio", "Error %", "Sesgo", "7 días: error %", "Presas menos por día (IC 95 %)",
                  "¿Mejor que el promedio de 7 días?")]
        for c in orden:
            m, m7 = medir(manana[(nombre, c)]), medir(prueba[(nombre, c)])
            p = pruebas.get(c)
            filas.append((METODOS[c].nombre, f"{presas(m['mae'])} presas", porcentaje(m["wape"]), porcentaje(m["sesgo"], True),
                          porcentaje(m7["wape"]), "-" if c == BASE else diferencia(p),
                          "(es la base)" if c == BASE else veredicto(p, ajustados.get(c, 1.0))))
            resumen.append({"escenario": nombre, "metodo": c, "noches": m["n"], "error_medio": round(m["mae"], 2),
                            "error_pct": round(100 * m["wape"], 2), "sesgo_pct": round(100 * m["sesgo"], 2),
                            "error_pct_7_dias": round(100 * m7["wape"], 2),
                            "presas_menos": None if p is None else round(p["mejora"], 2),
                            "presas_menos_ic_bajo": None if p is None else round(p["bajo"], 2),
                            "presas_menos_ic_alto": None if p is None else round(p["alto"], 2),
                            "dm": None if p is None else round(p["estadistico"], 3), "rezagos": None if p is None else p["rezagos"],
                            "p": None if p is None else round(p["p"], 4), "p_holm": None if c not in ajustados else round(ajustados[c], 4)})
        informe += tabla(filas, "<>>>>><")
        if len(orden) > 1:
            # El mejor se elige mirando estos mismos días: ¿se distingue del segundo o puede ser azar?
            mejor, segundo = orden[0], orden[1]
            duelo = diebold_mariano(errores[segundo], errores[mejor])
            if duelo is None:
                informe.append(f"¿El primero se distingue del segundo? {METODOS[mejor].nombre} y {METODOS[segundo].nombre}: no se "
                               "puede probar (se equivocan igual todos los días o hay menos de 10 días).")
            else:
                informe.append(f"¿El primero se distingue del segundo? {METODOS[mejor].nombre} se equivoca {duelo['mejora']:.1f} presas "
                               f"menos por día que {METODOS[segundo].nombre} (de {duelo['bajo']:+.1f} a {duelo['alto']:+.1f}), "
                               f"p = {duelo['p']:.2f}: " + ("sí." if duelo["p"] < 0.05 else "no se puede decir."))
        faltan = [c for c in claves if c not in aqui]
        if faltan:
            informe.append("No pueden con esta historia: " + ", ".join(
                f"{METODOS[c].nombre} (necesita {METODOS[c].minimo_dias} días)" for c in faltan))

        # Rangos y cuánto preparar: sobre los días en que todos los que dan rango lo tienen
        con_rango = [c for c in aqui if any(r["cuantiles"] for r in manana[(nombre, c)])]
        sin_rango = [c for c in aqui if c not in con_rango]
        dias_rango = set.intersection(*({orden_clave(r) for r in manana[(nombre, c)] if r["cuantiles"]} for c in con_rango)) if con_rango else set()
        if dias_rango:
            informe.append(f"Rango y cuánto preparar, en los {len(dias_rango)} días en que todos estos métodos tienen rango:")
            filas = [("Método", "Rango 80 %: acierta", "Ancho", "Preparando lo pronosticado", "Con margen (nivel 0.7)")]
            for c in [c for c in orden if c in con_rango]:
                regs = [r for r in manana[(nombre, c)] if orden_clave(r) in dias_rango]
                rango, exacto, margen = medir_rango(regs), preparar(regs), preparar(regs, 0.7)
                filas.append((METODOS[c].nombre, f"{rango['aciertos']} de {rango['n']} ({porcentaje(rango['cobertura'])}, p = {rango['p']:.2f})",
                              f"{presas(rango['ancho'])} presas",
                              f"sobran {presas(exacto['sobra'])}, faltan {presas(exacto['falta'])} (faltó {exacto['dias_falta']} días)",
                              f"sobran {presas(margen['sobra'])}, faltan {presas(margen['falta'])} (faltó {margen['dias_falta']} días)"))
                fila = next(f for f in resumen if f["escenario"] == nombre and f["metodo"] == c)
                fila.update(rango_dias=rango["n"], rango_acierta_pct=round(100 * rango["cobertura"], 1), rango_p=round(rango["p"], 4),
                            rango_ancho=round(rango["ancho"], 1), sobra=round(exacto["sobra"], 1), falta=round(exacto["falta"], 1),
                            dias_falta=exacto["dias_falta"], sobra_margen=round(margen["sobra"], 1),
                            falta_margen=round(margen["falta"], 1), dias_falta_margen=margen["dias_falta"])
            informe += tabla(filas, "<>><<")
        if sin_rango:
            informe.append("Sin rango con esta historia (hacen falta 14 errores anteriores dentro de ella): "
                           + ", ".join(METODOS[c].nombre for c in sin_rango))
        mejor = orden[0]
        peores = sorted(manana[(nombre, mejor)], key=lambda r: -abs(r["punto"] - r["real"]))[:3]
        informe.append(f"Los días en que más se equivocó {METODOS[mejor].nombre}: " + ", ".join(
            f"{r['fecha']:%d/%m/%Y} ({DIAS[r['fecha'].weekday()]}{', ' + calendario.nombre(r['fecha']) if calendario.que_es(r['fecha']) else ''}):"
            f" vendió {presas(r['real'])}, pronosticó {presas(r['punto'])}" for r in peores))

    informe += ["", "== Error % de mañana según cuánta historia tiene cada método (los mismos días en todos) =="]
    filas = [("Método",) + tuple(n for n, _ in ESCENARIOS)]
    for c in claves:
        filas.append((METODOS[c].nombre,) + tuple(
            porcentaje(medir(manana[(n, c)])["wape"]) if (n, c) in manana else "no puede" for n, _ in ESCENARIOS))
    informe += tabla(filas, "<" + ">" * len(ESCENARIOS))
    rezagos = rezagos_newey_west(len(dias_prueba))
    informe += ["", "Mañana: el primer día que el local abrió después de cada noche. Error %: lo que se equivocó en total",
                "sobre lo que se vendió (WAPE). Sesgo: + pronostica de más.",
                "Presas menos por día: cuánto menos se equivoca mañana que el promedio de 7 días (negativo: más), con su",
                "intervalo del 95 % para esa comparación sola: puede no pasar por 0 aunque la última columna diga que no se",
                "puede decir, porque esa columna ya cuenta que se comparan varios métodos a la vez.",
                "¿Mejor que el promedio de 7 días?: prueba de Diebold-Mariano sobre el error de mañana, con la corrección de",
                f"Newey-West (el error de un día se parece al de los anteriores: mira {rezagos} días atrás), la de pocos datos y la",
                "de Holm (se comparan varios métodos a la vez). p < 0.05: si los dos fueran igual de buenos, una diferencia así",
                "saldría por azar menos de 5 veces de cada 100.",
                "Rango 80 %: debería acertar 8 de cada 10 días; su p dice si la diferencia con el 80 % puede ser azar (binomial,",
                "que supone días independientes: como los días se parecen entre sí, ese p es algo optimista).",
                "El error % premia pronosticar la mediana, que es lo que da un método con su propio rango (Chronos-2); los demás",
                "dan un promedio. Para decidir cuánto preparar, mirar la columna con margen (nivel 0.7).",
                "El mejor de cada tabla se elige con estos mismos días: su error es algo optimista. Hay que confirmarlo con datos nuevos."]

    print("\n".join(informe))
    if args.salida:
        carpeta = Path(args.salida)
        carpeta.mkdir(parents=True, exist_ok=True)
        (carpeta / "informe.txt").write_text("\n".join(informe) + "\n", encoding="utf-8")
        columnas = list(dict.fromkeys(k for fila in resumen for k in fila))
        with open(carpeta / "resumen.csv", "w", newline="", encoding="utf-8") as f:
            escritor = csv.DictWriter(f, fieldnames=columnas)
            escritor.writeheader()
            escritor.writerows(resumen)
        with open(carpeta / "pronosticos.csv", "w", newline="", encoding="utf-8") as f:
            escritor = csv.writer(f)
            escritor.writerow(["escenario", "metodo", "noche", "fecha", "plazo", "vendido", "pronostico", "p10", "p50", "p70", "p90"])
            for (nombre, c), regs in resultados.items():
                for r in regs:
                    q = r["cuantiles"] or {}
                    escritor.writerow([nombre, c, r["noche"].isoformat(), r["fecha"].isoformat(), r["h"], f"{r['real']:.0f}",
                                       f"{r['punto']:.1f}"] + [f"{q[n]:.1f}" if n in q else "" for n in NIVELES])
        print(f"\nGuardado en {carpeta}: informe.txt, resumen.csv y pronosticos.csv")


if __name__ == "__main__":
    main()
