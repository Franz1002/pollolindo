<?php
// Asegúrate de que la ruta de autoload.php sea correcta
require __DIR__ . '/../vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;

class Ventas extends Controllers
{
	public $views;
	public $model;
	public function __construct()
	{

		parent::__construct();
		
	}

	public function ventas()
	{
		require_once __DIR__ . '/../Models/CajaModel.php';

		$usuarioId = $_SESSION['idUsuario']['id'];
		$cajaModel = new CajaModel();
		$cajaAbierta = $cajaModel->obtenerCajaAbierta($usuarioId);

		if (!$cajaAbierta) {
			header('location: ' . base_url() . '/caja?aviso=caja_cerrada');
			die();
		}

		$data['title'] = "Vender";
		$data['page_functions_js'] = ["functions_ventas.js", "functions_ventas_efectos.js"];
		// La pantalla anota de quién es un cobro sin confirmar, para retomarlo solo con el mismo usuario
		$data['usuario_id'] = (int) $usuarioId;
		$this->views->getView($this, "ventas", $data);
	}

	// Productos activos y cantidad de mesas, para armar la pantalla Vender
	public function getCatalogo()
	{
		echo json_encode([
			'productos' => $this->model->selectCatalogo(),
			'mesas' => $this->model->numeroMesas(),
		], JSON_UNESCAPED_UNICODE);
		die();
	}

