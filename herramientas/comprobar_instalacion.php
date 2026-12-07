<?php
// Revisa la instalación del sistema en esta PC y dice qué está bien y qué falta. Solo lee: no cambia nada.
// Se corre desde la carpeta del sistema, después de instalar o de actualizar:
//   ..\..\php\php.exe herramientas\comprobar_instalacion.php
// "bien" está listo; "OJO" conviene mirarlo; "FALTA" hay que arreglarlo antes de usar el sistema.
// Termina con el código 1 si falta algo y con 0 si no
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Con PHP 8.2 se probó el sistema: con uno más viejo ni esta revisión llega al final
if (PHP_VERSION_ID < 80200) {
    echo 'PHP ' . PHP_VERSION . ': el sistema necesita PHP 8.2 o más nuevo (XAMPP 8.2). Mira la guía de instalación, "Si el XAMPP del local es viejo".' . PHP_EOL;
    exit(1);
}
chdir(dirname(__DIR__));
require 'Config/Config.php';
require 'Helpers/Helpers.php';
require 'Libraries/Core/Autoload.php';
require 'Models/ConfiguracionModel.php';

// Las tablas de una instalación al día (01_estructura.sql, con todas las migraciones hasta la 11)
const TABLAS = ['articulo', 'caja', 'categoria', 'cliente', 'configuracion', 'detalle_venta', 'historial_precio', 'intento_login',
    'menu', 'movimiento_inventario', 'pronostico', 'salida_caja', 'ticket', 'tipo', 'usuario', 'venta'];
const LLAVES = 23;
const INTERCALACION = 'utf8mb4_spanish_ci';

$cuenta = ['bien' => 0, 'OJO' => 0, 'FALTA' => 0];
function linea(string $nivel, string $texto): void
{
    global $cuenta;
    $cuenta[$nivel]++;
    echo '  ' . str_pad($nivel, 6) . ' ' . $texto . PHP_EOL;
}
function parte(string $titulo): void
{
    echo PHP_EOL . $titulo . PHP_EOL;
}

echo 'Revisión de la instalación de Chicken Lindo (solo lee: no cambia nada)' . PHP_EOL;

parte('PHP');
$faltan = array_values(array_filter(['pdo_mysql', 'mbstring', 'iconv', 'curl'], fn($extension) => !extension_loaded($extension)));
if ($faltan) {
    linea('FALTA', 'PHP ' . PHP_VERSION . ' sin ' . implode(', ', $faltan) . ': actívalas en php.ini');
} else {
    linea('bien', 'PHP ' . PHP_VERSION . ' con pdo_mysql, mbstring, iconv y curl');
}
if (!is_file('vendor/autoload.php')) {
    linea('FALTA', 'No está la carpeta vendor (las librerías de la impresora y de los PDF): el sistema no se copió completo');
}

parte('Configuración (Config/config.local.php)');
// Nada antes de <?php: lo que haya (por ejemplo la marca invisible que ponen algunos editores) sale antes de cada página
if ((string) @file_get_contents(getenv('CHICKENLINDO_CONFIG') ?: 'Config/config.local.php', false, null, 0, 5) !== '<?php') {
    linea('FALTA', 'Config/config.local.php tiene algo antes de "<?php" (por ejemplo una marca invisible del editor): guárdalo como UTF-8 sin BOM');
}
if (preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#', BASE_URL . '/')) {
    linea('bien', 'Dirección del sistema: ' . BASE_URL);
} else {
    linea('OJO', 'Dirección del sistema: ' . BASE_URL . ' (en la PC del local va http://localhost/' . basename(getcwd()) . ')');
}
linea(MODO_PRODUCCION ? 'bien' : 'OJO', MODO_PRODUCCION ? 'Modo producción: los errores no se muestran en pantalla'
    : "Modo desarrollo: los errores se muestran en pantalla (en la PC del local va 'modo' => 'produccion')");
linea(SOLO_ESTA_PC ? 'bien' : 'OJO', SOLO_ESTA_PC ? 'El sistema se abre solo desde esta PC'
    : "Se puede abrir desde otras computadoras de la red ('solo_esta_pc' => false)");

