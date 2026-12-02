<?php
// Ajustes del negocio. Solo el administrador puede verlos y cambiarlos
class Configuracion extends Controllers
{
    public $views;
    public $model;

    // Tope de mesas: evita que un error de tipeo llene la pantalla Vender de botones
    const MAX_MESAS = 60;
    // Tope de la tolerancia de la caja: más que esto ya no es un control
    const MAX_TOLERANCIA = 1000;

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }

    public function configuracion()
    {
        $data['title'] = "Configuración";
        $data['page_functions_js'] = "functions_configuracion.js";
        $data['numero_mesas'] = (int) $this->model->leerValor('numero_mesas', '15');
        $data['max_mesas'] = self::MAX_MESAS;
        $data['tolerancia_caja'] = $this->model->leerValor('tolerancia_caja', '5.00');
        $this->views->getView($this, "configuracion", $data);
    }

    public function guardarConfiguracion()
    {
        header('Content-Type: application/json; charset=utf-8');

        $texto = trim((string) ($_POST['numero_mesas'] ?? ''));
        // Solo dígitos: no se aceptan decimales, negativos ni letras
        if (!ctype_digit($texto) || (int) $texto < 1 || (int) $texto > self::MAX_MESAS) {
            echo json_encode(['status' => false, 'msg' => 'La cantidad de mesas debe ser un número entre 1 y ' . self::MAX_MESAS . '.'], JSON_UNESCAPED_UNICODE);
            die();
        }

        // La tolerancia de la caja: en Bs, con punto o con coma y dos decimales como máximo
        $tolerancia = str_replace(',', '.', trim((string) ($_POST['tolerancia_caja'] ?? '')));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $tolerancia) || (float) $tolerancia > self::MAX_TOLERANCIA) {
            echo json_encode(['status' => false, 'msg' => 'La tolerancia de la caja debe ser un monto entre 0 y ' . self::MAX_TOLERANCIA . ' Bs, por ejemplo 5.00.'], JSON_UNESCAPED_UNICODE);
            die();
        }

        // Los dos ajustes juntos: o se guardan los dos, o ninguno
        try {
            $this->model->transaccion(function () use ($texto, $tolerancia) {
                $this->model->guardarValor('numero_mesas', (string) (int) $texto);
                $this->model->guardarValor('tolerancia_caja', number_format((float) $tolerancia, 2, '.', ''));
            });
        } catch (\Throwable $e) {
            error_log('No se pudo guardar la configuración: ' . $e->getMessage());
            echo json_encode(['status' => false, 'msg' => 'No se pudo guardar la configuración. No cambió nada: inténtalo de nuevo.'], JSON_UNESCAPED_UNICODE);
            die();
        }
        echo json_encode(['status' => true, 'msg' => 'Configuración guardada. Vender muestra ' . (int) $texto . ' mesas y la caja acepta hasta '
            . formatoBs((float) $tolerancia) . ' de diferencia sin revisar.'], JSON_UNESCAPED_UNICODE);
        die();
    }
}
