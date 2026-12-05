"""Un cierre de caja por día, a partir de las ventas de un volcado, para evaluar los controles de la caja.

Lee las tablas venta, detalle_venta, ticket y menu de un archivo .sql de phpMyAdmin o de mysqldump (no lee
personas) y escribe un CSV con una fila por día que el local vendió: lo que el sistema anota de un cierre y sale de
las ventas: cuántas ventas, lo vendido (Bs), las presas de pollo, los descuentos en Bs (lo que sumaban los productos
menos lo cobrado, en las ventas con descuento, como el arqueo) y la hora de la primera y de la última venta. Las
ventas anuladas no cuentan, como en el sistema; si el volcado es de la versión 2, también dice cuántas se anularon y
cuánto entró por QR. Lo que el volcado no tiene queda vacío y lo simula evaluar_detectores.py, que lo dice.

Lee el volcado con lo mismo que serie_desde_volcado.py (las mismas presas de cada producto y los mismos controles: no
escribe nada si un producto vendido no tiene sus presas o si el volcado mezcla dos copias de la base). Tampoco si falta
la tabla ticket (sin ella no se saben los descuentos) o si repite un ticket o da dos tickets a una venta. Con un
volcado de la versión 2, las presas de cada producto son las de la carta del volcado (las de ese momento, no las del
día de cada venta).

Uso:
  python cierres_desde_volcado.py <volcado.sql> --salida <cierres.csv> [--base <nombre>]
         [--desde AAAA-MM-DD] [--hasta AAAA-MM-DD] [--carta <02_datos_iniciales.sql>] [--presas "Nombre=N" ...]
"""

import argparse
import csv
import hashlib
import sys
from collections import Counter, defaultdict
from datetime import date, datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
sys.path.insert(0, str(Path(__file__).resolve().parent))
from calendario import DIAS  # noqa: E402
from serie_desde_volcado import (CARTA, leer_tablas, normalizar, numeros_repetidos, presas_de_cada_producto,  # noqa: E402
                                 presas_de_la_carta)

COLUMNAS = ["fecha", "dia", "ventas", "bs", "presas", "descuentos_bs", "primera", "ultima", "anuladas", "qr_bs"]


def tickets_repetidos(tablas):
    """Los números de ticket que se repiten y las ventas con más de un ticket: el descuento de una venta sale de su
    ticket, así que un volcado así no se puede leer."""
    tickets = Counter(t.get("id_ticket") for t in tablas["ticket"] if t.get("id_ticket") is not None)
    ventas = Counter(t.get("venta_id") for t in tablas["ticket"] if t.get("venta_id") is not None)
    return ([n for n, k in sorted(tickets.items()) if k > 1], [n for n, k in sorted(ventas.items()) if k > 1])


