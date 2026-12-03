<?php
// Hace un respaldo de la base ahora y dice cómo salió. Lo corre todos los días la tarea programada de Windows
// "Chicken Lindo - respaldo diario" (la crea programar_respaldo.ps1) con php-win.exe, que no abre ninguna ventana.
// También se puede correr a mano desde la carpeta del sistema:
//   ..\..\php\php.exe herramientas\respaldar.php
// Termina con el código 0 si el respaldo salió bien y con 1 si no (Windows lo muestra como "Último resultado")
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__));
require 'Config/Config.php';
require 'Helpers/Helpers.php';
require 'Libraries/Core/Autoload.php';

$resultado = Respaldo::hacer();
echo $resultado['msg'], PHP_EOL;
exit($resultado['ok'] ? 0 : 1);
