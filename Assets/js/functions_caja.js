var tableCaja = null;
var estadoCaja = null;       // última respuesta de Caja/getEstadoCaja
var modalCierreCaja = null;  // una sola instancia de la ventana de cierre

document.addEventListener('DOMContentLoaded', function () {
    cargarEstadoCaja();

    // El historial de cierres solo está en la pantalla del administrador
    if (!document.getElementById('tableCaja')) {
        return;
    }
    // "display" es lo que se ve; para buscar se usa el mismo texto y para ordenar, el dato sin formato
    const monto = (m, modo) => modo === 'display' ? formatoBs(m) : (modo === 'filter' ? formatoNumero(m) : Number(m));
    const fecha = (f, modo) => (modo === 'display' || modo === 'filter') ? (formatoFecha(f) || '—') : f;
    const numero = (n) => String(n).padStart(6, '0');
    tableCaja = crearTabla('#tableCaja', {
        url: base_url + '/Caja/getHistorialCaja',
        orden: [[0, 'desc']],
        buscar: 'Buscar por persona o fecha…',
        vacia: 'Todavía no hay cierres de caja.',
        columnas: [
            // El número va con seis cifras, como en el arqueo
            { data: 'id_caja', className: 'corto', render: (n, modo) => modo === 'display' ? '<span class="codigo">' + numero(n) + '</span>' : (modo === 'filter' ? numero(n) : Number(n)) },
            { data: 'cerro', render: $.fn.dataTable.render.text() },
            { data: 'fecha_apertura', className: 'corto', render: fecha },
            { data: 'fecha_cierre', className: 'corto', render: fecha },
            { data: 'efectivo_esperado', className: 'num', render: monto },
            { data: 'efectivo_declarado', className: 'num', render: monto },
            {
                data: 'diferencia', className: 'num',
                render: (d, modo) => modo === 'display' ? '<span class="' + claseDiferencia(d) + '">' + textoDiferencia(d) + '</span>'
                    : (modo === 'filter' ? textoDiferencia(d) : Number(d))
            },
            {
                // "Revisar" explica su motivo al pasar el mouse
                data: 'revisar', className: 'corto',
                render: (revisar, modo, caja) => modo === 'display'
                    ? estadoFila(!revisar, 'Normal', 'Revisar', { alerta: true, motivo: caja.motivo })
                    : (revisar ? 'Revisar' : 'Normal')
            }
        ]
    });
});

const params = new URLSearchParams(window.location.search);
if (params.get('aviso') === 'caja_cerrada') {
    Swal.fire({
        icon: 'info',
        title: 'Primero abre la caja',
        text: 'Para vender necesitas una caja abierta.'
    });
    // Limpia el parámetro para que no vuelva a salir la alerta si refrescas la página
    window.history.replaceState({}, document.title, window.location.pathname);
}

// "Sobran Bs 28.00", "Faltan Bs 5.00" o "Cuadra", como en el arqueo
function textoDiferencia(diferencia) {
    const d = Number(diferencia) || 0;
    return d === 0 ? 'Cuadra' : (d < 0 ? 'Faltan ' : 'Sobran ') + formatoBs(Math.abs(d));
}

// El color de la diferencia: oliva si cuadra, brasa si sobra y óxido si falta
function claseDiferencia(diferencia) {
    const d = Number(diferencia) || 0;
    return d === 0 ? 'text-success' : (d < 0 ? 'text-danger' : 'text-warning');
}

function cargarEstadoCaja() {
    fetch(base_url + '/Caja/getEstadoCaja')
        .then(response => {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(data => {
            estadoCaja = data;
            if (data.abierta) {
                document.getElementById('panelCajaCerrada').style.display = 'none';
                document.getElementById('panelCajaAbierta').style.display = 'block';
                document.getElementById('cajaFechaApertura').textContent = data.fecha_apertura;
                document.getElementById('cajaVentas').textContent = data.ventas;
                document.getElementById('cajaCobradoQr').textContent = formatoBs(data.cobrado_qr);
                const enlace = document.getElementById('enlaceArqueoParcial');
                if (enlace) {
                    enlace.href = base_url + '/Reportes/arqueoCaja/' + data.id_caja;
                }
            } else {
                document.getElementById('panelCajaAbierta').style.display = 'none';
                document.getElementById('panelCajaCerrada').style.display = 'block';
            }
        })
        .catch(error => {
            console.error('No se pudo cargar el estado de caja:', error);
            // Ante cualquier falla, mostramos el panel de "abrir caja" en vez de dejar la pantalla en blanco
            document.getElementById('panelCajaAbierta').style.display = 'none';
            document.getElementById('panelCajaCerrada').style.display = 'block';
        });
}

// El botón queda apagado mientras se abre la caja: un doble clic no manda dos veces
function abrirCaja(boton) {
    enviarUnaVez(boton, () => fetch(base_url + '/Caja/abrirCaja', { method: 'POST', body: new FormData() })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                Swal.fire({ icon: 'success', title: 'Caja abierta', text: result.msg }).then(() => location.reload());
            } else {
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        })
        .catch(error => {
            console.error('Error al abrir la caja:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo abrir la caja. Revisa la conexión e inténtalo de nuevo.' });
        }));
}

