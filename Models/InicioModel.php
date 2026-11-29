<?php
class InicioModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    // Ventas del mes en curso, por día y por usuario. No cuenta las anuladas.
    // - El mes se filtra con sus fechas de inicio y fin, para no mezclar noviembre
    //   de este año con noviembre de otros años.
    // - Se agrupa por el día y por el usuario completos, como exige MySQL 8.
    // - La fecha sale como 2026-11-26: con el nombre del mes, MySQL lo escribía en inglés ("Dec").
    public function selectVentaDiarioGrafico()
    {
        $inicioMes = date('Y-m-01 00:00:00');
        $inicioMesSiguiente = date('Y-m-01 00:00:00', strtotime('first day of next month'));

        $sql = "SELECT
                    DATE_FORMAT(MIN(v.fecha_venta), '%Y-%m-%d') AS FECHA,
                    DATE_FORMAT(MIN(v.fecha_venta), '%W') AS DIA,
                    SUM(v.total_venta) AS VENTA,
                    CONCAT(u.nombre, ' ', u.apellido) AS USUARIO
                FROM venta v
                INNER JOIN usuario u ON v.usuario_id = u.id
                WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
                  AND v.estado = 'vigente'
                GROUP BY DATE(v.fecha_venta), u.id, u.nombre, u.apellido
                ORDER BY MIN(v.fecha_venta) ASC";
        return $this->select_all($sql, [$inicioMes, $inicioMesSiguiente]);
    }
}
