<?php

class Usuarios extends Controllers
{
	public $views;
	public $model;

	public function __construct()
	{
		parent::__construct();
	}

	public function usuarios()
	{
		$this->esAdmin();
		$data['title'] = "Usuarios";
		$data['page_functions_js'] = "functions_usuarios.js";
		$this->views->getView($this, "usuarios", $data);
	}

	public function getSelectCargos()
	{
		$this->esAdmin();
		$htmlOptions = "<option value='' disabled selected>Seleccione un cargo</option>";
		$arrData = $this->model->selectCargos();
		foreach ($arrData as $row) {
			$htmlOptions .= '<option value="' . intval($row['id_tipo']) . '">' . htmlspecialchars($row['nombre_tipo']) . '</option>';
		}
		echo $htmlOptions;
		die();
	}

	public function getUsuario($id)
	{
		$this->esAdmin();
		$idUsuario = intval($id);
		if ($idUsuario > 0) {
			$arrData = $this->model->getSelectUsuario($idUsuario);
			if (empty($arrData)) {
				$arrResponse = array('status' => false, 'msg' => 'Datos no encontrados.');
			} else {
				$arrResponse = array('status' => true, 'data' => $arrData);
			}
			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}
		die();
	}

	public function getUsuarios()
	{
		$this->esAdmin();
		$yo = (int) $_SESSION['idUsuario']['id'];

		// Solo datos: los botones y los colores de cada fila los dibuja la pantalla
		$usuarios = [];
		foreach ($this->model->selectUsuarios() as $fila) {
			$usuarios[] = [
				'id' => (int) $fila['id'],
				'nombre' => $fila['nombre'],
				'apellido' => $fila['apellido'],
				'email' => $fila['email'],
				'cedula' => $fila['cedula'],
				'celular' => (int) $fila['celular'],
				'cargo' => $fila['cargo'],
				// Solo el estado 1 puede entrar al sistema: cualquier otro valor es una baja
				'activo' => (int) $fila['estado'] === 1,
				// Nadie se da de baja a sí mismo: la pantalla no muestra ese botón en la fila propia
				'soy_yo' => (int) $fila['id'] === $yo,
			];
		}

		echo json_encode($usuarios, JSON_UNESCAPED_UNICODE);
		die();
	}

	// Registra un usuario nuevo o actualiza uno existente (si llega idUsuario)
	public function registrarUsuario()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		$idUsuario = intval($_POST['idUsuario'] ?? 0);
		$strNombres = trim($_POST['nombres'] ?? '');
		$strApellidos = trim($_POST['apellidos'] ?? '');
		$strEmail = trim($_POST['email'] ?? '');
		$strPassword = $_POST['password'] ?? '';
		$strCedula = trim($_POST['ci'] ?? '');
		$intCelular = intval($_POST['celular'] ?? 0);
		$intTipo = intval($_POST['cargo'] ?? 0);
		// Solo hay dos estados: 1 = activo (puede entrar); cualquier otro valor se guarda como baja (0)
		$intEstado = intval($_POST['estado'] ?? 1) === 1 ? 1 : 0;

		$error = '';
		if ($strNombres === '' || $strApellidos === '' || $strCedula === '' || $strEmail === '' || $intTipo <= 0) {
			$error = 'Completa todos los campos obligatorios.';
		} elseif (!filter_var($strEmail, FILTER_VALIDATE_EMAIL)) {
			$error = 'El correo electrónico no es válido.';
		} elseif ($idUsuario === 0 && strlen($strPassword) < 6) {
			$error = 'La contraseña debe tener al menos 6 caracteres.';
		} elseif ($idUsuario > 0 && $strPassword !== '' && strlen($strPassword) < 6) {
			$error = 'La nueva contraseña debe tener al menos 6 caracteres.';
		} elseif ($idUsuario > 0 && $idUsuario == $_SESSION['idUsuario']['id'] && ($intTipo != 1 || $intEstado != 1)) {
			$error = 'No puedes quitarte el rol de administrador ni desactivar tu propio usuario.';
		}

		if ($error !== '') {
			echo json_encode(['status' => false, 'msg' => $error], JSON_UNESCAPED_UNICODE);
			die();
		}

		$strNombres = convertirPalabrasAMayuscula($strNombres);
		$strApellidos = convertirPalabrasAMayuscula($strApellidos);
		$hash = $strPassword !== '' ? password_hash($strPassword, PASSWORD_BCRYPT) : null;

		if ($idUsuario === 0) {
			$request = $this->model->registerUsuario($strNombres, $strApellidos, $strEmail, $hash, $strCedula, $intCelular, $intTipo, $intEstado);
			$msgOk = 'Usuario registrado correctamente.';
		} else {
			$request = $this->model->editUsuario($idUsuario, $strNombres, $strApellidos, $strEmail, $hash, $strCedula, $intCelular, $intTipo, $intEstado);
			$msgOk = 'Usuario actualizado correctamente.';
		}

		if ($request) {
			$arrResponse = array('status' => true, 'msg' => $msgOk);
		} else {
			$arrResponse = array('status' => false, 'msg' => 'Ya existe otro usuario con esa cédula o ese correo. Si está dado de baja, búscalo en "De baja" y reactívalo con Editar.');
		}
		echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function deleteUsuario()
	{
		$this->esAdmin();
		if ($_POST) {
			$intIdUsuario = intval($_POST['idUsuario']);
			if ($intIdUsuario == $_SESSION['idUsuario']['id']) {
				$arrResponse = array('status' => false, 'msg' => 'No puedes dar de baja tu propio usuario.');
			} elseif ($this->model->deletUsuario($intIdUsuario)) {
				$arrResponse = array('status' => true, 'msg' => 'Usuario dado de baja. Ya no podrá entrar al sistema.');
			} else {
				$arrResponse = array('status' => false, 'msg' => 'No se pudo dar de baja al usuario.');
			}
			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}
		die();
	}
}
