<#
  Programa en Windows el servicio de IA de la caja de Chicken Lindo.

  Crea (o reemplaza) la tarea "Chicken Lindo - IA de la caja", que arranca el servicio (ia_caja\app.py, con el
  Python de la IA y sin ventana) al iniciar sesión en Windows con esta cuenta y, desde que se programa y mientras la
  sesión esté abierta, cada 5 minutos se fija si sigue andando: si se cayó, lo vuelve a arrancar (si anda, no hace
  nada). El servicio da la segunda opinión al cerrar la caja y aprende cada mañana, con la tarea del pronóstico. No
  pide ninguna clave.

  Antes revisa que estén el Python de la IA y sus librerías. Al terminar arranca el servicio (si ya andaba, lo
  vuelve a arrancar: así toma el código nuevo después de actualizar el sistema) y espera a que responda.

  Uso, en PowerShell, desde la carpeta del sistema (por ejemplo C:\xampp\htdocs\pollo):
    powershell -ExecutionPolicy Bypass -File herramientas\programar_ia_caja.ps1
    powershell -ExecutionPolicy Bypass -File herramientas\programar_ia_caja.ps1 -Probar    (solo muestra lo que haría)
    powershell -ExecutionPolicy Bypass -File herramientas\programar_ia_caja.ps1 -Quitar    (detiene el servicio y borra la tarea)
#>
param(
    [switch]$Probar,
    [switch]$Quitar
)

$ErrorActionPreference = 'Stop'
$tarea = 'Chicken Lindo - IA de la caja'

function Terminar([string]$mensaje) {
    Write-Host $mensaje -ForegroundColor Red
    exit 1
}

if ($Quitar) {
    if (-not (Get-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue)) {
        Write-Host "No hay ninguna tarea `"$tarea`": no se cambió nada."
        exit 0
    }
    if ($Probar) {
        Write-Host "Se detendría el servicio de IA de la caja y se borraría la tarea `"$tarea`"."
        exit 0
    }
    Stop-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $tarea -Confirm:$false
    Write-Host "Se detuvo el servicio de IA de la caja y se borró la tarea `"$tarea`". El cierre de caja sigue con la tolerancia." -ForegroundColor Yellow
    exit 0
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$xampp = Split-Path -Parent (Split-Path -Parent $proyecto)
$phpConsola = Join-Path $xampp 'php\php.exe'
$app = Join-Path $proyecto 'ia_caja\app.py'
foreach ($archivo in @($phpConsola, $app)) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Terminar "No se encontró $archivo. El sistema tiene que estar dentro de la carpeta htdocs de XAMPP."
    }
}

# El Python de la IA y la dirección del servicio salen de la configuración del sistema (Config/config.local.php).
# Lo que dicen los programas va en UTF-8 (las tildes), y lo que digan por el canal de errores no corta este script
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$env:CHICKENLINDO_PROYECTO = $proyecto
$leer = "chdir(getenv('CHICKENLINDO_PROYECTO')); require 'Config/Config.php'; echo json_encode(['python' => PYTHON_IA, 'url' => URL_SERVICIO_IA]);"
$ErrorActionPreference = 'Continue'
$texto = (& $phpConsola -r $leer 2>&1 | Out-String).Trim()
$ErrorActionPreference = 'Stop'
try {
    $config = $texto | ConvertFrom-Json
} catch {
    Terminar ("No se pudo leer la configuración del sistema:`n" + $texto)
}
$python = $config.python -replace '/', '\'
$pythonw = Join-Path (Split-Path -Parent $python) 'pythonw.exe'
if (-not (Test-Path -LiteralPath $pythonw -PathType Leaf)) {
    Terminar "No está el Python de la IA ($pythonw). Instala primero la IA: herramientas\instalar_ia.ps1"
}
# El servicio solo escucha a esta PC: la dirección tiene que ser la de la propia PC
if ($config.url -match '^http://(127\.0\.0\.1|localhost):(\d{1,5})$' -and [int]$Matches[2] -ge 1 -and [int]$Matches[2] -le 65535) {
    $puerto = [int]$Matches[2]
} else {
    Terminar ("En Config\config.local.php, url_servicio_ia tiene que ser la de esta PC con su puerto, por ejemplo http://127.0.0.1:5001 (dice " + $config.url + ").")
}

