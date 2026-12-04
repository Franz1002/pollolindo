<?php
// Usuarios: solo el administrador. Dos roles, Administrador y Cajero. Al crear a alguien, o al ponerle una
// contraseña nueva porque la olvidó, esa contraseña es temporal: la persona elige la suya al entrar (Cuenta).
// Las reglas de cada dato están en ReglasDeUsuario; el servidor responde en qué campo está el problema
class Usuarios extends Controllers
{
	public $views;
	public $model;

	public function __construct()
	{
		parent::__construct();
		$this->esAdmin();
	}

	public function usuarios()
	{
		$data['title'] = "Usuarios";
		$data['page_functions_js'] = "functions_usuarios.js";
		$this->views->getView($this, "usuarios", $data);
	}

	// La lista para la tabla: solo datos (la pantalla dibuja los botones). Nunca la contraseña
	public function getUsuarios()
	{
		$yo = $this->yo();
		$usuarios = [];
		foreach ($this->model->selectUsuarios() as $fila) {
			$usuarios[] = [
				'id' => (int) $fila['id'],
				'nombre' => $fila['nombre'],
				'apellido' => $fila['apellido'],
				'cedula' => $fila['cedula'],
				'celular' => $fila['celular'] === null ? null : (int) $fila['celular'],
				'rol' => $fila['rol'],
				'activo' => (int) $fila['estado'] === 1,
				// Todavía no eligió su contraseña (tiene la temporal que le puso el administrador)
				'temporal' => (bool) $fila['cambiar_clave'],
				// Nadie se da de baja a sí mismo: la pantalla no muestra ese botón en la fila propia
				'soy_yo' => (int) $fila['id'] === $yo,
			];
		}
		echo json_encode($usuarios, JSON_UNESCAPED_UNICODE);
		die();
	}

	// Lo que muestra la ventana Editar, con la huella de esos datos (version)
	public function getUsuario($id)
	{
		$fila = $this->model->usuario($this->leerId($id));
		if ($fila === null) {
			$this->responder(['status' => false, 'msg' => 'El usuario no existe.']);
		}
		$this->responder(['status' => true, 'data' => [
			'id' => (int) $fila['id'],
			'nombre' => $fila['nombre'],
			'apellido' => $fila['apellido'],
			'cedula' => $fila['cedula'],
			'celular' => $fila['celular'] === null ? '' : (string) $fila['celular'],
			'tipo' => (int) $fila['tipo'],
			'estado' => (int) $fila['estado'],
			'soy_yo' => (int) $fila['id'] === $this->yo(),
			'version' => UsuariosModel::huella($fila),
		]]);
	}

	// Alta: nombre, apellido, cédula, celular (opcional), rol y la contraseña temporal
	public function registrarUsuario()
	{
		try {
			$datos = $this->datosDelFormulario(true, false);
		} catch (ReglaNoCumplida $regla) {
			$this->responder(['status' => false, 'msg' => $regla->getMessage(), 'campo' => $regla->campo]);
		}
		$resultado = $this->model->registrar($this->yo(), $datos, password_hash($datos['clave'], PASSWORD_BCRYPT));
		if ($resultado['status']) {
			$resultado['msg'] = $datos['nombre'] . ' ' . $datos['apellido'] . ' ya puede entrar con su cédula y la contraseña temporal. Al entrar, elegirá la suya.';
		}
		$this->responder($resultado);
	}