parte('Base de datos');
$pdo = null;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
} catch (PDOException $e) {
    linea('FALTA', 'No se pudo conectar a la base ' . DB_NAME . ' en ' . DB_HOST . ':' . DB_PORT . ' con el usuario ' . DB_USER
        . ' (¿está iniciado el servicio MySQL84? ¿la clave de config.local.php es la del usuario?). MySQL dijo: ' . $e->getMessage());
}
if ($pdo) {
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $mysql8 = !str_contains(strtolower($version), 'mariadb') && version_compare($version, '8.0', '>=');
    linea($mysql8 ? 'bien' : 'OJO', 'Conectado a ' . ($mysql8 ? 'MySQL ' : '') . $version . ', base ' . DB_NAME . ', usuario ' . DB_USER
        . ($mysql8 ? '' : ' (el sistema se probó con MySQL 8.4)'));
    // Con bind-address en "*" (lo que deja el instalador de MySQL) cualquiera de la red puede intentar entrar; lo
    // mismo el protocolo X (puerto 33060) si está prendido
    $abiertas = [];
    foreach ($pdo->query("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('bind_address', 'mysqlx_bind_address')")->fetchAll(PDO::FETCH_KEY_PAIR) as $variable => $direcciones) {
        if (array_diff(array_map(fn($direccion) => strtolower(trim($direccion)), explode(',', (string) $direcciones)), ['127.0.0.1', '::1', 'localhost'])) {
            $abiertas[] = "$variable = $direcciones";
        }
    }
    linea($abiertas ? 'OJO' : 'bien', $abiertas ? 'MySQL acepta conexiones de la red (' . implode(', ', $abiertas)
        . '): agrega bind-address=127.0.0.1 y mysqlx-bind-address=127.0.0.1 en su my.ini (está en la guía de instalación)' : 'MySQL escucha solo a esta PC');

    $tablas = $pdo->query('SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\'')->fetchAll(PDO::FETCH_KEY_PAIR);
    $llaves = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()')->fetchColumn();
    $faltanTablas = array_diff(TABLAS, array_keys($tablas));
    $otraIntercalacion = array_keys(array_filter($tablas, fn($intercalacion) => $intercalacion !== INTERCALACION));
    if ($faltanTablas) {
        linea('FALTA', 'Faltan tablas: ' . implode(', ', $faltanTablas) . ' (carga base de datos/instalacion/01_estructura.sql, o corre las migraciones que falten)');
    } elseif ($llaves !== LLAVES) {
        linea('FALTA', count($tablas) . " tablas y $llaves llaves (una instalación al día tiene " . LLAVES . ' llaves): falta alguna migración');
    } else {
        linea('bien', count(TABLAS) . ' tablas y ' . LLAVES . ' llaves');
    }
    if ($otraIntercalacion) {
        linea('OJO', 'Tablas con otra intercalación (no ' . INTERCALACION . '): ' . implode(', ', $otraIntercalacion));
    }
    // Lo último que agregó cada migración: así se sabe hasta cuál está al día
    $existe = function (string $tabla, ?string $columna = null) use ($pdo): bool {
        $consulta = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?' . ($columna !== null ? ' AND COLUMN_NAME = ?' : ''));
        $consulta->execute($columna !== null ? [$tabla, $columna] : [$tabla]);
        return (int) $consulta->fetchColumn() > 0;
    };
    $motivos = (string) $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salida_caja' AND COLUMN_NAME = 'motivo'")->fetchColumn();
    $migraciones = [
        '04' => $existe('historial_precio'),
        '05' => $existe('venta', 'clave_cobro'),
        '06' => $existe('salida_caja') && $existe('caja', 'fondo_inicial'),
        '07' => str_contains($motivos, "'gasto'") && !str_contains($motivos, "'compra'"),
        '08' => $existe('articulo') && $existe('movimiento_inventario') && $existe('menu', 'presas'),
        '09' => $existe('usuario', 'cambiar_clave') && !$existe('usuario', 'email'),
        '10' => $existe('pronostico'),
        '11' => $existe('caja', 'revision') && $existe('caja', 'pronostico_noche'),
        '12' => !$existe('caja', 'total_cierre'),
    ];
    $pendientes = array_keys(array_filter($migraciones, fn($aplicada) => !$aplicada));
    if ($pendientes) {
        linea('FALTA', 'Migraciones sin correr: ' . implode(', ', $pendientes) . ' (base de datos/migraciones/, en orden y después de respaldar)');
    } else {
        linea('bien', 'Al día con la última migración (12, la caja sin la columna total_cierre)');
    }

    // Permisos del usuario del sistema: los que necesita y ninguno más
    $permisos = [];
    foreach ($pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN) as $permiso) {
        if (preg_match('/^GRANT (.+) ON (\S+) TO /', $permiso, $partes)) {
            $permisos[str_replace('`', '', $partes[2])] = array_map('trim', explode(',', $partes[1]));
        }
    }
    $global = $permisos['*.*'] ?? [];
    $deLaBase = $permisos[DB_NAME . '.*'] ?? [];
    sort($deLaBase);
    if (strtolower(DB_USER) === 'root' || array_diff($global, ['USAGE'])) {
        linea('OJO', 'El sistema entra con un usuario con permisos sobre todo el servidor (' . DB_USER . '): mejor uno propio con SELECT, INSERT, UPDATE y DELETE sobre ' . DB_NAME);
    } elseif ($deLaBase === ['DELETE', 'INSERT', 'SELECT', 'UPDATE']) {
        linea('bien', 'El usuario ' . DB_USER . ' tiene solo los permisos que necesita (SELECT, INSERT, UPDATE y DELETE)');
    } else {
        linea('OJO', 'El usuario ' . DB_USER . ' tiene sobre ' . DB_NAME . ': ' . implode(', ', $deLaBase) . ' (alcanza con SELECT, INSERT, UPDATE y DELETE)');
    }

    if (!$faltanTablas) {
        $admins = (int) $pdo->query('SELECT COUNT(*) FROM usuario WHERE tipo = 1 AND estado = 1')->fetchColumn();
        linea($admins > 0 ? 'bien' : 'FALTA', $admins > 0 ? ($admins === 1 ? '1 administrador activo' : "$admins administradores activos")
            : 'No hay ningún administrador: corre base de datos/instalacion/crear_admin.php');
        $productos = (int) $pdo->query('SELECT COUNT(*) FROM menu WHERE estado = 1')->fetchColumn();
        linea($productos > 0 ? 'bien' : 'FALTA', $productos > 0 ? "$productos productos activos en la carta"
            : 'La carta no tiene productos: carga base de datos/instalacion/02_datos_iniciales.sql');
        $negocio = (new ConfiguracionModel())->datosDelNegocio();
        if (implode('', $negocio) === '') {
            linea('OJO', 'Faltan los datos del negocio (sucursal, dirección y teléfono): se escriben en Configuración y salen en el ticket');
        } else {
            linea('bien', 'Datos del negocio: ' . implode(' · ', array_filter($negocio)));
        }
    }
}

