<?php
// modules/profile.php
$ajax_url         = 'ajax/profile.php';
$ajax_check_url   = 'ajax/auth.php'; // reutilizamos el check de disponibilidad
?>

<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Mi perfil</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><b id="bar-name" style="font-size:20px">—</b></div>
        </div>
    </div>
</div>

<div class="row" id="profile-module">

    <!-- ── Columna izquierda: info de cuenta ── -->
    <div class="col-md-4 mb-3">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 mb-0"><i class="fas fa-user-circle"></i> Información de la Cuenta</h2>
            </div>
            <div class="card-body text-center" id="profile-info-card">
                <div class="py-4">
                    <div class="spinner-border text-secondary" role="status"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Columna derecha: formularios ── -->
    <div class="col-md-8 mb-3">

        <!-- Editar Perfil -->
        <div class="card mb-3">
            <div class="card-header">
                <h2 class="h6 mb-0"><i class="fas fa-edit"></i> Editar Perfil</h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="profile-name">Nombre completo</label>
                        <input type="text" id="profile-name" maxlength="100" class="form-control" placeholder="Cargando...">
                        <div class="field-feedback" id="fb-name"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile-username">Nombre de usuario</label>
                        <input type="text" id="profile-username" class="form-control" placeholder="Cargando..." minlength="3" maxlength="20" pattern="[A-Za-z0-9_.\-]{3,20}"
                               oninput="ProfileModule.checkProfileField('username')"
                               autocomplete="off" spellcheck="false">
                        <div class="field-feedback" id="fb-username"></div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="profile-email">Email</label>
                        <input type="email" id="profile-email" class="form-control" placeholder="Cargando..." maxlength="150" autocomplete="email" autocapitalize="off"
                               oninput="ProfileModule.checkProfileField('email')">
                        <div class="field-feedback" id="fb-email"></div>
                    </div>
                    <div class="col-md-12">
                        <button type="button" class="btn btn-primary" id="btn-update-profile"
                                onclick="ProfileModule.updateProfile()">
                            <i class="fas fa-save"></i> Actualizar Perfil
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cambiar Contraseña -->
        <div class="card">
            <div class="card-header">
                <h2 class="h6 mb-0"><i class="fas fa-key"></i> Cambiar Contraseña</h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label" for="current-password">Contraseña actual</label>
                        <input type="password" id="current-password" class="form-control" autocomplete="current-password" maxlength="1024">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="new-password">Nueva contraseña</label>
                        <input type="password" id="new-password" class="form-control" autocomplete="new-password" maxlength="1024"
                               oninput="ProfileModule.evalNewPassword()">
                        <!-- Barra de fuerza -->
                        <div class="strength-bar mt-1">
                            <div class="strength-seg" id="pseg1"></div>
                            <div class="strength-seg" id="pseg2"></div>
                            <div class="strength-seg" id="pseg3"></div>
                            <div class="strength-seg" id="pseg4"></div>
                        </div>
                        <div class="field-feedback" id="fb-new-password"></div>
                        <div class="form-text" style="font-size:11px">Mínimo 8 caracteres, con letras y números.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="confirm-password">Confirmar nueva contraseña</label>
                        <input type="password" id="confirm-password" class="form-control" autocomplete="new-password" maxlength="1024"
                               oninput="ProfileModule.evalConfirmPassword()">
                        <div class="field-feedback" id="fb-confirm-password"></div>
                    </div>
                    <div class="col-md-12">
                        <button type="button" class="btn btn-primary" id="btn-change-password"
                                onclick="ProfileModule.changePassword()">
                            <i class="fas fa-key"></i> Cambiar Contraseña
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Eliminar mi cuenta de CFlow (derecho de supresión; ver lib/user_deletion.php) -->
        <div class="card mt-3 profile-danger" id="delete-account-card">
            <div class="card-header">
                <h2 class="h6 mb-0 text-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Eliminar mi cuenta de CFlow</h2>
            </div>
            <div class="card-body">
                <p class="mb-2">Borra <strong>para siempre</strong> tu usuario y todo lo que registraste: cuentas, tarjetas, transacciones, presupuestos, metas, deudas, recordatorios y categorías. No guardamos ninguna copia: es como si nunca te hubieras registrado, y <strong>no se puede deshacer</strong>.</p>
                <p class="form-text mb-3">No es lo mismo que eliminar una cuenta bancaria (eso se hace en el módulo Cuentas). Si quieres conservar tus datos, descárgalos antes de seguir.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-secondary" href="ajax/export.php"><i class="fas fa-file-csv" aria-hidden="true"></i> Descargar mis movimientos (CSV)</a>
                    <button type="button" class="btn btn-outline-danger" id="btn-delete-my-account" onclick="ProfileModule.deleteMyAccount()">
                        <i class="fas fa-trash" aria-hidden="true"></i> Eliminar mi cuenta de CFlow…
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>


<script src="<?= asset('assets/js/modules/profile.js') ?>"></script>