# Instalar Chicken Lindo en la PC del local

Al terminar, el sistema abre en `http://localhost/pollo` solo desde esa PC, empieza con la carta y sin ventas,
se respalda solo todos los días, la IA trabaja sola cada mañana, y Apache y MySQL arrancan solos al prender la PC.

Se instala en la misma PC del local, con internet solo para las descargas. Después, el sistema funciona sin
internet. Toma de 2 a 3 horas, con el primer uso (la IA baja alrededor de 1.2 GB).

Si el internet del local no es de fiar, lleva el **kit de instalación** (más abajo, "Instalar sin internet, con
el kit"): con él no hace falta internet en ningún paso.

**Antes de empezar**

- Hazlo con el local cerrado: en el paso 2 la versión 1 deja de funcionar.
- Usa una cuenta de Windows con permiso de administrador (para instalar MySQL y los servicios).
- Ten a mano la sucursal, la dirección y el teléfono para pedidos (salen en el ticket), y saber cuál es la
  impresora de los tickets.
- La versión 1 no se borra: si los primeros días algo impide vender, se vuelve a ella en unos minutos (mira
  "Volver a la versión 1", al final).
- Antes de ir, averigua la versión de PHP del XAMPP del local (`C:\xampp\php\php.exe -v`): si es anterior a
  8.2, el paso 2 toma media hora más (mira el anexo).
- Mira si la PC tiene una unidad D: (los respaldos van ahí; si no la tiene, en el paso 6 se elige otra carpeta).

**Instalar sin internet, con el kit**

El kit es una carpeta con todo lo que esta guía baja de internet: los instaladores (MySQL, Git, Python, Visual
C++ y XAMPP), el sistema, las librerías de la IA y su modelo. Pesa alrededor de 1 GB y son pocos archivos, así
que se puede llevar en un disco o en un celular.

1. Se arma antes de ir, en una PC que ya tiene el sistema y la IA instalados y tiene internet. Baja los
   instaladores de su página oficial a una carpeta (las direcciones están en los pasos 4, 5 y 9 y en el anexo;
   Visual C++, de <https://aka.ms/vs/17/release/vc_redist.x64.exe>) y, en la carpeta del sistema:

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\armar_kit.ps1 -Destino E:\kit-chickenlindo -Instaladores C:\Users\tu-usuario\Downloads
   ```

   Al final dice si el kit quedó completo o qué le falta. Lleva lo que está en la rama `main` (la que va al local):
   después de pasar a `main` una versión nueva, vuelve a armar solo el sistema agregando `-Partes sistema`.
2. En el local, copia la carpeta entera a la PC (por ejemplo a `C:\kit-chickenlindo`) y comprueba que llegó
   entera:

   ```powershell
   powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\comprobar_kit.ps1
   ```

   Tiene que decir "El kit está entero". Si nombra archivos que faltan o que se dañaron, vuelve a copiarlos.
3. Instala todo de una vez. En PowerShell **como administrador**, con la cuenta de Windows que se usa todos los
   días en el local:

   ```powershell
   powershell -ExecutionPolicy Bypass -File C:\kit-chickenlindo\instalar_todo.ps1
   ```

   Hace los pasos 1 a 9 y 11 de esta guía, en orden, y dice qué hace en cada uno: exporta la versión 1 (a
   `D:\version1`, o `C:\version1` si no hay D:) y le cambia el nombre a su carpeta, pone la hora de La Paz,
   detiene el MySQL de XAMPP, instala Visual C++, Git y Python sin preguntar, saca el sistema del kit, deja Apache
   solo para esta PC y como servicio, programa el respaldo, arma la historia de la versión 1 e instala la IA.
   Pregunta solo si la fecha y la hora están bien, la clave de root del MySQL de XAMPP (si tiene) y la del MySQL
   nuevo, y los datos del primer administrador; para MySQL 8.4 abre su asistente y muestra en pantalla qué
   elegir. Si un paso falla, dice por qué: se arregla y se vuelve a correr (lo que ya está hecho no se repite).
   Con `-SoloMirar` dice qué falta sin cambiar nada. Al terminar, guarda la revisión del paso 11 en la carpeta del
   kit y queda el primer uso con el dueño (paso 10).

   Si prefieres hacerlo a mano, sigue esta guía (el kit trae una copia: `guia_instalacion.md`): en los pasos 4, 5
   y 9 y en el anexo, donde dice **Con el kit**, se usa esa carpeta en vez de internet.

**El día, en orden** (unas 2 a 3 horas; marca cada paso al terminarlo; los tiempos son aproximados)

- [ ] 1. Exportar la base de la versión 1 y cambiarle el nombre a su carpeta (10 min)
- [ ] 2. XAMPP: Apache y PHP 8.2, y detener para siempre su MySQL (10 min; 40 si hay que usar el anexo)
- [ ] 3. La hora de Windows en La Paz (2 min)
- [ ] 4. MySQL 8.4 (15 min)
- [ ] 5. Descargar el sistema con Git (5 min)
- [ ] 6. Crear la base, la configuración y el administrador (5 min)
- [ ] 7. Apache solo para esta PC y como servicio (5 min)
- [ ] 8. El respaldo diario (5 min)
- [ ] 9. La IA y la historia de la versión 1 para el pronóstico (20 a 40 min: baja alrededor de 1.2 GB; con el
  kit, unos 15 min y sin bajar nada)
- [ ] 10. Primer uso, con el dueño: datos del negocio, la impresora (la regla de 48 cifras de la hoja de prueba
  tiene que entrar en un renglón), las cajeras, los precios, el primer conteo, el manual de uso y, si quieren,
  instalarlo como aplicación (30 a 60 min)
- [ ] 11. Revisión final: `comprobar_instalacion.php` sin "FALTA"; guarda lo que muestra (5 min)

Las órdenes de esta guía se escriben en **PowerShell** (menú Inicio, escribir "PowerShell"). Donde dice "como
administrador": clic derecho sobre PowerShell (o sobre el programa) y "Ejecutar como administrador".

---

## 1. Guardar la versión 1

1. Abre phpMyAdmin de la versión 1 (`http://localhost/phpmyadmin`), elige su base, pestaña **Exportar**,
   método **Rápido**, formato **SQL** y **Continuar**.
2. Guarda el archivo **fuera** de `C:\xampp\htdocs` (por ejemplo en `D:\version1\`). Tiene ventas y datos de
   personas: nunca lo subas a GitHub ni lo dejes en una carpeta que publique Apache. Guárdalo bien: con él, el
   pronóstico del pollo podrá empezar con la historia de ventas de la versión 1.
3. Si en `C:\xampp\htdocs` hay una carpeta `pollo` (la de la versión 1), cámbiale el nombre a `pollo_v1`. No la
   borres.

## 2. XAMPP: Apache y PHP

1. Revisa la versión de PHP:

   ```powershell
   C:\xampp\php\php.exe -v
   ```

   Si dice **PHP 8.2** o más nuevo, sigue. Si es más viejo (o la PC no tiene XAMPP), primero haz el
   [anexo: XAMPP nuevo](#anexo-si-el-xampp-del-local-es-viejo).
2. El MySQL de XAMPP no se usa más (usa el mismo puerto que MySQL 8.4). Abre el panel de XAMPP **como
   administrador**:
   - En la fila de **MySQL**, pulsa **Stop**.
   - Si la casilla **Service** de MySQL tiene la marca verde, púlsala para quitar el servicio.
   - En **Config** (arriba a la derecha), desmarca **MySQL** en "Autostart of modules" y guarda.

## 3. La hora de Windows

El sistema guarda cada venta con la hora de esta PC.

1. Configuración de Windows → **Hora e idioma** → **Fecha y hora**.
2. Activa **Establecer la hora automáticamente** y elige la zona **(UTC-04:00) Georgetown, La Paz, Manaus,
   San Juan**.
3. Revisa que la fecha y la hora sean las de ahora.

## 4. MySQL 8.4

1. Descarga el instalador desde <https://dev.mysql.com/downloads/mysql/8.4.html>: en "Select Version" elige la
   **8.4** más nueva, sistema **Microsoft Windows**, y descarga **Windows (x86, 64-bit), MSI Installer**
   (por ejemplo `mysql-8.4.13-winx64.msi`). Abajo, "No thanks, just start my download".
   **Con el kit:** usa `C:\kit-chickenlindo\instaladores\mysql-8.4…msi`, y antes instala
   `instaladores\VC_redist.x64.exe` (Visual C++; si dice que ya está instalado, ciérralo). Sin el kit, si el
   instalador de MySQL pide Visual C++, se baja de <https://aka.ms/vs/17/release/vc_redist.x64.exe>.
2. Instálalo con las opciones de siempre (**Typical**). Al final se abre **MySQL Configurator**:
   - **Config Type**: Development Computer.
   - **Connectivity**: TCP/IP, puerto **3306** y X Protocol 33060. **Desmarca** "Open Windows Firewall ports
     for network access".
   - **Root password**: elige una clave **solo con letras y números** (sin tildes, ñ ni signos: la consola a
     veces los manda distinto). Anótala en un lugar seguro: se usa para instalar, actualizar y volver a un
     respaldo. No crees otros usuarios aquí.
   - **Windows Service**: marcado, nombre **MySQL84**, "Start the MySQL Server at System Startup" marcado,
     **Standard System Account**.
   - Permisos de archivos: los que propone. **Sample Databases**: ninguna. **Execute** y **Finish**.
3. Que MySQL escuche solo a esta PC:
   - Abre el **Bloc de notas como administrador** → Archivo → Abrir, escribe
     `C:\ProgramData\MySQL\MySQL Server 8.4\my.ini` y ábrelo.
   - Debajo de la línea `mysqlx_port=33060` (en la parte `[mysqld]`) agrega estas dos líneas y guarda:

     ```ini
     bind-address=127.0.0.1
     mysqlx-bind-address=127.0.0.1
     ```

   - Reinicia el servicio, en PowerShell **como administrador**:

     ```powershell
     Restart-Service MySQL84
     ```

## 5. Descargar el sistema

1. Si la PC no tiene Git, instálalo desde <https://git-scm.com/download/win> con las opciones que propone, y
   abre una ventana nueva de PowerShell.
2. Descarga el sistema en `C:\xampp\htdocs\pollo`:

   ```powershell
   cd C:\xampp\htdocs
   git clone --depth 1 https://github.com/Franz1002/pollolindo.git pollo
   cd pollo
   ```

   Baja la rama `main`, que es la que va al local. Con `--depth 1` baja solo la última versión, sin la historia
   de cambios: es más rápido y a la PC del local no llega nada de las versiones anteriores. Actualizar con
   `git pull` funciona igual. (Si el repositorio es privado, Git pide entrar con la cuenta de GitHub.)

   **Con el kit:** Git se instala con `C:\kit-chickenlindo\instaladores\Git-…-64-bit.exe` y, en vez de
   `git clone`, el sistema se saca del kit:

   ```powershell
   Expand-Archive -LiteralPath C:\kit-chickenlindo\sistema\pollo.zip -DestinationPath C:\xampp\htdocs
   cd C:\xampp\htdocs\pollo
   git status
   ```

   `git status` tiene que decir que no hay nada que confirmar ("nothing to commit, working tree clean"). La
   carpeta queda igual que si se hubiera descargado con Git: más adelante se actualiza con `git pull`.

## 6. Crear la base y la configuración

En PowerShell, dentro de `C:\xampp\htdocs\pollo`:

```powershell
powershell -ExecutionPolicy Bypass -File herramientas\instalar_base.ps1
```

Pide la clave de root de MySQL (la que elegiste en el paso 4) y hace todo lo demás: la base, su propio usuario (con solo los permisos que
necesita y una clave al azar que nadie tiene que escribir), las tablas, la carta con sus precios, la carpeta
de respaldos `D:\respaldos-chickenlindo` y el archivo `Config\config.local.php`. Al final pregunta los datos del
primer administrador: con su cédula se entra al sistema. Escribe el nombre y el apellido sin tildes ni ñ (se
corrigen después en Usuarios).

- Si la PC no tiene unidad `D:`, elige otra carpeta (mejor en otro disco o partición que la base):

  ```powershell
  powershell -ExecutionPolicy Bypass -File herramientas\instalar_base.ps1 -CarpetaRespaldos C:\respaldos-chickenlindo
  ```

- Si algo falla, dice por qué y no deja nada a medias. Si esta PC ya tiene la configuración o la base ya
  tiene tablas, no toca nada.

## 7. Apache: solo para esta PC y que arranque solo

1. Con el Bloc de notas **como administrador**:
   - En `C:\xampp\apache\conf\httpd.conf`, cambia la línea `Listen 80` por `Listen 127.0.0.1:80`.
   - En `C:\xampp\apache\conf\extra\httpd-ssl.conf`, cambia `Listen 443` por `Listen 127.0.0.1:443`.
2. En el panel de XAMPP **como administrador**: si Apache está prendido, **Stop**. Pulsa la casilla
   **Service** de Apache y acepta instalar el servicio (queda con la marca verde). Después, **Start**.
3. Abre `http://localhost/pollo` en el navegador: tiene que salir la pantalla para entrar. Entra con la cédula
   y la clave del administrador.
4. Haz un acceso directo en el escritorio: clic derecho en el escritorio → Nuevo → Acceso directo, ubicación
   `http://localhost/pollo`, nombre "Chicken Lindo".

## 8. Respaldo diario

En PowerShell, dentro de `C:\xampp\htdocs\pollo`, con la cuenta de Windows que se usa todos los días en el
local:

```powershell
powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1
```

Hace un respaldo de prueba y programa uno todos los días a las 23:30. Si a esa hora la PC está apagada, se hace
apenas se prenda. Para otra hora (mejor una en que la PC sigue prendida, por ejemplo poco antes de cerrar):

```powershell
powershell -ExecutionPolicy Bypass -File herramientas\programar_respaldo.ps1 -Hora 21:45
```

Los respaldos se guardan en la misma PC: si el disco se daña, se pierden con la base. Una vez por semana, copia
la carpeta `D:\respaldos-chickenlindo` a otro lugar (tu laptop o un disco externo).

## 9. La IA: el pronóstico del pollo y la IA de la caja

La IA corre en esta PC, sin internet. Cada mañana pronostica cuánto pollo se venderá en los próximos 7 días
(Inicio dice cuánto preparar y cuándo pedir) y aprende cómo es un cierre de caja normal, para dar una segunda
opinión en cada cierre. Se instala una sola vez, con internet: baja alrededor de 1.2 GB y necesita unos 3 GB
libres en el disco.

1. Instala **Python 3.14** de 64 bits: en <https://www.python.org/downloads/windows/>, el **Windows installer
   (64-bit)** de la 3.14 más nueva, con las opciones que trae.
2. En PowerShell, dentro de `C:\xampp\htdocs\pollo`, con la misma cuenta de Windows del paso 8:

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1
   ```

   Prepara el Python de la IA con sus librerías, baja el modelo Chronos-2 (y comprueba que sea exactamente el que
   se evaluó), hace un pronóstico de prueba con ventas inventadas y programa dos tareas de Windows: el servicio de
   la IA de la caja, que arranca solo al entrar a Windows, y el pronóstico de cada mañana a las 06:00 (si a esa
   hora la PC está apagada, apenas se prenda). Según la conexión, tarda de 20 minutos a una hora. Si se corta,
   vuelve a correrlo: lo que ya está hecho no se repite.

   **Con el kit:** Python se instala con `C:\kit-chickenlindo\instaladores\python-3.14…-amd64.exe` y la orden
   lleva la carpeta del kit; no baja nada (las librerías y el modelo salen de ahí, con la misma comprobación):

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1 -Kit C:\kit-chickenlindo
   ```
3. Si la PC se prende después de las 06:00, no hace falta nada (se calcula al prenderla). Para otra hora:

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1 -Hora 07:30
   ```

4. Para que el pronóstico empiece desde el primer día, arma la historia de ventas de la versión 1 con el archivo
   que exportaste en el paso 1 (pon el nombre de tu archivo):

   ```powershell
   ia_caja\venv\Scripts\python.exe -B ia_caja\evaluacion\serie_desde_volcado.py "D:\version1\pollo.sql" --salida ia_caja\historia_version1.csv
   ```

   Dice cuántos días y presas encontró. Si se detiene porque no sabe cuántas presas lleva un producto de la
   versión 1, agrega `--presas "Nombre=N"` (0 si no lleva pollo) y vuelve a correrlo. Ese archivo se queda en esta
   PC: git no lo sube. Después, en el sistema: **Reportes** → **Pronóstico** → **Calcular ahora**; debajo tiene
   que decir "Incluye la historia de la versión 1".

Las dos tareas corren mientras esa cuenta de Windows tiene la sesión abierta. El primer pronóstico sale el primer
día con la historia de la versión 1 (punto 4) o, sin ella, cuando hay 14 días de ventas: hasta entonces Inicio
calcula para cuántos días alcanza el pollo al ritmo de los últimos 7 días. La historia se usa solo si termina a lo
más 7 días antes de la primera venta del sistema (por eso se exporta el mismo día de la instalación). La IA de la
caja empieza a opinar cuando hay 15 cierres comparados con el pronóstico (con la historia, desde la tercera semana;
sin ella, alrededor de un mes después de la primera venta): hasta entonces cada cierre se revisa con la tolerancia
que se pone en Configuración.

## 10. Primer uso

En el sistema, con el administrador:

1. **Configuración** → "Datos del negocio": sucursal, dirección y teléfono para pedidos; y en "Pollo", cuántos días
   tarda en llegar el pollo que se pide al proveedor (con esa anticipación avisa Inicio que hay que pedir). **Guardar**.
2. La impresora de los tickets:
   - En Windows: Configuración → **Bluetooth y dispositivos** → **Impresoras y escáneres** → la impresora →
     **Propiedades de impresora** → pestaña **Compartir** → marca **Compartir esta impresora** y ponle un
     nombre corto, por ejemplo `TICKETS` (si está gris, primero "Cambiar opciones de uso compartido").
   - En el sistema: **Configuración** → "Impresora de tickets" → elígela → **Guardar** → **Probar**. Tiene que
     salir una hoja con "Si lees esto, la impresora está lista" y las tildes bien escritas. La regla de 48 cifras
     (123456789012…) tiene que entrar en un solo renglón: los tickets se arman para 48 columnas. Si se parte en
     dos, la impresora usa otro ancho y hay que avisar a quien instaló el sistema.
3. **Respaldos** → **Respaldar ahora**. Arriba tiene que decir "Al día".
4. **Usuarios**: crea a cada cajera con su cédula y una **contraseña temporal**. La primera vez que entre, el
   sistema le pide que elija la suya: así cada venta y cada cierre quedan a nombre de quien los hizo (que nadie
   use la cédula de otra persona). Conviene que haya **dos administradores** (por ejemplo, el dueño y quien
   instaló): si uno olvida su clave, el otro le pone una temporal (si hay uno solo, mira "El administrador olvidó
   su clave" en la tabla del final).
5. **Productos** y **Cambiar precios**: los precios del local.
6. **Inventario** → **Contar**: el primer conteo del pollo y de las bebidas es el punto de partida del
   inventario.
7. El **Manual de uso** (clic en tu nombre, arriba a la derecha → **Manual de uso**): repásalo con cada cajera
   (la parte 1 es la suya) y, si quieren tenerlo en papel, imprímelo con Ctrl + P.
8. **Instalarlo como aplicación** (opcional): en **Chrome** o **Edge**, con el sistema abierto en
   `http://localhost/pollo`, pulsa el ícono de instalar que aparece al final de la barra de direcciones (una
   pantalla con una flecha) o, en el menú de los tres puntos, **Instalar Chicken Lindo…** (según la versión del
   navegador puede estar dentro de "Guardar y compartir" o de "Aplicaciones"). Queda "Chicken Lindo" con su
   ícono en el escritorio y se abre en su propia ventana, sin la barra del navegador. Es el mismo sistema: no
   guarda copias de nada y no usa internet; los datos siguen en esta PC. Entra siempre por `localhost` (la
   instalación vale para esa dirección). En otro equipo (una tablet) el navegador solo deja instalarlo por
   HTTPS: eso se prepara aparte, si algún día se usa uno.

No hagas ventas de prueba: la base empieza sin ventas y así queda limpia para el primer día.

## 11. Revisión final

En PowerShell, dentro de `C:\xampp\htdocs\pollo`:

```powershell
C:\xampp\php\php.exe herramientas\comprobar_instalacion.php
```

Revisa todo lo anterior (solo mira, no cambia nada). Cada línea dice **bien**, **OJO** (conviene mirarlo) o
**FALTA** (hay que arreglarlo antes de usar el sistema), y al lado qué hacer. Al terminar la instalación
tiene que decir "todo bien". Si los respaldos quedaron en la misma unidad que la base (por ejemplo los dos en
`C:`), dice OJO: ahí, la copia semanal del paso 8 es la que protege los datos.

---

## Actualizar el sistema

Cuando haya una versión nueva:

1. Que nadie venda mientras tanto (con la caja cerrada).
2. En el sistema: **Respaldos** → **Respaldar ahora**.
3. En PowerShell, dentro de `C:\xampp\htdocs\pollo`:

   ```powershell
   git pull
   ```

4. Si la versión nueva trae una migración (un archivo nuevo en `base de datos\migraciones`, por ejemplo
   `12_....sql`), córrela con la clave de root, en orden si son varias:

   ```powershell
   & "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p chickenlindo -e "source C:/xampp/htdocs/pollo/base de datos/migraciones/12_....sql"
   ```

   (con el nombre completo del archivo; no muestra nada si sale bien).
5. La IA, con la misma cuenta de Windows del paso 8:

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\instalar_ia.ps1
   ```

   Si la versión nueva no cambió las librerías ni el modelo, no baja nada; si los cambió, los baja (con
   internet). Mientras instala detiene el servicio de IA de la caja (Windows no deja cambiar sus librerías mientras
   anda); al final lo vuelve a arrancar con el código nuevo y deja el pronóstico a la misma hora que tenía. Si se
   corta a mitad de camino, vuelve a correrlo: el servicio queda detenido hasta que termine.
6. La revisión del paso 11, y en el navegador **Ctrl + F5**.

## Volver a un respaldo

Solo si la base se dañó o se borró algo que no se puede corregir desde el sistema. Se pierde todo lo que pasó
después de ese respaldo (las ventas de después también).

1. Que nadie use el sistema.
2. **Respaldos** → **Respaldar ahora** (así queda guardado también cómo estaba).
3. Elige el respaldo: están en `D:\respaldos-chickenlindo`, con la fecha y la hora en el nombre.
4. En PowerShell, con la clave de root (las barras van así, `/`):

   ```powershell
   & "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p chickenlindo -e "source D:/respaldos-chickenlindo/respaldo_chickenlindo_2026-12-20_233000.sql"
   ```

   (con el nombre del respaldo elegido).
5. La revisión del paso 11, y abre el sistema.

## Volver a la versión 1

Solo si los primeros días algo impide vender con la versión 2. Las ventas que se hagan en la versión 1 no pasan a la
versión 2. (Si se hizo el anexo del XAMPP nuevo, los pasos son otros: pregúntalos a quien instaló el sistema.)

1. En PowerShell **como administrador**:

   ```powershell
   Stop-Service MySQL84
   ```

2. En el panel de XAMPP **como administrador**: **Start** en la fila de **MySQL** (la base de la versión 1 sigue ahí).
3. En `C:\xampp\htdocs`, cambia el nombre de la carpeta `pollo` por `pollo_v2`, y el de `pollo_v1` por `pollo`.
4. Abre `http://localhost/pollo`: es la versión 1.

Para volver a la versión 2: **Stop** en el MySQL de XAMPP, `Start-Service MySQL84` (como administrador) y los
nombres de las carpetas al revés (`pollo` a `pollo_v1` y `pollo_v2` a `pollo`).

## Si algo falla

| Qué pasa | Qué hacer |
|---|---|
| `comprobar_kit.ps1` dice que el kit no está entero | Algún archivo se dañó o quedó a medio copiar (pasa al llevarlo por un celular): vuelve a copiar los archivos que nombra desde la PC donde se armó y corre la comprobación otra vez. No instales con un kit que no pasó la comprobación. |
| El navegador dice que no puede abrir `localhost` | Apache está detenido: panel de XAMPP → **Start** (y revisa la casilla **Service**, paso 7). |
| Sale una página que dice "El sistema no responde" | Es lo mismo que la fila de arriba (así lo dice el sistema instalado como aplicación): prende Apache y pulsa **Volver a intentar**. Lo que ya se guardó no se pierde. |
| "No se pudo conectar a la base de datos" | MySQL está detenido. En PowerShell como administrador: `Start-Service MySQL84`. |
| No salen los tickets | Revisa que la impresora esté prendida y con papel. En **Configuración**, **Probar**; si hay papeles esperando, cancélalos desde ahí. |
| Inicio dice "Revisar la hora de la PC" | Corrige la hora de Windows (paso 3). |
| Inicio avisa que el respaldo es viejo | La PC estaba apagada a la hora del respaldo: **Respaldos** → **Respaldar ahora**. |
| Inicio dice "Revisar el pronóstico" | **Reportes** → **Pronóstico**: la línea de arriba dice por qué no se calculó. Si la PC estuvo apagada, **Calcular ahora**. Si la IA no está instalada, haz el paso 9. |
| Inicio dice "Revisar la IA de la caja" | **Reportes** → **Arqueos de caja**: la línea de arriba de la lista dice qué pasó. Si dice que no aprendió, lo vuelve a intentar sola la mañana siguiente (reiniciar la PC no la hace aprender ese mismo día); si al otro día sigue igual, reinicia la PC. Si dice que la tarea de cada mañana no está corriendo y la PC estuvo apagada, se pone al día sola unos minutos después de prenderla. Si nada de eso alcanza, quien instaló el sistema corre en PowerShell, en la carpeta del sistema, `powershell -ExecutionPolicy Bypass -File herramientas\programar_ia_caja.ps1` (el servicio) y después `powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1` (la tarea de cada mañana: su prueba también le enseña a la IA de la caja, así aprende ese mismo día). Mientras tanto, cada cierre se revisa con la tolerancia. |
| Reportes dice que la IA de la caja "empieza a aprender cuando haya 15 cierres" y el número no sube | Un cierre cuenta solo si su caja fue la única del día y ya había pronóstico. Si Inicio dice "Caja abierta desde…", cierra esa caja: mientras esté abierta, ningún cierre se compara con el pronóstico. |
| En el Programador de tareas, el pronóstico diario dice "0x2" | Quiere decir que el pronóstico salió pero la IA de la caja no aprendió (no que falte un archivo): mira la fila de "Revisar la IA de la caja". |
| Una cajera olvidó su clave | El administrador, en **Usuarios** → **Editar**, le pone una contraseña temporal nueva. Al entrar con ella, elige la suya. |
| El administrador olvidó su clave y no hay otro | En PowerShell, en la carpeta del sistema: `..\..\php\php.exe "base de datos\instalacion\crear_admin.php"`. Escribe su cédula y una contraseña temporal; al entrar con ella, elige la suya. |
| Alguien dejó de trabajar en el local | **Usuarios** → **Dar de baja**. Ya no puede entrar y, si tenía el sistema abierto, se le cierra. Sus ventas y cierres se conservan. Si tiene una caja abierta, el sistema no lo deja: primero esa persona cierra su caja. Si ya no está, ponle una contraseña temporal nueva (así no puede entrar) y avisa a quien instaló el sistema. |
| Al entrar dice "Tu contraseña cambió" | Alguien le puso una contraseña temporal (o la cambió desde otra PC): entra con la nueva. |

---

## Anexo: si el XAMPP del local es viejo

Si `C:\xampp\php\php.exe -v` dice una versión anterior a 8.2 (o la PC no tiene XAMPP):

1. Haz antes el paso 1 (exportar la base de la versión 1).
2. En el panel de XAMPP **como administrador**: **Stop** en Apache y en MySQL, quita las marcas verdes de la
   casilla **Service** de los dos y cierra el panel con **Quit**.
3. Cámbiale el nombre a la carpeta `C:\xampp` por `C:\xampp_v1` (la versión 1 queda intacta ahí, con su base).
4. Descarga XAMPP para Windows con **PHP 8.2** desde <https://www.apachefriends.org/es/download.html> e
   instálalo en `C:\xampp`. De los componentes, alcanza con **Apache** y **PHP**. **Con el kit:** usa
   `C:\kit-chickenlindo\instaladores\xampp-windows-x64-8.2…-installer.exe`.
5. Sigue desde el paso 3 de esta guía.
