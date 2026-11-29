<h4 class="fw-bold mb-2 text-center">Set New Password</h4>
<p class="text-muted small text-center mb-4">
    Enter a new password for <strong class="text-dark"><?= e($email) ?></strong>
</p>

<form id="resetPasswordForm" action="<?= url('/reset-password') ?>" method="POST">
    <?= csrf_field() ?>

    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="email" value="<?= e($email) ?>">

    <div class="mb-3">
        <label class="form-label fw-semibold small">New Password <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-lock-fill"></i></span>
            <input type="password" 
                   name="password" 
                   id="newPassword" 
                   class="form-control" 
                   placeholder="Minimum 6 characters" 
                   minlength="6" 
                   required 
                   autofocus>
            <button class="btn btn-outline-secondary" type="button" id="toggleNewPassword" tabindex="-1">
                <i class="bi bi-eye"></i>
            </button>
        </div>
        <div class="form-text small text-muted">Must be at least 6 characters long.</div>
    </div>

    <div class="mb-4">
        <label class="form-label fw-semibold small">Confirm New Password <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-shield-lock-fill"></i></span>
            <input type="password" 
                   name="confirm_password" 
                   id="confirmPassword" 
                   class="form-control" 
                   placeholder="Re-enter new password" 
                   minlength="6" 
                   required>
            <button class="btn btn-outline-secondary" type="button" id="toggleConfirmPassword" tabindex="-1">
                <i class="bi bi-eye"></i>
            </button>
        </div>
    </div>

    <button type="submit" class="btn btn-primary fw-bold w-100 py-2 shadow-sm mb-3">
        <i class="bi bi-check-circle-fill me-1"></i> Update Password
    </button>
</form>

<div class="text-center small text-muted pt-2 border-top">
    Remember your password?
    <a href="<?= url('/login') ?>" class="fw-bold text-primary text-decoration-none">Back to Login</a>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function setupToggle(buttonId, inputId) {
        const btn = document.getElementById(buttonId);
        const input = document.getElementById(inputId);
        if (!btn || !input) return;

        btn.addEventListener('click', function() {
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    }

    setupToggle('toggleNewPassword', 'newPassword');
    setupToggle('toggleConfirmPassword', 'confirmPassword');

    const form = document.getElementById('resetPasswordForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const p1 = document.getElementById('newPassword').value;
            const p2 = document.getElementById('confirmPassword').value;

            if (p1.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long.');
                return;
            }

            if (p1 !== p2) {
                e.preventDefault();
                alert('Passwords do not match. Please re-enter.');
            }
        });
    }
});
</script>
