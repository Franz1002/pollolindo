<?php
// Arqueo de una caja en hoja carta: cuánto se vendió, cómo se cobró, el cuadre del cajón,
// las anulaciones y los productos al precio cobrado. Pocas palabras: lo importante son los números.
require_once __DIR__ . '/DocumentoPdf.php';

class ArqueoPdf extends DocumentoPdf
{
    private array $d = [];

    public function generar(array $datos)
    {
        $this->d = $datos;
        $numero = $this->numero();
        $this->logo = $datos['logo'];
        $this->tituloCorto = 'Arqueo de caja N.º ' . $numero;
        $this->AliasNbPages();
        $this->SetAutoPageBreak(false);
        $this->SetMargins(self::IZQ, 15, 15);
        $this->SetTitle(self::texto($this->tituloCorto));
        $this->SetAuthor(self::texto($datos['negocio']));
        $this->pie = $this->tituloCorto . ' · emitido ' . $this->fecha($datos['emitido'])
            . ($datos['emitido_por'] !== '' ? ' por ' . $datos['emitido_por'] : '')
            . ($datos['codigo'] !== '' ? ' · código ' . $datos['codigo'] : '');

        $this->AddPage();
        $this->encabezado($numero);
        $this->tarjetasDeVentas(48, $datos['ventas'], $datos['total'], $datos['efectivo'], $datos['qr']);
        $y = $this->cuadre(73);
        $y = $this->anuladas($y + 7);
        $this->seccionDeProductos($y + 7, $datos['productos'], $datos['descuentos']['monto'], $datos['total']);
    }

    private function numero(): string
    {
        return sprintf('%06d', $this->d['numero']);
    }

    private function fecha(?string $fecha): string
    {
        return $fecha ? date('d/m/Y H:i', strtotime($fecha)) : '';
    }

    // Solo la hora si fue el mismo día que se abrió la caja; si no, también el día
    private function hora(string $fecha): string
    {
        $mismoDia = date('Y-m-d', strtotime($fecha)) === date('Y-m-d', strtotime($this->d['apertura']));
        return date($mismoDia ? 'H:i' : 'd/m H:i', strtotime($fecha));
    }

    private function encabezado(string $numero)
    {
        $d = $this->d;
        $this->membrete($d['negocio'], $d['detalle_negocio'], 'ARQUEO DE CAJA', 'N.º ' . $numero);
        $estado = $d['abierta'] ? 'ABIERTA · PARCIAL' : 'CERRADA';
        $this->SetFont('Helvetica', 'B', 7.2);
        $ancho = $this->GetStringWidth(self::texto($estado)) + 5;
        $this->pastilla(self::IZQ + self::ANCHO - $ancho, 26.5, $estado,
            $d['abierta'] ? self::AMBAR_FONDO : self::VERDE_FONDO, $d['abierta'] ? self::AMBAR : self::VERDE);
        $this->lineaDeMarca(36);

        $datos = [
            ['Abrió', $this->fecha($d['apertura']) . ' · ' . $d['abrio']],
            ['Cerró', $d['abierta'] ? 'sigue abierta' : $this->fecha($d['cierre']) . ' · ' . $d['cerro']],
        ];
        foreach ($datos as $i => [$etiqueta, $valor]) {
            $this->SetXY($i === 0 ? self::IZQ : 112, 39);
            $this->SetFont('Helvetica', '', 8);
            $this->tc(self::GRIS);
            $this->Cell(12, 5, self::texto($etiqueta));
            $this->SetFont('Helvetica', 'B', 8.5);
            $this->tc(self::CARBON);
            $this->Cell(76, 5, $this->ajustar(self::texto($valor), 76));
        }
    }

