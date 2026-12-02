<?php
class MenusModel extends Mysql
{
    // Lo que se puede cambiar desde Editar: si algo de esto cambia, cambia la huella del producto.
    // por_unidad no es una columna de menu: dice si el producto se cuenta por unidad en el inventario (una bebida)
    private const CAMPOS_EDITABLES = ['nombre_menu', 'precio_menu', 'categoria_id', 'detalle_menu', 'img_menu', 'estado', 'presas', 'por_unidad'];
    // ¿Se cuenta por unidad? (tiene su artículo en el inventario y se sigue contando)
    private const POR_UNIDAD = "(SELECT COUNT(*) FROM articulo a WHERE a.menu_id = m.id_menu AND a.estado = 'activo')";

    public function __construct()
    {
        parent::__construct();
    }

    public function selectMenus()
    {
        $sql = "SELECT
    m.id_menu,
    m.nombre_menu,
    m.precio_menu,
    m.categoria_id,
    m.detalle_menu,
    m.img_menu,
    m.estado AS estado_menu,
    m.presas,
    " . self::POR_UNIDAD . " AS por_unidad,
    c.id_categoria,
    c.nombre_categoria,
    c.descripcion_categoria
FROM menu m
JOIN categoria c ON m.categoria_id = c.id_categoria
ORDER BY m.id_menu";
        $request = $this->select_all($sql);
        return $request;
    }

    public function selectMenuById($id_menu)
    {
        $sql = "SELECT m.*, " . self::POR_UNIDAD . " AS por_unidad FROM menu m WHERE m.id_menu = ?";
        return $this->select1($sql, array($id_menu));
    }

    // ¿Hay otro producto activo con ese nombre? La base compara sin distinguir mayúsculas ni tildes
    public function existeNombreActivo(string $nombre_menu, int $idExcluido = 0)
    {
        $sql = "SELECT id_menu FROM menu WHERE nombre_menu = ? AND estado = 1 AND id_menu <> ? LIMIT 1";
        return !empty($this->select($sql, [$nombre_menu, $idExcluido]));
    }

    public function existeCategoria(int $categoria_id)
    {
        $sql = "SELECT id_categoria FROM categoria WHERE id_categoria = ?";
        return !empty($this->select($sql, [$categoria_id]));
    }

    // Registra un producto (nace activo) con lo que descuenta del inventario: $presas de pollo por cada uno, o una
    // unidad de sí mismo si $porUnidad (una bebida). Las dos cosas en una transacción
    public function registerMenu(
        string $nombre_menu,
        float $precio_menu,
        int $categoria_id,
        string $detalle_menu,
        string $img_menu,
        int $presas = 0,
        bool $porUnidad = false
    ) {
        return $this->transaccion(function () use ($nombre_menu, $precio_menu, $categoria_id, $detalle_menu, $img_menu, $presas, $porUnidad) {
            $query = "INSERT INTO menu(nombre_menu, precio_menu, categoria_id, detalle_menu, img_menu, estado, presas) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $id = (int) $this->insert($query, [$nombre_menu, $precio_menu, $categoria_id, $detalle_menu, $img_menu, 1, $presas]);
            $this->contarPorUnidad($id, $porUnidad);
            return $id;
        });
    }

    // Si el producto se cuenta por unidad, tiene su artículo en el inventario; si no, su artículo deja de contarse
    // (no se borra: el historial queda). Si vuelve a contarse, es el mismo artículo, pero empieza otra vez sin contar:
    // mientras estuvo apagado las ventas no lo descontaron, así que lo que decía ya no es real. Su próxima compra o
    // su próximo conteo es el nuevo punto de partida
    private function contarPorUnidad(int $idMenu, bool $porUnidad): void
    {
        $articulo = $this->select("SELECT id_articulo, estado FROM articulo WHERE menu_id = ? FOR UPDATE", [$idMenu]);
        if ($porUnidad && !$articulo) {
            $this->insert("INSERT INTO articulo (tipo, menu_id) VALUES ('bebida', ?)", [$idMenu]);
        } elseif ($porUnidad && $articulo['estado'] !== 'activo') {
            $this->update("UPDATE articulo SET estado = 'activo', controlado_desde = NULL WHERE id_articulo = ?", [$articulo['id_articulo']]);
        } elseif (!$porUnidad && $articulo && $articulo['estado'] === 'activo') {
            $this->update("UPDATE articulo SET estado = 'inactivo' WHERE id_articulo = ?", [$articulo['id_articulo']]);
        }
    }

