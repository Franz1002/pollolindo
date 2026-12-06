// Vender: los efectos de la pantalla. Solo miran lo que dibuja functions_ventas.js y lo adornan: no cambian el
// pedido, el cobro ni las teclas. Con "menos movimiento" en el sistema operativo no se mueve nada.
(function () {
  'use strict';
  const quieto = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  // Cuánto se queda el ticket de "¡Cobrado!" si nadie toca nada
  const DURACION_COBRADO = 2300;
  const $ = (selector) => document.querySelector(selector);
  const grilla = $('#vn-grilla');
  const lista = $('#vn-lineas');
  const panel = $('.vn-pedido');
  const resultado = $('#vn-resultado');
  const total = $('#vn-total');
  const contador = $('#vn-contador');
  if (!grilla || !lista || !panel || !resultado || !total) return;

  // ---------- Tarjetas: el brillo sigue al mouse ----------
  grilla.addEventListener('pointermove', function (evento) {
    const tarjeta = evento.target.closest('.vn-prod');
    if (!tarjeta) return;
    const caja = tarjeta.getBoundingClientRect();
    tarjeta.style.setProperty('--mx', (evento.clientX - caja.left) + 'px');
    tarjeta.style.setProperty('--my', (evento.clientY - caja.top) + 'px');
  });

  // Una pieza que se anima una vez y se quita sola
  function efimero(clase, x, y, texto) {
    const pieza = document.createElement('div');
    pieza.className = clase;
    pieza.style.left = x + 'px';
    pieza.style.top = y + 'px';
    if (texto) pieza.textContent = texto;
    pieza.setAttribute('aria-hidden', 'true');
    pieza.addEventListener('animationend', () => pieza.remove());
    document.body.appendChild(pieza);
  }

  // La brasa vuela en arco: el contenedor avanza de lado y el punto sube y cae a su propio ritmo
  function volar(x, y, id) {
    const destino = lista.querySelector('.vn-linea[data-id="' + id + '"] .vn-cant') || lista;
    const marco = lista.getBoundingClientRect();
    const caja = destino.getBoundingClientRect();
    const dx = Math.min(Math.max(caja.left + caja.width / 2, marco.left + 12), marco.right - 12);
    const dy = Math.min(Math.max(caja.top + caja.height / 2, marco.top + 12), marco.bottom - 12);
    const brasa = document.createElement('div');
    brasa.className = 'vn-vuela';
    brasa.setAttribute('aria-hidden', 'true');
    brasa.style.left = x + 'px';
    brasa.style.top = y + 'px';
    const punto = document.createElement('i');
    brasa.appendChild(punto);
    document.body.appendChild(brasa);
    brasa.getBoundingClientRect();   // el punto de partida ya dibujado, para que la transición se vea
    brasa.style.transform = 'translateX(' + (dx - x) + 'px)';
    punto.style.transform = 'translateY(' + (dy - y) + 'px) scale(.6)';
    brasa.addEventListener('transitionend', function () {
      brasa.remove();
      const linea = lista.querySelector('.vn-linea[data-id="' + id + '"]');
      if (!linea) return;
      linea.classList.remove('brilla');
      void linea.offsetWidth;
      linea.classList.add('brilla');
    }, { once: true });
  }

  // Al agregar: una onda donde se tocó, "+1" que sube y la brasa que vuela hasta su línea del pedido.
  // Se mide en la captura, antes de que la pantalla vuelva a dibujar las tarjetas.
  grilla.addEventListener('click', function (evento) {
    grilla.classList.remove('entra');
    const tarjeta = evento.target.closest('.vn-prod');
    if (!tarjeta || quieto) return;
    const caja = tarjeta.getBoundingClientRect();
    // Con el teclado (Enter) no hay mouse: sale del centro de la tarjeta
    const sinMouse = !evento.detail || (evento.clientX === 0 && evento.clientY === 0);
    const x = sinMouse ? caja.left + caja.width / 2 : evento.clientX;
    const y = sinMouse ? caja.top + caja.height / 2 : evento.clientY;
    const id = tarjeta.dataset.id;
    efimero('vn-onda', x, y);
    efimero('vn-mas', x, y - 14, '+1');
    setTimeout(function () {
      const marca = grilla.querySelector('.vn-prod[data-id="' + id + '"] .vn-prod-cant');
      if (marca) marca.classList.add('pop');
      volar(x, y, id);
    }, 0);
  }, true);

  // Al cambiar de categoría las tarjetas entran en cascada
  let relojEntra = null;
  const categorias = $('#vn-categorias');
  if (categorias) {
    categorias.addEventListener('click', function (evento) {
      if (!evento.target.closest('.vn-chip') || quieto) return;
      setTimeout(function () {
        grilla.querySelectorAll('.vn-prod').forEach((tarjeta, i) => tarjeta.style.setProperty('--i', Math.min(i, 24)));
        grilla.classList.remove('entra');
        void grilla.offsetWidth;
        grilla.classList.add('entra');
        clearTimeout(relojEntra);
        relojEntra = setTimeout(() => grilla.classList.remove('entra'), 800);
      }, 0);
    }, true);
  }

  // ---------- Las líneas del pedido: la nueva entra de lado, la cantidad que cambia late y el contador ----------
  let antes = new Map();
  new MutationObserver(function () {
    const ahora = new Map();
    let piezas = 0;
    lista.querySelectorAll('.vn-linea').forEach(function (linea) {
      const numero = linea.querySelector('.vn-cant span');
      const cantidad = Number(numero ? numero.textContent : 0);
      piezas += cantidad;
      ahora.set(linea.dataset.id, cantidad);
      if (quieto) return;
      if (!antes.has(linea.dataset.id)) linea.classList.add('nueva');
      else if (antes.get(linea.dataset.id) !== cantidad && numero) numero.classList.add('cambia');
    });
    antes = ahora;
    if (contador) contador.textContent = piezas ? String(piezas) : '';
  }).observe(lista, { childList: true });

  // ---------- El total late cuando cambia ----------
  let totalAntes = total.textContent;
  new MutationObserver(function () {
    if (total.textContent === totalAntes) return;
    totalAntes = total.textContent;
    if (quieto || !(Number(total.textContent.replace(/,/g, '')) > 0)) return;
    total.classList.remove('salta');
    void total.offsetWidth;
    total.classList.add('salta');
  }).observe(total, { childList: true, characterData: true, subtree: true });

  // ---------- ¡Cobrado! ----------
  // Sale solo cuando la pantalla muestra la venta registrada, es decir, con la respuesta del servidor en la mano.
  // Si algo pide atención (no salió el papel, la venta ya estaba guardada) no hay fiesta: se lee el aviso.
  // Al pulsar Cobrar se anota lo que se ve (la mesa, el total y lo recibido): el servidor cobra eso mismo.
  let lugar = '';
  let pie = '';
  function anotarLoQueSeVe() {
    const mesa = document.querySelector('.vn-mesa.activo');
    lugar = !mesa ? '' : (mesa.classList.contains('llevar') ? 'Para llevar' : 'Mesa ' + mesa.textContent.trim());
    const metodo = document.querySelector('.vn-opcion.activo[data-metodo]');
    const campo = $('#vn-recibido');
    const recibido = campo ? Number(campo.value.replace(',', '.')) : 0;
    pie = 'Total ' + formatoBs(Number(total.textContent.replace(/,/g, '')))
      + (metodo && metodo.dataset.metodo === 'efectivo' && recibido > 0 ? ' · Recibido ' + formatoBs(recibido) : '');
  }
  ['#vn-cobrar-1', '#vn-cobrar-2'].forEach(function (selector) {
    const boton = $(selector);
    if (boton) boton.addEventListener('click', anotarLoQueSeVe, true);
  });

  let capa = null;
  let reloj = null;
  function quitarFiesta() {
    clearTimeout(reloj);
    if (!capa) return;
    const esta = capa;
    capa = null;
    esta.classList.add('sale');
    setTimeout(() => esta.remove(), 360);
  }

  function celebrar() {
    if (quieto || resultado.querySelector('.vn-resultado-alerta')) return;
    const titulo = resultado.querySelector('strong');
    const numero = ((titulo && titulo.textContent.match(/#\s*(\d+)/)) || [])[1] || '';
    const cambio = resultado.querySelector('.vn-resultado-cambio');
    let rotulo = 'Cambio a entregar';
    let monto = cambio ? cambio.textContent.trim() : '';
    if (!cambio) {
      const linea = resultado.querySelector('div');
      rotulo = 'Cobrado por QR';
      monto = linea ? linea.textContent.replace(/^[^:]*:\s*/, '') : '';
    } else if (monto === formatoBs(0)) {
      rotulo = 'Pago justo';
      monto = 'Sin cambio';
    }
    quitarFiesta();
    capa = document.createElement('div');
    capa.className = 'vn-cobrado';
    capa.setAttribute('aria-hidden', 'true');   // lo dice #vn-resultado, que ya se anuncia (role="status")
    capa.style.top = panel.scrollTop + 'px';
    capa.style.height = panel.clientHeight + 'px';
    capa.innerHTML = '<div class="vn-impresora"><div class="vn-salida"><div class="vn-ticket">'
      + '<svg class="vn-check" viewBox="0 0 52 52"><circle cx="26" cy="26" r="23"/><path d="M15 27l7 7 15-16"/></svg>'
      + '<h3>¡Cobrado!</h3><div class="num"></div><div class="sep"></div><div class="rot"></div><div class="monto"></div><div class="pie"></div>'
      + '</div></div><div class="vn-ranura"></div></div>';
    capa.querySelector('.num').textContent = 'Pedido #' + numero + (lugar ? ' · ' + lugar : '');
    capa.querySelector('.rot').textContent = rotulo;
    capa.querySelector('.monto').textContent = monto;
    capa.querySelector('.pie').textContent = pie;
    // Las chispas saltan de los dos lados de la ranura, hacia afuera y hacia arriba
    const impresora = capa.querySelector('.vn-impresora');
    for (let i = 0; i < 22; i++) {
      const chispa = document.createElement('i');
      chispa.className = 'vn-chispa';
      const izquierda = i % 2 === 0;
      const tam = (4 + Math.random() * 4).toFixed(1) + 'px';
      chispa.style.width = tam;
      chispa.style.height = tam;
      chispa.style.left = (izquierda ? 2 + Math.random() * 22 : 76 + Math.random() * 22) + '%';
      chispa.style.setProperty('--dx', ((izquierda ? -1 : 1) * (20 + Math.random() * 110)).toFixed(0) + 'px');
      chispa.style.setProperty('--dy', (-(80 + Math.random() * 230)).toFixed(0) + 'px');
      chispa.style.animationDelay = (0.25 + Math.random() * 0.35).toFixed(2) + 's';
      impresora.appendChild(chispa);
    }
    panel.appendChild(capa);
    reloj = setTimeout(quitarFiesta, DURACION_COBRADO);
  }

  let visible = !resultado.classList.contains('vn-oculto');
  new MutationObserver(function () {
    const ahora = !resultado.classList.contains('vn-oculto');
    if (ahora && !visible) celebrar();
    if (!ahora) quitarFiesta();
    visible = ahora;
  }).observe(resultado, { attributes: true, attributeFilter: ['class'] });
  // Cualquier clic o tecla la quita enseguida: la cajera nunca espera a la animación
  document.addEventListener('pointerdown', quitarFiesta, true);
  document.addEventListener('keydown', function (evento) {
    if (evento.key === 'F8' || evento.key === 'F9') anotarLoQueSeVe();
    else quitarFiesta();
  }, true);
})();
