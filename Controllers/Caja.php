<?php
require_once __DIR__ . '/../Libraries/IA/IAClienteCaja.php';

class Caja extends Controllers
{
    public $views;
    public $model;

    public function __construct()
    {
        parent::__construct();
     
    }

    public function caja()
    {
        $data['title'] = "Caja";
        $data['page_functions_js'] = "functions_caja.js";
        // La cajera no ve el historial de cierres ni el botón de la IA: son del administrador
        $data['es_admin'] = $this->esAdministrador();
        $this->views->getView($this, "caja", $data);
    }

    public function getEstadoCaja()
    {
        $usuarioId = $_SESSION['idUsuario']['id'];
        $cajaAbierta = $this->model->obtenerCajaAbierta($usuarioId);

        if (!$cajaAbierta) {
            echo json_encode(['abierta' => false]);
            die();
        }

        // Cierre a ciegas: no se manda cuánto efectivo debería haber. Lo que no llega al navegador
        // no se puede ver ni con las herramientas del navegador
        $resumen = $this->model->resumenVentasCaja((int) $cajaAbierta['id_caja']);
        echo json_encode([
            'abierta' => true,
            'id_caja' => (int) $cajaAbierta['id_caja'],
            'fecha_apertura' => formatoFecha($cajaAbierta['fecha_apertura']),
            'ventas' => (int) $resumen['cantidad_tickets'],
            // El QR no entra al cajón: mostrarlo ayuda a no sumarlo al contar el efectivo
            'cobrado_qr' => round((float) $resumen['total_qr'], 2),
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    public function abrirCaja()
    {
        $usuarioId = $_SESSION['idUsuario']['id'];
        if ($this->model->obtenerCajaAbierta($usuarioId)) {
            echo json_encode(['status' => false, 'msg' => 'Ya tienes una caja abierta.']);
            die();
        }
        $this->model->abrirCaja($usuarioId);
        echo json_encode(['status' => true, 'msg' => 'Caja aperturada correctamente.']);
        die();
    }

    public function cerrarCaja()
    {
        if (!$_POST) die();

        $usuarioId = $_SESSION['idUsuario']['id'];

        // Lo contado, con punto o con coma y hasta dos decimales. Antes un campo vacío cerraba la caja con 0
        $valor = $_POST['efectivo_declarado'] ?? '';
        $texto = is_string($valor) ? str_replace(',', '.', trim($valor)) : '';
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $texto)) {
            echo json_encode(['status' => false, 'msg' => 'Escribe cuánto efectivo hay en el cajón, por ejemplo 150.50.'], JSON_UNESCAPED_UNICODE);
            die();
        }
        $efectivoDeclarado = (float) $texto;

        $cajaAbierta = $this->model->obtenerCajaAbierta($usuarioId);
        if (!$cajaAbierta) {
            echo json_encode(['status' => false, 'msg' => 'No hay ninguna caja abierta para cerrar.']);
            die();
        }

        $fechaCierre = date('Y-m-d H:i:s');
        $resumen = $this->model->resumenVentasCaja((int) $cajaAbierta['id_caja']);

        // Se compara efectivo contra efectivo: las ventas por QR no pasan por el cajón
        $efectivoEsperado = floatval($resumen['total_efectivo']);
        $totalVentas = floatval($resumen['total_ventas']);
        $cantidadTickets = intval($resumen['cantidad_tickets']);
        $numDescuentos = intval($resumen['num_descuentos']);
        $diferencia = round($efectivoDeclarado - $efectivoEsperado, 2);
        $duracionHoras = (strtotime($fechaCierre) - strtotime($cajaAbierta['fecha_apertura'])) / 3600;

        $features = [
            'diferencia_relativa'  => $efectivoEsperado > 0 ? round($diferencia / $efectivoEsperado, 4) : 0,
            'cantidad_tickets'     => $cantidadTickets,
            'ticket_promedio'      => $cantidadTickets > 0 ? round($totalVentas / $cantidadTickets, 2) : 0,
            'num_descuentos'       => $numDescuentos,
            'duracion_turno_horas' => round($duracionHoras, 2),
            'hora_cierre'          => intval(date('G', strtotime($fechaCierre))),
        ];

        $ia = new IAClienteCaja();
        $resultadoIA = $ia->evaluarCierre($features);

        if ($resultadoIA !== null && !empty($resultadoIA['status'])) {
            $esAnomalia = $resultadoIA['es_anomalia'];
            $scoreAnomalia = $resultadoIA['score_anomalia'];
            $motivo = $esAnomalia
                ? 'Detectado por el modelo de IA (Isolation Forest) como un cierre con un patrón distinto al habitual.'
                : null;
        } else {
            // El servicio de IA no respondió o el modelo todavía no fue entrenado:
            // aplicamos una regla de respaldo para no dejar el arqueo sin ningún control.
            $esAnomalia = abs($features['diferencia_relativa']) > 0.15;
            $scoreAnomalia = null;
            $motivo = $esAnomalia
                ? 'Diferencia mayor al 15% del efectivo esperado (regla de respaldo; IA no disponible aún).'
                : null;
        }

        $this->model->cerrarCaja(
            $cajaAbierta['id_caja'],
            $efectivoEsperado,
            $efectivoDeclarado,
            $cantidadTickets,
            $numDescuentos,
            $usuarioId,
            $scoreAnomalia,
            $esAnomalia,
            $motivo
        );

        $respuesta = [
            'status' => true,
            'msg' => 'Caja cerrada.',
            'id_caja' => (int) $cajaAbierta['id_caja'],
            'contado' => $efectivoDeclarado,
        ];
        // El resultado del cuadre solo lo recibe el administrador: la cajera cierra sin saber si cuadró
        if ($this->esAdministrador()) {
            $respuesta += ['es_anomalia' => $esAnomalia, 'diferencia' => $diferencia, 'motivo' => $motivo];
        }
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
        die();
    }

    private function esAdministrador(): bool
    {
        return (int) ($_SESSION['idUsuario']['tipo'] ?? 0) === 1;
    }

    // Cierres de caja para el historial: solo datos; cómo se ven lo decide la pantalla
    public function getHistorialCaja()
    {
        $this->esAdmin();

        $cierres = [];
        foreach ($this->model->historialCierres(100) as $caja) {
            $cierres[] = [
                'id_caja' => (int) $caja['id_caja'],
                'cerro' => trim(($caja['nombre'] ?? '') . ' ' . ($caja['apellido'] ?? '')),
                'fecha_apertura' => $caja['fecha_apertura'],
                'fecha_cierre' => $caja['fecha_cierre'],
                'efectivo_esperado' => $caja['efectivo_esperado'],
                'efectivo_declarado' => $caja['efectivo_declarado'],
                'diferencia' => $caja['diferencia'],
                'revisar' => (int) $caja['es_anomalia'] === 1,
                'motivo' => (string) ($caja['motivo_anomalia'] ?? ''),
            ];
        }

        echo json_encode($cierres, JSON_UNESCAPED_UNICODE);
        die();
    }

    public function reentrenarModelo()
    {
        $this->esAdmin();
        $historico = $this->model->historicoParaEntrenamiento();

        $registros = [];
        foreach ($historico as $c) {
            $registros[] = [
                'diferencia_relativa'  => $c['efectivo_esperado'] > 0 ? round($c['diferencia'] / $c['efectivo_esperado'], 4) : 0,
                'cantidad_tickets'     => intval($c['cantidad_tickets']),
                'ticket_promedio'      => $c['cantidad_tickets'] > 0 ? round($c['efectivo_esperado'] / $c['cantidad_tickets'], 2) : 0,
                'num_descuentos'       => intval($c['num_descuentos']),
                'duracion_turno_horas' => floatval($c['duracion_turno_horas']),
                'hora_cierre'          => intval($c['hora_cierre']),
            ];
        }

        $ia = new IAClienteCaja();
        $resultado = $ia->entrenarModelo($registros);

        if ($resultado === null) {
            echo json_encode(['status' => false, 'msg' => 'No se pudo contactar al servicio de IA. Verifica que esté corriendo en el puerto 5001.']);
        } else {
            echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
        }
        die();
    }
}