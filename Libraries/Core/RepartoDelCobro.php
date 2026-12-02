<?php
// Cómo se reparte lo cobrado en una venta entre el efectivo (lo que entra al cajón) y el QR, escrito en un solo
// lugar: lo usan el cierre de caja y el arqueo (CajaModel), el panel de Inicio (InicioModel) y los reportes
// (ReportesModel), así no pueden dar números distintos. En un pago mixto, cada parte es lo que se anotó al
// cobrar; en uno en efectivo o por QR, todo el total va a ese lado.
class RepartoDelCobro
{
    // La parte en efectivo de una venta, como expresión SQL. $venta es cómo se llama la tabla venta en la consulta
    public static function efectivo(string $venta = 'v'): string
    {
        $v = self::nombre($venta);
        return "CASE $v.metodo_pago WHEN 'qr' THEN 0 WHEN 'mixto' THEN COALESCE($v.monto_efectivo, 0) ELSE $v.total_venta END";
    }

    // La parte cobrada por QR (no entra al cajón)
    public static function qr(string $venta = 'v'): string
    {
        $v = self::nombre($venta);
        return "CASE $v.metodo_pago WHEN 'qr' THEN $v.total_venta WHEN 'mixto' THEN COALESCE($v.monto_qr, 0) ELSE 0 END";
    }

    // El nombre de la tabla va escrito dentro de la consulta: solo se aceptan letras y guion bajo
    private static function nombre(string $venta): string
    {
        if (!preg_match('/\A[a-z_]+\z/', $venta)) {
            throw new InvalidArgumentException('Nombre de tabla no válido: ' . $venta);
        }
        return $venta;
    }
}
