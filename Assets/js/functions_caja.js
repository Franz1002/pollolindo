var tableCaja = null;
var estadoCaja = null;       // última respuesta de Caja/getEstadoCaja
var modalCierreCaja = null;  // una sola instancia de la ventana de cierre

document.addEventListener('DOMContentLoaded', function () {
    cargarEstadoCaja();

    // El historial de cierres solo está en la pantalla del administrador
    if (!document.getElementById('tableCaja')) {
        return;
    }
    tableCaja = $('#tableCaja').dataTable({
        "aProcessing": true,
        "aServerSide": true,
        "ajax": {
            "url": base_url + "/Caja/getHistorialCaja",
            "dataSrc": "",
            "error": function (xhr) {
                console.log('Error cargando historial de caja:', xhr.responseText);
                document.querySelector('#tableCaja tbody').innerHTML =
                    '<tr><td colspan="8" class="text-center">No se pudo cargar el historial. Intenta recargar la página.</td></tr>';
            }
        },
        "columns": [
            { data: "id_caja" },
            { data: "responsable", render: $.fn.dataTable.render.text() },
            // Se ve con el formato común; para ordenar se usa el dato sin formato
            { data: "fecha_apertura", render: (f, modo) => modo === 'display' ? formatoFecha(f) : f },
            { data: "fecha_cierre", render: (f, modo) => modo === 'display' ? (formatoFecha(f) || '—') : f },
            { data: "efectivo_esperado", render: (m, modo) => modo === 'display' ? formatoBs(m) : Number(m) },
            { data: "efectivo_declarado", render: (m, modo) => modo === 'display' ? formatoBs(m) : Number(m) },
            { data: "diferencia", render: (d, modo) => modo === 'display' ? textoDiferencia(d) : Number(d) },
            { data: "estado_texto" }
        ],
        "responsive": true,
        "bDestroy": true,
        "order": [[0, "desc"]]
    });
});

const params = new URLSearchParams(window.location.search);
if (params.get('aviso') === 'caja_cerrada') {
    Swal.fire({
        icon: 'info',
        title: 'Primero abre la caja',
        text: 'Para registrar ventas necesitas aperturar caja.'
    });
    // Limpia el parámetro para que no vuelva a salir la alerta si refrescas la página
    window.history.replaceState({}, document.title, window.location.pathname);
}

// "Sobran Bs 28.00", "Faltan Bs 5.00" o "Cuadra", como en el arqueo
function textoDiferencia(diferencia) {
    const d = Number(diferencia) || 0;
    return d === 0 ? 'Cuadra' : (d < 0 ? 'Faltan ' : 'Sobran ') + formatoBs(Math.abs(d));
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
            // Ante cualquier falla, mostramos el panel de "aperturar caja" en vez de dejar la pantalla en blanco
            document.getElementById('panelCajaAbierta').style.display = 'none';
            document.getElementById('panelCajaCerrada').style.display = 'block';
        });
}

function abrirCaja() {
    fetch(base_url + '/Caja/abrirCaja', { method: 'POST', body: new FormData() })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                Swal.fire({ icon: 'success', title: '¡Listo!', text: result.msg }).then(() => location.reload());
            } else {
                Swal.fire({ icon: 'warning', title: 'Aviso', text: result.msg });
            }
        });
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
    const boton = document.getElementById('btnConfirmarCierre');
    boton.disabled = true;
    const datos = new FormData();
    datos.append('efectivo_declarado', document.getElementById('efectivoDeclarado').value.trim());

    fetch(base_url + '/Caja/cerrarCaja', { method: 'POST', body: datos })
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
        })
        .finally(() => {
            boton.disabled = false;
        });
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