    // Cuadre del cajón (izquierda) y, al lado, anulaciones y descuentos. Devuelve dónde terminó
    private function cuadre(float $y): float
    {
        $d = $this->d;
        $this->seccion(self::IZQ, $y, 'Cuadre de efectivo');
        $this->SetY($y + 7);
        $anchos = [77, 30];
        // Debe haber en el cajón = cambio inicial + ventas en efectivo - salidas
        $this->fila(self::IZQ, ['Cambio inicial', self::bs($d['fondo'])], $anchos, ['L', 'R'], 6.2);
        $this->lineaBajo(self::IZQ, 107);
        $this->fila(self::IZQ, ['+ Ventas en efectivo', self::bs($d['efectivo'])], $anchos, ['L', 'R'], 6.2);
        $this->lineaBajo(self::IZQ, 107);
        $this->fila(self::IZQ, ['- Salidas del cajón', self::bs($d['salidas'])], $anchos, ['L', 'R'], 6.2);
        $this->lineaBajo(self::IZQ, 107, self::CARBON, 0.3);
        $this->fila(self::IZQ, ['Debe haber en el cajón', self::bs($d['esperado'])], $anchos, ['L', 'R'], 6.2, 'B');
        $this->lineaBajo(self::IZQ, 107);
        $this->fila(self::IZQ, ['Contado al cerrar', $d['abierta'] ? '-' : self::bs((float) $d['contado'])], $anchos, ['L', 'R'], 6.2, 'B');
        $fin = $this->GetY();

        if (!$d['abierta']) {
            $diferencia = round((float) $d['diferencia'], 2);
            if ($diferencia < 0) {
                [$texto, $fondo, $borde, $color, $fondoPastilla] = ['FALTAN', self::ROJO_FONDO, self::ROJO_BORDE, self::ROJO, [247, 193, 193]];
            } elseif ($diferencia > 0) {
                [$texto, $fondo, $borde, $color, $fondoPastilla] = ['SOBRAN', self::AMBAR_FONDO, self::AMBAR_BORDE, self::AMBAR, [245, 214, 160]];
            } else {
                [$texto, $fondo, $borde, $color, $fondoPastilla] = ['CUADRA', self::VERDE_FONDO, self::VERDE_BORDE, self::VERDE, [205, 228, 176]];
            }
            $yR = $fin + 1.5;
            $this->fc($fondo);
            $this->dc($borde);
            $this->SetLineWidth(0.25);
            $this->RoundedRect(self::IZQ, $yR, 107, 9, 1.8, 'DF');
            $x = self::IZQ + 2.5;
            $x += $this->pastilla($x, $yR + 2.1, $texto, $fondoPastilla, $color) + 2;
            $this->SetXY($x, $yR + 1.6);
            $this->SetFont('Helvetica', 'B', 9);
            $this->tc($color);
            $this->Cell(20, 6, self::texto('Diferencia'));
            if ($d['revisar']) {
                $this->pastilla($x + 20, $yR + 2.1, 'REVISAR', self::ROJO, [255, 255, 255]);
            }
            $this->SetXY(self::IZQ + 60, $yR + 1.6);
            $this->SetFont('Helvetica', 'B', 11);
            $this->tc($color);
            $this->Cell(44.5, 6, self::texto('Bs ' . self::bs(abs($diferencia))), 0, 0, 'R');
            $fin = $yR + 9;

            // La regla con la que se marcó (o no) para revisar: la tolerancia que regía al cerrar
            if ($d['tolerancia'] !== null) {
                $this->SetXY(self::IZQ, $fin + 1);
                $this->SetFont('Helvetica', '', 7.8);
                $this->tc(self::GRIS);
                $this->Cell(107, 4, self::texto('Tolerancia: hasta Bs ' . self::bs($d['tolerancia']) . ' de diferencia sin revisar.'));
                $fin += 5;
            }
            // Por qué quedó para revisar (la tolerancia, o el modelo de IA aunque esté dentro de la tolerancia)
            if ($d['revisar'] && trim($d['motivo']) !== '') {
                $this->SetXY(self::IZQ, $fin);
                $this->SetFont('Helvetica', '', 7.8);
                $this->tc(self::ROJO);
                $this->Cell(107, 4, $this->ajustar(self::texto('Motivo: ' . trim($d['motivo'])), 107));
                $fin += 4;
            }

            // Causa probable: si sobra justo lo cobrado por QR, se contó el QR como si fuera efectivo
            if ($diferencia > 0 && $d['qr'] > 0 && abs($diferencia - round($d['qr'], 2)) < 0.005) {
                $this->SetXY(self::IZQ, $fin + 1);
                $this->SetFont('Helvetica', '', 7.8);
                $this->tc(self::AMBAR);
                $this->Cell(107, 4, self::texto('Igual a lo cobrado por QR: ¿se contó el QR como efectivo?'));
                $fin += 5;
            }
        }

        // Anulaciones y descuentos, en números
        $x = 129;
        $ancho = 71.9;
        $anuladas = $d['anuladas'];
        $montoAnulado = array_sum(array_map(fn($a) => (float) $a['total_venta'], $anuladas));
        $this->tarjeta($x, $y, $ancho, 15, 'Ventas anuladas',
            self::cuantosYCuanto(count($anuladas), $montoAnulado, 'Ninguna'));
        $this->tarjeta($x, $y + 19, $ancho, 15, 'Descuentos',
            self::cuantosYCuanto($d['descuentos']['cantidad'], $d['descuentos']['monto'], 'Ninguno'));

        return max($fin, $y + 34);
    }

    // Detalle de las anuladas: motivo y quién la autorizó. Devuelve dónde terminó
    private function anuladas(float $y): float
    {
        $lista = $this->d['anuladas'];
        if (!$lista) {
            return $y - 7;
        }
        $anchos = [16, 16, 20, 101.9, 32];
        $alin = ['L', 'L', 'R', 'L', 'L'];
        $cabecera = ['Pedido', 'Hora', 'Bs', 'Motivo', 'Autorizó'];
        $this->seccion(self::IZQ, $y, 'Ventas anuladas');
        $this->SetY($y + 7);
        $this->fila(self::IZQ, $cabecera, $anchos, $alin, 5.6, 'B', self::CABECERA);
        foreach ($lista as $a) {
            if ($this->GetY() + 5.4 > self::LIMITE) {
                $this->hojaNueva();
                $this->SetY(27);
                $this->fila(self::IZQ, $cabecera, $anchos, $alin, 5.6, 'B', self::CABECERA);
            }
            $this->fila(self::IZQ, [$a['numero_pedido'] ?? '-', $this->hora($a['fecha_venta']), self::bs((float) $a['total_venta']),
                $a['motivo_anulacion'] ?? '', $a['autorizo'] ?? '-'], $anchos, $alin, 5.4);
            $this->lineaBajo(self::IZQ, self::ANCHO);
        }
        return $this->GetY();
    }
}
