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

    public function updateMenu($id, $nombre, $precio, $categoria, $detalle, $img, $estado)
    {
        $sql = "UPDATE menu SET 
		nombre_menu = ?, 
		precio_menu = ?, 
		categoria_id = ?, 
		detalle_menu = ?, 
		img_menu = ?, 
		estado = ? 
		WHERE id_menu = ?";

        $arrData = array($nombre, $precio, $categoria, $detalle, $img, $estado, $id);
        $request = $this->update($sql, $arrData);
        return $request;
    }

    // El producto no se borra: se desactiva (estado 2), para no perder el historial de ventas ni su receta
    public function desactivarMenu(int $idMenu)
    {
        $sql = "UPDATE menu SET estado = 2 WHERE id_menu = ?";
        return $this->update($sql, [$idMenu]);
    }
}