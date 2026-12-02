// Pantalla Inventario. El administrador ve tres partes: lo que hay (Existencias), lo que sale sin venderse
// (Salidas) y el historial de movimientos; la cajera, solo las salidas. El servidor trabaja en presas o
// unidades: aquí los pollos se pasan a presas (8 por pollo) y las cantidades se escriben con formatoCantidad
var tablaExistencias = null;
var tablaSalidas = null;
var tablaMovimientos = null;   // se crea la primera vez que se abre el historial
var claveSalida = null;        // la clave de la salida que se está anotando: si hay que reenviarla, viaja la misma
var claveCompra = null;        // lo mismo con la compra
var compraSinRespuesta = false;  // se guardó y no llegó la respuesta: hasta saber si se anotó, la compra no cambia
var modalCompra = null;
var parteVisible = 'existencias';
const pantallaInventario = document.getElementById('inventario');
const esAdminInventario = pantallaInventario.dataset.admin === '1';
const PRESAS_POR_POLLO = 8;

function nuevaClave() {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
}

// Los textos vienen de la base: se escapan antes de mostrarlos y también al buscar (la tabla interpreta
// como HTML todo texto que trae un "&")
function textoSeguro(valor) {
    return $.fn.dataTable.render.text().display(valor);
}

// El tipo del artículo elegido en una lista ("pollo" o "bebida")
function tipoElegido(select) {
    const opcion = select.options[select.selectedIndex];
    return opcion ? opcion.dataset.tipo : 'bebida';
}

// ---------- Existencias ----------

// Cómo está un artículo: sin contar (lo que diría el sistema no es real), agotado, poco (llegó al mínimo) o bien
function estadoDe(a) {
    if (!a.controlado) return 'sin_contar';
    if (a.stock <= 0) return 'agotado';
    if (a.stock <= a.minimo) return 'poco';
    return 'bien';
}

function crearTablaDeExistencias() {
    const texto = textoSeguro;
    tablaExistencias = crearTabla('#tablaExistencias', {
        url: base_url + '/Inventario/getExistencias',
        alRecibir: function (respuesta) {
            const filas = respuesta && respuesta.status && Array.isArray(respuesta.data) ? respuesta.data : [];
            // Mientras haya algo sin contar, se dice cómo empezar
            document.getElementById('inv-sin-contar').hidden = !filas.some(a => !a.controlado);
            return filas;
        },
        orden: [],   // el del servidor: primero el pollo y después las bebidas, como en la carta
        buscar: 'Buscar…',
        vacia: 'No hay nada que contar.',
        columnas: [
            {
                data: 'nombre',
                render: function (nombre, modo, a) {
                    if (modo !== 'display') return texto(nombre);
                    return '<strong>' + texto(nombre) + '</strong>'
                        + (a.tipo === 'pollo' ? '<span class="tenue">En presas: 8 por pollo</span>' : '')
                        + (a.se_vende ? '' : '<span class="tenue">Ya no se vende</span>');
                }
            },
            {
                data: 'stock', className: 'num',
                render: function (stock, modo, a) {
                    if (modo === 'sort' || modo === 'type') return a.controlado ? stock : -Infinity;
                    return a.controlado ? texto(formatoCantidad(stock, a.tipo)) : (modo === 'display' ? '<span class="tenue">Sin contar</span>' : 'Sin contar');
                }
            },
            {
                data: 'minimo', className: 'num',
                render: (minimo, modo, a) => (modo === 'sort' || modo === 'type') ? minimo : (minimo > 0 ? texto(formatoCantidad(minimo, a.tipo)) : '—')
            },
            {
                // Lo que cuesta un pollo (el sistema lo guarda por presa) o una unidad, promedio de las compras
                data: 'costo', className: 'num',
                render: function (costo, modo, a) {
                    if (modo === 'sort' || modo === 'type') return costo;
                    if (!(costo > 0)) return '—';
                    return a.tipo === 'pollo' ? formatoBs(costo * PRESAS_POR_POLLO) + ' el pollo' : formatoBs(costo) + ' c/u';
                }
            },
            {
                data: null, className: 'corto',
                render: function (dato, modo, a) {
                    const estado = estadoDe(a);
                    const palabra = { sin_contar: 'Sin contar', agotado: 'Agotado', poco: 'Poco', bien: 'Bien' }[estado];
                    if (modo !== 'display') return palabra;
                    if (estado === 'bien') return estadoFila(true, 'Bien', '');
                    if (estado === 'sin_contar') return estadoFila(false, '', 'Sin contar');
                    const motivo = estado === 'poco'
                        ? 'Quedan ' + formatoCantidad(a.stock, a.tipo) + '; el aviso es desde ' + formatoCantidad(a.minimo, a.tipo) + '.'
                        : (a.stock < 0 ? 'El sistema da ' + formatoCantidad(a.stock, a.tipo) + ': se vendió más de lo anotado. Cuenta lo que hay.' : 'No queda.');
                    return estadoFila(false, '', palabra, { alerta: true, motivo: motivo });
                }
            },
            {
                data: null, className: 'acciones', orderable: false, searchable: false,
                render: () => botonFila('cart-plus', 'Compra', 'compra') + botonFila('bell-outline', 'Mínimo', 'minimo')
            }
        ],
        filtros: {
            todo: { texto: 'Todo', prueba: () => true },
            reponer: { texto: 'Para reponer', prueba: (a) => estadoDe(a) === 'poco' || estadoDe(a) === 'agotado' }
        },
        acciones: {
            compra: (a) => abrirCompra(a.id_articulo, a),
            minimo: pedirMinimo
        }
    });
}

