<!-- modules/categories.php -->


<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Categorías</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Total</small><b id="cat-sum-total">—</b></div>
            <div class="cf-stat"><small>Ingresos</small><b class="is-ok" id="cat-sum-income">—</b></div>
            <div class="cf-stat"><small>Gastos</small><b class="is-danger" id="cat-sum-expense">—</b></div>
            <div class="cf-stat"><small>Deshabilitadas</small><b class="is-faint" id="cat-sum-disabled">—</b></div>
        </div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#categoryModal"><i class="fas fa-plus"></i> Nueva</button>
</div>

<div class="cf-section-label">Mis categorías</div>

<!-- COLUMNAS -->
<div class="cat-columns">

    <!-- INGRESOS -->
    <div class="cat-column-panel">
        <div class="cat-column-header">
            <span class="cat-column-title">
                <span class="dot dot-income"></span> Ingresos
            </span>
            <span class="cat-count-badge" id="badge-income">—</span>
        </div>
        <div id="list-income">
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item" style="width:70%;"></div>
        </div>
    </div>

    <!-- GASTOS -->
    <div class="cat-column-panel">
        <div class="cat-column-header">
            <span class="cat-column-title">
                <span class="dot dot-expense"></span> Gastos
            </span>
            <span class="cat-count-badge" id="badge-expense">—</span>
        </div>
        <div id="list-expense">
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item" style="width:60%;"></div>
        </div>
    </div>

</div>

<!-- MODAL: NUEVA CATEGORÍA -->
<div class="modal fade" id="categoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-tag"></i> Nueva Categoría</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="cat-name">Nombre</label>
                    <input type="text" id="cat-name" maxlength="100" class="form-control"
                           placeholder="Ej: Alimentación, Salario, Transporte" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="cat-type">Tipo</label>
                    <select id="cat-type" class="form-control" required>
                        <option value="income">Ingreso</option>
                        <option value="expense">Gasto</option>
                    </select>
                </div>
                <div class="mb-3" style="display:none;">
                    <label class="form-label" for="cat-parent">Categoría Padre <span class="text-muted">(opcional)</span></label>
                    <select id="cat-parent" class="form-control">
                        <option value="">Ninguna</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-add-category">
                    <span id="btn-cat-text">Crear</span>
                    <span id="btn-cat-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= asset('assets/js/modules/categories.js') ?>"></script>