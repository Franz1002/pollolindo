// Pantalla Tickets: dos partes, las ventas (una fila por ticket) y las salidas de dinero de las cajas. Cada una
// tiene sus fechas (hoy, por defecto) y su anulación, solo mientras la caja sigue abierta
var tableTickets;
var tableSalidas = null;   // se crea la primera vez que se abre la parte "Salidas de caja"
var resumenes = { ventas: '', salidas: '' };   // lo que dice la cabecera junto al título en cada parte
var parteVisible = 'ventas';

// Los textos vienen de la base: se escapan antes de mostrarlos y también al buscar (la tabla interpreta
// como HTML todo texto que trae un "&")
function textoSeguro(valor) {
    return $.fn.dataTable.render.text().display(valor);
}

// Cuenta letras: un punto o unos espacios no valen como motivo
function letrasDe(cadena) {
    return (String(cadena).match(/\p{L}/gu) || []).length;
}

// Las fechas de una parte: "Hoy" queda marcado mientras la lista muestra solo el día de hoy, y al cambiar
// cualquiera de las dos se vuelve a leer la lista (si "hasta" quedó antes que "desde", se igualan)
function conectarFechas(prefijo, recargar) {
    const desde = document.getElementById(prefijo + '-desde');
    const hasta = document.getElementById(prefijo + '-hasta');
    const hoy = document.getElementById(prefijo + '-hoy');
    const alCambiar = function () {
        if (hasta.value < desde.value) hasta.value = desde.value;
        hoy.classList.toggle('activo', desde.value === hoy.dataset.hoy && hasta.value === hoy.dataset.hoy);
        recargar();
    };
    desde.addEventListener('change', alCambiar);
    hasta.addEventListener('change', alCambiar);
    hoy.addEventListener('click', function () {
        desde.value = hoy.dataset.hoy;
        hasta.value = hoy.dataset.hoy;
        alCambiar();
    });
}

function pintarResumen() {
    document.getElementById('tk-resumen').textContent = resumenes[parteVisible];
}

// Muestra una de las dos partes; la dirección la recuerda (#salidas), así un enlace puede llegar directo
function mostrarParte(parte) {
    parteVisible = parte === 'salidas' ? 'salidas' : 'ventas';
    const salidas = parteVisible === 'salidas';
    document.getElementById('tk-parte-ventas').hidden = salidas;
    document.getElementById('tk-parte-salidas').hidden = !salidas;
    document.querySelectorAll('.pestana').forEach(function (boton) {
        const elegida = boton.dataset.parte === parteVisible;
        boton.classList.toggle('activa', elegida);
        boton.setAttribute('aria-pressed', elegida ? 'true' : 'false');
    });
    history.replaceState(null, '', salidas ? '#salidas' : location.pathname + location.search);
    if (salidas) {
        // La primera vez se crea la lista; las siguientes se vuelve a leer (una caja pudo cerrarse mientras tanto)
        if (tableSalidas) {
            tableSalidas.ajax.reload(null, false);
        } else {
            crearTablaDeSalidas();
        }
    }
    pintarResumen();
}

