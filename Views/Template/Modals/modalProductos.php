<!-- Ventana para registrar o editar un producto -->
<div class="modal fade" id="modalFormMenu" tabindex="-1" aria-labelledby="modalFormMenuLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="background-color: #13161c;">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title text-center" id="modalFormMenuLabel">Nuevo producto</h5>
            </div>
            <div class="modal-body">
                <form id="formMenu" name="formMenu" enctype="multipart/form-data">

                    <input type="hidden" id="idMenu" name="idMenu" value="">
                    <input type="hidden" id="imgActual" name="imgActual" value="">

                    <div class="row">
                        <!-- Nombre -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="nombre_menu">Nombre del Menú</label>
                                <input type="text" class="form-control" id="nombre_menu" name="nombre_menu" placeholder="Ingrese el nombre del menú" maxlength="30" required>
                            </div>
                        </div>

                        <!-- Precio -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="precio_menu">Precio del Menú</label>
                                <input type="number" class="form-control" id="precio_menu" name="precio_menu" placeholder="Ingrese el precio" step="0.01" min="0.01" max="99999.99" required>
                            </div>
                        </div>

                        <!-- Categoría -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="categoria_id" class="form-label">Categoría</label>
                                <select id="categoria_id" name="categoria_id" class="form-select" required></select>
                            </div>
                        </div>

                        <!-- Detalle -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="detalle_menu">Detalle del Menú</label>
                                <textarea class="form-control" id="detalle_menu" name="detalle_menu" placeholder="Ingrese el detalle del menú (opcional)" maxlength="255"></textarea>
                            </div>
                        </div>

                        <!-- Imagen -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="img_menu">Imagen del Menú</label>
                                <input type="file" class="form-control" id="img_menu" name="img_menu" accept="image/jpeg,image/png,image/webp">
                            </div>
                            <div class="form-group mt-2 text-center">
                                <img id="imgPreview" src="" alt="Vista previa de imagen" style="max-width: 100%; height: auto; display: none; border-radius: 10px;">
                            </div>



                        </div>

                        <!-- Estado -->
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="estado">Estado</label>
                                <select class="form-control" id="estado" name="estado" required>
                                    <option value="1">Activo</option>
                                    <option value="2">Inactivo</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="text-center mt-3">
                        <button id="btnActionFormMenu" onclick="guardarMenu(event);" class="btn btn-primary" type="button">
                            <i class="mdi mdi-check-circle"></i> <span id="btnText">Registrar</span>
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>

<!-- Historial de precios de un producto: se llena desde functions_menus.js -->
<style>
    .historial-sube{ color:var(--oxido-claro); }
    .historial-baja{ color:var(--oliva-claro); }
</style>
<div class="modal fade" id="modalHistorialPrecios" tabindex="-1" aria-labelledby="tituloHistorial" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="tituloHistorial">Historial de precios</h5>
            </div>
            <div class="modal-body">
                <p id="historialResumen" class="mb-3"></p>
                <div class="table-responsive" id="historialTabla">
                    <table class="table table-hover tabla-fluida">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Precio anterior</th>
                                <th>Precio nuevo</th>
                                <th>Diferencia</th>
                                <th>Cambiado por</th>
                            </tr>
                        </thead>
                        <tbody id="historialFilas"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
