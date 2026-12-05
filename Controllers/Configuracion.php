<?php
// Ajustes del negocio y de esta instalación: las mesas, la tolerancia de la caja, los días que tarda en llegar el
// pollo pedido, los datos del negocio que salen en el ticket y en los PDF, y la impresora de los tickets. Solo el
// administrador puede verlos y cambiarlos
class Configuracion extends Controllers
{
    public $views;
    public $model;

    // Tope de mesas: evita que un error de tipeo llene la pantalla Vender de botones
    const MAX_MESAS = 60;
    // Tope de la tolerancia de la caja: más que esto ya no es un control
    const MAX_TOLERANCIA = 1000;
    // Días que puede tardar en llegar el pollo pedido: el pronóstico mira 7 días adelante, y el pedido tiene que
    // llegar dentro de ellos para saber cuánto pedir
    const MAX_DIAS_PEDIDO = 5;
    // Los datos del negocio: cómo se llaman en la pantalla y cuántas letras entran (una o dos líneas del ticket)
    const DATOS_NEGOCIO = [
        'negocio_sucursal' => ['La sucursal', 40],
        'negocio_direccion' => ['La dirección', 80],
        'negocio_telefono' => ['El teléfono', 20],
    ];
    // Segundos que se espera, después de mandar la hoja de prueba, para mirar si quedó trabada en la cola
    const ESPERA_PRUEBA = 3;

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }

    public function configuracion()
    {
        $data['title'] = "Configuración";
        $data['page_functions_js'] = "functions_configuracion.js";
        $data['numero_mesas'] = (int) $this->model->leerValor('numero_mesas', '15');
        $data['max_mesas'] = self::MAX_MESAS;
        $data['tolerancia_caja'] = $this->model->leerValor('tolerancia_caja', '5.00');
        $data['dias_pedido'] = (int) $this->model->leerValor('pollo_dias_pedido', '2');
        $data['max_dias_pedido'] = self::MAX_DIAS_PEDIDO;
        $data['negocio'] = $this->model->datosDelNegocio();
        $data['largos'] = array_map(fn($dato) => $dato[1], self::DATOS_NEGOCIO);
        // La impresora que se usa hoy; la lista de Windows la pide la pantalla aparte (tarda un segundo)
        $data['impresora'] = Impresoras::deTickets();
        $horas = $this->model->horasDeLaBase();
        $data['problema_hora'] = problemaDeHora($horas['ahora'], $horas['ultima_venta']);
        $this->views->getView($this, "configuracion", $data);
    }

    public function guardarConfiguracion()
    {
        $texto = trim((string) ($_POST['numero_mesas'] ?? ''));
        // Solo dígitos: no se aceptan decimales, negativos ni letras
        if (!ctype_digit($texto) || (int) $texto < 1 || (int) $texto > self::MAX_MESAS) {
            $this->responder(false, 'La cantidad de mesas debe ser un número entre 1 y ' . self::MAX_MESAS . '.');
        }

        // La tolerancia de la caja: en Bs, con punto o con coma y dos decimales como máximo
        $tolerancia = str_replace(',', '.', trim((string) ($_POST['tolerancia_caja'] ?? '')));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $tolerancia) || (float) $tolerancia > self::MAX_TOLERANCIA) {
            $this->responder(false, 'La tolerancia de la caja debe ser un monto entre 0 y ' . self::MAX_TOLERANCIA . ' Bs, por ejemplo 5.00.');
        }
        $valores = ['numero_mesas' => (string) (int) $texto, 'tolerancia_caja' => number_format((float) $tolerancia, 2, '.', '')];

        // Los días que tarda en llegar el pollo pedido; si no llegan (una página abierta antes de este cambio),
        // quedan como estaban
        $diasPedido = null;
        if (array_key_exists('pollo_dias_pedido', $_POST)) {
            $diasPedido = is_string($_POST['pollo_dias_pedido']) ? trim($_POST['pollo_dias_pedido']) : '';
            if (!ctype_digit($diasPedido) || (int) $diasPedido < 1 || (int) $diasPedido > self::MAX_DIAS_PEDIDO) {
                $this->responder(false, 'Los días que tarda en llegar el pollo deben ser un número entre 1 y ' . self::MAX_DIAS_PEDIDO . '.');
            }
            $valores['pollo_dias_pedido'] = (string) (int) $diasPedido;
        }

        // Los datos del negocio y la impresora son opcionales; si no llegan (una página abierta antes de este
        // cambio), quedan como estaban
        foreach (self::DATOS_NEGOCIO as $clave => [$nombre, $largo]) {
            if (array_key_exists($clave, $_POST)) {
                $valores[$clave] = $this->datoDelNegocio($clave, $nombre, $largo);
            }
        }
        if (array_key_exists('impresora', $_POST)) {
            $impresora = is_string($_POST['impresora']) ? trim($_POST['impresora']) : null;
            if ($impresora === null || ($impresora !== '' && !Impresoras::nombreValido($impresora))) {
                $this->responder(false, 'Elige la impresora de la lista.');
            }
            $valores['impresora'] = $impresora;
        }

        // Todo junto: o se guarda todo, o nada
        try {
            $this->model->transaccion(function () use ($valores) {
                foreach ($valores as $clave => $valor) {
                    $this->model->guardarValor($clave, $valor);
                }
            });
        } catch (\Throwable $e) {
            error_log('No se pudo guardar la configuración: ' . $e->getMessage());
            $this->responder(false, 'No se pudo guardar la configuración. No cambió nada: inténtalo de nuevo.');
        }
        $this->responder(true, 'Vender muestra ' . (int) $texto . ' mesas y la caja acepta hasta '
            . formatoBs((float) $tolerancia) . ' de diferencia sin revisar.'
            . ($diasPedido !== null ? ' Inicio avisa que hay que pedir pollo con ' . ((int) $diasPedido === 1 ? '1 día' : (int) $diasPedido . ' días') . ' de anticipación.' : ''));
    }

    // Las impresoras instaladas en Windows, para elegir la de los tickets. Tarda alrededor de un segundo
    public function getImpresoras()
    {
        // Mientras Windows responde, las demás pantallas de esta sesión siguen andando
        session_write_close();
        $lista = Impresoras::lista();
        if ($lista === null) {
            $this->responder(false, 'No se pudo preguntar a Windows por las impresoras. Inténtalo de nuevo.');
        }
        $this->responder(true, '', ['impresoras' => $lista]);
    }

    // Imprime una hoja de prueba en la impresora elegida en la lista (aunque todavía no se haya guardado) y,
    // unos segundos después, mira si quedó esperando en la cola de Windows: así se sabe si de verdad salió
    public function probarImpresora()
    {
        $nombre = $this->impresoraPedida();
        $negocio = $this->model->datosDelNegocio();
        session_write_close();
        $motivo = Impresoras::imprimirPrueba($nombre, $negocio);
        if ($motivo !== '') {
            $this->responder(false, $motivo);
        }
        sleep(self::ESPERA_PRUEBA);
        $impresora = Impresoras::buscar(Impresoras::lista() ?? [], $nombre);
        $enCola = $impresora['en_cola'] ?? 0;
        if ($enCola > 0) {
            $this->responder(true, 'Windows recibió la prueba, pero sigue esperando en su cola ('
                . ($enCola === 1 ? '1 papel' : "$enCola papeles") . ' en espera): la impresora no los está recibiendo. '
                . 'Revisa que esté encendida, con papel y conectada.', ['atascada' => true, 'en_cola' => $enCola]);
        }
        $this->responder(true, 'Windows la mandó a la impresora. Revisa que haya salido el papel "PRUEBA DE IMPRESORA" '
            . 'y que las letras con tilde se lean bien.', ['atascada' => false, 'en_cola' => 0]);
    }

    // Cancela los papeles que esperan en la cola de la impresora elegida (si estuvo apagada, al volver saldrían
    // todos juntos, y en cocina parecerían pedidos nuevos)
    public function eliminarColaImpresora()
    {
        $nombre = $this->impresoraPedida();
        session_write_close();
        $cancelados = Impresoras::vaciarCola($nombre);
        if ($cancelados === null) {
            $this->responder(false, 'No se pudieron cancelar: Windows no lo permitió o la impresora ya no está. '
                . 'También se puede hacer desde Windows, en la cola de la impresora.');
        }
        $this->responder(true, $cancelados === 0 ? 'No había papeles esperando.'
            : ($cancelados === 1 ? 'Se canceló 1 papel: ya no va a salir.' : "Se cancelaron $cancelados papeles: ya no van a salir."),
            ['cancelados' => $cancelados]);
    }

    // Un dato del negocio, sin espacios de más; corta la petición si no sirve
    private function datoDelNegocio(string $clave, string $nombre, int $largo): string
    {
        if (!is_string($_POST[$clave])) {
            $this->responder(false, 'La página está desactualizada. Recárgala (F5) e inténtalo de nuevo.');
        }
        $limpio = preg_replace('/\s+/u', ' ', $_POST[$clave]);
        if ($limpio === null) {
            $this->responder(false, "$nombre tiene letras que no se pueden guardar. Escríbela de nuevo.");
        }
        $texto = trim($limpio);
        if (mb_strlen($texto) > $largo) {
            $this->responder(false, "$nombre puede tener hasta $largo letras.");
        }
        if (preg_match('/[<>]/', $texto)) {
            $this->responder(false, "$nombre no puede llevar los signos < ni >.");
        }
        if ($clave === 'negocio_telefono' && $texto !== '' && !preg_match('/^\+?\d[\d -]{4,18}$/', $texto)) {
            $this->responder(false, 'El teléfono lleva solo números (puede llevar espacios o guiones), por ejemplo 68461425.');
        }
        return $texto;
    }

    // La impresora que mandó la pantalla para probarla o vaciar su cola; corta la petición si no sirve
    private function impresoraPedida(): string
    {
        $nombre = is_string($_POST['impresora'] ?? null) ? trim($_POST['impresora']) : '';
        if (!Impresoras::nombreValido($nombre)) {
            $this->responder(false, 'Elige una impresora de la lista.');
        }
        return $nombre;
    }

    private function responder(bool $status, string $msg, array $extra = [])
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        die();
    }
}