parte('Hora');
if ($pdo) {
    $horas = (new ConfiguracionModel())->horasDeLaBase();
    $problema = problemaDeHora($horas['ahora'], $horas['ultima_venta']);
    linea($problema === '' ? 'bien' : 'FALTA', $problema === '' ? 'La hora de la PC y la de la base coinciden: ' . formatoFecha(date('Y-m-d H:i:s'))
        . ' (revisa que sea la de ahora: sin internet, Windows no la corrige)' : $problema);
} else {
    linea('OJO', 'No se pudo revisar: falta la conexión a la base');
}

parte('Respaldos');
[$carpeta, $problemaCarpeta] = Respaldo::carpeta();
if ($problemaCarpeta !== '') {
    linea('FALTA', $problemaCarpeta);
} else {
    $libre = @disk_free_space($carpeta);
    $datosBase = $pdo ? (string) $pdo->query('SELECT @@datadir')->fetchColumn() : '';
    $unidad = fn(string $ruta) => strtoupper(substr(str_replace('/', '\\', $ruta), 0, 2));
    $mismaUnidad = $datosBase !== '' && $unidad($carpeta) === $unidad($datosBase);
    linea($mismaUnidad ? 'OJO' : 'bien', 'Carpeta: ' . $carpeta . ($libre !== false ? ' (libre: ' . Respaldo::tamano((int) $libre) . ')' : '')
        . ($mismaUnidad ? '. Está en la misma unidad (' . $unidad($datosBase) . ') que la base: si esa unidad se daña, se pierden las dos. Mejor otra unidad' : ''));
    if ($libre !== false && $libre < 1024 ** 3) {
        linea('OJO', 'Queda menos de 1 GB libre donde se guardan los respaldos');
    }
}
if (!is_file(PROGRAMA_MYSQLDUMP)) {
    linea('FALTA', 'No está el programa que saca los respaldos: ' . PROGRAMA_MYSQLDUMP . ' ("mysqldump" en config.local.php)');
}
if ($pdo && $problemaCarpeta === '') {
    $estado = Respaldo::estado();
    $aviso = Respaldo::aviso($estado);
    if ($aviso === '') {
        linea('bien', 'Último respaldo: ' . formatoFecha($estado['bien']) . ' (' . Respaldo::tamano($estado['bytes']) . ')');
    } else {
        linea('OJO', $aviso . ($estado['fallo'] > $estado['bien'] ? ': ' . $estado['motivo'] : '') . ' (en el sistema: Respaldos, "Respaldar ahora")');
    }
}
$programado = Respaldo::programado();
linea($programado === true ? 'bien' : ($programado === false ? 'FALTA' : 'OJO'), $programado === true ? 'Se hace solo todos los días (tarea de Windows "' . Respaldo::TAREA . '")'
    : ($programado === false ? 'Falta programar el respaldo diario: herramientas\programar_respaldo.ps1' : 'No se pudo preguntar a Windows por la tarea del respaldo'));

