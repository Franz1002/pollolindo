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
              <!-- Las tres partes de la pantalla -->
              <div class="pestanas">
                <button type="button" class="pestana activa" data-parte="ventas" aria-pressed="true">Ventas</button>
                <button type="button" class="pestana" data-parte="pollo" aria-pressed="false">Pollo</button>
                <button type="button" class="pestana" data-parte="arqueos" aria-pressed="false">Arqueos de caja</button>
              </div>
              <!-- El período que se ve en pantalla, en PDF -->
              <a class="btn btn-primary btn-primario" id="rpPdf" target="_blank" rel="noopener"
                 href="<?= base_url(); ?>/Reportes/ventasPdf?desde=<?= escapar($data['ventas']['desde']); ?>&amp;hasta=<?= escapar($data['ventas']['hasta']); ?>">
                <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Ver en PDF
              </a>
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

            <!-- El pollo y las bebidas que salieron del inventario en un período, en presas o unidades. Se piden
                 al abrir esta parte (getPollo); abre con este mes -->
            <div id="rpPollo" hidden>
              <div class="periodo">
                <div class="filtros" id="rpPolloAtajos">
                  <button type="button" class="filtro" data-periodo="hoy" aria-pressed="false">Hoy</button>
                  <button type="button" class="filtro" data-periodo="ayer" aria-pressed="false">Ayer</button>
                  <button type="button" class="filtro" data-periodo="semana" aria-pressed="false">Esta semana</button>
                  <button type="button" class="filtro" data-periodo="mes" aria-pressed="false">Este mes</button>
                  <button type="button" class="filtro" data-periodo="mes-pasado" aria-pressed="false">Mes pasado</button>
                </div>
                <div class="rango-fechas">
                  <label for="rpPolloDesde">Desde</label>
                  <input type="date" id="rpPolloDesde" class="form-control" value="<?= escapar($data['ventas']['desde']); ?>">
                  <label for="rpPolloHasta">Hasta</label>
                  <input type="date" id="rpPolloHasta" class="form-control" value="<?= escapar($data['ventas']['hasta']); ?>">
                </div>
              </div>

              <div class="datos-grandes con-principal" id="rpPolloNumeros">
                <div class="dato-grande principal">
                  <span class="rotulo">Merma</span>
                  <span class="numero" id="rpMerma"></span>
                  <span class="nota" id="rpMermaNota"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">Vendidas</span>
                  <span class="numero" id="rpPolloVendidas"></span>
                  <span class="nota" id="rpPolloVendidasNota"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">Personal</span>
                  <span class="numero" id="rpPersonal"></span>
                  <span class="nota" id="rpPersonalNota"></span>
                </div>
                <div class="dato-grande">
                  <span class="rotulo">Cortesías y otros</span>
                  <span class="numero" id="rpCortesias"></span>
                  <span class="nota" id="rpCortesiasNota"></span>
                </div>
              </div>
              <p class="frase-tabla" id="rpSinCosto" hidden></p>
            </div>

            <!-- Arqueo de cada caja: la que sigue abierta sale como parcial. La lista se pide al abrir esta parte -->
            <div id="rpArqueos" hidden>
              <table class="table tabla-sistema muchas-columnas" id="rpTablaArqueos">
                <thead>
                  <tr>
                    <th>N.º</th>
                    <th>Apertura</th>
                    <th>Cierre</th>
                    <th class="num">Vendido</th>
                    <th class="num" title="Lo que debía haber en el cajón: cambio inicial + ventas en efectivo - salidas (lo cobrado por QR no entra)">Debe haber</th>
                    <th class="num" title="Efectivo contado al cerrar">Contado</th>
                    <th class="num">Diferencia</th>
                    <th class="acciones"><span class="sr-only">Arqueo</span></th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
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

    <!-- El detalle del pollo: día por día, en presas, o cada bebida, en unidades. Se ve una sola vista a la vez -->
    <div class="row" id="rpPolloDetalle" hidden>
      <div class="col-12 grid-margin">
        <div class="card">
          <div class="card-body">
            <div id="rpVistaPolloDias">
              <div class="filtros" id="rpVistasEnPolloDias">
                <button type="button" class="filtro activo" data-vista-pollo="dias" aria-pressed="true">Pollo por día</button>
                <button type="button" class="filtro" data-vista-pollo="bebidas" aria-pressed="false">Bebidas</button>
              </div>
              <table class="table tabla-sistema muchas-columnas" id="rpTablaPolloDias">
                <thead>
                  <tr>
                    <th>Día</th>
                    <th class="num">Vendidas</th>
                    <th class="num">Personal</th>
                    <th class="num">Sobrante</th>
                    <th class="num">Daño</th>
                    <th class="num">Conteo</th>
                    <th class="num">Cortesía y otros</th>
                    <th class="num">Merma</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
              <p class="frase-tabla">En presas. La merma es el sobrante del cierre, el daño y lo que faltó en los conteos; el porcentaje, sobre todo lo que salió ese día.</p>
            </div>
            <div id="rpVistaBebidas" hidden>
              <div class="filtros" id="rpVistasEnBebidas">
                <button type="button" class="filtro" data-vista-pollo="dias" aria-pressed="false">Pollo por día</button>
                <button type="button" class="filtro activo" data-vista-pollo="bebidas" aria-pressed="true">Bebidas</button>
              </div>
              <table class="table tabla-sistema muchas-columnas" id="rpTablaBebidas">
                <thead>
                  <tr>
                    <th>Bebida</th>
                    <th class="num">Vendidas</th>
                    <th class="num">Personal</th>
                    <th class="num">Cortesía y otros</th>
                    <th class="num">Daño</th>
                    <th class="num">Conteo</th>
                    <th class="num">Merma</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
              <p class="frase-tabla">En unidades. La merma de una bebida es el daño y lo que faltó en los conteos.</p>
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