// El mínimo de un artículo: desde cuánto se avisa. El del pollo se escribe en pollos y se guarda en presas
function pedirMinimo(a) {
    const pollo = a.tipo === 'pollo';
    Swal.fire({
        titleText: 'Aviso de ' + a.nombre,
        text: pollo ? '¿Desde cuántos pollos avisar? (0: solo cuando se acabe)' : '¿Desde cuántas unidades avisar? (0: solo cuando se acabe)',
        input: 'text',
        inputValue: String(pollo ? Math.ceil(a.minimo / PRESAS_POR_POLLO) : a.minimo),
        inputAttributes: { inputmode: 'numeric', maxlength: '5', 'aria-label': pollo ? 'Pollos' : 'Unidades' },
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        showLoaderOnConfirm: true,
        // El servidor guarda presas (hasta 99,999): en pollos, el tope es 12,499
        inputValidator: function (valor) {
            const texto = String(valor).trim();
            const tope = pollo ? Math.floor(99999 / PRESAS_POR_POLLO) : 99999;
            return /^\d{1,5}$/.test(texto) && Number(texto) <= tope ? undefined : 'Escribe un número entero, de 0 a ' + formatoEntero(tope) + '.';
        },
        preConfirm: function (valor) {
            const numero = Number(String(valor).trim());
            const datos = new FormData();
            datos.append('id_articulo', a.id_articulo);
            datos.append('minimo', String(pollo ? numero * PRESAS_POR_POLLO : numero));
            return fetch(base_url + '/Inventario/guardarMinimo', { method: 'POST', body: datos })
                .then(response => response.json())
                .then(result => {
                    if (!result.status) {
                        Swal.showValidationMessage(result.msg);
                        return false;
                    }
                    return true;
                })
                .catch(() => {
                    Swal.showValidationMessage('No se pudo guardar. Revisa la conexión e inténtalo de nuevo.');
                    return false;
                });
        }
    }).then(function (respuesta) {
        if (respuesta.isConfirmed) {
            tablaExistencias.ajax.reload(null, false);
        }
    });
}

// ---------- Compras (solo el administrador) ----------

function ventanaCompra() {
    if (!modalCompra) {
        modalCompra = new bootstrap.Modal(document.getElementById('modalCompra'));
        // Al abrirse, el cursor va a la cantidad (o a "Guardar", si hay una compra que no respondió)
        $('#modalCompra').on('shown.bs.modal', () => document.getElementById(compraSinRespuesta ? 'btnGuardarCompra' : 'compraCantidad').focus());
        // Si se cierra con una compra que no respondió, lo que hay se vuelve a leer: puede que sí se haya anotado
        $('#modalCompra').on('hidden.bs.modal', () => { if (compraSinRespuesta) recargarInventario(); });
    }
    return modalCompra;
}

// Lo que hay y el historial, otra vez desde el servidor
function recargarInventario() {
    tablaExistencias.ajax.reload(null, false);
    if (tablaMovimientos) {
        tablaMovimientos.ajax.reload(null, false);
    }
}