	// Registra la venta completa en una sola petición.
	// El navegador solo dice QUÉ se pidió y CÓMO se paga: precios, total y cambio los calcula el servidor.
	public function registrarVentaCompleta()
	{
		require_once __DIR__ . '/../Models/CajaModel.php';

		$data = json_decode(file_get_contents("php://input"), true);
		if (!is_array($data)) {
			$this->responderVenta(false, 'No llegaron los datos de la venta.');
		}

		// Clave de cobro: un código al azar que el navegador le pone a cada cobro. Con ella,
		// si el mismo cobro llega dos veces, la venta se guarda una sola vez
		$claveCobro = $data['clave_cobro'] ?? '';
		if (!is_string($claveCobro) || !preg_match('/\A[a-f0-9]{32}\z/', $claveCobro)) {
			$this->responderVenta(false, 'La página está desactualizada. Recárgala (F5) y vuelve a cobrar.');
		}

		// Usuario y caja salen de la sesión, no de lo que mande el navegador
		$usuarioId = (int) $_SESSION['idUsuario']['id'];

		// ¿Este cobro ya se guardó? (la respuesta anterior no llegó y se volvió a enviar):
		// no se guarda ni se imprime otra vez; se responde con la venta que ya existe
		$anterior = $this->model->ventaPorClave($claveCobro, $usuarioId);
		if ($anterior) {
			$this->responderVenta(true, 'Esta venta ya estaba registrada.', array_merge(['repetida' => true], $this->datosVentaGuardada($anterior)));
		}

		$cajaAbierta = (new CajaModel())->obtenerCajaAbierta($usuarioId);
		if (!$cajaAbierta) {
			$this->responderVenta(false, 'Debes abrir caja antes de registrar ventas.', ['requiere_caja' => true]);
		}

		// Productos: se suman las cantidades si un producto llega repetido. "precio" es el que se veía en
		// la pantalla: no se usa para cobrar, solo para saber si la pantalla quedó con una carta vieja
		$cantidades = [];
		$vistos = [];
		foreach (($data['productos'] ?? []) as $item) {
			$idMenu = (int) ($item['menu_id'] ?? 0);
			$cantidad = (int) ($item['cantidad'] ?? 0);
			if ($idMenu <= 0 || $cantidad <= 0) {
				$this->responderVenta(false, 'Hay un producto con cantidad no válida.');
			}
			$visto = $item['precio'] ?? null;
			if ((!is_int($visto) && !is_float($visto)) || !is_finite($visto)) {
				$this->responderVenta(false, 'La página está desactualizada. Recárgala (F5) y vuelve a cobrar.');
			}
			$cantidades[$idMenu] = ($cantidades[$idMenu] ?? 0) + $cantidad;
			$vistos[$idMenu][] = (float) $visto;
		}
		if (empty($cantidades)) {
			$this->responderVenta(false, 'Agrega al menos un producto.');
		}

		// Precios desde la base: lo que diga el navegador sobre precios no se usa
		$productos = [];
		foreach ($this->model->selectProductosPorIds(array_keys($cantidades)) as $fila) {
			$productos[(int) $fila['id_menu']] = $fila;
		}

		// Si la carta cambió mientras la pantalla estaba abierta, no se cobra un total distinto del que se
		// veía: no se guarda nada y se responde qué cambió, con la carta de ahora
		$cambios = $this->cambiosDeLaCarta($vistos, $productos);
		if ($cambios) {
			$this->responderVenta(false, 'Cambió la carta: la venta no se guardó. Revisa el pedido y vuelve a cobrar.', [
				'carta_cambio' => true,
				'cambios' => $cambios,
				'productos' => $this->model->selectCatalogo(),
			]);
		}

		$lineas = [];
		$subtotal = 0;
		foreach ($cantidades as $idMenu => $cantidad) {
			if ($cantidad > 200) {
				$this->responderVenta(false, 'La cantidad de "' . $productos[$idMenu]['nombre_menu'] . '" es demasiado alta.');
			}
			$precio = (float) $productos[$idMenu]['precio_menu'];
			$importe = round($precio * $cantidad, 2);
			$lineas[] = ['menu_id' => $idMenu, 'cantidad' => $cantidad, 'precio_unitario' => $precio, 'subtotal' => $importe];
			$subtotal += $importe;
		}
		$subtotal = round($subtotal, 2);

		// Descuento opcional, en porcentaje
		$descuento = round((float) ($data['descuento'] ?? 0), 2);
		if ($descuento < 0 || $descuento > 100) {
			$this->responderVenta(false, 'El descuento debe estar entre 0 y 100 %.');
		}
		$total = $this->totalConDescuento($subtotal, $descuento);
		if ($total <= 0) {
			$this->responderVenta(false, 'El total de la venta no puede ser 0.');
		}

		// Tipo de pedido: es opcional. Si no se indica, la venta queda sin mesa ni "para llevar"
		$tipoPedido = null;
		$mesa = null;
		if (($data['tipo_pedido'] ?? '') === 'llevar') {
			$tipoPedido = 'llevar';
		} elseif (($data['tipo_pedido'] ?? '') === 'mesa') {
			$tipoPedido = 'mesa';
			$mesa = (int) ($data['mesa'] ?? 0);
			if ($mesa < 1 || $mesa > $this->model->numeroMesas()) {
				$this->responderVenta(false, 'Ese número de mesa no existe.');
			}
		}
		$nota = mb_substr(trim((string) ($data['nota'] ?? '')), 0, 120);

		// Forma de pago
		$metodo = $data['metodo_pago'] ?? 'efectivo';
		$recibido = round((float) ($data['efectivo_recibido'] ?? 0), 2);
		if ($metodo === 'qr') {
			$montoQr = $total;
			$montoEfectivo = 0;
			$recibido = 0;
		} elseif ($metodo === 'mixto') {
			$montoQr = round((float) ($data['monto_qr'] ?? 0), 2);
			if ($montoQr <= 0 || $montoQr >= $total) {
				$this->responderVenta(false, 'En pago mixto, el monto por QR debe ser mayor que 0 y menor que el total.');
			}
			$montoEfectivo = round($total - $montoQr, 2);
		} else {
			$metodo = 'efectivo';
			$montoQr = 0;
			$montoEfectivo = $total;
		}
		if ($recibido < $montoEfectivo) {
			$this->responderVenta(false, 'El efectivo recibido no alcanza: faltan ' . formatoBs($montoEfectivo - $recibido) . '.');
		}
		$cambio = round($recibido - $montoEfectivo, 2);

		try {
			$guardado = $this->model->guardarVentaCompleta([
				'usuario_id' => $usuarioId,
				'caja_id' => (int) $cajaAbierta['id_caja'],
				'total' => $total,
				'descuento' => $descuento,
				'tipo_pedido' => $tipoPedido,
				'mesa' => $mesa,
				'nota_pedido' => $nota !== '' ? $nota : null,
				'metodo_pago' => $metodo,
				'monto_efectivo' => $montoEfectivo,
				'monto_qr' => $montoQr,
				'efectivo_recibido' => $recibido,
				'cambio' => $cambio,
				'clave_cobro' => $claveCobro,
			], $lineas);
		} catch (\Throwable $e) {
			// La base no admite dos ventas con la misma clave (error 1062): si este mismo cobro llegó
			// dos veces casi a la vez, el otro envío ya lo guardó y se responde con esa venta
			if ($e instanceof \PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
				$anterior = $this->model->ventaPorClave($claveCobro, $usuarioId);
				if ($anterior) {
					$this->responderVenta(true, 'Esta venta ya estaba registrada.', array_merge(['repetida' => true], $this->datosVentaGuardada($anterior)));
				}
				error_log('Clave de cobro repetida que no es de este usuario: ' . $e->getMessage());
				$this->responderVenta(false, 'No se pudo guardar la venta. No se cobró nada: recarga la página (F5) y vuelve a cobrar.');
			}
			error_log('No se pudo guardar la venta: ' . $e->getMessage());
			$this->responderVenta(false, 'No se pudo guardar la venta. No se cobró nada: inténtalo de nuevo.');
		}

		// La caja se cerró mientras se cobraba (desde otra pestaña o navegador): no se guardó nada
		if (!empty($guardado['caja_cerrada'])) {
			$this->responderVenta(false, 'Tu caja se cerró mientras cobrabas (desde otra pestaña o navegador). No se cobró nada: abre la caja y vuelve a cobrar.');
		}

		// La venta ya está guardada: se suelta la sesión antes de imprimir. PHP atiende de una en una
		// las peticiones de una misma sesión; así, si la impresora se queda colgada, la pantalla
		// puede seguir preguntando (por ejemplo, si este cobro se guardó) sin esperar a la impresora
		session_write_close();

		// La impresión va después de guardar: si la impresora falla, la venta ya quedó registrada
		$impreso = true;
		if ((int) ($data['tickets'] ?? 1) === 2) {
			$impreso = $this->imprimirTicketDelCliente($guardado['id_ticket']) && $impreso;
		}
		$impreso = $this->imprimirComanda($guardado['id_ticket']) && $impreso;

		$this->responderVenta(true, 'Venta registrada.', [
			'id_venta' => $guardado['id_venta'],
			'numero_pedido' => $guardado['numero_pedido'],
			'subtotal' => $subtotal,
			'total' => $total,
			'cambio' => $cambio,
			'metodo_pago' => $metodo,
			'impreso' => $impreso,
		]);
	}

