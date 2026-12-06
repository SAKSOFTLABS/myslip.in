<?php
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
.ov-sidebar { max-height: 620px; overflow-y: auto; }
.ov-mod-btn {
    border: none; background: transparent; text-align: left; width: 100%;
    padding: 10px 14px; border-radius: 8px; transition: all 0.15s ease;
    display: flex; align-items: center; justify-content: space-between;
    font-size: 0.85rem; color: #334155;
}
.ov-mod-btn:hover { background: #f1f5f9; }
.ov-mod-btn.active { background: rgba(37, 99, 235, 0.1); color: #1d4ed8; font-weight: 600; }
.ov-row {
    border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 14px;
    transition: all 0.15s ease; background: #fff;
}
.ov-row[data-state="inherited"] { border-left: 4px solid #3b82f6; background: #f8fafc; }
.ov-row[data-state="explicit_allow"] { border-left: 4px solid #16a34a; background: #f0fdf4; }
.ov-row[data-state="explicit_deny"] { border-left: 4px solid #dc2626; background: #fef2f2; }
.ov-row[data-state="not_assigned"] { border-left: 4px solid #cbd5e1; background: #ffffff; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-sliders text-primary me-2"></i>Individual Permission Overrides</h4>
        <p class="text-muted small mb-0">
            Customize permissions for <strong><?= e($member['full_name']) ?></strong> (<?= e($member['email']) ?>) without modifying their assigned roles.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/settings/users/edit/' . $member['user_id']) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-pencil-square me-1"></i> Edit Profile &amp; Roles
        </a>
        <a href="<?= url('/settings/users') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Users
        </a>
    </div>
</div>

<!-- User Role & Legend Summary Bar -->
<div class="card-custom mb-4">
    <div class="card-body py-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-5">
                <div class="small text-muted mb-1">Assigned Role(s)</div>
                <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($assignedRoleNames as $rn): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= e($rn) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="col-md-7">
                <div class="small text-muted mb-1">Permission State Legend</div>
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-diagram-3 me-1"></i>Inherited from Role (<span id="countInherited">0</span>)</span>
                    <span class="badge bg-success text-white"><i class="bi bi-check-circle-fill me-1"></i>Explicitly Allowed (<span id="countAllow">0</span>)</span>
                    <span class="badge bg-danger text-white"><i class="bi bi-slash-circle-fill me-1"></i>Explicitly Denied (<span id="countDeny">0</span>)</span>
                    <span class="badge bg-light text-secondary border"><i class="bi bi-dash-circle me-1"></i>Not Assigned (<span id="countNotAssigned">0</span>)</span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($isTargetOwner): ?>
<div class="alert alert-warning small d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-lock-fill fs-5"></i>
    <div><strong>Primary Company Admin Protection:</strong> The primary company owner always retains full access across all modules and cannot have individual deny overrides applied.</div>
</div>
<?php endif; ?>

<form id="userOverridesForm" action="<?= url('/settings/users/permissions/' . $member['user_id']) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="card-custom">
        <div class="card-header bg-white py-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" id="ovSearchInput" class="form-control" placeholder="Search permissions...">
                        <button type="button" class="btn btn-outline-secondary d-none" id="clearOvSearch"><i class="bi bi-x"></i></button>
                    </div>
                </div>
                <div class="col-md-7 d-flex flex-wrap justify-content-md-end gap-2">
                    <button type="button" class="btn btn-sm btn-light border" id="btnOvExpandAll"><i class="bi bi-arrows-expand me-1"></i>Expand All</button>
                    <button type="button" class="btn btn-sm btn-light border" id="btnOvFocus"><i class="bi bi-arrows-collapse me-1"></i>Focus Module</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnFilterOverridesOnly"><i class="bi bi-funnel me-1"></i>Overrides Only</button>
                    <?php if (!$isTargetOwner): ?>
                    <button type="submit" form="resetOverridesForm" class="btn btn-sm btn-outline-warning">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset All to Role Defaults
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="row g-0">
                <!-- Left Panel: Modules -->
                <div class="col-lg-3 border-end bg-light bg-opacity-50 p-3 ov-sidebar">
                    <div class="text-uppercase text-muted fw-bold mb-2 px-2" style="font-size: 0.72rem; letter-spacing: 0.05em;">Modules</div>
                    <div class="d-flex flex-column gap-1">
                        <?php $firstMod = true; foreach ($permissionGroups as $modKey => $group):
                            $icon = $moduleIcons[$modKey] ?? 'bi-grid';
                        ?>
                        <button type="button" class="ov-mod-btn <?= $firstMod ? 'active' : '' ?>" data-module="<?= e($modKey) ?>">
                            <span class="d-flex align-items-center gap-2 text-truncate">
                                <i class="bi <?= $icon ?>"></i>
                                <span class="text-truncate"><?= e($group['label']) ?></span>
                            </span>
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary" data-ov-mod-badge="<?= e($modKey) ?>">0/<?= count($group['permissions']) ?></span>
                        </button>
                        <?php $firstMod = false; endforeach; ?>
                    </div>
                </div>

                <!-- Main Panel: Permissions with 3-state selector -->
                <div class="col-lg-9 p-4" style="max-height: 620px; overflow-y: auto;">
                    <?php $firstMod = true; foreach ($permissionGroups as $modKey => $group):
                        $icon = $moduleIcons[$modKey] ?? 'bi-grid';
                    ?>
                    <div class="ov-mod-section mb-4 <?= $firstMod ? '' : 'd-none' ?>" data-ov-section="<?= e($modKey) ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                            <h6 class="fw-bold mb-0 d-flex align-items-center gap-2">
                                <i class="bi <?= $icon ?> text-primary"></i>
                                <span><?= e($group['label']) ?></span>
                            </h6>
                            <?php if (!$isTargetOwner): ?>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary btn-mod-bulk" data-module="<?= e($modKey) ?>" data-effect="inherit">Inherit All</button>
                                <button type="button" class="btn btn-outline-success btn-mod-bulk" data-module="<?= e($modKey) ?>" data-effect="allow">Allow All</button>
                                <button type="button" class="btn btn-outline-danger btn-mod-bulk" data-module="<?= e($modKey) ?>" data-effect="deny">Deny All</button>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($group['permissions'] as $perm):
                                $pid = (int)$perm['id'];
                                $b = $breakdown[$pid] ?? ['inherited' => false, 'override' => null, 'effective' => false, 'state' => 'not_assigned'];
                                $currentVal = $b['override'] ?: 'inherit';
                                $isSens = !empty($perm['is_sensitive']);
                                $pkey = $perm['perm_key'] ?: ($perm['module'] . '.' . $perm['action']);
                                $cannotAllow = !$isPrimaryOrSuper && !isset($actorPerms[$pkey]);
                                $searchBlob = strtolower($group['label'] . ' ' . $perm['display_name'] . ' ' . $perm['description'] . ' ' . $pkey);
                            ?>
                            <div class="ov-row d-flex flex-wrap justify-content-between align-items-center gap-2"
                                 data-module="<?= e($modKey) ?>"
                                 data-inherited="<?= $b['inherited'] ? '1' : '0' ?>"
                                 data-state="<?= e($b['state']) ?>"
                                 data-sensitive="<?= $isSens ? '1' : '0' ?>"
                                 data-initial="<?= e($currentVal) ?>"
                                 data-search="<?= e($searchBlob) ?>">
                                <div class="flex-grow-1" style="min-width: 240px;">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="fw-semibold small text-dark"><?= e($perm['display_name'] ?: ucfirst($perm['action'])) ?></span>
                                        <span class="ov-state-badge badge"></span>
                                        <?php if ($isSens): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">Sensitive</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.76rem;"><?= e($perm['description']) ?> <code class="ms-1"><?= e($pkey) ?></code></div>
                                </div>

                                <div class="btn-group btn-group-sm" role="group">
                                    <input type="radio" class="btn-check ov-radio" name="overrides[<?= $pid ?>]" id="ov_inh_<?= $pid ?>" value="inherit"
                                           <?= $currentVal === 'inherit' ? 'checked' : '' ?> <?= $isTargetOwner ? 'disabled' : '' ?>>
                                    <label class="btn btn-outline-secondary" for="ov_inh_<?= $pid ?>">
                                        Inherit <?= $b['inherited'] ? '(✓)' : '(—)' ?>
                                    </label>

                                    <input type="radio" class="btn-check ov-radio" name="overrides[<?= $pid ?>]" id="ov_alw_<?= $pid ?>" value="allow"
                                           <?= $currentVal === 'allow' ? 'checked' : '' ?> <?= ($isTargetOwner || $cannotAllow) ? 'disabled' : '' ?>>
                                    <label class="btn btn-outline-success" for="ov_alw_<?= $pid ?>">Allow</label>

                                    <input type="radio" class="btn-check ov-radio" name="overrides[<?= $pid ?>]" id="ov_dny_<?= $pid ?>" value="deny"
                                           <?= $currentVal === 'deny' ? 'checked' : '' ?> <?= $isTargetOwner ? 'disabled' : '' ?>>
                                    <label class="btn btn-outline-danger" for="ov_dny_<?= $pid ?>">Deny</label>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php $firstMod = false; endforeach; ?>

                    <div id="ovEmptyMsg" class="text-center py-5 text-muted d-none">
                        <i class="bi bi-funnel fs-2 d-block mb-2 opacity-50"></i>
                        No permissions match the current filter.
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$isTargetOwner): ?>
        <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
            <div class="small text-muted">
                <i class="bi bi-info-circle text-primary me-1"></i> Explicit <strong>Deny</strong> always overrides role permissions. Explicit <strong>Allow</strong> grants permission even if not in any assigned role.
            </div>
            <div class="d-flex gap-2">
                <a href="<?= url('/settings/users') ?>" class="btn btn-light border btn-sm px-3">Cancel</a>
                <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm">
                    <i class="bi bi-check2-circle me-1"></i> Save User Overrides
                </button>
            </div>
        </div>
        <?php endif; ?>
    </div>
</form>

<?php if (!$isTargetOwner): ?>
<form id="resetOverridesForm" action="<?= url('/settings/users/permissions/' . $member['user_id'] . '/reset') ?>" method="POST"
      onsubmit="return confirm('Reset ALL individual permission overrides for <?= e($member['full_name']) ?> and return strictly to role-based permissions?');">
    <?= csrf_field() ?>
</form>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const rows = document.querySelectorAll('.ov-row');
    const sections = document.querySelectorAll('.ov-mod-section');
    const modBtns = document.querySelectorAll('.ov-mod-btn');
    const searchInput = document.getElementById('ovSearchInput');
    const clearBtn = document.getElementById('clearOvSearch');
    const emptyMsg = document.getElementById('ovEmptyMsg');
    let activeMod = modBtns[0] ? modBtns[0].dataset.module : null;
    let expandAll = false;
    let overridesOnly = false;

    const badgeConfig = {
        inherited: ['bg-primary-subtle text-primary border border-primary-subtle', 'Inherited from Role'],
        explicit_allow: ['bg-success text-white', 'Explicitly Allowed'],
        explicit_deny: ['bg-danger text-white', 'Explicitly Denied'],
        not_assigned: ['bg-light text-secondary border', 'Not Assigned']
    };

    function computeRowState(row) {
        const checked = row.querySelector('.ov-radio:checked');
        const val = checked ? checked.value : 'inherit';
        const inh = row.dataset.inherited === '1';
        if (val === 'allow') return 'explicit_allow';
        if (val === 'deny') return 'explicit_deny';
        return inh ? 'inherited' : 'not_assigned';
    }

    function refreshAll() {
        let cInh = 0, cAlw = 0, cDny = 0, cNot = 0;
        const modEff = {}, modTot = {}, modOv = {};

        rows.forEach(row => {
            const mod = row.dataset.module;
            const st = computeRowState(row);
            row.dataset.state = st;
            modTot[mod] = (modTot[mod] || 0) + 1;

            if (st === 'inherited') { cInh++; modEff[mod] = (modEff[mod] || 0) + 1; }
            else if (st === 'explicit_allow') { cAlw++; modEff[mod] = (modEff[mod] || 0) + 1; modOv[mod] = (modOv[mod] || 0) + 1; }
            else if (st === 'explicit_deny') { cDny++; modOv[mod] = (modOv[mod] || 0) + 1; }
            else { cNot++; }

            const badge = row.querySelector('.ov-state-badge');
            if (badge) {
                const [cls, txt] = badgeConfig[st];
                badge.className = 'ov-state-badge badge ' + cls;
                badge.style.fontSize = '0.67rem';
                badge.textContent = txt;
            }
        });

        document.getElementById('countInherited').textContent = cInh;
        document.getElementById('countAllow').textContent = cAlw;
        document.getElementById('countDeny').textContent = cDny;
        document.getElementById('countNotAssigned').textContent = cNot;

        document.querySelectorAll('[data-ov-mod-badge]').forEach(b => {
            const mod = b.dataset.ovModBadge;
            const eff = modEff[mod] || 0;
            const tot = modTot[mod] || 0;
            const ov = modOv[mod] || 0;
            b.textContent = eff + '/' + tot + (ov > 0 ? ' *' : '');
            b.className = 'badge rounded-pill ' + (ov > 0 ? 'bg-warning text-dark' : (eff > 0 ? 'bg-primary text-white' : 'bg-secondary-subtle text-secondary'));
        });
    }

    function applyVisibility() {
        const q = searchInput.value.trim().toLowerCase();
        clearBtn.classList.toggle('d-none', q === '');
        const filtering = (q !== '' || overridesOnly);

        let anyVisible = false;
        sections.forEach(sec => {
            const mod = sec.dataset.ovSection;
            let secVisible = false;
            sec.querySelectorAll('.ov-row').forEach(row => {
                const matchText = (q === '' || row.dataset.search.includes(q));
                const st = row.dataset.state;
                const matchOv = (!overridesOnly || st === 'explicit_allow' || st === 'explicit_deny');
                const show = matchText && matchOv && (filtering || expandAll || mod === activeMod);
                row.classList.toggle('d-none', !show);
                if (show) { secVisible = true; anyVisible = true; }
            });
            sec.classList.toggle('d-none', !secVisible);
        });
        emptyMsg.classList.toggle('d-none', anyVisible);
    }

    modBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            activeMod = this.dataset.module;
            expandAll = false;
            overridesOnly = false;
            document.getElementById('btnFilterOverridesOnly').classList.remove('active', 'btn-secondary', 'text-white');
            modBtns.forEach(b => b.classList.toggle('active', b === this));
            applyVisibility();
        });
    });

    document.getElementById('btnOvExpandAll')?.addEventListener('click', () => {
        expandAll = true;
        modBtns.forEach(b => b.classList.remove('active'));
        applyVisibility();
    });

    document.getElementById('btnOvFocus')?.addEventListener('click', () => {
        expandAll = false;
        modBtns.forEach(b => b.classList.toggle('active', b.dataset.module === activeMod));
        applyVisibility();
    });

    document.getElementById('btnFilterOverridesOnly')?.addEventListener('click', function() {
        overridesOnly = !overridesOnly;
        this.classList.toggle('active', overridesOnly);
        applyVisibility();
    });

    document.querySelectorAll('.btn-mod-bulk').forEach(btn => {
        btn.addEventListener('click', function() {
            const mod = this.dataset.module;
            const eff = this.dataset.effect;
            rows.forEach(row => {
                if (row.dataset.module !== mod) return;
                const radio = row.querySelector(`.ov-radio[value="${eff}"]`);
                if (radio && !radio.disabled) radio.checked = true;
            });
            refreshAll();
        });
    });

    document.querySelectorAll('.ov-radio').forEach(r => r.addEventListener('change', refreshAll));
    searchInput.addEventListener('input', applyVisibility);
    clearBtn.addEventListener('click', () => { searchInput.value = ''; applyVisibility(); });

    document.getElementById('userOverridesForm')?.addEventListener('submit', function(e) {
        let sensChanged = 0;
        rows.forEach(row => {
            if (row.dataset.sensitive === '1') {
                const cur = row.querySelector('.ov-radio:checked')?.value || 'inherit';
                if (cur !== row.dataset.initial) sensChanged++;
            }
        });
        if (sensChanged > 0) {
            if (!confirm(`You are modifying ${sensChanged} sensitive permission override(s) for this user. Confirm saving?`)) {
                e.preventDefault();
            }
        }
    });

    refreshAll();
    applyVisibility();
});
</script>
