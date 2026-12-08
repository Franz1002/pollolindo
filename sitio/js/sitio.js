// El sitio web de Chicken Lindo: arma el menú con lo que dice datos.js, lleva el pedido (que se envía por
// WhatsApp: aquí no se cobra ni se guarda nada en ningún servidor) y enciende los efectos de la página.
import { negocio, grupos, platos, promos } from './datos.js';
import { encenderBrasas } from './brasas.js';

const $ = (selector, dentro = document) => dentro.querySelector(selector);
const $$ = (selector, dentro = document) => Array.from(dentro.querySelectorAll(selector));
const bs = (monto) => 'Bs ' + monto;
const raiz = document.documentElement;
const porId = new Map(platos.map((plato) => [plato.id, plato]));
const conMouse = matchMedia('(hover: hover) and (pointer: fine)').matches;

// Lo que se recuerda en este navegador (si el navegador no deja guardar, la página funciona igual)
function leer(clave) {
    try { return localStorage.getItem(clave); } catch (error) { return null; }
}
function guardar(clave, valor) {
    try { localStorage.setItem(clave, valor); } catch (error) { /* sin lugar donde guardar */ }
}

/* ------------------------------------------------------------------ El movimiento */
const pideQuieto = matchMedia('(prefers-reduced-motion: reduce)');
let quieto = leer('cl-quieto') === null ? pideQuieto.matches : leer('cl-quieto') === '1';
const portada = $('.portada');
const brasas = encenderBrasas($('.brasas'));
let portadaALaVista = true;

function ponerMovimiento() {
    raiz.classList.toggle('quieto', quieto);
    if (quieto || !portadaALaVista || document.hidden) {
        brasas.parar();
        brasas.fija();
    } else {
        brasas.seguir();
    }
    const boton = $('[data-movimiento]');
    boton.textContent = quieto ? 'Reanudar animaciones' : 'Pausar animaciones';
    boton.setAttribute('aria-pressed', String(quieto));
    alDesplazar();
}
$('[data-movimiento]').addEventListener('click', () => {
    quieto = !quieto;
    guardar('cl-quieto', quieto ? '1' : '0');
    ponerMovimiento();
});
// Las brasas solo se mueven mientras la portada está a la vista y la pestaña abierta
new IntersectionObserver(([entrada]) => {
    portadaALaVista = entrada.isIntersecting;
    ponerMovimiento();
}).observe(portada);
document.addEventListener('visibilitychange', ponerMovimiento);