	// ¿Se guardó el cobro que lleva esta clave? La pantalla lo pregunta cuando un cobro quedó sin
	// respuesta, antes de dejar cobrar de nuevo. Solo lee, y solo mira las ventas del propio usuario
	public function getVentaPorClave($clave)
	{
		$clave = (string) $clave;
		if (!preg_match('/\A[a-f0-9]{32}\z/', $clave)) {
			$this->responderVenta(false, 'Clave de cobro no válida.');
		}
		$venta = $this->model->ventaPorClave($clave, (int) $_SESSION['idUsuario']['id']);
		if (!$venta) {
			$this->responderVenta(true, 'Ese cobro no se guardó.', ['guardada' => false]);
		}
		$this->responderVenta(true, 'Ese cobro sí se guardó.', array_merge(['guardada' => true], $this->datosVentaGuardada($venta)));
	}

	// La última venta del usuario en su caja abierta: la pantalla la muestra antes de reimprimir
	public function getUltimaVenta()
	{
		$venta = $this->ultimaVentaDelUsuario();
		if (!$venta) {
			$this->responderVenta(true, 'Todavía no hay ventas en esta caja.', ['hay' => false]);
		}
		$this->responderVenta(true, 'Última venta de esta caja.', [
			'hay' => true,
			'id_venta' => (int) $venta['id_venta'],
			'numero_pedido' => (int) $venta['numero_pedido'],
			'total' => (float) $venta['total_venta'],
			'hora' => date('H:i', strtotime($venta['fecha_venta'])),
			'tipo_pedido' => $venta['tipo_pedido'],
			'mesa' => $venta['mesa'] !== null ? (int) $venta['mesa'] : null,
		]);
	}

