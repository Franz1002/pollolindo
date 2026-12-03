// Respaldos: cómo salió el último respaldo de la base, si se hace solo todos los días, dónde se guardan y la lista
// de los que hay. Los datos con los que abre la pantalla vienen en la página; "Respaldar ahora" hace uno y trae los
// de ahora. Todo lo cuenta el servidor: aquí solo se dibuja

const respaldos = {
    datos: null,
    tabla: null
};

// "Hoy, 23:30", "Ayer, 23:30" o la fecha completa
function cuandoFue(fecha, dias) {
    const completa = formatoFecha(fecha);
    if (dias === 0 || dias === 1) {
        return (dias === 0 ? 'Hoy, ' : 'Ayer, ') + completa.slice(-5);
    }
    return completa;
}

// Lo que hay que arreglar, en una frase ('' si está todo bien). Lo primero que falle es lo que se dice
function avisoDeRespaldos(datos) {
    const ultimo = datos.ultimo || {};
    if (datos.problema_carpeta) {
        return datos.problema_carpeta;
    }
    if (ultimo.fallo) {
        return 'El respaldo del ' + formatoFecha(ultimo.fallo) + ' no se hizo. ' + ultimo.motivo;
    }
    if (!ultimo.fecha) {
        return 'Todavía no se hizo ningún respaldo. Pulsa "Respaldar ahora".';
    }
    if (datos.aviso) {
        return 'El último respaldo es del ' + formatoFecha(ultimo.fecha) + '. '
            + (datos.programado === false
                ? 'Falta programar en Windows la tarea que lo hace todos los días (está en la guía de instalación).'
                : 'Revisa que la PC quede prendida a la hora del respaldo, o pulsa "Respaldar ahora".');
    }
    return '';
}

// Escribe un dato grande: el número, su nota y si pide atención
function ponerDato(idDato, idNumero, numero, idNota, nota, alerta) {
    document.getElementById(idNumero).textContent = numero;
    document.getElementById(idNota).textContent = nota;
    document.getElementById(idDato).classList.toggle('alerta', alerta);
}

function mostrarRespaldos(datos) {
    respaldos.datos = datos;
    const ultimo = datos.ultimo || {};

    // Junto al título: al día o qué revisar (la misma regla que el aviso de Inicio)
    const estado = document.getElementById('estadoRespaldo');
    estado.textContent = datos.aviso ? datos.aviso : 'Al día';
    estado.className = 'estado ' + (datos.aviso ? 'alerta' : 'activo');

    const aviso = avisoDeRespaldos(datos);
    document.getElementById('avisoRespaldoTexto').textContent = aviso;
    document.getElementById('avisoRespaldo').hidden = aviso === '';

    ponerDato('datoUltimo', 'ultimoRespaldo', ultimo.fecha ? cuandoFue(ultimo.fecha, ultimo.dias) : 'Ninguno',
        'ultimoNota', ultimo.fecha ? ultimo.tamano : '', Boolean(datos.aviso));

    const automatico = datos.programado === true ? ['Todos los días', 'Tarea de Windows programada']
        : (datos.programado === false ? ['No', 'Falta programar la tarea de Windows'] : ['No se sabe', 'No se pudo preguntar a Windows']);
    ponerDato('datoAutomatico', 'automatico', automatico[0], 'automaticoNota', automatico[1], datos.programado !== true);

    ponerDato('datoCarpeta', 'carpetaRespaldos', datos.carpeta || 'Sin carpeta', 'carpetaNota',
        datos.libre ? 'Libre en el disco: ' + datos.libre : '', Boolean(datos.problema_carpeta));

    document.getElementById('fraseRespaldos').textContent = 'Se guardan todos los de los últimos ' + datos.dias_guardados
        + ' días y, de antes, el último de cada mes durante un año; los demás se borran solos.'
        + ' Para volver a uno, sigue "Volver a un respaldo" en la guía de instalación (docs/instalacion.md).';

    if (respaldos.tabla) {
        respaldos.tabla.ajax.reload();
    }
}

function crearTablaDeRespaldos() {
    return crearTabla('#tablaRespaldos', {
        // La lista ya está en la pantalla: llegó con la página o con "Respaldar ahora"
        lista: () => respaldos.datos.respaldos,
        columnas: [
            { data: 'fecha', type: 'string', className: 'corto', render: (fecha, modo) => (modo === 'display' || modo === 'filter') ? escaparHtml(formatoFecha(fecha)) : fecha },
            { data: 'archivo', render: $.fn.dataTable.render.text() },
            { data: 'bytes', className: 'num', render: (bytes, modo, fila) => (modo === 'display' || modo === 'filter') ? escaparHtml(fila.tamano) : bytes }
        ],
        orden: [[0, 'desc']],
        buscar: 'Buscar por fecha…',
        vacia: 'Todavía no hay respaldos en la carpeta.',
        cuantos: '#cuantosRespaldos'
    });
}

// Si "Respaldar ahora" no recibió respuesta, se pregunta cómo quedó: la lista dice si se hizo
function ponerseAlDia() {
    return fetch(base_url + '/Respaldos/getRespaldos')
        .then((respuesta) => respuesta.json())
        .then((datos) => {
            if (datos.status) {
                mostrarRespaldos(datos);
            }
        })
        .catch(() => {});
}

function respaldarAhora(boton) {
    enviarUnaVez(boton, () => fetch(base_url + '/Respaldos/respaldarAhora', { method: 'POST' })
        .then((respuesta) => respuesta.json())
        .then((respuesta) => {
            mostrarRespaldos(respuesta);
            Swal.fire({
                icon: respuesta.status ? 'success' : 'error',
                title: respuesta.status ? 'Respaldo hecho' : 'No se hizo el respaldo',
                text: respuesta.msg
            });
        })
        .catch(() => {
            Swal.fire({
                icon: 'error',
                title: 'Sin respuesta',
                text: 'No se pudo saber si el respaldo se hizo. Mira la lista: si aparece uno de recién, salió bien.'
            });
            return ponerseAlDia();
        }));
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', () => {
        const pantalla = document.getElementById('pantallaRespaldos');
        mostrarRespaldos(JSON.parse(pantalla.dataset.respaldos));
        respaldos.tabla = crearTablaDeRespaldos();
        const boton = document.getElementById('btnRespaldar');
        boton.addEventListener('click', () => respaldarAhora(boton));
    });
}
