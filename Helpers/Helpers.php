<?php 

	//Retorla la url del proyecto
	function base_url()
	{
		return BASE_URL;
	}
    function base_url_template()
	{
		return BASE_URL."/template";
	}
    function media()
    {
        return BASE_URL."/Assets";
    }

    // Un texto escrito por una persona (nombre, motivo, nota...), listo para ponerlo en la página:
    // el navegador lo muestra como texto y nunca lo ejecuta como código (protección contra XSS)
    function escapar($texto)
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
    }

    // Dirección de un archivo propio con la fecha de su último cambio: si el archivo cambia,
    // el navegador lo vuelve a pedir en vez de usar la copia que guardó
    function archivoConVersion(string $ruta)
    {
        return BASE_URL . '/' . $ruta . '?v=' . (@filemtime($ruta) ?: 1);
    }
    function headerAdmin($data="")
    {
        $view_header = "Views/Template/header_admin.php";
        require_once ($view_header);
    }
    function footerAdmin($data="")
    {
        $view_footer = "Views/Template/footer_admin.php";
        require_once ($view_footer);
    }
    
	//Muestra información formateada
	function dep($data)
    {
        $format  = print_r('<pre>');
        $format .= print_r($data);
        $format .= print_r('</pre>');
        return $format;
    }
    function getModal(string $nameModal, $data)
    {
        $view_modal = "Views/Template/Modals/{$nameModal}.php";
        require_once $view_modal;
    }
    //Elimina exceso de espacios entre palabras
    function strClean($strCadena){
        $string = preg_replace(['/\s+/','/^\s|\s$/'],[' ',''], $strCadena);
        $string = trim($string); //Elimina espacios en blanco al inicio y al final
        $string = stripslashes($string); // Elimina las \ invertidas
        $string = str_ireplace("<script>","",$string);
        $string = str_ireplace("</script>","",$string);
        $string = str_ireplace("<script src>","",$string);
        $string = str_ireplace("<script type=>","",$string);
        $string = str_ireplace("SELECT * FROM","",$string);
        $string = str_ireplace("DELETE FROM","",$string);
        $string = str_ireplace("INSERT INTO","",$string);
        $string = str_ireplace("SELECT COUNT(*) FROM","",$string);
        $string = str_ireplace("DROP TABLE","",$string);
        $string = str_ireplace("OR '1'='1","",$string);
        $string = str_ireplace('OR "1"="1"',"",$string);
        $string = str_ireplace('OR ´1´=´1´',"",$string);
        $string = str_ireplace("is NULL; --","",$string);
        $string = str_ireplace("is NULL; --","",$string);
        $string = str_ireplace("LIKE '","",$string);
        $string = str_ireplace('LIKE "',"",$string);
        $string = str_ireplace("LIKE ´","",$string);
        $string = str_ireplace("OR 'a'='a","",$string);
        $string = str_ireplace('OR "a"="a',"",$string);
        $string = str_ireplace("OR ´a´=´a","",$string);
        $string = str_ireplace("OR ´a´=´a","",$string);
        $string = str_ireplace("--","",$string);
        $string = str_ireplace("^","",$string);
        $string = str_ireplace("[","",$string);
        $string = str_ireplace("]","",$string);
        $string = str_ireplace("==","",$string);
        return $string;
    }
    //Genera una contraseña de 10 caracteres
	function passGenerator($length = 10)
    {
        $pass = "";
        $longitudPass=$length;
        $cadena = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz1234567890";
        $longitudCadena=strlen($cadena);

        for($i=1; $i<=$longitudPass; $i++)
        {
            $pos = rand(0,$longitudCadena-1);
            $pass .= substr($cadena,$pos,1);
        }
        return $pass;
    }
    //Genera un token
    function token()
    {
        $r1 = bin2hex(random_bytes(10));
        $r2 = bin2hex(random_bytes(10));
        $r3 = bin2hex(random_bytes(10));
        $r4 = bin2hex(random_bytes(10));
        $token = $r1.'-'.$r2.'-'.$r3.'-'.$r4;
        return $token;
    }
    // Dinero y fechas: una sola forma en todo el sistema, la misma que usa comunes.js en el navegador.
    // Si el dueño quiere otro formato, se cambia aquí (y en comunes.js)

    // 1234.5 → "1,234.50": solo el número, con dos decimales
    function formatoNumero($monto): string
    {
        return number_format(round((float) $monto, 2), 2, SPD, SPM);
    }

    // 1234.5 → "Bs 1,234.50"
    function formatoBs($monto): string
    {
        return SMONEY . ' ' . formatoNumero($monto);
    }

    // "2026-11-26 23:14:05" (como lo guarda la base) → "26/11/2026 23:14"; "2026-11-26" → "26/11/2026".
    // Sin fecha, texto vacío; lo que no es una fecha se devuelve tal cual
    function formatoFecha($fecha): string
    {
        $fecha = trim((string) $fecha);
        if ($fecha === '') {
            return '';
        }
        $momento = strtotime($fecha);
        if ($momento === false) {
            return $fecha;
        }
        return date(strlen($fecha) === 10 ? 'd/m/Y' : 'd/m/Y H:i', $momento);
    }

    // "Jueves 26 de noviembre de 2026" (hoy, si no se indica otro momento)
    function formatoFechaLarga(?int $momento = null): string
    {
        $momento = $momento ?? time();
        $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $dias[(int) date('w', $momento)] . ' ' . date('j', $momento) . ' de ' . $meses[(int) date('n', $momento)] . ' de ' . date('Y', $momento);
    }

    // El día de la semana de una fecha "AAAA-MM-DD": "Sáb" o, con $largo, "Sábado" ('' si no es una fecha).
    // La misma regla que diaDeLaSemana de comunes.js
    function diaDeLaSemana(?string $fecha, bool $largo = false): string
    {
        if ($fecha === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $fecha, $partes)) {
            return '';
        }
        $dias = $largo ? ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'] : ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        return $dias[(int) date('w', mktime(12, 0, 0, (int) $partes[2], (int) $partes[3], (int) $partes[1]))];
    }

    // Para qué se sacó dinero del cajón: el valor que guarda la base y cómo se dice en las pantallas y en los papeles.
    // Un gasto es una compra o un pago del local (en qué, lo dice el detalle de la salida)
    function motivosDeSalida(): array
    {
        return ['gasto' => 'Gasto', 'retiro' => 'Retiro del dueño', 'otro' => 'Otro'];
    }

    // Por qué salió algo del inventario sin venderse. El sobrante (presas cocidas que sobraron) se anota al cerrar la caja
    function motivosDeInventario(): array
    {
        return ['almuerzo' => 'Almuerzo del personal', 'cena' => 'Cena del personal', 'cortesia' => 'Cortesía',
            'danio' => 'Daño', 'sobrante' => 'Sobrante del cierre', 'otro' => 'Otro'];
    }

    // Una cantidad del inventario, como se dice en el local: el pollo, que se guarda en presas, en pollos y presas
    // (20 → "2 pollos y 4 presas"); una bebida, en unidades. Con $conSigno, "+" o "-" adelante (para el historial);
    // con $enPresas, el pollo solo en presas (lo que sale sin venderse se cuenta por presa: "9 presas").
    // La misma regla que formatoCantidad de comunes.js
    function formatoCantidad(int $cantidad, string $tipo, bool $conSigno = false, bool $enPresas = false): string
    {
        $signo = $cantidad < 0 ? '-' : ($conSigno && $cantidad > 0 ? '+' : '');
        $n = abs($cantidad);
        $plural = fn(int $c, string $uno, string $varios) => number_format($c, 0, SPD, SPM) . ' ' . ($c === 1 ? $uno : $varios);
        if ($tipo !== 'pollo') {
            return $signo . $plural($n, 'unidad', 'unidades');
        }
        $pollos = $enPresas ? 0 : intdiv($n, 8);
        $presas = $enPresas ? $n : $n % 8;
        if ($pollos === 0) {
            return $signo . $plural($presas, 'presa', 'presas');
        }
        return $signo . $plural($pollos, 'pollo', 'pollos') . ($presas > 0 ? ' y ' . $plural($presas, 'presa', 'presas') : '');
    }

    // 4.827 → "4.8 %": un porcentaje con un decimal. La misma regla que formatoPorcentaje de comunes.js
    function formatoPorcentaje($valor): string
    {
        return number_format(round((float) $valor, 1) + 0.0, 1, SPD, SPM) . ' %';
    }

    // Revisa la hora de la PC, que sin internet nadie corrige: la de la base (MySQL toma la zona horaria de
    // Windows) tiene que coincidir con la del sistema (PHP usa siempre la de Bolivia), y la última venta no puede
    // figurar más adelante que ahora. Devuelve qué está mal, o '' si está bien. Lo usan Configuración e Inicio
    function problemaDeHora(string $ahoraBase, ?string $ultimaVenta, ?int $ahoraSistema = null): string
    {
        $sistema = $ahoraSistema ?? time();
        $base = strtotime($ahoraBase);
        if ($ahoraBase === '' || $base === false) {
            return '';
        }
        if (abs($base - $sistema) > 120) {
            return 'La hora de la base (' . formatoFecha(date('Y-m-d H:i:s', $base)) . ') no coincide con la del sistema ('
                . formatoFecha(date('Y-m-d H:i:s', $sistema)) . '): en Windows, la zona horaria tiene que ser la de La Paz (UTC-04:00).';
        }
        $venta = $ultimaVenta !== null ? strtotime($ultimaVenta) : false;
        if ($venta !== false && $venta > $base + 300) {
            return 'La hora de la PC está atrasada: la última venta figura el ' . formatoFecha($ultimaVenta) . ' y la PC dice '
                . formatoFecha(date('Y-m-d H:i:s', $base)) . '. Corrige la fecha y la hora de Windows.';
        }
        return '';
    }

    function convertirPalabrasAMayuscula($contenido)
{
    // Divide el contenido en palabras usando espacios en blanco como delimitador
    $palabras = explode(' ', $contenido);

    // Recorre cada palabra y convierte la primera letra a mayúscula
    for ($i = 0; $i < count($palabras); $i++) {
        $palabras[$i] = ucfirst($palabras[$i]);
    }

    // Une las palabras nuevamente para obtener el contenido modificado
    $contenidoModificado = implode(' ', $palabras);

    // Devuelve el contenido modificado
    return $contenidoModificado;
}


    // La petición la hizo el JavaScript de una pantalla (fetch, jQuery) y no el navegador al abrir una pantalla:
    // a esas se les responde con un código y nunca con una redirección (que llegaría como una página entera)
    function esPeticionJs(): bool
    {
        return (isset($_SERVER['HTTP_SEC_FETCH_MODE']) && $_SERVER['HTTP_SEC_FETCH_MODE'] !== 'navigate')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    // Token contra CSRF: uno por sesión. Va en cada formulario y en cada petición POST
    function csrfToken()
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    

 ?>