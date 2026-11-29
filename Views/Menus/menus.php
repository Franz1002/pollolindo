<?php headerAdmin($data);
getModal('modalProductos', $data); ?>

<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row ">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <!-- Cabecera de la pantalla: título, cuántos hay y el botón principal -->
            <div class="pantalla-cabecera">
              <h1>Productos <span class="cuantos" id="cuantosProductos"></span></h1>
              <button type="button" class="btn-primario" onclick="openModalMenu();">
                <i class="mdi mdi-plus" aria-hidden="true"></i>Nuevo producto
              </button>
            </div>
            <!-- Las filas las pone el script de la pantalla con crearTabla() -->
            <table id="tableMenus" class="table tabla-sistema">
              <thead>
                <tr>
                  <th>N°</th>
                  <th>Producto</th>
                  <th>Categoría</th>
                  <th class="num">Precio</th>
                  <th>Estado</th>
                  <th class="acciones"><span class="sr-only">Acciones</span></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!-- content-wrapper ends -->
  <!-- partial:<?= base_url_template(); ?>/partials/_footer.html -->
  <footer class="footer">
    <div class="d-sm-flex justify-content-center justify-content-sm-between">
      <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
    </div>
  </footer>
  <!-- partial -->
</div>
<!-- main-panel ends -->
</div>
<!-- page-body-wrapper ends -->
</div>

<?php footerAdmin($data); ?>
