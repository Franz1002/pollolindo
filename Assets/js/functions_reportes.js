// Pantalla Reportes: sus cuatro partes. Ventas (los números de un período, por producto y por día), Pollo (lo que
// salió del inventario en un período: la merma, lo vendido, lo del personal y las cortesías, día por día y por
// bebida), Pronóstico (los próximos días y, en un período, lo que se pronosticó contra lo que se vendió) y Arqueos
// de caja.

const ATAJOS_DE_PERIODO = ['hoy', 'ayer', 'semana', 'mes', 'mes-pasado', '4-semanas'];

// Las partes con período: dónde están sus fechas y sus atajos
const PERIODOS = {
    ventas: { desde: 'rpDesde', hasta: 'rpHasta', atajos: '#rpAtajos .filtro' },
    pollo: { desde: 'rpPolloDesde', hasta: 'rpPolloHasta', atajos: '#rpPolloAtajos .filtro' },
    pronostico: { desde: 'rpPronosticoDesde', hasta: 'rpPronosticoHasta', atajos: '#rpPronosticoAtajos .filtro' }
};

const reporte = {
    hoy: '',        // la fecha de hoy según el servidor ("2026-11-29")
    ventas: null,   // lo último que entregó el servidor: { desde, hasta, resumen, productos, dias }
    atajo: null,    // el atajo con el que se eligió el período, si se eligió con uno
    pedido: 0,      // número del último pedido: una respuesta atrasada no pisa a una más nueva
    tablas: {},     // las dos tablas de ventas: se vuelven a leer con cada período
    pollo: null,        // lo último que entregó el servidor del pollo: { desde, hasta, pollo, dias, bebidas }
    atajoPollo: null,   // lo mismo que "atajo" y "pedido", para el período del pollo
    pedidoPollo: 0,
    tablasPollo: null,  // las dos tablas del pollo: se crean cuando llega lo primero
    pronostico: null,       // lo último que entregó el servidor del pronóstico: { desde, hasta, hoy, resumen, dias, proximos, noche, estado }
    atajoPronostico: null,  // lo mismo que "atajo" y "pedido", para el período del pronóstico
    pedidoPronostico: 0,
    tablaPronostico: null,  // la tabla del pronóstico: se crea cuando llega lo primero
    calculando: false,      // "Calcular ahora" está en camino
    arqueos: null   // la tabla de arqueos: se crea la primera vez que se abre esa parte
};

// ---------- Fechas del período ----------
// Se manejan como texto "AAAA-MM-DD", sin horas: así el resultado no depende de la hora del navegador

function fechaMasDias(fecha, dias) {
    const [anio, mes, dia] = fecha.split('-').map(Number);
    return new Date(Date.UTC(anio, mes - 1, dia + dias)).toISOString().slice(0, 10);
}

// El período de cada atajo, contado desde "hoy": [desde, hasta], los dos días incluidos.
// La semana empieza el lunes. "4-semanas" son los 28 días que terminaron (sin hoy): el del pronóstico
function periodoDelAtajo(atajo, hoy) {
    const primeroDelMes = hoy.slice(0, 8) + '01';
    if (atajo === 'hoy') {
        return [hoy, hoy];
    }
    if (atajo === 'ayer') {
        const ayer = fechaMasDias(hoy, -1);
        return [ayer, ayer];
    }
    if (atajo === 'semana') {
        const [anio, mes, dia] = hoy.split('-').map(Number);
        const diasDesdeElLunes = (new Date(Date.UTC(anio, mes - 1, dia)).getUTCDay() + 6) % 7;
        return [fechaMasDias(hoy, -diasDesdeElLunes), hoy];
    }
    if (atajo === 'mes') {
        return [primeroDelMes, hoy];
    }
    if (atajo === 'mes-pasado') {
        const ultimoDia = fechaMasDias(primeroDelMes, -1);
        return [ultimoDia.slice(0, 8) + '01', ultimoDia];
    }
    if (atajo === '4-semanas') {
        return [fechaMasDias(hoy, -28), fechaMasDias(hoy, -1)];
    }
    return null;
}

// El atajo que corresponde a un período: el que se eligió, si sigue siendo ese período, o el primero
// que coincida (por ejemplo, al escribir a mano las fechas de este mes); null si no es ninguno
function atajoDelPeriodo(desde, hasta, hoy, elegido) {
    const coincide = (atajo) => {
        const periodo = periodoDelAtajo(atajo, hoy);
        return periodo !== null && periodo[0] === desde && periodo[1] === hasta;
    };
    if (elegido && coincide(elegido)) {
        return elegido;
    }
    return ATAJOS_DE_PERIODO.find(coincide) || null;
}

// Mientras se escribe el año de una fecha, el campo pasa por años como 0002 o 0202: eso todavía no es
// un período. Tampoco lo es un campo vacío
function fechaLista(fecha) {
    return /^\d{4}-\d{2}-\d{2}$/.test(fecha) && fecha >= '2000-01-01';
}

// "1 anulada" o "4 anuladas"
function cuantasAnuladas(cantidad) {
    return cantidad === 1 ? '1 anulada' : formatoEntero(cantidad) + ' anuladas';
}

// Deja las fechas y el atajo marcado de una parte ("ventas" o "pollo") en el período que muestra
function marcarPeriodo(parte, desde, hasta, elegido) {
    const lugar = PERIODOS[parte];
    document.getElementById(lugar.desde).value = desde;
    document.getElementById(lugar.hasta).value = hasta;
    const atajo = atajoDelPeriodo(desde, hasta, reporte.hoy, elegido);
    document.querySelectorAll(lugar.atajos).forEach((boton) => {
        const marcado = boton.dataset.periodo === atajo;
        boton.classList.toggle('activo', marcado);
        boton.setAttribute('aria-pressed', marcado ? 'true' : 'false');
    });
}

// ---------- Lo que se ve ----------

// Escribe en la pantalla las ventas de un período y deja las fechas, el atajo y el PDF en ese período
function mostrarVentas(ventas) {
    reporte.ventas = ventas;
    const r = ventas.resumen;
    document.getElementById('rpVendido').textContent = formatoBs(r.vendido);
    document.getElementById('rpDescuentos').textContent = r.descuentos > 0 ? 'Descuentos: ' + formatoBs(r.descuentos) : '';
    document.getElementById('rpCuantas').textContent = formatoEntero(r.ventas);
    document.getElementById('rpAnuladas').textContent = r.anuladas > 0 ? cuantasAnuladas(r.anuladas) + ' · ' + formatoBs(r.monto_anulado) : '';
    document.getElementById('rpEfectivo').textContent = formatoBs(r.efectivo);
    document.getElementById('rpQr').textContent = formatoBs(r.qr);

    document.getElementById('rpPdf').href = base_url + '/Reportes/ventasPdf?desde=' + encodeURIComponent(ventas.desde) + '&hasta=' + encodeURIComponent(ventas.hasta);
    marcarPeriodo('ventas', ventas.desde, ventas.hasta, reporte.atajo);

    // Las dos tablas vuelven a leer su lista, que ya está en la pantalla
    Object.values(reporte.tablas).forEach((tabla) => tabla.ajax.reload());
}

