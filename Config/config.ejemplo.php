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
	'db_nombre' => 'pollo',
	'db_usuario' => 'usuario_de_la_base',
	'db_clave' => 'clave_de_la_base',

	// Impresora de tickets: el nombre exacto que muestra Windows en "Impresoras y escáneres"
	'impresora' => 'Nombre de la impresora',

	// Servicio de IA de caja (ia_caja/app.py). Normalmente no hace falta cambiarlo
	'url_servicio_ia' => 'http://127.0.0.1:5001',
];
