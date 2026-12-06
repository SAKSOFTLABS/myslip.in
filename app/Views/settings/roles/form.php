<?php
$isEdit = !empty($role);
$actionUrl = $isEdit ? url('/settings/roles/update/' . $role['id']) : url('/settings/roles/store');
$selectedMap = array_flip(array_map('intval', $selectedPermissionIds ?? []));
$moduleIcons = [
    'dashboard' => 'bi-speedometer2',
    'sales' => 'bi-file-earmark-text',
    'purchases' => 'bi-bag-check',
    'returns' => 'bi-arrow-return-left',
    'items' => 'bi-box-seam',
    'customers' => 'bi-people',
    'vendors' => 'bi-truck',
    'accounts' => 'bi-journal-bookmark',
    'receipts' => 'bi-cash-stack',
    'payments' => 'bi-credit-card-2-back',
    'journals' => 'bi-journal-check',
    'reports' => 'bi-bar-chart-line',
    'gst_reports' => 'bi-shield-check',
    'settings' => 'bi-gear',
    'users' => 'bi-person-lock',
    'backup' => 'bi-cloud-arrow-down',
];
?>
<style>
.perm-sidebar {
    max-height: 620px;
    overflow-y: auto;
}
.perm-module-btn {
    border: none;
    background: transparent;
    text-align: left;
    width: 100%;
    padding: 10px 14px;
    border-radius: 8px;
    transition: all 0.15s ease;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.86rem;
    color: #334155;
}
.perm-module-btn:hover {
    background: #f1f5f9;
}
.perm-module-btn.active {
    background: rgba(37, 99, 235, 0.1);
    color: #1d4ed8;
    font-weight: 600;
}
.perm-item-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px 14px;
    transition: all 0.15s ease;
    background: #fff;
}
.perm-item-card:hover {
    border-color: #cbd5e1;
    background: #f8fafc;
}
.perm-item-card.is-checked {
    border-color: #93c5fd;
    background: #eff6ff;
}
.perm-item-card.is-sensitive.is-checked {
    border-color: #fcd34d;
    background: #fffbeb;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-sliders text-primary me-2"></i>
            <?= $isEdit ? ($isReadOnly ? 'View Protected Role: ' : 'Configure Role: ') . e($role['role_name']) : 'Create Custom Role' ?>
        </h4>
        <p class="text-muted small mb-0">Dynamically select module permissions. Changes take effect immediately across assigned users.</p>
    </div>
    <a href="<?= url('/settings/roles') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Roles
    </a>
</div>

<?php if ($isReadOnly): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 small mb-3">
    <i class="bi bi-lock-fill fs-5"></i>
    <div><strong>Protected System Role:</strong> Company Admin automatically grants full access to all current and future permissions and cannot be restricted. To create a custom admin-like role, duplicate this role from the Roles list.</div>
</div>
<?php endif; ?>

<form id="rolePermissionForm" action="<?= $actionUrl ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Role Metadata Card -->
    <div class="card-custom mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold small">Role Name <span class="text-danger">*</span></label>
                    <input type="text" name="role_name" class="form-control" maxlength="50"
                           value="<?= e($role['role_name'] ?? '') ?>"
                           placeholder="e.g., Senior Billing Executive"
                           <?= $isReadOnly ? 'readonly' : 'required' ?>>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold small">Description</label>
                    <input type="text" name="description" class="form-control" maxlength="255"
                           value="<?= e($role['description'] ?? '') ?>"
                           placeholder="Brief summary of responsibilities for this role"
                           <?= $isReadOnly ? 'readonly' : '' ?>>
                </div>
                <div class="col-md-3 text-md-end">
                    <div class="small text-muted mb-1">Selected Permissions</div>
                    <span class="badge bg-primary fs-6 px-3 py-2" id="totalSelectedBadge">0</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Two-Pane Dynamic Permission Configurator -->
    <div class="card-custom">
        <div class="card-header bg-white py-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" id="permSearchInput" class="form-control" placeholder="Search permissions by name, module, or description...">
                        <button type="button" class="btn btn-outline-secondary d-none" id="clearPermSearch"><i class="bi bi-x"></i></button>
                    </div>
                </div>
                <div class="col-md-7 d-flex flex-wrap justify-content-md-end gap-2">
                    <button type="button" class="btn btn-sm btn-light border" id="btnShowAllModules">
                        <i class="bi bi-arrows-expand me-1"></i> Expand All
                    </button>
                    <button type="button" class="btn btn-sm btn-light border" id="btnCollapseModules">
                        <i class="bi bi-arrows-collapse me-1"></i> Focus Module
                    </button>
                    <?php if (!$isReadOnly): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnSelectAllGlobal">
                        <i class="bi bi-check2-all me-1"></i> Select All
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearAllGlobal">
                        <i class="bi bi-x-circle me-1"></i> Clear All
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning" id="btnResetOriginal">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="row g-0">
                <!-- Left Panel: Dynamic Module List -->
                <div class="col-lg-3 border-end bg-light bg-opacity-50 p-3 perm-sidebar">
                    <div class="text-uppercase text-muted fw-bold mb-2 px-2" style="font-size: 0.72rem; letter-spacing: 0.05em;">Application Modules</div>
                    <div class="d-flex flex-column gap-1" id="moduleNavList">
                        <?php $firstMod = true; foreach ($permissionGroups as $modKey => $group):
                            $icon = $moduleIcons[$modKey] ?? 'bi-grid';
                            $totalInMod = count($group['permissions']);
                        ?>
                        <button type="button"
                                class="perm-module-btn <?= $firstMod ? 'active' : '' ?>"
                                data-module="<?= e($modKey) ?>">
                            <span class="d-flex align-items-center gap-2 text-truncate">
                                <i class="bi <?= $icon ?>"></i>
                                <span class="text-truncate"><?= e($group['label']) ?></span>
                            </span>
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary mod-counter" data-module-counter="<?= e($modKey) ?>">
                                0/<?= $totalInMod ?>
                            </span>
                        </button>
                        <?php $firstMod = false; endforeach; ?>
                    </div>
                </div>

                <!-- Main Panel: Module Permission Groups -->
                <div class="col-lg-9 p-4" style="max-height: 620px; overflow-y: auto;" id="permMainPanel">
                    <?php $firstMod = true; foreach ($permissionGroups as $modKey => $group):
                        $icon = $moduleIcons[$modKey] ?? 'bi-grid';
                    ?>
                    <div class="perm-module-section mb-4 <?= $firstMod ? '' : 'd-none' ?>" data-module-section="<?= e($modKey) ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                            <h6 class="fw-bold mb-0 d-flex align-items-center gap-2 text-dark">
                                <i class="bi <?= $icon ?> text-primary"></i>
                                <span><?= e($group['label']) ?></span>
                                <span class="badge bg-light text-muted border fw-normal small"><?= count($group['permissions']) ?> permissions</span>
                            </h6>
                            <?php if (!$isReadOnly): ?>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-xs btn-outline-primary py-1 px-2 small btn-select-module" data-module="<?= e($modKey) ?>">
                                    <i class="bi bi-check-all me-1"></i>Select Module
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-1 px-2 small btn-clear-module" data-module="<?= e($modKey) ?>">
                                    Clear Module
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="row g-2">
                            <?php foreach ($group['permissions'] as $perm):
                                $pid = (int)$perm['id'];
                                $checked = $isReadOnly || isset($selectedMap[$pid]);
                                $isSens = !empty($perm['is_sensitive']);
                                $pkey = $perm['perm_key'] ?: ($perm['module'] . '.' . $perm['action']);
                                $disabledByEscalation = !$isPrimaryOrSuper && !isset($actorPerms[$pkey]);
                                $disabled = $isReadOnly || $disabledByEscalation;
                                $searchBlob = strtolower($group['label'] . ' ' . $perm['display_name'] . ' ' . $perm['description'] . ' ' . $pkey);
                            ?>
                            <div class="col-md-6 perm-card-wrapper" data-search="<?= e($searchBlob) ?>">
                                <label class="perm-item-card d-flex align-items-start gap-2 w-100 <?= $checked ? 'is-checked' : '' ?> <?= $isSens ? 'is-sensitive' : '' ?> <?= $disabled ? 'opacity-75' : '' ?>" style="cursor: <?= $disabled ? 'not-allowed' : 'pointer' ?>;">
                                    <input type="checkbox"
                                           class="form-check-input mt-1 perm-checkbox"
                                           name="permissions[]"
                                           value="<?= $pid ?>"
                                           data-module="<?= e($modKey) ?>"
                                           data-sensitive="<?= $isSens ? '1' : '0' ?>"
                                           data-initial="<?= $checked ? '1' : '0' ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           <?= $disabled ? 'disabled' : '' ?>>
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-center justify-content-between gap-1">
                                            <span class="fw-semibold small text-dark"><?= e($perm['display_name'] ?: ucfirst($perm['action'])) ?></span>
                                            <?php if ($isSens): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;" title="Sensitive permission">
                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Sensitive
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.76rem;"><?= e($perm['description']) ?></div>
                                        <code class="text-secondary" style="font-size: 0.68rem;"><?= e($pkey) ?></code>
                                    </div>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php $firstMod = false; endforeach; ?>

                    <div id="permEmptySearch" class="text-center py-5 text-muted d-none">
                        <i class="bi bi-search fs-2 d-block mb-2 opacity-50"></i>
                        No permissions matched your search query.
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$isReadOnly): ?>
        <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
            <div class="small text-muted">
                <i class="bi bi-shield-lock text-warning me-1"></i> Sensitive permissions require confirmation before saving.
            </div>
            <div class="d-flex gap-2">
                <a href="<?= url('/settings/roles') ?>" class="btn btn-light border btn-sm px-3">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm" id="btnSaveRole">
                    <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Save Role Permissions' : 'Create Custom Role' ?>
                </button>
            </div>
        </div>
        <?php endif; ?>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sections = document.querySelectorAll('.perm-module-section');
    const modButtons = document.querySelectorAll('.perm-module-btn');
    const checkboxes = document.querySelectorAll('.perm-checkbox');
    const searchInput = document.getElementById('permSearchInput');
    const clearSearchBtn = document.getElementById('clearPermSearch');
    const emptySearchEl = document.getElementById('permEmptySearch');
    let expandedAll = false;
    let activeModule = modButtons[0] ? modButtons[0].dataset.module : null;

    function refreshCounters() {
        let grandTotal = 0;
        const perMod = {};
        const perModTotal = {};

        checkboxes.forEach(cb => {
            const mod = cb.dataset.module;
            perModTotal[mod] = (perModTotal[mod] || 0) + 1;
            const card = cb.closest('.perm-item-card');
            if (cb.checked) {
                grandTotal++;
                perMod[mod] = (perMod[mod] || 0) + 1;
                if (card) card.classList.add('is-checked');
            } else {
                if (card) card.classList.remove('is-checked');
            }
        });

        document.getElementById('totalSelectedBadge').textContent = grandTotal + ' / ' + checkboxes.length;
        document.querySelectorAll('[data-module-counter]').forEach(badge => {
            const mod = badge.dataset.moduleCounter;
            const sel = perMod[mod] || 0;
            const tot = perModTotal[mod] || 0;
            badge.textContent = sel + '/' + tot;
            badge.className = 'badge rounded-pill mod-counter ' + (sel > 0 ? 'bg-primary text-white' : 'bg-secondary-subtle text-secondary');
        });
    }

    function showModule(modKey) {
        activeModule = modKey;
        expandedAll = false;
        modButtons.forEach(b => b.classList.toggle('active', b.dataset.module === modKey));
        sections.forEach(s => s.classList.toggle('d-none', s.dataset.moduleSection !== modKey));
    }

    modButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            searchInput.value = '';
            clearSearchBtn.classList.add('d-none');
            document.querySelectorAll('.perm-card-wrapper').forEach(w => w.classList.remove('d-none'));
            emptySearchEl.classList.add('d-none');
            showModule(this.dataset.module);
        });
    });

    document.getElementById('btnShowAllModules')?.addEventListener('click', function() {
        expandedAll = true;
        modButtons.forEach(b => b.classList.remove('active'));
        sections.forEach(s => s.classList.remove('d-none'));
    });

    document.getElementById('btnCollapseModules')?.addEventListener('click', function() {
        if (activeModule) showModule(activeModule);
    });

    document.querySelectorAll('.btn-select-module').forEach(btn => {
        btn.addEventListener('click', function() {
            const mod = this.dataset.module;
            checkboxes.forEach(cb => {
                if (!cb.disabled && cb.dataset.module === mod) cb.checked = true;
            });
            refreshCounters();
        });
    });

    document.querySelectorAll('.btn-clear-module').forEach(btn => {
        btn.addEventListener('click', function() {
            const mod = this.dataset.module;
            checkboxes.forEach(cb => {
                if (!cb.disabled && cb.dataset.module === mod) cb.checked = false;
            });
            refreshCounters();
        });
    });

    document.getElementById('btnSelectAllGlobal')?.addEventListener('click', function() {
        checkboxes.forEach(cb => { if (!cb.disabled) cb.checked = true; });
        refreshCounters();
    });

    document.getElementById('btnClearAllGlobal')?.addEventListener('click', function() {
        checkboxes.forEach(cb => { if (!cb.disabled) cb.checked = false; });
        refreshCounters();
    });

    document.getElementById('btnResetOriginal')?.addEventListener('click', function() {
        checkboxes.forEach(cb => {
            if (!cb.disabled) cb.checked = (cb.dataset.initial === '1');
        });
        refreshCounters();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', refreshCounters));

    function applySearch() {
        const q = searchInput.value.trim().toLowerCase();
        clearSearchBtn.classList.toggle('d-none', q === '');
        if (q === '') {
            document.querySelectorAll('.perm-card-wrapper').forEach(w => w.classList.remove('d-none'));
            emptySearchEl.classList.add('d-none');
            if (!expandedAll && activeModule) showModule(activeModule);
            else sections.forEach(s => s.classList.remove('d-none'));
            return;
        }

        let anyMatch = false;
        sections.forEach(sec => {
            let modHasMatch = false;
            sec.querySelectorAll('.perm-card-wrapper').forEach(card => {
                const match = card.dataset.search.includes(q);
                card.classList.toggle('d-none', !match);
                if (match) { modHasMatch = true; anyMatch = true; }
            });
            sec.classList.toggle('d-none', !modHasMatch);
        });
        emptySearchEl.classList.toggle('d-none', anyMatch);
    }

    searchInput.addEventListener('input', applySearch);
    clearSearchBtn.addEventListener('click', function() {
        searchInput.value = '';
        applySearch();
    });

    // Confirmation before changing sensitive permissions
    document.getElementById('rolePermissionForm')?.addEventListener('submit', function(e) {
        let sensitiveChanged = 0;
        checkboxes.forEach(cb => {
            if (cb.dataset.sensitive === '1') {
                const init = cb.dataset.initial === '1';
                if (cb.checked !== init) sensitiveChanged++;
            }
        });
        if (sensitiveChanged > 0) {
            const ok = confirm(`You have modified ${sensitiveChanged} sensitive permission(s) (such as delete, cancel, profit margin, backup, or user/settings administration). Are you sure you want to save these changes?`);
            if (!ok) e.preventDefault();
        }
    });

    refreshCounters();
});
</script>
