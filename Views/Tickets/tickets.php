<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="card">
      <div class="card-body">
        <!-- Cabecera de la pantalla: el título, las dos partes y, a la derecha, lo que hay en la parte que se ve
             (va después de las pestañas: así no se mueven cuando el resumen cambia de largo) -->
        <div class="pantalla-cabecera">
          <h1>Tickets</h1>
          <div class="pestanas">
            <button type="button" class="pestana activa" data-parte="ventas" aria-pressed="true">Ventas</button>
            <button type="button" class="pestana" data-parte="salidas" aria-pressed="false">Salidas de caja</button>
          </div>
          <span class="cuantos" id="tk-resumen"></span>
        </div>

        <!-- Las ventas: una fila por ticket -->
        <div id="tk-parte-ventas">
          <!-- Fechas de la lista (por defecto, hoy): el script las pone a la derecha del buscador -->
          <div class="rango-fechas" id="tk-fechas">
            <label for="tk-desde">Desde</label>
            <input type="date" class="form-control" id="tk-desde" value="<?= $data['hoy']; ?>" max="<?= $data['hoy']; ?>">
            <label for="tk-hasta">Hasta</label>
            <input type="date" class="form-control" id="tk-hasta" value="<?= $data['hoy']; ?>" max="<?= $data['hoy']; ?>">
            <button type="button" class="filtro activo" id="tk-hoy" data-hoy="<?= $data['hoy']; ?>">Hoy</button>
          </div>
          <div class="text-danger" id="tk-aviso" role="alert"></div>

          <!-- Las filas las pone el script de la pantalla con crearTabla() -->
          <table id="tableTickets" class="table tabla-sistema">
            <thead>
              <tr>
                <th>Pedido</th>
                <th>Fecha</th>
                <th>Productos</th>
                <th>Destino</th>
                <th>Pago</th>
                <th class="num">Total</th>
                <th>Cajero</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
          <p class="text-muted small mt-3 mb-0">Una venta se anula solo mientras su caja sigue abierta. Las anuladas no suman.</p>
        </div>

        <!-- Las salidas de dinero de las cajas: el script crea la tabla la primera vez que se abre esta parte -->
        <div id="tk-parte-salidas" hidden>
          <div class="rango-fechas" id="sl-fechas">
            <label for="sl-desde">Desde</label>
            <input type="date" class="form-control" id="sl-desde" value="<?= $data['hoy']; ?>" max="<?= $data['hoy']; ?>">
            <label for="sl-hasta">Hasta</label>
            <input type="date" class="form-control" id="sl-hasta" value="<?= $data['hoy']; ?>" max="<?= $data['hoy']; ?>">
            <button type="button" class="filtro activo" id="sl-hoy" data-hoy="<?= $data['hoy']; ?>">Hoy</button>
          </div>
          <div class="text-danger" id="sl-aviso" role="alert"></div>

          <table id="tableSalidas" class="table tabla-sistema">
            <thead>
              <tr>
                <th>Fecha</th>
                <th>Para qué</th>
                <th>Caja</th>
                <th>Quién</th>
                <th class="num">Monto</th>
                <th>Estado</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
          <p class="text-muted small mt-3 mb-0">Una salida se anula solo mientras su caja sigue abierta, y solo si ese dinero no salió del cajón (por ejemplo, se anotó dos veces). Las anuladas no se restan.</p>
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
