<?php
// Crea el primer administrador de una instalación nueva.
//
// Se ejecuta UNA vez, desde la consola, después de cargar 01_estructura.sql
// y 02_datos_iniciales.sql. En Windows con XAMPP, desde la carpeta del sistema:
//     E:\xampp\php\php.exe "base de datos\instalacion\crear_admin.php"
//
// La clave no está escrita en ningún archivo: se pide en el momento y se guarda
// cifrada, igual que la de cualquier usuario creado desde el sistema.

// Solo desde la consola: nunca debe poder abrirse desde el navegador
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require __DIR__ . '/../../Config/Config.php';
require __DIR__ . '/../../Libraries/Core/Conexion.php';

function preguntar(string $texto): string
{
	echo $texto;
	return trim((string) fgets(STDIN));
}

// Repite la pregunta hasta que la respuesta sea válida
function pedir(string $texto, callable $esValido, string $aviso): string
{
	while (true) {
		$respuesta = preguntar($texto);
		if ($esValido($respuesta)) {
			return $respuesta;
		}
		if (feof(STDIN)) {
			echo "\nNo llegó ninguna respuesta. No se creó nada.\n";
			exit(1);
		}
		echo '  ' . $aviso . "\n";
	}
}

$pdo = Conexion::obtener();

// Si ya hay un administrador activo no se crea otro: los demás se crean desde el sistema
$administradores = (int) $pdo->query("SELECT COUNT(*) FROM usuario WHERE tipo = 1 AND estado = 1")->fetchColumn();
if ($administradores > 0) {
	echo 'La base "' . DB_NAME . '" ya tiene un administrador activo. Los demás usuarios se crean desde el sistema, en Usuarios.' . "\n";
	exit(1);
}

echo "Primer administrador de la base \"" . DB_NAME . "\"\n";
echo "------------------------------------------------\n";

$nombre = pedir('Nombre: ', fn($t) => $t !== '' && mb_strlen($t) <= 30, 'Escribe el nombre (hasta 30 letras).');
$apellido = pedir('Apellido: ', fn($t) => $t !== '' && mb_strlen($t) <= 30, 'Escribe el apellido (hasta 30 letras).');
$cedula = pedir('Cédula (con ella se inicia sesión): ', fn($t) => ctype_digit($t) && strlen($t) >= 5 && strlen($t) <= 30, 'La cédula lleva solo números (al menos 5).');
$celular = pedir('Celular: ', fn($t) => ctype_digit($t) && strlen($t) <= 9, 'El celular lleva solo números.');
$email = pedir('Correo (puede quedar vacío): ', fn($t) => $t === '' || (filter_var($t, FILTER_VALIDATE_EMAIL) && strlen($t) <= 30), 'Escribe un correo válido de hasta 30 caracteres, o déjalo vacío.');

echo "La clave se verá en pantalla mientras la escribes.\n";
$clave = pedir('Clave (al menos 8 caracteres): ', fn($t) => mb_strlen($t) >= 8, 'La clave necesita al menos 8 caracteres.');
$repetida = preguntar('Repite la clave: ');
if ($repetida !== $clave) {
	echo "Las dos claves no coinciden. No se creó nada; vuelve a ejecutar este archivo.\n";
	exit(1);
}

$alta = $pdo->prepare(
	"INSERT INTO usuario (nombre, apellido, email, password, cedula, celular, tipo, estado)
	 VALUES (?, ?, ?, ?, ?, ?, 1, 1)"
);
$alta->execute([$nombre, $apellido, $email, password_hash($clave, PASSWORD_BCRYPT), $cedula, (int) $celular]);

echo "\nListo. Ya puedes iniciar sesión con la cédula " . $cedula . " y la clave que escribiste.\n";
