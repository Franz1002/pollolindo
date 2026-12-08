<!DOCTYPE html>
<html lang="es">


<head>
  <!-- Required meta tags -->
  <meta charset="utf-8">

  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

  <!-- Cada pestaña muestra el nombre de su pantalla -->
  <title><?= htmlspecialchars($data['title'] ?? 'Panel', ENT_QUOTES, 'UTF-8'); ?> · Chicken Lindo</title>
  <!-- plugins:css -->
  <link rel="stylesheet" href="<?= base_url_template(); ?>/assets/vendors/mdi/css/materialdesignicons.min.css">
  <link rel="stylesheet" href="<?= base_url_template(); ?>/assets/vendors/css/vendor.bundle.base.css">


  <link href="<?= base_url_template(); ?>/assets/DataTables/datatables.min.css" rel="stylesheet">
  <link href="<?= base_url(); ?>/Assets/css/bootstrap.min.css" rel="stylesheet">

  
 <link href="<?=base_url(); ?>/Assets/css/bootstrap-select.min.css" rel="stylesheet">

  <link href="<?= base_url(); ?>/Assets/css/sweetalert2.min.css" rel="stylesheet">


  <!-- endinject -->
  <!-- Plugin css for this page -->
  <!-- End Plugin css for this page -->
  <!-- inject:css -->
  <!-- endinject -->
  <!-- Layout styles -->
  <link rel="stylesheet" href="<?= base_url_template(); ?>/assets/css/style.css">
  <!-- personalisado para ventas:css -->
  <link rel="stylesheet" href="<?= base_url_template(); ?>/assets/css/estilos.css">
  <link rel="stylesheet" href="<?= base_url_template(); ?>/assets/css/animate.min.css">
  <!-- End layout styles -->

  <!-- Sistema de diseño Chicken Lindo -->
  <!-- Tipografías locales (sin internet) -->
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/fonts.css'); ?>">
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/tokens.css'); ?>">
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/layout.css'); ?>">
  <link rel="stylesheet" href="<?= archivoConVersion('Assets/css/componentes.css'); ?>">

  <!-- El sistema se puede instalar como aplicación (PWA): su manifiesto, su color y su ícono -->
  <link rel="manifest" href="<?= archivoConVersion('Assets/manifest.webmanifest'); ?>">
  <meta name="theme-color" content="#2B241F">
  <link rel="apple-touch-icon" href="<?= archivoConVersion('Assets/images/icono-192.png'); ?>">
  <link rel="shortcut icon" href="<?= base_url_template(); ?>/assets/images/favicon.png" />
</head>

<body>
  <div class="container-scroller">
    <!-- partial:<?= base_url_template(); ?>/partials/_sidebar.html -->
    <nav class="sidebar sidebar-offcanvas" id="sidebar">
      <div class="sidebar-brand-wrapper d-none d-lg-flex align-items-center justify-content-center fixed-top">
        <a class="sidebar-brand brand-logo marca-sidebar" href="<?= base_url(); ?>/inicio"><span class="punto-brasa"></span>Chicken Lindo</a>
        <a class="sidebar-brand brand-logo-mini marca-sidebar-mini" href="<?= base_url(); ?>/inicio">CL</a>
      </div>
      <ul class="nav">
        <li class="nav-item profile">
          <div class="profile-desc">
            <div class="profile-pic">
              <div class="count-indicator">
                <img class="img-xs rounded-circle " src="<?= base_url_template(); ?>/assets/images/faces/user.png" alt="user">
                <span class="count bg-success"></span>
              </div>
              <div class="profile-name">
                <h5 style="color: whitesmoke; font-size:large" class="mb-0 font-weight-normal"><?= escapar($_SESSION['idUsuario']['nombre'] . ' ' . $_SESSION['idUsuario']['apellido']); ?></h5>
                <span style="font-size:larger;"><?= escapar($_SESSION['idUsuario']['nombre_tipo']); ?></span>
              </div>
            </div>
          </div>
        </li>
        <?php require_once("nav_admin.php"); ?>