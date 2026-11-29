// Pantalla "Cambiar precios": todos los productos activos con su precio listo para escribir encima.
// Los cambios se guardan juntos: todos o ninguno. Los precios los revisa el servidor; aquí se marcan
// antes los que no se entienden, con la misma regla.

const precios = {
    productos: [],         // la carta: [{ id, nombre, categoria, precio }], el precio como lo guarda la base ("16.00")
    escrito: new Map(),    // id -> lo que se escribió en lugar del precio
    guardando: false,
    dudoso: false          // se mandó a guardar, la respuesta no llegó y todavía no se sabe qué quedó
};

// Cuánto se espera una respuesta, en milisegundos
const ESPERA_PRECIOS = 15000;

// De lo que entrega el servidor a lo que usa la pantalla
function leerCarta(filas) {
    return filas.map((p) => ({ id: Number(p.id_menu), nombre: p.nombre_menu, categoria: p.nombre_categoria, precio: p.precio_menu }));
}

// Un precio escrito con punto o con coma, en centavos: hasta cinco cifras, hasta dos decimales y mayor a 0.
// Si no se entiende, null
function enCentavos(texto) {
    const precio = String(texto).trim().replace(',', '.');
    const centavos = /^\d{1,5}(\.\d{1,2})?$/.test(precio) ? Math.round(Number(precio) * 100) : 0;
    return centavos > 0 ? centavos : null;
}

// Un precio como se escribe en su campo y como viaja al servidor: "1234.50", sin separador de miles
function paraEscribir(precio) {
    return formatoNumero(precio).replace(/,/g, '');
}

// Lo que se escribió y todavía no se guardó. "nuevo" es null si no se entiende
function cambiosPendientes() {
    return precios.productos.filter((p) => precios.escrito.has(p.id)).map((p) => ({
        id: p.id,
        nombre: p.nombre,
        antes: p.precio,
        nuevo: enCentavos(precios.escrito.get(p.id))
    })).filter((c) => c.nuevo !== Math.round(Number(c.antes) * 100));
}

const campoDe = (id) => document.getElementById('precio-' + id);

// ---------- Lo que se ve ----------

// Arma la lista por categorías. Los campos quedan con lo que se haya escrito
function pintarLista() {
    const lista = document.getElementById('prLista');
    lista.replaceChildren();
    if (!precios.productos.length) {
        const vacia = document.createElement('p');
        vacia.className = 'frase';
        vacia.textContent = 'No hay productos activos.';
        lista.appendChild(vacia);
    }
    let categoria = null;
    precios.productos.forEach((p) => {
        if (p.categoria !== categoria) {
            categoria = p.categoria;
            const titulo = document.createElement('h2');
            titulo.className = 'precios-grupo';
            titulo.textContent = categoria;
            lista.appendChild(titulo);
        }
        const fila = document.createElement('div');
        fila.className = 'precio-fila';
        const nombre = document.createElement('label');
        nombre.htmlFor = 'precio-' + p.id;
        nombre.textContent = p.nombre;
        const nota = document.createElement('span');
        nota.className = 'precio-nota';
        nota.id = 'nota-' + p.id;
        const campo = document.createElement('input');
        campo.type = 'text';
        campo.inputMode = 'decimal';
        campo.autocomplete = 'off';
        campo.maxLength = 8;
        campo.className = 'form-control';
        campo.id = 'precio-' + p.id;
        campo.dataset.id = p.id;
        campo.setAttribute('aria-describedby', 'nota-' + p.id);
        campo.value = precios.escrito.has(p.id) ? precios.escrito.get(p.id) : paraEscribir(p.precio);
        fila.append(nombre, nota, campo);
        lista.appendChild(fila);
        pintarFila(p.id);
    });
    pintarCabecera();
}

// Marca una fila: si cambió, muestra el precio de antes; si no se entiende, dice cómo se escribe (eso, al
// salir del campo: mientras se escribe, "16." todavía no es un error)
function pintarFila(id, escribiendo) {
    const cambio = cambiosPendientes().find((c) => c.id === id);
    const campo = campoDe(id);
    const fila = campo.parentElement;
    const mal = cambio !== undefined && cambio.nuevo === null && !escribiendo;
    fila.classList.toggle('cambio', cambio !== undefined && !mal);
    fila.classList.toggle('mal', mal);
    campo.setAttribute('aria-invalid', mal ? 'true' : 'false');
    document.getElementById('nota-' + id).textContent = cambio === undefined ? '' : (mal ? 'Por ejemplo 16.50' : 'Antes ' + formatoBs(cambio.antes));
}

