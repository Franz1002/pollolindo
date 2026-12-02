<?php
class Menus extends Controllers
{
	// Límites de los datos de un producto (el del nombre es el tamaño de su columna en la base)
	const LARGO_NOMBRE = 30;
	const LARGO_DETALLE = 255;
	const PRECIO_NO_VALIDO = 'Escribe un precio mayor a 0 y menor a 100000, con dos decimales como máximo (por ejemplo 16.50).';
	const PAGINA_VIEJA = 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.';
	// Lo más que puede descontar un producto: tres pollos enteros
	const MAX_PRESAS = 24;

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

	// Pantalla para cambiar varios precios de una vez
	public function precios()
	{
		$this->esAdmin();
		$data['title'] = "Cambiar precios";
		$data['page_functions_js'] = "functions_precios.js";
		$data['productos'] = $this->model->selectPrecios();
		$this->views->getView($this, "precios", $data);
	}

	// La carta de ahora: la pantalla la pide si al guardar no le llegó la respuesta, para saber qué quedó
	public function getPrecios()
	{
		$this->esAdmin();
		$this->responder(true, '', ['productos' => $this->model->selectPrecios()]);
	}

	public function getMenus()
	{
		$this->esAdmin();
		$arrData = $this->model->selectMenus();

		// Solo datos: los botones y los colores de cada fila los dibuja la pantalla
		foreach ($arrData as $i => $producto) {
			$arrData[$i]['img_menu'] = $this->urlDeLaFoto($producto['img_menu']);
		}

		echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
		die();
	}

	public function getMenu($id_menu)
	{
		$this->esAdmin();
		$id_menu = intval($id_menu);
		$arrData = $id_menu > 0 ? $this->model->selectMenuById($id_menu) : [];
		if (empty($arrData)) {
			$this->responder(false, 'El producto no existe.');
		}
		// Dirección de la foto, para que el formulario la muestre solo si el producto tiene una
		$arrData[0]['foto'] = $this->urlDeLaFoto($arrData[0]['img_menu']);
		// Huella del producto tal como se abre: al guardar vuelve, y si ya no coincide no se guarda nada
		$arrData[0]['version'] = $this->model->huella($arrData[0]);
		echo json_encode(['status' => true, 'data' => $arrData], JSON_UNESCAPED_UNICODE);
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
			$request_menu = $this->model->registerMenu($datos['nombre'], $datos['precio'], $datos['categoria'], $datos['detalle'], $img_menu, $datos['presas'], $datos['por_unidad']);
		} catch (\Throwable $e) {
			error_log('No se pudo registrar el producto: ' . $e->getMessage());
			$request_menu = 0;
		}
		if ($request_menu > 0) {
			$this->responder(true, 'Ya aparece en Vender.');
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
		// La huella con la que se abrió la ventana: sin ella, la página es de antes de este cambio
		$huella = $this->texto('version');
		if (!preg_match('/\A[0-9a-f]{16}\z/', $huella)) {
			$this->responder(false, self::PAGINA_VIEJA);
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
			$request = $this->model->updateMenu($intIdMenu, $datos['nombre'], $datos['precio'], $datos['categoria'], $datos['detalle'], $img_menu, $datos['estado'], $datos['presas'], $datos['por_unidad'], (int) $_SESSION['idUsuario']['id'], $huella);
		} catch (\Throwable $e) {
			error_log('No se pudo actualizar el producto ' . $intIdMenu . ': ' . $e->getMessage());
			$request = null;
		}
		// Alguien cambió el producto mientras la ventana estaba abierta: no se guardó nada
		if ($request && $request['otro_cambio']) {
			if ($img_menu !== $imgAnterior) {
				$this->borrarImagen($img_menu);
			}
			$this->responder(false, 'Mientras la ventana estaba abierta, este producto cambió (en Cambiar precios, en otra pestaña o por otra persona). No se guardó nada: la ventana ya muestra cómo quedó; vuelve a hacer tu cambio.', ['cambio' => true]);
		}
		if ($request) {
			// Si se cambió la imagen, la anterior ya no sirve
			if ($img_menu !== $imgAnterior) {
				$this->borrarImagen($imgAnterior);
			}
			$msg = 'Se guardaron los cambios.';
			if ($request['cambio_precio']) {
				$msg .= ' El precio pasó de ' . formatoBs($request['precio_anterior']) . ' a ' . formatoBs($datos['precio']) . ' y el cambio quedó en el historial.';
			}
			$this->responder(true, $msg);
		}
		if ($img_menu !== $imgAnterior) {
			$this->borrarImagen($img_menu);
		}
		$this->responder(false, 'No se pudo guardar el producto. Inténtalo de nuevo.');
	}

