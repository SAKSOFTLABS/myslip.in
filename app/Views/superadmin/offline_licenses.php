<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-key-fill text-primary me-2"></i>Offline License Generator &mdash; Myslip - Electron</h4>
        <p class="text-muted small mb-0">Generate hardware-bound ECDSA P-256 signed offline licenses for 1 Month, 6 Months, 1 Year, or Custom Dates.</p>
    </div>
    <div>
        <?php if (!empty($signingKeyReady)): ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                <i class="bi bi-shield-lock-fill me-1"></i> Signing Key Active &amp; Matched
            </span>
        <?php else: ?>
            <span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> Signing Key Not Configured
            </span>
        <?php endif; ?>
    </div>
</div>

<!-- Signing Key Setup Banner (shown prominently if not yet imported, or collapsible if already active) -->
<?php if (empty($signingKeyReady)): ?>
<div class="card-custom border-danger mb-4">
    <div class="card-header bg-danger-subtle text-danger fw-bold">
        <i class="bi bi-shield-exclamation me-2"></i>One-Time Setup: Import ECDSA Signing Private Key
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            Paste your <strong>ECDSA P-256 Signing Private Key</strong> (Base64 or PEM) below once. It is stored securely in your Cloud database and verified against the official Public Key embedded inside <strong>Myslip - Electron</strong>.
        </p>
        <form method="POST" action="<?= url('/sakadmin/offline-licenses/signing-key') ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <textarea name="private_key_input" rows="3" class="form-control font-monospace small" required
                          placeholder="Paste Base64 or PEM ECDSA Private Key here..."></textarea>
            </div>
            <button type="submit" class="btn btn-danger btn-sm fw-bold">
                <i class="bi bi-shield-check me-1"></i> Verify &amp; Save Signing Key
            </button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Newly Generated License Result Card -->
<?php if (!empty($newlyGenerated)):
    $waMsg = "MYSLIP Offline License Activated!\n"
        . "Business: " . ($newlyGenerated['company_name'] ?? '') . "\n"
        . "Plan: " . ($newlyGenerated['plan_name'] ?? '') . "\n"
        . "Valid: " . ($newlyGenerated['start_date'] ?? '') . " to " . ($newlyGenerated['expiry_date'] ?? '') . "\n"
        . "System ID: " . ($newlyGenerated['system_id'] ?? '') . "\n\n"
        . "License Key (Copy & Paste into Myslip - Electron -> License):\n"
        . ($newlyGenerated['license_key'] ?? '');
    $waPhone = preg_replace('/[^0-9]/', '', (string)($newlyGenerated['mobile'] ?? ''));
    if (strlen($waPhone) === 10) $waPhone = '91' . $waPhone;
    $waUrl = 'https://wa.me/' . $waPhone . '?text=' . rawurlencode($waMsg);
?>
<div class="card-custom border-success shadow-sm mb-4">
    <div class="card-header bg-success-subtle text-success fw-bold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-check-circle-fill me-2"></i>Signed Offline License Ready &mdash; <?= e($newlyGenerated['license_id']) ?></span>
        <span class="small"><?= e($newlyGenerated['start_date']) ?> &rarr; <?= e($newlyGenerated['expiry_date']) ?></span>
    </div>
    <div class="card-body">
        <div class="row g-2 small mb-3">
            <div class="col-md-4"><strong>Customer:</strong> <?= e($newlyGenerated['customer_name']) ?></div>
            <div class="col-md-4"><strong>System ID:</strong> <code><?= e($newlyGenerated['system_id']) ?></code></div>
            <div class="col-md-4"><strong>Plan:</strong> <?= e($newlyGenerated['plan_name']) ?></div>
        </div>
        <label class="form-label small fw-bold text-dark">Signed License Key (Share with Customer):</label>
        <textarea id="generatedLicenseKeyBox" rows="3" class="form-control font-monospace small bg-light mb-3" readonly><?= e($newlyGenerated['license_key']) ?></textarea>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" id="btnCopyNewLic">
                <i class="bi bi-clipboard me-1"></i> Copy License Key
            </button>
            <a href="<?= url('/sakadmin/offline-licenses/download/' . (int)$newlyGenerated['id']) ?>" class="btn btn-outline-dark btn-sm fw-semibold">
                <i class="bi bi-download me-1"></i> Download .myslip-license File
            </a>
            <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm fw-semibold" style="background:#25D366;border-color:#25D366;">
                <i class="bi bi-whatsapp me-1"></i> Send via WhatsApp
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Total Issued</div>
            <div class="fs-4 fw-bold text-dark"><?= (int)$stats['total'] ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Active Licenses</div>
            <div class="fs-4 fw-bold text-success"><?= (int)$stats['active'] ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Expired</div>
            <div class="fs-4 fw-bold text-warning"><?= (int)$stats['expired'] ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Revoked</div>
            <div class="fs-4 fw-bold text-danger"><?= (int)$stats['revoked'] ?></div>
        </div>
    </div>
