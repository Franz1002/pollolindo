<?php
class VentasModel extends Mysql
{
    // La venta descuenta del inventario (presas de pollo y bebidas) en la misma transacción
    use MueveInventario;

    public function __construct()
    {
        parent::__construct();
    }

    // Productos activos con su categoría, para armar la pantalla Vender. sin_stock = 1 si, según el inventario,
    // ya no alcanza para uno (menos presas de las que lleva, o ninguna unidad de la bebida). Solo cuenta lo que ya
    // se controla (se contó o se compró): antes, lo que dice el sistema no es real. Avisa, pero no frena la venta
    public function selectCatalogo()
    {
        $sql = "SELECT m.id_menu, m.nombre_menu, m.precio_menu, m.categoria_id, c.nombre_categoria,
                       CASE WHEN (m.presas > 0 AND p.controlado_desde IS NOT NULL AND p.stock < m.presas)
                              OR (b.controlado_desde IS NOT NULL AND b.stock < 1) THEN 1 ELSE 0 END AS sin_stock
                FROM menu m
                INNER JOIN categoria c ON c.id_categoria = m.categoria_id
                LEFT JOIN articulo b ON b.menu_id = m.id_menu AND b.estado = 'activo'
                LEFT JOIN articulo p ON p.tipo = 'pollo' AND p.estado = 'activo'
                WHERE m.estado = 1
                ORDER BY m.categoria_id ASC, m.id_menu ASC";
        return $this->select_all($sql);
    }

    // Nombre, precio y estado actuales de los productos pedidos (1 = activo, se vende)
    public function selectProductosPorIds(array $ids)
    {
        if (empty($ids)) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT id_menu, nombre_menu, precio_menu, estado FROM menu WHERE id_menu IN ($marcas)";
        return $this->select_all($sql, array_values($ids));
    }

    // Cantidad de mesas que definió el dueño (15 si todavía no hay configuración)
    public function numeroMesas()
    {
        $fila = $this->select("SELECT valor FROM configuracion WHERE clave = 'numero_mesas'");
        $mesas = $fila ? (int) $fila['valor'] : 15;
        return $mesas > 0 ? $mesas : 15;
    }

    // La venta que se guardó con esa clave de cobro, si es de ese usuario (false si no hay).
    // Sirve para no guardar dos veces el mismo cobro y para saber si un cobro sin respuesta se guardó
    public function ventaPorClave(string $clave, int $usuarioId)
    {
        $sql = "SELECT v.id_venta, v.total_venta, v.metodo_pago, t.id_ticket, t.numero_pedido, t.cambio
                FROM venta v
                INNER JOIN ticket t ON t.venta_id = v.id_venta
                WHERE v.clave_cobro = ? AND v.usuario_id = ?
                ORDER BY t.id_ticket ASC
                LIMIT 1";
        return $this->select($sql, [$clave, $usuarioId]);
    }

    // La última venta vigente (no anulada) que el usuario cobró en esa caja, con su ticket (false si no hay)
    public function ultimaVentaDeCaja(int $usuarioId, int $cajaId)
    {
        $sql = "SELECT v.id_venta, v.total_venta, v.fecha_venta, v.tipo_pedido, v.mesa, t.id_ticket, t.numero_pedido
                FROM venta v
                INNER JOIN ticket t ON t.venta_id = v.id_venta
                WHERE v.usuario_id = ? AND v.caja_id = ? AND v.estado = 'vigente'
                ORDER BY v.id_venta DESC, t.id_ticket ASC
                LIMIT 1";
        return $this->select($sql, [$usuarioId, $cajaId]);
    }

