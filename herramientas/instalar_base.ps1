<#
  Crea la base de Chicken Lindo en una PC nueva y deja el sistema listo para entrar.

  Hace, en este orden: la base (utf8mb4_spanish_ci); su usuario propio, con solo los permisos que necesita
  (SELECT, INSERT, UPDATE y DELETE) y una clave inventada al azar; las tablas y los datos iniciales
  (base de datos\instalacion\01_estructura.sql y 02_datos_iniciales.sql); la carpeta de los respaldos;
  Config\config.local.php con esos datos; y al final pregunta los datos del primer administrador.

  Pide una sola vez la clave de root de MySQL (la que se eligió al instalar MySQL) y no la guarda en ningún
  lado. La clave del usuario del sistema no la escribe nadie: queda solo en config.local.php.

  No toca nada que ya exista: si esta PC ya tiene config.local.php, o si la base ya tiene tablas, se detiene
  sin cambiar nada.

  Uso, en PowerShell, desde la carpeta del sistema (por ejemplo C:\xampp\htdocs\pollo):
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_base.ps1
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_base.ps1 -CarpetaRespaldos E:\respaldos-chickenlindo
  Otras opciones, que casi nunca hacen falta: -Base (nombre de la base y de su usuario; chickenlindo),
  -Puerto (el de MySQL; 3306), -MySql (la carpeta bin de MySQL 8.4) y -Php (el php.exe de XAMPP).
#>
param(
    [string]$CarpetaRespaldos = 'D:\respaldos-chickenlindo',
    [string]$Base = 'chickenlindo',
    [int]$Puerto = 3306,
    [string]$MySql = 'C:\Program Files\MySQL\MySQL Server 8.4\bin',
    [string]$Php = ''
)

$ErrorActionPreference = 'Stop'
# Lo que se le manda al cliente de MySQL y lo que escriben los programas va en UTF-8 (las tildes)
$OutputEncoding = New-Object System.Text.UTF8Encoding $false
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

function Stop-Instalacion([string]$mensaje) {
    Write-Host $mensaje -ForegroundColor Red
    exit 1
}

# Corre el cliente de MySQL como root. La orden viaja por la entrada del programa, no en la línea de órdenes
# (así la clave nueva no queda a la vista en la lista de procesos). Devuelve el código, lo que respondió y,
# aparte, lo que dijo en el canal de errores
function Invoke-MysqlRoot([string]$orden, [string]$enLaBase = '') {
    $argumentos = @('--protocol=tcp', '-h', '127.0.0.1', '-P', "$Puerto", '-u', 'root', '--default-character-set=utf8mb4', '-N', '-B', '-r')
    if ($enLaBase -ne '') {
        $argumentos += "--database=$enLaBase"
    }
    # Lo que MySQL escriba en el canal de errores se lee como texto y no corta el script
    $ErrorActionPreference = 'Continue'
    $todo = @($orden | & $clienteMysql @argumentos 2>&1)
    $codigo = $LASTEXITCODE
    $salida = @($todo | Where-Object { $_ -isnot [System.Management.Automation.ErrorRecord] } | ForEach-Object { $_.ToString() }) -join "`n"
    $errores = @($todo | Where-Object { $_ -is [System.Management.Automation.ErrorRecord] } | ForEach-Object { $_.ToString() }) -join "`n"
    return [pscustomobject]@{ Codigo = $codigo; Salida = $salida.Trim(); Errores = $errores.Trim() }
}

if ($Base -notmatch '^[a-z][a-z0-9_]{0,31}$') {
    Stop-Instalacion 'El nombre de la base va en minúsculas, sin espacios ni tildes (por ejemplo chickenlindo).'
}
if ($Puerto -lt 1 -or $Puerto -gt 65535) {
    Stop-Instalacion 'El puerto de MySQL va de 1 a 65535 (normalmente 3306).'
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$htdocs = Split-Path -Parent $proyecto
if ($Php -eq '') {
    $Php = Join-Path (Split-Path -Parent $htdocs) 'php\php.exe'
}
$clienteMysql = Join-Path $MySql 'mysql.exe'
$volcadoMysql = Join-Path $MySql 'mysqldump.exe'
$estructura = Join-Path $proyecto 'base de datos\instalacion\01_estructura.sql'
$datosIniciales = Join-Path $proyecto 'base de datos\instalacion\02_datos_iniciales.sql'
$crearAdmin = Join-Path $proyecto 'base de datos\instalacion\crear_admin.php'
$ejemplo = Join-Path $proyecto 'Config\config.ejemplo.php'
$config = Join-Path $proyecto 'Config\config.local.php'

$hacenFalta = [ordered]@{
    $Php = 'El sistema tiene que estar dentro de la carpeta htdocs de XAMPP (por ejemplo C:\xampp\htdocs\pollo).'
    $clienteMysql = '¿Está instalado MySQL 8.4? Si está en otra carpeta, indica su carpeta bin con -MySql.'
    $volcadoMysql = '¿Está instalado MySQL 8.4? Si está en otra carpeta, indica su carpeta bin con -MySql.'
    $estructura = 'El sistema no se copió completo.'
    $datosIniciales = 'El sistema no se copió completo.'
    $crearAdmin = 'El sistema no se copió completo.'
    $ejemplo = 'El sistema no se copió completo.'
}
foreach ($archivo in $hacenFalta.Keys) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Stop-Instalacion "No se encontró $archivo. $($hacenFalta[$archivo])"
    }
}

