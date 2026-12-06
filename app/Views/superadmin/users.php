<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-people me-2 text-primary"></i> Registered Users Directory</h4>
        <p class="text-muted small mb-0">List of all registered system user accounts, company assignments, and Super Admin password management</p>
    </div>
    <div class="input-group input-group-sm" style="max-width: 280px;">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="text" id="saUsersSearch" class="form-control" placeholder="Search name, email, mobile...">
    </div>
</div>

<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" id="saUsersTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>User Name</th>
                        <th>Email / Username</th>
                        <th>Mobile</th>
                        <th>Role / Level</th>
                        <th class="text-center">Companies</th>
                        <th class="text-center">Status</th>
                        <th>Registered Date</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $idx => $u): ?>
                        <tr class="sa-user-row">
                            <td><?= $idx + 1 ?></td>
                            <td><strong><?= e($u['full_name']) ?></strong></td>
                            <td>
                                <div><?= e($u['email']) ?></div>
                                <?php if (!empty($u['username'])): ?>
                                    <small class="text-primary">@<?= e($u['username']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= e($u['mobile'] ?: 'N/A') ?></td>
                            <td>
                                <?php if ($u['is_super_admin']): ?>
                                    <span class="badge bg-danger-subtle text-danger fw-bold"><i class="bi bi-shield-lock me-1"></i> Super Admin</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border">User</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center fw-bold"><?= (int)$u['company_count'] ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= $u['status'] === 'active' ? 'success' : 'danger' ?>-subtle text-<?= $u['status'] === 'active' ? 'success' : 'danger' ?>">
                                    <?= ucfirst($u['status']) ?>
                                </span>
                            </td>
                            <td><?= formatDate($u['created_at']) ?></td>
                            <td class="text-end pe-3">
                                <button type="button"
                                        class="btn btn-sm btn-outline-warning text-dark fw-semibold btn-sa-reset-pwd"
                                        data-user-id="<?= (int)$u['id'] ?>"
                                        data-user-name="<?= e($u['full_name']) ?>"
                                        data-user-email="<?= e($u['email']) ?>"
                                        title="Manually Reset Password">
                                    <i class="bi bi-key-fill me-1"></i> Reset Password
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Super Admin Manual Reset Password Modal -->
<div class="modal fade" id="saResetPwdModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="saResetPwdForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">
                        <i class="bi bi-key-fill text-warning me-2"></i>Reset User Password
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border small mb-3">
                        <div class="fw-bold text-dark" id="saResetUserName"></div>
                        <div class="text-muted" id="saResetUserEmail"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="new_password" id="saNewPassword" class="form-control" minlength="6" placeholder="Enter new password (min 6 chars)" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary btn-toggle-pwd" type="button" data-target="saNewPassword" title="Show/Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Confirm New Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" id="saConfirmPassword" class="form-control" minlength="6" placeholder="Re-enter new password" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary btn-toggle-pwd" type="button" data-target="saConfirmPassword" title="Show/Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="saPwdMismatchMsg" class="text-danger small mt-1 d-none">
                            <i class="bi bi-exclamation-circle me-1"></i>Passwords do not match.
                        </div>
                    </div>

                    <div class="text-muted" style="font-size: 0.78rem;">
                        <i class="bi bi-shield-check text-primary me-1"></i>Existing active sessions for this user will be automatically signed out after reset.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Live table search
    const searchInput = document.getElementById('saUsersSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#saUsersTable tbody tr.sa-user-row').forEach(tr => {
                tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    }

    // Reset password modal binding
    const modalEl = document.getElementById('saResetPwdModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    const form = document.getElementById('saResetPwdForm');
    const newPwd = document.getElementById('saNewPassword');
    const confirmPwd = document.getElementById('saConfirmPassword');
    const mismatchMsg = document.getElementById('saPwdMismatchMsg');

    document.querySelectorAll('.btn-sa-reset-pwd').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('saResetUserName').textContent = this.dataset.userName;
            document.getElementById('saResetUserEmail').textContent = this.dataset.userEmail;
            form.action = '<?= url('/sakadmin/users/reset-password/') ?>' + this.dataset.userId;
            newPwd.value = '';
            confirmPwd.value = '';
            newPwd.type = 'password';
            confirmPwd.type = 'password';
            mismatchMsg.classList.add('d-none');
            modal.show();
            setTimeout(() => newPwd.focus(), 200);
        });
    });

    // Show/hide password toggle
    document.querySelectorAll('.btn-toggle-pwd').forEach(btn => {
        btn.addEventListener('click', function() {
            const input = document.getElementById(this.dataset.target);
            if (!input) return;
            const isPwd = input.type === 'password';
            input.type = isPwd ? 'text' : 'password';
            this.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });
    });

    // Client-side password match check
    function checkMatch() {
        const mismatch = confirmPwd.value !== '' && newPwd.value !== confirmPwd.value;
        mismatchMsg.classList.toggle('d-none', !mismatch);
        return !mismatch;
    }
    newPwd.addEventListener('input', checkMatch);
    confirmPwd.addEventListener('input', checkMatch);

    form.addEventListener('submit', function(e) {
        if (newPwd.value.length < 6) {
            e.preventDefault();
            alert('Password must be at least 6 characters long.');
            return;
        }
        if (newPwd.value !== confirmPwd.value) {
            e.preventDefault();
            mismatchMsg.classList.remove('d-none');
            confirmPwd.focus();
        }
    });
});
</script>
