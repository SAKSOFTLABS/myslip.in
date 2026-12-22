<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-key-fill text-primary me-2"></i>Offline Tenants &amp; License Generator &mdash; MYSLIP Studio</h4>
        <p class="text-muted small mb-0">Register Offline Businesses (Tenants) by Local System ID, auto-recall customer details on input, and generate 26-character hardware-bound offline license keys.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-primary btn-sm fw-bold shadow-sm" id="btnOpenCreateTenantModal">
            <i class="bi bi-building-add me-1"></i> Create Offline Business (Tenant)
        </button>
        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-shield-lock-fill me-1"></i> License Generator Ready
        </span>
    </div>
</div>

<!-- Signing Key Setup Banner (shown only if not ready) -->
<?php if (empty($signingKeyReady)): ?>
<div class="card-custom border-danger mb-4" id="signingKeySetupCard">
    <div class="card-header bg-danger-subtle text-danger fw-bold">
        <i class="bi bi-shield-exclamation me-2"></i>One-Time Setup: Import ECDSA Signing Private Key
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">
            Paste your <strong>ECDSA P-256 Signing Private Key</strong> (Base64 or PEM) below once. It is stored securely in your Cloud database and verified against the official Public Key embedded inside <strong>MYSLIP Studio</strong>.
        </p>
        <form method="POST" action="<?= url('/sakadmin/offline-licenses/signing-key') ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <textarea name="private_key_input" id="privateKeyInputBox" rows="3" class="form-control font-monospace small" required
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
    $waMsg = "MYSLIP Studio Offline License Activated!\n"
        . "Business: " . ($newlyGenerated['company_name'] ?? '') . "\n"
        . "Plan: " . ($newlyGenerated['plan_name'] ?? '') . "\n"
        . "Valid: " . ($newlyGenerated['start_date'] ?? '') . " to " . ($newlyGenerated['expiry_date'] ?? '') . "\n"
        . "System ID: " . ($newlyGenerated['system_id'] ?? '') . "\n\n"
        . "License Key (Copy & Paste into MYSLIP Studio -> Offline License):\n"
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
            <div class="col-md-4"><strong>Business / Customer:</strong> <?= e($newlyGenerated['company_name'] ?: $newlyGenerated['customer_name']) ?></div>
            <div class="col-md-4"><strong>System ID:</strong> <code><?= e($newlyGenerated['system_id']) ?></code></div>
            <div class="col-md-4"><strong>Plan:</strong> <?= e($newlyGenerated['plan_name']) ?></div>
        </div>
        <label class="form-label small fw-bold text-dark">Offline License Key (26 Characters &mdash; Same Length as System ID):</label>
        <input type="text" id="generatedLicenseKeyBox" class="form-control form-control-lg font-monospace fw-bold text-primary text-center bg-light mb-3" value="<?= e($newlyGenerated['license_key']) ?>" readonly>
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
    <div class="col-lg col-6">
        <div class="card-custom p-3 h-100">
            <div class="text-muted small">Offline Businesses</div>
            <div class="fs-4 fw-bold text-primary"><?= (int)($stats['tenants'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-lg col-6">
        <div class="card-custom p-3 h-100">
            <div class="text-muted small">Total Licenses Issued</div>
            <div class="fs-4 fw-bold text-dark"><?= (int)$stats['total'] ?></div>
        </div>
    </div>
    <div class="col-lg col-6">
        <div class="card-custom p-3 h-100">
            <div class="text-muted small">Active Licenses</div>
            <div class="fs-4 fw-bold text-success"><?= (int)$stats['active'] ?></div>
        </div>
    </div>
    <div class="col-lg col-6">
        <div class="card-custom p-3 h-100">
            <div class="text-muted small">Expired</div>
            <div class="fs-4 fw-bold text-warning"><?= (int)$stats['expired'] ?></div>
        </div>
    </div>
    <div class="col-lg col-12">
        <div class="card-custom p-3 h-100">
            <div class="text-muted small">Revoked</div>
            <div class="fs-4 fw-bold text-danger"><?= (int)$stats['revoked'] ?></div>
        </div>
    </div>
</div>

<!-- License Generator Form (with Auto Customer Recall by Local System ID) -->
<div class="card-custom mb-4" id="offlineLicenseGeneratorCard">
    <div class="card-header fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-plus-circle-fill text-primary me-2"></i>Generate New Offline License Key</span>
        <span class="small text-muted fw-normal"><i class="bi bi-magic text-primary me-1"></i>Enter a Customer Local System ID to auto-recall saved business details</span>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= url('/sakadmin/offline-licenses/generate') ?>" id="offlineLicenseGenForm">
            <?= csrf_field() ?>

            <div class="row g-3 mb-2">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Customer Local System ID <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" name="system_id" id="licSystemIdInput" class="form-control font-monospace text-uppercase" required
                               placeholder="MYSLIP-XXXX-XXXX-XXXX-XXXX" maxlength="64" autocomplete="off">
                        <button type="button" class="btn btn-outline-primary" id="btnRecallSystemId" title="Recall saved Offline Business by System ID">
                            <i class="bi bi-search me-1"></i> Recall
                        </button>
                    </div>
                    <div class="form-text">Paste System ID (or WhatsApp snippet) from <em>MYSLIP Studio &rarr; Offline License</em>.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Customer / Owner Name <span class="text-danger">*</span></label>
                    <input type="text" name="customer_name" id="licCustomerName" class="form-control" required placeholder="e.g., Ramesh Traders">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">WhatsApp / Mobile</label>
                    <input type="text" name="mobile" id="licMobile" class="form-control" placeholder="98XXXXXXXX">
                </div>
            </div>

            <!-- Live Customer Recall Status Banner -->
            <div id="systemIdRecallBanner" class="alert py-2 px-3 small mb-3 d-none" role="alert"></div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Business / Shop Name</label>
                    <input type="text" name="company_name" id="licCompanyName" class="form-control" placeholder="Optional business name">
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
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <label class="form-label small fw-bold mb-0">Select License Duration <span class="text-danger">*</span></label>
                    <span class="badge bg-primary-subtle text-primary border" id="licDurationSummaryBadge">
                        <?= date('d-m-Y') ?> &rarr; <?= date('d-m-Y', strtotime('+1 year')) ?>
                    </span>
                </div>
                <div class="btn-group flex-wrap mb-3" role="group" id="licDurationBtnGroup">
                    <input type="radio" class="btn-check" name="duration_type" id="dur1m" value="1_month">
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur1m" data-duration="1_month">1 Month</label>

                    <input type="radio" class="btn-check" name="duration_type" id="dur6m" value="6_months">
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur6m" data-duration="6_months">6 Months</label>

                    <input type="radio" class="btn-check" name="duration_type" id="dur1y" value="1_year" checked>
                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="dur1y" data-duration="1_year">1 Year</label>

                    <input type="radio" class="btn-check" name="duration_type" id="durCustom" value="custom">
                    <label class="btn btn-outline-dark btn-sm fw-semibold" for="durCustom" data-duration="custom">Custom Dates</label>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Start Date</label>
                        <input type="date" name="start_date" id="licStartDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expiry Date <span class="text-muted fw-normal" id="licExpiryHint">(Auto-calculated)</span></label>
                        <input type="date" name="expiry_date" id="licExpiryDate" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+1 year')) ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Internal Notes (Optional)</label>
                        <input type="text" name="notes" id="licNotes" class="form-control form-control-sm" placeholder="e.g., Paid via UPI ₹6999">
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    <i class="bi bi-check2-circle text-success me-1"></i> Generating a license automatically saves/updates this business in <strong>Offline Businesses</strong>.
                </div>
                <button type="submit" id="btnGenerateOfflineLicense" class="btn btn-primary fw-bold px-4" data-key-ready="<?= !empty($signingKeyReady) ? '1' : '0' ?>">
                    <i class="bi bi-key-fill me-1"></i> Generate Signed Offline License
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Registered Offline Businesses (Tenants) Directory -->
<div class="card-custom mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold">
            <i class="bi bi-buildings-fill text-primary me-2"></i>Registered Offline Businesses (Tenants)
            <span class="badge bg-primary-subtle text-primary border ms-1"><?= count($tenants ?? []) ?></span>
        </span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form method="GET" action="<?= url('/sakadmin/offline-licenses') ?>" class="input-group input-group-sm" style="max-width: 280px;">
                <?php if (!empty($search)): ?>
                    <input type="hidden" name="search" value="<?= e($search) ?>">
                <?php endif; ?>
                <input type="text" name="tenant_search" class="form-control" value="<?= e($tenantSearch ?? '') ?>" placeholder="Search business, System ID, mobile...">
                <button class="btn btn-outline-primary" type="submit"><i class="bi bi-search"></i></button>
            </form>
            <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnAddTenantInline">
                <i class="bi bi-plus-lg me-1"></i> Add Business
            </button>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Business / Shop</th>
                        <th>Owner &amp; Contact</th>
                        <th>Local System ID</th>
                        <th>Edition</th>
                        <th class="text-center">License Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tenants)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                No Offline Businesses registered yet. Click <strong>Create Offline Business (Tenant)</strong> above to register your first offline customer.
                            </td>
                        </tr>
                    <?php else: foreach ($tenants as $t):
                        $hasExpiry = !empty($t['latest_expiry']);
                        $isExpired = $hasExpiry && ($t['latest_expiry'] < date('Y-m-d'));
                        $licBadge = !$hasExpiry
                            ? 'bg-secondary-subtle text-secondary border'
                            : ($isExpired ? 'bg-warning-subtle text-warning-emphasis border border-warning' : 'bg-success-subtle text-success border border-success-subtle');
                        $licLabel = !$hasExpiry
                            ? 'NO LICENSE YET'
                            : ($isExpired ? 'EXPIRED ' . date('d M Y', strtotime($t['latest_expiry'])) : 'VALID UNTIL ' . date('d M Y', strtotime($t['latest_expiry'])));
                        $tenantPayload = htmlspecialchars(json_encode([
                            'id' => (int)$t['id'],
                            'system_id' => (string)$t['system_id'],
                            'company_name' => (string)$t['company_name'],
                            'customer_name' => (string)$t['customer_name'],
                            'mobile' => (string)($t['mobile'] ?? ''),
                            'email' => (string)($t['email'] ?? ''),
                            'gstin' => (string)($t['gstin'] ?? ''),
                            'city' => (string)($t['city'] ?? ''),
                            'state' => (string)($t['state'] ?? ''),
                            'address' => (string)($t['address'] ?? ''),
                            'deployment_mode' => (string)$t['deployment_mode'],
                            'max_users' => (int)$t['max_users'],
                            'status' => (string)$t['status'],
                            'notes' => (string)($t['notes'] ?? ''),
                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td class="ps-3">
                            <div class="fw-bold text-dark"><?= e($t['company_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.73rem;">
                                <?php if (!empty($t['gstin'])): ?>
                                    <span>GSTIN: <?= e($t['gstin']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($t['city']) || !empty($t['state'])): ?>
                                    <?= !empty($t['gstin']) ? ' &bull; ' : '' ?><?= e(trim(($t['city'] ?? '') . (!empty($t['city']) && !empty($t['state']) ? ', ' : '') . ($t['state'] ?? ''))) ?>
                                <?php endif; ?>
                                <?php if (empty($t['gstin']) && empty($t['city']) && empty($t['state'])): ?>
                                    <span>Offline Tenant #<?= (int)$t['id'] ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($t['customer_name']) ?></div>
                            <?php if (!empty($t['mobile'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-telephone"></i> <?= e($t['mobile']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($t['email'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-envelope"></i> <?= e($t['email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <code class="text-primary fw-semibold"><?= e($t['system_id']) ?></code>
                            <div class="text-muted" style="font-size: 0.71rem;"><?= (int)($t['license_count'] ?? 0) ?> license(s) issued</div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border"><?= e(strtoupper($t['deployment_mode'])) ?></span>
                            <div class="text-muted" style="font-size: 0.72rem;"><?= (int)$t['max_users'] ?> User(s)</div>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $licBadge ?> px-2 py-1"><?= e($licLabel) ?></span>
                        </td>
                        <td class="text-end pe-3">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-xs btn-primary py-1 px-2 btn-select-tenant" data-system-id="<?= e($t['system_id']) ?>" title="Load into License Generator">
                                    <i class="bi bi-key"></i> Issue Key
                                </button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-1 px-2 btn-edit-tenant" data-tenant="<?= $tenantPayload ?>" title="Edit Offline Business">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="<?= url('/sakadmin/offline-licenses/tenants/delete/' . (int)$t['id']) ?>" class="d-inline" onsubmit="return confirm('Remove this Offline Business from the directory? (Existing issued license history is kept.)')">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-xs btn-outline-danger py-1 px-2" title="Delete Offline Business">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Issued Licenses History Ledger -->
<div class="card-custom">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-clock-history text-primary me-2"></i>Issued Offline Licenses</span>
        <form method="GET" action="<?= url('/sakadmin/offline-licenses') ?>" class="input-group input-group-sm" style="max-width: 300px;">
            <?php if (!empty($tenantSearch)): ?>
                <input type="hidden" name="tenant_search" value="<?= e($tenantSearch) ?>">
            <?php endif; ?>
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
                            <div class="fw-bold text-dark font-monospace"><?= e(strlen($lic['license_key']) <= 32 ? $lic['license_key'] : $lic['license_id']) ?></div>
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

<!-- Create / Edit Offline Business (Tenant) Modal -->
<div class="modal fade" id="offlineTenantModal" tabindex="-1" aria-labelledby="offlineTenantModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="<?= url('/sakadmin/offline-licenses/tenants/store') ?>" id="offlineTenantForm">
                <?= csrf_field() ?>
                <input type="hidden" name="tenant_id" id="otTenantId" value="0">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold" id="offlineTenantModalLabel">
                        <i class="bi bi-building-add text-primary me-2"></i>Create Offline Business (Tenant)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Customer Local System ID <span class="text-danger">*</span></label>
                            <input type="text" name="system_id" id="otSystemId" class="form-control font-monospace text-uppercase" required
                                   placeholder="MYSLIP-XXXX-XXXX-XXXX-XXXX" maxlength="64">
                            <div class="form-text">Unique hardware System ID from customer's MYSLIP Studio app.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Business / Shop Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" id="otCompanyName" class="form-control" required placeholder="e.g., KP Automobile Spares">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Customer / Owner Name <span class="text-danger">*</span></label>
                            <input type="text" name="customer_name" id="otCustomerName" class="form-control" required placeholder="e.g., Rajesh Kumar">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">WhatsApp / Mobile</label>
                            <input type="text" name="mobile" id="otMobile" class="form-control" placeholder="98XXXXXXXX">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="otEmail" class="form-control" placeholder="owner@shop.com">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">GSTIN</label>
                            <input type="text" name="gstin" id="otGstin" class="form-control text-uppercase" maxlength="20" placeholder="Optional 15-char GSTIN">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">City</label>
                            <input type="text" name="city" id="otCity" class="form-control" placeholder="e.g., Kochi">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">State</label>
                            <input type="text" name="state" id="otState" class="form-control" placeholder="e.g., Kerala">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Address</label>
                        <input type="text" name="address" id="otAddress" class="form-control" placeholder="Optional shop address">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Deployment Edition</label>
                            <select name="deployment_mode" id="otMode" class="form-select">
                                <option value="standalone">Standalone (Single PC)</option>
                                <option value="lan_server">LAN Server (Multi-User)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Max Users</label>
                            <input type="number" name="max_users" id="otMaxUsers" class="form-control" value="1" min="1" max="500">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="otStatus" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="form-label small fw-semibold">Notes</label>
                        <input type="text" name="notes" id="otNotes" class="form-control" placeholder="Optional customer / AMC notes">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold px-4" id="otSubmitBtn">
                        <i class="bi bi-check2-circle me-1"></i> Save Offline Business
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const LOOKUP_URL = <?= json_encode(url('/sakadmin/offline-licenses/lookup')) ?>;

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function formatYmd(y, m, d) {
        return y + '-' + pad2(m) + '-' + pad2(d);
    }

    function formatDmy(ymd) {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return ymd || '';
        const p = ymd.split('-');
        return p[2] + '-' + p[1] + '-' + p[0];
    }

    function todayYmd() {
        const now = new Date();
        return formatYmd(now.getFullYear(), now.getMonth() + 1, now.getDate());
    }

    function parseYmd(ymd) {
        const m = String(ymd || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (m) {
            return { y: parseInt(m[1], 10), m: parseInt(m[2], 10), d: parseInt(m[3], 10) };
        }
        const now = new Date();
        return { y: now.getFullYear(), m: now.getMonth() + 1, d: now.getDate() };
    }

    function addDurationYmd(startYmd, dur) {
        const p = parseYmd(startYmd);
        let y = p.y;
        let m = p.m;
        if (dur === '1_month') {
            m += 1;
        } else if (dur === '6_months') {
            m += 6;
        } else {
            y += 1;
        }
        while (m > 12) {
            m -= 12;
            y += 1;
        }
        const maxDayInMonth = new Date(y, m, 0).getDate();
        const d = Math.min(p.d, maxDayInMonth);
        return formatYmd(y, m, d);
    }

    function diffDays(startYmd, endYmd) {
        const a = parseYmd(startYmd);
        const b = parseYmd(endYmd);
        const t1 = Date.UTC(a.y, a.m - 1, a.d);
        const t2 = Date.UTC(b.y, b.m - 1, b.d);
        return Math.max(0, Math.round((t2 - t1) / 86400000));
    }

    function extractSystemIdFromText(raw) {
        const txt = String(raw || '').trim().toUpperCase();
        const m = txt.match(/MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}/);
        return m ? m[0] : txt;
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function initOfflineLicenseForm() {
        const form = document.getElementById('offlineLicenseGenForm');
        const sysInput = document.getElementById('licSystemIdInput');
        const btnRecall = document.getElementById('btnRecallSystemId');
        const recallBanner = document.getElementById('systemIdRecallBanner');
        const custInp = document.getElementById('licCustomerName');
        const mobInp = document.getElementById('licMobile');
        const compInp = document.getElementById('licCompanyName');
        const notesInp = document.getElementById('licNotes');
        const startInp = document.getElementById('licStartDate');
        const expInp = document.getElementById('licExpiryDate');
        const modeSel = document.getElementById('licModeSelect');
        const maxUsers = document.getElementById('licMaxUsers');
        const badge = document.getElementById('licDurationSummaryBadge');
        const expHint = document.getElementById('licExpiryHint');
        const btnGen = document.getElementById('btnGenerateOfflineLicense');

        if (!form || !startInp || !expInp) return;

        function getInputYmd(inp) {
            if (inp._flatpickr && inp._flatpickr.selectedDates && inp._flatpickr.selectedDates.length > 0) {
                const dt = inp._flatpickr.selectedDates[0];
                return formatYmd(dt.getFullYear(), dt.getMonth() + 1, dt.getDate());
            }
            return inp.value || todayYmd();
        }

        function setInputYmd(inp, ymd) {
            inp.value = ymd;
            if (inp._flatpickr) {
                inp._flatpickr.setDate(ymd, false, 'Y-m-d');
            }
        }

        function updateSummaryBadge() {
            if (!badge) return;
            const s = getInputYmd(startInp);
            const e = getInputYmd(expInp);
            const days = diffDays(s, e);
            badge.textContent = formatDmy(s) + ' \u2192 ' + formatDmy(e) + ' (' + days + ' days)';
        }

        function setExpiryEditable(isCustom) {
            expInp.readOnly = !isCustom;
            if (expHint) {
                expHint.textContent = isCustom ? '(Pick any custom expiry date)' : '(Auto-calculated)';
            }
            if (expInp._flatpickr) {
                expInp._flatpickr.set('clickOpens', isCustom);
                if (expInp._flatpickr.altInput) {
                    expInp._flatpickr.altInput.readOnly = !isCustom;
                    expInp._flatpickr.altInput.style.backgroundColor = isCustom ? '#ffffff' : '#e9ecef';
                    expInp._flatpickr.altInput.style.cursor = isCustom ? 'pointer' : 'not-allowed';
                }
            }
        }

        function recalcExpiry(explicitDur, openCustomPicker) {
            const checked = document.querySelector('input[name="duration_type"]:checked');
            const dur = explicitDur || (checked ? checked.value : '1_year');
            const startYmd = getInputYmd(startInp) || todayYmd();

            if (!startInp.value) {
                setInputYmd(startInp, startYmd);
            }

            if (dur === 'custom') {
                setExpiryEditable(true);
                updateSummaryBadge();
                if (openCustomPicker && expInp._flatpickr) {
                    setTimeout(() => {
                        expInp._flatpickr.open();
                    }, 30);
                }
                return;
            }

            setExpiryEditable(false);
            const expiryYmd = addDurationYmd(startYmd, dur);
            setInputYmd(expInp, expiryYmd);
            updateSummaryBadge();
        }

        // =========================================================================
        // LIVE CUSTOMER RECALL BY LOCAL SYSTEM ID
        // =========================================================================
        let recallTimer = null;
        let lastRecalledSysId = '';

        function hideRecallBanner() {
            if (!recallBanner) return;
            recallBanner.className = 'alert py-2 px-3 small mb-3 d-none';
            recallBanner.innerHTML = '';
        }

        async function runSystemIdLookup(force) {
            if (!sysInput) return;
            const extracted = extractSystemIdFromText(sysInput.value);
            if (extracted !== sysInput.value && /^MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/.test(extracted)) {
                sysInput.value = extracted;
            }
            const sid = extracted;
            if (sid.length < 10) {
                lastRecalledSysId = '';
                hideRecallBanner();
                return;
            }
            if (!force && sid === lastRecalledSysId) {
                return;
            }
            lastRecalledSysId = sid;

            try {
                const res = await fetch(LOOKUP_URL + '?system_id=' + encodeURIComponent(sid), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (!json || !json.success || !json.data) {
                    hideRecallBanner();
                    return;
                }
                const d = json.data;
                if (!d.found) {
                    if (recallBanner) {
                        recallBanner.className = 'alert alert-warning py-2 px-3 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2';
                        recallBanner.innerHTML =
                            '<span><i class="bi bi-info-circle-fill me-1"></i><strong>New System ID:</strong> <code>' + escapeHtml(d.system_id) + '</code> is not registered yet. Enter details below (auto-saved on generate) or create the Offline Business now.</span>'
                            + '<button type="button" class="btn btn-xs btn-outline-dark py-0 px-2 fw-semibold" id="btnQuickCreateFromSysId"><i class="bi bi-building-add me-1"></i>Register Business</button>';
                        const qBtn = document.getElementById('btnQuickCreateFromSysId');
                        if (qBtn) {
                            qBtn.addEventListener('click', function() {
                                openTenantModal(null, d.system_id);
                            });
                        }
                    }
                    return;
                }

                // Auto-populate customer & business fields immediately!
                if (custInp && d.customer_name) custInp.value = d.customer_name;
                if (compInp && d.company_name) compInp.value = d.company_name;
                if (mobInp) mobInp.value = d.mobile || '';
                if (modeSel && d.deployment_mode) modeSel.value = d.deployment_mode;
                if (maxUsers && d.max_users) maxUsers.value = d.max_users;
                if (notesInp && !notesInp.value && d.notes) notesInp.value = d.notes;

                const metaParts = [];
                if (d.company_name) metaParts.push('<strong>' + escapeHtml(d.company_name) + '</strong>');
                if (d.customer_name && d.customer_name !== d.company_name) metaParts.push('Owner: ' + escapeHtml(d.customer_name));
                if (d.mobile) metaParts.push('<i class="bi bi-telephone"></i> ' + escapeHtml(d.mobile));
                if (d.gstin) metaParts.push('GSTIN: ' + escapeHtml(d.gstin));
                if (d.city || d.state) metaParts.push(escapeHtml([d.city, d.state].filter(Boolean).join(', ')));
                if (d.license_count > 0) {
                    metaParts.push(d.license_count + ' prior license(s)' + (d.last_expiry_date ? ', last expiry: <strong>' + escapeHtml(formatDmy(d.last_expiry_date)) + '</strong>' : ''));
                }

                if (recallBanner) {
                    let renewBtnHtml = '';
                    if (d.last_expiry_date && d.last_expiry_date >= todayYmd()) {
                        renewBtnHtml = '<button type="button" class="btn btn-xs btn-success py-0 px-2 fw-semibold" id="btnRenewFromExpiry"><i class="bi bi-calendar-plus me-1"></i>Start from ' + escapeHtml(formatDmy(d.last_expiry_date)) + '</button>';
                    }
                    recallBanner.className = 'alert alert-success py-2 px-3 small mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2';
                    recallBanner.innerHTML =
                        '<span><i class="bi bi-check-circle-fill me-1"></i><strong>Customer Recalled:</strong> ' + metaParts.join(' &bull; ') + '</span>'
                        + renewBtnHtml;

                    const renewBtn = document.getElementById('btnRenewFromExpiry');
                    if (renewBtn) {
                        renewBtn.addEventListener('click', function() {
                            setInputYmd(startInp, d.last_expiry_date);
                            recalcExpiry(null, false);
                        });
                    }
                }
            } catch (_) {
                // Silent network fallback
            }
        }

        if (sysInput) {
            sysInput.addEventListener('input', function() {
                clearTimeout(recallTimer);
                const val = extractSystemIdFromText(sysInput.value);
                const isExact = /^MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/.test(val);
                recallTimer = setTimeout(function() {
                    runSystemIdLookup(false);
                }, isExact ? 50 : 300);
            });
            sysInput.addEventListener('paste', function() {
                setTimeout(function() {
                    runSystemIdLookup(true);
                }, 40);
            });
            sysInput.addEventListener('blur', function() {
                if (sysInput.value.trim().length >= 10) {
                    runSystemIdLookup(false);
                }
            });
        }
        if (btnRecall) {
            btnRecall.addEventListener('click', function() {
                runSystemIdLookup(true);
            });
        }

        // =========================================================================
        // CREATE / EDIT OFFLINE BUSINESS (TENANT) MODAL
        // =========================================================================
        const modalEl = document.getElementById('offlineTenantModal');
        const otForm = document.getElementById('offlineTenantForm');
        const otTitle = document.getElementById('offlineTenantModalLabel');
        const otSubmitBtn = document.getElementById('otSubmitBtn');
        const otMode = document.getElementById('otMode');
        const otMaxUsers = document.getElementById('otMaxUsers');
        const otSysId = document.getElementById('otSystemId');

        function openTenantModal(tenantData, prefillSystemId) {
            if (!modalEl || !otForm) return;
            otForm.reset();
            if (tenantData) {
                document.getElementById('otTenantId').value = tenantData.id || 0;
                document.getElementById('otSystemId').value = tenantData.system_id || '';
                document.getElementById('otCompanyName').value = tenantData.company_name || '';
                document.getElementById('otCustomerName').value = tenantData.customer_name || '';
                document.getElementById('otMobile').value = tenantData.mobile || '';
                document.getElementById('otEmail').value = tenantData.email || '';
                document.getElementById('otGstin').value = tenantData.gstin || '';
                document.getElementById('otCity').value = tenantData.city || '';
                document.getElementById('otState').value = tenantData.state || '';
                document.getElementById('otAddress').value = tenantData.address || '';
                document.getElementById('otMode').value = tenantData.deployment_mode || 'standalone';
                document.getElementById('otMaxUsers').value = tenantData.max_users || 1;
                document.getElementById('otStatus').value = tenantData.status || 'active';
                document.getElementById('otNotes').value = tenantData.notes || '';
                otTitle.innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Offline Business (Tenant)';
                otSubmitBtn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Update Offline Business';
            } else {
                document.getElementById('otTenantId').value = '0';
                document.getElementById('otSystemId').value = prefillSystemId || '';
                document.getElementById('otMode').value = 'standalone';
                document.getElementById('otMaxUsers').value = '1';
                document.getElementById('otStatus').value = 'active';
                otTitle.innerHTML = '<i class="bi bi-building-add text-primary me-2"></i>Create Offline Business (Tenant)';
                otSubmitBtn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Save Offline Business';
            }
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            bsModal.show();
            setTimeout(() => {
                if (otSysId && !otSysId.value) otSysId.focus();
                else if (document.getElementById('otCompanyName')) document.getElementById('otCompanyName').focus();
            }, 200);
        }

        const btnCreateTop = document.getElementById('btnOpenCreateTenantModal');
        const btnCreateInline = document.getElementById('btnAddTenantInline');
        if (btnCreateTop) btnCreateTop.addEventListener('click', () => openTenantModal(null, ''));
        if (btnCreateInline) btnCreateInline.addEventListener('click', () => openTenantModal(null, ''));

        if (otSysId) {
            otSysId.addEventListener('paste', function() {
                setTimeout(() => {
                    otSysId.value = extractSystemIdFromText(otSysId.value);
                }, 20);
            });
        }
        if (otMode && otMaxUsers) {
            otMode.addEventListener('change', function() {
                otMaxUsers.value = otMode.value === 'lan_server' ? 5 : 1;
            });
        }

        document.querySelectorAll('.btn-edit-tenant').forEach(function(btn) {
            btn.addEventListener('click', function() {
                try {
                    const data = JSON.parse(this.getAttribute('data-tenant') || '{}');
                    openTenantModal(data, '');
                } catch (_) {}
            });
        });

        document.querySelectorAll('.btn-select-tenant').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const sid = this.getAttribute('data-system-id') || '';
                if (sysInput && sid) {
                    sysInput.value = sid;
                    runSystemIdLookup(true);
                    const card = document.getElementById('offlineLicenseGeneratorCard');
                    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });

        // =========================================================================
        // DURATION BUTTONS & DATE CALCULATIONS (PRESERVED)
        // =========================================================================
        document.querySelectorAll('input[name="duration_type"]').forEach(function(radio) {
            radio.addEventListener('change', function() {
                recalcExpiry(radio.value, radio.value === 'custom');
            });
        });

        document.querySelectorAll('#licDurationBtnGroup label[data-duration]').forEach(function(lbl) {
            lbl.addEventListener('click', function() {
                const dur = lbl.getAttribute('data-duration');
                const radio = document.getElementById(lbl.getAttribute('for'));
                if (radio) radio.checked = true;
                setTimeout(function() {
                    recalcExpiry(dur, dur === 'custom');
                }, 0);
            });
        });

        startInp.addEventListener('change', function() {
            recalcExpiry(null, false);
        });
        expInp.addEventListener('change', updateSummaryBadge);

        function hookFlatpickr() {
            if (startInp._flatpickr && !startInp._myslipHooked) {
                startInp._myslipHooked = true;
                startInp._flatpickr.config.onChange.push(function() {
                    recalcExpiry(null, false);
                });
            }
            if (expInp._flatpickr && !expInp._myslipHooked) {
                expInp._myslipHooked = true;
                expInp._flatpickr.config.onChange.push(function() {
                    updateSummaryBadge();
                });
            }
            recalcExpiry(null, false);
        }

        setTimeout(hookFlatpickr, 50);
        window.addEventListener('load', hookFlatpickr);

        if (modeSel && maxUsers) {
            modeSel.addEventListener('change', function() {
                maxUsers.value = modeSel.value === 'lan_server' ? 5 : 1;
            });
        }

        form.addEventListener('submit', function(e) {
            if (btnGen && btnGen.getAttribute('data-key-ready') !== '1') {
                e.preventDefault();
                const setupCard = document.getElementById('signingKeySetupCard');
                const keyBox = document.getElementById('privateKeyInputBox');
                if (setupCard) setupCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (keyBox) setTimeout(() => keyBox.focus(), 300);
                if (typeof showToast === 'function') {
                    showToast('Please paste & save your ECDSA Signing Private Key in the red setup box first.', 'danger');
                }
                return;
            }
            if (sysInput) {
                sysInput.value = extractSystemIdFromText(sysInput.value);
            }
            const s = getInputYmd(startInp);
            const exp = getInputYmd(expInp);
            startInp.value = s;
            expInp.value = exp;
        });

        const btnCopyNew = document.getElementById('btnCopyNewLic');
        if (btnCopyNew) {
            btnCopyNew.addEventListener('click', function() {
                const box = document.getElementById('generatedLicenseKeyBox');
                if (!box) return;
                navigator.clipboard.writeText(box.value).then(function() {
                    btnCopyNew.innerHTML = '<i class="bi bi-check2"></i> Copied!';
                    setTimeout(function() {
                        btnCopyNew.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy License Key';
                    }, 1800);
                });
            });
        }

        document.querySelectorAll('.btn-copy-key').forEach(function(btn) {
            btn.addEventListener('click', function() {
                navigator.clipboard.writeText(this.dataset.key).then(() => {
                    const orig = this.innerHTML;
                    this.innerHTML = '<i class="bi bi-check2 text-success"></i>';
                    setTimeout(() => this.innerHTML = orig, 1500);
                });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initOfflineLicenseForm);
    } else {
        initOfflineLicenseForm();
    }
})();
</script>