/* ------------------------------------------------------------------ Abierto o cerrado, ahora */
function minutosEnBolivia() {
    const partes = new Intl.DateTimeFormat('en-GB', { timeZone: negocio.zonaHoraria, hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(new Date());
    const dato = (tipo) => Number(partes.find((parte) => parte.type === tipo).value);
    return (dato('hour') % 24) * 60 + dato('minute');
}
const hora = ({ hora: h, minuto: m }) => String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
function pintarEstado() {
    const ahora = minutosEnBolivia();
    const abre = negocio.abre.hora * 60 + negocio.abre.minuto;
    const cierra = negocio.cierra.hora * 60 + negocio.cierra.minuto;
    const abierto = ahora >= abre && ahora < cierra;
    let texto = 'Abierto ahora · hasta las ' + hora(negocio.cierra);
    if (!abierto) {
        texto = 'Cerrado ahora · abrimos ' + (ahora >= cierra ? 'mañana ' : '') + 'a las ' + hora(negocio.abre);
    }
    $$('[data-estado]').forEach((pieza) => {
        pieza.textContent = texto;
        pieza.classList.toggle('abierto', abierto);
    });
}
pintarEstado();
setInterval(pintarEstado, 30000);

/* ------------------------------------------------------------------ El pedido */
const CLAVE_PEDIDO = 'cl-pedido';
const pedido = new Map();
try {
    for (const [id, cantidad] of JSON.parse(leer(CLAVE_PEDIDO) || '[]')) {
        if (porId.has(id) && Number.isInteger(cantidad) && cantidad > 0 && cantidad <= 50) {
            pedido.set(id, cantidad);
        }
    }
} catch (error) { /* lo guardado no se entiende: se empieza de cero */ }

const ventana = $('#pedido');
const entrega = { modo: 'local', lugar: '', nombre: '' };
const unidades = () => Array.from(pedido.values()).reduce((suma, cantidad) => suma + cantidad, 0);
const subtotal = () => Array.from(pedido).reduce((suma, [id, cantidad]) => suma + porId.get(id).precio * cantidad, 0);
const total = () => subtotal() + (entrega.modo === 'delivery' ? negocio.delivery : 0);

function controlDeCantidad(plato) {
    const cantidad = pedido.get(plato.id) || 0;
    if (!cantidad) {
        return `<button class="agregar" type="button" data-sumar="${plato.id}" aria-label="Agregar ${plato.nombre} al pedido">Agregar</button>`;
    }
    return `<div class="cantidad">
        <button type="button" data-restar="${plato.id}" aria-label="Quitar un ${plato.nombre}">−</button>
        <output aria-label="${cantidad} en el pedido">${cantidad}</output>
        <button type="button" data-sumar="${plato.id}" aria-label="Agregar otro ${plato.nombre}">+</button>
    </div>`;
}

// El texto que se abre en WhatsApp, listo para enviar
function textoDelPedido() {
    const lineas = ['Hola, quiero hacer un pedido en Chicken Lindo:', ''];
    for (const [id, cantidad] of pedido) {
        const plato = porId.get(id);
        lineas.push(`• ${cantidad} × ${plato.nombre} (${bs(plato.precio * cantidad)})`);
    }
    lineas.push('');
    if (entrega.modo === 'delivery') {
        lineas.push('Delivery: ' + bs(negocio.delivery));
    }
    lineas.push('*Total: ' + bs(total()) + '*');
    lineas.push(entrega.modo === 'delivery'
        ? 'Para llevar a: ' + (entrega.lugar.trim() || '(te paso la dirección)')
        : 'Lo recojo en el local.');
    if (entrega.nombre.trim()) {
        lineas.push('A nombre de: ' + entrega.nombre.trim());
    }
    return lineas.join('\n');
}

function pintarPedido() {
    const cuantos = unidades();
    const hay = cuantos > 0;
    // La cuenta de la barra y el botón de abajo
    $$('[data-cuenta]').forEach((pieza) => { pieza.textContent = cuantos; });
    $('[data-cuenta-leida]').textContent = hay
        ? `Tu pedido tiene ${cuantos} ${cuantos === 1 ? 'plato' : 'platos'}, ${bs(total())}`
        : 'Tu pedido está vacío';
    $('[data-flotante-texto]').textContent = `Ver mi pedido · ${cuantos} · ${bs(total())}`;
    $('[data-flotante]').classList.toggle('visible', hay && !ventana.open);
    // Cada tarjeta del menú
    $$('.tarjeta[data-id]').forEach((tarjeta) => {
        const plato = porId.get(tarjeta.dataset.id);
        const control = controlDeCantidad(plato);
        const lugar = $('[data-accion]', tarjeta);
        if (lugar.dataset.pintado !== control) {
            lugar.innerHTML = control;
            lugar.dataset.pintado = control;
        }
        tarjeta.classList.toggle('con-pedido', pedido.has(plato.id));
    });
    // La ventana del pedido
    $('[data-vacio]').hidden = hay;
    $('[data-opciones]').hidden = !hay;
    $('[data-pie]').hidden = !hay;
    const lista = $('[data-lineas]');
    const ids = Array.from(pedido.keys());
    // Solo se vuelve a armar la lista si cambió qué platos hay (así una línea no "entra" otra vez al sumar)
    if (lista.dataset.ids !== ids.join(',')) {
        lista.innerHTML = ids.map((id) => {
            const plato = porId.get(id);
            return `<li class="linea-pedido" data-linea="${id}">
                <img src="img/${plato.foto}-320.webp" width="54" height="54" alt="">
                <div><h3>${plato.nombre}</h3><p data-monto></p></div>
                <div data-accion-linea></div>
            </li>`;
        }).join('');
        lista.dataset.ids = ids.join(',');
    }
    $$('[data-linea]', lista).forEach((linea) => {
        const plato = porId.get(linea.dataset.linea);
        const cantidad = pedido.get(plato.id);
        $('[data-monto]', linea).innerHTML = `${bs(plato.precio)} c/u · <b>${bs(plato.precio * cantidad)}</b>`;
        const control = controlDeCantidad(plato);
        const lugar = $('[data-accion-linea]', linea);
        if (lugar.dataset.pintado !== control) {
            lugar.innerHTML = control;
            lugar.dataset.pintado = control;
        }
    });
    $('[data-subtotal]').textContent = bs(subtotal());
    $('[data-fila-delivery]').hidden = entrega.modo !== 'delivery';
    $('[data-campo-lugar]').hidden = entrega.modo !== 'delivery';
    $('[data-total]').textContent = bs(total());
    const enviar = $('[data-enviar]');
    if (hay) {
        enviar.href = 'https://wa.me/' + negocio.whatsapp + '?text=' + encodeURIComponent(textoDelPedido());
        enviar.removeAttribute('aria-disabled');
    } else {
        enviar.removeAttribute('href');
        enviar.setAttribute('aria-disabled', 'true');
    }
}

function cambiar(id, cuanto) {
    const cantidad = Math.max(0, Math.min(50, (pedido.get(id) || 0) + cuanto));
    if (cantidad) {
        pedido.set(id, cantidad);
    } else {
        pedido.delete(id);
    }
    guardar(CLAVE_PEDIDO, JSON.stringify(Array.from(pedido)));
    pintarPedido();
}

// La chispa que vuela desde el plato hasta el pedido, y el pedido que late al recibirla
function volar(desde) {
    const destino = $$('[data-abrir-pedido]').find((boton) => boton.matches('.boton-pedido, .flotante.visible') && boton.offsetParent !== null) || $('.boton-pedido');
    const late = () => {
        const pieza = destino.matches('.flotante') ? destino : $('.cuenta', destino);
        pieza.classList.remove('late');
        void pieza.offsetWidth;
        pieza.classList.add('late');
    };
    if (quieto || !desde || !desde.animate) {
        late();
        return;
    }
    const a = desde.getBoundingClientRect();
    const b = destino.getBoundingClientRect();
    const x0 = a.left + a.width / 2;
    const y0 = a.top + a.height / 2;
    const x1 = b.left + b.width / 2;
    const y1 = b.top + b.height / 2;
    const chispa = document.createElement('span');
    chispa.className = 'chispa';
    document.body.append(chispa);
    // Sube en arco: el punto del medio queda más alto que la salida y la llegada
    const arriba = Math.min(y0, y1) - 90;
    chispa.animate([
        { transform: `translate(${x0}px, ${y0}px) scale(.6)`, opacity: 0 },
        { transform: `translate(${x0}px, ${y0 - 20}px) scale(1.3)`, opacity: 1, offset: 0.12 },
        { transform: `translate(${(x0 + x1) / 2}px, ${arriba}px) scale(1)`, opacity: 1, offset: 0.6 },
        { transform: `translate(${x1}px, ${y1}px) scale(.3)`, opacity: 0.9 },
    ], { duration: 720, easing: 'cubic-bezier(.3, 0, .3, 1)' }).finished.then(() => {
        chispa.remove();
        late();
    }).catch(() => chispa.remove());
}

function abrirPedido() {
    if (!ventana.open) {
        ventana.showModal();
    }
    pintarPedido();
}
ventana.addEventListener('close', pintarPedido);
// Un clic afuera de la ventana (en el fondo oscuro) la cierra
ventana.addEventListener('click', (evento) => {
    if (evento.target === ventana) {
        ventana.close();
    }
});
ventana.addEventListener('input', (evento) => {
    const campo = evento.target;
    if (campo.name === 'entrega') {
        entrega.modo = campo.value;
    } else if (campo.name === 'lugar' || campo.name === 'nombre') {
        entrega[campo.name] = campo.value;
    }
    pintarPedido();
});

document.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-sumar], [data-restar], [data-abrir-pedido], [data-cerrar-pedido], [data-vaciar], [data-enviar]');
    if (!boton) {
        return;
    }
    if (boton.dataset.sumar || boton.dataset.restar) {
        const id = boton.dataset.sumar || boton.dataset.restar;
        const dondeEstaba = boton.closest('[data-accion], [data-accion-linea]');
        const tarjeta = boton.closest('.tarjeta');
        cambiar(id, boton.dataset.sumar ? 1 : -1);
        if (boton.dataset.sumar && tarjeta) {
            volar($('.tarjeta-foto', tarjeta));
        }
        // El botón pulsado se volvió a dibujar: el teclado sigue en el mismo lugar
        const sigue = dondeEstaba && dondeEstaba.isConnected
            ? $(boton.dataset.sumar ? '[data-sumar]' : '[data-restar], [data-sumar]', dondeEstaba)
            : $('[data-cerrar-pedido]', ventana);
        if (sigue) {
            sigue.focus({ preventScroll: true });
        }
    } else if (boton.hasAttribute('data-abrir-pedido')) {
        abrirPedido();
    } else if (boton.hasAttribute('data-cerrar-pedido')) {
        ventana.close();
        if (boton.hasAttribute('data-ir-al-menu')) {
            $('#menu').scrollIntoView();
        }
    } else if (boton.hasAttribute('data-vaciar')) {
        pedido.clear();
        guardar(CLAVE_PEDIDO, '[]');
        pintarPedido();
        $('[data-cerrar-pedido]', ventana).focus();
    } else if (boton.hasAttribute('data-enviar') && !pedido.size) {
        evento.preventDefault();
    }
});

