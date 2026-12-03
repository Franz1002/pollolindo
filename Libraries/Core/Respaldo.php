<?php
// El respaldo de la base: una copia completa (estructura y datos) en un archivo .sql, hecha con el mysqldump del
// servidor. La hace sola, todos los días, una tarea programada de Windows (herramientas/respaldar.php) y también
// el botón "Respaldar ahora" de la pantalla Respaldos.
// Cada respaldo se escribe primero con otro nombre y, si terminó completo y trae todas las tablas, recibe su
// nombre final (con la fecha): así nunca queda a la vista uno a medias. Los viejos se borran solos: quedan todos
// los de los últimos 30 días y, de antes, el último de cada mes durante un año. Solo se tocan los archivos con el
// nombre que pone el sistema. El resultado queda en la tabla configuracion (Inicio avisa si falta un respaldo) y
// en respaldos.log, en la misma carpeta
class Respaldo
{
    // Los de estos últimos días se guardan todos
    const DIAS = 30;
    // De antes, el último de cada mes durante estos meses
    const MESES = 12;
    // Pasado este tiempo sin un respaldo bueno, Inicio avisa (la tarea corre una vez por día)
    const HORAS_AL_DIA = 48;
    // Minutos como máximo para sacar un respaldo
    const MINUTOS = 10;
    // Nombre de la tarea programada de Windows (la crea herramientas/programar_respaldo.ps1)
    const TAREA = 'Chicken Lindo - respaldo diario';

    // Hace un respaldo ahora. Devuelve ['ok' => bool, 'msg' => texto para la persona]
    public static function hacer(): array
    {
        [$carpeta, $problema] = self::carpeta();
        if ($problema !== '') {
            return self::fallo($problema, '');
        }
        if (!is_file(PROGRAMA_MYSQLDUMP)) {
            return self::fallo('No se encontró el programa que saca el respaldo (' . PROGRAMA_MYSQLDUMP
                . '). Revisa "mysqldump" en Config/config.local.php.', $carpeta);
        }
        $pdo = Conexion::obtener();
        // Uno a la vez: si ya se está haciendo uno (la tarea programada y el botón al mismo tiempo), este no empieza
        $candado = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $candado->execute(['respaldo_' . DB_NAME]);
        if ((int) $candado->fetchColumn() !== 1) {
            return ['ok' => false, 'msg' => 'Ya se está haciendo un respaldo en este momento. Espera un minuto y vuelve a mirar.'];
        }
        try {
            // Lo que haya quedado a medias de un respaldo anterior que se cortó (ahora no hay otro en curso)
            foreach (glob($carpeta . DIRECTORY_SEPARATOR . 'respaldo_' . DB_NAME . '_*.sql.parcial') ?: [] as $resto) {
                @unlink($resto);
            }
            $nombre = 'respaldo_' . DB_NAME . '_' . date('Y-m-d_His') . '.sql';
            $final = $carpeta . DIRECTORY_SEPARATOR . $nombre;
            $parcial = $final . '.parcial';
            $tablas = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
            $error = self::mysqldump($parcial);
            if ($error === '') {
                $error = self::revisar($parcial, $tablas);
            }
            if ($error === '' && !@rename($parcial, $final)) {
                $error = 'No se pudo ponerle su nombre final al respaldo.';
            }
            if ($error !== '') {
                @unlink($parcial);
                return self::fallo($error, $carpeta);
            }
            $bytes = (int) filesize($final);
            foreach (self::sobrantes(self::lista($carpeta), date('Y-m-d')) as $viejo) {
                @unlink($carpeta . DIRECTORY_SEPARATOR . $viejo);
            }
            self::guardar(['respaldo_bien' => date('Y-m-d H:i:s'), 'respaldo_archivo' => $nombre, 'respaldo_bytes' => (string) $bytes]);
            self::anotar($carpeta, "bien   $nombre ($bytes bytes, $tablas tablas)");
            return ['ok' => true, 'msg' => 'Respaldo hecho: ' . $nombre . ' (' . self::tamano($bytes) . ').'];
        } finally {
            $libre = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $libre->execute(['respaldo_' . DB_NAME]);
        }
    }

    // La carpeta configurada, revisada: que exista y que no esté dentro del sistema ni de la carpeta que publica
    // Apache (ahí un respaldo se podría bajar desde el navegador, con las ventas y los datos de las personas).
    // Devuelve [ruta real, ''] o ['', qué está mal]
    public static function carpeta(): array
    {
        if (CARPETA_RESPALDOS === '') {
            return ['', 'Falta decir en qué carpeta se guardan los respaldos: "carpeta_respaldos" en Config/config.local.php.'];
        }
        $ruta = realpath(CARPETA_RESPALDOS);
        if ($ruta === false || !is_dir($ruta)) {
            return ['', 'No existe la carpeta de respaldos (' . CARPETA_RESPALDOS . '). Créala o corrige "carpeta_respaldos" en Config/config.local.php.'];
        }
        // La carpeta que contiene al sistema (htdocs, en XAMPP)
        $publica = realpath(dirname(__DIR__, 3));
        if ($publica !== false && self::dentroDe($ruta, $publica)) {
            return ['', 'La carpeta de respaldos no puede estar dentro de ' . $publica . ' (la que publica Apache): elige otra, mejor en otra unidad.'];
        }
        return [$ruta, ''];
    }