// El pollo se compra entero: se piden pollos. Una bebida, en unidades
function marcarUnidadCompra() {
    const pollo = tipoElegido(document.getElementById('compraArticulo')) === 'pollo';
    document.getElementById('compraUnidad').textContent = pollo ? '¿Cuántos pollos?' : '¿Cuántas unidades?';
}

// La compra se confirma dentro de la misma ventana: un aviso encima de la ventana no recibiría el teclado
// (Bootstrap le devuelve el foco a la ventana). Sin texto, se vuelve a los datos
function mostrarConfirmacionCompra(texto) {
    document.getElementById('compraCampos').hidden = Boolean(texto);
    document.getElementById('compraConfirmar').hidden = !texto;
    if (texto) {
        document.getElementById('compraQue').textContent = texto;
        document.getElementById('btnConfirmarCompra').focus();
    }
}

// Mientras no se sabe si una compra se anotó, sus datos no se pueden cambiar: el reintento lleva lo mismo y la misma clave
function fijarDatosCompra(fijos) {
    ['compraArticulo', 'compraCantidad', 'compraTotal', 'compraDetalle'].forEach(id => { document.getElementById(id).disabled = fijos; });
}

// Abre la ventana de compra; desde una fila de Existencias llega con ese artículo elegido. Si es uno que se empezó a
// contar después de abrir la pantalla (una bebida nueva en Productos), se agrega a la lista en vez de quedar en Pollo
function abrirCompra(idArticulo, articulo) {
    // Hasta saber si la compra anterior se anotó, la ventana vuelve con ella: los mismos datos y la misma clave
    if (compraSinRespuesta) {
        mostrarConfirmacionCompra('');
        ventanaCompra().show();
        return;
    }
    document.getElementById('formCompra').reset();
    const lista = document.getElementById('compraArticulo');
    if (idArticulo) {
        if (!Array.from(lista.options).some(opcion => opcion.value === String(idArticulo)) && articulo) {
            const nueva = new Option(articulo.nombre, String(idArticulo));
            nueva.dataset.tipo = articulo.tipo;
            lista.add(nueva);
        }
        lista.value = String(idArticulo);
    }
    document.getElementById('compraError').textContent = '';
    mostrarConfirmacionCompra('');
    marcarUnidadCompra();
    // Una clave por compra: si la respuesta no llega y se vuelve a guardar, la compra no se anota dos veces
    claveCompra = nuevaClave();
    ventanaCompra().show();
}

// Los datos de la compra, revisados con las mismas reglas que el servidor. Si algo no sirve, lo dice y devuelve null
function datosDeLaCompra() {
    const error = document.getElementById('compraError');
    const select = document.getElementById('compraArticulo');
    const pollo = tipoElegido(select) === 'pollo';
    const cantidadTexto = document.getElementById('compraCantidad').value.trim();
    const totalTexto = document.getElementById('compraTotal').value.trim();
    if (!/^\d{1,5}$/.test(cantidadTexto) || Number(cantidadTexto) <= 0) {
        error.textContent = pollo ? 'Escribe cuántos pollos compraste, por ejemplo 40.' : 'Escribe cuántas unidades compraste, por ejemplo 12.';
        document.getElementById('compraCantidad').focus();
        return null;
    }
    if (!/^\d{1,6}([.,]\d{1,2})?$/.test(totalTexto) || !(Number(totalTexto.replace(',', '.')) > 0)) {
        error.textContent = 'Escribe cuánto pagaste en total, por ejemplo 1800.';
        document.getElementById('compraTotal').focus();
        return null;
    }
    const cantidad = Number(cantidadTexto);
    const total = Number(totalTexto.replace(',', '.'));
    const presasOUnidades = pollo ? cantidad * PRESAS_POR_POLLO : cantidad;
    if (presasOUnidades > 99999) {
        error.textContent = 'Es demasiado para una sola compra. Revisa la cantidad.';
        document.getElementById('compraCantidad').focus();
        return null;
    }
    error.textContent = '';
    const nombre = select.options[select.selectedIndex].textContent;
    return {
        idArticulo: select.value,
        presasOUnidades: presasOUnidades,
        totalTexto: totalTexto,
        detalle: document.getElementById('compraDetalle').value.trim(),
        // Lo que va a quedar escrito, para atajar un error de tipeo (400 en lugar de 40)
        texto: pollo
            ? formatoCantidad(presasOUnidades, 'pollo') + ' por ' + formatoBs(total) + ' (' + formatoBs(total / cantidad) + ' cada pollo)'
            : formatoCantidad(cantidad, 'bebida') + ' de ' + nombre + ' por ' + formatoBs(total) + ' (' + formatoBs(total / cantidad) + ' cada una)'
    };
}