/* ------------------------------------------------------------------ El menú */
const panel = $('#platos');
let grupoActual = 'pollo';

function tarjetaDe(plato, i) {
    return `<article class="tarjeta" data-id="${plato.id}" style="--i:${i}">
        <div class="tarjeta-foto"><img src="img/${plato.foto}-320.webp" srcset="img/${plato.foto}-320.webp 320w, img/${plato.foto}.webp 640w" sizes="(max-width: 720px) 36vw, 180px" width="320" height="320" alt="${plato.alt}" loading="lazy" decoding="async"></div>
        <h3>${plato.nombre}</h3>
        <p class="detalle">${plato.detalle}</p>
        <div class="tarjeta-pie">
            <p class="precio"><small>Bs</small>${plato.precio}</p>
            <div data-accion></div>
        </div>
    </article>`;
}

function pintarMenu() {
    const grupo = grupos.find((uno) => uno.id === grupoActual);
    let piezas = platos.filter((plato) => plato.grupo === grupoActual).map(tarjetaDe).join('');
    if (grupoActual === 'chancho') {
        piezas += `<figure class="tarjeta-grande">
            <img src="img/chancho-brasa.webp" width="556" height="472" alt="Chancho dorándose a la leña" loading="lazy" decoding="async">
            <p><small>Fines de semana</small>Chancho a la leña</p>
        </figure>`;
    }
    panel.innerHTML = piezas;
    panel.setAttribute('aria-labelledby', 'pestana-' + grupoActual);
    $('[data-nota-grupo]').textContent = grupo.nota;
    $$('.pestana').forEach((pestana) => {
        const activa = pestana.dataset.grupo === grupoActual;
        pestana.setAttribute('aria-selected', String(activa));
        pestana.tabIndex = activa ? 0 : -1;
    });
    pintarPedido();
}