// Ventana de cierre: primero se escribe lo contado y después se confirma
function abrirModalCierreCaja() {
    document.getElementById('formCierreCaja').reset();
    document.getElementById('cierreError').textContent = '';
    mostrarPasoCierre('monto');
    // Recordar lo que entró por QR evita sumarlo al efectivo
    const qr = estadoCaja ? Number(estadoCaja.cobrado_qr) : 0;
    document.getElementById('cierreQr').textContent = qr > 0 ? 'No sumes los ' + formatoBs(qr) + ' que entraron por QR.' : '';

    if (!modalCierreCaja) {
        modalCierreCaja = new bootstrap.Modal(document.getElementById('modalCierreCaja'));
        $('#modalCierreCaja').on('shown.bs.modal', () => document.getElementById('efectivoDeclarado').focus());
    }
    modalCierreCaja.show();
}

function mostrarPasoCierre(paso) {
    document.getElementById('pasoMonto').style.display = paso === 'monto' ? '' : 'none';
    document.getElementById('pasoConfirmar').style.display = paso === 'confirmar' ? '' : 'none';
}

// El mismo formato que acepta el servidor: hasta seis cifras y dos decimales, con punto o con coma
function montoContado() {
    const texto = document.getElementById('efectivoDeclarado').value.trim().replace(',', '.');
    return /^\d{1,6}(\.\d{1,2})?$/.test(texto) ? Number(texto) : null;
}

function revisarCierre(e) {
    e.preventDefault();
    const monto = montoContado();
    if (monto === null) {
        document.getElementById('cierreError').textContent = 'Escribe el monto, por ejemplo 150.50.';
        document.getElementById('efectivoDeclarado').focus();
        return;
    }
    document.getElementById('cierreError').textContent = '';
    document.getElementById('cierreMonto').textContent = formatoBs(monto);
    mostrarPasoCierre('confirmar');
    document.getElementById('btnConfirmarCierre').focus();
}

function corregirCierre() {
    mostrarPasoCierre('monto');
    document.getElementById('efectivoDeclarado').focus();
}

function confirmarCierre() {
    const datos = new FormData();
    datos.append('efectivo_declarado', document.getElementById('efectivoDeclarado').value.trim());

    // El botón queda apagado mientras se cierra: un doble clic no manda el cierre dos veces
    enviarUnaVez(document.getElementById('btnConfirmarCierre'), () => fetch(base_url + '/Caja/cerrarCaja', { method: 'POST', body: datos })
        .then(response => response.json())
        .then(result => {
            if (!result.status) {
                // Por ejemplo, un monto mal escrito: se corrige en la misma ventana
                mostrarPasoCierre('monto');
                document.getElementById('cierreError').textContent = result.msg;
                return;
            }
            // El aviso sale cuando la ventana terminó de cerrarse, para que no se pisen
            $('#modalCierreCaja').one('hidden.bs.modal', () => avisarCierre(result));
            modalCierreCaja.hide();
        })
        .catch(error => {
            console.error('Error al cerrar caja:', error);
            mostrarPasoCierre('monto');
            document.getElementById('cierreError').textContent = 'No se pudo cerrar la caja. Revisa la conexión e inténtalo de nuevo.';
        }));
}

// La cajera solo ve lo que contó; el administrador ve el resultado y puede abrir el arqueo
function avisarCierre(result) {
    if (result.diferencia === undefined) {
        Swal.fire({ icon: 'success', title: 'Caja cerrada', text: 'Efectivo contado: ' + formatoBs(result.contado) })
            .then(() => location.reload());
        return;
    }
    const resultado = textoDiferencia(result.diferencia);
    Swal.fire({
        icon: result.es_anomalia ? 'warning' : 'success',
        title: 'Caja cerrada',
        text: resultado + (result.es_anomalia ? ' · revisar' : ''),
        showCancelButton: true,
        confirmButtonText: 'Ver arqueo',
        cancelButtonText: 'Listo'
    }).then(respuesta => {
        if (respuesta.isConfirmed) {
            window.open(base_url + '/Reportes/arqueoCaja/' + result.id_caja, '_blank');
        }
        location.reload();
    });
}

function reentrenarModelo() {
    Swal.fire({
        title: 'Reentrenar modelo de IA',
        text: 'Se usará el historial completo de cierres de caja para actualizar el modelo de detección de anomalías.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, reentrenar'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(base_url + '/Caja/reentrenarModelo', { method: 'POST' })
                .then(response => response.json())
                .then(result => {
                    result.status
                        ? Swal.fire({ icon: 'success', title: 'Listo', text: result.msg })
                        : Swal.fire({ icon: 'error', title: 'No se pudo reentrenar', text: result.msg });
                });
        }
    });
}
