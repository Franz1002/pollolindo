<?php
// El pronóstico del pollo: cuántas presas se venderán en cada uno de los 7 días siguientes, cuánto conviene preparar
// y cuándo hay que pedir pollo. Lo calcula cada mañana la tarea programada de Windows "Chicken Lindo - pronóstico
// diario" (herramientas/pronosticar.php) y también el botón "Calcular ahora" de Reportes, siempre con las ventas
// hasta la noche anterior: así cada día se pronostica con lo que se sabía la noche antes, igual que en la comparación
// de métodos. El cálculo lo hace ia_caja/pronosticar.py (Chronos-2, en esta PC y sin internet); aquí se le pasan los
// datos y se guarda lo que devuelve en la tabla pronostico. Inicio y Reportes solo leen esa tabla: nunca esperan a
// la IA. Cómo salió cada intento queda en configuracion (pronostico_*), como el respaldo
require_once __DIR__ . '/../../Models/PronosticoModel.php';
require_once __DIR__ . '/../../Models/ConfiguracionModel.php';

class Pronostico
{
    // Días de calendario de ventas que hacen falta para el primer pronóstico: con menos, en la comparación de
    // métodos el modelo no le ganaba a la regla de siempre
    const MINIMO_DIAS = 14;
    // Días que se pronostican cada vez
    const DIAS = 7;
    // Presas por pollo
    const PRESAS = 8;
    // Minutos como máximo para el cálculo (la primera carga del modelo tarda medio minuto)
    const MINUTOS = 5;
    // El nivel para preparar si todavía no se sabe lo que cuesta una presa (no hubo compras)
    const NIVEL_SIN_COSTO = 0.7;
    // Días entre una compra de pollo y la siguiente mientras no haya tres compras (para saber cuánto pedir)
    const DIAS_ENTRE_COMPRAS = 3;
    // Días que tarda en llegar el pollo pedido si no se dijo otra cosa en Configuración
    const DIAS_PEDIDO = 2;
    // La historia de la versión 1 se usa si empalma con las ventas de este sistema: si termina a lo más estos días antes
    const EMPALME_DIAS = 7;
    // La carpeta del modelo, dentro de la carpeta de los modelos
    const MODELO = 'chronos-2';
    // Nombre de la tarea programada de Windows (la crea herramientas/programar_pronostico.ps1)
    const TAREA = 'Chicken Lindo - pronóstico diario';

    // Calcula ahora el pronóstico con las ventas hasta ayer y lo guarda. Devuelve ['ok' => bool, 'msg' => texto
    // para la persona]. Todavía sin los días de ventas que hacen falta no es un error: ok, y dice cuántos faltan
    public static function calcular(): array
    {
        // El cálculo puede pasar del tiempo que PHP da a una página (en Windows cuenta el reloj): se le da el del
        // cálculo y un minuto más
        set_time_limit(self::MINUTOS * 60 + 60);
        $modelo = new PronosticoModel();
        $pdo = Conexion::obtener();
        // Uno a la vez: si ya se está calculando (la tarea y el botón al mismo tiempo), este no empieza
        $candado = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $candado->execute(['pronostico_' . DB_NAME]);
        if ((int) $candado->fetchColumn() !== 1) {
            return ['ok' => false, 'msg' => 'El pronóstico ya se está calculando en este momento. Espera un minuto y vuelve a mirar.'];
        }
        try {
            $hoy = $modelo->hoy();
            $noche = date('Y-m-d', strtotime("$hoy -1 day"));
            // Con la historia de la versión 1 (si la hay y empalma), los días de ventas ya alcanzan desde el primer día
            $primera = $modelo->primeraVenta();
            $faltan = self::diasQueFaltan(self::primerDia($primera, $noche), $noche);
            if ($faltan > 0) {
                return ['ok' => true, 'msg' => 'Todavía no hay pronóstico: ' . self::textoDeFaltan($faltan) . '.'];
            }
            $costo = $modelo->costoDeLaPresa();
            $precio = $modelo->precioDeLaPresa($hoy);
            $nivel = self::nivelParaPreparar($costo, $precio);
            $personal = $modelo->personalPorDia($hoy);
            [$respuesta, $problema] = self::correrPython([
                'noche' => $noche,
                'dias' => self::diasParaElModelo($modelo, $primera, $noche),
                'nivel' => $nivel,
                'modelo' => CARPETA_MODELOS_IA . '/' . self::MODELO,
            ]);
            if ($problema === '') {
                [$filas, $problema] = self::filasDe($respuesta, $noche, $nivel, $personal);
                if ($problema === '') {
                    // Aunque el modelo haya fallado, la regla de 7 días queda guardada (para comparar)
                    $modelo->guardarNoche($noche, $filas);
                    $problema = $respuesta['ok'] ? '' : (string) $respuesta['error'];
                }
            }
            if ($problema !== '') {
                self::guardar(['pronostico_fallo' => date('Y-m-d H:i:s'), 'pronostico_motivo' => mb_substr($problema, 0, 250)]);
                return ['ok' => false, 'msg' => 'No se calculó el pronóstico. ' . $problema];
            }
            self::guardar([
                'pronostico_bien' => date('Y-m-d H:i:s'),
                'pronostico_noche' => $noche,
                'pronostico_costo' => (string) round($costo, 2),
                'pronostico_precio' => (string) $precio,
                'pronostico_segundos' => (string) ($respuesta['segundos'] ?? 0),
            ]);
            return ['ok' => true, 'msg' => 'Pronóstico calculado con las ventas hasta el ' . substr(formatoFecha($noche), 0, 10) . '.'];
        } finally {
            $libre = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $libre->execute(['pronostico_' . DB_NAME]);
        }
    }

