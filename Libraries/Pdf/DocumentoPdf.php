<?php
// Base de los documentos PDF del sistema: colores de la marca, letras con tilde y piezas comunes
// (títulos de sección, tarjetas, filas de tabla). Los reportes que vengan la reutilizan.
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

    protected string $pie = '';

    // FPDF escribe en Windows-1252: así salen bien las tildes y la ñ
    public static function texto(string $s): string
    {
        $convertido = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        return $convertido === false ? '' : $convertido;
    }

    public static function bs(float $monto): string
    {
        return number_format($monto, 2, '.', ',');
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

    // Recuadro con un título chico, un número grande y, si hay, una línea de detalle
    function tarjeta(float $x, float $y, float $w, float $h, string $titulo, string $valor, string $detalle = '', array $colorValor = self::CARBON)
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
        $this->SetFont('Helvetica', 'B', $h >= 18 ? 16 : 12.5);
        $this->tc($colorValor);
        $this->Cell($w - 8, 7, $this->ajustar(self::texto($valor), $w - 6));
        if ($detalle !== '') {
            $this->SetXY($x + 4, $y + 14);
            $this->SetFont('Helvetica', '', 7.2);
            $this->tc(self::GRIS);
            $this->Cell($w - 8, 3.6, $this->ajustar(self::texto($detalle), $w - 6));
        }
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
}
