<?php
// Cada persona cambia su propia contraseña (los dos roles). Con una contraseña temporal, la que puso el
// administrador, es lo primero que se hace al entrar: hasta elegir la propia, Load.php no deja usar otra pantalla
class Cuenta extends Controllers
{
	public function __construct()
	{
		parent::__construct();
	}

	public function cuenta()
	{
		$data['temporal'] = !empty($_SESSION['idUsuario']['cambiar_clave']);
		$data['title'] = $data['temporal'] ? 'Elige tu contraseña' : 'Cambiar contraseña';
		$data['minima'] = ReglasDeUsuario::CLAVE_MINIMA;
		$data['page_functions_js'] = 'functions_cuenta.js';
		$this->views->getView($this, 'cuenta', $data);
	}

	// POST: actual, nueva y repetida. Si algo falta o no sirve, dice qué y en qué campo
	public function actualizarContrasena()
	{
		$actual = $_POST['actual'] ?? null;
		$nueva = $_POST['nueva'] ?? null;
		$repetida = $_POST['repetida'] ?? null;
		if (!is_string($actual) || !is_string($nueva) || !is_string($repetida)) {
			$this->responder(['status' => false, 'msg' => 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.']);
		}

		$id = (int) $_SESSION['idUsuario']['id'];
		$usuario = $this->model->usuario($id);
		if ($usuario === null) {
			$this->responder(['status' => false, 'msg' => 'Tu usuario ya no existe.', 'recargar' => true]);
		}
		$temporal = (bool) $usuario['cambiar_clave'];
		if ($actual === '') {
			$this->error($temporal ? 'Escribe la contraseña temporal que te dio el administrador.' : 'Escribe tu contraseña actual.', 'actual');
		}
		// Quien falló muchas veces seguidas espera, igual que en el login (es el mismo contador)
		$minutos = $this->model->minutosDeBloqueo($usuario['cedula']);
		if ($minutos > 0) {
			$this->error("Demasiados intentos fallidos. Espera {$minutos} min y vuelve a intentar.", 'actual');
		}
		if (!password_verify($actual, $usuario['password'])) {
			$this->model->registrarIntentoFallido($usuario['cedula'], $_SERVER['REMOTE_ADDR'] ?? '');
			$this->error($temporal ? 'La contraseña temporal no es correcta.' : 'Tu contraseña actual no es correcta.', 'actual');
		}
		try {
			$nueva = ReglasDeUsuario::clave($nueva, $usuario['cedula'], 'nueva', $usuario['password']);
		} catch (ReglaNoCumplida $regla) {
			$this->error($regla->getMessage(), $regla->campo);
		}
		if ($repetida !== $nueva) {
			$this->error('Las dos contraseñas nuevas no son iguales. Vuelve a escribirla.', 'repetida');
		}

		$hashNuevo = password_hash($nueva, PASSWORD_BCRYPT);
		if (!$this->model->cambiarClave($id, $usuario['password'], $hashNuevo)) {
			// Al recargar, Load.php ve que la contraseña ya no es la de esta sesión y la cierra con ese motivo
			$this->responder(['status' => false, 'msg' => 'Tu contraseña cambió mientras tanto (en otra pestaña, o el administrador te puso una nueva). Vuelve a entrar.', 'recargar' => true]);
		}
		$this->model->limpiarIntentos($usuario['cedula']);
		// Esta sesión sigue con la contraseña nueva; las otras sesiones de esta persona terminan en su próxima petición
		Sesion::renovar($hashNuevo);
		$this->responder([
			'status' => true,
			'msg' => $temporal ? 'Ya puedes usar el sistema.' : 'Desde ahora entras con tu contraseña nueva. Si el sistema estaba abierto en otro navegador, ahí tendrás que volver a entrar.',
			'destino' => '/inicio',
		]);
	}

	private function error(string $mensaje, string $campo)
	{
		$this->responder(['status' => false, 'msg' => $mensaje, 'campo' => $campo]);
	}

	private function responder(array $respuesta)
	{
		echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
		die();
	}
}