    // Huella de un producto: cambia si cambia cualquiera de sus datos editables. La ventana Editar la recibe
    // al abrirse y la devuelve al guardar, así el servidor sabe si el producto cambió mientras tanto
    public function huella(array $producto): string
    {
        $valores = array_map(fn($campo) => (string) ($producto[$campo] ?? ''), self::CAMPOS_EDITABLES);
        return substr(hash('sha256', implode("\x1f", $valores)), 0, 16);
    }

    // Guarda los cambios del producto y, si cambió el precio, deja el cambio en el historial.
    // Las dos cosas van en una sola transacción: o se guardan ambas o ninguna.
    // $huella es la del producto cuando se abrió la ventana: si ya no coincide (alguien lo cambió mientras
    // tanto, por ejemplo desde Cambiar precios), no se guarda nada y se devuelve ['otro_cambio' => true].
    // Si no coincide pero el producto ya tiene justo lo que se quiere guardar (el mismo guardado enviado otra
    // vez porque no llegó la respuesta), no hay nada que pisar: se responde como guardado, sin tocar nada.
    // Devuelve el precio anterior y si cambió, o null si el producto no existe.
    public function updateMenu(int $id, string $nombre, float $precio, int $categoria, string $detalle, string $img, int $estado, int $presas, bool $porUnidad, int $usuarioId, string $huella)
    {
        return $this->transaccion(function () use ($id, $nombre, $precio, $categoria, $detalle, $img, $estado, $presas, $porUnidad, $usuarioId, $huella) {
            // La fila queda bloqueada hasta terminar: si dos personas guardan a la vez, la segunda ve lo que dejó la primera
            $actual = $this->select("SELECT m.nombre_menu, m.precio_menu, m.categoria_id, m.detalle_menu, m.img_menu, m.estado, m.presas, "
                . self::POR_UNIDAD . " AS por_unidad FROM menu m WHERE m.id_menu = ? FOR UPDATE", [$id]);
            if (!$actual) {
                return null;
            }
            if (!hash_equals($this->huella($actual), $huella)) {
                $yaEsta = [$nombre, (int) round($precio * 100), $categoria, $detalle, $img, $estado, $presas, $porUnidad]
                    === [(string) $actual['nombre_menu'], (int) round((float) $actual['precio_menu'] * 100), (int) $actual['categoria_id'],
                        (string) $actual['detalle_menu'], (string) $actual['img_menu'], (int) $actual['estado'], (int) $actual['presas'], (int) $actual['por_unidad'] > 0];
                return $yaEsta
                    ? ['otro_cambio' => false, 'precio_anterior' => $actual['precio_menu'], 'cambio_precio' => false]
                    : ['otro_cambio' => true];
            }

            $sql = "UPDATE menu SET nombre_menu = ?, precio_menu = ?, categoria_id = ?, detalle_menu = ?, img_menu = ?, estado = ?, presas = ?
                    WHERE id_menu = ?";
            $this->update($sql, [$nombre, $precio, $categoria, $detalle, $img, $estado, $presas, $id]);
            $this->contarPorUnidad($id, $porUnidad);

            return [
                'otro_cambio' => false,
                'precio_anterior' => $actual['precio_menu'],
                'cambio_precio' => $this->anotarCambioDePrecio($id, $actual['precio_menu'], $precio, $usuarioId),
            ];
        });
    }

    // Los productos activos con su precio, por categoría y número (en el mismo orden que en Vender)
    public function selectPrecios()
    {
        $sql = "SELECT m.id_menu, m.nombre_menu, m.precio_menu, c.nombre_categoria
                FROM menu m
                INNER JOIN categoria c ON c.id_categoria = m.categoria_id
                WHERE m.estado = 1
                ORDER BY c.id_categoria, m.id_menu";
        return $this->select_all($sql);
    }

