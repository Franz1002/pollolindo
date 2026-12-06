<?php headerAdmin($data); ?>

<div class="main-panel">
    <div class="content-wrapper">
        <div class="row">
            <div class="col-12 grid-margin">
                <div class="card">
                    <div class="card-body">
                        <div class="pantalla-cabecera">
                            <h1>Inicio <span class="estado <?= $data['estado_caja']['clase']; ?>"><?= $data['estado_caja']['texto']; ?></span></h1>
                            <?php // Para mirar hoy: solo sale si hay algo; cada aviso lleva a donde se mira o se resuelve
                            if ($data['avisos']) {
                                $iconos = ['hora' => 'mdi-clock-alert-outline', 'caja' => 'mdi-cash-register', 'pollo' => 'mdi-fridge-outline', 'pedir' => 'mdi-cart-outline',
                                    'bebidas' => 'mdi-cup', 'respaldo' => 'mdi-database-export', 'pronostico' => 'mdi-chart-line', 'ia' => 'mdi-brain', 'sobrante' => 'mdi-food-variant']; ?>
                                <section class="para-mirar" aria-label="Para mirar hoy">
                                    <span class="rotulo" aria-hidden="true">Para mirar hoy</span>
                                    <?php foreach ($data['avisos'] as $aviso) { ?>
                                        <a class="aviso<?= $aviso['alerta'] ? ' alerta' : ''; ?>" href="<?= base_url() . $aviso['enlace']; ?>"><i class="mdi <?= $iconos[$aviso['tipo']]; ?>" aria-hidden="true"></i> <?= escapar($aviso['texto']); ?></a>
                                    <?php } ?>
                                </section>
                            <?php } ?>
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
            <div class="col-lg-5 grid-margin stretch-card">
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
                                        <?php } elseif ($cierre['revision'] !== '') { ?>
                                            <span class="estado <?= $cierre['revision'] === 'Era cierto' ? 'cierto' : 'inactivo'; ?>"<?= $cierre['nota'] !== '' ? ' title="' . escapar($cierre['nota']) . '"' : ''; ?>><?= $cierre['revision']; ?></span>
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

            <?php // El pollo: cuánto queda y hasta cuándo alcanza, y cuánto preparar (el pronóstico de la IA); al pie,
            // las bebidas por reponer. Lo que explica cada número sale al pasar el mouse y lo lee un lector de pantalla
            $pollo = $data['pollo'];
            $alcanza = $pollo['alcanza'];
            $preparar = $pollo['preparar']; ?>
            <div class="col-lg-3 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <h2 class="pantalla-seccion">Pollo</h2>
                        <div class="datos-en-columna">
                            <?php if ($pollo['estado'] === 'sin_contar') { ?>
                                <p class="frase">Todavía no se contó el pollo.</p>
                            <?php } else { ?>
                                <div class="dato-grande<?= $pollo['alerta'] ? ' alerta' : ''; ?>">
                                    <span class="rotulo">Queda</span>
                                    <span class="numero"><?= $pollo['queda']; ?></span>
                                    <span class="pie">
                                        <span class="nota"><?= $pollo['nota']; ?></span>
                                        <?php if ($alcanza !== null) { ?>
                                            <span class="estado <?= $alcanza['clase']; ?>"<?= $alcanza['motivo'] !== '' ? ' title="' . escapar($alcanza['motivo']) . '"' : ''; ?>><?= escapar($alcanza['texto']); ?><?= $alcanza['motivo'] !== '' ? '<span class="sr-only">. ' . escapar($alcanza['motivo']) . '</span>' : ''; ?></span>
                                        <?php } ?>
                                    </span>
                                </div>
                            <?php } ?>
                            <div class="dato-grande">
                                <span class="rotulo"><?= $preparar['rotulo']; ?></span>
                                <span class="numero"<?= $preparar['motivo'] !== '' ? ' title="' . escapar($preparar['motivo']) . '"' : ''; ?>><?= $preparar['numero']; ?><?= $preparar['motivo'] !== '' ? '<span class="sr-only">. ' . escapar($preparar['motivo']) . '</span>' : ''; ?></span>
                                <span class="nota"><?= escapar($preparar['nota']); ?></span>
                            </div>
                        </div>
                        <div class="pie-tarjeta">
                            <?php if ($pollo['reponer'] !== '') { ?>
                                <span class="estado alerta"><?= $pollo['reponer']; ?></span>
                            <?php } ?>
                            <a class="btn-fila" href="<?= base_url(); ?>/inventario">
                                <i class="mdi mdi-package-variant" aria-hidden="true"></i> Inventario
                            </a>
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
