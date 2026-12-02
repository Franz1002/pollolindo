// Pantalla Reportes: las ventas de un período (los números, por producto y por día) y las dos partes
// de la pantalla (Ventas y Arqueos de caja).

const ATAJOS_DE_PERIODO = ['hoy', 'ayer', 'semana', 'mes', 'mes-pasado'];

const reporte = {
    hoy: '',        // la fecha de hoy según el servidor ("2026-11-29")
    ventas: null,   // lo último que entregó el servidor: { desde, hasta, resumen, productos, dias }
    atajo: null,    // el atajo con el que se eligió el período, si se eligió con uno
    pedido: 0,      // número del último pedido: una respuesta atrasada no pisa a una más nueva
    tablas: {},     // las dos tablas de ventas: se vuelven a leer con cada período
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

    document.getElementById('rpDesde').value = ventas.desde;
    document.getElementById('rpHasta').value = ventas.hasta;
    document.getElementById('rpPdf').href = base_url + '/Reportes/ventasPdf?desde=' + encodeURIComponent(ventas.desde) + '&hasta=' + encodeURIComponent(ventas.hasta);
    const atajo = atajoDelPeriodo(ventas.desde, ventas.hasta, reporte.hoy, reporte.atajo);
    document.querySelectorAll('#rpAtajos .filtro').forEach((boton) => {
        const elegido = boton.dataset.periodo === atajo;
        boton.classList.toggle('activo', elegido);
        boton.setAttribute('aria-pressed', elegido ? 'true' : 'false');
    });

    // Las dos tablas vuelven a leer su lista, que ya está en la pantalla
    Object.values(reporte.tablas).forEach((tabla) => tabla.ajax.reload());
}

// Pide al servidor las ventas de un período. Si no se puede, la pantalla vuelve al período que estaba
// viendo: los números y las fechas nunca quedan hablando de períodos distintos
function pedirVentas(desde, hasta, atajo) {
    const pedido = ++reporte.pedido;
    const partes = [document.getElementById('rpNumeros'), document.getElementById('rpDetalle')];
    partes.forEach((parte) => parte.classList.add('cargando'));
    const volverAlAnterior = (aviso) => {
        mostrarVentas(reporte.ventas);
        Swal.fire(aviso);
    };
    return fetch(base_url + '/Reportes/getVentas?desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta))
        .then((respuesta) => {
            if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
            return respuesta.json();
        })
        .then((ventas) => {
            if (pedido !== reporte.pedido) {
                return; // mientras tanto se pidió otro período
            }
            if (!ventas.status) {
                volverAlAnterior({ icon: 'warning', title: 'Atención', text: ventas.msg });
                return;
            }
            reporte.atajo = atajo || null;
            mostrarVentas(ventas);
        })
        .catch((error) => {
            console.error('No se pudo cargar el reporte:', error);
            if (pedido === reporte.pedido) {
                volverAlAnterior({ icon: 'error', title: 'Error', text: 'No se pudo cargar el reporte. Revisa la conexión e inténtalo de nuevo.' });
            }
        })
        .finally(() => {
            if (pedido === reporte.pedido) {
                partes.forEach((parte) => parte.classList.remove('cargando'));
            }
        });
}

// Al cambiar una de las dos fechas. Si quedan cruzadas, manda la que se acaba de cambiar
function alCambiarFecha(cambiada) {
    const desde = document.getElementById('rpDesde');
    const hasta = document.getElementById('rpHasta');
    if (!fechaLista(desde.value) || !fechaLista(hasta.value)) {
        return;
    }
    if (desde.value > hasta.value) {
        (cambiada === desde ? hasta : desde).value = cambiada.value;
    }
    if (desde.value !== reporte.ventas.desde || hasta.value !== reporte.ventas.hasta) {
        pedirVentas(desde.value, hasta.value, null);
    }
}

// Al salir de una fecha que quedó vacía o a medio escribir, vuelve la del período que se está viendo
function alSalirDeLaFecha() {
    const desde = document.getElementById('rpDesde');
    const hasta = document.getElementById('rpHasta');
    if (!fechaLista(desde.value) || !fechaLista(hasta.value)) {
        desde.value = reporte.ventas.desde;
        hasta.value = reporte.ventas.hasta;
    }
}

// Muestra una de las dos partes de la pantalla. La dirección la recuerda (#arqueos): al recargar, o
// al llegar desde Caja, se abre esa
function mostrarParte(parte) {
    const arqueos = parte === 'arqueos';
    document.getElementById('rpVentas').hidden = arqueos;
    document.getElementById('rpDetalle').hidden = arqueos;
    // El botón del PDF es de las ventas: en los arqueos no se ve, pero guarda su lugar (la cabecera no salta)
    document.getElementById('rpPdf').classList.toggle('invisible', arqueos);
    document.getElementById('rpArqueos').hidden = !arqueos;
    document.querySelectorAll('.pestana').forEach((boton) => {
        const elegida = (boton.dataset.parte === 'arqueos') === arqueos;
        boton.classList.toggle('activa', elegida);
        boton.setAttribute('aria-pressed', elegida ? 'true' : 'false');
    });
    history.replaceState(null, '', arqueos ? '#arqueos' : location.pathname + location.search);
    if (arqueos) {
        mostrarArqueos();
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
                render: (id, modo, caja) => modo === 'display' ? enlaceFila('file-pdf-box', caja.abierta ? 'Ver parcial' : 'Ver arqueo', base_url + '/Reportes/arqueoCaja/' + id) : id }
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

        document.getElementById('rpAtajos').addEventListener('click', (evento) => {
            const boton = evento.target.closest('button[data-periodo]');
            if (boton) {
                const [desde, hasta] = periodoDelAtajo(boton.dataset.periodo, reporte.hoy);
                pedirVentas(desde, hasta, boton.dataset.periodo);
            }
        });
        ['rpDesde', 'rpHasta'].forEach((id) => {
            const campo = document.getElementById(id);
            campo.addEventListener('change', () => alCambiarFecha(campo));
            campo.addEventListener('blur', alSalirDeLaFecha);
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

        mostrarParte(location.hash === '#arqueos' ? 'arqueos' : 'ventas');
    });
}
