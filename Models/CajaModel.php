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
    // una, el INSERT falla con el error 1062 y no cambia nada. En la misma transacción, las cajas de hoy que ya se
    // cerraron dejan de compararse con el pronóstico: ese día tiene ahora otro turno (dejarDeCompararElDia). Eso va
    // primero: su lectura bloquea las cajas, así dos aperturas al mismo tiempo hacen fila en vez de trabarse, y un
    // cierre que se está guardando termina antes (si se compara, aquí se deshace; si todavía no, ya verá esta caja)
    // Abre la caja de esa persona y devuelve su número; 0 si no se abrió porque la persona está dada de baja
    public function abrirCaja(int $usuarioId, float $fondoInicial = 0.0)
    {
        try {
            return $this->transaccion(function () use ($usuarioId, $fondoInicial) {
                $this->dejarDeCompararElDia();
                // A quien están dando de baja en este mismo instante no se le abre una caja: quedaría abierta sin
                // nadie que pueda entrar a cerrarla. La fila de la persona se lee con el mismo bloqueo compartido
                // que toma la llave foránea al guardar la caja (y en el mismo orden, después de las cajas del día):
                // si la baja está a medio hacer, espera a que termine y ve cómo quedó. Si está de baja no queda
                // nada hecho: la transacción se revierte entera, también lo que dejó de compararse
                $persona = $this->select("SELECT estado FROM usuario WHERE id = ? LOCK IN SHARE MODE", [$usuarioId]);
                if (!$persona || (int) $persona['estado'] !== 1) {
                    throw new CajaDeAlguienDeBaja();
                }
                return $this->insert("INSERT INTO caja (usuario_id, fecha_apertura, fondo_inicial, estado) VALUES (?, NOW(), ?, 'abierta')",
                    [$usuarioId, number_format($fondoInicial, 2, '.', '')]);
            });
        } catch (CajaDeAlguienDeBaja $e) {
            return 0;
        }
    }

    // El cierre compara las presas vendidas con el pronóstico de todo el día solo si su caja fue la única del día
    // hasta ese momento (comparacionAlCerrar). Si después ese mismo día se abre otra caja (un cambio de turno), esa
    // caja ya no fue el día entero y la comparación deja de valer: se quita, con lo que dependía de ella: la marca
    // "Se vendió bastante menos de lo esperado" y la opinión de la IA, que la usó como una de sus variables. Lo demás
    // queda (la tolerancia sigue marcando). Las que el administrador ya revisó no se tocan: su revisión se hizo
    // mirando esa comparación
    private function dejarDeCompararElDia(): void
    {
        $cajas = $this->select_all("SELECT id_caja, motivo_anomalia, ia_variable FROM caja
                                     WHERE estado = 'cerrada' AND pronostico_noche IS NOT NULL AND revision IS NULL
                                       AND fecha_apertura >= CURDATE() AND fecha_apertura < CURDATE() + INTERVAL 1 DAY
                                     ORDER BY id_caja FOR UPDATE");
        foreach ($cajas as $caja) {
            $quitar = [RevisionCierre::MOTIVO_VENTAS_BAJAS];
            if ($caja['ia_variable'] !== null) {
                $quitar[] = RevisionCierre::MOTIVO_IA; // la IA la había visto distinta: su opinión ya no vale
            }
            $motivo = trim(preg_replace('/\s+/', ' ', str_replace($quitar, '', (string) $caja['motivo_anomalia'])));
            $this->update("UPDATE caja SET pronostico_noche = NULL, score_anomalia = NULL, ia_variable = NULL, es_anomalia = ?, motivo_anomalia = ?
                           WHERE id_caja = ?", [$motivo === '' ? 0 : 1, $motivo === '' ? null : $motivo, (int) $caja['id_caja']]);
        }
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

    // Una salida vigente que esa persona anotó hace un momento en esa caja (todavía abierta) con el mismo monto y
    // para lo mismo: lo más probable es que sea la misma, anotada dos veces. El detalle no se compara: la segunda
    // vez se suele escribir distinto ("gas", "para el gas"). Solo sirve para preguntar antes de anotar otra.
    // No cuenta la que lleva la misma clave: es este mismo envío, que llegó dos veces en el mismo instante (el
    // otro acaba de guardarla); a ese no se le pregunta nada: sigue y recibe "ya estaba anotada", como siempre
    public const MINUTOS_SALIDA_PARECIDA = 10;

    public function salidaParecida(int $idCaja, int $usuarioId, float $monto, string $motivo, string $clave)
    {
        return $this->select("SELECT s.fecha, s.detalle
                                FROM salida_caja s
                                INNER JOIN caja c ON c.id_caja = s.caja_id
                               WHERE s.caja_id = ? AND s.usuario_id = ? AND s.estado = 'vigente' AND s.motivo = ? AND s.monto = ?
                                 AND s.clave_salida <> ?
                                 AND s.fecha >= NOW() - INTERVAL " . self::MINUTOS_SALIDA_PARECIDA . " MINUTE
                                 AND c.estado = 'abierta' AND c.usuario_id = s.usuario_id
                               ORDER BY s.id_salida DESC LIMIT 1", [$idCaja, $usuarioId, $motivo, number_format($monto, 2, '.', ''), $clave]);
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
            $fuera = abs($centavos($diferencia)) > $centavos($tolerancia);
            $motivos = $fuera ? ['La diferencia pasa la tolerancia de ' . formatoBs($tolerancia) . '.'] : [];
            // Las presas vendidas contra el pronóstico de ese día: si se vendió bastante menos de lo esperado, también
            // queda para revisar, aunque el cajón cuadre (pueden ser ventas sin registrar)
            $comparacion = (int) $resumen['cantidad_tickets'] > 0 ? $this->comparacionAlCerrar($idCaja, (string) $caja['fecha_apertura']) : null;
            if (RevisionCierre::ventasBajas($comparacion)) {
                $motivos[] = RevisionCierre::MOTIVO_VENTAS_BAJAS;
            }
            $revisar = (bool) $motivos;
            $motivo = $motivos ? implode(' ', $motivos) : null;

            $this->update("UPDATE caja SET
                    fecha_cierre = NOW(),
                    total_vendido = ?, ventas_efectivo = ?, ventas_qr = ?, total_salidas = ?,
                    efectivo_esperado = ?, efectivo_declarado = ?, diferencia = ?, tolerancia = ?,
                    cantidad_tickets = ?, num_descuentos = ?,
                    score_anomalia = NULL, ia_variable = NULL, pronostico_noche = ?, es_anomalia = ?, motivo_anomalia = ?,
                    estado = 'cerrada', cerrado_por = ?
                WHERE id_caja = ?", [
                round((float) $resumen['total_ventas'], 2), $ventasEfectivo, round((float) $resumen['total_qr'], 2), $salidas['total'],
                $esperado, $contado, $diferencia, $tolerancia,
                (int) $resumen['cantidad_tickets'], (int) $resumen['num_descuentos'],
                $comparacion['noche'] ?? null, $revisar ? 1 : 0, $motivo,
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

    // Las presas vendidas en la caja contra el pronóstico de su día (el día en que se abrió), al cerrarla. Se compara
    // solo si fue la única caja del día hasta ahora (ninguna otra está abierta ni vendió ese día), porque el
    // pronóstico es de todo el día; con el último de Chronos-2 de la noche anterior o de la de antes, como Inicio.
    // null si no se puede comparar; si no, ['noche', 'presas', 'p10', 'p50', 'p90']
    private function comparacionAlCerrar(int $idCaja, string $apertura): ?array
    {
        $dia = substr($apertura, 0, 10);
        $otras = $this->select("SELECT
                (SELECT COUNT(*) FROM caja WHERE estado = 'abierta' AND id_caja <> ?) AS abiertas,
                (SELECT COUNT(*) FROM venta WHERE estado = 'vigente' AND caja_id <> ? AND fecha_venta >= ? AND fecha_venta < ?) AS ventas",
            [$idCaja, $idCaja, $dia, date('Y-m-d', strtotime("$dia +1 day"))]);
        if ((int) $otras['abiertas'] > 0 || (int) $otras['ventas'] > 0) {
            return null;
        }
        $fila = $this->select("SELECT MAX(noche) AS noche FROM pronostico WHERE metodo = 'chronos2' AND fecha = ? AND noche < ? AND noche >= ?",
            [$dia, $dia, date('Y-m-d', strtotime("$dia -2 days"))]);
        return $fila && $fila['noche'] !== null ? $this->contraLaNoche($idCaja, $dia, (string) $fila['noche']) : null;
    }

    // Las presas vendidas en la caja y el rango del pronóstico de esa noche para el día de la caja
    private function contraLaNoche(int $idCaja, string $dia, string $noche): ?array
    {
        $fila = $this->select("SELECT p10, p50, p90 FROM pronostico WHERE metodo = 'chronos2' AND noche = ? AND fecha = ?", [$noche, $dia]);
        return $fila ? ['noche' => $noche, 'presas' => $this->presasVendidas($idCaja), 'p10' => (float) $fila['p10'], 'p50' => (float) $fila['p50'], 'p90' => (float) $fila['p90']] : null;
    }

    // Las presas de pollo que salieron con las ventas de la caja: lo que devolvió una anulación ya está restado (la
    // misma cuenta que el pollo del arqueo y que la serie del pronóstico)
    private function presasVendidas(int $idCaja): int
    {
        return (int) $this->select("SELECT COALESCE(-SUM(m.cantidad), 0) AS presas FROM venta v
                                     INNER JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                                     INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                                     WHERE v.caja_id = ? AND a.tipo = 'pollo'", [$idCaja])['presas'];
    }

    // Todo lo que mira la revisión de un cierre (RevisionCierre), de una caja cerrada; null si no existe o sigue
    // abierta. Lo usan el cierre (la causa probable que ve el administrador), la ventana "Revisar cierre" y el arqueo:
    // así los tres dicen lo mismo. La comparación con el pronóstico es la que se hizo al cerrar (pronostico_noche)
    public function turnoParaRevisar(int $idCaja): ?array
    {
        $caja = $this->select("SELECT fecha_apertura, fecha_cierre, fondo_inicial, ventas_qr, efectivo_esperado, efectivo_declarado, diferencia,
                                      tolerancia, score_anomalia, ia_variable, pronostico_noche
                               FROM caja WHERE id_caja = ? AND estado = 'cerrada'", [$idCaja]);
        if (!$caja) {
            return null;
        }
        $ventas = array_map(fn(array $venta) => ['pedido' => (int) $venta['pedido'], 'efectivo' => (float) $venta['efectivo'], 'qr' => (float) $venta['qr']],
            $this->select_all("SELECT COALESCE(t.numero_pedido, v.id_venta) AS pedido, " . RepartoDelCobro::efectivo() . " AS efectivo, " . RepartoDelCobro::qr() . " AS qr
                               FROM venta v LEFT JOIN ticket t ON t.venta_id = v.id_venta
                               WHERE v.caja_id = ? AND v.estado = 'vigente' ORDER BY v.id_venta", [$idCaja]));
        $motivos = motivosDeSalida();
        $salidas = array_map(fn(array $salida) => ['monto' => (float) $salida['monto'],
                'que' => ($motivos[$salida['motivo']] ?? $salida['motivo']) . (trim((string) $salida['detalle']) !== '' ? ' · ' . trim((string) $salida['detalle']) : '')],
            $this->select_all("SELECT monto, motivo, detalle FROM salida_caja WHERE caja_id = ? AND estado = 'vigente' ORDER BY id_salida", [$idCaja]));
        $extra = $this->select("SELECT
                (SELECT COUNT(*) FROM venta WHERE caja_id = ? AND estado = 'anulada') AS anuladas,
                (SELECT COUNT(*) FROM movimiento_inventario m INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                  WHERE a.tipo = 'pollo' AND (m.caja_id = ? OR m.venta_id IN (SELECT id_venta FROM venta WHERE caja_id = ?))) AS movimientos,
                (SELECT COALESCE(-SUM(m.cantidad), 0) FROM movimiento_inventario m INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                  WHERE a.tipo = 'pollo' AND m.caja_id = ? AND m.motivo = 'sobrante') AS sobrante",
            [$idCaja, $idCaja, $idCaja, $idCaja]);
        // El último conteo del pollo durante el turno que encontró presas de menos (el faltante que nadie explicó)
        $conteo = $this->select("SELECT DATE_FORMAT(m.fecha, '%H:%i') AS hora, -m.cantidad AS falto FROM movimiento_inventario m
                                  INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                                  WHERE a.tipo = 'pollo' AND m.tipo = 'conteo' AND m.cantidad < 0 AND m.fecha >= ? AND m.fecha <= ?
                                  ORDER BY m.fecha DESC, m.id_movimiento DESC LIMIT 1", [$caja['fecha_apertura'], $caja['fecha_cierre']]);
        return [
            'apertura' => (string) $caja['fecha_apertura'],
            'cierre' => (string) $caja['fecha_cierre'],
            'diferencia' => (float) $caja['diferencia'],
            // Los cierres de antes del módulo Caja no guardaron tolerancia (regía el 15 %): cualquier diferencia cuenta
            'tolerancia' => (float) ($caja['tolerancia'] ?? 0),
            'fondo' => (float) $caja['fondo_inicial'],
            'ventas_qr' => (float) $caja['ventas_qr'],
            'contado' => (float) $caja['efectivo_declarado'],
            'esperado' => (float) $caja['efectivo_esperado'],
            'anuladas' => (int) $extra['anuladas'],
            'ventas' => $ventas,
            'salidas' => $salidas,
            'contra' => $caja['pronostico_noche'] === null ? null : $this->contraLaNoche($idCaja, substr((string) $caja['fecha_apertura'], 0, 10), (string) $caja['pronostico_noche']),
            'pollo' => (int) $extra['movimientos'] === 0 ? null : ['sobrante' => (int) $extra['sobrante'],
                'conteo' => $conteo ? ['hora' => (string) $conteo['hora'], 'falto' => (int) $conteo['falto']] : null],
            'ia_puntaje' => $caja['score_anomalia'] === null ? null : (float) $caja['score_anomalia'],
            // La IA guarda la variable solo cuando dijo que el cierre es distinto ('' si no supo cuál)
            'ia_distinto' => $caja['ia_variable'] !== null,
            'ia_variable' => (string) ($caja['ia_variable'] ?? ''),
        ];
    }

    // Las presas cocidas que ya se anotaron hoy como sobrante al cerrar otras cajas: la pantalla lo dice antes de
    // preguntar, para que dos cierres del mismo día no cuenten dos veces las mismas presas
    public function sobrantesDeHoy(): int
    {
        return (int) $this->select("SELECT COALESCE(-SUM(cantidad), 0) AS presas FROM movimiento_inventario
                                     WHERE tipo = 'salida' AND motivo = 'sobrante' AND fecha >= CURDATE()")['presas'];
    }

    // La segunda opinión del modelo de IA, cuando respondió: su puntaje, si vio algo raro la marca para revisar, y lo
    // que hizo distinto al cierre ($variable, solo si lo vio distinto; '' si no supo cuál). Se suma a lo que la caja
    // tiene ahora, leída bloqueada (no a lo que tenía al cerrar). $noche es la comparación con el pronóstico que miró
    // la IA: si mientras pensaba se abrió otra caja ese día y la comparación se quitó, su opinión tampoco vale y no se
    // guarda. Devuelve cómo quedó la caja: ['es_anomalia' => bool, 'motivo' => texto o null]
    public function guardarOpinionIA(int $idCaja, $score, bool $distinta, ?string $variable, ?string $noche): array
    {
        return $this->transaccion(function () use ($idCaja, $score, $distinta, $variable, $noche) {
            $caja = $this->select("SELECT es_anomalia, motivo_anomalia, pronostico_noche FROM caja WHERE id_caja = ? FOR UPDATE", [$idCaja]);
            $marcada = (int) $caja['es_anomalia'] === 1;
            $motivo = $caja['motivo_anomalia'] === null ? null : (string) $caja['motivo_anomalia'];
            if ($caja['pronostico_noche'] === $noche) {
                if ($distinta) {
                    $marcada = true;
                    $motivo = trim(($motivo ?? '') . ' ' . RevisionCierre::MOTIVO_IA);
                }
                $this->update("UPDATE caja SET score_anomalia = ?, ia_variable = ?, es_anomalia = ?, motivo_anomalia = ? WHERE id_caja = ?",
                    [$score, $distinta ? $variable : null, $marcada ? 1 : 0, $motivo, $idCaja]);
            }
            return ['es_anomalia' => $marcada, 'motivo' => $motivo];
        });
    }

    // Los cierres con los que aprende la IA: con ventas en efectivo, comparados con el pronóstico (si no, su "ventas
    // contra el pronóstico" sería un 1 puesto a mano: en la evaluación de los controles de la caja, la IA aprendió solo
    // con cierres comparados, y con 14 cierres en 1 marcaba el doble de cierres normales) y sin los que el
    // administrador confirmó como "Era cierto" (aprende cómo es un cierre normal). Los que quedaron para revisar y
    // nadie revisó sí entran: en la evaluación, sacarlos no hacía falta
    private const PARA_APRENDER = "c.estado = 'cerrada' AND c.ventas_efectivo > 0 AND (c.revision IS NULL OR c.revision <> 'cierto')
        AND EXISTS (SELECT 1 FROM pronostico p WHERE p.metodo = 'chronos2' AND p.noche = c.pronostico_noche
                       AND p.fecha = DATE(c.fecha_apertura) AND p.p50 > 0)";

    // Cuántos cierres hay para que aprenda la IA (los de datosParaLaIA)
    public function cierresParaAprender(): int
    {
        return (int) $this->select("SELECT COUNT(*) AS cierres FROM caja c WHERE " . self::PARA_APRENDER)['cierres'];
    }

    // Lo que necesita el modelo de IA de cada cierre: de uno ($idCaja, al cerrarlo) o de los cierres con los que
    // aprende (PARA_APRENDER), en orden. Los mismos datos al cerrar y al aprender: los totales que se guardaron al
    // cerrar, las anuladas, los descuentos en Bs (lo que sumaban los productos menos lo cobrado, como el arqueo), las
    // presas vendidas y lo más probable del pronóstico con el que se comparó al cerrar
    public function datosParaLaIA(?int $idCaja = null): array
    {
        // La hora del cierre se cuenta desde el comienzo del día en que se abrió la caja: un cierre a las 00:30 del día
        // siguiente es 24.5, más tarde que uno a las 23:00 (con la hora del reloj sería 0, el más temprano de todos)
        $sql = "SELECT c.id_caja, c.diferencia, c.ventas_efectivo, c.total_vendido, c.ventas_qr, c.total_salidas, c.cantidad_tickets,
                    c.pronostico_noche,
                    TIMESTAMPDIFF(MINUTE, c.fecha_apertura, c.fecha_cierre) / 60 AS duracion_turno_horas,
                    TIMESTAMPDIFF(MINUTE, DATE(c.fecha_apertura), c.fecha_cierre) / 60 AS hora_cierre,
                    (SELECT COUNT(*) FROM venta v WHERE v.caja_id = c.id_caja AND v.estado = 'anulada') AS anuladas,
                    (SELECT COALESCE(SUM((SELECT SUM(dv.subtotal) FROM detalle_venta dv WHERE dv.venta_id = v.id_venta) - v.total_venta), 0)
                       FROM venta v INNER JOIN ticket t ON t.venta_id = v.id_venta
                      WHERE v.caja_id = c.id_caja AND v.estado = 'vigente' AND t.descuento > 0) AS descuentos_bs,
                    (SELECT COALESCE(-SUM(m.cantidad), 0) FROM venta v
                       INNER JOIN movimiento_inventario m ON m.venta_id = v.id_venta
                       INNER JOIN articulo a ON a.id_articulo = m.articulo_id
                      WHERE v.caja_id = c.id_caja AND a.tipo = 'pollo') AS presas,
                    (SELECT p.p50 FROM pronostico p
                      WHERE p.metodo = 'chronos2' AND p.noche = c.pronostico_noche AND p.fecha = DATE(c.fecha_apertura)) AS p50
                FROM caja c
                WHERE " . ($idCaja === null ? self::PARA_APRENDER . " ORDER BY c.id_caja" : "c.estado = 'cerrada' AND c.id_caja = ?");
        return $this->select_all($sql, $idCaja === null ? [] : [$idCaja]);
    }
}

// Quien quiso abrir una caja está dado de baja: la apertura se revierte entera (abrirCaja devuelve 0)
class CajaDeAlguienDeBaja extends RuntimeException
{
}
