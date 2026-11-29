<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="card">
      <div class="card-body">
        <!-- Cabecera de la pantalla: el título y, al lado, cuántos tickets hay y cuánto suman -->
        <div class="pantalla-cabecera">
          <h1>Tickets <span class="cuantos" id="tk-resumen"></span></h1>
        </div>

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
