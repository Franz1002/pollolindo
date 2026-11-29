<!-- Modal -->
<div class="modal fade" id="modalFormUsuario" tabindex="-1" aria-labelledby="modalFormUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content" style="background-color: #13161c;">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title text-center" id="modalFormUsuarioLabel">Nuevo usuario</h5>
            </div>
            <div class="modal-body">
                <form id="formUsuario" name="formUsuario">
                    <input type="hidden" id="idUsuario" name="idUsuario" value="">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="apellidos" class="">Apellidos</label>
                                <input type="text" class="form-control" id="apellidos" name="apellidos" placeholder="Ingrese los apellidos" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="nombres" class="">Nombres</label>
                                <input type="text" class="form-control" id="nombres" name="nombres" placeholder="Ingrese los nombres" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="ci" class="">Cédula de identidad</label>
                                <input type="text" class="form-control" id="ci" name="ci" placeholder="Número de cédula" required>
                                <small class="form-text text-muted">Con ella entra al sistema.</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="celular" class="">Celular</label>
                                <input type="number" class="form-control" id="celular" name="celular" placeholder="Ingrese el número de celular" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="email" class="">Correo Electrónico</label>
                                <input type="email" class="form-control" id="email" name="email" placeholder="Ingrese el correo electrónico" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="password" class="">Contraseña</label>
                                <input type="password" class="form-control" id="password" name="password" placeholder="Ingrese la contraseña" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="listCargo" class="">Cargo del Usuario</label>
                                <select class="form-control" id="listCargo" name="cargo" required>
                                    <!-- Las opciones se cargarán aquí -->
                                </select>


                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="estado" class="">Estado</label>
                                <select class="form-control" id="estado" name="estado" required>
                                    <option value="1">Activo</option>
                                    <option value="0">De baja</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="text-center">
                        <button id="btnActionForm" onclick="registrarUsuario(event);" class="btn btn-primary" type="button">
                            <i class="mdi mdi-check-circle"></i> <span id="btnText">Registrar</span>
                        </button>&nbsp;&nbsp;&nbsp;
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
