// Inicio: dibuja la gráfica de lo vendido cada día con los datos que el servidor dejó en la página.
// Los números de arriba y la tarjeta de Caja llegan ya escritos por el servidor.

const DIAS_CORTOS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const DIAS_LARGOS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

// El eje de la gráfica: líneas en números redondos (1, 2 o 5 por una potencia de 10) y un techo
// con aire arriba, para que el número del mejor día no se salga del dibujo
function ejeDeLaGrafica(maximo) {
    const bruto = Math.max(maximo, 1) / 4;
    const potencia = Math.pow(10, Math.floor(Math.log10(bruto)));
    const base = bruto / potencia;
    const paso = Math.max(1, (base <= 1 ? 1 : (base <= 2 ? 2 : (base <= 5 ? 5 : 10))) * potencia);
    const techo = Math.ceil(maximo * 1.12 / paso) * paso;
    const marcas = [];
    for (let marca = 0; marca <= techo; marca += paso) {
        marcas.push(marca);
    }
    return { paso: paso, techo: techo, marcas: marcas };
}

// Lo que se lee de un día al pasar el mouse o al llegar con el teclado
function textoDelDia(dia) {
    const [anio, mes, numero] = dia.fecha.split('-').map(Number);
    const ventas = Number(dia.ventas) || 0;
    return DIAS_LARGOS[new Date(anio, mes - 1, numero).getDay()] + ' ' + formatoFecha(dia.fecha)
        + ' · ' + (ventas === 0 ? 'sin ventas' : (ventas === 1 ? '1 venta' : ventas + ' ventas'));
}

function crearPieza(etiqueta, clase, texto) {
    const pieza = document.createElement(etiqueta);
    if (clase) pieza.className = clase;
    if (texto !== undefined) pieza.textContent = texto;
    return pieza;
}

// Una barra por día, del más antiguo a hoy (el último). Solo llevan número encima hoy y el mejor
// día: el valor exacto de los demás sale en un recuadro al pasar el mouse o con el teclado
function dibujarGraficaDeDias(grafica, dias) {
    const montos = dias.map(dia => Number(dia.vendido) || 0);
    const maximo = Math.max.apply(null, montos);
    grafica.textContent = '';
    if (!(maximo > 0)) {
        grafica.appendChild(crearPieza('p', 'frase', 'Todavía no hay ventas en estos días.'));
        return;
    }

    const eje = ejeDeLaGrafica(maximo);
    const mejor = montos.indexOf(maximo);
    const plano = crearPieza('div', 'grafica-plano');
    eje.marcas.forEach(marca => {
        const linea = crearPieza('div', 'grafica-linea');
        linea.setAttribute('aria-hidden', 'true');
        linea.style.bottom = (marca / eje.techo * 100) + '%';
        linea.appendChild(crearPieza('span', '', formatoEntero(marca)));
        plano.appendChild(linea);
    });

    const barras = crearPieza('div', 'grafica-barras');
    barras.setAttribute('role', 'list');
    barras.setAttribute('aria-label', 'Lo vendido cada día');
    const pie = crearPieza('div', 'grafica-pie');
    pie.setAttribute('aria-hidden', 'true');
    const recuadro = crearPieza('div', 'grafica-recuadro');
    recuadro.setAttribute('aria-hidden', 'true');
    recuadro.hidden = true;

    // El recuadro se pone sobre la barra del día, sin salirse de la gráfica
    function mostrarRecuadro(columna, dia, barra) {
        recuadro.textContent = '';
        recuadro.appendChild(crearPieza('strong', '', formatoBs(dia.vendido)));
        recuadro.appendChild(crearPieza('span', '', textoDelDia(dia)));
        recuadro.hidden = false;
        const centro = plano.offsetLeft + columna.offsetLeft + columna.offsetWidth / 2;
        const izquierda = Math.min(Math.max(centro - recuadro.offsetWidth / 2, 0), grafica.clientWidth - recuadro.offsetWidth);
        const sobreLaBarra = Math.min((barra ? barra.offsetHeight : 0) + 10, plano.offsetHeight - recuadro.offsetHeight);
        recuadro.style.left = izquierda + 'px';
        recuadro.style.bottom = (grafica.clientHeight - plano.offsetTop - plano.offsetHeight + sobreLaBarra) + 'px';
    }
    function esconderRecuadro() {
        recuadro.hidden = true;
    }

    dias.forEach((dia, i) => {
        const esHoy = i === dias.length - 1;
        const numero = Number(dia.fecha.slice(8, 10));
        const [anio, mes] = dia.fecha.split('-').map(Number);

        const columna = crearPieza('div', 'grafica-dia' + (esHoy ? ' hoy' : ''));
        columna.tabIndex = 0;
        columna.setAttribute('role', 'listitem');
        columna.setAttribute('aria-label', textoDelDia(dia) + ': ' + formatoBs(dia.vendido));
        if (esHoy || i === mejor) {
            columna.appendChild(crearPieza('span', 'grafica-valor', formatoEntero(montos[i])));
        }
        let barra = null;
        if (montos[i] > 0) {
            barra = crearPieza('span', 'grafica-barra');
            barra.style.height = (montos[i] / eje.techo * 100) + '%';
            columna.appendChild(barra);
        }
        ['pointerenter', 'focus'].forEach(evento => columna.addEventListener(evento, () => mostrarRecuadro(columna, dia, barra)));
        ['pointerleave', 'blur'].forEach(evento => columna.addEventListener(evento, esconderRecuadro));
        columna.addEventListener('keydown', evento => {
            if (evento.key === 'Escape') esconderRecuadro();
        });
        barras.appendChild(columna);

        const rotulo = crearPieza('span', esHoy ? 'hoy' : '', esHoy ? 'Hoy' : DIAS_CORTOS[new Date(anio, mes - 1, numero).getDay()]);
        rotulo.appendChild(crearPieza('b', '', String(numero)));
        pie.appendChild(rotulo);
    });

    plano.appendChild(barras);
    grafica.appendChild(plano);
    grafica.appendChild(pie);
    grafica.appendChild(recuadro);
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const grafica = document.getElementById('graficaVentas');
        if (grafica) {
            dibujarGraficaDeDias(grafica, JSON.parse(grafica.dataset.dias));
        }
    });
}
