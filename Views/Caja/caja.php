<?php headerAdmin($data); ?>


<div class="main-panel">
    <div class="content-wrapper">
        <div class="row">
            <div class="col-12 grid-margin">
                <div class="card">
                    <div class="card-body">
                        <div class="pantalla-cabecera">
                            <?php // El estado ("Cerrada" o "Abierta") lo pone el script cuando el servidor responde ?>
                            <h1>Caja <span class="estado" id="cajaEstado"></span></h1>
                            <?php if (!empty($data['es_admin'])) { ?>
                                <div class="pantalla-acciones">
                                    <?php // El arqueo parcial es de la caja abierta: el script lo muestra solo entonces ?>
                                    <a class="btn btn-outline-secondary" id="enlaceArqueoParcial" href="#" target="_blank" rel="noopener" hidden>
                                        <i class="mdi mdi-file-pdf-box"></i> Arqueo parcial
                                    </a>
                                    <a class="btn btn-outline-secondary" href="<?= base_url(); ?>/reportes/rventas#arqueos">
                                        <i class="mdi mdi-file-document-outline"></i> Arqueos anteriores
                                    </a>
                                </div>
                            <?php } ?>
                        </div>

                        <?php // A la izquierda el cajón (solo un dibujo, hecho con CSS) y a la derecha lo que se hace, un paso a la vez ?>
                        <div class="cr" id="cajaPantalla" hidden>
                            <div class="cr-escena" id="cajonEscena" aria-hidden="true">
                                <div class="cr-brillo"></div>
                                <div class="cr-chispas"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
                                <div class="cr-sombra"></div>
                                <div class="cr-objeto" id="cajonObjeto">
                                    <div class="cr-caja cr-carcasa">
                                        <div class="cara frente"><span class="cr-franja"></span><span class="cr-marca">CHICKEN LINDO</span><span class="cr-hueco"></span></div>
                                        <div class="cara atras"></div><div class="cara izq"></div><div class="cara der"></div>
                                        <div class="cara arriba"><span class="cr-ranura"></span></div><div class="cara abajo"></div>
                                    </div>
                                    <div class="cr-papel" id="cajonPapel"></div>
                                    <div class="cr-caja cr-cajon">
                                        <div class="cara frente"><span class="cr-tirador"></span><span class="cr-cerradura"><i></i></span></div>
                                        <div class="cara atras"></div><div class="cara izq"></div><div class="cara der"></div><div class="cara abajo"></div>
                                        <div class="cara arriba" id="cajonBandeja">
                                            <div class="cr-billetes"><span data-v="200"></span><span data-v="100"></span><span data-v="50"></span><span data-v="20"></span><span data-v="10"></span></div>
                                            <div class="cr-monedas"><span><i></i></span><span><i></i></span><span><i></i></span><span><i></i></span><span><i></i></span></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="cr-pasos" id="cajaPasos">
                                <?php // 1. Caja cerrada: se abre con el cambio inicial (0 si no hay) ?>
                                <section data-paso="cerrada" hidden>
                                    <p class="frase" id="cajaFrase">Para vender, primero abre la caja.</p>
                                    <label for="fondoInicial" class="pregunta">¿Con cuánto cambio empiezas?</label>
                                    <div class="fila-monto">
                                        <div class="campo-monto"><span class="bs">Bs</span><input type="text" inputmode="decimal" id="fondoInicial" class="form-control" maxlength="9" placeholder="0.00" autocomplete="off"></div>
                                        <button type="button" class="btn btn-outline-secondary" onclick="sinCambio()">Sin cambio</button>
                                    </div>
                                    <p class="texto-error" id="fondoError" role="alert"></p>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-primary btn-lg" id="btnAbrirCaja" onclick="abrirCaja(this)">
                                            <i class="mdi mdi-lock-open-outline"></i> Abrir caja
                                        </button>
                                    </div>
                                </section>

                                <?php // 2. Caja abierta: lo del turno, sin el efectivo esperado ni el total vendido (el cierre es a ciegas) ?>
                                <section data-paso="abierta" hidden>
                                    <div class="datos-grandes">
                                        <div class="dato-grande" id="cajaDesde">
                                            <span class="rotulo">Desde</span>
                                            <span class="numero" id="cajaFechaApertura"></span>
                                            <span class="nota" id="cajaDesdeNota"></span>
                                        </div>
                                        <div class="dato-grande">
                                            <span class="rotulo">Ventas</span>
                                            <span class="numero" id="cajaVentas"></span>
                                        </div>
                                        <div class="dato-grande">
                                            <span class="rotulo">Cobrado por QR</span>
                                            <span class="numero" id="cajaCobradoQr"></span>
                                            <span class="nota">No entra al cajón</span>
                                        </div>
                                        <div class="dato-grande">
                                            <span class="rotulo">Cambio inicial</span>
                                            <span class="numero" id="cajaFondo"></span>
                                        </div>
                                        <div class="dato-grande">
                                            <span class="rotulo">Salidas</span>
                                            <span class="numero" id="cajaSalidas"></span>
                                            <span class="nota" id="cajaSalidasNota"></span>
                                        </div>
                                    </div>
                                    <?php // Las últimas salidas del cajón: la hora, para qué, quién y cuánto ?>
                                    <ul class="cr-salidas" id="cajaListaSalidas" aria-label="Últimas salidas" hidden></ul>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-outline-secondary btn-lg" id="btnSacarDinero" onclick="sacarDinero()">
                                            <i class="mdi mdi-cash"></i> Sacar dinero
                                        </button>
                                        <button type="button" class="btn btn-primary btn-lg" id="btnCerrarCaja" onclick="contarCajon()">
                                            <i class="mdi mdi-lock"></i> Cerrar caja
                                        </button>
                                    </div>
                                </section>

                                <?php // Sacar dinero del cajón durante el turno: cuánto y para qué (queda anotado con quién y cuándo) ?>
                                <section data-paso="salida" hidden>
                                    <p class="titulo-paso">Sacar dinero del cajón</p>
                                    <label for="salidaMonto" class="pregunta">¿Cuánto?</label>
                                    <div class="campo-monto"><span class="bs">Bs</span><input type="text" inputmode="decimal" id="salidaMonto" class="form-control" maxlength="9" placeholder="0.00" autocomplete="off"></div>
                                    <fieldset class="motivos-salida">
                                        <legend class="pregunta">¿Para qué?</legend>
                                        <div class="fila-motivos">
                                            <label class="opcion-chip"><input type="radio" name="motivoSalida" value="gasto"><span>Gasto</span></label>
                                            <label class="opcion-chip"><input type="radio" name="motivoSalida" value="retiro"><span>Retiro del dueño</span></label>
                                            <label class="opcion-chip"><input type="radio" name="motivoSalida" value="otro"><span>Otro</span></label>
                                        </div>
                                    </fieldset>
                                    <div class="fila-detalle">
                                        <label for="salidaDetalle">Detalle <span class="opcional" id="detalleOpcional">(opcional)</span></label>
                                        <input type="text" id="salidaDetalle" class="form-control" maxlength="60" placeholder="Por ejemplo: gas, delivery" autocomplete="off">
                                    </div>
                                    <p class="texto-error" id="salidaError" role="alert"></p>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-outline-secondary btn-lg" onclick="volverAlTurno()">Cancelar</button>
                                        <button type="button" class="btn btn-primary btn-lg" id="btnAnotarSalida" onclick="anotarSalida(this)">
                                            <i class="mdi mdi-check-circle"></i> Anotar salida
                                        </button>
                                    </div>
                                </section>

                                <?php // 3. Cerrar: cuánto efectivo hay, sin mostrar cuánto debería haber ?>
                                <section data-paso="contar" hidden>
                                    <label for="efectivoDeclarado" class="pregunta">¿Cuánto efectivo hay en el cajón?</label>
                                    <div class="campo-monto"><span class="bs">Bs</span><input type="text" inputmode="decimal" id="efectivoDeclarado" class="form-control" maxlength="9" placeholder="0.00" autocomplete="off"></div>
                                    <p class="nota-paso">Solo billetes y monedas. <span id="cierreQr"></span></p>
                                    <p class="texto-error" id="cierreError" role="alert"></p>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-outline-secondary btn-lg" onclick="volverAlTurno()">Volver</button>
                                        <button type="button" class="btn btn-primary btn-lg" onclick="revisarCierre()">
                                            <i class="mdi mdi-lock"></i> Cerrar caja
                                        </button>
                                    </div>
                                </section>

                                <?php // 3b. Las presas cocidas que sobraron y ya no se venden: salen del inventario (0 si no sobró ninguna) ?>
                                <section data-paso="sobrante" hidden>
                                    <?php // Si otra caja ya anotó hoy su sobrante, se dice: así las mismas presas no se cuentan dos veces ?>
                                    <p class="frase alerta" id="sobranteHoy" hidden></p>
                                    <label for="presasSobrantes" class="pregunta">¿Cuántas presas cocidas sobraron?</label>
                                    <div class="campo-monto"><span class="bs">Presas</span><input type="text" inputmode="numeric" id="presasSobrantes" class="form-control" maxlength="3" placeholder="0" autocomplete="off"></div>
                                    <p class="nota-paso">Las que ya no se venden. Escribe 0 si no sobró ninguna.</p>
                                    <p class="texto-error" id="sobranteError" role="alert"></p>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-outline-secondary btn-lg" onclick="corregirCierre()">Volver</button>
                                        <button type="button" class="btn btn-primary btn-lg" onclick="revisarSobrante()">
                                            <i class="mdi mdi-lock"></i> Cerrar caja
                                        </button>
                                    </div>
                                </section>

                                <?php // 4. Confirmar, porque después no se puede cambiar ?>
                                <section data-paso="confirmar" hidden>
                                    <p class="pregunta grande">¿Cerrar la caja con <span id="cierreMonto"></span> en efectivo?</p>
                                    <p class="frase"><span id="cierreSobrantes"></span> Después no se puede cambiar.</p>
                                    <div class="pantalla-acciones">
                                        <button type="button" class="btn btn-outline-secondary btn-lg" onclick="corregirCierre()">Corregir</button>
                                        <button type="button" class="btn btn-primary btn-lg" id="btnConfirmarCierre" onclick="confirmarCierre()">
                                            <i class="mdi mdi-lock"></i> Sí, cerrar
                                        </button>
                                    </div>
                                </section>

                                <?php // 5. Cerrada: lo contado; el resultado del cuadre solo llega si quien cierra es administrador ?>
                                <section data-paso="fin" hidden>
                                    <p class="titulo-paso">Caja cerrada</p>
                                    <div class="datos-grandes">
                                        <div class="dato-grande">
                                            <span class="rotulo">Efectivo contado</span>
                                            <span class="numero" id="finContado"></span>
                                        </div>
                                    </div>
                                    <p class="nota-paso" id="finNota">El cuadre lo revisa el administrador.</p>
                                    <p class="cr-resultado" id="finResultado" hidden></p>
                                    <p class="nota-paso" id="finMotivo" hidden></p>
                                    <?php // La causa probable, la misma que muestra la revisión del cierre en Reportes ?>
                                    <p class="nota-paso" id="finCausa" hidden></p>
                                    <div class="pantalla-acciones">
                                        <?php if (!empty($data['es_admin'])) { ?>
                                            <a class="btn btn-outline-secondary btn-lg" id="enlaceVerArqueo" href="#" target="_blank" rel="noopener">
                                                <i class="mdi mdi-file-pdf-box"></i> Ver arqueo
                                            </a>
                                        <?php } ?>
                                        <button type="button" class="btn btn-primary btn-lg" id="btnListoCierre" onclick="terminarCierre()">Listo</button>
                                    </div>
                                </section>

                                <?php // "¡A vender!": la caja se abrió y la pantalla pasa sola a Vender (lo que se lee en voz alta va en cajaAnuncio) ?>
                                <div class="cr-avender" id="cajaAVender" aria-hidden="true" hidden>
                                    <b>¡A vender!</b>
                                    <span>Caja abierta. Pasando a Vender…</span>
                                    <span class="barra"><i></i></span>
                                </div>
                                <?php // Lo que se anuncia a quien usa un lector de pantalla: llega vacío y el script lo llena al abrir y al cerrar ?>
                                <p class="sr-only" id="cajaAnuncio" role="status"></p>
                            </div>
                        </div>

                        <?php // Sin saber cómo está la caja no se ofrece abrir ni cerrar: se ofrece reintentar ?>
                        <div class="pantalla-panel" id="panelCajaError" hidden>
                            <p class="frase">No se pudo cargar la caja.</p>
                            <div class="pantalla-acciones">
                                <button type="button" class="btn btn-outline-secondary btn-lg" onclick="cargarEstadoCaja()">
                                    <i class="mdi mdi-refresh"></i> Reintentar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <footer class="footer">
        <div class="d-sm-flex justify-content-center justify-content-sm-between">
            <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
        </div>
    </footer>
</div>
</div>

<?php footerAdmin($data); ?>
