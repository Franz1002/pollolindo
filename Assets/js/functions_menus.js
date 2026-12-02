// Una sola instancia de la ventana del formulario: así se puede cerrar al guardar
var modalMenu = null;
function ventanaMenu() {
    if (!modalMenu) {
        modalMenu = new bootstrap.Modal(document.getElementById("modalFormMenu"));
    }
    return modalMenu;
}

// Cada vez que se abre la ventana (Nuevo o Editar) se cuenta un pedido: una respuesta que llega tarde, de una
// ventana anterior, no toca la que está abierta ahora
var pedidoVentana = 0;

// Llena la lista de categorías del formulario y, si se indica, deja elegida una
function cargarCategorias(elegida, pedido) {
    const select = document.getElementById("categoria_id");
    return fetch(base_url + "/Categorias/getCategorias")
        .then(response => response.json())
        .then(categorias => {
            if (pedido !== pedidoVentana) {
                return;
            }
            const primera = new Option("Elige una categoría", "", true, true);
            primera.disabled = true;
            // new Option pone el nombre como texto, nunca como HTML
            select.replaceChildren(primera, ...categorias.map(c => new Option(c.nombre_categoria, c.id_categoria)));
            // Al editar, la categoría del producto se elige cuando la lista ya llegó
            if (elegida) {
                select.value = elegida;
            }
        })
        .catch(error => {
            console.error("No se pudieron cargar las categorías:", error);
            if (pedido === pedidoVentana) {
                select.replaceChildren(new Option("No se pudo cargar la lista: cierra y vuelve a abrir", "", true, true));
            }
        });
}

// La foto del formulario se ve solo si hay una
function mostrarFoto(direccion) {
    const foto = document.getElementById("imgPreview");
    foto.src = direccion || "";
    foto.hidden = !direccion;
}

// Las presas solo se piden si el producto descuenta pollo
function marcarInventario() {
    document.getElementById("grupoPresas").hidden = document.getElementById("inventario").value !== "pollo";
}
document.getElementById("inventario").addEventListener("change", function () {
    marcarInventario();
    if (this.value === "pollo") {
        document.getElementById("presas").focus();
    }
});

// Abre la ventana vacía para registrar un producto nuevo
function openModalMenu() {
    document.getElementById("formMenu").reset();
    marcarInventario();
    document.getElementById("idMenu").value = "";
    document.getElementById("versionMenu").value = "";
    document.getElementById("modalFormMenuLabel").textContent = "Nuevo producto";
    // Un producto nuevo siempre nace activo: el estado solo se elige al editar
    document.getElementById("grupoEstado").hidden = true;
    mostrarFoto("");
    cargarCategorias(undefined, ++pedidoVentana);
    ventanaMenu().show();
}

// Vista previa cuando se elige una foto nueva
document.getElementById("img_menu").addEventListener("change", function () {
    const archivo = this.files[0];
    if (!archivo) {
        return;
    }
    const lector = new FileReader();
    lector.onload = (e) => mostrarFoto(e.target.result);
    lector.readAsDataURL(archivo);
});

// Guarda el producto del formulario: lo registra, o lo actualiza si se abrió con Editar.
// Los datos los revisa el servidor, que responde con el motivo cuando alguno no sirve.
function guardarMenu(e) {
    e.preventDefault();

    const idMenu = document.getElementById("idMenu").value;
    const formData = new FormData(document.getElementById("formMenu"));
    // Sin categoría elegida el navegador no envía ese dato: se manda vacío y el servidor lo avisa
    formData.set('categoria_id', document.getElementById("categoria_id").value);

    // El botón queda apagado mientras se guarda: un doble clic no envía el producto dos veces
    enviarUnaVez(document.getElementById("btnActionFormMenu"), () => fetch(base_url + (idMenu ? '/Menus/actualizarMenu' : '/Menus/registrarMenu'), {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                ventanaMenu().hide();
                Swal.fire({
                    icon: 'success',
                    title: idMenu ? 'Producto actualizado' : 'Producto registrado',
                    text: result.msg,
                }).then(() => {
                    // Recargar la tabla sin cambiar la página
                    tableMenus.ajax.reload(null, false);
                });
            } else if (result.cambio) {
                // Alguien lo cambió mientras la ventana estaba abierta: no se guardó nada. Primero la ventana se
                // pone al día con lo que quedó (el botón sigue apagado mientras tanto) y después sale el aviso
                tableMenus.ajax.reload(null, false);
                return editMenu(idMenu, true).then(alDia => {
                    Swal.fire({
                        icon: 'warning',
                        title: 'El producto cambió',
                        text: alDia ? result.msg : 'Mientras la ventana estaba abierta, este producto cambió y no se guardó nada. No se pudo mostrar cómo quedó: cierra la ventana y vuelve a abrir el producto con Editar.'
                    });
                });
            } else {
                // El servidor dice por qué no se guardó (nombre repetido, precio mal escrito...)
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar el producto. Revisa la conexión e inténtalo de nuevo.' });
        }));
}

