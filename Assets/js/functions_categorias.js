var tableCategorias;
var modalCategoria;
var modalVerCategoria;

document.addEventListener('DOMContentLoaded', function () {
    // Una sola instancia de cada ventana: así se pueden abrir y cerrar sin recargar la página
    modalCategoria = new bootstrap.Modal(document.getElementById('modalFormCategoria'));
    modalVerCategoria = new bootstrap.Modal(document.getElementById('modalVerCategoria'));

    tableCategorias = $('#tableCategorias').dataTable({
        "aProcessing": true,
        "aServerSide": true,
        "ajax": {
            "url": base_url + "/Categorias/getCategorias",
            "dataSrc": "",
            "error": function (xhr, error, thrown) {
                console.log('Error cargando datos:', xhr.responseText);
            }
        },

        "colReorder": true,
        "headerCallback": function (thead) {
            $(thead).find('th').css({
                'color': '#c1c3ce'
            });
        },

        "columns": [
            { data: "id_categoria" },
            // El nombre y la descripción se muestran como texto, nunca como HTML
            { data: "nombre_categoria", render: $.fn.dataTable.render.text() },
            { data: "descripcion_categoria", render: $.fn.dataTable.render.text() },
            { data: "options" }
        ],
        "responsive": true,
        "bDestroy": true,
        "order": [[0, "asc"]]
    });
});

function openModalCategoria() {
    // Formulario vacío y con los textos de "nueva", por si antes se abrió para editar
    document.querySelector("#formCategoria").reset();
    document.querySelector('#idCategoria').value = "";
    document.getElementById("titleModal").innerText = "Nueva Categoría";
    document.getElementById("btnText").innerText = " Registrar";
    modalCategoria.show();
}

// Guarda la categoría del formulario: la crea, o la actualiza si se abrió con Editar
function registrarCategoria(e) {
    e.preventDefault();

    const idCategoria = document.getElementById("idCategoria").value;
    const nombreCategoria = document.getElementById("nombre_categoria").value.trim();
    const descripcionCategoria = document.getElementById("descripcion_categoria").value.trim();

    if (nombreCategoria === "" || descripcionCategoria === "") {
        Swal.fire('Atención', 'Escribe el nombre y la descripción.', 'warning');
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
    const boton = document.getElementById("btnActionForm");
    boton.disabled = true;

    fetch(base_url + direccion, {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(result => {
            if (result.status) {
                modalCategoria.hide();
                tableCategorias.api().ajax.reload();
                Swal.fire({ icon: 'success', title: idCategoria ? 'Actualizada' : 'Registrada', text: result.msg, timer: 2500 });
            } else {
                // El servidor dice por qué no se guardó (nombre repetido, demasiado largo...)
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('Error', 'No se pudo guardar la categoría. Revisa la conexión e inténtalo de nuevo.', 'error');
        })
        .finally(() => {
            boton.disabled = false;
        });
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

            document.getElementById("titleModal").innerText = "Editar Categoría";
            document.getElementById("btnText").innerText = " Actualizar";
            modalCategoria.show();
        })
        .catch(error => console.error('Error:', error));
}

function viewCategory(id_categoria) {
    fetch(base_url + '/Categorias/getCategoria/' + id_categoria)
        .then(response => response.json())
        .then(data => {
            if (!data.status) {
                Swal.fire({ icon: 'warning', title: 'Atención', text: data.msg || 'No se pudo cargar la categoría.' });
                return;
            }
            document.getElementById("verCategoria").textContent = data.data.nombre_categoria;
            document.getElementById("verDescripcion").textContent = data.data.descripcion_categoria;
            modalVerCategoria.show();
        })
        .catch(error => console.error('Error:', error));
}

function deletCategory(id_categoria) {
    Swal.fire({
        title: '¿Eliminar esta categoría?',
        text: 'Solo se puede eliminar una categoría que no tiene productos.',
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
                    tableCategorias.api().ajax.reload();
                    Swal.fire({ icon: 'success', title: 'Eliminada', text: result.msg });
                } else {
                    // Por ejemplo: la categoría todavía tiene productos
                    Swal.fire({ icon: 'warning', title: 'No se puede eliminar', text: result.msg });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('Error', 'No se pudo eliminar la categoría. Revisa la conexión e inténtalo de nuevo.', 'error');
            });
    });
}
