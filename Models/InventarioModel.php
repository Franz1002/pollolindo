<?php
// Inventario: lo que hay (el pollo, en presas, y cada bebida envasada), las compras, las salidas sin venta,
// los conteos y el historial de movimientos (kardex). Lo que mueve el stock está en MueveInventario
class InventarioModel extends Mysql
{
    use MueveInventario;

    public function __construct()
    {
        parent::__construct();
    }

    // "Hoy" según la base, el mismo reloj que anota cada movimiento
    public function hoy(): string
    {
        return (string) $this->select("SELECT CURDATE() AS hoy")['hoy'];
    }

    // Lo que se cuenta: primero el pollo y después las bebidas en el orden de la carta. El nombre de una bebida
    // es el de su producto; se_vende = 0 si su producto se desactivó
    public function existencias(): array
    {
        return $this->select_all(
            "SELECT a.id_articulo, a.tipo, COALESCE(m.nombre_menu, 'Pollo') AS nombre, a.stock, a.minimo, a.costo_promedio,
                    a.controlado_desde, CASE WHEN m.id_menu IS NULL OR m.estado = 1 THEN 1 ELSE 0 END AS se_vende
               FROM articulo a
               LEFT JOIN menu m ON m.id_menu = a.menu_id
              WHERE a.estado = 'activo'
              ORDER BY a.menu_id IS NOT NULL, m.categoria_id, a.menu_id"
        );
    }

    // Un artículo que se cuenta, con su nombre (false si no existe o ya no se cuenta)
    public function articulo(int $idArticulo)
    {
        return $this->select(
            "SELECT a.id_articulo, a.tipo, COALESCE(m.nombre_menu, 'Pollo') AS nombre, a.stock, a.minimo, a.controlado_desde
               FROM articulo a
               LEFT JOIN menu m ON m.id_menu = a.menu_id
              WHERE a.id_articulo = ? AND a.estado = 'activo'",
            [$idArticulo]
        );
    }

    // Los movimientos anotados con esa clave (la misma compra, salida o conteo enviado otra vez)
    public function movimientosPorClave(string $clave): array
    {
        return $this->select_all(
            "SELECT mv.articulo_id, mv.tipo, mv.cantidad, mv.saldo, mv.costo_total, mv.motivo, mv.detalle, mv.usuario_id, a.tipo AS tipo_articulo
               FROM movimiento_inventario mv
               INNER JOIN articulo a ON a.id_articulo = mv.articulo_id
              WHERE mv.clave = ?
              ORDER BY mv.articulo_id",
            [$clave]
        );
    }

    // El historial (kardex) entre dos fechas (la final no se incluye), el más nuevo primero; si se indica,
    // de un solo artículo. Con el pedido de la venta, la caja del sobrante y quién lo hizo
    public function movimientos(string $desde, string $hastaExclusivo, int $idArticulo = 0): array
    {
        $valores = [$desde, $hastaExclusivo];
        $deUno = '';
        if ($idArticulo > 0) {
            $deUno = ' AND mv.articulo_id = ?';
            $valores[] = $idArticulo;
        }
        return $this->select_all(
            "SELECT mv.id_movimiento, mv.fecha, mv.tipo, mv.cantidad, mv.saldo, mv.costo_total, mv.motivo, mv.detalle, mv.caja_id,
                    a.tipo AS tipo_articulo, COALESCE(m.nombre_menu, 'Pollo') AS articulo,
                    (SELECT t.numero_pedido FROM ticket t WHERE t.venta_id = mv.venta_id ORDER BY t.id_ticket LIMIT 1) AS numero_pedido,
                    CONCAT(u.nombre, ' ', u.apellido) AS usuario
               FROM movimiento_inventario mv
               INNER JOIN articulo a ON a.id_articulo = mv.articulo_id
               LEFT JOIN menu m ON m.id_menu = a.menu_id
               INNER JOIN usuario u ON u.id = mv.usuario_id
              WHERE mv.fecha >= ? AND mv.fecha < ?$deUno
              ORDER BY mv.id_movimiento DESC",
            $valores
        );
    }

    // Lo que salió hoy sin venderse (también el sobrante de los cierres de hoy), lo más nuevo primero
    public function salidasDeHoy(): array
    {
        return $this->select_all(
            "SELECT mv.id_movimiento, mv.fecha, mv.cantidad, mv.motivo, mv.detalle, mv.caja_id,
                    a.tipo AS tipo_articulo, COALESCE(m.nombre_menu, 'Pollo') AS articulo,
                    CONCAT(u.nombre, ' ', u.apellido) AS usuario
               FROM movimiento_inventario mv
               INNER JOIN articulo a ON a.id_articulo = mv.articulo_id
               LEFT JOIN menu m ON m.id_menu = a.menu_id
               INNER JOIN usuario u ON u.id = mv.usuario_id
              WHERE mv.tipo = 'salida' AND mv.fecha >= CURDATE()
              ORDER BY mv.id_movimiento DESC"
        );
    }