parte('Pronóstico del pollo');
// Lo calcula cada mañana ia_caja/pronosticar.py con el modelo Chronos-2, en esta PC y sin internet. Sin el pronóstico el
// sistema funciona igual (Inicio sigue con la regla de los últimos 7 días): por eso lo que falte aquí es OJO, no FALTA
require 'Libraries/IA/Pronostico.php';
$carpetaModelo = CARPETA_MODELOS_IA . '/' . Pronostico::MODELO;
$hayPython = is_file(PYTHON_IA);
$hayModelo = is_file($carpetaModelo . '/model.safetensors') && is_file($carpetaModelo . '/config.json');
if (!$hayPython) {
    linea('OJO', 'No está el Python de la IA: ' . PYTHON_IA . ' (se instala con herramientas\instalar_ia.ps1). Sin él no hay pronóstico: Inicio sigue con la regla de los últimos 7 días');
}
if (!$hayModelo) {
    linea('OJO', 'No está el modelo Chronos-2 en ' . $carpetaModelo . ' (se baja con herramientas\instalar_ia.ps1). Sin él no hay pronóstico: Inicio sigue con la regla de los últimos 7 días');
}
if ($hayPython && $hayModelo) {
    // Que ese Python tenga las librerías del pronóstico (cargarlas tarda unos segundos)
    $proceso = proc_open([PYTHON_IA, '-I', '-c', 'import chronos, numpy, pandas, torch'], [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['pipe', 'w']],
        $tuberias, null, null, ['bypass_shell' => true]);
    $errores = is_resource($proceso) ? trim((string) stream_get_contents($tuberias[2])) : 'no se pudo abrir';
    $codigo = is_resource($proceso) ? proc_close($proceso) : -1;
    $ultimaLinea = $errores === '' ? 'terminó con el código ' . $codigo : trim((string) array_slice(preg_split('/\R/', $errores), -1)[0]);
    linea($codigo === 0 ? 'bien' : 'OJO', $codigo === 0 ? 'Modelo Chronos-2 en ' . $carpetaModelo . ' (' . Respaldo::tamano((int) filesize($carpetaModelo . '/model.safetensors'))
        . ') y el Python de la IA con sus librerías' : 'Al Python de la IA (' . PYTHON_IA . ') le faltan las librerías del pronóstico (herramientas\instalar_ia.ps1): ' . $ultimaLinea);
}
if ($pdo) {
    $datosPronostico = new PronosticoModel();
    $hoy = $datosPronostico->hoy();
    $anoche = date('Y-m-d', strtotime("$hoy -1 day"));
    $faltan = Pronostico::diasQueFaltan(Pronostico::primerDia($datosPronostico->primeraVenta(), $anoche), $anoche);
    $estado = Pronostico::estado();
    if ($faltan > 0) {
        linea('bien', 'Todavía no hay pronóstico: ' . Pronostico::textoDeFaltan($faltan) . ' (empieza solo)');
    } elseif (Pronostico::aviso($estado, $hoy, $faltan) === '') {
        linea('bien', 'Último cálculo: ' . formatoFecha($estado['bien']) . ', con las ventas hasta el ' . substr(formatoFecha($estado['noche']), 0, 10));
    } elseif ($estado['fallo'] !== '' && $estado['fallo'] > $estado['bien']) {
        linea('OJO', 'El último cálculo (' . formatoFecha($estado['fallo']) . ') no se hizo: ' . $estado['motivo'] . ' (en el sistema: Reportes, Pronóstico, "Calcular ahora")');
    } else {
        linea('OJO', 'No hay pronóstico de anoche ni de anteanoche (en el sistema: Reportes, Pronóstico, "Calcular ahora")');
    }
    // La historia de la versión 1 (opcional): si se usa, el pronóstico no espera los días de ventas
    $historia = Pronostico::datosDeLaHistoria($datosPronostico->primeraVenta(), $anoche);
    if (!$historia['hay']) {
        linea('bien', 'Sin historia de la versión 1: el pronóstico empieza cuando haya ' . Pronostico::MINIMO_DIAS . ' días de ventas');
    } elseif ($historia['problema'] !== '') {
        linea('OJO', 'La historia de la versión 1 no se usa: ' . $historia['problema'] . ' (' . HISTORIA_PRONOSTICO . ')');
    } elseif ($historia['usa']) {
        linea('bien', 'Historia de la versión 1: ' . $historia['dias'] . ' días, del ' . formatoFecha($historia['desde']) . ' al ' . formatoFecha($historia['hasta']));
    } else {
        linea('OJO', 'La historia de la versión 1 termina el ' . formatoFecha($historia['hasta']) . ': no empalma con las ventas de ahora y no se usa');
    }
}
$programado = Pronostico::programado();
linea($programado === true ? 'bien' : 'OJO', $programado === true ? 'Se calcula solo cada mañana (tarea de Windows "' . Pronostico::TAREA . '")'
    : ($programado === false ? 'Falta programar el pronóstico de cada mañana: ' . ($hayPython ? 'herramientas\programar_pronostico.ps1' : 'herramientas\instalar_ia.ps1 (instala la IA y la programa)')
        : 'No se pudo preguntar a Windows por la tarea del pronóstico'));