    // Los respaldos que hizo el sistema en esa carpeta, del más nuevo al más viejo
    public static function lista(string $carpeta): array
    {
        $patron = '/^respaldo_' . preg_quote(DB_NAME, '/') . '_(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})\.sql$/';
        $lista = [];
        foreach (scandir($carpeta) ?: [] as $archivo) {
            if (preg_match($patron, $archivo, $partes)) {
                $lista[] = [
                    'archivo' => $archivo,
                    'fecha' => "$partes[1] $partes[2]:$partes[3]:$partes[4]",
                    'bytes' => (int) @filesize($carpeta . DIRECTORY_SEPARATOR . $archivo),
                ];
            }
        }
        usort($lista, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return $lista;
    }

    // Qué respaldos sobran (para borrarlos): se guardan todos los de los últimos 30 días, contando hoy, y de antes
    // el último de cada mes durante un año (el mes actual cuenta como uno de los doce). Un mes que ya tiene uno
    // entre los de los últimos 30 días no guarda otro más viejo. La lista viene del más nuevo al más viejo
    public static function sobrantes(array $lista, string $hoy): array
    {
        $desde = date('Y-m-d', strtotime("$hoy -" . (self::DIAS - 1) . ' days'));
        $mesMasViejo = date('Y-m', strtotime(substr($hoy, 0, 7) . '-01 -' . (self::MESES - 1) . ' months'));
        $mesesGuardados = [];
        $sobran = [];
        foreach ($lista as $respaldo) {
            $dia = substr($respaldo['fecha'], 0, 10);
            $mes = substr($dia, 0, 7);
            if ($dia >= $desde) {
                $mesesGuardados[$mes] = true;
                continue;
            }
            if ($mes >= $mesMasViejo && !isset($mesesGuardados[$mes])) {
                $mesesGuardados[$mes] = true;
                continue;
            }
            $sobran[] = $respaldo['archivo'];
        }
        return $sobran;
    }

    // Cómo salió el último respaldo: el último bueno (fecha, archivo y tamaño) y el último que falló (fecha y motivo)
    public static function estado(): array
    {
        require_once __DIR__ . '/../../Models/ConfiguracionModel.php';
        $config = new ConfiguracionModel();
        return [
            'bien' => $config->leerValor('respaldo_bien'),
            'archivo' => $config->leerValor('respaldo_archivo'),
            'bytes' => (int) $config->leerValor('respaldo_bytes', '0'),
            'fallo' => $config->leerValor('respaldo_fallo'),
            'motivo' => $config->leerValor('respaldo_motivo'),
        ];
    }

    // Lo que tiene que saber el administrador, en pocas palabras ('' si está al día). Al día: hubo uno bueno en las
    // últimas 48 horas y después no falló ninguno. Lo usan Inicio ("Para mirar hoy") y la pantalla Respaldos
    public static function aviso(?array $estado = null, ?int $ahora = null): string
    {
        if (CARPETA_RESPALDOS === '') {
            return 'Respaldo sin configurar';
        }
        if (self::carpeta()[1] !== '') {
            return 'Revisar la carpeta de respaldos';
        }
        $estado = $estado ?? self::estado();
        $ahora = $ahora ?? time();
        if ($estado['fallo'] !== '' && $estado['fallo'] > $estado['bien']) {
            return 'El último respaldo falló';
        }
        if ($estado['bien'] === '') {
            return 'Todavía no hay respaldos';
        }
        if (strtotime($estado['bien']) < $ahora - self::HORAS_AL_DIA * 3600) {
            return 'Sin respaldo desde el ' . substr(formatoFecha($estado['bien']), 0, 5);
        }
        return '';
    }

    // ¿Está programada en Windows la tarea que lo hace todos los días? null si no se pudo saber
    public static function programado(): ?bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }
        $proceso = proc_open(['schtasks', '/Query', '/TN', self::TAREA], [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']],
            $tuberias, null, null, ['bypass_shell' => true]);
        return is_resource($proceso) ? proc_close($proceso) === 0 : null;
    }

    // 85000 → "83 KB"; 1300000 → "1.2 MB"; 120000000000 → "111.8 GB"
    public static function tamano(int $bytes): string
    {
        if ($bytes < 1024 * 1024) {
            return max(1, (int) round($bytes / 1024)) . ' KB';
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return number_format($bytes / 1024 / 1024, 1, SPD, SPM) . ' MB';
        }
        return number_format($bytes / 1024 / 1024 / 1024, 1, SPD, SPM) . ' GB';
    }

