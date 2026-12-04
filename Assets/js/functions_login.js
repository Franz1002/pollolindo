const formLogin = document.getElementById('formLogin');
const alerta = document.getElementById('alerta');

// Esta pantalla solo se ve cuando no hay sesión iniciada: se avisa a las otras pestañas para que también salgan
try {
    const motivo = window.location.search.indexOf('expirada') !== -1 ? 'expirada' : 'salida';
    localStorage.setItem('chickenlindo_sin_sesion', motivo + ':' + Date.now());
    // El porqué de la salida ya está en pantalla: sin "expirada" en la dirección, al recargar ya no se repite
    if (motivo === 'expirada' && window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname);
    }
} catch (e) { }

function mostrarAlerta(mensaje) {
    alerta.textContent = mensaje;
    alerta.classList.remove('d-none');
}

function enviarLogin() {
    return fetch(baseUrl + '/login/log', {
        method: 'POST',
        // Le avisa al servidor que la petición viene de JavaScript, para que responda en JSON
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(formLogin)
    });
}

async function enterLogin(e) {
    e.preventDefault();
    const user = document.getElementById('user');
    const password = document.getElementById('password');

    if (user.value.trim() === '' || password.value === '') {
        mostrarAlerta('Escribe tu cédula y tu contraseña.');
        return;
    }

    // Se desactiva el botón para que no se envíe dos veces
    const boton = formLogin.querySelector('button[type="submit"]');
    boton.disabled = true;

    try {
        let respuesta = await enviarLogin();

        // Si esta pantalla llevaba mucho tiempo abierta, su token ya venció:
        // se pide uno nuevo y se envía otra vez, sin molestar a quien está entrando
        if (respuesta.status === 403) {
            const nuevo = await (await fetch(baseUrl + '/login/token')).json();
            formLogin.querySelector('input[name="csrf_token"]').value = nuevo.token;
            respuesta = await enviarLogin();
        }

        const result = await respuesta.json();
        if (result.status) {
            // Con una contraseña temporal, el servidor manda primero a elegir la propia
            window.location = baseUrl + (result.destino || '/inicio');
            return;
        }
        mostrarAlerta(result.msg);
        password.value = '';
        password.focus();
    } catch (error) {
        mostrarAlerta('No se pudo conectar con el servidor. Inténtalo de nuevo.');
    }
    boton.disabled = false;
}