// "Guardar": primero se muestra lo que va a quedar escrito
function guardarCompra(evento) {
    evento.preventDefault();
    const compra = datosDeLaCompra();
    if (compra) {
        mostrarConfirmacionCompra(compra.texto + '.');
    }
}

// "Sí, anotar"
function confirmarCompra() {
    const compra = datosDeLaCompra();
    if (!compra) {
        mostrarConfirmacionCompra('');
        return;
    }
    const error = document.getElementById('compraError');
    const datos = new FormData();
    datos.append('clave', claveCompra);
    datos.append('id_articulo', compra.idArticulo);
    datos.append('cantidad', String(compra.presasOUnidades));
    datos.append('total', compra.totalTexto);
    datos.append('detalle', compra.detalle);
    enviarUnaVez(document.getElementById('btnConfirmarCompra'), () => fetch(base_url + '/Inventario/registrarCompra', { method: 'POST', body: datos })
        .then(response => response.json())
        .then(result => {
            compraSinRespuesta = false;
            fijarDatosCompra(false);
            if (!result.status) {
                // Por ejemplo, un total mal escrito: no se anotó nada y se puede corregir
                mostrarConfirmacionCompra('');
                error.textContent = result.msg;
                document.getElementById('compraCantidad').focus();
                return;
            }
            claveCompra = null;
            const texto = result.repetida ? 'Ya estaba anotada: no se anotó dos veces.'
                : result.msg + (result.primera ? ' Desde ahora el sistema descuenta lo que se vende.' : '');
            // El aviso sale cuando la ventana ya se cerró: encima de ella no recibiría el teclado
            $('#modalCompra').one('hidden.bs.modal', () => Swal.fire({ icon: 'success', title: 'Compra anotada', text: texto }));
            ventanaCompra().hide();
            recargarInventario();
        }, () => {
            // Sin respuesta no se sabe si se anotó: los datos quedan fijos y al volver a guardar viaja la misma clave
            compraSinRespuesta = true;
            fijarDatosCompra(true);
            mostrarConfirmacionCompra('');
            error.textContent = 'No llegó la respuesta. Pulsa "Guardar" otra vez: si ya se había anotado, no se anota dos veces.';
            document.getElementById('btnGuardarCompra').focus();
            recargarInventario();
        }));
}

// ---------- Salidas sin venta ----------

// El pollo sale por presas; una bebida, por unidades
function marcarUnidadSalida() {
    const pollo = tipoElegido(document.getElementById('salidaArticulo')) === 'pollo';
    document.getElementById('salidaUnidad').textContent = pollo ? '¿Cuántas presas?' : '¿Cuántas unidades?';
}

// Con "Otro" el detalle es obligatorio: si no, la salida no dice nada
function marcarDetalleSalida() {
    const elegido = document.querySelector('input[name="motivoSalida"]:checked');
    document.getElementById('salidaDetalleOpcional').hidden = Boolean(elegido && elegido.value === 'otro');
}

// Mientras no se sabe si una salida se anotó, sus datos no se pueden cambiar: el reintento lleva lo mismo.
// Solo entonces aparece "Cancelar", para dejarla y anotar otra (la lista de hoy dice si se había anotado)
function fijarDatosSalida(fijos) {
    ['salidaArticulo', 'salidaCantidad', 'salidaDetalle'].forEach(id => { document.getElementById(id).disabled = fijos; });
    document.querySelectorAll('input[name="motivoSalida"]').forEach(opcion => { opcion.disabled = fijos; });
    document.getElementById('btnSalidaCancelar').hidden = !fijos;
}

function cancelarSalida() {
    claveSalida = null;
    fijarDatosSalida(false);
    document.getElementById('salidaError').textContent = '';
    tablaSalidas.ajax.reload(null, false);
    document.getElementById('salidaCantidad').focus();
}

