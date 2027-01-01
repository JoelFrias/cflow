<!-- views/modules/goals.php -->

<!-- ============================================ -->
<!-- MÓDULO DE METAS — DISEÑO LIMPIO              -->
<!-- ============================================ -->
<div id="goals-module">

    <!-- ── Barra superior ── -->
    <div class="cf-bar">
        <div class="cf-bar-stats">
            <div class="cf-stat is-wide"><small><i class="fas fa-piggy-bank" aria-hidden="true"></i> Ahorrado</small><b class="is-ok" id="goal-st-saved">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-bullseye" aria-hidden="true"></i> Metas</small><b id="goal-st-total">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-circle-check" aria-hidden="true"></i> Completadas</small><b id="goal-st-done">—</b></div>
        </div>
        <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#createGoalModal"><i class="fas fa-plus" aria-hidden="true"></i> Nueva meta</button>
    </div>

    <div class="cf-section-label">Mis metas</div>

    <!-- ── Grid de metas ── -->
    <div id="goals-list" data-paginate="8" data-paginate-items=".gl-grid > *">
        <div class="cf-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div>Cargando metas…</div>
    </div>

</div>

<!-- ============================================ -->
<!-- MODAL: CREAR META                            -->
<!-- ============================================ -->
<div class="modal fade" id="createGoalModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Nueva Meta de Ahorro</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="gl-form-label" for="goal-name">Nombre</label>
                    <input type="text" id="goal-name" maxlength="150" class="form-control gl-form-control"
                           placeholder="Ej: Vacaciones, Laptop nueva, Fondo de emergencia">
                </div>
                <div class="mb-3">
                    <label class="gl-form-label" for="goal-target">Monto objetivo (RD$)</label>
                    <input type="number" step="0.01" id="goal-target" class="form-control gl-form-control" placeholder="0.00">
                </div>
                <div class="mb-1">
                    <label class="gl-form-label" for="goal-deadline">Fecha límite</label>
                    <input type="date" id="goal-deadline" class="form-control gl-form-control">
                </div>
                <div class="gl-info-note" style="margin-top:14px">
                    Puedes agregar abonos desde el botón <strong>Abonar</strong> en cada tarjeta.
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="gl-btn-save" id="btn-add-goal">
                    <span id="btn-goal-text">Crear Meta</span>
                    <span id="btn-goal-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: AGREGAR ABONO                         -->
<!-- ============================================ -->
<div class="modal fade" id="addContributionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <div>
                    <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Abonar a meta</h2>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px" id="contribution-goal-name">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="contribution-goal-id">
                <div class="mb-3">
                    <label class="gl-form-label" for="contribution-amount">Monto (RD$)</label>
                    <input type="number" step="0.01" id="contribution-amount" class="form-control gl-form-control" placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="gl-form-label" for="contribution-account">Descontar de la cuenta <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <select id="contribution-account" class="form-control gl-form-control">
                        <option value="">No descontar (solo registrar el ahorro)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="gl-form-label" for="contribution-date">Fecha</label>
                    <input type="date" id="contribution-date" class="form-control gl-form-control">
                </div>
                <div class="mb-1">
                    <label class="gl-form-label" for="contribution-notes">Notas <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <textarea id="contribution-notes" maxlength="255" class="form-control gl-form-control" rows="2"
                              placeholder="Ej: Ahorro del mes, Bono extra…"></textarea>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="gl-btn-save gl-btn-save-green" id="btn-add-contribution">
                    <span id="btn-contribution-text">Registrar Abono</span>
                    <span id="btn-contribution-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: HISTORIAL DE ABONOS                   -->
<!-- ============================================ -->
<div class="modal fade" id="historyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <div>
                    <h2 class="modal-title h5" style="font-size:16px;font-weight:500" id="history-goal-name">Historial</h2>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Abonos registrados</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">

                <!-- Resumen del historial -->
                <div id="history-summary" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Total ahorrado</div>
                        <div class="gl-sum-val" style="color:var(--cf-income)" id="hist-total">—</div>
                    </div>
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Abonos</div>
                        <div class="gl-sum-val" style="color:var(--cf-ink-2)" id="hist-count">—</div>
                    </div>
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Promedio</div>
                        <div class="gl-sum-val" style="color:var(--cf-transfer)" id="hist-avg">—</div>
                    </div>
                </div>

                <!-- Hint móvil -->
                <div class="gl-swipe-hint" id="histSwipeHint" style="display:none">
                    Desliza cada fila → para ver notas
                </div>

                <div id="history-content">
                    <div class="gl-loading">
                        <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
                        <span>Cargando historial…</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- ESTILOS                                      -->
<!-- ============================================ -->

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="<?= asset('assets/js/modules/goals.js') ?>"></script>