<?php
require_once __DIR__ . '/LoginModel.php';

// Cambiar la propia contraseña. Los intentos fallidos de la contraseña actual cuentan igual que los del login
// (LoginModel): quien prueba claves con una sesión ajena abierta queda frenado igual que en la entrada
class CuentaModel extends LoginModel
{
	public function __construct()
	{
		parent::__construct();
	}

	// Lo que hace falta para comprobar la contraseña actual (nunca sale de aquí hacia el navegador)
	public function usuario(int $id): ?array
	{
		$fila = $this->select("SELECT id, cedula, password, cambiar_clave FROM usuario WHERE id = ?", [$id]);
		return $fila ?: null;
	}

	// Guarda la contraseña nueva solo si la actual sigue siendo la que se comprobó, con la fila bloqueada: si
	// cambió mientras tanto (otra pestaña, el administrador le puso una temporal), no guarda nada y devuelve false
	public function cambiarClave(int $id, #[\SensitiveParameter] string $hashComprobado, #[\SensitiveParameter] string $hashNuevo): bool
	{
		return $this->transaccion(function () use ($id, $hashComprobado, $hashNuevo) {
			$fila = $this->select("SELECT password FROM usuario WHERE id = ? FOR UPDATE", [$id]);
			if (!$fila || !hash_equals($fila['password'], $hashComprobado)) {
				return false;
			}
			$this->update("UPDATE usuario SET password = ?, cambiar_clave = 0 WHERE id = ?", [$hashNuevo, $id]);
			return true;
		});
	}
}
