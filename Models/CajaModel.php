<?php
class CajaModel extends Mysql
{
    // Al cerrar, las presas cocidas que sobraron salen del inventario
    use MueveInventario;

    public function __construct()
    {
        parent::__construct();
    }

    // "dias_abierta" son los días de calendario que lleva abierta (0 = se abrió hoy), contados con el reloj de la base
    public function obtenerCajaAbierta(int $usuarioId)
    {
        $sql = "SELECT caja.*, DATEDIFF(CURDATE(), DATE(fecha_apertura)) AS dias_abierta
                FROM caja WHERE usuario_id = ? AND estado = 'abierta' ORDER BY id_caja DESC LIMIT 1";
        $resultado = $this->select1($sql, [$usuarioId]);
        return $resultado ? $resultado[0] : null;
    }

    // La base no admite dos cajas abiertas de la misma persona (índice único de la migración 06): si ya hay
    // una, el INSERT falla con el error 1062
    public function abrirCaja(int $usuarioId, float $fondoInicial = 0.0)
    {
        $sql = "INSERT INTO caja (usuario_id, fecha_apertura, fondo_inicial, estado) VALUES (?, NOW(), ?, 'abierta')";
        return $this->insert($sql, [$usuarioId, number_format($fondoInicial, 2, '.', '')]);
    }

    // Lo cobrado en una caja. Se cuenta por caja y no por horario: si dos personas tienen
    // caja abierta a la vez, cada una ve solo sus ventas. Lo usan el cierre y el arqueo.
    public function resumenVentasCaja(int $idCaja)
    {
        $sql = "SELECT
                COUNT(t.id_ticket) AS cantidad_tickets,
                COALESCE(SUM(t.total), 0) AS total_ventas,
                -- Solo el efectivo entra al cajón: lo cobrado por QR no se espera en el arqueo.
                -- El reparto entre efectivo y QR es el mismo de Inicio y de los reportes (RepartoDelCobro)
                COALESCE(SUM(" . RepartoDelCobro::efectivo() . "), 0) AS total_efectivo,
                COALESCE(SUM(" . RepartoDelCobro::qr() . "), 0) AS total_qr,
                COALESCE(SUM(CASE WHEN t.descuento > 0 THEN 1 ELSE 0 END), 0) AS num_descuentos
            FROM ticket t
            INNER JOIN venta v ON v.id_venta = t.venta_id
            WHERE v.caja_id = ?
              AND v.estado = 'vigente'"; // las ventas anuladas no cuentan: su dinero se devolvió
        $resultado = $this->select1($sql, [$idCaja]);
        return $resultado ? $resultado[0] : ['cantidad_tickets' => 0, 'total_ventas' => 0, 'total_efectivo' => 0, 'total_qr' => 0, 'num_descuentos' => 0];
    }

    // El dinero que salió del cajón durante el turno, sin las salidas anuladas
    public function salidasDeCaja(int $idCaja): array
    {
        $fila = $this->select("SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS total FROM salida_caja WHERE caja_id = ? AND estado = 'vigente'", [$idCaja]);
        return ['cantidad' => (int) ($fila['cantidad'] ?? 0), 'total' => round((float) ($fila['total'] ?? 0), 2)];
    }

    // Las tres últimas salidas vigentes de la caja (la más nueva primero), con quién las anotó
    public function ultimasSalidas(int $idCaja): array
    {
        $sql = "SELECT s.fecha, DATE(s.fecha) = CURDATE() AS de_hoy, s.motivo, s.detalle, s.monto, u.nombre AS quien
                FROM salida_caja s INNER JOIN usuario u ON u.id = s.usuario_id
                WHERE s.caja_id = ? AND s.estado = 'vigente'
                ORDER BY s.id_salida DESC LIMIT 3";
        return $this->select_all($sql, [$idCaja]);
    }

