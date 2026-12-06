<?php
class Inicio extends Controllers
{
    public $views;
    public $model;

    // Cuántos días muestra la gráfica, contando hoy
    private const DIAS_GRAFICA = 14;
    // Con cuántos días hacia atrás se calcula para cuántos días alcanza el pollo: una semana, porque
    // cada día de la semana se vende distinto
    private const DIAS_RITMO = 7;

    public function __construct()
    {
        parent::__construct();
    }

    public function inicio()
    {
        // El panel muestra lo vendido y el resultado de los cierres: solo lo ve el admin.
        // El cajero va directo a vender (su cierre de caja es a ciegas)
        if (empty($_SESSION['idUsuario']['tipo']) || $_SESSION['idUsuario']['tipo'] != 1) {
            header('Location: ' . base_url() . '/ventas');
            exit;
        }

        $data['title'] = "Inicio";
        $data['page_functions_js'] = "functions_inicio.js";

        // Lo de hoy, los últimos días para la gráfica (el penúltimo es ayer) y el mes
        $hoy = $this->model->resumenDeHoy();
        $dias = $this->diasDeLaGrafica($hoy['hoy'], $this->model->ventasPorDia(self::DIAS_GRAFICA));
        $data['hoy'] = $hoy;
        $data['dias'] = $dias;
        $data['ayer'] = $dias[self::DIAS_GRAFICA - 2]['vendido'];
        $data['mes'] = $this->model->vendidoEsteMes();

        // La caja: las que están abiertas ahora y cómo salió el último cierre
        $cajas = $this->model->cajasAbiertas();
        $data['estado_caja'] = $this->estadoDeLaCaja($cajas);
        $data['cajas'] = [];
        foreach ($cajas as $caja) {
            $data['cajas'][] = [
                'id_caja' => (int) $caja['id_caja'],
                'desde' => $this->cuando($caja['fecha_apertura'], (int) $caja['dias_abierta']),
                'abrio' => (string) $caja['abrio'],
                'olvidada' => (int) $caja['dias_abierta'] > 0,
            ];
        }
        $cierre = $this->model->ultimoCierre();
        $data['cierre'] = $cierre === null ? null : [
            'id_caja' => (int) $cierre['id_caja'],
            'cuando' => $this->cuando($cierre['fecha_cierre'], (int) $cierre['hace_dias']),
            'cerro' => (string) $cierre['cerro'],
            // "Revisar" mientras nadie lo revisó; después, cómo quedó y lo que pasó (como en Reportes)
            'revisar' => (int) $cierre['es_anomalia'] === 1 && $cierre['revision'] === null,
            'motivo' => (string) $cierre['motivo_anomalia'],
            'revision' => $cierre['revision'] === null ? '' : ($cierre['revision'] === 'cierto' ? 'Era cierto' : 'Falsa alarma'),
            'nota' => (string) ($cierre['revision_nota'] ?? ''),
        ] + $this->resultadoDelCierre($cierre['diferencia']);

        // El pollo y "Para mirar hoy" (solo sale lo que pide atención). El día terminó si no hay caja abierta y la
        // última caja se abrió hoy, vendió y se cerró hoy: desde ahí la tarjeta habla de mañana. Un turno es del día
        // en que se abrió la caja: si el de ayer se cerró pasada la medianoche, hoy todavía no empezó
        $modo = !$cajas && $cierre !== null && (int) $cierre['hace_dias'] === 0 && (int) $cierre['abierta_hace_dias'] === 0
            && (int) $cierre['vendio'] === 1 ? 'manana' : 'hoy';
        $data['pollo'] = $this->tarjetaDelPollo((string) $hoy['hoy'], $modo);
        $data['avisos'] = $this->paraMirarHoy($cajas, $data['pollo']);

        $this->views->getView($this, "inicio", $data);
    }

