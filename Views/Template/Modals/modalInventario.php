<!-- Ventana para anotar una compra: qué, cuánto y lo que se pagó en total -->
<div class="modal fade" id="modalCompra" tabindex="-1" aria-labelledby="tituloCompra" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="tituloCompra">Anotar compra</h5>
            </div>
            <div class="modal-body">
                <form id="formCompra" novalidate>
                    <!-- Los datos. Al guardar, la confirmación sale en esta misma ventana (no en un aviso encima) -->
                    <div id="compraCampos">
                    <div class="row">
                        <div class="col-12 form-group">
                            <label for="compraArticulo">¿Qué compraste?</label>
                            <select id="compraArticulo" class="form-control">
                                <?php foreach ($data['articulos'] as $articulo) { ?>
                                    <option value="<?= (int) $articulo['id']; ?>" data-tipo="<?= escapar($articulo['tipo']); ?>"><?= escapar($articulo['nombre']); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <!-- El pollo se compra entero: se anotan pollos y el sistema los guarda en presas (8 por pollo) -->
                        <div class="col-6 form-group">
                            <label for="compraCantidad" id="compraUnidad">¿Cuántos pollos?</label>
                            <input type="text" inputmode="numeric" class="form-control campo-precio" id="compraCantidad" maxlength="5" placeholder="0" autocomplete="off">
                        </div>
                        <div class="col-6 form-group">
                            <label for="compraTotal">Total pagado (Bs)</label>
                            <input type="text" inputmode="decimal" class="form-control campo-precio" id="compraTotal" maxlength="9" placeholder="0.00" autocomplete="off">
                        </div>
                        <div class="col-12 form-group">
                            <label for="compraDetalle">Detalle <span class="opcional">(opcional)</span></label>
                            <input type="text" class="form-control" id="compraDetalle" maxlength="60" placeholder="Por ejemplo: el proveedor" autocomplete="off">
                        </div>
                    </div>
                    <p class="texto-error" id="compraError" role="alert"></p>
                    <div class="text-center">
                        <button type="submit" id="btnGuardarCompra" class="btn btn-primary">
                            <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                        </button>
                    </div>
                    </div>
                    <!-- Lo que va a quedar escrito, antes de anotarlo (por si se escribió 400 en lugar de 40) -->
                    <div class="confirmar-en-ventana" id="compraConfirmar" hidden>
                        <p class="pregunta">¿Anotar la compra?</p>
                        <p class="que" id="compraQue"></p>
                        <div class="botones">
                            <button type="button" class="btn btn-outline-secondary" id="btnCorregirCompra">Corregir</button>
                            <button type="button" class="btn btn-primary" id="btnConfirmarCompra">
                                <i class="mdi mdi-check-circle" aria-hidden="true"></i> Sí, anotar
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