    // Cuántos días de ventas faltan para el primer pronóstico: los días de calendario desde la primera venta hasta
    // la noche tienen que llegar a MINIMO_DIAS
    public static function diasQueFaltan(?string $primera, string $noche): int
    {
        if ($primera === null || $primera > $noche) {
            return self::MINIMO_DIAS;
        }
        $dias = (int) round((strtotime($noche) - strtotime($primera)) / 86400) + 1;
        return max(0, self::MINIMO_DIAS - $dias);
    }

    // La historia de la versión 1: el archivo que arma ia_caja/evaluacion/serie_desde_volcado.py con la exportación de
    // la base anterior (fecha,dia,ventas,presas,bs; un renglón por día). Va fuera de la base, que empieza sin ventas, y
    // solo la lee el pronóstico. Devuelve los días que el local abrió, en orden, y el problema si el archivo no se
    // entiende (entonces ningún día: una historia a medias es peor que ninguna)
    public static function historia(): array
    {
        if (!is_file(HISTORIA_PRONOSTICO)) {
            return ['dias' => [], 'problema' => ''];
        }
        $archivo = @fopen(HISTORIA_PRONOSTICO, 'r');
        if (!$archivo) {
            return ['dias' => [], 'problema' => 'no se pudo abrir el archivo'];
        }
        try {
            // La primera línea dice las columnas (sin la marca BOM que dejan algunos programas)
            $columna = array_flip(array_map(fn($nombre) => trim((string) $nombre, "\xEF\xBB\xBF \t"), fgetcsv($archivo) ?: []));
            if (!isset($columna['fecha'], $columna['ventas'], $columna['presas'])) {
                return ['dias' => [], 'problema' => 'le faltan las columnas fecha, ventas y presas'];
            }
            $dias = [];
            $renglon = 1;
            while (($fila = fgetcsv($archivo)) !== false) {
                $renglon++;
                if ($fila === [null]) {
                    continue;
                }
                $fecha = trim((string) ($fila[$columna['fecha']] ?? ''));
                $ventas = trim((string) ($fila[$columna['ventas']] ?? ''));
                $presas = trim((string) ($fila[$columna['presas']] ?? ''));
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) || !checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])
                    || !ctype_digit($ventas) || !ctype_digit($presas)) {
                    return ['dias' => [], 'problema' => "el renglón $renglon no se entiende"];
                }
                // Un día sin ventas es un día que no abrió: no cuenta como un día de 0 presas
                if ((int) $ventas > 0) {
                    $dias[$fecha] = ['fecha' => $fecha, 'presas' => (int) $presas];
                }
            }
            ksort($dias);
            return ['dias' => array_values($dias), 'problema' => ''];
        } finally {
            fclose($archivo);
        }
    }

    // Los días de la historia que van delante de las ventas de este sistema: los anteriores a su primera venta (o hasta
    // anoche, si todavía no hay ventas), y solo si empalman con ellas. Si la historia termina más de EMPALME_DIAS antes,
    // en medio quedarían meses vacíos que el modelo leería como meses sin vender: entonces no se usa
    public static function historiaUsable(?string $primera, string $noche): array
    {
        $tope = $primera !== null && $primera <= $noche ? $primera : date('Y-m-d', strtotime("$noche +1 day"));
        $dias = array_values(array_filter(self::historia()['dias'], fn(array $dia) => $dia['fecha'] < $tope));
        if (!$dias) {
            return [];
        }
        $hueco = (int) round((strtotime($tope) - strtotime(end($dias)['fecha'])) / 86400) - 1;
        return $hueco <= self::EMPALME_DIAS ? $dias : [];
    }

    // El primer día de ventas que conoce el pronóstico: el primero de la historia que se usa o, si no, la primera venta
    public static function primerDia(?string $primera, string $noche): ?string
    {
        $historia = self::historiaUsable($primera, $noche);
        return $historia ? $historia[0]['fecha'] : $primera;
    }

    // Las presas por día que recibe el modelo: la historia que empalma y, después, las ventas de este sistema (en los
    // días que están en las dos, mandan las de este sistema)
    public static function diasParaElModelo(PronosticoModel $modelo, ?string $primera, string $noche): array
    {
        return array_merge(self::historiaUsable($primera, $noche), $primera === null ? [] : $modelo->presasPorDia($primera, $noche));
    }

    // Qué historia usa el pronóstico, para Reportes y la revisión de la instalación (solo datos: cada una le da su
    // formato). hay: existe el archivo; problema: no se entiende; usa: empalma; dias, desde y hasta: los que se usan o,
    // si no empalma, los de todo el archivo
    public static function datosDeLaHistoria(?string $primera, string $noche): array
    {
        $historia = self::historia();
        if ($historia['problema'] !== '') {
            return ['hay' => true, 'problema' => $historia['problema'], 'usa' => false, 'dias' => 0, 'desde' => null, 'hasta' => null, 'empalme' => self::EMPALME_DIAS];
        }
        $usa = self::historiaUsable($primera, $noche);
        $dias = $usa ?: $historia['dias'];
        return ['hay' => $historia['dias'] !== [], 'problema' => '', 'usa' => $usa !== [], 'dias' => count($dias),
            'desde' => $dias[0]['fecha'] ?? null, 'hasta' => $dias ? end($dias)['fecha'] : null, 'empalme' => self::EMPALME_DIAS];
    }

    // "falta 1 día de ventas" o "faltan 9 días de ventas"
    public static function textoDeFaltan(int $faltan): string
    {
        return $faltan === 1 ? 'falta 1 día de ventas' : "faltan $faltan días de ventas";
    }

    // Con qué nivel del pronóstico se prepara: el que equilibra lo que se pierde si sobra una presa (lo que costó)
    // con lo que se deja de ganar si falta (lo que deja la venta). Es la proporción crítica del problema del
    // vendedor de periódicos: ganancia / (ganancia + costo) = 1 - costo / precio. Va de 0.5 (lo más probable) a 0.9
    public static function nivelParaPreparar(float $costo, float $precio): float
    {
        if ($costo <= 0 || $precio <= 0) {
            return self::NIVEL_SIN_COSTO;
        }
        return min(0.9, max(0.5, round(1 - $costo / $precio, 1)));
    }

    // Cómo salió el último cálculo: el último bueno (cuándo, con las ventas hasta qué noche, con qué costo y precio
    // de la presa) y el último que falló (cuándo y por qué)
    public static function estado(): array
    {
        $config = new ConfiguracionModel();
        return [
            'bien' => $config->leerValor('pronostico_bien'),
            'noche' => $config->leerValor('pronostico_noche'),
            'costo' => (float) $config->leerValor('pronostico_costo', '0'),
            'precio' => (float) $config->leerValor('pronostico_precio', '0'),
            'fallo' => $config->leerValor('pronostico_fallo'),
            'motivo' => $config->leerValor('pronostico_motivo'),
        ];
    }

    // Lo que tiene que mirar el administrador ('' si nada): el último cálculo falló, o con los días de ventas que hacen
    // falta todavía no hay un pronóstico de anoche ni de anteanoche. Lo usan Inicio ("Para mirar hoy") y Reportes
    public static function aviso(array $estado, string $hoy, int $faltan): string
    {
        if ($faltan > 0) {
            return '';
        }
        if ($estado['fallo'] !== '' && $estado['fallo'] > $estado['bien']) {
            return 'Revisar el pronóstico';
        }
        if ($estado['noche'] === '' || $estado['noche'] < date('Y-m-d', strtotime("$hoy -2 days"))) {
            return 'Revisar el pronóstico';
        }
        return '';
    }

    // ¿Está programada en Windows la tarea que lo calcula cada mañana? null si no se pudo saber
    public static function programado(): ?bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }
        $proceso = proc_open(['schtasks', '/Query', '/TN', self::TAREA], [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']],
            $tuberias, null, null, ['bypass_shell' => true]);
        return is_resource($proceso) ? proc_close($proceso) === 0 : null;
    }

    // Los pollos que conviene tener listos un día (una fila del pronóstico): las presas a ese nivel más el almuerzo y la
    // cena del personal, hacia arriba (mejor que sobre media presa a que falte). La misma cuenta en Inicio y en Reportes
    public static function pollosParaPreparar(array $fila): int
    {
        return self::enPollos($fila['preparar'] + $fila['personal']);
    }

    // Presas en pollos enteros, hacia arriba. Antes se redondea a un decimal (como se guardan): una suma como
    // 295.3 + 8.7 puede dar 304.00000000000006, y eso no es un pollo más
    private static function enPollos(float $presas): int
    {
        return (int) ceil(round(max(0.0, $presas), 1) / self::PRESAS);
    }

    // El plan del pollo con el último pronóstico ($filas: de hoy en adelante, en orden; las de ultimoPronostico).
    // - Para qué día se prepara: hoy, o mañana si el día ya terminó ($modo 'manana': lo decide Inicio con las
    //   cajas). Cuánto preparar es el nivel del pronóstico más el almuerzo y la cena del personal, en pollos.
    // - Hasta qué día alcanza lo que hay ($stock presas; hoy ya salieron $salioHoy), dentro de la semana que empieza
    //   con el día para el que se prepara: se le resta lo que falta salir hoy y cada día siguiente, hasta que no
    //   alcance. null si no alcanza ni para hoy.
    // - Si hay que pedir: el pollo pedido llega $diasPedido días después de pedirlo, así que se pide hoy (o mañana,
    //   si el día ya terminó) si lo que hay no alcanza hasta el día en que llegaría: pedirlo un día después sería
    //   tarde. Es el punto de pedido de la gestión de inventarios, con la demanda del pronóstico. Se pide para los
    //   días que se suele dejar entre compras ($entreCompras; DIAS_ENTRE_COMPRAS si no se sabe), contando desde
    //   que llega, menos lo que quede ese día.
    // Más allá del último día pronosticado (el pedido puede llegar hasta 5 días después y ser para varios días), cada
    // día necesita lo del mismo día de la semana en el pronóstico: sus 7 días cubren la semana (si falta ese día,
    // el promedio de los que hay)
    // $stock null: el pollo no está contado (solo se calcula cuánto preparar)
    public static function plan(array $filas, string $hoy, string $modo, ?int $stock, int $salioHoy, int $diasPedido, ?int $entreCompras): array
    {
        $porDia = array_column($filas, null, 'fecha');
        $dia = fn(string $fecha, int $dias) => date('Y-m-d', strtotime("$fecha +$dias days"));
        $objetivo = $modo === 'manana' ? $dia($hoy, 1) : $hoy;
        // alcanza: null si no se pudo calcular; si no, el último día que cubre lo que hay (null: ni hoy) y si
        // alcanza para toda la semana
        $plan = ['objetivo' => $objetivo, 'preparar' => null, 'alcanza' => null, 'pedir' => null];
        $necesita = fn(array $fila) => $fila['preparar'] + $fila['personal'];

        if (isset($porDia[$objetivo])) {
            $fila = $porDia[$objetivo];
            $plan['preparar'] = [
                'pollos' => self::pollosParaPreparar($fila),
                'probable' => self::enPollos($fila['p50'] + $fila['personal']),
                'desde' => (int) round($fila['p10'] / self::PRESAS),
                'hasta' => (int) round($fila['p90'] / self::PRESAS),
                'nivel' => $fila['nivel'],
                'personal' => $fila['personal'],
            ];
        }
        if ($stock === null || !array_filter(array_keys($porDia), fn($fecha) => $fecha > $hoy)) {
            return $plan;
        }
        $porDiaDeLaSemana = [];
        foreach ($porDia as $fecha => $fila) {
            $porDiaDeLaSemana[date('N', strtotime($fecha))] = $necesita($fila);
        }
        $promedio = array_sum($porDiaDeLaSemana) / count($porDiaDeLaSemana);
        $necesidad = fn(string $fecha) => isset($porDia[$fecha]) ? $necesita($porDia[$fecha])
            : ($porDiaDeLaSemana[date('N', strtotime($fecha))] ?? $promedio);

        // Lo que queda después de lo que falta salir hoy (si el día no terminó)
        $queda = (float) $stock;
        if ($modo === 'hoy') {
            $queda -= max(0.0, $necesidad($hoy) - $salioHoy);
        }
        // Hasta qué día alcanza, en la semana que empieza con el día para el que se prepara
        $ultimo = $dia($objetivo, 6);
        $sobra = $queda;
        $cubre = $queda >= 0 ? $hoy : null;
        $faltaDesde = $queda >= 0 ? null : $hoy;
        for ($fecha = $dia($hoy, 1); $faltaDesde === null && $fecha <= $ultimo; $fecha = $dia($fecha, 1)) {
            if ($sobra < $necesidad($fecha)) {
                $faltaDesde = $fecha;
            } else {
                $sobra -= $necesidad($fecha);
                $cubre = $fecha;
            }
        }
        $plan['alcanza'] = ['cubre' => $cubre, 'toda_la_semana' => $faltaDesde === null];

        // ¿Hay que pedir? Sí, si no alcanza hasta el día en que llegaría lo que se pide hoy (o mañana, si el día ya
        // terminó: el pedido es lo que se hace al empezar el día siguiente)
        $llega = $dia($objetivo, $diasPedido);
        if ($faltaDesde === null || ($cubre !== null && $cubre >= $llega)) {
            return $plan;
        }
        // Lo que quedaría al llegar el pedido (negativo: faltaría pollo antes de que llegue)
        $alLlegar = $queda;
        for ($fecha = $dia($hoy, 1); $fecha < $llega; $fecha = $dia($fecha, 1)) {
            $alLlegar -= $necesidad($fecha);
        }
        $para = [];
        for ($k = 0; $k < ($entreCompras ?? self::DIAS_ENTRE_COMPRAS); $k++) {
            $para[] = $dia($llega, $k);
        }
        $presas = array_sum(array_map($necesidad, $para)) - max(0.0, $alLlegar);
        $plan['pedir'] = [
            'pollos' => self::enPollos($presas),
            'llega' => $llega,
            'dias_pedido' => $diasPedido,
            'para' => $para,
            'sabido' => $entreCompras !== null,
            'falta_antes' => self::enPollos(-$alLlegar),
        ];
        return $plan;
    }

    // Corre ia_caja/pronosticar.py con los datos y devuelve [lo que respondió, ''] o [null, qué pasó]. Los datos van
    // por un archivo (no en la orden) y la respuesta vuelve por otro; si tarda más de MINUTOS, se corta
    private static function correrPython(array $entrada): array
    {
        $guion = dirname(__DIR__, 2) . '/ia_caja/pronosticar.py';
        if (!is_file(PYTHON_IA)) {
            return [null, 'No se encontró el Python de la IA (' . PYTHON_IA . '): falta instalar la IA (herramientas\instalar_ia.ps1).'];
        }
        $archivos = ['entrada' => tempnam(sys_get_temp_dir(), 'pro'), 'salida' => tempnam(sys_get_temp_dir(), 'pro'), 'errores' => tempnam(sys_get_temp_dir(), 'pro')];
        try {
            file_put_contents($archivos['entrada'], json_encode($entrada));
            // Sin internet y sin barras de progreso. Python en Windows necesita SystemRoot (Apache no siempre la pasa)
            $entorno = array_merge(getenv(), ['PYTHONIOENCODING' => 'utf-8', 'PYTHONDONTWRITEBYTECODE' => '1', 'HF_HUB_OFFLINE' => '1',
                'HF_HUB_DISABLE_TELEMETRY' => '1', 'HF_HUB_DISABLE_PROGRESS_BARS' => '1', 'TRANSFORMERS_VERBOSITY' => 'error']);
            if (PHP_OS_FAMILY === 'Windows' && !isset($entorno['SystemRoot']) && !isset($entorno['SYSTEMROOT'])) {
                $entorno['SystemRoot'] = 'C:\\Windows';
            }
            // En Windows, el Python sin ventana (pythonw.exe, al lado del otro): la tarea de cada mañana corre con
            // php-win.exe, que no tiene ventana, y Windows le abriría una ventana negra a python.exe durante todo el
            // cálculo. La entrada y la salida van igual por los archivos
            $sinVentana = dirname(PYTHON_IA) . DIRECTORY_SEPARATOR . 'pythonw.exe';
            $python = PHP_OS_FAMILY === 'Windows' && is_file($sinVentana) ? $sinVentana : PYTHON_IA;
            $proceso = proc_open([$python, '-B', $guion],
                [0 => ['file', $archivos['entrada'], 'r'], 1 => ['file', $archivos['salida'], 'w'], 2 => ['file', $archivos['errores'], 'w']],
                $tuberias, dirname($guion), $entorno, ['bypass_shell' => true]);
            if (!is_resource($proceso)) {
                return [null, 'No se pudo abrir el programa del pronóstico.'];
            }
            $limite = microtime(true) + self::MINUTOS * 60;
            do {
                $estado = proc_get_status($proceso);
                if (!$estado['running']) {
                    break;
                }
                usleep(200000);
            } while (microtime(true) < $limite);
            if ($estado['running']) {
                proc_terminate($proceso);
                proc_close($proceso);
                return [null, 'El cálculo tardó más de ' . self::MINUTOS . ' minutos y se canceló.'];
            }
            proc_close($proceso);
            $respuesta = json_decode((string) file_get_contents($archivos['salida']), true);
            if ($estado['exitcode'] !== 0 || !is_array($respuesta)) {
                // La última línea de lo que dijo Python (por ejemplo, el error que lo detuvo)
                $lineas = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) file_get_contents($archivos['errores'])))));
                $dijo = $lineas ? mb_substr(end($lineas), 0, 200) : '';
                return [null, 'El programa del pronóstico no terminó bien' . ($dijo !== '' ? ': ' . $dijo : '.')];
            }
            return [$respuesta, ''];
        } finally {
            foreach ($archivos as $archivo) {
                @unlink($archivo);
            }
        }
    }

    // Las filas para la tabla pronostico, revisadas: siete días seguidos después de la noche, números de 0 para
    // arriba y en orden. Devuelve [filas, ''] o [[], qué está mal]
    private static function filasDe(array $respuesta, string $noche, float $nivel, float $personal): array
    {
        $fechas = [];
        for ($k = 1; $k <= self::DIAS; $k++) {
            $fechas[] = date('Y-m-d', strtotime("$noche +$k days"));
        }
        $numero = fn($valor) => is_int($valor) || is_float($valor) ? (is_finite((float) $valor) && $valor >= 0 ? (float) $valor : null) : null;
        $regla = $respuesta['regla7'] ?? null;
        if (!is_array($regla) || $regla === []) {
            // No calculó nada: lo que dijo, si dijo algo
            $dijo = is_string($respuesta['error'] ?? null) ? $respuesta['error'] : '';
            return [[], $dijo !== '' ? $dijo : 'El programa del pronóstico no devolvió nada.'];
        }
        if (array_column($regla, 'fecha') !== $fechas) {
            return [[], 'El programa del pronóstico devolvió otros días.'];
        }
        $filas = [];
        foreach ($regla as $dia) {
            if ($numero($dia['p50'] ?? null) === null) {
                return [[], 'El programa del pronóstico devolvió un número que no vale.'];
            }
            $filas[] = ['fecha' => $dia['fecha'], 'metodo' => 'regla7', 'p10' => null, 'p50' => $dia['p50'], 'p90' => null,
                'nivel' => null, 'preparar' => null, 'personal' => $personal];
        }
        $modelo = $respuesta['chronos2'] ?? [];
        if (!is_array($modelo) || ($modelo !== [] && array_column($modelo, 'fecha') !== $fechas)) {
            return [[], 'El programa del pronóstico devolvió otros días.'];
        }
        foreach ($modelo as $dia) {
            $valores = array_map(fn($clave) => $numero($dia[$clave] ?? null), ['p10', 'p50', 'preparar', 'p90']);
            if (in_array(null, $valores, true)) {
                return [[], 'El programa del pronóstico devolvió un número que no vale.'];
            }
            [$p10, $p50, $preparar, $p90] = $valores;
            if (!($p10 <= $p50 && $p50 <= $preparar && $preparar <= $p90)) {
                return [[], 'El programa del pronóstico devolvió un rango al revés.'];
            }
            $filas[] = ['fecha' => $dia['fecha'], 'metodo' => 'chronos2', 'p10' => $p10, 'p50' => $p50, 'p90' => $p90,
                'nivel' => $nivel, 'preparar' => $preparar, 'personal' => $personal];
        }
        return [$filas, ''];
    }

    private static function guardar(array $valores): void
    {
        $config = new ConfiguracionModel();
        try {
            foreach ($valores as $clave => $valor) {
                $config->guardarValor($clave, $valor);
            }
        } catch (\Throwable $e) {
            error_log('No se pudo anotar el resultado del pronóstico: ' . $e->getMessage());
        }
    }
}
