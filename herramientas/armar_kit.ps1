<#
  Arma el kit de instalación sin internet de Chicken Lindo: una carpeta con todo lo que la instalación en el local
  bajaría de internet, para llevarla en un disco o en un celular (son pocos archivos grandes, no miles de chicos).

  Se corre en una PC que ya tiene el sistema y la IA instalados y que tiene internet (la de desarrollo). Deja en la
  carpeta de destino:
    ruedas\         las librerías de Python de la IA, con las versiones de ia_caja\requirements.txt
    modelo\         el modelo Chronos-2 del pronóstico, comprobado
    sistema\        pollo.zip: el sistema tal como está en git, en la rama main (la que va al local), con su carpeta
                    .git, así después se actualiza con git pull
    instaladores\   MySQL 8.4, Git, Python 3.14 y Visual C++ (y XAMPP con PHP 8.2, por si el del local es viejo)
    instalar_todo.ps1 (instala todo de una vez en el local), comprobar_kit.ps1 y huellas.txt (para saber si la
                    carpeta llegó entera), LEEME.txt y la guía de instalación
  Los instaladores no los baja este script: se bajan de su página oficial y se le dice en qué carpeta están
  (-Instaladores), o se copian a mano a instaladores\. Al final dice cuáles faltan.

  Las librerías que ya están no se vuelven a bajar. Después de un commit nuevo alcanza con volver a armar el
  sistema (-Partes sistema): lleva lo que está en la rama main de esta PC (otra, con -Rama), no los cambios sin
  commit; si la rama de trabajo tiene commits que todavía no pasaron a main, lo avisa.

  Uso, en PowerShell, desde la carpeta del sistema:
    powershell -ExecutionPolicy Bypass -File herramientas\armar_kit.ps1 -Destino E:\kit-chickenlindo
    powershell -ExecutionPolicy Bypass -File herramientas\armar_kit.ps1 -Destino E:\kit-chickenlindo -Instaladores C:\Users\yo\Downloads
    powershell -ExecutionPolicy Bypass -File herramientas\armar_kit.ps1 -Destino E:\kit-chickenlindo -Partes sistema
  Termina con 0 si el kit quedó completo, con 2 si quedó armado pero le falta algo (lo dice) y con 1 si algo falló.
#>
param(
    [Parameter(Mandatory = $true)][string]$Destino,
    [string]$Instaladores = '',
    [string[]]$Partes = @('ruedas', 'modelo', 'sistema', 'instaladores'),
    [string]$Rama = 'main'
)

$ErrorActionPreference = 'Stop'
$versionPython = '3.14'
# Lo que se instala a mano en el local: qué archivo es, de dónde se baja y si hace falta siempre
$necesarios = @(
    @{ que = 'MySQL 8.4'; patron = 'mysql-8.4.*-winx64.msi'; pagina = 'https://dev.mysql.com/downloads/mysql/8.4.html (Windows (x86, 64-bit), MSI Installer)'; opcional = $false },
    @{ que = 'Git para Windows'; patron = 'Git-*-64-bit.exe'; pagina = 'https://git-scm.com/download/win (64-bit Git for Windows Setup)'; opcional = $false },
    @{ que = "Python $versionPython"; patron = "python-$versionPython*-amd64.exe"; pagina = 'https://www.python.org/downloads/windows/ (Windows installer (64-bit))'; opcional = $false },
    @{ que = 'Visual C++ (lo piden MySQL y la IA)'; patron = 'VC_redist.x64.exe'; pagina = 'https://aka.ms/vs/17/release/vc_redist.x64.exe'; opcional = $false },
    @{ que = 'XAMPP con PHP 8.2 (solo si el XAMPP del local es viejo)'; patron = 'xampp-windows-x64-8.2*-installer.exe'; pagina = 'https://www.apachefriends.org/es/download.html'; opcional = $true }
)

function Terminar([string]$mensaje) {
    Write-Host $mensaje -ForegroundColor Red
    exit 1
}

function Paso([string]$texto) {
    Write-Host ''
    Write-Host $texto -ForegroundColor Cyan
}

# Corre un programa y devuelve lo que dijo (las dos salidas juntas) y su código, sin que su canal de errores corte este script
function Correr-Programa([string]$programa, [string[]]$argumentos) {
    $ErrorActionPreference = 'Continue'
    $salida = (& $programa @argumentos 2>&1 | ForEach-Object { "$_" } | Out-String).Trim()
    return @{ salida = $salida; codigo = $LASTEXITCODE }
}

