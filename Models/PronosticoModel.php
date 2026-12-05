<?php
// Lo que necesita el pronóstico del pollo: las presas vendidas cada día (la serie que se pronostica), lo que se
// usa para calcular cuánto preparar y cuánto pedir, y la tabla pronostico, donde queda lo de cada noche
class PronosticoModel extends Mysql
{
    // Las presas de pollo vendidas cada día entre dos momentos (inicio incluido, fin no), solo los días en que el
    // local vendió algo. Es lo "vendido" del reporte del pollo: lo que salió con las ventas de ese día, con lo que
    // devolvió una anulación ya restado (una venta anulada no suma). Dos valores: [inicio, fin]
    private const PRESAS_POR_DIA = "SELECT DATE(v.fecha_venta) AS dia,
                                           COUNT(DISTINCT CASE WHEN v.estado = 'vigente' THEN v.id_venta END) AS ventas,
                                           COALESCE(-SUM(CASE WHEN a.tipo = 'pollo' THEN m.cantidad END), 0) AS presas
                                    FROM venta v
                                    LEFT JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                                    LEFT JOIN articulo a ON a.id_articulo = m.articulo_id
                                    WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
                                    GROUP BY DATE(v.fecha_venta)
                                    HAVING ventas > 0";

    public function __construct()
    {
        parent::__construct();
    }

    // "Hoy" según el reloj de la base, el mismo que anota cada venta
    public function hoy(): string
    {
        return (string) $this->select("SELECT CURDATE() AS hoy")['hoy'];
    }

    // El primer día con una venta (null si todavía no hay ninguna)
    public function primeraVenta(): ?string
    {
        $dia = $this->select("SELECT DATE(MIN(fecha_venta)) AS dia FROM venta WHERE estado = 'vigente'")['dia'] ?? null;
        return $dia === null ? null : (string) $dia;
    }

    // Las presas vendidas cada día entre dos días (los dos incluidos), solo los días que el local abrió, en orden
    public function presasPorDia(string $desde, string $hasta): array
    {
        $filas = $this->select_all(self::PRESAS_POR_DIA . " ORDER BY dia", $this->limites($desde, $hasta));
        return array_map(fn(array $fila) => ['fecha' => (string) $fila['dia'], 'presas' => (int) $fila['presas']], $filas);
    }

