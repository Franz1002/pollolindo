<?php
class ReportesModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    public function getVentasArqueoActual($fechaInicio, $fechaFin)
    {
        return $this->resumenVentas($fechaInicio, $fechaFin);
    }

    public function getVentasArqueoMensual($fechaInicio, $fechaFin)
    {
        return $this->resumenVentas($fechaInicio, $fechaFin);
    }

    // Lo vendido entre dos fechas: una fila por producto y precio, más las filas DESCUENTO y TOTAL.
    // El precio es el que se cobró (guardado en cada venta), no el de la carta de hoy: si un
    // producto se vendió a dos precios, salen dos filas.
    // Los dos reportes (el del día y el mensual) usan la misma consulta.
    // Las ventas anuladas no entran en ninguna de las tres partes.
    // "parte", "orden" y "primera_venta" solo sirven para ordenar las filas: MySQL 8 no ordena
    // por su cuenta lo agrupado, así que el orden se pide siempre (productos por número y, dentro
    // de cada uno, del precio que se cobró primero al último; después DESCUENTO y TOTAL).
    private function resumenVentas($fechaInicio, $fechaFin)
    {
        $sql = "SELECT
            SUM(d.cantidad) AS cantidad_total,
            d.nombre_menu AS menu,
            d.precio AS precio_unitario,
            SUM(d.subtotal) AS subtotal,
            1 AS parte,
            d.id_menu AS orden,
            MIN(d.fecha_venta) AS primera_venta
        FROM (
            -- Las ventas muy antiguas pueden no tener guardado el precio: se calcula con su subtotal
            SELECT dv.cantidad, dv.subtotal, m.id_menu, m.nombre_menu, v.fecha_venta,
                   COALESCE(dv.precio_unitario, ROUND(dv.subtotal / NULLIF(dv.cantidad, 0), 2)) AS precio
            FROM detalle_venta dv
            INNER JOIN menu m ON dv.menu_id = m.id_menu
            INNER JOIN venta v ON dv.venta_id = v.id_venta
            WHERE v.fecha_venta BETWEEN :fechaInicio AND :fechaFin
              AND v.estado = 'vigente'
        ) d
        GROUP BY d.id_menu, d.nombre_menu, d.precio

        UNION ALL

        SELECT
            NULL AS cantidad_total,
            'DESCUENTO' AS menu,
            NULL AS precio_unitario,
            SUM(t.descuento) AS subtotal,
            2 AS parte,
            0 AS orden,
            NULL AS primera_venta
        FROM ticket t
        INNER JOIN venta v ON t.venta_id = v.id_venta
        WHERE v.fecha_venta BETWEEN :fechaInicio AND :fechaFin
          AND v.estado = 'vigente'

        UNION ALL

        SELECT
            NULL AS cantidad_total,
            'TOTAL' AS menu,
            NULL AS precio_unitario,
            SUM(v.total_venta) AS subtotal,
            3 AS parte,
            0 AS orden,
            NULL AS primera_venta
        FROM venta v
        WHERE v.fecha_venta BETWEEN :fechaInicio AND :fechaFin
          AND v.estado = 'vigente'

        ORDER BY parte, orden, primera_venta";

        $params = [':fechaInicio' => $fechaInicio, ':fechaFin' => $fechaFin];
        return $this->select1($sql, $params);
    }
}
