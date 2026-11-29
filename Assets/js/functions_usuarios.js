var tableUsuarios;
var modalUsuario;

document.addEventListener('DOMContentLoaded', function () {
    // Una sola instancia de la ventana: así se puede abrir y cerrar sin recargar la página
    modalUsuario = new bootstrap.Modal(document.getElementById('modalFormUsuario'));

    // Tabla de usuarios: el servidor manda solo datos y aquí se decide cómo se ve cada fila
    tableUsuarios = crearTabla('#tableUsuarios', {
        url: base_url + '/Usuarios/getUsuarios',
        cuantos: '#cuantosUsuarios',
        buscar: 'Buscar por nombre o cédula…',
        vacia: 'Todavía no hay usuarios.',
        columnas: [
            {
                data: 'nombre',
                render: function (nombre, modo, u) {
                    const completo = u.nombre + ' ' + u.apellido;
                    // Lo que escriben las personas va siempre como texto, nunca como HTML (al buscar también:
                    // la tabla interpreta como HTML todo texto que trae un "&")
                    if (modo !== 'display') {
                        return escaparHtml(completo + ' ' + u.email);
                    }
                    return '<strong>' + escaparHtml(completo) + '</strong>' + (u.soy_yo ? '<span class="etiqueta">Tú</span>' : '')
                        + '<span class="tenue">' + escaparHtml(u.email) + '</span>';
                }
            },
            { data: 'cedula', className: 'corto', render: $.fn.dataTable.render.text() },
            { data: 'celular', className: 'corto', render: (celular, modo) => Number(celular) ? celular : (modo === 'display' ? '—' : '') },
            { data: 'cargo', className: 'corto', render: $.fn.dataTable.render.text() },
            {
                data: 'activo', className: 'corto',
                render: (activo, modo) => modo === 'display' ? estadoFila(activo, 'Activo', 'De baja') : (activo ? 'Activo' : 'De baja')
            },
            {
                data: null, className: 'acciones', orderable: false, searchable: false,
                // Un usuario de baja se reactiva desde Editar; nadie se da de baja a sí mismo
                render: (dato, modo, u) => botonFila('pencil', 'Editar', 'editar')
                    + (u.activo && !u.soy_yo ? botonFila('account-off-outline', 'Dar de baja', 'baja', { quitar: true }) : '')
            }
        ],
        filtros: {
            activos: { texto: 'Activos', prueba: (u) => u.activo },
            baja: { texto: 'De baja', prueba: (u) => !u.activo }
        },
        filtroInicial: 'activos',
        fila: (tr, u) => tr.classList.toggle('apagada', !u.activo),
        acciones: {
            editar: (u) => editUser(u.id),
            baja: (u) => deletUser(u.id)
        }
    });
});
// Prepara el formulario en modo "nuevo" o "editar"
function prepararFormulario(esEdicion) {
    document.getElementById('formUsuario').reset();
    document.getElementById('idUsuario').value = '';
    document.getElementById('modalFormUsuarioLabel').textContent = esEdicion ? 'Editar usuario' : 'Nuevo usuario';
    document.getElementById('btnText').textContent = esEdicion ? 'Actualizar' : 'Registrar';

    const password = document.getElementById('password');
    password.value = '';
    password.required = !esEdicion;
    password.placeholder = esEdicion ? 'Déjala vacía para no cambiarla' : 'Mínimo 6 caracteres';
}

async function cargarCargos() {
    const response = await fetch(base_url + '/Usuarios/getSelectCargos');
    document.getElementById('listCargo').innerHTML = await response.text();
}

async function openModalUsuario() {
    prepararFormulario(false);
    await cargarCargos();
    modalUsuario.show();
}

async function editUser(id) {
    prepararFormulario(true);
    await cargarCargos();

    const response = await fetch(base_url + '/Usuarios/getUsuario/' + id);
    const result = await response.json();
    if (!result.status) {
        Swal.fire({ icon: 'error', title: 'Error', text: result.msg });
        return;
    }

    const u = result.data;
    document.getElementById('idUsuario').value = u.id;
    document.getElementById('nombres').value = u.nombre;
    document.getElementById('apellidos').value = u.apellido;
    document.getElementById('ci').value = u.cedula;
    document.getElementById('celular').value = u.celular;
    document.getElementById('email').value = u.email;
    document.getElementById('listCargo').value = String(u.tipo);
    // En la base, 1 es activo y cualquier otro valor es una baja
    document.getElementById('estado').value = Number(u.estado) === 1 ? '1' : '0';
    modalUsuario.show();
}

function registrarUsuario(e) {
    e.preventDefault();

    const esEdicion = document.getElementById('idUsuario').value !== '';
    const obligatorios = ['nombres', 'apellidos', 'ci', 'celular', 'email', 'listCargo', 'estado'];
    if (!esEdicion) {
        obligatorios.push('password');
    }
    const faltaAlguno = obligatorios.some(id => document.getElementById(id).value.trim() === '');
    if (faltaAlguno) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Completa todos los campos obligatorios.' });
        return;
    }

    // El botón queda apagado mientras se guarda: un doble clic no envía el usuario dos veces
    enviarUnaVez(document.getElementById('btnActionForm'), async () => {
        try {
            const response = await fetch(base_url + '/Usuarios/registrarUsuario', {
                method: 'POST',
                body: new FormData(document.getElementById('formUsuario'))
            });
            const result = await response.json();

            if (result.status) {
                modalUsuario.hide();
                tableUsuarios.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: esEdicion ? 'Actualizado' : 'Registrado', text: result.msg, timer: 2500 });
            } else {
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        } catch (error) {
            console.error('Error al guardar el usuario:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar el usuario. Inténtalo de nuevo.' });
        }
    });
}

function deletUser(id) {
    Swal.fire({
        title: '¿Dar de baja a este usuario?',
        text: 'Ya no podrá entrar al sistema. Sus ventas y cierres de caja se conservan, y lo puedes reactivar desde "De baja".',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#5B77F5',
        cancelButtonColor: '#FF7272',
        confirmButtonText: 'Sí, dar de baja',
        cancelButtonText: 'Cancelar'
    }).then(async (respuesta) => {
        if (!respuesta.isConfirmed) {
            return;
        }
        const datos = new FormData();
        datos.append('idUsuario', id);
        try {
            const response = await fetch(base_url + '/Usuarios/deleteUsuario', { method: 'POST', body: datos });
            const result = await response.json();
            if (result.status) {
                tableUsuarios.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Listo', text: result.msg, timer: 2500 });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: result.msg });
            }
        } catch (error) {
            console.error('Error al dar de baja al usuario:', error);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo dar de baja al usuario.' });
        }
    });
}