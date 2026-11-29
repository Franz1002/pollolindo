<?php headerAdmin($data);
getModal('modalCaja', $data); ?>


<div class="main-panel">
    <div class="content-wrapper">
        <div class="row">
            <div class="col-12 grid-margin">
                <div class="card">
                    <div class="card-body">
                        <div class="pantalla-cabecera">
                            <h1>Caja</h1>
                            <?php if (!empty($data['es_admin'])) { ?>
                                <button class="btn btn-outline-secondary" onclick="reentrenarModelo()">
                                    <i class="mdi mdi-brain"></i> Reentrenar modelo IA
                                </button>
                            <?php } ?>
                        </div>

                        <div id="panelCajaCerrada" style="display:none;">
                            <p>No tienes ninguna caja abierta en este momento.</p>
                            <button class="btn btn-primary" onclick="abrirCaja()">
                                <i class="mdi mdi-lock-open-variant"></i> Aperturar caja
                            </button>
                        </div>

                        <?php // Sin el efectivo esperado: el cierre es a ciegas ?>
                        <div id="panelCajaAbierta" style="display:none;">
                            <div class="row align-items-center">
                                <div class="col-md-3"><strong>Abierta desde</strong><br><span id="cajaFechaApertura"></span></div>
                                <div class="col-md-2"><strong>Ventas</strong><br><span id="cajaVentas"></span></div>
                                <div class="col-md-3"><strong>Cobrado por QR</strong><br><span id="cajaCobradoQr"></span></div>
                                <div class="col-md-4 text-md-right">
                                    <?php if (!empty($data['es_admin'])) { ?>
                                        <a class="btn btn-outline-primary mr-2" id="enlaceArqueoParcial" href="#" target="_blank" rel="noopener">
                                            <i class="mdi mdi-file-pdf"></i> Arqueo parcial
                                        </a>
                                    <?php } ?>
                                    <button class="btn btn-danger" onclick="abrirModalCierreCaja()">
                                        <i class="mdi mdi-lock"></i> Cerrar caja
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($data['es_admin'])) { ?>
            <div class="row">
                <div class="col-12 grid-margin">
                    <div class="card">
                        <div class="card-body">
                            <h2 class="pantalla-seccion">Historial de cierres</h2>
                            <!-- Las filas las pone el script de la pantalla con crearTabla() -->
                            <table id="tableCaja" class="table tabla-sistema">
                                <thead>
                                    <tr>
                                        <th>N.º</th>
                                        <th>Cerró</th>
                                        <th>Apertura</th>
                                        <th>Cierre</th>
                                        <th class="num">Esperado</th>
                                        <th class="num">Contado</th>
                                        <th class="num">Diferencia</th>
                                        <th>Resultado</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>
    <footer class="footer">
        <div class="d-sm-flex justify-content-center justify-content-sm-between">
            <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
        </div>
    </footer>
</div>
</div>

<?php footerAdmin($data); ?>