    // La salida que esa persona anotó con esa clave (el mismo envío que llega dos veces)
    public function salidaPorClave(string $clave, int $usuarioId)
    {
        return $this->select("SELECT id_salida, caja_id, monto, motivo, detalle FROM salida_caja WHERE clave_salida = ? AND usuario_id = ?", [$clave, $usuarioId]);
    }

    // Anota una salida de dinero en la caja que la pantalla mostraba ($idCajaVista), si es de la persona y sigue
    // abierta. La caja queda bloqueada hasta guardar (bloqueo compartido, como en el cobro): un cierre en el mismo
    // instante espera, y una salida nunca queda en una caja ya cerrada ni fuera de su cuadre.
    // Devuelve ['id_salida' => n], ['otra_caja' => true] o ['caja_cerrada' => true]
    public function registrarSalida(int $usuarioId, int $idCajaVista, float $monto, string $motivo, ?string $detalle, string $clave): array
    {
        return $this->transaccion(function () use ($usuarioId, $idCajaVista, $monto, $motivo, $detalle, $clave) {
            $caja = $this->select("SELECT usuario_id, estado FROM caja WHERE id_caja = ? LOCK IN SHARE MODE", [$idCajaVista]);
            if (!$caja || (int) $caja['usuario_id'] !== $usuarioId) {
                return ['otra_caja' => true];
            }
            if ($caja['estado'] !== 'abierta') {
                return ['caja_cerrada' => true];
            }
            $id = $this->insert("INSERT INTO salida_caja (caja_id, monto, motivo, detalle, usuario_id, clave_salida) VALUES (?, ?, ?, ?, ?, ?)",
                [$idCajaVista, number_format($monto, 2, '.', ''), $motivo, $detalle, $usuarioId, $clave]);
            return ['id_salida' => (int) $id];
        });
    }

