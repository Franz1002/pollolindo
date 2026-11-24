<?php

require __DIR__ . '/../vendor/autoload.php';

use Fpdf\FPDF;  // Corregir el espacio de nombres aquí

class Reportes extends Controllers
{
    public $views;
    public $model;

    public function __construct()
    {
        parent::__construct();
        $this->esAdmin();
    }

    public function compras()
    {
        $data['title'] = "Reporte compras";
        $this->views->getView($this, "compras", $data);
    }

    public function rventas()
    {
        $data['title'] = "Reporte venta";
        // Las últimas cajas, para ver el arqueo de cada una
        $data['cajas'] = $this->model->ultimasCajas(30);
        $this->views->getView($this, "rventas", $data);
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
