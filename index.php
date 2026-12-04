<?php
require_once("Config/Config.php");
require_once("Helpers/Helpers.php");
// En la PC del local los errores van al registro de PHP y no a la pantalla: ahí mostrarían rutas y consultas
if (MODO_PRODUCCION) {
	ini_set('display_errors', '0');
	ini_set('log_errors', '1');
	// Y sin los datos que recibía cada función (cédulas, nombres, montos): el registro dice dónde falló, no con qué
	ini_set('zend.exception_ignore_args', '1');
}
// El sistema se abre solo desde la misma PC: aunque Apache aceptara conexiones de la red, otra computadora no entra
if (SOLO_ESTA_PC && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
	http_response_code(403);
	header('Content-Type: text/plain; charset=utf-8');
	exit('El sistema solo se abre desde la PC del local.');
}
// Una sola sesión para todo el sistema
// Una sola sesión para todo el sistema, con la cookie protegida
if (session_status() === PHP_SESSION_NONE) {
	ini_set('session.use_strict_mode', '1');
	ini_set('session.use_only_cookies', '1');
	// PHP borra las sesiones viejas a los 24 min; las mantenemos un poco más que el límite de inactividad
	ini_set('session.gc_maxlifetime', (string)(MINUTOS_INACTIVIDAD * 60 + 600));
	session_name('CHICKENLINDO');
	session_set_cookie_params([
		'lifetime' => 0,
		'path' => '/',
		'httponly' => true,
		'samesite' => 'Lax',
		'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
	]);
	session_start();
}
$url = !empty($_GET['url']) ? $_GET['url'] : 'Login/login';
$arrUrl = explode("/", $url);
$controller = $arrUrl[0];
$method = $arrUrl[0];
$params = "";

if (!empty($arrUrl[1])) {
	if ($arrUrl[1] != "") {
		$method = $arrUrl[1];
	}
}

if (!empty($arrUrl[2])) {
	if ($arrUrl[2] != "") {
		for ($i = 2; $i < count($arrUrl); $i++) {
			$params .=  $arrUrl[$i] . ',';
			# code...
		}
		$params = trim($params, ',');
	}
}
require_once("Libraries/Core/Autoload.php");
require_once("Libraries/Core/Load.php");