// Abre la ventana con los datos del producto, tal como están ahora, para editarlo. Devuelve si se pudo.
// Con "callado" no avisa si falla: lo dice quien la llamó (el aviso del conflicto)
function editMenu(idMenu, callado) {
    const pedido = ++pedidoVentana;
    return fetch(base_url + "/Menus/getMenu/" + idMenu)
        .then(response => response.json())
        .then(respuesta => {
            // Si mientras tanto se abrió otra ventana (Nuevo u otro producto), esta respuesta ya no sirve
            if (pedido !== pedidoVentana) {
                return false;
            }
            if (!respuesta.status) {
                if (!callado) {
                    Swal.fire({ icon: 'warning', title: 'Atención', text: respuesta.msg || 'No se pudo abrir el producto.' });
                }
                return false;
            }
            const producto = respuesta.data[0];
            // Desde cero: si había una foto nueva elegida, no se guardó y se descarta
            document.getElementById("formMenu").reset();
            document.getElementById("idMenu").value = producto.id_menu;
            // La huella vuelve al servidor al guardar: si el producto cambió mientras tanto, no se guarda nada
            document.getElementById("versionMenu").value = producto.version;
            document.getElementById("nombre_menu").value = producto.nombre_menu;
            document.getElementById("precio_menu").value = producto.precio_menu;
            document.getElementById("detalle_menu").value = producto.detalle_menu || "";
            document.getElementById("estado").value = producto.estado;
            document.getElementById("grupoEstado").hidden = false;
            // Qué descuenta del inventario: presas de pollo, una unidad de sí mismo o nada
            const presas = Number(producto.presas) || 0;
            document.getElementById("inventario").value = presas > 0 ? "pollo" : (Number(producto.por_unidad) > 0 ? "unidad" : "nada");
            document.getElementById("presas").value = presas > 0 ? String(presas) : "";
            marcarInventario();
            // La foto se muestra solo si el producto tiene una (el servidor manda su dirección, o nada)
            mostrarFoto(producto.foto);
            cargarCategorias(producto.categoria_id, pedido);

            document.getElementById("modalFormMenuLabel").textContent = "Editar producto";
            ventanaMenu().show();
            return true;
        })
        .catch(error => {
            console.error('Error:', error);
            if (!callado && pedido === pedidoVentana) {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo abrir el producto. Revisa la conexión e inténtalo de nuevo.' });
            }
            return false;
        });
}


// Muestra los cambios de precio del producto, del más reciente al más antiguo
var modalHistorial = null;
function verHistorialPrecios(idMenu) {
    fetch(base_url + '/Menus/getHistorialPrecios/' + idMenu)
        .then(response => response.json())
        .then(res => {
            if (!res.status) {
                Swal.fire({ icon: 'warning', title: 'Atención', text: res.msg });
                return;
            }
            const cambios = res.data;
            document.getElementById('tituloHistorial').textContent = 'Historial de precios: ' + res.producto.nombre_menu;
            document.getElementById('historialResumen').textContent = cambios.length > 0
                ? 'Precio actual: ' + formatoBs(res.producto.precio_menu) + '. ' + (cambios.length === 1 ? '1 cambio' : cambios.length + ' cambios') + ', del más reciente al más antiguo.'
                : 'Precio actual: ' + formatoBs(res.producto.precio_menu) + '. Todavía no tiene cambios de precio: se anotan desde esta versión del sistema.';
            document.getElementById('historialTabla').style.display = cambios.length > 0 ? '' : 'none';

            // Cada dato se pone como texto, nunca como HTML
            const cuerpo = document.getElementById('historialFilas');
            cuerpo.innerHTML = '';
            cambios.forEach(cambio => {
                const diferencia = parseFloat(cambio.precio_nuevo) - parseFloat(cambio.precio_anterior);
                const fila = document.createElement('tr');
                [formatoFecha(cambio.fecha), formatoBs(cambio.precio_anterior), formatoBs(cambio.precio_nuevo),
                    (diferencia > 0 ? 'Sube ' : 'Baja ') + formatoBs(Math.abs(diferencia)), cambio.usuario].forEach((texto, i) => {
                    const celda = document.createElement('td');
                    celda.textContent = texto;
                    if (i === 3) {
                        celda.className = diferencia > 0 ? 'historial-sube' : 'historial-baja';
                    }
                    fila.appendChild(celda);
                });
                cuerpo.appendChild(fila);
            });

            if (!modalHistorial) {
                modalHistorial = new bootstrap.Modal(document.getElementById('modalHistorialPrecios'));
            }
            modalHistorial.show();
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo cargar el historial. Revisa la conexión e inténtalo de nuevo.' });
        });
}