    // Guarda la venta, su detalle, su ticket y lo que descuenta del inventario en una sola transacción:
    // si algo falla a la mitad, no queda nada guardado. La clave de cobro va con la venta:
    // si ya hay una venta con esa clave, la base rechaza la nueva (error 1062) y no queda nada
    public function guardarVentaCompleta(array $venta, array $lineas)
    {
        return $this->transaccion(function () use ($venta, $lineas) {
            // La caja se revisa dentro de la transacción y con bloqueo (compartido, como el que ya pone la llave
            // foránea al guardar la venta): si se está cerrando en este mismo instante, el cobro espera y, cuando
            // le toca, la ve cerrada y no guarda nada. Así un cierre nunca deja afuera una venta
            $caja = $this->select("SELECT estado FROM caja WHERE id_caja = ? LOCK IN SHARE MODE", [$venta['caja_id']]);
            if (!$caja || $caja['estado'] !== 'abierta') {
                return ['caja_cerrada' => true];
            }
            $idVenta = $this->insert(
                "INSERT INTO venta (usuario_id, fecha_venta, total_venta, caja_id, tipo_pedido, mesa, nota_pedido, metodo_pago, monto_efectivo, monto_qr, clave_cobro)
                 VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $venta['usuario_id'], $venta['total'], $venta['caja_id'], $venta['tipo_pedido'], $venta['mesa'],
                    $venta['nota_pedido'], $venta['metodo_pago'], $venta['monto_efectivo'], $venta['monto_qr'],
                    $venta['clave_cobro'] ?? null
                ]
            );

            foreach ($lineas as $linea) {
                $this->insert(
                    "INSERT INTO detalle_venta (venta_id, menu_id, cantidad, subtotal, precio_unitario) VALUES (?, ?, ?, ?, ?)",
                    [$idVenta, $linea['menu_id'], $linea['cantidad'], $linea['subtotal'], $linea['precio_unitario']]
                );
            }

            // El número de pedido del día se calcula dentro de la transacción y con bloqueo,
            // para que dos cajas cobrando a la vez no reciban el mismo número
            $fila = $this->select(
                "SELECT COALESCE(MAX(numero_pedido), 0) + 1 AS nuevo_numero
                 FROM ticket WHERE DATE(fecha_emision) = CURDATE() FOR UPDATE"
            );
            $numeroPedido = $fila ? (int) $fila['nuevo_numero'] : 1;

            $idTicket = $this->insert(
                "INSERT INTO ticket (venta_id, cliente_id, fecha_emision, numero_pedido, emitido_por, descuento, total, efectivo_recibido, cambio)
                 VALUES (?, NULL, NOW(), ?, ?, ?, ?, ?, ?)",
                [
                    $idVenta, $numeroPedido, $venta['usuario_id'], $venta['descuento'],
                    $venta['total'], $venta['efectivo_recibido'], $venta['cambio']
                ]
            );

            // Lo que descuenta del inventario: las presas de pollo y las bebidas que se cuentan por unidad
            $this->descontarVenta((int) $idVenta, array_column($lineas, 'cantidad', 'menu_id'), (int) $venta['usuario_id']);

            return ['id_venta' => (int) $idVenta, 'id_ticket' => (int) $idTicket, 'numero_pedido' => $numeroPedido];
        });
    }

    public function getTicketById($ticket_id)
    {
        if (is_numeric($ticket_id)) {
            $sql = "SELECT 
                        t.id_ticket, 
                        v.fecha_venta, 
                        c.nombre_cliente, 
                        dv.cantidad, 
                        m.nombre_menu, 
                        m.precio_menu, 
                        dv.subtotal, 
                        t.descuento, 
                        t.total, 
                        t.numero_pedido, 
                        u.nombre AS usuario_nombre, 
                        u.apellido AS usuario_apellido,
                        t.efectivo_recibido,
                        t.cambio,
                        dv.precio_unitario,
                        v.tipo_pedido,
                        v.mesa,
                        v.nota_pedido,
                        v.metodo_pago,
                        v.monto_qr
                    FROM ticket t
                    LEFT JOIN venta v ON t.venta_id = v.id_venta
                    LEFT JOIN cliente c ON t.cliente_id = c.id_cliente
                    LEFT JOIN detalle_venta dv ON v.id_venta = dv.venta_id
                    LEFT JOIN menu m ON dv.menu_id = m.id_menu
                    LEFT JOIN usuario u ON v.usuario_id = u.id
                    WHERE t.id_ticket = ?
                    ORDER BY dv.id_detalle";

            // Ejecutar la consulta y obtener todos los registros
            $request = $this->select_all($sql, [(int)$ticket_id]);

            return $request;
        } else {
            return null;
        }
    }
}