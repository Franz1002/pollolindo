<?php
// Crea el primer administrador de una instalación nueva.
//
// Se ejecuta UNA vez, desde la consola, después de cargar 01_estructura.sql
// y 02_datos_iniciales.sql. En Windows con XAMPP, desde la carpeta del sistema:
//     E:\xampp\php\php.exe "base de datos\instalacion\crear_admin.php"
//
// La clave no está escrita en ningún archivo: se pide en el momento y se guarda
// cifrada. Las reglas de cada dato son las mismas que en la pantalla Usuarios
// (ReglasDeUsuario). Este administrador ya elige su clave aquí: no es temporal.
//
// Si ya hay un administrador, no crea otro (los demás se crean desde el sistema):
// sirve para ponerle una contraseña temporal a un administrador que olvidó la suya
// (si es el único, nadie se la puede cambiar desde el sistema).

// Solo desde la consola: nunca debe poder abrirse desde el navegador
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require __DIR__ . '/../../Config/Config.php';
require __DIR__ . '/../../Libraries/Core/Conexion.php';
require __DIR__ . '/../../Libraries/Core/ReglaNoCumplida.php';
require __DIR__ . '/../../Libraries/Core/ReglasDeUsuario.php';

// Lo que se dice si la consola se corta sin terminar (no llega ninguna respuesta)
$queNoSeHizo = 'No se creó nada.';

// Una línea escrita en la consola. La clave se toma tal cual (solo sin el Enter); lo demás, sin espacios a
// los lados. Si la consola no manda UTF-8 (las tildes y la eñe), se lee como la consola de Windows en español
function preguntar(string $texto, bool $talCual = false): string
{
	echo $texto;
	$linea = rtrim((string) fgets(STDIN), "\r\n");
	if (!mb_check_encoding($linea, 'UTF-8')) {
		$linea = mb_convert_encoding($linea, 'UTF-8', 'CP850');
	}
	return $talCual ? $linea : trim($linea);
}

// Repite la pregunta hasta que la respuesta cumpla su regla; devuelve el dato ya limpio
function pedir(string $texto, callable $regla, bool $talCual = false)
{
	global $queNoSeHizo;
	while (true) {
		$respuesta = preguntar($texto, $talCual);
		try {
			return $regla($respuesta);
		} catch (ReglaNoCumplida $error) {
			if (feof(STDIN)) {
				echo "\nNo llegó ninguna respuesta. $queNoSeHizo\n";
				exit(1);
			}
			echo '  ' . $error->getMessage() . "\n";
		}
	}
}

// La clave, dos veces y con sus reglas (no puede llevar la cédula). Se ve en pantalla mientras se escribe
function pedirClave(string $texto, string $cedula): string
{
	global $queNoSeHizo;
	echo "La clave se verá en pantalla mientras la escribes.\n";
	while (true) {
		$clave = pedir($texto . ' (al menos ' . ReglasDeUsuario::CLAVE_MINIMA . ' caracteres): ', fn($t) => ReglasDeUsuario::clave($t, $cedula), true);
		if (preguntar('Repite la clave: ', true) === $clave) {
			return $clave;
		}
		if (feof(STDIN)) {
			echo "\nLas dos claves no coinciden. $queNoSeHizo\n";
			exit(1);
		}
		echo "  Las dos claves no coinciden. Escríbela otra vez.\n";
	}
}

$pdo = Conexion::obtener();

