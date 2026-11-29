var tableCategorias;
var modalCategoria;

document.addEventListener('DOMContentLoaded', function () {
    // Una sola instancia de la ventana: así se puede abrir y cerrar sin recargar la página
    modalCategoria = new bootstrap.Modal(document.getElementById('modalFormCategoria'));

    // Tabla de categorías: el servidor manda solo datos y aquí se decide cómo se ve cada fila
    tableCategorias = crearTabla('#tableCategorias', {
        url: base_url + '/Categorias/getCategorias',
        cuantos: '#cuantasCategorias',
        buscar: 'Buscar categoría…',
        vacia: 'Todavía no hay categorías.',
        columnas: [
            // El nombre y la descripción van como texto, nunca como HTML (al buscar también: la tabla
            // interpreta como HTML todo texto que trae un "&")
            { data: 'nombre_categoria', render: (nombre, modo) => modo === 'display' ? '<strong>' + escaparHtml(nombre) + '</strong>' : escaparHtml(nombre) },
            { data: 'descripcion_categoria', className: 'secundaria', render: (texto, modo) => escaparHtml(texto || (modo === 'display' ? '—' : '')) },
            { data: 'productos', className: 'num', render: (cantidad) => Number(cantidad) },
            {
                data: null, className: 'acciones', orderable: false, searchable: false,
                render: function (dato, modo, c) {
                    const n = Number(c.productos);
                    // Con productos adentro no se puede eliminar: el botón se ve apagado y explica por qué
                    return botonFila('pencil', 'Editar', 'editar') + botonFila('delete-outline', 'Eliminar', 'eliminar', {
                        quitar: true,
                        motivoApagado: n > 0
                            ? 'Tiene ' + (n === 1 ? '1 producto' : n + ' productos') + ' (cuentan los inactivos). Primero '
                                + (n === 1 ? 'pásalo' : 'pásalos') + ' a otra categoría desde Productos, con el botón Editar.'
                            : ''
                    });
                }
            }
        ],
        acciones: {
            editar: (c) => editCategory(c.id_categoria),
            eliminar: (c) => deletCategory(c.id_categoria)
        }
    });
});

function openModalCategoria() {
    // Formulario vacío y con los textos de "nueva", por si antes se abrió para editar
    document.querySelector("#formCategoria").reset();
    document.querySelector('#idCategoria').value = "";
    document.getElementById("titleModal").innerText = "Nueva categoría";
    document.getElementById("btnText").innerText = "Registrar";
    modalCategoria.show();
}

// Guarda la categoría del formulario: la crea, o la actualiza si se abrió con Editar
function registrarCategoria(e) {
    e.preventDefault();

    const idCategoria = document.getElementById("idCategoria").value;
    const nombreCategoria = document.getElementById("nombre_categoria").value.trim();
    const descripcionCategoria = document.getElementById("descripcion_categoria").value.trim();

    if (nombreCategoria === "" || descripcionCategoria === "") {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Escribe el nombre y la descripción.' });
        return;
    }

    const formData = new FormData();
    formData.append("nombre", nombreCategoria);
    formData.append("descripcion", descripcionCategoria);
    let direccion = '/Categorias/registrarCategoria';
    if (idCategoria) {
        formData.append("id_categoria", idCategoria);
        direccion = '/Categorias/editCategoria';
    }

    // El botón queda apagado mientras se guarda: un doble clic no envía la categoría dos veces
    enviarUnaVez(document.getElementById("btnActionForm"), () => fetch(base_url + direccion, {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                modalCategoria.hide();
                tableCategorias.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: idCategoria ? 'Actualizada' : 'Registrada', text: result.msg, timer: 2500 });
            } else {
                // El servidor dice por qué no se guardó (nombre repetido, demasiado largo...)
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar la categoría. Revisa la conexión e inténtalo de nuevo.' });
        }));
}

function editCategory(id_categoria) {
    fetch(base_url + '/Categorias/getCategoria/' + id_categoria)
        .then(response => response.json())
        .then(data => {
            if (!data.status) {
                Swal.fire({ icon: 'warning', title: 'Atención', text: data.msg || 'No se pudo cargar la categoría.' });
                return;
            }
            document.getElementById("idCategoria").value = data.data.id_categoria;
            document.getElementById("nombre_categoria").value = data.data.nombre_categoria;
            document.getElementById("descripcion_categoria").value = data.data.descripcion_categoria;

            document.getElementById("titleModal").innerText = "Editar categoría";
            document.getElementById("btnText").innerText = "Actualizar";
            modalCategoria.show();
        })
        .catch(error => console.error('Error:', error));
}

function deletCategory(id_categoria) {
    Swal.fire({
        title: '¿Eliminar esta categoría?',
        text: 'No tiene productos. Después no se puede deshacer.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((respuesta) => {
        if (!respuesta.isConfirmed) {
            return;
        }
        const formData = new FormData();
        formData.append('idCategoria', id_categoria);

        fetch(base_url + '/Categorias/deleteCategoria', {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(result => {
                if (result.status) {
                    tableCategorias.ajax.reload(null, false);
                    Swal.fire({ icon: 'success', title: 'Eliminada', text: result.msg });
                } else {
                    // Por ejemplo: la categoría todavía tiene productos
                    Swal.fire({ icon: 'warning', title: 'No se puede eliminar', text: result.msg });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo eliminar la categoría. Revisa la conexión e inténtalo de nuevo.' });
            });
    });
}
