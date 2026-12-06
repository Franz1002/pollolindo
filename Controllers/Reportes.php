<?php

class Reportes extends Controllers
{
    public $views;
    public $model;

    // Un período de ventas no puede pasar de un año
    private const MAX_DIAS = 366;

    // Lo que se cuenta de cada salida del inventario (ReportesModel::salidasDelInventario), en presas o unidades
    private const SALIDAS = ['vendidas', 'personal', 'sobrante', 'danio', 'cortesia', 'falto', 'sobro'];
    // La merma: el sobrante del cierre, el daño y lo que faltó en los conteos. El consumo del personal va aparte
    // (está previsto: no es una pérdida) y las cortesías también
    private const MERMA = ['sobrante', 'danio', 'falto'];

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }


    public function rventas()
    {
        $data['title'] = "Reportes";
        $data['page_functions_js'] = "functions_reportes.js";
        // La pantalla abre con las ventas de este mes: del día 1 a hoy, según el reloj de la base
        $hoy = $this->model->hoy();
        $data['hoy'] = $hoy;
        $data['ventas'] = $this->ventasDelPeriodo(substr($hoy, 0, 8) . '01', $hoy);
        // Los arqueos no van en la página: se piden recién al abrir esa parte (getArqueos). Arriba de ellos, cómo está la
        // IA de la caja (cambia a lo sumo una vez al día: va con la página)
        require_once __DIR__ . '/../Libraries/IA/IACaja.php';
        $data['ia_caja'] = IACaja::frase(IACaja::estado(), (new CajaModel())->cierresParaAprender(), $hoy);
        $this->views->getView($this, "rventas", $data);
    }

    // Todas las cajas para la parte "Arqueos de caja", de la más nueva a la más antigua. Solo datos:
    // la pantalla les da el formato
    public function getArqueos()
    {
        $monto = fn($valor) => $valor === null ? null : (float) $valor;
        $arqueos = [];
        foreach ($this->model->cajas() as $caja) {
            $abierta = $caja['estado'] !== 'cerrada';
            $arqueos[] = [
                'id_caja' => (int) $caja['id_caja'],
                'abierta' => $abierta,
                // Abierta desde un día anterior: quedó sin cerrar
                'olvidada' => $abierta && (int) $caja['dias_abierta'] > 0,
                'apertura' => (string) $caja['fecha_apertura'],
                'abrio' => (string) $caja['abrio'],
                'cierre' => $abierta ? null : (string) $caja['fecha_cierre'],
                'cerro' => $abierta ? '' : (string) $caja['cerro'],
                'vendido' => (float) $caja['vendido'],
                // Lo esperado, lo contado y la diferencia son los que quedaron guardados al cerrar
                'esperado' => $abierta ? null : $monto($caja['efectivo_esperado']),
                'contado' => $abierta ? null : $monto($caja['efectivo_declarado']),
                'diferencia' => $abierta ? null : $monto($caja['diferencia']),
                // Quedó para revisar (por la tolerancia, por las ventas o por la IA) y, si ya se revisó, cómo quedó:
                // "cierto" (faltó o sobró dinero, o algo se anotó mal) o "falsa" (falsa alarma), con lo que pasó
                'revisar' => !$abierta && (int) $caja['es_anomalia'] === 1,
                'motivo' => $abierta ? '' : (string) $caja['motivo_anomalia'],
                'revision' => $abierta ? null : $caja['revision'],
                'nota' => $abierta ? '' : (string) ($caja['revision_nota'] ?? ''),
                // Lo que explica el "debe haber": el cambio inicial y las salidas del cajón
                'fondo' => (float) $caja['fondo_inicial'],
                'salidas' => (float) $caja['salidas'],
            ];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($arqueos, JSON_UNESCAPED_UNICODE);
        die();
    }

    // Lo que muestra la ventana "Revisar cierre" de un cierre que quedó para revisar: el resultado, quién cerró y
    // cuándo, por qué quedó para revisar, la causa probable y la verificación del turno (las mismas reglas que el
    // cierre y que el arqueo en PDF), el ejemplo de "¿Qué pasó?" y, si ya se revisó, cómo quedó. Solo datos
    public function getRevision($idCaja)
    {
        $idCaja = intval($idCaja);
        $caja = $idCaja > 0 ? $this->model->cajaParaArqueo($idCaja) : false;
        if (!$caja) {
            $this->responder(false, 'Esa caja no existe.');
        }
        if ($caja['estado'] !== 'cerrada' || (int) $caja['es_anomalia'] !== 1) {
            $this->responder(false, 'Este cierre no quedó para revisar.');
        }
        $explicacion = $this->explicacionDelCierre($idCaja);
        $this->responder(true, '', [
            'id_caja' => $idCaja,
            'diferencia' => $caja['diferencia'] === null ? null : (float) $caja['diferencia'],
            'cerro' => (string) $caja['cerro'],
            'cierre' => (string) $caja['fecha_cierre'],
            'motivo' => (string) $caja['motivo_anomalia'],
            'causa' => $explicacion['causa'],
            'verificacion' => $explicacion['verificacion'],
            'ejemplo' => $explicacion['causa']['ejemplo'] ?? RevisionCierre::EJEMPLO,
        ] + $this->model->revisionDeCaja($idCaja));
    }

    // Guarda cómo quedó la revisión de un cierre (POST: id_caja; revision, "cierto" o "falsa"; nota, opcional, hasta
    // 200 letras; version, la huella de la revisión que mostró la ventana). Quién y cuándo los pone el servidor. Si
    // mientras tanto otra persona la cambió, no se guarda encima: responde cambio con la revisión de ahora
    public function guardarRevision()
    {
        $id = $_POST['id_caja'] ?? null;
        $idCaja = is_string($id) && preg_match('/\A\d{1,9}\z/', $id) ? (int) $id : 0;
        $version = $_POST['version'] ?? null;
        if ($idCaja <= 0 || !is_string($version) || !preg_match('/\A[0-9a-f]{16}\z/', $version)) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.');
        }
        $revision = $_POST['revision'] ?? '';
        if (!is_string($revision) || !in_array($revision, ['cierto', 'falsa'], true)) {
            $this->responder(false, 'Elige cómo quedó: Era cierto o Falsa alarma.', ['campo' => 'revision']);
        }
        $nota = $_POST['nota'] ?? '';
        if (!is_string($nota)) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.');
        }
        // Los espacios de más no cuentan
        $nota = trim(preg_replace('/\s+/u', ' ', $nota) ?? '');
        if (mb_strlen($nota) > 200) {
            $this->responder(false, 'Escribe qué pasó en 200 letras como máximo.', ['campo' => 'nota']);
        }
        try {
            $resultado = $this->model->guardarRevision($idCaja, $revision, $nota === '' ? null : $nota, (int) $_SESSION['idUsuario']['id'], $version);
        } catch (\Throwable $e) {
            error_log('No se pudo guardar la revisión de la caja ' . $idCaja . ': ' . $e->getMessage());
            $this->responder(false, 'No se pudo guardar la revisión. Inténtalo de nuevo.');
        }
        if ($resultado === 'no_existe') {
            $this->responder(false, 'Esa caja no existe.');
        }
        if ($resultado === 'no_se_revisa') {
            $this->responder(false, 'Este cierre no quedó para revisar.');
        }
        $ahora = $this->model->revisionDeCaja($idCaja);
        if ($resultado === 'cambio') {
            $this->responder(false, 'Este cierre ya se había revisado: la ventana muestra cómo quedó. Si quieres cambiarlo, elige otra vez y guarda.', ['cambio' => true] + $ahora);
        }
        $this->responder(true, 'Quedó como "' . ($revision === 'cierto' ? 'Era cierto' : 'Falsa alarma') . '".', $ahora);
    }

    // La causa probable y la verificación del turno de una caja cerrada (RevisionCierre), con los datos que guardó el
    // cierre: las mismas en la ventana "Revisar cierre" y en el arqueo en PDF
    private function explicacionDelCierre(int $idCaja): array
    {
        require_once __DIR__ . '/../Models/CajaModel.php';
        $turno = (new CajaModel())->turnoParaRevisar($idCaja);
        return $turno === null ? ['causa' => null, 'verificacion' => []]
            : ['causa' => RevisionCierre::causaProbable($turno), 'verificacion' => RevisionCierre::verificacion($turno)];
    }

    // Las ventas entre dos días, los dos incluidos (?desde=AAAA-MM-DD&hasta=AAAA-MM-DD)
    public function getVentas()
    {
        $periodo = $this->periodoPedido();
        if (isset($periodo['error'])) {
            $this->responder(false, $periodo['error']);
        }
        $this->responder(true, '', $this->ventasDelPeriodo($periodo['desde'], $periodo['hasta']));
    }

    // El pollo y las bebidas que salieron entre dos días, los dos incluidos (?desde=AAAA-MM-DD&hasta=AAAA-MM-DD)
    public function getPollo()
    {
        $periodo = $this->periodoPedido();
        if (isset($periodo['error'])) {
            $this->responder(false, $periodo['error']);
        }
        $this->responder(true, '', $this->polloDelPeriodo($periodo['desde'], $periodo['hasta']));
    }

    // El pronóstico del pollo entre dos días, los dos incluidos (?desde=AAAA-MM-DD&hasta=AAAA-MM-DD): lo que se
    // pronosticó contra lo que se vendió, los próximos días y cómo salió el último cálculo
    public function getPronostico()
    {
        $periodo = $this->periodoPedido();
        if (isset($periodo['error'])) {
            $this->responder(false, $periodo['error']);
        }
        $this->responder(true, '', $this->pronosticoDelPeriodo($periodo['desde'], $periodo['hasta']));
    }

    // Calcula ahora el pronóstico, lo mismo que hace cada mañana la tarea de Windows (tarda alrededor de un minuto),
    // y responde la parte con el período que se estaba viendo (en la dirección, como en getPronostico)
    public function calcularPronostico()
    {
        $periodo = $this->periodoPedido();
        if (isset($periodo['error'])) {
            $this->responder(false, $periodo['error']);
        }
        require_once __DIR__ . '/../Libraries/IA/Pronostico.php';
        // Mientras calcula, las demás pantallas de esta sesión siguen andando
        session_write_close();
        $resultado = Pronostico::calcular();
        $this->responder($resultado['ok'], $resultado['msg'], $this->pronosticoDelPeriodo($periodo['desde'], $periodo['hasta']));
    }

    // Lo que la parte "Pronóstico" muestra de un período: cada día que el local abrió, lo que se pronosticó la noche
    // anterior contra lo que se vendió (hoy no cuenta: todavía no terminó), y los números del período, sacados sobre
    // los mismos días para el modelo y para la regla de 7 días. Además, los próximos días (el último pronóstico) y cómo
    // salió el último cálculo. Todo en presas; lo que se prepara, en pollos. Solo datos: la pantalla les da el formato
    private function pronosticoDelPeriodo(string $desde, string $hasta): array
    {
        require_once __DIR__ . '/../Libraries/IA/Pronostico.php';
        $modelo = new PronosticoModel();
        $hoy = $modelo->hoy();
        $ayer = date('Y-m-d', strtotime("$hoy -1 day"));
        $hastaAyer = min($hasta, $ayer);
        $dias = [];
        foreach ($hastaAyer >= $desde ? $modelo->comparacion($desde, $hastaAyer) : [] as $fila) {
            $dias[] = $fila + ['pollos' => Pronostico::pollosParaPreparar($fila)];
        }

        // Los números del período. El error es lo vendido menos lo más probable, sin el signo; el porcentaje, sobre
        // lo vendido (WAPE). "Dentro del rango", con el rango como se ve (en presas enteras). "Faltó" y "sobró" son
        // con lo que sugirió Inicio: sus pollos enteros, menos el almuerzo y la cena del personal
        $paraVender = fn(array $dia) => $dia['pollos'] * Pronostico::PRESAS - $dia['personal'];
        $cuantos = count($dias);
        $suma = fn(callable $cuenta) => array_sum(array_map($cuenta, $dias));
        $vendidas = $suma(fn(array $dia) => $dia['vendidas']);
        $error = $suma(fn(array $dia) => abs($dia['vendidas'] - $dia['p50']));
        $errorRegla = $suma(fn(array $dia) => abs($dia['vendidas'] - $dia['regla']));
        $resumen = [
            'dias' => $cuantos,
            'error_medio' => $cuantos ? $error / $cuantos : null,
            'wape' => $vendidas > 0 ? 100 * $error / $vendidas : null,
            'error_regla' => $cuantos ? $errorRegla / $cuantos : null,
            'wape_regla' => $vendidas > 0 ? 100 * $errorRegla / $vendidas : null,
            'dentro' => count(array_filter($dias, fn(array $dia) => $dia['vendidas'] >= round($dia['p10']) && $dia['vendidas'] <= round($dia['p90']))),
            'falto' => count(array_filter($dias, fn(array $dia) => $dia['vendidas'] > $paraVender($dia))),
            'sobra' => $cuantos ? $suma(fn(array $dia) => max(0.0, $paraVender($dia) - $dia['vendidas'])) / $cuantos : null,
        ];

        // Los próximos días: el último pronóstico, de hoy en adelante
        $ultimo = $modelo->ultimoPronostico($hoy);
        $proximos = array_map(fn(array $fila) => [
            'fecha' => $fila['fecha'],
            'p10' => $fila['p10'],
            'p50' => $fila['p50'],
            'p90' => $fila['p90'],
            'pollos' => Pronostico::pollosParaPreparar($fila),
        ], $ultimo);

        // Cómo salió el último cálculo: el último bueno y, si después falló, cuándo y por qué
        $primera = $modelo->primeraVenta();
        $faltan = Pronostico::diasQueFaltan(Pronostico::primerDia($primera, $ayer), $ayer);
        $estado = Pronostico::estado();
        $fallo = $estado['fallo'] !== '' && $estado['fallo'] > $estado['bien'];
        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'hoy' => $hoy,
            'resumen' => $resumen,
            'dias' => $dias,
            'proximos' => $proximos,
            'noche' => $ultimo[0]['noche'] ?? null,
            'estado' => [
                'faltan' => $faltan,
                'minimo' => Pronostico::MINIMO_DIAS,
                'bien' => $estado['bien'],
                'noche' => $estado['noche'],
                'fallo' => $fallo ? $estado['fallo'] : '',
                'motivo' => $fallo ? $estado['motivo'] : '',
                'programado' => Pronostico::programado(),
                'aviso' => Pronostico::aviso($estado, $hoy, $faltan),
                'historia' => Pronostico::datosDeLaHistoria($primera, $ayer),
            ],
        ];
    }

    // Lo que la parte "Pollo" muestra de un período: los totales del pollo, el pollo día por día y cada bebida, en
    // presas o unidades (así se pueden comparar); los totales del pollo llevan además su costo en Bs. Solo los
    // días y las bebidas en los que salió algo. Solo datos: la pantalla les da el formato
    private function polloDelPeriodo(string $desde, string $hasta): array
    {
        $vacio = array_fill_keys(self::SALIDAS, 0);
        $pollo = $vacio;
        $dias = [];
        $bebidas = [];
        foreach ($this->model->salidasDelInventario($desde, $hasta) as $fila) {
            $que = (string) $fila['que'];
            if (!isset($vacio[$que])) {
                continue;
            }
            if ($fila['tipo'] === 'pollo') {
                $dia = (string) $fila['dia'];
                $dias[$dia] ??= ['fecha' => $dia] + $vacio;
                $dias[$dia][$que] += (int) $fila['cuanto'];
                $pollo[$que] += (int) $fila['cuanto'];
            } else {
                $id = (int) $fila['articulo_id'];
                $bebidas[$id] ??= ['nombre' => (string) $fila['nombre']] + $vacio;
                $bebidas[$id][$que] += (int) $fila['cuanto'];
            }
        }
        $algo = fn(array $cuentas) => $cuentas['salio'] > 0 || $cuentas['sobro'] > 0;
        $costo = $this->model->costoDelPolloQueSalio($desde, $hasta);
        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'pollo' => $this->conMerma($pollo) + [
                'merma_bs' => round(array_sum(array_intersect_key($costo['bs'], array_flip(self::MERMA))), 2),
                'personal_bs' => round($costo['bs']['personal'], 2),
                'cortesia_bs' => round($costo['bs']['cortesia'], 2),
                // Presas que salieron sin venderse antes de la primera compra: no tienen costo y no suman en Bs
                'sin_costo' => (int) $costo['sin_costo'],
            ],
            'dias' => array_values(array_filter(array_map(fn(array $dia) => $this->conMerma($dia), $dias), $algo)),
            'bebidas' => array_values(array_filter(array_map(fn(array $bebida) => $this->conMerma($bebida), $bebidas), $algo)),
        ];
    }

    // Agrega la merma y todo lo que salió (lo vendido, lo del personal, las cortesías y otros, y la merma): el
    // porcentaje de merma se saca sobre eso. Una sola regla para los totales, cada día y cada bebida
    private function conMerma(array $cuentas): array
    {
        $cuentas['merma'] = array_sum(array_intersect_key($cuentas, array_flip(self::MERMA)));
        $cuentas['salio'] = $cuentas['vendidas'] + $cuentas['personal'] + $cuentas['cortesia'] + $cuentas['merma'];
        return $cuentas;
    }

    // Las mismas ventas en PDF, con las fechas en la dirección: solo lee, como el arqueo de una caja
    public function ventasPdf()
    {
        $periodo = $this->periodoPedido();
        if (isset($periodo['error'])) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            die($periodo['error']);
        }
        require_once __DIR__ . '/../Libraries/Pdf/VentasPdf.php';
        ['desde' => $desde, 'hasta' => $hasta] = $periodo;

        // Las mismas consultas que usa la pantalla: el papel y la pantalla no pueden dar números distintos
        $resumen = $this->model->resumenEntreFechas($desde, $hasta);
        // El pollo, como en la parte "Pollo" de la pantalla; solo si en el período salió algo del refrigerador
        $pollo = $this->polloDelPeriodo($desde, $hasta)['pollo'];
        $pdf = new VentasPdf('P', 'mm', 'Letter');
        $pdf->generar(array_merge($this->datosDelDocumento(), [
            'desde' => $desde,
            'hasta' => $hasta,
            'ventas' => (int) $resumen['ventas'],
            'total' => (float) $resumen['vendido'],
            'efectivo' => (float) $resumen['efectivo'],
            'qr' => (float) $resumen['qr'],
            'anuladas' => (int) $resumen['anuladas'],
            'monto_anulado' => (float) $resumen['monto_anulado'],
            'descuentos' => $this->model->descuentosEntreFechas($desde, $hasta),
            'productos' => $this->model->productosEntreFechas($desde, $hasta),
            'dias' => $this->model->diasEntreFechas($desde, $hasta),
            'pollo' => $pollo['salio'] > 0 ? $pollo : null,
        ]));
        $pdf->Output('I', 'ventas_' . $desde . ($hasta !== $desde ? '_a_' . $hasta : '') . '.pdf');
        die();
    }

    // Todo lo que la pantalla muestra de un período: los números, lo vendido por producto y lo vendido
    // por día. Solo datos: la pantalla les da el formato
    private function ventasDelPeriodo(string $desde, string $hasta): array
    {
        $resumen = $this->model->resumenEntreFechas($desde, $hasta);
        $productos = [];
        foreach ($this->model->productosEntreFechas($desde, $hasta) as $fila) {
            $productos[] = [
                'producto' => (string) $fila['nombre_menu'],
                'categoria' => (string) $fila['nombre_categoria'],
                'precio' => (float) $fila['precio'],
                'cantidad' => (int) $fila['cantidad'],
                'total' => (float) $fila['subtotal'],
            ];
        }
        $dias = [];
        foreach ($this->model->diasEntreFechas($desde, $hasta) as $fila) {
            $dias[] = [
                'fecha' => (string) $fila['dia'],
                'ventas' => (int) $fila['ventas'],
                'efectivo' => (float) $fila['efectivo'],
                'qr' => (float) $fila['qr'],
                'vendido' => (float) $fila['vendido'],
            ];
        }
        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'resumen' => [
                'ventas' => (int) $resumen['ventas'],
                'vendido' => (float) $resumen['vendido'],
                'efectivo' => (float) $resumen['efectivo'],
                'qr' => (float) $resumen['qr'],
                'descuentos' => (float) $this->model->descuentosEntreFechas($desde, $hasta)['monto'],
                'anuladas' => (int) $resumen['anuladas'],
                'monto_anulado' => (float) $resumen['monto_anulado'],
            ],
            'productos' => $productos,
            'dias' => $dias,
        ];
    }

    // El período que llega en la dirección, ya revisado: ['desde' => ..., 'hasta' => ...] (dos días
    // escritos como AAAA-MM-DD) o, si no vale, ['error' => por qué]
    private function periodoPedido(): array
    {
        $desde = $this->leerFecha($_GET['desde'] ?? '');
        $hasta = $this->leerFecha($_GET['hasta'] ?? '');
        if ($desde === null || $hasta === null) {
            return ['error' => 'Elige las dos fechas del período.'];
        }
        if ($hasta < $desde) {
            return ['error' => 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".'];
        }
        if ($desde->diff($hasta)->days >= self::MAX_DIAS) {
            return ['error' => 'Elige un período de un año como máximo.'];
        }
        return ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d')];
    }

    // Una fecha escrita como AAAA-MM-DD y que exista en el calendario; si no, null
    private function leerFecha($texto): ?DateTime
    {
        $fecha = is_string($texto) ? DateTime::createFromFormat('!Y-m-d', $texto) : false;
        return ($fecha && $fecha->format('Y-m-d') === $texto) ? $fecha : null;
    }

    private function responder(bool $status, string $msg, array $extra = [])
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        die();
    }

    // Arqueo de una caja en PDF: si sigue abierta sale como parcial; si se cerró, con su cuadre
    public function arqueoCaja($idCaja)
    {
        $idCaja = intval($idCaja);
        $caja = $idCaja > 0 ? $this->model->cajaParaArqueo($idCaja) : false;
        if (!$caja) {
            header('Content-Type: text/plain; charset=utf-8');
            die('Esa caja no existe.');
        }
        require_once __DIR__ . '/../Models/CajaModel.php';
        require_once __DIR__ . '/../Libraries/Pdf/ArqueoPdf.php';

        // Los montos salen de la misma consulta que usa el cierre de caja
        $resumen = (new CajaModel())->resumenVentasCaja($idCaja);
        $anuladas = $this->model->anuladasDeCaja($idCaja);
        $productos = $this->model->productosDeCaja($idCaja);
        $abierta = $caja['estado'] !== 'cerrada';
        // Las salidas se leen una sola vez: la lista del papel y, con la caja abierta, el total que resta el cuadre
        // salen de las mismas filas (una salida anotada en ese instante no deja dos totales distintos).
        // Con la caja cerrada, el total es el que guardó el cierre
        $detalleSalidas = $this->model->salidasDeCaja($idCaja);
        $centavosVigentes = array_sum(array_map(fn(array $s) => $s['estado'] === 'vigente' ? (int) round((float) $s['monto'] * 100) : 0, $detalleSalidas));
        $salidas = $abierta ? $centavosVigentes / 100 : (float) $caja['total_salidas'];
        $fondo = (float) $caja['fondo_inicial'];
        // El pollo del turno, en presas: solo si la caja movió el pollo (las de antes del inventario no lo movieron)
        $movido = $this->model->polloDeCaja($idCaja);
        $pollo = $movido['movimientos'] > 0 ? ['vendidas' => $movido['vendidas'], 'sobrante' => $movido['sobrante']] : null;
        // Si quedó para revisar: la causa probable (la misma que la revisión en Reportes) y cómo quedó la revisión.
        // No entran en el código de verificación: revisar un cierre no cambia el papel que ya se imprimió
        $revisar = !$abierta && (int) $caja['es_anomalia'] === 1;

        $pdf = new ArqueoPdf('P', 'mm', 'Letter');
        $pdf->generar(array_merge($this->datosDelDocumento(), [
            'numero' => $idCaja,
            'abierta' => $abierta,
            'apertura' => $caja['fecha_apertura'],
            'abrio' => $caja['abrio'] ?? '-',
            'cierre' => $caja['fecha_cierre'],
            'cerro' => $caja['cerro'] ?? '-',
            'ventas' => (int) $resumen['cantidad_tickets'],
            'total' => (float) $resumen['total_ventas'],
            'efectivo' => (float) $resumen['total_efectivo'],
            'qr' => (float) $resumen['total_qr'],
            'fondo' => $fondo,
            'salidas' => $salidas,
            // Lo esperado, lo contado y la diferencia son los que quedaron guardados al cerrar; con la caja
            // abierta, lo que debería haber ahora
            'esperado' => $abierta ? round($fondo + (float) $resumen['total_efectivo'] - $salidas, 2) : (float) $caja['efectivo_esperado'],
            'tolerancia' => $abierta || $caja['tolerancia'] === null ? null : (float) $caja['tolerancia'],
            'contado' => $abierta ? null : (float) $caja['efectivo_declarado'],
            'diferencia' => $abierta ? null : (float) $caja['diferencia'],
            'revisar' => $revisar,
            'motivo' => $abierta ? '' : (string) $caja['motivo_anomalia'],
            'causa' => $revisar ? $this->explicacionDelCierre($idCaja)['causa'] : null,
            'revision' => $revisar ? $this->model->revisionDeCaja($idCaja)['revision'] : null,
            'anuladas' => $anuladas,
            // Cada salida del cajón, con su motivo como se dice en las pantallas (gasto, retiro del dueño u otro)
            'detalle_salidas' => array_map(function (array $salida) {
                $salida['motivo'] = motivosDeSalida()[$salida['motivo']] ?? $salida['motivo'];
                return $salida;
            }, $detalleSalidas),
            'descuentos' => $this->model->descuentosDeCaja($idCaja),
            'productos' => $productos,
            'pollo' => $pollo,
            'codigo' => $abierta ? '' : $this->codigoDeVerificacion($caja, $resumen, $anuladas, $productos, $fondo, $salidas, $pollo),
        ]));
        $pdf->Output('I', sprintf('arqueo_caja_%06d.pdf', $idCaja));
        die();
    }

    // Huella de una caja cerrada: si después cambia algún dato de esa caja, el código del papel ya no coincide
    private function codigoDeVerificacion(array $caja, array $resumen, array $anuladas, array $productos, float $fondo, float $salidas, ?array $pollo): string
    {
        $partes = [
            $caja['id_caja'], $caja['fecha_apertura'], $caja['fecha_cierre'],
            $caja['efectivo_esperado'], $caja['efectivo_declarado'], $caja['diferencia'],
            $resumen['cantidad_tickets'], $resumen['total_ventas'], $resumen['total_efectivo'], $resumen['total_qr'],
            count($anuladas), number_format(array_sum(array_column($anuladas, 'total_venta')), 2, '.', ''),
            number_format(array_sum(array_column($productos, 'subtotal')), 2, '.', ''),
        ];
        // El cambio inicial y las salidas entran solo si hubo: las cajas de antes conservan el código de su papel
        if (round($fondo, 2) != 0 || round($salidas, 2) != 0) {
            $partes[] = number_format($fondo, 2, '.', '');
            $partes[] = number_format($salidas, 2, '.', '');
        }
        // El pollo del turno, igual: solo en las cajas que lo movieron (las de antes conservan su código)
        if ($pollo !== null) {
            $partes[] = 'pollo ' . $pollo['vendidas'] . ' ' . $pollo['sobrante'];
        }
        return strtoupper(implode('-', str_split(substr(hash('sha256', implode('|', $partes)), 0, 12), 4)));
    }

    // Lo que llevan todos los documentos: el negocio (sus datos los escribe el dueño en Configuración),
    // el logo, y cuándo y quién lo emite
    private function datosDelDocumento(): array
    {
        require_once __DIR__ . '/../Models/ConfiguracionModel.php';
        // Sucursal, dirección y teléfono: los escribe el dueño en Configuración (lo que falta no sale). En el
        // encabezado van en dos líneas: la sucursal con el teléfono y, debajo, la dirección
        $negocio = (new ConfiguracionModel())->datosDelNegocio();
        return [
            'negocio' => 'Chicken Lindo a la Leña',
            'detalle_negocio' => implode("\n", array_filter([
                implode(' · ', array_filter([$negocio['sucursal'], $negocio['telefono'] !== '' ? 'Tel. ' . $negocio['telefono'] : ''])),
                $negocio['direccion'],
            ])),
            'logo' => __DIR__ . '/../Assets/images/logo_documentos.jpg',
            'emitido' => date('Y-m-d H:i:s'),
            'emitido_por' => trim(($_SESSION['idUsuario']['nombre'] ?? '') . ' ' . ($_SESSION['idUsuario']['apellido'] ?? '')),
        ];
    }
}
