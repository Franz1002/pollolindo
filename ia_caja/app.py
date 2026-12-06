"""El servicio de IA de la caja: la segunda opinión al cerrar.

Un bosque de aislamiento (Isolation Forest, Liu, Ting y Zhou, 2008) aprende cómo son los cierres de esta caja y,
al cerrar, dice si el nuevo es distinto a los habituales y qué se alejó más de lo habitual. Lo llama el sistema (PHP)
desde la misma PC, en 127.0.0.1:5001, sin internet:
    GET  /salud     ¿está prendido y entrenado? (y con cuántos cierres aprendió, y cuándo)
    POST /entrenar  {"historico": [cierre, ...]}  (15 cierres como mínimo)
    POST /evaluar   un cierre -> {"status", "es_anomalia", "score_anomalia", "variable"}
Arranca solo al iniciar sesión en Windows (la tarea "Chicken Lindo - IA de la caja", que crea
herramientas/programar_ia_caja.ps1, lo corre con pythonw: sin ventana) y aprende cada mañana: la tarea del pronóstico
le manda los cierres hasta la noche anterior (IACaja::aprender, en PHP). Solo atiende pedidos hechos a esta PC por su
nombre (127.0.0.1 o localhost) y, para entrenar u opinar, en JSON: así una página web abierta en el navegador de la PC
no le puede enseñar datos inventados.
Cada cierre llega con las variables de VARIABLES. El puntaje es el de Liu et al.: de 0 a 1; cuanto más alto, más
distinto a los demás. Un cierre es distinto si su puntaje pasa el percentil 95 de los puntajes de los cierres con los
que aprendió (es más raro que 19 de cada 20 de ellos). Ese corte salió de la evaluación de los controles de la caja
(evaluacion/evaluar_detectores.py), con un criterio escrito antes de ver los resultados: el que más descuadres ve con
el cajón cuadrado sin marcar más de 2 cierres normales por mes. Con los 89 días reales de 2025 y descuadres
simulados, la IA sola marca el 6.7 % de los cierres normales y ve el 19 % de esos descuadres (12.5 % que sin el
descuadre no habría marcado); con el corte de antes (el cierre más raro de lo aprendido), 2.0 % y 5.9 %, y con el 0.5
del artículo, 27.7 % y 52 %. Una regla simple (la variable más lejana, con el corte en lo más raro de lo aprendido)
ve más si lo aprendido está limpio (33.5 %), pero un solo cierre con un descuadre que nadie vio entre lo aprendido la
deja casi ciega (de 42.7 a 8.8 %) y el bosque no (de 30.4 a 37.3 %): por eso queda el bosque, que aprende solo
cada mañana, sin que alguien revise cada cierre. Su puntaje no crece con el monto (pasado lo más grande que aprendió, un
faltante de Bs 20 y uno de Bs 40,000 dan lo mismo): cuánto falta lo dice la tolerancia de Configuración, que sigue
siendo el control del dinero; la IA es una segunda opinión.

Entrenar y opinar son funciones (entrenar_modelo, opiniones) que usan las rutas y también la evaluación de los
controles de la caja (evaluacion/evaluar_detectores.py): lo que se evalúa es lo que corre.
"""

import io
import os
import sys
import tempfile
import time
from datetime import datetime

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
    """El modelo guardado, o None si no hay uno, si no se puede leer o si se entrenó con otras variables (hay que
    volver a entrenar). Si justo lo están reemplazando (guardar), Windows no deja abrirlo un instante: lo intenta de
    nuevo unas veces antes de darse por vencido. Lee el archivo entero de una vez y lo arma en memoria: así lo tiene
    abierto solo lo que tarda en leerlo, y no mientras lo arma (mientras está abierto, guardar no puede reemplazarlo)."""
    if not os.path.exists(MODELO):
        return None
    for intento in range(8):
        try:
            with open(MODELO, "rb") as archivo:
                contenido = archivo.read()
            guardado = joblib.load(io.BytesIO(contenido))
            break
        except Exception:
            if intento == 7:
                return None
            time.sleep(0.05)
    if not isinstance(guardado, dict) or guardado.get("variables") != VARIABLES:
        return None
    return guardado


def guardar(guardado):
    """Guarda el modelo sin que nadie lo lea a medio escribir: primero en un archivo aparte y después lo pone en su
    lugar de una vez. Si justo en ese momento alguien lo está leyendo (Windows no deja reemplazar un archivo abierto),
    lo intenta de nuevo un rato."""
    descriptor, nuevo = tempfile.mkstemp(dir=os.path.dirname(os.path.abspath(MODELO)), suffix=".nuevo")
    os.close(descriptor)
    try:
        joblib.dump(guardado, nuevo)
        for intento in range(20):
            try:
                os.replace(nuevo, MODELO)
                return
            except PermissionError:
                if intento == 19:
                    raise
                time.sleep(0.25)
    finally:
        if os.path.exists(nuevo):
            os.remove(nuevo)


@app.before_request
def solo_esta_pc():
    """Solo pedidos hechos a esta PC por su nombre. Una página web puede hacer que el navegador llame aquí con otro
    nombre que apunte a 127.0.0.1 (DNS rebinding): ese nombre llega en la cabecera Host, y se rechaza."""
    nombre = request.host.rsplit(":", 1)[0].lower() if request.host.count(":") <= 1 else ""
    if nombre not in ("127.0.0.1", "localhost"):
        return jsonify({"status": False, "msg": "Este servicio solo atiende a esta PC."}), 403
    return None