if (Test-Path -LiteralPath $config) {
    Stop-Instalacion ("Esta PC ya tiene su configuración (Config\config.local.php): el instalador no la cambia ni toca la base.`n" +
        "Para ver cómo quedó todo: & `"$Php`" herramientas\comprobar_instalacion.php")
}
$carpetaSistema = Split-Path -Leaf $proyecto
if ($carpetaSistema -notmatch '^[A-Za-z0-9_-]+$') {
    Stop-Instalacion "La carpeta del sistema ($carpetaSistema) lleva solo letras sin tilde, números, - o _: renómbrala (por ejemplo pollo)."
}

# Con PHP 8.2 se probó el sistema
$versionPhp = 0
[void][int]::TryParse(((& $Php -r 'echo PHP_VERSION_ID;') | Out-String).Trim(), [ref]$versionPhp)
if ($versionPhp -lt 80200) {
    Stop-Instalacion 'El PHP de este XAMPP es anterior a 8.2: el sistema necesita XAMPP con PHP 8.2 (mira la guía de instalación, "Si el XAMPP del local es viejo").'
}

# La carpeta de los respaldos: fuera de lo que publica Apache y en una unidad que exista
$respaldos = [System.IO.Path]::GetFullPath($CarpetaRespaldos).TrimEnd('\')
$unidad = [System.IO.Path]::GetPathRoot($respaldos)
if ($respaldos.Length -le 3) {
    Stop-Instalacion 'Para los respaldos elige una carpeta, no la unidad entera (por ejemplo D:\respaldos-chickenlindo).'
}
if (-not (Test-Path -LiteralPath $unidad)) {
    Stop-Instalacion "No existe la unidad $unidad. Elige otra carpeta para los respaldos con -CarpetaRespaldos (por ejemplo C:\respaldos-chickenlindo)."
}
if (($respaldos + '\').StartsWith($htdocs.TrimEnd('\') + '\', [System.StringComparison]::OrdinalIgnoreCase)) {
    Stop-Instalacion "La carpeta de los respaldos no puede estar dentro de $htdocs (la que publica Apache): elige otra, mejor en otra unidad."
}
if ($respaldos.Contains("'") -or $MySql.Contains("'")) {
    Stop-Instalacion 'Las carpetas no pueden llevar comillas en el nombre.'
}

# La clave de root: se pide una vez y solo la usan los programas de MySQL que corre este script
$puseLaClave = $false
if (-not $env:MYSQL_PWD) {
    $segura = Read-Host 'Clave de root de MySQL (la que elegiste al instalar MySQL)' -AsSecureString
    $puntero = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    try {
        $env:MYSQL_PWD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($puntero)
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($puntero)
    }
    $puseLaClave = $true
}

try {
    $version = Invoke-MysqlRoot 'SELECT VERSION();'
    if ($version.Codigo -ne 0) {
        Stop-Instalacion ("No se pudo entrar a MySQL como root en el puerto $Puerto. Revisa la clave y que el servicio MySQL84 esté iniciado.`n" +
            "MySQL dijo: $($version.Errores)")
    }
    if ($version.Salida -match 'mariadb') {
        Stop-Instalacion ("En el puerto $Puerto responde el MySQL de XAMPP ($($version.Salida)), no MySQL 8.4. Detén el de XAMPP " +
            '(en el panel de XAMPP: Stop, y que no arranque solo) y vuelve a correr el instalador.')
    }
    Write-Host "MySQL $($version.Salida): se entró como root."

    $tablas = Invoke-MysqlRoot ("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{0}';" -f $Base)
    if ($tablas.Codigo -ne 0) {
        Stop-Instalacion "No se pudo revisar la base $Base. MySQL dijo: $($tablas.Errores)"
    }
    if ([int]$tablas.Salida -gt 0) {
        Stop-Instalacion "La base $Base ya existe y tiene $($tablas.Salida) tablas: el instalador no la toca."
    }

    # La clave del usuario del sistema: 32 letras y números al azar (del generador criptográfico de Windows)
    $bytes = New-Object 'byte[]' 16
    $generador = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $generador.GetBytes($bytes)
    } finally {
        $generador.Dispose()
    }
    $claveSistema = -join ($bytes | ForEach-Object { $_.ToString('x2') })

    $crear = @(
        'CREATE DATABASE IF NOT EXISTS `{0}` CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;'
        'ALTER DATABASE `{0}` CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;'
        'CREATE USER IF NOT EXISTS ''{0}''@''localhost'' IDENTIFIED BY ''{1}'';'
        'ALTER USER ''{0}''@''localhost'' IDENTIFIED BY ''{1}'';'
        'GRANT SELECT, INSERT, UPDATE, DELETE ON `{0}`.* TO ''{0}''@''localhost'';'
    ) -join "`n"
    $creada = Invoke-MysqlRoot ($crear -f $Base, $claveSistema)
    if ($creada.Codigo -ne 0) {
        Stop-Instalacion "No se pudo crear la base o su usuario. MySQL dijo: $($creada.Errores)"
    }
    Write-Host "Base $Base y su usuario $Base (solo SELECT, INSERT, UPDATE y DELETE): creados."

    foreach ($archivo in @($estructura, $datosIniciales)) {
        $carga = Invoke-MysqlRoot ('source ' + ($archivo -replace '\\', '/')) $Base
        if ($carga.Codigo -ne 0) {
            # Estaba vacía antes de empezar: se borra para poder volver a intentar desde cero
            [void](Invoke-MysqlRoot ('DROP DATABASE `{0}`;' -f $Base))
            Stop-Instalacion ("No se pudo cargar $(Split-Path -Leaf $archivo). La base se borró (estaba vacía) para que puedas volver a intentar.`n" +
                "MySQL dijo: $($carga.Errores)")
        }
    }
    $cuenta = Invoke-MysqlRoot ('SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ''{0}''), (SELECT COUNT(*) FROM `{0}`.menu), @@datadir;' -f $Base)
    $partes = $cuenta.Salida -split "`t"
    if ($cuenta.Codigo -ne 0 -or $partes.Count -lt 3 -or [int]$partes[0] -eq 0 -or [int]$partes[1] -eq 0) {
        [void](Invoke-MysqlRoot ('DROP DATABASE `{0}`;' -f $Base))
        Stop-Instalacion ("Las tablas o los datos iniciales no quedaron cargados. La base se borró para que puedas volver a intentar.`n" +
            "MySQL dijo: $($cuenta.Errores) $($cuenta.Salida)")
    }
    Write-Host "Tablas y datos iniciales cargados: $($partes[0]) tablas y $($partes[1]) productos en la carta."
    $datosDeMysql = $partes[2]
} finally {
    if ($puseLaClave) {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }
}

