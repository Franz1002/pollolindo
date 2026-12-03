<?php
// Ventas de un período en hoja carta: cuánto se vendió y cómo se cobró, las anulaciones y los
// descuentos, el pollo que salió, los productos al precio cobrado y lo vendido cada día. Son los
// números de la pantalla de Reportes, con el estilo del arqueo.
require_once __DIR__ . '/DocumentoPdf.php';

class VentasPdf extends DocumentoPdf
{
    // Columnas de la lista de días (dos columnas por hoja, del ancho de las de productos)
    const ANCHOS_DIAS = [26, 13, 17, 16, 19];
    const ALINEACION_DIAS = ['L', 'R', 'R', 'R', 'R'];
    const DIAS_DE_LA_SEMANA = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    // Hasta esta cantidad de días, la lista va en una sola columna
    const DIAS_EN_UNA_COLUMNA = 8;

    private array $d = [];

    public function generar(array $datos)
    {
        $this->d = $datos;
        $unDia = $datos['desde'] === $datos['hasta'];
        $periodo = $this->dia($datos['desde']) . ($unDia ? '' : ' al ' . $this->dia($datos['hasta']));
        $this->logo = $datos['logo'];
        $this->tituloCorto = 'Ventas del ' . $periodo;
        $this->AliasNbPages();
        $this->SetAutoPageBreak(false);
        $this->SetMargins(self::IZQ, 15, 15);
        $this->SetTitle(self::texto($this->tituloCorto));
        $this->SetAuthor(self::texto($datos['negocio']));
        $this->pie = $this->tituloCorto . ' · emitido ' . date('d/m/Y H:i', strtotime($datos['emitido']))
            . ($datos['emitido_por'] !== '' ? ' por ' . $datos['emitido_por'] : '');

        $this->AddPage();
        $this->membrete($datos['negocio'], $datos['detalle_negocio'], 'REPORTE DE VENTAS', ($unDia ? 'Día ' : 'Del ') . $periodo);
        $this->lineaDeMarca(36);
        $this->tarjetasDeVentas(42, $datos['ventas'], $datos['total'], $datos['efectivo'], $datos['qr']);
        $this->anuladasYDescuentos(65);
        // El pollo, solo si en el período salió algo del refrigerador
        $y = ($datos['pollo'] ?? null) !== null ? $this->pollo(87) + 7 : 87;
        $y = $this->seccionDeProductos($y, $datos['productos'], $datos['descuentos']['monto'], $datos['total']);
        // Con un solo día no hace falta la lista de días: ya está todo arriba
        if (!$unDia) {
            $this->dias($y + 8);
        }
    }

    private function dia(string $fecha): string
    {
        return date('d/m/Y', strtotime($fecha));
    }

    // Anulaciones y descuentos, en números
    private function anuladasYDescuentos(float $y)
    {
        $d = $this->d;
        $ancho = (self::ANCHO - 4) / 2;
        $this->tarjeta(self::IZQ, $y, $ancho, 15, 'Ventas anuladas',
            self::cuantosYCuanto($d['anuladas'], $d['monto_anulado'], 'Ninguna'));
        $this->tarjeta(self::IZQ + $ancho + 4, $y, $ancho, 15, 'Descuentos',
            self::cuantosYCuanto($d['descuentos']['cantidad'], $d['descuentos']['monto'], 'Ninguno'));
    }