	// Guarda varios precios de una vez: todos o ninguno. Cada cambio trae el precio que se veía en la
	// pantalla ("antes"): si alguno cambió desde entonces, no se guarda nada y se responde cuál, con la
	// carta de ahora
	public function actualizarPrecios()
	{
		$this->esAdmin();
		$data = json_decode(file_get_contents('php://input'), true);
		$lista = is_array($data) ? ($data['cambios'] ?? null) : null;
		if (!is_array($lista) || !$lista) {
			$this->responder(false, 'No hay precios para guardar.');
		}

		$cambios = [];
		foreach ($lista as $cambio) {
			$cambio = is_array($cambio) ? $cambio : [];
			$idMenu = $cambio['id_menu'] ?? null;
			$antes = $this->leerPrecio($cambio['antes'] ?? null);
			$nuevo = $this->leerPrecio($cambio['nuevo'] ?? null);
			if (!is_int($idMenu) || $idMenu <= 0 || isset($cambios[$idMenu]) || $antes === null) {
				$this->responder(false, self::PAGINA_VIEJA);
			}
			if ($nuevo === null || $nuevo <= 0) {
				$this->responder(false, self::PRECIO_NO_VALIDO);
			}
			$cambios[$idMenu] = ['antes' => $antes, 'nuevo' => $nuevo];
		}

		try {
			// Quien guarda queda como autor de cada cambio
			$resultado = $this->model->cambiarPrecios($cambios, (int) $_SESSION['idUsuario']['id']);
		} catch (\Throwable $e) {
			error_log('No se pudieron cambiar los precios: ' . $e->getMessage());
			$this->responder(false, 'No se pudieron guardar los precios. No cambió ninguno: inténtalo de nuevo.');
		}

		// La carta como quedó: la pantalla se pone al día con ella
		$carta = ['productos' => $this->model->selectPrecios()];
		if ($resultado['otros']) {
			$this->responder(false, 'La carta cambió desde que se abrió esta pantalla. Este envío no guardó ningún precio: revisa y vuelve a guardar.', ['otros' => $resultado['otros']] + $carta);
		}
		$cuantos = $resultado['cambiados'];
		$this->responder(true, $cuantos === 0
			? 'Esos precios ya estaban guardados.'
			: ($cuantos === 1 ? 'Cambió 1 precio.' : 'Cambiaron ' . $cuantos . ' precios.') . ' Vender ya cobra con la carta nueva.', $carta);
	}

	public function deleteMenu()
	{
		$this->esAdmin();
		if ($_POST) {
			$intIdMenu = intval($_POST['id_menu'] ?? 0);
			if ($intIdMenu <= 0 || empty($this->model->selectMenuById($intIdMenu))) {
				$this->responder(false, 'El producto no existe.');
			}
			// No se borra la fila: el producto queda inactivo y deja de salir en Vender
			$requestDel = $this->model->desactivarMenu($intIdMenu);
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
		$precio = $this->leerPrecio($_POST['precio_menu'] ?? null);
		$categoria = intval($_POST['categoria_id'] ?? 0);
		$detalle = trim($this->texto('detalle_menu'));
		// Un producto nuevo nace activo; al editar se respeta lo elegido
		$estado = $idMenu > 0 ? intval($_POST['estado'] ?? 1) : 1;
		// Qué descuenta del inventario cada uno que se vende: nada, presas de pollo o una unidad de sí mismo (bebida).
		// Sin este dato, la ventana es de antes de que existiera el inventario
		$inventario = $this->texto('inventario');
		if (!in_array($inventario, ['nada', 'pollo', 'unidad'], true)) {
			$this->responder(false, self::PAGINA_VIEJA);
		}
		$presas = 0;
		if ($inventario === 'pollo') {
			$texto = trim($this->texto('presas'));
			$presas = preg_match('/\A\d{1,2}\z/', $texto) ? (int) $texto : 0;
			if ($presas < 1 || $presas > self::MAX_PRESAS) {
				$this->responder(false, 'Escribe cuántas presas de pollo lleva, de 1 a ' . self::MAX_PRESAS . ' (8 es un pollo entero).');
			}
		}

		if ($nombre === '') {
			$this->responder(false, 'Escribe el nombre del producto.');
		}
		if (mb_strlen($nombre) > self::LARGO_NOMBRE) {
			$this->responder(false, 'El nombre puede tener hasta ' . self::LARGO_NOMBRE . ' letras y tiene ' . mb_strlen($nombre) . '.');
		}
		if (preg_match('/[<>]/', $nombre)) {
			$this->responder(false, 'El nombre no puede llevar los signos < ni >.');
		}
		if ($precio === null || $precio <= 0) {
			$this->responder(false, self::PRECIO_NO_VALIDO);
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
			'precio' => $precio,
			'categoria' => $categoria,
			'detalle' => $detalle,
			'estado' => $estado,
			'presas' => $presas,
			'por_unidad' => $inventario === 'unidad',
		];
	}

	// Un precio escrito con punto o con coma: hasta cinco cifras y, como mucho, dos decimales. Lo que no
	// cumple no se redondea: null
	private function leerPrecio($valor): ?float
	{
		$precio = is_string($valor) ? str_replace(',', '.', trim($valor)) : '';
		return preg_match('/^\d{1,5}(\.\d{1,2})?$/', $precio) ? (float) $precio : null;
	}

	// Un dato del formulario como texto (si llega otra cosa, se toma como vacío)
	private function texto(string $campo): string
	{
		$valor = $_POST[$campo] ?? '';
		return is_string($valor) ? $valor : '';
	}

	// Dirección de la foto de un producto, o texto vacío si no tiene (así ninguna pantalla muestra una imagen rota)
	private function urlDeLaFoto($archivo): string
	{
		$archivo = basename((string) $archivo);
		if ($archivo === '' || $archivo === 'defect.png' || !is_file(__DIR__ . '/../Assets/images/imgMenu/' . $archivo)) {
			return '';
		}
		return base_url() . '/Assets/images/imgMenu/' . rawurlencode($archivo);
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

	private function responder(bool $status, string $msg, array $extra = [])
	{
		echo json_encode(['status' => $status, 'msg' => $msg] + $extra, JSON_UNESCAPED_UNICODE);
		die();
	}
}
