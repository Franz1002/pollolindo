<#
  Instala la IA de Chicken Lindo en esta PC: el pronóstico del pollo y la IA de la caja.

  Se corre una sola vez, con internet (después todo funciona sin internet). Hace, en orden:
    1. el entorno de Python de la IA (ia_caja\venv), con Python 3.14;
    2. sus librerías, con las mismas versiones con las que se probó el sistema (ia_caja\requirements.txt; unos
       700 MB, la más grande es torch);
    3. el modelo Chronos-2 (unos 480 MB, de Hugging Face), comprobando que sea exactamente el que se evaluó;
    4. un pronóstico de prueba sin internet, con ventas inventadas: así se sabe hoy si el modelo funciona, sin esperar
       los 14 días de ventas del primer pronóstico de verdad;
    5. las dos tareas de Windows: primero el servicio de IA de la caja, que arranca al iniciar sesión, y después el
       pronóstico de cada mañana, que también le enseña a la IA de la caja (programar_ia_caja.ps1 y
       programar_pronostico.ps1; en ese orden, así la prueba del pronóstico ya encuentra el servicio andando).
  Lo que ya está hecho no se repite: si se cortó a mitad de camino, se vuelve a correr. Si el servicio de IA de la caja
  ya anda (al actualizar el sistema), lo detiene mientras cambia las librerías y lo vuelve a arrancar al final.

  Antes hay que instalar Python 3.14 de 64 bits desde python.org (con las opciones que trae).

  Uso, en PowerShell, desde la carpeta del sistema (por ejemplo C:\xampp\htdocs\pollo), con la cuenta de Windows
  que se usa todos los días en el local:
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1 -Python C:\ruta\python.exe   (otro Python 3.14)
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1 -SinTareas    (sin el paso 5)
    powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1 -Kit D:\kit-chickenlindo

  Con -Kit no usa internet: las librerías y el modelo salen de la carpeta del kit de instalación (la que arma
  herramientas\armar_kit.ps1 en una PC con internet), con las mismas versiones y la misma comprobación del modelo.
#>
param(
    [string]$Python = '',
    [switch]$SinTareas,
    [string]$Kit = ''
)

$ErrorActionPreference = 'Stop'
$versionPython = '3.14'
$tareaServicio = 'Chicken Lindo - IA de la caja'
# Si este script detuvo el servicio de IA de la caja (para cambiar sus librerías) y no llegó a volver a arrancarlo
$script:servicioDetenido = $false

function Terminar([string]$mensaje) {
    Write-Host $mensaje -ForegroundColor Red
    if ($script:servicioDetenido) {
        Write-Host 'El servicio de IA de la caja quedó detenido: vuelve a correr este script (al terminar, lo vuelve a arrancar). Mientras tanto, el cierre sigue con la tolerancia.' -ForegroundColor Yellow
    }
    exit 1
}

function Paso([string]$texto) {
    Write-Host ''
    Write-Host $texto -ForegroundColor Cyan
}

# Corre un programa y devuelve lo que dijo (las dos salidas juntas) y su código, sin que su canal de errores corte este script
function Correr-Programa([string]$programa, [string[]]$argumentos) {
    $ErrorActionPreference = 'Continue'
    # Cada línea como texto (las del canal de errores llegan como errores de PowerShell, con datos de más)
    $salida = (& $programa @argumentos 2>&1 | ForEach-Object { "$_" } | Out-String).Trim()
    return @{ salida = $salida; codigo = $LASTEXITCODE }
}

# La versión de un python.exe ("3.14"), o '' si no responde
function Version-DePython([string]$programa) {
    $r = Correr-Programa $programa @('-c', 'import sys; print(str(sys.version_info[0]) + chr(46) + str(sys.version_info[1]))')
    if ($r.codigo -eq 0) { return $r.salida }
    return ''
}

# Para qué PC es un python.exe: "64 AMD64" es el de 64 bits de una PC común (las librerías fijadas son para ese; con
# otro, pip no encuentra torch y parecería un problema de internet). '' si no responde
function Arquitectura-DePython([string]$programa) {
    $r = Correr-Programa $programa @('-c', 'import platform, struct; print(struct.calcsize(chr(80)) * 8, platform.machine())')
    if ($r.codigo -eq 0) { return $r.salida }
    return ''
}