function mostrarGrupo(id) {
    if (id === grupoActual) {
        return;
    }
    grupoActual = id;
    // Donde el navegador lo permite, el cambio de pestaña es una transición (View Transitions)
    if (!quieto && document.startViewTransition) {
        document.startViewTransition(pintarMenu);
    } else {
        pintarMenu();
    }
}
$('.pestanas').addEventListener('click', (evento) => {
    const pestana = evento.target.closest('.pestana');
    if (pestana) {
        mostrarGrupo(pestana.dataset.grupo);
    }
});
// Con el teclado, las flechas pasan de una pestaña a la otra
$('.pestanas').addEventListener('keydown', (evento) => {
    if (evento.key !== 'ArrowRight' && evento.key !== 'ArrowLeft') {
        return;
    }
    const pestanas = $$('.pestana');
    const actual = pestanas.findIndex((pestana) => pestana.dataset.grupo === grupoActual);
    const otra = pestanas[(actual + (evento.key === 'ArrowRight' ? 1 : pestanas.length - 1)) % pestanas.length];
    mostrarGrupo(otra.dataset.grupo);
    otra.focus();
});
pintarMenu();

/* ------------------------------------------------------------------ Las promociones */
$('[data-cupones]').innerHTML = promos.map((promo) => `<article class="cupon cupon-${promo.color}">
    <div class="cupon-caja">
        <p class="cupon-grande"><svg class="icono" aria-hidden="true"><use href="#i-${promo.icono}"/></svg><b>${promo.grande}</b></p>
        <div class="cupon-texto">
            <h3>${promo.nombre}</h3>
            <p>${promo.texto}</p>
            <a class="boton boton-oscuro" href="https://wa.me/${negocio.whatsapp}?text=${encodeURIComponent(promo.mensaje)}" target="_blank" rel="noopener"><svg class="icono" aria-hidden="true"><use href="#i-whatsapp"/></svg> <span>Preguntar<span class="cupon-largo"> por WhatsApp</span></span></a>
        </div>
    </div>
</article>`).join('');

