<?php
class ReportesModel extends Mysql
{
    // Cuánto de una venta entró en efectivo y cuánto por QR sale de RepartoDelCobro: la misma regla del cierre de caja y de Inicio
    // Las ventas (v) de un período: desde el inicio del primer día hasta antes del día siguiente al último
    private const ENTRE_FECHAS = "v.fecha_venta >= ? AND v.fecha_venta < ?";

    // Para qué salió del inventario (m) algo que no se vendió: "personal" (almuerzo y cena), "sobrante" (del cierre),
    // "danio", "cortesia" (cortesía y otros) y, en un conteo, lo que faltó ("falto") o lo que sobró ("sobro").
    // Una sola regla para el reporte del pollo y para su costo
    private const PARA_QUE = "CASE WHEN m.tipo = 'conteo' THEN (CASE WHEN m.cantidad < 0 THEN 'falto' ELSE 'sobro' END)
                                   WHEN m.motivo IN ('almuerzo', 'cena') THEN 'personal'
                                   WHEN m.motivo = 'sobrante' THEN 'sobrante'
                                   WHEN m.motivo = 'danio' THEN 'danio'
                                   ELSE 'cortesia' END";

    public function __construct()
    {
        parent::__construct();
    }

    // Una caja para su arqueo: quién la abrió y la cerró, y lo que se guardó al cerrarla
    public function cajaParaArqueo(int $idCaja)
    {
        $sql = "SELECT c.id_caja, c.fecha_apertura, c.fecha_cierre, c.estado, c.efectivo_esperado,
                       c.efectivo_declarado, c.diferencia, c.es_anomalia, c.fondo_inicial, c.total_salidas, c.tolerancia, c.motivo_anomalia,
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

    // Las salidas de dinero de una caja, en el orden en que se anotaron: cuándo, para qué, quién y cuánto,
    // y las anuladas con quién las anuló y por qué
    public function salidasDeCaja(int $idCaja)
    {
        $sql = "SELECT s.fecha, s.motivo, s.detalle, s.monto, s.estado, s.motivo_anulacion,
                       CONCAT(u.nombre, ' ', u.apellido) AS quien,
                       CONCAT(ua.nombre, ' ', ua.apellido) AS anulo
                FROM salida_caja s
                INNER JOIN usuario u ON u.id = s.usuario_id
                LEFT JOIN usuario ua ON ua.id = s.anulada_por
                WHERE s.caja_id = ?
                ORDER BY s.fecha, s.id_salida";
        return $this->select_all($sql, [$idCaja]);
    }

    // El pollo de una caja, en presas: lo que salió con sus ventas (lo que devolvió una anulación ya está restado, con
    // la misma regla del reporte del pollo) y lo que sobró al cerrarla. "movimientos" dice si la caja movió el pollo:
    // las cajas de antes del inventario no lo movieron, y su arqueo no lleva esta parte
    public function polloDeCaja(int $idCaja): array
    {
        $sql = "SELECT COUNT(*) AS movimientos, COALESCE(SUM(x.vendidas), 0) AS vendidas, COALESCE(SUM(x.sobrante), 0) AS sobrante
                FROM (
                    SELECT -m.cantidad AS vendidas, 0 AS sobrante
                    FROM venta v
                    INNER JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                    INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                    WHERE v.caja_id = ? AND a.tipo = 'pollo'
                    UNION ALL
                    SELECT 0, -m.cantidad
                    FROM movimiento_inventario m
                    INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                    WHERE m.caja_id = ? AND m.motivo = 'sobrante' AND a.tipo = 'pollo'
                ) x";
        $fila = $this->select($sql, [$idCaja, $idCaja]);
        return ['movimientos' => (int) ($fila['movimientos'] ?? 0), 'vendidas' => (int) ($fila['vendidas'] ?? 0), 'sobrante' => (int) ($fila['sobrante'] ?? 0)];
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
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . RepartoDelCobro::efectivo() . " ELSE 0 END), 0) AS efectivo,
                    COALESCE(SUM(CASE WHEN v.estado = 'vigente' THEN " . RepartoDelCobro::qr() . " ELSE 0 END), 0) AS qr,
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
                       SUM(" . RepartoDelCobro::efectivo() . ") AS efectivo, SUM(" . RepartoDelCobro::qr() . ") AS qr, SUM(v.total_venta) AS vendido
                FROM venta v
                WHERE " . self::ENTRE_FECHAS . " AND v.estado = 'vigente'
                GROUP BY DATE_FORMAT(v.fecha_venta, '%Y-%m-%d')
                ORDER BY dia DESC";
        return $this->select_all($sql, $this->limites($desde, $hasta));
    }

    // El pollo y las bebidas que salieron del inventario entre dos días (los dos incluidos), sumados por artículo,
    // día y para qué ("que"): "vendidas" y lo de PARA_QUE, siempre en presas o unidades y en positivo.
    // Lo vendido cuenta el día de la venta, y lo que devolvió su anulación se resta de ese mismo día: una venta
    // anulada no suma, como en el reporte de ventas. Las salidas y los conteos cuentan el día en que se anotaron
    public function salidasDelInventario(string $desde, string $hasta)
    {
        [$inicio, $fin] = $this->limites($desde, $hasta);
        $sql = "SELECT s.articulo_id, a.tipo, COALESCE(me.nombre_menu, 'Pollo') AS nombre, s.dia, s.que, s.cuanto
                FROM (
                    SELECT x.articulo_id, x.dia, x.que, SUM(x.cuanto) AS cuanto
                    FROM (
                        SELECT m.articulo_id, DATE(v.fecha_venta) AS dia, 'vendidas' AS que, -m.cantidad AS cuanto
                        FROM venta v
                        INNER JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                        WHERE " . self::ENTRE_FECHAS . "
                        UNION ALL
                        SELECT m.articulo_id, DATE(m.fecha) AS dia, " . self::PARA_QUE . " AS que, ABS(m.cantidad) AS cuanto
                        FROM movimiento_inventario m
                        WHERE m.fecha >= ? AND m.fecha < ? AND m.tipo IN ('salida', 'conteo') AND m.cantidad <> 0
                    ) x
                    GROUP BY x.articulo_id, x.dia, x.que
                ) s
                INNER JOIN articulo a ON a.id_articulo = s.articulo_id
                LEFT JOIN menu me ON me.id_menu = a.menu_id
                ORDER BY s.articulo_id, s.dia, s.que";
        return $this->select_all($sql, [$inicio, $fin, $inicio, $fin]);
    }

    // Lo que costaron en bolivianos las presas de pollo que salieron sin venderse entre dos días, por para qué
    // (PARA_QUE): cada presa al costo promedio que tenía el pollo cuando salió. Ese costo solo cambia con las
    // compras, así que se rehace con ellas, con la misma regla y el mismo redondeo que InventarioModel::registrarCompra.
    // Las presas que salieron antes de la primera compra no tienen costo conocido: se cuentan aparte ("sin_costo")
    public function costoDelPolloQueSalio(string $desde, string $hasta): array
    {
        $resultado = ['bs' => ['personal' => 0.0, 'sobrante' => 0.0, 'danio' => 0.0, 'cortesia' => 0.0, 'falto' => 0.0], 'sin_costo' => 0];
        $pollo = $this->select("SELECT id_articulo FROM articulo WHERE tipo = 'pollo'");
        if (!$pollo) {
            return $resultado;
        }
        [$inicio, $fin] = $this->limites($desde, $hasta);
        $compras = $this->select_all(
            "SELECT id_movimiento, cantidad, saldo, costo_total FROM movimiento_inventario
              WHERE articulo_id = ? AND tipo = 'compra' AND fecha < ? ORDER BY id_movimiento",
            [$pollo['id_articulo'], $fin]
        );
        $salidas = $this->select_all(
            "SELECT m.id_movimiento, -m.cantidad AS presas, " . self::PARA_QUE . " AS que FROM movimiento_inventario m
              WHERE m.articulo_id = ? AND m.fecha >= ? AND m.fecha < ? AND m.tipo IN ('salida', 'conteo') AND m.cantidad < 0
              ORDER BY m.id_movimiento",
            [$pollo['id_articulo'], $inicio, $fin]
        );
        $costo = 0.0;
        $siguiente = 0;
        foreach ($salidas as $salida) {
            // El costo que dejó la última compra anterior a esta salida
            while ($siguiente < count($compras) && (int) $compras[$siguiente]['id_movimiento'] < (int) $salida['id_movimiento']) {
                $compra = $compras[$siguiente++];
                $cantidad = (int) $compra['cantidad'];
                $antes = (int) $compra['saldo'] - $cantidad;
                $costo = round($antes > 0 && $costo > 0
                    ? ($antes * $costo + (float) $compra['costo_total']) / ($antes + $cantidad)
                    : (float) $compra['costo_total'] / $cantidad, 4);
            }
            if ($costo > 0 && isset($resultado['bs'][$salida['que']])) {
                $resultado['bs'][$salida['que']] += (int) $salida['presas'] * $costo;
            } else {
                $resultado['sin_costo'] += (int) $salida['presas'];
            }
        }
        return $resultado;
    }

    // Los dos valores de ENTRE_FECHAS para un período que llega como dos días ("2026-11-01", "2026-11-29"):
    // el último día entra completo porque se compara con el inicio del día siguiente
    private function limites(string $desde, string $hasta): array
    {
        return [$desde . ' 00:00:00', date('Y-m-d', strtotime($hasta . ' +1 day')) . ' 00:00:00'];
    }

    // Todas las cajas, de la más nueva a la más antigua: cuándo y quién la abrió y la cerró, lo vendido y
    // cómo salió el cierre. "dias_abierta" son los días de calendario desde que se abrió (0 = hoy)
    public function cajas()
    {
        $sql = "SELECT c.id_caja, c.estado, c.fecha_apertura, c.fecha_cierre, c.efectivo_esperado,
                       c.efectivo_declarado, c.diferencia, c.es_anomalia, c.motivo_anomalia, c.fondo_inicial,
                       c.revision, c.revision_nota,
                       (SELECT COALESCE(SUM(s.monto), 0) FROM salida_caja s
                         WHERE s.caja_id = c.id_caja AND s.estado = 'vigente') AS salidas,
                       DATEDIFF(CURDATE(), DATE(c.fecha_apertura)) AS dias_abierta,
                       CONCAT(ua.nombre, ' ', ua.apellido) AS abrio,
                       CONCAT(uc.nombre, ' ', uc.apellido) AS cerro,
                       (SELECT COALESCE(SUM(v.total_venta), 0) FROM venta v
                         WHERE v.caja_id = c.id_caja AND v.estado = 'vigente') AS vendido
                FROM caja c
                LEFT JOIN usuario ua ON ua.id = c.usuario_id
                LEFT JOIN usuario uc ON uc.id = c.cerrado_por
                ORDER BY c.id_caja DESC";
        return $this->select_all($sql);
    }

    // Lo que dijo el administrador al revisar un cierre: 'revision' (cómo quedó, qué pasó, quién y cuándo; null si
    // todavía no se revisó) y 'version', la huella de la revisión tal como está (también sin revisar): la ventana la
    // manda al guardar y, si mientras tanto otra persona la cambió, no se guarda encima
    public function revisionDeCaja(int $idCaja): array
    {
        $fila = $this->select("SELECT c.revision, c.revision_nota, c.revisada_por, c.fecha_revision, CONCAT(u.nombre, ' ', u.apellido) AS quien
                               FROM caja c LEFT JOIN usuario u ON u.id = c.revisada_por
                               WHERE c.id_caja = ?", [$idCaja]);
        if (!$fila) {
            return ['revision' => null, 'version' => ''];
        }
        return [
            'revision' => $fila['revision'] === null ? null : ['valor' => (string) $fila['revision'], 'nota' => (string) ($fila['revision_nota'] ?? ''),
                'quien' => (string) $fila['quien'], 'cuando' => (string) $fila['fecha_revision']],
            'version' => self::huellaDeRevision($fila),
        ];
    }

    // Guarda la revisión de un cierre: "cierto" (faltó o sobró dinero, o algo se anotó mal) o "falsa" (falsa alarma),
    // con lo que pasó (opcional), quién y cuándo. Con la caja bloqueada: solo un cierre que quedó para revisar (la
    // base tampoco admite otra cosa) y solo si la revisión sigue como la vio la ventana ($version). Una revisión se
    // puede corregir: queda la última, con quién y cuándo. Devuelve 'bien', 'cambio' (otra persona la cambió mientras
    // tanto: no se guardó), 'no_existe' o 'no_se_revisa'
    public function guardarRevision(int $idCaja, string $revision, ?string $nota, int $usuarioId, string $version): string
    {
        return $this->transaccion(function () use ($idCaja, $revision, $nota, $usuarioId, $version) {
            $caja = $this->select("SELECT estado, es_anomalia, revision, revision_nota, revisada_por, fecha_revision
                                   FROM caja WHERE id_caja = ? FOR UPDATE", [$idCaja]);
            if (!$caja) {
                return 'no_existe';
            }
            if ($caja['estado'] !== 'cerrada' || (int) $caja['es_anomalia'] !== 1) {
                return 'no_se_revisa';
            }
            if (!hash_equals(self::huellaDeRevision($caja), $version)) {
                // El mismo guardado enviado otra vez (la respuesta no llegó): ya quedó como se quería
                return $caja['revision'] === $revision && (string) ($caja['revision_nota'] ?? '') === (string) ($nota ?? '') ? 'bien' : 'cambio';
            }
            $this->update("UPDATE caja SET revision = ?, revision_nota = ?, revisada_por = ?, fecha_revision = NOW() WHERE id_caja = ?",
                [$revision, $nota, $usuarioId, $idCaja]);
            return 'bien';
        });
    }

    // 16 caracteres de un SHA-256 de cómo quedó la revisión, quién y cuándo (vacío si no se revisó)
    private static function huellaDeRevision(array $fila): string
    {
        return substr(hash('sha256', implode('|', [$fila['revision'] ?? '', $fila['revision_nota'] ?? '',
            $fila['revisada_por'] ?? '', $fila['fecha_revision'] ?? ''])), 0, 16);
    }
}