if (-not (Test-Path -LiteralPath $respaldos)) {
    New-Item -ItemType Directory -Path $respaldos | Out-Null
}
Write-Host "Carpeta de los respaldos: $respaldos"
if ([System.IO.Path]::GetPathRoot($datosDeMysql) -eq $unidad) {
    Write-Host "  Ojo: está en la misma unidad ($unidad) que la base. Si esa unidad se daña se pierden las dos: mejor otra unidad." -ForegroundColor Yellow
}

# Config\config.local.php: el ejemplo con los datos de esta PC (en UTF-8 sin BOM: nada antes de <?php)
$texto = [System.IO.File]::ReadAllText($ejemplo, [System.Text.Encoding]::UTF8)
$valores = [ordered]@{
    'base_url' = "'http://localhost/$carpetaSistema'"
    'db_puerto' = "$Puerto"
    'db_nombre' = "'$Base'"
    'db_usuario' = "'$Base'"
    'db_clave' = "'$claveSistema'"
    'carpeta_respaldos' = "'" + ($respaldos -replace '\\', '/') + "'"
    'mysqldump' = "'" + ($volcadoMysql -replace '\\', '/') + "'"
}
foreach ($dato in $valores.Keys) {
    $patron = "(?m)^(\s*'" + [regex]::Escape($dato) + "'\s*=>\s*)('[^']*'|\d+)"
    $encontrados = [regex]::Matches($texto, $patron)
    if ($encontrados.Count -ne 1) {
        Stop-Instalacion "Config\config.ejemplo.php cambió y no tiene el dato '$dato' como se esperaba: no se escribió la configuración."
    }
    $hallado = $encontrados[0]
    $texto = $texto.Substring(0, $hallado.Index) + $hallado.Groups[1].Value + $valores[$dato] + $texto.Substring($hallado.Index + $hallado.Length)
}
[System.IO.File]::WriteAllText($config, $texto, (New-Object System.Text.UTF8Encoding $false))
$ErrorActionPreference = 'Continue'
$revision = @(& $Php -l $config 2>&1 | ForEach-Object { $_.ToString() }) -join "`n"
$codigo = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($codigo -ne 0) {
    Stop-Instalacion "Config\config.local.php quedó mal escrito: $revision"
}
Write-Host 'Config\config.local.php: escrito (modo producción y solo desde esta PC).'

Write-Host ''
Write-Host 'Ahora el primer administrador: con su cédula se entra al sistema.' -ForegroundColor Cyan
Write-Host 'Escribe el nombre y el apellido sin tildes ni ñ (después se corrigen en Usuarios).' -ForegroundColor Cyan
& $Php $crearAdmin
if ($LASTEXITCODE -ne 0) {
    Stop-Instalacion ("No se creó el administrador. La base y la configuración ya están: créalo con`n" +
        "  & `"$Php`" `"base de datos\instalacion\crear_admin.php`"")
}

Write-Host ''
Write-Host "Listo: el sistema ya abre en http://localhost/$carpetaSistema" -ForegroundColor Green
Write-Host 'Sigue con la guía (docs\instalacion.md): Apache, el respaldo diario y la revisión final.'
exit 0