// La cabecera dice cuántos precios cambiaron; sin cambios, los botones están apagados. Mientras no se sepa
// si lo que se mandó se guardó, no se puede escribir ni deshacer: solo volver a comprobar
function pintarCabecera() {
    const n = cambiosPendientes().length;
    const quieta = precios.guardando || precios.dudoso;
    let texto = n === 0 ? '' : (n === 1 ? '1 cambio sin guardar' : n + ' cambios sin guardar');
    if (precios.guardando) {
        texto = precios.dudoso ? 'comprobando…' : 'guardando…';
    } else if (precios.dudoso) {
        texto = 'no se sabe si se guardó';
    }
    document.getElementById('prCuantos').textContent = texto;
    document.getElementById('prGuardarTexto').textContent = precios.dudoso && !precios.guardando ? 'Comprobar otra vez' : 'Guardar';
    document.getElementById('prDeshacer').disabled = n === 0 || quieta;
    document.getElementById('prGuardar').disabled = precios.guardando || (n === 0 && !precios.dudoso);
    document.querySelectorAll('#prLista input').forEach((campo) => { campo.disabled = quieta; });
}

// ---------- Escribir ----------

function alEscribir(campo) {
    const id = Number(campo.dataset.id);
    const producto = precios.productos.find((p) => p.id === id);
    // Si vuelve a quedar como estaba, no es un cambio
    if (enCentavos(campo.value) === Math.round(Number(producto.precio) * 100)) {
        precios.escrito.delete(id);
    } else {
        precios.escrito.set(id, campo.value);
    }
    pintarFila(id, true);
    pintarCabecera();
}

// Al entrar al campo queda todo seleccionado: se escribe encima. El clic del mouse quita la selección, por
// eso se repite un instante después; si ya se empezó a escribir, no se toca
function alEntrar(campo) {
    const valor = campo.value;
    campo.select();
    setTimeout(() => {
        if (document.activeElement === campo && campo.value === valor) campo.select();
    }, 0);
}

// Al salir del campo el precio queda escrito como todos ("20" → "20.00") y, si no se entiende, se marca
function alSalir(campo) {
    const centavos = enCentavos(campo.value);
    if (centavos !== null) {
        campo.value = paraEscribir(centavos / 100);
        alEscribir(campo);
    }
    pintarFila(Number(campo.dataset.id));
}

// Enter o flecha abajo pasan al precio siguiente, flecha arriba al anterior; Esc deja el precio como estaba
function alPulsar(evento, campo) {
    const campos = Array.from(document.querySelectorAll('#prLista input'));
    const siguiente = evento.key === 'Enter' || evento.key === 'ArrowDown' ? 1 : (evento.key === 'ArrowUp' ? -1 : 0);
    if (siguiente !== 0) {
        evento.preventDefault();
        const otro = campos[campos.indexOf(campo) + siguiente];
        if (otro) otro.focus();
    } else if (evento.key === 'Escape') {
        const producto = precios.productos.find((p) => p.id === Number(campo.dataset.id));
        campo.value = paraEscribir(producto.precio);
        alEscribir(campo);
        campo.select();
    }
}

// Deja todo como estaba. Con varios cambios pregunta, para no perder lo escrito por un clic equivocado
function deshacer() {
    const n = cambiosPendientes().length;
    const limpiar = () => {
        precios.escrito.clear();
        pintarLista();
    };
    if (n < 2) {
        limpiar();
        return;
    }
    Swal.fire({
        icon: 'warning',
        title: '¿Deshacer los ' + n + ' cambios?',
        text: 'Los precios quedan como estaban.',
        showCancelButton: true,
        confirmButtonText: 'Sí, deshacer',
        cancelButtonText: 'Seguir editando'
    }).then((respuesta) => {
        if (respuesta.isConfirmed) {
            limpiar();
        }
    });
}

// ---------- Guardar ----------

