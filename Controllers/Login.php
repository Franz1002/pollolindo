<?php

class Login extends Controllers
{
    // Una contraseña cifrada que no es de nadie (costo 10, el mismo de password_hash): ver log()
    private const CLAVE_DE_RELLENO = '$2y$10$u8hKU0a7o7js9h.9R7JLG.rmk.HGb3T1ijodwWbXKOhlO8zN5oGiq';

    public function __construct()
    {
        parent::__construct();
    }

    public function login()
    {
        // Si ya inició sesión, lo mandamos directo al inicio
        if (!empty($_SESSION['login'])) {
            header('Location: ' . base_url() . '/inicio');
            exit;
        }
        // Si el sistema cerró la sesión (inactividad, baja, contraseña cambiada), se dice por qué
        $data['aviso'] = Sesion::avisoDeSalida(isset($_GET['expirada']));
        $this->views->getView($this, "login", $data);
    }

    public function log()
    {
        if (!$_POST) {
            die();
        }

        // La cédula se busca como se guarda (sin espacios y con el complemento en mayúsculas)
        $cedula = ReglasDeUsuario::normalizarCedula($_POST['user'] ?? '');
        $clave = $_POST['password'] ?? '';
        if ($cedula === '' || !is_string($clave) || $clave === '') {
            $this->responder(false, 'Escribe tu cédula y tu contraseña.');
        }

        // Si alguien falló muchas veces seguidas con este usuario, tiene que esperar
        $minutos = $this->model->minutosDeBloqueo($cedula);
        if ($minutos > 0) {
            $this->responder(false, "Demasiados intentos fallidos. Espera {$minutos} min y vuelve a intentar.");
        }

        $usuario = $this->model->getUsuario($cedula);
        // Con una cédula que no existe también se compara la contraseña (contra una cifrada de relleno, del mismo
        // costo que las de verdad): así el tiempo de la respuesta no dice qué cédulas existen
        $correcta = password_verify($clave, $usuario['password'] ?? self::CLAVE_DE_RELLENO);
        if (empty($usuario) || !$correcta) {
            $this->model->registrarIntentoFallido($cedula, $_SERVER['REMOTE_ADDR'] ?? '');
            $this->responder(false, 'La cédula o la contraseña no son correctas.');
        }
        if ((int)$usuario['estado'] !== 1) {
            $this->responder(false, 'Tu usuario está dado de baja. Habla con el administrador.');
        }

        $this->model->limpiarIntentos($cedula);
        // La sesión se abre con la contraseña que se acaba de comprobar: si justo en este momento lo dieron de baja
        // o su contraseña cambió (por ejemplo, la cambió porque otra persona la conocía), no se abre
        $motivo = Sesion::abrir((int)$usuario['id'], $usuario['password']);
        if ($motivo === 'baja') {
            $this->responder(false, 'Tu usuario está dado de baja. Habla con el administrador.');
        }
        if ($motivo !== '') {
            $this->responder(false, Sesion::MOTIVOS[$motivo]);
        }

        // Con una contraseña temporal (la puso el administrador), lo primero es elegir la propia
        $this->responder(true, 'Bienvenido.', ['destino' => !empty($usuario['cambiar_clave']) ? '/cuenta' : '/inicio']);
    }
    // Entrega un token nuevo a la pantalla de login cuando el suyo ya venció
    public function token()
    {
        echo json_encode(['token' => csrfToken()]);
        die();
    }

    // El navegador lo llama mientras se usa el sistema, para que la sesión no se cierre
    public function ping()
    {
        echo json_encode(['status' => !empty($_SESSION['login'])]);
        die();
    }

    public function logout()
    {
        // Si no hay sesión iniciada no hay nada que cerrar (por ejemplo, otra pestaña ya la cerró)
        if (!empty($_SESSION['login'])) {
            $_SESSION = [];
            session_destroy();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        }

        $destino = isset($_GET['expirada']) ? '/login?expirada=1' : '/login';
        header('Location: ' . base_url() . $destino);
        exit;
    }

    private function responder(bool $status, string $msg, array $mas = [])
    {
        echo json_encode(['status' => $status, 'msg' => $msg] + $mas, JSON_UNESCAPED_UNICODE);
        die();
    }
}
