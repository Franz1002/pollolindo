var tableUsuarios;
var modalUsuario;
// Cada vez que se abre la ventana (Nuevo o Editar) se cuenta un pedido: una respuesta que llega tarde, de una
// ventana anterior, no llena la que está abierta ahora
var pedidoVentana = 0;
// Mientras se guarda, la ventana no se cierra (ni con Esc, ni con la X, ni con un clic afuera): la respuesta
// tiene que caer en la ventana que la pidió (un error debajo de su campo), no en una cerrada o en otra nueva
var guardandoUsuario = false;

document.addEventListener('DOMContentLoaded', function () {
    // Una sola instancia de la ventana: así se puede abrir y cerrar sin recargar la página
    modalUsuario = new bootstrap.Modal(document.getElementById('modalFormUsuario'));
    $('#modalFormUsuario').on('shown.bs.modal', () => document.getElementById('nombre').focus());
    $('#modalFormUsuario').on('hide.bs.modal', (evento) => {
        if (guardandoUsuario) {
            evento.preventDefault();
        }
    });

    document.getElementById('formUsuario').addEventListener('submit', function (evento) {
        evento.preventDefault();
        guardarUsuario();
    });
    document.getElementById('mostrarClave').addEventListener('change', function () {
        document.getElementById('clave').type = this.checked ? 'text' : 'password';
    });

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
                        return escaparHtml(completo);
                    }
                    return '<strong>' + escaparHtml(completo) + '</strong>' + (u.soy_yo ? '<span class="etiqueta">Tú</span>' : '')
                        + (u.temporal && u.activo ? '<span class="tenue">Contraseña temporal: todavía no eligió la suya</span>' : '');
                }
            },
            { data: 'cedula', className: 'corto', render: $.fn.dataTable.render.text() },
            // El celular llega como número (o null si no tiene): solo un número se dibuja
            { data: 'celular', className: 'corto', render: (celular, modo) => Number.isInteger(celular) && celular > 0 ? String(celular) : (modo === 'display' ? '—' : '') },
            { data: 'rol', className: 'corto', render: $.fn.dataTable.render.text() },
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
            baja: (u) => deletUser(u)
        }
    });
});

// Deja la ventana lista: nueva (cajero por defecto), de otra persona o la propia (sin rol, estado ni contraseña)
function prepararVentana(modo) {
    const form = document.getElementById('formUsuario');
    form.reset();
    limpiarErrores(form);
    document.getElementById('idUsuario').value = '';
    document.getElementById('versionUsuario').value = '';
    document.getElementById('modalFormUsuarioLabel').textContent = modo === 'nuevo' ? 'Nuevo usuario' : 'Editar usuario';

    const propio = modo === 'propio';
    mostrarGrupo('grupoRol', !propio);
    mostrarGrupo('grupoEstado', modo === 'otro');
    mostrarGrupo('grupoClave', !propio);
    document.getElementById('notaClavePropia').hidden = !propio;

    document.getElementById('clave').type = 'password';
    document.getElementById('claveEtiqueta').innerHTML = modo === 'nuevo'
        ? 'Contraseña temporal'
        : 'Contraseña temporal nueva <span class="opcional">(opcional)</span>';
    document.getElementById('clave-ayuda').textContent = modo === 'nuevo'
        ? 'Con ella entra la primera vez y, al entrar, elige la suya. Al menos 8 caracteres.'
        : 'Solo si la olvidó: se le cierra la sesión y, al entrar con esta, elige la suya.';
    if (modo === 'nuevo') {
        form.querySelector('input[name="tipo"][value="2"]').checked = true;
    }
}

// Un grupo escondido tampoco se envía: sus campos quedan apagados
function mostrarGrupo(id, visible) {
    const grupo = document.getElementById(id);
    grupo.hidden = !visible;
    grupo.querySelectorAll('input').forEach(campo => { campo.disabled = !visible; });
}

function openModalUsuario() {
    pedidoVentana++;
    prepararVentana('nuevo');
    modalUsuario.show();
}

