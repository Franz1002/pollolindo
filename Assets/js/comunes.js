// Piezas comunes a todas las pantallas. Se carga en el pie, antes del script de cada pantalla.

// Un texto escrito por una persona, listo para meterlo en HTML: se muestra como texto y nunca
// se ejecuta como código (protección contra XSS). Para tablas, usar $.fn.dataTable.render.text().
function escaparHtml(texto) {
    return String(texto ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// Dinero y fechas: una sola forma en todo el sistema, la misma que usa Helpers.php en el servidor.
// Si el dueño quiere otro formato, se cambia aquí (y en Helpers.php)

// 1234.5 → "1,234.50": solo el número, con dos decimales. Redondea como PHP (1.005 → 1.01 y
// 999.995 → 1,000.00): primero a 15 cifras, para no arrastrar el error de los decimales binarios
function formatoNumero(monto) {
    const n = Number(monto);
    const valor = Number.isFinite(n) ? Math.sign(n) * Math.round(Number((Math.abs(n) * 100).toPrecision(15))) / 100 : 0;
    const [entero, decimales] = valor.toFixed(2).split('.');
    return entero.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + decimales;
}

// 1234.5 → "Bs 1,234.50"
function formatoBs(monto) {
    return 'Bs ' + formatoNumero(monto);
}

// Cómo salió un cierre de caja, con las mismas palabras que el arqueo: "Sobran Bs 28.00", "Faltan Bs 5.00"
// o "Cuadra"
function textoDiferencia(diferencia) {
    const d = Number(diferencia) || 0;
    return d === 0 ? 'Cuadra' : (d < 0 ? 'Faltan ' : 'Sobran ') + formatoBs(Math.abs(d));
}

// Una cantidad del inventario, como se dice en el local: el pollo, que se guarda en presas, en pollos y presas
// (20 → "2 pollos y 4 presas"); una bebida, en unidades ("1 unidad"). Con "conSigno", "+" o "-" adelante
// (para el historial); con "enPresas", el pollo solo en presas (lo que sale sin venderse se cuenta por presa:
// "9 presas"). La misma regla que formatoCantidad de Helpers.php
function formatoCantidad(cantidad, tipo, conSigno, enPresas) {
    const c = Math.trunc(Number(cantidad) || 0);
    const signo = c < 0 ? '-' : (conSigno && c > 0 ? '+' : '');
    const n = Math.abs(c);
    const plural = (k, uno, varios) => formatoEntero(k) + ' ' + (k === 1 ? uno : varios);
    if (tipo !== 'pollo') {
        return signo + plural(n, 'unidad', 'unidades');
    }
    const pollos = enPresas ? 0 : Math.floor(n / 8);
    const presas = enPresas ? n : n % 8;
    if (pollos === 0) {
        return signo + plural(presas, 'presa', 'presas');
    }
    return signo + plural(pollos, 'pollo', 'pollos') + (presas > 0 ? ' y ' + plural(presas, 'presa', 'presas') : '');
}

// 1234.5 → "1,235": un monto sin centavos, para los rótulos de una gráfica
function formatoEntero(monto) {
    return formatoNumero(Math.round(Number(monto) || 0)).slice(0, -3);
}

// 4.827 → "4.8 %": un porcentaje con un decimal. Redondea como PHP. La misma regla que formatoPorcentaje de Helpers.php
function formatoPorcentaje(valor) {
    const n = Number(valor);
    const redondeado = Number.isFinite(n) ? Math.sign(n) * Math.round(Number((Math.abs(n) * 10).toPrecision(15))) / 10 : 0;
    return (redondeado === 0 ? 0 : redondeado).toFixed(1) + ' %';
}

// "2026-11-26 23:14:05" (como lo guarda la base) → "26/11/2026 23:14"; "2026-11-26" → "26/11/2026".
// Sin fecha, texto vacío; lo que no es una fecha se devuelve tal cual
function formatoFecha(fecha) {
    const partes = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(String(fecha ?? ''));
    if (!partes) return String(fecha ?? '');
    return partes[3] + '/' + partes[2] + '/' + partes[1] + (partes[4] ? ' ' + partes[4] + ':' + partes[5] : '');
}

// "2026-11-28" → "Sáb"; con largo, "Sábado". Si no es una fecha, texto vacío
function diaDeLaSemana(fecha, largo) {
    const partes = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(fecha ?? ''));
    if (!partes) return '';
    const dias = largo
        ? ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
        : ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    return dias[new Date(Number(partes[1]), Number(partes[2]) - 1, Number(partes[3])).getDay()];
}

// ---------- Gráficas ----------
// Las piezas que comparten las gráficas del sistema (Inicio: lo vendido cada día; Reportes: el pronóstico)

// El eje de una gráfica: líneas en números redondos (1, 2 o 5 por una potencia de 10) y un techo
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

// Una pieza de la gráfica, con su texto como texto (nunca como HTML)
function crearPieza(etiqueta, clase, texto) {
    const pieza = document.createElement(etiqueta);
    if (clase) pieza.className = clase;
    if (texto !== undefined) pieza.textContent = texto;
    return pieza;
}

// ---------- Avisos ----------
// Todos los avisos del sistema (SweetAlert2) se configuran aquí, una sola vez: botones en español y,
// al abrirse, la pantalla de atrás no se mueve (por defecto la librería le cambia el alto a la página).
// Cada aviso puede seguir poniendo sus propios textos ("Sí, anular", "No anular"…)
if (typeof Swal !== 'undefined') {
    window.Swal = Swal.mixin({
        confirmButtonText: 'Aceptar',
        cancelButtonText: 'Cancelar',
        heightAuto: false
    });
}

// Un aviso que sale encima de una ventana abierta (por ejemplo, "El usuario cambió" al guardar): la ventana de
// Bootstrap 4 devuelve a sí misma todo foco que sale de ella, así que el aviso se quedaba sin teclado (Enter no
// hacía nada y Esc cerraba la ventana de abajo). Aquí, antes que la ventana, se frenan los avisos de foco que nacen
// dentro del aviso: la ventana no se entera y el foco se queda en el botón del aviso. Son los dos, "focus" y
// "focusin", porque el jQuery de la plantilla (3.7) arma su "focusin" con el "focus" del navegador. SweetAlert no
// escucha ninguno de los dos. Al cerrarse, el aviso devuelve el foco a donde estaba, dentro de la ventana
if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
    ['focus', 'focusin'].forEach(function (tipo) {
        window.addEventListener(tipo, function (evento) {
            if (evento.target instanceof Element && evento.target.closest('.swal2-container')) {
                evento.stopPropagation();
            }
        }, true);
    });
}