function anotarSalidaDeInventario(evento) {
    evento.preventDefault();
    const error = document.getElementById('salidaError');
    const hecho = document.getElementById('salidaHecha');
    const select = document.getElementById('salidaArticulo');
    const pollo = tipoElegido(select) === 'pollo';
    const cantidad = document.getElementById('salidaCantidad').value.trim();
    const elegido = document.querySelector('input[name="motivoSalida"]:checked');
    const detalle = document.getElementById('salidaDetalle').value.trim();
    hecho.textContent = '';
    // Las mismas reglas que revisa el servidor
    if (!/^\d{1,4}$/.test(cantidad) || Number(cantidad) <= 0) {
        error.textContent = pollo ? 'Escribe cuántas presas salieron, por ejemplo 2.' : 'Escribe cuántas unidades salieron, por ejemplo 1.';
        document.getElementById('salidaCantidad').focus();
        return;
    }
    if (!elegido) {
        error.textContent = 'Elige por qué salió.';
        document.querySelector('input[name="motivoSalida"]').focus();
        return;
    }
    if (elegido.value === 'otro' && detalle.length < 3) {
        error.textContent = 'Con "Otro", escribe en el detalle por qué salió.';
        document.getElementById('salidaDetalle').focus();
        return;
    }
    error.textContent = '';
    if (!claveSalida) {
        claveSalida = nuevaClave();
    }
    const datos = new FormData();
    datos.append('clave', claveSalida);
    datos.append('id_articulo', select.value);
    datos.append('cantidad', cantidad);
    datos.append('motivo', elegido.value);
    datos.append('detalle', detalle);
    // El botón está apagado mientras se envía: el foco se pone cuando ya se puede usar
    let enfocar = null;
    const boton = document.getElementById('btnAnotarSalida');
    enviarUnaVez(boton, () => fetch(base_url + '/Inventario/registrarSalida', { method: 'POST', body: datos })
        .then(response => response.json())
        .then(result => {
            fijarDatosSalida(false);
            if (!result.status) {
                // Por ejemplo, una cantidad mal escrita: no se anotó nada y se puede corregir
                error.textContent = result.msg;
                enfocar = document.getElementById('salidaCantidad');
                return;
            }
            claveSalida = null;
            // El formulario queda listo para la siguiente (el artículo se queda: suele repetirse)
            document.getElementById('salidaCantidad').value = '';
            document.getElementById('salidaDetalle').value = '';
            document.querySelectorAll('input[name="motivoSalida"]').forEach(opcion => { opcion.checked = false; });
            marcarDetalleSalida();
            hecho.textContent = result.msg;
            tablaSalidas.ajax.reload(null, false);
            if (tablaExistencias) {
                tablaExistencias.ajax.reload(null, false);
            }
            enfocar = document.getElementById('salidaCantidad');
        }, () => {
            // Sin respuesta no se sabe si se anotó: los datos quedan fijos y el reintento viaja con la misma clave
            fijarDatosSalida(true);
            error.textContent = 'No llegó la respuesta. Pulsa "Anotar salida" otra vez: si ya se había anotado, no se anota dos veces.';
            enfocar = boton;
            tablaSalidas.ajax.reload(null, false);
        })).then(() => { if (enfocar) enfocar.focus(); });
}