// Lee el usuario y llena la ventana. Devuelve false si no se pudo (ya avisó) o si otra ventana se abrió después
async function llenarVentana(id, pedido) {
    let result;
    try {
        const response = await fetch(base_url + '/Usuarios/getUsuario/' + encodeURIComponent(id));
        result = await response.json();
    } catch (error) {
        console.error('Error al leer el usuario:', error);
        result = { status: false, msg: 'No se pudo leer el usuario. Inténtalo de nuevo.' };
    }
    if (pedido !== pedidoVentana) {
        return false;
    }
    if (!result.status) {
        Swal.fire({ icon: 'error', title: 'No se pudo abrir', text: result.msg });
        return false;
    }
    const u = result.data;
    prepararVentana(u.soy_yo ? 'propio' : 'otro');
    const form = document.getElementById('formUsuario');
    document.getElementById('idUsuario').value = u.id;
    document.getElementById('versionUsuario').value = u.version;
    document.getElementById('nombre').value = u.nombre;
    document.getElementById('apellido').value = u.apellido;
    document.getElementById('cedula').value = u.cedula;
    document.getElementById('celular').value = u.celular;
    form.querySelectorAll('input[name="tipo"]').forEach(r => { r.checked = Number(r.value) === u.tipo; });
    form.querySelectorAll('input[name="estado"]').forEach(r => { r.checked = Number(r.value) === u.estado; });
    return true;
}

async function editUser(id) {
    if (await llenarVentana(id, ++pedidoVentana)) {
        modalUsuario.show();
    }
}

function guardarUsuario() {
    const form = document.getElementById('formUsuario');
    const esNuevo = document.getElementById('idUsuario').value === '';
    // El botón queda apagado mientras se guarda: un doble clic no envía el usuario dos veces
    enviarUnaVez(document.getElementById('btnGuardarUsuario'), async () => {
        limpiarErrores(form);
        const pedido = pedidoVentana;
        let result;
        guardandoUsuario = true;
        try {
            const response = await fetch(base_url + '/Usuarios/' + (esNuevo ? 'registrarUsuario' : 'actualizarUsuario'), {
                method: 'POST',
                body: new FormData(form)
            });
            result = await response.json();
        } catch (error) {
            console.error('Error al guardar el usuario:', error);
            tableUsuarios.ajax.reload(null, false);
            Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se pudo saber si se guardó. Mira la lista antes de volver a guardar.' });
            return;
        } finally {
            guardandoUsuario = false;
        }

        if (result.status) {
            modalUsuario.hide();
            tableUsuarios.ajax.reload(null, false);
            Swal.fire({ icon: 'success', title: esNuevo ? 'Usuario registrado' : 'Usuario actualizado', text: result.msg });
            return;
        }
        if (result.cambio) {
            // Otra persona lo cambió: la ventana se pone al día (conserva la contraseña escrita) y después se avisa
            const clave = document.getElementById('clave').value;
            const puesta = pedido === pedidoVentana && await llenarVentana(document.getElementById('idUsuario').value, pedido);
            if (puesta) {
                document.getElementById('clave').value = clave;
            }
            tableUsuarios.ajax.reload(null, false);
            Swal.fire({ icon: 'warning', title: 'El usuario cambió', text: puesta ? result.msg : result.msg + ' Cierra la ventana y vuelve a abrirla.' });
            return;
        }
        if (!result.campo || !marcarError(form, result.campo, result.msg)) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
        }
    });
}

function deletUser(u) {
    Swal.fire({
        title: '¿Dar de baja a este usuario?',
        text: u.nombre + ' ' + u.apellido + ' ya no podrá entrar al sistema (si lo tiene abierto, se le cierra). Sus ventas y cierres se conservan, y lo puedes reactivar desde Editar.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, dar de baja'
    }).then(async (respuesta) => {
        if (!respuesta.isConfirmed) {
            return;
        }
        const datos = new FormData();
        datos.append('idUsuario', u.id);
        try {
            const response = await fetch(base_url + '/Usuarios/deleteUsuario', { method: 'POST', body: datos });
            const result = await response.json();
            tableUsuarios.ajax.reload(null, false);
            if (result.status) {
                Swal.fire({ icon: 'success', title: 'Usuario dado de baja', text: result.msg });
            } else {
                Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            }
        } catch (error) {
            console.error('Error al dar de baja al usuario:', error);
            Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se pudo saber si quedó dado de baja. Mira la lista.' });
            tableUsuarios.ajax.reload(null, false);
        }
    });
}