// ---------- Envíos ----------
// Corre un envío con su botón apagado, para que un doble clic no mande lo mismo dos veces.
// "envio" es una función que devuelve la promesa del envío (un fetch con sus then y su catch);
// el botón se vuelve a encender cuando el envío termina, haya salido bien o mal
function enviarUnaVez(boton, envio) {
    if (boton && boton.disabled) {
        return Promise.resolve();
    }
    if (boton) {
        boton.disabled = true;
    }
    return Promise.resolve().then(envio).finally(function () {
        if (boton) {
            boton.disabled = false;
        }
    });
}

// ---------- Datos mal escritos ----------
// Las reglas las revisa el servidor y responde en qué campo está el problema ("campo"): el mensaje va debajo
// de ese campo (un <div class="invalid-feedback" data-error-de="nombre del campo">) y el foco, al campo

// Quita las marcas de todos los campos del formulario
function limpiarErrores(formulario) {
    formulario.querySelectorAll('.is-invalid').forEach(function (campo) {
        campo.classList.remove('is-invalid');
        campo.removeAttribute('aria-invalid');
    });
    formulario.querySelectorAll('[data-error-de]').forEach(function (aviso) {
        aviso.textContent = '';
        aviso.classList.remove('d-block');
    });
}

// Marca el campo con su mensaje debajo y le lleva el foco. Devuelve false si el formulario no tiene ese campo a la
// vista (entonces el aviso va en una ventana). Un grupo de botones de opción se marca entero
function marcarError(formulario, nombre, mensaje) {
    const campos = Array.from(formulario.elements).filter(function (campo) {
        return campo.name === nombre && !campo.disabled && !campo.closest('[hidden]');
    });
    const aviso = Array.from(formulario.querySelectorAll('[data-error-de]')).find(function (div) { return div.dataset.errorDe === nombre; });
    if (campos.length === 0 || !aviso) {
        return false;
    }
    campos.forEach(function (campo) {
        campo.classList.add('is-invalid');
        campo.setAttribute('aria-invalid', 'true');
    });
    aviso.textContent = mensaje;
    aviso.classList.add('d-block');
    const enfocar = campos.find(function (campo) { return campo.checked; }) || campos[0];
    enfocar.focus();
    return true;
}

