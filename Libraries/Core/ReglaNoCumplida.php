<?php
// Un dato que no cumple su regla (ReglasDeUsuario): el mensaje es para la persona y el campo dice dónde
// mostrarlo en el formulario
class ReglaNoCumplida extends InvalidArgumentException
{
	public string $campo;

	public function __construct(string $mensaje, string $campo)
	{
		parent::__construct($mensaje);
		$this->campo = $campo;
	}
}