[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$env:PYTHONIOENCODING = 'utf-8'
# Con -File, "-Partes sistema,modelo" llega como un solo texto
$Partes = @($Partes | ForEach-Object { $_ -split ',' } | ForEach-Object { $_.Trim().ToLower() } | Where-Object { $_ })
foreach ($parte in $Partes) {
    if (@('ruedas', 'modelo', 'sistema', 'instaladores') -notcontains $parte) {
        Terminar "No conozco la parte `"$parte`". Las partes son: ruedas, modelo, sistema, instaladores."
    }
}

# El sistema está en <xampp>\htdocs\<carpeta> y el PHP de XAMPP en <xampp>\php
$proyecto = Split-Path -Parent $PSScriptRoot
$xampp = Split-Path -Parent (Split-Path -Parent $proyecto)
$phpConsola = Join-Path $xampp 'php\php.exe'
$carpetaIA = Join-Path $proyecto 'ia_caja'
$requisitos = Join-Path $carpetaIA 'requirements.txt'
foreach ($archivo in @($phpConsola, $requisitos, (Join-Path $carpetaIA 'bajar_modelo.py'), (Join-Path $PSScriptRoot 'comprobar_kit.ps1'), (Join-Path $PSScriptRoot 'instalar_todo.ps1'))) {
    if (-not (Test-Path -LiteralPath $archivo -PathType Leaf)) {
        Terminar "No se encontró $archivo. El sistema tiene que estar dentro de la carpeta htdocs de XAMPP."
    }
}

# El kit va fuera del sistema (y de htdocs): no es parte del sistema ni tiene que quedar a la vista de Apache
$Destino = [System.IO.Path]::GetFullPath($Destino)
$htdocs = Split-Path -Parent $proyecto
if (($Destino.TrimEnd('\') + '\').StartsWith($htdocs.TrimEnd('\') + '\', [System.StringComparison]::OrdinalIgnoreCase)) {
    Terminar "El kit no puede ir dentro de $htdocs. Elige otra carpeta, por ejemplo E:\kit-chickenlindo."
}
New-Item -ItemType Directory -Force -Path $Destino | Out-Null
Write-Host "El kit se arma en $Destino"

# Dónde están el Python de la IA y el modelo en esta PC: lo dice la configuración del sistema
$pythonIA = ''
$carpetaModelos = ''
if ($Partes -contains 'ruedas' -or $Partes -contains 'modelo') {
    $env:CHICKENLINDO_PROYECTO = $proyecto
    $leer = "chdir(getenv('CHICKENLINDO_PROYECTO')); require 'Config/Config.php'; echo json_encode(['python' => PYTHON_IA, 'modelos' => CARPETA_MODELOS_IA]);"
    $r = Correr-Programa $phpConsola @('-r', $leer)
    try {
        $config = $r.salida | ConvertFrom-Json
    } catch {
        Terminar ("No se pudo leer la configuración del sistema:`n" + $r.salida)
    }
    $pythonIA = $config.python -replace '/', '\'
    $carpetaModelos = $config.modelos -replace '/', '\'
    if (-not (Test-Path -LiteralPath $pythonIA -PathType Leaf)) {
        Terminar "Esta PC no tiene instalada la IA ($pythonIA): instálala primero con herramientas\instalar_ia.ps1."
    }
    # Las librerías que baja pip son para el Python que las pide: tiene que ser el mismo que tendrá el local
    $r = Correr-Programa $pythonIA @('-c', 'import sys, platform, struct; print(str(sys.version_info[0]) + chr(46) + str(sys.version_info[1]), struct.calcsize(chr(80)) * 8, platform.machine())')
    if ($r.codigo -ne 0 -or $r.salida -ne "$versionPython 64 AMD64") {
        Terminar "El Python de la IA de esta PC ($pythonIA) tiene que ser Python $versionPython de 64 bits (dice: $($r.salida)): con otro, las librerías del kit no servirían en el local."
    }
}

# ---------------------------------------------------------------------------------------------- las librerías
if ($Partes -contains 'ruedas') {
    Paso '1. Las librerías de la IA (ruedas\)'
    $ruedas = Join-Path $Destino 'ruedas'
    New-Item -ItemType Directory -Force -Path $ruedas | Out-Null
    & $pythonIA -m pip download --disable-pip-version-check --no-input --only-binary=:all: --no-deps -r $requisitos -d $ruedas
    if ($LASTEXITCODE -ne 0) {
        Terminar 'No se pudieron bajar las librerías (lo que dijo pip está arriba). Revisa la conexión a internet y vuelve a correr este script: las que ya están no se vuelven a bajar.'
    }
    # Sin internet y solo con esa carpeta, pip tiene que poder instalar todo lo que pide requirements.txt, con lo que
    # cada librería necesita: es lo mismo que hará el instalador en el local. De paso dice qué archivos usa.
    $informe = Join-Path $env:TEMP ("kit_chickenlindo_ruedas_" + $PID + '.json')
    $r = Correr-Programa $pythonIA @('-m', 'pip', 'install', '--dry-run', '--ignore-installed', '--no-index', '--find-links', $ruedas,
        '--disable-pip-version-check', '--no-input', '--quiet', '--report', $informe, '-r', $requisitos)
    if ($r.codigo -ne 0 -or -not (Test-Path -LiteralPath $informe -PathType Leaf)) {
        Terminar ("Con las librerías de $ruedas no alcanza para instalar la IA sin internet:`n" + $r.salida)
    }
    $usadas = @((Get-Content -LiteralPath $informe -Raw -Encoding UTF8 | ConvertFrom-Json).install | ForEach-Object { [System.IO.Path]::GetFileName([uri]::UnescapeDataString($_.download_info.url)) })
    Remove-Item -LiteralPath $informe -Force
    # Lo que quedó de una versión anterior de requirements.txt se quita
    foreach ($archivo in Get-ChildItem -LiteralPath $ruedas -File) {
        if ($usadas -notcontains $archivo.Name) {
            Remove-Item -LiteralPath $archivo.FullName -Force
            Write-Host "Se quitó $($archivo.Name) (ya no se usa)."
        }
    }
    Write-Host ("Listo: $($usadas.Count) librerías, " + [math]::Round(((Get-ChildItem -LiteralPath $ruedas -File | Measure-Object -Property Length -Sum).Sum) / 1MB) + ' MB. Se comprobó que alcanzan para instalar sin internet.') -ForegroundColor Green
}

# ---------------------------------------------------------------------------------------------- el modelo
if ($Partes -contains 'modelo') {
    Paso '2. El modelo Chronos-2 (modelo\chronos-2)'
    # Si esta PC ya lo tiene se copia de ahí (con su comprobación); si no, se baja
    $deModelo = @('-B', (Join-Path $carpetaIA 'bajar_modelo.py'), '--carpeta', (Join-Path $Destino 'modelo'))
    if (Test-Path -LiteralPath (Join-Path $carpetaModelos 'chronos-2\model.safetensors') -PathType Leaf) {
        $deModelo += @('--desde', $carpetaModelos)
    }
    & $pythonIA @deModelo
    if ($LASTEXITCODE -ne 0) {
        Terminar 'No se pudo dejar el modelo en el kit (lo que pasó está arriba).'
    }
}

# ---------------------------------------------------------------------------------------------- el sistema
if ($Partes -contains 'sistema') {
    Paso '3. El sistema (sistema\pollo.zip)'
    if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
        Terminar 'No se encontró Git en esta PC.'
    }
    # El kit lleva la rama que va al local (main), no necesariamente la rama en la que se está trabajando
    $rama = $Rama
    $commit = (Correr-Programa 'git' @('-C', $proyecto, 'rev-parse', '--verify', '--quiet', "refs/heads/$rama")).salida
    if ($commit -notmatch '^[0-9a-f]{40}$') {
        Terminar "Esta PC no tiene la rama $rama (la que lleva el kit). Elige otra con -Rama."
    }
    $origen = (Correr-Programa 'git' @('-C', $proyecto, 'remote', 'get-url', 'origin')).salida
    $fecha = (Correr-Programa 'git' @('-C', $proyecto, 'log', '-1', '--format=%cd', '--date=format:%d/%m/%Y %H:%M', $commit)).salida
    if ($origen -notmatch '^https?://') {
        Terminar "No se pudo leer de git la dirección del repositorio (origen: $origen)."
    }
    $enGitHub = (Correr-Programa 'git' @('-C', $proyecto, 'rev-parse', '--verify', '--quiet', "refs/remotes/origin/$rama")).salida
    if ($enGitHub -and $enGitHub -ne $commit) {
        Write-Host "OJO: la rama $rama de esta PC no es igual a la de GitHub (falta un git push, o un git fetch origin ${rama}:${rama}). El kit lleva la de esta PC." -ForegroundColor Yellow
    }
    $actual = (Correr-Programa 'git' @('-C', $proyecto, 'rev-parse', '--abbrev-ref', 'HEAD')).salida
    if ($actual -and $actual -ne $rama) {
        $sinPasar = (Correr-Programa 'git' @('-C', $proyecto, 'rev-list', '--count', "$commit..HEAD")).salida
        if ($sinPasar -match '^\d+$' -and [int]$sinPasar -gt 0) {
            Write-Host "OJO: la rama $actual tiene $sinPasar commits que todavía no están en ${rama}: el kit NO los lleva. Para llevarlos: git push origin ${actual}:${rama}, git fetch origin ${rama}:${rama} y vuelve a armar el sistema." -ForegroundColor Yellow
        }
    }
    if ((Correr-Programa 'git' @('-C', $proyecto, 'status', '--porcelain')).salida) {
        Write-Host 'OJO: hay cambios sin commit en esta carpeta. NO van en el kit: lleva lo que está en git.' -ForegroundColor Yellow
    }
    # Una copia nueva, solo con la última versión (sin la historia), con los fines de línea de Windows escritos en su
    # propia configuración (así "git status" sale limpio en el local, tenga Git la opción que tenga) y con GitHub como
    # origen (así el local se actualiza con git pull)
    $temporal = Join-Path $env:TEMP ("kit_chickenlindo_" + $PID)
    if (Test-Path -LiteralPath $temporal) { Remove-Item -LiteralPath $temporal -Recurse -Force }
    New-Item -ItemType Directory -Force -Path $temporal | Out-Null
    $copia = Join-Path $temporal 'pollo'
    try {
        $r = Correr-Programa 'git' @('clone', '--quiet', '--depth', '1', '--branch', $rama, '-c', 'core.autocrlf=true', ('file:///' + ($proyecto -replace '\\', '/')), $copia)
        if ($r.codigo -ne 0) {
            Terminar ("No se pudo sacar la copia del sistema:`n" + $r.salida)
        }
        $r = Correr-Programa 'git' @('-C', $copia, 'remote', 'set-url', 'origin', $origen)
        $tiene = (Correr-Programa 'git' @('-C', $copia, 'rev-parse', 'HEAD')).salida
        $sucio = (Correr-Programa 'git' @('-C', $copia, 'status', '--porcelain')).salida
        if ($tiene -ne $commit -or $sucio) {
            Terminar "La copia del sistema no quedó igual a la última versión de git (commit $tiene; cambios: $sucio)."
        }
        $carpetaSistema = Join-Path $Destino 'sistema'
        New-Item -ItemType Directory -Force -Path $carpetaSistema | Out-Null
        $zip = Join-Path $carpetaSistema 'pollo.zip'
        if (Test-Path -LiteralPath $zip) { Remove-Item -LiteralPath $zip -Force }
        # Archivo por archivo, con los nombres escritos con "/" (la orden que comprime una carpeta entera los deja
        # con "\" en el PowerShell de Windows) y con las carpetas vacías, que git también tiene en su .git
        Add-Type -AssemblyName System.IO.Compression
        Add-Type -AssemblyName System.IO.Compression.FileSystem
        $paquete = [System.IO.Compression.ZipFile]::Open($zip, [System.IO.Compression.ZipArchiveMode]::Create)
        try {
            $raiz = $copia.TrimEnd('\')
            foreach ($elemento in Get-ChildItem -LiteralPath $copia -Recurse -Force) {
                $nombre = 'pollo/' + ($elemento.FullName.Substring($raiz.Length + 1) -replace '\\', '/')
                if (-not $elemento.PSIsContainer) {
                    [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($paquete, $elemento.FullName, $nombre, [System.IO.Compression.CompressionLevel]::Optimal)
                } elseif (-not (Get-ChildItem -LiteralPath $elemento.FullName -Force | Select-Object -First 1)) {
                    [void]$paquete.CreateEntry($nombre + '/')
                }
            }
        } finally {
            $paquete.Dispose()
        }
        # Lo que quedó dentro: tiene que estar el sistema y su carpeta .git, con los nombres como los escribe todo el mundo ("/")
        $abierto = [System.IO.Compression.ZipFile]::OpenRead($zip)
        try {
            $entradas = @($abierto.Entries | ForEach-Object { $_.FullName })
        } finally {
            $abierto.Dispose()
        }
        foreach ($esperada in @('pollo/index.php', 'pollo/.git/HEAD', 'pollo/herramientas/instalar_ia.ps1', 'pollo/docs/instalacion.md')) {
            if ($entradas -notcontains $esperada) {
                Terminar "Al archivo $zip le falta $esperada."
            }
        }
        Copy-Item -LiteralPath (Join-Path $copia 'docs\instalacion.md') -Destination (Join-Path $Destino 'guia_instalacion.md') -Force
        [System.IO.File]::WriteAllLines((Join-Path $carpetaSistema 'version.txt'), @("Rama: $rama", "Commit: $commit", "Fecha del commit: $fecha", "Repositorio: $origen"), (New-Object System.Text.UTF8Encoding($false)))
        Write-Host ("Listo: la versión " + $commit.Substring(0, 7) + " de la rama $rama ($fecha), $(@($entradas | Where-Object { -not $_.EndsWith('/') }).Count) archivos en un .zip de " + [math]::Round((Get-Item -LiteralPath $zip).Length / 1MB, 1) + ' MB.') -ForegroundColor Green
    } finally {
        if (Test-Path -LiteralPath $temporal) { Remove-Item -LiteralPath $temporal -Recurse -Force -ErrorAction SilentlyContinue }
    }
}

# ---------------------------------------------------------------------------------------------- los instaladores
$carpetaInstaladores = Join-Path $Destino 'instaladores'
if ($Partes -contains 'instaladores') {
    Paso '4. Los instaladores (instaladores\)'
    New-Item -ItemType Directory -Force -Path $carpetaInstaladores | Out-Null
    if ($Instaladores) {
        if (-not (Test-Path -LiteralPath $Instaladores -PathType Container)) {
            Terminar "No se encontró la carpeta de los instaladores ($Instaladores)."
        }
        foreach ($uno in $necesarios) {
            foreach ($archivo in Get-ChildItem -Path (Join-Path $Instaladores $uno.patron) -File -ErrorAction SilentlyContinue) {
                $ya = Join-Path $carpetaInstaladores $archivo.Name
                if (-not (Test-Path -LiteralPath $ya -PathType Leaf) -or (Get-Item -LiteralPath $ya).Length -ne $archivo.Length) {
                    Copy-Item -LiteralPath $archivo.FullName -Destination $ya -Force
                    Write-Host "Copiado $($archivo.Name)."
                }
            }
        }
    }
}

# ---------------------------------------------------------------------------------------------- lo que acompaña
Paso '5. La comprobación, la lista de huellas y las instrucciones'
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'comprobar_kit.ps1') -Destination (Join-Path $Destino 'comprobar_kit.ps1') -Force
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'instalar_todo.ps1') -Destination (Join-Path $Destino 'instalar_todo.ps1') -Force
$version = 'no se armó todavía el sistema'
$archivoVersion = Join-Path $Destino 'sistema\version.txt'
if (Test-Path -LiteralPath $archivoVersion -PathType Leaf) {
    $version = ([System.IO.File]::ReadAllLines($archivoVersion, [System.Text.Encoding]::UTF8) -join '; ')
}
$leeme = @(
    'KIT DE INSTALACIÓN SIN INTERNET - CHICKEN LINDO',
    ('Armado el ' + (Get-Date -Format 'dd/MM/yyyy HH:mm') + '. ' + $version),
    '',
    'Trae todo lo que la instalación en el local bajaría de internet.',
    '',
    '1. Copia esta carpeta ENTERA a la PC del local, por ejemplo a C:\kit-chickenlindo',
    '   (si la pasas por un celular: primero a la PC, no se instala desde el celular).',
    '2. Comprueba que llegó entera. En PowerShell:',
    '      powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\comprobar_kit.ps1',
    '   Tiene que decir "El kit está entero". Si no, vuelve a copiar los archivos que nombra.',
    '3. Instala todo de una vez. En PowerShell COMO ADMINISTRADOR, con la cuenta de Windows de todos los días:',
    '      powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\instalar_todo.ps1',
    '   Va paso por paso y dice qué hace. Pregunta solo si la hora está bien, las opciones del asistente de MySQL',
    '   (las muestra en pantalla), la clave de root y los datos del primer administrador. Si un paso falla, dice',
    '   por qué: se arregla y se vuelve a correr (lo hecho no se repite). Para ver qué falta sin cambiar nada,',
    '   agrega -SoloMirar.',
    '4. Después, el primer uso con el dueño: paso 10 de la guía (guia_instalacion.md, con el Bloc de notas).',
    '',
    'Si prefieres hacerlo a mano, la guía tiene cada paso. Donde dice "Con el kit" se usa esta carpeta:',
    '      paso 4   instaladores\VC_redist.x64.exe y después instaladores\mysql-...msi',
    '      paso 5   instaladores\Git-...exe y sistema\pollo.zip (la orden para descomprimirlo está en la guía)',
    '      paso 9   instaladores\python-3.14...exe y herramientas\instalar_ia.ps1 -Kit C:\kit-chickenlindo',
    '      anexo    instaladores\xampp-...exe, solo si el XAMPP del local tiene un PHP anterior a 8.2',
    '',
    'No hace falta internet en ningún paso. Para actualizar el sistema más adelante sí (git pull).'
)
[System.IO.File]::WriteAllLines((Join-Path $Destino 'LEEME.txt'), $leeme, (New-Object System.Text.UTF8Encoding($true)))

