<?php
// Base de los documentos PDF del sistema: colores de la marca, letras con tilde y piezas comunes
// (títulos de sección, tarjetas, filas de tabla). Para los documentos de ventas (el arqueo de una
// caja y las ventas por fechas) tiene además el encabezado, el resumen y la lista de productos.
require_once __DIR__ . '/../../vendor/autoload.php';

use Fpdf\Fpdf;

class DocumentoPdf extends Fpdf
{
    const CARBON = [34, 29, 26];
    const GRIS = [108, 98, 88];
    const BRASA = [199, 81, 31];
    const FONDO = [247, 243, 238];
    const CABECERA = [239, 232, 223];
    const BORDE = [222, 212, 200];
    const RAYADO = [251, 249, 246];
    const ROJO = [163, 45, 45];
    const ROJO_FONDO = [252, 235, 235];
    const ROJO_BORDE = [236, 160, 160];
    const VERDE = [59, 109, 17];
    const VERDE_FONDO = [234, 243, 222];
    const VERDE_BORDE = [180, 210, 150];
    const AMBAR = [133, 79, 11];
    const AMBAR_FONDO = [250, 238, 218];
    const AMBAR_BORDE = [232, 196, 140];

    // Hoja carta con márgenes de 15 mm; debajo de LIMITE va el pie de página
    const IZQ = 15;
    const ANCHO = 185.9;
    const LIMITE = 258;

    // Columnas de la lista de productos (dos columnas por hoja)
    const ANCHOS_PRODUCTOS = [46, 12, 15, 18];
    const ALINEACION_PRODUCTOS = ['L', 'R', 'R', 'R'];
    const X_SEGUNDA_COLUMNA = 109.9;

    protected string $pie = '';
    // Para las hojas que continúan el documento: el logo y un título corto ("Arqueo de caja N.º 000012")
    protected string $logo = '';
    protected string $tituloCorto = '';

    // FPDF escribe en Windows-1252: así salen bien las tildes y la ñ
    public static function texto(string $s): string
    {
        $convertido = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        if ($convertido !== false) {
            return $convertido;
        }
        // Un carácter que esa letra no tiene (un emoji, por ejemplo) sale como "?" y no borra el resto del texto
        $convertido = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return is_string($convertido) ? $convertido : '';
    }

    public static function bs(float $monto): string
    {
        return number_format($monto, 2, '.', ',');
    }

    // Cantidades: "1,188", como en las pantallas
    public static function entero(int $cantidad): string
    {
        return number_format($cantidad, 0, '.', ',');
    }

    function tc(array $c) { $this->SetTextColor($c[0], $c[1], $c[2]); }
    function fc(array $c) { $this->SetFillColor($c[0], $c[1], $c[2]); }
    function dc(array $c) { $this->SetDrawColor($c[0], $c[1], $c[2]); }

