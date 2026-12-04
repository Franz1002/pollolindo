"""Pasa las ventas de un volcado de la versión 1 a presas de pollo por día.

Lee un archivo .sql de phpMyAdmin o de mysqldump (solo las tablas venta, detalle_venta y menu: no lee personas),
busca cuántas presas lleva cada producto y escribe un CSV con una fila por día: fecha, día, ventas, presas y Bs. Un
día sin ventas queda con 0 (el local no abrió).

Las presas de cada producto salen del propio volcado si es de la versión 2 (su tabla menu tiene la columna presas);
si no, de la carta de la versión 2 (02_datos_iniciales.sql), por el nombre, sin mirar mayúsculas ni tildes. Si se
vendió un producto que no está en la carta, no escribe nada y dice cuál: con --presas "Nombre=N" se le da su número
(0 si no lleva pollo). Así ningún producto se cuenta en 0 sin que alguien lo decida.

Tampoco escribe nada si el volcado mezcla dos copias: si un número de venta, de detalle o de producto se repite, o si
trae ventas de más de una base (por ejemplo una exportación de todo el servidor); en ese caso se elige con --base.

Uso:
  python serie_desde_volcado.py <volcado.sql> --salida <ventas_por_dia.csv> [--base <nombre>]
         [--desde AAAA-MM-DD] [--hasta AAAA-MM-DD] [--carta <02_datos_iniciales.sql>] [--presas "Nombre=N" ...]
"""

import argparse
import csv
import hashlib
import re
import statistics
import sys
import unicodedata
from collections import Counter, defaultdict
from datetime import date, datetime, timedelta
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from calendario import DIAS, Calendario  # noqa: E402

CARTA = Path(__file__).resolve().parents[2] / "base de datos" / "instalacion" / "02_datos_iniciales.sql"

ESCAPES = {"0": "\0", "b": "\b", "n": "\n", "r": "\r", "t": "\t", "Z": "\x1a"}
CADENA = re.compile(r"'((?:[^'\\]|\\.|'')*)'", re.S)
VALOR = re.compile(r"[^,()\s']+")
ESPACIOS = re.compile(r"\s*")
TABLA = r"(?:`?(\w+)`?\.)?`?(\w+)`?"  # con o sin el nombre de la base delante (`pollo`.`venta`)
INSERT = re.compile(r"^[ \t]*INSERT\s+(?:IGNORE\s+)?INTO\s+" + TABLA + r"\s*(?:\(([^)]*)\))?\s*VALUES\s*", re.I | re.M)
CREATE = re.compile(r"^[ \t]*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?" + TABLA + r"\s*\(", re.I | re.M)
USE = re.compile(r"^[ \t]*USE\s+`?(\w+)`?\s*;", re.I | re.M)
COLUMNA = re.compile(r"^\s*`(\w+)`", re.M)
NUMEROS = {"venta": "id_venta", "detalle_venta": "id_detalle", "menu": "id_menu"}  # no se pueden repetir


def _quitar_escapes(texto):
    return re.sub(r"\\(.)|''", lambda m: "'" if m.group(1) is None else ESCAPES.get(m.group(1), m.group(1)),
                  texto, flags=re.S)


def _cierre(texto, i):
    """Desde justo después de un '(', dónde está el ')' que lo cierra (salta los textos entre comillas)."""
    nivel = 1
    while i < len(texto):
        if texto[i] == "'":
            m = CADENA.match(texto, i)
            if not m:
                raise ValueError(f"Un texto no se cierra en la posición {i}.")
            i = m.end()
            continue
        if texto[i] == "`":
            i = texto.index("`", i + 1) + 1
            continue
        if texto[i] == "(":
            nivel += 1
        elif texto[i] == ")":
            nivel -= 1
            if nivel == 0:
                return i
        i += 1
    raise ValueError("Un paréntesis no se cierra.")


def _leer_valor(texto, i):
    """Un valor de una fila y dónde termina: un texto, un número, NULL, un texto con prefijo (_binary 'abc',
    _utf8mb4'x', b'01') o una función (NOW())."""
    if texto.startswith("'", i):
        m = CADENA.match(texto, i)
        if not m:
            raise ValueError(f"Un texto no se cierra en la posición {i}.")
        return _quitar_escapes(m.group(1)), m.end()
    m = VALOR.match(texto, i)
    if not m:
        raise ValueError(f"No se entiende el valor de la posición {i}.")
    comilla = ESPACIOS.match(texto, m.end()).end()  # mysqldump escribe _binary 'abc', con un espacio
    if texto.startswith("'", comilla):
        prefijado = CADENA.match(texto, comilla)
        if not prefijado:
            raise ValueError(f"Un texto no se cierra en la posición {comilla}.")
        return _quitar_escapes(prefijado.group(1)), prefijado.end()
    if texto.startswith("(", m.end()):
        fin = _cierre(texto, m.end() + 1) + 1
        return texto[i:fin], fin
    return (None if m.group(0).upper() == "NULL" else m.group(0)), m.end()