# ¿Responde el servicio de IA de la caja? Lo que dice /salud, o $null
function Preguntar-Salud {
    try {
        return (Invoke-WebRequest -Uri ($url + '/salud') -UseBasicParsing -TimeoutSec 2).Content | ConvertFrom-Json
    } catch {
        return $null
    }
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$xampp = Split-Path -Parent (Split-Path -Parent $proyecto)
$phpConsola = Join-Path $xampp 'php\php.exe'
$carpetaIA = Join-Path $proyecto 'ia_caja'
$requisitos = Join-Path $carpetaIA 'requirements.txt'
foreach ($archivo in @($phpConsola, $requisitos, (Join-Path $carpetaIA 'bajar_modelo.py'), (Join-Path $carpetaIA 'pronosticar.py'))) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Terminar "No se encontró $archivo. El sistema tiene que estar dentro de la carpeta htdocs de XAMPP."
    }
}
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$env:PYTHONIOENCODING = 'utf-8'

# Dónde van el Python de la IA y los modelos: lo dice la configuración del sistema (Config/config.local.php)
$env:CHICKENLINDO_PROYECTO = $proyecto
$leer = "chdir(getenv('CHICKENLINDO_PROYECTO')); require 'Config/Config.php'; echo json_encode(['python' => PYTHON_IA, 'modelos' => CARPETA_MODELOS_IA, 'url' => URL_SERVICIO_IA]);"
$r = Correr-Programa $phpConsola @('-r', $leer)
try {
    $config = $r.salida | ConvertFrom-Json
} catch {
    Terminar ("No se pudo leer la configuración del sistema:`n" + $r.salida)
}
$pythonIA = $config.python -replace '/', '\'
$carpetaModelos = $config.modelos -replace '/', '\'
$url = $config.url
$esEntorno = $pythonIA -match '\\Scripts\\python\.exe$'
$entorno = if ($esEntorno) { Split-Path -Parent (Split-Path -Parent $pythonIA) } else { '' }

# Con -Kit, las librerías y el modelo salen de esa carpeta: se revisa antes de tocar nada
$ruedas = ''
$modeloDelKit = ''
$dondePython = 'Instálalo desde python.org (64 bits, con las opciones que trae)'
if ($Kit) {
    if (-not (Test-Path -LiteralPath $Kit -PathType Container)) {
        Terminar "No se encontró la carpeta del kit ($Kit)."
    }
    $Kit = (Resolve-Path -LiteralPath $Kit).Path
    $ruedas = Join-Path $Kit 'ruedas'
    $modeloDelKit = Join-Path $Kit 'modelo'
    if (-not (Test-Path -Path (Join-Path $ruedas '*.whl')) -or -not (Test-Path -LiteralPath (Join-Path $modeloDelKit 'chronos-2\model.safetensors') -PathType Leaf)) {
        Terminar "La carpeta del kit ($Kit) no está completa: tiene que tener las librerías en ruedas\ y el modelo en modelo\chronos-2\. Corre antes comprobar_kit.ps1, que está en esa carpeta."
    }
    $instaladorPython = Get-ChildItem -Path (Join-Path $Kit 'instaladores\python-3.14*-amd64.exe') -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($instaladorPython) { $dondePython = "Instálalo con el instalador del kit ($($instaladorPython.FullName), con las opciones que trae)" }
    Write-Host "Sin internet: las librerías y el modelo salen del kit ($Kit)."
}

