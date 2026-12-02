// La pantalla Caja: a la izquierda el cajón (un dibujo en 3D hecho con CSS) y a la derecha lo que se hace, un paso
// a la vez: cerrada (abrir con el cambio inicial), abierta (lo del turno), contar (a ciegas), confirmar y fin.
// El dibujo solo acompaña: los datos y las reglas son los del servidor
var estadoCaja = null;   // última respuesta de Caja/getEstadoCaja
// Quien pidió menos movimiento en su computadora ve los estados sin animación
var cajaSinMovimiento = Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
var PASOS_CON_LA_CAJA_ABIERTA = ['abierta', 'contar', 'confirmar'];

function esperarCaja(ms) {
    return new Promise(listo => setTimeout(listo, cajaSinMovimiento ? 0 : ms));
}

document.addEventListener('DOMContentLoaded', () => {
    cargarEstadoCaja();
    // Enter en un monto hace lo mismo que el botón principal de su paso
    document.getElementById('fondoInicial').addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            abrirCaja(document.getElementById('btnAbrirCaja'));
        }
    });
    document.getElementById('efectivoDeclarado').addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            revisarCierre();
        }
    });
    // Un Enter que se quedó apretado desde el paso anterior no confirma el cierre: hay que pulsarlo otra vez
    document.getElementById('btnConfirmarCierre').addEventListener('keydown', (evento) => {
        if (evento.repeat) {
            evento.preventDefault();
        }
    });
    inclinarCajonConElMouse();
});

// Vender manda aquí cuando no hay caja abierta: la frase lo dice, sin un aviso que haya que cerrar
const params = new URLSearchParams(window.location.search);
if (params.get('aviso') === 'caja_cerrada') {
    const frase = document.getElementById('cajaFrase');
    frase.textContent = 'Para vender necesitas una caja abierta.';
    frase.classList.add('alerta');
    // Limpia el parámetro para que no vuelva a salir si refrescas la página
    window.history.replaceState({}, document.title, window.location.pathname);
}

// El estado va junto al título: "Cerrada" en gris y "Abierta" en verde (o en color de aviso)
function mostrarEstadoCaja(texto, clase) {
    const estado = document.getElementById('cajaEstado');
    estado.textContent = texto;
    estado.className = 'estado ' + clase;
}

function ocultarPasos() {
    document.querySelectorAll('#cajaPasos > section').forEach(seccion => { seccion.hidden = true; });
}

// Lo que se lee en voz alta a quien usa un lector de pantalla: se vacía antes, para que se anuncie aunque se repita
function anunciar(texto) {
    const anuncio = document.getElementById('cajaAnuncio');
    anuncio.textContent = '';
    if (texto) {
        setTimeout(() => { anuncio.textContent = texto; }, 50);
    }
}

// Muestra un solo paso a la derecha (o, si no se pudo cargar la caja, el aviso sin el cajón)
function mostrarPaso(paso) {
    document.querySelectorAll('#cajaPasos > section').forEach(seccion => {
        seccion.hidden = seccion.dataset.paso !== paso;
    });
    document.getElementById('cajaPantalla').hidden = paso === 'error';
    document.getElementById('panelCajaError').hidden = paso !== 'error';
    const abierta = PASOS_CON_LA_CAJA_ABIERTA.includes(paso);
    if (paso === 'error') {
        mostrarEstadoCaja('', '');
    } else if (abierta) {
        // Una caja que quedó abierta de un día anterior se marca en color, para que no pase inadvertida
        const dias = estadoCaja ? Number(estadoCaja.dias_abierta) || 0 : 0;
        mostrarEstadoCaja('Abierta', dias > 0 ? 'alerta' : 'activo');
    } else {
        mostrarEstadoCaja('Cerrada', 'inactivo');
    }
    // El arqueo parcial es de la caja abierta (solo el administrador tiene el enlace)
    const parcial = document.getElementById('enlaceArqueoParcial');
    if (parcial) {
        parcial.hidden = !abierta;
    }
}

// Pone el cajón como está la caja, sin animación: al volver a la pantalla no se repite la apertura
function ponerCajon(abierta) {
    const escena = document.getElementById('cajonEscena');
    escena.classList.add('quieta');
    escena.classList.toggle('abierta', abierta);
    escena.classList.remove('celebrando', 'cerrando', 'imprimiendo', 'impreso');
    void escena.offsetWidth;
    escena.classList.remove('quieta');
}

