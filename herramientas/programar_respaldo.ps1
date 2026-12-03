<#
  Programa en Windows el respaldo diario de la base de Chicken Lindo.

  Crea (o reemplaza) la tarea "Chicken Lindo - respaldo diario", que corre herramientas\respaldar.php con el PHP
  de XAMPP todos los días a la hora pedida (23:30 si no se dice otra). Si a esa hora la PC está apagada, el
  respaldo se hace apenas se vuelva a prender. La tarea corre con el usuario de Windows que la programa, mientras
  su sesión está abierta: no pide ninguna clave.

  Antes de programarla hace un respaldo de prueba: si no sale (por ejemplo, falta la carpeta de respaldos en
  Config\config.local.php), dice por qué y no programa nada.

  Uso, en PowerShell, desde la carpeta del sistema (por ejemplo C:\xampp\htdocs\pollo):
    powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1
    powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1 -Hora 22:45
    powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1 -Probar    (solo muestra lo que haría)
    powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1 -Quitar    (borra la tarea)
#>
param(
    [string]$Hora = '23:30',
    [switch]$Probar,
    [switch]$Quitar
)

$ErrorActionPreference = 'Stop'
$tarea = 'Chicken Lindo - respaldo diario'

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
        Write-Host "Se borraría la tarea `"$tarea`"."
        exit 0
    }
    Unregister-ScheduledTask -TaskName $tarea -Confirm:$false
    Write-Host "Se borró la tarea `"$tarea`". Los respaldos ya no se hacen solos." -ForegroundColor Yellow
    exit 0
}

if ($Hora -notmatch '^([01]\d|2[0-3]):[0-5]\d$') {
    Terminar "La hora tiene que escribirse con dos cifras y dos puntos, por ejemplo 23:30 o 07:05."
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$xampp = Split-Path -Parent (Split-Path -Parent $proyecto)
$phpVentana = Join-Path $xampp 'php\php-win.exe'
$phpConsola = Join-Path $xampp 'php\php.exe'
$guion = Join-Path $PSScriptRoot 'respaldar.php'
foreach ($archivo in @($phpVentana, $phpConsola, $guion)) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Terminar "No se encontró $archivo. El sistema tiene que estar dentro de la carpeta htdocs de XAMPP."
    }
}

$usuario = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
# php-win.exe no abre ninguna ventana: el respaldo se hace sin que se note en la pantalla
$accion = New-ScheduledTaskAction -Execute $phpVentana -Argument ('"' + $guion + '"') -WorkingDirectory $proyecto
$disparador = New-ScheduledTaskTrigger -Daily -At $Hora
# Si la PC estaba apagada a esa hora, corre al prenderla; nunca dos a la vez; se corta si pasa media hora
$ajustes = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
$quien = New-ScheduledTaskPrincipal -UserId $usuario -LogonType Interactive -RunLevel Limited
$descripcion = 'Respaldo diario de la base de Chicken Lindo (herramientas\respaldar.php). Lo programó herramientas\programar_respaldo.ps1.'

if ($Probar) {
    Write-Host "Se programaría la tarea `"$tarea`":"
    Write-Host "  Todos los días a las $Hora (si la PC está apagada, apenas se prenda)"
    Write-Host "  Corre: $phpVentana `"$guion`""
    Write-Host "  En la carpeta: $proyecto"
    Write-Host "  Con el usuario: $usuario (mientras su sesión está abierta)"
    if (Get-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue) {
        Write-Host "  Ya existe una tarea con ese nombre: se reemplazaría."
    }
    Write-Host "No se cambió nada (era una prueba)."
    exit 0
}

# Un respaldo de prueba antes de programar nada: si no sale, mejor saberlo ahora
Write-Host "Haciendo un respaldo de prueba..."
# PHP escribe en UTF-8 (las tildes); lo que diga por el canal de errores no debe cortar este script
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$ErrorActionPreference = 'Continue'
$salida = (& $phpConsola $guion 2>&1 | Out-String).Trim()
$codigo = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($codigo -ne 0) {
    Terminar ("El respaldo de prueba no salió, así que no se programó nada.`n" + $salida)
}
Write-Host $salida -ForegroundColor Green

Register-ScheduledTask -TaskName $tarea -Action $accion -Trigger $disparador -Settings $ajustes -Principal $quien `
    -Description $descripcion -Force | Out-Null
$proxima = (Get-ScheduledTaskInfo -TaskName $tarea).NextRunTime
$cuando = if ($proxima) { ' El próximo: ' + $proxima.ToString('dd/MM/yyyy HH:mm') + '.' } else { '' }
Write-Host ("Listo: el respaldo se hace solo todos los días a las $Hora." + $cuando) -ForegroundColor Green
Write-Host 'En el sistema, la pantalla Respaldos tiene que decir "Se hace solo: Todos los días".'
exit 0
