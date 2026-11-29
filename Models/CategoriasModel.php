<?php
class CategoriasModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    // Todas las categorías, cada una con cuántos productos tiene (cuentan también los inactivos)
    public function selectCategorias()
    {
        $sql = "SELECT c.id_categoria, c.nombre_categoria, c.descripcion_categoria,
                       (SELECT COUNT(*) FROM menu m WHERE m.categoria_id = c.id_categoria) AS productos
                FROM categoria c
                ORDER BY c.id_categoria";
        return $this->select_all($sql);
    }

    public function getSelectCategoria($id_categoria)
    {
        $sql = "SELECT * FROM categoria WHERE id_categoria = ?";
        return $this->select($sql, [intval($id_categoria)]);
    }

    // ¿Hay otra categoría con ese nombre? La base compara sin distinguir mayúsculas ni tildes
    public function existeNombre(string $nombre_categoria, int $idExcluido = 0)
    {
        $sql = "SELECT id_categoria FROM categoria WHERE nombre_categoria = ? AND id_categoria <> ? LIMIT 1";
        return !empty($this->select($sql, [$nombre_categoria, $idExcluido]));
    }

    // Productos que pertenecen a la categoría, activos o no
    public function contarProductos(int $id_categoria)
    {
        $sql = "SELECT COUNT(*) AS total FROM menu WHERE categoria_id = ?";
        return (int) $this->select($sql, [$id_categoria])['total'];
    }

    // Devuelve el id de la categoría nueva, o 0 si el nombre ya está usado
    public function registerCategoria(string $nombre_categoria, string $descripcion_categoria)
    {
        if ($this->existeNombre($nombre_categoria)) {
            return 0;
        }

        $query = "INSERT INTO categoria(nombre_categoria, descripcion_categoria) VALUES (?, ?)";
        return $this->insert($query, [$nombre_categoria, $descripcion_categoria]);
    }

    public function updateCategoria($id, $nombre, $descripcion)
    {
        $sql = "UPDATE categoria SET nombre_categoria = ?, descripcion_categoria = ? WHERE id_categoria = ?";
        return $this->update($sql, [$nombre, $descripcion, $id]);
    }

    public function deletCategoria(int $id_categoria)
    {
        $query = "DELETE FROM categoria WHERE id_categoria = ?";
        return $this->delete($query, [$id_categoria]);
    }
}
