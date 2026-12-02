<?php
// Inventario: el pollo (en presas, 8 por pollo) y cada bebida envasada (por unidad).
// El administrador ve lo que hay, anota compras, cuenta y mira el historial; la cajera anota lo que sale sin
// venderse (almuerzo del personal, cortesía, daño...). La venta descuenta sola y la anulación devuelve.
// El servidor trabaja siempre en presas o unidades: la pantalla convierte los pollos en presas.
class Inventario extends Controllers
{
	public $views;
	public $model;

	// Días del historial que se pueden consultar de una vez
	const MAX_DIAS = 31;
	// Lo más que se puede anotar de una vez, en presas o unidades
	const MAX_CANTIDAD = 99999;

	public function __construct()
	{
		parent::__construct();
	}

	public function inventario()
	{
		$esAdmin = $this->esAdministrador();
		$data['title'] = "Inventario";
		$data['page_functions_js'] = "functions_inventario.js";
		$data['es_admin'] = $esAdmin;
		$data['hoy'] = $this->model->hoy();
		// Lo que se puede elegir en los formularios: el pollo y las bebidas, con su nombre
		$data['articulos'] = array_map(fn(array $a) => [
			'id' => (int) $a['id_articulo'],
			'nombre' => $a['nombre'],
			'tipo' => $a['tipo'],
		], $this->model->existencias());
		// El sobrante no se elige aquí: se anota al cerrar la caja
		$data['motivos'] = array_diff_key(motivosDeInventario(), ['sobrante' => true]);
		$this->views->getView($this, "inventario", $data);
	}

	// La pantalla para contar lo que hay (solo el administrador)
	public function contar()
	{
		$this->esAdmin();
		$data['title'] = "Contar el inventario";
		$data['page_functions_js'] = "functions_contar.js";
		// Hasta dónde llegaba el historial al abrir: al guardar se avisa si mientras tanto se movió algo de lo contado
		$data['ultimo_movimiento'] = $this->model->ultimoMovimiento();
		$data['articulos'] = array_map(fn(array $a) => [
			'id' => (int) $a['id_articulo'],
			'nombre' => $a['nombre'],
			'tipo' => $a['tipo'],
		], $this->model->existencias());
		$this->views->getView($this, "contar", $data);
	}

	// Lo que hay de cada artículo, con su mínimo, su costo y desde cuándo se controla
	public function getExistencias()
	{
		$this->esAdmin();
		$articulos = array_map(fn(array $a) => [
			'id_articulo' => (int) $a['id_articulo'],
			'tipo' => $a['tipo'],
			'nombre' => $a['nombre'],
			'stock' => (int) $a['stock'],
			'minimo' => (int) $a['minimo'],
			// Lo que cuesta una presa o una unidad
			'costo' => round((float) $a['costo_promedio'], 4),
			// Mientras no se contó ni se compró, lo que dice el sistema no es real
			'controlado' => $a['controlado_desde'] !== null,
			'se_vende' => (int) $a['se_vende'] === 1,
		], $this->model->existencias());
		$this->responder(true, '', ['data' => $articulos]);
	}

	// El historial de movimientos entre dos fechas (?desde=AAAA-MM-DD&hasta=AAAA-MM-DD; sin fechas, hoy) y,
	// si se pide, de un solo artículo (?articulo=N)
	public function getMovimientos()
	{
		$this->esAdmin();
		[$desde, $finExclusivo] = $this->periodoPedido();
		$idArticulo = $this->leerEntero($_GET['articulo'] ?? '') ?? 0;
		$motivos = motivosDeInventario();
		$movimientos = array_map(fn(array $m) => [
			'fecha' => $m['fecha'],
			'tipo' => $m['tipo'],
			'tipo_articulo' => $m['tipo_articulo'],
			'articulo' => $m['articulo'],
			'cantidad' => (int) $m['cantidad'],
			'saldo' => (int) $m['saldo'],
			'costo_total' => $m['costo_total'] !== null ? round((float) $m['costo_total'], 2) : null,
			'motivo' => $m['motivo'] !== null ? ($motivos[$m['motivo']] ?? $m['motivo']) : null,
			'detalle' => (string) ($m['detalle'] ?? ''),
			'numero_pedido' => $m['numero_pedido'] !== null ? (int) $m['numero_pedido'] : null,
			'caja' => $m['caja_id'] !== null ? (int) $m['caja_id'] : null,
			'usuario' => $m['usuario'],
		], $this->model->movimientos($desde, $finExclusivo, $idArticulo));
		$this->responder(true, '', ['data' => $movimientos]);
	}

