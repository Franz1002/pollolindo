<!-- Ventana para registrar o editar un usuario. Las reglas las revisa el servidor: si algo no sirve, lo dice debajo del campo -->
<div class="modal fade" id="modalFormUsuario" tabindex="-1" aria-labelledby="modalFormUsuarioLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h5 class="modal-title" id="modalFormUsuarioLabel">Nuevo usuario</h5>
            </div>
            <div class="modal-body">
                <form id="formUsuario" name="formUsuario" autocomplete="off" novalidate>
                    <input type="hidden" id="idUsuario" name="idUsuario" value="">
                    <!-- Huella del usuario al abrir Editar: si cambia antes de guardar, el servidor no guarda nada -->
                    <input type="hidden" id="versionUsuario" name="version" value="">

                    <div class="row">
                        <div class="col-6 form-group">
                            <label for="nombre">Nombre</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" maxlength="30" autocomplete="off" aria-describedby="nombre-error">
                            <div class="invalid-feedback" role="alert" id="nombre-error" data-error-de="nombre"></div>
                        </div>
                        <div class="col-6 form-group">
                            <label for="apellido">Apellido</label>
                            <input type="text" class="form-control" id="apellido" name="apellido" maxlength="30" autocomplete="off" aria-describedby="apellido-error">
                            <div class="invalid-feedback" role="alert" id="apellido-error" data-error-de="apellido"></div>
                        </div>
                        <div class="col-6 form-group">
                            <label for="cedula">Cédula de identidad</label>
                            <input type="text" class="form-control" id="cedula" name="cedula" maxlength="20" placeholder="1234567 o 1234567-1A" autocomplete="off" aria-describedby="cedula-ayuda cedula-error">
                            <small id="cedula-ayuda" class="text-muted">Con ella entra al sistema.</small>
                            <div class="invalid-feedback" role="alert" id="cedula-error" data-error-de="cedula"></div>
                        </div>
                        <!-- Texto y no número: así la rueda del mouse no lo cambia y se puede escribir con espacios -->
                        <div class="col-6 form-group">
                            <label for="celular">Celular <span class="opcional">(opcional)</span></label>
                            <input type="text" inputmode="tel" class="form-control" id="celular" name="celular" maxlength="12" placeholder="71234567" autocomplete="off" aria-describedby="celular-error">
                            <div class="invalid-feedback" role="alert" id="celular-error" data-error-de="celular"></div>
                        </div>
                    </div>

                    <!-- Solo dos roles. Al editarse a sí mismo no se muestra: nadie se quita el rol de administrador -->
                    <fieldset class="grupo-opciones" id="grupoRol" aria-describedby="rol-ayuda tipo-error">
                        <legend>Rol</legend>
                        <div class="fila-opciones">
                            <label class="opcion-chip"><input type="radio" name="tipo" value="2"><span>Cajero</span></label>
                            <label class="opcion-chip"><input type="radio" name="tipo" value="1"><span>Administrador</span></label>
                        </div>
                        <small id="rol-ayuda" class="text-muted">Cajero: Vender, Caja e Inventario. Administrador: todo el sistema.</small>
                        <div class="invalid-feedback" role="alert" id="tipo-error" data-error-de="tipo"></div>
                    </fieldset>

                    <!-- Solo al editar a otra persona: un usuario nuevo nace activo -->
                    <fieldset class="grupo-opciones" id="grupoEstado" aria-describedby="estado-ayuda estado-error" hidden>
                        <legend>Estado</legend>
                        <div class="fila-opciones">
                            <label class="opcion-chip"><input type="radio" name="estado" value="1"><span>Activo</span></label>
                            <label class="opcion-chip"><input type="radio" name="estado" value="0"><span>De baja</span></label>
                        </div>
                        <small id="estado-ayuda" class="text-muted">De baja no puede entrar. No se borra: sus ventas y cierres lo nombran.</small>
                        <div class="invalid-feedback" role="alert" id="estado-error" data-error-de="estado"></div>
                    </fieldset>

                    <!-- La contraseña que pone el administrador es temporal: la persona elige la suya al entrar -->
                    <div class="form-group" id="grupoClave">
                        <label for="clave" id="claveEtiqueta">Contraseña temporal</label>
                        <input type="password" class="form-control" id="clave" name="clave" maxlength="200" autocomplete="new-password" aria-describedby="clave-ayuda clave-error">
                        <small id="clave-ayuda" class="text-muted"></small>
                        <div class="invalid-feedback" role="alert" id="clave-error" data-error-de="clave"></div>
                        <label class="mostrar-claves mt-2"><input type="checkbox" id="mostrarClave"> Mostrar lo que escribo</label>
                    </div>
                    <p class="text-muted" id="notaClavePropia" hidden>
                        Tu propia contraseña la cambias en "Cambiar contraseña", en el menú de tu nombre (arriba a la derecha).
                    </p>

                    <div class="text-center">
                        <button id="btnGuardarUsuario" class="btn btn-primary" type="submit">
                            <i class="mdi mdi-check-circle" aria-hidden="true"></i> Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
