var estadoCaja = null;       // última respuesta de Caja/getEstadoCaja
var modalCierreCaja = null;  // una sola instancia de la ventana de cierre

document.addEventListener('DOMContentLoaded', cargarEstadoCaja);
// Enter en el cambio inicial abre la caja, como el botón
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('fondoInicial').addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            abrirCaja(document.querySelector('#panelCajaCerrada .btn-primary'));
        }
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

// Muestra solo uno de los paneles de la pantalla: Cerrada, Abierta o Error
function mostrarPanelCaja(cual) {
    ['Cerrada', 'Abierta', 'Error'].forEach(nombre => {
        document.getElementById('panelCaja' + nombre).hidden = nombre !== cual;
    });
}

// El estado va junto al título: "Cerrada" en gris y "Abierta" en verde (o en color de aviso)
function mostrarEstadoCaja(texto, clase) {
    const estado = document.getElementById('cajaEstado');
    estado.textContent = texto;
    estado.className = 'estado ' + clase;
}

function cargarEstadoCaja() {
    fetch(base_url + '/Caja/getEstadoCaja')
        .then(response => {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(data => {
            estadoCaja = data;
            if (!data.abierta) {
                mostrarEstadoCaja('Cerrada', 'inactivo');
                mostrarPanelCaja('Cerrada');
                return;
            }
            // La fecha llega como "dd/mm/aaaa hh:mm"; si la caja es de hoy o de ayer, se dice así
            const dias = Number(data.dias_abierta) || 0;
            const hora = String(data.fecha_apertura).slice(-5);
            document.getElementById('cajaFechaApertura').textContent = dias === 0 ? 'Hoy, ' + hora : (dias === 1 ? 'Ayer, ' + hora : data.fecha_apertura);
            // Una caja que quedó abierta de un día anterior se marca en color, para que no pase inadvertida
            document.getElementById('cajaDesde').classList.toggle('alerta', dias > 0);
            document.getElementById('cajaDesdeNota').textContent = dias > 0 ? 'Quedó abierta de un día anterior' : '';
            document.getElementById('cajaVentas').textContent = data.ventas;
            document.getElementById('cajaCobradoQr').textContent = formatoBs(data.cobrado_qr);
            document.getElementById('cajaFondo').textContent = formatoBs(data.fondo_inicial);
            const enlace = document.getElementById('enlaceArqueoParcial');
            if (enlace) {
                enlace.href = base_url + '/Reportes/arqueoCaja/' + data.id_caja;
            }
            mostrarEstadoCaja('Abierta', dias > 0 ? 'alerta' : 'activo');
            mostrarPanelCaja('Abierta');
        })
        .catch(error => {
            console.error('No se pudo cargar el estado de caja:', error);
            // Sin saber si hay una caja abierta no se ofrece abrir ni cerrar: se ofrece reintentar
            mostrarEstadoCaja('', '');
            mostrarPanelCaja('Error');
        });
}

// "Sin cambio": la caja se abre con Bs 0.00
function sinCambio() {
    const campo = document.getElementById('fondoInicial');
    campo.value = '0.00';
    document.getElementById('fondoError').textContent = '';
    campo.focus();
}

// Al abrir la caja se pasa directo a Vender, que es a lo que se viene. El botón queda apagado
// mientras se abre (un doble clic no manda dos veces) y también mientras carga la otra pantalla.
// El cambio inicial se pregunta siempre: si no hay, se escribe 0 o se pulsa "Sin cambio"
function abrirCaja(boton) {
    const campo = document.getElementById('fondoInicial');
    const error = document.getElementById('fondoError');
    const texto = campo.value.trim();
    if (!/^\d{1,6}([.,]\d{1,2})?$/.test(texto)) {
        error.textContent = texto === '' ? 'Escribe con cuánto cambio empiezas (o pulsa "Sin cambio").' : 'Escribe el monto, por ejemplo 100.50.';
        campo.focus();
        return;
    }
    error.textContent = '';
    const datos = new FormData();
    datos.append('fondo_inicial', texto);
    enviarUnaVez(boton, () => fetch(base_url + '/Caja/abrirCaja', { method: 'POST', body: datos })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                window.location.href = base_url + '/ventas';
                return new Promise(() => {});
            }
            // Por ejemplo, la caja ya se abrió en otra pestaña: el aviso lo dice y la pantalla se pone al día
            return Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg }).then(cargarEstadoCaja);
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
    // La caja que se está viendo: si desde otra pestaña se cerró o se abrió otra, el servidor no cierra nada
    datos.append('id_caja', estadoCaja ? estadoCaja.id_caja : '');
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
    // El resultado, con la regla: si la diferencia pasa la tolerancia, queda para revisar
    const resultado = textoDiferencia(result.diferencia);
    const regla = result.es_anomalia ? ' · revisar' : (Number(result.diferencia) === 0 ? '' : ' · dentro de la tolerancia (' + formatoBs(result.tolerancia) + ')');
    Swal.fire({
        icon: result.es_anomalia ? 'warning' : 'success',
        title: 'Caja cerrada',
        text: resultado + regla,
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
