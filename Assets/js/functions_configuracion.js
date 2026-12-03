// Pantalla Configuración: guarda los ajustes del negocio y elige, prueba y revisa la impresora de los tickets
document.addEventListener('DOMContentLoaded', function () {
    const formulario = document.getElementById('formConfiguracion');
    const boton = document.getElementById('btnGuardarConfiguracion');
    const lista = document.getElementById('impresora');
    const estado = document.getElementById('estadoImpresora');
    const btnProbar = document.getElementById('btnProbarImpresora');
    const btnVaciar = document.getElementById('btnVaciarCola');
    const btnBuscar = document.getElementById('btnBuscarImpresoras');
    // Lo que respondió Windows la última vez; null mientras no respondió (o si no se pudo preguntar)
    let impresoras = null;

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        // El botón queda apagado mientras se guarda: un doble clic no guarda dos veces
        enviarUnaVez(boton, () => fetch(base_url + '/Configuracion/guardarConfiguracion', {
            method: 'POST',
            body: new FormData(formulario)
        })
            .then((respuesta) => respuesta.json())
            .then((datos) => {
                Swal.fire({ icon: datos.status ? 'success' : 'warning', title: datos.status ? 'Configuración guardada' : 'Revisa el dato', text: datos.msg });
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo guardar la configuración. Inténtalo de nuevo.' });
            }));
    });

    // La impresora de la lista que se usa con ese nombre (el nombre compartido; Windows no distingue mayúsculas)
    function buscar(nombre) {
        return (impresoras || []).find((impresora) => impresora.compartida
            && impresora.nombre_compartido.toLowerCase() === nombre.toLowerCase()) || null;
    }

    // La lista: primero "Ninguna", después las compartidas (las que se pueden elegir) y al final, apagadas, las
    // que no están compartidas, para que se entienda por qué no se pueden elegir. La elegida sigue elegida
    // aunque Windows ya no la muestre
    function dibujarLista() {
        const elegida = lista.value;
        const compartidas = impresoras.filter((impresora) => impresora.compartida);
        const otras = impresoras.filter((impresora) => !impresora.compartida);
        lista.replaceChildren(new Option('Ninguna (no se imprime)', ''));
        compartidas.forEach((impresora) => {
            const texto = impresora.nombre === impresora.nombre_compartido ? impresora.nombre
                : impresora.nombre + ' (compartida como ' + impresora.nombre_compartido + ')';
            lista.add(new Option(texto, impresora.nombre_compartido));
        });
        if (elegida !== '' && !buscar(elegida)) {
            lista.add(new Option(elegida + ' (no aparece en Windows)', elegida));
        }
        if (otras.length) {
            const grupo = document.createElement('optgroup');
            grupo.label = 'No compartidas (no se pueden elegir)';
            otras.forEach((impresora) => {
                const opcion = new Option(impresora.nombre, '');
                opcion.disabled = true;
                grupo.appendChild(opcion);
            });
            lista.appendChild(grupo);
        }
        const elegible = Array.from(lista.options).find((opcion) => !opcion.disabled
            && opcion.value.toLowerCase() === elegida.toLowerCase());
        lista.value = elegible ? elegible.value : '';
    }

    // Cómo está la impresora elegida, en una frase; si tiene papeles trabados en la cola, ofrece cancelarlos
    function mostrarEstado() {
        btnVaciar.hidden = true;
        estado.className = 'estado-impresora';
        if (impresoras === null) {
            return;
        }
        const nombre = lista.value;
        const impresora = buscar(nombre);
        let frase = 'Lista: Windows la tiene conectada y no hay papeles esperando.';
        let clase = 'bien';
        if (nombre === '') {
            frase = 'Sin impresora: las ventas se guardan igual, pero no sale ningún papel.';
            clase = 'alerta';
        } else if (!impresora) {
            frase = 'No aparece en Windows: elige otra de la lista o revisa que siga instalada y compartida.';
            clase = 'alerta';
        } else if (impresora.en_cola > 0) {
            frase = (impresora.en_cola === 1 ? '1 papel espera' : impresora.en_cola + ' papeles esperan')
                + ' en la cola de Windows: la impresora no los está recibiendo (¿apagada, sin papel o desconectada?).';
            clase = 'alerta';
            btnVaciar.querySelector('span').textContent = impresora.en_cola === 1 ? 'Cancelar el papel en espera' : 'Cancelar los ' + impresora.en_cola + ' papeles en espera';
            btnVaciar.hidden = false;
        } else if (impresora.sin_conexion) {
            frase = 'Windows la tiene sin conexión: revisa que esté encendida y conectada.';
            clase = 'alerta';
        }
        estado.textContent = frase;
        estado.classList.add(clase);
    }

    // Pide a Windows (por el servidor) las impresoras instaladas; tarda alrededor de un segundo
    function buscarImpresoras() {
        estado.className = 'estado-impresora';
        estado.textContent = 'Buscando las impresoras de Windows…';
        btnVaciar.hidden = true;
        return fetch(base_url + '/Configuracion/getImpresoras')
            .then((respuesta) => respuesta.json())
            .then((datos) => {
                if (!datos.status) {
                    throw new Error(datos.msg);
                }
                impresoras = datos.impresoras;
                dibujarLista();
                mostrarEstado();
            })
            .catch(() => {
                impresoras = null;
                estado.className = 'estado-impresora alerta';
                estado.textContent = 'No se pudo preguntar a Windows por las impresoras. Pulsa "Buscar otra vez".';
            });
    }

    lista.addEventListener('change', mostrarEstado);
    btnBuscar.addEventListener('click', () => enviarUnaVez(btnBuscar, buscarImpresoras));

    // Prueba la impresora elegida en la lista, aunque todavía no se haya guardado
    btnProbar.addEventListener('click', function () {
        if (lista.value === '') {
            Swal.fire({ icon: 'info', title: 'Elige una impresora', text: 'Elige en la lista la impresora que quieres probar.' });
            return;
        }
        const datos = new FormData();
        datos.append('impresora', lista.value);
        estado.className = 'estado-impresora';
        estado.textContent = 'Imprimiendo la prueba y mirando la cola de Windows…';
        enviarUnaVez(btnProbar, () => fetch(base_url + '/Configuracion/probarImpresora', { method: 'POST', body: datos })
            .then((respuesta) => respuesta.json())
            .then((respuesta) => {
                const titulo = !respuesta.status ? 'No se imprimió' : (respuesta.atascada ? 'La prueba no salió' : 'Prueba enviada');
                Swal.fire({ icon: !respuesta.status ? 'error' : (respuesta.atascada ? 'warning' : 'success'), title: titulo, text: respuesta.msg });
                return buscarImpresoras();
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se pudo hacer la prueba. Inténtalo de nuevo.' });
                return buscarImpresoras();
            }));
    });

    // Cancela los papeles trabados en la cola: si no, salen todos juntos cuando la impresora vuelve
    btnVaciar.addEventListener('click', function () {
        const impresora = buscar(lista.value);
        const cuantos = impresora ? impresora.en_cola : 0;
        Swal.fire({
            icon: 'warning',
            title: '¿Cancelar los papeles en espera?',
            text: (cuantos === 1 ? 'El papel que espera' : 'Los ' + cuantos + ' papeles que esperan') + ' en la cola de Windows ya no '
                + (cuantos === 1 ? 'va' : 'van') + ' a salir. Sirve cuando la impresora estuvo apagada: al volver, saldrían todos juntos y en cocina parecerían pedidos nuevos.',
            showCancelButton: true,
            confirmButtonText: 'Sí, cancelarlos',
            cancelButtonText: 'No'
        }).then((eleccion) => {
            if (!eleccion.isConfirmed) {
                return;
            }
            const datos = new FormData();
            datos.append('impresora', lista.value);
            fetch(base_url + '/Configuracion/eliminarColaImpresora', { method: 'POST', body: datos })
                .then((respuesta) => respuesta.json())
                .then((respuesta) => {
                    Swal.fire({ icon: respuesta.status ? 'success' : 'error', title: respuesta.status ? 'Cola de la impresora' : 'No se pudo', text: respuesta.msg });
                    return buscarImpresoras();
                })
                .catch(() => {
                    Swal.fire({ icon: 'error', title: 'Sin respuesta', text: 'No se pudo cancelar. Inténtalo de nuevo.' });
                });
        });
    });

    buscarImpresoras();
});