def datos_del_pedido():
    """El cuerpo de un pedido, solo si viene como JSON (Content-Type: application/json, como lo manda el sistema): una
    página web no puede mandar eso a otro sitio sin que el navegador pregunte antes, y este servicio no responde esa
    pregunta. None si no es JSON; {} si no es un objeto."""
    if not request.is_json:
        return None
    datos = request.get_json(silent=True)
    return datos if isinstance(datos, dict) else {}


@app.route("/salud", methods=["GET"])
def salud():
    guardado = cargar()
    return jsonify({"status": True, "modelo_entrenado": guardado is not None,
                    "cierres": guardado.get("cierres", 0) if guardado else 0,
                    "fecha": guardado.get("fecha", "") if guardado else ""})


NO_ES_JSON = {"status": False, "msg": "El pedido tiene que venir en JSON, como lo manda el sistema."}
MAL_ARMADO = {"status": False, "msg": "Los cierres no vienen como los manda el sistema."}


@app.route("/entrenar", methods=["POST"])
def entrenar():
    datos = datos_del_pedido()
    if datos is None:
        return jsonify(NO_ES_JSON), 415
    historico = datos.get("historico", [])
    if not isinstance(historico, list) or not all(isinstance(c, dict) for c in historico):
        return jsonify(MAL_ARMADO), 400
    if len(historico) < MINIMO_CIERRES:
        return jsonify({"status": False, "msg": f"Se necesitan al menos {MINIMO_CIERRES} cierres para entrenar (hay {len(historico)})."}), 400
    try:
        filas = [vectorizar(c) for c in historico]
    except (TypeError, ValueError):
        return jsonify(MAL_ARMADO), 400
    guardado = entrenar_modelo(filas)
    guardado["fecha"] = datetime.now().isoformat(sep=" ", timespec="seconds")
    try:
        guardar(guardado)
    except Exception as error:  # noqa: BLE001 (disco lleno, sin permiso, el archivo bloqueado después de esperar...)
        # En JSON, para que el sistema lo anote tal cual (Inicio y Reportes lo muestran) y no como "no responde"; el
        # detalle, al registro del servicio
        print(f"{datetime.now().isoformat(sep=' ', timespec='seconds')} no se pudo guardar el modelo: {error!r}", flush=True)
        return jsonify({"status": False, "msg": "Aprendió, pero no pudo guardar lo aprendido en el disco (el detalle está en ia_caja\\servicio.log)."}), 500
    return jsonify({"status": True, "msg": f"Modelo entrenado con {len(historico)} cierres.", "registros": len(historico)})


@app.route("/evaluar", methods=["POST"])
def evaluar():
    datos = datos_del_pedido()
    if datos is None:
        return jsonify(NO_ES_JSON), 415
    guardado = cargar()
    if guardado is None:
        return jsonify({"status": False, "msg": "El modelo todavía no está entrenado con estas variables."}), 400
    try:
        cierre = vectorizar(datos)
    except (TypeError, ValueError):
        return jsonify(MAL_ARMADO), 400
    puntaje, distinto, variable = opinion(guardado, cierre)
    return jsonify({"status": True, "es_anomalia": distinto, "score_anomalia": round(puntaje, 4), "variable": variable})


def registro_sin_consola():
    """Con pythonw (la tarea de Windows que lo arranca, sin ventana) no hay consola: lo que escribe el servicio (cada
    pedido y los errores) va a un archivo, servicio.log junto a este (o el de IA_CAJA_REGISTRO). Al arrancar, si pasa
    de 1 MB se guarda como servicio.log.1 y empieza otro. Si no se puede (otro programa lo tiene abierto), sigue
    escribiendo en el mismo; si ni siquiera se puede abrir, el servicio anda igual, sin registro: un registro nunca
    lo deja sin arrancar. Devuelve el archivo, None si hay consola o "" si quedó sin registro."""
    if sys.stdout is not None and sys.stderr is not None:
        return None
    ruta = os.environ.get("IA_CAJA_REGISTRO") or os.path.join(os.path.dirname(os.path.abspath(__file__)), "servicio.log")
    try:
        if os.path.isfile(ruta) and os.path.getsize(ruta) > 1_000_000:
            os.replace(ruta, ruta + ".1")
    except OSError:
        pass
    try:
        archivo = open(ruta, "a", encoding="utf-8", buffering=1)
    except OSError:
        archivo, ruta = open(os.devnull, "w", encoding="utf-8"), ""
    sys.stdout = sys.stderr = archivo
    return ruta


if __name__ == "__main__":
    import argparse

    registro_sin_consola()
    opciones = argparse.ArgumentParser(description="El servicio de IA de la caja, solo para esta PC (127.0.0.1).")
    opciones.add_argument("--puerto", type=int, default=5001, help="el de url_servicio_ia en config.local.php (5001)")
    puerto = opciones.parse_args().puerto
    if not 1 <= puerto <= 65535:
        opciones.error("el puerto va de 1 a 65535")
    ahora = datetime.now().isoformat(sep=" ", timespec="seconds")
    print(f"{ahora} servicio de IA de la caja en 127.0.0.1:{puerto}", flush=True)
    app.run(host="127.0.0.1", port=puerto)