document.addEventListener('DOMContentLoaded', function () {
    const desde = document.getElementById('tk-desde');
    const hasta = document.getElementById('tk-hasta');
    const aviso = document.getElementById('tk-aviso');
    const texto = textoSeguro;
    const esAnulada = (ticket) => ticket.estado === 'anulada';

    tableTickets = crearTabla('#tableTickets', {
        url: base_url + '/Tickets/getTickets',
        // Cada pedido de la lista lleva las fechas elegidas
        parametros: function (p) {
            p.desde = desde.value;
            p.hasta = hasta.value;
        },
        // El servidor responde { status, msg, data }: de ahí salen la lista y el resumen de la cabecera
        alRecibir: function (respuesta) {
            const r = respuesta || {};
            aviso.textContent = r.status ? '' : (r.msg || 'No se pudo leer la lista.');
            const filas = r.status && Array.isArray(r.data) ? r.data : [];
            // Las ventas anuladas se muestran, pero no suman en el total
            const vigentes = filas.filter((t) => !esAnulada(t));
            const anuladas = filas.length - vigentes.length;
            const total = vigentes.reduce((suma, t) => suma + (parseFloat(t.total) || 0), 0);
            resumenes.ventas = vigentes.length + (vigentes.length === 1 ? ' ticket' : ' tickets')
                + ' · ' + formatoBs(total)
                + (anuladas ? ' · ' + anuladas + (anuladas === 1 ? ' anulada' : ' anuladas') : '');
            pintarResumen();
            return filas;
        },
        // Las fechas van a la derecha del buscador
        arriba: '#tk-fechas',
        orden: [],          // se respeta el orden del servidor: lo más reciente primero
        buscar: 'Buscar pedido o producto…',
        vacia: 'No hay tickets en esas fechas.',
        // En cada columna, "display" es lo que se ve; para buscar y ordenar se usa el dato sin adornos
        columnas: [
            { data: 'numero_pedido', className: 'corto', render: (n, modo) => modo === 'display' ? '<strong>#' + texto(n) + '</strong>' : texto(n) },
            {
                data: 'fecha_emision', className: 'corto',
                render: (f, modo) => (modo === 'display' || modo === 'filter') ? texto(formatoFecha(f)) : f
            },
            {
                data: 'productos',
                render: function (productos, modo, t) {
                    if (modo !== 'display') {
                        return texto((productos || '') + ' ' + (t.nota_pedido || ''));
                    }
                    return texto(productos || 'Sin detalle')
                        + (t.nota_pedido ? '<span class="tenue">Nota: ' + texto(t.nota_pedido) + '</span>' : '');
                }
            },
            {
                data: 'tipo_pedido', className: 'corto',
                render: function (tipo, modo, t) {
                    if (tipo === 'llevar') return 'Para llevar';
                    if (tipo === 'mesa' && t.mesa) return 'Mesa ' + texto(t.mesa);
                    // Tickets antiguos: se anotaba un nombre en lugar de la mesa
                    return t.nombre_cliente ? texto(t.nombre_cliente) : '—';
                }
            },
            {
                // El QR y el mixto se resaltan: esa plata no entra completa al cajón
                data: 'metodo_pago', className: 'corto',
                render: function (metodo, modo) {
                    const nombre = metodo === 'qr' ? 'QR' : (metodo === 'mixto' ? 'Mixto' : 'Efectivo');
                    return modo !== 'display' ? nombre
                        : '<span class="badge ' + (nombre === 'Efectivo' ? 'badge-info' : 'badge-warning') + '">' + nombre + '</span>';
                }
            },
            {
                // El descuento es poco frecuente: va en pequeño bajo el total, sin columna propia
                data: 'total', className: 'num',
                render: function (total, modo, t) {
                    if (modo === 'filter') return formatoNumero(total);
                    if (modo !== 'display') return parseFloat(total) || 0;
                    const descuento = parseFloat(t.descuento) || 0;
                    return formatoBs(total) + (descuento > 0 ? '<span class="tenue">desc. ' + descuento + ' %</span>' : '');
                }
            },
            { data: 'cajero', className: 'corto', render: (c) => texto(c || '—') },
            {
                // Estado de la venta: anulada (con su motivo, quién y cuándo), o el botón para anularla
                data: 'estado', orderable: false, className: 'sin-tachar',
                render: function (estado, modo, t) {
                    if (estado === 'anulada') {
                        if (modo !== 'display') return 'Anulada ' + texto(t.motivo_anulacion || '');
                        return '<span class="badge badge-danger">Anulada</span>'
                            + '<span class="tenue">' + texto(t.motivo_anulacion || 'Sin motivo') + '</span>'
                            + '<span class="tenue">' + texto(t.anulada_por_nombre || '—') + ' · ' + texto(formatoFecha(t.fecha_anulacion)) + '</span>';
                    }
                    return modo === 'display' && parseInt(t.puede_anular, 10) === 1
                        ? botonFila('close-circle-outline', 'Anular', 'anular', { quitar: true })
                        : '';
                }
            }
        ],
        // Las ventas anuladas se ven tachadas
        fila: function (tr, t) {
            if (esAnulada(t)) tr.classList.add('fila-anulada');
        },
        acciones: { anular: pedirAnulacion }
    });

    // Al pedir otro período, el resumen de esa parte se vacía: si la lista no carga, no queda el del período anterior
    conectarFechas('tk', function () {
        resumenes.ventas = '';
        pintarResumen();
        tableTickets.ajax.reload();
    });
    conectarFechas('sl', function () {
        if (tableSalidas) {
            resumenes.salidas = '';
            pintarResumen();
            tableSalidas.ajax.reload();
        }
    });
    document.querySelectorAll('.pestana').forEach(function (boton) {
        boton.addEventListener('click', function () { mostrarParte(boton.dataset.parte); });
    });
    // Un enlace con #salidas abre directo esa parte
    if (location.hash === '#salidas') {
        mostrarParte('salidas');
    }

    // ---------- Anular una venta ----------
    function pedirAnulacion(ticket) {
        Swal.fire({
            titleText: '¿Anular el pedido #' + ticket.numero_pedido + '?',
            text: 'Total: ' + formatoBs(ticket.total) + '. La venta no se borra: queda registrada como anulada y deja de contar en la caja.',
            icon: 'warning',
            input: 'textarea',
            inputPlaceholder: 'Motivo de la anulación (obligatorio)',
            inputAttributes: { maxlength: '200', 'aria-label': 'Motivo de la anulación' },
            showCancelButton: true,
            confirmButtonText: 'Sí, anular',
            cancelButtonText: 'No anular',
            inputValidator: function (motivo) {
                return letrasDe(motivo) < 5 ? 'Escribe el motivo (al menos 5 letras).' : undefined;
            }
        }).then(function (resultado) {
            if (!resultado.isConfirmed) return;

            const datos = new FormData();
            datos.append('id_ticket', ticket.id_ticket);
            datos.append('motivo', String(resultado.value).trim());

            fetch(base_url + '/Tickets/anularVenta', { method: 'POST', body: datos })
                .then((respuesta) => respuesta.json())
                .then(function (respuesta) {
                    Swal.fire({
                        icon: respuesta.status ? 'success' : 'warning',
                        title: respuesta.status ? 'Venta anulada' : 'No se anuló',
                        text: respuesta.msg
                    });
                })
                .catch(function () {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'No hubo respuesta del sistema. Revisa en la lista si la venta quedó anulada.' });
                })
                .finally(function () {
                    // Se vuelve a leer la lista sin cambiar de página
                    tableTickets.ajax.reload(null, false);
                });
        });
    }
});