    // Una compra: suma lo comprado y actualiza el costo promedio. Si el artículo todavía no se controlaba, antes
    // se anota el punto de partida: se toma como que no había nada (si había, un conteo lo corrige).
    // $cantidad en presas o unidades; $total, lo que se pagó. Devuelve el artículo como quedó, o null si no existe
    public function registrarCompra(int $idArticulo, int $cantidad, float $total, ?string $detalle, int $usuarioId, string $clave): ?array
    {
        return $this->transaccion(function () use ($idArticulo, $cantidad, $total, $detalle, $usuarioId, $clave) {
            $articulo = $this->bloquearArticulo($idArticulo);
            if (!$articulo) {
                return null;
            }
            $primera = $articulo['controlado_desde'] === null;
            if ($primera) {
                $articulo = $this->anotarMovimiento($articulo, 'inicial', -(int) $articulo['stock'], $usuarioId,
                    ['detalle' => 'Primera compra: se toma como que no había']);
                $this->update("UPDATE articulo SET controlado_desde = NOW() WHERE id_articulo = ?", [$idArticulo]);
            }
            // Costo promedio ponderado: lo que valía lo que había más lo que se pagó, entre todo lo que hay.
            // Si no había nada (o no se sabía cuánto costaba), vale lo de esta compra
            $antes = (int) $articulo['stock'];
            $costoAntes = (float) $articulo['costo_promedio'];
            $costo = $antes > 0 && $costoAntes > 0
                ? ($antes * $costoAntes + $total) / ($antes + $cantidad)
                : $total / $cantidad;
            $this->update("UPDATE articulo SET costo_promedio = ? WHERE id_articulo = ?", [round($costo, 4), $idArticulo]);
            $articulo = $this->anotarMovimiento($articulo, 'compra', $cantidad, $usuarioId,
                ['costo_total' => number_format($total, 2, '.', ''), 'detalle' => $detalle, 'clave' => $clave]);
            return ['stock' => (int) $articulo['stock'], 'tipo' => $articulo['tipo'], 'primera' => $primera];
        });
    }

    // Una salida sin venta (almuerzo o cena del personal, cortesía, daño u otro). Devuelve el artículo como
    // quedó, o null si no existe
    public function registrarSalida(int $idArticulo, int $cantidad, string $motivo, ?string $detalle, int $usuarioId, string $clave): ?array
    {
        return $this->transaccion(function () use ($idArticulo, $cantidad, $motivo, $detalle, $usuarioId, $clave) {
            $articulo = $this->bloquearArticulo($idArticulo);
            if (!$articulo) {
                return null;
            }
            $articulo = $this->anotarMovimiento($articulo, 'salida', -$cantidad, $usuarioId,
                ['motivo' => $motivo, 'detalle' => $detalle, 'clave' => $clave]);
            return ['stock' => (int) $articulo['stock'], 'tipo' => $articulo['tipo']];
        });
    }

    // Un conteo: cada artículo contado pasa a tener lo que se contó, y la diferencia con lo que decía el sistema
    // queda en el historial. El primer conteo de un artículo es su punto de partida ("inicial").
    // $contados: [id_articulo => lo que se contó, en presas o unidades]. Se guardan todos o ninguno, siempre en
    // el mismo orden (por número). Devuelve por artículo: lo que decía el sistema, lo contado y si fue el primero;
    // o ['no_existe' => id] si uno ya no se cuenta
    public function guardarConteo(array $contados, int $usuarioId, string $clave): array
    {
        return $this->transaccion(function () use ($contados, $usuarioId, $clave) {
            ksort($contados);
            $resultado = [];
            foreach ($contados as $idArticulo => $contado) {
                $articulo = $this->bloquearArticulo($idArticulo);
                if (!$articulo) {
                    // Se deshace lo de esta transacción: o se guarda todo el conteo, o nada
                    throw new ConteoConArticuloQueNoExiste((int) $idArticulo);
                }
                $primero = $articulo['controlado_desde'] === null;
                $antes = (int) $articulo['stock'];
                $this->anotarMovimiento($articulo, $primero ? 'inicial' : 'conteo', $contado - $antes, $usuarioId, ['clave' => $clave]);
                if ($primero) {
                    $this->update("UPDATE articulo SET controlado_desde = NOW() WHERE id_articulo = ?", [$idArticulo]);
                }
                $resultado[$idArticulo] = ['antes' => $antes, 'contado' => $contado, 'primero' => $primero];
            }
            return $resultado;
        });
    }

    // El número del último movimiento: la pantalla de contar lo guarda al abrirse
    public function ultimoMovimiento(): int
    {
        return (int) $this->select("SELECT COALESCE(MAX(id_movimiento), 0) AS ultimo FROM movimiento_inventario")['ultimo'];
    }

    // Los nombres de los artículos contados que tuvieron movimientos (ventas, salidas, compras...) después de abrir la
    // pantalla de contar, sin contar el propio conteo: lo contado al principio puede no incluirlos
    public function movidosDesde(int $visto, array $ids, string $clave): array
    {
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        return array_column($this->select_all(
            "SELECT DISTINCT COALESCE(m.nombre_menu, 'Pollo') AS nombre, a.id_articulo
               FROM movimiento_inventario mv
               INNER JOIN articulo a ON a.id_articulo = mv.articulo_id
               LEFT JOIN menu m ON m.id_menu = a.menu_id
              WHERE mv.id_movimiento > ? AND mv.articulo_id IN ($marcas) AND (mv.clave IS NULL OR mv.clave <> ?)
              ORDER BY a.id_articulo",
            array_merge([$visto], array_values($ids), [$clave])
        ), 'nombre');
    }

    // El mínimo de un artículo, para el aviso (en presas o unidades). false si no existe
    public function guardarMinimo(int $idArticulo, int $minimo): bool
    {
        if (!$this->articulo($idArticulo)) {
            return false;
        }
        $this->update("UPDATE articulo SET minimo = ? WHERE id_articulo = ? AND estado = 'activo'", [$minimo, $idArticulo]);
        return true;
    }
}

// Un conteo que trae un artículo que ya no se cuenta: deshace la transacción del conteo entero
class ConteoConArticuloQueNoExiste extends RuntimeException
{
    public int $idArticulo;

    public function __construct(int $idArticulo)
    {
        parent::__construct('El artículo ' . $idArticulo . ' ya no se cuenta.');
        $this->idArticulo = $idArticulo;
    }
}
