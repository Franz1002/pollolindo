<?php headerAdmin($data); ?>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <div class="pantalla-cabecera">
              <h1>Reportes</h1>
              <!-- Las dos partes de la pantalla -->
              <div class="pestanas">
                <button type="button" class="pestana activa" data-parte="ventas" aria-pressed="true">Ventas</button>
                <button type="button" class="pestana" data-parte="arqueos" aria-pressed="false">Arqueos de caja</button>
              </div>
              <!-- El período que se ve en pantalla, en PDF -->
              <form action="<?= base_url(); ?>/Reportes/reporteArqueoMensual" method="POST" target="_blank" id="rpPdf">
                <input type="hidden" name="csrf_token" value="<?= csrfToken(); ?>">
                <input type="hidden" name="fechaInicio" id="rpPdfDesde" value="<?= escapar($data['ventas']['desde']); ?>">
                <input type="hidden" name="fechaFin" id="rpPdfHasta" value="<?= escapar($data['ventas']['hasta']); ?>">
                <button type="submit" class="btn btn-primary btn-primario">
                  <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Ver en PDF
                </button>
              </form>
            </div>

            <!-- Ventas de un período. El servidor deja aquí las de este mes y el script escribe los números;
                 al elegir otro período, el script se las pide al servidor -->
            <div id="rpVentas" data-hoy="<?= escapar($data['hoy']); ?>" data-ventas="<?= escapar(json_encode($data['ventas'])); ?>">
              <div class="periodo">
                <div class="filtros" id="rpAtajos">
                  <button type="button" class="filtro" data-periodo="hoy" aria-pressed="false">Hoy</button>
                  <button type="button" class="filtro" data-periodo="ayer" aria-pressed="false">Ayer</button>
                  <button type="button" class="filtro" data-periodo="semana" aria-pressed="false">Esta semana</button>
                  <button type="button" class="filtro" data-periodo="mes" aria-pressed="false">Este mes</button>
                  <button type="button" class="filtro" data-periodo="mes-pasado" aria-pressed="false">Mes pasado</button>
                </div>
                <div class="rango-fechas">
                  <label for="rpDesde">Desde</label>
                  <input type="date" id="rpDesde" class="form-control" value="<?= escapar($data['ventas']['desde']); ?>">
                  <label for="rpHasta">Hasta</label>
                  <input type="date" id="rpHasta" class="form-control" value="<?= escapar($data['ventas']['hasta']); ?>">
                </div>
              </div>

              <div class="datos-grandes con-principal" id="rpNumeros">
                <div class="dato-grande principal">
                  <span class="rotulo">Vendido</span>
                  <span class="numero" id="rpVendido"></span>
                  <span class="nota" id="rpDescuentos"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">Ventas</span>
                  <span class="numero" id="rpCuantas"></span>
                  <span class="nota alerta" id="rpAnuladas"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">En efectivo</span>
                  <span class="numero" id="rpEfectivo"></span>
                  <span class="nota"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">Por QR</span>
                  <span class="numero" id="rpQr"></span>
                  <span class="nota"></span>
                </div>
              </div>
            </div>

            <!-- Arqueo de cada caja: la que sigue abierta sale como parcial -->
            <div id="rpArqueos" hidden>
              <?php if (empty($data['cajas'])) { ?>
                <p class="text-muted">Todavía no hay cajas.</p>
              <?php } else { ?>
                <div class="table-responsive">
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
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- El detalle del período, por producto o por día. Cada vista tiene su tabla y sus dos botones
         para pasar a la otra: se ve una sola a la vez -->
    <div class="row" id="rpDetalle">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <div id="rpVistaProductos">
              <div class="filtros" id="rpVistasEnProductos">
                <button type="button" class="filtro activo" data-vista="productos" aria-pressed="true">Por producto</button>
                <button type="button" class="filtro" data-vista="dias" aria-pressed="false">Por día</button>
              </div>
              <table class="table tabla-sistema" id="rpTablaProductos">
                <thead>
                  <tr>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th class="num">Precio</th>
                    <th class="num">Cantidad</th>
                    <th class="num">Total</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
            <div id="rpVistaDias" hidden>
              <div class="filtros" id="rpVistasEnDias">
                <button type="button" class="filtro" data-vista="productos" aria-pressed="false">Por producto</button>
                <button type="button" class="filtro activo" data-vista="dias" aria-pressed="true">Por día</button>
              </div>
              <table class="table tabla-sistema" id="rpTablaDias">
                <thead>
                  <tr>
                    <th>Día</th>
                    <th class="num">Ventas</th>
                    <th class="num">En efectivo</th>
                    <th class="num">Por QR</th>
                    <th class="num">Vendido</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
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
