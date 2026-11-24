<!-- Cierre de caja a ciegas: se pregunta cuánto efectivo hay, sin mostrar cuánto debería haber -->
<style>
    .cierre-pregunta { display: block; font-size: 1.15rem; font-weight: 600; color: var(--hueso); margin-bottom: 12px; }
    .cierre-nota { color: var(--hueso-tenue); margin: 10px 0 0; }
    .cierre-error { color: var(--oxido-claro); min-height: 1.3em; margin: 6px 0 12px; }
    #efectivoDeclarado { font-family: var(--font-mono); font-size: 1.6rem; text-align: right; }
</style>
<div class="modal fade" id="modalCierreCaja" tabindex="-1" aria-labelledby="tituloCierreCaja" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="tituloCierreCaja">Cerrar caja</h5>
            </div>
            <div class="modal-body">
                <form id="formCierreCaja" onsubmit="revisarCierre(event)" novalidate autocomplete="off">
                    <!-- Paso 1: lo contado -->
                    <div id="pasoMonto">
                        <label for="efectivoDeclarado" class="cierre-pregunta">¿Cuánto efectivo hay en el cajón?</label>
                        <div class="input-group input-group-lg">
                            <div class="input-group-prepend"><span class="input-group-text">Bs</span></div>
                            <input type="text" inputmode="decimal" id="efectivoDeclarado" name="efectivo_declarado" class="form-control" maxlength="9" placeholder="0.00">
                        </div>
                        <p class="cierre-nota">Solo billetes y monedas. <span id="cierreQr"></span></p>
                        <p class="cierre-error" id="cierreError" role="alert"></p>
                        <button type="submit" class="btn btn-primary btn-lg btn-block">Cerrar caja</button>
                    </div>
                    <!-- Paso 2: confirmar, porque después no se puede cambiar -->
                    <div id="pasoConfirmar" style="display: none;">
                        <p class="cierre-pregunta">¿Cerrar la caja con <span id="cierreMonto"></span> en efectivo?</p>
                        <p class="cierre-nota mb-3">Después no se puede cambiar.</p>
                        <div class="d-flex">
                            <button type="button" class="btn btn-outline-secondary btn-lg flex-fill mr-2" onclick="corregirCierre()">Corregir</button>
                            <button type="button" class="btn btn-danger btn-lg flex-fill" id="btnConfirmarCierre" onclick="confirmarCierre()">Sí, cerrar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
