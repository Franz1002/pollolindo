// Pantalla Contar el inventario: se escribe lo que hay de cada cosa (el pollo en pollos enteros y presas sueltas;
// cada bebida en unidades). No se muestra lo que dice el sistema, para que no influya al contar (como el cierre de
// caja, a ciegas): al guardar se ve la diferencia. Lo que se deja vacío no se cuenta. Se guarda todo junto, o nada
const PRESAS_POR_POLLO = 8;
var claveConteo = null;      // la del conteo que se está guardando: si hay que reenviarlo, viaja la misma
var conteoGuardado = false;
var conteoEnviando = false;  // mientras se guarda, nada se puede cambiar ni volver a enviar
var resultadosConteo = [];

function nuevaClave() {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
}

// Un campo para escribir un número entero, con su palabra al lado ("pollos", "presas", "unidades")
function campoDeConteo(id, palabra, nombreId) {
    const campo = document.createElement('input');
    campo.type = 'text';
    campo.inputMode = 'numeric';
    campo.maxLength = 5;
    campo.autocomplete = 'off';
    campo.className = 'form-control';
    campo.id = id;
    campo.setAttribute('aria-labelledby', nombreId + ' ' + id + '-palabra');
    const etiqueta = document.createElement('label');
    etiqueta.htmlFor = id;
    etiqueta.id = id + '-palabra';
    etiqueta.textContent = palabra;
    return [campo, etiqueta];
}

// Una fila por artículo: el nombre (como texto) y sus campos
function filaDeConteo(articulo) {
    const fila = document.createElement('div');
    fila.className = 'conteo-fila';
    fila.dataset.id = articulo.id;
    fila.dataset.tipo = articulo.tipo;
    const nombre = document.createElement('span');
    nombre.className = 'nombre';
    nombre.id = 'ct-nombre-' + articulo.id;
    nombre.textContent = articulo.nombre;
    const campos = document.createElement('div');
    campos.className = 'conteo-campos';
    if (articulo.tipo === 'pollo') {
        campos.append(...campoDeConteo('ct-' + articulo.id + '-pollos', 'pollos enteros', nombre.id),
            ...campoDeConteo('ct-' + articulo.id + '-presas', 'presas sueltas', nombre.id));
    } else {
        campos.append(...campoDeConteo('ct-' + articulo.id, 'unidades', nombre.id));
    }
    // Por qué no se entiende (solo se ve si la fila está mal)
    const nota = document.createElement('span');
    nota.className = 'conteo-nota';
    nota.id = 'ct-nota-' + articulo.id;
    campos.appendChild(nota);
    fila.append(nombre, campos);
    return fila;
}

// Mientras se guarda, o mientras no se sabe si se guardó, los números no se pueden cambiar
function fijarCampos(fijos) {
    document.querySelectorAll('#ctContar input').forEach(campo => { campo.disabled = fijos; });
}

// Lo que dice una fila: null si está vacía (no se cuenta), false si algo no se entiende, o la cantidad en presas
// o unidades. En el pollo, un campo vacío vale 0 si el otro tiene algo
function cantidadDe(fila) {
    const textos = Array.from(fila.querySelectorAll('input')).map(campo => campo.value.trim());
    if (textos.every(texto => texto === '')) return null;
    if (textos.some(texto => texto !== '' && !/^\d{1,5}$/.test(texto))) return false;
    const numeros = textos.map(texto => texto === '' ? 0 : Number(texto));
    const cantidad = fila.dataset.tipo === 'pollo' ? numeros[0] * PRESAS_POR_POLLO + numeros[1] : numeros[0];
    return cantidad <= 99999 ? cantidad : false;
}

function filasDeConteo() {
    return Array.from(document.querySelectorAll('#ctContar .conteo-fila'));
}

