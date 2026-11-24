<?php
class ReportesModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    public function getVentasArqueoMensual($fechaInicio, $fechaFin)
    {
        return $this->resumenVentas($fechaInicio, $fechaFin);
    }

    // Una caja para su arqueo: quién la abrió y la cerró, y lo que se guardó al cerrarla
    public function cajaParaArqueo(int $idCaja)
    {
        $sql = "SELECT c.id_caja, c.fecha_apertura, c.fecha_cierre, c.estado, c.efectivo_esperado,
                       c.efectivo_declarado, c.diferencia, c.es_anomalia,
                       CONCAT(ua.nombre, ' ', ua.apellido) AS abrio,
                       CONCAT(uc.nombre, ' ', uc.apellido) AS cerro
                FROM caja c
                LEFT JOIN usuario ua ON ua.id = c.usuario_id
                LEFT JOIN usuario uc ON uc.id = c.cerrado_por
                WHERE c.id_caja = ?";
        return $this->select($sql, [$idCaja]);
    }

    // Lo vendido en una caja: una fila por categoría, producto y precio cobrado.
    // Dentro de cada producto, primero el precio que se cobró antes.
    public function productosDeCaja(int $idCaja)
    {
        $sql = "SELECT c.id_categoria, c.nombre_categoria, d.id_menu, d.nombre_menu, d.precio,
                       SUM(d.cantidad) AS cantidad, SUM(d.subtotal) AS subtotal, MIN(d.fecha_venta) AS primera_venta
                FROM (
                    -- Las ventas muy antiguas pueden no tener guardado el precio: se calcula con su subtotal
                    SELECT dv.cantidad, dv.subtotal, m.id_menu, m.nombre_menu, m.categoria_id, v.fecha_venta,
                           COALESCE(dv.precio_unitario, ROUND(dv.subtotal / NULLIF(dv.cantidad, 0), 2)) AS precio
                    FROM detalle_venta dv
                    INNER JOIN venta v ON v.id_venta = dv.venta_id
                    INNER JOIN menu m ON m.id_menu = dv.menu_id
                    WHERE v.caja_id = ? AND v.estado = 'vigente'
                ) d
                INNER JOIN categoria c ON c.id_categoria = d.categoria_id
                GROUP BY c.id_categoria, c.nombre_categoria, d.id_menu, d.nombre_menu, d.precio
                ORDER BY c.id_categoria, d.id_menu, primera_venta";
        return $this->select_all($sql, [$idCaja]);
    }

    // Ventas anuladas de una caja, con su motivo y quién autorizó la anulación
    public function anuladasDeCaja(int $idCaja)
    {
        $sql = "SELECT t.numero_pedido, v.fecha_venta, v.total_venta, v.motivo_anulacion,
                       CONCAT(u.nombre, ' ', u.apellido) AS autorizo
                FROM venta v
                LEFT JOIN ticket t ON t.venta_id = v.id_venta
                LEFT JOIN usuario u ON u.id = v.anulada_por
                WHERE v.caja_id = ? AND v.estado = 'anulada'
                ORDER BY v.fecha_venta, v.id_venta";
        return $this->select_all($sql, [$idCaja]);
    }

    // Descuentos de una caja en bolivianos: lo que sumaban los productos menos lo que se cobró
    public function descuentosDeCaja(int $idCaja)
    {
        $sql = "SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM((SELECT SUM(dv.subtotal) FROM detalle_venta dv WHERE dv.venta_id = v.id_venta) - v.total_venta), 0) AS monto
                FROM venta v
                INNER JOIN ticket t ON t.venta_id = v.id_venta
                WHERE v.caja_id = ? AND v.estado = 'vigente' AND t.descuento > 0";
        $fila = $this->select($sql, [$idCaja]);
        return ['cantidad' => (int) ($fila['cantidad'] ?? 0), 'monto' => round((float) ($fila['monto'] ?? 0), 2)];
    }

    // Las últimas cajas, de la más nueva a la más antigua, para elegir de cuál ver el arqueo
    public function ultimasCajas(int $limite = 30)
    {
        $sql = "SELECT c.id_caja, c.fecha_apertura, c.fecha_cierre, c.estado, c.diferencia, c.es_anomalia,
                       CONCAT(u.nombre, ' ', u.apellido) AS abrio,
                       (SELECT COALESCE(SUM(v.total_venta), 0) FROM venta v
                         WHERE v.caja_id = c.id_caja AND v.estado = 'vigente') AS vendido
                FROM caja c
                LEFT JOIN usuario u ON u.id = c.usuario_id
                ORDER BY c.id_caja DESC
                LIMIT " . intval($limite); // $limite es fijo desde el controlador, no viene del usuario
        return $this->select_all($sql);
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
