<?php
// La revisión de un cierre de caja: la causa probable de la diferencia (por qué pudo faltar o sobrar dinero, en
// palabras y con qué mirar) y la verificación del turno (el efectivo, las ventas contra el pronóstico, el pollo y la
// IA). Es la verificación triangulada del cierre: el efectivo contado, las presas y el pronóstico, juntos. Las reglas
// comparan en centavos: una causa solo se nombra si la diferencia es justo ese monto. Lo usan el cierre de caja, la
// ventana "Revisar cierre" de Reportes y el arqueo en PDF: así los tres dicen lo mismo
class RevisionCierre
{
    // Los billetes de Bolivia: si falta o sobra justo uno, se nombra
    const BILLETES = [200, 100, 50, 20, 10];
    // "Bastante menos de lo esperado": más de un 10 % por debajo del límite de abajo del rango del pronóstico (con
    // las ventas de 2025, unos 2 días por mes; sin el margen serían el doble, varios por muy pocas presas)
    const MARGEN_VENTAS_BAJAS = 0.10;
    // Cuántos números de pedido se nombran cuando varios coinciden
    const PEDIDOS_A_NOMBRAR = 3;
    // El ejemplo de "¿Qué pasó?" cuando no hay una causa probable
    const EJEMPLO = 'Por ejemplo: se olvidó anotar un gasto';
    // Dos de los motivos que guarda el cierre, escritos en un solo lugar: si ese día se abre otra caja, la
    // comparación con el pronóstico deja de valer y estos dos se quitan (CajaModel::dejarDeCompararElDia)
    const MOTIVO_VENTAS_BAJAS = 'Se vendió bastante menos de lo esperado.';
    const MOTIVO_IA = 'Este cierre es distinto a los habituales.';
    // Lo que dice la IA de cada variable, si el cierre tuvo más (+) o menos (-) que de costumbre
    const VARIABLES_IA = [
        'diferencia_relativa' => ['sobró más efectivo que de costumbre', 'faltó más efectivo que de costumbre'],
        'cantidad_tickets' => ['más ventas que de costumbre', 'menos ventas que de costumbre'],
        'ticket_promedio' => ['ventas más grandes que de costumbre', 'ventas más chicas que de costumbre'],
        'descuentos_bs' => ['más descuentos que de costumbre', 'menos descuentos que de costumbre'],
        'anuladas' => ['más ventas anuladas que de costumbre', 'menos ventas anuladas que de costumbre'],
        'parte_qr' => ['más cobros por QR que de costumbre', 'menos cobros por QR que de costumbre'],
        'salidas_bs' => ['salió más dinero del cajón que de costumbre', 'salió menos dinero del cajón que de costumbre'],
        'ventas_vs_pronostico' => ['se vendió más de lo pronosticado', 'se vendió menos de lo pronosticado'],
        'duracion_turno_horas' => ['un turno más largo que de costumbre', 'un turno más corto que de costumbre'],
        'hora_cierre' => ['cerró más tarde que de costumbre', 'cerró más temprano que de costumbre'],
    ];

    // ¿Se vendió bastante menos de lo esperado? $contra: las presas vendidas y el rango del pronóstico de ese día
    // (['presas' => …, 'p10' => …, 'p50' => …, 'p90' => …]) o null si no se puede comparar
    public static function ventasBajas(?array $contra): bool
    {
        return $contra !== null && (float) $contra['presas'] < (float) $contra['p10'] * (1 - self::MARGEN_VENTAS_BAJAS);
    }