    // Saca el respaldo con mysqldump. Devuelve '' si salió bien, o qué pasó.
    // --single-transaction: una foto coherente de la base sin frenar las ventas (alcanza con el permiso SELECT);
    // --no-tablespaces: no pide el permiso PROCESS, que el usuario del sistema no tiene. La clave va en una variable
    // de entorno y no en la orden: así no queda a la vista en la lista de procesos de Windows
    private static function mysqldump(string $archivo): string
    {
        $errores = tempnam(sys_get_temp_dir(), 'res');
        $entorno = getenv();
        $entorno['MYSQL_PWD'] = DB_PASSWORD;
        $orden = [PROGRAMA_MYSQLDUMP, '--host=' . DB_HOST, '--port=' . DB_PORT, '--user=' . DB_USER, '--protocol=tcp',
            '--default-character-set=utf8mb4', '--single-transaction', '--no-tablespaces', '--result-file=' . $archivo, DB_NAME];
        $proceso = proc_open($orden, [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', $errores, 'w']],
            $tuberias, null, $entorno, ['bypass_shell' => true]);
        if (!is_resource($proceso)) {
            @unlink($errores);
            return 'No se pudo abrir el programa que saca el respaldo.';
        }
        $limite = microtime(true) + self::MINUTOS * 60;
        do {
            $estado = proc_get_status($proceso);
            if (!$estado['running']) {
                break;
            }
            usleep(200000);
        } while (microtime(true) < $limite);
        $detalle = '';
        if ($estado['running']) {
            proc_terminate($proceso);
            $detalle = 'El respaldo tardó más de ' . self::MINUTOS . ' minutos y se canceló.';
        } elseif ($estado['exitcode'] !== 0) {
            // La primera línea de lo que dijo mysqldump (nunca trae la clave)
            $dijo = trim(strtok((string) file_get_contents($errores), "\n") ?: '');
            $detalle = 'El programa de respaldo no pudo sacarlo' . ($dijo !== '' ? ': ' . $dijo : '.');
        }
        proc_close($proceso);
        @unlink($errores);
        return $detalle;
    }

    // Un respaldo sirve si terminó completo (mysqldump escribe "-- Dump completed" al final) y trae todas las tablas
    private static function revisar(string $archivo, int $tablas): string
    {
        $lectura = @fopen($archivo, 'r');
        if ($lectura === false) {
            return 'No se pudo leer el respaldo recién hecho.';
        }
        $creadas = 0;
        $completo = false;
        while (($linea = fgets($lectura)) !== false) {
            if (strncmp($linea, 'CREATE TABLE ', 13) === 0) {
                $creadas++;
            } elseif (strncmp($linea, '-- Dump completed', 17) === 0) {
                $completo = true;
            }
        }
        fclose($lectura);
        if (!$completo) {
            return 'El respaldo quedó incompleto: no terminó de escribirse.';
        }
        if ($creadas !== $tablas) {
            return "El respaldo trae $creadas tablas y la base tiene $tablas.";
        }
        return '';
    }

    // Anota un respaldo que no se pudo hacer y devuelve la respuesta para la persona
    private static function fallo(string $motivo, string $carpeta): array
    {
        self::guardar(['respaldo_fallo' => date('Y-m-d H:i:s'), 'respaldo_motivo' => $motivo]);
        if ($carpeta !== '') {
            self::anotar($carpeta, "falló  $motivo");
        }
        return ['ok' => false, 'msg' => 'No se hizo el respaldo. ' . $motivo];
    }

    private static function guardar(array $valores): void
    {
        require_once __DIR__ . '/../../Models/ConfiguracionModel.php';
        $config = new ConfiguracionModel();
        try {
            foreach ($valores as $clave => $valor) {
                $config->guardarValor($clave, $valor);
            }
        } catch (\Throwable $e) {
            error_log('No se pudo anotar el resultado del respaldo: ' . $e->getMessage());
        }
    }

    // Una línea en respaldos.log, junto a los respaldos: sirve para saber qué pasó con la tarea programada
    private static function anotar(string $carpeta, string $linea): void
    {
        @file_put_contents($carpeta . DIRECTORY_SEPARATOR . 'respaldos.log', date('Y-m-d H:i:s') . "  $linea\r\n", FILE_APPEND | LOCK_EX);
    }

    private static function dentroDe(string $ruta, string $padre): bool
    {
        $ruta = rtrim(strtolower(str_replace('\\', '/', $ruta)), '/') . '/';
        $padre = rtrim(strtolower(str_replace('\\', '/', $padre)), '/') . '/';
        return strncmp($ruta, $padre, strlen($padre)) === 0;
    }
}
