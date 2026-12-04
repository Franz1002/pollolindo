"""Métodos para pronosticar las presas de pollo que se venden por día.

Cada método recibe la historia hasta la noche anterior (los días que el local abrió, con sus presas), las
fechas que hay que pronosticar y el calendario, y devuelve un número por fecha. Un método que sabe dar
su propio rango devuelve en cambio un diccionario {nivel: números}, por ejemplo {0.1: ..., 0.5: ..., 0.9: ...}.
Los compara evaluacion/comparar_metodos.py; el que gane es el que usará el servicio.
"""

from dataclasses import dataclass
from datetime import timedelta
from typing import Callable

import numpy as np


class Historia:
    """Las presas vendidas por día hasta una fecha (solo los días que el local abrió), en orden."""

    def __init__(self, fechas, presas):
        if len(fechas) == 0:
            raise ValueError("La historia está vacía.")
        self.fechas = list(fechas)
        self.presas = np.asarray(presas, dtype=float)
        if any(b <= a for a, b in zip(self.fechas, self.fechas[1:])):
            raise ValueError("Las fechas de la historia tienen que ir en orden y sin repetirse.")
        self.por_fecha = dict(zip(self.fechas, self.presas))
        self.primera = self.fechas[0]
        self.ultima = self.fechas[-1]

    def __len__(self):
        return len(self.fechas)

    def dias_de_calendario(self):
        """Cuántos días de calendario cubre, contando los que el local no abrió."""
        return (self.ultima - self.primera).days + 1

    def recortar(self, dias):
        """La misma historia con solo sus últimos `dias` días de calendario."""
        desde = self.ultima - timedelta(days=dias - 1)
        i = next(i for i, f in enumerate(self.fechas) if f >= desde)
        return Historia(self.fechas[i:], self.presas[i:])

    def ultimos(self, dias):
        """Las presas de los últimos `dias` días de calendario (de los que abrió)."""
        return self.recortar(dias).presas

    def mismo_dia(self, fecha, cuantos):
        """Las presas de los `cuantos` días más recientes con el mismo día de la semana que `fecha`
        que ya están en la historia, del más reciente al más antiguo."""
        anterior = fecha - timedelta(days=7)
        while anterior > self.ultima:
            anterior -= timedelta(days=7)
        valores = []
        while anterior >= self.primera and len(valores) < cuantos:
            if anterior in self.por_fecha:
                valores.append(self.por_fecha[anterior])
            anterior -= timedelta(days=7)
        return np.array(valores)


# ---------------------------------------------------------------- Reglas simples

def semana_pasada(historia, objetivos, calendario=None):
    """Lo que se vendió el mismo día de la semana pasada (o el más reciente que haya)."""
    return np.array([_o_promedio(historia, historia.mismo_dia(f, 1)) for f in objetivos])


def promedio_7_dias(historia, objetivos, calendario=None):
    """El promedio de las ventas de los últimos 7 días (de los que abrió). Es la idea de "Alcanza para" de Inicio,
    que divide entre 7 días de calendario todo lo que salió (ventas y salidas sin venta)."""
    return np.full(len(objetivos), historia.ultimos(7).mean())


def mismo_dia_4_semanas(historia, objetivos, calendario=None):
    """El promedio del mismo día de la semana en las últimas 4 semanas (o en las que haya)."""
    return np.array([_o_promedio(historia, historia.mismo_dia(f, 4)) for f in objetivos])


def _o_promedio(historia, valores):
    # Si ese día de la semana nunca abrió, el promedio de los últimos 7 días
    return valores.mean() if len(valores) else historia.ultimos(7).mean()


# ---------------------------------------------------------------- Métodos estadísticos clásicos

def factores_por_dia(historia, semanas=8):
    """Cuánto vende cada día de la semana respecto del promedio (1.3 = un 30 % más), con las últimas `semanas`
    semanas. Cada factor se acerca a 1 solo lo que justifica el ruido (Bayes empírico, la idea de James y Stein):
    si los días de la semana venden parejo y bien distinto entre sí, casi no se tocan; con pocas semanas y ventas
    muy variables, se acercan a 1 para que una venta rara no los mueva demasiado."""
    ventana = historia.recortar(semanas * 7)
    media = ventana.presas.mean()
    if not media > 0:
        return np.ones(7)
    relativos = ventana.presas / media
    dias = np.array([f.weekday() for f in ventana.fechas])
    grupos = [relativos[dias == d] for d in range(7)]
    n = np.array([len(g) for g in grupos])
    crudos = np.array([g.mean() if len(g) else 1.0 for g in grupos])
    usados = n > 0
    libres = int((n[usados] - 1).sum())
    # El ruido: cuánto varía un mismo día de la semana de una semana a otra
    ruido = sum(((g - g.mean()) ** 2).sum() for g in grupos if len(g)) / libres if libres > 0 else 0.0
    # Lo que de verdad cambia de un día de la semana a otro, sin lo que se explica por el ruido
    entre = max(0.0, np.var(crudos[usados], ddof=1) - np.mean(ruido / n[usados])) if usados.sum() > 1 else 0.0
    peso = np.zeros(7)
    if entre > 0:
        peso[usados] = entre / (entre + ruido / n[usados])
    factores = 1.0 + peso * (crudos - 1.0)
    return factores / factores.mean()