// Si ya hay un administrador activo no se crea otro: los demás se crean desde el sistema. Lo que sí se puede
// hacer es ponerle una contraseña temporal a un administrador que olvidó la suya. Quien usa esta consola ya puede
// cambiar la base (en la PC está su configuración), así que esto no le da un poder nuevo: le da un camino seguro
$administradores = (int) $pdo->query("SELECT COUNT(*) FROM usuario WHERE tipo = 1 AND estado = 1")->fetchColumn();
if ($administradores > 0) {
	$queNoSeHizo = 'No se cambió nada.';
	echo 'La base "' . DB_NAME . '" ya tiene ' . ($administradores === 1 ? 'un administrador activo' : $administradores . ' administradores activos')
		. ': los demás usuarios se crean desde el sistema, en Usuarios.' . "\n";
	echo "Si un administrador olvidó su contraseña, aquí le puedes poner una temporal (al entrar, el sistema le pide elegir la suya).\n";
	$buscarAdmin = $pdo->prepare("SELECT id, nombre, apellido FROM usuario WHERE cedula = ? AND tipo = 1 AND estado = 1");
	$admin = pedir('Cédula del administrador (déjala vacía para salir sin cambiar nada): ', function ($t) use ($buscarAdmin) {
		if ($t === '') {
			return null;
		}
		$cedula = ReglasDeUsuario::cedula($t);
		$buscarAdmin->execute([$cedula]);
		$fila = $buscarAdmin->fetch(PDO::FETCH_ASSOC);
		if (!$fila) {
			throw new ReglaNoCumplida('No hay ningún administrador activo con esa cédula.', 'cedula');
		}
		return $fila + ['cedula' => $cedula];
	});
	if ($admin === null) {
		$sinRespuesta = feof(STDIN);
		echo $sinRespuesta ? "\nNo llegó ninguna respuesta. No se cambió nada.\n" : "No se cambió nada.\n";
		exit($sinRespuesta ? 1 : 0);
	}

	$quien = $admin['nombre'] . ' ' . $admin['apellido'];
	$clave = pedirClave('Contraseña temporal para ' . $quien, $admin['cedula']);
	// Solo si sigue siendo un administrador activo (otro pudo cambiarlo mientras se escribía la clave)
	$cambio = $pdo->prepare("UPDATE usuario SET password = ?, cambiar_clave = 1 WHERE id = ? AND tipo = 1 AND estado = 1");
	$cambio->execute([password_hash($clave, PASSWORD_BCRYPT), $admin['id']]);
	if ($cambio->rowCount() !== 1) {
		echo "\nNo se cambió nada: mientras tanto dejó de ser un administrador activo.\n";
		exit(1);
	}
	echo "\nListo. " . $quien . ' entra con la cédula ' . $admin['cedula'] . " y esa contraseña temporal; el sistema le pedirá elegir la suya.\n";
	echo "Si tenía el sistema abierto, esa sesión se cerró.\n";
	exit(0);
}

echo "Primer administrador de la base \"" . DB_NAME . "\"\n";
echo "------------------------------------------------\n";

$nombre = pedir('Nombre: ', fn($t) => ReglasDeUsuario::nombre($t, 'nombre', 'nombre'));
$apellido = pedir('Apellido: ', fn($t) => ReglasDeUsuario::nombre($t, 'apellido', 'apellido'));
$buscarCedula = $pdo->prepare("SELECT nombre, apellido FROM usuario WHERE cedula = ?");
$cedula = pedir('Cédula (con ella se inicia sesión): ', function ($t) use ($buscarCedula) {
	$cedula = ReglasDeUsuario::cedula($t);
	$buscarCedula->execute([$cedula]);
	$otro = $buscarCedula->fetch();
	if ($otro) {
		throw new ReglaNoCumplida('Esa cédula ya es de ' . $otro['nombre'] . ' ' . $otro['apellido'] . '.', 'cedula');
	}
	return $cedula;
});
$celular = pedir('Celular (puede quedar vacío): ', fn($t) => ReglasDeUsuario::celular($t));
$clave = pedirClave('Clave', $cedula);

try {
	$alta = $pdo->prepare(
		"INSERT INTO usuario (nombre, apellido, password, cambiar_clave, cedula, celular, tipo, estado)
		 VALUES (?, ?, ?, 0, ?, ?, 1, 1)"
	);
	$alta->execute([$nombre, $apellido, password_hash($clave, PASSWORD_BCRYPT), $cedula, $celular]);
} catch (PDOException $e) {
	// Otra persona guardó esa cédula mientras se escribía la clave: la base no admite dos iguales
	if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
		echo "\nEsa cédula ya está registrada. No se creó nada; vuelve a ejecutar este archivo.\n";
		exit(1);
	}
	throw $e;
}

echo "\nListo. Ya puedes iniciar sesión con la cédula " . $cedula . " y la clave que escribiste.\n";