    // Cambia varios precios en una sola transacción: se guardan todos, cada uno con su historial, o ninguno.
    // $cambios: [id_menu => ['antes' => precio que se veía, 'nuevo' => precio que se quiere]].
    // Si un producto ya no tiene el precio que se veía (cambió mientras tanto) o ya no se vende, no se guarda
    // nada y se devuelve cuáles son en "otros"; "cambiados" es cuántos precios se guardaron.
    // Uno que ya tiene el precio que se quiere no es un problema: no hay nada que cambiar
    public function cambiarPrecios(array $cambios, int $usuarioId): array
    {
        return $this->transaccion(function () use ($cambios, $usuarioId) {
            // Las filas quedan bloqueadas hasta terminar, siempre en el mismo orden: si dos personas guardan
            // a la vez, la segunda espera y ve los precios que dejó la primera
            ksort($cambios);
            $marcas = implode(',', array_fill(0, count($cambios), '?'));
            $filas = $this->select_all("SELECT id_menu, nombre_menu, precio_menu, estado FROM menu WHERE id_menu IN ($marcas) ORDER BY id_menu FOR UPDATE", array_keys($cambios));
            $actuales = array_column($filas, null, 'id_menu');
            $centavos = fn($precio) => (int) round((float) $precio * 100);

            $otros = [];
            foreach ($cambios as $id => $cambio) {
                $producto = $actuales[$id] ?? null;
                $seVende = $producto !== null && (int) $producto['estado'] === 1;
                $ahora = $seVende ? $centavos($producto['precio_menu']) : null;
                if ($ahora === null || ($ahora !== $centavos($cambio['antes']) && $ahora !== $centavos($cambio['nuevo']))) {
                    $otros[] = ['id_menu' => $id, 'nombre' => $producto['nombre_menu'] ?? '', 'ahora' => $seVende ? $producto['precio_menu'] : null];
                }
            }
            if ($otros) {
                return ['otros' => $otros, 'cambiados' => 0];
            }

            $cambiados = 0;
            foreach ($cambios as $id => $cambio) {
                if ($this->anotarCambioDePrecio($id, $actuales[$id]['precio_menu'], $cambio['nuevo'], $usuarioId)) {
                    $this->update("UPDATE menu SET precio_menu = ? WHERE id_menu = ?", [number_format($cambio['nuevo'], 2, '.', ''), $id]);
                    $cambiados++;
                }
            }
            return ['otros' => [], 'cambiados' => $cambiados];
        });
    }

    // Anota el cambio en el historial solo si el precio de verdad cambió (se compara en centavos)
    private function anotarCambioDePrecio(int $idMenu, string $anterior, float $nuevo, int $usuarioId): bool
    {
        if ((int) round((float) $anterior * 100) === (int) round($nuevo * 100)) {
            return false;
        }
        $sql = "INSERT INTO historial_precio (menu_id, precio_anterior, precio_nuevo, usuario_id) VALUES (?, ?, ?, ?)";
        $this->insert($sql, [$idMenu, $anterior, number_format($nuevo, 2, '.', ''), $usuarioId]);
        return true;
    }

    // Cambios de precio de un producto, del más reciente al más antiguo, con quién los hizo
    public function selectHistorialPrecios(int $idMenu)
    {
        $sql = "SELECT h.fecha, h.precio_anterior, h.precio_nuevo,
                       CONCAT(u.nombre, ' ', u.apellido) AS usuario
                FROM historial_precio h
                JOIN usuario u ON u.id = h.usuario_id
                WHERE h.menu_id = ?
                ORDER BY h.fecha DESC, h.id_historial DESC";
        return $this->select_all($sql, [$idMenu]);
    }

    // El producto no se borra: se desactiva (estado 2), para no perder el historial de ventas ni su receta
    public function desactivarMenu(int $idMenu)
    {
        $sql = "UPDATE menu SET estado = 2 WHERE id_menu = ?";
        return $this->update($sql, [$idMenu]);
    }
}