    // Cierra la caja abierta de la persona: la bloquea, suma lo que pasó en el turno, compara con lo contado
    // y guarda todo, en una sola transacción. Devuelve el cierre, o null si no tiene caja abierta.
    // Debe haber en el cajón = cambio inicial + ventas en efectivo - salidas. Si la diferencia pasa la tolerancia
    // (en Bs, la pone el dueño), el cierre queda para revisar.
    // $idCajaVista es la caja que mostraba la pantalla: si la abierta es otra, no se cierra nada y se devuelve ['otra_caja' => true]
    // $presasSobrantes: las presas cocidas que sobraron (ya no se venden): salen del inventario como sobrante de este cierre
    public function cerrarCajaAbierta(int $usuarioId, int $idCajaVista, float $contado, float $tolerancia, int $presasSobrantes = 0): ?array
    {
        return $this->transaccion(function () use ($usuarioId, $idCajaVista, $contado, $tolerancia, $presasSobrantes) {
            // Primero el bloqueo y después las sumas: una anulación que llegue en este instante espera y, cuando
            // le toca, ve la caja cerrada y no pasa (la anulación bloquea la misma fila)
            $caja = $this->select("SELECT id_caja, fecha_apertura, fondo_inicial FROM caja
                                    WHERE usuario_id = ? AND estado = 'abierta' ORDER BY id_caja DESC LIMIT 1 FOR UPDATE", [$usuarioId]);
            if (!$caja) {
                return null;
            }
            $idCaja = (int) $caja['id_caja'];
            if ($idCaja !== $idCajaVista) {
                return ['otra_caja' => true];
            }
            $resumen = $this->resumenVentasCaja($idCaja);
            $salidas = $this->salidasDeCaja($idCaja);
            $centavos = fn($monto) => (int) round((float) $monto * 100);

            $fondo = round((float) $caja['fondo_inicial'], 2);
            $ventasEfectivo = round((float) $resumen['total_efectivo'], 2);
            $esperado = ($centavos($fondo) + $centavos($ventasEfectivo) - $centavos($salidas['total'])) / 100;
            $diferencia = ($centavos($contado) - $centavos($esperado)) / 100;
            // Hasta la tolerancia, justa, no se marca; un centavo más, sí
            $revisar = abs($centavos($diferencia)) > $centavos($tolerancia);
            $motivo = $revisar ? 'La diferencia pasa la tolerancia de ' . formatoBs($tolerancia) . '.' : null;

            $this->update("UPDATE caja SET
                    fecha_cierre = NOW(),
                    total_vendido = ?, ventas_efectivo = ?, ventas_qr = ?, total_salidas = ?,
                    efectivo_esperado = ?, efectivo_declarado = ?, diferencia = ?, tolerancia = ?,
                    cantidad_tickets = ?, num_descuentos = ?,
                    score_anomalia = NULL, es_anomalia = ?, motivo_anomalia = ?,
                    estado = 'cerrada', cerrado_por = ?
                WHERE id_caja = ?", [
                round((float) $resumen['total_ventas'], 2), $ventasEfectivo, round((float) $resumen['total_qr'], 2), $salidas['total'],
                $esperado, $contado, $diferencia, $tolerancia,
                (int) $resumen['cantidad_tickets'], (int) $resumen['num_descuentos'],
                $revisar ? 1 : 0, $motivo,
                $usuarioId, $idCaja,
            ]);
            $this->anotarSobrante($idCaja, $presasSobrantes, $usuarioId);
            $cierre = $this->select("SELECT fecha_cierre FROM caja WHERE id_caja = ?", [$idCaja]);

            return [
                'id_caja' => $idCaja,
                'fecha_apertura' => $caja['fecha_apertura'],
                'fecha_cierre' => $cierre['fecha_cierre'],
                'fondo_inicial' => $fondo,
                'total_vendido' => round((float) $resumen['total_ventas'], 2),
                'ventas_efectivo' => $ventasEfectivo,
                'ventas_qr' => round((float) $resumen['total_qr'], 2),
                'total_salidas' => $salidas['total'],
                'esperado' => $esperado,
                'diferencia' => $diferencia,
                'tolerancia' => $tolerancia,
                'cantidad_tickets' => (int) $resumen['cantidad_tickets'],
                'num_descuentos' => (int) $resumen['num_descuentos'],
                'es_anomalia' => $revisar,
                'motivo' => $motivo,
            ];
        });
    }

    // Las presas cocidas que ya se anotaron hoy como sobrante al cerrar otras cajas: la pantalla lo dice antes de
    // preguntar, para que dos cierres del mismo día no cuenten dos veces las mismas presas
    public function sobrantesDeHoy(): int
    {
        return (int) $this->select("SELECT COALESCE(-SUM(cantidad), 0) AS presas FROM movimiento_inventario
                                     WHERE tipo = 'salida' AND motivo = 'sobrante' AND fecha >= CURDATE()")['presas'];
    }

    // La segunda opinión del modelo de IA, cuando respondió: su puntaje y, si vio algo raro, la marca para revisar
    public function guardarOpinionIA(int $idCaja, $score, bool $esAnomalia, ?string $motivo)
    {
        return $this->update("UPDATE caja SET score_anomalia = ?, es_anomalia = ?, motivo_anomalia = ? WHERE id_caja = ?",
            [$score, $esAnomalia ? 1 : 0, $motivo, $idCaja]);
    }

    // Los cierres con ventas en efectivo, para entrenar el modelo de IA (con los totales que se guardaron al cerrar)
    public function historicoParaEntrenamiento()
    {
        $sql = "SELECT
                    id_caja,
                    TIMESTAMPDIFF(MINUTE, fecha_apertura, fecha_cierre) / 60 AS duracion_turno_horas,
                    HOUR(fecha_cierre) AS hora_cierre,
                    cantidad_tickets,
                    num_descuentos,
                    ventas_efectivo,
                    total_vendido,
                    diferencia
                FROM caja
                WHERE estado = 'cerrada' AND ventas_efectivo > 0";
        return $this->select_all($sql);
    }
}
