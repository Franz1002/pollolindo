<!-- Ventana para registrar o editar un producto -->
<div class="modal fade" id="modalFormMenu" tabindex="-1" aria-labelledby="modalFormMenuLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="modalFormMenuLabel">Nuevo producto</h5>
            </div>
            <div class="modal-body">
                <form id="formMenu" name="formMenu" enctype="multipart/form-data">

                    <input type="hidden" id="idMenu" name="idMenu" value="">
                    <!-- Huella del producto al abrir Editar: si cambia antes de guardar, el servidor no guarda nada -->
                    <input type="hidden" id="versionMenu" name="version" value="">

                    <div class="row">
                        <div class="col-8 form-group">
                            <label for="nombre_menu">Nombre</label>
                            <input type="text" class="form-control" id="nombre_menu" name="nombre_menu" placeholder="Como sale en el ticket" maxlength="30" autocomplete="off" required>
                        </div>

                        <!-- Texto y no número: así la rueda del mouse no cambia el precio sin querer, y acepta coma -->
                        <div class="col-4 form-group">
                            <label for="precio_menu">Precio (Bs)</label>
                            <input type="text" inputmode="decimal" class="form-control campo-precio" id="precio_menu" name="precio_menu" placeholder="16.50" maxlength="8" autocomplete="off" required>
                        </div>

                        <div class="col-6 form-group">
                            <label for="categoria_id">Categoría</label>
                            <select id="categoria_id" name="categoria_id" class="form-control" required></select>
                        </div>

                        <!-- Solo al editar: un producto nuevo siempre nace activo -->
                        <div class="col-6 form-group" id="grupoEstado">
                            <label for="estado">Estado</label>
                            <select class="form-control" id="estado" name="estado">
                                <option value="1">Activo</option>
                                <option value="2">Inactivo</option>
                            </select>
                        </div>

                        <!-- Qué descuenta del inventario cada uno que se vende: presas de pollo, una unidad de sí mismo
                             (una bebida envasada) o nada (porciones, refrescos preparados) -->
                        <div class="col-8 form-group">
                            <label for="inventario">Inventario</label>
                            <select class="form-control" id="inventario" name="inventario">
                                <option value="nada">No descuenta nada</option>
                                <option value="pollo">Descuenta presas de pollo</option>
                                <option value="unidad">Se cuenta por unidad (bebida)</option>
                            </select>
                        </div>
                        <div class="col-4 form-group" id="grupoPresas" hidden>
                            <label for="presas">Presas</label>
                            <input type="text" inputmode="numeric" class="form-control campo-precio" id="presas" name="presas" maxlength="2" placeholder="1" autocomplete="off">
                        </div>

                        <div class="col-12 form-group">
                            <label for="detalle_menu">Descripción <span class="opcional">(opcional)</span></label>
                            <textarea class="form-control" id="detalle_menu" name="detalle_menu" rows="2" maxlength="255"></textarea>
                        </div>

                        <div class="col-12 form-group">
                            <label for="img_menu">Foto <span class="opcional">(opcional: JPG, PNG o WEBP, hasta 2 MB)</span></label>
                            <input type="file" class="form-control" id="img_menu" name="img_menu" accept="image/jpeg,image/png,image/webp">
                            <img id="imgPreview" class="foto-previa" src="" alt="Foto del producto" hidden>
                        </div>
                    </div>

                    <div class="text-center">
                        <button id="btnActionFormMenu" onclick="guardarMenu(event);" class="btn btn-primary" type="button">
                            <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>

<!-- Historial de precios de un producto: se llena desde functions_menus.js -->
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