function cargarEstadoCaja() {
    return fetch(base_url + '/Caja/getEstadoCaja')
        .then(response => {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(data => {
            estadoCaja = data;
            ponerCajon(Boolean(data.abierta));
            if (!data.abierta) {
                mostrarPaso('cerrada');
                document.getElementById('fondoInicial').focus();
                return;
            }
            pintarTurno(data);
            mostrarPaso('abierta');
        })
        .catch(error => {
            console.error('No se pudo cargar el estado de caja:', error);
            // Sin saber si hay una caja abierta no se ofrece abrir ni cerrar: se ofrece reintentar
            mostrarPaso('error');
        });
}

// Lo del turno, sin el efectivo esperado ni el total vendido: el cierre es a ciegas
function pintarTurno(data) {
    // La fecha llega como "dd/mm/aaaa hh:mm"; si la caja es de hoy o de ayer, se dice así
    const dias = Number(data.dias_abierta) || 0;
    const hora = String(data.fecha_apertura).slice(-5);
    document.getElementById('cajaFechaApertura').textContent = dias === 0 ? 'Hoy, ' + hora : (dias === 1 ? 'Ayer, ' + hora : data.fecha_apertura);
    document.getElementById('cajaDesde').classList.toggle('alerta', dias > 0);
    document.getElementById('cajaDesdeNota').textContent = dias > 0 ? 'Quedó abierta de un día anterior' : '';
    // Los números suben hasta su valor: se ve cómo viene el turno
    contarHasta(document.getElementById('cajaVentas'), Number(data.ventas) || 0, n => String(Math.round(n)));
    contarHasta(document.getElementById('cajaCobradoQr'), Number(data.cobrado_qr) || 0, formatoBs);
    contarHasta(document.getElementById('cajaFondo'), Number(data.fondo_inicial) || 0, formatoBs);
    const enlace = document.getElementById('enlaceArqueoParcial');
    if (enlace) {
        enlace.href = base_url + '/Reportes/arqueoCaja/' + data.id_caja;
    }
}

// Un número que sube desde 0 hasta su valor en menos de un segundo; siempre termina en el valor exacto
function contarHasta(elemento, valor, formato) {
    if (cajaSinMovimiento || valor === 0) {
        elemento.textContent = formato(valor);
        return;
    }
    const inicio = performance.now();
    const paso = (ahora) => {
        const avance = Math.min(1, (ahora - inicio) / 700);
        elemento.textContent = avance < 1 ? formato(valor * (1 - Math.pow(1 - avance, 3))) : formato(valor);
        if (avance < 1) {
            requestAnimationFrame(paso);
        }
    };
    requestAnimationFrame(paso);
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
                // El cajón se abre ya con la caja abierta en la base, nunca antes
                return celebrarApertura().then(() => {
                    window.location.href = base_url + '/ventas';
                    return new Promise(() => {});
                });
            }
            // Por ejemplo, la caja ya se abrió en otra pestaña: el aviso lo dice y la pantalla se pone al día
            return Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg }).then(cargarEstadoCaja);
        })
        .catch(error => {
            console.error('Error al abrir la caja:', error);
            return revisarAperturaSinRespuesta();
        }));
}

// Sin respuesta no se sabe si la caja se abrió: se pregunta cómo quedó antes de decir nada
function revisarAperturaSinRespuesta() {
    return fetch(base_url + '/Caja/getEstadoCaja')
        .then(response => response.json())
        .then(data => {
            if (!data.abierta) {
                throw new Error('la caja sigue cerrada');
            }
            return Swal.fire({ icon: 'info', title: 'Caja abierta', text: 'La caja ya quedó abierta. Puedes ir a Vender.' }).then(cargarEstadoCaja);
        })
        .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo abrir la caja. Revisa la conexión e inténtalo de nuevo.' }));
}

// "¡A vender!": la llave gira, el cajón sale con los billetes, caen las monedas y suben unas chispas
async function celebrarApertura() {
    ocultarPasos();
    mostrarEstadoCaja('Abierta', 'activo');
    document.getElementById('cajonEscena').classList.add('abierta', 'celebrando');
    anunciar('Caja abierta. Pasando a Vender.');
    await esperarCaja(450);
    const aviso = document.getElementById('cajaAVender');
    aviso.hidden = false;
    void aviso.offsetWidth;
    aviso.classList.add('ver');
    await esperarCaja(1500);
}

// Cerrar la caja: primero se cuenta (a ciegas) y después se confirma, en la misma pantalla
function contarCajon() {
    const campo = document.getElementById('efectivoDeclarado');
    campo.value = '';
    document.getElementById('cierreError').textContent = '';
    // Recordar lo que entró por QR evita sumarlo al efectivo
    const qr = estadoCaja ? Number(estadoCaja.cobrado_qr) : 0;
    document.getElementById('cierreQr').textContent = qr > 0 ? 'No sumes los ' + formatoBs(qr) + ' que entraron por QR.' : '';
    mostrarPaso('contar');
    campo.focus();
}

