<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <div class="pantalla-cabecera">
              <h1><?= escapar($data['title']); ?></h1>
            </div>

            <!-- Las reglas de la contraseña las revisa el servidor: si algo no sirve, lo dice debajo del campo -->
            <form id="formCuenta" class="form-cuenta" data-temporal="<?= $data['temporal'] ? '1' : '0'; ?>" novalidate>
              <?php if ($data['temporal']) { ?>
                <p class="frase-cuenta">
                  Tu contraseña es temporal: la puso el administrador. Elige una que solo sepas tú;
                  así lo que vendes y lo que cierras queda a tu nombre.
                </p>
              <?php } ?>

              <div class="form-group">
                <label for="actual"><?= $data['temporal'] ? 'Contraseña temporal' : 'Contraseña actual'; ?></label>
                <input type="password" id="actual" name="actual" class="form-control" maxlength="200"
                  autocomplete="current-password" aria-describedby="actual-error">
                <div class="invalid-feedback" role="alert" id="actual-error" data-error-de="actual"></div>
              </div>

              <div class="form-group">
                <label for="nueva">Contraseña nueva</label>
                <input type="password" id="nueva" name="nueva" class="form-control" maxlength="200"
                  autocomplete="new-password" aria-describedby="nueva-ayuda nueva-error">
                <small id="nueva-ayuda" class="text-muted">
                  Al menos <?= (int) $data['minima']; ?> caracteres. Que no sea tu cédula ni una muy usada, como 12345678.
                </small>
                <div class="invalid-feedback" role="alert" id="nueva-error" data-error-de="nueva"></div>
              </div>

              <div class="form-group">
                <label for="repetida">Repite la contraseña nueva</label>
                <input type="password" id="repetida" name="repetida" class="form-control" maxlength="200"
                  autocomplete="new-password" aria-describedby="repetida-error">
                <div class="invalid-feedback" role="alert" id="repetida-error" data-error-de="repetida"></div>
              </div>

              <label class="mostrar-claves">
                <input type="checkbox" id="mostrarClaves"> Mostrar lo que escribo
              </label>

              <div class="pantalla-acciones">
                <button type="submit" class="btn btn-primary btn-lg" id="btnGuardarClave">
                  <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                </button>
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
