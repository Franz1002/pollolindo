<?php
require_once __DIR__ . '/../Libraries/IA/IAClienteCaja.php';

class Caja extends Controllers
{
    public $views;
    public $model;

    // Tolerancia que se usa si todavía no está en Configuración (la migración 06 la deja en Bs 5.00)
    const TOLERANCIA_POR_DEFECTO = '5.00';

    public function __construct()
    {
        parent::__construct();
    }

    public function caja()
    {
        $data['title'] = "Caja";
        $data['page_functions_js'] = "functions_caja.js";
        // El arqueo parcial y el enlace a los arqueos anteriores son solo del administrador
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
            // Días de calendario que lleva abierta (0 = se abrió hoy): la pantalla marca la que quedó de un día anterior
            'dias_abierta' => (int) $cajaAbierta['dias_abierta'],
            'ventas' => (int) $resumen['cantidad_tickets'],
            // El QR no entra al cajón: mostrarlo ayuda a no sumarlo al contar el efectivo
            'cobrado_qr' => round((float) $resumen['total_qr'], 2),
            // El cambio con el que se abrió lo escribió la misma cajera: no revela lo que debería haber
            'fondo_inicial' => round((float) $cajaAbierta['fondo_inicial'], 2),
            // Las salidas también las anotó quien tiene la caja: tampoco revelan lo que debería haber
            'salidas' => $this->resumenDeSalidas((int) $cajaAbierta['id_caja']),
            // Las presas que ya se anotaron hoy como sobrante al cerrar otra caja (no es dinero)
            'sobrantes_hoy' => $this->model->sobrantesDeHoy(),
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    // Anota dinero que sale del cajón durante el turno: cuánto, para qué y, si hace falta, un detalle.
    // No hay tope: decir "no hay tanto en el cajón" dejaría adivinar cuánto debería haber (el cierre es a ciegas)
    public function registrarSalida()
    {
        $usuarioId = (int) $_SESSION['idUsuario']['id'];
        $clave = $_POST['clave_salida'] ?? '';
        $idCaja = (int) ($_POST['id_caja'] ?? 0);
        if (!is_string($clave) || !preg_match('/\A[a-f0-9]{32}\z/', $clave) || $idCaja <= 0) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a anotar la salida.');
        }
        $monto = $this->leerMonto($_POST['monto'] ?? null);
        if ($monto === null || $monto <= 0) {
            $this->responder(false, 'Escribe cuánto sacas, por ejemplo 25.50.');
        }
        $motivo = $_POST['motivo'] ?? '';
        if (!is_string($motivo) || !isset(motivosDeSalida()[$motivo])) {
            $this->responder(false, 'Elige para qué es: gasto, retiro del dueño u otro.');
        }
        // El detalle, sin espacios de más; con "Otro" es obligatorio, porque si no la salida no dice nada
        $detalle = $_POST['detalle'] ?? '';
        $detalle = is_string($detalle) ? trim((string) preg_replace('/\s+/u', ' ', $detalle)) : '';
        if (mb_strlen($detalle) > 60) {
            $this->responder(false, 'El detalle puede tener hasta 60 letras.');
        }
        if ($motivo === 'otro' && mb_strlen($detalle) < 3) {
            $this->responder(false, 'Con "Otro", escribe en el detalle para qué es.');
        }
        // El mismo envío que llega otra vez (porque no llegó la respuesta) no anota dos salidas
        $anotada = $this->model->salidaPorClave($clave, $usuarioId);
        if ($anotada) {
            $this->responderRepetida($anotada, $monto, $motivo, $detalle);
        }
        try {
            $resultado = $this->model->registrarSalida($usuarioId, $idCaja, $monto, $motivo, $detalle === '' ? null : $detalle, $clave);
        } catch (PDOException $e) {
            // Dos envíos iguales en el mismo instante: la base guarda uno y el otro llega aquí (1062)
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $anotada = $this->model->salidaPorClave($clave, $usuarioId);
                if ($anotada) {
                    $this->responderRepetida($anotada, $monto, $motivo, $detalle);
                }
            }
            error_log('No se pudo anotar la salida: ' . $e->getMessage());
            $this->responder(false, 'No se pudo anotar la salida. Inténtalo de nuevo.');
        }
        if (!empty($resultado['otra_caja']) || !empty($resultado['caja_cerrada'])) {
            // Por ejemplo, la caja se cerró desde otra pestaña: la pantalla se pone al día sola
            $this->responder(false, 'La caja que ves ya no está abierta: se cerró o se abrió otra desde otra pestaña. No se anotó la salida.', ['caja_cambio' => true]);
        }
        $this->responder(true, 'Salida anotada.', ['salidas' => $this->resumenDeSalidas($idCaja)]);
    }

    // Una salida que ya estaba anotada con esa clave: si es la misma (monto, motivo y detalle) se responde como
    // anotada; con otros datos no, porque se anotaría una cosa y se confirmaría otra (la pantalla no deja
    // cambiarlos mientras espera la respuesta)
    private function responderRepetida(array $anotada, float $monto, string $motivo, string $detalle): void
    {
        $salidas = $this->resumenDeSalidas((int) $anotada['caja_id']);
        $misma = (int) round((float) $anotada['monto'] * 100) === (int) round($monto * 100)
            && $anotada['motivo'] === $motivo && (string) ($anotada['detalle'] ?? '') === $detalle;
        if (!$misma) {
            $this->responder(false, 'Esa salida ya estaba anotada con otros datos. Para anotar otra, vuelve a pulsar "Sacar dinero".', ['salidas' => $salidas]);
        }
        $this->responder(true, 'Salida anotada.', ['repetida' => true, 'salidas' => $salidas]);
    }

    // Las salidas de la caja para la pantalla: cuántas, cuánto y las tres últimas
    private function resumenDeSalidas(int $idCaja): array
    {
        $resumen = $this->model->salidasDeCaja($idCaja);
        $ultimas = array_map(fn(array $salida) => [
            // La hora si es de hoy; si la caja viene de un día anterior, también la fecha
            'hora' => (int) $salida['de_hoy'] === 1 ? substr(formatoFecha($salida['fecha']), -5) : formatoFecha($salida['fecha']),
            'motivo' => motivosDeSalida()[$salida['motivo']] ?? $salida['motivo'],
            'detalle' => (string) ($salida['detalle'] ?? ''),
            'monto' => round((float) $salida['monto'], 2),
            'quien' => (string) $salida['quien'],
        ], $this->model->ultimasSalidas($idCaja));
        return ['cantidad' => $resumen['cantidad'], 'total' => $resumen['total'], 'ultimas' => $ultimas];
    }

    // Abre la caja con el cambio inicial (0 si no hay)
    public function abrirCaja()
    {
        $usuarioId = (int) $_SESSION['idUsuario']['id'];
        if (!isset($_POST['fondo_inicial'])) {
            // La pantalla de antes no preguntaba el cambio inicial
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a abrir la caja.');
        }
        $fondo = $this->leerMonto($_POST['fondo_inicial']);
        if ($fondo === null) {
            $this->responder(false, 'Escribe con cuánto cambio empiezas, por ejemplo 100 (o 0 si no hay).');
        }
        if ($this->model->obtenerCajaAbierta($usuarioId)) {
            $this->responder(false, 'Ya tienes una caja abierta.');
        }
        try {
            $this->model->abrirCaja($usuarioId, $fondo);
        } catch (PDOException $e) {
            // La base no admite dos cajas abiertas de la misma persona: si se abrió desde otro navegador
            // en este mismo instante, la segunda llega aquí
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->responder(false, 'Ya tienes una caja abierta.');
            }
            error_log('No se pudo abrir la caja: ' . $e->getMessage());
            $this->responder(false, 'No se pudo abrir la caja. Inténtalo de nuevo.');
        }
        $this->responder(true, 'Ya puedes vender.');
    }

    public function cerrarCaja()
    {
        if (!$_POST) die();

        $usuarioId = (int) $_SESSION['idUsuario']['id'];
        // La caja que la pantalla está mostrando: si es otra (una pestaña vieja), no se cierra nada
        $idCaja = (int) ($_POST['id_caja'] ?? 0);
        if ($idCaja <= 0) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a cerrar la caja.');
        }
        // Lo contado, con punto o con coma y hasta dos decimales. Antes un campo vacío cerraba la caja con 0
        $efectivoDeclarado = $this->leerMonto($_POST['efectivo_declarado'] ?? null);
        if ($efectivoDeclarado === null) {
            $this->responder(false, 'Escribe cuánto efectivo hay en el cajón, por ejemplo 150.50.');
        }
        // Las presas cocidas que sobraron y ya no se venden: salen del inventario como sobrante (0 si no sobró ninguna)
        if (!array_key_exists('presas_sobrantes', $_POST)) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a cerrar la caja.');
        }
        $sobrantes = $_POST['presas_sobrantes'];
        if (!is_string($sobrantes) || !preg_match('/\A\d{1,3}\z/', trim($sobrantes))) {
            $this->responder(false, 'Escribe cuántas presas cocidas sobraron, por ejemplo 3 (0 si no sobró ninguna).', ['campo' => 'sobrantes']);
        }
        $sobrantes = (int) trim($sobrantes);

        // La caja queda bloqueada mientras se suma y se guarda: una anulación en este mismo instante espera
        $tolerancia = $this->tolerancia();
        try {
            $cierre = $this->model->cerrarCajaAbierta($usuarioId, $idCaja, $efectivoDeclarado, $tolerancia, $sobrantes);
        } catch (\Throwable $e) {
            error_log('No se pudo cerrar la caja: ' . $e->getMessage());
            $this->responder(false, 'No se pudo cerrar la caja. Inténtalo de nuevo.');
        }
        // En los dos casos la pantalla se pone al día sola (caja_cambio): no sirve volver a intentar
        if ($cierre === null) {
            $this->responder(false, 'No hay ninguna caja abierta para cerrar: ya se cerró desde otra pestaña o navegador.', ['caja_cambio' => true]);
        }
        if (!empty($cierre['otra_caja'])) {
            $this->responder(false, 'La caja que ves ya no es la que está abierta: se cerró o se abrió otra desde otra pestaña.', ['caja_cambio' => true]);
        }

        // Segunda opinión, ya con la caja cerrada (no la tiene bloqueada mientras espera): si el modelo de IA
        // está entrenado y dice que este cierre es distinto a los habituales, también se marca para revisar.
        // Es un extra: si falla, el cierre ya está guardado y se responde igual
        try {
            $this->opinionDeLaIA($cierre);
        } catch (\Throwable $e) {
            error_log('La segunda opinión de la IA falló (la caja ' . $cierre['id_caja'] . ' ya quedó cerrada): ' . $e->getMessage());
        }

        $respuesta = [
            'id_caja' => $cierre['id_caja'],
            'contado' => $efectivoDeclarado,
            // Para el comprobante de la pantalla: datos que quien cierra ya conoce
            'apertura' => formatoFecha($cierre['fecha_apertura']),
            'cierre' => formatoFecha($cierre['fecha_cierre']),
            'ventas' => $cierre['cantidad_tickets'],
            'sobrantes' => $sobrantes,
        ];
        // El resultado del cuadre solo lo recibe el administrador: la cajera cierra sin saber si cuadró. Con él, la
        // causa probable de la diferencia (o de las ventas bajas), la misma que muestra la revisión en Reportes
        if ($this->esAdministrador()) {
            // La caja ya quedó cerrada: si explicar la causa falla, se responde igual, sin ella (la revisión de
            // Reportes la vuelve a calcular)
            try {
                $turno = $this->model->turnoParaRevisar($cierre['id_caja']);
                $causa = $turno === null ? null : RevisionCierre::causaProbable($turno);
            } catch (\Throwable $e) {
                error_log('No se pudo explicar el cierre de la caja ' . $cierre['id_caja'] . ' (ya quedó cerrada): ' . $e->getMessage());
                $causa = null;
            }
            $respuesta += [
                'es_anomalia' => $cierre['es_anomalia'],
                'diferencia' => $cierre['diferencia'],
                'tolerancia' => $cierre['tolerancia'],
                'motivo' => $cierre['motivo'],
                'causa' => $causa,
            ];
        }
        $this->responder(true, 'Caja cerrada.', $respuesta);
    }

    // Las variables del modelo de IA de un cierre (una fila de CajaModel::datosParaLaIA), las mismas al cerrar y al
    // aprender. Salen de lo que pasó en el turno, no de lo que debe haber en el cajón: así se comparan igual las cajas
    // con y sin cambio inicial. Lo que no se pudo comparar con el pronóstico cuenta como 1 (lo esperado)
    private function variablesIA(array $fila): array
    {
        $tickets = (int) $fila['cantidad_tickets'];
        $vendido = (float) $fila['total_vendido'];
        $efectivo = (float) $fila['ventas_efectivo'];
        $p50 = $fila['p50'] === null ? 0.0 : (float) $fila['p50'];
        return [
            'diferencia_relativa' => $efectivo > 0 ? round((float) $fila['diferencia'] / $efectivo, 4) : 0,
            'cantidad_tickets' => $tickets,
            'ticket_promedio' => $tickets > 0 ? round($vendido / $tickets, 2) : 0,
            'descuentos_bs' => round((float) $fila['descuentos_bs'], 2),
            'anuladas' => (int) $fila['anuladas'],
            'parte_qr' => $vendido > 0 ? round((float) $fila['ventas_qr'] / $vendido, 4) : 0,
            'salidas_bs' => round((float) $fila['total_salidas'], 2),
            'ventas_vs_pronostico' => $p50 > 0 ? round((int) $fila['presas'] / $p50, 4) : 1,
            'duracion_turno_horas' => round((float) $fila['duracion_turno_horas'], 2),
            'hora_cierre' => round((float) $fila['hora_cierre'], 2),
        ];
    }

    private function opinionDeLaIA(array &$cierre): void
    {
        $datos = $this->model->datosParaLaIA($cierre['id_caja']);
        if (!$datos) {
            return;
        }
        $resultado = (new IAClienteCaja())->evaluarCierre($this->variablesIA($datos[0]));
        if ($resultado === null || empty($resultado['status'])) {
            return; // el servicio no respondió o el modelo todavía no está entrenado: rige la tolerancia
        }
        $distinta = !empty($resultado['es_anomalia']);
        // Lo que lo hizo distinto ("anuladas+"): solo una variable conocida y su signo
        $variable = $distinta && is_string($resultado['variable'] ?? null) && preg_match('/\A[a-z_]{1,38}[+-]\z/', $resultado['variable']) ? $resultado['variable'] : '';
        $quedo = $this->model->guardarOpinionIA($cierre['id_caja'], $resultado['score_anomalia'] ?? null, $distinta, $variable, $datos[0]['pronostico_noche']);
        $cierre['es_anomalia'] = $quedo['es_anomalia'];
        $cierre['motivo'] = $quedo['motivo'];
    }

    // La diferencia que se acepta sin revisar: la pone el dueño en Configuración
    private function tolerancia(): float
    {
        require_once __DIR__ . '/../Models/ConfiguracionModel.php';
        $valor = $this->leerMonto((new ConfiguracionModel())->leerValor('tolerancia_caja', self::TOLERANCIA_POR_DEFECTO));
        return $valor ?? (float) self::TOLERANCIA_POR_DEFECTO;
    }

    // Un monto escrito con punto o con coma: hasta seis cifras y dos decimales. Lo que no cumple: null
    private function leerMonto($valor): ?float
    {
        $texto = is_string($valor) ? str_replace(',', '.', trim($valor)) : '';
        return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $texto) ? (float) $texto : null;
    }

    private function esAdministrador(): bool
    {
        return (int) ($_SESSION['idUsuario']['tipo'] ?? 0) === 1;
    }

    private function responder(bool $status, string $msg, array $extra = [])
    {
        echo json_encode(['status' => $status, 'msg' => $msg] + $extra, JSON_UNESCAPED_UNICODE);
        die();
    }

    public function reentrenarModelo()
    {
        $this->esAdmin();
        // Las mismas variables que se evalúan al cerrar
        $registros = array_map(fn(array $fila) => $this->variablesIA($fila), $this->model->datosParaLaIA());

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
