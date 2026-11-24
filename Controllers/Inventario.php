<?php
class Inventario extends Controllers
{
    public $views;
    public $model;

    public function __construct()
    {

        parent::__construct();
     
    }

    // La pantalla de Stock era la tabla de demostración de la plantilla: hasta que llegue
    // el módulo Inventario, esta dirección lleva al Inicio
    public function inventario()
    {
        $this->esAdmin();
        header('Location: ' . base_url() . '/inicio');
        exit;
    }

    public function agotados()
    {
        $this->esAdmin();
        $arrData = $this->model->selectAgotados();
        foreach ($arrData as &$data) {
            $data['precio_producto'] = $data['precio_producto'] . ' Bs.';
            $data['cantidad_vendida'] = $data['cantidad_vendida'] . ' Unidades';
            $data['total_ingresos'] = $data['total_ingresos'] . ' Bs.';
        }
        echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        die();
    }
    public function porAgotar()
    {
        $this->esAdmin();
        $arrData = $this->model->selectPorAgotar();
        foreach ($arrData as &$data) {
            $data['cantidad_producto'] = $data['cantidad_producto'] . ' Unidades';
            $data['precio_producto'] = $data['precio_producto'] . ' Bs.';
            $data['cantidad_vendida'] = $data['cantidad_vendida'] . ' Unidades';
            $data['total_ingresos'] = $data['total_ingresos'] . ' Bs.';
        }
        echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        die();
    }

    public function disponible()
    {
        $this->esAdmin();
        $arrData = $this->model->selectDisponible();
        foreach ($arrData as &$data) {
            $data['cantidad_producto'] = $data['cantidad_producto'] . ' Unidades';
            $data['precio_producto'] = $data['precio_producto'] . ' Bs.';
            $data['cantidad_vendida'] = $data['cantidad_vendida'] . ' Unidades';
            $data['total_ingresos'] = $data['total_ingresos'] . ' Bs.';
        }
        echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        die();
    }
    public function masVendidos()
    {
        $this->esAdmin();
        $arrData = $this->model->selectVendidos();
        foreach ($arrData as &$data) {
            $data['cantidad_producto'] = $data['cantidad_producto'] . ' Unidades';
            $data['precio_producto'] = $data['precio_producto'] . ' Bs.';
            $data['cantidad_vendida'] = $data['cantidad_vendida'] . ' Unidades';
            $data['total_ingresos'] = $data['total_ingresos'] . ' Bs.';
        }
        echo json_encode($arrData, JSON_UNESCAPED_UNICODE);
        die();
    }
}