def indice_por_dia(historia, objetivos, calendario=None, dias_nivel=14):
    """Descomposición clásica: el nivel de las últimas dos semanas, sin el efecto del día de la
    semana, por el factor del día que se pronostica."""
    factores = factores_por_dia(historia)
    reciente = historia.recortar(dias_nivel)
    nivel = np.mean([v / factores[f.weekday()] for f, v in zip(reciente.fechas, reciente.presas)])
    return np.array([nivel * factores[f.weekday()] for f in objetivos])


def _serie_diaria(historia):
    """Las presas de cada día de calendario, de la primera fecha a la última, qué días abrió y qué día
    de la semana es cada uno. Un día que no abrió toma el promedio de su día de la semana (solo para el
    suavizado: nunca se evalúa)."""
    n = historia.dias_de_calendario()
    y = np.full(n, np.nan)
    dias = np.array([(historia.primera + timedelta(days=i)).weekday() for i in range(n)])
    for f, v in zip(historia.fechas, historia.presas):
        y[(f - historia.primera).days] = v
    abierto = ~np.isnan(y)
    for d in range(7):
        faltan = ~abierto & (dias == d)
        if faltan.any():
            del_dia = y[abierto & (dias == d)]
            y[faltan] = del_dia.mean() if len(del_dia) else np.nanmean(y)
    return y, abierto, dias


