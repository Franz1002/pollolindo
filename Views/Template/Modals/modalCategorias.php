<div class="modal fade" id="modalFormCategoria" tabindex="-1" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content" style="background-color: #13161c;">
            <div class="modal-header headerUpdate custom-background-color">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title text-center" id="titleModal">Nueva categoría</h5>
            </div>

            <div class="modal-body">
                <form id="formCategoria" name="formCategoria" onsubmit="registrarCategoria(event)">
                    <input type="hidden" id="idCategoria" name="idCategoria" value="">

                    <label for="nombre_categoria">Nombre de la categoría</label>
                    <input type="text" class="form-control animated" id="nombre_categoria" name="nombre" placeholder="Ingrese el nombre de la categoría" maxlength="30" required>

                    <label for="descripcion_categoria">Descripción</label>
                    <textarea class="form-control animated" id="descripcion_categoria" name="descripcion" placeholder="Ingrese una descripción" maxlength="255" required></textarea>

                    <div class="text-center">
                        <button id="btnActionForm" class="btn btn-primary" type="submit">
                            <i class="mdi mdi-check-circle"></i> <span id="btnText">Registrar</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>
