"""El servicio de IA de la caja: la segunda opinión al cerrar.

Un bosque de aislamiento (Isolation Forest, Liu, Ting y Zhou, 2008) aprende cómo son los cierres de esta caja y,
al cerrar, dice si el nuevo es distinto a los habituales y qué se alejó más de lo habitual. Lo llama el sistema (PHP)
desde la misma PC, en 127.0.0.1:5001, sin internet:
    GET  /salud     ¿está prendido y entrenado?
    POST /entrenar  {"historico": [cierre, ...]}  (15 cierres como mínimo)
    POST /evaluar   un cierre -> {"status", "es_anomalia", "score_anomalia", "variable"}
Cada cierre llega con las variables de VARIABLES. El puntaje es el de Liu et al.: de 0 a 1; cuanto más alto, más
distinto a los demás. Un cierre es distinto si su puntaje pasa el percentil 95 de los puntajes de los cierres con los
que aprendió (es más raro que 19 de cada 20 de ellos). Ese corte salió de la evaluación de los controles de la caja
(evaluacion/evaluar_detectores.py), con un criterio escrito antes de ver los resultados: el que más descuadres ve con
el cajón cuadrado sin marcar más de 2 cierres normales por mes. Con los 89 días reales de 2025 y descuadres
simulados, la IA sola marca el 6.7 % de los cierres normales y ve el 19 % de esos descuadres (12.5 % que sin el
descuadre no habría marcado); con el corte de antes (el cierre más raro de lo aprendido), 2.0 % y 5.9 %, y con el 0.5
del artículo, 27.7 % y 52 %. Una regla simple (la variable más lejana, con el corte en lo más raro de lo aprendido)
ve más si lo aprendido está limpio (33.5 %), pero un solo cierre con un descuadre que nadie vio entre lo aprendido la
deja casi ciega (de 42.7 a 8.8 %) y el bosque no (de 30.4 a 37.3 %): por eso queda el bosque, que aprenderá solo
cada noche, sin que alguien revise cada cierre. Su puntaje no crece con el monto (pasado lo más grande que aprendió, un
faltante de Bs 20 y uno de Bs 40,000 dan lo mismo): cuánto falta lo dice la tolerancia de Configuración, que sigue
siendo el control del dinero; la IA es una segunda opinión.

Entrenar y opinar son funciones (entrenar_modelo, opiniones) que usan las rutas y también la evaluación de los
controles de la caja (evaluacion/evaluar_detectores.py): lo que se evalúa es lo que corre.
"""

import os

import joblib
import numpy as np
from flask import Flask, jsonify, request
from sklearn.ensemble import IsolationForest

app = Flask(__name__)
# Dónde se guarda el modelo entrenado (las pruebas usan otro archivo, para no tocar el de la caja)
MODELO = os.environ.get("IA_CAJA_MODELO") or os.path.join(os.path.dirname(os.path.abspath(__file__)), "modelo_caja.pkl")
MINIMO_CIERRES = 15
ARBOLES = 200

# Las variables de un cierre. Salen de lo vendido y de lo que pasó en el turno (no de lo que debía haber en el cajón)
VARIABLES = [
    "diferencia_relativa",   # lo que faltó (-) o sobró (+), dividido entre lo cobrado en efectivo
    "cantidad_tickets",      # cuántas ventas
    "ticket_promedio",       # lo vendido entre las ventas (Bs)
    "descuentos_bs",         # lo que se descontó (Bs)
    "anuladas",              # cuántas ventas se anularon
    "parte_qr",              # la parte de lo vendido que entró por QR (de 0 a 1)
    "salidas_bs",            # lo que se sacó del cajón durante el turno (Bs)
    "ventas_vs_pronostico",  # las presas vendidas entre lo más probable del pronóstico (1 si no se pudo comparar)
    "duracion_turno_horas",  # cuánto duró el turno
    "hora_cierre",           # a qué hora se cerró, contada desde el comienzo del día en que se abrió (00:30 del día siguiente = 24.5)
]


def vectorizar(cierre):
    return [float(cierre.get(v, 0) or 0) for v in VARIABLES]


