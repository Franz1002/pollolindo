<?php
// Pantalla Respaldos: cómo salió el último respaldo de la base, si la tarea de Windows que lo hace todos los días
// está programada, dónde se guardan, la lista de los que hay y el botón "Respaldar ahora". Solo el administrador.
// Volver a un respaldo no se hace desde aquí: es una tarea de instalación (docs/instalacion.md)
class Respaldos extends Controllers
{
    public $views;
    public $model;

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }

    public function respaldos()
    {
        $data['title'] = 'Respaldos';
        $data['page_functions_js'] = 'functions_respaldos.js';
        // Los datos con los que abre la pantalla van en la página (la pantalla no espera otro pedido)
        $data['respaldos'] = $this->datos();
        $this->views->getView($this, 'respaldos', $data);
    }

    // Todo lo que muestra la pantalla (para ponerse al día si "Respaldar ahora" no recibió respuesta)
    public function getRespaldos()
    {
        $this->responder(true, '', $this->datos());
    }

    // Hace un respaldo ahora (por ejemplo, antes de actualizar el sistema). Tarda unos segundos
    public function respaldarAhora()
    {
        // Mientras se hace, las demás pantallas de esta sesión siguen andando
        session_write_close();
        $resultado = Respaldo::hacer();
        $this->responder($resultado['ok'], $resultado['msg'], $this->datos());
    }

    private function datos(): array
    {
        [$carpeta, $problema] = Respaldo::carpeta();
        $estado = Respaldo::estado();
        $respaldos = $carpeta !== '' ? Respaldo::lista($carpeta) : [];
        foreach ($respaldos as &$respaldo) {
            $respaldo['tamano'] = Respaldo::tamano($respaldo['bytes']);
        }
        unset($respaldo);
        $libre = $carpeta !== '' ? @disk_free_space($carpeta) : false;
        // El último que falló cuenta solo si fue después del último bueno
        $fallo = $estado['fallo'] !== '' && $estado['fallo'] > $estado['bien'];
        return [
            'aviso' => Respaldo::aviso($estado),
            'carpeta' => $carpeta !== '' ? $carpeta : CARPETA_RESPALDOS,
            'problema_carpeta' => $problema,
            'libre' => $libre !== false ? Respaldo::tamano((int) $libre) : '',
            'programado' => Respaldo::programado(),
            'tarea' => Respaldo::TAREA,
            'ultimo' => [
                'fecha' => $estado['bien'],
                // Días de calendario desde el último bueno: la pantalla dice "Hoy, 23:30" o "Ayer, 23:30"
                'dias' => $estado['bien'] !== '' ? self::diasDesde($estado['bien']) : null,
                'archivo' => $estado['archivo'],
                'tamano' => $estado['bien'] !== '' ? Respaldo::tamano($estado['bytes']) : '',
                'fallo' => $fallo ? $estado['fallo'] : '',
                'motivo' => $fallo ? $estado['motivo'] : '',
            ],
            'respaldos' => $respaldos,
            'dias_guardados' => Respaldo::DIAS,
        ];
    }

    private static function diasDesde(string $fecha): int
    {
        $dia = date_create(substr($fecha, 0, 10));
        return $dia ? (int) $dia->diff(date_create(date('Y-m-d')))->format('%r%a') : 0;
    }

    private function responder(bool $status, string $msg, array $extra = [])
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        die();
    }
}
