<?php
// Calcula ahora el pronóstico del pollo (con las ventas hasta ayer) y dice cómo salió. Lo corre cada mañana la tarea
// programada de Windows "Chicken Lindo - pronóstico diario" (la crea programar_pronostico.ps1) con php-win.exe, que
// no abre ninguna ventana. También se puede correr a mano desde la carpeta del sistema:
//   ..\..\php\php.exe herramientas\pronosticar.php
// Termina con el código 0 si salió bien (o si todavía faltan días de ventas) y con 1 si no (Windows lo muestra
// como "Último resultado")
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
require 'Config/Config.php';
require 'Helpers/Helpers.php';
require 'Libraries/Core/Autoload.php';
require 'Libraries/IA/Pronostico.php';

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
            echo 'No se calculó el pronóstico: ', $noEsta
                ? 'la base de datos no responde. Revisa que el servicio de MySQL esté iniciado.'
                : 'la base de datos no aceptó la conexión. Revisa los datos de la base en Config/config.local.php.', PHP_EOL;
            exit(1);
        }
        echo 'La base de datos todavía no responde; se vuelve a probar en ', ESPERA, ' segundos...', PHP_EOL;
        sleep(ESPERA);
    }
}

$resultado = Pronostico::calcular();
echo $resultado['msg'], PHP_EOL;
exit($resultado['ok'] ? 0 : 1);
