<?php headerAdmin($data); ?>

<div class="main-panel">
    <div class="content-wrapper">
        <div class="row">
            <div class="col-12 grid-margin">
                <div class="card">
                    <div class="card-body">
                        <div class="pantalla-cabecera">
                            <h1>Inicio <span class="estado <?= $data['estado_caja']['clase']; ?>"><?= $data['estado_caja']['texto']; ?></span></h1>
                        </div>

                        <?php // Lo de hoy: lo vendido es el número principal; las anuladas salen solo si hubo ?>
                        <div class="datos-grandes con-principal">
                            <div class="dato-grande principal">
                                <span class="rotulo">Vendido hoy</span>
                                <span class="numero"><?= formatoBs($data['hoy']['vendido']); ?></span>
                                <span class="nota">Ayer: <?= formatoBs($data['ayer']); ?></span>
                            </div>
                            <div class="dato-grande">
                                <span class="rotulo">Ventas</span>
                                <span class="numero"><?= (int) $data['hoy']['ventas']; ?></span>
                                <span class="nota"></span>
                            </div>
                            <div class="dato-grande">
                                <span class="rotulo">En efectivo</span>
                                <span class="numero"><?= formatoBs($data['hoy']['efectivo']); ?></span>
                                <span class="nota"></span>
                            </div>
                            <div class="dato-grande">
                                <span class="rotulo">Por QR</span>
                                <span class="numero"><?= formatoBs($data['hoy']['qr']); ?></span>
                                <span class="nota"></span>
                            </div>
                            <?php if ((int) $data['hoy']['anuladas'] > 0) { ?>
                                <div class="dato-grande alerta">
                                    <span class="rotulo">Anuladas</span>
                                    <span class="numero"><?= (int) $data['hoy']['anuladas']; ?></span>
                                    <span class="nota"><?= formatoBs($data['hoy']['monto_anulado']); ?></span>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <div class="seccion-con-dato">
                            <h2 class="pantalla-seccion">Últimos <?= count($data['dias']); ?> días</h2>
                            <span class="dato">Este mes <b><?= formatoBs($data['mes']); ?></b></span>
                        </div>
                        <?php // La gráfica la dibuja functions_inicio.js con estos datos: un día por elemento, del más antiguo a hoy ?>
                        <div class="grafica" id="graficaVentas" data-dias="<?= escapar(json_encode($data['dias'])); ?>"></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <h2 class="pantalla-seccion">Caja</h2>
                        <div class="datos-en-columna">
                            <?php foreach ($data['cajas'] as $caja) { ?>
                                <div class="dato-grande<?= $caja['olvidada'] ? ' alerta' : ''; ?>">
                                    <span class="rotulo">Abierta desde</span>
                                    <span class="numero"><?= $caja['desde']; ?></span>
                                    <span class="pie">
                                        <span class="nota"><?= escapar($caja['abrio']); ?></span>
                                        <a class="btn-fila" href="<?= base_url(); ?>/Reportes/arqueoCaja/<?= $caja['id_caja']; ?>" target="_blank" rel="noopener">
                                            <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Arqueo parcial
                                        </a>
                                    </span>
                                </div>
                            <?php } ?>

                            <?php if ($data['cierre']) {
                                $cierre = $data['cierre']; ?>
                                <div class="dato-grande">
                                    <span class="rotulo">Último cierre</span>
                                    <span class="numero <?= $cierre['clase']; ?>"><?= $cierre['resultado']; ?></span>
                                    <span class="pie">
                                        <span class="nota"><?= $cierre['cuando']; ?><?= $cierre['cerro'] !== '' ? ' · ' . escapar($cierre['cerro']) : ''; ?></span>
                                        <?php if ($cierre['revisar']) { ?>
                                            <span class="estado alerta"<?= $cierre['motivo'] !== '' ? ' title="' . escapar($cierre['motivo']) . '"' : ''; ?>>Revisar</span>
                                        <?php } ?>
                                        <a class="btn-fila" href="<?= base_url(); ?>/Reportes/arqueoCaja/<?= $cierre['id_caja']; ?>" target="_blank" rel="noopener">
                                            <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Ver arqueo
                                        </a>
                                    </span>
                                </div>
                            <?php } elseif (!$data['cajas']) { ?>
                                <p class="frase">Todavía no se cerró ninguna caja.</p>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- content-wrapper ends -->
    <footer class="footer">
        <div class="d-sm-flex justify-content-center justify-content-sm-between">
            <span class="text-muted d-block text-center text-sm-left d-sm-inline-block">Chicken Lindo · Sistema interno</span>
        </div>
    </footer>
</div>
<!-- main-panel ends -->
</div>
<!-- page-body-wrapper ends -->
</div>

<?php footerAdmin($data); ?>