	// Vuelve a imprimir un papel de la última venta del usuario: el ticket del cliente o la comanda.
	// Sirve cuando la impresora falló o se quedó sin papel (la cajera no tiene la pantalla Tickets).
	// El papel sale marcado como COPIA, para que cocina no prepare el pedido dos veces
	public function reimprimirUltimoTicket()
	{
		$data = json_decode(file_get_contents("php://input"), true);
		$papel = is_array($data) ? ($data['papel'] ?? '') : '';
		if ($papel !== 'cliente' && $papel !== 'comanda') {
			$this->responderVenta(false, 'Elige qué reimprimir: el ticket del cliente o la comanda.');
		}

		$venta = $this->ultimaVentaDelUsuario();
		if (!$venta) {
			$this->responderVenta(false, 'Todavía no hay ventas en esta caja.');
		}
		// La pantalla dice qué pedido mostró: si mientras tanto la última venta cambió (se cobró otra
		// o se anuló esa), no se imprime un pedido distinto del que se vio
		// (comparación estricta: tiene que llegar ese número, no algo que se le parezca)
		if (($data['id_venta'] ?? null) !== (int) $venta['id_venta']) {
			$this->responderVenta(false, 'La última venta cambió. Vuelve a pulsar Reimprimir.');
		}

		// Igual que al cobrar: se suelta la sesión para que una impresora colgada no bloquee la pantalla
		session_write_close();
		$impreso = $papel === 'cliente'
			? $this->imprimirTicketDelCliente($venta['id_ticket'], true)
			: $this->imprimirComanda($venta['id_ticket'], true);
		if (!$impreso) {
			$this->responderVenta(false, 'No se pudo imprimir. Revisa la impresora.');
		}
		$this->responderVenta(true, 'Copia enviada a la impresora.', ['numero_pedido' => (int) $venta['numero_pedido']]);
	}

	// La última venta vigente del usuario en su caja abierta (false si no tiene caja abierta o no hay ventas)
	private function ultimaVentaDelUsuario()
	{
		require_once __DIR__ . '/../Models/CajaModel.php';
		$usuarioId = (int) $_SESSION['idUsuario']['id'];
		$caja = (new CajaModel())->obtenerCajaAbierta($usuarioId);
		if (!$caja) {
			return false;
		}
		return $this->model->ultimaVentaDeCaja($usuarioId, (int) $caja['id_caja']);
	}

	// Qué cambió entre lo que se veía en la pantalla y la carta de ahora, solo de los productos pedidos:
	// el precio que se veía ("antes") y el de ahora (null si ya no se vende). Los precios se comparan en centavos
	private function cambiosDeLaCarta(array $vistos, array $productos): array
	{
		$cambios = [];
		foreach ($vistos as $idMenu => $precios) {
			$producto = $productos[$idMenu] ?? null;
			$seVende = $producto !== null && (int) $producto['estado'] === 1;
			$ahora = $seVende ? (float) $producto['precio_menu'] : null;
			$distintos = array_filter($precios, fn($antes) => $ahora === null || round($antes * 100) !== round($ahora * 100));
			if ($distintos) {
				$cambios[] = ['menu_id' => $idMenu, 'nombre' => $producto['nombre_menu'] ?? '', 'antes' => reset($distintos), 'ahora' => $ahora];
			}
		}
		return $cambios;
	}

	// El total con el descuento, contado en centavos enteros. La pantalla hace la misma cuenta
	// (functions_ventas.js): así el total que se ve y el que se cobra son siempre el mismo, sin diferencias
	// de un centavo por los decimales. El medio centavo se redondea hacia arriba
	private function totalConDescuento(float $subtotal, float $descuento): float
	{
		$centavos = (int) round($subtotal * 100);
		$queda = 10000 - (int) round($descuento * 100);
		return intdiv($centavos * $queda + 5000, 10000) / 100;
	}