    // Las presas por día del almuerzo y la cena del personal en la semana anterior a hoy: lo que se anotó, entre
    // los días que el local abrió (un día cerrado nadie almuerza en el local)
    public function personalPorDia(string $hoy): float
    {
        $desde = date('Y-m-d', strtotime("$hoy -7 days")) . ' 00:00:00';
        $hasta = $hoy . ' 00:00:00';
        $fila = $this->select(
            "SELECT (SELECT COALESCE(-SUM(m.cantidad), 0) FROM movimiento_inventario m
                       INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                      WHERE a.tipo = 'pollo' AND m.tipo = 'salida' AND m.motivo IN ('almuerzo', 'cena')
                        AND m.fecha >= ? AND m.fecha < ?) AS presas,
                    (SELECT COUNT(DISTINCT DATE(v.fecha_venta)) FROM venta v
                      WHERE v.estado = 'vigente' AND v.fecha_venta >= ? AND v.fecha_venta < ?) AS dias",
            [$desde, $hasta, $desde, $hasta]
        );
        $dias = (int) ($fila['dias'] ?? 0);
        return $dias > 0 ? round((int) $fila['presas'] / $dias, 1) : 0.0;
    }

    // Lo que cuesta una presa: el costo promedio de las compras del pollo (0 si todavía no hubo compras)
    public function costoDeLaPresa(): float
    {
        return (float) ($this->select("SELECT costo_promedio FROM articulo WHERE tipo = 'pollo'")['costo_promedio'] ?? 0);
    }

    // Lo que se cobra en promedio por una presa: lo vendido de los productos con pollo en las últimas 4 semanas,
    // entre sus presas. Sin ventas en ese tiempo, el promedio de la carta (precio entre presas de cada producto)
    public function precioDeLaPresa(string $hoy): float
    {
        $fila = $this->select(
            "SELECT COALESCE(SUM(dv.subtotal), 0) AS bs, COALESCE(SUM(dv.cantidad * m.presas), 0) AS presas
               FROM detalle_venta dv
              INNER JOIN venta v ON v.id_venta = dv.venta_id
              INNER JOIN menu m ON m.id_menu = dv.menu_id
              WHERE v.estado = 'vigente' AND m.presas > 0 AND v.fecha_venta >= ? AND v.fecha_venta < ?",
            [date('Y-m-d', strtotime("$hoy -28 days")) . ' 00:00:00', $hoy . ' 00:00:00']
        );
        if ((int) ($fila['presas'] ?? 0) > 0) {
            return round((float) $fila['bs'] / (int) $fila['presas'], 2);
        }
        $carta = $this->select("SELECT AVG(precio_menu / presas) AS precio FROM menu WHERE estado = 1 AND presas > 0");
        return round((float) ($carta['precio'] ?? 0), 2);
    }

    // Cada cuántos días se compra pollo: la mediana de los días entre una compra y la siguiente, con las últimas
    // ocho. null si todavía no hay tres días con compras (con menos no se sabe la costumbre)
    public function diasEntreCompras(): ?int
    {
        $filas = $this->select_all(
            "SELECT DISTINCT DATE(m.fecha) AS dia FROM movimiento_inventario m
               INNER JOIN articulo a ON a.id_articulo = m.articulo_id
              WHERE a.tipo = 'pollo' AND m.tipo = 'compra'
              ORDER BY dia DESC
              LIMIT 8"
        );
        if (count($filas) < 3) {
            return null;
        }
        $dias = array_reverse(array_column($filas, 'dia'));
        $entre = [];
        for ($i = 1; $i < count($dias); $i++) {
            $entre[] = (strtotime($dias[$i]) - strtotime($dias[$i - 1])) / 86400;
        }
        sort($entre);
        $medio = intdiv(count($entre), 2);
        $mediana = count($entre) % 2 ? $entre[$medio] : ($entre[$medio - 1] + $entre[$medio]) / 2;
        return max(1, (int) round($mediana));
    }

    // Lo que ya salió hoy del pollo: lo vendido (con las anulaciones restadas) y lo del almuerzo y la cena del personal
    public function salioHoy(string $hoy): int
    {
        [$inicio, $fin] = $this->limites($hoy, $hoy);
        $fila = $this->select(
            "SELECT (SELECT COALESCE(-SUM(m.cantidad), 0) FROM venta v
                       INNER JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                       INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                      WHERE a.tipo = 'pollo' AND v.fecha_venta >= ? AND v.fecha_venta < ?) AS vendidas,
                    (SELECT COALESCE(-SUM(m.cantidad), 0) FROM movimiento_inventario m
                       INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                      WHERE a.tipo = 'pollo' AND m.tipo = 'salida' AND m.motivo IN ('almuerzo', 'cena')
                        AND m.fecha >= ? AND m.fecha < ?) AS personal",
            [$inicio, $fin, $inicio, $fin]
        );
        return (int) ($fila['vendidas'] ?? 0) + (int) ($fila['personal'] ?? 0);
    }

    // Guarda el pronóstico de una noche: si ya había uno de esa misma noche (se volvió a calcular), reemplaza solo los
    // métodos que llegan. Así, si al volver a calcular el modelo falla y solo llega la regla de 7 días, el pronóstico
    // bueno de Chronos-2 de esa noche se queda. Todo o nada. Cada fila: fecha, metodo, p10, p50, p90, nivel,
    // preparar y personal
    public function guardarNoche(string $noche, array $filas): void
    {
        $metodos = array_values(array_unique(array_column($filas, 'metodo')));
        if (!$metodos) {
            return;
        }
        $this->transaccion(function () use ($noche, $filas, $metodos) {
            $this->delete("DELETE FROM pronostico WHERE noche = ? AND metodo IN (" . implode(', ', array_fill(0, count($metodos), '?')) . ")",
                array_merge([$noche], $metodos));
            foreach ($filas as $fila) {
                $this->insert(
                    "INSERT INTO pronostico (noche, fecha, metodo, p10, p50, p90, nivel, preparar, personal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$noche, $fila['fecha'], $fila['metodo'], $fila['p10'], $fila['p50'], $fila['p90'], $fila['nivel'], $fila['preparar'], $fila['personal']]
                );
            }
        });
    }

    // El último pronóstico de Chronos-2 de anoche o de anteanoche, solo de hoy en adelante, en orden. Vacío si no hay:
    // uno más viejo no sabe lo que se vendió después (Inicio vuelve a la regla de siempre y avisa que hay que revisar
    // el pronóstico, como Reportes)
    public function ultimoPronostico(string $hoy): array
    {
        $filas = $this->select_all(
            "SELECT fecha, noche, p10, p50, p90, nivel, preparar, personal FROM pronostico
              WHERE metodo = 'chronos2' AND fecha >= ?
                AND noche = (SELECT MAX(noche) FROM pronostico WHERE metodo = 'chronos2' AND noche < ? AND noche >= ?)
              ORDER BY fecha",
            [$hoy, $hoy, date('Y-m-d', strtotime("$hoy -2 days"))]
        );
        return array_map(fn(array $fila) => [
            'fecha' => (string) $fila['fecha'],
            'noche' => (string) $fila['noche'],
            'p10' => (float) $fila['p10'],
            'p50' => (float) $fila['p50'],
            'p90' => (float) $fila['p90'],
            'nivel' => (float) $fila['nivel'],
            'preparar' => (float) $fila['preparar'],
            'personal' => (float) $fila['personal'],
        ], $filas);
    }

    // Lo pronosticado contra lo vendido, día por día entre dos días (los dos incluidos): para cada día que el local
    // abrió, lo último que dijo Chronos-2 antes de ese día (normalmente, la noche anterior) y lo que dijo la regla de
    // 7 días esa misma noche. Solo los días que tienen los dos: así los dos se miden sobre los mismos días
    public function comparacion(string $desde, string $hasta): array
    {
        $filas = $this->select_all(
            "SELECT c.fecha, c.noche, c.p10, c.p50, c.p90, c.preparar, c.personal, r.p50 AS regla, s.presas AS vendidas
               FROM pronostico c
              INNER JOIN (SELECT fecha, MAX(noche) AS noche FROM pronostico
                           WHERE metodo = 'chronos2' AND fecha >= ? AND fecha <= ? GROUP BY fecha) u
                      ON u.fecha = c.fecha AND u.noche = c.noche
              INNER JOIN pronostico r ON r.noche = c.noche AND r.fecha = c.fecha AND r.metodo = 'regla7'
              INNER JOIN (" . self::PRESAS_POR_DIA . ") s ON s.dia = c.fecha
              WHERE c.metodo = 'chronos2'
              ORDER BY c.fecha",
            array_merge([$desde, $hasta], $this->limites($desde, $hasta))
        );
        return array_map(fn(array $fila) => [
            'fecha' => (string) $fila['fecha'],
            'noche' => (string) $fila['noche'],
            'p10' => (float) $fila['p10'],
            'p50' => (float) $fila['p50'],
            'p90' => (float) $fila['p90'],
            'preparar' => (float) $fila['preparar'],
            'personal' => (float) $fila['personal'],
            'regla' => (float) $fila['regla'],
            'vendidas' => (int) $fila['vendidas'],
        ], $filas);
    }

    // Los dos valores para comparar con fecha_venta un período que llega como dos días: el último entra completo
    private function limites(string $desde, string $hasta): array
    {
        return [$desde . ' 00:00:00', date('Y-m-d', strtotime($hasta . ' +1 day')) . ' 00:00:00'];
    }
}