    // La causa probable, o null si no hay nada que explicar (el cajón está dentro de la tolerancia y las ventas, en
    // su rango). $turno: diferencia, tolerancia, fondo (el cambio inicial), ventas_qr, anuladas (cuántas),
    // ventas (las vigentes: [['pedido' => número, 'efectivo' => Bs, 'qr' => Bs], …], en orden), salidas (las
    // vigentes: [['monto' => Bs, 'que' => 'Gasto · para el gas'], …]), contra (ver ventasBajas) y, si está,
    // ia_distinto e ia_variable (lo que vio la IA). Devuelve ['texto' => …, 'mirar' => …, 'ejemplo' => …] (el
    // ejemplo es para "¿Qué pasó?" de la revisión)
    public static function causaProbable(array $turno): ?array
    {
        $dif = self::centavos($turno['diferencia']);
        $fuera = abs($dif) > self::centavos($turno['tolerancia']);
        $bajas = self::ventasBajas($turno['contra']);
        if (!$fuera) {
            $cajon = $dif === 0 ? 'El cajón cuadra' : 'El cajón está dentro de la tolerancia';
            if ($bajas) {
                return self::porVentasBajas($turno, "$cajon, pero se vendió");
            }
            if (empty($turno['ia_distinto'])) {
                return null;
            }
            // Solo la IA lo vio raro: se dice lo que más se alejó de lo habitual (no es por qué lo marcó el bosque), y
            // la verificación del turno muestra el resto
            $porque = self::queVioLaIA((string) ($turno['ia_variable'] ?? ''));
            return ['texto' => "$cajon, pero la IA vio este cierre distinto a los habituales" . ($porque !== '' ? " (lo que más se aleja: $porque)" : '') . '.',
                    'mirar' => 'Mira la verificación del turno: si todo estaba bien, fue una falsa alarma.',
                    'ejemplo' => 'Por ejemplo: hubo una feria y se vendió más'];
        }
        $monto = formatoBs(abs($dif) / 100);
        if ($dif > 0 && $turno['ventas_qr'] > 0 && $dif === self::centavos($turno['ventas_qr'])) {
            return ['texto' => "Sobra justo lo cobrado por QR ($monto).",
                    'mirar' => '¿Se contó el QR como efectivo? El QR no entra al cajón.',
                    'ejemplo' => 'Por ejemplo: se contó el QR como efectivo'];
        }
        // Un pago anotado del otro lado: lo que sobra es la parte por QR de un pedido (se pagó en efectivo), o lo que
        // falta es la parte en efectivo de un pedido (se pagó por QR, o no se cobró)
        $lado = $dif > 0 ? 'qr' : 'efectivo';
        $pedidos = array_values(array_filter($turno['ventas'], fn(array $venta) => self::centavos($venta[$lado]) === abs($dif)));
        if ($pedidos) {
            $cuales = self::pedidos($pedidos);
            return $dif > 0
                ? ['texto' => "Sobra justo lo cobrado por QR $cuales ($monto).",
                   'mirar' => '¿Ese cliente pagó en efectivo? Revisa si ese pago por QR llegó.',
                   'ejemplo' => 'Por ejemplo: el cliente pagó en efectivo y se anotó QR']
                : ['texto' => "Falta justo lo cobrado en efectivo $cuales ($monto).",
                   'mirar' => '¿Se cobró por QR o no se cobró? Revisa los pagos por QR.',
                   'ejemplo' => 'Por ejemplo: el cliente pagó por QR y se anotó efectivo'];
        }
        if ($dif < 0 && $turno['fondo'] > 0 && -$dif === self::centavos($turno['fondo'])) {
            return ['texto' => "Falta justo el cambio inicial ($monto).",
                    'mirar' => '¿Se contó sin el cambio, o el cambio se guardó aparte?',
                    'ejemplo' => 'Por ejemplo: el cambio se guardó aparte'];
        }
        if ($dif > 0) {
            foreach ($turno['salidas'] as $salida) {
                if (self::centavos($salida['monto']) === $dif) {
                    return ['texto' => "Sobra justo una salida anotada ($monto: {$salida['que']}).",
                            'mirar' => '¿Ese dinero no salió del cajón? Si fue así, anula la salida en Tickets.',
                            'ejemplo' => 'Por ejemplo: la salida se anotó dos veces'];
                }
            }
        }
        foreach (self::BILLETES as $billete) {
            if (abs($dif) === $billete * 100) {
                return $dif < 0
                    ? ['texto' => 'Falta justo un billete de ' . formatoBs($billete) . '.', 'mirar' => 'Puede ser un cambio dado de más o un gasto que no se anotó como salida.',
                       'ejemplo' => 'Por ejemplo: dio ' . formatoBs($billete) . ' de más en un cambio']
                    : ['texto' => 'Sobra justo un billete de ' . formatoBs($billete) . '.', 'mirar' => 'Puede ser un cambio dado de menos o una venta que no se registró.',
                       'ejemplo' => 'Por ejemplo: una venta que no se registró'];
            }
        }
        if ($bajas) {
            return self::porVentasBajas($turno, 'Además, se vendió');
        }
        return ['texto' => 'La diferencia no coincide con lo cobrado por QR, con un pedido, con el cambio inicial, con una salida ni con un billete.',
                'mirar' => 'Pregunta a quien cerró la caja y revisa las ventas del turno.',
                'ejemplo' => self::EJEMPLO];
    }