	// Lo que salió hoy sin venderse (la cajera también lo ve: lo anota ella)
	public function getSalidas()
	{
		$this->responder(true, '', ['data' => $this->salidasDeHoy()]);
	}

	// Una compra: cuánto entró (en presas o unidades: la pantalla pide pollos enteros y los pasa a presas) y
	// cuánto se pagó en total. Actualiza el costo promedio
	public function registrarCompra()
	{
		$this->esAdmin();
		$usuarioId = (int) $_SESSION['idUsuario']['id'];
		$clave = $this->leerClave($_POST['clave'] ?? '');
		$idArticulo = $this->leerEntero($_POST['id_articulo'] ?? '') ?? 0;
		if ($clave === null || $idArticulo <= 0) {
			$this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a anotar la compra.');
		}
		$articulo = $this->model->articulo($idArticulo);
		if (!$articulo) {
			$this->responder(false, 'Eso ya no se cuenta en el inventario. Recarga la página (F5).');
		}
		$cantidad = $this->leerEntero($_POST['cantidad'] ?? '');
		if ($cantidad === null || $cantidad <= 0 || $cantidad > self::MAX_CANTIDAD) {
			$this->responder(false, $articulo['tipo'] === 'pollo' ? 'Escribe cuántos pollos compraste, por ejemplo 40.' : 'Escribe cuántas unidades compraste, por ejemplo 12.');
		}
		$total = $this->leerMonto($_POST['total'] ?? null);
		if ($total === null || $total <= 0) {
			$this->responder(false, 'Escribe cuánto pagaste en total, por ejemplo 1800.');
		}
		$detalle = $this->leerDetalle($_POST['detalle'] ?? '');
		if ($detalle === null) {
			$this->responder(false, 'El detalle puede tener hasta 60 letras.');
		}

		// La misma compra que llega otra vez (no llegó la respuesta) no se anota dos veces
		$this->responderSiYaEstaba($clave, $usuarioId, [['articulo_id' => $idArticulo, 'tipo' => 'compra', 'cantidad' => $cantidad, 'costo_total' => $total, 'detalle' => $detalle]], 'Ya estaba anotada.', 'compra');
		try {
			$resultado = $this->model->registrarCompra($idArticulo, $cantidad, $total, $detalle === '' ? null : $detalle, $usuarioId, $clave);
		} catch (PDOException $e) {
			$this->siEsLaMismaClave($e, $clave, $usuarioId, [['articulo_id' => $idArticulo, 'tipo' => 'compra', 'cantidad' => $cantidad, 'costo_total' => $total, 'detalle' => $detalle]], 'Ya estaba anotada.', 'compra');
			error_log('No se pudo anotar la compra: ' . $e->getMessage());
			$this->responder(false, 'No se pudo anotar la compra. Inténtalo de nuevo.');
		}
		if ($resultado === null) {
			$this->responder(false, 'Eso ya no se cuenta en el inventario. Recarga la página (F5).');
		}
		$this->responder(true, 'Ahora hay ' . formatoCantidad($resultado['stock'], $resultado['tipo']) . ' de ' . $articulo['nombre'] . '.', [
			'stock' => $resultado['stock'],
			'primera' => $resultado['primera'],
		]);
	}

