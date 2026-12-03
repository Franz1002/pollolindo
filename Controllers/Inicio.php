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
            'revisar' => (int) $cierre['es_anomalia'] === 1,
            'motivo' => (string) $cierre['motivo_anomalia'],
        ] + $this->resultadoDelCierre($cierre['diferencia']);

        // El pollo y "Para mirar hoy" (solo sale lo que pide atención)
        $data['pollo'] = $this->tarjetaDelPollo();
        $data['avisos'] = $this->paraMirarHoy($cajas, $data['pollo']);

        $this->views->getView($this, "inicio", $data);
    }

    // La tarjeta "Pollo": cuánto queda, para cuántos días alcanza y cuántas bebidas hay que reponer. El estado
    // es el de Inventario: sin contar (lo que diría el sistema no es real), agotado, poco (llegó al mínimo que
    // puso el dueño) o bien
    private function tarjetaDelPollo(): array
    {
        $bebidas = $this->model->bebidasPorReponer();
        $tarjeta = [
            'estado' => 'sin_contar', 'queda' => '', 'nota' => '', 'alcanza' => null, 'ritmo' => '', 'dias' => null,
            'reponer' => $bebidas === 0 ? '' : ($bebidas === 1 ? '1 bebida por reponer' : "$bebidas bebidas por reponer"),
            'sobro_ayer' => 0,
        ];
        $pollo = $this->model->pollo();
        if ($pollo === null) {
            return $tarjeta;
        }
        $idPollo = (int) $pollo['id_articulo'];
        $tarjeta['sobro_ayer'] = $this->model->sobranteDeAyer($idPollo);
        if ($pollo['dias_controlado'] === null) {
            return $tarjeta;
        }
        $stock = (int) $pollo['stock'];
        if ($stock <= 0) {
            // Si da negativo, se vendió más de lo anotado: falta anotar una compra o contar lo que hay
            return ['estado' => 'agotado', 'queda' => 'Agotado', 'nota' => $stock < 0 ? 'Se vendió más de lo anotado' : ''] + $tarjeta;
        }
        // "23 pollos y 4 presas" (el texto de formatoCantidad): los pollos en grande y las presas sueltas debajo
        $partes = explode(' y ', formatoCantidad($stock, 'pollo'), 2);
        $tarjeta['estado'] = $stock <= (int) $pollo['minimo'] ? 'poco' : 'bien';
        $tarjeta['queda'] = $partes[0];
        $tarjeta['nota'] = isset($partes[1]) ? 'y ' . $partes[1] : '';

        // Para cuántos días alcanza: lo que hay entre lo que salió por día en los últimos días completos (una
        // semana, o los días que lleva controlado si son menos). Se redondea hacia abajo: es mejor comprar un
        // día antes que quedarse sin pollo
        $dias = min(self::DIAS_RITMO, (int) $pollo['dias_controlado']);
        if ($dias === 0) {
            return ['alcanza' => '—', 'ritmo' => 'se calcula desde mañana'] + $tarjeta;
        }
        $salio = $this->model->presasQueSalieron($idPollo, $dias);
        if ($salio <= 0) {
            return ['alcanza' => '—', 'ritmo' => $dias === 1 ? 'ayer no salió pollo' : "no salió pollo en los últimos $dias días"] + $tarjeta;
        }
        $tarjeta['dias'] = intdiv($stock * $dias, $salio);
        $tarjeta['alcanza'] = ucfirst($this->textoDeDias($tarjeta['dias']));
        $tarjeta['ritmo'] = $dias === 1 ? 'al ritmo de ayer' : "al ritmo de los últimos $dias días";
        return $tarjeta;
    }

    // 0 → "menos de 1 día", 1 → "1 día", 5 → "5 días"
    private function textoDeDias(int $dias): string
    {
        return $dias === 0 ? 'menos de 1 día' : ($dias === 1 ? '1 día' : "$dias días");
    }

    // "Para mirar hoy": lo que pide atención, en este orden: la hora de la PC, los cierres de hoy y de ayer que
    // quedaron para revisar, las cajas abiertas de un día anterior, el pollo, las bebidas, el respaldo de la base y
    // lo que sobró ayer. Cada aviso lleva a donde se mira o se resuelve; "alerta" es para los que piden hacer algo
    // (el sobrante de ayer solo informa)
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
        $delPollo = [
            'sin_contar' => 'Pollo sin contar',
            'agotado' => 'Pollo agotado',
            'poco' => $pollo['dias'] === null ? 'Queda poco pollo' : 'Pollo para ' . $this->textoDeDias($pollo['dias']),
        ];
        if (isset($delPollo[$pollo['estado']])) {
            $avisos[] = ['tipo' => 'pollo', 'texto' => $delPollo[$pollo['estado']], 'enlace' => '/inventario', 'alerta' => true];
        }
        if ($pollo['reponer'] !== '') {
            $avisos[] = ['tipo' => 'bebidas', 'texto' => $pollo['reponer'], 'enlace' => '/inventario', 'alerta' => true];
        }
        // El respaldo de la base: sin configurar, el último falló o no hay uno de las últimas 48 horas
        $respaldo = Respaldo::aviso();
        if ($respaldo !== '') {
            $avisos[] = ['tipo' => 'respaldo', 'texto' => $respaldo, 'enlace' => '/respaldos', 'alerta' => true];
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
