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
                <h6 class="mb-0"><i class="fas fa-user-circle"></i> Información de la Cuenta</h6>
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
                <h6 class="mb-0"><i class="fas fa-edit"></i> Editar Perfil</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Nombre completo</label>
                        <input type="text" id="profile-name" class="form-control" placeholder="Cargando...">
                        <div class="field-feedback" id="fb-name"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Nombre de usuario</label>
                        <input type="text" id="profile-username" class="form-control" placeholder="Cargando..."
                               oninput="ProfileModule.checkProfileField('username')"
                               autocomplete="off" spellcheck="false">
                        <div class="field-feedback" id="fb-username"></div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">Email</label>
                        <input type="email" id="profile-email" class="form-control" placeholder="Cargando..."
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
                <h6 class="mb-0"><i class="fas fa-key"></i> Cambiar Contraseña</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label">Contraseña actual</label>
                        <input type="password" id="current-password" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Nueva contraseña</label>
                        <input type="password" id="new-password" class="form-control"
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
                        <label class="form-label">Confirmar nueva contraseña</label>
                        <input type="password" id="confirm-password" class="form-control"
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

    </div>
</div>

<style>
#profile-module .card { background: var(--cf-surface); border: 1px solid var(--cf-border); border-radius: 10px; }
#profile-module .card-header { background: transparent; border-bottom: 1px solid var(--cf-border); padding: 13px 18px; }
#profile-module .card-header h6 { font-size: 13px; font-weight: 600; }
#profile-module .card-body { padding: 18px; }
#profile-module .form-label { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--cf-muted); margin-bottom: 4px; }

/* ── Feedback de validación ── */
.field-feedback {
    font-size: 11.5px;
    margin-top: 4px;
    min-height: 16px;
}
.field-feedback.err  { color: var(--cf-red-ink); }
.field-feedback.ok   { color: var(--cf-green-ink); }
.field-feedback.info { color: var(--cf-muted); }

.form-control.is-field-ok    { border-color: #16a34a; box-shadow: 0 0 0 .2rem rgba(22,163,74,.15); }
.form-control.is-field-error { border-color: #dc2626; box-shadow: 0 0 0 .2rem rgba(220,38,38,.12); }

/* ── Barra de fuerza ── */
.strength-bar {
    display: flex;
    gap: 4px;
}
.strength-seg {
    flex: 1;
    height: 3px;
    border-radius: 99px;
    background: var(--cf-border);
    transition: background .2s;
}
.strength-seg.s-danger { background: #dc2626; }
.strength-seg.s-warn   { background: #f59e0b; }
.strength-seg.s-ok     { background: #16a34a; }
</style>

<script src="assets/js/modules/profile.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/profile.js') ?>"></script>