<?php headerAdmin($data); ?>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="card">
      <div class="card-body">
        <div class="pantalla-cabecera">
          <h1>Reportes</h1>
        </div>

        <!-- Arqueo de cada caja: la que sigue abierta sale como parcial -->
        <h2 class="pantalla-seccion">Arqueos de caja</h2>
        <?php if (empty($data['cajas'])) { ?>
          <p class="text-muted">Todavía no hay cajas.</p>
        <?php } else { ?>
          <div class="table-responsive mb-4">
            <table class="table tabla-sistema">
              <thead>
                <tr>
                  <th>N.º</th>
                  <th>Abrió</th>
                  <th>Apertura</th>
                  <th>Cierre</th>
                  <th class="num">Vendido</th>
                  <th class="num">Diferencia</th>
                  <th class="acciones"><span class="sr-only">Arqueo</span></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($data['cajas'] as $caja) {
                  $abierta = $caja['estado'] !== 'cerrada';
                  $diferencia = (float) $caja['diferencia']; ?>
                  <tr>
                    <td class="corto"><span class="codigo"><?= sprintf('%06d', $caja['id_caja']); ?></span></td>
                    <td><?= escapar($caja['abrio'] ?? '-'); ?></td>
                    <td class="corto"><?= formatoFecha($caja['fecha_apertura']); ?></td>
                    <td class="corto"><?= $abierta ? '<span class="estado activo">Abierta</span>' : formatoFecha($caja['fecha_cierre']); ?></td>
                    <td class="num"><?= formatoBs($caja['vendido']); ?></td>
                    <td class="num">
                      <?php if ($abierta) { ?>
                        —
                      <?php } else { ?>
                        <span class="<?= $diferencia < 0 ? 'text-danger' : ($diferencia > 0 ? 'text-warning' : 'text-success'); ?>"><?= $diferencia == 0 ? 'Cuadra' : ($diferencia < 0 ? 'Faltan ' : 'Sobran ') . formatoBs(abs($diferencia)); ?></span>
                        <?php if ((int) $caja['es_anomalia'] === 1) { ?><span class="estado alerta ml-2">Revisar</span><?php } ?>
                      <?php } ?>
                    </td>
                    <td class="acciones">
                      <a class="btn-fila" href="<?= base_url(); ?>/Reportes/arqueoCaja/<?= (int) $caja['id_caja']; ?>" target="_blank" rel="noopener">
                        <i class="mdi mdi-file-pdf" aria-hidden="true"></i><?= $abierta ? 'Ver parcial' : 'Ver arqueo'; ?>
                      </a>
                    </td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        <?php } ?>

        <!-- Ventas entre dos fechas, en PDF -->
        <h2 class="pantalla-seccion">Ventas por fechas</h2>
        <form action="<?= base_url(); ?>/Reportes/reporteArqueoMensual" method="POST" target="_blank" class="rango-fechas">
          <input type="hidden" name="csrf_token" value="<?= csrfToken(); ?>">
          <label for="rp-desde">Desde</label>
          <input type="date" name="fechaInicio" id="rp-desde" class="form-control" required>
          <label for="rp-hasta">Hasta</label>
          <input type="date" name="fechaFin" id="rp-hasta" class="form-control" required>
          <button type="submit" class="btn btn-primary">
            <i class="mdi mdi-file-pdf" aria-hidden="true"></i> Generar PDF
          </button>
        </form>
      </div>
    </div>
  </div>
  <!-- content-wrapper ends -->

  <!-- Footer -->
  <footer class="footer">
    <div class="d-sm-flex justify-content-center justify-content-sm-between">
      <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
    </div>
  </footer>
  <!-- partial -->
</div>
<!-- main-panel ends -->

<?php footerAdmin($data); ?>
