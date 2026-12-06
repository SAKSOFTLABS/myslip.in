<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-people-fill text-primary me-2"></i>Team &amp; User Management</h4>
        <p class="text-muted small mb-0">Manage multi-user accounts, assign roles, configure individual permission overrides, and monitor sessions.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($maxUsers > 0):
            $seatPct = min(100, round(($activeUserCount / $maxUsers) * 100));
            $seatColor = ($activeUserCount >= $maxUsers) ? 'danger' : 'primary';
        ?>
        <div class="bg-white border rounded-3 px-3 py-1 d-flex align-items-center gap-2 small">
            <i class="bi bi-person-check text-<?= $seatColor ?>"></i>
            <span>Seats: <strong class="text-<?= $seatColor ?>"><?= (int)$activeUserCount ?> / <?= (int)$maxUsers ?></strong></span>
            <span class="text-muted d-none d-sm-inline">(<?= e($planName) ?>)</span>
            <?php if ($activeUserCount >= $maxUsers && can('settings.manage_subscription')): ?>
                <a href="<?= url('/subscription/plans') ?>" class="badge bg-warning text-dark text-decoration-none">Upgrade</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (can_any(['users.manage_roles', 'users.manage'])): ?>
        <a href="<?= url('/settings/roles') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-shield-check me-1"></i> Manage Roles
        </a>
        <?php endif; ?>

        <?php if (can_any(['users.create', 'users.manage'])): ?>
        <a href="<?= url('/settings/users/create') ?>" class="btn btn-primary btn-sm shadow-sm">
            <i class="bi bi-person-plus-fill me-1"></i> Add User
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="card-custom">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Company Team Members (<?= count($users) ?>)</span>
        <div class="input-group input-group-sm" style="max-width: 280px;">
            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
            <input type="text" id="userTableSearch" class="form-control" placeholder="Filter by name, email, role...">
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="teamUsersTable">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">User Identity</th>
                        <th>Assigned Roles</th>
                        <th>Overrides &amp; Limits</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u):
                        $isOwner = !empty($u['is_owner']);
                        $isActive = ($u['membership_status'] === 'active' && $u['user_status'] === 'active');
                        $overrideCount = (int)($u['override_count'] ?? 0);
                        $sessionsCount = (int)($u['active_sessions_count'] ?? 0);
                        $hasLimits = ($u['record_scope'] ?? 'all') === 'own' || $u['max_invoice_amount'] !== null || $u['max_discount_percent'] !== null;
                    ?>
                    <tr class="user-row">
                        <td class="ps-4">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle <?= $isOwner ? 'bg-warning text-dark' : 'bg-primary-subtle text-primary' ?> d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 36px; height: 36px; font-size: 0.85rem;">
                                    <?= strtoupper(substr($u['full_name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark d-flex align-items-center gap-1 flex-wrap">
                                        <span><?= e($u['full_name']) ?></span>
                                        <?php if ($isOwner): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">
                                                <i class="bi bi-star-fill me-1"></i>Primary Admin
                                            </span>
                                        <?php endif; ?>
                                        <?php if ((int)$u['id'] === (int)$currentUserId): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis" style="font-size: 0.65rem;">You</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        <?= e($u['email']) ?>
                                        <?php if (!empty($u['username'])): ?>
                                            <span class="ms-1 text-primary">@<?= e($u['username']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($u['mobile'])): ?>
                                            <span class="ms-2"><i class="bi bi-telephone"></i> <?= e($u['mobile']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($u['roles'] as $r): ?>
                                    <span class="badge <?= !empty($r['is_protected']) ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?>">
                                        <?= e($r['role_name']) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <?php if ($overrideCount > 0): ?>
                                    <span class="badge bg-purple text-white" style="background-color: #7c3aed;">
                                        <i class="bi bi-sliders me-1"></i><?= $overrideCount ?> Override<?= $overrideCount > 1 ? 's' : '' ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">Role Default</span>
                                <?php endif; ?>

                                <?php if (($u['record_scope'] ?? 'all') === 'own'): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border" title="Restricted to own created records">Own Records</span>
                                <?php endif; ?>
                                <?php if ($u['max_invoice_amount'] !== null): ?>
                                    <span class="badge bg-light text-dark border" title="Maximum single invoice amount">Max ₹<?= number_format((float)$u['max_invoice_amount'], 0) ?></span>
                                <?php endif; ?>
                                <?php if ($u['max_discount_percent'] !== null): ?>
                                    <span class="badge bg-light text-dark border" title="Maximum line discount">Max <?= number_format((float)$u['max_discount_percent'], 1) ?>% Disc</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($isActive): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle-fill me-1"></i>Active</span>
                            <?php else: ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-slash-circle me-1"></i>Inactive</span>
                            <?php endif; ?>
                            <?php if ($sessionsCount > 0): ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><?= $sessionsCount ?> active session<?= $sessionsCount > 1 ? 's' : '' ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted">
                            <?= !empty($u['last_login_at']) ? formatDateTime($u['last_login_at'], 'd M Y, h:i A') . ' <span class="text-secondary">IST</span>' : '<span class="text-muted fst-italic">Never</span>' ?>
                        </td>
                        <td class="text-end pe-4">
                            <div class="btn-group btn-group-sm">
                                <?php if (can_any(['users.edit', 'users.manage'])): ?>
                                <a href="<?= url('/settings/users/edit/' . $u['id']) ?>" class="btn btn-outline-primary" title="Edit User, Roles & Restrictions">
                                    <i class="bi bi-pencil-square"></i>
                                </a>
                                <?php endif; ?>

                                <?php if (can_any(['users.manage_overrides', 'users.manage'])): ?>
                                <a href="<?= url('/settings/users/permissions/' . $u['id']) ?>" class="btn btn-outline-secondary" title="Individual Permission Overrides">
                                    <i class="bi bi-sliders"></i>
                                </a>
                                <?php endif; ?>

                                <?php if (can_any(['users.view_history', 'users.revoke_sessions', 'users.manage'])): ?>
                                <a href="<?= url('/settings/users/history/' . $u['id']) ?>" class="btn btn-outline-info" title="Login History, Activity & Sessions">
                                    <i class="bi bi-clock-history"></i>
                                </a>
                                <?php endif; ?>

                                <?php if (can_any(['users.reset_password', 'users.manage'])): ?>
                                <button type="button"
                                        class="btn btn-outline-warning btn-reset-pwd"
                                        data-user-id="<?= (int)$u['id'] ?>"
                                        data-user-name="<?= e($u['full_name']) ?>"
                                        title="Reset Password">
                                    <i class="bi bi-key"></i>
                                </button>
                                <?php endif; ?>

                                <?php if (!$isOwner && (int)$u['id'] !== (int)$currentUserId && can_any(['users.deactivate', 'users.manage'])): ?>
                                <form action="<?= url('/settings/users/toggle-status/' . $u['id']) ?>" method="POST" class="d-inline"
                                      onsubmit="return confirm('<?= $isActive ? 'Deactivate' : 'Activate' ?> user &quot;<?= e($u['full_name']) ?>&quot;?<?= $isActive ? ' All active sessions will be signed out immediately.' : '' ?>');">
                                    <?= csrf_field() ?>
                                    <button type="submit"
                                            class="btn <?= $isActive ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                            title="<?= $isActive ? 'Deactivate User' : 'Activate User' ?>">
                                        <i class="bi <?= $isActive ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwdModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="resetPwdForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-key-fill text-warning me-2"></i>Reset User Password</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">Set a new password for <strong id="resetPwdUserName"></strong>. Their existing sessions will be automatically signed out.</p>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password <span class="text-danger">*</span></label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Confirm New Password <span class="text-danger">*</span></label>
                        <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-check2 me-1"></i>Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const search = document.getElementById('userTableSearch');
    if (search) {
        search.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#teamUsersTable tbody tr.user-row').forEach(tr => {
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    }

    const modalEl = document.getElementById('resetPwdModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    document.querySelectorAll('.btn-reset-pwd').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('resetPwdUserName').textContent = this.dataset.userName;
            document.getElementById('resetPwdForm').action = '<?= url('/settings/users/reset-password/') ?>' + this.dataset.userId;
            modal.show();
        });
    });
});
</script>
