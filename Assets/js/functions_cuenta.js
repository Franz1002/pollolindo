// Cambiar la propia contraseña. Las reglas las revisa el servidor: si algo no sirve, lo dice debajo del campo
document.addEventListener('DOMContentLoaded', function () {
    const formulario = document.getElementById('formCuenta');
    const boton = document.getElementById('btnGuardarClave');
    // Con una contraseña temporal, al terminar se entra al sistema; si no, se queda aquí
    const temporal = formulario.dataset.temporal === '1';

    // Las tres contraseñas se ven o se esconden juntas
    function verClaves(ver) {
        ['actual', 'nueva', 'repetida'].forEach(function (id) { document.getElementById(id).type = ver ? 'text' : 'password'; });
    }
    document.getElementById('mostrarClaves').addEventListener('change', function () { verClaves(this.checked); });

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        enviarUnaVez(boton, guardar);
    });

    document.getElementById('actual').focus();

    async function guardar() {
        limpiarErrores(formulario);
        let result;
        try {
            const response = await fetch(base_url + '/Cuenta/actualizarContrasena', { method: 'POST', body: new FormData(formulario) });
            result = await response.json();
        } catch (error) {
            console.error('Error al cambiar la contraseña:', error);
            Swal.fire({
                icon: 'error',
                title: 'Sin respuesta',
                text: 'No se pudo saber si se guardó. Inténtalo de nuevo; si el sistema te pide entrar otra vez, prueba con la contraseña nueva.'
            });
            return;
        }

        if (result.status) {
            // reset() desmarca "Mostrar lo que escribo" sin avisar a la casilla: las contraseñas se esconden a mano
            formulario.reset();
            verClaves(false);
            await Swal.fire({ icon: 'success', title: temporal ? 'Contraseña guardada' : 'Contraseña cambiada', text: result.msg });
            if (temporal) {
                window.location.href = base_url + result.destino;
            } else {
                document.getElementById('actual').focus();
            }
            return;
        }
        if (result.recargar) {
            await Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
            window.location.reload();
            return;
        }
        if (!result.campo || !marcarError(formulario, result.campo, result.msg)) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: result.msg });
        }
    }
});
