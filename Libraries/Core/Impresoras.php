<?php
// Las impresoras de Windows: cuál es la de los tickets, cuáles hay instaladas, cuántos papeles esperan en la
// cola de cada una, cómo cancelarlos y una hoja de prueba. A Windows se le pregunta con PowerShell (tarda
// alrededor de un segundo). El sistema imprime copiando el papel a una impresora compartida de esta misma PC
// (\\NOMBRE-DE-LA-PC\impresora): por eso solo se puede elegir una que esté compartida
use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;

class Impresoras
{
    // Ancho del papel de los tickets con la letra normal: 48 columnas en una impresora de 80 mm. La hoja de prueba
    // imprime una regla de este largo para confirmarlo en cada impresora
    public const COLUMNAS = 48;
    // Segundos que se espera a Windows antes de darse por vencido
    private const ESPERA = 20;
    // Letras, números, guiones y un espacio entre palabras: la misma regla que aplica la librería de los
    // tickets. Así un nombre que no sirve se rechaza al guardarlo y no recién al vender
    private const NOMBRE = '/^[\d\w-]+(\s[\d\w-]+)*$/';

    // La impresora de los tickets: la que eligió el administrador en Configuración o, si todavía no la eligió
    // nunca, la de Config/config.local.php (ahí la tenían las instalaciones anteriores). Vacío: ninguna (también
    // si el administrador eligió "Ninguna": entonces no se usa la del archivo)
    public static function deTickets(): string
    {
        require_once __DIR__ . '/../../Models/ConfiguracionModel.php';
        $nunca = "\0";
        $elegida = (new ConfiguracionModel())->leerValor('impresora', $nunca);
        return $elegida !== $nunca ? $elegida : NOMBRE_IMPRESORA;
    }

    public static function nombreValido(string $nombre): bool
    {
        return strlen($nombre) <= 80 && preg_match(self::NOMBRE, $nombre) === 1;
    }

    // Las impresoras instaladas en Windows, con lo que hace falta para elegir una: su nombre, si está
    // compartida y con qué nombre, si Windows la tiene sin conexión y cuántos papeles esperan en su cola.
    // null si Windows no respondió
    public static function lista(): ?array
    {
        $guion = <<<'PS'
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$cola = @{}
foreach ($trabajo in @(Get-CimInstance -ClassName Win32_PrintJob)) {
    $impresora = $trabajo.Name -replace ',\s*\d+$', ''
    if ($cola.ContainsKey($impresora)) { $cola[$impresora] += 1 } else { $cola[$impresora] = 1 }
}
$lista = foreach ($impresora in @(Get-CimInstance -ClassName Win32_Printer)) {
    [pscustomobject]@{
        nombre = [string]$impresora.Name
        compartida = [bool]$impresora.Shared
        nombre_compartido = [string]$impresora.ShareName
        sin_conexion = [bool]$impresora.WorkOffline
        predeterminada = [bool]$impresora.Default
        en_cola = [int]$(if ($cola.ContainsKey($impresora.Name)) { $cola[$impresora.Name] } else { 0 })
    }
}
ConvertTo-Json -InputObject @($lista) -Compress
PS;
        $datos = json_decode((string) self::powershell($guion), true);
        if (!is_array($datos)) {
            return null;
        }
        $lista = [];
        foreach ($datos as $impresora) {
            if (!is_array($impresora) || !isset($impresora['nombre'])) {
                continue;
            }
            $lista[] = [
                'nombre' => (string) $impresora['nombre'],
                'compartida' => !empty($impresora['compartida']),
                'nombre_compartido' => (string) ($impresora['nombre_compartido'] ?? ''),
                'sin_conexion' => !empty($impresora['sin_conexion']),
                'predeterminada' => !empty($impresora['predeterminada']),
                'en_cola' => (int) ($impresora['en_cola'] ?? 0),
            ];
        }
        return $lista;
    }

    // La impresora de la lista que se usa con ese nombre (el compartido), o null si no está
    public static function buscar(array $lista, string $nombre): ?array
    {
        foreach ($lista as $impresora) {
            if ($impresora['compartida'] && strcasecmp($impresora['nombre_compartido'], $nombre) === 0) {
                return $impresora;
            }
        }
        return null;
    }

