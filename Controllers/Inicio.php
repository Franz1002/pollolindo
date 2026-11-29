<?php
class Inicio extends Controllers
{
    public $views;
    public $model;

    // Cuántos días muestra la gráfica, contando hoy
    private const DIAS_GRAFICA = 14;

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

        $this->views->getView($this, "inicio", $data);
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
