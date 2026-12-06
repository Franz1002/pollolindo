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
			$impreso = $this->imprimirTicket($guardado['id_ticket']) && $impreso;
		}
		$impreso = $this->imprimirTicketDoble($guardado['id_ticket']) && $impreso;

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
			? $this->imprimirTicket($venta['id_ticket'], true)
			: $this->imprimirTicketDoble($venta['id_ticket'], true);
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

	// Ticket del cliente. Devuelve true si se pudo imprimir

	private function imprimirTicket($ticket_id, bool $esCopia = false)
	{
		set_error_handler(function ($severity, $message, $file, $line) {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		});

		try {
			$ticket_details = $this->model->getTicketById($ticket_id);

			if ($ticket_details) {
				$negocio = $this->datosDelNegocio();
				$printer = $this->conectorDeTickets();
				$escpos = new Printer($printer);

				// Encabezado
				$escpos->feedReverse(6); // Mueve el papel hacia arriba 3 unidades

				$escpos->setTextSize(2, 2);
				$escpos->setJustification(Printer::JUSTIFY_CENTER); //Centrar el texto
				$escpos->setEmphasis(true);
				$escpos->text("CHICKEN LINDO A LA LEÑA" . "\n");
				$escpos->setTextSize(1, 1);

				// La sucursal y el teléfono los escribe el dueño en Configuración
				if ($negocio['sucursal'] !== '') {
					$escpos->text($negocio['sucursal'] . "\n");
				}
				if ($negocio['telefono'] !== '') {
					$escpos->text("Pedidos: " . $negocio['telefono'] . "\n");
				}
				if ($esCopia) {
					// Reimpresión: se marca para que no pase por un ticket nuevo
					$escpos->text("*** COPIA ***\n");
				}
				$escpos->setTextSize(1, 1);


				$escpos->setEmphasis(false); // Desactivar negrilla

				// Fecha y Cliente
				$escpos->setTextSize(1, 1);

				$escpos->setJustification(Printer::JUSTIFY_LEFT); //Alinear a la izquierda (por defecto)
				$escpos->text($ticket_details[0]['fecha_venta'] . "\n\n");

				// Tabla de productos
				$escpos->setJustification(Printer::JUSTIFY_RIGHT);	//Alinear a la derecha
				$escpos->text("Cant.    Descripción       Precio      Subtotal\n");
				$escpos->text("-----------------------------------------------\n");
				foreach ($ticket_details as $item) {
					$escpos->text(
						str_pad($item['cantidad'], 3) . "   " .
						str_pad($item['nombre_menu'], 18) . "   " .
						str_pad($item['precio_unitario'] ?? $item['precio_menu'], 5) . "        " .
						str_pad($item['subtotal'], 5) . "\n"
					);
				}

				// Total, efectivo y cambio

				$escpos->setJustification(Printer::JUSTIFY_RIGHT);	//Alinear a la derecha
				if ((float) $ticket_details[0]['descuento'] > 0) {
					$escpos->text("Descuento: " . rtrim(rtrim(number_format($ticket_details[0]['descuento'], 2), "0"), ".") . " %\n");
				}
				$escpos->setEmphasis(true);
				$escpos->text("MONTO A PAGAR: " . number_format($ticket_details[0]['total'], 2) . "\n");
				$escpos->setEmphasis(false);

				// Pedido y Usuario
				$escpos->setJustification(Printer::JUSTIFY_CENTER); //Centrar el texto
				$escpos->setTextSize(2, 2);
				$escpos->text("TICKET: " . "#" . $ticket_details[0]['numero_pedido'] . "\n");
				$escpos->setTextSize(1, 1);
				if ($negocio['direccion'] !== '') {
					$escpos->text($negocio['direccion'] . "\n");
				}

				// Finalizar
				$escpos->text("  ¡Gracias por su compra!  \n");

				$escpos->cut();
				$escpos->close();
				return true;
			} else {
				error_log('No se encontró el ticket ' . $ticket_id . ' para imprimir.');
			}
		} catch (\Throwable $e) {
			error_log('No se pudo imprimir el ticket ' . $ticket_id . ': ' . $e->getMessage());
		} finally {
			restore_error_handler();
		}
		return false;
	}

	// Primera línea de la comanda: mesa o para llevar. Vacío si el pedido no lo indica
	private function destinoPedido(array $ticket)
	{
		if ($ticket['tipo_pedido'] === 'llevar') {
			return 'PARA LLEVAR';
		}
		if ($ticket['tipo_pedido'] === 'mesa' && !empty($ticket['mesa'])) {
			return 'MESA ' . $ticket['mesa'];
		}
		// Ventas antiguas: se anotaba un nombre en lugar de la mesa
		return !empty($ticket['nombre_cliente']) ? 'PARA: ' . $ticket['nombre_cliente'] : '';
	}

	// Comanda de cocina. Devuelve true si se pudo imprimir. $esCopia: es una reimpresión
	private function imprimirTicketDoble($ticket_id, bool $esCopia = false)
	{
		set_error_handler(function ($severity, $message, $file, $line) {
			throw new \ErrorException($message, 0, $severity, $file, $line);
		});

		try {
			$ticket_details = $this->model->getTicketById($ticket_id);

			if ($ticket_details) {
				$printer = $this->conectorDeTickets();
				$escpos = new Printer($printer);

				$escpos->setJustification(Printer::JUSTIFY_CENTER); //Centrar el texto
				$escpos->setEmphasis(true);
				if ($esCopia) {
					// Reimpresión: cocina tiene que ver que no es un pedido nuevo
					$escpos->setTextSize(2, 2);
					$escpos->text("*** COPIA ***\n");
					$escpos->setTextSize(1, 1);
				}
				$destino = $this->destinoPedido($ticket_details[0]);
				if ($destino !== '') {
					$escpos->text($destino . "\n");
				}
				if (!empty($ticket_details[0]['nota_pedido'])) {
					$escpos->text("NOTA: " . $ticket_details[0]['nota_pedido'] . "\n");
				}
				$escpos->text("\n");
				$escpos->setTextSize(1, 1);

				// Tabla de productos
				$escpos->setTextSize(1, 1);

				foreach ($ticket_details as $item) {
					$escpos->text(
						str_pad($item['cantidad'], 3) . "   " .
						str_pad($item['nombre_menu'], 18) . "              " .
						str_pad($item['subtotal'], 5) . "\n"
					);
				}

				// Total, efectivo y cambio
				$escpos->setJustification(Printer::JUSTIFY_RIGHT);	//Alinear a la derecha
				$escpos->setEmphasis(true);
				$escpos->setEmphasis(false);

				// ticket y Usuario
				$escpos->setJustification(Printer::JUSTIFY_CENTER); //Centrar el texto
				$escpos->setTextSize(2, 2);
				$escpos->text("TICKET: " . $ticket_details[0]['numero_pedido'] . "\n");

				$escpos->cut();
				$escpos->close();
				return true;
			} else {
				error_log('No se encontró el ticket ' . $ticket_id . ' para imprimir.');
			}
		} catch (\Throwable $e) {
			error_log('No se pudo imprimir el ticket ' . $ticket_id . ': ' . $e->getMessage());
		} finally {
			restore_error_handler();
		}
		return false;
	}
}





