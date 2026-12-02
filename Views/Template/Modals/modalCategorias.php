<!-- Ventana para crear o editar una categoría. Las reglas las revisa el servidor: el formulario no las repite -->
<div class="modal fade" id="modalFormCategoria" tabindex="-1" aria-labelledby="titleModal" aria-hidden="true">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="titleModal">Nueva categoría</h5>
            </div>

            <div class="modal-body">
                <form id="formCategoria" name="formCategoria" onsubmit="guardarCategoria(event)" novalidate>
                    <input type="hidden" id="idCategoria" name="idCategoria" value="">

                    <div class="form-group">
                        <label for="nombre_categoria">Nombre</label>
                        <input type="text" class="form-control" id="nombre_categoria" name="nombre" maxlength="30" autocomplete="off" required>
                    </div>

                    <div class="form-group">
                        <label for="descripcion_categoria">Descripción <span class="opcional">(opcional)</span></label>
                        <textarea class="form-control" id="descripcion_categoria" name="descripcion" rows="2" maxlength="255"></textarea>
                    </div>

                    <div class="text-center">
                        <button id="btnActionForm" class="btn btn-primary" type="submit">
                            <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>
