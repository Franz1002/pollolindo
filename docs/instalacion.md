# Instalar Chicken Lindo en la PC del local

Al terminar, el sistema abre en `http://localhost/pollo` solo desde esa PC, empieza con la carta y sin ventas,
se respalda solo todos los días, y Apache y MySQL arrancan solos al prender la PC.

Se instala en la misma PC del local, con internet solo para las descargas. Después, el sistema funciona sin
internet. Toma alrededor de una hora y media.

**Antes de empezar**

- Hazlo con el local cerrado: en el paso 2 la versión 1 deja de funcionar.
- Usa una cuenta de Windows con permiso de administrador (para instalar MySQL y los servicios).
- Ten a mano la sucursal, la dirección y el teléfono para pedidos (salen en el ticket), y saber cuál es la
  impresora de los tickets.

Las órdenes de esta guía se escriben en **PowerShell** (menú Inicio, escribir "PowerShell"). Donde dice "como
administrador": clic derecho sobre PowerShell (o sobre el programa) y "Ejecutar como administrador".

---

## 1. Guardar la versión 1

1. Abre phpMyAdmin de la versión 1 (`http://localhost/phpmyadmin`), elige su base, pestaña **Exportar**,
   método **Rápido**, formato **SQL** y **Continuar**.
2. Guarda el archivo **fuera** de `C:\xampp\htdocs` (por ejemplo en `D:\version1\`). Tiene ventas y datos de
   personas: nunca lo subas a GitHub ni lo dejes en una carpeta que publique Apache.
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
   git clone --branch mejoras-v2 https://github.com/Franz1002/pollolindo.git pollo
   cd pollo
   ```

   (Cuando la versión 2 pase a la rama `main`, se descarga sin `--branch mejoras-v2`. Si el repositorio es
   privado, Git pide entrar con la cuenta de GitHub.)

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

## 9. Primer uso

En el sistema, con el administrador:

1. **Configuración** → "Datos del negocio": sucursal, dirección y teléfono para pedidos; y en "Pollo", cuántos días
   tarda en llegar el pollo que se pide al proveedor (con esa anticipación avisa Inicio que hay que pedir). **Guardar**.
2. La impresora de los tickets:
   - En Windows: Configuración → **Bluetooth y dispositivos** → **Impresoras y escáneres** → la impresora →
     **Propiedades de impresora** → pestaña **Compartir** → marca **Compartir esta impresora** y ponle un
     nombre corto, por ejemplo `TICKETS` (si está gris, primero "Cambiar opciones de uso compartido").
   - En el sistema: **Configuración** → "Impresora de tickets" → elígela → **Guardar** → **Probar**. Tiene que
     salir una hoja con "Si lees esto, la impresora está lista" y las tildes bien escritas.
3. **Respaldos** → **Respaldar ahora**. Arriba tiene que decir "Al día".
4. **Usuarios**: crea a cada cajera con su cédula y una **contraseña temporal**. La primera vez que entre, el
   sistema le pide que elija la suya: así cada venta y cada cierre quedan a nombre de quien los hizo (que nadie
   use la cédula de otra persona). Conviene que haya **dos administradores** (por ejemplo, el dueño y quien
   instaló): si uno olvida su clave, el otro le pone una temporal (si hay uno solo, mira "El administrador olvidó
   su clave" en la tabla del final).
5. **Productos** y **Cambiar precios**: los precios del local.
6. **Inventario** → **Contar**: el primer conteo del pollo y de las bebidas es el punto de partida del
   inventario.

No hagas ventas de prueba: la base empieza sin ventas y así queda limpia para el primer día.

## 10. Revisión final

En PowerShell, dentro de `C:\xampp\htdocs\pollo`:

```powershell
C:\xampp\php\php.exe herramientas\comprobar_instalacion.php
```

Revisa todo lo anterior (solo mira, no cambia nada). Cada línea dice **bien**, **OJO** (conviene mirarlo) o
**FALTA** (hay que arreglarlo antes de usar el sistema), y al lado qué hacer. Al terminar la instalación
tiene que decir "todo bien", salvo "Pronóstico del pollo" mientras no esté la IA (mira "El pronóstico del
pollo", más abajo). Si los respaldos quedaron en la misma unidad que la base (por ejemplo los dos en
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
   `10_....sql`), córrela con la clave de root, en orden si son varias:

   ```powershell
   & "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p chickenlindo -e "source C:/xampp/htdocs/pollo/base de datos/migraciones/10_....sql"
   ```

   (con el nombre completo del archivo; no muestra nada si sale bien).
5. La revisión del paso 10, y en el navegador **Ctrl + F5**.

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
5. La revisión del paso 10, y abre el sistema.

## El pronóstico del pollo

Inicio dice cuántos pollos preparar cada día y cuándo pedir más, y Reportes → **Pronóstico** compara lo
pronosticado con lo vendido. Lo calcula cada mañana la IA de esta PC (el modelo Chronos-2, sin internet) con
las ventas hasta la noche anterior, desde que hay 14 días de ventas.

La IA (Python y el modelo, carpeta `ia_caja`) todavía no se instala con esta guía: llega con su paso. Mientras
tanto el sistema funciona igual: Inicio calcula para cuántos días alcanza el pollo al ritmo de los últimos 7
días, la revisión del paso 10 dice OJO en "Pronóstico del pollo" y, desde el día 15 de ventas, Inicio muestra
"Revisar el pronóstico". El cierre de caja usa la tolerancia que se pone en Configuración.

Cuando la IA esté instalada:

1. En `Config\config.local.php`, si no están dentro de `ia_caja`: dónde está el Python de la IA (`python_ia`) y
   la carpeta de los modelos (`carpeta_modelos_ia`, la que tiene adentro la carpeta `chronos-2`).
2. En PowerShell, dentro de `C:\xampp\htdocs\pollo`, con la cuenta de Windows que se usa todos los días en el
   local:

   ```powershell
   powershell -ExecutionPolicy Bypass -File herramientas\programar_pronostico.ps1
   ```

   Calcula un pronóstico de prueba y programa uno todos los días a las 06:00 (para otra hora, `-Hora 07:30`).
   Si a esa hora la PC está apagada, se calcula apenas se prenda.
3. La revisión del paso 10: en "Pronóstico del pollo" todo tiene que decir **bien**.
## Si algo falla

| Qué pasa | Qué hacer |
|---|---|
| El navegador dice que no puede abrir `localhost` | Apache está detenido: panel de XAMPP → **Start** (y revisa la casilla **Service**, paso 7). |
| "No se pudo conectar a la base de datos" | MySQL está detenido. En PowerShell como administrador: `Start-Service MySQL84`. |
| No salen los tickets | Revisa que la impresora esté prendida y con papel. En **Configuración**, **Probar**; si hay papeles esperando, cancélalos desde ahí. |
| Inicio dice "Revisar la hora de la PC" | Corrige la hora de Windows (paso 3). |
| Inicio avisa que el respaldo es viejo | La PC estaba apagada a la hora del respaldo: **Respaldos** → **Respaldar ahora**. |
| Inicio dice "Revisar el pronóstico" | **Reportes** → **Pronóstico**: la línea de arriba dice por qué no se calculó. Si la PC estuvo apagada, **Calcular ahora**. Si falta la IA, mira "El pronóstico del pollo". |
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
   instálalo en `C:\xampp`. De los componentes, alcanza con **Apache** y **PHP**.
5. Sigue desde el paso 3 de esta guía.
