<?php headerAdmin($data);
getModal('modalUsuarios', $data); ?>



<!-- partial -->
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row ">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title text-center">LISTA DE USUARIOS</h4>
            <button style="width: 30%; height:57px;  display: flex; align-items: center; justify-content: center;" type="button" class="btn btn-dark btn-lg btn-block" onclick="openModalUsuario();">
              <i class="mdi mdi-account-multiple-plus icon-md" style="margin-right: 8px;"></i>
              REGISTRAR NUEVO USUARIO
            </button>
            <br><br>
            <div class="table-responsive">
              <table id="tableUsuarios" class="table table-hover">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Nombres</th>
                    <th>Apellidos</th>
                    <th>Cédula</th>
                    <th>Email</th>
                    <th>Celular</th>
                    <th>Cargo</th>
                    <th>Estado</th>
                    <th>Opciones</th>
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