    // La tarjeta "Pollo": cuánto queda y si alcanza, cuánto preparar, si hay que pedir y cuántas bebidas hay que
    // reponer. El estado es el de Inventario: sin contar (lo que diría el sistema no es real), agotado, poco (llegó
    // al mínimo que puso el dueño) o bien. Con el pronóstico de la IA (Pronostico::plan), "alcanza" dice hasta qué
    // día alcanza lo que hay; sin él (los primeros días, o si no se calculó), para cuántos días al ritmo de la
    // última semana, la regla de siempre
    private function tarjetaDelPollo(string $hoy, string $modo): array
    {
        require_once __DIR__ . '/../Libraries/IA/Pronostico.php';
        $bebidas = $this->model->bebidasPorReponer();
        $tarjeta = [
            'estado' => 'sin_contar', 'queda' => '', 'nota' => '',
            'alcanza' => null,   // ['texto', 'clase', 'motivo']: va junto a lo que queda
            'preparar' => null,  // ['rotulo', 'numero', 'nota', 'motivo']
            'pedir' => '',       // "Pedir unos 116 pollos" si hay que pedir hoy
            'dias' => null,      // para cuántos días alcanza con la regla de siempre (sin pronóstico)
            'reponer' => $bebidas === 0 ? '' : ($bebidas === 1 ? '1 bebida por reponer' : "$bebidas bebidas por reponer"),
            'sobro_ayer' => 0,
            'pronostico' => '',  // el aviso si el pronóstico no se calculó
            'con_pronostico' => false, // si "alcanza" sale del pronóstico
            'alerta' => false,   // lo que queda, en color de aviso
        ];
        $pollo = $this->model->pollo();
        $stock = null;
        if ($pollo !== null) {
            $tarjeta['sobro_ayer'] = $this->model->sobranteDeAyer((int) $pollo['id_articulo']);
            if ($pollo['dias_controlado'] !== null) {
                $stock = (int) $pollo['stock'];
                if ($stock <= 0) {
                    // Si da negativo, se vendió más de lo anotado: falta anotar una compra o contar lo que hay
                    $tarjeta = ['estado' => 'agotado', 'queda' => 'Agotado', 'nota' => $stock < 0 ? 'Se vendió más de lo anotado' : ''] + $tarjeta;
                } else {
                    // "23 pollos y 4 presas" (el texto de formatoCantidad): los pollos en grande y las presas sueltas debajo
                    $partes = explode(' y ', formatoCantidad($stock, 'pollo'), 2);
                    $tarjeta['estado'] = $stock <= (int) $pollo['minimo'] ? 'poco' : 'bien';
                    $tarjeta['queda'] = $partes[0];
                    $tarjeta['nota'] = isset($partes[1]) ? 'y ' . $partes[1] : '';
                }
            }
        }

        // El pronóstico: el último que se calculó, de hoy en adelante
        $pronosticos = new PronosticoModel();
        $anoche = date('Y-m-d', strtotime("$hoy -1 day"));
        $faltan = Pronostico::diasQueFaltan(Pronostico::primerDia($pronosticos->primeraVenta(), $anoche), $anoche);
        $estado = Pronostico::estado();
        $tarjeta['pronostico'] = Pronostico::aviso($estado, $hoy, $faltan);
        $diasPedido = (int) (new ConfiguracionModel())->leerValor('pollo_dias_pedido', (string) Pronostico::DIAS_PEDIDO);
        $plan = Pronostico::plan($pronosticos->ultimoPronostico($hoy), $hoy, $modo, $stock, $pronosticos->salioHoy($hoy),
            max(1, $diasPedido), $pronosticos->diasEntreCompras());

        $tarjeta['preparar'] = $this->cuantoPreparar($plan, $modo, $faltan, $estado);
        if ($plan['pedir'] !== null) {
            // El aviso dice qué hacer y cuándo; cuándo llegaría y para qué días, la tarjeta
            $pollos = $plan['pedir']['pollos'];
            $tarjeta['pedir'] = ($plan['objetivo'] === $hoy ? 'Pedir hoy ' : 'Pedir mañana ') . ($pollos === 1 ? '1 pollo' : "unos $pollos pollos");
        }
        // Agotado no lleva "alcanza": el número ya lo dice
        if ($stock > 0) {
            $tarjeta['alcanza'] = $plan['alcanza'] !== null ? $this->hastaCuandoAlcanza($plan, $hoy)
                : $this->alcanzaAlRitmo((int) $pollo['id_articulo'], (int) $pollo['dias_controlado'], $stock, $tarjeta['estado'], $faltan);
            $tarjeta['dias'] = $tarjeta['alcanza']['dias'] ?? null;
        }
        // Lo que queda va en color de aviso si se acabó o si no alcanza hasta que llegaría un pedido; sin pronóstico,
        // también si llegó al mínimo que puso el dueño, como en Inventario (con pronóstico, el mínimo ya no decide)
        $tarjeta['con_pronostico'] = $plan['alcanza'] !== null;
        $tarjeta['alerta'] = $tarjeta['estado'] === 'agotado' || ($tarjeta['alcanza']['clase'] ?? '') === 'alerta'
            || ($tarjeta['estado'] === 'poco' && !$tarjeta['con_pronostico']);
        return $tarjeta;
    }