// Cada fila se marca (escrita o mal escrita, con el porqué), la cabecera dice cuánto se contó y Guardar se enciende
// si hay algo (nunca mientras se está guardando)
function alEscribir() {
    let contados = 0;
    let malos = 0;
    filasDeConteo().forEach(function (fila) {
        const cantidad = cantidadDe(fila);
        fila.classList.toggle('lleno', typeof cantidad === 'number');
        fila.classList.toggle('mal', cantidad === false);
        fila.querySelectorAll('input').forEach(campo => campo.setAttribute('aria-invalid', cantidad === false ? 'true' : 'false'));
        const nota = fila.querySelector('.conteo-nota');
        const numeros = Array.from(fila.querySelectorAll('input')).every(campo => /^\d{0,5}$/.test(campo.value.trim()));
        nota.textContent = cantidad === false ? (numeros ? 'Es demasiado' : 'Solo números enteros') : '';
        if (typeof cantidad === 'number') contados++;
        if (cantidad === false) malos++;
    });
    document.getElementById('ctCuantos').textContent = contados === 0 ? '' : contados + (contados === 1 ? ' contado' : ' contados');
    document.getElementById('ctGuardar').disabled = conteoEnviando || conteoGuardado || contados === 0 || malos > 0;
}

// Enter o flecha abajo pasan al campo siguiente; flecha arriba, al anterior
function alPulsar(evento) {
    const campos = Array.from(document.querySelectorAll('#ctContar input'));
    const paso = evento.key === 'Enter' || evento.key === 'ArrowDown' ? 1 : (evento.key === 'ArrowUp' ? -1 : 0);
    if (paso !== 0) {
        evento.preventDefault();
        const otro = campos[campos.indexOf(evento.target) + paso];
        if (otro) otro.focus();
    }
}

// Una lista de "artículo: cantidad", armada siempre como texto
function listaDelConteo(filas) {
    const caja = document.createElement('div');
    caja.className = 'lista-cambios';
    filas.forEach(([que, valor]) => {
        const fila = document.createElement('div');
        const nombre = document.createElement('span');
        nombre.textContent = que;
        const dato = document.createElement('b');
        dato.textContent = valor;
        fila.append(nombre, dato);
        caja.appendChild(fila);
    });
    return caja;
}

// Antes de guardar se muestra lo que se contó, para atajar un error de tipeo
function confirmarConteo() {
    const contados = filasDeConteo().map(fila => ({ fila, cantidad: cantidadDe(fila) })).filter(c => typeof c.cantidad === 'number');
    if (!contados.length || conteoGuardado) {
        return;
    }
    Swal.fire({
        icon: 'question',
        titleText: '¿Guardar el conteo?',
        html: listaDelConteo(contados.map(c => [c.fila.querySelector('.nombre').textContent, formatoCantidad(c.cantidad, c.fila.dataset.tipo)])),
        showCancelButton: true,
        confirmButtonText: 'Sí, guardar',
        cancelButtonText: 'Corregir'
    }).then(function (respuesta) {
        if (respuesta.isConfirmed) {
            guardarConteo(contados);
        }
    });
}

function guardarConteo(contados) {
    if (!claveConteo) {
        claveConteo = nuevaClave();
    }
    const ultimo = Number(document.getElementById('ctContar').dataset.ultimo);
    const cuerpo = {
        clave: claveConteo,
        // Hasta dónde llegaba el historial al abrir la pantalla: el servidor avisa si mientras tanto se movió algo
        visto: Number.isInteger(ultimo) ? ultimo : undefined,
        conteos: contados.map(c => ({ id_articulo: Number(c.fila.dataset.id), cantidad: c.cantidad }))
    };
    conteoEnviando = true;
    fijarCampos(true);
    enviarUnaVez(document.getElementById('ctGuardar'), () => fetch(base_url + '/Inventario/guardarConteo', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(cuerpo)
    })
        .then(response => response.json())
        .then(result => {
            conteoEnviando = false;
            if (!result.status) {
                // No se guardó nada: se puede corregir
                fijarCampos(false);
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
                return;
            }
            if (conteoGuardado) {
                return;
            }
            conteoGuardado = true;
            claveConteo = null;
            mostrarResultado(result.resultados || [], result.movidos || []);
        }, () => {
            // Sin respuesta no se sabe si se guardó: los números quedan fijos y al volver a guardar viaja la misma
            // clave, así no se guarda dos veces
            conteoEnviando = false;
            Swal.fire({ icon: 'warning', title: 'No llegó la respuesta', text: 'Pulsa "Guardar conteo" otra vez: si ya se había guardado, no se guarda dos veces.' });
        })).then(alEscribir);   // al terminar (enviarUnaVez enciende el botón), Guardar queda como corresponde
}