	// Lo que la pantalla necesita de una venta que ya está guardada: pedido, total, cambio y forma de pago
	private function datosVentaGuardada(array $venta)
	{
		return [
			'id_venta' => (int) $venta['id_venta'],
			'numero_pedido' => (int) $venta['numero_pedido'],
			'total' => (float) $venta['total_venta'],
			'cambio' => (float) $venta['cambio'],
			'metodo_pago' => $venta['metodo_pago'],
		];
	}

	private function responderVenta(bool $status, string $msg, array $extra = [])
	{
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
		die();
	}

	// La impresora de los tickets, la que se eligió en Configuración. Sin ninguna elegida no se imprime (la
	// venta ya quedó guardada): la pantalla avisa que el papel no salió
	private function conectorDeTickets(): WindowsPrintConnector
	{
		$nombre = Impresoras::deTickets();
		if ($nombre === '') {
			throw new \RuntimeException('no hay ninguna impresora elegida en Configuración');
		}
		return new WindowsPrintConnector($nombre);
	}

	// Lo que sale en el ticket del cliente además del nombre: sucursal, teléfono y dirección (Configuración)
	private function datosDelNegocio(): array
	{
		require_once __DIR__ . '/../Models/ConfiguracionModel.php';
		return (new ConfiguracionModel())->datosDelNegocio();
	}

	// ---------- Los papeles de la impresora térmica (Impresoras::COLUMNAS de ancho con la letra normal) ----------

	// Ajusta un texto a un ancho contando letras y no bytes ("ñ" ocupa una columna en el papel): lo rellena con
	// espacios (delante, si $derecha) o lo corta si no entra
	private function columna(string $texto, int $ancho, bool $derecha = false): string
	{
		$largo = mb_strlen($texto);
		if ($largo >= $ancho) {
			return mb_substr($texto, 0, $ancho);
		}
		$relleno = str_repeat(' ', $ancho - $largo);
		return $derecha ? $relleno . $texto : $texto . $relleno;
	}

	// Parte un texto en renglones de un ancho sin cortar palabras (solo se corta una palabra que no entra entera)
	private function renglones(string $texto, int $ancho): array
	{
		$lineas = [];
		$actual = '';
		foreach (preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
			while (mb_strlen($palabra) > $ancho) {
				if ($actual !== '') {
					$lineas[] = $actual;
					$actual = '';
				}
				$lineas[] = mb_substr($palabra, 0, $ancho);
				$palabra = mb_substr($palabra, $ancho);
			}
			if ($palabra === '') {
				continue;
			}
			if ($actual === '') {
				$actual = $palabra;
			} elseif (mb_strlen($actual) + 1 + mb_strlen($palabra) <= $ancho) {
				$actual .= ' ' . $palabra;
			} else {
				$lineas[] = $actual;
				$actual = $palabra;
			}
		}
		if ($actual !== '') {
			$lineas[] = $actual;
		}
		return $lineas;
	}

	// Un renglón del ancho del papel con el rótulo a la izquierda y el monto (o la mesa) a la derecha
	private function renglonConMonto(string $rotulo, string $monto): string
	{
		if ($monto === '') {
			return $rotulo . "\n";
		}
		return $this->columna($rotulo, Impresoras::COLUMNAS - mb_strlen($monto) - 1) . ' ' . $monto . "\n";
	}

	// Mesa o para llevar. Vacío si el pedido no lo indica (las ventas antiguas anotaban un nombre en lugar de la mesa)
	private function destinoPedido(array $venta): string
	{
		if ($venta['tipo_pedido'] === 'llevar') {
			return 'Para llevar';
		}
		if ($venta['tipo_pedido'] === 'mesa' && !empty($venta['mesa'])) {
			return 'Mesa ' . $venta['mesa'];
		}
		return !empty($venta['nombre_cliente']) ? 'Para: ' . $venta['nombre_cliente'] : '';
	}