</div>

<!-- License Generator Form -->
<div class="card-custom mb-4">
    <div class="card-header fw-bold">
        <i class="bi bi-plus-circle-fill text-primary me-2"></i>Generate New Offline License Key
    </div>
    <div class="card-body">
        <form method="POST" action="<?= url('/sakadmin/offline-licenses/generate') ?>" id="offlineLicenseGenForm">
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Customer Local System ID <span class="text-danger">*</span></label>
                    <input type="text" name="system_id" class="form-control font-monospace text-uppercase" required
                           placeholder="MYSLIP-XXXX-XXXX-XXXX-XXXX" maxlength="32">
                    <div class="form-text">Copied by customer from <em>Myslip - Electron &rarr; Offline License</em>.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Customer / Owner Name <span class="text-danger">*</span></label>
                    <input type="text" name="customer_name" class="form-control" required placeholder="e.g., Ramesh Traders">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">WhatsApp / Mobile</label>
                    <input type="text" name="mobile" class="form-control" placeholder="98XXXXXXXX">
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business / Shop Name</label>
                    <input type="text" name="company_name" class="form-control" placeholder="Optional business name">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Deployment Edition</label>
                    <select name="deployment_mode" id="licModeSelect" class="form-select">
                        <option value="standalone">Standalone (Single PC)</option>
                        <option value="lan_server">LAN Server (Multi-User)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Max Users</label>
                    <input type="number" name="max_users" id="licMaxUsers" class="form-control" value="1" min="1" max="500">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Grace Period (Days)</label>
                    <input type="number" name="grace_days" class="form-control" value="7" min="0" max="30">
                </div>
            </div>

            <!-- Duration Presets: 1 Month, 6 Months, 1 Year, Custom Dates -->
            <div class="p-3 bg-light border rounded-3 mb-3">
                <label class="form-label small fw-bold d-block mb-2">Select License Duration <span class="text-danger">*</span></label>
                <div class="btn-group flex-wrap mb-3" role="group">
                    <input type="radio" class="btn-check" name="duration_type" id="dur1m" value="1_month">
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur1m">1 Month</label>

                    <input type="radio" class="btn-check" name="duration_type" id="dur6m" value="6_months">
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur6m">6 Months</label>

                    <input type="radio" class="btn-check" name="duration_type" id="dur1y" value="1_year" checked>
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur1y">1 Year</label>

                    <input type="radio" class="btn-check" name="duration_type" id="durCustom" value="custom">
                    <label class="btn btn-outline-dark btn-sm fw-semibold" for="durCustom">Custom Dates</label>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Start Date</label>
                        <input type="date" name="start_date" id="licStartDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expiry Date</label>
                        <input type="date" name="expiry_date" id="licExpiryDate" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+1 year')) ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Internal Notes (Optional)</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="e.g., Paid via UPI ₹2999">
                    </div>
                </div>
            </div>

            <div class="text-end">
                <button type="submit" class="btn btn-primary fw-bold px-4" <?= empty($signingKeyReady) ? 'disabled' : '' ?>>
                    <i class="bi bi-key-fill me-1"></i> Generate Signed Offline License
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Issued Licenses History Ledger -->
<div class="card-custom">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-clock-history text-primary me-2"></i>Issued Offline Licenses</span>
        <form method="GET" action="<?= url('/sakadmin/offline-licenses') ?>" class="input-group input-group-sm" style="max-width: 300px;">
            <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search System ID, customer, mobile...">
            <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">License &amp; System ID</th>
                        <th>Customer / Business</th>
                        <th>Edition</th>
                        <th>Validity (IST)</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($licenses)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">No offline licenses generated yet.</td>
                        </tr>
                    <?php else: foreach ($licenses as $lic):
                        $isExpired = ($lic['status'] === 'active' && $lic['expiry_date'] < date('Y-m-d'));
                        $badge = $lic['status'] === 'revoked'
                            ? 'bg-danger-subtle text-danger border border-danger-subtle'
                            : ($isExpired ? 'bg-warning-subtle text-warning-emphasis border border-warning' : 'bg-success-subtle text-success border border-success-subtle');
                        $label = $lic['status'] === 'revoked' ? 'REVOKED' : ($isExpired ? 'EXPIRED' : 'ACTIVE');
                    ?>
                    <tr>
                        <td class="ps-3">
                            <div class="fw-bold text-dark"><?= e($lic['license_id']) ?></div>
                            <code class="text-primary"><?= e($lic['system_id']) ?></code>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($lic['customer_name']) ?></div>
                            <?php if (!empty($lic['company_name'])): ?>
                                <div class="text-muted" style="font-size: 0.74rem;"><?= e($lic['company_name']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($lic['mobile'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-telephone"></i> <?= e($lic['mobile']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border"><?= e(strtoupper($lic['deployment_mode'])) ?></span>
                            <div class="text-muted" style="font-size: 0.72rem;"><?= (int)$lic['max_users'] ?> User(s) &bull; <?= e(str_replace('_', ' ', $lic['duration_type'])) ?></div>
                        </td>
                        <td>
                            <div><strong><?= date('d M Y', strtotime($lic['start_date'])) ?></strong> &rarr; <strong><?= date('d M Y', strtotime($lic['expiry_date'])) ?></strong></div>
                            <div class="text-muted" style="font-size: 0.72rem;">Issued: <?= date('d M Y, h:i A', strtotime($lic['created_at'])) ?></div>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $badge ?> px-2 py-1"><?= $label ?></span>
                        </td>
                        <td class="text-end pe-3">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-xs btn-outline-primary py-1 px-2 btn-copy-key" data-key="<?= e($lic['license_key']) ?>" title="Copy License Key">
                                    <i class="bi bi-clipboard"></i> Copy
                                </button>
                                <a href="<?= url('/sakadmin/offline-licenses/download/' . (int)$lic['id']) ?>" class="btn btn-xs btn-outline-secondary py-1 px-2" title="Download .myslip-license">
                                    <i class="bi bi-download"></i>
                                </a>
                                <?php if ($lic['status'] === 'active'): ?>
                                <form method="POST" action="<?= url('/sakadmin/offline-licenses/revoke/' . (int)$lic['id']) ?>" class="d-inline" onsubmit="return confirm('Mark this license record as revoked?')">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-xs btn-outline-danger py-1 px-2" title="Revoke">
                                        <i class="bi bi-slash-circle"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const startInp = document.getElementById('licStartDate');
    const expInp = document.getElementById('licExpiryDate');
    const modeSel = document.getElementById('licModeSelect');
    const maxUsers = document.getElementById('licMaxUsers');

    function recalcExpiry() {
        const checked = document.querySelector('input[name="duration_type"]:checked');
        const dur = checked ? checked.value : '1_year';
        if (dur === 'custom') {
            expInp.readOnly = false;
            return;
        }
        expInp.readOnly = true;
        const base = startInp.value ? new Date(startInp.value + 'T00:00:00') : new Date();
        if (dur === '1_month') base.setMonth(base.getMonth() + 1);
        else if (dur === '6_months') base.setMonth(base.getMonth() + 6);
        else base.setFullYear(base.getFullYear() + 1);
        expInp.value = base.toISOString().slice(0, 10);
    }

    document.querySelectorAll('input[name="duration_type"]').forEach(r => r.addEventListener('change', recalcExpiry));
    startInp.addEventListener('change', recalcExpiry);
    modeSel.addEventListener('change', () => {
        maxUsers.value = modeSel.value === 'lan_server' ? 5 : 1;
    });

    const btnCopyNew = document.getElementById('btnCopyNewLic');
    if (btnCopyNew) {
        btnCopyNew.addEventListener('click', () => {
            navigator.clipboard.writeText(document.getElementById('generatedLicenseKeyBox').value).then(() => {
                btnCopyNew.innerHTML = '<i class="bi bi-check2"></i> Copied!';
                setTimeout(() => btnCopyNew.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy License Key', 1800);
            });
        });
    }

    document.querySelectorAll('.btn-copy-key').forEach(btn => {
        btn.addEventListener('click', function() {
            navigator.clipboard.writeText(this.dataset.key).then(() => {
                const orig = this.innerHTML;
                this.innerHTML = '<i class="bi bi-check2 text-success"></i>';
                setTimeout(() => this.innerHTML = orig, 1500);
            });
        });
    });
});
</script>
