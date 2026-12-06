<?php
// La IA de cada mañana: calcula el pronóstico del pollo (con las ventas hasta ayer), después le enseña a la IA de la
// caja (con los cierres hasta anoche: IACaja::aprender) y dice cómo salió cada cosa. Lo corre cada mañana la tarea
// programada de Windows "Chicken Lindo - pronóstico diario" (la crea programar_pronostico.ps1) con php-win.exe, que
// no abre ninguna ventana. También se puede correr a mano desde la carpeta del sistema:
//   ..\..\php\php.exe herramientas\pronosticar.php
// Termina con el código 0 si las dos cosas salieron bien (o si todavía faltan ventas o cierres), con 1 si no salió el
// pronóstico y con 2 si salió el pronóstico pero la IA de la caja no aprendió (Windows lo muestra como "Último
// resultado": el 2 se ve como 0x2, que aquí no quiere decir que falte un archivo; programar_pronostico.ps1 programa
// la tarea igual con el 2)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
require 'Config/Config.php';
require 'Helpers/Helpers.php';
require 'Libraries/Core/Autoload.php';
require 'Libraries/IA/Pronostico.php';
require 'Libraries/IA/IACaja.php';

// Si la PC estaba apagada a la hora de la tarea, la tarea corre al prenderla, y MySQL puede estar arrancando todavía:
// mientras no acepte conexiones se le dan hasta 2 minutos. Además, si la base no responde, la conexión del sistema
// termina el programa como lo haría una página (con el código 0, "salió bien"); por eso aquí se prueba antes, para
// terminar con 1
const INTENTOS = 12;
const ESPERA = 10;
// Los errores de MySQL que dicen que el servidor no está (todavía): no se pudo conectar o se cortó la conexión.
// Otro error (una clave o una base equivocada) no se arregla esperando
const SIN_SERVIDOR = [2002, 2003, 2006, 2013];
for ($intento = 1; ; $intento++) {
    try {
        new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';' . DB_CHARSET, DB_USER, DB_PASSWORD,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $e) {
        $noEsta = in_array((int) $e->getCode(), SIN_SERVIDOR, true);
        if (!$noEsta || $intento === INTENTOS) {
            // El detalle va al registro de PHP (nunca trae la clave)
            error_log('Pronóstico: no se pudo conectar a la base de datos: ' . $e->getMessage());
            echo 'No se calculó el pronóstico ni aprendió la IA de la caja: ', $noEsta
                ? 'la base de datos no responde. Revisa que el servicio de MySQL esté iniciado.'
                : 'la base de datos no aceptó la conexión. Revisa los datos de la base en Config/config.local.php.', PHP_EOL;
            exit(1);
        }
        echo 'La base de datos todavía no responde; se vuelve a probar en ', ESPERA, ' segundos...', PHP_EOL;
        sleep(ESPERA);
    }
}

// Un error inesperado del pronóstico (de la base, por ejemplo) no deja sin aprender a la IA de la caja
try {
    $pronostico = Pronostico::calcular();
} catch (\Throwable $e) {
    error_log('Pronóstico: error inesperado: ' . $e->getMessage());
    $pronostico = ['ok' => false, 'msg' => 'No se calculó el pronóstico: hubo un error inesperado (el detalle está en el registro de PHP).'];
}
echo $pronostico['msg'], PHP_EOL;
// El pronóstico se pone un tope de tiempo (Pronostico::calcular); la IA de la caja tiene su propia espera, y un
// pronóstico lento no tiene que dejarla sin tiempo
set_time_limit(0);
// Aunque el pronóstico haya fallado, la IA de la caja aprende igual (con los cierres que ya se compararon). Si algo
// falla, IACaja::aprender lo anota y no corta la tarea
$caja = IACaja::aprender();
echo $caja['msg'], PHP_EOL;
exit(!$pronostico['ok'] ? 1 : ($caja['ok'] ? 0 : 2));