parte('IA de la caja');
// La segunda opinión de cada cierre: el servicio ia_caja/app.py, que arranca al iniciar sesión en Windows y aprende cada
// mañana con la tarea del pronóstico. Sin él el cierre sigue con la tolerancia y las ventas bajas: lo que falte es OJO
require_once 'Libraries/IA/IACaja.php';
if (!preg_match('#^http://(127\.0\.0\.1|localhost):\d{1,5}$#', URL_SERVICIO_IA)) {
    linea('OJO', 'url_servicio_ia (' . URL_SERVICIO_IA . ') no es la de esta PC: el servicio de IA solo escucha a la propia PC (por ejemplo http://127.0.0.1:5001)');
}
$salud = (new IAClienteCaja())->salud();
if ($salud === null) {
    linea('OJO', 'El servicio de IA no responde en ' . URL_SERVICIO_IA . ': el cierre sigue solo con la tolerancia y las ventas bajas ('
        . ($hayPython ? 'reinicia la PC o corre herramientas\programar_ia_caja.ps1' : 'falta instalar la IA: herramientas\instalar_ia.ps1') . ')');
} elseif (empty($salud['status'])) {
    // Responde otro programa en ese puerto, o el servicio tuvo un error
    linea('OJO', 'En ' . URL_SERVICIO_IA . ' responde algo que no es el servicio de IA de la caja ('
        . (is_string($salud['msg'] ?? null) ? $salud['msg'] : 'no dice qué') . '): revisa que no haya otro programa en ese puerto y reinicia la PC');
} else {
    linea('bien', 'El servicio de IA responde en ' . URL_SERVICIO_IA . (!empty($salud['modelo_entrenado']) ? ' (aprendió con ' . (int) ($salud['cierres'] ?? 0) . ' cierres)' : ' (todavía no aprendió)'));
}
$programado = IACaja::programado();
linea($programado === true ? 'bien' : 'OJO', $programado === true ? 'Arranca solo al iniciar sesión en Windows (tarea "' . IACaja::TAREA . '")'
    : ($programado === false ? 'Falta programar el servicio de IA: ' . ($hayPython ? 'herramientas\programar_ia_caja.ps1' : 'herramientas\instalar_ia.ps1 (instala la IA y la programa)')
        : 'No se pudo preguntar a Windows por la tarea del servicio de IA'));
