<#
  Comprueba que la carpeta del kit de instalación de Chicken Lindo llegó entera (por ejemplo después de pasarla por
  un celular o un disco): cada archivo tiene que pesar lo mismo y tener la misma huella (SHA-256) que cuando se armó,
  según huellas.txt. No cambia nada.

  Este archivo va dentro del kit (lo copia herramientas\armar_kit.ps1). Uso, en PowerShell:
    powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\comprobar_kit.ps1
    powershell -ExecutionPolicy Bypass -File comprobar_kit.ps1 -Carpeta D:\otra\carpeta\del\kit
  Termina con 0 si el kit está entero y con 1 si falta o cambió algo.
#>
param(
    [string]$Carpeta = ''
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
if (-not $Carpeta) { $Carpeta = $PSScriptRoot }
$lista = Join-Path $Carpeta 'huellas.txt'
if (-not (Test-Path -LiteralPath $lista -PathType Leaf)) {
    Write-Host "No está huellas.txt en ${Carpeta}: no es la carpeta del kit, o no se copió entera." -ForegroundColor Red
    exit 1
}

$malos = @()
$bien = 0
$bytes = [long]0
Write-Host "Comprobando el kit de $Carpeta (los archivos grandes tardan unos segundos)..."
foreach ($linea in [System.IO.File]::ReadAllLines($lista, [System.Text.Encoding]::UTF8)) {
    if (-not $linea.Trim()) { continue }
    $partes = $linea -split "`t"
    if ($partes.Count -ne 3 -or $partes[0] -notmatch '^[0-9a-f]{64}$' -or $partes[1] -notmatch '^[0-9]+$') {
        $malos += "huellas.txt tiene un renglón que no se entiende (se dañó al copiarlo)"
        continue
    }
    $huella = $partes[0]
    $peso = [long]$partes[1]
    $nombre = $partes[2]
    $ruta = Join-Path $Carpeta $nombre
    if (-not (Test-Path -LiteralPath $ruta -PathType Leaf)) {
        $malos += "falta $nombre"
        continue
    }
    $tiene = (Get-Item -LiteralPath $ruta).Length
    if ($tiene -ne $peso) {
        $malos += "$nombre pesa $tiene bytes y tenía que pesar $peso (quedó a medio copiar)"
        continue
    }
    if ((Get-FileHash -LiteralPath $ruta -Algorithm SHA256).Hash.ToLower() -ne $huella) {
        $malos += "$nombre no es igual al original (se dañó al copiarlo)"
        continue
    }
    $bien++
    $bytes += $peso
}

Write-Host ''
if ($malos.Count -eq 0 -and $bien -gt 0) {
    Write-Host ("El kit está entero: $bien archivos, " + [math]::Round($bytes / 1MB) + ' MB. Ya se puede instalar con él.') -ForegroundColor Green
    exit 0
}
if ($bien -eq 0 -and $malos.Count -eq 0) {
    $malos += 'huellas.txt está vacío'
}
Write-Host "El kit NO está entero ($($malos.Count) problemas):" -ForegroundColor Red
foreach ($malo in $malos) {
    Write-Host "  - $malo" -ForegroundColor Red
}
Write-Host 'Vuelve a copiar esos archivos desde la PC donde se armó el kit y corre esto otra vez.' -ForegroundColor Yellow
exit 1