function deletMenu(idMenu) {
    Swal.fire({
        title: '¿Desactivar este producto?',
        text: "Dejará de aparecer en Vender. Las ventas ya registradas no cambian y puedes reactivarlo desde Editar.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('id_menu', idMenu);

            fetch(base_url + '/Menus/deleteMenu', {
                method: 'POST',
                body: formData
            })
                .then(response => response.json())
                .then(result => {
                    if (result.status) {
                        Swal.fire({ icon: 'success', title: 'Desactivado', text: result.msg })
                            .then(() => tableMenus.ajax.reload(null, false));
                    } else {
                        Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Hubo un problema al desactivar el producto.' });
                });
        }
    });
}

// Tabla de productos: el servidor manda solo datos y aquí se decide cómo se ve cada fila
var tableMenus;
$(document).ready(function () {
    const activo = (p) => Number(p.estado_menu) === 1;

    tableMenus = crearTabla('#tableMenus', {
        url: base_url + '/Menus/getMenus',
        cuantos: '#cuantosProductos',
        buscar: 'Buscar producto o categoría…',
        vacia: 'Todavía no hay productos.',
        // En cada columna, "display" es lo que se ve; para buscar y ordenar se usa el dato sin adornos
        columnas: [
            { data: 'id_menu', className: 'corto', render: (n, modo) => modo === 'display' ? '<span class="codigo">' + escaparHtml(n) + '</span>' : Number(n) },
            {
                data: 'nombre_menu',
                render: function (nombre, modo, p) {
                    // Al buscar también va escapado: la tabla interpreta como HTML todo texto que trae un "&"
                    if (modo !== 'display') {
                        return escaparHtml(nombre + ' ' + (p.detalle_menu || ''));
                    }
                    // Sin foto no se pide ninguna imagen: va un ícono en su lugar
                    const foto = p.img_menu
                        ? '<img src="' + escaparHtml(p.img_menu) + '" alt="" loading="lazy">'
                        : '<span class="sin-foto"><i class="mdi mdi-food" aria-hidden="true"></i></span>';
                    return '<div class="celda-producto">' + foto + '<div><strong>' + escaparHtml(nombre) + '</strong>'
                        + (p.detalle_menu ? '<span class="tenue" title="' + escaparHtml(p.detalle_menu) + '">' + escaparHtml(p.detalle_menu) + '</span>' : '') + '</div></div>';
                }
            },
            { data: 'nombre_categoria', className: 'corto', render: $.fn.dataTable.render.text() },
            {
                // Qué descuenta del inventario cada uno que se vende: presas de pollo, una unidad de sí mismo (bebida) o nada
                data: 'presas', className: 'corto', orderable: false,
                render: (presas, modo, p) => Number(presas) > 0 ? formatoCantidad(Number(presas), 'pollo') : (Number(p.por_unidad) > 0 ? '1 unidad' : '—')
            },
            {
                data: 'precio_menu', className: 'num',
                render: (precio, modo) => modo === 'display' ? formatoBs(precio) : (modo === 'filter' ? formatoNumero(precio) : Number(precio))
            },
            {
                data: 'estado_menu', className: 'corto',
                render: (estado, modo, p) => modo === 'display' ? estadoFila(activo(p), 'Activo', 'Inactivo') : (activo(p) ? 'Activo' : 'Inactivo')
            },
            {
                data: null, className: 'acciones', orderable: false, searchable: false,
                // Solo los activos se pueden desactivar; un inactivo se reactiva desde Editar
                render: (dato, modo, p) => botonFila('pencil', 'Editar', 'editar') + botonFila('history', 'Precios', 'precios')
                    + (activo(p) ? botonFila('eye-off-outline', 'Desactivar', 'desactivar', { quitar: true }) : '')
            }
        ],
        filtros: {
            activos: { texto: 'Activos', prueba: activo },
            inactivos: { texto: 'Inactivos', prueba: (p) => !activo(p) },
            todos: { texto: 'Todos', prueba: () => true }
        },
        filtroInicial: 'activos',
        fila: (tr, p) => tr.classList.toggle('apagada', !activo(p)),
        acciones: {
            editar: (p) => editMenu(p.id_menu),
            precios: (p) => verHistorialPrecios(p.id_menu),
            desactivar: (p) => deletMenu(p.id_menu)
        }
    });
});
