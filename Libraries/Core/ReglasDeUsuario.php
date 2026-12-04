<?php
// Las reglas de los datos de un usuario, en un solo lugar: las usan Usuarios (el administrador crea y edita),
// Cuenta (cada persona cambia su contraseña), el login (busca la cédula como se guarda) y crear_admin.php.
// Cada regla devuelve el dato ya limpio o lanza ReglaNoCumplida con el mensaje y el campo del formulario.
class ReglasDeUsuario
{
	public const CLAVE_MINIMA = 8;
	// bcrypt no mira más allá de 72 bytes: una contraseña más larga se cortaría sin avisar
	public const CLAVE_MAXIMA_BYTES = 72;

	// Contraseñas de las más usadas, y las que cualquiera probaría en este sistema: se adivinan fácil.
	// Los números seguidos (12345678, 87654321) y un solo carácter repetido se revisan aparte
	private const MUY_USADAS = [
		'password', 'password1', 'password123', 'passw0rd', 'contraseña', 'contrasena', 'contraseña1', 'contrasena1',
		'qwertyui', 'qwertyuiop', 'qwerty123', 'asdfghjk', 'asdf1234', 'zxcvbnm1', '1q2w3e4r', 'q1w2e3r4', 'zaq12wsx',
		'abc12345', 'abcd1234', 'abcdefgh', 'iloveyou', 'teamo123', 'princesa', 'superman', 'sunshine', 'welcome1',
		'12341234', '11223344', '12121212', '123123123', 'bolivia1', 'bolivia123', 'admin123', 'administrador',
		'cajero123', 'cajera123', 'pollo123', 'pollos123', 'pollolindo', 'chickenlindo', 'chicken123', 'brasa123',
	];
	// Palabras que van en minúscula dentro de un nombre (María de los Ángeles), si se escribieron así
	private const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'y', 'e'];

	// La cédula como se guarda: sin espacios y con el complemento en mayúsculas (1234567-1A)
	public static function normalizarCedula($texto): string
	{
		return is_string($texto) ? strtoupper(preg_replace('/\s+/u', '', $texto)) : '';
	}

	// De 5 a 12 cifras y, si tiene, el complemento después de un guion (1234567-1A); la de extranjero empieza con E-
	public static function cedula($texto, string $campo = 'cedula'): string
	{
		$cedula = self::normalizarCedula($texto);
		if ($cedula === '') {
			throw new ReglaNoCumplida('Escribe el número de cédula.', $campo);
		}
		if (!preg_match('/^(E-)?\d{5,12}(-[0-9A-Z]{1,2})?$/', $cedula)) {
			throw new ReglaNoCumplida('La cédula lleva de 5 a 12 cifras y, si tiene complemento, un guion antes: 1234567 o 1234567-1A.', $campo);
		}
		return $cedula;
	}

	// Nombre o apellido: letras (también con tilde o eñe), espacios, guion, apóstrofo y punto; hasta 30.
	// Cada palabra empieza con mayúscula; lo demás queda como se escribió
	public static function nombre($texto, string $campo, string $que): string
	{
		$nombre = is_string($texto) ? trim(preg_replace('/\s+/u', ' ', $texto)) : '';
		if ($nombre === '') {
			throw new ReglaNoCumplida("Escribe el $que.", $campo);
		}
		if (mb_strlen($nombre) > 30) {
			throw new ReglaNoCumplida("El $que puede tener hasta 30 letras.", $campo);
		}
		if (!preg_match("/^\\p{L}[\\p{L}\\p{M} .'-]*$/u", $nombre)) {
			throw new ReglaNoCumplida("El $que lleva solo letras (también con tilde o eñe), espacios y guiones.", $campo);
		}
		$palabras = explode(' ', $nombre);
		foreach ($palabras as $i => $palabra) {
			if ($i > 0 && in_array($palabra, self::PARTICULAS, true)) {
				continue;
			}
			// La primera letra de la palabra y la que sigue a un guion (Ana-María)
			$palabras[$i] = preg_replace_callback('/(^|-)(\p{Ll})/u', fn($letra) => $letra[1] . mb_strtoupper($letra[2]), $palabra);
		}
		return implode(' ', $palabras);
	}

	// Celular, opcional: 7 u 8 cifras (se aceptan espacios y guiones al escribirlo). null si no tiene
	public static function celular($texto, string $campo = 'celular'): ?int
	{
		$numero = is_string($texto) ? preg_replace('/[\s-]+/', '', $texto) : '';
		if ($numero === '') {
			return null;
		}
		if (!preg_match('/^[2-7]\d{6,7}$/', $numero)) {
			throw new ReglaNoCumplida('El celular lleva 7 u 8 cifras, por ejemplo 71234567. Si no tiene, déjalo vacío.', $campo);
		}
		return (int) $numero;
	}

	// Una contraseña nueva: la temporal que pone el administrador o la que elige cada persona.
	// Con $hashActual (al cambiar la propia), además tiene que ser distinta de la que se tenía.
	// #[\SensitiveParameter] (aquí y en todo lo que recibe una contraseña): si algo falla, el registro de errores
	// muestra "SensitiveParameterValue" en vez de la contraseña
	public static function clave(#[\SensitiveParameter] $clave, string $cedula, string $campo = 'clave', #[\SensitiveParameter] ?string $hashActual = null): string
	{
		if (!is_string($clave) || $clave === '') {
			throw new ReglaNoCumplida('Escribe la contraseña.', $campo);
		}
		if (mb_strlen($clave) < self::CLAVE_MINIMA) {
			throw new ReglaNoCumplida('La contraseña necesita al menos ' . self::CLAVE_MINIMA . ' caracteres.', $campo);
		}
		if (strlen($clave) > self::CLAVE_MAXIMA_BYTES) {
			throw new ReglaNoCumplida('La contraseña es demasiado larga: hasta ' . self::CLAVE_MAXIMA_BYTES . ' caracteres (una letra con tilde cuenta por dos).', $campo);
		}
		if (preg_match('/^(.)\1*$/su', $clave)) {
			throw new ReglaNoCumplida('Una contraseña con un solo carácter repetido se adivina fácil. Elige otra.', $campo);
		}
		$enMinusculas = mb_strtolower($clave);
		if (in_array($enMinusculas, self::MUY_USADAS, true) || self::sonNumerosSeguidos($enMinusculas)) {
			throw new ReglaNoCumplida('Esa contraseña es de las más usadas y se adivina fácil. Elige otra.', $campo);
		}
		if (preg_match('/\d{5,12}/', $cedula, $numero) && str_contains($clave, $numero[0])) {
			throw new ReglaNoCumplida('La contraseña no puede llevar el número de cédula: es lo primero que alguien probaría.', $campo);
		}
		if ($hashActual !== null && password_verify($clave, $hashActual)) {
			throw new ReglaNoCumplida('La contraseña nueva tiene que ser distinta de la que tenías.', $campo);
		}
		return $clave;
	}

	// 12345678, 23456789, 87654321...: cifras seguidas, para arriba o para abajo
	private static function sonNumerosSeguidos(#[\SensitiveParameter] string $clave): bool
	{
		return ctype_digit($clave)
			&& (str_contains('01234567890123456789', $clave) || str_contains('98765432109876543210', $clave));
	}
}