def _suavizar(y, abierto, dias, alfa, gamma):
    """Holt-Winters con estacionalidad semanal multiplicativa y sin tendencia. Devuelve el nivel y los
    factores de cada día de la semana al final, y el error absoluto medio de pronosticar cada día con lo
    del anterior (desde la tercera semana, cuando el arranque ya no pesa; None si son menos de 7)."""
    nivel = y[:7].mean()
    factores = np.ones(7)
    for d in range(7):
        relativos = [y[i] / y[(i // 7) * 7:(i // 7) * 7 + 7].mean() for i in range(min(14, len(y))) if dias[i] == d]
        factores[d] = np.mean(relativos) if relativos else 1.0
    errores = []
    for t in range(len(y)):
        d = dias[t]
        if t >= 14 and abierto[t]:
            errores.append(abs(y[t] - nivel * factores[d]))
        nuevo = alfa * y[t] / factores[d] + (1 - alfa) * nivel
        if nuevo > 0:
            nivel = nuevo
            factores[d] = gamma * y[t] / nivel + (1 - gamma) * factores[d]
    return nivel, factores, (np.mean(errores) if len(errores) >= 7 else None)


# Los valores que se prueban para elegir cuánto pesa lo último (alfa: el nivel; gamma: los días de la semana)
ALFAS = (0.05, 0.1, 0.2, 0.3, 0.5, 0.7)
GAMMAS = (0.05, 0.1, 0.2, 0.3)


def holt_winters(historia, objetivos, calendario=None):
    """Suavizamiento exponencial con estacionalidad semanal (Holt-Winters multiplicativo, sin
    tendencia). Elige alfa y gamma con el menor error de un día para el otro dentro de la historia; con
    menos de tres semanas usa alfa 0.2 y gamma 0.1."""
    y, abierto, dias = _serie_diaria(historia)
    mejor = None
    for alfa in ALFAS:
        for gamma in GAMMAS:
            nivel, factores, error = _suavizar(y, abierto, dias, alfa, gamma)
            if error is not None and (mejor is None or error < mejor[0]):
                mejor = (error, nivel, factores)
    if mejor is None:
        nivel, factores, _ = _suavizar(y, abierto, dias, 0.2, 0.1)
    else:
        _, nivel, factores = mejor
    return np.array([nivel * factores[f.weekday()] for f in objetivos])


# ---------------------------------------------------------------- Aprendizaje automático con calendario

def _resumen_diario(historia):
    """Para cada día de calendario de la historia: las presas (nan si no abrió), el promedio de los
    últimos 7 y 28 días hasta ese día, y lo último que se vendió el mismo día de la semana hasta ese día."""
    n = historia.dias_de_calendario()
    y = np.full(n, np.nan)
    for f, v in zip(historia.fechas, historia.presas):
        y[(f - historia.primera).days] = v
    abierto = ~np.isnan(y)
    suma = np.concatenate([[0.0], np.cumsum(np.where(abierto, y, 0.0))])
    cuenta = np.concatenate([[0], np.cumsum(abierto)])

    def promedio(dias):
        hasta = np.arange(n) + 1
        desde = np.maximum(hasta - dias, 0)
        c = cuenta[hasta] - cuenta[desde]
        return np.where(c > 0, (suma[hasta] - suma[desde]) / np.maximum(c, 1), np.nan)

    ultimo_mismo = np.full(n, np.nan)
    for j in range(n):
        ultimo_mismo[j] = y[j] if abierto[j] else (ultimo_mismo[j - 7] if j >= 7 else np.nan)
    return y, promedio(7), promedio(28), ultimo_mismo


def _variables(historia, resumen, noche, objetivo, calendario):
    """Lo que se sabe la noche `noche` (índice del día) para pronosticar `objetivo`, todo relativo al
    nivel de las 4 semanas anteriores (así sirve igual con ventas más altas o más bajas)."""
    _, nivel_7, nivel_28, ultimo_mismo = resumen
    s = (objetivo - historia.primera).days
    h = s - noche
    j = s - 7 * -(-h // 7)  # el mismo día de la semana más reciente que ya pasó esa noche
    mismo = ultimo_mismo[j] if j >= 0 and not np.isnan(ultimo_mismo[j]) else nivel_28[noche]
    return [
        objetivo.weekday(),
        h,
        1.0 if calendario is not None and calendario.es_feriado(objetivo) else 0.0,
        1.0 if calendario is not None and calendario.es_especial(objetivo) else 0.0,
        nivel_7[noche] / nivel_28[noche],
        mismo / nivel_28[noche],
    ]


def gbm_calendario(historia, objetivos, calendario=None, horizonte=7):
    """Gradient boosting (árboles de decisión en serie) con el día de la semana, los feriados, las
    fechas especiales y lo último que se vendió. Se entrena con la misma historia: cada noche pasada con
    4 semanas antes es un ejemplo por cada uno de los 7 días siguientes que el local abrió."""
    from sklearn.ensemble import HistGradientBoostingRegressor

    horizonte = max(horizonte, (max(objetivos) - historia.ultima).days)  # aprende hasta el día más lejano que se pide
    resumen = _resumen_diario(historia)
    y, _, nivel_28, _ = resumen
    filas, metas = [], []
    for noche in range(27, len(y) - 1):
        if not nivel_28[noche] > 0:
            continue
        for h in range(1, horizonte + 1):
            s = noche + h
            if s < len(y) and not np.isnan(y[s]):
                objetivo = historia.primera + timedelta(days=s)
                filas.append(_variables(historia, resumen, noche, objetivo, calendario))
                metas.append(y[s] / nivel_28[noche])
    # Error cuadrático: con el error absoluto el modelo se estanca y no aprende ni una semana perfecta
    modelo = HistGradientBoostingRegressor(
        loss="squared_error", learning_rate=0.05, max_iter=150, max_leaf_nodes=8, min_samples_leaf=15,
        l2_regularization=1.0, categorical_features=[True, False, False, False, False, False], random_state=0)
    modelo.fit(np.array(filas), np.array(metas))
    noche = len(y) - 1
    x = np.array([_variables(historia, resumen, noche, f, calendario) for f in objetivos])
    return modelo.predict(x) * nivel_28[noche]


# ---------------------------------------------------------------- Lista de métodos

@dataclass(frozen=True)
class Metodo:
    nombre: str
    funcion: Callable
    minimo_dias: int  # días de calendario de historia que necesita
    familia: str


METODOS = {
    "semana_pasada": Metodo("Lo mismo que la semana pasada", semana_pasada, 7, "regla simple"),
    "promedio_7_dias": Metodo("Promedio de los últimos 7 días (la idea de Inicio)", promedio_7_dias, 7, "regla simple"),
    "mismo_dia_4_semanas": Metodo("Mismo día de la semana, últimas 4 semanas", mismo_dia_4_semanas, 7, "regla simple"),
    "indice_por_dia": Metodo("Nivel reciente por factor del día de la semana", indice_por_dia, 14, "estadístico"),
    "holt_winters": Metodo("Holt-Winters (suavizamiento exponencial semanal)", holt_winters, 14, "estadístico"),
    "gbm_calendario": Metodo("Gradient boosting con calendario", gbm_calendario, 42, "aprendizaje automático"),
}
