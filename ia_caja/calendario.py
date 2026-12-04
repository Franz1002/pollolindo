"""Calendario de Bolivia para el pronóstico de ventas: feriados nacionales y fechas especiales.

Los feriados nacionales son los del Decreto Supremo 2750 (2016). Cada año el Gobierno traslada o agrega
alguno por decreto: esos cambios van en CAMBIOS_POR_DECRETO, con la norma que los dispuso, y solo están
revisados los años de ANIOS_REVISADOS. No están los feriados departamentales, porque dependen de la ciudad
del local: esos (y cualquier otra fecha) se suman con un archivo, con cargar_fechas.
"""

import csv
from datetime import date, timedelta

DIAS = ("lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo")

# Años cuyos feriados se revisaron con los decretos de ese año
ANIOS_REVISADOS = (2025, 2026)

# Traslados y feriados adicionales dispuestos por decreto (fecha: nombre; None quita el feriado de esa fecha).
# Para las ventas, un feriado que cae domingo y pasa al lunes deja marcados los dos días: el domingo se celebra igual
# (y no se trabaja) y el lunes no se trabaja. Uno que pasa de un día de semana a otro deja de marcar el original,
# porque ese día se trabaja.
CAMBIOS_POR_DECRETO = {
    date(2025, 11, 3): "Lunes feriado porque el Día de Todos los Difuntos cayó domingo (DS 5483)",
    date(2025, 12, 26): "Feriado adicional de Navidad (DS 5506)",
    date(2026, 1, 22): None,
    date(2026, 1, 23): "Día del Estado Plurinacional (trasladado del jueves 22, DS 5521)",
    date(2026, 6, 22): "Año Nuevo Andino Amazónico (trasladado del domingo 21, DS 5521)",
    date(2026, 8, 7): "Feriado adicional de la Independencia (DS 5521)",
}


def pascua(anio):
    """Domingo de Pascua del calendario gregoriano (algoritmo de Meeus, Jones y Butcher)."""
    a = anio % 19
    b, c = divmod(anio, 100)
    d, e = divmod(b, 4)
    f = (b + 8) // 25
    g = (b - f + 1) // 3
    h = (19 * a + b - d - g + 15) % 30
    i, k = divmod(c, 4)
    l = (32 + 2 * e + 2 * i - h - k) % 7
    m = (a + 11 * h + 22 * l) // 451
    mes, dia = divmod(h + l - 7 * m + 114, 31)
    return date(anio, mes, dia + 1)


def feriados(anio):
    """Los feriados nacionales de un año, con su nombre, ordenados por fecha."""
    p = pascua(anio)
    dias = {
        date(anio, 1, 1): "Año Nuevo",
        date(anio, 1, 22): "Día del Estado Plurinacional",
        p - timedelta(days=48): "Lunes de Carnaval",
        p - timedelta(days=47): "Martes de Carnaval",
        p - timedelta(days=2): "Viernes Santo",
        date(anio, 5, 1): "Día del Trabajo",
        p + timedelta(days=60): "Corpus Christi",
        date(anio, 6, 21): "Año Nuevo Andino Amazónico",
        date(anio, 8, 6): "Día de la Independencia",
        date(anio, 11, 2): "Día de Todos los Difuntos",
        date(anio, 12, 25): "Navidad",
    }
    for fecha, nombre in CAMBIOS_POR_DECRETO.items():
        if fecha.year != anio:
            continue
        if nombre is None:
            dias.pop(fecha, None)
        else:
            dias[fecha] = nombre
    return dict(sorted(dias.items()))


def fechas_especiales(anio):
    """Días que no son feriado pero pueden mover las ventas de un restaurante."""
    return {date(anio, 3, 19): "Día del Padre", date(anio, 5, 27): "Día de la Madre"}


def cargar_fechas(archivo):
    """Lee fechas de un CSV con las columnas fecha (AAAA-MM-DD), nombre y tipo (feriado o especial). Solo deben ir
    fechas que se sabían de antemano: marcar un día porque vendió mucho sería mirar el futuro."""
    fechas = []
    with open(archivo, newline="", encoding="utf-8-sig") as f:
        for n, fila in enumerate(csv.DictReader(f), start=2):
            tipo = (fila.get("tipo") or "").strip().lower()
            if tipo not in ("feriado", "especial"):
                raise ValueError(f"{archivo}, línea {n}: el tipo tiene que ser 'feriado' o 'especial'.")
            fechas.append((date.fromisoformat(fila["fecha"].strip()), tipo, fila["nombre"].strip()))
    return fechas


class Calendario:
    """Responde si una fecha es feriado o fecha especial (las de este archivo y las que se sumen). Una fecha puede
    ser las dos cosas: el 27 de mayo de 2027 es Corpus Christi y Día de la Madre."""

    def __init__(self, extra=None):
        self.extra = list(extra or [])
        self._por_anio = {}

    def _del_anio(self, anio):
        if anio not in self._por_anio:
            dias = {}
            todas = [(f, "feriado", n) for f, n in feriados(anio).items()]
            todas += [(f, "especial", n) for f, n in fechas_especiales(anio).items()]
            todas += [x for x in self.extra if x[0].year == anio]
            for fecha, tipo, nombre in todas:
                dias.setdefault(fecha, []).append((tipo, nombre))
            self._por_anio[anio] = dias
        return self._por_anio[anio]

    def que_es(self, fecha):
        """Lo que es esa fecha: una lista de (tipo, nombre); vacía si es un día como cualquier otro."""
        return self._del_anio(fecha.year).get(fecha, [])

    def es_feriado(self, fecha):
        return any(tipo == "feriado" for tipo, _ in self.que_es(fecha))

    def es_especial(self, fecha):
        return any(tipo == "especial" for tipo, _ in self.que_es(fecha))

    def nombre(self, fecha):
        return " y ".join(nombre for _, nombre in self.que_es(fecha))
