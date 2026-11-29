<?php
class UsuariosModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    // Todos los usuarios con el nombre de su cargo, también los dados de baja: así se pueden
    // volver a activar desde Editar (nunca se envía la contraseña al navegador)
    public function selectUsuarios()
    {
        $sql = "SELECT u.id, u.nombre, u.apellido, u.email, u.cedula, u.celular, u.estado,
                       COALESCE(t.nombre_tipo, '') AS cargo
                FROM usuario u
                LEFT JOIN tipo t ON t.id_tipo = u.tipo
                ORDER BY u.id";
        return $this->select_all($sql);
    }

    public function selectCargos()
    {
        $sql = "SELECT id_tipo, nombre_tipo FROM tipo";
        return $this->select_all($sql);
    }

    public function getSelectUsuario($id)
    {
        $sql = "SELECT u.id, u.nombre, u.apellido, u.email, u.cedula, u.celular, u.tipo, u.estado, t.nombre_tipo
                FROM usuario u
                INNER JOIN tipo t ON u.tipo = t.id_tipo
                WHERE u.id = ?";
        return $this->select($sql, [intval($id)]);
    }

    public function registerUsuario(
        string $nombre,
        string $apellido,
        string $email,
        string $password,
        string $cedula,
        int $celular,
        int $tipo,
        int $estado
    ) {
        $sql = "SELECT id FROM usuario WHERE cedula = ? OR email = ?";
        $existe = $this->select_all($sql, [$cedula, $email]);
        if (!empty($existe)) {
            return 0;
        }

        $query = "INSERT INTO usuario(nombre, apellido, email, password, cedula, celular, tipo, estado)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        return $this->insert($query, [$nombre, $apellido, $email, $password, $cedula, $celular, $tipo, $estado]);
    }

    // Si $password viene vacío, se mantiene la contraseña actual
    public function editUsuario(
        int $id,
        string $nombre,
        string $apellido,
        string $email,
        ?string $password,
        string $cedula,
        int $celular,
        int $tipo,
        int $estado
    ) {
        $sql = "SELECT id FROM usuario WHERE (cedula = ? OR email = ?) AND id != ?";
        $existe = $this->select_all($sql, [$cedula, $email, $id]);
        if (!empty($existe)) {
            return 0;
        }

        if (empty($password)) {
            $query = "UPDATE usuario SET nombre = ?, apellido = ?, email = ?, cedula = ?, celular = ?, tipo = ?, estado = ?
                      WHERE id = ?";
            $arrData = [$nombre, $apellido, $email, $cedula, $celular, $tipo, $estado, $id];
        } else {
            $query = "UPDATE usuario SET nombre = ?, apellido = ?, email = ?, password = ?, cedula = ?, celular = ?, tipo = ?, estado = ?
                      WHERE id = ?";
            $arrData = [$nombre, $apellido, $email, $password, $cedula, $celular, $tipo, $estado, $id];
        }
        return $this->update($query, $arrData);
    }

    // No se borra: se desactiva (estado 0) para conservar sus ventas, cajas y compras
    public function deletUsuario(int $id)
    {
        $query = "UPDATE usuario SET estado = 0 WHERE id = ?";
        return $this->update($query, [$id]);
    }
}
