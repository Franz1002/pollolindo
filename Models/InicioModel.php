<?php
class InicioModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    // Lo de hoy en una sola fila: cuánto se vendió y en cuántas ventas, cuánto entró en efectivo y
    // cuánto por QR, y las ventas de hoy que se anularon. "hoy" es la fecha según el reloj de la
    // base, el mismo que anota cada venta.
    // - El efectivo y el QR se separan igual que en el cierre de caja (CajaModel::resumenVentasCaja):
    //   una venta mixta reparte su total entre los dos.
    // - Una venta anulada no cuenta en lo vendido: su dinero se devolvió.
    public function resumenDeHoy()
    {
        $sql = "SELECT
                    CURDATE() AS hoy,
                    COALESCE(SUM(CASE WHEN estado = 'vigente' THEN 1 ELSE 0 END), 0) AS ventas,
                    COALESCE(SUM(CASE WHEN estado = 'vigente' THEN total_venta ELSE 0 END), 0) AS vendido,
                    COALESCE(SUM(CASE
                        WHEN estado <> 'vigente' OR metodo_pago = 'qr' THEN 0
                        WHEN metodo_pago = 'mixto' THEN COALESCE(monto_efectivo, 0)
                        ELSE total_venta END), 0) AS efectivo,
                    COALESCE(SUM(CASE
                        WHEN estado <> 'vigente' THEN 0
                        WHEN metodo_pago = 'qr' THEN total_venta
                        WHEN metodo_pago = 'mixto' THEN COALESCE(monto_qr, 0)
                        ELSE 0 END), 0) AS qr,
                    COALESCE(SUM(CASE WHEN estado = 'anulada' THEN 1 ELSE 0 END), 0) AS anuladas,
                    COALESCE(SUM(CASE WHEN estado = 'anulada' THEN total_venta ELSE 0 END), 0) AS monto_anulado
                FROM venta
                WHERE fecha_venta >= CURDATE() AND fecha_venta < CURDATE() + INTERVAL 1 DAY";
        return $this->select_all($sql)[0];
    }

    // Lo vendido cada día en los últimos $dias días de calendario, contando hoy. Sale una fila por
    // día con ventas, en orden; los días sin ventas no salen (los completa el controlador con cero).
    // Las anuladas no cuentan.
    public function ventasPorDia(int $dias)
    {
        $sql = "SELECT DATE_FORMAT(fecha_venta, '%Y-%m-%d') AS dia, COUNT(*) AS ventas, SUM(total_venta) AS vendido
                FROM venta
                WHERE fecha_venta >= CURDATE() - INTERVAL ? DAY AND fecha_venta < CURDATE() + INTERVAL 1 DAY
                  AND estado = 'vigente'
                GROUP BY DATE_FORMAT(fecha_venta, '%Y-%m-%d')
                ORDER BY dia";
        return $this->select_all($sql, [$dias - 1]);
    }

    // Lo vendido en el mes en curso, sin las anuladas. El mes va de su día 1 a su último día, con
    // el año incluido: así no se mezcla noviembre de este año con noviembre de otros años.
    public function vendidoEsteMes()
    {
        $sql = "SELECT COALESCE(SUM(total_venta), 0) AS vendido
                FROM venta
                WHERE fecha_venta >= CURDATE() - INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY
                  AND fecha_venta < LAST_DAY(CURDATE()) + INTERVAL 1 DAY
                  AND estado = 'vigente'";
        return (float) $this->select_all($sql)[0]['vendido'];
    }

    // Las cajas abiertas en este momento, de la más antigua a la más nueva, con quién abrió cada una.
    // "dias_abierta" son los días de calendario que lleva abierta (0 = se abrió hoy).
    public function cajasAbiertas()
    {
        $sql = "SELECT c.id_caja, c.fecha_apertura,
                       DATEDIFF(CURDATE(), DATE(c.fecha_apertura)) AS dias_abierta,
                       CONCAT(u.nombre, ' ', u.apellido) AS abrio
                FROM caja c
                LEFT JOIN usuario u ON u.id = c.usuario_id
                WHERE c.estado = 'abierta'
                ORDER BY c.fecha_apertura, c.id_caja";
        return $this->select_all($sql);
    }

    // El último cierre de caja: cuándo fue, quién cerró, la diferencia entre lo contado y lo
    // esperado, y si quedó marcado para revisar. Devuelve null si todavía no se cerró ninguna caja.
    public function ultimoCierre()
    {
        $sql = "SELECT c.id_caja, c.fecha_cierre,
                       DATEDIFF(CURDATE(), DATE(c.fecha_cierre)) AS hace_dias,
                       c.diferencia, c.es_anomalia, c.motivo_anomalia,
                       CONCAT(u.nombre, ' ', u.apellido) AS cerro
                FROM caja c
                LEFT JOIN usuario u ON u.id = COALESCE(c.cerrado_por, c.usuario_id)
                WHERE c.estado = 'cerrada'
                ORDER BY c.fecha_cierre DESC, c.id_caja DESC
                LIMIT 1";
        $filas = $this->select_all($sql);
        return $filas ? $filas[0] : null;
    }
}