Paso "1. El entorno de Python de la IA ($pythonIA)"
if (Test-Path -LiteralPath $pythonIA -PathType Leaf) {
    $tiene = Version-DePython $pythonIA
    $arquitectura = Arquitectura-DePython $pythonIA
    if ($tiene -ne $versionPython -or $arquitectura -ne '64 AMD64') {
        $es = if (-not $tiene) { 'no responde (está dañado)' } elseif ($tiene -ne $versionPython) { "es Python $tiene" } else { "no es el de 64 bits para PC comunes ($arquitectura)" }
        $queHacer = if ($esEntorno) { "Borra la carpeta $entorno y vuelve a correr este script: la crea de nuevo." } else { 'Cambia python_ia en Config\config.local.php por el de un entorno de Python (\Scripts\python.exe).' }
        Terminar "El Python de la IA ($pythonIA) $es y tiene que ser Python $versionPython de 64 bits. $queHacer"
    }
    Write-Host "Ya está (Python $tiene)."
} else {
    if (-not $esEntorno) {
        Terminar "python_ia, en Config\config.local.php, tiene que terminar en \Scripts\python.exe para que este script cree el entorno (dice $pythonIA)."
    }
    # El Python 3.14 de la PC: el que se diga, o el que conoce el lanzador "py" de python.org, o donde lo deja su instalador
    $base = $Python
    if (-not $base) {
        $lanzador = Get-Command py -ErrorAction SilentlyContinue
        if ($lanzador) {
            $r = Correr-Programa $lanzador.Source @("-$versionPython", '-c', 'import sys; print(sys.executable)')
            if ($r.codigo -eq 0) { $base = $r.salida }
        }
    }
    if (-not $base) {
        # Los dos primeros, del instalador de siempre; el tercero, del administrador de instalaciones de python.org
        foreach ($posible in @((Join-Path $env:LOCALAPPDATA 'Programs\Python\Python314\python.exe'), (Join-Path $env:ProgramFiles 'Python314\python.exe'),
                (Join-Path $env:LOCALAPPDATA 'Python\pythoncore-3.14-64\python.exe'))) {
            if (Test-Path -LiteralPath $posible -PathType Leaf) { $base = $posible; break }
        }
    }
    if (-not $base -or -not (Test-Path -LiteralPath $base -PathType Leaf)) {
        Terminar "No se encontró Python $versionPython. $dondePython y vuelve a correr este script, o di cuál con -Python C:\ruta\python.exe."
    }
    $tiene = Version-DePython $base
    if ($tiene -ne $versionPython) {
        Terminar "$base es Python $tiene y tiene que ser $versionPython."
    }
    $arquitectura = Arquitectura-DePython $base
    if ($arquitectura -ne '64 AMD64') {
        Terminar "$base no es el Python de 64 bits para PC comunes ($arquitectura). Instala el `"Windows installer (64-bit)`" de python.org y vuelve a correr este script, o di cuál con -Python C:\ruta\python.exe."
    }
    $r = Correr-Programa $base @('-m', 'venv', $entorno)
    if ($r.codigo -ne 0 -or -not (Test-Path -LiteralPath $pythonIA -PathType Leaf)) {
        Terminar ("No se pudo crear el entorno en $entorno`n" + $r.salida)
    }
    Write-Host "Creado con $base."
}

# Mientras se instalan las librerías, el servicio de IA de la caja tiene que estar detenido: Windows no deja reemplazar
# los archivos de una librería que un programa tiene abiertos (al actualizar, pip fallaría con "Acceso denegado"). Se
# desactiva su tarea, porque su vigilante de cada 5 minutos lo volvería a arrancar en medio de la instalación; el
# paso 5 la vuelve a crear, activa (con -SinTareas, se vuelve a activar al final)
if (Get-ScheduledTask -TaskName $tareaServicio -ErrorAction SilentlyContinue) {
    Write-Host ''
    Write-Host 'Se detiene el servicio de IA de la caja mientras dura la instalación (al terminar se vuelve a arrancar).'
    $script:servicioDetenido = $true
    Disable-ScheduledTask -TaskName $tareaServicio | Out-Null
    Stop-ScheduledTask -TaskName $tareaServicio -ErrorAction SilentlyContinue
}
for ($i = 0; $i -lt 15 -and (Preguntar-Salud); $i++) {
    Start-Sleep -Seconds 1
}
if (Preguntar-Salud) {
    Terminar ("Hay un servicio de IA respondiendo en $url, abierto fuera de su tarea (por ejemplo, a mano en una consola). " +
        'Ciérralo y vuelve a correr este script: mientras anda, Windows no deja cambiar sus librerías.')
}