// Pide al servidor los datos de un período (lectura: "getVentas" o "getPollo"). Mientras llegan, lo de esa parte
// se apaga ("apagar": sus piezas). Si no se pueden traer, se avisa y la parte vuelve a lo que estaba mostrando
// ("volver"): los números y las fechas nunca quedan hablando de períodos distintos. "esElUltimo" dice si
// mientras tanto se pidió otro período: una respuesta atrasada no pisa a una más nueva
function pedirPeriodo(lectura, desde, hasta, apagar, esElUltimo, mostrar, volver) {
    const partes = apagar.map((id) => document.getElementById(id));
    partes.forEach((parte) => parte.classList.add('cargando'));
    const volverAlAnterior = (aviso) => {
        volver();
        Swal.fire(aviso);
    };
    return fetch(base_url + '/Reportes/' + lectura + '?desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta))
        .then((respuesta) => {
            if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
            return respuesta.json();
        })
        .then((datos) => {
            if (!esElUltimo()) {
                return; // mientras tanto se pidió otro período
            }
            if (!datos.status) {
                volverAlAnterior({ icon: 'warning', title: 'Atención', text: datos.msg });
                return;
            }
            mostrar(datos);
        })
        .catch((error) => {
            console.error('No se pudo cargar el reporte:', error);
            if (esElUltimo()) {
                volverAlAnterior({ icon: 'error', title: 'Error', text: 'No se pudo cargar el reporte. Revisa la conexión e inténtalo de nuevo.' });
            }
        })
        .finally(() => {
            if (esElUltimo()) {
                partes.forEach((parte) => parte.classList.remove('cargando'));
            }
        });
}

// Pide las ventas de un período
function pedirVentas(desde, hasta, atajo) {
    const pedido = ++reporte.pedido;
    return pedirPeriodo('getVentas', desde, hasta, ['rpNumeros', 'rpDetalle'], () => pedido === reporte.pedido,
        (ventas) => {
            reporte.atajo = atajo || null;
            mostrarVentas(ventas);
        },
        () => mostrarVentas(reporte.ventas));
}

// Lo que se está viendo en una parte con período (null si todavía no llegó nada)
function vistoEn(parte) {
    return { ventas: reporte.ventas, pollo: reporte.pollo, pronostico: reporte.pronostico }[parte];
}

// Al cambiar una de las dos fechas de una parte. Si quedan cruzadas, manda la que se acaba de cambiar
function alCambiarFecha(cambiada, parte = 'ventas') {
    const desde = document.getElementById(PERIODOS[parte].desde);
    const hasta = document.getElementById(PERIODOS[parte].hasta);
    if (!fechaLista(desde.value) || !fechaLista(hasta.value)) {
        return;
    }
    if (desde.value > hasta.value) {
        (cambiada === desde ? hasta : desde).value = cambiada.value;
    }
    const visto = vistoEn(parte);
    if (!visto || desde.value !== visto.desde || hasta.value !== visto.hasta) {
        ({ ventas: pedirVentas, pollo: pedirPollo, pronostico: pedirPronostico })[parte](desde.value, hasta.value, null);
    }
}

// Al salir de una fecha que quedó vacía o a medio escribir, vuelve la del período que se está viendo
function alSalirDeLaFecha(parte = 'ventas') {
    const desde = document.getElementById(PERIODOS[parte].desde);
    const hasta = document.getElementById(PERIODOS[parte].hasta);
    const visto = vistoEn(parte);
    if (visto && (!fechaLista(desde.value) || !fechaLista(hasta.value))) {
        desde.value = visto.desde;
        hasta.value = visto.hasta;
    }
}

// Muestra una de las cuatro partes de la pantalla. La dirección la recuerda (#pollo, #pronostico, #arqueos): al
// recargar, o al llegar desde Caja o desde un aviso de Inicio, se abre esa
function mostrarParte(parte) {
    const elegida = ['pollo', 'pronostico', 'arqueos'].includes(parte) ? parte : 'ventas';
    document.getElementById('rpVentas').hidden = elegida !== 'ventas';
    document.getElementById('rpDetalle').hidden = elegida !== 'ventas';
    document.getElementById('rpPollo').hidden = elegida !== 'pollo';
    document.getElementById('rpPolloDetalle').hidden = elegida !== 'pollo';
    document.getElementById('rpPronostico').hidden = elegida !== 'pronostico';
    document.getElementById('rpPronosticoDetalle').hidden = elegida !== 'pronostico';
    document.getElementById('rpArqueos').hidden = elegida !== 'arqueos';
    // El botón del PDF es de las ventas: en las otras partes no se ve, pero guarda su lugar (la cabecera no salta)
    document.getElementById('rpPdf').classList.toggle('invisible', elegida !== 'ventas');
    document.querySelectorAll('.pestana').forEach((boton) => {
        const es = boton.dataset.parte === elegida;
        boton.classList.toggle('activa', es);
        boton.setAttribute('aria-pressed', es ? 'true' : 'false');
    });
    history.replaceState(null, '', elegida === 'ventas' ? location.pathname + location.search : '#' + elegida);
    if (elegida === 'arqueos') {
        mostrarArqueos();
    }
    if (elegida === 'pollo') {
        abrirPollo();
    }
    if (elegida === 'pronostico') {
        abrirPronostico();
    }
}

// Cambia entre el detalle por producto y el detalle por día
function mostrarVista(vista) {
    const dias = vista === 'dias';
    document.getElementById('rpVistaProductos').hidden = dias;
    document.getElementById('rpVistaDias').hidden = !dias;
    // El botón pulsado quedó escondido con su vista: el foco pasa al mismo botón de la otra
    document.querySelector((dias ? '#rpVistaDias' : '#rpVistaProductos') + ' .filtro.activo').focus();
}

// Un monto en una tabla: se ve "Bs 1,234.50", se busca sin "Bs" y se ordena por su valor. Donde todavía
// no hay monto (una caja que sigue abierta) va una raya, que al ordenar queda antes que los demás
function celdaMonto(monto, modo) {
    if (monto === null) {
        return modo === 'display' ? '—' : (modo === 'filter' ? '' : -Infinity);
    }
    return modo === 'display' ? formatoBs(monto) : (modo === 'filter' ? formatoNumero(monto) : Number(monto));
}

// Las dos tablas leen de lo que ya está en la pantalla (opción "lista" de crearTabla)
function crearTablasDeVentas() {
    const texto = $.fn.dataTable.render.text();
    const entero = (numero, modo) => modo === 'display' ? formatoEntero(numero) : Number(numero);

    reporte.tablas.productos = crearTabla('#rpTablaProductos', {
        lista: () => reporte.ventas.productos,
        columnas: [
            { data: 'producto', render: texto },
            { data: 'categoria', className: 'corto', render: texto },
            { data: 'precio', className: 'num', render: celdaMonto },
            { data: 'cantidad', className: 'num', render: entero },
            { data: 'total', className: 'num', render: celdaMonto }
        ],
        // Primero lo que más vendió
        orden: [[4, 'desc']],
        buscar: 'Buscar producto o categoría…',
        vacia: 'No hay ventas en este período.',
        arriba: '#rpVistasEnProductos'
    });
    reporte.tablas.dias = crearTabla('#rpTablaDias', {
        lista: () => reporte.ventas.dias,
        columnas: [
            // Se ve y se busca como "Sáb 28/11/2026"; se ordena por la fecha. Es una columna de texto
            // ("string") porque en las de fecha la tabla no encuentra las palabras con tilde
            { data: 'fecha', type: 'string', className: 'corto', render: (fecha, modo) => modo === 'display' || modo === 'filter' ? escaparHtml(diaDeLaSemana(fecha) + ' ' + formatoFecha(fecha)) : fecha },
            { data: 'ventas', className: 'num', render: entero },
            { data: 'efectivo', className: 'num', render: celdaMonto },
            { data: 'qr', className: 'num', render: celdaMonto },
            { data: 'vendido', className: 'num', render: celdaMonto }
        ],
        // Del día más reciente al más antiguo
        orden: [[0, 'desc']],
        buscar: 'Buscar día…',
        vacia: 'No hay ventas en este período.',
        arriba: '#rpVistasEnDias'
    });
}

// ---------- Pollo ----------
// Todo en presas o unidades, para poder compararlo. La merma es el sobrante del cierre, el daño y lo que faltó en
// los conteos (la regla está en el servidor: aquí llega ya sumada); el porcentaje se saca sobre todo lo que salió

// "1 presa" o "4,264 presas"
function enPresas(cantidad) {
    return formatoCantidad(cantidad, 'pollo', false, true);
}

// Escribe en la pantalla lo que salió del pollo en un período y deja las fechas y el atajo en ese período
function mostrarPollo(datos) {
    reporte.pollo = datos;
    const p = datos.pollo;
    document.getElementById('rpMerma').textContent = enPresas(p.merma);
    document.getElementById('rpMermaNota').textContent = (p.salio > 0 ? formatoPorcentaje(100 * p.merma / p.salio) + ' de lo que salió · ' : '') + formatoBs(p.merma_bs);
    document.getElementById('rpPolloVendidas').textContent = enPresas(p.vendidas);
    // En pollos solo si llega a uno: "5 presas" no necesita repetirse
    document.getElementById('rpPolloVendidasNota').textContent = p.vendidas >= 8 ? formatoCantidad(p.vendidas, 'pollo') : '';
    document.getElementById('rpPersonal').textContent = enPresas(p.personal);
    document.getElementById('rpPersonalNota').textContent = 'Almuerzo y cena · ' + formatoBs(p.personal_bs);
    document.getElementById('rpCortesias').textContent = enPresas(p.cortesia);
    document.getElementById('rpCortesiasNota').textContent = formatoBs(p.cortesia_bs);
    // Lo que salió antes de la primera compra no tiene costo: se dice, para que los Bs no parezcan completos
    const sinCosto = document.getElementById('rpSinCosto');
    sinCosto.textContent = p.sin_costo > 0
        ? (p.sin_costo === 1 ? '1 presa salió' : enPresas(p.sin_costo) + ' salieron') + ' antes de la primera compra: no tienen costo y no suman en Bs.'
        : '';
    sinCosto.hidden = !(p.sin_costo > 0);
    marcarPeriodo('pollo', datos.desde, datos.hasta, reporte.atajoPollo);

    // Las dos tablas leen lo que acaba de llegar; se crean con lo primero que llega (antes dirían "no salió nada")
    if (reporte.tablasPollo) {
        Object.values(reporte.tablasPollo).forEach((tabla) => tabla.ajax.reload());
    } else {
        crearTablasDelPollo();
    }
}

// Pide lo que salió del pollo en un período. Si es lo primero que se pide y falla, la parte queda sin números:
// se vuelve a pedir con un atajo o al volver a abrirla
function pedirPollo(desde, hasta, atajo) {
    const pedido = ++reporte.pedidoPollo;
    return pedirPeriodo('getPollo', desde, hasta, ['rpPolloNumeros', 'rpPolloDetalle'], () => pedido === reporte.pedidoPollo,
        (datos) => {
            reporte.atajoPollo = atajo || null;
            mostrarPollo(datos);
        },
        () => {
            if (reporte.pollo) {
                mostrarPollo(reporte.pollo);
            }
        });
}

// La primera vez que se abre esta parte se pide este mes (y otra vez si esa primera vez falló)
function abrirPollo() {
    if (reporte.pollo === null && !document.getElementById('rpPolloNumeros').classList.contains('cargando')) {
        const [desde, hasta] = periodoDelAtajo('mes', reporte.hoy);
        pedirPollo(desde, hasta, 'mes');
    }
}

// Una cantidad en una tabla: el número, o una raya si es cero. Se busca y se ordena por su valor
function celdaCantidad(cantidad, modo) {
    if (modo !== 'display') {
        return Number(cantidad) || 0;
    }
    return Number(cantidad) ? formatoEntero(cantidad) : '<span class="tenue">—</span>';
}

// Lo que dijeron los conteos: lo que faltó (en óxido) y lo que sobró (en oliva). Se ordena por la diferencia
function celdaConteo(sobro, modo, fila) {
    const falto = Number(fila.falto) || 0;
    const sobra = Number(sobro) || 0;
    if (modo !== 'display' && modo !== 'filter') {
        return sobra - falto;
    }
    const partes = [];
    if (falto > 0) partes.push(modo === 'display' ? '<span class="falto">−' + formatoEntero(falto) + '</span>' : '-' + formatoEntero(falto));
    if (sobra > 0) partes.push(modo === 'display' ? '<span class="sobro">+' + formatoEntero(sobra) + '</span>' : '+' + formatoEntero(sobra));
    return partes.length ? partes.join(' ') : (modo === 'display' ? '<span class="tenue">—</span>' : '');
}

// La merma del día y, al lado, qué parte fue de todo lo que salió ese día
function celdaMerma(merma, modo, fila) {
    if (modo !== 'display') {
        return Number(merma) || 0;
    }
    const salio = Number(fila.salio) || 0;
    return celdaCantidad(merma, modo) + '<span class="porcentaje">' + (Number(merma) && salio > 0 ? formatoPorcentaje(100 * merma / salio) : '') + '</span>';
}

// Las dos tablas leen de lo que ya está en la pantalla (opción "lista" de crearTabla)
function crearTablasDelPollo() {
    const texto = $.fn.dataTable.render.text();
    reporte.tablasPollo = {};
    reporte.tablasPollo.dias = crearTabla('#rpTablaPolloDias', {
        lista: () => reporte.pollo ? reporte.pollo.dias : [],
        columnas: [
            // Como en las ventas por día: "Sáb 28/11/2026", una columna de texto que se ordena por la fecha
            { data: 'fecha', type: 'string', className: 'corto', render: (fecha, modo) => modo === 'display' || modo === 'filter' ? escaparHtml(diaDeLaSemana(fecha) + ' ' + formatoFecha(fecha)) : fecha },
            { data: 'vendidas', className: 'num', render: celdaCantidad },
            { data: 'personal', className: 'num', render: celdaCantidad },
            { data: 'sobrante', className: 'num', render: celdaCantidad },
            { data: 'danio', className: 'num', render: celdaCantidad },
            { data: 'sobro', className: 'num', render: celdaConteo },
            { data: 'cortesia', className: 'num', render: celdaCantidad },
            { data: 'merma', className: 'num', render: celdaMerma }
        ],
        // Del día más reciente al más antiguo
        orden: [[0, 'desc']],
        buscar: 'Buscar día…',
        vacia: 'No salió pollo en este período.',
        arriba: '#rpVistasEnPolloDias'
    });
    reporte.tablasPollo.bebidas = crearTabla('#rpTablaBebidas', {
        lista: () => reporte.pollo ? reporte.pollo.bebidas : [],
        columnas: [
            { data: 'nombre', render: texto },
            { data: 'vendidas', className: 'num', render: celdaCantidad },
            { data: 'personal', className: 'num', render: celdaCantidad },
            { data: 'cortesia', className: 'num', render: celdaCantidad },
            { data: 'danio', className: 'num', render: celdaCantidad },
            { data: 'sobro', className: 'num', render: celdaConteo },
            { data: 'merma', className: 'num', render: celdaCantidad }
        ],
        // Primero la que más se vendió
        orden: [[1, 'desc']],
        buscar: 'Buscar bebida…',
        vacia: 'No salieron bebidas en este período.',
        arriba: '#rpVistasEnBebidas'
    });
}

// Cambia entre el pollo día por día y las bebidas
function mostrarVistaPollo(vista) {
    const bebidas = vista === 'bebidas';
    document.getElementById('rpVistaPolloDias').hidden = bebidas;
    document.getElementById('rpVistaBebidas').hidden = !bebidas;
    // El botón pulsado quedó escondido con su vista: el foco pasa al mismo botón de la otra
    document.querySelector((bebidas ? '#rpVistaBebidas' : '#rpVistaPolloDias') + ' .filtro.activo').focus();
}

// ---------- Pronóstico ----------
// Lo calcula cada mañana la IA (Chronos-2) con las ventas hasta la noche anterior: aquí solo se lee. Todo en presas;
// lo que conviene preparar, en pollos (con el almuerzo y la cena del personal). Las cuentas las hace el servidor

// La gráfica muestra como mucho los últimos 62 días del período (dos meses): con más, las marcas no se distinguen.
// La tabla los tiene todos
const DIAS_EN_LA_GRAFICA = 62;
const MESES_CORTOS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

// "1 pollo" o "38 pollos"
function enPollos(pollos) {
    return Number(pollos) === 1 ? '1 pollo' : formatoEntero(pollos) + ' pollos';
}

// "1 día" o "47 días"
function enDias(dias) {
    return Number(dias) === 1 ? '1 día' : formatoEntero(dias) + ' días';
}

// Un día de los próximos: "Hoy 04/12", "Mañana 05/12" o "Sáb 06/12"
function rotuloDelProximo(fecha, hoy) {
    const corta = formatoFecha(fecha).slice(0, 5);
    if (fecha === hoy) return 'Hoy ' + corta;
    if (fecha === fechaMasDias(hoy, 1)) return 'Mañana ' + corta;
    return diaDeLaSemana(fecha) + ' ' + corta;
}

// Cuándo se calculó: "hoy a las 06:00", "ayer a las 06:00" o "el 01/12/2026 a las 06:00"
function cuandoSeCalculo(fechaHora, hoy) {
    const dia = String(fechaHora).slice(0, 10);
    const hora = formatoFecha(fechaHora).slice(-5);
    if (dia === hoy) return 'hoy a las ' + hora;
    if (dia === fechaMasDias(hoy, -1)) return 'ayer a las ' + hora;
    return 'el ' + formatoFecha(dia) + ' a las ' + hora;
}

// Lo que se lee de un día de la gráfica al pasar el mouse o al llegar con el teclado
function textoDelPronostico(dia) {
    return diaDeLaSemana(dia.fecha, true) + ' ' + formatoFecha(dia.fecha) + ' · lo más probable ' + formatoEntero(dia.p50)
        + ', de ' + formatoEntero(dia.p10) + ' a ' + formatoEntero(dia.p90);
}

// Los próximos días, uno al lado del otro: lo más probable (en presas), el rango y cuánto preparar (en pollos)
function mostrarProximos(datos) {
    const lista = document.getElementById('rpProximos');
    const vacio = document.getElementById('rpSinProximos');
    lista.textContent = '';
    datos.proximos.forEach((dia) => {
        const tarjeta = crearPieza('div', 'dia-pronostico');
        tarjeta.setAttribute('role', 'listitem');
        tarjeta.appendChild(crearPieza('span', 'rotulo', rotuloDelProximo(dia.fecha, datos.hoy)));
        tarjeta.appendChild(crearPieza('span', 'numero', formatoEntero(dia.p50)));
        tarjeta.appendChild(crearPieza('span', 'nota', 'de ' + formatoEntero(dia.p10) + ' a ' + formatoEntero(dia.p90)));
        const preparar = crearPieza('span', 'preparar');
        preparar.appendChild(crearPieza('span', 'rotulo', 'Preparar'));
        preparar.appendChild(document.createTextNode(enPollos(dia.pollos)));
        tarjeta.appendChild(preparar);
        lista.appendChild(tarjeta);
    });
    lista.hidden = datos.proximos.length === 0;
    document.getElementById('rpProximosDato').textContent = datos.noche
        ? 'En presas · con las ventas hasta el ' + diaDeLaSemana(datos.noche, true).toLowerCase() + ' ' + formatoFecha(datos.noche)
        : '';
    const e = datos.estado;
    vacio.textContent = datos.proximos.length ? ''
        : (e.faltan > 0
            ? 'Todavía no hay pronóstico: el primero sale cuando haya ' + e.minimo + ' días de ventas (' + (e.faltan === 1 ? 'falta 1' : 'faltan ' + e.faltan) + ').'
            : 'No hay pronóstico para hoy: falta el cálculo de anoche.');
    vacio.hidden = datos.proximos.length > 0;
}

// Cómo salió el último cálculo, y el botón para calcular ahora (cuando ya hay días de ventas suficientes)
function mostrarEstadoDelPronostico(datos) {
    const e = datos.estado;
    const partes = [];
    let alerta = false;
    if (reporte.calculando) {
        partes.push('Calculando… tarda alrededor de un minuto.');
    } else if (e.faltan > 0) {
        partes.push('Cada mañana se calcula con las ventas hasta la noche anterior.');
    } else if (e.fallo) {
        partes.push('El cálculo del ' + formatoFecha(e.fallo) + ' no se hizo. ' + e.motivo);
        alerta = true;
    } else if (!e.noche) {
        partes.push('Todavía no se calculó: pulsa "Calcular ahora".');
        alerta = true;
    } else {
        partes.push('Calculado ' + cuandoSeCalculo(e.bien, datos.hoy) + ', con las ventas hasta el ' + formatoFecha(e.noche) + '.');
        if (e.aviso) {
            partes.push('Ya no es de anoche: pulsa "Calcular ahora".');
            alerta = true;
        }
    }
    // La historia de la versión 1, si hay: qué días usa el pronóstico o por qué no la usa
    const h = e.historia;
    if (h && h.hay) {
        if (h.problema) {
            partes.push('La historia de la versión 1 no se usa: ' + h.problema + '.');
            alerta = true;
        } else if (h.usa) {
            partes.push('Incluye la historia de la versión 1: ' + formatoEntero(h.dias) + ' días, del ' + formatoFecha(h.desde) + ' al ' + formatoFecha(h.hasta) + '.');
        } else {
            partes.push('La historia de la versión 1 no se usa: termina el ' + formatoFecha(h.hasta) + ', más de ' + h.empalme + ' días antes de las ventas de este sistema.');
            alerta = true;
        }
    }
    if (e.programado === false) {
        partes.push('Falta programar la tarea de Windows que lo calcula cada mañana (está en la guía de instalación).');
        alerta = true;
    } else if (e.programado === true && e.faltan === 0 && !alerta && !reporte.calculando) {
        partes.push('Se calcula solo cada mañana.');
    }
    const texto = document.getElementById('rpEstadoPronostico');
    texto.textContent = partes.join(' ');
    texto.classList.toggle('alerta', alerta);
    document.getElementById('btnCalcularPronostico').hidden = e.faltan > 0 && !reporte.calculando;
}

// Escribe en la pantalla el pronóstico de un período y deja las fechas y el atajo en ese período
function mostrarPronostico(datos) {
    reporte.pronostico = datos;
    mostrarProximos(datos);
    mostrarEstadoDelPronostico(datos);

    const r = datos.resumen;
    const hay = r.dias > 0;
    const poner = (id, texto) => { document.getElementById(id).textContent = texto; };
    poner('rpErrorMedio', hay ? enPresas(Math.round(r.error_medio)) : '—');
    poner('rpErrorMedioNota', hay ? 'por día' + (r.wape === null ? '' : ' · ' + formatoPorcentaje(r.wape) + ' de lo vendido') : 'no hay días para comparar');
    poner('rpErrorRegla', hay ? enPresas(Math.round(r.error_regla)) : '—');
    poner('rpErrorReglaNota', hay ? 'por día' + (r.wape_regla === null ? '' : ' · ' + formatoPorcentaje(r.wape_regla)) : '');
    poner('rpDentro', hay ? formatoEntero(r.dentro) + ' de ' + enDias(r.dias) : '—');
    poner('rpDentroNota', 'el rango es para 8 de cada 10');
    poner('rpConLoSugerido', hay ? (r.falto === 0 ? 'No faltó' : 'Faltó ' + enDias(r.falto)) : '—');
    poner('rpConLoSugeridoNota', hay ? 'de ' + enDias(r.dias) + ' · sobraron ' + enPresas(Math.round(r.sobra)) + ' por día' : '');
    marcarPeriodo('pronostico', datos.desde, datos.hasta, reporte.atajoPronostico);

    dibujarGraficaDeRango(document.getElementById('graficaPronostico'), datos.dias);
    // La tabla lee lo que acaba de llegar; se crea con lo primero que llega
    if (reporte.tablaPronostico) {
        reporte.tablaPronostico.ajax.reload();
    } else {
        reporte.tablaPronostico = crearTablaDelPronostico();
    }
}

// Pide el pronóstico de un período. Si es lo primero que se pide y falla, la parte queda sin números: se vuelve a
// pedir con un atajo o al volver a abrirla
function pedirPronostico(desde, hasta, atajo) {
    const pedido = ++reporte.pedidoPronostico;
    return pedirPeriodo('getPronostico', desde, hasta, ['rpPronosticoNumeros', 'rpPronosticoDetalle'], () => pedido === reporte.pedidoPronostico,
        (datos) => {
            reporte.atajoPronostico = atajo || null;
            mostrarPronostico(datos);
        },
        () => {
            if (reporte.pronostico) {
                mostrarPronostico(reporte.pronostico);
            }
        });
}

// La primera vez que se abre esta parte se piden las últimas 4 semanas (y otra vez si esa primera vez falló): un
// período que siempre tiene días terminados para comparar, también a principio de mes
function abrirPronostico() {
    if (reporte.pronostico === null && !document.getElementById('rpPronosticoNumeros').classList.contains('cargando')) {
        const [desde, hasta] = periodoDelAtajo('4-semanas', reporte.hoy);
        pedirPronostico(desde, hasta, '4-semanas');
    }
}

// "Calcular ahora": lo mismo que hace cada mañana la tarea de Windows. Tarda alrededor de un minuto; la respuesta trae
// la parte con el período que se estaba viendo
function calcularPronostico(boton) {
    const visto = reporte.pronostico;
    // Sin nada a la vista, o con un cálculo en camino (el botón apagado), no se hace nada: un segundo pedido contado
    // aquí dejaría sin dueño la respuesta del primero
    if (!visto || boton.disabled) {
        return;
    }
    // Mientras se calcula, la línea lo dice (también si en ese minuto llega otro período)
    reporte.calculando = true;
    mostrarEstadoDelPronostico(visto);
    // Un período que se estaba pidiendo al pulsar ya no se muestra: esta respuesta trae la parte entera, del período
    // que se ve. Si mientras se calcula se pide otro período, lo que se ve es ese
    const pedido = ++reporte.pedidoPronostico;
    const apagadas = ['rpPronosticoNumeros', 'rpPronosticoDetalle'].map((id) => document.getElementById(id));
    enviarUnaVez(boton, () => fetch(base_url + '/Reportes/calcularPronostico?desde=' + encodeURIComponent(visto.desde) + '&hasta=' + encodeURIComponent(visto.hasta), { method: 'POST' })
        .then((respuesta) => {
            if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
            return respuesta.json();
        })
        .then((datos) => {
            reporte.calculando = false;
            if (pedido === reporte.pedidoPronostico) {
                apagadas.forEach((parte) => parte.classList.remove('cargando'));
                if (datos.estado) {
                    mostrarPronostico(datos);
                } else {
                    mostrarEstadoDelPronostico(reporte.pronostico);
                }
            } else if (reporte.pronostico) {
                // De esta respuesta vale lo que no depende del período: los próximos días y cómo salió el cálculo
                if (datos.estado) {
                    reporte.pronostico = Object.assign({}, reporte.pronostico, { proximos: datos.proximos, noche: datos.noche, estado: datos.estado });
                    mostrarProximos(reporte.pronostico);
                }
                mostrarEstadoDelPronostico(reporte.pronostico);
            }
            const sinDias = datos.status && datos.estado && datos.estado.faltan > 0;
            Swal.fire({
                icon: datos.status ? (sinDias ? 'info' : 'success') : 'error',
                title: datos.status ? (sinDias ? 'Todavía no hay pronóstico' : 'Pronóstico calculado') : 'No se calculó el pronóstico',
                text: datos.msg
            });
        })
        .catch((error) => {
            reporte.calculando = false;
            mostrarEstadoDelPronostico(reporte.pronostico);
            console.error('No se pudo calcular el pronóstico:', error);
            Swal.fire({
                icon: 'error',
                title: 'Sin respuesta',
                text: 'No se pudo saber si el pronóstico se calculó. La línea de arriba dice cuándo fue el último cálculo.'
            });
            // Se vuelve a leer lo que se ve (la línea de arriba se pone al día), salvo que mientras tanto se haya
            // pedido otro período: esa respuesta ya trae cómo salió
            if (pedido === reporte.pedidoPronostico) {
                return pedirPronostico(visto.desde, visto.hasta, reporte.atajoPronostico);
            }
        }));
}

// La gráfica de rango: por día, el rango del pronóstico (barra), lo más probable (raya) y lo vendido (punto). El
// detalle de cada día sale en un recuadro con el mouse o con el teclado: una sola parada del tabulador y las flechas
// recorren los días. La tabla de abajo tiene lo mismo en números
function dibujarGraficaDeRango(grafica, todos) {
    // Si se estaba recorriendo con el teclado, el foco vuelve al mismo día (o al más reciente) después de redibujar
    const enfocado = grafica.contains(document.activeElement) ? document.activeElement.dataset.fecha || '' : null;
    grafica.textContent = '';
    const frase = document.getElementById('rpFraseGrafica');
    const dias = todos.slice(-DIAS_EN_LA_GRAFICA);
    frase.textContent = todos.length > dias.length
        ? 'La gráfica muestra los últimos ' + dias.length + ' días del período; la tabla, los ' + formatoEntero(todos.length) + '.'
        : '';
    frase.hidden = frase.textContent === '';
    if (!dias.length) {
        grafica.appendChild(crearPieza('p', 'frase', 'No hay días para comparar en este período: cada día se compara cuando termina.'));
        return;
    }

    const eje = ejeDeLaGrafica(Math.max.apply(null, dias.map((dia) => Math.max(dia.vendidas, dia.p90))));
    const altura = (valor) => (valor / eje.techo * 100) + '%';
    const plano = crearPieza('div', 'grafica-plano');
    eje.marcas.forEach((marca) => {
        const linea = crearPieza('div', 'grafica-linea');
        linea.setAttribute('aria-hidden', 'true');
        linea.style.bottom = altura(marca);
        linea.appendChild(crearPieza('span', '', formatoEntero(marca)));
        plano.appendChild(linea);
    });
    const barras = crearPieza('div', 'grafica-barras');
    barras.setAttribute('role', 'list');
    barras.setAttribute('aria-label', 'Pronóstico y lo vendido cada día; las flechas recorren los días');
    const pie = crearPieza('div', 'grafica-pie');
    pie.setAttribute('aria-hidden', 'true');
    const recuadro = crearPieza('div', 'grafica-recuadro');
    recuadro.setAttribute('aria-hidden', 'true');
    recuadro.hidden = true;

    // El recuadro va encima de las marcas del día; si arriba no entra (los días más altos), va al costado, a la
    // derecha de la columna o, si tampoco entra, a la izquierda: nunca tapa las marcas del día que se mira
    function mostrarRecuadro(columna, dia) {
        recuadro.textContent = '';
        recuadro.appendChild(crearPieza('strong', '', 'Vendió ' + enPresas(dia.vendidas)));
        recuadro.appendChild(crearPieza('span', '', textoDelPronostico(dia)));
        recuadro.hidden = false;
        const ancho = recuadro.offsetWidth;
        const alto = recuadro.offsetHeight;
        const izquierdaColumna = plano.offsetLeft + columna.offsetLeft;
        const base = grafica.clientHeight - plano.offsetTop - plano.offsetHeight;
        const cima = Math.max(dia.vendidas, dia.p90) / eje.techo * plano.offsetHeight;
        if (cima + 12 + alto <= plano.offsetHeight) {
            const centro = izquierdaColumna + columna.offsetWidth / 2;
            recuadro.style.left = Math.min(Math.max(centro - ancho / 2, 0), grafica.clientWidth - ancho) + 'px';
            recuadro.style.bottom = (base + cima + 12) + 'px';
        } else {
            const derecha = izquierdaColumna + columna.offsetWidth + 8;
            recuadro.style.left = Math.max(0, derecha + ancho <= grafica.clientWidth ? derecha : izquierdaColumna - 8 - ancho) + 'px';
            recuadro.style.bottom = (base + Math.max(0, Math.min(cima - alto / 2, plano.offsetHeight - alto))) + 'px';
        }
    }
    function esconderRecuadro() {
        recuadro.hidden = true;
    }

    const columnas = [];
    dias.forEach((dia, i) => {
        const columna = crearPieza('div', 'grafica-dia');
        // Una sola parada del tabulador: la del día más reciente; las flechas pasan a los demás
        columna.tabIndex = i === dias.length - 1 ? 0 : -1;
        columna.dataset.fecha = dia.fecha;
        columna.setAttribute('role', 'listitem');
        columna.setAttribute('aria-label', 'Vendió ' + enPresas(dia.vendidas) + '. ' + textoDelPronostico(dia));
        const rango = crearPieza('span', 'rango');
        rango.style.bottom = altura(dia.p10);
        rango.style.height = ((dia.p90 - dia.p10) / eje.techo * 100) + '%';
        const medio = crearPieza('span', 'medio');
        medio.style.bottom = altura(dia.p50);
        const punto = crearPieza('span', 'vendido');
        punto.style.bottom = altura(dia.vendidas);
        columna.append(rango, medio, punto);
        ['pointerenter', 'focus'].forEach((evento) => columna.addEventListener(evento, () => mostrarRecuadro(columna, dia)));
        ['pointerleave', 'blur'].forEach((evento) => columna.addEventListener(evento, esconderRecuadro));
        columna.addEventListener('keydown', (evento) => {
            const destino = { ArrowLeft: i - 1, ArrowRight: i + 1, Home: 0, End: dias.length - 1 }[evento.key];
            if (evento.key === 'Escape') {
                esconderRecuadro();
            } else if (destino !== undefined && columnas[destino]) {
                evento.preventDefault();
                columna.tabIndex = -1;
                columnas[destino].tabIndex = 0;
                columnas[destino].focus();
            }
        });
        columnas.push(columna);
        barras.appendChild(columna);

        // Debajo: el número del día (el domingo, que suele vender más, resaltado) y el mes donde empieza la gráfica
        // y donde cambia (aunque falte el día 1)
        const numero = Number(dia.fecha.slice(8, 10));
        const mes = dia.fecha.slice(5, 7);
        const rotulo = crearPieza('span', diaDeLaSemana(dia.fecha, true) === 'Domingo' ? 'domingo' : '');
        rotulo.appendChild(crearPieza('b', '', String(numero)));
        rotulo.appendChild(document.createTextNode(i === 0 || mes !== dias[i - 1].fecha.slice(5, 7) ? MESES_CORTOS[Number(mes) - 1] : ''));
        pie.appendChild(rotulo);
    });
    plano.appendChild(barras);
    grafica.appendChild(plano);
    grafica.appendChild(pie);
    grafica.appendChild(recuadro);
    if (enfocado !== null) {
        const volver = columnas.find((columna) => columna.dataset.fecha === enfocado) || columnas[columnas.length - 1];
        columnas.forEach((columna) => { columna.tabIndex = columna === volver ? 0 : -1; });
        volver.focus();
    }
}

// Una cantidad de presas en la tabla: se ve con separador de miles y se ordena por su valor
function celdaPresas(presas, modo) {
    return modo === 'display' ? formatoEntero(presas) : Number(presas);
}

// Lo vendido menos lo más probable, con su signo; si quedó fuera del rango, lo dice debajo. Con los números como se
// ven en la fila: todo en presas enteras
function celdaDiferenciaDelPronostico(vendidas, modo, dia) {
    const vendidasEnteras = Math.round(Number(vendidas));
    const diferencia = vendidasEnteras - Math.round(Number(dia.p50));
    if (modo !== 'display' && modo !== 'filter') {
        return diferencia;
    }
    const fuera = vendidasEnteras < Math.round(dia.p10) || vendidasEnteras > Math.round(dia.p90);
    const signo = diferencia > 0 ? '+' : (diferencia < 0 ? (modo === 'display' ? '−' : '-') : '');
    const texto = signo + formatoEntero(Math.abs(diferencia));
    if (modo === 'filter') {
        return texto + (fuera ? ' fuera del rango' : '');
    }
    return texto + (fuera ? '<span class="tenue">fuera del rango</span>' : '');
}

// La tabla lee de lo que ya está en la pantalla (opción "lista" de crearTabla)
function crearTablaDelPronostico() {
    return crearTabla('#rpTablaPronostico', {
        lista: () => reporte.pronostico ? reporte.pronostico.dias : [],
        columnas: [
            // Como en las ventas por día: "Sáb 28/11/2026", una columna de texto que se ordena por la fecha
            { data: 'fecha', type: 'string', className: 'corto', render: (fecha, modo) => modo === 'display' || modo === 'filter' ? escaparHtml(diaDeLaSemana(fecha) + ' ' + formatoFecha(fecha)) : fecha },
            { data: 'p50', className: 'num', render: celdaPresas },
            { data: 'p10', className: 'num', render: (p10, modo, dia) => modo === 'display' || modo === 'filter' ? formatoEntero(p10) + ' a ' + formatoEntero(dia.p90) : Number(p10) },
            { data: 'pollos', className: 'num', render: (pollos, modo) => modo === 'display' || modo === 'filter' ? enPollos(pollos) : Number(pollos) },
            { data: 'vendidas', className: 'num', render: celdaPresas },
            { data: 'vendidas', className: 'num', render: celdaDiferenciaDelPronostico }
        ],
        // Del día más reciente al más antiguo
        orden: [[0, 'desc']],
        buscar: 'Buscar día…',
        vacia: 'No hay días para comparar en este período.'
    });
}

// ---------- Arqueos de caja ----------

// El número con el que sale en el arqueo: 12 → "000012"
function numeroDeCaja(id) {
    return String(Number(id) || 0).padStart(6, '0');
}

// Un momento de la caja y, debajo, quién. Se busca por las dos cosas y se ordena por la fecha. Los textos van
// escapados también al buscar: la tabla interpreta como HTML todo texto que trae un "&"
function celdaMomento(fecha, modo, quien) {
    if (modo !== 'display' && modo !== 'filter') {
        return fecha;
    }
    const cuando = escaparHtml(formatoFecha(fecha));
    if (modo === 'filter') {
        return cuando + ' ' + escaparHtml(quien);
    }
    return cuando + (quien ? '<span class="tenue">' + escaparHtml(quien) + '</span>' : '');
}

// El cierre: cuándo y, si no fue quien la abrió, quién. La que sigue abierta lo dice (en color de aviso si
// quedó abierta de un día anterior, como en Caja) y al ordenar queda después de todas. Al buscar, también lo que
// pasó según la revisión: va en esta columna, que es de texto, porque en la de la diferencia (de números)
// DataTables no encuentra las palabras con tilde o eñe
function celdaCierre(fecha, modo, caja) {
    if (caja.abierta) {
        const estado = estadoFila(!caja.olvidada, 'Abierta', 'Abierta', { alerta: true, motivo: 'Quedó abierta de un día anterior' });
        return modo === 'display' ? estado : (modo === 'filter' ? 'Abierta' : '9999-12-31 00:00:00');
    }
    const celda = celdaMomento(fecha, modo, modo === 'display' && caja.cerro === caja.abrio ? '' : caja.cerro);
    return modo === 'filter' && caja.revisar && cierreRevisado(caja) && caja.nota ? celda + ' ' + escaparHtml(caja.nota) : celda;
}

// ¿Ya se revisó el cierre? Cómo quedó: "cierto" o "falsa"
function cierreRevisado(caja) {
    return caja.revision === 'cierto' || caja.revision === 'falsa';
}

// Cómo salió el cierre y, debajo, si quedó para revisar: el botón "Revisar" (el motivo se lee al pasar el mouse) o,
// si ya se revisó, cómo quedó (lo que pasó, al pasar el mouse). Los dos abren la ventana "Revisar cierre". Al buscar
// se encuentra también por cómo quedó (lo que pasó se busca en la columna del cierre)
function celdaDiferencia(diferencia, modo, caja) {
    if (modo !== 'display' && modo !== 'filter') {
        return celdaMonto(diferencia, modo);
    }
    const texto = diferencia === null ? celdaMonto(null, modo) : textoDiferencia(diferencia);
    const revisado = caja.revisar && cierreRevisado(caja);
    const marca = !caja.revisar ? '' : (!revisado ? 'Revisar' : (caja.revision === 'cierto' ? 'Era cierto' : 'Falsa alarma'));
    if (modo === 'filter') {
        return texto + (marca ? ' ' + marca : '');
    }
    const color = diferencia < 0 ? 'text-danger' : (diferencia > 0 ? 'text-warning' : 'text-success');
    const html = diferencia === null ? texto : '<span class="' + color + '">' + texto + '</span>';
    if (!caja.revisar) {
        return html;
    }
    return html + (revisado
        ? botonFila(caja.revision === 'cierto' ? 'alert-circle-outline' : 'check-circle-outline', marca, 'revisar',
            { clase: 'revisado' + (caja.revision === 'cierto' ? ' cierto' : ''), titulo: caja.nota })
        : botonFila('magnify', 'Revisar', 'revisar', { clase: 'pendiente', titulo: caja.motivo }));
}

// Lo que debía haber en el cajón y, debajo, lo que lo explica cuando no son solo las ventas en efectivo
function celdaDebeHaber(monto, modo, caja) {
    if (modo !== 'display' || monto === null) {
        return celdaMonto(monto, modo);
    }
    const partes = [];
    if (Number(caja.fondo) > 0) partes.push('con ' + formatoBs(caja.fondo) + ' de cambio');
    if (Number(caja.salidas) > 0) partes.push('menos ' + formatoBs(caja.salidas) + ' de salidas');
    return formatoBs(monto) + (partes.length ? '<span class="tenue">' + escaparHtml(partes.join(' · ')) + '</span>' : '');
}

function crearTablaDeArqueos() {
    return crearTabla('#rpTablaArqueos', {
        url: base_url + '/Reportes/getArqueos',
        columnas: [
            { data: 'id_caja', className: 'corto', render: (id, modo) => modo === 'display' ? '<span class="codigo">' + numeroDeCaja(id) + '</span>' : (modo === 'filter' ? numeroDeCaja(id) : id) },
            { data: 'apertura', type: 'string', className: 'corto', render: (fecha, modo, caja) => celdaMomento(fecha, modo, caja.abrio) },
            { data: 'cierre', type: 'string', className: 'corto', render: celdaCierre },
            { data: 'vendido', className: 'num', render: celdaMonto },
            { data: 'esperado', className: 'num', render: celdaDebeHaber },
            { data: 'contado', className: 'num', render: celdaMonto },
            { data: 'diferencia', className: 'num', render: celdaDiferencia },
            { data: 'id_caja', className: 'acciones', orderable: false, searchable: false,
                // El mismo nombre que en Inicio y en Caja: "Arqueo parcial" si la caja sigue abierta
                render: (id, modo, caja) => modo === 'display' ? enlaceFila('file-pdf-box', caja.abierta ? 'Arqueo parcial' : 'Ver arqueo', base_url + '/Reportes/arqueoCaja/' + id) : id }
        ],
        // De la caja más nueva a la más antigua
        orden: [[0, 'desc']],
        buscar: 'Buscar fecha o persona…',
        vacia: 'Todavía no hay cajas.',
        filtros: {
            todos: { texto: 'Todos', prueba: () => true },
            // Los que quedaron para revisar y nadie revisó todavía
            revisar: { texto: 'Para revisar', prueba: (caja) => caja.revisar && !cierreRevisado(caja) }
        },
        acciones: {
            revisar: (caja) => abrirRevision(caja)
        }
    });
}

// La lista se pide la primera vez que se abre esta parte; al volver a ella se lee otra vez, para que
// muestre también lo que pasó mientras tanto
function mostrarArqueos() {
    if (reporte.arqueos) {
        reporte.arqueos.ajax.reload(null, false);
    } else {
        reporte.arqueos = crearTablaDeArqueos();
    }
}

// ---------- Revisar un cierre ----------

// Cada vez que se abre la ventana se cuenta un pedido: una respuesta que llega tarde, de una ventana anterior, no
// llena la que está abierta ahora
let pedidoRevision = 0;
// Mientras se guarda, la ventana no se cierra (ni con Esc, ni con la X, ni con un clic afuera): la respuesta tiene
// que caer en la ventana que la pidió
let guardandoRevision = false;
let modalRevisar = null;
// Lo que tenía el foco al abrir la ventana: al cerrarla, el foco vuelve ahí (Bootstrap lo devuelve solo cuando la
// ventana se abre con data-toggle)
let abridorRevision = null;

// El ícono de cada parte de la verificación del turno
const ICONOS_VERIFICACION = { Efectivo: 'cash-register', Ventas: 'chart-line', Pollo: 'fridge-outline', IA: 'robot' };

// Una parte de la verificación del turno: qué, lo que dice y cómo salió (en oliva si está bien; en brasa si pide
// mirar; una raya si no hay dato). Todo como texto
function lineaDeVerificacion(linea) {
    const li = document.createElement('li');
    const icono = document.createElement('i');
    icono.className = 'mdi mdi-' + (ICONOS_VERIFICACION[linea.que] || 'information-outline');
    icono.setAttribute('aria-hidden', 'true');
    const que = document.createElement('span');
    que.className = 'que';
    que.textContent = linea.que;
    const dice = document.createElement('span');
    dice.className = 'dice';
    dice.textContent = linea.texto;
    const estado = document.createElement('span');
    if (linea.estado === 'sin_dato') {
        estado.className = 'dice';
        estado.textContent = '—';
    } else {
        estado.className = 'estado ' + (linea.estado === 'bien' ? 'activo' : 'alerta');
        estado.textContent = linea.rotulo;
    }
    li.append(icono, que, dice, estado);
    return li;
}

// Lee la revisión de un cierre y llena la ventana. Devuelve false si no se pudo (ya avisó) o si otra ventana se abrió
// después
async function llenarRevision(idCaja, pedido) {
    let datos;
    try {
        const respuesta = await fetch(base_url + '/Reportes/getRevision/' + encodeURIComponent(idCaja));
        datos = await respuesta.json();
    } catch (error) {
        console.error('Error al leer la revisión:', error);
        datos = { status: false, msg: 'No se pudo leer el cierre. Inténtalo de nuevo.' };
    }
    if (pedido !== pedidoRevision) {
        return false;
    }
    if (!datos.status) {
        Swal.fire({ icon: 'error', title: 'No se pudo abrir', text: datos.msg });
        return false;
    }
    const form = document.getElementById('formRevisar');
    form.reset();
    limpiarErrores(form);
    document.getElementById('tituloRevisar').textContent = 'Revisar cierre N.º ' + numeroDeCaja(datos.id_caja);
    // El resultado del cuadre, con las mismas palabras y colores que la lista
    const resultado = document.getElementById('revisarResultado');
    const diferencia = datos.diferencia;
    resultado.textContent = diferencia === null ? '—' : textoDiferencia(diferencia);
    resultado.className = 'numero' + (diferencia === null ? '' : (diferencia < 0 ? ' text-danger' : (diferencia > 0 ? ' text-warning' : ' text-success')));
    document.getElementById('revisarQuien').textContent = 'Cerró ' + datos.cerro + ' · ' + formatoFecha(datos.cierre);
    document.getElementById('revisarMotivo').textContent = datos.motivo;
    // La causa probable (las mismas reglas que el cierre y el arqueo en PDF) y qué mirar
    const causa = datos.causa || { texto: 'No se encontró una causa en el efectivo ni en las ventas del turno.', mirar: 'Mira la verificación del turno y pregunta a quien cerró la caja.' };
    document.getElementById('revisarCausa').textContent = causa.texto;
    document.getElementById('revisarMirar').textContent = causa.mirar;
    document.getElementById('revisarVerificacion').replaceChildren(...datos.verificacion.map(lineaDeVerificacion));
    document.getElementById('revisarIdCaja').value = datos.id_caja;
    document.getElementById('revisarNota').placeholder = datos.ejemplo;
    ponerRevision(form, datos.revision, datos.version);
    return true;
}

// Cómo quedó, si ya se revisó (guardar otra vez lo corrige), y la huella de lo que muestra la ventana
function ponerRevision(form, revision, version) {
    document.getElementById('revisarVersion').value = version;
    form.querySelectorAll('input[name="revision"]').forEach((opcion) => { opcion.checked = !!revision && opcion.value === revision.valor; });
    document.getElementById('revisarNota').value = revision ? revision.nota : '';
    const yaRevisado = document.getElementById('revisarYaRevisado');
    yaRevisado.textContent = revision ? 'Lo revisó ' + revision.quien + ' el ' + formatoFecha(revision.cuando) + '. Si guardas otra vez, queda lo nuevo.' : '';
    yaRevisado.hidden = !revision;
}

// Abre la ventana con los datos en la mano, si la lista de arqueos sigue a la vista (mientras llegaban se pudo
// cambiar de parte)
async function abrirRevision(caja) {
    const abridor = document.activeElement;
    if (await llenarRevision(caja.id_caja, ++pedidoRevision) && !document.getElementById('rpArqueos').hidden) {
        abridorRevision = abridor;
        modalRevisar.show();
    }
}

// Al cerrar la ventana, el foco vuelve a la fila: al botón con el que se abrió o, si la lista se volvió a leer (después
// de guardar), al de la misma caja; si ya no está (el filtro "Para revisar" la escondió), al buscador
function devolverFocoRevision(idCaja) {
    let destino = abridorRevision && abridorRevision.isConnected ? abridorRevision : null;
    if (!destino && reporte.arqueos && typeof reporte.arqueos.rows === 'function') {
        reporte.arqueos.rows({ page: 'current' }).every(function () {
            if (!destino && Number(this.data().id_caja) === idCaja && this.node()) {
                destino = this.node().querySelector('[data-accion="revisar"]');
            }
        });
    }
    destino = destino || document.querySelector('#rpArqueos input[type="search"]');
    abridorRevision = null;
    if (destino) {
        destino.focus();
    }
}

// Guarda cómo quedó: el botón queda apagado mientras se guarda (un doble clic no envía dos veces)
function guardarRevision() {
    const form = document.getElementById('formRevisar');
    enviarUnaVez(document.getElementById('btnGuardarRevision'), async () => {
        limpiarErrores(form);
        const pedido = pedidoRevision;
        let datos;
        guardandoRevision = true;
        try {
            const respuesta = await fetch(base_url + '/Reportes/guardarRevision', { method: 'POST', body: new FormData(form) });
            datos = await respuesta.json();
        } catch (error) {
            console.error('Error al guardar la revisión:', error);
            reporte.arqueos.ajax.reload(null, false);
            Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se pudo saber si se guardó. Mira la lista antes de volver a guardar.' });
            return;
        } finally {
            guardandoRevision = false;
        }

        if (datos.status) {
            const idCaja = Number(document.getElementById('revisarIdCaja').value);
            modalRevisar.hide();
            reporte.arqueos.ajax.reload(null, false);
            // Al cerrar el aviso, el foco vuelve a la fila (la ventana ya se cerró detrás)
            Swal.fire({ icon: 'success', title: 'Revisión guardada', text: datos.msg, returnFocus: false, didClose: () => devolverFocoRevision(idCaja) });
            return;
        }
        if (datos.cambio && pedido === pedidoRevision) {
            // Ya se había revisado (otra persona, otra pestaña o una respuesta que no llegó): la ventana se pone al día
            // con lo que trae la respuesta (cómo quedó y la huella de ahora) y después se avisa
            limpiarErrores(form);
            ponerRevision(form, datos.revision, datos.version);
            reporte.arqueos.ajax.reload(null, false);
            Swal.fire({ icon: 'warning', title: 'El cierre ya se revisó', text: datos.msg });
            return;
        }
        if (!datos.campo || !marcarError(form, datos.campo, datos.msg)) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: datos.msg });
        }
    });
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const caja = document.getElementById('rpVentas');
        reporte.hoy = caja.dataset.hoy;
        // La pantalla abre con las ventas de este mes, que el servidor dejó en la página
        reporte.ventas = JSON.parse(caja.dataset.ventas);
        reporte.atajo = 'mes';
        crearTablasDeVentas();
        mostrarVentas(reporte.ventas);

        // Los atajos de cada parte piden su período
        [['rpAtajos', pedirVentas], ['rpPolloAtajos', pedirPollo], ['rpPronosticoAtajos', pedirPronostico]].forEach(([id, pedir]) => {
            document.getElementById(id).addEventListener('click', (evento) => {
                const boton = evento.target.closest('button[data-periodo]');
                if (boton) {
                    const [desde, hasta] = periodoDelAtajo(boton.dataset.periodo, reporte.hoy);
                    pedir(desde, hasta, boton.dataset.periodo);
                }
            });
        });
        Object.keys(PERIODOS).forEach((parte) => {
            [PERIODOS[parte].desde, PERIODOS[parte].hasta].forEach((id) => {
                const campo = document.getElementById(id);
                campo.addEventListener('change', () => alCambiarFecha(campo, parte));
                campo.addEventListener('blur', () => alSalirDeLaFecha(parte));
            });
        });
        document.querySelectorAll('.pestana').forEach((boton) => {
            boton.addEventListener('click', () => mostrarParte(boton.dataset.parte));
        });
        document.getElementById('rpDetalle').addEventListener('click', (evento) => {
            const boton = evento.target.closest('button[data-vista]');
            if (boton) {
                mostrarVista(boton.dataset.vista);
            }
        });
        document.getElementById('rpPolloDetalle').addEventListener('click', (evento) => {
            const boton = evento.target.closest('button[data-vista-pollo]');
            if (boton) {
                mostrarVistaPollo(boton.dataset.vistaPollo);
            }
        });

        const calcular = document.getElementById('btnCalcularPronostico');
        calcular.addEventListener('click', () => calcularPronostico(calcular));

        // La ventana "Revisar cierre": una sola instancia, que no se cierra mientras guarda; al abrirse, el foco va a
        // cómo quedó (la opción elegida o la primera)
        modalRevisar = new bootstrap.Modal(document.getElementById('modalRevisar'));
        $('#modalRevisar').on('hide.bs.modal', (evento) => {
            if (guardandoRevision) {
                evento.preventDefault();
            }
        });
        $('#modalRevisar').on('shown.bs.modal', () => {
            const opciones = Array.from(document.querySelectorAll('#formRevisar input[name="revision"]'));
            (opciones.find((opcion) => opcion.checked) || opciones[0]).focus();
        });
        // Cerrada sin guardar (Esc, la X o un clic afuera): el foco vuelve a la fila. Después de guardar lo devuelve
        // el aviso al cerrarse
        $('#modalRevisar').on('hidden.bs.modal', () => {
            if (!Swal.isVisible()) {
                devolverFocoRevision(Number(document.getElementById('revisarIdCaja').value));
            }
        });
        document.getElementById('formRevisar').addEventListener('submit', (evento) => {
            evento.preventDefault();
            guardarRevision();
        });

        mostrarParte({ '#pollo': 'pollo', '#pronostico': 'pronostico', '#arqueos': 'arqueos' }[location.hash] || 'ventas');
    });
}