    // La verificación del turno, una línea por cada parte: ['que', 'texto', 'estado' ('bien', 'revisar', 'bajas' o
    // 'sin_dato'), 'rotulo'] para Efectivo, Ventas, Pollo e IA. $turno, como en causaProbable, más contado,
    // esperado, pollo (['sobrante' => presas, 'conteo' => ['hora' => …, 'falto' => presas] o null] o null si el
    // turno no movió el pollo), ia_puntaje (null si no evaluó), ia_distinto e ia_variable
    public static function verificacion(array $turno): array
    {
        $dif = self::centavos($turno['diferencia']);
        $fuera = abs($dif) > self::centavos($turno['tolerancia']);
        $contado = 'Contó ' . formatoBs((float) $turno['contado']);
        $lineas = [[
            'que' => 'Efectivo',
            'texto' => $dif === 0 ? "$contado, lo que debía haber" : "$contado; debía haber " . formatoBs((float) $turno['esperado'])
                . ($fuera ? '' : ' (dentro de la tolerancia)'),
            'estado' => $fuera ? 'revisar' : 'bien',
        ]];

        $contra = $turno['contra'];
        if ($contra === null) {
            $lineas[] = ['que' => 'Ventas', 'texto' => 'Sin pronóstico para ese día (o la caja no fue la única del día)', 'estado' => 'sin_dato'];
        } else {
            $esperado = self::entero($contra['p10']) === self::entero($contra['p90']) ? 'unas ' . self::entero($contra['p50'])
                : 'de ' . self::entero($contra['p10']) . ' a ' . self::entero($contra['p90']);
            $lineas[] = ['que' => 'Ventas', 'texto' => self::presas((int) $contra['presas']) . "; se esperaban $esperado",
                'estado' => self::ventasBajas($contra) ? 'bajas' : 'bien'];
        }

        $pollo = $turno['pollo'];
        if ($pollo === null) {
            $lineas[] = ['que' => 'Pollo', 'texto' => 'El turno no movió el pollo', 'estado' => 'sin_dato'];
        } else {
            $sobro = (int) $pollo['sobrante'];
            $texto = $sobro === 0 ? 'No sobraron presas al cerrar' : ($sobro === 1 ? 'Sobró 1 presa al cerrar' : "Sobraron $sobro presas al cerrar");
            $conteo = $pollo['conteo'];
            if ($conteo !== null && (int) $conteo['falto'] > 0) {
                $texto .= '; el conteo de las ' . $conteo['hora'] . ' encontró ' . self::presas((int) $conteo['falto']) . ' de menos';
            }
            $lineas[] = ['que' => 'Pollo', 'texto' => $texto, 'estado' => $conteo !== null && (int) $conteo['falto'] > 0 ? 'revisar' : 'bien'];
        }

        if ($turno['ia_puntaje'] === null) {
            $lineas[] = ['que' => 'IA', 'texto' => 'No evaluó este cierre (el servicio no respondió, todavía no aprendió o hubo otra caja ese día)', 'estado' => 'sin_dato'];
        } elseif ($turno['ia_distinto']) {
            $porque = self::queVioLaIA((string) $turno['ia_variable']);
            $lineas[] = ['que' => 'IA', 'texto' => 'Distinto a los habituales' . ($porque !== '' ? " (lo que más se aleja: $porque)" : ''), 'estado' => 'revisar'];
        } else {
            $lineas[] = ['que' => 'IA', 'texto' => 'Se parece a los cierres habituales', 'estado' => 'bien'];
        }
        $rotulos = ['bien' => 'Bien', 'revisar' => 'Revisar', 'bajas' => 'Menos de lo esperado', 'sin_dato' => '—'];
        return array_map(fn(array $linea) => $linea + ['rotulo' => $rotulos[$linea['estado']]], $lineas);
    }

    // La variable que más se alejó de lo habitual (la que nombra la IA: la más lejos de su mediana, medida en su
    // dispersión; no es lo que miró el bosque para decidir), en palabras ("más ventas anuladas que de costumbre"); ''
    // si no se sabe
    public static function queVioLaIA(string $variable): string
    {
        if (!preg_match('/\A([a-z_]+)([+-])\z/', $variable, $m) || !isset(self::VARIABLES_IA[$m[1]])) {
            return '';
        }
        return self::VARIABLES_IA[$m[1]][$m[2] === '+' ? 0 : 1];
    }

    private static function porVentasBajas(array $turno, string $inicio): array
    {
        $contra = $turno['contra'];
        $esperado = self::entero($contra['p10']) === self::entero($contra['p90']) ? 'unas ' . self::entero($contra['p50'])
            : 'de ' . self::entero($contra['p10']) . ' a ' . self::entero($contra['p90']);
        $anuladas = (int) ($turno['anuladas'] ?? 0);
        return ['texto' => "$inicio bastante menos de lo esperado (" . self::presas((int) $contra['presas']) . "; se esperaban $esperado)"
                . ($anuladas > 0 ? ' y hubo ' . ($anuladas === 1 ? '1 venta anulada' : "$anuladas ventas anuladas") : '') . '.',
                'mirar' => '¿Ventas sin registrar, o anuladas después de entregar la comida? Revisa las anuladas en Tickets y cuenta el pollo.',
                'ejemplo' => 'Por ejemplo: llovió y vino poca gente'];
    }

    // "del pedido #12" o "de un pedido (#12, #15 o #20)"
    private static function pedidos(array $pedidos): string
    {
        $numeros = array_map(fn(array $venta) => '#' . $venta['pedido'], array_slice($pedidos, 0, self::PEDIDOS_A_NOMBRAR));
        if (count($pedidos) === 1) {
            return 'del pedido ' . $numeros[0];
        }
        $ultimo = array_pop($numeros);
        return 'de un pedido (' . implode(', ', $numeros) . (count($pedidos) > self::PEDIDOS_A_NOMBRAR ? ', ' . $ultimo . '…' : ' o ' . $ultimo) . ')';
    }

    // "1 presa", "38 presas", "2,256 presas"
    private static function presas(int $presas): string
    {
        return formatoCantidad($presas, 'pollo', false, true);
    }

    // Presas enteras con separador de miles ("2,256"), como las escribe formatoCantidad
    private static function entero($presas): string
    {
        return explode(' ', self::presas((int) round((float) $presas)))[0];
    }

    private static function centavos($monto): int
    {
        return (int) round((float) $monto * 100);
    }
}