// Después de guardar: lo que decía el sistema, lo contado y la diferencia de cada cosa. Si mientras se contaba se
// vendió o salió algo de lo contado, se avisa: la diferencia puede venir de ahí
function mostrarResultado(resultados, movidos) {
    resultadosConteo = resultados;
    const aviso = document.getElementById('ctMovidos');
    const lista = Array.isArray(movidos) ? movidos : [];
    aviso.textContent = lista.length ? 'Mientras contabas hubo ventas o salidas de: ' + lista.join(', ') + '. Si la diferencia no se entiende, vuelve a contarlo cuando no se esté vendiendo.' : '';
    aviso.hidden = lista.length === 0;
    document.getElementById('ctContar').hidden = true;
    document.getElementById('ctResultado').hidden = false;
    document.getElementById('ctCuantos').textContent = '';
    // Ya no hay nada que guardar (enviarUnaVez vuelve a encender el botón al terminar: por eso se esconde)
    document.getElementById('ctGuardar').hidden = true;
    const texto = (valor) => $.fn.dataTable.render.text().display(valor);
    crearTabla('#tablaConteo', {
        lista: () => resultadosConteo,
        orden: [],
        buscar: 'Buscar…',
        vacia: 'No se contó nada.',
        columnas: [
            { data: 'nombre', render: (nombre) => texto(nombre) },
            {
                data: 'antes', className: 'num',
                render: (antes, modo, r) => (modo === 'sort' || modo === 'type') ? antes : (r.primero ? '—' : texto(formatoCantidad(antes, r.tipo)))
            },
            {
                data: 'contado', className: 'num',
                render: (contado, modo, r) => (modo === 'sort' || modo === 'type') ? contado : texto(formatoCantidad(contado, r.tipo))
            },
            {
                data: null,
                render: function (dato, modo, r) {
                    const diferencia = r.contado - r.antes;
                    // El primer conteo es el punto de partida: no hay con qué comparar
                    const palabra = r.primero ? 'Primer conteo' : (diferencia === 0 ? 'Cuadra'
                        : (diferencia < 0 ? 'Faltan ' : 'Sobran ') + formatoCantidad(Math.abs(diferencia), r.tipo));
                    if (modo !== 'display') return palabra;
                    if (r.primero) return estadoFila(false, '', palabra);
                    return diferencia === 0 ? estadoFila(true, palabra, '') : estadoFila(false, '', palabra, { alerta: true });
                }
            }
        ]
    });
    document.getElementById('ctResultado').scrollIntoView({ block: 'start' });
}

document.addEventListener('DOMContentLoaded', function () {
    const contar = document.getElementById('ctContar');
    const articulos = JSON.parse(contar.dataset.articulos || '[]');
    articulos.forEach(function (articulo) {
        document.getElementById(articulo.tipo === 'pollo' ? 'ctPollo' : 'ctLista').appendChild(filaDeConteo(articulo));
    });
    contar.addEventListener('input', alEscribir);
    contar.addEventListener('keydown', function (evento) { if (evento.target.matches('input')) alPulsar(evento); });
    document.getElementById('ctGuardar').addEventListener('click', confirmarConteo);
    const primero = contar.querySelector('input');
    if (primero) primero.focus();

    // Si se sale con algo escrito y sin guardar, el navegador pregunta. Si la sesión terminó no (sesion.js):
    // la pantalla tiene que poder volver sola al login
    window.addEventListener('beforeunload', function (evento) {
        const escrito = filasDeConteo().some(fila => cantidadDe(fila) !== null);
        if (escrito && !conteoGuardado && !window.sesionTerminada) {
            evento.preventDefault();
            evento.returnValue = '';
        }
    });
});
