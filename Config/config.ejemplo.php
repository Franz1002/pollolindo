<?php
// Ejemplo de configuración de una instalación.
// Copia este archivo como "config.local.php" (en esta misma carpeta) y completa los datos.
// config.local.php no se sube a git: cada PC tiene el suyo.
return [
	// Dirección con la que se abre el sistema en el navegador
	'base_url' => 'http://localhost/pollo',

	// Base de datos
	'db_host' => 'localhost',
	'db_puerto' => 3306,
	'db_nombre' => 'chickenlindo',
	'db_usuario' => 'usuario_de_la_base',
	'db_clave' => 'clave_de_la_base',

	// Servicio de IA de caja (ia_caja/app.py). Normalmente no hace falta cambiarlo
	'url_servicio_ia' => 'http://127.0.0.1:5001',
	// Pronóstico del pollo: el Python del entorno de la IA y la carpeta donde están los modelos (con la
	// subcarpeta chronos-2). Si no se ponen, se usan ia_caja/venv/Scripts/python.exe y ia_caja/modelos
	// 'python_ia' => 'C:/xampp/htdocs/pollo/ia_caja/venv/Scripts/python.exe',
	// 'carpeta_modelos_ia' => 'C:/xampp/htdocs/pollo/ia_caja/modelos',
	// Historia de ventas de la versión 1 para el pronóstico (opcional; la guía dice cómo se arma). Si no se pone, se
	// busca en ia_caja/historia_version1.csv
	// 'historia_pronostico' => 'C:/xampp/htdocs/pollo/ia_caja/historia_version1.csv',

	// Respaldo de la base: carpeta donde se guardan, fuera de la carpeta del sistema (mejor en otra unidad).
	// Tiene que existir. Se usan barras normales, también en Windows
	'carpeta_respaldos' => 'D:/respaldos-chickenlindo',
	// El programa que saca el respaldo: el mysqldump que viene con el servidor MySQL
	'mysqldump' => 'C:/Program Files/MySQL/MySQL Server 8.4/bin/mysqldump.exe',

	// 'produccion' en la PC del local: los errores técnicos no salen en pantalla (van al registro de PHP).
	// 'desarrollo' solo en la PC donde se programa
	'modo' => 'produccion',
	// true: el sistema solo se abre desde esta misma PC (nadie conectado al WiFi del local puede entrar).
	// false: también desde otros equipos de la red
	'solo_esta_pc' => true,

	// La impresora de los tickets se elige en el sistema, en Configuración. Solo las instalaciones
	// anteriores la tenían aquí ('impresora' => 'Nombre compartido de la impresora'), y se usa mientras
	// no se elija otra en Configuración
];