// La lista de hoy, la más nueva primero. Si no se puede leer, la tabla lo dice y ofrece reintentar (no dice que
// no salió nada): es justo la lista que se mira para saber si una salida sin respuesta se anotó
function crearTablaDeSalidas() {
    const texto = textoSeguro;
    tablaSalidas = crearTabla('#tablaSalidas', {
        url: base_url + '/Inventario/getSalidas',
        alRecibir: function (respuesta) {
            const filas = respuesta && respuesta.status && Array.isArray(respuesta.data) ? respuesta.data : [];
            // Lo que sale sin venderse se cuenta por presa (no en pollos): "13 presas"
            const presas = filas.filter(s => s.tipo_articulo === 'pollo').reduce((suma, s) => suma + s.cantidad, 0);
            document.getElementById('salidasResumen').textContent = filas.length === 0 ? ''
                : filas.length + (filas.length === 1 ? ' salida' : ' salidas') + (presas > 0 ? ' · ' + formatoCantidad(presas, 'pollo', false, true) : '');
            return filas;
        },
        orden: [],   // la más nueva primero, como la manda el servidor
        buscar: 'Buscar…',
        vacia: 'Hoy no salió nada sin venderse.',
        columnas: [
            { data: 'hora', className: 'corto', render: (hora) => texto(hora) },
            {
                data: 'cantidad',
                render: (cantidad, modo, s) => texto(formatoCantidad(cantidad, s.tipo_articulo, false, true) + ' de ' + s.articulo)
            },
            {
                data: 'motivo',
                render: function (motivo, modo, s) {
                    const caja = s.caja ? 'Al cerrar la caja N.º ' + String(s.caja).padStart(6, '0') : '';
                    if (modo !== 'display') return texto(motivo + ' ' + s.detalle + ' ' + caja);
                    return texto(motivo) + (s.detalle ? '<span class="tenue">' + texto(s.detalle) + '</span>' : '')
                        + (caja ? '<span class="tenue">' + texto(caja) + '</span>' : '');
                }
            },
            { data: 'usuario', className: 'corto', render: (usuario) => texto(usuario) }
        ]
    });
}

// ---------- Historial (kardex) ----------

// Qué fue cada movimiento, como se dice en el local
function textoMovimiento(m) {
    const pedido = m.numero_pedido ? ' · pedido #' + m.numero_pedido : '';
    switch (m.tipo) {
        case 'inicial': return ['Inicio del control', m.detalle || 'Primer conteo'];
        case 'compra': return ['Compra', 'Pagó ' + formatoBs(m.costo_total) + (m.detalle ? ' · ' + m.detalle : '')];
        case 'venta': return ['Venta' + pedido, ''];
        case 'anulacion': return ['Venta anulada' + pedido, 'Volvió al inventario'];
        case 'conteo': return ['Conteo', m.cantidad === 0 ? 'Cuadró con el sistema' : (m.cantidad < 0 ? 'Había menos' : 'Había más') + ' de lo que decía el sistema'];
        default: return [m.motivo || 'Salida', m.caja ? 'Al cerrar la caja N.º ' + String(m.caja).padStart(6, '0') : m.detalle];
    }
}

function crearTablaDeMovimientos() {
    const texto = textoSeguro;
    const aviso = document.getElementById('hi-aviso');
    tablaMovimientos = crearTabla('#tablaMovimientos', {
        url: base_url + '/Inventario/getMovimientos',
        // Cada pedido lleva las fechas y el artículo elegidos
        parametros: function (p) {
            p.desde = document.getElementById('hi-desde').value;
            p.hasta = document.getElementById('hi-hasta').value;
            p.articulo = document.getElementById('hi-articulo').value;
        },
        alRecibir: function (respuesta) {
            const r = respuesta || {};
            aviso.textContent = r.status ? '' : (r.msg || 'No se pudo leer el historial.');
            return r.status && Array.isArray(r.data) ? r.data : [];
        },
        arriba: '#hi-filtros',
        orden: [],   // lo más nuevo primero, como lo manda el servidor
        buscar: 'Buscar…',
        vacia: 'No hay movimientos en esas fechas.',
        columnas: [
            {
                data: 'fecha', className: 'corto', type: 'string',
                render: (fecha, modo) => (modo === 'display' || modo === 'filter') ? texto(formatoFecha(fecha)) : fecha
            },
            { data: 'articulo', className: 'corto', render: (articulo) => texto(articulo) },
            {
                data: 'tipo',
                render: function (tipo, modo, m) {
                    const [titulo, nota] = textoMovimiento(m);
                    if (modo !== 'display') return texto(titulo + ' ' + (nota || ''));
                    return texto(titulo) + (nota ? '<span class="tenue">' + texto(nota) + '</span>' : '');
                }
            },
            {
                data: 'cantidad', className: 'num',
                // Lo que sale sin venderse se cuenta por presa; lo demás, en pollos y presas
                render: (cantidad, modo, m) => (modo === 'sort' || modo === 'type') ? cantidad
                    : (m.tipo === 'conteo' && cantidad === 0 ? 'Cuadra' : texto(formatoCantidad(cantidad, m.tipo_articulo, true, m.tipo === 'salida')))
            },
            {
                data: 'saldo', className: 'num',
                render: (saldo, modo, m) => (modo === 'sort' || modo === 'type') ? saldo : texto(formatoCantidad(saldo, m.tipo_articulo))
            },
            { data: 'usuario', className: 'corto', render: (usuario) => texto(usuario) }
        ]
    });
}

