<?php
// Ajustes del negocio que el dueño cambia sin tocar el código (tabla `configuracion`)
class ConfiguracionModel extends Mysql
{
    public function __construct()
    {
        parent::__construct();
    }

    // Devuelve el valor guardado, o $porDefecto si la clave todavía no existe
    public function leerValor(string $clave, string $porDefecto = '')
    {
        $fila = $this->select("SELECT valor FROM configuracion WHERE clave = ?", [$clave]);
        return $fila ? $fila['valor'] : $porDefecto;
    }

    // Crea la clave o actualiza su valor
    public function guardarValor(string $clave, string $valor)
    {
        $sql = "INSERT INTO configuracion (clave, valor) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE valor = VALUES(valor)";
        return $this->update($sql, [$clave, $valor]);
    }

    // Los datos del negocio que salen en el ticket del cliente y en los PDF (vacío lo que no se escribió)
    public function datosDelNegocio(): array
    {
        return [
            'sucursal' => $this->leerValor('negocio_sucursal'),
            'direccion' => $this->leerValor('negocio_direccion'),
            'telefono' => $this->leerValor('negocio_telefono'),
        ];
    }

    // La hora de la base (el reloj de la PC, en la zona horaria de Windows) y la de la última venta: sirven
    // para darse cuenta si la hora de la PC está mal (ver problemaDeHora en Helpers)
    public function horasDeLaBase(): array
    {
        $fila = $this->select("SELECT NOW() AS ahora, (SELECT MAX(fecha_venta) FROM venta) AS ultima_venta");
        return ['ahora' => (string) ($fila['ahora'] ?? ''), 'ultima_venta' => $fila['ultima_venta'] ?? null];
    }
}
