<?php
// La sesión de quien usa el sistema. Se abre al entrar y, en cada petición, Load.php la compara con la base:
// si a esa persona la dieron de baja o le cambiaron la contraseña, la sesión termina en ese momento (no cuando
// cierre el navegador); si le cambiaron el rol o el nombre, la sesión se pone al día.
// En la sesión nunca va la contraseña: va una huella de ella, que solo sirve para saber si cambió.
class Sesion
{
	// Por qué el sistema cerró una sesión, con lo que el login le dice a la persona
	public const MOTIVOS = [
		'inactividad' => 'Tu sesión se cerró por inactividad. Vuelve a entrar.',
		'baja' => 'Tu usuario está dado de baja. Si es un error, habla con el administrador.',
		'clave' => 'Tu contraseña cambió. Entra con la nueva.',
	];

	// Abre la sesión de alguien que acaba de demostrar quién es, con la contraseña cifrada contra la que se comprobó.
	// Devuelve '' si la abrió, o por qué no: 'baja' (no existe o está de baja) o 'clave' (la contraseña cambió
	// justo después de comprobarla: la sesión no se abre con la nueva, que esa persona no escribió)
	public static function abrir(int $idUsuario, #[\SensitiveParameter] string $hashComprobado): string
	{
		$usuario = self::leer($idUsuario);
		if ($usuario === null || (int) $usuario['estado'] !== 1) {
			return 'baja';
		}
		if (!hash_equals($usuario['password'], $hashComprobado)) {
			return 'clave';
		}
		// Identificador nuevo al entrar: uno que alguien haya copiado antes no sirve
		self::identificadorNuevo();
		$_SESSION = [
			'login' => true,
			'csrf_token' => bin2hex(random_bytes(32)),
			'ultima_actividad' => time(),
		];
		self::poner($usuario);
		return '';
	}

	// En cada petición: la sesión sigue solo si la persona sigue activa y con la misma contraseña.
	// Devuelve '' si sigue, o el motivo por el que terminó
	public static function revisar(): string
	{
		$usuario = self::leer((int) ($_SESSION['idUsuario']['id'] ?? 0));
		if ($usuario === null || (int) $usuario['estado'] !== 1) {
			$motivo = 'baja';
		} elseif (isset($_SESSION['huella_clave']) && !hash_equals((string) $_SESSION['huella_clave'], self::huellaDeClave($usuario['password']))) {
			$motivo = 'clave';
		} else {
			// El nombre, el rol y si la contraseña es temporal salen siempre de la base: un cambio rige desde ya.
			// Una sesión abierta antes de esta versión (sin huella) recibe aquí la de ahora
			self::poner($usuario);
			return '';
		}
		self::terminar($motivo);
		return $motivo;
	}

	// Después de que la persona cambió su propia contraseña: esta sesión sigue, con identificador nuevo y la huella
	// de la contraseña que se acaba de guardar; las otras sesiones de esa persona terminan en su próxima petición,
	// porque su huella ya no coincide. La huella sale de lo que se guardó y no de volver a leer: si justo después el
	// administrador le pusiera una temporal, esta sesión también terminaría
	public static function renovar(#[\SensitiveParameter] string $hashGuardado): void
	{
		$usuario = self::leer((int) ($_SESSION['idUsuario']['id'] ?? 0));
		self::identificadorNuevo();
		if ($usuario !== null) {
			self::poner($usuario);
			$_SESSION['huella_clave'] = self::huellaDeClave($hashGuardado);
		}
	}

	// Cierra la sesión y deja anotado por qué: el login se lo dice a la persona
	public static function terminar(string $motivo): void
	{
		$_SESSION = ['motivo_salida' => $motivo];
		self::identificadorNuevo();
	}

	// Lo que dice el login a quien llega porque el sistema cerró su sesión ('' si no hay nada que decir). Solo
	// cuando el sistema lo mandó al login (la dirección trae "expirada"): quien abre el login otro día en la misma
	// PC no ve el motivo de otra persona. Sin motivo anotado (la pantalla vio que nadie la usaba), es la inactividad
	public static function avisoDeSalida(bool $loMandoElSistema): string
	{
		if (!$loMandoElSistema) {
			return '';
		}
		return self::MOTIVOS[$_SESSION['motivo_salida'] ?? 'inactividad'] ?? '';
	}

	// Huella de la contraseña cifrada: cambia si la contraseña cambia, y no sirve para entrar ni para adivinarla
	public static function huellaDeClave(#[\SensitiveParameter] string $hash): string
	{
		return hash('sha256', $hash);
	}

	// El usuario, con su rol y su contraseña cifrada (solo para la huella), o null si no existe
	private static function leer(int $id): ?array
	{
		if ($id <= 0) {
			return null;
		}
		$consulta = Conexion::obtener()->prepare(
			"SELECT u.id, u.nombre, u.apellido, u.password, u.cambiar_clave, u.tipo, u.estado, t.nombre_tipo
			   FROM usuario u
			   INNER JOIN tipo t ON t.id_tipo = u.tipo
			  WHERE u.id = ?"
		);
		$consulta->execute([$id]);
		return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
	}

	// Lo que queda en la sesión: sin la contraseña
	private static function poner(array $usuario): void
	{
		$_SESSION['idUsuario'] = [
			'id' => (int) $usuario['id'],
			'nombre' => $usuario['nombre'],
			'apellido' => $usuario['apellido'],
			'tipo' => (int) $usuario['tipo'],
			'nombre_tipo' => $usuario['nombre_tipo'],
			'cambiar_clave' => (bool) $usuario['cambiar_clave'],
		];
		$_SESSION['huella_clave'] = self::huellaDeClave($usuario['password']);
	}

	// En la consola (las pruebas) no hay sesión de PHP abierta: ahí no hay identificador que cambiar
	private static function identificadorNuevo(): void
	{
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_regenerate_id(true);
		}
	}
}