// ---------- Las salidas de dinero de las cajas ----------
function crearTablaDeSalidas() {
    const desde = document.getElementById('sl-desde');
    const hasta = document.getElementById('sl-hasta');
    const aviso = document.getElementById('sl-aviso');
    const texto = textoSeguro;
    const esAnulada = (salida) => salida.estado === 'anulada';

    tableSalidas = crearTabla('#tableSalidas', {
        url: base_url + '/Tickets/getSalidas',
        parametros: function (p) {
            p.desde = desde.value;
            p.hasta = hasta.value;
        },
        // Las anuladas se muestran, pero no se restan del cajón: no suman en el resumen
        alRecibir: function (respuesta) {
            const r = respuesta || {};
            aviso.textContent = r.status ? '' : (r.msg || 'No se pudo leer la lista.');
            const filas = r.status && Array.isArray(r.data) ? r.data : [];
            const vigentes = filas.filter((s) => !esAnulada(s));
            const anuladas = filas.length - vigentes.length;
            const total = vigentes.reduce((suma, s) => suma + (parseFloat(s.monto) || 0), 0);
            resumenes.salidas = vigentes.length + (vigentes.length === 1 ? ' salida' : ' salidas')
                + ' · ' + formatoBs(total)
                + (anuladas ? ' · ' + anuladas + (anuladas === 1 ? ' anulada' : ' anuladas') : '');
            pintarResumen();
            return filas;
        },
        arriba: '#sl-fechas',
        orden: [],          // lo más reciente primero, como lo manda el servidor
        buscar: 'Buscar para qué, quién o monto…',
        vacia: 'No hay salidas de caja en esas fechas.',
        columnas: [
            {
                data: 'fecha', className: 'corto',
                render: (f, modo) => (modo === 'display' || modo === 'filter') ? texto(formatoFecha(f)) : f
            },
            {
                // Para qué y, debajo, el detalle que escribió quien la anotó
                data: 'motivo',
                render: function (motivo, modo, s) {
                    if (modo !== 'display') {
                        return texto((motivo || '') + ' ' + (s.detalle || ''));
                    }
                    return texto(motivo || '—') + (s.detalle ? '<span class="tenue">' + texto(s.detalle) + '</span>' : '');
                }
            },
            {
                // El número de la caja, como en el arqueo
                data: 'caja_id', className: 'corto',
                render: function (caja, modo) {
                    if (modo === 'display') return 'N.º ' + texto(String(caja).padStart(6, '0'));
                    if (modo === 'filter') return texto(caja);
                    return parseInt(caja, 10) || 0;
                }
            },
            { data: 'quien', className: 'corto', render: (q) => texto(q || '—') },
            {
                data: 'monto', className: 'num',
                render: function (monto, modo) {
                    if (modo === 'filter') return formatoNumero(monto);
                    if (modo !== 'display') return parseFloat(monto) || 0;
                    return formatoBs(monto);
                }
            },
            {
                // Anulada (con su motivo, quién y cuándo), o el botón para anularla
                data: 'estado', orderable: false, className: 'sin-tachar',
                render: function (estado, modo, s) {
                    if (estado === 'anulada') {
                        if (modo !== 'display') return 'Anulada ' + texto(s.motivo_anulacion || '');
                        return '<span class="badge badge-danger">Anulada</span>'
                            + '<span class="tenue">' + texto(s.motivo_anulacion || 'Sin motivo') + '</span>'
                            + '<span class="tenue">' + texto(s.anulada_por_nombre || '—') + ' · ' + texto(formatoFecha(s.fecha_anulacion)) + '</span>';
                    }
                    return modo === 'display' && parseInt(s.puede_anular, 10) === 1
                        ? botonFila('close-circle-outline', 'Anular', 'anular', { quitar: true })
                        : '';
                }
            }
        ],
        // Las anuladas se ven tachadas
        fila: function (tr, s) {
            if (esAnulada(s)) tr.classList.add('fila-anulada');
        },
        acciones: { anular: pedirAnulacionDeSalida }
    });
}

