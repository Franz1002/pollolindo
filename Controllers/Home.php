<?php
// No hay una página "home": quien la abre va al Inicio (el cajero, a Vender)
class Home extends Controllers
{
	public function __construct()
	{
		parent::__construct();
	}

	public function home()
	{
		header('Location: ' . base_url() . '/inicio');
		exit;
	}
}
