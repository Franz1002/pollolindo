<?php headerAdmin($data); ?>

<div class="main-panel">
  <div class="content-wrapper vn-contenido">

    <div class="vn-layout" id="vn-layout" data-usuario="<?= (int) $data['usuario_id']; ?>">

      <!-- Productos -->
      <section class="vn-productos" aria-label="Productos">
        <div class="vn-buscador">
          <input type="search" class="vn-campo" id="vn-buscar" placeholder="Buscar producto" aria-keyshortcuts="F2" autocomplete="off">
          <kbd class="vn-tecla" aria-hidden="true">F2</kbd>
        </div>
        <div class="vn-categorias" id="vn-categorias"></div>
        <div class="vn-grilla" id="vn-grilla">
          <p class="vn-vacio">Cargando productos…</p>
        </div>
      </section>

      <!-- Pedido y cobro -->
      <aside class="vn-pedido" aria-label="Pedido">
        <!-- Las dos mitades del pedido (armarlo y cobrarlo): en una tablet parada van una al lado de la otra -->
        <div class="vn-arma">
        <div class="vn-titulo">
          <h2>Pedido <span class="vn-contador" id="vn-contador" aria-hidden="true"></span></h2>
          <div class="vn-titulo-enlaces">
            <button type="button" class="vn-enlace" id="vn-reimprimir" title="Vuelve a imprimir el ticket o la comanda de la última venta">Reimprimir último</button>
            <button type="button" class="vn-enlace" id="vn-vaciar">Vaciar (Esc)</button>
          </div>
        </div>

        <div class="vn-resultado vn-oculto" id="vn-resultado" role="status"></div>

        <!-- Un clic: "Para llevar" o el número de mesa -->
        <div class="vn-mesas" id="vn-mesas" aria-label="Para llevar o número de mesa"></div>

        <ul class="vn-lineas" id="vn-lineas">
          <li class="vn-vacio">Elige productos de la izquierda.</li>
        </ul>

        <input type="text" class="vn-campo" id="vn-nota" maxlength="120" placeholder="Nota para cocina (opcional)" autocomplete="off">
        </div>

        <div class="vn-cobra">
        <div>
          <div class="vn-fila vn-oculto" id="vn-fila-subtotal"><span>Subtotal</span><b id="vn-subtotal">0.00</b></div>
          <div class="vn-fila vn-oculto" id="vn-fila-descuento">
            <span>Descuento (%) <input type="text" inputmode="decimal" class="vn-campo vn-campo-descuento" id="vn-descuento" value="" aria-label="Porcentaje de descuento"></span>
            <b id="vn-descuento-monto">-0.00</b>
          </div>
          <div class="vn-fila vn-total"><span>Total</span><b><span id="vn-total">0.00</span> Bs</b></div>
          <button type="button" class="vn-enlace" id="vn-ver-descuento">Agregar descuento</button>
        </div>

        <div class="vn-segmento tres" id="vn-metodo">
          <button type="button" class="vn-opcion activo" data-metodo="efectivo">Efectivo</button>
          <button type="button" class="vn-opcion" data-metodo="qr">QR</button>
          <button type="button" class="vn-opcion" data-metodo="mixto">Mixto</button>
        </div>

        <div class="vn-par" id="vn-bloque-efectivo">
          <div class="vn-oculto" id="vn-bloque-qr">
            <label for="vn-qr">Monto por QR</label>
            <input type="text" inputmode="decimal" class="vn-campo" id="vn-qr" autocomplete="off">
          </div>
          <div>
            <label for="vn-recibido">Efectivo recibido</label>
            <input type="text" inputmode="decimal" class="vn-campo" id="vn-recibido" autocomplete="off">
          </div>
          <div class="vn-cambio" id="vn-caja-cambio"><span id="vn-cambio-texto">Cambio</span><b><span id="vn-cambio">0.00</span> Bs</b></div>
        </div>
        <div class="vn-info vn-oculto" id="vn-info-mixto">A cobrar en efectivo: <b id="vn-en-efectivo">0.00</b> Bs</div>
        <div class="vn-info vn-oculto" id="vn-bloque-solo-qr">Todo el pedido se cobra por QR. Confirma el pago en el celular antes de cobrar.</div>

        <div class="vn-aviso vn-oculto" id="vn-aviso" role="alert"></div>

        <!-- Cobro sin respuesta: antes de dejar cobrar de nuevo se comprueba si la venta se guardó -->
        <div class="vn-duda vn-oculto" id="vn-duda" role="alert">
          <span id="vn-duda-texto"></span>
          <button type="button" class="vn-btn secundario vn-oculto" id="vn-comprobar">Comprobar otra vez</button>
        </div>

        <div class="vn-cobrar">
          <button type="button" class="vn-btn principal" id="vn-cobrar-1">Cobrar · 1 ticket<small>F8</small></button>
          <button type="button" class="vn-btn secundario" id="vn-cobrar-2">Cobrar · 2 tickets<small>F9</small></button>
        </div>
        </div>
      </aside>

    </div>

  </div>
  <!-- content-wrapper ends -->
</div>
<!-- main-panel ends -->
</div>
<!-- page-body-wrapper ends -->
</div>

<?php footerAdmin($data); ?>