// ---------- Tablas ----------
// Todas las tablas del sistema se crean con crearTabla(): el mismo buscador, los mismos filtros, los
// mismos botones de fila y el mismo aviso si la lista no carga. El aspecto está en componentes.css.
// El servidor manda solo datos; cómo se dibuja cada fila se decide aquí, en el navegador.

// Botón de una fila: un ícono y una palabra. "accion" es el nombre con el que crearTabla lo reconoce.
// Con "quitar" va en color óxido (desactivar, dar de baja, eliminar). Con "motivoApagado" se ve
// apagado y, al pulsarlo, explica por qué no se puede. Con "clase", otra forma (por ejemplo "pendiente"), y con
// "titulo", un texto que se lee al pasar el mouse
function botonFila(icono, texto, accion, opciones) {
    const o = opciones || {};
    const titulo = o.motivoApagado || o.titulo || '';
    return '<button type="button" class="btn-fila' + (o.quitar ? ' quitar' : '') + (o.motivoApagado ? ' apagado' : '')
        + (o.clase ? ' ' + escaparHtml(o.clase) : '') + '"'
        + ' data-accion="' + escaparHtml(accion) + '"'
        + (o.motivoApagado ? ' aria-disabled="true"' : '')
        + (titulo ? ' title="' + escaparHtml(titulo) + '"' : '')
        + '><i class="mdi mdi-' + escaparHtml(icono) + '" aria-hidden="true"></i>' + escaparHtml(texto) + '</button>';
}

// Lo mismo, pero como enlace: abre una dirección en otra pestaña (por ejemplo, el PDF de un arqueo)
function enlaceFila(icono, texto, direccion) {
    return '<a class="btn-fila" href="' + escaparHtml(direccion) + '" target="_blank" rel="noopener">'
        + '<i class="mdi mdi-' + escaparHtml(icono) + '" aria-hidden="true"></i>' + escaparHtml(texto) + '</a>';
}

// Estado de una fila: un punto de color y una palabra ("Activo" en oliva; "Inactivo" o "De baja" en gris,
// porque no es un error). Con { alerta: true } el segundo estado pide atención (color brasa) y, con
// "motivo", lo explica al pasar el mouse: por ejemplo, un cierre de caja para revisar
function estadoFila(activo, textoActivo, textoInactivo, opciones) {
    const o = opciones || {};
    return '<span class="estado ' + (activo ? 'activo' : (o.alerta ? 'alerta' : 'inactivo')) + '"'
        + (!activo && o.motivo ? ' title="' + escaparHtml(o.motivo) + '"' : '') + '>'
        + escaparHtml(activo ? textoActivo : textoInactivo) + '</span>';
}

