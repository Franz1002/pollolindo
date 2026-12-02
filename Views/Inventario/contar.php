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
              <h1>Contar el inventario <span class="cuantos" id="ctCuantos" role="status"></span></h1>
              <div class="pantalla-acciones">
                <a class="btn btn-outline-secondary" href="<?= base_url(); ?>/inventario">
                  <i class="mdi mdi-arrow-left" aria-hidden="true"></i> Inventario
                </a>
                <button type="button" class="btn btn-primary btn-primario" id="ctGuardar" disabled>
                  <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar conteo
                </button>
              </div>
            </div>

            <!-- Lo que se cuenta. El servidor deja la lista y el script arma los campos. No se muestra lo que dice
                 el sistema: se escribe lo que hay (como el cierre de caja, a ciegas), y al guardar se ve la diferencia -->
            <div id="ctContar" data-articulos="<?= escapar(json_encode($data['articulos'], JSON_UNESCAPED_UNICODE)); ?>" data-ultimo="<?= (int) $data['ultimo_movimiento']; ?>">
              <p class="frase-inventario">Escribe lo que hay ahora, también las presas ya cocidas que todavía no se vendieron. Lo vacío no se cuenta. Conviene contar cuando no se está vendiendo.</p>
              <div class="precios-marco con-frase">
                <div class="conteo-pollo" id="ctPollo"></div>
                <div class="conteo" id="ctLista"></div>
              </div>
            </div>

            <!-- Después de guardar: lo que decía el sistema, lo contado y la diferencia -->
            <div id="ctResultado" hidden>
              <h2 class="pantalla-seccion">Conteo guardado</h2>
              <!-- Si mientras se contaba se vendió o salió algo de lo contado, la diferencia puede venir de ahí -->
              <p class="frase-inventario" id="ctMovidos" hidden></p>
              <table id="tablaConteo" class="table tabla-sistema">
                <thead>
                  <tr>
                    <th>Artículo</th>
                    <th class="num">Decía el sistema</th>
                    <th class="num">Contaste</th>
                    <th>Diferencia</th>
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
  <!-- Sin pie, como Cambiar precios: así la pantalla entra entera y solo se desplaza la lista -->
</div>
<!-- main-panel ends -->
</div>
<!-- page-body-wrapper ends -->
</div>

<?php footerAdmin($data); ?>
