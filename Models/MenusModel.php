<?php
class MenusModel extends Mysql
{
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
    c.id_categoria,
    c.nombre_categoria,
    c.descripcion_categoria
FROM menu m
JOIN categoria c ON m.categoria_id = c.id_categoria";
        $request = $this->select_all($sql);
        return $request;
    }

    public function selectMenuById($id_menu)
    {
        $sql = "SELECT * FROM menu WHERE id_menu = ?";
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

    public function registerMenu(
        string $nombre_menu,
        float $precio_menu,
        int $categoria_id,
        string $detalle_menu,
        string $img_menu
    ) {
        $query = "INSERT INTO menu(nombre_menu, precio_menu, categoria_id, detalle_menu, img_menu, estado) VALUES (?, ?, ?, ?, ?, ?)";
        $arrData = array(
            $nombre_menu,
            $precio_menu,
            $categoria_id,
            $detalle_menu,
            $img_menu,
            1 // Estado activo por defecto
        );
        $request = $this->insert($query, $arrData);
        return $request;
    }

    // Guarda los cambios del producto y, si cambió el precio, deja el cambio en el historial.
    // Las dos cosas van en una sola transacción: o se guardan ambas o ninguna.
    // Devuelve el precio anterior y si cambió, o null si el producto no existe.
    public function updateMenu(int $id, string $nombre, float $precio, int $categoria, string $detalle, string $img, int $estado, int $usuarioId)
    {
        return $this->transaccion(function () use ($id, $nombre, $precio, $categoria, $detalle, $img, $estado, $usuarioId) {
            // La fila queda bloqueada hasta terminar: si dos personas guardan a la vez, la segunda ve el precio que dejó la primera
            $actual = $this->select("SELECT precio_menu FROM menu WHERE id_menu = ? FOR UPDATE", [$id]);
            if (!$actual) {
                return null;
            }

            $sql = "UPDATE menu SET nombre_menu = ?, precio_menu = ?, categoria_id = ?, detalle_menu = ?, img_menu = ?, estado = ?
                    WHERE id_menu = ?";
            $this->update($sql, [$nombre, $precio, $categoria, $detalle, $img, $estado, $id]);

            return [
                'precio_anterior' => $actual['precio_menu'],
                'cambio_precio' => $this->anotarCambioDePrecio($id, $actual['precio_menu'], $precio, $usuarioId),
            ];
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
        $sql = "SELECT DATE_FORMAT(h.fecha, '%d/%m/%Y %H:%i') AS fecha, h.precio_anterior, h.precio_nuevo,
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