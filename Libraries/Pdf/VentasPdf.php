<?php
// Ventas de un período en hoja carta: cuánto se vendió y cómo se cobró, las anulaciones y los
// descuentos, los productos al precio cobrado y lo vendido cada día. Son los números de la pantalla
// de Reportes, con el estilo del arqueo.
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
        $y = $this->seccionDeProductos(87, $datos['productos'], $datos['descuentos']['monto'], $datos['total']);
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
