<?php headerAdmin($data);
getModal('modalCaja', $data); ?>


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
                                <a class="btn btn-outline-secondary" href="<?= base_url(); ?>/reportes/rventas#arqueos">
                                    <i class="mdi mdi-file-document-outline"></i> Arqueos anteriores
                                </a>
                            <?php } ?>
                        </div>

                        <div class="pantalla-panel" id="panelCajaCerrada" hidden>
                            <p class="frase">Para vender, primero abre la caja.</p>
                            <div class="pantalla-acciones">
                                <button type="button" class="btn btn-primary btn-lg" onclick="abrirCaja(this)">
                                    <i class="mdi mdi-lock-open-outline"></i> Abrir caja
                                </button>
                            </div>
                        </div>

                        <?php // Sin el efectivo esperado ni el total vendido: el cierre es a ciegas ?>
                        <div class="pantalla-panel" id="panelCajaAbierta" hidden>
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
                            </div>
                            <div class="pantalla-acciones">
                                <?php if (!empty($data['es_admin'])) { ?>
                                    <a class="btn btn-outline-secondary btn-lg" id="enlaceArqueoParcial" href="#" target="_blank" rel="noopener">
                                        <i class="mdi mdi-file-pdf-box"></i> Arqueo parcial
                                    </a>
                                <?php } ?>
                                <button type="button" class="btn btn-primary btn-lg" onclick="abrirModalCierreCaja()">
                                    <i class="mdi mdi-lock"></i> Cerrar caja
                                </button>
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