# La huella de cada archivo, para saber en el local si la carpeta llegó entera
$lineas = @()
$bytes = [long]0
$todos = @(Get-ChildItem -LiteralPath $Destino -Recurse -File | Where-Object { $_.FullName -ne (Join-Path $Destino 'huellas.txt') } | Sort-Object FullName)
foreach ($archivo in $todos) {
    $relativo = $archivo.FullName.Substring($Destino.TrimEnd('\').Length + 1)
    $lineas += ((Get-FileHash -LiteralPath $archivo.FullName -Algorithm SHA256).Hash.ToLower() + "`t" + $archivo.Length + "`t" + $relativo)
    $bytes += $archivo.Length
}
[System.IO.File]::WriteAllLines((Join-Path $Destino 'huellas.txt'), $lineas, (New-Object System.Text.UTF8Encoding($false)))
Write-Host "Anotada la huella de $($todos.Count) archivos."

# ---------------------------------------------------------------------------------------------- qué quedó
Paso 'Cómo quedó el kit'
$faltan = @()
if (-not (Test-Path -Path (Join-Path $Destino 'ruedas\*.whl'))) { $faltan += 'las librerías de la IA (parte "ruedas")' }
if (-not (Test-Path -LiteralPath (Join-Path $Destino 'modelo\chronos-2\model.safetensors') -PathType Leaf)) { $faltan += 'el modelo (parte "modelo")' }
if (-not (Test-Path -LiteralPath (Join-Path $Destino 'sistema\pollo.zip') -PathType Leaf)) { $faltan += 'el sistema (parte "sistema")' }
foreach ($uno in $necesarios) {
    $hay = @(Get-ChildItem -Path (Join-Path $carpetaInstaladores $uno.patron) -File -ErrorAction SilentlyContinue)
    if ($hay.Count -gt 0) {
        Write-Host ("  está   " + $uno.que + ': ' + $hay[0].Name)
    } elseif ($uno.opcional) {
        Write-Host ("  no está (opcional) " + $uno.que + '. Se baja de ' + $uno.pagina) -ForegroundColor Yellow
    } else {
        Write-Host ("  FALTA  " + $uno.que + '. Se baja de ' + $uno.pagina) -ForegroundColor Yellow
        $faltan += ('el instalador de ' + $uno.que)
    }
}
Write-Host ("  En total: $($todos.Count) archivos, " + [math]::Round($bytes / 1MB) + " MB, en $Destino")
if ($faltan.Count -gt 0) {
    Write-Host ''
    Write-Host ('Al kit le falta: ' + ($faltan -join '; ') + '.') -ForegroundColor Yellow
    Write-Host "Deja los instaladores que faltan en $carpetaInstaladores (o dile a este script dónde están con -Instaladores) y vuelve a correrlo: lo que ya está no se repite." -ForegroundColor Yellow
    exit 2
}
Write-Host ''
Write-Host "Listo: el kit está completo en $Destino. Llévalo entero y, en el local, corre primero comprobar_kit.ps1." -ForegroundColor Green
exit 0
