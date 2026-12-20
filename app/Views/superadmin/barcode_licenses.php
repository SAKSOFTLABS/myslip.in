<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-upc-scan text-warning me-2"></i>Offline Barcode License Generator</h4>
        <p class="text-muted small mb-0">Paste a customer's Unique Barcode Request Key (<code>MSBC1-...</code>) from Myslip Offline to verify their Company Details and generate a 26-character Barcode License Key (<code>MYBCL1-XXXX-XXXX-XXXX-XXXX</code>).</p>
    </div>
    <div>
        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-shield-lock-fill me-1"></i> Offline Add-On Key Engine Ready
        </span>
    </div>
</div>

<!-- Newly Generated Barcode License Card -->
<?php if (!empty($newlyGenerated)):
    $validityLabel = empty($newlyGenerated['expiry_date'])
        ? 'Lifetime (Perpetual)'
        : ('Valid until ' . formatDate($newlyGenerated['expiry_date']));
    $waMsg = "MYSLIP Offline Barcode Feature Activated!\n"
        . "Company: " . ($newlyGenerated['company_name'] ?? '') . " (Company #" . (int)($newlyGenerated['company_id'] ?? 1) . ")\n"
        . "System ID: " . ($newlyGenerated['system_id'] ?? '') . "\n"
        . "Validity: " . $validityLabel . "\n\n"
        . "Barcode License Key (Copy & Paste in Settings -> Global Settings -> Enable Barcode):\n"
        . ($newlyGenerated['license_key'] ?? '');
    $waPhone = preg_replace('/[^0-9]/', '', (string)($newlyGenerated['mobile'] ?? ''));
    if (strlen($waPhone) === 10) $waPhone = '91' . $waPhone;
    $waUrl = 'https://wa.me/' . $waPhone . '?text=' . rawurlencode($waMsg);