def _leer_filas(texto, i):
    """Las filas de un INSERT, desde justo después de VALUES hasta su ';'. Devuelve las filas y dónde terminó."""
    filas = []
    while True:
        i = ESPACIOS.match(texto, i).end()
        if i >= len(texto):
            raise ValueError("El archivo termina en medio de un INSERT.")
        if texto[i] == ";":
            return filas, i + 1
        if texto[i] == ",":
            i += 1
            continue
        if texto[i] != "(":
            raise ValueError(f"Se esperaba '(' en la posición {i}.")
        i += 1
        fila = []
        while True:
            valor, i = _leer_valor(texto, ESPACIOS.match(texto, i).end())
            fila.append(valor)
            i = ESPACIOS.match(texto, i).end()
            if texto.startswith(",", i):
                i += 1
            elif texto.startswith(")", i):
                i += 1
                break
            else:
                raise ValueError(f"Se esperaba ',' o ')' en la posición {i}.")
        filas.append(fila)


def _entre_inserts(texto, desde, hasta, estado, creadas):
    """Los USE y CREATE TABLE que hay entre dos INSERT (lo que está dentro de los valores de un INSERT no cuenta): un
    USE cambia la base de lo que sigue y un CREATE TABLE dice las columnas de su tabla en esa base."""
    i = desde
    while True:
        usar, crear = USE.search(texto, i, hasta), CREATE.search(texto, i, hasta)
        if usar is None and crear is None:
            return
        if crear is None or (usar is not None and usar.start() < crear.start()):
            estado["base"] = usar.group(1)
            i = usar.end()
        else:
            fin = _cierre(texto, crear.end())
            creadas[(crear.group(1) or estado["base"], crear.group(2).lower())] = COLUMNA.findall(texto[crear.end():fin])
            i = fin


def _columnas_de(creadas, base, tabla):
    """Las columnas de una tabla según su CREATE TABLE: el de su base, el que no dice base o el único que haya."""
    for clave in ((base, tabla), (None, tabla)):
        if clave in creadas:
            return creadas[clave]
    de_la_tabla = [columnas for (_, t), columnas in creadas.items() if t == tabla]
    return de_la_tabla[0] if len(de_la_tabla) == 1 else None


def _lista_de_bases(filas_por_base):
    def filas(n):
        return "1 fila" if n == 1 else f"{n:,} filas"

    partes = [f"{b} ({filas(n)})" for b, n in sorted((b, n) for b, n in filas_por_base.items() if b is not None)]
    if None in filas_por_base:
        partes.append(f"{filas(filas_por_base[None])} que no dicen de qué base son")
    return ", ".join(partes)


def leer_tablas(texto, nombres, base=None):
    """Las filas de las tablas pedidas, como diccionarios {columna: texto o None}. Cada fila es de la base del último
    USE o de la que lleva delante su tabla; si hay filas de más de una base, hay que elegir una (base)."""
    creadas, leidas, estado, pos = {}, [], {"base": None}, 0
    while (m := INSERT.search(texto, pos)) is not None:
        _entre_inserts(texto, pos, m.start(), estado, creadas)
        filas, pos = _leer_filas(texto, m.end())
        if m.group(2).lower() in nombres:
            leidas.append((m.group(1) or estado["base"], m.group(2).lower(), m.group(3), filas))
    _entre_inserts(texto, pos, len(texto), estado, creadas)
    filas_por_base = Counter()
    for b, _, _, filas in leidas:
        filas_por_base[b] += len(filas)
    nombradas = [b for b in filas_por_base if b is not None]
    if base is None and len(nombradas) > 1:
        raise ValueError(f"El volcado trae filas de más de una base: {_lista_de_bases(filas_por_base)}. Elige una con --base.")
    if base is not None and base not in nombradas:
        raise ValueError(f"El volcado no tiene filas de la base {base}"
                         + (f"; tiene: {_lista_de_bases(filas_por_base)}." if filas_por_base else "."))
    tablas = {n: [] for n in nombres}
    for b, tabla, lista, filas in leidas:
        if base is not None and b != base:
            continue
        columnas = [c.strip().strip("`") for c in lista.split(",")] if lista else _columnas_de(creadas, b, tabla)
        if not columnas:
            raise ValueError(f"No se sabe qué columnas tiene la tabla {tabla}.")
        for fila in filas:
            if len(fila) != len(columnas):
                raise ValueError(f"Una fila de {tabla} tiene {len(fila)} valores y la tabla {len(columnas)} columnas.")
            tablas[tabla].append(dict(zip(columnas, fila)))
    return tablas


