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
    // - El efectivo y el QR se separan con la misma regla que el cierre de caja y los reportes
    //   (RepartoDelCobro): una venta mixta reparte su total entre los dos.
    // - Una venta anulada no cuenta en lo vendido: su dinero se devolvió.
    public function resumenDeHoy()
    {
        $sql = "SELECT
                    CURDATE() AS hoy,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN 1 ELSE 0 END), 0) AS ventas,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN v.total_venta ELSE 0 END), 0) AS vendido,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . RepartoDelCobro::efectivo() . " ELSE 0 END), 0) AS efectivo,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . RepartoDelCobro::qr() . " ELSE 0 END), 0) AS qr,
                    COALESCE(SUM(CASE WHEN v.estado = 'anulada' THEN 1 ELSE 0 END), 0) AS anuladas,
                    COALESCE(SUM(CASE WHEN v.estado = 'anulada' THEN v.total_venta ELSE 0 END), 0) AS monto_anulado
                FROM venta v
                WHERE v.fecha_venta >= CURDATE() AND v.fecha_venta < CURDATE() + INTERVAL 1 DAY";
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
    // esperado, y si quedó marcado para revisar. Además, hace cuántos días se abrió esa caja y si
    // tuvo ventas (para saber si con ese cierre terminó el día) y, si ya se revisó, cómo quedó y qué pasó.
    // Devuelve null si todavía no se cerró ninguna caja.
    public function ultimoCierre()
    {
        $sql = "SELECT c.id_caja, c.fecha_cierre,
                       DATEDIFF(CURDATE(), DATE(c.fecha_cierre)) AS hace_dias,
                       DATEDIFF(CURDATE(), DATE(c.fecha_apertura)) AS abierta_hace_dias,
                       EXISTS (SELECT 1 FROM venta v WHERE v.caja_id = c.id_caja) AS vendio,
                       c.diferencia, c.es_anomalia, c.motivo_anomalia, c.revision, c.revision_nota,
                       CONCAT(u.nombre, ' ', u.apellido) AS cerro
                FROM caja c
                LEFT JOIN usuario u ON u.id = COALESCE(c.cerrado_por, c.usuario_id)
                WHERE c.estado = 'cerrada'
                ORDER BY c.fecha_cierre DESC, c.id_caja DESC
                LIMIT 1";
        $filas = $this->select_all($sql);
        return $filas ? $filas[0] : null;
    }

    // Los cierres de hoy y de ayer que quedaron para revisar y todavía nadie revisó: cuántos son y hace cuántos días
    // fue el más nuevo (0 = hoy, 1 = ayer)
    public function cierresParaRevisar()
    {
        $sql = "SELECT COUNT(*) AS cuantos, MIN(DATEDIFF(CURDATE(), DATE(fecha_cierre))) AS hace_dias
                FROM caja
                WHERE estado = 'cerrada' AND es_anomalia = 1 AND revision IS NULL AND fecha_cierre >= CURDATE() - INTERVAL 1 DAY";
        return $this->select_all($sql)[0];
    }

    // El pollo del inventario: lo que hay (en presas), el mínimo que puso el dueño y cuántos días de calendario
    // lleva controlado ("dias_controlado": 0 si se contó o se compró por primera vez hoy; null si todavía no).
    // Devuelve null si el inventario no tiene el pollo.
    public function pollo()
    {
        $sql = "SELECT id_articulo, stock, minimo, DATEDIFF(CURDATE(), DATE(controlado_desde)) AS dias_controlado
                FROM articulo
                WHERE tipo = 'pollo' AND estado = 'activo'";
        $filas = $this->select_all($sql);
        return $filas ? $filas[0] : null;
    }

    // Las presas que salieron en los últimos $dias días completos (hoy no cuenta: todavía no terminó), por
    // ventas (lo que devolvió una anulación se descuenta) y por salidas sin venta (personal, cortesía, daño,
    // sobrante del cierre y otro). Las compras y los conteos no cuentan: no son lo que se usa cada día.
    public function presasQueSalieron(int $idArticulo, int $dias): int
    {
        $sql = "SELECT COALESCE(-SUM(cantidad), 0) AS salio
                FROM movimiento_inventario
                WHERE articulo_id = ? AND tipo IN ('venta', 'anulacion', 'salida')
                  AND fecha >= CURDATE() - INTERVAL ? DAY AND fecha < CURDATE()";
        return (int) $this->select_all($sql, [$idArticulo, $dias])[0]['salio'];
    }

    // Las presas cocidas que sobraron ayer, anotadas al cerrar las cajas
    public function sobranteDeAyer(int $idArticulo): int
    {
        $sql = "SELECT COALESCE(-SUM(cantidad), 0) AS sobro
                FROM movimiento_inventario
                WHERE articulo_id = ? AND tipo = 'salida' AND motivo = 'sobrante'
                  AND fecha >= CURDATE() - INTERVAL 1 DAY AND fecha < CURDATE()";
        return (int) $this->select_all($sql, [$idArticulo])[0]['sobro'];
    }

    // Cuántas bebidas hay que reponer: las que se cuentan y llegaron a su mínimo o se acabaron. Es la regla del
    // filtro "Para reponer" de Inventario; como el mínimo nunca es negativo, "se acabó" ya entra en "stock <= minimo".
    public function bebidasPorReponer(): int
    {
        $sql = "SELECT COUNT(*) AS cuantas
                FROM articulo
                WHERE tipo = 'bebida' AND estado = 'activo' AND controlado_desde IS NOT NULL AND stock <= minimo";
        return (int) $this->select_all($sql)[0]['cuantas'];
    }
}
