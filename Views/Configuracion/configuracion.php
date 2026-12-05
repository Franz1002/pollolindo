<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <form id="formConfiguracion" autocomplete="off" novalidate>
              <div class="pantalla-cabecera">
                <h1>Configuración</h1>
                <button type="submit" class="btn-primario" id="btnGuardarConfiguracion">
                  <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar cambios
                </button>
              </div>

              <?php if ($data['problema_hora'] !== '') { ?>
                <!-- Sin internet, nadie corrige la hora de la PC: si está mal, las ventas quedan con otra fecha -->
                <p class="aviso-pantalla" id="hora" role="alert">
                  <i class="mdi mdi-clock-alert-outline" aria-hidden="true"></i>
                  <span><?= escapar($data['problema_hora']); ?></span>
                </p>
              <?php } ?>

              <div class="row">
                <div class="col-lg-6">
                  <fieldset class="seccion-formulario">
                    <legend class="pantalla-seccion">Ventas y caja</legend>
                    <div class="form-group">
                      <label for="numero_mesas">Cantidad de mesas</label>
                      <input type="number" id="numero_mesas" name="numero_mesas"
                        min="1" max="<?= (int) $data['max_mesas']; ?>" step="1"
                        value="<?= (int) $data['numero_mesas']; ?>" required class="form-control campo-corto">
                      <small class="text-muted">
                        Son los botones de mesa que aparecen en Vender (del 1 hasta este número).
                        Máximo <?= (int) $data['max_mesas']; ?>.
                      </small>
                    </div>

                    <div class="form-group">
                      <label for="tolerancia_caja">Tolerancia de la caja (Bs)</label>
                      <input type="text" inputmode="decimal" id="tolerancia_caja" name="tolerancia_caja" maxlength="7"
                        value="<?= escapar($data['tolerancia_caja']); ?>" required class="form-control campo-corto campo-precio">
                      <small class="text-muted">
                        Si al cerrar la caja falta o sobra más que esto, el cierre queda marcado para revisar.
                      </small>
                    </div>
                  </fieldset>

                  <fieldset class="seccion-formulario">
                    <legend class="pantalla-seccion">Pollo</legend>
                    <div class="form-group">
                      <label for="pollo_dias_pedido">Días que tarda en llegar el pollo pedido</label>
                      <input type="number" id="pollo_dias_pedido" name="pollo_dias_pedido"
                        min="1" max="<?= (int) $data['max_dias_pedido']; ?>" step="1"
                        value="<?= (int) $data['dias_pedido']; ?>" required class="form-control campo-corto">
                      <small class="text-muted">
                        Con el pronóstico, Inicio avisa que hay que pedir pollo con esta anticipación. Máximo <?= (int) $data['max_dias_pedido']; ?>.
                      </small>
                    </div>
                  </fieldset>

                  <fieldset class="seccion-formulario" id="impresora-tickets">
                    <legend class="pantalla-seccion">Impresora de tickets</legend>
                    <div class="form-group">
                      <label for="impresora">Imprimir los tickets en</label>
                      <div class="fila-impresora">
                        <!-- Mientras llega la lista de Windows, solo está la que se usa hoy -->
                        <select id="impresora" name="impresora" class="form-control">
                          <option value="<?= escapar($data['impresora']); ?>" selected><?= $data['impresora'] !== '' ? escapar($data['impresora']) : 'Ninguna (no se imprime)'; ?></option>
                        </select>
                        <button type="button" class="btn btn-secondary" id="btnProbarImpresora">
                          <i class="mdi mdi-printer" aria-hidden="true"></i> Probar
                        </button>
                      </div>
                      <p class="estado-impresora" id="estadoImpresora" role="status">Buscando las impresoras de Windows…</p>
                      <div class="acciones-impresora">
                        <button type="button" class="btn-fila quitar" id="btnVaciarCola" hidden>
                          <i class="mdi mdi-close-circle-outline" aria-hidden="true"></i> <span>Cancelar los papeles en espera</span>
                        </button>
                        <button type="button" class="btn-fila" id="btnBuscarImpresoras">
                          <i class="mdi mdi-refresh" aria-hidden="true"></i> Buscar otra vez
                        </button>
                      </div>
                      <small class="text-muted">
                        Solo se pueden elegir las impresoras compartidas en Windows: el sistema imprime por ahí.
                        "Probar" imprime una hoja corta con la impresora elegida, aunque todavía no la guardes.
                      </small>
                    </div>
                  </fieldset>
                </div>

                <div class="col-lg-6">
                  <fieldset class="seccion-formulario">
                    <legend class="pantalla-seccion">Datos del negocio</legend>
                    <p class="nota-seccion">Salen en el ticket del cliente y arriba de los PDF (arqueo y ventas).</p>
                    <div class="form-group">
                      <label for="negocio_sucursal">Sucursal <span class="opcional">(opcional)</span></label>
                      <input type="text" id="negocio_sucursal" name="negocio_sucursal" maxlength="<?= (int) $data['largos']['negocio_sucursal']; ?>"
                        value="<?= escapar($data['negocio']['sucursal']); ?>" class="form-control" placeholder="Por ejemplo, Sucursal Central">
                    </div>
                    <div class="form-group">
                      <label for="negocio_direccion">Dirección <span class="opcional">(opcional)</span></label>
                      <input type="text" id="negocio_direccion" name="negocio_direccion" maxlength="<?= (int) $data['largos']['negocio_direccion']; ?>"
                        value="<?= escapar($data['negocio']['direccion']); ?>" class="form-control">
                      <small class="text-muted">Va al pie del ticket del cliente.</small>
                    </div>
                    <div class="form-group">
                      <label for="negocio_telefono">Teléfono para pedidos <span class="opcional">(opcional)</span></label>
                      <input type="text" inputmode="tel" id="negocio_telefono" name="negocio_telefono" maxlength="<?= (int) $data['largos']['negocio_telefono']; ?>"
                        value="<?= escapar($data['negocio']['telefono']); ?>" class="form-control campo-telefono">
                      <small class="text-muted">En el ticket sale como "Pedidos: …".</small>
                    </div>
                  </fieldset>
                </div>
              </div>
            </form>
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