	// Lo que sale sin venderse: cuánto (presas o unidades), por qué y, si hace falta, un detalle
	public function registrarSalida()
	{
		$usuarioId = (int) $_SESSION['idUsuario']['id'];
		$clave = $this->leerClave($_POST['clave'] ?? '');
		$idArticulo = $this->leerEntero($_POST['id_articulo'] ?? '') ?? 0;
		if ($clave === null || $idArticulo <= 0) {
			$this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a anotar la salida.');
		}
		$articulo = $this->model->articulo($idArticulo);
		if (!$articulo) {
			$this->responder(false, 'Eso ya no se cuenta en el inventario. Recarga la página (F5).');
		}
		$cantidad = $this->leerEntero($_POST['cantidad'] ?? '');
		if ($cantidad === null || $cantidad <= 0 || $cantidad > self::MAX_CANTIDAD) {
			$this->responder(false, $articulo['tipo'] === 'pollo' ? 'Escribe cuántas presas salieron, por ejemplo 2.' : 'Escribe cuántas unidades salieron, por ejemplo 1.');
		}
		$motivo = $_POST['motivo'] ?? '';
		if (!is_string($motivo) || $motivo === 'sobrante' || !isset(motivosDeInventario()[$motivo])) {
			$this->responder(false, 'Elige por qué salió.');
		}
		$detalle = $this->leerDetalle($_POST['detalle'] ?? '');
		if ($detalle === null) {
			$this->responder(false, 'El detalle puede tener hasta 60 letras.');
		}
		if ($motivo === 'otro' && mb_strlen($detalle) < 3) {
			$this->responder(false, 'Con "Otro", escribe en el detalle por qué salió.');
		}

		$esperado = [['articulo_id' => $idArticulo, 'tipo' => 'salida', 'cantidad' => -$cantidad, 'motivo' => $motivo, 'detalle' => $detalle]];
		$this->responderSiYaEstaba($clave, $usuarioId, $esperado, 'Salida anotada.', 'salida');
		try {
			$resultado = $this->model->registrarSalida($idArticulo, $cantidad, $motivo, $detalle === '' ? null : $detalle, $usuarioId, $clave);
		} catch (PDOException $e) {
			$this->siEsLaMismaClave($e, $clave, $usuarioId, $esperado, 'Salida anotada.', 'salida');
			error_log('No se pudo anotar la salida del inventario: ' . $e->getMessage());
			$this->responder(false, 'No se pudo anotar la salida. Inténtalo de nuevo.');
		}
		if ($resultado === null) {
			$this->responder(false, 'Eso ya no se cuenta en el inventario. Recarga la página (F5).');
		}
		$this->responder(true, 'Salida anotada: ' . formatoCantidad($cantidad, $articulo['tipo'], false, true) . ' de ' . $articulo['nombre'] . '.', ['salidas' => $this->salidasDeHoy()]);
	}