?>
<div class="card-custom border-success shadow-sm mb-4">
    <div class="card-header bg-success-subtle text-success fw-bold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-check-circle-fill me-2"></i>Barcode License Ready &mdash; <?= e($newlyGenerated['license_id']) ?></span>
        <span class="small"><?= e($validityLabel) ?></span>
    </div>
    <div class="card-body">
        <div class="row g-2 small mb-3">
            <div class="col-md-4"><strong>Company:</strong> <?= e($newlyGenerated['company_name']) ?> (#<?= (int)$newlyGenerated['company_id'] ?>)</div>
            <div class="col-md-4"><strong>System ID:</strong> <code><?= e($newlyGenerated['system_id']) ?></code></div>
            <div class="col-md-4"><strong>Mobile / GSTIN:</strong> <?= e($newlyGenerated['mobile'] ?: '—') ?><?= !empty($newlyGenerated['gstin']) ? ' · ' . e($newlyGenerated['gstin']) : '' ?></div>
        </div>
        <label class="form-label small fw-bold text-dark">Offline Barcode License Key (26 Characters &mdash; Locked to this System + Company):</label>
        <input type="text" id="generatedBcLicenseKeyBox" class="form-control form-control-lg font-monospace fw-bold text-primary text-center bg-light mb-3" value="<?= e($newlyGenerated['license_key']) ?>" readonly>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm fw-semibold" id="btnCopyNewBcLic">
                <i class="bi bi-clipboard me-1"></i> Copy Barcode License Key
            </button>
            <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm fw-semibold" style="background:#25D366;border-color:#25D366;">
                <i class="bi bi-whatsapp me-1"></i> Send via WhatsApp
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Total Issued</div>
            <div class="fs-4 fw-bold text-dark"><?= (int)($stats['total'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Active Barcode Licenses</div>
            <div class="fs-4 fw-bold text-success"><?= (int)($stats['active'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Lifetime Licenses</div>
            <div class="fs-4 fw-bold text-primary"><?= (int)($stats['lifetime'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Total Add-On Collected</div>
            <div class="fs-4 fw-bold text-dark"><?= formatCurrency($stats['revenue'] ?? 0) ?></div>
        </div>
    </div>
</div>

<!-- Barcode License Generator Form -->
<div class="card-custom mb-4">
    <div class="card-header fw-bold">
        <i class="bi bi-plus-circle-fill text-primary me-2"></i>Decode Customer Unique Key &amp; Generate Barcode License
    </div>
    <div class="card-body">
        <form method="POST" action="<?= url('/sakadmin/barcode-licenses/generate') ?>" id="bcLicenseGenForm">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label small fw-bold">Customer Unique Barcode Request Key <span class="text-danger">*</span></label>
                <div class="input-group">
                    <textarea name="request_code" id="bcRequestCodeInput" rows="2" class="form-control font-monospace small" required
                              placeholder="Paste MSBC1-... unique key copied from Myslip Offline -> Global Settings -> Enable Barcode"></textarea>
                    <button type="button" class="btn btn-outline-primary fw-semibold px-3" id="btnDecodeBcKey">
                        <i class="bi bi-search me-1"></i> Decode Company
                    </button>
                </div>
                <div class="form-text">Company Name, Mobile, GSTIN, City/State, Local Company ID, and Hardware System ID are automatically extracted when you paste the key.</div>
            </div>

            <!-- Live Decoded Error -->
            <div id="bcDecodeError" class="alert alert-danger d-none py-2 small mb-3"></div>

            <!-- Live Decoded Company Details Preview Card -->
            <div id="bcDecodedCompanyCard" class="card border-primary bg-primary-subtle bg-opacity-10 d-none mb-3">
                <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center">
                    <span class="fw-bold small"><i class="bi bi-building-check me-1"></i> Decoded Offline Company Details</span>
                    <span class="badge bg-white text-primary font-monospace" id="decSystemIdBadge"></span>
                </div>
                <div class="card-body py-3">
                    <div class="row g-3 small">
                        <div class="col-md-4">
                            <div class="text-muted">Company Name</div>
                            <div class="fw-bold fs-6 text-dark" id="decCompanyName"></div>
                        </div>
                        <div class="col-md-2">
                            <div class="text-muted">Local Company ID</div>
                            <div class="fw-bold text-primary" id="decCompanyId"></div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-muted">Mobile</div>
                            <div class="fw-semibold text-dark" id="decMobile"></div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-muted">GSTIN</div>
                            <div class="fw-semibold font-monospace text-dark" id="decGstin"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted">Location (City / State)</div>
                            <div class="fw-semibold text-dark" id="decLocation"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted">Previous Licenses for this Company</div>
                            <div class="fw-semibold" id="decPrevInfo"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Validity & Payment Metadata -->
            <div class="p-3 bg-light border rounded-3 mb-3">
                <label class="form-label small fw-bold mb-2">Select Barcode License Validity <span class="text-danger">*</span></label>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <input type="hidden" name="validity_type" id="bcValidityTypeInput" value="lifetime">
                    <button type="button" class="btn btn-sm btn-primary bc-val-btn" data-vtype="lifetime">Lifetime (One-Time)</button>
                    <button type="button" class="btn btn-sm btn-outline-primary bc-val-btn" data-vtype="1_year">1 Year</button>
                    <button type="button" class="btn btn-sm btn-outline-primary bc-val-btn" data-vtype="6_months">6 Months</button>
                    <button type="button" class="btn btn-sm btn-outline-primary bc-val-btn" data-vtype="1_month">1 Month</button>
                    <button type="button" class="btn btn-sm btn-outline-primary bc-val-btn" data-vtype="custom">Custom Date</button>
                </div>

                <div class="row g-3">
                    <div class="col-md-3 d-none" id="bcCustomExpiryWrap">
                        <label class="form-label small fw-semibold">Custom Expiry Date <span class="text-danger">*</span></label>
                        <input type="text" name="expiry_date" id="bcCustomExpiryInput" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Amount Collected (₹)</label>
                        <input type="number" step="0.01" min="0" name="amount_collected" class="form-control form-control-sm" value="0.00" placeholder="e.g. 1500.00">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Payment Reference / UTR</label>
                        <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="UPI / Bank Ref #">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Admin Notes</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional note">
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" id="btnGenerateBcLicense" class="btn btn-primary fw-bold px-4" disabled>
                    <i class="bi bi-key-fill me-1"></i> Generate Signed Barcode License Key
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Issued Barcode Licenses History -->
<div class="card-custom">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-list-ul me-1 text-primary"></i> Issued Offline Barcode Licenses (<?= count($licenses ?? []) ?>)</span>
        <form method="GET" action="<?= url('/sakadmin/barcode-licenses') ?>" class="d-flex gap-2">
            <input type="search" name="search" class="form-control form-control-sm" style="min-width:240px;" placeholder="Search company, System ID, mobile..." value="<?= e($search ?? '') ?>">
            <button type="submit" class="btn btn-sm btn-primary">Search</button>
            <?php if (!empty($search)): ?>
                <a href="<?= url('/sakadmin/barcode-licenses') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" style="font-size:0.85rem;">
                <thead>
                    <tr>
                        <th>License ID</th>
                        <th>Company Details</th>
                        <th>System ID</th>
                        <th>License Key</th>
                        <th>Validity</th>
                        <th class="text-end">Amount</th>
                        <th class="text-center">Status</th>
                        <th>Issued On</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($licenses)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No Offline Barcode Licenses issued yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($licenses as $lic): ?>
                            <tr class="<?= ($lic['status'] ?? '') === 'revoked' ? 'table-danger opacity-75' : '' ?>">
                                <td class="fw-bold"><?= e($lic['license_id']) ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($lic['company_name']) ?> <span class="badge bg-light text-dark border">#<?= (int)$lic['company_local_id'] ?></span></div>
                                    <div class="small text-muted">
                                        <?= e($lic['mobile'] ?: '—') ?>
                                        <?= !empty($lic['gstin']) ? ' · GST: ' . e($lic['gstin']) : '' ?>
                                        <?= !empty($lic['state']) ? ' · ' . e(trim(($lic['city'] ? $lic['city'] . ', ' : '') . $lic['state'])) : '' ?>
                                    </div>
                                </td>
                                <td class="font-monospace small"><?= e($lic['system_id']) ?></td>
                                <td>
                                    <code class="fw-bold text-primary"><?= e($lic['license_key']) ?></code>
                                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1 ms-1 btn-copy-row-bc" data-key="<?= e($lic['license_key']) ?>" title="Copy Key">
                                        <i class="bi bi-clipboard"></i>
                                    </button>
                                </td>
                                <td>
                                    <?php if (($lic['validity_type'] ?? '') === 'lifetime' || empty($lic['expiry_date'])): ?>
                                        <span class="badge bg-primary-subtle text-primary border">Lifetime</span>
                                    <?php else: ?>
                                        <span class="small">Till <?= formatDate($lic['expiry_date']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= formatCurrency($lic['amount_collected'] ?? 0) ?></td>
                                <td class="text-center">
                                    <?php if (($lic['status'] ?? '') === 'revoked'): ?>
                                        <span class="badge bg-danger">Revoked</span>
                                    <?php elseif (!empty($lic['expiry_date']) && $lic['expiry_date'] < date('Y-m-d')): ?>
                                        <span class="badge bg-warning text-dark">Expired</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e(date('d-m-Y H:i', strtotime((string)$lic['created_at']))) ?></td>
                                <td class="text-center">
                                    <?php if (($lic['status'] ?? '') === 'active'): ?>
                                        <form method="POST" action="<?= url('/sakadmin/barcode-licenses/revoke/' . (int)$lic['id']) ?>" class="d-inline" onsubmit="return confirm('Mark Barcode license <?= e($lic['license_id']) ?> as revoked?');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2">Revoke</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function() {
    const reqInput = document.getElementById('bcRequestCodeInput');
    const decodeBtn = document.getElementById('btnDecodeBcKey');
    const errEl = document.getElementById('bcDecodeError');
    const cardEl = document.getElementById('bcDecodedCompanyCard');
    const genBtn = document.getElementById('btnGenerateBcLicense');
    const csrfToken = document.querySelector('#bcLicenseGenForm input[name="_token"]')?.value || '';

    async function decodeRequestKey() {
        const val = (reqInput?.value || '').trim();
        errEl.classList.add('d-none');
        cardEl.classList.add('d-none');
        genBtn.disabled = true;
        if (!val) return;

        try {
            const fd = new FormData();
            fd.append('_token', csrfToken);
            fd.append('request_code', val);
            const r = await fetch('<?= url('/sakadmin/barcode-licenses/decode') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const res = await r.json();
            if (!r.ok || !res.success || !res.data) {
                errEl.textContent = (res && res.message) ? res.message : 'Unable to decode Unique Key.';
                errEl.classList.remove('d-none');
                return;
            }
            const d = res.data;
            document.getElementById('decSystemIdBadge').textContent = d.system_id || '';
            document.getElementById('decCompanyName').textContent = d.company_name || '';
            document.getElementById('decCompanyId').textContent = '#' + (d.company_id || '');
            document.getElementById('decMobile').textContent = d.mobile || '—';
            document.getElementById('decGstin').textContent = d.gstin || '—';
            const loc = [d.city, d.state].filter(Boolean).join(', ');
            document.getElementById('decLocation').textContent = loc || '—';

            const prev = Array.isArray(d.existing_licenses) ? d.existing_licenses : [];
            const prevEl = document.getElementById('decPrevInfo');
            if (prev.length > 0) {
                prevEl.innerHTML = `<span class="text-warning-emphasis">${prev.length} license(s) previously issued (Latest: <code>${prev[0].license_key}</code> — ${prev[0].status})</span>`;
            } else {
                prevEl.innerHTML = '<span class="text-success">First-time activation for this company</span>';
            }

            cardEl.classList.remove('d-none');
            genBtn.disabled = false;
        } catch (e) {
            errEl.textContent = 'Decode request failed: ' + e.message;
            errEl.classList.remove('d-none');
        }
    }

    if (decodeBtn) decodeBtn.addEventListener('click', decodeRequestKey);
    let decodeTimer = null;
    if (reqInput) {
        reqInput.addEventListener('input', () => {
            clearTimeout(decodeTimer);
            decodeTimer = setTimeout(decodeRequestKey, 280);
        });
        reqInput.addEventListener('paste', () => {
            setTimeout(decodeRequestKey, 80);
        });
    }

    // Validity duration buttons
    const vInput = document.getElementById('bcValidityTypeInput');
    const customWrap = document.getElementById('bcCustomExpiryWrap');
    const customInp = document.getElementById('bcCustomExpiryInput');
    document.querySelectorAll('.bc-val-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.bc-val-btn').forEach(b => {
                b.classList.remove('btn-primary');
                b.classList.add('btn-outline-primary');
            });
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary');
            const vt = btn.getAttribute('data-vtype') || 'lifetime';
            vInput.value = vt;
            const isCustom = (vt === 'custom');
            customWrap.classList.toggle('d-none', !isCustom);
            if (customInp) customInp.required = isCustom;
        });
    });

    // Copy buttons
    const copyNewBtn = document.getElementById('btnCopyNewBcLic');
    if (copyNewBtn) {
        copyNewBtn.addEventListener('click', () => {
            const box = document.getElementById('generatedBcLicenseKeyBox');
            if (!box) return;
            navigator.clipboard?.writeText(box.value);
            copyNewBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied!';
            setTimeout(() => { copyNewBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy Barcode License Key'; }, 1600);
        });
    }
    document.querySelectorAll('.btn-copy-row-bc').forEach(btn => {
        btn.addEventListener('click', () => {
            const k = btn.getAttribute('data-key') || '';
            navigator.clipboard?.writeText(k);
            btn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
            setTimeout(() => { btn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1400);
        });
    });
})();
</script>
