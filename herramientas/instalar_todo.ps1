<#
  Instala Chicken Lindo en la PC del local de una sola vez, con el kit de instalación y sin internet.

  Va dentro del kit (lo copia herramientas\armar_kit.ps1) y hace en orden lo que dice la guía de instalación:
     1. comprueba que el kit llegó entero y que XAMPP tiene PHP 8.2 o más nuevo;
     2. la hora de Windows en La Paz;
     3. guarda la versión 1: exporta sus bases (del MySQL de XAMPP) a una carpeta fuera de htdocs y le cambia el
        nombre a su carpeta (pollo -> pollo_v1). No borra nada;
     4. detiene para siempre el MySQL de XAMPP (usa el mismo puerto que MySQL 8.4);
     5. Visual C++ y MySQL 8.4: abre su instalador y su asistente (ahí se elige la clave de root: los datos a
        elegir salen en pantalla) y después deja a MySQL escuchando solo a esta PC;
     6. Git y el sistema (sale de sistema\pollo.zip, igual que si se hubiera descargado con Git);
     7. la base, su usuario, la configuración y el primer administrador (herramientas\instalar_base.ps1: pregunta la
        clave de root y los datos del administrador);
     8. Apache solo para esta PC y como servicio de Windows, y un acceso directo en el escritorio;
     9. el respaldo diario (herramientas\programar_respaldo.ps1);
    10. Python 3.14, la historia de la versión 1 para el pronóstico y la IA (herramientas\instalar_ia.ps1 -Kit);
    11. la revisión final (herramientas\comprobar_instalacion.php), que se guarda en la carpeta del kit.
  Lo que ya está hecho no se repite: si se corta o falla un paso, se arregla lo que dice y se vuelve a correr.
  Al final queda el primer uso con el dueño (paso 10 de la guía): datos del negocio, impresora, cajeras, precios
  y el primer conteo.

  Se corre en PowerShell COMO ADMINISTRADOR, con la cuenta de Windows que se usa todos los días en el local (las
  tareas de Windows quedan a nombre de esa cuenta):
    powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\instalar_todo.ps1
    powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\instalar_todo.ps1 -SoloMirar    (no cambia nada: dice qué falta)
  Otras opciones: -Xampp (la carpeta de XAMPP; C:\xampp), -CarpetaRespaldos y -CarpetaVersion1 (por defecto en D:
  si la PC tiene ese disco, si no en C:), -SinVersion1 (no exportar ni mover la versión 1: si no hay, o si ya se
  hizo a mano).
  Termina con 0 si todo quedó bien, con 2 si terminó pero hay algo que mirar (lo dice) y con 1 si un paso falló.
#>
param(
    [string]$Xampp = 'C:\xampp',
    [string]$CarpetaRespaldos = '',
    [string]$CarpetaVersion1 = '',
    [switch]$SinVersion1,
    [switch]$SoloMirar
)

$ErrorActionPreference = 'Stop'
$script:registro = ''
$script:avisos = @()

# ---------------------------------------------------------------------------------------------- piezas

function Decir([string]$texto, [string]$color = '') {
    if ($color) { Write-Host $texto -ForegroundColor $color } else { Write-Host $texto }
    if ($script:registro) { Add-Content -LiteralPath $script:registro -Value $texto -Encoding UTF8 }
}

function Paso([string]$texto) {
    Decir ''
    Decir $texto 'Cyan'
}

function Terminar([string]$mensaje) {
    Decir $mensaje 'Red'
    Decir 'Arréglalo y vuelve a correr este script: lo que ya está hecho no se repite.' 'Yellow'
    exit 1
}

# En -SoloMirar: cómo está una cosa, sin tocarla
function Estado([bool]$hecho, [string]$texto) {
    if ($hecho) { Decir "  hecho   $texto" 'Green' } else { Decir "  falta   $texto" 'Yellow' }
}

function Avisar([string]$texto) {
    $script:avisos += $texto
    Decir "OJO: $texto" 'Yellow'
}

# Corre un programa y devuelve lo que dijo (las dos salidas juntas) y su código, sin que su canal de errores corte este script
function Correr-Programa([string]$programa, [string[]]$argumentos) {
    $ErrorActionPreference = 'Continue'
    $salida = (& $programa @argumentos 2>&1 | ForEach-Object { "$_" } | Out-String).Trim()
    return @{ salida = $salida; codigo = $LASTEXITCODE }
}

# Corre otro script de herramientas en otro PowerShell, en esta misma ventana: escribe directo en la pantalla (no
# pasa por este script, así sus preguntas se ven y se contestan aquí) y devuelve solo su código de salida
function Correr-Guion([string]$guion, [string[]]$argumentos = @()) {
    $todos = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $guion) + $argumentos
    $linea = ($todos | ForEach-Object { if ($_ -match '[\s"]' -or $_ -eq '') { '"' + ($_ -replace '"', '\"') + '"' } else { $_ } }) -join ' '
    # Los de herramientas\ corren desde la carpeta del sistema, como dice la guía
    $carpeta = Split-Path -Parent $guion
    if ((Split-Path -Leaf $carpeta) -eq 'herramientas') { $carpeta = Split-Path -Parent $carpeta }
    $proceso = Start-Process -FilePath 'powershell.exe' -ArgumentList $linea -WorkingDirectory $carpeta -NoNewWindow -Wait -PassThru
    return [int]$proceso.ExitCode
}

# Lo que Windows sabe del PATH (los instaladores lo cambian, pero esta ventana no se entera sola)
function Refrescar-Path {
    $env:Path = [Environment]::GetEnvironmentVariable('Path', 'Machine') + ';' + [Environment]::GetEnvironmentVariable('Path', 'User')
}

