<?php

class Controllers
{
	public $views;
	public $model;

	public function __construct()
	{
		$this->views = new Views();
		$this->loadModel();
	}

	protected function loadModel()
	{
		// Ej.: Ventas -> Models/VentasModel.php
		$model = get_class($this) . "Model";
		$routClass = "Models/" . $model . ".php";
		if (file_exists($routClass)) {
			require_once($routClass);
			$this->model = new $model();
		}
	}

	protected function esAdmin()
	{
		if (empty($_SESSION['idUsuario']['tipo']) || $_SESSION['idUsuario']['tipo'] != 1) {
			// A un pedido del JavaScript no se le manda la página de inicio (la pantalla no la entendería: por ejemplo,
			// una pantalla del administrador que quedó abierta cuando a esa persona le quitaron el rol): se responde
			// 403, sin datos, y sesion.js lo avisa y lleva a la pantalla de inicio
			if (esPeticionJs()) {
				http_response_code(403);
				header('X-Sin-Permiso: 1');
				exit;
			}
			header('Location: ' . base_url());
			exit;
		}
	}
}