    // "Preparar hoy" (o "mañana", si el día ya terminó): en pollos, con lo que se vendería, y por qué es un poco más
    // de lo más probable. Sin pronóstico: cuándo empieza o que no se calculó
    private function cuantoPreparar(array $plan, string $modo, int $faltan, array $estado): array
    {
        $rotulo = $modo === 'manana' ? 'Preparar mañana' : 'Preparar hoy';
        $p = $plan['preparar'];
        if ($p === null) {
            $nota = $faltan > 0 ? ($faltan === 1 ? 'el pronóstico empieza mañana' : "el pronóstico empieza en $faltan días") : 'sin pronóstico de anoche';
            return ['rotulo' => $rotulo, 'numero' => '—', 'nota' => $nota, 'motivo' => ''];
        }
        if ($p['nivel'] > 0.5 && $p['pollos'] > $p['probable']) {
            $porque = $estado['costo'] > 0 && $estado['precio'] > $estado['costo']
                ? 'una presa que falta deja de ganar ' . formatoBs($estado['precio'] - $estado['costo']) . ' y una que sobra cuesta ' . formatoBs($estado['costo'])
                : 'que falte pollo cuesta más que una presa que sobra';
            $motivo = 'Un poco más de lo más probable (unos ' . $p['probable'] . '): ' . $porque . '.';
        } else {
            $motivo = 'Lo más probable.';
        }
        if ($p['personal'] > 0) {
            $motivo .= ' Incluye el almuerzo y la cena del personal.';
        }
        return [
            'rotulo' => $rotulo,
            'numero' => $p['pollos'] === 1 ? '1 pollo' : $p['pollos'] . ' pollos',
            'nota' => $p['desde'] === $p['hasta'] ? 'se venderían unos ' . $p['desde'] : 'se venderían de ' . $p['desde'] . ' a ' . $p['hasta'],
            'motivo' => $motivo,
        ];
    }

    // Hasta qué día alcanza lo que hay, con el pronóstico: "Alcanza hasta el domingo", "No alcanza para mañana"... Si
    // hay que pedir, va en color de aviso y explica cuánto, para cuándo llega y para qué días
    private function hastaCuandoAlcanza(array $plan, string $hoy): array
    {
        $cubre = $plan['alcanza']['cubre'];
        $manana = date('Y-m-d', strtotime("$hoy +1 day"));
        if ($cubre === null) {
            $texto = 'No alcanza para hoy';
        } elseif ($cubre === $hoy) {
            $texto = 'No alcanza para mañana';
        } elseif ($plan['alcanza']['toda_la_semana']) {
            $texto = 'Alcanza toda la semana';
        } else {
            $texto = 'Alcanza hasta ' . ($cubre === $manana ? 'mañana' : 'el ' . mb_strtolower(diaDeLaSemana($cubre, true)));
        }
        $pedir = $plan['pedir'];
        if ($pedir === null) {
            return ['texto' => $texto, 'clase' => $cubre === null || $cubre === $hoy ? 'alerta' : 'activo', 'motivo' => ''];
        }
        $dia = fn(string $fecha) => mb_strtolower(diaDeLaSemana($fecha, true));
        $para = $pedir['para'];
        $cuantos = count($para);
        $cuales = $cuantos === 1 ? 'el ' . $dia($para[0]) : ($cuantos === 2 ? $dia($para[0]) . ' y ' . $dia($para[1]) : $dia($para[0]) . ' a ' . $dia(end($para)));
        $motivo = 'Pide ' . ($pedir['pollos'] === 1 ? '1 pollo' : 'unos ' . $pedir['pollos'] . ' pollos') . ' ' . ($plan['objetivo'] === $hoy ? 'hoy' : 'mañana')
            . ': llegaría el ' . $dia($pedir['llega']) . ' y es para ' . ($cuantos === 1 ? '1 día' : "$cuantos días") . " ($cuales)"
            . ($pedir['sabido'] ? ', lo que sueles dejar entre compras.' : '.');
        if ($pedir['falta_antes'] > 0) {
            $motivo .= $pedir['falta_antes'] === 1 ? ' Antes de que llegue faltaría 1 pollo.' : ' Antes de que llegue faltarían unos ' . $pedir['falta_antes'] . ' pollos.';
        }
        return ['texto' => $texto, 'clase' => 'alerta', 'motivo' => $motivo];
    }