    function Footer()
    {
        $this->dc(self::BORDE);
        $this->SetLineWidth(0.2);
        $this->Line(self::IZQ, 266, self::IZQ + self::ANCHO, 266);
        $this->SetXY(self::IZQ, 267.5);
        $this->SetFont('Helvetica', '', 7);
        $this->tc(self::GRIS);
        $this->Cell(150, 4, $this->ajustar(self::texto($this->pie), 150), 0, 0, 'L');
        $this->Cell(self::ANCHO - 150, 4, self::texto('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    // Recorta un texto (ya convertido) con puntos suspensivos si no entra en el ancho de la celda
    function ajustar(string $texto, float $ancho): string
    {
        $util = $ancho - 2 * $this->cMargin;
        if ($this->GetStringWidth($texto) <= $util) {
            return $texto;
        }
        while ($texto !== '' && $this->GetStringWidth($texto . chr(133)) > $util) {
            $texto = substr($texto, 0, -1);
        }
        return rtrim($texto) . chr(133);
    }

    // Rectángulo con esquinas redondeadas (estilo: D borde, F relleno, DF los dos)
    function RoundedRect($x, $y, $w, $h, $r, $style = 'D')
    {
        $k = $this->k;
        $hp = $this->h;
        $op = $style === 'F' ? 'f' : (($style === 'DF' || $style === 'FD') ? 'B' : 'S');
        $a = 4 / 3 * (sqrt(2) - 1);
        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));
        $xc = $x + $w - $r;
        $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - $y) * $k));
        $this->arco($xc + $r * $a, $yc - $r, $xc + $r, $yc - $r * $a, $xc + $r, $yc);
        $yc = $y + $h - $r;
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->arco($xc + $r, $yc + $r * $a, $xc + $r * $a, $yc + $r, $xc, $yc + $r);
        $xc = $x + $r;
        $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->arco($xc - $r * $a, $yc + $r, $xc - $r, $yc + $r * $a, $xc - $r, $yc);
        $yc = $y + $r;
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - $yc) * $k));
        $this->arco($xc - $r, $yc - $r * $a, $xc - $r * $a, $yc - $r, $xc, $yc - $r);
        $this->_out($op);
    }

    private function arco($x1, $y1, $x2, $y2, $x3, $y3)
    {
        $h = $this->h;
        $k = $this->k;
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', $x1 * $k, ($h - $y1) * $k, $x2 * $k, ($h - $y2) * $k, $x3 * $k, ($h - $y3) * $k));
    }

    // Título de sección con una marca de color de la marca
    function seccion(float $x, float $y, string $titulo)
    {
        $this->fc(self::BRASA);
        $this->Rect($x, $y + 0.9, 1.4, 3.4, 'F');
        $this->SetXY($x + 3, $y);
        $this->SetFont('Helvetica', 'B', 10);
        $this->tc(self::CARBON);
        $this->Cell(120, 5.2, self::texto($titulo));
    }

    // Recuadro con un título chico, un número grande y, si hay, una línea de detalle. La letra del número va según
    // el alto del recuadro, salvo que se diga otra ($letra: ver letraQueEntra)
    function tarjeta(float $x, float $y, float $w, float $h, string $titulo, string $valor, string $detalle = '', array $colorValor = self::CARBON, ?float $letra = null)
    {
        $this->fc(self::FONDO);
        $this->dc(self::BORDE);
        $this->SetLineWidth(0.2);
        $this->RoundedRect($x, $y, $w, $h, 1.8, 'DF');
        $this->SetXY($x + 4, $y + 2.6);
        $this->SetFont('Helvetica', '', 8);
        $this->tc(self::GRIS);
        $this->Cell($w - 8, 3.8, self::texto($titulo));
        $this->SetXY($x + 4, $y + 6.8);
        $this->SetFont('Helvetica', 'B', $letra ?? ($h >= 18 ? 16 : 12.5));
        $this->tc($colorValor);
        $this->Cell($w - 8, 7, $this->ajustar(self::texto($valor), $w - 6));
        if ($detalle !== '') {
            $this->SetXY($x + 4, $y + 14);
            $this->SetFont('Helvetica', '', 7.2);
            $this->tc(self::GRIS);
            $this->Cell($w - 8, 3.6, $this->ajustar(self::texto($detalle), $w - 6));
        }
    }

    // La letra para los números de una fila de tarjetas altas del mismo ancho: la grande si todos entran, si no la
    // chica para todos (un número no se corta, y los de una misma fila se ven parejos)
    function letraQueEntra(array $valores, float $ancho): float
    {
        $this->SetFont('Helvetica', 'B', 16);
        foreach ($valores as $valor) {
            if ($this->GetStringWidth(self::texto($valor)) > $ancho - 6 - 2 * $this->cMargin) {
                return 12.5;
            }
        }
        return 16;
    }

    // Fila de tabla: textos, anchos y alineaciones; los textos que no entran se recortan
    function fila(float $x, array $textos, array $anchos, array $alin, float $h, string $estilo = '', ?array $relleno = null, ?array $color = null)
    {
        $this->SetX($x);
        $this->SetFont('Helvetica', $estilo, 8.3);
        $this->tc($color ?? self::CARBON);
        if ($relleno) {
            $this->fc($relleno);
        }
        foreach ($textos as $i => $texto) {
            $this->Cell($anchos[$i], $h, $this->ajustar(self::texto((string) $texto), $anchos[$i]), 0, 0, $alin[$i], $relleno !== null);
        }
        $this->Ln($h);
    }

    function lineaBajo(float $x, float $w, ?array $color = null, float $grosor = 0.15)
    {
        $this->dc($color ?? self::BORDE);
        $this->SetLineWidth($grosor);
        $this->Line($x, $this->GetY(), $x + $w, $this->GetY());
    }

    // Etiqueta corta con fondo de color; devuelve su ancho
    function pastilla(float $x, float $y, string $texto, array $fondo, array $color): float
    {
        $this->SetFont('Helvetica', 'B', 7.2);
        $w = $this->GetStringWidth(self::texto($texto)) + 5;
        $this->fc($fondo);
        $this->RoundedRect($x, $y, $w, 4.8, 2.4, 'F');
        $this->SetXY($x, $y);
        $this->tc($color);
        $this->Cell($w, 4.8, self::texto($texto), 0, 0, 'C');
        return $w;
    }

    // ---------- Piezas de los documentos de ventas ----------
    // Las comparten el arqueo de una caja y las ventas por fechas: se ven igual y se corrigen en un lugar

    // Línea del color de la marca, de lado a lado
    protected function lineaDeMarca(float $y)
    {
        $this->dc(self::BRASA);
        $this->SetLineWidth(0.6);
        $this->Line(self::IZQ, $y, self::IZQ + self::ANCHO, $y);
    }

    // Arriba de la primera hoja: el logo y el nombre del negocio; a la derecha, qué documento es
    // y cuál (su número o su período)
    protected function membrete(string $negocio, string $detalle, string $titulo, string $subtitulo)
    {
        if (is_file($this->logo)) {
            $this->Image($this->logo, self::IZQ, 12, 20, 20);
        }
        // Debajo del nombre, los datos de la sucursal en una o dos líneas (una por renglón de $detalle). Sin
        // ellos, el nombre queda centrado a la altura del logo
        $lineas = array_slice(array_values(array_filter(explode("\n", $detalle), fn($linea) => trim($linea) !== '')), 0, 2);
        $this->SetXY(39, [18.5, 14.5, 12.5][count($lineas)]);
        $this->SetFont('Helvetica', 'B', 16);
        $this->tc(self::CARBON);
        $this->Cell(90, 7, $this->ajustar(self::texto($negocio), 90));
        $this->SetFont('Helvetica', '', 8.5);
        $this->tc(self::GRIS);
        foreach ($lineas as $i => $linea) {
            $this->SetXY(39, (count($lineas) === 1 ? 22 : 20) + $i * 4.5);
            $this->Cell(90, 4.5, $this->ajustar(self::texto($linea), 90));
        }

        $this->SetXY(130, 13);
        $this->SetFont('Helvetica', 'B', 13);
        $this->tc(self::BRASA);
        $this->Cell(70.9, 6, self::texto($titulo), 0, 0, 'R');
        $this->SetXY(130, 19.5);
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(70.9, 5.5, self::texto($subtitulo), 0, 0, 'R');
    }

    // Hoja que continúa el documento: encabezado corto
    protected function hojaNueva()
    {
        $this->AddPage();
        if (is_file($this->logo)) {
            $this->Image($this->logo, self::IZQ, 10, 10, 10);
        }
        $this->SetXY(28, 12);
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(120, 6, self::texto($this->tituloCorto));
        $this->lineaDeMarca(22);
    }

    // "3 · Bs 120.00", o la palabra que corresponde si no hubo ("Ninguna")
    protected static function cuantosYCuanto(int $cantidad, float $monto, string $ninguno): string
    {
        return $cantidad > 0 ? self::entero($cantidad) . ' · Bs ' . self::bs($monto) : $ninguno;
    }

    // Lo principal: cuánto se vendió y cómo se cobró
    protected function tarjetasDeVentas(float $y, int $ventas, float $total, float $efectivo, float $qr)
    {
        $ancho = (self::ANCHO - 2 * 4) / 3;
        $tarjetas = [
            ['Total vendido', 'Bs ' . self::bs($total), self::entero($ventas) . ($ventas === 1 ? ' venta' : ' ventas'), self::BRASA],
            ['Efectivo', 'Bs ' . self::bs($efectivo), '', self::CARBON],
            ['QR', 'Bs ' . self::bs($qr), '', self::CARBON],
        ];
        foreach ($tarjetas as $i => [$titulo, $valor, $detalle, $color]) {
            $this->tarjeta(self::IZQ + $i * ($ancho + 4), $y, $ancho, 19, $titulo, $valor, $detalle, $color);
        }
    }

    // Los productos vendidos, por categoría y al precio cobrado, en dos columnas, con el total al pie.
    // $productos son las filas de ReportesModel (categoría, producto, precio, cantidad y subtotal).
    // Devuelve dónde terminó
    protected function seccionDeProductos(float $y, array $productos, float $descuentos, float $total): float
    {
        if ($y + 30 > self::LIMITE) {
            $this->hojaNueva();
            $y = 27;
        }
        $this->seccion(self::IZQ, $y, 'Productos vendidos');
        $lineas = $this->lineasDeProductos($productos);
        if (!$lineas) {
            $this->SetXY(self::IZQ, $y + 7);
            $this->SetFont('Helvetica', '', 8.5);
            $this->tc(self::GRIS);
            $this->Cell(100, 6, self::texto('Sin ventas.'));
            return $y + 13;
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
        $suma = array_sum(array_map(fn($p) => (float) $p['subtotal'], $productos));
        $this->Cell(100, 6, $descuentos > 0
            ? self::texto('Productos Bs ' . self::bs($suma) . '  ·  descuentos Bs ' . self::bs($descuentos))
            : '');
        $this->SetFont('Helvetica', 'B', 11);
        $this->tc(self::CARBON);
        $this->Cell(self::ANCHO - 100, 6, self::texto('Total vendido   Bs ' . self::bs($total)), 0, 1, 'R');
        return $this->GetY();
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
            $lineas[] = ['cat', $cat['nombre'], self::entero($cantidad), $subtotal];
            foreach ($cat['filas'] as $f) {
                $lineas[] = ['prod', $f['nombre_menu'], self::entero((int) $f['cantidad']), (float) $f['precio'], (float) $f['subtotal'], $cat['nombre']];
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
}
