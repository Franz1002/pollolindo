// Pantalla Configuración: guarda los ajustes del negocio
document.addEventListener('DOMContentLoaded', function () {
    const formulario = document.getElementById('formConfiguracion');
    const boton = document.getElementById('btnGuardarConfiguracion');

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        // El botón queda apagado mientras se guarda: un doble clic no guarda dos veces
        enviarUnaVez(boton, () => fetch(base_url + '/Configuracion/guardarConfiguracion', {
            method: 'POST',
            body: new FormData(formulario)
        })
            .then((respuesta) => respuesta.json())
            .then((datos) => {
                Swal.fire({ icon: datos.status ? 'success' : 'warning', title: datos.status ? 'Guardado' : 'Revisa el dato', text: datos.msg });
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar la configuración. Inténtalo de nuevo.' });
            }));
    });
});