$ErrorActionPreference = 'Continue'
$salida = (& $python -I -c 'import flask, sklearn, joblib, numpy' 2>&1 | Out-String).Trim()
$codigo = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($codigo -ne 0) {
    Terminar ("Al Python de la IA le faltan las librerías del servicio. Instala la IA: herramientas\instalar_ia.ps1`n" + $salida)
}

$usuario = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
# pythonw no abre ninguna ventana: el servicio anda sin que se note en la pantalla (lo que escribe va a ia_caja\servicio.log)
$accion = New-ScheduledTaskAction -Execute $pythonw -Argument ('"' + $app + '" --puerto ' + $puerto) -WorkingDirectory (Split-Path -Parent $app)
$disparador = New-ScheduledTaskTrigger -AtLogOn -User $usuario
# Cada 5 minutos, sin fin, se fija si sigue andando: con "IgnoreNew", si anda no arranca otro
$disparador.Repetition = (New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 5)).Repetition
$disparador.Repetition.StopAtDurationEnd = $false
# La repetición de un disparador empieza recién cuando ese disparador se cumple (el de arriba, al próximo inicio de
# sesión), y arrancar la tarea a mano no la pone en marcha: este segundo disparador vigila desde ahora mismo, también
# el día en que se instala o se actualiza, y sigue cada 5 minutos mientras la sesión esté abierta
$vigilante = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 5)
$vigilante.Repetition.StopAtDurationEnd = $false
# Sin límite de tiempo (corre todo el día), también con la batería, y nunca dos a la vez
$ajustes = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero)
$quien = New-ScheduledTaskPrincipal -UserId $usuario -LogonType Interactive -RunLevel Limited
$descripcion = 'Servicio de IA de la caja de Chicken Lindo (ia_caja\app.py). Lo programó herramientas\programar_ia_caja.ps1.'
$url = $config.url

if ($Probar) {
    Write-Host "Se programaría la tarea `"$tarea`":"
    Write-Host "  Al iniciar sesión en Windows; y desde ahora, cada 5 minutos se fija si sigue andando (si se cayó, lo vuelve a arrancar)"
    Write-Host "  Corre: $pythonw `"$app`" --puerto $puerto"
    Write-Host "  En la carpeta: $(Split-Path -Parent $app)"
    Write-Host "  Con el usuario: $usuario (mientras su sesión está abierta)"
    Write-Host "  El sistema lo busca en: $url"
    if (Get-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue) {
        Write-Host "  Ya existe una tarea con ese nombre: se reemplazaría (y el servicio se volvería a arrancar)."
    }
    Write-Host "No se cambió nada (era una prueba)."
    exit 0
}

function Preguntar-Salud {
    try {
        return (Invoke-WebRequest -Uri ($url + '/salud') -UseBasicParsing -TimeoutSec 2).Content | ConvertFrom-Json
    } catch {
        return $null
    }
}

# Si ya andaba (por esta misma tarea), se detiene: el que arranca después toma el código de ahora
if (Get-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue) {
    Stop-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue
    Start-Sleep -Seconds 2
}
if (Preguntar-Salud) {
    Terminar ("Ya hay un servicio de IA respondiendo en $url, abierto fuera de esta tarea (por ejemplo, a mano en una consola). " +
        "Ciérralo y vuelve a correr este script: si no, el de la tarea no podría usar el puerto.")
}

Register-ScheduledTask -TaskName $tarea -Action $accion -Trigger @($disparador, $vigilante) -Settings $ajustes -Principal $quien `
    -Description $descripcion -Force | Out-Null
Start-ScheduledTask -TaskName $tarea
Write-Host "Arrancando el servicio de IA de la caja..."
$salud = $null
for ($i = 0; $i -lt 30 -and -not $salud; $i++) {
    Start-Sleep -Seconds 2
    $salud = Preguntar-Salud
}
if (-not $salud) {
    Terminar "Se programó la tarea, pero el servicio no respondió en un minuto. Mira lo que escribió en ia_caja\servicio.log."
}
$aprendio = if ($salud.modelo_entrenado) { "aprendió con $($salud.cierres) cierres" } else { 'todavía no aprendió: lo hace cada mañana, desde que haya 15 cierres comparados con el pronóstico' }
Write-Host "Listo: el servicio de IA de la caja responde en $url y arranca solo al iniciar sesión en Windows ($aprendio)." -ForegroundColor Green
exit 0