// Con qué cierres aprende sale de las tablas de las migraciones 10 y 11: sin ellas, esta parte espera (la de la base
// ya dijo qué migraciones faltan)
if ($pdo && empty($pendientes)) {
    $paraAprender = (new CajaModel())->cierresParaAprender();
    $estado = IACaja::estado();
    $hoy = $hoy ?? date('Y-m-d');
    if ($paraAprender < IACaja::MINIMO_CIERRES) {
        linea('bien', IACaja::textoDeFaltan($paraAprender) . ' Aprende sola, cada mañana');
    } elseif (IACaja::aviso($estado, $paraAprender, $hoy) === '') {
        linea('bien', $estado['bien'] === '' ? 'Todavía no aprendió: lo hace la próxima mañana, con la tarea del pronóstico'
            : 'Aprendió el ' . formatoFecha($estado['bien']) . ' con ' . $estado['cierres'] . ' cierres');
    } else {
        linea('OJO', IACaja::frase($estado, $paraAprender, $hoy)['texto']);
    }
} elseif ($pdo) {
    linea('OJO', 'Con qué cierres aprende la IA de la caja se revisa después de correr las migraciones que faltan');
}

parte('Impresora de tickets');
if ($pdo) {
    $nombre = Impresoras::deTickets();
    $lista = $nombre !== '' ? Impresoras::lista() : null;
    $impresora = $lista !== null ? Impresoras::buscar($lista, $nombre) : null;
    if ($nombre === '') {
        linea('OJO', 'No hay ninguna impresora elegida: elígela en Configuración y pulsa "Probar"');
    } elseif ($lista === null) {
        linea('OJO', "Impresora \"$nombre\": no se pudo preguntar a Windows si está instalada");
    } elseif ($impresora === null) {
        linea('FALTA', "La impresora \"$nombre\" no aparece compartida en Windows con ese nombre: elige otra en Configuración");
    } elseif ($impresora['en_cola'] > 0) {
        linea('OJO', "Impresora \"$nombre\": " . ($impresora['en_cola'] === 1 ? '1 papel espera' : $impresora['en_cola'] . ' papeles esperan')
            . ' en la cola de Windows (¿apagada o sin papel? Se pueden cancelar en Configuración)');
    } elseif ($impresora['sin_conexion']) {
        linea('OJO', "Impresora \"$nombre\": Windows la tiene sin conexión");
    } else {
        linea('bien', "Tickets en \"$nombre\": compartida en Windows y sin papeles esperando");
    }
} else {
    linea('OJO', 'No se pudo revisar: falta la conexión a la base');
}

parte('Al prender la PC');
// Apache (de XAMPP) y MySQL 8.4 como servicios de Windows que arrancan solos: así el sistema abre sin que nadie
// tenga que iniciarlos. El MySQL de XAMPP (servicio "mysql") no debe arrancar: usa el mismo puerto
$guion = '$ProgressPreference = "SilentlyContinue"; $lista = @(Get-Service -Name "Apache2.4", "MySQL*" -ErrorAction SilentlyContinue | ForEach-Object { '
    . '[pscustomobject]@{ nombre = $_.Name; estado = [string]$_.Status; inicio = [string]$_.StartType } }); '
    . 'ConvertTo-Json -InputObject $lista -Compress';
$servicios = PHP_OS_FAMILY === 'Windows' ? json_decode((string) shell_exec('powershell -NoProfile -NonInteractive -EncodedCommand '
    . base64_encode(mb_convert_encoding($guion, 'UTF-16LE', 'UTF-8')) . ' 2>NUL'), true) : null;
if (!is_array($servicios)) {
    linea('OJO', 'No se pudo preguntar a Windows por los servicios de Apache y MySQL');
} else {
    $apache = array_values(array_filter($servicios, fn($servicio) => strcasecmp($servicio['nombre'], 'Apache2.4') === 0))[0] ?? null;
    $deXampp = array_values(array_filter($servicios, fn($servicio) => strcasecmp($servicio['nombre'], 'mysql') === 0))[0] ?? null;
    $arrancan = array_column(array_filter($servicios, fn($servicio) => stripos($servicio['nombre'], 'mysql') === 0
        && strcasecmp($servicio['nombre'], 'mysql') !== 0 && $servicio['inicio'] === 'Automatic'), 'nombre');
    if ($apache === null) {
        linea('OJO', 'Apache no está instalado como servicio de Windows: no arranca solo al prender la PC (en el panel de XAMPP abierto como administrador, la casilla "Service" de Apache)');
    } else {
        linea($apache['inicio'] === 'Automatic' ? 'bien' : 'OJO', $apache['inicio'] === 'Automatic' ? 'Apache arranca solo con Windows (servicio Apache2.4)'
            : 'El servicio de Apache no arranca solo con Windows (inicio: ' . $apache['inicio'] . ')');
    }
    linea($arrancan ? 'bien' : 'OJO', $arrancan ? 'MySQL arranca solo con Windows (servicio ' . implode(', ', $arrancan) . ')'
        : 'Ningún servicio de MySQL 8.4 arranca solo con Windows (se esperaba MySQL84, con inicio automático)');
    if ($deXampp !== null && ($deXampp['estado'] === 'Running' || $deXampp['inicio'] === 'Automatic')) {
        linea('OJO', 'El MySQL de XAMPP está instalado como servicio ("mysql") y usa el mismo puerto que MySQL 8.4: quítalo desde el panel de XAMPP (como administrador, la casilla "Service" de MySQL)');
    }
}