function Es-Administrador {
    $yo = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
    return $yo.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

# La versión de PHP ("8.2.12"), o '' si no responde
function Version-DePhp([string]$php) {
    if (-not (Test-Path -LiteralPath $php -PathType Leaf)) { return '' }
    $r = Correr-Programa $php @('-r', 'echo PHP_VERSION;')
    if ($r.codigo -eq 0 -and $r.salida -match '^\d+\.\d+\.\d+') { return $r.salida }
    return ''
}

# ¿Es esta carpeta la versión 2 del sistema?
function Es-SistemaNuevo([string]$carpeta) {
    return (Test-Path -LiteralPath (Join-Path $carpeta 'herramientas\instalar_base.ps1') -PathType Leaf)
}

# D: si la PC tiene ese disco (para los respaldos: mejor en otro disco o partición que la base), si no C:
function Unidad-ParaGuardar {
    $d = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='D:'" -ErrorAction SilentlyContinue
    if ($d -and $d.DriveType -eq 3) { return 'D:' }
    return 'C:'
}

# Lee un archivo de texto byte por byte (sin cambiar su codificación ni sus fines de línea)
function Leer-Tal-Cual([string]$archivo) {
    return [Text.Encoding]::GetEncoding(28591).GetString([IO.File]::ReadAllBytes($archivo))
}

# Guarda el texto con los mismos bytes que leyó Leer-Tal-Cual; la primera vez deja una copia del original al lado
function Guardar-Tal-Cual([string]$archivo, [string]$texto) {
    $copia = $archivo + '.antes-chickenlindo'
    if (-not (Test-Path -LiteralPath $copia)) { Copy-Item -LiteralPath $archivo -Destination $copia }
    [IO.File]::WriteAllBytes($archivo, [Text.Encoding]::GetEncoding(28591).GetBytes($texto))
}

# Apache: las líneas "Listen 80" (o 0.0.0.0:80) pasan a "Listen 127.0.0.1:80". Devuelve el texto cambiado y qué
# direcciones escuchaban antes
function Listen-SoloEstaPc([string]$texto, [int]$puerto) {
    $patron = '(?m)^([ \t]*)Listen[ \t]+(?:0\.0\.0\.0:)?' + $puerto + '[ \t]*(?=\r?$)'
    return [regex]::Replace($texto, $patron, '${1}Listen 127.0.0.1:' + $puerto)
}

# Las direcciones que dicen las líneas Listen de un texto de Apache
function Listen-De([string]$texto) {
    return @([regex]::Matches($texto, '(?m)^[ \t]*Listen[ \t]+(\S+)') | ForEach-Object { $_.Groups[1].Value })
}

# MySQL: en la parte [mysqld], bind-address y mysqlx-bind-address en 127.0.0.1 (si están con otro valor se cambian;
# si no están, se agregan debajo de [mysqld])
function MyIni-SoloEstaPc([string]$texto) {
    $fin = if ($texto.Contains("`r`n")) { "`r`n" } else { "`n" }
    $inicio = [regex]::Match($texto, '(?m)^[ \t]*\[mysqld\][ \t]*\r?$')
    if (-not $inicio.Success) { throw 'my.ini no tiene la parte [mysqld].' }
    $despues = $inicio.Index + $inicio.Length
    $siguiente = [regex]::Match($texto.Substring($despues), '(?m)^[ \t]*\[')
    $largo = if ($siguiente.Success) { $siguiente.Index } else { $texto.Length - $despues }
    $parte = $texto.Substring($despues, $largo)
    $agregar = ''
    foreach ($nombre in @('bind', 'mysqlx-bind')) {
        $patron = '(?m)^([ \t]*)' + ($nombre -replace '-', '[-_]') + '[-_]address[ \t]*=[^\r\n]*'
        if ([regex]::IsMatch($parte, $patron)) {
            $parte = [regex]::Replace($parte, $patron, '${1}' + $nombre + '-address=127.0.0.1')
        } else {
            $agregar += $nombre + '-address=127.0.0.1' + $fin
        }
    }
    # Lo nuevo va justo debajo de [mysqld] (el texto de la parte empieza con el fin de línea de ese renglón)
    if ($agregar) {
        $saltoInicial = [regex]::Match($parte, '^\r?\n').Value
        $parte = $saltoInicial + $agregar + $parte.Substring($saltoInicial.Length)
    }
    return $texto.Substring(0, $despues) + $parte + $texto.Substring($despues + $largo)
}

# ¿Escucha MySQL solo a esta PC según el texto de su my.ini?
function MyIni-EsSoloEstaPc([string]$texto) {
    return (MyIni-SoloEstaPc $texto) -eq $texto
}

# XAMPP: en [Autostart], MySQL=0 (que su panel no lo vuelva a prender)
function Xampp-SinAutostartMysql([string]$texto) {
    $seccion = [regex]::Match($texto, '(?ms)^\[Autostart\][^\r\n]*\r?\n(.*?)(?=^\[|\z)')
    if (-not $seccion.Success) { return $texto }
    $grupo = $seccion.Groups[1]
    $nuevo = [regex]::Replace($grupo.Value, '(?m)^([ \t]*MySQL[ \t]*=[ \t]*)1', '${1}0')
    return $texto.Substring(0, $grupo.Index) + $nuevo + $texto.Substring($grupo.Index + $grupo.Length)
}

# El MySQL de XAMPP como servicio de Windows (el panel lo llama "mysql"), o $null
function Servicio-MysqlDeXampp {
    $s = Get-CimInstance Win32_Service -Filter "Name='mysql'" -ErrorAction SilentlyContinue
    if ($s -and $s.PathName -like "*$Xampp*") { return $s }
    return $null
}

function Procesos-DeXampp([string]$nombre) {
    return @(Get-Process -Name $nombre -ErrorAction SilentlyContinue | Where-Object { $_.Path -and $_.Path -like "$Xampp\*" })
}

# ¿Responde un MySQL en ese puerto? Devuelve su versión ("10.4.32-MariaDB"), o ''
function Version-DeMysql([string]$cliente, [int]$puerto) {
    $r = Correr-Programa $cliente @('--protocol=tcp', '-h', '127.0.0.1', '-P', "$puerto", '-u', 'root', '-N', '-B', '-e', 'SELECT VERSION()')
    if ($r.codigo -eq 0) { return $r.salida }
    if ($r.salida -match 'Access denied') { return 'sin-permiso' }
    return ''
}

# Exporta las bases de la versión 1 (todas menos las del propio MySQL) a la carpeta, una por archivo. Devuelve los
# archivos (los que tienen ventas, primero). La clave de root, si hace falta, va por $env:MYSQL_PWD
function Exportar-Version1([string]$binXampp, [int]$puerto, [string]$destino) {
    $cliente = Join-Path $binXampp 'mysql.exe'
    $volcador = Join-Path $binXampp 'mysqldump.exe'
    $comunes = @('--protocol=tcp', '-h', '127.0.0.1', '-P', "$puerto", '-u', 'root')
    $r = Correr-Programa $cliente ($comunes + @('-N', '-B', '-e', 'SHOW DATABASES'))
    if ($r.codigo -ne 0) { throw "No se pudo leer qué bases tiene el MySQL de XAMPP: $($r.salida)" }
    $sistema = @('information_schema', 'mysql', 'performance_schema', 'sys', 'phpmyadmin', 'test')
    $bases = @($r.salida -split "`r?`n" | ForEach-Object { $_.Trim() } | Where-Object { $_ -and $sistema -notcontains $_.ToLower() })
    New-Item -ItemType Directory -Force -Path $destino | Out-Null
    $hechos = @()
    foreach ($base in $bases) {
        $archivo = Join-Path $destino ('version1_' + ($base -replace '[^\w-]', '_') + '_' + (Get-Date -Format 'yyyy-MM-dd_HHmm') + '.sql')
        $r = Correr-Programa $volcador ($comunes + @('--default-character-set=utf8mb4', '--single-transaction', '--routines', '--triggers', "--result-file=$archivo", $base))
        if ($r.codigo -ne 0 -or -not (Test-Path -LiteralPath $archivo)) { throw "No se pudo exportar la base $base`: $($r.salida)" }
        $final = (Get-Content -LiteralPath $archivo -Tail 3 -Encoding UTF8) -join ' '
        if ($final -notmatch 'Dump completed') { throw "La exportación de la base $base quedó incompleta ($archivo)." }
        $ventas = Correr-Programa $cliente ($comunes + @('-N', '-B', '-e', "SELECT COUNT(*) FROM ``$base``.venta"))
        $hechos += [pscustomobject]@{ base = $base; archivo = $archivo; ventas = $(if ($ventas.codigo -eq 0) { [int]$ventas.salida } else { -1 }) }
    }
    return @($hechos | Sort-Object -Property ventas -Descending)
}

# La exportación de la versión 1 que tiene las ventas (la más nueva), o ''
function Volcado-ConVentas([string]$carpeta) {
    if (-not $carpeta -or -not (Test-Path -LiteralPath $carpeta -PathType Container)) { return '' }
    foreach ($archivo in Get-ChildItem -LiteralPath $carpeta -Filter 'version1_*.sql' -File | Sort-Object LastWriteTime -Descending) {
        if (Select-String -LiteralPath $archivo.FullName -SimpleMatch 'CREATE TABLE `venta`' -List -Quiet) { return $archivo.FullName }
    }
    return ''
}

# El Python 3.14 de la PC (el del instalador para todos los usuarios, o el que conoce "py"), o ''
function Python-Base {
    foreach ($posible in @((Join-Path $env:ProgramFiles 'Python314\python.exe'), (Join-Path $env:LOCALAPPDATA 'Programs\Python\Python314\python.exe'))) {
        if (Test-Path -LiteralPath $posible -PathType Leaf) { return $posible }
    }
    $lanzador = Get-Command py -ErrorAction SilentlyContinue
    if ($lanzador) {
        $r = Correr-Programa $lanzador.Source @('-3.14', '-c', 'import sys; print(sys.executable)')
        if ($r.codigo -eq 0 -and (Test-Path -LiteralPath $r.salida -PathType Leaf)) { return $r.salida }
    }
    return ''
}

function Instalador-DelKit([string]$patron) {
    return (Get-ChildItem -Path (Join-Path $kit "instaladores\$patron") -File -ErrorAction SilentlyContinue | Sort-Object Name -Descending | Select-Object -First 1)
}

# ¿Responde la pantalla para entrar? (Apache, PHP y el sistema)
function Responde-ElSistema {
    try {
        $r = Invoke-WebRequest -Uri 'http://localhost/pollo/login' -UseBasicParsing -TimeoutSec 5 -MaximumRedirection 0
        return $r.StatusCode -eq 200
    } catch {
        return $false
    }
}

# ---------------------------------------------------------------------------------------------- la instalación

function Instalar-Todo {
    [Console]::OutputEncoding = [System.Text.Encoding]::UTF8
    $env:PYTHONIOENCODING = 'utf-8'
    $script:kit = $PSScriptRoot
    $Xampp = $Xampp.TrimEnd('\')
    $htdocs = Join-Path $Xampp 'htdocs'
    $pollo = Join-Path $htdocs 'pollo'
    $php = Join-Path $Xampp 'php\php.exe'
    $unidad = Unidad-ParaGuardar
    $respaldos = if ($CarpetaRespaldos) { $CarpetaRespaldos } else { "$unidad\respaldos-chickenlindo" }
    $version1 = if ($CarpetaVersion1) { $CarpetaVersion1 } else { "$unidad\version1" }
    $usuario = "$env:USERDOMAIN\$env:USERNAME"

    if (-not $SoloMirar) {
        if (-not (Es-Administrador)) {
            Write-Host 'Este script instala programas y servicios: abre PowerShell COMO ADMINISTRADOR (clic derecho → "Ejecutar como administrador") y vuelve a correrlo.' -ForegroundColor Red
            exit 1
        }
        $script:registro = Join-Path $kit ('instalacion_' + (Get-Date -Format 'yyyy-MM-dd_HHmm') + '.txt')
    }
    Decir ('INSTALACIÓN DE CHICKEN LINDO' + $(if ($SoloMirar) { ' (solo mirando: no cambia nada)' } else { '' }))
    Decir "Kit: $kit · XAMPP: $Xampp · cuenta de Windows: $usuario"
    if (-not $SoloMirar) {
        Decir 'Las tareas de Windows (respaldo y la IA) quedan a nombre de esa cuenta: tiene que ser la que se usa todos los días en el local.'
    }

    # ------------------------------------------------------------------ 1. el kit y XAMPP
    Paso '1. El kit y XAMPP'
    $comprobador = Join-Path $kit 'comprobar_kit.ps1'
    if (-not (Test-Path -LiteralPath $comprobador -PathType Leaf) -or -not (Test-Path -LiteralPath (Join-Path $kit 'sistema\pollo.zip') -PathType Leaf)) {
        Terminar "Este script tiene que estar dentro de la carpeta del kit (no está $comprobador o sistema\pollo.zip)."
    }
    if ((Correr-Guion $comprobador) -ne 0) {
        Terminar 'El kit no está entero: vuelve a copiar los archivos que nombra y corre otra vez este script.'
    }
    $versionPhp = Version-DePhp $php
    if (-not $versionPhp) {
        Terminar ("No se encontró XAMPP en $Xampp (falta $php). Si está en otra carpeta, dila con -Xampp. Si la PC no tiene XAMPP, " +
            'instálalo con instaladores\xampp-…-installer.exe del kit (solo Apache y PHP, en C:\xampp) y vuelve a correr este script.')
    }
    if ([version]($versionPhp -replace '[^\d.].*$', '') -lt [version]'8.2') {
        Terminar ("El XAMPP de esta PC tiene PHP $versionPhp y el sistema necesita 8.2 o más nuevo. Haz el anexo de la guía " +
            '("si el XAMPP del local es viejo": exporta antes la versión 1), con instaladores\xampp-…-installer.exe del kit, y vuelve a correr este script.')
    }
    Decir "XAMPP con PHP $versionPhp." 'Green'

    # ------------------------------------------------------------------ 2. la hora
    Paso '2. La hora de Windows'
    $zona = (Get-TimeZone).Id
    if ($SoloMirar) {
        Estado ($zona -eq 'SA Western Standard Time') "zona horaria de La Paz (UTC-04:00); ahora: $zona"
        Decir ('  Fecha y hora de esta PC: ' + (Get-Date -Format 'dd/MM/yyyy HH:mm'))
    } else {
        if ($zona -ne 'SA Western Standard Time') {
            Set-TimeZone -Id 'SA Western Standard Time'
            Decir 'Zona horaria puesta en (UTC-04:00) Georgetown, La Paz, Manaus, San Juan.'
        }
        Decir ('Fecha y hora de esta PC: ' + (Get-Date -Format 'dddd dd/MM/yyyy HH:mm')) 'White'
        $respuesta = Read-Host '¿Es la fecha y la hora de ahora? Cada venta se guarda con esta hora (S/N)'
        if ($respuesta -notmatch '^\s*[sS]') {
            Terminar 'Corrige la fecha y la hora (Configuración de Windows → Hora e idioma → Fecha y hora → Cambiar) y vuelve a correr este script.'
        }
    }

    # ------------------------------------------------------------------ 3. la versión 1
    Paso '3. Guardar la versión 1'
    $binXampp = Join-Path $Xampp 'mysql\bin'
    $clienteXampp = Join-Path $binXampp 'mysql.exe'
    $hayMysqlXampp = Test-Path -LiteralPath $clienteXampp -PathType Leaf
    $volcado = Volcado-ConVentas $version1
    $exportada = [bool](Get-ChildItem -Path (Join-Path $version1 'version1_*.sql') -File -ErrorAction SilentlyContinue)
    $carpetaVieja = (Test-Path -LiteralPath $pollo -PathType Container) -and -not (Es-SistemaNuevo $pollo)
    if ($SinVersion1) {
        Decir 'Se salta (-SinVersion1).'
        if ($carpetaVieja) { Terminar "En $pollo hay otra cosa que no es la versión 2: cámbiale el nombre a mano (por ejemplo a pollo_v1) o quita -SinVersion1." }
    } elseif ($SoloMirar) {
        Estado ($exportada -or -not $hayMysqlXampp) "las bases de la versión 1 exportadas en $version1$(if ($volcado) { ' (con ventas: ' + (Split-Path -Leaf $volcado) + ')' })"
        Estado (-not $carpetaVieja) "la carpeta de la versión 1 ya no se llama $pollo"
    } else {
        if ($exportada) {
            Decir "Ya está exportada en $version1."
        } elseif (-not $hayMysqlXampp) {
            Decir 'Este XAMPP no tiene MySQL: no hay una versión 1 que exportar.'
        } else {
            # El MySQL de XAMPP tiene que estar prendido para exportar: si no lo está, se prende un rato
            $version = Version-DeMysql $clienteXampp 3306
            $prendido = $null
            if ($version -and $version -ne 'sin-permiso' -and $version -notmatch 'MariaDB') {
                Terminar ("En el puerto 3306 ya responde otro MySQL ($version), no el de XAMPP: la versión 1 no se puede exportar desde aquí. " +
                    "Expórtala a mano con phpMyAdmin a $version1 (paso 1 de la guía) y vuelve a correr este script con -SinVersion1.")
            }
            if (-not $version) {
                $servicio = Servicio-MysqlDeXampp
                if ($servicio) {
                    Start-Service -Name 'mysql'
                } else {
                    $prendido = Start-Process -FilePath (Join-Path $binXampp 'mysqld.exe') -ArgumentList @("--defaults-file=`"$(Join-Path $binXampp 'my.ini')`"", '--standalone') -WorkingDirectory $Xampp -WindowStyle Hidden -PassThru
                }
                for ($i = 0; $i -lt 30 -and -not $version; $i++) { Start-Sleep -Seconds 1; $version = Version-DeMysql $clienteXampp 3306 }
                if (-not $version) {
                    Terminar "No se pudo prender el MySQL de XAMPP para exportar la versión 1. Exporta a mano con phpMyAdmin a $version1 (paso 1 de la guía) y vuelve a correr este script con -SinVersion1."
                }
            }
            if ($version -eq 'sin-permiso') {
                $segura = Read-Host 'El MySQL de XAMPP (el de la versión 1) tiene clave de root. Escríbela' -AsSecureString
                $puntero = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
                try { $env:MYSQL_PWD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($puntero) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($puntero) }
            }
            # La clave (si la pidió) queda solo en esta ventana hasta que el paso 4 apaga ese MySQL
            try {
                $hechos = Exportar-Version1 $binXampp 3306 $version1
            } catch {
                Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
                Terminar ("$($_.Exception.Message)`nExporta a mano con phpMyAdmin a $version1 (paso 1 de la guía) y vuelve a correr este script con -SinVersion1.")
            }
            foreach ($h in $hechos) {
                $cuantas = if ($h.ventas -ge 0) { "$($h.ventas) ventas" } else { 'sin tabla de ventas' }
                Decir ("Exportada la base $($h.base) ($cuantas, " + [math]::Round((Get-Item -LiteralPath $h.archivo).Length / 1MB, 1) + " MB): $($h.archivo)") 'Green'
            }
            if (-not $hechos) { Decir 'El MySQL de XAMPP no tiene bases propias: no hay nada que exportar.' }
            Decir 'Esas exportaciones tienen ventas y datos de personas: se quedan en esta PC (nunca en GitHub ni en htdocs).'
        }
        if ($carpetaVieja) {
            $nombre = 'pollo_v1'
            for ($n = 2; Test-Path -LiteralPath (Join-Path $htdocs $nombre); $n++) { $nombre = "pollo_v1_$n" }
            try {
                Rename-Item -LiteralPath $pollo -NewName $nombre
            } catch {
                Terminar "No se pudo cambiar el nombre de $pollo (¿hay una ventana o un programa abierto en esa carpeta?): $($_.Exception.Message)"
            }
            Decir "La carpeta de la versión 1 ahora se llama $(Join-Path $htdocs $nombre) (no se borró nada)." 'Green'
        }
    }

    # ------------------------------------------------------------------ 4. el MySQL de XAMPP, detenido para siempre
    Paso '4. El MySQL de XAMPP, detenido para siempre'
    $controlXampp = Join-Path $Xampp 'xampp-control.ini'
    $servicioXampp = Servicio-MysqlDeXampp
    $procesosXampp = Procesos-DeXampp 'mysqld'
    $autostart = (Test-Path -LiteralPath $controlXampp) -and ((Xampp-SinAutostartMysql (Leer-Tal-Cual $controlXampp)) -ne (Leer-Tal-Cual $controlXampp))
    if ($SoloMirar) {
        Estado (-not $servicioXampp) 'el MySQL de XAMPP no es un servicio de Windows'
        Estado ($procesosXampp.Count -eq 0) 'el MySQL de XAMPP no está prendido'
        Estado (-not $autostart) 'el panel de XAMPP no lo prende solo'
    } else {
        if ($servicioXampp) {
            Stop-Service -Name 'mysql' -Force -ErrorAction SilentlyContinue
            $r = Correr-Programa 'sc.exe' @('delete', 'mysql')
            if ($r.codigo -ne 0) { Terminar "No se pudo quitar el servicio del MySQL de XAMPP: $($r.salida)" }
            Decir 'Quitado el servicio del MySQL de XAMPP.'
        }
        # Se apaga con su orden de apagado (su base es la de la versión 1); solo si no responde, a la fuerza
        if (Procesos-DeXampp 'mysqld') {
            $null = Correr-Programa (Join-Path $Xampp 'mysql\bin\mysqladmin.exe') @('--protocol=tcp', '-h', '127.0.0.1', '-P', '3306', '-u', 'root', 'shutdown')
            for ($i = 0; $i -lt 30 -and (Procesos-DeXampp 'mysqld'); $i++) { Start-Sleep -Seconds 1 }
        }
        foreach ($proceso in Procesos-DeXampp 'mysqld') {
            Stop-Process -Id $proceso.Id -Force -ErrorAction SilentlyContinue
        }
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
        if ($autostart) {
            Guardar-Tal-Cual $controlXampp (Xampp-SinAutostartMysql (Leer-Tal-Cual $controlXampp))
            Decir 'El panel de XAMPP ya no prende su MySQL solo.'
        }
        Decir 'Detenido (su base sigue en su carpeta: sirve para volver a la versión 1).' 'Green'
    }

    # ------------------------------------------------------------------ 5. Visual C++ y MySQL 8.4
    Paso '5. Visual C++ y MySQL 8.4'
    $mysql84 = Get-CimInstance Win32_Service -Filter "Name='MySQL84'" -ErrorAction SilentlyContinue
    if ($SoloMirar) {
        Estado ([bool]$mysql84) 'MySQL 8.4 instalado (servicio MySQL84)'
    } else {
        $vc = Instalador-DelKit 'VC_redist.x64.exe'
        if (-not $vc) { Terminar 'Al kit le falta instaladores\VC_redist.x64.exe.' }
        $r = Start-Process -FilePath $vc.FullName -ArgumentList @('/install', '/quiet', '/norestart') -Wait -PassThru
        # 1638: ya hay una versión igual o más nueva; 3010: pide reiniciar (se puede seguir)
        if (@(0, 1638, 3010) -notcontains $r.ExitCode) { Terminar "El instalador de Visual C++ terminó con el código $($r.ExitCode)." }
        Decir 'Visual C++ listo.' 'Green'
        if (-not $mysql84) {
            $msi = Instalador-DelKit 'mysql-8.4.*-winx64.msi'
            if (-not $msi) { Terminar 'Al kit le falta instaladores\mysql-8.4…-winx64.msi.' }
            Decir ''
            Decir 'Se abre el instalador de MySQL. Elige estas opciones (las mismas del paso 4 de la guía):' 'White'
            Decir '  - Instalación: Typical. Al final se abre MySQL Configurator (si no se abre, este script lo abre).'
            Decir '  - Config Type: Development Computer.'
            Decir '  - Connectivity: TCP/IP, puerto 3306 y X Protocol 33060. DESMARCA "Open Windows Firewall ports for network access".'
            Decir '  - Root password: una clave SOLO con letras y números. Anótala: se pide enseguida y para actualizar. No crees otros usuarios.'
            Decir '  - Windows Service: marcado, nombre MySQL84, "Start the MySQL Server at System Startup" marcado, Standard System Account.'
            Decir '  - Lo demás, lo que propone. Sample Databases: ninguna. Execute y Finish.'
            $null = Start-Process -FilePath 'msiexec.exe' -ArgumentList @('/i', "`"$($msi.FullName)`"") -Wait -PassThru
            $configurador = Join-Path $env:ProgramFiles 'MySQL\MySQL Server 8.4\bin\mysql_configurator.exe'
            # Al terminar, el instalador suele abrir solo el asistente: se le da un momento antes de abrirlo aquí
            Start-Sleep -Seconds 5
            $mysql84 = Get-CimInstance Win32_Service -Filter "Name='MySQL84'" -ErrorAction SilentlyContinue
            if (-not $mysql84 -and -not (Get-Process -Name 'mysql_configurator' -ErrorAction SilentlyContinue)) {
                if (-not (Test-Path -LiteralPath $configurador -PathType Leaf)) {
                    Terminar 'MySQL no quedó instalado (no está MySQL Configurator). Vuelve a correr este script para abrir otra vez su instalador.'
                }
                Start-Process -FilePath $configurador | Out-Null
            }
            Decir 'Esperando a que termines MySQL Configurator (con Execute y Finish)…'
            for ($i = 0; -not ($mysql84 -and $mysql84.State -eq 'Running'); $i++) {
                Start-Sleep -Seconds 5
                $mysql84 = Get-CimInstance Win32_Service -Filter "Name='MySQL84'" -ErrorAction SilentlyContinue
                if (-not $mysql84 -and -not (Get-Process -Name 'mysql_configurator' -ErrorAction SilentlyContinue) -and $i -gt 2) {
                    Terminar ('Se cerró MySQL Configurator y no quedó el servicio MySQL84. Vuelve a correr este script (abre otra vez el asistente); ' +
                        'en "Windows Service" el nombre tiene que ser MySQL84.')
                }
            }
            Decir 'MySQL 8.4 instalado y prendido (servicio MySQL84).' 'Green'
        } else {
            Decir 'MySQL 8.4 ya estaba instalado (servicio MySQL84).'
        }
    }
    # Que escuche solo a esta PC
    $myIni = ''
    # La ruta va entre comillas (tiene espacios: "MySQL Server 8.4"); sin comillas, hasta el primer espacio
    if ($mysql84 -and $mysql84.PathName -match '--defaults-file=(?:"([^"]+)"|(\S+))') { $myIni = if ($Matches[1]) { $Matches[1] } else { $Matches[2] } }
    if ($mysql84 -and -not ($myIni -and (Test-Path -LiteralPath $myIni -PathType Leaf))) {
        if ($SoloMirar) { Estado $false 'no se encontró el my.ini de MySQL84' } else { Terminar "No se encontró el my.ini del servicio MySQL84 ($($mysql84.PathName))." }
    } elseif ($myIni) {
        $soloEstaPc = MyIni-EsSoloEstaPc (Leer-Tal-Cual $myIni)
        if ($SoloMirar) {
            Estado $soloEstaPc "MySQL escucha solo a esta PC (bind-address en $myIni)"
        } elseif (-not $soloEstaPc) {
            Guardar-Tal-Cual $myIni (MyIni-SoloEstaPc (Leer-Tal-Cual $myIni))
            Restart-Service -Name 'MySQL84' -Force
            Decir 'MySQL escucha solo a esta PC (bind-address=127.0.0.1) y se reinició.' 'Green'
        } else {
            Decir 'MySQL ya escuchaba solo a esta PC.'
        }
    }

    # ------------------------------------------------------------------ 6. Git y el sistema
    Paso '6. Git y el sistema'
    Refrescar-Path
    $hayGit = [bool](Get-Command git -ErrorAction SilentlyContinue)
    $hayNuevo = Es-SistemaNuevo $pollo
    if ($SoloMirar) {
        Estado $hayGit 'Git instalado'
        Estado $hayNuevo "el sistema en $pollo"
    } else {
        if (-not $hayGit) {
            $instalador = Instalador-DelKit 'Git-*-64-bit.exe'
            if (-not $instalador) { Terminar 'Al kit le falta instaladores\Git-…-64-bit.exe.' }
            $r = Start-Process -FilePath $instalador.FullName -ArgumentList @('/VERYSILENT', '/NORESTART', '/NOCANCEL', '/SP-', '/SUPPRESSMSGBOXES') -Wait -PassThru
            Refrescar-Path
            if ($r.ExitCode -ne 0 -or -not (Get-Command git -ErrorAction SilentlyContinue)) { Terminar "Git no quedó instalado (código $($r.ExitCode))." }
            Decir 'Git instalado.' 'Green'
        }
        if (-not $hayNuevo) {
            if (Test-Path -LiteralPath $pollo) { Terminar "Ya hay una carpeta $pollo y no es la versión 2: cámbiale el nombre y vuelve a correr este script." }
            Decir 'Sacando el sistema del kit (alrededor de un minuto)…'
            Expand-Archive -LiteralPath (Join-Path $kit 'sistema\pollo.zip') -DestinationPath $htdocs
        }
        $r = Correr-Programa 'git' @('-C', $pollo, 'status', '--porcelain')
        if ($r.salida -match 'dubious ownership|safe\.directory') {
            # La carpeta la creó una ventana de administrador: Git pide confirmar que es de confianza
            $null = Correr-Programa 'git' @('config', '--global', '--add', 'safe.directory', ($pollo -replace '\\', '/'))
            $r = Correr-Programa 'git' @('-C', $pollo, 'status', '--porcelain')
        }
        if ($r.codigo -ne 0) { Terminar "Git no reconoce la carpeta del sistema: $($r.salida)" }
        if ($r.salida) { Avisar "La carpeta del sistema tiene cambios que no son de la versión del kit (git status): $($r.salida -replace "`r?`n", '; ')" }
        $commit = (Correr-Programa 'git' @('-C', $pollo, 'log', '-1', '--format=%h %cd', '--date=format:%d/%m/%Y')).salida
        Decir "El sistema está en $pollo (versión $commit)." 'Green'
    }

    # ------------------------------------------------------------------ 7. la base y la configuración
    Paso '7. La base, la configuración y el primer administrador'
    $configuracion = Join-Path $pollo 'Config\config.local.php'
    $hayConfig = Test-Path -LiteralPath $configuracion -PathType Leaf
    if ($SoloMirar) {
        Estado $hayConfig "la configuración de esta PC ($configuracion)"
    } elseif ($hayConfig) {
        Decir 'Ya estaba hecho (existe Config\config.local.php).'
    } else {
        Decir "Los respaldos irán a $respaldos. Escribe el nombre y el apellido del administrador sin tildes ni ñ (se corrigen después en Usuarios)." 'White'
        if ((Correr-Guion (Join-Path $pollo 'herramientas\instalar_base.ps1') @('-CarpetaRespaldos', $respaldos, '-Php', $php)) -ne 0) {
            Terminar 'No se pudo crear la base (el motivo está arriba).'
        }
    }

    # ------------------------------------------------------------------ 8. Apache
    Paso '8. Apache: solo para esta PC y como servicio'
    $httpd = Join-Path $Xampp 'apache\bin\httpd.exe'
    $confs = @(@{ archivo = (Join-Path $Xampp 'apache\conf\httpd.conf'); puerto = 80 }, @{ archivo = (Join-Path $Xampp 'apache\conf\extra\httpd-ssl.conf'); puerto = 443 })
    $abiertos = @()
    foreach ($c in $confs) {
        if (Test-Path -LiteralPath $c.archivo) {
            $abiertos += @(Listen-De (Listen-SoloEstaPc (Leer-Tal-Cual $c.archivo) $c.puerto) | Where-Object { $_ -notlike '127.0.0.1:*' } | ForEach-Object { "$_ ($(Split-Path -Leaf $c.archivo))" })
        }
    }
    $porCambiar = @($confs | Where-Object { (Test-Path -LiteralPath $_.archivo) -and ((Listen-SoloEstaPc (Leer-Tal-Cual $_.archivo) $_.puerto) -ne (Leer-Tal-Cual $_.archivo)) })
    $apache = Get-CimInstance Win32_Service -Filter "Name='Apache2.4'" -ErrorAction SilentlyContinue
    if ($SoloMirar) {
        Estado ($porCambiar.Count -eq 0) 'Apache escucha solo a esta PC (Listen 127.0.0.1)'
        Estado ($apache -and $apache.StartMode -eq 'Auto') 'Apache es un servicio de Windows que arranca solo (Apache2.4)'
        Estado (Responde-ElSistema) 'http://localhost/pollo responde'
    } else {
        if ($abiertos) { Avisar ('Apache tiene otras líneas Listen que no se cambiaron (escuchan a la red): ' + ($abiertos -join ', ')) }
        foreach ($c in $porCambiar) {
            Guardar-Tal-Cual $c.archivo (Listen-SoloEstaPc (Leer-Tal-Cual $c.archivo) $c.puerto)
            Decir "Apache escucha solo a esta PC en el puerto $($c.puerto) ($(Split-Path -Leaf $c.archivo))."
        }
        Push-Location $Xampp
        try {
            $r = Correr-Programa $httpd @('-t')
            if ($r.codigo -ne 0) { Terminar "La configuración de Apache tiene un error: $($r.salida)" }
            if (-not $apache) {
                # El Apache que prendió el panel de XAMPP se apaga: desde ahora lo prende Windows
                foreach ($proceso in Procesos-DeXampp 'httpd') { Stop-Process -Id $proceso.Id -Force -ErrorAction SilentlyContinue }
                $r = Correr-Programa $httpd @('-k', 'install', '-n', 'Apache2.4')
                $apache = Get-CimInstance Win32_Service -Filter "Name='Apache2.4'" -ErrorAction SilentlyContinue
                if (-not $apache) { Terminar "No se pudo dejar Apache como servicio de Windows: $($r.salida)" }
            }
        } finally {
            Pop-Location
        }
        Set-Service -Name 'Apache2.4' -StartupType Automatic
        if ($porCambiar -or $apache.State -ne 'Running') { Restart-Service -Name 'Apache2.4' -Force }
        $listo = $false
        for ($i = 0; $i -lt 30 -and -not $listo; $i++) { Start-Sleep -Seconds 1; $listo = Responde-ElSistema }
        if (-not $listo) { Terminar 'Apache está prendido pero http://localhost/pollo/login no responde. Ábrelo en el navegador para ver qué dice.' }
        $escritorio = [Environment]::GetFolderPath('Desktop')
        $acceso = Join-Path $escritorio 'Chicken Lindo.url'
        if (-not (Test-Path -LiteralPath $acceso)) {
            [IO.File]::WriteAllLines($acceso, @('[InternetShortcut]', 'URL=http://localhost/pollo'), [Text.Encoding]::ASCII)
        }
        Decir 'Apache arranca solo con Windows y http://localhost/pollo responde. En el escritorio quedó el acceso "Chicken Lindo".' 'Green'
    }

    # ------------------------------------------------------------------ 9. el respaldo diario
    Paso '9. El respaldo diario'
    $tareaRespaldo = Get-ScheduledTask -TaskName 'Chicken Lindo - respaldo diario' -ErrorAction SilentlyContinue
    if ($SoloMirar) {
        Estado ([bool]$tareaRespaldo) 'la tarea "Chicken Lindo - respaldo diario"'
    } elseif ($tareaRespaldo) {
        Decir 'Ya estaba programado.'
    } elseif ((Correr-Guion (Join-Path $pollo 'herramientas\programar_respaldo.ps1')) -ne 0) {
        Terminar 'No se pudo programar el respaldo diario (el motivo está arriba).'
    }

    # ------------------------------------------------------------------ 10. Python, la historia y la IA
    Paso '10. Python 3.14, la historia de la versión 1 y la IA'
    $python = Python-Base
    $historia = Join-Path $pollo 'ia_caja\historia_version1.csv'
    $volcado = Volcado-ConVentas $version1
    if ($SoloMirar) {
        Estado ([bool]$python) "Python 3.14$(if ($python) { " ($python)" })"
        Estado ((Test-Path -LiteralPath $historia) -or -not $volcado) "la historia de la versión 1 para el pronóstico$(if (-not $volcado) { ' (no hay una exportación con ventas: no se usa)' })"
        Estado ([bool](Get-ScheduledTask -TaskName 'Chicken Lindo - IA de la caja' -ErrorAction SilentlyContinue) -and [bool](Get-ScheduledTask -TaskName 'Chicken Lindo - pronóstico diario' -ErrorAction SilentlyContinue)) 'la IA instalada y programada'
    } else {
        if (-not $python) {
            $instalador = Instalador-DelKit 'python-3.14*-amd64.exe'
            if (-not $instalador) { Terminar 'Al kit le falta instaladores\python-3.14…-amd64.exe.' }
            Decir 'Instalando Python 3.14 (unos minutos)…'
            $r = Start-Process -FilePath $instalador.FullName -ArgumentList @('/quiet', 'InstallAllUsers=1', 'PrependPath=1', 'Include_test=0', 'Include_launcher=1') -Wait -PassThru
            Refrescar-Path
            $python = Python-Base
            if (-not $python) { Terminar "Python 3.14 no quedó instalado (código $($r.ExitCode))." }
            Decir "Python 3.14 instalado ($python)." 'Green'
        }
        if ((Test-Path -LiteralPath $historia) -or -not $volcado) {
            if (-not $volcado) { Decir 'No hay una exportación de la versión 1 con ventas: el pronóstico empezará cuando haya 14 días de ventas.' }
        } else {
            Decir "Armando la historia de ventas de la versión 1 con $volcado…"
            Push-Location $pollo
            try {
                $r = Correr-Programa $python @('-B', 'ia_caja\evaluacion\serie_desde_volcado.py', $volcado, '--salida', $historia)
            } finally {
                Pop-Location
            }
            Decir $r.salida
            if ($r.codigo -ne 0 -or -not (Test-Path -LiteralPath $historia)) {
                Avisar ('No se armó la historia de la versión 1 (el motivo está arriba). Se arregla después con el punto 4 del paso 9 de la guía ' +
                    '(--presas "Nombre=N" si falta un producto); mientras, el pronóstico empieza con 14 días de ventas.')
            }
        }
        if ((Correr-Guion (Join-Path $pollo 'herramientas\instalar_ia.ps1') @('-Kit', $kit, '-Python', $python)) -ne 0) {
            Terminar 'No se pudo instalar la IA (el motivo está arriba).'
        }
    }

    # ------------------------------------------------------------------ 11. la revisión
    Paso '11. Revisión final'
    if (-not (Test-Path -LiteralPath (Join-Path $pollo 'herramientas\comprobar_instalacion.php'))) {
        Decir 'Todavía no está el sistema: no hay nada que revisar.'
        if ($SoloMirar) { exit 0 }
        exit 1
    }
    Push-Location $pollo
    try {
        $r = Correr-Programa $php @('herramientas\comprobar_instalacion.php')
    } finally {
        Pop-Location
    }
    Decir $r.salida
    $faltan = @($r.salida -split "`r?`n" | Where-Object { $_ -match '\bFALTA\b' })
    if (-not $SoloMirar) {
        $guardada = Join-Path $kit ('revision_instalacion_' + (Get-Date -Format 'yyyy-MM-dd_HHmm') + '.txt')
        [IO.File]::WriteAllText($guardada, $r.salida, (New-Object Text.UTF8Encoding($true)))
        Decir "La revisión quedó guardada en $guardada"
    }
    if ($SoloMirar) { exit 0 }

    Paso 'Cómo quedó'
    foreach ($aviso in $script:avisos) { Decir "  OJO: $aviso" 'Yellow' }
    if ($faltan) {
        Decir ('La revisión dice FALTA en ' + $faltan.Count + ' cosa(s): está arriba qué hacer con cada una. Después vuelve a correr este script.') 'Yellow'
        exit 2
    }
    Decir 'Listo: el sistema está instalado. Falta el primer uso con el dueño (paso 10 de la guía): datos del negocio, la impresora,' 'Green'
    Decir 'Respaldar ahora, las cajeras, los precios, el primer conteo y el manual de uso. Ábrelo con el acceso "Chicken Lindo" del escritorio.' 'Green'
    if ($script:avisos) { exit 2 }
    exit 0
}

# Con ". instalar_todo.ps1" (las pruebas) solo se cargan las piezas
if ($MyInvocation.InvocationName -ne '.') {
    Instalar-Todo
}