function volverAlTurno() {
    mostrarPaso('abierta');
    document.getElementById('btnCerrarCaja').focus();
}

// El mismo formato que acepta el servidor: hasta seis cifras y dos decimales, con punto o con coma
function montoContado() {
    const texto = document.getElementById('efectivoDeclarado').value.trim().replace(',', '.');
    return /^\d{1,6}(\.\d{1,2})?$/.test(texto) ? Number(texto) : null;
}

function revisarCierre() {
    const monto = montoContado();
    const error = document.getElementById('cierreError');
    if (monto === null) {
        error.textContent = 'Escribe el monto, por ejemplo 150.50.';
        document.getElementById('efectivoDeclarado').focus();
        return;
    }
    error.textContent = '';
    document.getElementById('cierreMonto').textContent = formatoBs(monto);
    mostrarPaso('confirmar');
    document.getElementById('btnConfirmarCierre').focus();
}

// "Corregir" vuelve a lo contado sin borrarlo
function corregirCierre() {
    mostrarPaso('contar');
    document.getElementById('efectivoDeclarado').focus();
}

function errorDelCierre(texto) {
    mostrarPaso('contar');
    document.getElementById('cierreError').textContent = texto;
    document.getElementById('efectivoDeclarado').focus();
}

function confirmarCierre() {
    const idCaja = estadoCaja ? estadoCaja.id_caja : '';
    const datos = new FormData();
    // La caja que se está viendo: si desde otra pestaña se cerró o se abrió otra, el servidor no cierra nada
    datos.append('id_caja', idCaja);
    datos.append('efectivo_declarado', document.getElementById('efectivoDeclarado').value.trim());

    // El botón queda apagado mientras se cierra: un doble clic no manda el cierre dos veces
    enviarUnaVez(document.getElementById('btnConfirmarCierre'), () => fetch(base_url + '/Caja/cerrarCaja', { method: 'POST', body: datos })
        .then(response => response.json())
        .then(result => {
            if (!result.status) {
                if (result.caja_cambio) {
                    // La caja se cerró o cambió desde otra pestaña: el aviso lo dice y la pantalla se pone al día
                    return Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg }).then(cargarEstadoCaja);
                }
                // Por ejemplo, un monto mal escrito: se corrige en el mismo paso
                errorDelCierre(result.msg);
                return;
            }
            estadoCaja = { abierta: false };
            return animarCierre(result);
        }, error => {
            console.error('Error al cerrar caja:', error);
            return revisarCierreSinRespuesta(idCaja);
        }));
}

// Sin respuesta no se sabe si la caja se cerró: se pregunta cómo quedó antes de decir nada
function revisarCierreSinRespuesta(idCaja) {
    return fetch(base_url + '/Caja/getEstadoCaja')
        .then(response => response.json())
        .then(data => {
            if (data.abierta && data.id_caja === idCaja) {
                errorDelCierre('No se pudo cerrar la caja. Revisa la conexión e inténtalo de nuevo.');
                return;
            }
            return Swal.fire({ icon: 'info', title: 'Caja cerrada', text: 'La caja ya quedó cerrada.' })
                .then(cargarEstadoCaja);
        })
        .catch(() => errorDelCierre('No se pudo cerrar la caja. Revisa la conexión e inténtalo de nuevo.'));
}

// El cajón entra, la llave cierra y el comprobante sale por la ranura de arriba
async function animarCierre(result) {
    llenarComprobante(result);
    anunciar('');
    ocultarPasos();
    mostrarEstadoCaja('Cerrada', 'inactivo');
    const parcial = document.getElementById('enlaceArqueoParcial');
    if (parcial) {
        parcial.hidden = true;
    }
    const escena = document.getElementById('cajonEscena');
    escena.classList.add('cerrando');
    escena.classList.remove('abierta');
    await esperarCaja(600);
    escena.classList.add('imprimiendo');
    await esperarCaja(1700);
    escena.classList.remove('imprimiendo', 'cerrando');
    escena.classList.add('impreso');
    mostrarFin(result);
}

