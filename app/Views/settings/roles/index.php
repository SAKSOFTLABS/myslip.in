<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-shield-check text-primary me-2"></i>Roles &amp; Permission Templates</h4>
        <p class="text-muted small mb-0">Manage system role templates and create unlimited custom roles for your team.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can_any(['users.view', 'users.manage'])): ?>
        <a href="<?= url('/settings/users') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-people me-1"></i> Team Users
        </a>
        <?php endif; ?>
        <a href="<?= url('/settings/roles/create') ?>" class="btn btn-primary btn-sm shadow-sm">
            <i class="bi bi-plus-lg me-1"></i> Create Custom Role
        </a>
    </div>
</div>

<!-- Info Banner -->
<div class="alert alert-light border d-flex align-items-start gap-2 small mb-4">
    <i class="bi bi-info-circle-fill text-primary mt-1"></i>
    <div>
        <strong>Company-Scoped Customization:</strong> Editing a default template (e.g., <em>Accountant</em> or <em>Billing Staff</em>) automatically creates a customized version for your company without affecting any other account. The <strong>Company Admin</strong> role is protected to prevent accidental lockout.
    </div>
</div>

<!-- Roles Grid / Table -->
<div class="card-custom">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-diagram-3 me-2 text-primary"></i>Configured Roles (<?= count($roles) ?>)</span>
        <span class="badge bg-light text-dark border small">Total Dynamic Permissions: <?= (int)$totalPermissions ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Role Name &amp; Description</th>
                        <th>Type</th>
                        <th class="text-center">Permissions</th>
                        <th class="text-center">Assigned Users</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $role):
                        $isProtected = !empty($role['is_protected']) || (int)$role['id'] === ROLE_COMPANY_ADMIN;
                        $isSystem = !empty($role['is_system']) && $role['company_id'] === null;
                        $isCustomizedTpl = !empty($role['parent_template_id']);
                        $permCount = $isProtected ? (int)$totalPermissions : (int)$role['permissions_count'];
                        $userCount = (int)$role['assigned_users_count'];
                        $pct = $totalPermissions > 0 ? min(100, round(($permCount / $totalPermissions) * 100)) : 0;
                    ?>
                    <tr>
                        <td class="ps-4">
                            <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                <span><?= e($role['role_name']) ?></span>
                                <?php if ($isProtected): ?>
                                    <i class="bi bi-lock-fill text-warning" title="Protected System Role"></i>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small"><?= e($role['description'] ?: 'Custom permission role') ?></div>
                        </td>
                        <td>
                            <?php if ($isProtected): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Protected System</span>
                            <?php elseif ($isSystem): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Default Template</span>
                            <?php elseif ($isCustomizedTpl): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Customized Template</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">Custom Role</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" style="min-width: 150px;">
                            <div class="fw-semibold small mb-1"><?= $permCount ?> / <?= (int)$totalPermissions ?></div>
                            <div class="progress mx-auto" style="height: 5px; max-width: 110px;">
                                <div class="progress-bar <?= $isProtected ? 'bg-warning' : 'bg-primary' ?>" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </td>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-light border rounded-pill px-3 btn-view-role-users"
                                    data-role-id="<?= (int)$role['id'] ?>"
                                    data-role-name="<?= e($role['role_name']) ?>">
                                <i class="bi bi-people me-1 text-primary"></i>
                                <span class="fw-semibold"><?= $userCount ?></span>
                            </button>
                        </td>
                        <td class="text-end pe-4">
                            <div class="d-inline-flex gap-1">
                                <a href="<?= url('/settings/roles/edit/' . $role['id']) ?>"
                                   class="btn btn-sm btn-outline-primary"
                                   title="<?= $isProtected ? 'View Permissions' : 'Edit Permissions' ?>">
                                    <i class="bi <?= $isProtected ? 'bi-eye' : 'bi-sliders' ?> me-1"></i>
                                    <?= $isProtected ? 'View' : 'Configure' ?>
                                </a>

                                <button type="button"
                                        class="btn btn-sm btn-outline-secondary btn-duplicate-role"
                                        data-role-id="<?= (int)$role['id'] ?>"
                                        data-role-name="<?= e($role['role_name']) ?>"
                                        title="Duplicate Role">
                                    <i class="bi bi-copy"></i>
                                </button>

                                <?php if (!$isProtected && !$isSystem && $role['company_id'] !== null): ?>
                                    <form action="<?= url('/settings/roles/delete/' . $role['id']) ?>" method="POST" class="d-inline"
                                          onsubmit="return confirm('Delete custom role &quot;<?= e($role['role_name']) ?>&quot;? This cannot be undone.');">
                                        <?= csrf_field() ?>
                                        <button type="submit"
                                                class="btn btn-sm btn-outline-danger"
                                                <?= $userCount > 0 ? 'disabled title="Reassign users before deleting"' : 'title="Delete Custom Role"' ?>>
                                            <i class="bi bi-trash3"></i>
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