    // El pollo que salió en el período, en presas, con los números de la parte "Pollo" de Reportes: la merma (con
    // su porcentaje de todo lo que salió y su costo), lo vendido, lo del personal y las cortesías y otros. Debajo, qué
    // es la merma y, si hubo, las presas sin costo conocido. Devuelve dónde terminó
    private function pollo(float $y): float
    {
        $p = $this->d['pollo'];
        $presas = fn(int $cantidad) => formatoCantidad($cantidad, 'pollo', false, true);
        $tarjetas = [
            ['Merma', $presas($p['merma']), ($p['salio'] > 0 ? formatoPorcentaje(100 * $p['merma'] / $p['salio']) . ' · ' : '') . 'Bs ' . self::bs($p['merma_bs']), self::BRASA],
            // En pollos solo si llega a uno, como en la pantalla
            ['Vendidas', $presas($p['vendidas']), $p['vendidas'] >= 8 ? formatoCantidad($p['vendidas'], 'pollo') : '', self::CARBON],
            // El monto primero: si el detalle no entra, se corta la palabra y no el número
            ['Personal', $presas($p['personal']), 'Bs ' . self::bs($p['personal_bs']) . ' · almuerzo y cena', self::CARBON],
            ['Cortesías y otros', $presas($p['cortesia']), 'Bs ' . self::bs($p['cortesia_bs']), self::CARBON],
        ];
        $ancho = (self::ANCHO - 3 * 4) / 4;
        $letra = $this->letraQueEntra(array_column($tarjetas, 1), $ancho);
        $this->seccion(self::IZQ, $y, 'Pollo del período');
        foreach ($tarjetas as $i => [$titulo, $valor, $detalle, $color]) {
            $this->tarjeta(self::IZQ + $i * ($ancho + 4), $y + 7, $ancho, 19, $titulo, $valor, $detalle, $color, $letra);
        }
        $notas = ['La merma es el sobrante del cierre, el daño y lo que faltó en los conteos; el porcentaje es sobre todo lo que salió.'];
        if ($p['sin_costo'] > 0) {
            $notas[] = ($p['sin_costo'] === 1 ? '1 presa salió' : $presas($p['sin_costo']) . ' salieron') . ' antes de la primera compra: no tienen costo y no suman en Bs.';
        }
        $fin = $y + 7 + 19 + 1.5;
        foreach ($notas as $nota) {
            $this->SetXY(self::IZQ, $fin);
            $this->SetFont('Helvetica', '', 7.8);
            $this->tc(self::GRIS);
            $this->Cell(self::ANCHO, 4, $this->ajustar(self::texto($nota), self::ANCHO));
            $fin += 4;
        }
        return $fin;
    }

    // Lo vendido cada día (solo los días con ventas), en dos columnas
    private function dias(float $y)
    {
        // La consulta los trae del más reciente al más antiguo: en el papel se leen como un calendario
        $dias = array_reverse($this->d['dias']);
        if (!$dias) {
            return;
        }
        // Filas que entran en cada columna si la lista empieza a esa altura
        $caben = fn(float $y0) => max(0, (int) floor((self::LIMITE - $y0 - 5.6) / 5.2));
        // Si la lista no entra en lo que queda de la hoja, empieza en una hoja nueva; salvo que tampoco
        // entre en una hoja entera y aquí quede lugar para un buen tramo
        if (count($dias) > 2 * $caben($y + 7) && (count($dias) <= 2 * $caben(34) || $caben($y + 7) < 10)) {
            $this->hojaNueva();
            $y = 27;
        }
        $this->seccion(self::IZQ, $y, 'Ventas por día');
        $y0 = $y + 7;
        while ($dias) {
            $porColumna = max(1, $caben($y0));
            if (count($dias) <= min(self::DIAS_EN_UNA_COLUMNA, $porColumna)) {
                $porColumna = count($dias);                    // pocos días: una sola columna
            } elseif (count($dias) <= 2 * $porColumna) {
                $porColumna = (int) ceil(count($dias) / 2);    // entran todos: dos columnas parejas
            }
            $this->columnaDeDias(self::IZQ, $y0, array_slice($dias, 0, $porColumna));
            $derecha = array_slice($dias, $porColumna, $porColumna);
            if ($derecha) {
                $this->columnaDeDias(self::X_SEGUNDA_COLUMNA, $y0, $derecha);
            }
            $dias = array_slice($dias, 2 * $porColumna);
            if ($dias) {
                $this->hojaNueva();
                $y0 = 27;
            }
        }
    }

    // Dibuja una columna de días: "Sáb 28/11/2026", cuántas ventas y cuánto por cada forma de pago
    private function columnaDeDias(float $x, float $y, array $dias)
    {
        $this->SetY($y);
        $this->fila($x, ['Día', 'Ventas', 'Efectivo', 'QR', 'Vendido'], self::ANCHOS_DIAS, self::ALINEACION_DIAS, 5.6, 'B', self::CABECERA);
        foreach ($dias as $i => $dia) {
            $momento = strtotime($dia['dia']);
            $this->fila($x, [
                self::DIAS_DE_LA_SEMANA[(int) date('w', $momento)] . ' ' . date('d/m/Y', $momento),
                self::entero((int) $dia['ventas']),
                self::bs((float) $dia['efectivo']),
                self::bs((float) $dia['qr']),
                self::bs((float) $dia['vendido']),
            ], self::ANCHOS_DIAS, self::ALINEACION_DIAS, 5.2, '', $i % 2 ? self::RAYADO : null);
        }
    }
}