	// Un conteo (JSON: { clave, conteos: [{ id_articulo, cantidad }] }, en presas o unidades). Cada artículo
	// contado queda con lo que se contó; la diferencia con lo que decía el sistema queda en el historial
	public function guardarConteo()
	{
		$this->esAdmin();
		$usuarioId = (int) $_SESSION['idUsuario']['id'];
		$datos = json_decode(file_get_contents('php://input'), true);
		$clave = $this->leerClave(is_array($datos) ? ($datos['clave'] ?? '') : '');
		$conteos = is_array($datos) ? ($datos['conteos'] ?? null) : null;
		// El último movimiento que había al abrir la pantalla (opcional: sin él no se avisa nada)
		$visto = is_array($datos) && is_int($datos['visto'] ?? null) && $datos['visto'] >= 0 ? $datos['visto'] : null;
		if ($clave === null || !is_array($conteos)) {
			$this->responder(false, 'La página está desactualizada. Recárgala (F5) y vuelve a guardar el conteo.');
		}
		$contados = [];
		foreach ($conteos as $conteo) {
			$id = is_array($conteo) ? ($conteo['id_articulo'] ?? null) : null;
			$cantidad = is_array($conteo) ? ($conteo['cantidad'] ?? null) : null;
			if (!is_int($id) || $id <= 0 || !is_int($cantidad) || $cantidad < 0 || $cantidad > self::MAX_CANTIDAD || isset($contados[$id])) {
				$this->responder(false, 'Hay una cantidad que no se entiende. Revisa el conteo.');
			}
			$contados[$id] = $cantidad;
		}
		if (!$contados) {
			$this->responder(false, 'Escribe lo que contaste de al menos una cosa.');
		}

		// El mismo conteo que llega otra vez: se responde con lo que se guardó la primera vez
		$guardados = $this->model->movimientosPorClave($clave);
		if ($guardados) {
			$this->responderConteoGuardado($guardados, $usuarioId, $contados, $this->movidos($visto, $contados, $clave));
		}
		try {
			$resultado = $this->model->guardarConteo($contados, $usuarioId, $clave);
		} catch (ConteoConArticuloQueNoExiste $e) {
			$this->responder(false, 'Algo de la lista ya no se cuenta en el inventario: no se guardó nada. Recarga la página (F5).');
		} catch (PDOException $e) {
			if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
				$guardados = $this->model->movimientosPorClave($clave);
				if ($guardados) {
					$this->responderConteoGuardado($guardados, $usuarioId, $contados, $this->movidos($visto, $contados, $clave));
				}
			}
			error_log('No se pudo guardar el conteo: ' . $e->getMessage());
			$this->responder(false, 'No se pudo guardar el conteo. Inténtalo de nuevo.');
		}
		$nombres = array_column($this->model->existencias(), null, 'id_articulo');
		$resultados = [];
		foreach ($resultado as $id => $fila) {
			$resultados[] = [
				'nombre' => $nombres[$id]['nombre'] ?? '',
				'tipo' => $nombres[$id]['tipo'] ?? 'bebida',
				'antes' => $fila['antes'],
				'contado' => $fila['contado'],
				'primero' => $fila['primero'],
			];
		}
		$this->responder(true, 'Conteo guardado.', ['resultados' => $resultados, 'movidos' => $this->movidos($visto, $contados, $clave)]);
	}

	// Lo contado que se movió mientras la pantalla estaba abierta (vendido, sacado, comprado): la diferencia puede venir de ahí
	private function movidos(?int $visto, array $contados, string $clave): array
	{
		return $visto === null ? [] : $this->model->movidosDesde($visto, array_keys($contados), $clave);
	}

	// El mínimo de un artículo, para avisar cuando queda poco (en presas o unidades; 0 = solo cuando se acaba)
	public function guardarMinimo()
	{
		$this->esAdmin();
		$idArticulo = $this->leerEntero($_POST['id_articulo'] ?? '') ?? 0;
		$minimo = $this->leerEntero($_POST['minimo'] ?? '');
		if ($idArticulo <= 0) {
			$this->responder(false, 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.');
		}
		if ($minimo === null || $minimo > self::MAX_CANTIDAD) {
			$this->responder(false, 'Escribe un número entero, por ejemplo 10 (o 0 para avisar solo cuando se acabe).');
		}
		if (!$this->model->guardarMinimo($idArticulo, $minimo)) {
			$this->responder(false, 'Eso ya no se cuenta en el inventario. Recarga la página (F5).');
		}
		$this->responder(true, 'Aviso guardado.');
	}

	// Lo que salió hoy, listo para la pantalla: el motivo como se dice y la cantidad en números
	private function salidasDeHoy(): array
	{
		$motivos = motivosDeInventario();
		return array_map(fn(array $s) => [
			'hora' => substr((string) $s['fecha'], 11, 5),
			'articulo' => $s['articulo'],
			'tipo_articulo' => $s['tipo_articulo'],
			// Lo que salió, en positivo (en la base va negativo)
			'cantidad' => -(int) $s['cantidad'],
			'motivo' => $motivos[$s['motivo']] ?? $s['motivo'],
			'detalle' => (string) ($s['detalle'] ?? ''),
			'caja' => $s['caja_id'] !== null ? (int) $s['caja_id'] : null,
			'usuario' => $s['usuario'],
		], $this->model->salidasDeHoy());
	}

	// Si ya hay movimientos con esa clave (el mismo envío llegó otra vez), responde: como hecho si son los mismos
	// datos; si no, avisa, porque se confirmaría una cosa y se anotó otra
	private function responderSiYaEstaba(string $clave, int $usuarioId, array $esperado, string $hecho, string $que): void
	{
		$guardados = $this->model->movimientosPorClave($clave);
		if (!$guardados) {
			return;
		}
		// En una compra, antes puede ir el punto de partida (inicial), que no lleva clave: se compara lo demás
		$mismos = count($guardados) === count($esperado);
		foreach ($esperado as $i => $fila) {
			$g = $guardados[$i] ?? null;
			$mismos = $mismos && $g !== null && (int) $g['usuario_id'] === $usuarioId && (int) $g['articulo_id'] === $fila['articulo_id']
				&& $g['tipo'] === $fila['tipo'] && (int) $g['cantidad'] === $fila['cantidad']
				&& (!array_key_exists('costo_total', $fila) || (int) round((float) $g['costo_total'] * 100) === (int) round($fila['costo_total'] * 100))
				&& (!array_key_exists('motivo', $fila) || $g['motivo'] === $fila['motivo'])
				&& (string) ($g['detalle'] ?? '') === $fila['detalle'];
		}
		if (!$mismos) {
			$this->responder(false, 'Esa ' . $que . ' ya estaba anotada con otros datos. Recarga la página (F5) para anotar otra.');
		}
		$extra = ['repetida' => true];
		if ($que === 'salida') {
			$extra['salidas'] = $this->salidasDeHoy();
		}
		$this->responder(true, $hecho, $extra);
	}

	// Dos envíos iguales en el mismo instante: la base guarda uno (clave única) y el otro llega aquí con el error 1062
	private function siEsLaMismaClave(PDOException $e, string $clave, int $usuarioId, array $esperado, string $hecho, string $que): void
	{
		if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
			$this->responderSiYaEstaba($clave, $usuarioId, $esperado, $hecho, $que);
		}
	}

	// Un conteo que ya estaba guardado con esa clave: si es el mismo, se responde con lo de la primera vez
	private function responderConteoGuardado(array $guardados, int $usuarioId, array $contados, array $movidos): void
	{
		$nombres = array_column($this->model->existencias(), null, 'id_articulo');
		$resultados = [];
		$mismo = count($guardados) === count($contados);
		foreach ($guardados as $g) {
			$id = (int) $g['articulo_id'];
			$mismo = $mismo && (int) $g['usuario_id'] === $usuarioId && ($contados[$id] ?? null) === (int) $g['saldo']
				&& in_array($g['tipo'], ['conteo', 'inicial'], true);
			$resultados[] = [
				'nombre' => $nombres[$id]['nombre'] ?? '',
				'tipo' => $g['tipo_articulo'],
				'antes' => (int) $g['saldo'] - (int) $g['cantidad'],
				'contado' => (int) $g['saldo'],
				'primero' => $g['tipo'] === 'inicial',
			];
		}
		if (!$mismo) {
			$this->responder(false, 'Ese conteo ya estaba guardado con otros números. Recarga la página (F5) para contar otra vez.');
		}
		$this->responder(true, 'Conteo guardado.', ['repetida' => true, 'resultados' => $resultados, 'movidos' => $movidos]);
	}

	// El período que se pide, como inicio del primer día e inicio del día siguiente al último
	private function periodoPedido(): array
	{
		$desde = $this->leerFecha($_GET['desde'] ?? '') ?? new DateTime($this->model->hoy());
		$hasta = $this->leerFecha($_GET['hasta'] ?? '') ?? clone $desde;
		if ($hasta < $desde) {
			$hasta = clone $desde;
		}
		if ($desde->diff($hasta)->days >= self::MAX_DIAS) {
			$this->responder(false, 'Elige un rango de ' . self::MAX_DIAS . ' días como máximo.');
		}
		$finExclusivo = (clone $hasta)->modify('+1 day');
		return [$desde->format('Y-m-d 00:00:00'), $finExclusivo->format('Y-m-d 00:00:00')];
	}

	// Un número entero sin signo tal como llega ("12"); lo demás (vacío, "1.5", una lista) es null
	private function leerEntero($valor): ?int
	{
		$texto = is_string($valor) ? trim($valor) : '';
		return preg_match('/\A\d{1,6}\z/', $texto) ? (int) $texto : null;
	}

	// Un monto con punto o con coma: hasta seis cifras y dos decimales (como en la caja). Lo que no cumple: null
	private function leerMonto($valor): ?float
	{
		$texto = is_string($valor) ? str_replace(',', '.', trim($valor)) : '';
		return preg_match('/\A\d{1,6}(\.\d{1,2})?\z/', $texto) ? (float) $texto : null;
	}

	// El detalle, sin espacios de más; null si pasa de 60 letras
	private function leerDetalle($valor): ?string
	{
		$texto = is_string($valor) ? trim((string) preg_replace('/\s+/u', ' ', $valor)) : '';
		return mb_strlen($texto) > 60 ? null : $texto;
	}

	// La clave al azar que el navegador le pone a cada envío: 32 letras y números en minúscula
	private function leerClave($valor): ?string
	{
		return is_string($valor) && preg_match('/\A[a-f0-9]{32}\z/', $valor) ? $valor : null;
	}

	private function leerFecha($texto)
	{
		if (!is_string($texto)) {
			return null;
		}
		$fecha = DateTime::createFromFormat('!Y-m-d', $texto);
		return ($fecha && $fecha->format('Y-m-d') === $texto) ? $fecha : null;
	}

	private function esAdministrador(): bool
	{
		return (int) ($_SESSION['idUsuario']['tipo'] ?? 0) === 1;
	}

	private function responder(bool $status, string $msg, array $extra = [])
	{
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
		die();
	}
}