    // Sin pronóstico, la regla de siempre: lo que hay entre lo que salió por día en los últimos días completos (una
    // semana, o los días que lleva controlado si son menos). Se redondea hacia abajo: es mejor comprar un día antes
    // que quedarse sin pollo. null si no se puede calcular (y no llegó al mínimo)
    private function alcanzaAlRitmo(int $idPollo, int $diasControlado, int $stock, string $estado, int $faltan): ?array
    {
        $dias = min(self::DIAS_RITMO, $diasControlado);
        $salio = $dias > 0 ? $this->model->presasQueSalieron($idPollo, $dias) : 0;
        if ($salio <= 0) {
            return $estado === 'poco' ? ['texto' => 'Poco', 'clase' => 'alerta', 'motivo' => ''] : null;
        }
        $alcanza = intdiv($stock * $dias, $salio);
        $ritmo = $dias === 1 ? 'al ritmo de ayer' : "al ritmo de los últimos $dias días";
        return [
            'texto' => 'Alcanza para ' . $this->textoDeDias($alcanza),
            'clase' => $estado === 'poco' ? 'alerta' : 'activo',
            'motivo' => ucfirst($ritmo) . ' (la regla de siempre, ' . ($faltan > 0 ? 'mientras el pronóstico aprende' : 'porque no hay pronóstico de anoche') . ').',
            'dias' => $alcanza,
        ];
    }

    // 0 → "menos de 1 día", 1 → "1 día", 5 → "5 días"
    private function textoDeDias(int $dias): string
    {
        return $dias === 0 ? 'menos de 1 día' : ($dias === 1 ? '1 día' : "$dias días");
    }

    // "Para mirar hoy": lo que pide atención, en este orden: la hora de la PC, los cierres de hoy y de ayer que
    // quedaron para revisar, las cajas abiertas de un día anterior, el pollo (y si hay que pedirlo), las bebidas, el
    // respaldo de la base, el pronóstico, la IA de la caja y lo que sobró ayer. Cada aviso lleva a donde se mira o se
    // resuelve; "alerta" es para los que piden hacer algo (el sobrante de ayer solo informa)
    private function paraMirarHoy(array $cajas, array $pollo): array
    {
        $avisos = [];
        // Sin internet, nadie corrige la hora de la PC: si está mal, las ventas quedan con otra fecha
        require_once __DIR__ . '/../Models/ConfiguracionModel.php';
        $horas = (new ConfiguracionModel())->horasDeLaBase();
        if (problemaDeHora($horas['ahora'], $horas['ultima_venta']) !== '') {
            $avisos[] = ['tipo' => 'hora', 'texto' => 'Revisar la hora de la PC', 'enlace' => '/configuracion#hora', 'alerta' => true];
        }
        $revisar = $this->model->cierresParaRevisar();
        $cuantos = (int) $revisar['cuantos'];
        if ($cuantos > 0) {
            $texto = $cuantos > 1 ? "$cuantos cierres para revisar" : ((int) $revisar['hace_dias'] === 0 ? 'Cierre de hoy: revisar' : 'Cierre de ayer: revisar');
            $avisos[] = ['tipo' => 'caja', 'texto' => $texto, 'enlace' => '/reportes/rventas#arqueos', 'alerta' => true];
        }
        $olvidadas = array_values(array_filter($cajas, fn($caja) => (int) $caja['dias_abierta'] > 0));
        if ($olvidadas) {
            $dias = (int) $olvidadas[0]['dias_abierta'];
            $texto = count($olvidadas) > 1 ? count($olvidadas) . ' cajas abiertas de días anteriores'
                : 'Caja abierta desde ' . ($dias === 1 ? 'ayer' : 'el ' . substr(formatoFecha($olvidadas[0]['fecha_apertura']), 0, 5));
            $avisos[] = ['tipo' => 'caja', 'texto' => $texto, 'enlace' => '/reportes/rventas#arqueos', 'alerta' => true];
        }
        $delPollo = ['sin_contar' => 'Pollo sin contar', 'agotado' => 'Pollo agotado'];
        if (isset($delPollo[$pollo['estado']])) {
            $avisos[] = ['tipo' => 'pollo', 'texto' => $delPollo[$pollo['estado']], 'enlace' => '/inventario', 'alerta' => true];
        }
        // Con el pronóstico, qué hacer (pedir y cuánto); sin él, el mínimo que puso el dueño, como siempre
        if ($pollo['pedir'] !== '') {
            $avisos[] = ['tipo' => 'pedir', 'texto' => $pollo['pedir'], 'enlace' => '/reportes/rventas#pronostico', 'alerta' => true];
        } elseif ($pollo['estado'] === 'poco' && !$pollo['con_pronostico']) {
            $texto = $pollo['dias'] === null ? 'Queda poco pollo' : 'Pollo para ' . $this->textoDeDias($pollo['dias']);
            $avisos[] = ['tipo' => 'pollo', 'texto' => $texto, 'enlace' => '/inventario', 'alerta' => true];
        }
        if ($pollo['reponer'] !== '') {
            $avisos[] = ['tipo' => 'bebidas', 'texto' => $pollo['reponer'], 'enlace' => '/inventario', 'alerta' => true];
        }
        // El respaldo de la base: sin configurar, el último falló o no hay uno de las últimas 48 horas
        $respaldo = Respaldo::aviso();
        if ($respaldo !== '') {
            $avisos[] = ['tipo' => 'respaldo', 'texto' => $respaldo, 'enlace' => '/respaldos', 'alerta' => true];
        }
        // El pronóstico: el último cálculo falló, o no hay uno de anoche ni de anteanoche
        if ($pollo['pronostico'] !== '') {
            $avisos[] = ['tipo' => 'pronostico', 'texto' => $pollo['pronostico'], 'enlace' => '/reportes/rventas#pronostico', 'alerta' => true];
        }
        // La IA de la caja: no pudo aprender la última vez, o la tarea de cada mañana no corre desde antes de anteayer.
        // Reportes, arriba de la lista de arqueos, dice por qué y qué hacer
        require_once __DIR__ . '/../Libraries/IA/IACaja.php';
        $ia = IACaja::aviso(IACaja::estado(), (new CajaModel())->cierresParaAprender(), substr($horas['ahora'], 0, 10));
        if ($ia !== '') {
            $avisos[] = ['tipo' => 'ia', 'texto' => $ia, 'enlace' => '/reportes/rventas#arqueos', 'alerta' => true];
        }
        if ($pollo['sobro_ayer'] > 0) {
            $texto = 'Ayer ' . ($pollo['sobro_ayer'] === 1 ? 'sobró ' : 'sobraron ') . formatoCantidad($pollo['sobro_ayer'], 'pollo', false, true);
            $avisos[] = ['tipo' => 'sobrante', 'texto' => $texto, 'enlace' => '/reportes/rventas#pollo', 'alerta' => false];
        }
        return $avisos;
    }