<!-- Duplicate Role Modal -->
<div class="modal fade" id="duplicateRoleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="duplicateRoleForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-copy text-primary me-2"></i>Duplicate Role</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Create a new custom role copying all permissions from <strong id="dupSourceName"></strong>.</p>
                    <label class="form-label small fw-semibold">New Role Name <span class="text-danger">*</span></label>
                    <input type="text" name="new_role_name" id="dupNewRoleName" class="form-control" maxlength="50" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Create Duplicate</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assigned Users Modal -->
<div class="modal fade" id="roleUsersModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-people text-primary me-2"></i>Users Assigned to <span id="modalRoleUsersTitle"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="roleUsersModalBody">
                <div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading users...</div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dupModalEl = document.getElementById('duplicateRoleModal');
    const dupModal = dupModalEl ? new bootstrap.Modal(dupModalEl) : null;

    document.querySelectorAll('.btn-duplicate-role').forEach(btn => {
        btn.addEventListener('click', function() {
            const id = this.dataset.roleId;
            const name = this.dataset.roleName;
            document.getElementById('dupSourceName').textContent = name;
            document.getElementById('dupNewRoleName').value = name + ' (Copy)';
            document.getElementById('duplicateRoleForm').action = '<?= url('/settings/roles/duplicate/') ?>' + id;
            dupModal.show();
        });
    });

    const usersModalEl = document.getElementById('roleUsersModal');
    const usersModal = usersModalEl ? new bootstrap.Modal(usersModalEl) : null;

    document.querySelectorAll('.btn-view-role-users').forEach(btn => {
        btn.addEventListener('click', function() {
            const id = this.dataset.roleId;
            const name = this.dataset.roleName;
            const body = document.getElementById('roleUsersModalBody');
            document.getElementById('modalRoleUsersTitle').textContent = name;
            body.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading assigned users...</div>';
            usersModal.show();

            fetch('<?= url('/settings/roles/users/') ?>' + id, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(res => {
                if (!res.success || !res.data || !res.data.users.length) {
                    body.innerHTML = '<div class="text-center py-4 text-muted"><i class="bi bi-person-x fs-2 d-block mb-2 opacity-50"></i>No users are currently assigned to this role.</div>';
                    return;
                }
                let html = '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr><th>Name</th><th>Email / Username</th><th>Status</th><th class="text-end">Manage</th></tr></thead><tbody>';
                res.data.users.forEach(u => {
                    const active = u.user_status === 'active' && u.membership_status === 'active';
                    const badge = active ? '<span class="badge bg-success-subtle text-success">Active</span>' : '<span class="badge bg-secondary-subtle text-secondary">Inactive</span>';
                    const uname = u.username ? ` <span class="text-muted">(@${escapeHtml(u.username)})</span>` : '';
                    html += `<tr>
                        <td class="fw-semibold">${escapeHtml(u.full_name)}</td>
                        <td class="small">${escapeHtml(u.email)}${uname}</td>
                        <td>${badge}</td>
                        <td class="text-end"><a href="<?= url('/settings/users/edit/') ?>${u.id}" class="btn btn-xs btn-outline-primary py-0 px-2 small">Edit</a></td>
                    </tr>`;
                });
                html += '</tbody></table></div>';
                body.innerHTML = html;
            })
            .catch(() => {
                body.innerHTML = '<div class="alert alert-danger small mb-0">Failed to load assigned users.</div>';
            });
        });
    });

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }
});
</script>