	// Cómo pagó, para el ticket del cliente: un [rótulo, monto] por renglón
	private function renglonesDelPago(array $venta, float $total): array
	{
		$recibido = (float) $venta['efectivo_recibido'];
		$cambio = (float) $venta['cambio'];
		if ($venta['metodo_pago'] === 'qr') {
			return [['Pagado por QR', $total]];
		}
		if ($venta['metodo_pago'] === 'mixto') {
			return [['Por QR', (float) $venta['monto_qr']], ['Efectivo recibido', $recibido], ['Cambio', $cambio]];
		}
		// En efectivo (de las ventas antiguas sin forma de pago, solo si anotaron lo recibido)
		return $recibido > 0 ? [['Efectivo recibido', $recibido], ['Cambio', $cambio]] : [];
	}

	// Ticket del cliente (sale con "2 tickets"): el negocio, la fecha y la mesa, los productos al precio cobrado, el
	// descuento en Bs, el total y cómo pagó. Devuelve true si Windows recibió el papel. $esCopia: es una reimpresión
	private function imprimirTicketDelCliente($ticket_id, bool $esCopia = false)
	{
		set_error_handler(function ($severity, $message, $file, $line) {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		});

		try {
			$filas = $this->model->getTicketById($ticket_id);
			if (!$filas) {
				error_log('No se encontró el ticket ' . $ticket_id . ' para imprimir.');
				return false;
			}
			$venta = $filas[0];
			$negocio = $this->datosDelNegocio();
			$ancho = Impresoras::COLUMNAS;
			$raya = str_repeat('-', $ancho) . "\n";
			$papel = new Printer($this->conectorDeTickets());

			// Como en la versión 1: el papel retrocede 6 renglones antes de empezar
			$papel->feedReverse(6);

			// El nombre en grande, la sucursal y el teléfono (Configuración) y la marca de copia
			$papel->setJustification(Printer::JUSTIFY_CENTER);
			$papel->setEmphasis(true);
			$papel->setTextSize(2, 2);
			$papel->text("CHICKEN LINDO A LA LEÑA\n");
			$papel->setTextSize(1, 1);
			foreach ($this->renglones($negocio['sucursal'], $ancho) as $renglon) {
				$papel->text($renglon . "\n");
			}
			if ($negocio['telefono'] !== '') {
				$papel->text('Pedidos: ' . $negocio['telefono'] . "\n");
			}
			if ($esCopia) {
				// Reimpresión: se marca para que no pase por un ticket nuevo
				$papel->text("*** COPIA ***\n");
			}
			$papel->setEmphasis(false);
			$papel->text("\n");

			// La fecha y la mesa; después los productos en columnas fijas: cantidad, nombre (si no entra, sigue
			// abajo), precio cobrado e importe
			$papel->setJustification(Printer::JUSTIFY_LEFT);
			$papel->text($this->renglonConMonto(formatoFecha($venta['fecha_venta']), $this->destinoPedido($venta)));
			$papel->text($raya);
			$papel->text($this->columna('Cant', 5) . $this->columna('Producto', 24) . ' ' . $this->columna('Precio', 8, true) . ' '
				. $this->columna('Importe', 9, true) . "\n");
			$suma = 0.0;
			foreach ($filas as $item) {
				$nombre = $this->renglones((string) $item['nombre_menu'], 24) ?: [''];
				$suma += (float) $item['subtotal'];
				$papel->text($this->columna((string) $item['cantidad'], 3, true) . '  ' . $this->columna($nombre[0], 24) . ' '
					. $this->columna(formatoNumero((float) ($item['precio_unitario'] ?? $item['precio_menu'])), 8, true) . ' '
					. $this->columna(formatoNumero((float) $item['subtotal']), 9, true) . "\n");
				foreach (array_slice($nombre, 1) as $resto) {
					$papel->text('     ' . $resto . "\n");
				}
			}
			$papel->text($raya);

			// El descuento en Bs (lo que sumaban los productos menos lo cobrado), el total y cómo pagó
			$total = (float) $venta['total'];
			if ((float) $venta['descuento'] > 0) {
				$porcentaje = rtrim(rtrim(number_format((float) $venta['descuento'], 2), '0'), '.');
				$papel->text($this->renglonConMonto('Subtotal', formatoBs($suma)));
				$papel->text($this->renglonConMonto('Descuento ' . $porcentaje . ' %', '-' . formatoBs($suma - $total)));
			}
			$papel->setEmphasis(true);
			$papel->setTextSize(1, 2);
			$papel->text($this->renglonConMonto('TOTAL', formatoBs($total)));
			$papel->setTextSize(1, 1);
			$papel->setEmphasis(false);
			foreach ($this->renglonesDelPago($venta, $total) as [$rotulo, $monto]) {
				$papel->text($this->renglonConMonto($rotulo, formatoBs($monto)));
			}

			// El número del pedido en grande, la dirección y el saludo
			$papel->text("\n");
			$papel->setJustification(Printer::JUSTIFY_CENTER);
			$papel->setTextSize(2, 2);
			$papel->text('TICKET: #' . $venta['numero_pedido'] . "\n");
			$papel->setTextSize(1, 1);
			foreach ($this->renglones($negocio['direccion'], $ancho) as $renglon) {
				$papel->text($renglon . "\n");
			}
			$papel->text("¡Gracias por su compra!\n");

			$papel->cut();
			$papel->close();
			return true;
		} catch (\Throwable $e) {
			error_log('No se pudo imprimir el ticket ' . $ticket_id . ': ' . $e->getMessage());
		} finally {
			restore_error_handler();
		}
		return false;
	}

