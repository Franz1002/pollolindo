<?php
class ReportesModel extends Mysql
{
    // Cuánto de una venta (v) entró en efectivo y cuánto por QR; un pago mixto se reparte en sus dos
    // partes. Es la misma regla del cierre de caja (CajaModel::resumenVentasCaja)
    private const EFECTIVO = "CASE v.metodo_pago WHEN 'qr' THEN 0 WHEN 'mixto' THEN COALESCE(v.monto_efectivo, 0) ELSE v.total_venta END";
    private const QR = "CASE v.metodo_pago WHEN 'qr' THEN v.total_venta WHEN 'mixto' THEN COALESCE(v.monto_qr, 0) ELSE 0 END";
    // Las ventas (v) de un período: desde el inicio del primer día hasta antes del día siguiente al último
    private const ENTRE_FECHAS = "v.fecha_venta >= ? AND v.fecha_venta < ?";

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
        return $this->productosVendidos('v.caja_id = ?', [$idCaja]);
    }

    // Lo mismo, de las ventas entre dos días (los dos incluidos)
    public function productosEntreFechas(string $desde, string $hasta)
    {
        return $this->productosVendidos(self::ENTRE_FECHAS, $this->limites($desde, $hasta));
    }

    // $condicion dice de qué ventas (v) se trata. La escribe siempre este modelo: nunca llega de fuera
    private function productosVendidos(string $condicion, array $valores)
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
                    WHERE $condicion AND v.estado = 'vigente'
                ) d
                INNER JOIN categoria c ON c.id_categoria = d.categoria_id
                GROUP BY c.id_categoria, c.nombre_categoria, d.id_menu, d.nombre_menu, d.precio
                ORDER BY c.id_categoria, d.id_menu, primera_venta";
        return $this->select_all($sql, $valores);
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
        return $this->descuentos('v.caja_id = ?', [$idCaja]);
    }

    // Lo mismo, de las ventas entre dos días (los dos incluidos)
    public function descuentosEntreFechas(string $desde, string $hasta)
    {
        return $this->descuentos(self::ENTRE_FECHAS, $this->limites($desde, $hasta));
    }

    // $condicion dice de qué ventas (v) se trata. La escribe siempre este modelo: nunca llega de fuera
    private function descuentos(string $condicion, array $valores)
    {
        $sql = "SELECT COUNT(*) AS cantidad,
                       COALESCE(SUM((SELECT SUM(dv.subtotal) FROM detalle_venta dv WHERE dv.venta_id = v.id_venta) - v.total_venta), 0) AS monto
                FROM venta v
                INNER JOIN ticket t ON t.venta_id = v.id_venta
                WHERE $condicion AND v.estado = 'vigente' AND t.descuento > 0";
        $fila = $this->select($sql, $valores);
        return ['cantidad' => (int) ($fila['cantidad'] ?? 0), 'monto' => round((float) ($fila['monto'] ?? 0), 2)];
    }

    // "Hoy" según el reloj de la base, el mismo que anota cada venta
    public function hoy(): string
    {
        return (string) $this->select("SELECT CURDATE() AS hoy")['hoy'];
    }

    // Lo vendido entre dos días (los dos incluidos): cuántas ventas, cuánto, y cuánto de eso entró en
    // efectivo y por QR. Las anuladas no suman: se cuentan aparte, con lo que se devolvió
    public function resumenEntreFechas(string $desde, string $hasta)
    {
        $sql = "SELECT
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN 1 ELSE 0 END), 0) AS ventas,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN v.total_venta ELSE 0 END), 0) AS vendido,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . self::EFECTIVO . " ELSE 0 END), 0) AS efectivo,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . self::QR . " ELSE 0 END), 0) AS qr,
                    COALESCE(SUM(CASE WHEN v.estado = 'anulada' THEN 1 ELSE 0 END), 0) AS anuladas,
                    COALESCE(SUM(CASE WHEN v.estado = 'anulada' THEN v.total_venta ELSE 0 END), 0) AS monto_anulado
                FROM venta v
                WHERE " . self::ENTRE_FECHAS;
        return $this->select($sql, $this->limites($desde, $hasta));
    }

    // Lo vendido cada día de ese período, del más reciente al más antiguo (solo los días con ventas)
    public function diasEntreFechas(string $desde, string $hasta)
    {
        $sql = "SELECT DATE_FORMAT(v.fecha_venta, '%Y-%m-%d') AS dia, COUNT(*) AS ventas,
                       SUM(" . self::EFECTIVO . ") AS efectivo, SUM(" . self::QR . ") AS qr, SUM(v.total_venta) AS vendido
                FROM venta v
                WHERE " . self::ENTRE_FECHAS . " AND v.estado = 'vigente'
                GROUP BY DATE_FORMAT(v.fecha_venta, '%Y-%m-%d')
                ORDER BY dia DESC";
        return $this->select_all($sql, $this->limites($desde, $hasta));
    }

    // Los dos valores de ENTRE_FECHAS para un período que llega como dos días ("2026-11-01", "2026-11-29"):
    // el último día entra completo porque se compara con el inicio del día siguiente
    private function limites(string $desde, string $hasta): array
    {
        return [$desde . ' 00:00:00', date('Y-m-d', strtotime($hasta . ' +1 day')) . ' 00:00:00'];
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
