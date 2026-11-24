<?php
// Arqueo de una caja en hoja carta: cuánto se vendió, cómo se cobró, el cuadre del cajón,
// las anulaciones y los productos al precio cobrado. Pocas palabras: lo importante son los números.
require_once __DIR__ . '/DocumentoPdf.php';

class ArqueoPdf extends DocumentoPdf
{
    // Columnas de la lista de productos (dos columnas por hoja)
    const ANCHOS_PRODUCTOS = [46, 12, 15, 18];
    const ALINEACION_PRODUCTOS = ['L', 'R', 'R', 'R'];
    const X_SEGUNDA_COLUMNA = 109.9;

    private array $d = [];

    public function generar(array $datos)
    {
        $this->d = $datos;
        $numero = $this->numero();
        $this->AliasNbPages();
        $this->SetAutoPageBreak(false);
        $this->SetMargins(self::IZQ, 15, 15);
        $this->SetTitle(self::texto('Arqueo de caja N.º ' . $numero));
        $this->SetAuthor(self::texto($datos['negocio']));
        $this->pie = 'Arqueo de caja N.º ' . $numero . ' · emitido ' . $this->fecha($datos['emitido'])
            . ($datos['emitido_por'] !== '' ? ' por ' . $datos['emitido_por'] : '')
            . ($datos['codigo'] !== '' ? ' · código ' . $datos['codigo'] : '');

        $this->AddPage();
        $this->encabezado($numero);
        $this->resumen(48);
        $y = $this->cuadre(73);
        $y = $this->anuladas($y + 7);
        $this->productos($y + 7);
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
        if (is_file($d['logo'])) {
            $this->Image($d['logo'], self::IZQ, 12, 20, 20);
        }
        // Sin datos de la sucursal, el nombre queda centrado a la altura del logo
        $this->SetXY(39, $d['detalle_negocio'] !== '' ? 14.5 : 18.5);
        $this->SetFont('Helvetica', 'B', 16);
        $this->tc(self::CARBON);
        $this->Cell(90, 7, $this->ajustar(self::texto($d['negocio']), 90));
        if ($d['detalle_negocio'] !== '') {
            $this->SetXY(39, 22);
            $this->SetFont('Helvetica', '', 8.5);
            $this->tc(self::GRIS);
            $this->Cell(90, 4.5, $this->ajustar(self::texto($d['detalle_negocio']), 90));
        }

        $this->SetXY(130, 13);
        $this->SetFont('Helvetica', 'B', 13);
        $this->tc(self::BRASA);
        $this->Cell(70.9, 6, self::texto('ARQUEO DE CAJA'), 0, 0, 'R');
        $this->SetXY(130, 19.5);
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(70.9, 5.5, self::texto('N.º ' . $numero), 0, 0, 'R');
        $estado = $d['abierta'] ? 'ABIERTA · PARCIAL' : 'CERRADA';
        $this->SetFont('Helvetica', 'B', 7.2);
        $ancho = $this->GetStringWidth(self::texto($estado)) + 5;
        $this->pastilla(self::IZQ + self::ANCHO - $ancho, 26.5, $estado,
            $d['abierta'] ? self::AMBAR_FONDO : self::VERDE_FONDO, $d['abierta'] ? self::AMBAR : self::VERDE);

        $this->dc(self::BRASA);
        $this->SetLineWidth(0.6);
        $this->Line(self::IZQ, 36, self::IZQ + self::ANCHO, 36);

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

    // Lo principal: cuánto se vendió y cómo se cobró
    private function resumen(float $y)
    {
        $d = $this->d;
        $ancho = (self::ANCHO - 2 * 4) / 3;
        $tarjetas = [
            ['Total vendido', 'Bs ' . self::bs($d['total']), $d['ventas'] . ($d['ventas'] === 1 ? ' venta' : ' ventas'), self::BRASA],
            ['Efectivo', 'Bs ' . self::bs($d['efectivo']), '', self::CARBON],
            ['QR', 'Bs ' . self::bs($d['qr']), '', self::CARBON],
        ];
        foreach ($tarjetas as $i => [$titulo, $valor, $detalle, $color]) {
            $this->tarjeta(self::IZQ + $i * ($ancho + 4), $y, $ancho, 19, $titulo, $valor, $detalle, $color);
        }
    }

    // Cuadre del cajón (izquierda) y, al lado, anulaciones y descuentos. Devuelve dónde terminó
    private function cuadre(float $y): float
    {
        $d = $this->d;
        $this->seccion(self::IZQ, $y, 'Cuadre de efectivo');
        $this->SetY($y + 7);
        $anchos = [77, 30];
        $this->fila(self::IZQ, ['Ventas en efectivo', self::bs($d['efectivo'])], $anchos, ['L', 'R'], 6.2);
        $this->lineaBajo(self::IZQ, 107, self::CARBON, 0.3);
        $this->fila(self::IZQ, ['Debe haber en el cajón', self::bs($d['esperado'] ?? $d['efectivo'])], $anchos, ['L', 'R'], 6.2, 'B');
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
            $anuladas ? count($anuladas) . ' · Bs ' . self::bs($montoAnulado) : 'Ninguna');
        $this->tarjeta($x, $y + 19, $ancho, 15, 'Descuentos',
            $d['descuentos']['cantidad'] > 0 ? $d['descuentos']['cantidad'] . ' · Bs ' . self::bs($d['descuentos']['monto']) : 'Ninguno');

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

    private function productos(float $y)
    {
        $d = $this->d;
        if ($y + 30 > self::LIMITE) {
            $this->hojaNueva();
            $y = 27;
        }
        $this->seccion(self::IZQ, $y, 'Productos vendidos');
        $lineas = $this->lineasDeProductos($d['productos']);
        if (!$lineas) {
            $this->SetXY(self::IZQ, $y + 7);
            $this->SetFont('Helvetica', '', 8.5);
            $this->tc(self::GRIS);
            $this->Cell(100, 6, self::texto('Sin ventas.'));
            return;
        }

        // Dos columnas por hoja: si todo entra, se reparte parejo; si no, se llena y sigue en otra hoja
        $y0 = $y + 7;
        $pendientes = $lineas;
        $fin = $y0;
        while ($pendientes) {
            $disponible = self::LIMITE - $y0 - 5.6;
            if ($this->alto($pendientes) <= 45) {
                [$izquierda, $derecha, $pendientes] = [$pendientes, [], []];
            } elseif ($this->alto($pendientes) <= 2 * $disponible - 6 && ($reparto = $this->repartir($pendientes, $disponible))) {
                [$izquierda, $derecha] = $reparto;
                $pendientes = [];
            } else {
                [$izquierda, $resto] = $this->tomar($pendientes, $disponible);
                [$derecha, $pendientes] = $this->tomar($resto, $disponible);
            }
            $fin = $this->columna(self::IZQ, $y0, $izquierda);
            if ($derecha) {
                $fin = max($fin, $this->columna(self::X_SEGUNDA_COLUMNA, $y0, $derecha));
            }
            if ($pendientes) {
                $this->hojaNueva();
                $y0 = 27;
            }
        }

        if ($fin + 10 > self::LIMITE) {
            $this->hojaNueva();
            $fin = 25;
        }
        $this->SetY($fin + 2.5);
        $this->lineaBajo(self::IZQ, self::ANCHO, self::CARBON, 0.3);
        $this->Ln(1.2);
        $this->SetX(self::IZQ);
        $this->SetFont('Helvetica', '', 8.5);
        $this->tc(self::GRIS);
        $productos = array_sum(array_map(fn($p) => (float) $p['subtotal'], $d['productos']));
        $this->Cell(100, 6, $d['descuentos']['monto'] > 0
            ? self::texto('Productos Bs ' . self::bs($productos) . '  ·  descuentos Bs ' . self::bs($d['descuentos']['monto']))
            : '');
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(self::ANCHO - 100, 6, self::texto('Total vendido   Bs ' . self::bs($d['total'])), 0, 1, 'R');
    }

    // Una línea por categoría (con su total) y debajo sus productos, en el orden de la consulta
    private function lineasDeProductos(array $filas): array
    {
        $categorias = [];
        foreach ($filas as $f) {
            $categorias[$f['id_categoria']]['nombre'] = $f['nombre_categoria'];
            $categorias[$f['id_categoria']]['filas'][] = $f;
        }
        $lineas = [];
        foreach ($categorias as $cat) {
            $cantidad = array_sum(array_map(fn($f) => (int) $f['cantidad'], $cat['filas']));
            $subtotal = array_sum(array_map(fn($f) => (float) $f['subtotal'], $cat['filas']));
            $lineas[] = ['cat', $cat['nombre'], (string) $cantidad, $subtotal];
            foreach ($cat['filas'] as $f) {
                $lineas[] = ['prod', $f['nombre_menu'], (string) (int) $f['cantidad'], (float) $f['precio'], (float) $f['subtotal'], $cat['nombre']];
            }
        }
        return $lineas;
    }

    // Alto que ocupan las líneas en una columna (si empieza a mitad de una categoría, se repite su nombre)
    private function alto(array $lineas): float
    {
        $alto = ($lineas && $lineas[0][0] === 'prod') ? 5.6 : 0;
        foreach ($lineas as $l) {
            $alto += $l[0] === 'cat' ? 5.6 : 5.2;
        }
        return $alto;
    }

    // Reparte las líneas en dos columnas lo más parejas posible; null si no entran
    private function repartir(array $lineas, float $disponible): ?array
    {
        $mejor = null;
        for ($k = 1; $k < count($lineas); $k++) {
            if ($lineas[$k - 1][0] === 'cat') {
                continue; // un título de categoría no queda solo al final de una columna
            }
            $izquierda = array_slice($lineas, 0, $k);
            $derecha = array_slice($lineas, $k);
            $peor = max($this->alto($izquierda), $this->alto($derecha));
            if ($peor <= $disponible && ($mejor === null || $peor < $mejor[0])) {
                $mejor = [$peor, $izquierda, $derecha];
            }
        }
        return $mejor ? [$mejor[1], $mejor[2]] : null;
    }

    // Toma las líneas que entran en una columna y devuelve también las que sobran
    private function tomar(array $lineas, float $disponible): array
    {
        $tomadas = [];
        foreach ($lineas as $l) {
            if ($tomadas && $this->alto(array_merge($tomadas, [$l])) > $disponible) {
                break;
            }
            $tomadas[] = $l;
        }
        if (count($tomadas) > 1 && count($tomadas) < count($lineas) && end($tomadas)[0] === 'cat') {
            array_pop($tomadas);
        }
        return [$tomadas, array_slice($lineas, count($tomadas))];
    }

    // Dibuja una columna de productos y devuelve dónde terminó
    private function columna(float $x, float $y, array $lineas): float
    {
        $anchos = self::ANCHOS_PRODUCTOS;
        $alin = self::ALINEACION_PRODUCTOS;
        $this->SetY($y);
        $this->fila($x, ['Producto', 'Cant.', 'Precio', 'Subtotal'], $anchos, $alin, 5.6, 'B', self::CABECERA);
        if ($lineas[0][0] === 'prod') {
            $this->fila($x, [$lineas[0][5], '', '', ''], $anchos, $alin, 5.6, 'B', self::FONDO, self::BRASA);
        }
        $par = 0;
        foreach ($lineas as $l) {
            if ($l[0] === 'cat') {
                $this->fila($x, [$l[1], $l[2], '', self::bs($l[3])], $anchos, $alin, 5.6, 'B', self::FONDO, self::BRASA);
                $par = 0;
            } else {
                $this->fila($x, ['  ' . $l[1], $l[2], self::bs($l[3]), self::bs($l[4])], $anchos, $alin, 5.2, '', $par % 2 ? self::RAYADO : null);
                $par++;
            }
        }
        return $this->GetY();
    }

    // Hoja que continúa el arqueo: encabezado corto
    private function hojaNueva()
    {
        $this->AddPage();
        if (is_file($this->d['logo'])) {
            $this->Image($this->d['logo'], self::IZQ, 10, 10, 10);
        }
        $this->SetXY(28, 12);
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(120, 6, self::texto('Arqueo de caja N.º ' . $this->numero()));
        $this->dc(self::BRASA);
        $this->SetLineWidth(0.6);
        $this->Line(self::IZQ, 22, self::IZQ + self::ANCHO, 22);
    }
}