	// Comanda de cocina (sale con cada cobro): la mesa en grande, la hora, la nota y los productos en letra alta,
	// sin precios. Devuelve true si Windows recibió el papel. $esCopia: es una reimpresión
	private function imprimirComanda($ticket_id, bool $esCopia = false)
	{
		set_error_handler(function ($severity, $message, $file, $line) {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		});

		try {
			$filas = $this->model->getTicketById($ticket_id);
			if (!$filas) {
				error_log('No se encontró el ticket ' . $ticket_id . ' para imprimir.');
				return false;
			}
			$venta = $filas[0];
			$ancho = Impresoras::COLUMNAS;
			$papel = new Printer($this->conectorDeTickets());

			// Arriba y en grande: la marca de copia (cocina tiene que ver que no es un pedido nuevo) y la mesa
			$papel->setJustification(Printer::JUSTIFY_CENTER);
			$papel->setEmphasis(true);
			$papel->setTextSize(2, 2);
			if ($esCopia) {
				$papel->text("*** COPIA ***\n");
			}
			$destino = $this->destinoPedido($venta);
			if ($destino !== '') {
				$papel->text(mb_strtoupper($destino) . "\n");
			}
			// La hora del pedido (lo último de "05/12/2026 23:34") y la nota, sin cortar palabras
			$papel->setTextSize(1, 1);
			$papel->text('Hora ' . mb_substr(formatoFecha($venta['fecha_venta']), -5) . "\n");
			if (!empty($venta['nota_pedido'])) {
				foreach ($this->renglones('NOTA: ' . $venta['nota_pedido'], $ancho) as $renglon) {
					$papel->text($renglon . "\n");
				}
			}
			$papel->setEmphasis(false);
			$papel->text("\n");

			// Cantidad y producto en letra alta, para leerlos de lejos
			$papel->setJustification(Printer::JUSTIFY_LEFT);
			$papel->setTextSize(1, 2);
			foreach ($filas as $item) {
				$papel->text($this->columna((string) $item['cantidad'], 3, true) . '  ' . $item['nombre_menu'] . "\n");
			}
			$papel->setTextSize(1, 1);
			$papel->text(str_repeat('-', $ancho) . "\n");

			// El número del pedido en grande: el mismo que el del ticket del cliente
			$papel->setJustification(Printer::JUSTIFY_CENTER);
			$papel->setTextSize(2, 2);
			$papel->text('TICKET: #' . $venta['numero_pedido'] . "\n");

			$papel->cut();
			$papel->close();
			return true;
		} catch (\Throwable $e) {
			error_log('No se pudo imprimir la comanda ' . $ticket_id . ': ' . $e->getMessage());
		} finally {
			restore_error_handler();
		}
		return false;
	}
}
