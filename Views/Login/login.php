<!doctype html>
<html lang="es">

<head>
  <!-- Required meta tags -->
  <meta charset="utf-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="google-signin-client_id" content="YOUR_CLIENT_ID.apps.googleusercontent.com">



  <!-- Tipografías del sistema de diseño (locales, sin internet) -->
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/fonts.css'); ?>">

  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/tokens.css'); ?>">
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/login.css'); ?>">
  <!-- El sistema se puede instalar como aplicación (PWA): su manifiesto, su color y su ícono -->
  <link rel="manifest" href="<?= archivoConVersion('Assets/manifest.webmanifest'); ?>">
  <meta name="theme-color" content="#2B241F">
  <link rel="apple-touch-icon" href="<?= archivoConVersion('Assets/images/icono-192.png'); ?>">
  <link rel="icon" href="<?php echo BASE_URL; ?>/template/assets/images/favicon.png" type="image/png">

  <title>Iniciar sesión · Chicken Lindo</title>
</head>

<body>

  <div class="wrapper fadeInDown">
    <div id="formContent">
      <!-- Tabs Titles -->

      <!-- Icon -->
      <div class="fadeIn first">
        <img src="<?php echo BASE_URL; ?>/Assets/images/logoPollo2.png" id="icon" alt="Logo de Chicken Lindo" />
        <h1>Iniciar sesión</h1>
      </div>

      <!-- Login Form -->

      <form id="formLogin" name="formLogin" action="" method="post">
        <input type="hidden" name="csrf_token" value="<?= csrfToken(); ?>">
        <div class="form-group">
          <!-- Se entra con la cédula de identidad (el sistema la busca en usuario.cedula) -->
          <label for="user">Cédula de identidad</label>
          <input type="text" id="user" name="user" placeholder="Tu número de cédula" autocomplete="username">
        </div>
        <div class="form-group">
          <label for="password">Contraseña</label>
          <input type="password" id="password" class="fadeIn second" name="password" placeholder="Tu contraseña" autocomplete="current-password">
        </div>
        <!-- Si el sistema cerró la sesión, el porqué (inactividad, usuario dado de baja, contraseña cambiada) -->
        <div class="alert alert-danger text-center<?= $data['aviso'] === '' ? ' d-none' : ''; ?>" id="alerta" role="alert"><?= escapar($data['aviso']); ?></div>
        <div class="fadeIn fourth">
          <button class="button-login" type="submit" onclick="enterLogin(event);">Entrar</button>
        </div>

        <!-- Sin internet no hay correo de recuperación: la contraseña nueva la pone el administrador -->
        <div id="formFooter">
          <p>¿Olvidaste tu contraseña? Pídele al administrador que te ponga una nueva.</p>
        </div>
    </div>

    </form>

  </div>
  </div>


  <script>
    const baseUrl = "<?php echo BASE_URL; ?>";
  </script>

  <!-- funciones js (con versión: si el archivo cambia, el navegador no usa la copia vieja) -->
  <script src="<?= archivoConVersion('Assets/js/functions_login.js'); ?>"></script>
  <!-- Instalar el sistema como aplicación (PWA) -->
  <script src="<?= archivoConVersion('Assets/js/pwa.js'); ?>"></script>
</body>

</html>