// Una lista de "producto: de tanto a tanto", armada siempre como texto
function listaDeCambios(filas, encima) {
    const caja = document.createElement('div');
    caja.className = 'lista-cambios';
    if (encima) {
        const texto = document.createElement('p');
        texto.textContent = encima;
        caja.appendChild(texto);
    }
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

// Muestra los cambios antes de guardarlos, para atajar un error de tipeo (160 en vez de 16)
function confirmarYGuardar() {
    const cambios = cambiosPendientes();
    if (precios.guardando) {
        return;
    }
    if (precios.dudoso) {
        comprobar();
        return;
    }
    if (!cambios.length) {
        return;
    }
    const mal = cambios.find((c) => c.nuevo === null);
    if (mal) {
        pintarFila(mal.id);
        campoDe(mal.id).focus();
        return;
    }
    Swal.fire({
        icon: 'question',
        title: cambios.length === 1 ? '¿Guardar 1 cambio de precio?' : '¿Guardar ' + cambios.length + ' cambios de precio?',
        html: listaDeCambios(cambios.map((c) => [c.nombre, formatoBs(c.antes) + ' → ' + formatoBs(c.nuevo / 100)])),
        showCancelButton: true,
        confirmButtonText: 'Sí, guardar',
        cancelButtonText: 'Seguir editando'
    }).then((respuesta) => {
        if (respuesta.isConfirmed) {
            guardarCambios(cambios);
        }
    });
}

// Una petición que no espera para siempre
function pedirPrecios(metodo, opciones) {
    const corte = new AbortController();
    const reloj = setTimeout(() => corte.abort(), ESPERA_PRECIOS);
    return fetch(base_url + '/Menus/' + metodo, Object.assign({ signal: corte.signal }, opciones))
        .then((respuesta) => respuesta.json())
        .finally(() => clearTimeout(reloj));
}

// Hace un envío con la pantalla quieta: mientras tanto no se puede escribir, deshacer ni mandar otra vez
function conPantallaQuieta(envio) {
    const boton = document.getElementById('prGuardar');
    precios.guardando = true;
    pintarCabecera();
    boton.disabled = false;    // lo apaga enviarUnaVez
    return enviarUnaVez(boton, envio).finally(() => {
        precios.guardando = false;
        pintarCabecera();
    });
}

// La respuesta no llegó: se le pregunta al servidor cómo quedó la carta antes de dejar seguir
function comprobar() {
    const pedidos = cambiosPendientes();
    return conPantallaQuieta(() => pedirPrecios('getPrecios')
        .then((datos) => {
            if (!datos.status) throw new Error('respuesta sin la carta');
            precios.dudoso = false;
            const carta = new Map(leerCarta(datos.productos).map((p) => [p.id, Math.round(Number(p.precio) * 100)]));
            const guardados = pedidos.every((c) => carta.get(c.id) === c.nuevo);
            ponerAlDia(datos.productos, guardados);
            if (guardados) {
                Swal.fire({ icon: 'success', title: 'Precios guardados', text: 'La respuesta no había llegado, pero los precios sí se guardaron.' });
            } else {
                Swal.fire({ icon: 'warning', title: 'No se guardaron', text: 'Lo que escribiste sigue aquí: revisa y vuelve a pulsar Guardar.' });
            }
        })
        .catch((error) => {
            console.error('No se pudo comprobar la carta:', error);
            precios.dudoso = true;
            Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se sabe si los precios se guardaron. Revisa la conexión y pulsa Comprobar otra vez.' });
        }));
}

// Manda los cambios juntos. Cada uno lleva el precio que se veía: si cambió mientras tanto, el servidor no
// guarda ninguno y dice cuál
function guardarCambios(cambios) {
    return conPantallaQuieta(() => pedirPrecios('actualizarPrecios', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ cambios: cambios.map((c) => ({ id_menu: c.id, antes: c.antes, nuevo: paraEscribir(c.nuevo / 100) })) })
    })
        .then((datos) => {
            if (Array.isArray(datos.productos)) {
                ponerAlDia(datos.productos, datos.status);
            }
            if (datos.status) {
                Swal.fire({ icon: 'success', title: 'Precios guardados', text: datos.msg });
            } else if (datos.otros) {
                const nombres = new Map(cambios.map((c) => [c.id, c.nombre]));
                Swal.fire({
                    icon: 'warning',
                    title: 'Cambió la carta',
                    html: listaDeCambios(datos.otros.map((o) => [o.nombre || nombres.get(o.id_menu) || 'Un producto', o.ahora === null ? 'Ya no se vende' : 'Ahora ' + formatoBs(o.ahora)]),
                        'Cambió desde que se abrió esta pantalla. Este envío no guardó ningún precio: revisa y vuelve a guardar.')
                });
            } else {
                Swal.fire({ icon: 'warning', title: 'Atención', text: datos.msg || 'No se pudieron guardar los precios.' });
            }
        })
        .catch((error) => {
            console.error('No llegó la respuesta al guardar los precios:', error);
            precios.dudoso = true;
        })).then(() => (precios.dudoso ? comprobar() : undefined));
}

// Pone en la pantalla la carta que mandó el servidor. Si se guardó, ya no queda nada escrito; si no, lo
// escrito sigue ahí, ahora comparado con los precios de ahora
function ponerAlDia(filas, guardado) {
    precios.productos = leerCarta(filas);
    if (guardado) {
        precios.escrito.clear();
    }
    const vigentes = new Set(precios.productos.map((p) => p.id));
    Array.from(precios.escrito.keys()).forEach((id) => {
        if (!vigentes.has(id)) precios.escrito.delete(id);
    });
    pintarLista();
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const lista = document.getElementById('prLista');
        precios.productos = leerCarta(JSON.parse(lista.dataset.productos));
        pintarLista();

        lista.addEventListener('input', (evento) => alEscribir(evento.target));
        lista.addEventListener('focusin', (evento) => { if (evento.target.dataset.id) alEntrar(evento.target); });
        lista.addEventListener('focusout', (evento) => { if (evento.target.dataset.id) alSalir(evento.target); });
        lista.addEventListener('keydown', (evento) => { if (evento.target.dataset.id) alPulsar(evento, evento.target); });
        document.getElementById('prDeshacer').addEventListener('click', deshacer);
        document.getElementById('prGuardar').addEventListener('click', confirmarYGuardar);

        // Si se sale de la pantalla con cambios sin guardar, el navegador pregunta. Si la sesión terminó no
        // (sesion.js): la pantalla tiene que poder volver sola al login
        window.addEventListener('beforeunload', (evento) => {
            if (cambiosPendientes().length && !window.sesionTerminada) {
                evento.preventDefault();
                evento.returnValue = '';
            }
        });
    });
}