parte('Apache');
// Apache de XAMPP: con "Listen 80" acepta conexiones de toda la red; con "Listen 127.0.0.1:80", solo de esta PC
$conf = dirname(PHP_BINARY, 2) . '/apache/conf/httpd.conf';
if (!is_file($conf)) {
    linea('OJO', 'No se encontró la configuración de Apache (' . $conf . ')');
} else {
    $archivos = [$conf];
    $texto = (string) file_get_contents($conf);
    if (preg_match('/^\s*Include\s+"?conf\/extra\/httpd-ssl\.conf"?/mi', $texto) && is_file(dirname($conf) . '/extra/httpd-ssl.conf')) {
        $archivos[] = dirname($conf) . '/extra/httpd-ssl.conf';
    }
    $abiertos = [];
    foreach ($archivos as $archivo) {
        preg_match_all('/^\s*Listen\s+(\S+)/mi', (string) file_get_contents($archivo), $escucha);
        foreach ($escucha[1] as $direccion) {
            if (!preg_match('/^(127\.0\.0\.1|\[::1\]|localhost):\d+$/i', $direccion)) {
                $abiertos[] = "Listen $direccion (" . basename($archivo) . ')';
            }
        }
    }
    linea($abiertos ? 'OJO' : 'bien', $abiertos ? 'Apache acepta conexiones de la red: ' . implode(', ', $abiertos)
        . '. El sistema las rechaza, pero es mejor cambiarlo a 127.0.0.1 (está en la guía de instalación)' : 'Apache escucha solo a esta PC');
}
// Por el navegador solo se piden las pantallas, los estilos, los scripts y las imágenes. La carpeta .git (la copia
// del repositorio) y los demás archivos no se entregan: lo hace el .htaccess de la raíz, si Apache lo lee
$pedido = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true, 'follow_location' => 0]]);
$respondio = false;
$entregados = [];
foreach (['.git/HEAD' => 'la carpeta .git', 'composer.json' => 'composer.json', 'README.md' => 'README.md'] as $ruta => $que) {
    if (!is_file($ruta)) {
        continue;
    }
    $respuesta = @file_get_contents(BASE_URL . '/' . $ruta, false, $pedido);
    $respondio = $respondio || $respuesta !== false;
    if ($respuesta !== false && $respuesta !== '' && $respuesta === file_get_contents($ruta)) {
        $entregados[] = $que;
    }
}
if (!$respondio) {
    linea('OJO', 'Apache no responde en ' . BASE_URL . ' (¿está prendido?): no se revisó qué entrega por el navegador');
} elseif ($entregados) {
    linea('FALTA', 'Por el navegador se puede bajar ' . implode(', ', $entregados) . ': falta el archivo .htaccess de la carpeta del sistema'
        . ' o Apache no lo lee (en httpd.conf, la carpeta htdocs lleva "AllowOverride All")');
} else {
    linea('bien', 'Por el navegador no se baja la carpeta .git ni los archivos del sistema');
}

echo PHP_EOL . 'Resultado: ' . ($cuenta['FALTA'] === 0 && $cuenta['OJO'] === 0 ? 'todo bien.'
    : ($cuenta['FALTA'] > 0 ? $cuenta['FALTA'] . ' para arreglar (FALTA)' : 'nada para arreglar')
        . ($cuenta['OJO'] > 0 ? ' y ' . $cuenta['OJO'] . ' para mirar (OJO).' : '.')) . PHP_EOL;
exit($cuenta['FALTA'] > 0 ? 1 : 0);