def cierres_por_dia(tablas, presas, desde=None, hasta=None, a_mano=None):
    """Los datos del cierre de cada día con ventas, los productos vendidos {(nombre, presas o None): unidades} y
    cuántas ventas quedaron fuera del período."""
    a_mano = a_mano or {}
    nombres = {int(p["id_menu"]): p["nombre_menu"] for p in tablas["menu"]}
    con_estado = bool(tablas["venta"]) and "estado" in tablas["venta"][0]
    con_qr = bool(tablas["venta"]) and "metodo_pago" in tablas["venta"][0]
    descuento = {int(t["venta_id"]): float(t["descuento"] or 0) for t in tablas["ticket"] if t.get("venta_id") is not None}
    dias = defaultdict(lambda: {"ventas": 0, "bs": 0.0, "presas": 0, "descuentos_bs": 0.0, "horas": [], "anuladas": 0, "qr_bs": 0.0})
    vigentes, fuera = {}, 0
    for v in tablas["venta"]:
        if not v["fecha_venta"]:
            raise ValueError(f"La venta {v['id_venta']} no tiene fecha.")
        momento = datetime.fromisoformat(v["fecha_venta"])
        dia = momento.date()
        if (desde and dia < desde) or (hasta and dia > hasta):
            fuera += 1
            continue
        if con_estado and (v.get("estado") or "").lower() == "anulada":
            dias[dia]["anuladas"] += 1
            continue
        total = float(v["total_venta"] or 0)
        vigentes[int(v["id_venta"])] = (dia, total)
        cierre = dias[dia]
        cierre["ventas"] += 1
        cierre["bs"] += total
        cierre["horas"].append(momento.time())
        if con_qr:
            metodo = (v.get("metodo_pago") or "").lower()
            cierre["qr_bs"] += total if metodo == "qr" else float(v.get("monto_qr") or 0) if metodo == "mixto" else 0.0
    productos, suma = defaultdict(int), defaultdict(float)
    for d in tablas["detalle_venta"]:
        if d["venta_id"] is None or int(d["venta_id"]) not in vigentes:
            continue
        id_venta = int(d["venta_id"])
        id_menu = int(d["menu_id"]) if d["menu_id"] is not None else None
        nombre = nombres.get(id_menu) or f"producto {d['menu_id']}"
        cuantas = presas.get(id_menu) if id_menu in nombres else a_mano.get(normalizar(nombre))
        cantidad = int(d["cantidad"] or 0)
        productos[(nombre, cuantas)] += cantidad
        dias[vigentes[id_venta][0]]["presas"] += cantidad * (cuantas or 0)
        suma[id_venta] += float(d["subtotal"] or 0)
    # Los descuentos en Bs: lo que sumaban los productos menos lo cobrado, solo en las ventas con descuento (y con sus
    # productos: sin ellos no se sabe cuánto sumaban)
    for id_venta, (dia, total) in vigentes.items():
        if descuento.get(id_venta, 0) > 0 and id_venta in suma:
            dias[dia]["descuentos_bs"] += suma[id_venta] - total
    filas = []
    for dia in sorted(d for d, c in dias.items() if c["ventas"] > 0):
        c = dias[dia]
        filas.append({"fecha": dia.isoformat(), "dia": DIAS[dia.weekday()], "ventas": c["ventas"], "bs": f"{c['bs']:.2f}",
                      "presas": c["presas"], "descuentos_bs": f"{c['descuentos_bs']:.2f}",
                      "primera": min(c["horas"]).strftime("%H:%M:%S"), "ultima": max(c["horas"]).strftime("%H:%M:%S"),
                      "anuladas": c["anuladas"] if con_estado else "", "qr_bs": f"{c['qr_bs']:.2f}" if con_qr else ""})
    return filas, dict(productos), fuera


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    parser = argparse.ArgumentParser(description="Un cierre de caja por día, a partir de las ventas de un volcado.")
    parser.add_argument("volcado")
    parser.add_argument("--salida", required=True, help="CSV que se escribe")
    parser.add_argument("--base", help="la base de la que se leen las ventas, si el volcado trae más de una")
    parser.add_argument("--desde", type=date.fromisoformat)
    parser.add_argument("--hasta", type=date.fromisoformat)
    parser.add_argument("--carta", default=str(CARTA), help="02_datos_iniciales.sql con las presas de cada producto")
    parser.add_argument("--presas", action="append", default=[], metavar="NOMBRE=N",
                        help="presas de un producto (0 si no lleva pollo); se puede repetir")
    args = parser.parse_args()

    a_mano = {}
    for extra in args.presas:
        nombre, _, numero = extra.rpartition("=")
        if not nombre or not numero.isdigit():
            sys.exit(f'--presas "{extra}": escribe el nombre del producto, un igual y las presas, por ejemplo "Pollo al spiedo=8".')
        a_mano[normalizar(nombre)] = int(numero)
    volcado = Path(args.volcado)
    huella = hashlib.sha256(volcado.read_bytes()).hexdigest()[:16]
    try:
        tablas = leer_tablas(volcado.read_text(encoding="utf-8-sig"), ["venta", "detalle_venta", "ticket", "menu"], args.base)
    except ValueError as e:
        sys.exit(f"No se escribió nada. {e}")
    for nombre in ("venta", "detalle_venta", "ticket", "menu"):
        if not tablas[nombre]:
            sys.exit(f"El volcado no tiene filas de la tabla {nombre}." + (" Sin ella no se saben los descuentos." if nombre == "ticket" else ""))
    repetidos = numeros_repetidos(tablas)
    if repetidos:
        sys.exit("No se escribió nada: el volcado repite números (¿mezcla dos copias de la base?). " + "; ".join(
            f"{tabla}: {', '.join(numeros[:8])}{' ...' if len(numeros) > 8 else ''}" for tabla, numeros in repetidos.items()))
    tickets, ventas_dobles = tickets_repetidos(tablas)
    if tickets or ventas_dobles:
        sys.exit("No se escribió nada: " + "; ".join(texto for texto in (
            f"se repiten tickets ({', '.join(tickets[:8])})" if tickets else "",
            f"estas ventas tienen más de un ticket: {', '.join(ventas_dobles[:8])}" if ventas_dobles else "") if texto)
            + " (¿mezcla dos copias de la base?).")
    presas, propias = presas_de_cada_producto(tablas["menu"], presas_de_la_carta(args.carta), a_mano)
    try:
        filas, productos, fuera = cierres_por_dia(tablas, presas, args.desde, args.hasta, a_mano)
    except ValueError as e:
        sys.exit(f"No se escribió nada. {e}")
    if not filas:
        sys.exit("No hay ventas en ese período.")
    sin_presas = {n: u for (n, p), u in productos.items() if p is None}
    if sin_presas:
        sys.exit("No se escribió nada: estos productos se vendieron y no se sabe cuántas presas llevan. Dalo con "
                 '--presas "Nombre=N" (0 si no lleva pollo): '
                 + ", ".join(f"{n} ({u:,} vendidos)" for n, u in sorted(sin_presas.items(), key=lambda x: -x[1])))
    with open(args.salida, "w", newline="", encoding="utf-8") as f:
        escritor = csv.DictWriter(f, fieldnames=COLUMNAS)
        escritor.writeheader()
        escritor.writerows(filas)

    print(f"Volcado: {volcado.name} (huella SHA-256 {huella})" + (f"; base {args.base}" if args.base else ""))
    print("Presas de cada producto: " + ("las del propio volcado (versión 2)" if propias else "las de la carta de la versión 2, por el nombre")
          + (f"; a mano: {len(a_mano)}" if a_mano else ""))
    print(f"Cierres: {len(filas)} días con ventas, del {filas[0]['fecha']} al {filas[-1]['fecha']}"
          + (f"; fuera del período: {fuera} ventas" if fuera else ""))
    print(f"Ventas por día: promedio {sum(f['ventas'] for f in filas) / len(filas):,.0f}; "
          f"Bs por día: promedio {sum(float(f['bs']) for f in filas) / len(filas):,.2f}; "
          f"días con descuentos: {sum(1 for f in filas if float(f['descuentos_bs']) != 0)}")
    print("Lo que no trae el volcado (lo simula la evaluación): "
          + ", ".join(n for n, vacio in (("las anuladas", filas[0]["anuladas"] == ""), ("el QR", filas[0]["qr_bs"] == "")) if vacio)
          + (", " if filas[0]["anuladas"] == "" or filas[0]["qr_bs"] == "" else "") + "las salidas del cajón y lo contado al cerrar")
    print(f"Escrito: {args.salida}")


if __name__ == "__main__":
    main()