// Crea una tabla del sistema sobre una <table class="table tabla-sistema"> y devuelve su manejador de
// DataTables (por ejemplo, para recargarla con .ajax.reload(null, false)). Opciones:
//   url            dirección que entrega las filas (una lista en JSON)
//   lista          function (): en vez de "url", entrega las filas cuando ya están en la pantalla
//                  (para volver a leerlas, .ajax.reload())
//   columnas       columnas de DataTables: data, render, className ("num", "corto", "acciones"), orderable…
//   orden          orden inicial, por ejemplo [[0, 'asc']]
//   buscar         texto de ayuda del buscador
//   vacia          texto cuando la lista no tiene nada
//   filtros        { clave: { texto, prueba(fila) } }: píldoras como Activos / Inactivos / Todos
//   filtroInicial  clave del filtro con el que abre la pantalla
//   acciones       { nombre: function (fila) }: qué hace cada botón de fila (ver botonFila)
//   fila           function (tr, fila): para marcar una fila al dibujarla (por ejemplo, apagada)
//   cuantos        selector del elemento de la cabecera que muestra cuántos hay en total
//   parametros     function (p): agrega datos a cada pedido de la lista (por ejemplo, las fechas elegidas)
//   alRecibir      function (respuesta): devuelve la lista cuando el servidor responde algo más que la lista
//   arriba         selector de la pieza que va a la derecha del buscador cuando no hay filtros (las fechas)
function crearTabla(selector, opciones) {
    const tabla = document.querySelector(selector);
    const filtros = opciones.filtros || null;
    let filtroActual = filtros ? (opciones.filtroInicial || Object.keys(filtros)[0]) : null;
    let cajaFiltros = null;
    let sinLista = false;   // la última carga falló

    function marcarFiltro() {
        cajaFiltros.querySelectorAll('.filtro').forEach(function (boton) {
            const elegido = boton.dataset.filtro === filtroActual;
            boton.classList.toggle('activo', elegido);
            boton.setAttribute('aria-pressed', elegido ? 'true' : 'false');
        });
    }

    if (filtros) {
        cajaFiltros = document.createElement('div');
        cajaFiltros.className = 'filtros';
        Object.keys(filtros).forEach(function (clave) {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'filtro';
            boton.dataset.filtro = clave;
            // El texto del filtro y, al lado, cuántas filas tiene (se llena al cargar la lista)
            boton.append(filtros[clave].texto, document.createElement('b'));
            boton.addEventListener('click', function () {
                filtroActual = clave;
                marcarFiltro();
                api.draw();
            });
            cajaFiltros.appendChild(boton);
        });
        marcarFiltro();
        // DataTables pregunta por cada fila de todas las tablas de la pantalla: aquí solo se responde por las de esta
        $.fn.dataTable.ext.search.push(function (ajustes, textos, indice, fila) {
            return ajustes.nTable !== tabla || filtros[filtroActual].prueba(fila);
        });
    }

    // Si la lista no llega (sin conexión o error del servidor) se dice claro y se ofrece volver a intentarlo,
    // en lugar de dejar la tabla en "Cargando…" para siempre. El pie se esconde: ya no hay filas que contar
    function avisarQueNoCargo() {
        sinLista = true;
        $(api.table().container()).find('.dt-info, .dt-paging').hide();
        const celda = document.createElement('td');
        celda.colSpan = opciones.columnas.length;
        celda.className = 'dt-empty';
        celda.textContent = 'No se pudo cargar la lista. ';
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'btn-fila';
        boton.textContent = 'Reintentar';
        boton.addEventListener('click', function () {
            celda.textContent = 'Cargando…';
            api.ajax.reload(null, false);
        });
        celda.appendChild(boton);
        const fila = document.createElement('tr');
        fila.appendChild(celda);
        tabla.tBodies[0].replaceChildren(fila);
    }

    // Después de cada dibujo: páginas solo si hay más de una, y las cantidades de la cabecera y de los filtros
    function alDibujar(dt) {
        // Buscar o filtrar vuelve a dibujar la tabla: si la lista no cargó, el aviso se queda
        if (sinLista) {
            avisarQueNoCargo();
            return;
        }
        const info = dt.page.info();
        const cargada = dt.ajax.json() !== undefined;
        $(dt.table().container()).find('.dt-info').show();
        $(dt.table().container()).find('.dt-paging').toggle(info.pages > 1);
        const cuantos = opciones.cuantos ? document.querySelector(opciones.cuantos) : null;
        if (cuantos) {
            cuantos.textContent = cargada ? info.recordsTotal : '';
        }
        if (cajaFiltros) {
            const filas = dt.rows().data().toArray();
            cajaFiltros.querySelectorAll('.filtro').forEach(function (boton) {
                boton.querySelector('b').textContent = cargada ? filas.filter(filtros[boton.dataset.filtro].prueba).length : '';
            });
        }
    }

    // El título de cada columna va también en cada celda: en un celular la tabla se dibuja como tarjetas
    // (componentes.css) y cada dato lleva al lado el título de su columna
    const rotulos = tabla.querySelectorAll
        ? Array.from(tabla.querySelectorAll('thead th')).map(function (titulo) { return titulo.textContent.trim(); })
        : [];

    // Si la tabla no entra en su marco (una pantalla angosta), componentes.css la dibuja como tarjetas. Se mide con
    // su forma de tabla, después de cada dibujo y cada vez que el marco cambia de ancho o pasa a verse
    let contenedor = null;
    let marco = null;
    function acomodar() {
        if (!marco) {
            return;
        }
        contenedor.classList.remove('en-tarjetas');
        if (tabla.scrollWidth > marco.clientWidth + 1) {
            contenedor.classList.add('en-tarjetas');
        }
    }

    // A la derecha del buscador van los filtros o, si la pantalla lo pide, otra pieza suya (las fechas)
    const arriba = cajaFiltros || (opciones.arriba ? document.querySelector(opciones.arriba) : null);

    const api = $(tabla).DataTable({
        // Las filas llegan de una dirección del servidor o, si ya están en la pantalla, de una función
        ajax: opciones.lista ? function (pedido, responder) {
            const filas = opciones.lista();
            responder({ data: Array.isArray(filas) ? filas : [] });
        } : {
            url: opciones.url,
            // Datos que acompañan a cada pedido de la lista; sin ellos no se manda nada
            data: opciones.parametros || undefined,
            // Si llega algo que no es una lista, la tabla queda vacía en vez de fallar
            dataSrc: function (respuesta) {
                sinLista = false;
                const filas = opciones.alRecibir ? opciones.alRecibir(respuesta) : respuesta;
                return Array.isArray(filas) ? filas : [];
            },
            error: function (xhr) {
                // Con la sesión vencida ya se está volviendo al login, y lo que avisa sesion.js con un 403 (la página
                // se desactualizó, hay que elegir la contraseña, ya no hay permiso) también lo atiende sesion.js;
                // una carga cancelada tampoco es un error
                const loAtiendeSesion = xhr.status === 403
                    && ['X-CSRF-Invalido', 'X-Cambiar-Clave', 'X-Sin-Permiso'].some(function (cabecera) { return !!xhr.getResponseHeader(cabecera); });
                if (xhr.status === 401 || loAtiendeSesion || xhr.statusText === 'abort') {
                    return;
                }
                avisarQueNoCargo();
            }
        },
        columns: opciones.columnas,
        columnDefs: [{
            targets: '_all',
            createdCell: function (celda, dato, fila, numeroDeFila, columna) {
                if (rotulos[columna]) {
                    celda.dataset.rotulo = rotulos[columna];
                }
            }
        }],
        order: opciones.orden || [[0, 'asc']],
        pageLength: 25,
        lengthChange: false,
        autoWidth: false,
        // Arriba, el buscador y los filtros; abajo, cuántas filas se ven y las páginas (sin "Primero" ni "Último":
        // con pocas páginas sobran)
        layout: {
            topStart: 'search',
            topEnd: arriba ? function () { return arriba; } : null,
            bottomStart: 'info',
            bottomEnd: { paging: { firstLast: false } }
        },
        language: {
            searchPlaceholder: opciones.buscar || 'Buscar…',
            info: '_START_–_END_ de _TOTAL_',
            infoEmpty: '',
            infoFiltered: '',
            emptyTable: opciones.vacia || 'No hay nada para mostrar.',
            zeroRecords: 'No hay resultados.',
            loadingRecords: 'Cargando…'
        },
        createdRow: opciones.fila || null,
        drawCallback: function () {
            alDibujar(this.api());
            acomodar();
        }
    });

    contenedor = api.table().container();
    marco = contenedor && contenedor.querySelector ? contenedor.querySelector('.dt-layout-table') : null;
    if (marco && typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(acomodar).observe(marco);
    }
    acomodar();

    // Un solo oyente para todos los botones de fila: el botón dice qué acción es y la fila da los datos
    $(tabla).on('click', 'tbody button[data-accion]', function () {
        if (this.getAttribute('aria-disabled') === 'true') {
            Swal.fire({ icon: 'info', text: this.title });
            return;
        }
        const accion = (opciones.acciones || {})[this.dataset.accion];
        const fila = api.row(this.closest('tr')).data();
        if (accion && fila) {
            accion(fila);
        }
    });

    // Con esta clase, componentes.css viste también el buscador, los filtros y el pie de esta tabla
    $(api.table().container()).addClass('dt-sistema');
    return api;
}