    // Los días de la gráfica, del más antiguo a hoy. La base entrega solo los días con ventas:
    // aquí los demás quedan en su lugar, con cero, para que la gráfica no se los salte
    private function diasDeLaGrafica(string $hoy, array $filas): array
    {
        $porDia = array_column($filas, null, 'dia');
        $dias = [];
        for ($atras = self::DIAS_GRAFICA - 1; $atras >= 0; $atras--) {
            $fecha = date('Y-m-d', strtotime("$hoy -$atras days"));
            $dias[] = [
                'fecha' => $fecha,
                'vendido' => (float) ($porDia[$fecha]['vendido'] ?? 0),
                'ventas' => (int) ($porDia[$fecha]['ventas'] ?? 0),
            ];
        }
        return $dias;
    }

    // El estado que va junto al título: si hay caja abierta y si alguna quedó de un día anterior
    private function estadoDeLaCaja(array $cajas): array
    {
        if (!$cajas) {
            return ['texto' => 'Caja cerrada', 'clase' => 'inactivo'];
        }
        $olvidada = max(array_map('intval', array_column($cajas, 'dias_abierta'))) > 0;
        return [
            'texto' => count($cajas) === 1 ? 'Caja abierta' : count($cajas) . ' cajas abiertas',
            'clase' => $olvidada ? 'alerta' : 'activo',
        ];
    }

    // "Hoy, 10:05", "Ayer, 22:41" o la fecha completa si pasó más tiempo
    private function cuando(?string $fecha, int $dias): string
    {
        $completa = formatoFecha($fecha);
        if ($dias === 0 || $dias === 1) {
            return ($dias === 0 ? 'Hoy, ' : 'Ayer, ') . substr($completa, -5);
        }
        return $completa;
    }

    // Cómo salió un cierre, con las mismas palabras y colores que la lista de arqueos de Reportes
    private function resultadoDelCierre($diferencia): array
    {
        if ($diferencia === null) {
            return ['resultado' => '—', 'clase' => ''];
        }
        $diferencia = (float) $diferencia;
        if ($diferencia > 0) {
            return ['resultado' => 'Sobran ' . formatoBs($diferencia), 'clase' => 'text-warning'];
        }
        if ($diferencia < 0) {
            return ['resultado' => 'Faltan ' . formatoBs(abs($diferencia)), 'clase' => 'text-danger'];
        }
        return ['resultado' => 'Cuadra', 'clase' => 'text-success'];
    }
}
