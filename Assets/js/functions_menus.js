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
    const boton = document.getElementById("btnActionFormMenu");
    boton.disabled = true;

    fetch(base_url + (idMenu ? '/Menus/actualizarMenu' : '/Menus/registrarMenu'), {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                ventanaMenu().hide();
                Swal.fire({
                    icon: 'success',
                    title: idMenu ? '¡Menú actualizado!' : '¡Menú registrado!',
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
            Swal.fire('Error', 'No se pudo guardar el producto. Revisa la conexión e inténtalo de nuevo.', 'error');
        })
        .finally(() => {
            boton.disabled = false;
        });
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

                // Mostrar imagen
                const imgPreview = document.getElementById("imgPreview");
                imgPreview.src = base_url + "/Assets/images/imgMenu/" + menu.img_menu;
                imgPreview.style.display = "block";

                cargarCategorias(menu.categoria_id);

                document.getElementById("btnText").textContent = "Actualizar";

                ventanaMenu().show();
            }
        },
        error: function () {
            console.log("Error al obtener los datos del menú.");
        }
    });
}

function viewMenu(idMenu) {
    $.ajax({
        url: base_url + "/Menus/getMenu/" + idMenu,
        type: "GET",
        dataType: "json",
        success: function (response) {
            if (response.status) {
                const menu = response.data[0];
                $('#verNombre').text(menu.nombre_menu);
                $('#verPrecio').text(formatoBs(menu.precio_menu));
                $('#verDescripcion').text(menu.detalle_menu);
                $('#verImagen').attr('src', base_url + "/Assets/images/imgMenu/" + menu.img_menu);

                const modal = new bootstrap.Modal(document.getElementById("modalVerProducto"));
                modal.show();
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
            Swal.fire('Error', 'No se pudo cargar el historial. Revisa la conexión e inténtalo de nuevo.', 'error');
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
                    Swal.fire('Error', 'Hubo un problema al desactivar el producto.', 'error');
                });
        }
    });
}

// Inicialización del DataTable para mostrar los menús
$(document).ready(function () {
    tableMenus = $('#tableMenus').DataTable({
        "processing": true,
        "serverSide": true,
        "ajax": {
            "url": base_url + "/Menus/getMenus",
            "dataSrc": "",
            "error": function (xhr, error, thrown) {
                console.log('Error cargando datos:', xhr.responseText);
            }
        },
        "columns": [
            { "data": "id_menu" },
            // Los textos que escribe el usuario se muestran como texto, nunca como HTML
            { "data": "nombre_menu", "render": $.fn.dataTable.render.text() },
            { "data": "precio_menu", "render": (precio, modo) => modo === 'display' ? formatoBs(precio) : Number(precio) },
            { "data": "nombre_categoria", "render": $.fn.dataTable.render.text() },
            { "data": "detalle_menu", "render": $.fn.dataTable.render.text() },
            {
                "data": "img_menu",
                "render": function (data) {
                    return `<div style="max-width: 120px; overflow: hidden; display: flex; justify-content: center;">
                                <img src="${data}" style="width: 100%; height: auto; border-radius: 10px;">
                            </div>`;
                }
            },
            {
                "data": "estado_menu",
                "render": function (data) {
                    return data == 1 ? '<span class="badge bg-success">Activo</span>'
                        : '<span class="badge bg-danger">Inactivo</span>';
                }
            },
            { "data": "options" }
        ],
        "responsive": true,
        "destroy": true,
        "order": [[0, "desc"]]
    });
});