def numeros_repetidos(tablas):
    """Los números que se repiten en venta, detalle_venta o menu: un volcado así mezcla dos copias de la base."""
    repetidos = {}
    for tabla, columna in NUMEROS.items():
        cuantos = Counter(f.get(columna) for f in tablas.get(tabla, []) if f.get(columna) is not None)
        dobles = sorted((n for n, k in cuantos.items() if k > 1), key=lambda n: (len(n), n))
        if dobles:
            repetidos[tabla] = dobles
    return repetidos


def normalizar(nombre):
    """El nombre sin mayúsculas, tildes ni signos, para comparar productos."""
    sin_tildes = "".join(c for c in unicodedata.normalize("NFD", nombre.lower()) if unicodedata.category(c) != "Mn")
    return re.sub(r"[^a-z0-9]+", " ", sin_tildes).strip()


def presas_de_la_carta(archivo):
    """Las presas de cada producto de la carta de la versión 2, por nombre normalizado."""
    carta = leer_tablas(Path(archivo).read_text(encoding="utf-8"), ["menu"])["menu"]
    if not carta or "presas" not in carta[0]:
        raise ValueError(f"{archivo} no tiene la carta con las presas de cada producto.")
    return {normalizar(p["nombre_menu"]): int(p["presas"]) for p in carta}


def presas_de_cada_producto(menu, carta, a_mano):
    """Las presas de cada producto del volcado, por su número: las del propio volcado si las tiene (versión 2), si
    no las de la carta por el nombre; las que se dan a mano (por nombre) mandan. None: no se sabe."""
    propias = bool(menu) and "presas" in menu[0]
    presas = {}
    for p in menu:
        clave = normalizar(p["nombre_menu"])
        if clave in a_mano:
            presas[int(p["id_menu"])] = a_mano[clave]
        elif propias and p["presas"] is not None:
            presas[int(p["id_menu"])] = int(p["presas"])
        else:
            presas[int(p["id_menu"])] = carta.get(clave)
    return presas, propias


def presas_por_dia(tablas, presas, desde=None, hasta=None, a_mano=None):
    """Ventas, presas y Bs de cada día del período, lo que quedó fuera, los productos vendidos {(nombre, presas o
    None): unidades} y cuántas ventas anuladas se dejaron de contar."""
    a_mano = a_mano or {}
    nombres = {int(p["id_menu"]): p["nombre_menu"] for p in tablas["menu"]}
    dia_de_venta, por_dia, fuera, anuladas = {}, defaultdict(lambda: [0, 0, 0.0]), defaultdict(int), 0
    for v in tablas["venta"]:
        if (v.get("estado") or "").lower() == "anulada":
            anuladas += 1
            continue
        if not v["fecha_venta"]:
            raise ValueError(f"La venta {v['id_venta']} no tiene fecha.")
        dia = datetime.fromisoformat(v["fecha_venta"]).date()
        if (desde and dia < desde) or (hasta and dia > hasta):
            fuera[dia] += 1
            continue
        dia_de_venta[int(v["id_venta"])] = dia
        por_dia[dia][0] += 1
        por_dia[dia][2] += float(v["total_venta"] or 0)
    productos = defaultdict(int)
    for d in tablas["detalle_venta"]:
        if d["venta_id"] is None or int(d["venta_id"]) not in dia_de_venta:
            continue
        id_menu = int(d["menu_id"]) if d["menu_id"] is not None else None
        nombre = nombres.get(id_menu) or f"producto {d['menu_id']}"
        cuantas = presas.get(id_menu) if id_menu in nombres else a_mano.get(normalizar(nombre))
        cantidad = int(d["cantidad"] or 0)
        productos[(nombre, cuantas)] += cantidad
        por_dia[dia_de_venta[int(d["venta_id"])]][1] += cantidad * (cuantas or 0)
    if por_dia:
        primero, ultimo = desde or min(por_dia), hasta or max(por_dia)
        for i in range((ultimo - primero).days + 1):
            por_dia[primero + timedelta(days=i)]  # los días sin ventas quedan con 0
    return dict(sorted(por_dia.items())), dict(sorted(fuera.items())), dict(productos), anuladas