Paso '2. Las librerías (la primera vez tarda: son unos 700 MB)'
# Con el kit, pip no sale a internet (--no-index): toma cada librería de la carpeta de ruedas
$dePip = @('-m', 'pip', 'install', '--disable-pip-version-check', '--no-input')
if ($Kit) { $dePip += @('--no-index', '--find-links', $ruedas) }
& $pythonIA @dePip -r $requisitos
if ($LASTEXITCODE -ne 0) {
    $revisa = if ($Kit) { "Revisa el kit con comprobar_kit.ps1 (está en $Kit): si la copia quedó incompleta, vuelve a copiarlo" } else { 'Revisa la conexión a internet' }
    Terminar ("No se pudieron instalar las librerías (lo que dijo pip está arriba). $revisa y vuelve a correr este script. " +
        'Si pip dice "Acceso denegado", reinicia la PC y vuelve a correrlo.')
}

Paso "3. El modelo Chronos-2 ($carpetaModelos\chronos-2)"
$deModelo = @('-B', (Join-Path $carpetaIA 'bajar_modelo.py'), '--carpeta', $carpetaModelos)
if ($Kit) { $deModelo += @('--desde', $modeloDelKit) }
& $pythonIA @deModelo
if ($LASTEXITCODE -ne 0) {
    $revisa = if ($Kit) { "Revisa el kit con comprobar_kit.ps1 (está en $Kit)" } else { 'Revisa la conexión a internet' }
    Terminar "No se pudo dejar el modelo (lo que pasó está arriba). $revisa y vuelve a correr este script."
}

Paso '4. Un pronóstico de prueba, sin internet (tarda alrededor de un minuto)'
Push-Location $carpetaIA
try {
    $r = Correr-Programa $pythonIA @('-B', 'pronosticar.py', '--prueba', (Join-Path $carpetaModelos 'chronos-2'))
} finally {
    Pop-Location
}
$frase = ($r.salida -split "`r?`n" | Where-Object { $_ -like 'El modelo funciona*' -or $_ -like 'El pronóstico de prueba*' } | Select-Object -Last 1)
if ($r.codigo -ne 0) {
    Terminar ("El pronóstico de prueba no salió.`n" + ($(if ($frase) { $frase } else { $r.salida })))
}
Write-Host $frase -ForegroundColor Green
$r = Correr-Programa $pythonIA @('-I', '-c', 'import flask, sklearn, joblib, numpy')
if ($r.codigo -ne 0) {
    Terminar ("Al Python de la IA le faltan las librerías del servicio de la caja:`n" + $r.salida)
}

if ($SinTareas) {
    # La tarea del servicio que se desactivó arriba vuelve a quedar como estaba
    if ($script:servicioDetenido) {
        Enable-ScheduledTask -TaskName $tareaServicio | Out-Null
        Start-ScheduledTask -TaskName $tareaServicio
        $script:servicioDetenido = $false
        Write-Host 'El servicio de IA de la caja vuelve a andar.'
    }
    Write-Host ''
    Write-Host 'Listo: la IA está instalada. No se programaron las tareas de Windows (-SinTareas).' -ForegroundColor Green
    exit 0
}

Paso '5. Las tareas de Windows'
# Primero el servicio de la caja: la prueba del pronóstico (programar_pronostico.ps1) también le enseña. Si el servicio
# no queda andando, el pronóstico se programa igual (no depende de él) y al final se dice qué faltó
$faltan = @()
& (Join-Path $PSScriptRoot 'programar_ia_caja.ps1')
if ($LASTEXITCODE -eq 0) {
    $script:servicioDetenido = $false
} else {
    $faltan += 'el servicio de IA de la caja'
}
& (Join-Path $PSScriptRoot 'programar_pronostico.ps1')
if ($LASTEXITCODE -ne 0) {
    $faltan += 'el pronóstico de cada mañana'
}
if ($faltan) {
    Terminar ('La IA está instalada, pero no quedó programado ' + ($faltan -join ' ni ') + ' (el motivo está arriba). Arréglalo y vuelve a correr este script: lo que ya está hecho no se repite.')
}
Write-Host ''
Write-Host "Listo: la IA está instalada y programada. Para revisar todo: $phpConsola herramientas\comprobar_instalacion.php" -ForegroundColor Green
exit 0
