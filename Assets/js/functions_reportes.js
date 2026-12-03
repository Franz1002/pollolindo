// Pantalla Reportes: sus tres partes. Ventas (los números de un período, por producto y por día), Pollo (lo que
// salió del inventario en un período: la merma, lo vendido, lo del personal y las cortesías, día por día y por
// bebida) y Arqueos de caja.

const ATAJOS_DE_PERIODO = ['hoy', 'ayer', 'semana', 'mes', 'mes-pasado'];

// Las dos partes con período: dónde están sus fechas y sus atajos
const PERIODOS = {
    ventas: { desde: 'rpDesde', hasta: 'rpHasta', atajos: '#rpAtajos .filtro' },
    pollo: { desde: 'rpPolloDesde', hasta: 'rpPolloHasta', atajos: '#rpPolloAtajos .filtro' }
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
    arqueos: null   // la tabla de arqueos: se crea la primera vez que se abre esa parte
};

// ---------- Fechas del período ----------
// Se manejan como texto "AAAA-MM-DD", sin horas: así el resultado no depende de la hora del navegador

function fechaMasDias(fecha, dias) {
    const [anio, mes, dia] = fecha.split('-').map(Number);
    return new Date(Date.UTC(anio, mes - 1, dia + dias)).toISOString().slice(0, 10);
}

// El período de cada atajo, contado desde "hoy": [desde, hasta], los dos días incluidos.
// La semana empieza el lunes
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
    const visto = parte === 'pollo' ? reporte.pollo : reporte.ventas;
    if (!visto || desde.value !== visto.desde || hasta.value !== visto.hasta) {
        (parte === 'pollo' ? pedirPollo : pedirVentas)(desde.value, hasta.value, null);
    }
}

// Al salir de una fecha que quedó vacía o a medio escribir, vuelve la del período que se está viendo
function alSalirDeLaFecha(parte = 'ventas') {
    const desde = document.getElementById(PERIODOS[parte].desde);
    const hasta = document.getElementById(PERIODOS[parte].hasta);
    const visto = parte === 'pollo' ? reporte.pollo : reporte.ventas;
    if (visto && (!fechaLista(desde.value) || !fechaLista(hasta.value))) {
        desde.value = visto.desde;
        hasta.value = visto.hasta;
    }
}

// Muestra una de las tres partes de la pantalla. La dirección la recuerda (#pollo, #arqueos): al recargar, o
// al llegar desde Caja, se abre esa
function mostrarParte(parte) {
    const elegida = ['pollo', 'arqueos'].includes(parte) ? parte : 'ventas';
    document.getElementById('rpVentas').hidden = elegida !== 'ventas';
    document.getElementById('rpDetalle').hidden = elegida !== 'ventas';
    document.getElementById('rpPollo').hidden = elegida !== 'pollo';
    document.getElementById('rpPolloDetalle').hidden = elegida !== 'pollo';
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
// quedó abierta de un día anterior, como en Caja) y al ordenar queda después de todas
function celdaCierre(fecha, modo, caja) {
    if (caja.abierta) {
        const estado = estadoFila(!caja.olvidada, 'Abierta', 'Abierta', { alerta: true, motivo: 'Quedó abierta de un día anterior' });
        return modo === 'display' ? estado : (modo === 'filter' ? 'Abierta' : '9999-12-31 00:00:00');
    }
    return celdaMomento(fecha, modo, modo === 'display' && caja.cerro === caja.abrio ? '' : caja.cerro);
}

// Cómo salió el cierre y, si hay que revisarlo, el aviso (el motivo se lee al pasar el mouse)
function celdaDiferencia(diferencia, modo, caja) {
    if (modo !== 'display' && modo !== 'filter') {
        return celdaMonto(diferencia, modo);
    }
    const texto = diferencia === null ? celdaMonto(null, modo) : textoDiferencia(diferencia);
    if (modo === 'filter') {
        return texto + (caja.revisar ? ' Revisar' : '');
    }
    const color = diferencia < 0 ? 'text-danger' : (diferencia > 0 ? 'text-warning' : 'text-success');
    return (diferencia === null ? texto : '<span class="' + color + '">' + texto + '</span>')
        + (caja.revisar ? '<span class="tenue">' + estadoFila(false, '', 'Revisar', { alerta: true, motivo: caja.motivo }) + '</span>' : '');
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
            revisar: { texto: 'Para revisar', prueba: (caja) => caja.revisar }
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
        [['rpAtajos', pedirVentas], ['rpPolloAtajos', pedirPollo]].forEach(([id, pedir]) => {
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

        mostrarParte({ '#pollo': 'pollo', '#arqueos': 'arqueos' }[location.hash] || 'ventas');
    });
}
