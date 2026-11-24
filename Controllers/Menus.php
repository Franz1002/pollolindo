<?php
class Menus extends Controllers
{
	// Límites de los datos de un producto (el del nombre es el tamaño de su columna en la base)
	const LARGO_NOMBRE = 30;
	const LARGO_DETALLE = 255;

	public function __construct()
	{
		parent::__construct();
	}

	public function menus()
	{
		$this->esAdmin();
		$data['title'] = "Productos";
		$data['page_functions_js'] = "functions_menus.js";
		$this->views->getView($this, "menus", $data);
	}

	public function getMenus()
	{
		$this->esAdmin();
		$arrData = $this->model->selectMenus();

		// Ruta base de las imágenes
		$baseImageUrl = base_url() . "/Assets/images/imgMenu/";

		for ($i = 0; $i < count($arrData); $i++) {
			// Agregar la URL completa de la imagen
			$arrData[$i]['img_menu'] = $baseImageUrl . $arrData[$i]['img_menu'];

			// Construcción de botones
			$btnView = '<button class="btn btn-outline-info btn-rounded btn-icon" onClick="viewMenu(' . $arrData[$i]['id_menu'] . ')" title="Ver"><i class="mdi mdi-eye"></i></button>';
			$btnEdit = '<button class="btn btn-outline-success btn-rounded btn-icon" onClick="editMenu(' . $arrData[$i]['id_menu'] . ')" title="Editar"><i class="mdi mdi-pencil"></i></button>';
			$btnHistorial = '<button class="btn btn-outline-warning btn-rounded btn-icon" onClick="verHistorialPrecios(' . $arrData[$i]['id_menu'] . ')" title="Historial de precios"><i class="mdi mdi-history"></i></button>';
			// Solo los productos activos se pueden desactivar; un inactivo se reactiva desde Editar
			$btnDelete = '';
			if ($arrData[$i]['estado_menu'] == 1) {
				$btnDelete = '<button class="btn btn-outline-danger btn-rounded btn-icon" onClick="deletMenu(' . $arrData[$i]['id_menu'] . ')" title="Desactivar"><i class="mdi mdi-eye-off"></i></button>';
			}

			// Agrega las opciones al array
			$arrData[$i]['options'] = '<div class="text-center">' . $btnView . ' ' . $btnEdit . ' ' . $btnHistorial . ' ' . $btnDelete . '</div>';
		}

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}


	public function getMenu($id_menu)
	{
		$this->esAdmin();
		$id_menu = intval($id_menu);
		if ($id_menu > 0) {
			$arrData = $this->model->selectMenuById($id_menu);
			if ($arrData) {
				$arrResponse = array("status" => true, "data" => $arrData);
			} else {
				$arrResponse = array("status" => false, "msg" => "Datos no encontrados");
			}
			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}
		die();
	}

