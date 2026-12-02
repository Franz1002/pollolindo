// Pantalla Vender: arma el pedido y lo envía completo al servidor en una sola petición.
// Los montos que se ven aquí son solo para mostrar: el servidor vuelve a calcular precios, total y cambio.
(function () {
  'use strict';

  const el = (id) => document.getElementById(id);
  const redondear = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
  const dinero = formatoNumero;   // forma común del dinero (comunes.js)
  // Acepta "12,5" o "12.5"; lo que no sea un número cuenta como 0
  const numero = (texto) => {
    const n = parseFloat(String(texto).replace(',', '.'));
    return isFinite(n) && n > 0 ? n : 0;
  };

  let catalogo = [];            // productos activos que entrega el servidor
  const pedido = new Map();     // id_menu -> cantidad
  const estado = {
    categoria: 'todas',
    tipo: null,                 // 'mesa' o 'llevar'
    mesa: null,
    metodo: 'efectivo',         // 'efectivo', 'qr' o 'mixto'
    conDescuento: false,
    enviando: false,            // hay un cobro en camino o sin confirmar: la pantalla está bloqueada
    clave: null,                // clave de cobro del pedido en pantalla; el pedido siguiente lleva otra
    lectura: 0,                 // número de la última lectura de la carta: una respuesta atrasada no pisa a una más nueva
    retomado: null,             // al retomar un cobro sin confirmar: qué cambió en la carta desde que se intentó cobrar
    reimprimiendo: false        // hay una reimpresión en curso (evita el doble clic)
  };

  // Cobro sin respuesta: cuánto se espera (en milisegundos) y cuántas veces se pregunta si se guardó
  const ESPERA_COBRO = 15000;
  const AVISO_TARDANZA = 1500;     // pasado este tiempo sin respuesta, la pantalla dice "Cobrando…"
  const ESPERA_COMPROBAR = 8000;
  const INTENTOS_COMPROBAR = 3;
  // El cobro en curso se anota en el navegador con este nombre hasta saber cómo terminó
  const CLAVE_PENDIENTE = 'chickenlindo_cobro_pendiente';
  const HORAS_PENDIENTE = 12;

  // ---------- Productos ----------
  // De lo que entrega el servidor a lo que usa la pantalla
  function leerCatalogo(productos) {
    return productos.map((p) => ({
      id: parseInt(p.id_menu, 10),
      nombre: p.nombre_menu,
      precio: parseFloat(p.precio_menu),
      categoriaId: String(p.categoria_id),
      categoria: p.nombre_categoria,
      // Según el inventario ya no alcanza para uno: se avisa en el producto, pero se puede vender igual
      sinStock: Number(p.sin_stock) === 1
    }));
  }

  function cargarCatalogo() {
    fetch(base_url + '/Ventas/getCatalogo')
      .then((respuesta) => respuesta.json())
      .then((datos) => {
        catalogo = leerCatalogo(datos.productos);
        pintarCategorias();
        pintarProductos();
        pintarMesas(parseInt(datos.mesas, 10) || 0);
        retomarPendiente();
      })
      .catch(() => {
        el('vn-grilla').innerHTML = '<p class="vn-vacio">No se pudieron cargar los productos. Recarga la página (F5).</p>';
      });
  }

  // Pone en pantalla una carta más nueva. El pedido queda como está, con los precios de ahora; lo que ya
  // no se vende sale. Devuelve qué cambió de lo que hay en el pedido: [{ nombre, antes, ahora }]
  function actualizarCatalogo(productos) {
    estado.lectura++;           // una lectura anterior que todavía no llegó ya no vale
    const nuevo = leerCatalogo(productos);
    const cambios = [];
    Array.from(pedido.keys()).forEach((id) => {
      const antes = catalogo.find((p) => p.id === id);
      const ahora = nuevo.find((p) => p.id === id);
      if (!ahora) pedido.delete(id);
      if (!ahora || (antes && ahora.precio !== antes.precio)) {
        cambios.push({ nombre: antes ? antes.nombre : 'Un producto', antes: antes ? antes.precio : null, ahora: ahora ? ahora.precio : null });
      }
    });
    // Si nada cambió no se vuelve a dibujar: así no se pierde un clic que esté a mitad de camino. Si solo cambió lo
    // que dice el inventario ("Sin stock"), se marca sobre los botones que ya están
    if (!cambios.length && sinMarcas(nuevo) === sinMarcas(catalogo)) {
      catalogo = nuevo;
      document.querySelectorAll('#vn-grilla .vn-prod').forEach((boton) => {
        const p = catalogo.find((x) => x.id === Number(boton.dataset.id));
        if (p) marcarStock(boton, p);
      });
      return cambios;
    }
    catalogo = nuevo;
    if (!catalogo.some((p) => p.categoriaId === estado.categoria)) estado.categoria = 'todas';
    pintarCategorias();
    pintarProductos();
    pintarPedido();
    return cambios;
  }

  // La carta sin la marca del inventario: para saber si cambió algo más que eso
  function sinMarcas(lista) {
    return JSON.stringify(lista.map((p) => Object.assign({}, p, { sinStock: undefined })));
  }

  // Según el inventario ya no queda: se dice debajo del nombre, pero se puede vender igual
  function marcarStock(boton, p) {
    boton.classList.toggle('sin-stock', p.sinStock);
    boton.title = 'Agregar ' + p.nombre + (p.sinStock ? ' (según el inventario no queda: se puede vender igual)' : '');
    let aviso = boton.querySelector('.vn-prod-aviso');
    if (p.sinStock && !aviso) {
      aviso = document.createElement('span');
      aviso.className = 'vn-prod-aviso';
      aviso.textContent = 'Sin stock';
      boton.insertBefore(aviso, boton.querySelector('.vn-prod-precio'));
    } else if (!p.sinStock && aviso) {
      aviso.remove();
    }
  }

  // Al empezar cada pedido se vuelve a leer la carta, por si cambió mientras la pantalla estaba abierta:
  // así la cajera ve el precio de ahora antes de decirle el total al cliente. Si cambió algo del pedido se
  // dice con la ventana, que no deja cobrar sin haberla visto. Si no se puede leer no pasa nada: el
  // servidor lo revisa igual al cobrar
  function refrescarCatalogo() {
    const lectura = ++estado.lectura;
    pedir(base_url + '/Ventas/getCatalogo', {}, ESPERA_COMPROBAR)
      .then((datos) => {
        // Con un cobro en camino no se toca el pedido
        if (lectura !== estado.lectura || estado.enviando) return;
        const totalAntes = calcular().total;
        const cambios = actualizarCatalogo(datos.productos);
        if (cambios.length) mostrarCambios(cambios, totalAntes, 'El pedido quedó con los precios de ahora.', true);
      })
      .catch(() => { });
  }

  function pintarCategorias() {
    const caja = el('vn-categorias');
    caja.innerHTML = '';
    const categorias = new Map();
    catalogo.forEach((p) => {
      const actual = categorias.get(p.categoriaId) || { nombre: p.categoria, total: 0 };
      actual.total++;
      categorias.set(p.categoriaId, actual);
    });
    const crear = (clave, nombre, total) => {
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'vn-chip' + (estado.categoria === clave ? ' activo' : '');
      boton.dataset.categoria = clave;
      boton.textContent = nombre;
      const cuenta = document.createElement('small');
      cuenta.textContent = total;
      boton.appendChild(cuenta);
      caja.appendChild(boton);
    };
    crear('todas', 'Todos', catalogo.length);
    categorias.forEach((c, clave) => crear(clave, c.nombre, c.total));
  }

  function productosVisibles() {
    const busqueda = el('vn-buscar').value.trim().toLowerCase();
    return catalogo.filter((p) => {
      // Al buscar se mira en todas las categorías
      if (busqueda) {
        return p.nombre.toLowerCase().includes(busqueda);
      }
      return estado.categoria === 'todas' || p.categoriaId === estado.categoria;
    });
  }

  function pintarProductos() {
    const grilla = el('vn-grilla');
    grilla.innerHTML = '';
    const visibles = productosVisibles();
    if (!visibles.length) {
      const vacio = document.createElement('p');
      vacio.className = 'vn-vacio';
      vacio.textContent = 'No hay productos que coincidan.';
      grilla.appendChild(vacio);
      return;
    }
    // En "Todos" los productos van agrupados bajo el nombre de su categoría
    const agrupar = estado.categoria === 'todas' && !el('vn-buscar').value.trim();
    let grupoActual = null;
    visibles.forEach((p) => {
      if (agrupar && p.categoriaId !== grupoActual) {
        grupoActual = p.categoriaId;
        const titulo = document.createElement('h3');
        titulo.className = 'vn-grupo';
        titulo.textContent = p.categoria;
        grilla.appendChild(titulo);
      }
      const cantidad = pedido.get(p.id) || 0;
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'vn-prod' + (cantidad ? ' en-pedido' : '');
      boton.dataset.id = p.id;
      boton.title = 'Agregar ' + p.nombre;

      const nombre = document.createElement('span');
      nombre.className = 'vn-prod-nombre';
      nombre.textContent = p.nombre;
      const precio = document.createElement('span');
      precio.className = 'vn-prod-precio';
      precio.textContent = formatoBs(p.precio);
      boton.appendChild(nombre);
      boton.appendChild(precio);
      marcarStock(boton, p);

      if (cantidad) {
        const marca = document.createElement('span');
        marca.className = 'vn-prod-cant';
        marca.textContent = cantidad;
        boton.appendChild(marca);
      }
      grilla.appendChild(boton);
    });
  }

  // ---------- Pedido ----------
  function cambiarCantidad(id, diferencia) {
    if (estado.enviando) return;
    const empieza = !pedido.size;
    const nueva = (pedido.get(id) || 0) + diferencia;
    if (nueva <= 0) {
      pedido.delete(id);
    } else {
      pedido.set(id, Math.min(nueva, 200));
    }
    // Al empezar un pedido nuevo se quita el aviso de la venta anterior
    el('vn-resultado').classList.add('vn-oculto');
    ocultarAviso();
    pintarProductos();
    pintarPedido();
    if (empieza && pedido.size) refrescarCatalogo();
  }

  function pintarPedido() {
    const lista = el('vn-lineas');
    lista.innerHTML = '';
    if (!pedido.size) {
      const vacio = document.createElement('li');
      vacio.className = 'vn-vacio';
      vacio.textContent = 'Elige productos de la izquierda.';
      lista.appendChild(vacio);
    }
    pedido.forEach((cantidad, id) => {
      const p = catalogo.find((x) => x.id === id);
      if (!p) return;
      const fila = document.createElement('li');
      fila.className = 'vn-linea';
      fila.dataset.id = id;

      const nombre = document.createElement('span');
      nombre.className = 'vn-linea-nombre';
      nombre.textContent = p.nombre;
      nombre.title = p.nombre;

      const control = document.createElement('span');
      control.className = 'vn-cant';
      control.innerHTML = '<button type="button" class="vn-mini" data-accion="menos" aria-label="Quitar uno">−</button>'
        + '<span></span>'
        + '<button type="button" class="vn-mini" data-accion="mas" aria-label="Agregar uno">+</button>';
      control.querySelector('span').textContent = cantidad;

      const importe = document.createElement('span');
      importe.className = 'vn-linea-importe';
      importe.textContent = dinero(p.precio * cantidad);

      const quitar = document.createElement('button');
      quitar.type = 'button';
      quitar.className = 'vn-mini quitar';
      quitar.dataset.accion = 'quitar';
      quitar.setAttribute('aria-label', 'Quitar ' + p.nombre);
      quitar.textContent = '×';

      fila.appendChild(nombre);
      fila.appendChild(control);
      fila.appendChild(importe);
      fila.appendChild(quitar);
      lista.appendChild(fila);
    });
    pintarTotales();
  }

  // El total con el descuento, contado en centavos enteros: es la misma cuenta que hace el servidor, para
  // que el total que se ve y el que se cobra sean siempre el mismo
  function totalConDescuento(subtotal, descuento) {
    const centavos = Math.round(subtotal * 100);
    const queda = 10000 - Math.round(descuento * 100);
    return Math.floor((centavos * queda + 5000) / 10000) / 100;
  }

  // Calcula lo que se muestra; el servidor repite la cuenta al cobrar
  function calcular() {
    let subtotal = 0;
    pedido.forEach((cantidad, id) => {
      const p = catalogo.find((x) => x.id === id);
      if (p) subtotal += redondear(p.precio * cantidad);
    });
    subtotal = redondear(subtotal);
    const descuento = estado.conDescuento ? redondear(Math.min(numero(el('vn-descuento').value), 100)) : 0;
    const total = totalConDescuento(subtotal, descuento);

    let montoQr = 0;
    let enEfectivo = total;
    if (estado.metodo === 'qr') {
      montoQr = total;
      enEfectivo = 0;
    } else if (estado.metodo === 'mixto') {
      montoQr = redondear(Math.min(numero(el('vn-qr').value), total));
      enEfectivo = redondear(total - montoQr);
    }
    const recibido = estado.metodo === 'qr' ? 0 : redondear(numero(el('vn-recibido').value));
    return { subtotal, descuento, total, montoQr, enEfectivo, recibido, cambio: redondear(recibido - enEfectivo) };
  }

  function pintarTotales() {
    const c = calcular();
    el('vn-subtotal').textContent = dinero(c.subtotal);
    el('vn-descuento-monto').textContent = '-' + dinero(c.subtotal - c.total);
    el('vn-total').textContent = dinero(c.total);
    el('vn-en-efectivo').textContent = dinero(c.enEfectivo);

    const caja = el('vn-caja-cambio');
    const falta = c.cambio < 0 && el('vn-recibido').value.trim() !== '';
    caja.classList.toggle('falta', falta);
    el('vn-cambio-texto').textContent = falta ? 'Falta' : 'Cambio';
    el('vn-cambio').textContent = dinero(Math.abs(falta ? c.cambio : Math.max(c.cambio, 0)));
  }

  // Muestra u oculta las filas del descuento
  function verDescuento(mostrar) {
    estado.conDescuento = mostrar;
    el('vn-fila-subtotal').classList.toggle('vn-oculto', !mostrar);
    el('vn-fila-descuento').classList.toggle('vn-oculto', !mostrar);
    el('vn-ver-descuento').textContent = mostrar ? 'Quitar descuento' : 'Agregar descuento';
  }

  // ---------- Mesa o para llevar ----------
  function pintarMesas(cantidad) {
    const caja = el('vn-mesas');
    caja.innerHTML = '';
    const llevar = document.createElement('button');
    llevar.type = 'button';
    llevar.className = 'vn-mesa llevar';
    llevar.dataset.llevar = '1';
    llevar.textContent = 'Para llevar';
    caja.appendChild(llevar);
    for (let n = 1; n <= cantidad; n++) {
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'vn-mesa';
      boton.dataset.mesa = n;
      boton.textContent = n;
      caja.appendChild(boton);
    }
  }

  function elegirTipo(tipo) {
    estado.tipo = tipo;
    if (tipo !== 'mesa') estado.mesa = null;
    document.querySelectorAll('.vn-mesa').forEach((b) => {
      const activo = b.dataset.llevar ? tipo === 'llevar' : (tipo === 'mesa' && parseInt(b.dataset.mesa, 10) === estado.mesa);
      b.classList.toggle('activo', activo);
    });
    el('vn-mesas').classList.remove('vn-falta');
    ocultarAviso();
  }

  // ---------- Forma de pago ----------
  function elegirMetodo(metodo) {
    estado.metodo = metodo;
    document.querySelectorAll('#vn-metodo .vn-opcion').forEach((b) => b.classList.toggle('activo', b.dataset.metodo === metodo));
    el('vn-bloque-qr').classList.toggle('vn-oculto', metodo !== 'mixto');
    el('vn-info-mixto').classList.toggle('vn-oculto', metodo !== 'mixto');
    el('vn-bloque-efectivo').classList.toggle('vn-oculto', metodo === 'qr');
    el('vn-bloque-efectivo').classList.toggle('mixto', metodo === 'mixto');
    el('vn-bloque-solo-qr').classList.toggle('vn-oculto', metodo !== 'qr');
    ocultarAviso();
    pintarTotales();
    if (metodo === 'efectivo') el('vn-recibido').focus();
    if (metodo === 'mixto') el('vn-qr').focus();
  }

  // ---------- Avisos ----------
  function mostrarAviso(texto) {
    el('vn-aviso').textContent = texto;
    el('vn-aviso').classList.remove('vn-oculto');
  }
  function ocultarAviso() {
    el('vn-aviso').classList.add('vn-oculto');
  }

  // Aviso de un cobro sin respuesta. El botón "Comprobar otra vez" solo sale cuando el sistema no contesta
  function mostrarDuda(texto, conBoton) {
    el('vn-duda-texto').textContent = texto;
    el('vn-comprobar').classList.toggle('vn-oculto', !conBoton);
    el('vn-duda').classList.remove('vn-oculto');
    if (conBoton) el('vn-comprobar').focus();
  }
  function ocultarDuda() {
    el('vn-duda').classList.add('vn-oculto');
  }

  // yaEstaba: la venta se guardó en un envío anterior cuya respuesta no llegó
  function mostrarResultado(datos, yaEstaba) {
    const caja = el('vn-resultado');
    caja.innerHTML = '';
    const titulo = document.createElement('strong');
    titulo.textContent = 'Pedido #' + datos.numero_pedido + ' registrado';
    caja.appendChild(titulo);

    const detalle = document.createElement('div');
    if (datos.metodo_pago === 'qr') {
      detalle.textContent = 'Cobrado por QR: ' + formatoBs(datos.total);
    } else {
      detalle.textContent = 'Cambio a entregar: ';
      const cambio = document.createElement('span');
      cambio.className = 'vn-resultado-cambio';
      cambio.textContent = formatoBs(datos.cambio);
      detalle.appendChild(cambio);
    }
    caja.appendChild(detalle);

    const alerta = document.createElement('div');
    alerta.className = 'vn-resultado-alerta';
    if (yaEstaba) {
      alerta.textContent = 'Ya estaba guardada (total ' + formatoBs(datos.total) + '): no se cobró dos veces. Revisa si salió el ticket.';
    } else if (!datos.impreso) {
      alerta.textContent = 'La venta quedó guardada, pero no se pudo imprimir. Revisa la impresora.';
    }
    if (alerta.textContent) {
      // Si el papel no salió, se puede pedir otra vez desde aquí mismo
      const otraVez = document.createElement('button');
      otraVez.type = 'button';
      otraVez.className = 'vn-enlace';
      otraVez.textContent = 'Reimprimir';
      otraVez.addEventListener('click', reimprimir);
      alerta.appendChild(document.createTextNode(' '));
      alerta.appendChild(otraVez);
      caja.appendChild(alerta);
    }
    caja.classList.remove('vn-oculto');
  }

  // ---------- Cobro seguro ----------
  // Clave de cobro: 32 letras y números al azar que identifican este cobro. Si el mismo cobro
  // llega dos veces al servidor, la base de datos guarda una sola venta
  function nuevaClave() {
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  }

  // El cobro en curso se anota en el navegador hasta saber cómo terminó: si la página se
  // recarga a mitad del cobro, al volver se puede preguntar si la venta se guardó
  function anotarPendiente(envio, total) {
    // Los nombres y el total que se veían sirven para decir qué cambió en la carta, si cambió algo
    const nombres = {};
    catalogo.forEach((p) => { if (pedido.has(p.id)) nombres[p.id] = p.nombre; });
    try {
      sessionStorage.setItem(CLAVE_PENDIENTE, JSON.stringify({ usuario: el('vn-layout').dataset.usuario, momento: Date.now(), envio: envio, nombres: nombres, total: total }));
    } catch (e) { }
  }
  function leerPendiente() {
    try { return JSON.parse(sessionStorage.getItem(CLAVE_PENDIENTE)); } catch (e) { return null; }
  }
  function borrarPendiente() {
    try { sessionStorage.removeItem(CLAVE_PENDIENTE); } catch (e) { }
  }

  // Una petición que no espera para siempre: pasado el límite se corta y cuenta como "sin respuesta"
  function pedir(url, opciones, limite) {
    const corte = new AbortController();
    const reloj = setTimeout(() => corte.abort(), limite);
    return fetch(url, Object.assign({ signal: corte.signal, cache: 'no-store' }, opciones))
      .then((respuesta) => respuesta.json())
      .finally(() => clearTimeout(reloj));
  }

  // Mientras un cobro está en camino o sin confirmar no se puede cambiar el pedido ni volver a cobrar
  function bloquearPedido(bloquear) {
    estado.enviando = bloquear;
    el('vn-layout').classList.toggle('vn-bloqueado', bloquear);
    document.querySelectorAll('#vn-layout button, #vn-layout input').forEach((control) => {
      if (control.id !== 'vn-comprobar') control.disabled = bloquear;
    });
  }

  // El cobro terminó con la venta guardada: se limpia el pedido y se muestra el resultado
  function ventaConfirmada(datos, yaEstaba) {
    borrarPendiente();
    ocultarDuda();
    estado.retomado = null;
    bloquearPedido(false);
    limpiarPedido();
    mostrarResultado(datos, yaEstaba);
  }

  // El cobro terminó sin venta: el pedido queda en pantalla para corregirlo o volver a cobrar.
  // La clave no cambia: si la venta llegara a aparecer después, el servidor no la guardaría otra vez
  function cobroSinVenta(texto) {
    borrarPendiente();
    ocultarDuda();
    bloquearPedido(false);
    mostrarAviso(texto);
  }

  // La ventana que dice qué cambió en la carta de lo que hay en el pedido: el precio que se veía y el de
  // ahora, y lo mismo con el total. Mientras está abierta F8 y F9 no cobran, y solo se cierra con su botón:
  // la cajera la ve antes de poder cobrar otro total. "armando": todavía se están eligiendo productos
  function mostrarCambios(cambios, totalAntes, texto, armando) {
    const aviso = document.createElement('div');
    aviso.className = 'vn-cambios';
    const parrafo = document.createElement('p');
    parrafo.textContent = texto;
    aviso.appendChild(parrafo);
    const fila = (que, antes, ahora) => {
      const linea = document.createElement('div');
      linea.className = 'vn-cambios-fila';
      const nombre = document.createElement('span');
      nombre.textContent = que;
      const valor = document.createElement('b');
      valor.textContent = ahora === null ? 'Ya no se vende' : (typeof antes !== 'number' || antes === ahora ? '' : formatoBs(antes) + ' → ') + formatoBs(ahora);
      linea.appendChild(nombre);
      linea.appendChild(valor);
      aviso.appendChild(linea);
      return linea;
    };
    cambios.forEach((c) => fila(c.nombre, c.antes, c.ahora));
    fila('Total', totalAntes, calcular().total).classList.add('total');

    Swal.fire({
      icon: 'warning',
      title: 'Cambió la carta',
      html: aviso,
      confirmButtonText: pedido.size ? 'Revisar el pedido' : 'Aceptar',
      allowOutsideClick: false,
      allowEscapeKey: false,
      // Si aparece mientras se elige con el teclado, un Enter que era para el buscador no la cierra sin leerla
      allowEnterKey: !armando,
      focusConfirm: !armando,
      returnFocus: false,
      didClose: () => (armando || estado.metodo === 'qr' || !pedido.size ? el('vn-buscar') : el('vn-recibido')).focus()
    });
  }

  // La venta no se guardó porque la carta cambió: se dice qué cambió. El pedido ya está en pantalla con los
  // precios de ahora y para cobrar hay que volver a pedirlo
  function ventaNoGuardada(cambios, totalAntes) {
    // Con el pedido vacío no queda nada que volver a cobrar
    if (!pedido.size) ocultarAviso();
    mostrarCambios(cambios, totalAntes, 'La venta no se guardó.'
      + (estado.metodo === 'efectivo' ? '' : ' Si el cliente ya pagó por QR, arregla la diferencia con él antes de cobrar.'), false);
  }

  // El servidor no guardó la venta porque la carta cambió mientras la pantalla estaba abierta
  function cartaCambio(datos, totalAntes) {
    // El nombre lo manda el servidor; si el producto ya ni existe, se usa el que tenía la pantalla
    const cambios = datos.cambios.map((c) => ({
      nombre: c.nombre || (catalogo.find((p) => p.id === c.menu_id) || { nombre: 'Un producto' }).nombre,
      antes: c.antes,
      ahora: c.ahora
    }));
    cobroSinVenta(datos.msg);
    actualizarCatalogo(datos.productos);
    ventaNoGuardada(cambios, totalAntes);
  }

  // El cobro quedó sin respuesta: se le pregunta al servidor si la venta llegó a guardarse.
  // Mientras no haya una respuesta clara, la pantalla sigue bloqueada para no cobrar dos veces
  function comprobarCobro(intento) {
    mostrarDuda('Comprobando si la venta se guardó…', false);
    pedir(base_url + '/Ventas/getVentaPorClave/' + estado.clave, {}, ESPERA_COMPROBAR)
      .then((datos) => {
        if (!datos.status) throw new Error('respuesta sin dato');
        if (datos.guardada) {
          ventaConfirmada(datos, true);
        } else {
          cobroSinVenta('La venta no se guardó. Vuelve a cobrar.');
          // Si el cobro se retomó al recargar y la carta cambió desde entonces, se dice qué cambió
          if (estado.retomado) ventaNoGuardada(estado.retomado.cambios, estado.retomado.total);
          estado.retomado = null;
        }
      })
      .catch(() => {
        if (intento < INTENTOS_COMPROBAR) {
          setTimeout(() => comprobarCobro(intento + 1), 1500 * intento);
        } else {
          mostrarDuda('El sistema no responde. No vuelvas a cobrar todavía.', true);
        }
      });
  }

  // Vuelve a poner en pantalla un pedido ya armado (el de un cobro que quedó sin confirmar)
  function ponerPedido(envio) {
    pedido.clear();
    (envio.productos || []).forEach((p) => {
      const id = parseInt(p.menu_id, 10);
      const cantidad = parseInt(p.cantidad, 10);
      // Lo que ya no está en la carta no vuelve al pedido: no se podría ver ni quitar
      if (id > 0 && cantidad > 0 && catalogo.some((x) => x.id === id)) pedido.set(id, cantidad);
    });
    el('vn-nota').value = envio.nota || '';
    verDescuento(Number(envio.descuento) > 0);
    el('vn-descuento').value = estado.conDescuento ? envio.descuento : '';
    estado.mesa = envio.tipo_pedido === 'mesa' ? (parseInt(envio.mesa, 10) || null) : null;
    elegirTipo(envio.tipo_pedido === 'mesa' || envio.tipo_pedido === 'llevar' ? envio.tipo_pedido : null);
    elegirMetodo(envio.metodo_pago === 'qr' || envio.metodo_pago === 'mixto' ? envio.metodo_pago : 'efectivo');
    el('vn-recibido').value = Number(envio.efectivo_recibido) > 0 ? envio.efectivo_recibido : '';
    el('vn-qr').value = envio.metodo_pago === 'mixto' && Number(envio.monto_qr) > 0 ? envio.monto_qr : '';
    pintarProductos();
    pintarPedido();
  }

  // Si la página se recargó con un cobro sin confirmar, se retoma: el pedido vuelve a la pantalla
  // y se le pregunta al servidor si la venta se guardó
  function retomarPendiente() {
    const pendiente = leerPendiente();
    if (!pendiente) return;
    const envio = pendiente.envio;
    const vigente = Date.now() - (Number(pendiente.momento) || 0) < HORAS_PENDIENTE * 3600 * 1000;
    // Solo vale para el mismo usuario: cada quien consulta nada más que sus propias ventas
    if (!envio || !vigente || pendiente.usuario !== el('vn-layout').dataset.usuario || !/^[a-f0-9]{32}$/.test(envio.clave_cobro || '')) {
      borrarPendiente();
      return;
    }
    ponerPedido(envio);
    estado.clave = envio.clave_cobro;
    // Qué cambió en la carta desde que se intentó cobrar: se muestra solo si la venta no se guardó
    const cambios = (envio.productos || []).map((p) => {
      const ahora = catalogo.find((x) => x.id === p.menu_id);
      if (ahora && (typeof p.precio !== 'number' || p.precio === ahora.precio)) return null;
      return { nombre: (pendiente.nombres || {})[p.menu_id] || (ahora || { nombre: 'Un producto' }).nombre, antes: p.precio, ahora: ahora ? ahora.precio : null };
    }).filter(Boolean);
    estado.retomado = cambios.length ? { cambios: cambios, total: pendiente.total } : null;
    bloquearPedido(true);
    comprobarCobro(1);
  }

  // ---------- Reimprimir ----------
  // Vuelve a imprimir un papel de la última venta, por si la impresora falló o se acabó el papel.
  // Primero se muestra qué pedido es, para no reimprimir otro por error
  function reimprimir() {
    if (estado.enviando || estado.reimprimiendo) return;
    estado.reimprimiendo = true;
    pedir(base_url + '/Ventas/getUltimaVenta', {}, ESPERA_COMPROBAR)
      .then((venta) => {
        if (!venta.status || !venta.hay) {
          return Swal.fire({ icon: 'info', title: 'Nada que reimprimir', text: venta.msg || 'Todavía no hay ventas en esta caja.' });
        }
        let detalle = formatoBs(venta.total) + ' · ' + venta.hora;
        if (venta.tipo_pedido === 'mesa' && venta.mesa) detalle += ' · Mesa ' + venta.mesa;
        if (venta.tipo_pedido === 'llevar') detalle += ' · Para llevar';
        return Swal.fire({
          title: 'Reimprimir pedido #' + venta.numero_pedido,
          text: detalle,
          showDenyButton: true,
          showCancelButton: true,
          confirmButtonText: 'Ticket del cliente',
          denyButtonText: 'Comanda de cocina',
          cancelButtonText: 'Cancelar',
          customClass: { denyButton: 'vn-opcion-igual' }
        }).then((eleccion) => {
          if (eleccion.isConfirmed) return imprimirCopia(venta.id_venta, 'cliente');
          if (eleccion.isDenied) return imprimirCopia(venta.id_venta, 'comanda');
        });
      })
      .catch(() => Swal.fire({ icon: 'warning', title: 'Sin respuesta', text: 'El sistema no responde. Inténtalo de nuevo.' }))
      .finally(() => { estado.reimprimiendo = false; });
  }

  // Pide la copia al servidor y dice cómo terminó
  function imprimirCopia(idVenta, papel) {
    Swal.fire({ title: 'Imprimiendo…', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
    // El indicador de espera se pone ya mismo (y no al terminar de abrirse la ventana): así nunca
    // queda pegado sobre el aviso siguiente si la respuesta llega enseguida
    Swal.showLoading();
    return pedir(base_url + '/Ventas/reimprimirUltimoTicket', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id_venta: idVenta, papel: papel })
    }, ESPERA_COBRO)
      .then((datos) => {
        if (datos.status) {
          return Swal.fire({ icon: 'success', title: 'Copia enviada', timer: 1500, showConfirmButton: false });
        }
        return Swal.fire({ icon: 'warning', title: 'No se imprimió', text: datos.msg || 'Revisa la impresora.' });
      })
      .catch(() => Swal.fire({ icon: 'warning', title: 'Sin respuesta', text: 'No se sabe si la copia salió. Revisa la impresora.' }));
  }

  // ---------- Cobrar ----------
  function limpiarPedido() {
    pedido.clear();
    estado.clave = null;        // el pedido siguiente es otro cobro: lleva otra clave
    estado.tipo = null;
    estado.mesa = null;
    el('vn-nota').value = '';
    el('vn-recibido').value = '';
    el('vn-qr').value = '';
    el('vn-descuento').value = '';
    el('vn-buscar').value = '';
    verDescuento(false);
    elegirTipo(null);
    elegirMetodo('efectivo');
    pintarProductos();
    pintarPedido();
    el('vn-buscar').focus();
  }

  function cobrar(tickets) {
    if (estado.enviando) return;
    ocultarAviso();

    if (!pedido.size) {
      mostrarAviso('Agrega al menos un producto.');
      return;
    }
    const c = calcular();
    if (estado.metodo === 'mixto' && (c.montoQr <= 0 || c.montoQr >= c.total)) {
      mostrarAviso('En pago mixto, el monto por QR debe ser mayor que 0 y menor que el total.');
      el('vn-qr').focus();
      return;
    }
    if (estado.metodo !== 'qr' && c.recibido < c.enEfectivo) {
      mostrarAviso('El efectivo recibido no alcanza: faltan ' + formatoBs(c.enEfectivo - c.recibido) + '.');
      el('vn-recibido').focus();
      return;
    }

    // La clave se arma una vez por pedido: si hay que volver a cobrar el mismo pedido, viaja la misma
    if (!estado.clave) estado.clave = nuevaClave();
    const envio = {
      clave_cobro: estado.clave,
      // El precio que se está viendo: el servidor no cobra con él, solo comprueba que la carta no cambió
      productos: Array.from(pedido, ([id, cantidad]) => ({
        menu_id: id,
        cantidad: cantidad,
        precio: (catalogo.find((p) => p.id === id) || { precio: 0 }).precio
      })),
      tipo_pedido: estado.tipo,
      mesa: estado.mesa,
      nota: el('vn-nota').value.trim(),
      metodo_pago: estado.metodo,
      efectivo_recibido: c.recibido,
      monto_qr: c.montoQr,
      descuento: c.descuento,
      tickets: tickets
    };

    // Se bloquea la pantalla para que un doble clic no envíe el cobro dos veces
    bloquearPedido(true);
    anotarPendiente(envio, c.total);
    // Si el servidor tarda, se dice qué está pasando (un cobro normal responde antes y no se llega a ver)
    const tardanza = setTimeout(() => mostrarDuda('Cobrando…', false), AVISO_TARDANZA);

    pedir(base_url + '/Ventas/registrarVentaCompleta', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(envio)
    }, ESPERA_COBRO)
      .finally(() => clearTimeout(tardanza))
      .then((datos) => {
        // El servidor respondió: ya se sabe cómo terminó el cobro
        if (datos.status) {
          ventaConfirmada(datos, datos.repetida === true);
        } else if (datos.requiere_caja) {
          borrarPendiente();
          window.location = base_url + '/caja?aviso=caja_cerrada';
        } else if (datos.carta_cambio) {
          cartaCambio(datos, c.total);
        } else {
          cobroSinVenta(datos.msg || 'No se pudo registrar la venta.');
        }
      })
      // Sin respuesta (se cortó, tardó demasiado o llegó algo que no se entiende): no se sabe si la
      // venta se guardó. Antes de dejar cobrar de nuevo se le pregunta al servidor
      .catch(() => comprobarCobro(1));
  }

  function vaciar() {
    if (estado.enviando) return;
    if (!pedido.size) {
      limpiarPedido();
      return;
    }
    Swal.fire({
      title: '¿Vaciar el pedido?',
      text: 'Se quitan todos los productos elegidos.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Sí, vaciar',
      cancelButtonText: 'Seguir con el pedido'
    }).then((resultado) => {
      if (resultado.isConfirmed) limpiarPedido();
    });
  }

  // ---------- Eventos ----------
  document.addEventListener('DOMContentLoaded', function () {
    cargarCatalogo();

    el('vn-buscar').addEventListener('input', pintarProductos);
    // Enter en el buscador agrega el primer producto encontrado
    el('vn-buscar').addEventListener('keydown', function (evento) {
      if (evento.key !== 'Enter') return;
      const visibles = productosVisibles();
      if (this.value.trim() && visibles.length) {
        cambiarCantidad(visibles[0].id, 1);
        this.select();
      }
    });

    el('vn-categorias').addEventListener('click', function (evento) {
      const boton = evento.target.closest('.vn-chip');
      if (!boton) return;
      estado.categoria = boton.dataset.categoria;
      el('vn-buscar').value = '';
      pintarCategorias();
      pintarProductos();
    });

    el('vn-grilla').addEventListener('click', function (evento) {
      const boton = evento.target.closest('.vn-prod');
      if (boton) cambiarCantidad(parseInt(boton.dataset.id, 10), 1);
    });

    el('vn-lineas').addEventListener('click', function (evento) {
      const boton = evento.target.closest('[data-accion]');
      if (!boton) return;
      const id = parseInt(boton.closest('.vn-linea').dataset.id, 10);
      if (boton.dataset.accion === 'mas') cambiarCantidad(id, 1);
      if (boton.dataset.accion === 'menos') cambiarCantidad(id, -1);
      if (boton.dataset.accion === 'quitar') cambiarCantidad(id, -(pedido.get(id) || 0));
    });

    el('vn-mesas').addEventListener('click', function (evento) {
      const boton = evento.target.closest('.vn-mesa');
      if (!boton) return;
      // Mesa y "Para llevar" son opcionales: un segundo clic en el botón marcado lo desmarca
      if (boton.classList.contains('activo')) {
        estado.mesa = null;
        elegirTipo(null);
      } else if (boton.dataset.llevar) {
        elegirTipo('llevar');
      } else {
        estado.mesa = parseInt(boton.dataset.mesa, 10);
        elegirTipo('mesa');
      }
    });

    el('vn-metodo').addEventListener('click', function (evento) {
      const boton = evento.target.closest('.vn-opcion');
      if (boton) elegirMetodo(boton.dataset.metodo);
    });

    ['vn-recibido', 'vn-qr', 'vn-descuento'].forEach(function (id) {
      el(id).addEventListener('input', function () {
        ocultarAviso();
        pintarTotales();
      });
    });

    el('vn-ver-descuento').addEventListener('click', function () {
      verDescuento(!estado.conDescuento);
      if (estado.conDescuento) {
        el('vn-descuento').focus();
      } else {
        el('vn-descuento').value = '';
      }
      pintarTotales();
    });

    el('vn-vaciar').addEventListener('click', vaciar);
    el('vn-cobrar-1').addEventListener('click', function () { cobrar(1); });
    el('vn-cobrar-2').addEventListener('click', function () { cobrar(2); });
    el('vn-comprobar').addEventListener('click', function () { comprobarCobro(1); });
    el('vn-reimprimir').addEventListener('click', reimprimir);

    // Atajos de teclado: F2 buscar, F8 y F9 cobrar, Esc vaciar
    document.addEventListener('keydown', function (evento) {
      if (document.querySelector('.swal2-container')) return; // hay una ventana de confirmación abierta
      const atajo = ['F2', 'F8', 'F9', 'Escape'].includes(evento.key);
      if (estado.enviando) {
        // Con un cobro sin confirmar los atajos no hacen nada (F8 y F9 no deben cobrar otra vez)
        if (atajo) evento.preventDefault();
        return;
      }
      if (evento.key === 'F2') {
        evento.preventDefault();
        el('vn-buscar').focus();
        el('vn-buscar').select();
      } else if (evento.key === 'F8') {
        evento.preventDefault();
        cobrar(1);
      } else if (evento.key === 'F9') {
        evento.preventDefault();
        cobrar(2);
      } else if (evento.key === 'Escape') {
        evento.preventDefault();
        if (el('vn-buscar').value) {
          el('vn-buscar').value = '';
          pintarProductos();
        } else {
          vaciar();
        }
      }
    });

    el('vn-buscar').focus();
  });
})();
