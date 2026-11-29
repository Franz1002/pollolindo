// Pantalla Tickets: una fila por ticket, filtrada por fechas, con anulación de ventas
var tableTickets;

document.addEventListener('DOMContentLoaded', function () {
    const desde = document.getElementById('tk-desde');
    const hasta = document.getElementById('tk-hasta');
    const hoy = document.getElementById('tk-hoy');
    const resumen = document.getElementById('tk-resumen');
    const aviso = document.getElementById('tk-aviso');

    // Los textos vienen de la base: se escapan antes de mostrarlos y también al buscar (la tabla interpreta
    // como HTML todo texto que trae un "&")
    const texto = $.fn.dataTable.render.text().display;
    const esAnulada = (ticket) => ticket.estado === 'anulada';
    // Cuenta letras: un punto o unos espacios no valen como motivo
    const letras = (cadena) => (String(cadena).match(/\p{L}/gu) || []).length;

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
            resumen.textContent = vigentes.length + (vigentes.length === 1 ? ' ticket' : ' tickets')
                + ' · ' + formatoBs(total)
                + (anuladas ? ' · ' + anuladas + (anuladas === 1 ? ' anulada' : ' anuladas') : '');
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

    // "Hoy" queda marcado mientras la lista muestra solo el día de hoy
    function marcarHoy() {
        hoy.classList.toggle('activo', desde.value === hoy.dataset.hoy && hasta.value === hoy.dataset.hoy);
    }

    function recargar() {
        // Si "hasta" quedó antes que "desde", se igualan
        if (hasta.value < desde.value) hasta.value = desde.value;
        marcarHoy();
        tableTickets.ajax.reload();
    }
    desde.addEventListener('change', recargar);
    hasta.addEventListener('change', recargar);
    hoy.addEventListener('click', function () {
        desde.value = hoy.dataset.hoy;
        hasta.value = hoy.dataset.hoy;
        recargar();
    });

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
                return letras(motivo) < 5 ? 'Escribe el motivo (al menos 5 letras).' : undefined;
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
