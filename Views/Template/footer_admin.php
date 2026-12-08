<script>
  const base_url = "<?= base_url(); ?>";
  const minutos_inactividad = <?= MINUTOS_INACTIVIDAD; ?>;
  const csrf_token = "<?= csrfToken(); ?>";
</script>

<!-- jQuery y DataTables vienen en un solo archivo: es el único jQuery del sistema
     y debe ir antes que sesion.js, Bootstrap y Bootstrap Select -->
<script src="<?= base_url_template(); ?>/assets/DataTables/datatables.min.js"></script>
<!-- Textos en español de las tablas (archivo local, sin internet) -->
<script src="<?= media(); ?>/js/datatables-es.js"></script>

<!-- Cierre de sesión por inactividad -->
<script src="<?= media(); ?>/js/sesion.js"></script>
<!-- SweetAlert2 (los avisos): va antes que comunes.js, que le pone los valores comunes -->
<script src="<?= base_url(); ?>/Assets/js/librerias/sweetalert2.min.js"></script>
<!-- Piezas comunes a todas las pantallas (por ejemplo, escaparHtml) -->
<script src="<?= archivoConVersion('Assets/js/comunes.js'); ?>"></script>

<!-- Popper: Bootstrap 4 lo necesita para los menús desplegables -->
<script src="<?= media(); ?>/js/popper.min.js"></script>
<!-- Bootstrap JS -->
<script src="<?= base_url(); ?>/Assets/js/librerias/bootstrap.min.js"></script>
<!-- Bootstrap Select -->
<script src="<?= base_url(); ?>/Assets/js/librerias/bootstrap-select.min.js"></script>

<!-- Menú lateral de la plantilla (abrirlo y cerrarlo) -->
<script src="<?= base_url_template(); ?>/assets/js/off-canvas.js"></script>
<script src="<?= base_url_template(); ?>/assets/js/hoverable-collapse.js"></script>

<!-- Funciones JS de la página: uno o varios scripts, en orden (Vender suma sus efectos) -->
<?php foreach (array_filter((array) ($data['page_functions_js'] ?? [])) as $scriptPagina) {
  // La fecha del archivo va en la dirección: si el script cambia, el navegador no usa la copia vieja
  $versionJs = @filemtime('Assets/js/' . $scriptPagina) ?: 1; ?>
<script src="<?= media(); ?>/js/<?= $scriptPagina; ?>?v=<?= $versionJs; ?>"></script>
<?php } ?>

<!-- Instalar el sistema como aplicación (PWA) -->
<script src="<?= archivoConVersion('Assets/js/pwa.js'); ?>"></script>

</body>

</html>