    // Cancela los papeles que esperan en la cola de esa impresora (los que no salieron porque estaba apagada
    // o sin papel: si no se cancelan, salen todos juntos cuando vuelve). Devuelve cuántos canceló, o null si no
    // se pudo. El nombre viaja como variable de entorno: no se mezcla con la orden
    public static function vaciarCola(string $nombre): ?int
    {
        $guion = <<<'PS'
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$nombre = $env:CHICKENLINDO_IMPRESORA
$impresora = @(Get-CimInstance -ClassName Win32_Printer | Where-Object { $_.Shared -and $_.ShareName -eq $nombre })
if ($impresora.Count -eq 0) { Write-Output '{"cancelados":-1}'; exit 0 }
$trabajos = @(Get-PrintJob -PrinterName $impresora[0].Name)
foreach ($trabajo in $trabajos) { Remove-PrintJob -InputObject $trabajo }
Write-Output ('{"cancelados":' + $trabajos.Count + '}')
PS;
        $datos = json_decode((string) self::powershell($guion, ['CHICKENLINDO_IMPRESORA' => $nombre]), true);
        if (!is_array($datos) || !isset($datos['cancelados']) || (int) $datos['cancelados'] < 0) {
            return null;
        }
        return (int) $datos['cancelados'];
    }

    // Una hoja de prueba: el nombre del negocio, la fecha, letras con tilde (para ver si la impresora las
    // escribe bien) y una frase que dice que está lista. Devuelve '' si Windows la recibió, o el motivo si no
    public static function imprimirPrueba(string $nombre, array $negocio): string
    {
        require_once __DIR__ . '/../../vendor/autoload.php';
        set_error_handler(function ($nivel, $mensaje, $archivo, $linea) {
            throw new \ErrorException($mensaje, 0, $nivel, $archivo, $linea);
        });
        try {
            $papel = new Printer(new WindowsPrintConnector($nombre));
            $papel->setJustification(Printer::JUSTIFY_CENTER);
            $papel->setEmphasis(true);
            $papel->setTextSize(2, 2);
            $papel->text("CHICKEN LINDO A LA LEÑA\n");
            $papel->setTextSize(1, 1);
            $papel->setEmphasis(false);
            if (($negocio['sucursal'] ?? '') !== '') {
                $papel->text($negocio['sucursal'] . "\n");
            }
            $papel->text("\nPRUEBA DE IMPRESORA\n");
            $papel->text(formatoFecha(date('Y-m-d H:i:s')) . "\n\n");
            $papel->text("Letras: á é í ó ú ñ Ñ ¡ ¿\n");
            // Los tickets se arman para COLUMNAS: si la regla no entra en un renglón, esta impresora usa otro ancho
            $papel->text("La regla de abajo debe entrar en un renglón:\n");
            $papel->text(substr(str_repeat('1234567890', 5), 0, self::COLUMNAS) . "\n");
            $papel->text("Si lees esto, la impresora está lista.\n\n");
            $papel->cut();
            $papel->close();
            return '';
        } catch (\Throwable $e) {
            error_log('No se pudo imprimir la prueba en "' . $nombre . '": ' . $e->getMessage());
            return 'Windows no aceptó el papel. Revisa que la impresora siga instalada y compartida con ese nombre.';
        } finally {
            restore_error_handler();
        }
    }

    // Corre un guion de PowerShell y devuelve lo que escribió, o null si falló o tardó demasiado. El guion
    // viaja codificado (-EncodedCommand) y los datos, como variables de entorno: nada de lo que escribe una
    // persona se interpreta como una orden. La salida va a archivos (en Windows no se puede esperar una
    // tubería con un tiempo límite)
    private static function powershell(string $guion, array $variables = []): ?string
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }
        $salida = tempnam(sys_get_temp_dir(), 'cl');
        $errores = tempnam(sys_get_temp_dir(), 'cl');
        $entorno = getenv();
        foreach ($variables as $nombre => $valor) {
            $entorno[$nombre] = $valor;
        }
        $orden = ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass',
            '-EncodedCommand', base64_encode(mb_convert_encoding($guion, 'UTF-16LE', 'UTF-8'))];
        $proceso = proc_open($orden, [0 => ['file', 'NUL', 'r'], 1 => ['file', $salida, 'w'], 2 => ['file', $errores, 'w']],
            $tuberias, null, $entorno, ['bypass_shell' => true]);
        $texto = null;
        if (is_resource($proceso)) {
            $limite = microtime(true) + self::ESPERA;
            do {
                $estado = proc_get_status($proceso);
                if (!$estado['running']) {
                    break;
                }
                usleep(100000);
            } while (microtime(true) < $limite);
            if ($estado['running']) {
                proc_terminate($proceso);
                error_log('Windows tardó más de ' . self::ESPERA . ' segundos en responder por las impresoras.');
            } elseif ($estado['exitcode'] !== 0) {
                error_log('PowerShell no pudo responder por las impresoras: ' . trim((string) file_get_contents($errores)));
            } else {
                // Sin la marca de UTF-8 que PowerShell a veces pone al principio
                $texto = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($salida)));
            }
            proc_close($proceso);
        }
        @unlink($salida);
        @unlink($errores);
        return $texto;
    }
}