def main():
    # En UTF-8 también cuando la salida va a un archivo (en Windows, si no, sale con otra codificación)
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    parser = argparse.ArgumentParser(description="Ventas de un volcado de la versión 1 a presas por día.")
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
        tablas = leer_tablas(volcado.read_text(encoding="utf-8-sig"), ["venta", "detalle_venta", "menu"], args.base)
    except ValueError as e:
        sys.exit(f"No se escribió nada. {e}")
    for nombre, filas in tablas.items():
        if not filas:
            sys.exit(f"El volcado no tiene filas de la tabla {nombre}.")
    repetidos = numeros_repetidos(tablas)
    if repetidos:
        sys.exit("No se escribió nada: el volcado repite números (¿mezcla dos copias de la base?). " + "; ".join(
            f"{tabla}: {', '.join(numeros[:8])}{' ...' if len(numeros) > 8 else ''}" for tabla, numeros in repetidos.items()))
    presas, propias = presas_de_cada_producto(tablas["menu"], presas_de_la_carta(args.carta), a_mano)

    por_dia, fuera, productos, anuladas = presas_por_dia(tablas, presas, args.desde, args.hasta, a_mano)
    if not por_dia:
        sys.exit("No hay ventas en ese período.")
    sin_presas = {n: u for (n, p), u in productos.items() if p is None}
    if sin_presas:
        sys.exit("No se escribió nada: estos productos se vendieron y no se sabe cuántas presas llevan. Dalo con "
                 '--presas "Nombre=N" (0 si no lleva pollo): '
                 + ", ".join(f"{n} ({u:,} vendidos)" for n, u in sorted(sin_presas.items(), key=lambda x: -x[1])))
    with open(args.salida, "w", newline="", encoding="utf-8") as f:
        escritor = csv.writer(f)
        escritor.writerow(["fecha", "dia", "ventas", "presas", "bs"])
        for dia, (ventas, cuantas, bs) in por_dia.items():
            escritor.writerow([dia.isoformat(), DIAS[dia.weekday()], ventas, cuantas, f"{bs:.2f}"])

    # Resumen para revisar los datos
    abiertos = {d: v for d, v in por_dia.items() if v[0] > 0}
    serie = [v[1] for v in abiertos.values()]
    dias = list(por_dia)
    print(f"Volcado: {volcado.name} (huella SHA-256 {huella})" + (f"; base {args.base}" if args.base else ""))
    print("Presas de cada producto: " + ("las del propio volcado (versión 2)" if propias else "las de la carta de la versión 2, por el nombre")
          + (f"; a mano: {len(a_mano)}" if a_mano else ""))
    print(f"Días: {len(por_dia)}, del {dias[0]:%d/%m/%Y} al {dias[-1]:%d/%m/%Y}; "
          f"con ventas {len(abiertos)}, sin ventas {len(por_dia) - len(abiertos)}")
    if fuera:
        lista = ", ".join(f"{d:%d/%m/%Y} ({n})" for d, n in list(fuera.items())[:8])
        print(f"Fuera del período: {sum(fuera.values())} ventas en {len(fuera)} días: {lista}{' ...' if len(fuera) > 8 else ''}")
    if anuladas:
        print(f"Ventas anuladas que no se cuentan: {anuladas}")
    if not abiertos:
        print(f"Escrito: {args.salida} (ningún día con ventas)")
        return
    print(f"Ventas por día: promedio {sum(v[0] for v in abiertos.values()) / len(abiertos):,.0f}")
    print(f"Presas por día: promedio {statistics.mean(serie):,.0f}, mediana {statistics.median(serie):,.0f}, "
          f"mínimo {min(serie):,}, máximo {max(serie):,} (unos {statistics.mean(serie) / 8:,.0f} pollos por día)")
    por_semana = defaultdict(list)
    for d, v in abiertos.items():
        por_semana[d.weekday()].append(v[1])
    print("Presas por día de la semana: " + ", ".join(
        f"{DIAS[d]} {statistics.mean(por_semana[d]):,.0f}" for d in sorted(por_semana)))
    calendario = Calendario()
    altos = sorted(abiertos.items(), key=lambda x: -x[1][1])[:5]
    print("Los 5 días más altos: " + ", ".join(
        f"{d:%d/%m/%Y} ({DIAS[d.weekday()]}{', ' + calendario.nombre(d) if calendario.que_es(d) else ''}) {v[1]:,}"
        for d, v in altos))
    print("Productos con pollo: " + ", ".join(
        f"{n} x{p} ({u:,} vendidos)" for (n, p), u in sorted(productos.items(), key=lambda x: -x[1]) if p))
    print(f"Escrito: {args.salida}")


if __name__ == "__main__":
    main()
