<?php

	// ---------------------------------------------------------------
	// Datos propios de cada instalación: base de datos, dirección e impresora.
	// No van en el código: se leen de Config/config.local.php, que git no sube.
	// Así el mismo sistema sirve en la PC de desarrollo y en la del local,
	// y la clave de la base nunca queda en el repositorio.
	// Para instalar: copiar config.ejemplo.php como config.local.php y completarlo.
	// ---------------------------------------------------------------
	$rutaConfigLocal = __DIR__ . '/config.local.php';
	// Solo desde la consola (pruebas, instalación) se puede indicar otro archivo con la
	// variable de entorno CHICKENLINDO_CONFIG. Desde el navegador siempre se usa config.local.php.
	if (PHP_SAPI === 'cli' && getenv('CHICKENLINDO_CONFIG')) {
		$rutaConfigLocal = getenv('CHICKENLINDO_CONFIG');
	}
	if (!is_file($rutaConfigLocal)) {
		http_response_code(500);
		header('Content-Type: text/plain; charset=utf-8');
		exit('Falta el archivo Config/config.local.php. Copia Config/config.ejemplo.php con ese nombre y completa los datos de esta instalación.');
	}
	$configLocal = require $rutaConfigLocal;

	// Datos obligatorios: sin ellos el sistema no puede arrancar
	foreach (['base_url', 'db_host', 'db_nombre', 'db_usuario'] as $datoObligatorio) {
		if (!is_array($configLocal) || !isset($configLocal[$datoObligatorio]) || $configLocal[$datoObligatorio] === '') {
			http_response_code(500);
			header('Content-Type: text/plain; charset=utf-8');
			exit('En Config/config.local.php falta el dato "' . $datoObligatorio . '". Revisa Config/config.ejemplo.php.');
		}
	}

	// Dirección con la que se abre el sistema, sin barra al final
	define('BASE_URL', rtrim($configLocal['base_url'], '/'));

	//Zona horaria
	date_default_timezone_set('America/La_Paz');

	//Datos de conexión a Base de Datos
	define('DB_HOST', $configLocal['db_host']);
	define('DB_PORT', (int) ($configLocal['db_puerto'] ?? 3306));
	define('DB_NAME', $configLocal['db_nombre']);
	define('DB_USER', $configLocal['db_usuario']);
	define('DB_PASSWORD', (string) ($configLocal['db_clave'] ?? ''));
	const DB_CHARSET = "charset=utf8mb4"; // el mismo juego de caracteres que las tablas

	// Impresora de tickets y servicio de IA de caja. La impresora se elige en Configuración; la de este
	// archivo (ahí la tenían las instalaciones anteriores) solo se usa mientras no se elija ninguna
	define('NOMBRE_IMPRESORA', (string) ($configLocal['impresora'] ?? ''));
	define('URL_SERVICIO_IA', rtrim($configLocal['url_servicio_ia'] ?? 'http://127.0.0.1:5001', '/'));

	// El pronóstico del pollo (ia_caja/pronosticar.py): el Python del entorno de la IA y la carpeta de los modelos
	// (cada modelo en su subcarpeta, por ejemplo chronos-2). Si no se dice nada, los dos están dentro de ia_caja
	define('PYTHON_IA', trim((string) ($configLocal['python_ia'] ?? str_replace('\\', '/', dirname(__DIR__)) . '/ia_caja/venv/Scripts/python.exe')));
	define('CARPETA_MODELOS_IA', rtrim(trim((string) ($configLocal['carpeta_modelos_ia'] ?? str_replace('\\', '/', dirname(__DIR__)) . '/ia_caja/modelos')), '/\\'));
	// La historia de ventas de la versión 1 para el pronóstico (la arma ia_caja/evaluacion/serie_desde_volcado.py con la
	// exportación de la base anterior). Opcional: sin ella, el pronóstico empieza cuando hay 14 días de ventas
	define('HISTORIA_PRONOSTICO', trim((string) ($configLocal['historia_pronostico'] ?? str_replace('\\', '/', dirname(__DIR__)) . '/ia_caja/historia_version1.csv')));

	// Respaldo de la base: la carpeta donde se guardan (fuera del sistema; mejor en otra unidad, por ejemplo D:)
	// y el programa que los saca, el mysqldump del propio servidor MySQL
	define('CARPETA_RESPALDOS', trim((string) ($configLocal['carpeta_respaldos'] ?? '')));
	define('PROGRAMA_MYSQLDUMP', trim((string) ($configLocal['mysqldump'] ?? 'C:/Program Files/MySQL/MySQL Server 8.4/bin/mysqldump.exe')));

	// En la PC del local los errores técnicos no se muestran en pantalla (van al registro de PHP) y el sistema
	// solo se abre desde esa misma PC. Si no se dice nada, rige lo más seguro; en la PC de desarrollo se pone
	// 'modo' => 'desarrollo', y 'solo_esta_pc' => false si alguna vez se quiere abrir desde otro equipo de la red
	define('MODO_PRODUCCION', ($configLocal['modo'] ?? 'produccion') !== 'desarrollo');
	define('SOLO_ESTA_PC', (bool) ($configLocal['solo_esta_pc'] ?? true));

	// Los datos ya quedaron en constantes: no se dejan sueltos como variables
	unset($rutaConfigLocal, $configLocal, $datoObligatorio);

	//Deliminadores decimal y millar Ej. 24,1989.00
	const SPD = ".";
	const SPM = ",";

	//Simbolo de moneda
	const SMONEY = "Bs";

	//Seguridad de la sesión
	const MINUTOS_INACTIVIDAD = 60; // la sesión se cierra sola tras este tiempo sin uso
	const MAX_INTENTOS_LOGIN = 5;   // intentos fallidos permitidos...
	const MINUTOS_BLOQUEO = 2;     // ...dentro de estos minutos
