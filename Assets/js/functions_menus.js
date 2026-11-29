// Una sola instancia de la ventana del formulario: así se puede cerrar al guardar
var modalMenu = null;
function ventanaMenu() {
    if (!modalMenu) {
        modalMenu = new bootstrap.Modal(document.getElementById("modalFormMenu"));
    }
    return modalMenu;
}

// Llena la lista de categorías del formulario y, si se indica, deja elegida una
function cargarCategorias(elegida) {
    $.ajax({
        url: base_url + "/Categorias/getCategorias",
        type: "GET",
        dataType: "json",
        success: function (data) {
            const select = document.getElementById("categoria_id");
            select.innerHTML = '<option value="" disabled selected>Seleccione</option>';
            data.forEach(categoria => {
                const option = document.createElement("option");
                option.value = categoria.id_categoria;
                option.textContent = categoria.nombre_categoria;
                select.appendChild(option);
            });
            // Al editar, la categoría del producto se elige cuando la lista ya llegó
            if (elegida) {
                select.value = elegida;
            }
        },
        error: function () {
            console.error("Error al cargar categorías.");
        }
    });
}

// Abrir modal para registrar nuevo menú
function openModalMenu() {
    document.getElementById("formMenu").reset();
    document.getElementById("idMenu").value = "";
    document.getElementById("modalFormMenuLabel").textContent = "Nuevo producto";
    document.getElementById("btnText").textContent = "Registrar";

    // Limpiar vista previa de imagen
    const imgPreview = document.getElementById("imgPreview");
    imgPreview.src = "";
    imgPreview.style.display = "none";

    cargarCategorias();

    ventanaMenu().show();
}

// Llamar a la función para cargar las categorías
$(document).ready(function () {
    cargarCategorias();
});

// Vista previa cuando se selecciona imagen nueva
document.getElementById("img_menu").addEventListener("change", function () {
    const file = this.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function (e) {
            const imgPreview = document.getElementById("imgPreview");
            imgPreview.src = e.target.result;
            imgPreview.style.display = "block";
        };
        reader.readAsDataURL(file);
    }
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

// Función para editar menú existente
function editMenu(idMenu) {
    $.ajax({
        url: base_url + "/Menus/getMenu/" + idMenu,
        type: "GET",
        dataType: "json",
        success: function (response) {
            if (response.status) {
                const menu = response.data[0];

                $('#idMenu').val(menu.id_menu);
                $('#nombre_menu').val(menu.nombre_menu);
                $('#precio_menu').val(menu.precio_menu);
                $('#detalle_menu').val(menu.detalle_menu);
                $('#estado').val(menu.estado);
                $('#imgActual').val(menu.img_menu); // Guarda nombre original

                // La foto se muestra solo si el producto tiene una (el servidor manda su dirección, o nada)
                const imgPreview = document.getElementById("imgPreview");
                imgPreview.src = menu.foto || "";
                imgPreview.style.display = menu.foto ? "block" : "none";

                cargarCategorias(menu.categoria_id);

                document.getElementById("modalFormMenuLabel").textContent = "Editar producto";
                document.getElementById("btnText").textContent = "Actualizar";

                ventanaMenu().show();
            }
        },
        error: function () {
            console.log("Error al obtener los datos del menú.");
        }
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
                        Swal.fire({ icon: 'error', title: 'Error', text: result.msg });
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
