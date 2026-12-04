"""Chronos-2 (Amazon, 2025) para pronosticar las presas que se venden por día.

Es un modelo ya entrenado con muchísimas series de tiempo: pronostica una serie nueva sin entrenarse con ella
("zero-shot") y da su propio rango (cuantiles). Puede usar variables que se conocen de antemano, como el día de la
semana y los feriados. Se carga desde una carpeta local (sin internet) y corre en la CPU.

Necesita los paquetes torch y chronos-forecasting (evaluacion/requirements.txt), que no usa el resto del servicio: por
eso va en su propio archivo y se importa solo si se usa.
"""

import os
from datetime import timedelta
from pathlib import Path

import numpy as np

# Días que se le piden siempre al modelo. Con el calendario, el modelo mira juntos todos los días que se le piden:
# el pronóstico de mañana cambia si se piden 1 o 7 días. Pidiendo siempre los mismos, lo que da el servicio es lo
# mismo que se evaluó en la comparación (que pide 7 cada noche).
PLAZO = 7

_CARGADOS = {}


def cargar(carpeta):
    """El modelo de esa carpeta (se carga una sola vez, sin conectarse a internet)."""
    carpeta = str(Path(carpeta))
    if carpeta not in _CARGADOS:
        # Sin internet: la librería no consulta Hugging Face ni envía estadísticas de uso
        os.environ.setdefault("HF_HUB_OFFLINE", "1")
        os.environ.setdefault("HF_HUB_DISABLE_TELEMETRY", "1")
        from chronos import BaseChronosPipeline

        _CARGADOS[carpeta] = BaseChronosPipeline.from_pretrained(carpeta, device_map="cpu")
    return _CARGADOS[carpeta]


def _calendario_de(fechas, calendario):
    return {
        "dia_semana": [str(f.weekday()) for f in fechas],
        "feriado": [1.0 if calendario is not None and calendario.es_feriado(f) else 0.0 for f in fechas],
        "especial": [1.0 if calendario is not None and calendario.es_especial(f) else 0.0 for f in fechas],
    }


def crear(carpeta, con_calendario=True, niveles=(0.1, 0.5, 0.7, 0.9)):
    """Un método de pronóstico con el modelo de esa carpeta, con o sin el calendario como variable conocida."""

    def chronos2(historia, objetivos, calendario=None):
        import pandas as pd

        dias = [historia.primera + timedelta(days=i) for i in range(historia.dias_de_calendario())]
        horizonte = max(PLAZO, (max(objetivos) - historia.ultima).days)
        futuros = [historia.ultima + timedelta(days=k) for k in range(1, horizonte + 1)]
        # Un día que no abrió va vacío: el modelo sabe trabajar con valores que faltan
        contexto = pd.DataFrame({"id": "pollo", "timestamp": pd.to_datetime(dias),
                                 "target": [historia.por_fecha.get(d, np.nan) for d in dias]})
        futuro = None
        if con_calendario:
            contexto = contexto.assign(**_calendario_de(dias, calendario))
            futuro = pd.DataFrame({"id": "pollo", "timestamp": pd.to_datetime(futuros), **_calendario_de(futuros, calendario)})
        tabla = cargar(carpeta).predict_df(contexto, future_df=futuro, prediction_length=horizonte,
                                           quantile_levels=list(niveles), id_column="id", timestamp_column="timestamp",
                                           target="target")
        por_dia = {pd.Timestamp(t).date(): i for i, t in enumerate(tabla["timestamp"])}
        filas = [por_dia[f] for f in objetivos]
        return {n: tabla[str(n)].to_numpy(dtype=float)[filas] for n in niveles}

    return chronos2