def escala_robusta(columna):
    """La dispersión de una variable sin que la muevan los cierres raros: la desviación absoluta mediana (MAD)
    llevada a la escala de una desviación estándar. Si más de la mitad de los cierres tienen el mismo valor (casi
    siempre cuadra justo, casi nunca hay descuentos ni anuladas), la MAD es 0: entonces el rango intercuartil y, si
    también es 0, la desviación estándar, que mide en la unidad de la variable lo que varían los pocos cierres
    distintos (antes era 1 sin unidad, y un faltante de Bs 400 no se veía al lado de Bs 2 de descuento). 1 solo si la
    variable no cambió nunca. La desviación absoluta media, que también se usa cuando la MAD es 0, se probó y no se
    usa: con un solo valor distinto entre muchos iguales se achica como 1/n (la estándar, como 1/raíz de n), y un valor
    parecido saldría lejísimos; a cambio, un valor muy grande entre lo aprendido agranda más a la estándar."""
    columna = np.asarray(columna, dtype=float)
    mad = 1.4826 * np.median(np.abs(columna - np.median(columna)))
    if mad > 0:
        return float(mad)
    q1, q3 = np.percentile(columna, [25, 75])
    if q3 > q1:
        return float((q3 - q1) / 1.349)
    desviacion = float(np.std(columna))
    return desviacion if desviacion > 0 else 1.0


def corte_de(puntajes):
    """Desde qué puntaje un cierre es distinto, a partir de los puntajes de los cierres con los que aprendió: su
    percentil 95 (ver arriba por qué). Con el más raro de ellos, como antes, un solo cierre raro y legítimo subía el
    corte para siempre."""
    return float(np.quantile(puntajes, 0.95))


def entrenar_modelo(x, semilla=42):
    """El modelo aprendido de esos cierres (una fila por cierre, con las VARIABLES en orden): el bosque, el corte y,
    para decir qué hizo distinto a un cierre, la mediana y la dispersión de cada variable."""
    x = np.asarray(x, dtype=float)
    modelo = IsolationForest(n_estimators=ARBOLES, contamination="auto", random_state=semilla).fit(x)
    # score_samples es el puntaje de Liu et al. con el signo cambiado
    puntajes = -modelo.score_samples(x)
    return {"modelo": modelo, "variables": VARIABLES, "corte": corte_de(puntajes), "puntajes": puntajes.tolist(),
            "mediana": np.median(x, axis=0).tolist(), "escala": [escala_robusta(x[:, i]) for i in range(x.shape[1])],
            "cierres": len(x)}


def opiniones(guardado, filas):
    """Lo que dice el modelo de cada cierre (una fila por cierre, con sus VARIABLES en orden): el puntaje, si es
    distinto (pasa el corte) y lo que más lo alejó de lo habitual: la variable más lejos de su mediana, medida en su
    propia dispersión, con "+" si está por encima y "-" si está por debajo ("" si está justo en la mediana de todo)."""
    x = np.array(filas, dtype=float)
    puntajes = -guardado["modelo"].score_samples(x)
    z = (x - np.array(guardado["mediana"])) / np.array(guardado["escala"])
    respuesta = []
    for puntaje, fila in zip(puntajes, z):
        i = int(np.argmax(np.abs(fila)))
        variable = VARIABLES[i] + ("+" if fila[i] > 0 else "-") if abs(fila[i]) > 0 else ""
        respuesta.append((float(puntaje), float(puntaje) > guardado["corte"], variable))
    return respuesta


def opinion(guardado, valores):
    """Lo que dice el modelo de un cierre (ver opiniones)."""
    return opiniones(guardado, [valores])[0]


def cargar():
    """El modelo guardado, o None si no hay uno o si se entrenó con otras variables (hay que volver a entrenar)."""
    if not os.path.exists(MODELO):
        return None
    guardado = joblib.load(MODELO)
    if not isinstance(guardado, dict) or guardado.get("variables") != VARIABLES:
        return None
    return guardado


@app.route("/salud", methods=["GET"])
def salud():
    return jsonify({"status": True, "modelo_entrenado": cargar() is not None})


@app.route("/entrenar", methods=["POST"])
def entrenar():
    historico = (request.get_json(force=True, silent=True) or {}).get("historico", [])
    if len(historico) < MINIMO_CIERRES:
        return jsonify({"status": False, "msg": f"Se necesitan al menos {MINIMO_CIERRES} cierres para entrenar (hay {len(historico)})."}), 400
    joblib.dump(entrenar_modelo([vectorizar(c) for c in historico]), MODELO)
    return jsonify({"status": True, "msg": f"Modelo entrenado con {len(historico)} cierres.", "registros": len(historico)})


@app.route("/evaluar", methods=["POST"])
def evaluar():
    guardado = cargar()
    if guardado is None:
        return jsonify({"status": False, "msg": "El modelo todavía no está entrenado con estas variables."}), 400
    puntaje, distinto, variable = opinion(guardado, vectorizar(request.get_json(force=True, silent=True) or {}))
    return jsonify({"status": True, "es_anomalia": distinto, "score_anomalia": round(puntaje, 4), "variable": variable})


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5001)