// La luz y la inclinación de cada tarjeta siguen al mouse
if (conMouse) {
    panel.addEventListener('pointermove', (evento) => {
        const tarjeta = evento.target.closest('.tarjeta');
        if (!tarjeta || quieto) {
            return;
        }
        const caja = tarjeta.getBoundingClientRect();
        const x = (evento.clientX - caja.left) / caja.width;
        const y = (evento.clientY - caja.top) / caja.height;
        tarjeta.style.setProperty('--mx', (x * 100).toFixed(1) + '%');
        tarjeta.style.setProperty('--my', (y * 100).toFixed(1) + '%');
        tarjeta.style.setProperty('--ry', ((x - 0.5) * 9).toFixed(2) + 'deg');
        tarjeta.style.setProperty('--rx', ((0.5 - y) * 7).toFixed(2) + 'deg');
    });
    panel.addEventListener('pointerout', (evento) => {
        const tarjeta = evento.target.closest('.tarjeta');
        if (tarjeta && !tarjeta.contains(evento.relatedTarget)) {
            tarjeta.style.setProperty('--rx', '0deg');
            tarjeta.style.setProperty('--ry', '0deg');
        }
    });
    // El calor de la portada sigue al mouse, y el plato se inclina hacia él
    const plato = $('[data-plato]');
    portada.addEventListener('pointermove', (evento) => {
        const caja = portada.getBoundingClientRect();
        const x = (evento.clientX - caja.left) / caja.width;
        const y = (evento.clientY - caja.top) / caja.height;
        portada.style.setProperty('--px', (x * 100).toFixed(1) + '%');
        portada.style.setProperty('--py', (y * 100).toFixed(1) + '%');
        if (!quieto) {
            plato.style.setProperty('--ty', ((x - 0.5) * 12).toFixed(2) + 'deg');
            plato.style.setProperty('--tx', ((0.5 - y) * 9).toFixed(2) + 'deg');
        }
    });
    portada.addEventListener('pointerleave', () => {
        plato.style.setProperty('--tx', '0deg');
        plato.style.setProperty('--ty', '0deg');
    });
}

/* ------------------------------------------------------------------ Lo que pasa al bajar por la página */
// Las cintas: se repite su contenido para que den la vuelta sin cortes
$$('.cinta').forEach((cinta) => {
    const pista = $('.cinta-pista', cinta);
    for (let i = 0; i < 3; i++) {
        cinta.append(pista.cloneNode(true));
    }
});