	// Cambios de precio de un producto, para la ventana "Historial de precios"
	public function getHistorialPrecios($id_menu)
	{
		$this->esAdmin();
		$idMenu = intval($id_menu);
		$producto = $idMenu > 0 ? $this->model->selectMenuById($idMenu) : [];
		if (empty($producto)) {
			$this->responder(false, 'El producto no existe.');
		}
		echo json_encode([
			'status' => true,
			'producto' => ['nombre_menu' => $producto[0]['nombre_menu'], 'precio_menu' => $producto[0]['precio_menu']],
			'data' => $this->model->selectHistorialPrecios($idMenu),
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	public function registrarMenu()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		$datos = $this->datosDelProducto();

		// Imagen opcional: si se envió, tiene que ser válida
		$img_menu = 'defect.png';
		if ($this->seEnvioImagen()) {
			$img_menu = $this->guardarImagen($_FILES['img_menu']);
			if ($img_menu === null) {
				$this->responder(false, 'La imagen debe ser JPG, PNG o WEBP y pesar como máximo 2 MB.');
			}
		}

		try {
			$request_menu = $this->model->registerMenu($datos['nombre'], $datos['precio'], $datos['categoria'], $datos['detalle'], $img_menu);
		} catch (\Throwable $e) {
			error_log('No se pudo registrar el producto: ' . $e->getMessage());
			$request_menu = 0;
		}
		if ($request_menu > 0) {
			$this->responder(true, 'Menú registrado correctamente.');
		}
		$this->borrarImagen($img_menu);
		$this->responder(false, 'No se pudo guardar el producto. Inténtalo de nuevo.');
	}

	public function actualizarMenu()
	{
		$this->esAdmin();
		if (!$_POST) {
			die();
		}

		$intIdMenu = intval($_POST['idMenu'] ?? 0);

		// La imagen actual se toma de la base de datos, no del formulario
		$actual = $this->model->selectMenuById($intIdMenu);
		if (empty($actual)) {
			$this->responder(false, 'El producto no existe.');
		}
		$datos = $this->datosDelProducto($intIdMenu);

		$imgAnterior = $actual[0]['img_menu'];
		$img_menu = $imgAnterior;
		if ($this->seEnvioImagen()) {
			$img_menu = $this->guardarImagen($_FILES['img_menu']);
			if ($img_menu === null) {
				$this->responder(false, 'La imagen debe ser JPG, PNG o WEBP y pesar como máximo 2 MB.');
			}
		}

		try {
			// Quien guarda queda como autor del cambio de precio, si lo hubo
			$request = $this->model->updateMenu($intIdMenu, $datos['nombre'], $datos['precio'], $datos['categoria'], $datos['detalle'], $img_menu, $datos['estado'], (int) $_SESSION['idUsuario']['id']);
		} catch (\Throwable $e) {
			error_log('No se pudo actualizar el producto ' . $intIdMenu . ': ' . $e->getMessage());
			$request = null;
		}
		if ($request) {
			// Si se cambió la imagen, la anterior ya no sirve
			if ($img_menu !== $imgAnterior) {
				$this->borrarImagen($imgAnterior);
			}
			$msg = 'Menú actualizado correctamente.';
			if ($request['cambio_precio']) {
				$msg .= ' El precio pasó de Bs ' . $request['precio_anterior'] . ' a Bs ' . number_format($datos['precio'], 2, '.', '') . ' y el cambio quedó en el historial.';
			}
			$this->responder(true, $msg);
		}
		if ($img_menu !== $imgAnterior) {
			$this->borrarImagen($img_menu);
		}
		$this->responder(false, 'No se pudo guardar el producto. Inténtalo de nuevo.');
	}

	public function deleteMenu()
	{
		$this->esAdmin();
		if ($_POST) {
			$intIdMenu = intval($_POST['id_menu'] ?? 0);
			// No se borra la fila: el producto queda inactivo y deja de salir en Vender
			$requestDel = $intIdMenu > 0 && $this->model->desactivarMenu($intIdMenu);
			if ($requestDel) {
				$arrResponse = array('status' => true, 'msg' => 'Producto desactivado. Ya no aparece en Vender.');
			} else {
				$arrResponse = array('status' => false, 'msg' => 'No se pudo desactivar el producto.');
			}
			echo json_encode($arrResponse, JSON_UNESCAPED_UNICODE);
		}
		die();
	}

	// Lee los datos del formulario y, si alguno no sirve, responde con el motivo y no sigue.
	// $idMenu es 0 al registrar; al editar es el producto que se está cambiando.
	private function datosDelProducto(int $idMenu = 0): array
	{
		// Espacios repetidos fuera: "Pollo   entero" y "Pollo entero" son el mismo nombre
		$nombre = trim((string) preg_replace('/\s+/u', ' ', $this->texto('nombre_menu')));
		// Se acepta el precio con punto o con coma
		$precio = str_replace(',', '.', trim($this->texto('precio_menu')));
		$categoria = intval($_POST['categoria_id'] ?? 0);
		$detalle = trim($this->texto('detalle_menu'));
		// Un producto nuevo nace activo; al editar se respeta lo elegido
		$estado = $idMenu > 0 ? intval($_POST['estado'] ?? 1) : 1;

		if ($nombre === '') {
			$this->responder(false, 'Escribe el nombre del producto.');
		}
		if (mb_strlen($nombre) > self::LARGO_NOMBRE) {
			$this->responder(false, 'El nombre puede tener hasta ' . self::LARGO_NOMBRE . ' letras y tiene ' . mb_strlen($nombre) . '.');
		}
		if (preg_match('/[<>]/', $nombre)) {
			$this->responder(false, 'El nombre no puede llevar los signos < ni >.');
		}
		// Hasta cinco cifras y, como mucho, dos decimales: lo que no cumple no se redondea, se rechaza
		if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $precio) || (float) $precio <= 0) {
			$this->responder(false, 'Escribe un precio mayor a 0 y menor a 100000, con dos decimales como máximo (por ejemplo 16.50).');
		}
		if ($categoria <= 0 || !$this->model->existeCategoria($categoria)) {
			$this->responder(false, 'Elige una categoría de la lista.');
		}
		if (mb_strlen($detalle) > self::LARGO_DETALLE) {
			$this->responder(false, 'La descripción puede tener hasta ' . self::LARGO_DETALLE . ' letras y tiene ' . mb_strlen($detalle) . '.');
		}
		if ($estado !== 1 && $estado !== 2) {
			$this->responder(false, 'El estado del producto no es válido.');
		}
		// Dos productos activos con el mismo nombre se confunden en Vender y en los reportes
		if ($estado === 1 && $this->model->existeNombreActivo($nombre, $idMenu)) {
			$this->responder(false, 'Ya hay un producto activo que se llama "' . $nombre . '". Usa otro nombre o desactiva el otro producto.');
		}

		return [
			'nombre' => $nombre,
			'precio' => (float) $precio,
			'categoria' => $categoria,
			'detalle' => $detalle,
			'estado' => $estado,
		];
	}

	// Un dato del formulario como texto (si llega otra cosa, se toma como vacío)
	private function texto(string $campo): string
	{
		$valor = $_POST[$campo] ?? '';
		return is_string($valor) ? $valor : '';
	}

	private function seEnvioImagen()
	{
		return isset($_FILES['img_menu']) && $_FILES['img_menu']['error'] !== UPLOAD_ERR_NO_FILE;
	}

	// Guarda la imagen con un nombre aleatorio y devuelve ese nombre, o null si no es válida
	private function guardarImagen(array $archivo)
	{
		if ($archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 2 * 1024 * 1024) {
			return null;
		}

		// Se revisa el contenido real del archivo, no el nombre ni lo que dice el navegador
		$tiposPermitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
		$info = @getimagesize($archivo['tmp_name']);
		if ($info === false || !isset($tiposPermitidos[$info['mime']])) {
			return null;
		}
		$tipo = $info['mime'];

		$nombre = time() . '_' . bin2hex(random_bytes(6)) . '.' . $tiposPermitidos[$tipo];
		$destino = __DIR__ . '/../Assets/images/imgMenu/' . $nombre;
		return move_uploaded_file($archivo['tmp_name'], $destino) ? $nombre : null;
	}

	private function borrarImagen(string $nombre)
	{
		if ($nombre === '' || $nombre === 'defect.png') {
			return;
		}
		$ruta = __DIR__ . '/../Assets/images/imgMenu/' . basename($nombre);
		if (is_file($ruta)) {
			unlink($ruta);
		}
	}

	private function responder(bool $status, string $msg)
	{
		echo json_encode(['status' => $status, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
		die();
	}
}