// Anular una salida anotada por error: con motivo, y solo si ese dinero no salió del cajón
function pedirAnulacionDeSalida(salida) {
    Swal.fire({
        titleText: '¿Anular la salida de ' + formatoBs(salida.monto) + '?',
        text: salida.motivo + (salida.detalle ? ' (' + salida.detalle + ')' : '') + ', anotada por ' + (salida.quien || '—')
            + '. Anúlala solo si ese dinero no salió del cajón (por ejemplo, se anotó dos veces): deja de restarse de lo que debe haber.',
        icon: 'warning',
        input: 'textarea',
        inputPlaceholder: 'Motivo de la anulación (obligatorio)',
        inputAttributes: { maxlength: '200', 'aria-label': 'Motivo de la anulación' },
        showCancelButton: true,
        confirmButtonText: 'Sí, anular',
        cancelButtonText: 'No anular',
        inputValidator: function (motivo) {
            return letrasDe(motivo) < 5 ? 'Escribe el motivo (al menos 5 letras).' : undefined;
        }
    }).then(function (resultado) {
        if (!resultado.isConfirmed) return;

        const datos = new FormData();
        datos.append('id_salida', salida.id_salida);
        datos.append('motivo', String(resultado.value).trim());

        fetch(base_url + '/Tickets/anularSalida', { method: 'POST', body: datos })
            .then((respuesta) => respuesta.json())
            .then(function (respuesta) {
                Swal.fire({
                    icon: respuesta.status ? 'success' : 'warning',
                    title: respuesta.status ? 'Salida anulada' : 'No se anuló',
                    text: respuesta.msg
                });
            })
            .catch(function () {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No hubo respuesta del sistema. Revisa en la lista si la salida quedó anulada.' });
            })
            .finally(function () {
                tableSalidas.ajax.reload(null, false);
            });
    });
}