// Las fechas y el artículo del historial: "Hoy" queda marcado mientras se ve solo el día de hoy, y al cambiar
// algo se vuelve a leer (si "hasta" quedó antes que "desde", se igualan)
function conectarFiltrosDelHistorial() {
    const desde = document.getElementById('hi-desde');
    const hasta = document.getElementById('hi-hasta');
    const hoy = document.getElementById('hi-hoy');
    // Una fecha vacía o con el año a medio escribir (0002, 0202) no pide nada todavía
    const fechaLista = (valor) => /^\d{4}-\d{2}-\d{2}$/.test(valor) && Number(valor.slice(0, 4)) >= 2000;
    const alCambiar = function () {
        if (!fechaLista(desde.value) || !fechaLista(hasta.value)) return;
        if (hasta.value < desde.value) hasta.value = desde.value;
        hoy.classList.toggle('activo', desde.value === hoy.dataset.hoy && hasta.value === hoy.dataset.hoy);
        if (tablaMovimientos) tablaMovimientos.ajax.reload();
    };
    desde.addEventListener('change', alCambiar);
    hasta.addEventListener('change', alCambiar);
    document.getElementById('hi-articulo').addEventListener('change', alCambiar);
    hoy.addEventListener('click', function () {
        desde.value = hoy.dataset.hoy;
        hasta.value = hoy.dataset.hoy;
        alCambiar();
    });
}

// ---------- Las partes de la pantalla ----------

// Muestra una parte; la dirección la recuerda (#salidas, #historial), así un enlace puede llegar directo
function mostrarParte(parte) {
    parteVisible = ['salidas', 'historial'].includes(parte) ? parte : 'existencias';
    ['existencias', 'salidas', 'historial'].forEach(function (nombre) {
        document.getElementById('inv-parte-' + nombre).hidden = nombre !== parteVisible;
    });
    document.querySelectorAll('.pestana').forEach(function (boton) {
        const elegida = boton.dataset.parte === parteVisible;
        boton.classList.toggle('activa', elegida);
        boton.setAttribute('aria-pressed', elegida ? 'true' : 'false');
    });
    history.replaceState(null, '', parteVisible === 'existencias' ? location.pathname + location.search : '#' + parteVisible);
    if (parteVisible === 'existencias') {
        tablaExistencias.ajax.reload(null, false);
    } else if (parteVisible === 'salidas') {
        tablaSalidas.ajax.reload(null, false);
    } else if (tablaMovimientos) {
        tablaMovimientos.ajax.reload(null, false);
    } else {
        crearTablaDeMovimientos();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // Salidas: lo usan la cajera y el administrador
    crearTablaDeSalidas();
    marcarUnidadSalida();
    document.getElementById('btnSalidaCancelar').addEventListener('click', cancelarSalida);
    document.getElementById('salidaArticulo').addEventListener('change', marcarUnidadSalida);
    document.querySelectorAll('input[name="motivoSalida"]').forEach(opcion => opcion.addEventListener('change', marcarDetalleSalida));
    document.getElementById('formSalida').addEventListener('submit', anotarSalidaDeInventario);

    if (!esAdminInventario) {
        return;
    }
    crearTablaDeExistencias();
    conectarFiltrosDelHistorial();
    document.getElementById('compraArticulo').addEventListener('change', marcarUnidadCompra);
    document.getElementById('formCompra').addEventListener('submit', guardarCompra);
    document.getElementById('btnConfirmarCompra').addEventListener('click', confirmarCompra);
    document.getElementById('btnCorregirCompra').addEventListener('click', function () {
        mostrarConfirmacionCompra('');
        document.getElementById('compraCantidad').focus();
    });
    document.querySelectorAll('.pestana').forEach(function (boton) {
        boton.addEventListener('click', function () { mostrarParte(boton.dataset.parte); });
    });
    if (location.hash === '#salidas' || location.hash === '#historial') {
        mostrarParte(location.hash.slice(1));
    }
});
