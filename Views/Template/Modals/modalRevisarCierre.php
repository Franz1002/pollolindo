<!-- Ventana para revisar un cierre de caja que quedó para revisar: el resultado, la causa probable, la verificación
     del turno y cómo quedó (lo dice el administrador). Los datos los llena la pantalla con lo que responde el servidor -->
<div class="modal fade" id="modalRevisar" tabindex="-1" aria-labelledby="tituloRevisar" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="tituloRevisar">Revisar cierre</h5>
            </div>
            <div class="modal-body">
                <div class="dato-grande revision-resultado">
                    <span class="rotulo">Resultado</span>
                    <span class="numero" id="revisarResultado"></span>
                    <!-- Quién cerró y cuándo, y por qué quedó para revisar (en brasa), en una sola línea -->
                    <span class="nota"><span id="revisarQuien"></span><span class="motivo" id="revisarMotivo"></span></span>
                </div>

                <div class="causa-probable">
                    <i class="mdi mdi-lightbulb-on-outline" aria-hidden="true"></i>
                    <div>
                        <span class="rotulo">Causa probable</span>
                        <p id="revisarCausa"></p>
                        <p id="revisarMirar"></p>
                    </div>
                </div>

                <h6 class="rotulo-seccion">Verificación del turno</h6>
                <ul class="verificacion" id="revisarVerificacion"></ul>

                <form class="revision-veredicto" id="formRevisar" autocomplete="off" novalidate>
                    <input type="hidden" id="revisarIdCaja" name="id_caja" value="">
                    <!-- Huella de la revisión al abrir: si otra persona la cambia antes de guardar, no se guarda encima -->
                    <input type="hidden" id="revisarVersion" name="version" value="">

                    <fieldset class="grupo-opciones" aria-describedby="revisar-ayuda revision-error">
                        <legend>¿Cómo quedó?</legend>
                        <div class="fila-opciones">
                            <label class="opcion-chip"><input type="radio" name="revision" value="cierto"><span>Era cierto</span></label>
                            <label class="opcion-chip"><input type="radio" name="revision" value="falsa"><span>Falsa alarma</span></label>
                        </div>
                        <small id="revisar-ayuda" class="text-muted">Era cierto: faltó o sobró dinero, o algo se anotó mal. Falsa alarma: estaba todo bien.</small>
                        <div class="invalid-feedback" role="alert" id="revision-error" data-error-de="revision"></div>
                    </fieldset>

                    <div class="form-group fila-nota">
                        <label for="revisarNota">¿Qué pasó? <span class="opcional">(opcional)</span></label>
                        <input type="text" class="form-control" id="revisarNota" name="nota" maxlength="200" autocomplete="off" aria-describedby="nota-error">
                        <div class="invalid-feedback" role="alert" id="nota-error" data-error-de="nota"></div>
                    </div>
                    <!-- Si ya se revisó: quién y cuándo (guardar otra vez la corrige) -->
                    <p class="nota-revision" id="revisarYaRevisado" hidden></p>

                    <div class="text-center">
                        <button id="btnGuardarRevision" class="btn btn-primary" type="submit">
                            <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
