"""El servicio de IA de la caja: la segunda opinión al cerrar.

Un bosque de aislamiento (Isolation Forest, Liu, Ting y Zhou, 2008) aprende cómo son los cierres de esta caja y,
al cerrar, dice si el nuevo es distinto a los habituales y qué lo hizo distinto. Lo llama el sistema (PHP) desde la
misma PC, en 127.0.0.1:5001, sin internet:
    GET  /salud     ¿está prendido y entrenado?
    POST /entrenar  {"historico": [cierre, ...]}  (15 cierres como mínimo)
    POST /evaluar   un cierre -> {"status", "es_anomalia", "score_anomalia", "variable"}
Cada cierre llega con las variables de VARIABLES. El puntaje es el de Liu et al.: de 0 a 1; cuanto más alto, más
distinto a los demás. Un cierre es distinto si es más raro que todos los cierres con los que aprendió el modelo.
Medido con cierres simulados (10 variables, de 15 a 250 cierres): con el corte 0.5 del artículo se marcaban de 32 a
75 % de los cierres normales, y con el 8 % de los cierres de antes, de 12 a 25 %; con este corte, de 0.5 a 9 %. La
tolerancia de Configuración sigue siendo el control del dinero: la IA es una segunda opinión y no debe molestar.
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
    llevada a la escala de una desviación estándar; si no varía, el rango intercuartil o 1."""
    mad = 1.4826 * np.median(np.abs(columna - np.median(columna)))
    if mad > 0:
        return float(mad)
    q1, q3 = np.percentile(columna, [25, 75])
    return float((q3 - q1) / 1.349) if q3 > q1 else 1.0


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
    x = np.array([vectorizar(c) for c in historico])
    modelo = IsolationForest(n_estimators=200, contamination="auto", random_state=42).fit(x)
    # El corte: el puntaje del cierre más raro de los que aprendió
    corte = float(np.max(-modelo.score_samples(x)))
    joblib.dump({"modelo": modelo, "variables": VARIABLES, "corte": corte, "mediana": np.median(x, axis=0).tolist(),
                 "escala": [escala_robusta(x[:, i]) for i in range(x.shape[1])], "cierres": len(historico)}, MODELO)
    return jsonify({"status": True, "msg": f"Modelo entrenado con {len(historico)} cierres.", "registros": len(historico)})


@app.route("/evaluar", methods=["POST"])
def evaluar():
    guardado = cargar()
    if guardado is None:
        return jsonify({"status": False, "msg": "El modelo todavía no está entrenado con estas variables."}), 400
    x = np.array([vectorizar(request.get_json(force=True, silent=True) or {})])
    # score_samples es el puntaje de Liu et al. con el signo cambiado
    puntaje = float(-guardado["modelo"].score_samples(x)[0])
    # Lo que más lo alejó de lo habitual: la variable más lejos de su mediana, medida en su propia dispersión
    z = (x[0] - np.array(guardado["mediana"])) / np.array(guardado["escala"])
    i = int(np.argmax(np.abs(z)))
    return jsonify({
        "status": True,
        "es_anomalia": puntaje > guardado["corte"],
        "score_anomalia": round(puntaje, 4),
        "variable": VARIABLES[i] + ("+" if z[i] > 0 else "-") if abs(z[i]) > 0 else "",
    })


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5001)
