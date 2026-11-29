<?php

require __DIR__ . '/../vendor/autoload.php';

use Fpdf\FPDF;  // Corregir el espacio de nombres aquí

class Reportes extends Controllers
{
    public $views;
    public $model;

    // Un período de ventas no puede pasar de un año
    private const MAX_DIAS = 366;

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }


    public function rventas()
    {
        $data['title'] = "Reportes";
        $data['page_functions_js'] = "functions_reportes.js";
        // La pantalla abre con las ventas de este mes: del día 1 a hoy, según el reloj de la base
        $hoy = $this->model->hoy();
        $data['hoy'] = $hoy;
        $data['ventas'] = $this->ventasDelPeriodo(substr($hoy, 0, 8) . '01', $hoy);
        // Las últimas cajas, para ver el arqueo de cada una
        $data['cajas'] = $this->model->ultimasCajas(30);
        $this->views->getView($this, "rventas", $data);
    }

    // Las ventas entre dos días, los dos incluidos (?desde=AAAA-MM-DD&hasta=AAAA-MM-DD)
    public function getVentas()
    {
        $desde = $this->leerFecha($_GET['desde'] ?? '');
        $hasta = $this->leerFecha($_GET['hasta'] ?? '');
        if ($desde === null || $hasta === null) {
            $this->responder(false, 'Elige las dos fechas del período.');
        }
        if ($hasta < $desde) {
            $this->responder(false, 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".');
        }
        if ($desde->diff($hasta)->days >= self::MAX_DIAS) {
            $this->responder(false, 'Elige un período de un año como máximo.');
        }
        $this->responder(true, '', $this->ventasDelPeriodo($desde->format('Y-m-d'), $hasta->format('Y-m-d')));
    }

    // Todo lo que la pantalla muestra de un período: los números, lo vendido por producto y lo vendido
    // por día. Solo datos: la pantalla les da el formato
    private function ventasDelPeriodo(string $desde, string $hasta): array
    {
        $resumen = $this->model->resumenEntreFechas($desde, $hasta);
        $productos = [];
        foreach ($this->model->productosEntreFechas($desde, $hasta) as $fila) {
            $productos[] = [
                'producto' => (string) $fila['nombre_menu'],
                'categoria' => (string) $fila['nombre_categoria'],
                'precio' => (float) $fila['precio'],
                'cantidad' => (int) $fila['cantidad'],
                'total' => (float) $fila['subtotal'],
            ];
        }
        $dias = [];
        foreach ($this->model->diasEntreFechas($desde, $hasta) as $fila) {
            $dias[] = [
                'fecha' => (string) $fila['dia'],
                'ventas' => (int) $fila['ventas'],
                'efectivo' => (float) $fila['efectivo'],
                'qr' => (float) $fila['qr'],
                'vendido' => (float) $fila['vendido'],
            ];
        }
        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'resumen' => [
                'ventas' => (int) $resumen['ventas'],
                'vendido' => (float) $resumen['vendido'],
                'efectivo' => (float) $resumen['efectivo'],
                'qr' => (float) $resumen['qr'],
                'descuentos' => (float) $this->model->descuentosEntreFechas($desde, $hasta)['monto'],
                'anuladas' => (int) $resumen['anuladas'],
                'monto_anulado' => (float) $resumen['monto_anulado'],
            ],
            'productos' => $productos,
            'dias' => $dias,
        ];
    }

    // Una fecha escrita como AAAA-MM-DD y que exista en el calendario; si no, null
    private function leerFecha($texto): ?DateTime
    {
        $fecha = is_string($texto) ? DateTime::createFromFormat('!Y-m-d', $texto) : false;
        return ($fecha && $fecha->format('Y-m-d') === $texto) ? $fecha : null;
    }

    private function responder(bool $status, string $msg, array $extra = [])
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['status' => $status, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE);
        die();
    }

    // Arqueo de una caja en PDF: si sigue abierta sale como parcial; si se cerró, con su cuadre
    public function arqueoCaja($idCaja)
    {
        $idCaja = intval($idCaja);
        $caja = $idCaja > 0 ? $this->model->cajaParaArqueo($idCaja) : false;
        if (!$caja) {
            header('Content-Type: text/plain; charset=utf-8');
            die('Esa caja no existe.');
        }
        require_once __DIR__ . '/../Models/CajaModel.php';
        require_once __DIR__ . '/../Models/ConfiguracionModel.php';
        require_once __DIR__ . '/../Libraries/Pdf/ArqueoPdf.php';

        // Los montos salen de la misma consulta que usa el cierre de caja
        $resumen = (new CajaModel())->resumenVentasCaja($idCaja);
        $anuladas = $this->model->anuladasDeCaja($idCaja);
        $productos = $this->model->productosDeCaja($idCaja);
        $abierta = $caja['estado'] !== 'cerrada';

        // Datos del negocio para el encabezado (los escribe el dueño en Configuración)
        $config = new ConfiguracionModel();
        $telefono = $config->leerValor('negocio_telefono');
        $detalleNegocio = implode(' · ', array_filter([
            $config->leerValor('negocio_sucursal'),
            $config->leerValor('negocio_direccion'),
            $telefono !== '' ? 'Tel. ' . $telefono : '',
        ]));

        $pdf = new ArqueoPdf('P', 'mm', 'Letter');
        $pdf->generar([
            'numero' => $idCaja,
            'negocio' => 'Chicken Lindo a la Leña',
            'detalle_negocio' => $detalleNegocio,
            'logo' => __DIR__ . '/../Assets/images/logo_documentos.jpg',
            'abierta' => $abierta,
            'apertura' => $caja['fecha_apertura'],
            'abrio' => $caja['abrio'] ?? '-',
            'cierre' => $caja['fecha_cierre'],
            'cerro' => $caja['cerro'] ?? '-',
            'emitido' => date('Y-m-d H:i:s'),
            'emitido_por' => trim(($_SESSION['idUsuario']['nombre'] ?? '') . ' ' . ($_SESSION['idUsuario']['apellido'] ?? '')),
            'ventas' => (int) $resumen['cantidad_tickets'],
            'total' => (float) $resumen['total_ventas'],
            'efectivo' => (float) $resumen['total_efectivo'],
            'qr' => (float) $resumen['total_qr'],
            // Lo esperado, lo contado y la diferencia son los que quedaron guardados al cerrar
            'esperado' => $abierta ? null : (float) $caja['efectivo_esperado'],
            'contado' => $abierta ? null : (float) $caja['efectivo_declarado'],
            'diferencia' => $abierta ? null : (float) $caja['diferencia'],
            'revisar' => !$abierta && (int) $caja['es_anomalia'] === 1,
            'anuladas' => $anuladas,
            'descuentos' => $this->model->descuentosDeCaja($idCaja),
            'productos' => $productos,
            'codigo' => $abierta ? '' : $this->codigoDeVerificacion($caja, $resumen, $anuladas, $productos),
        ]);
        $pdf->Output('I', sprintf('arqueo_caja_%06d.pdf', $idCaja));
        die();
    }

    // Huella de una caja cerrada: si después cambia algún dato de esa caja, el código del papel ya no coincide
    private function codigoDeVerificacion(array $caja, array $resumen, array $anuladas, array $productos): string
    {
        $partes = [
            $caja['id_caja'], $caja['fecha_apertura'], $caja['fecha_cierre'],
            $caja['efectivo_esperado'], $caja['efectivo_declarado'], $caja['diferencia'],
            $resumen['cantidad_tickets'], $resumen['total_ventas'], $resumen['total_efectivo'], $resumen['total_qr'],
            count($anuladas), number_format(array_sum(array_column($anuladas, 'total_venta')), 2, '.', ''),
            number_format(array_sum(array_column($productos, 'subtotal')), 2, '.', ''),
        ];
        return strtoupper(implode('-', str_split(substr(hash('sha256', implode('|', $partes)), 0, 12), 4)));
    }

    public function reporteArqueoMensual()
    {

        $fechaInicio = $_POST['fechaInicio'] . ' 00:00:00';
        $fechaFin = $_POST['fechaFin'] . ' 23:59:59';

        $ventas = $this->model->getVentasArqueoMensual($fechaInicio, $fechaFin);

        if (empty($ventas)) {
            die("No se encontraron ventas para el rango de fechas especificado.");
        }

        $pdf = new FPDF('P', 'mm', 'Letter');
        $pdf->AddPage();

        $dia = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];
        $mes = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $fecha = getdate();
        $fecha_formateada = ucfirst($dia[$fecha['wday']]) . ' ' . $fecha['mday'] . ' de ' . $mes[$fecha['mon']] . ' de ' . $fecha['year'] . ' ' . date('H:i:s');
        $pdf->Image(__DIR__ . '/../Assets/images/opacidadPollo.png', 10, 10, 195.9, 259.4);

        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 10, 'Reporte de Arqueo del ' . $_POST['fechaInicio'] . ' al ' . $_POST['fechaFin'], 0, 1, 'C');
        $pdf->Ln(5);
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(20);
        $pdf->Cell(0, 10, 'Fecha emitido: ' . $fecha_formateada, 0, 1, 'L');

        $bebidas = ['coca', 'fanta', 'sprite', 'del valle', 'vaso', 'jarra', 'jugo', 'refresco', 'agua'];
        $combos = ['combo'];
        $menus = [];
        $refrescos = [];
        $otros = [];
        $descuento = null;
        $totalVenta = null;

        foreach ($ventas as $venta) {
            $nombre = strtolower($venta['menu']);
            if ($nombre === 'descuento') {
                $descuento = $venta;
            } elseif ($nombre === 'total') {
                $totalVenta = $venta;
            } elseif (array_filter($bebidas, fn($b) => strpos($nombre, $b) !== false)) {
                $refrescos[] = $venta;
            } elseif (array_filter($combos, fn($c) => strpos($nombre, $c) !== false)) {
                $otros[] = $venta;
            } else {
                $menus[] = $venta;
            }
        }

        function imprimirTablaMensual($pdf, $titulo, $items)
        {
            $pdf->Ln(8);
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(0, 10, $titulo, 0, 1, 'L');
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(20);
            $pdf->Cell(30, 8, 'Cantidad', 1, 0, 'C');
            $pdf->Cell(60, 8, 'Producto', 1, 0, 'C');
            $pdf->Cell(30, 8, 'Precio', 1, 0, 'C');
            $pdf->Cell(30, 8, 'Subtotal', 1, 1, 'C');
            $pdf->SetFont('Arial', '', 11);
            $total = 0;
            foreach ($items as $item) {
                $pdf->Cell(20);
                $pdf->Cell(30, 8, $item['cantidad_total'], 1, 0, 'C');
                $pdf->Cell(60, 8, $item['menu'], 1, 0, 'L');
                $pdf->Cell(30, 8, number_format($item['precio_unitario'], 2) . ' Bs.', 1, 0, 'C');
                $pdf->Cell(30, 8, number_format($item['subtotal'], 2) . ' Bs.', 1, 1, 'C');
                $total += floatval($item['subtotal']);
            }
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(20);
            $pdf->Cell(120, 8, 'TOTAL ' . strtoupper($titulo), 1, 0, 'R');
            $pdf->Cell(30, 8, number_format($total, 2) . ' Bs.', 1, 1, 'C');
        }

        imprimirTablaMensual($pdf, 'MENUS', $menus);
        imprimirTablaMensual($pdf, 'REFRESCOS', $refrescos);
        if (!empty($otros)) imprimirTablaMensual($pdf, 'COMBOS U OTROS', $otros);

        // Descuento
        if ($descuento) {
            $pdf->Ln(5);
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->Cell(20);
            $pdf->Cell(120, 8, 'DESCUENTO', 1, 0, 'R');
            $pdf->Cell(30, 8, number_format($descuento['subtotal'], 2) . ' Bs.', 1, 1, 'C');
        }

        // Total general
        if ($totalVenta) {
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(20);
            $pdf->Cell(120, 10, 'TOTAL GENERAL', 1, 0, 'R');
            $pdf->Cell(30, 10, number_format($totalVenta['subtotal'], 2) . ' Bs.', 1, 1, 'C');
        }

        $pdf->Output('I', 'reporte_arqueo.pdf');
    }
}
