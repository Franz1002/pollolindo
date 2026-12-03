<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <!-- Los datos con los que abre la pantalla; el script los dibuja -->
          <div class="card-body" id="pantallaRespaldos" data-respaldos="<?= escapar(json_encode($data['respaldos'], JSON_UNESCAPED_UNICODE)); ?>">
            <div class="pantalla-cabecera">
              <h1>Respaldos <span class="estado" id="estadoRespaldo"></span></h1>
              <button type="button" class="btn-primario" id="btnRespaldar">
                <i class="mdi mdi-database-export" aria-hidden="true"></i> Respaldar ahora
              </button>
            </div>

            <!-- Qué hay que arreglar, si algo no está bien (la carpeta, un respaldo que falló, ninguno reciente) -->
            <p class="aviso-pantalla" id="avisoRespaldo" role="alert" hidden>
              <i class="mdi mdi-alert-outline" aria-hidden="true"></i>
              <span id="avisoRespaldoTexto"></span>
            </p>

            <div class="datos-grandes">
              <div class="dato-grande" id="datoUltimo">
                <span class="rotulo">Último respaldo</span>
                <span class="numero" id="ultimoRespaldo"></span>
                <span class="nota" id="ultimoNota"></span>
              </div>
              <div class="dato-grande" id="datoAutomatico">
                <span class="rotulo">Se hace solo</span>
                <span class="numero" id="automatico"></span>
                <span class="nota" id="automaticoNota"></span>
              </div>
              <div class="dato-grande" id="datoCarpeta">
                <span class="rotulo">Dónde se guardan</span>
                <span class="numero ruta" id="carpetaRespaldos"></span>
                <span class="nota" id="carpetaNota"></span>
              </div>
            </div>

            <h2 class="pantalla-seccion">Respaldos guardados <span class="cuantos" id="cuantosRespaldos"></span></h2>
            <!-- Las filas las pone el script de la pantalla con crearTabla() -->
            <table id="tablaRespaldos" class="table tabla-sistema">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Archivo</th>
                  <th class="num">Tamaño</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
            <p class="frase-tabla" id="fraseRespaldos"></p>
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
