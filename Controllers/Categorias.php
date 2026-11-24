<?php

class Categorias extends Controllers
{
	// Límites de los datos de una categoría (el del nombre es el tamaño de su columna en la base)
	const LARGO_NOMBRE = 30;
	const LARGO_DESCRIPCION = 255;

	public function __construct()
	{
		parent::__construct();
	}

	public function categorias()
	{
		$this->esAdmin();
		$data['title'] = "Categorías";
		$data['page_functions_js'] = "functions_categorias.js";
		$this->views->getView($this, "categorias", $data);
	}

	public function getCategorias()
	{
		$this->esAdmin();
		$arrData = $this->model->selectCategorias();

		for ($i = 0; $i < count($arrData); $i++) {
			// Construcción de botones
			$btnView = '<button class="btn btn-outline-info btn-rounded btn-icon" onClick="viewCategory(' . $arrData[$i]['id_categoria'] . ')" title="Ver"><i class="mdi mdi-eye"></i></button>';
			$btnEdit = '<button class="btn btn-outline-success btn-rounded btn-icon" onClick="editCategory(' . $arrData[$i]['id_categoria'] . ')" title="Editar"><i class="mdi mdi-pencil"></i></button>';
			$btnDelete = '<button class="btn btn-outline-danger btn-rounded btn-icon" onClick="deletCategory(' . $arrData[$i]['id_categoria'] . ')" title="Eliminar"><i class="mdi mdi-delete"></i></button>';

			// Agrega las opciones al array
			$arrData[$i]['options'] = '<div class="text-center">' . $btnView . ' ' . $btnEdit . ' ' . $btnDelete . '</div>';
		}

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getCategoria($id_categoria)
	{
		$this->esAdmin();
		$idCategoria = intval($id_categoria);
		$arrData = $idCategoria > 0 ? $this->model->getSelectCategoria($idCategoria) : false;
		if (empty($arrData)) {
			$this->responder(false, 'Datos no encontrados.');
		}
		echo json_encode(['status' => true, 'data' => $arrData], JSON_UNESCAPED_UNICODE);
		die();
	}

	public function registrarCategoria()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		[$nombre, $descripcion] = $this->datosDeLaCategoria();
		// Cada palabra empieza con mayúscula, como se venía guardando
		$nombre = convertirPalabrasAMayuscula($nombre);

		try {
			$idNueva = $this->model->registerCategoria($nombre, $descripcion);
		} catch (\Throwable $e) {
			error_log('No se pudo registrar la categoría: ' . $e->getMessage());
			$this->responder(false, 'No se pudo guardar la categoría. Inténtalo de nuevo.');
		}
		if ($idNueva > 0) {
			$this->responder(true, 'Categoría registrada correctamente.');
		}
		// El modelo devuelve 0 cuando el nombre ya está usado
		$this->responder(false, 'Ya existe una categoría con ese nombre.');
	}

	public function editCategoria()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		$idCategoria = intval($_POST['id_categoria'] ?? 0);
		if ($idCategoria <= 0 || empty($this->model->getSelectCategoria($idCategoria))) {
			$this->responder(false, 'La categoría no existe.');
		}
		[$nombre, $descripcion] = $this->datosDeLaCategoria();
		if ($this->model->existeNombre($nombre, $idCategoria)) {
			$this->responder(false, 'Ya existe otra categoría con ese nombre.');
		}

		try {
			$actualizada = $this->model->updateCategoria($idCategoria, $nombre, $descripcion);
		} catch (\Throwable $e) {
			error_log('No se pudo actualizar la categoría ' . $idCategoria . ': ' . $e->getMessage());
			$actualizada = false;
		}
		if ($actualizada) {
			$this->responder(true, 'Categoría actualizada correctamente.');
		}
		$this->responder(false, 'No se pudo guardar la categoría. Inténtalo de nuevo.');
	}

	public function deleteCategoria()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		$idCategoria = intval($_POST['idCategoria'] ?? 0);
		$categoria = $idCategoria > 0 ? $this->model->getSelectCategoria($idCategoria) : false;
		if (empty($categoria)) {
			$this->responder(false, 'La categoría no existe.');
		}

		// Solo se elimina una categoría vacía: con productos adentro, esos productos se quedarían sin categoría
		$productos = $this->model->contarProductos($idCategoria);
		if ($productos > 0) {
			$this->responder(false, 'No se puede eliminar "' . $categoria['nombre_categoria'] . '" porque tiene '
				. ($productos === 1 ? '1 producto' : $productos . ' productos') . ' (cuentan también los inactivos). '
				. 'Primero ' . ($productos === 1 ? 'pásalo' : 'pásalos') . ' a otra categoría desde Productos, con el botón Editar.');
		}

		try {
			$eliminada = $this->model->deletCategoria($idCategoria);
		} catch (\Throwable $e) {
			// La base también lo impide con su llave foránea, por si entró un producto en este mismo instante
			error_log('No se pudo eliminar la categoría ' . $idCategoria . ': ' . $e->getMessage());
			$eliminada = false;
		}
		if ($eliminada) {
			$this->responder(true, 'Se eliminó la categoría "' . $categoria['nombre_categoria'] . '".');
		}
		$this->responder(false, 'No se pudo eliminar la categoría. Revisa que no tenga productos e inténtalo de nuevo.');
	}

	// Lee el nombre y la descripción del formulario y, si no sirven, responde con el motivo y no sigue
	private function datosDeLaCategoria(): array
	{
		// Espacios repetidos fuera: "Platos  fuertes" y "Platos fuertes" son el mismo nombre
		$nombre = trim((string) preg_replace('/\s+/u', ' ', $this->texto('nombre')));
		$descripcion = trim($this->texto('descripcion'));

		if ($nombre === '') {
			$this->responder(false, 'Escribe el nombre de la categoría.');
		}
		if (mb_strlen($nombre) > self::LARGO_NOMBRE) {
			$this->responder(false, 'El nombre puede tener hasta ' . self::LARGO_NOMBRE . ' letras y tiene ' . mb_strlen($nombre) . '.');
		}
		if (preg_match('/[<>]/', $nombre)) {
			$this->responder(false, 'El nombre no puede llevar los signos < ni >.');
		}
		if (mb_strlen($descripcion) > self::LARGO_DESCRIPCION) {
			$this->responder(false, 'La descripción puede tener hasta ' . self::LARGO_DESCRIPCION . ' letras y tiene ' . mb_strlen($descripcion) . '.');
		}

		return [$nombre, $descripcion];
	}

	// Un dato del formulario como texto (si llega otra cosa, se toma como vacío)
	private function texto(string $campo): string
	{
		$valor = $_POST[$campo] ?? '';
		return is_string($valor) ? $valor : '';
	}

	private function responder(bool $status, string $msg)
	{
		echo json_encode(['status' => $status, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
		die();
	}
}
