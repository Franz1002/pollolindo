<?php headerAdmin($data); ?>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <!-- La lista se desplaza dentro de la tarjeta: la cabecera y su botón de guardar quedan siempre a mano -->
            <div class="pantalla-cabecera">
              <h1>Cambiar precios <span class="cuantos" id="prCuantos" role="status"></span></h1>
              <div class="pantalla-acciones">
                <a class="btn btn-outline-secondary" href="<?= base_url(); ?>/menus">
                  <i class="mdi mdi-arrow-left" aria-hidden="true"></i> Productos
                </a>
                <button type="button" class="btn btn-outline-secondary" id="prDeshacer" disabled>
                  <i class="mdi mdi-undo-variant" aria-hidden="true"></i> Deshacer
                </button>
                <button type="button" class="btn btn-primary btn-primario" id="prGuardar" disabled>
                  <i class="mdi mdi-check-circle" aria-hidden="true"></i> <span id="prGuardarTexto">Guardar</span>
                </button>
              </div>
            </div>

            <!-- Los productos activos, por categoría. El servidor deja los datos y el script arma la lista -->
            <div class="precios-marco">
              <div class="precios" id="prLista" data-productos="<?= escapar(json_encode($data['productos'])); ?>"></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!-- content-wrapper ends -->
  <!-- Sin pie, como Vender: así la pantalla entra entera y solo se desplaza la lista -->
</div>
<!-- main-panel ends -->

<?php footerAdmin($data); ?>