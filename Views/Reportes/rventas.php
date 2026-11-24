<?php headerAdmin($data); ?>
<?php getModal('modalUsuarios', $data); ?>

<title>
  <?= $data['title']; ?>
</title>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="card">
      <div class="card-body">
        <h4 class="card-title text-center">REPORTE DE VENTAS</h4>

        <!-- Arqueo de cada caja: la que sigue abierta sale como parcial -->
        <h5 class="mb-3">Arqueos de caja</h5>
        <?php if (empty($data['cajas'])) { ?>
          <p class="text-muted">Todavía no hay cajas.</p>
        <?php } else { ?>
          <div class="table-responsive mb-4">
            <table class="table table-hover tabla-fluida">
              <thead>
                <tr>
                  <th>N.º</th>
                  <th>Abrió</th>
                  <th>Apertura</th>
                  <th>Cierre</th>
                  <th class="text-right">Vendido</th>
                  <th class="text-right">Diferencia</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($data['cajas'] as $caja) {
                  $abierta = $caja['estado'] !== 'cerrada';
                  $diferencia = (float) $caja['diferencia']; ?>
                  <tr>
                    <td><?= sprintf('%06d', $caja['id_caja']); ?></td>
                    <td><?= htmlspecialchars($caja['abrio'] ?? '-'); ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($caja['fecha_apertura'])); ?></td>
                    <td><?= $abierta ? '<span class="badge badge-outline-warning">Abierta</span>' : date('d/m/Y H:i', strtotime($caja['fecha_cierre'])); ?></td>
                    <td class="text-right">Bs <?= number_format((float) $caja['vendido'], 2); ?></td>
                    <td class="text-right">
                      <?php if ($abierta) { ?>
                        -
                      <?php } else { ?>
                        <span class="<?= $diferencia < 0 ? 'text-danger' : ($diferencia > 0 ? 'text-warning' : 'text-success'); ?>"><?= ($diferencia > 0 ? '+' : '') . number_format($diferencia, 2); ?></span>
                        <?php if ((int) $caja['es_anomalia'] === 1) { ?><span class="badge badge-outline-danger ml-1">Revisar</span><?php } ?>
                      <?php } ?>
                    </td>
                    <td class="text-right">
                      <a class="btn btn-sm btn-outline-primary" href="<?= base_url(); ?>/Reportes/arqueoCaja/<?= (int) $caja['id_caja']; ?>" target="_blank" rel="noopener">
                        <i class="mdi mdi-file-pdf"></i> <?= $abierta ? 'Ver parcial' : 'Ver arqueo'; ?>
                      </a>
                    </td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        <?php } ?>

        <div class="row">
          <div class="form-group col-md-12">
            <form action="<?php echo BASE_URL; ?>/Reportes/reporteArqueoMensual" method="POST" target="_blank" class="col-md-12">
              <input type="hidden" name="csrf_token" value="<?= csrfToken(); ?>">
              <div class="form-row form-default">
                <div class="form-group col-md-4">
                  <label class="float-label control-label" style="font-size: 17px;">Desde:</label>
                  <input type="date" name="fechaInicio" class="form-control" required>
                </div>
                <div class="form-group col-md-4">
                  <label class="float-label control-label" style="font-size: 17px;">Hasta:</label>
                  <input type="date" name="fechaFin" class="form-control" required>
                </div>
                <div class="form-group col-md-4 d-flex align-items-end">
                  <button type="submit" class="btn btn-primary">Generar Reporte Mensual</button>
                </div>
              </div>
            </form>

          </div>
        </div>




      </div>
    </div>
  </div>
  <!-- content-wrapper ends -->

  <!-- Footer -->
  <footer class="footer">
    <div class="d-sm-flex justify-content-center justify-content-sm-between">
      <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Copyright © Ariel Cori 2025</span>
    </div>
  </footer>
  <!-- partial -->
</div>
<!-- main-panel ends -->

<?php footerAdmin($data); ?>