// La frase: cada palabra es una pieza que se enciende al bajar
const frase = $('[data-frase]');
(function partirEnPalabras(nodo) {
    for (const hijo of Array.from(nodo.childNodes)) {
        if (hijo.nodeType === Node.TEXT_NODE) {
            const piezas = document.createDocumentFragment();
            for (const trozo of hijo.textContent.split(/(\s+)/)) {
                if (trozo.trim()) {
                    const palabra = document.createElement('span');
                    palabra.className = 'palabra';
                    palabra.textContent = trozo;
                    piezas.append(palabra);
                } else if (trozo) {
                    piezas.append(' ');
                }
            }
            hijo.replaceWith(piezas);
        } else {
            partirEnPalabras(hijo);
        }
    }
})(frase);
const palabras = $$('.palabra', frase);

const barra = $('#barra');
const fotoDelLocal = $('[data-acerca]');
const platoDeLaFrase = $('[data-gira]');
let medida = false;

function medir() {
    medida = false;
    const y = window.scrollY;
    const alto = window.innerHeight;
    const largo = raiz.scrollHeight - alto;
    raiz.style.setProperty('--avance', largo > 0 ? (y / largo).toFixed(4) : '0');
    barra.classList.toggle('compacta', y > 30);
    // La mesa de la portada gira al bajar, como una mesa giratoria
    if (!quieto && y < alto * 1.3) {
        raiz.style.setProperty('--giro-plato', ((y / alto) * 70).toFixed(2));
    }
    // La frase se enciende palabra por palabra mientras cruza la pantalla
    const cajaFrase = frase.getBoundingClientRect();
    const avance = quieto ? 1 : (alto * 0.86 - cajaFrase.top) / (cajaFrase.height + alto * 0.36);
    const encendidas = Math.round(Math.max(0, Math.min(1, avance)) * palabras.length);
    palabras.forEach((palabra, i) => palabra.classList.toggle('encendida', i < encendidas));
    if (!quieto) {
        raiz.style.setProperty('--giro-frase', ((alto - cajaFrase.top) * 0.09).toFixed(2));
        // La foto del local se acerca despacio mientras pasa
        const cajaLocal = fotoDelLocal.getBoundingClientRect();
        const paso = Math.max(0, Math.min(1, (alto - cajaLocal.top) / (alto + cajaLocal.height)));
        fotoDelLocal.style.setProperty('--acerca', paso.toFixed(3));
    }
}
function alDesplazar() {
    if (!medida) {
        medida = true;
        requestAnimationFrame(medir);
    }
}
window.addEventListener('scroll', alDesplazar, { passive: true });
window.addEventListener('resize', alDesplazar);

// Lo que aparece al llegar a cada parte
const alVer = new IntersectionObserver((entradas) => {
    for (const entrada of entradas) {
        if (entrada.isIntersecting) {
            entrada.target.classList.add('visto');
            alVer.unobserve(entrada.target);
        }
    }
}, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
$$('[data-aparece]').forEach((pieza, i) => {
    // Las piezas de un mismo bloque entran una detrás de otra
    const hermanas = $$(':scope > [data-aparece]', pieza.parentElement);
    pieza.style.setProperty('--i', Math.max(0, hermanas.indexOf(pieza)));
    alVer.observe(pieza);
});

// La barra marca en qué parte de la página se está
const enlaces = new Map($$('.barra-enlaces a').map((enlace) => [enlace.getAttribute('href').slice(1), enlace]));
new IntersectionObserver((entradas) => {
    for (const entrada of entradas) {
        const enlace = enlaces.get(entrada.target.id);
        if (enlace && entrada.isIntersecting) {
            enlaces.forEach((otro) => otro.removeAttribute('aria-current'));
            enlace.setAttribute('aria-current', 'true');
        }
    }
}, { rootMargin: '-45% 0px -50% 0px' }).observe($('#menu'));
['promos', 'llevar', 'donde'].forEach((id) => {
    new IntersectionObserver(([entrada]) => {
        if (entrada.isIntersecting) {
            enlaces.forEach((otro) => otro.removeAttribute('aria-current'));
            enlaces.get(id).setAttribute('aria-current', 'true');
        }
    }, { rootMargin: '-45% 0px -50% 0px' }).observe($('#' + id));
});

ponerMovimiento();
pintarPedido();
