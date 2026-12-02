<?php
// Lo que mueve el inventario, escrito en un solo lugar: lo usan la venta (descuenta), la anulación (devuelve),
// el cierre de caja (el sobrante) y la pantalla Inventario (compras, salidas y conteos).
// Cada movimiento cambia el stock del artículo y queda en el historial (kardex) con lo que quedó después.
// Todo va DENTRO de la transacción de quien lo usa: la fila del artículo queda bloqueada (FOR UPDATE) hasta
// que esa transacción termina, así dos movimientos a la vez nunca pierden uno; y si algo falla, no queda
// ni la venta sin su movimiento ni el movimiento sin su venta.
trait MueveInventario
{
    // El artículo, bloqueado hasta el final de la transacción (false si no existe o ya no se cuenta)
    protected function bloquearArticulo(int $idArticulo)
    {
        return $this->select("SELECT id_articulo, tipo, stock, costo_promedio, controlado_desde FROM articulo
                               WHERE id_articulo = ? AND estado = 'activo' FOR UPDATE", [$idArticulo]);
    }

    // Anota un movimiento: el stock pasa a ser el de antes más $cantidad (positiva si entra, negativa si sale).
    // $datos: costo_total (compra), motivo y detalle (salida), venta_id, caja_id y clave. Devuelve el artículo
    // como quedó, por si en la misma transacción se mueve otra vez
    protected function anotarMovimiento(array $articulo, string $tipo, int $cantidad, int $usuarioId, array $datos = []): array
    {
        $saldo = (int) $articulo['stock'] + $cantidad;
        $this->update("UPDATE articulo SET stock = ? WHERE id_articulo = ?", [$saldo, $articulo['id_articulo']]);
        $this->insert(
            "INSERT INTO movimiento_inventario (articulo_id, tipo, cantidad, saldo, costo_total, motivo, detalle, venta_id, caja_id, usuario_id, clave)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $articulo['id_articulo'], $tipo, $cantidad, $saldo, $datos['costo_total'] ?? null, $datos['motivo'] ?? null,
                $datos['detalle'] ?? null, $datos['venta_id'] ?? null, $datos['caja_id'] ?? null, $usuarioId, $datos['clave'] ?? null,
            ]
        );
        $articulo['stock'] = $saldo;
        return $articulo;
    }

    // Lo que descuenta una venta: las presas de pollo de sus productos y una unidad de cada bebida que se cuenta.
    // $cantidades: [id_menu => cantidad vendida]. Un movimiento por artículo (sumado), siempre en el mismo orden
    // (por número): así dos ventas a la vez no se traban esperándose una a otra. La venta nunca se frena:
    // si el sistema cree que no hay, el stock queda negativo y la pantalla lo avisa
    protected function descontarVenta(int $idVenta, array $cantidades, int $usuarioId): void
    {
        if (!$cantidades) {
            return;
        }
        $marcas = implode(',', array_fill(0, count($cantidades), '?'));
        $productos = $this->select_all(
            "SELECT m.id_menu, m.presas, b.id_articulo AS bebida, p.id_articulo AS pollo
               FROM menu m
               LEFT JOIN articulo b ON b.menu_id = m.id_menu AND b.estado = 'activo'
               LEFT JOIN articulo p ON p.tipo = 'pollo' AND p.estado = 'activo'
              WHERE m.id_menu IN ($marcas)",
            array_keys($cantidades)
        );
        $porArticulo = [];
        foreach ($productos as $producto) {
            $vendidos = (int) $cantidades[(int) $producto['id_menu']];
            if ((int) $producto['presas'] > 0 && $producto['pollo'] !== null) {
                $porArticulo[(int) $producto['pollo']] = ($porArticulo[(int) $producto['pollo']] ?? 0) + $vendidos * (int) $producto['presas'];
            }
            if ($producto['bebida'] !== null) {
                $porArticulo[(int) $producto['bebida']] = ($porArticulo[(int) $producto['bebida']] ?? 0) + $vendidos;
            }
        }
        ksort($porArticulo);
        foreach ($porArticulo as $idArticulo => $cantidad) {
            $articulo = $this->bloquearArticulo($idArticulo);
            if ($articulo && $cantidad > 0) {
                $this->anotarMovimiento($articulo, 'venta', -$cantidad, $usuarioId, ['venta_id' => $idVenta]);
            }
        }
    }

    // Una venta anulada devuelve justo lo que descontó (aunque después haya cambiado cuántas presas lleva el
    // producto). Las ventas de antes del inventario no descontaron nada: no devuelven nada. Si después de la venta
    // ese artículo se contó, no se devuelve: el conteo ya dejó lo que había de verdad (si las presas no se sirvieron,
    // ya las contó; si se sirvieron, ya no estaban), y devolverlas las contaría dos veces
    protected function devolverVenta(int $idVenta, int $usuarioId): void
    {
        $descontado = $this->select_all(
            "SELECT articulo_id, -SUM(cantidad) AS cantidad, MAX(id_movimiento) AS ultimo FROM movimiento_inventario
              WHERE venta_id = ? AND tipo = 'venta' GROUP BY articulo_id ORDER BY articulo_id",
            [$idVenta]
        );
        foreach ($descontado as $fila) {
            // Aunque el artículo ya no se cuente por unidad, lo que salió vuelve a su lugar
            $articulo = $this->select("SELECT id_articulo, tipo, stock, costo_promedio, controlado_desde FROM articulo WHERE id_articulo = ? FOR UPDATE", [(int) $fila['articulo_id']]);
            $contadoDespues = $this->select(
                "SELECT id_movimiento FROM movimiento_inventario WHERE articulo_id = ? AND tipo IN ('conteo', 'inicial') AND id_movimiento > ? LIMIT 1",
                [(int) $fila['articulo_id'], (int) $fila['ultimo']]
            );
            if ($articulo && !$contadoDespues && (int) $fila['cantidad'] > 0) {
                $this->anotarMovimiento($articulo, 'anulacion', (int) $fila['cantidad'], $usuarioId, ['venta_id' => $idVenta]);
            }
        }
    }

    // Las presas cocidas que sobraron al cerrar la caja: salen del inventario como sobrante de ese cierre
    protected function anotarSobrante(int $idCaja, int $presas, int $usuarioId): void
    {
        if ($presas <= 0) {
            return;
        }
        // Primero se busca cuál es (sin bloquear) y después se bloquea solo su fila, por su número: buscar "el pollo"
        // con bloqueo recorrería todos los artículos y frenaría las ventas de bebidas mientras se cierra la caja
        $id = $this->select("SELECT id_articulo FROM articulo WHERE tipo = 'pollo'");
        $pollo = $id ? $this->bloquearArticulo((int) $id['id_articulo']) : false;
        if ($pollo) {
            $this->anotarMovimiento($pollo, 'salida', -$presas, $usuarioId, ['motivo' => 'sobrante', 'caja_id' => $idCaja]);
        }
    }
}
