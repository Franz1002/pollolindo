<?php headerAdmin($data);
$esAdmin = !empty($data['es_admin']);
if ($esAdmin) {
  getModal('modalInventario', $data);
}
// Lo que se puede elegir: el pollo (se anota en presas) y cada bebida (por unidad)
$opcionesArticulos = '';
foreach ($data['articulos'] as $articulo) {
  $opcionesArticulos .= '<option value="' . (int) $articulo['id'] . '" data-tipo="' . escapar($articulo['tipo']) . '">' . escapar($articulo['nombre']) . '</option>';
}
?>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body" id="inventario" data-hoy="<?= escapar($data['hoy']); ?>" data-admin="<?= $esAdmin ? '1' : '0'; ?>">
            <div class="pantalla-cabecera">
              <h1>Inventario</h1>
              <?php if ($esAdmin) { ?>
                <!-- Las partes de la pantalla: lo que hay, lo que sale sin venderse y el historial de movimientos -->
                <div class="pestanas">
                  <button type="button" class="pestana activa" data-parte="existencias" aria-pressed="true">Existencias</button>
                  <button type="button" class="pestana" data-parte="salidas" aria-pressed="false">Salidas</button>
                  <button type="button" class="pestana" data-parte="historial" aria-pressed="false">Historial</button>
                </div>
                <div class="pantalla-acciones">
                  <a class="btn btn-outline-secondary" href="<?= base_url(); ?>/inventario/contar">
                    <i class="mdi mdi-clipboard-check-outline" aria-hidden="true"></i> Contar
                  </a>
                  <button type="button" class="btn btn-primary btn-primario" onclick="abrirCompra()">
                    <i class="mdi mdi-cart-plus" aria-hidden="true"></i> Anotar compra
                  </button>
                </div>
              <?php } ?>
            </div>

            <?php if ($esAdmin) { ?>
              <!-- Lo que hay. Mientras algo no se contó ni se compró, lo que diría el sistema no es real -->
              <div id="inv-parte-existencias">
                <p class="frase-inventario" id="inv-sin-contar" hidden>Para empezar, cuenta lo que hay ahora (o anota la primera compra): desde ahí el sistema descuenta lo que se vende.</p>
                <table id="tablaExistencias" class="table tabla-sistema">
                  <thead>
                    <tr>
                      <th>Artículo</th>
                      <th class="num">Hay</th>
                      <th class="num">Mínimo</th>
                      <th class="num">Costo</th>
                      <th>Estado</th>
                      <th class="acciones"><span class="sr-only">Acciones</span></th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
            <?php } ?>

            <!-- Lo que sale sin venderse: la cajera y el dueño lo anotan (el sobrante de presas se anota al cerrar la caja) -->
            <div id="inv-parte-salidas" class="inv-salidas" <?= $esAdmin ? 'hidden' : ''; ?>>
              <form id="formSalida" class="form-salida" novalidate>
                <h2 class="pantalla-seccion">Anotar una salida</h2>
                <div class="fila-salida">
                  <div>
                    <label for="salidaArticulo">¿Qué salió?</label>
                    <select id="salidaArticulo" class="form-control"><?= $opcionesArticulos; ?></select>
                  </div>
                  <div>
                    <label for="salidaCantidad" id="salidaUnidad">¿Cuántas presas?</label>
                    <input type="text" inputmode="numeric" id="salidaCantidad" class="form-control campo-cantidad" maxlength="4" placeholder="0" autocomplete="off">
                  </div>
                </div>
                <fieldset class="motivos-salida">
                  <legend>¿Por qué?</legend>
                  <div class="fila-motivos">
                    <?php foreach ($data['motivos'] as $valor => $texto) { ?>
                      <label class="opcion-chip"><input type="radio" name="motivoSalida" value="<?= escapar($valor); ?>"><span><?= escapar($texto); ?></span></label>
                    <?php } ?>
                  </div>
                </fieldset>
                <div class="fila-detalle">
                  <label for="salidaDetalle">Detalle <span class="opcional" id="salidaDetalleOpcional">(opcional)</span></label>
                  <input type="text" id="salidaDetalle" class="form-control" maxlength="60" placeholder="Por ejemplo: se quemó" autocomplete="off">
                </div>
                <p class="texto-error" id="salidaError" role="alert"></p>
                <p class="texto-hecho" id="salidaHecha" role="status"></p>
                <div class="pantalla-acciones">
                  <!-- Solo cuando una salida no respondió: deja empezar otra -->
                  <button type="button" class="btn btn-outline-secondary" id="btnSalidaCancelar" hidden>Cancelar</button>
                  <button type="submit" class="btn btn-primary" id="btnAnotarSalida">
                    <i class="mdi mdi-check-circle" aria-hidden="true"></i> Anotar salida
                  </button>
                </div>
              </form>

              <div class="salidas-de-hoy">
                <h2 class="pantalla-seccion">Hoy <span class="cuantos" id="salidasResumen"></span></h2>
                <table id="tablaSalidas" class="table tabla-sistema">
                  <thead>
                    <tr>
                      <th>Hora</th>
                      <th>Qué salió</th>
                      <th>Por qué</th>
                      <th>Quién</th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>

            <?php if ($esAdmin) { ?>
              <!-- El historial de movimientos (kardex): compras, ventas, anulaciones, salidas y conteos -->
              <div id="inv-parte-historial" hidden>
                <!-- El artículo y las fechas (por defecto, hoy): el script los pone a la derecha del buscador -->
                <div class="rango-fechas" id="hi-filtros">
                  <label for="hi-articulo" class="sr-only">Artículo</label>
                  <select id="hi-articulo" class="form-control">
                    <option value="0">Todo</option>
                    <?= $opcionesArticulos; ?>
                  </select>
                  <label for="hi-desde">Desde</label>
                  <input type="date" class="form-control" id="hi-desde" value="<?= escapar($data['hoy']); ?>" max="<?= escapar($data['hoy']); ?>">
                  <label for="hi-hasta">Hasta</label>
                  <input type="date" class="form-control" id="hi-hasta" value="<?= escapar($data['hoy']); ?>" max="<?= escapar($data['hoy']); ?>">
                  <button type="button" class="filtro activo" id="hi-hoy" data-hoy="<?= escapar($data['hoy']); ?>">Hoy</button>
                </div>
                <div class="text-danger" id="hi-aviso" role="alert"></div>
                <table id="tablaMovimientos" class="table tabla-sistema">
                  <thead>
                    <tr>
                      <th>Fecha</th>
                      <th>Artículo</th>
                      <th>Movimiento</th>
                      <th class="num">Cantidad</th>
                      <th class="num">Quedó</th>
                      <th>Quién</th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
                <p class="text-muted small mt-3 mb-0">El historial no se borra ni se cambia: si algo quedó mal anotado, se corrige con un conteo.</p>
              </div>
            <?php } ?>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!-- content-wrapper ends -->
  <footer class="footer">
    <div class="d-sm-flex justify-content-center justify-content-sm-between">
      <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
    </div>
  </footer>
</div>
<!-- main-panel ends -->
</div>
<!-- page-body-wrapper ends -->
</div>

<?php footerAdmin($data); ?>