// El comprobante de la pantalla: lo que quien cierra ya sabe, sin el resultado del cuadre
function llenarComprobante(result) {
    const corta = (fecha) => String(fecha || '').slice(0, 5) + ' ' + String(fecha || '').slice(-5);
    const lineas = [
        ['titulo', 'CHICKEN LINDO'],
        ['fila', 'CIERRE', 'N.º ' + String(result.id_caja).padStart(6, '0')],
        ['raya'],
        ['fila', 'Abrió', corta(result.apertura)],
        ['fila', 'Cerró', corta(result.cierre)],
        ['fila', 'Ventas', String(result.ventas)],
        ['raya'],
        ['texto', 'Efectivo contado'],
        ['grande', formatoBs(result.contado)],
    ];
    document.getElementById('cajonPapel').replaceChildren(...lineas.map(([clase, ...textos]) => {
        const linea = document.createElement('div');
        linea.className = clase;
        textos.forEach(texto => {
            const parte = document.createElement('span');
            parte.textContent = texto;
            linea.appendChild(parte);
        });
        return linea;
    }));
}

// La cajera solo ve lo que contó; el administrador ve el resultado y puede abrir el arqueo
function mostrarFin(result) {
    document.getElementById('finContado').textContent = formatoBs(result.contado);
    const esAdministrador = result.diferencia !== undefined;
    const resultado = document.getElementById('finResultado');
    const motivo = document.getElementById('finMotivo');
    document.getElementById('finNota').hidden = esAdministrador;
    resultado.hidden = !esAdministrador;
    motivo.hidden = true;
    if (esAdministrador) {
        // El resultado, con la regla: si la diferencia pasa la tolerancia (o la IA lo marca), queda para revisar
        const regla = result.es_anomalia ? ' · revisar' : (Number(result.diferencia) === 0 ? '' : ' · dentro de la tolerancia (' + formatoBs(result.tolerancia) + ')');
        resultado.textContent = textoDiferencia(result.diferencia) + regla;
        resultado.className = 'cr-resultado ' + (result.es_anomalia ? 'revisar' : 'bien');
        if (result.es_anomalia && result.motivo) {
            motivo.textContent = result.motivo;
            motivo.hidden = false;
        }
        const enlace = document.getElementById('enlaceVerArqueo');
        if (enlace) {
            enlace.href = base_url + '/Reportes/arqueoCaja/' + result.id_caja;
        }
    }
    mostrarPaso('fin');
    document.getElementById('btnListoCierre').focus();
    // Lo mismo, en voz alta (el foco queda en "Listo")
    anunciar('Caja cerrada. Efectivo contado: ' + formatoBs(result.contado) + '. '
        + (esAdministrador ? resultado.textContent + '.' + (motivo.hidden ? '' : ' ' + motivo.textContent) : 'El cuadre lo revisa el administrador.'));
}

// "Listo": la pantalla vuelve a "Caja cerrada", lista para abrir otra
function terminarCierre() {
    document.getElementById('fondoInicial').value = '';
    document.getElementById('efectivoDeclarado').value = '';
    cargarEstadoCaja();
}

// El cajón sigue un poco al mouse, como un objeto de verdad (no si se pidió menos movimiento)
function inclinarCajonConElMouse() {
    if (cajaSinMovimiento) {
        return;
    }
    const pantalla = document.getElementById('cajaPantalla');
    const escena = document.getElementById('cajonEscena');
    const objeto = document.getElementById('cajonObjeto');
    let x = 0, y = 0, metaX = 0, metaY = 0, andando = false, escala = '1';
    const mover = () => {
        x += (metaX - x) * 0.08;
        y += (metaY - y) * 0.08;
        // Se cambia solo el giro del objeto: sus piezas no tienen que volver a calcular sus estilos
        objeto.style.transform = 'scale3d(' + escala + ', ' + escala + ', ' + escala + ') rotateX(' + (-24 - y * 7).toFixed(2) + 'deg) rotateY(' + (-22 + x * 12).toFixed(2) + 'deg)';
        if (Math.abs(metaX - x) > 0.001 || Math.abs(metaY - y) > 0.001) {
            requestAnimationFrame(mover);
        } else {
            andando = false;
        }
    };
    const andar = () => {
        if (!andando) {
            andando = true;
            // El tamaño del cajón depende del ancho de la pantalla (estilos): se lee al empezar a moverse
            escala = getComputedStyle(escena).getPropertyValue('--escala').trim() || '1';
            requestAnimationFrame(mover);
        }
    };
    pantalla.addEventListener('mousemove', (evento) => {
        const r = escena.getBoundingClientRect();
        metaX = Math.max(-1, Math.min(1, (evento.clientX - r.left) / r.width * 2 - 1));
        metaY = Math.max(-1, Math.min(1, (evento.clientY - r.top) / r.height * 2 - 1));
        andar();
    });
    pantalla.addEventListener('mouseleave', () => {
        metaX = 0;
        metaY = 0;
        andar();
    });
}
