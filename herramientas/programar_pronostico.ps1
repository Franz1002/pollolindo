<#
  Programa en Windows el pronóstico diario del pollo de Chicken Lindo.

  Crea (o reemplaza) la tarea "Chicken Lindo - pronóstico diario", que corre herramientas\pronosticar.php con el
  PHP de XAMPP todos los días a la hora pedida (06:00 si no se dice otra): pronostica los 7 días siguientes con las
  ventas hasta la noche anterior. Si a esa hora la PC está apagada, se calcula apenas se vuelva a prender. La tarea
  corre con el usuario de Windows que la programa, mientras su sesión está abierta: no pide ninguna clave.

  Antes de programarla calcula un pronóstico de prueba (tarda alrededor de un minuto): si no sale (por ejemplo, falta
  el modelo o el Python de la IA), dice por qué y no programa nada. Si todavía faltan días de ventas para el primer
  pronóstico, lo dice y la programa igual: empezará solo cuando lleguen.

  Uso, en PowerShell, desde la carpeta del sistema (por ejemplo C:\xampp\htdocs\pollo):
    powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1
    powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1 -Hora 07:30
    powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1 -Probar    (solo muestra lo que haría)
    powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1 -Quitar    (borra la tarea)
#>
param(
    [string]$Hora = '06:00',
    [switch]$Probar,
    [switch]$Quitar
)

$ErrorActionPreference = 'Stop'
$tarea = 'Chicken Lindo - pronóstico diario'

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
    Write-Host "Se borró la tarea `"$tarea`". El pronóstico ya no se calcula solo." -ForegroundColor Yellow
    exit 0
}

if ($Hora -notmatch '^([01]\d|2[0-3]):[0-5]\d$') {
    Terminar "La hora tiene que escribirse con dos cifras y dos puntos, por ejemplo 06:00 o 07:30."
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$xampp = Split-Path -Parent (Split-Path -Parent $proyecto)
$phpVentana = Join-Path $xampp 'php\php-win.exe'
$phpConsola = Join-Path $xampp 'php\php.exe'
$guion = Join-Path $PSScriptRoot 'pronosticar.php'
foreach ($archivo in @($phpVentana, $phpConsola, $guion)) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Terminar "No se encontró $archivo. El sistema tiene que estar dentro de la carpeta htdocs de XAMPP."
    }
}

$usuario = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
# php-win.exe no abre ninguna ventana: el pronóstico se calcula sin que se note en la pantalla
$accion = New-ScheduledTaskAction -Execute $phpVentana -Argument ('"' + $guion + '"') -WorkingDirectory $proyecto
$disparador = New-ScheduledTaskTrigger -Daily -At $Hora
# Si la PC estaba apagada a esa hora, corre al prenderla; nunca dos a la vez; se corta si pasa media hora
$ajustes = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
$quien = New-ScheduledTaskPrincipal -UserId $usuario -LogonType Interactive -RunLevel Limited
$descripcion = 'Pronóstico diario del pollo de Chicken Lindo (herramientas\pronosticar.php). Lo programó herramientas\programar_pronostico.ps1.'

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

# Un pronóstico de prueba antes de programar nada: si no sale, mejor saberlo ahora
Write-Host "Calculando un pronóstico de prueba (tarda alrededor de un minuto)..."
# PHP escribe en UTF-8 (las tildes); lo que diga por el canal de errores no debe cortar este script
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$ErrorActionPreference = 'Continue'
$salida = (& $phpConsola $guion 2>&1 | Out-String).Trim()
$codigo = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($codigo -ne 0) {
    Terminar ("El pronóstico de prueba no salió, así que no se programó nada.`n" + $salida)
}
Write-Host $salida -ForegroundColor Green

Register-ScheduledTask -TaskName $tarea -Action $accion -Trigger $disparador -Settings $ajustes -Principal $quien `
    -Description $descripcion -Force | Out-Null
$proxima = (Get-ScheduledTaskInfo -TaskName $tarea).NextRunTime
$cuando = if ($proxima) { ' El próximo: ' + $proxima.ToString('dd/MM/yyyy HH:mm') + '.' } else { '' }
Write-Host ("Listo: el pronóstico se calcula solo todos los días a las $Hora." + $cuando) -ForegroundColor Green
Write-Host 'En el sistema, Reportes > Pronóstico tiene que decir "Se calcula solo cada mañana".'
exit 0