	// Edición: los mismos datos, el estado y, si se escribe, una contraseña temporal nueva. Lleva la huella de
	// lo que mostró la ventana: si el usuario cambió mientras tanto, no se guarda encima (responde "cambio")
	public function actualizarUsuario()
	{
		$id = $this->leerId($_POST['idUsuario'] ?? null);
		$version = $_POST['version'] ?? null;
		if ($id === 0 || !is_string($version) || !preg_match('/\A[0-9a-f]{16}\z/', $version)) {
			$this->responder(['status' => false, 'msg' => 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.']);
		}
		try {
			$datos = $this->datosDelFormulario(false, $id === $this->yo());
		} catch (ReglaNoCumplida $regla) {
			$this->responder(['status' => false, 'msg' => $regla->getMessage(), 'campo' => $regla->campo]);
		}
		$hash = $datos['clave'] !== null ? password_hash($datos['clave'], PASSWORD_BCRYPT) : null;
		$resultado = $this->model->actualizar($this->yo(), $id, $version, $datos, $hash, $datos['clave']);
		if ($resultado['status']) {
			$msg = 'Se guardaron los cambios.';
			if ($resultado['baja']) {
				$msg .= ' Quedó dado de baja: ya no puede entrar y, si tenía el sistema abierto, ahí se le cerró la sesión.';
			} elseif ($resultado['clave_nueva']) {
				$msg .= ' Su contraseña ahora es temporal: si tenía el sistema abierto, ahí se le cerró la sesión, y al entrar elegirá la suya.';
			}
			$resultado = ['status' => true, 'msg' => $msg];
		}
		$this->responder($resultado);
	}

	// Dar de baja: no se borra (sus ventas y cierres lo nombran) y se puede reactivar desde Editar
	public function deleteUsuario()
	{
		$id = $this->leerId($_POST['idUsuario'] ?? null);
		if ($id === 0) {
			$this->responder(['status' => false, 'msg' => 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.']);
		}
		$resultado = $this->model->darDeBaja($this->yo(), $id);
		if ($resultado['status'] && !isset($resultado['msg'])) {
			$resultado['msg'] = 'Ya no puede entrar al sistema y, si lo tenía abierto, ahí se le cerró la sesión. Sus ventas y cierres se conservan; lo puedes reactivar desde Editar.';
		}
		$this->responder($resultado);
	}

	// Los datos del formulario, revisados con ReglasDeUsuario (lanza ReglaNoCumplida con el campo).
	// Quien se edita a sí mismo no cambia su rol, su estado ni su contraseña (la propia se cambia en Cuenta)
	private function datosDelFormulario(bool $esNuevo, bool $esPropio): array
	{
		$datos = [
			'nombre' => ReglasDeUsuario::nombre($_POST['nombre'] ?? null, 'nombre', 'nombre'),
			'apellido' => ReglasDeUsuario::nombre($_POST['apellido'] ?? null, 'apellido', 'apellido'),
			'cedula' => ReglasDeUsuario::cedula($_POST['cedula'] ?? null),
			'celular' => ReglasDeUsuario::celular($_POST['celular'] ?? null),
		];
		if ($esPropio) {
			if (($_POST['tipo'] ?? '1') !== '1' || ($_POST['estado'] ?? '1') !== '1') {
				throw new ReglaNoCumplida('No puedes quitarte el rol de administrador ni darte de baja.', 'tipo');
			}
			if (($_POST['clave'] ?? '') !== '') {
				throw new ReglaNoCumplida('Tu propia contraseña la cambias en "Cambiar contraseña", en el menú de tu nombre (arriba a la derecha).', 'clave');
			}
			return $datos + ['tipo' => 1, 'estado' => 1, 'clave' => null];
		}
		$tipo = $_POST['tipo'] ?? null;
		if (!in_array($tipo, ['1', '2'], true)) {
			throw new ReglaNoCumplida('Elige el rol: Cajero o Administrador.', 'tipo');
		}
		$estado = $esNuevo ? '1' : ($_POST['estado'] ?? null);
		if (!in_array($estado, ['0', '1'], true)) {
			throw new ReglaNoCumplida('Elige el estado: Activo o De baja.', 'estado');
		}
		// Al editar, la contraseña vacía no cambia nada; al crear, la temporal es obligatoria
		$clave = $_POST['clave'] ?? '';
		$clave = !$esNuevo && $clave === '' ? null : ReglasDeUsuario::clave($clave, $datos['cedula'], 'clave');
		return $datos + ['tipo' => (int) $tipo, 'estado' => (int) $estado, 'clave' => $clave];
	}

	private function yo(): int
	{
		return (int) $_SESSION['idUsuario']['id'];
	}

	// Un número de usuario que llega de afuera: solo cifras (una lista u otro texto no es un número)
	private function leerId($valor): int
	{
		return (is_string($valor) && ctype_digit($valor)) || is_int($valor) ? (int) $valor : 0;
	}

	private function responder(array $respuesta)
	{
		echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
		die();
	}
}
