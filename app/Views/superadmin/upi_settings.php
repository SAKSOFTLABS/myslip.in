<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-credit-card-2-front-fill text-primary me-2"></i>Payment Gateway &amp; UPI QR Settings</h4>
        <p class="text-muted small mb-0">Configure Razorpay for instant auto-activation (Subscriptions, Renewals &amp; Paid Bill Designs) and manual Dynamic UPI QR payments.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/sakadmin/subscription-payments?tab=razorpay') ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-lightning-charge-fill me-1"></i> Razorpay Ledger
        </a>
        <a href="<?= url('/sakadmin/subscription-payments') ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-patch-check me-1"></i> UPI Verifications Queue
        </a>
    </div>
</div>

<!-- RAZORPAY PAYMENT GATEWAY SETTINGS (LIVE / TEST) -->
<?php
$rzpEnabled = !empty($settings['razorpay_enabled']);
$rzpMode = ($razorpayConfig['mode'] ?? ($settings['razorpay_mode'] ?? 'live')) === 'test' ? 'test' : 'live';
$rzpKeyId = (string)($settings['razorpay_key_id'] ?? '');
?>
<div class="card-custom mb-4 border-primary-subtle">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold d-flex align-items-center gap-2">
            <i class="bi bi-lightning-charge-fill text-primary"></i>
            <span>Razorpay Payment Gateway &mdash; Instant Auto-Activation</span>
            <?php if ($rzpEnabled && $rzpKeyId !== '' && !empty($hasRazorpaySecret)): ?>
                <span class="badge <?= $rzpMode === 'live' ? 'bg-success' : 'bg-warning text-dark' ?>">
                    <?= strtoupper($rzpMode) ?> ACTIVE
                </span>
            <?php else: ?>
                <span class="badge bg-secondary">DISABLED</span>
            <?php endif; ?>
        </div>
        <div class="small text-muted">
            Supports: <strong>Subscription Upgrades</strong> &bull; <strong>Plan Renewals</strong> &bull; <strong>Paid Bill Designs</strong>
        </div>
    </div>
    <div class="card-body">
        <form action="<?= url('/sakadmin/subscription-settings/razorpay') ?>" method="POST" id="razorpaySettingsForm">
            <?= csrf_field() ?>

            <div class="p-3 rounded-3 border bg-light mb-4 d-flex justify-content-between align-items-center">
                <div>
                    <div class="fw-bold text-dark">Enable Razorpay Online Checkout</div>
                    <div class="small text-muted">Allow companies to pay via UPI, Cards, NetBanking &amp; Wallets with instant cryptographic verification and automatic plan/design activation.</div>
                </div>
                <div class="form-check form-switch fs-4 m-0">
                    <input class="form-check-input" type="checkbox" role="switch" name="razorpay_enabled" value="1" id="razorpayEnabledSwitch"
                           <?= $rzpEnabled ? 'checked' : '' ?>>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Razorpay Key ID <span class="text-danger">*</span></label>
                    <input type="text" name="razorpay_key_id" id="rzpKeyIdInput" class="form-control font-monospace"
                           value="<?= e($rzpKeyId) ?>"
                           placeholder="rzp_live_xxxxxxxxxxxxxx"
                           maxlength="120" autocomplete="off">
                    <div class="form-text">Mode is auto-detected from prefix (<code>rzp_live_</code> or <code>rzp_test_</code>).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small d-flex justify-content-between">
                        <span>Razorpay Key Secret <span class="text-danger">*</span></span>
                        <?php if (!empty($hasRazorpaySecret)): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Saved securely</span>
                        <?php endif; ?>
                    </label>
                    <input type="password" name="razorpay_key_secret" id="rzpKeySecretInput" class="form-control font-monospace"
                           value=""
                           placeholder="<?= !empty($hasRazorpaySecret) ? '•••••••••••••••••••• (leave blank to keep existing)' : 'Enter Razorpay Key Secret' ?>"
                           maxlength="190" autocomplete="new-password">
                    <div class="form-text">Never exposed to browsers or source code. Leave blank when editing other fields to keep the saved secret.</div>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label fw-semibold small d-flex justify-content-between">
                        <span>Webhook Secret <span class="text-muted fw-normal">(Recommended for Fail-Safe Auto-Activation)</span></span>
                        <?php if (!empty($hasWebhookSecret)): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Configured</span>
                        <?php endif; ?>
                    </label>
                    <input type="password" name="razorpay_webhook_secret" id="rzpWebhookSecretInput" class="form-control font-monospace"
                           value=""
                           placeholder="<?= !empty($hasWebhookSecret) ? '•••••••••••••••• (leave blank to keep existing)' : 'Optional secret set in Razorpay Dashboard -> Webhooks' ?>"
                           maxlength="190" autocomplete="new-password">
                    <div class="form-text">Protects against browser close/network drop after UPI debit.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Webhook Endpoint URL (Paste in Razorpay Dashboard)</label>
                    <div class="input-group">
                        <input type="text" id="rzpWebhookUrlInput" class="form-control form-control-sm font-monospace bg-light"
                               value="<?= e($webhookUrl ?? '') ?>" readonly>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnCopyWebhookUrl">
                            <i class="bi bi-clipboard"></i> Copy
                        </button>
                    </div>
                    <div class="form-text">Subscribe to events: <code>payment.captured</code> and <code>order.paid</code>.</div>
                </div>
            </div>

            <div id="rzpTestAlert" class="alert small py-2 d-none mb-3"></div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="btnTestRazorpay">
                    <i class="bi bi-plug-fill me-1"></i> Test Razorpay API Connection
                </button>
                <button type="submit" class="btn btn-primary fw-semibold px-4 shadow-sm">
                    <i class="bi bi-shield-check me-1"></i> Save Razorpay Settings
                </button>
            </div>
        </form>
    </div>
</div>

<div class="row g-4">
    <!-- Left: Configuration Form -->
    <div class="col-lg-7">
        <div class="card-custom">
            <div class="card-header fw-bold">
                <i class="bi bi-sliders text-primary me-2"></i>UPI QR Receiver Configuration
            </div>
            <div class="card-body">
                <form action="<?= url('/sakadmin/subscription-settings/upi') ?>" method="POST" id="upiSettingsForm">
                    <?= csrf_field() ?>

                    <div class="p-3 rounded-3 border bg-light mb-4 d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-bold text-dark">Enable Dynamic UPI QR Payment</div>
                            <div class="small text-muted">Show the "Pay via UPI QR" option on tenant subscription upgrade pages.</div>
                        </div>
                        <div class="form-check form-switch fs-4 m-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="upi_enabled" value="1" id="upiEnabledSwitch"
                                   <?= !empty($settings['upi_enabled']) ? 'checked' : '' ?>>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">UPI ID / VPA <span class="text-danger">*</span></label>
                            <input type="text" name="upi_id" id="upiIdInput" class="form-control"
                                   value="<?= e($settings['upi_id'] ?? '') ?>"
                                   placeholder="e.g., myslip@okhdfcbank"
                                   maxlength="100">
                            <div class="form-text">Format: <code>handle@bank</code> (e.g. <code>yourbusiness@icici</code>)</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Payee / Merchant Name <span class="text-danger">*</span></label>
                            <input type="text" name="payee_name" id="payeeNameInput" class="form-control"
                                   value="<?= e($settings['payee_name'] ?? 'MYSLIP.IN') ?>"
                                   placeholder="e.g., MYSLIP TECHNOLOGIES"
                                   maxlength="120" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Payment Support WhatsApp Number <span class="text-muted fw-normal">(Optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-whatsapp text-success"></i></span>
                            <input type="text" name="support_whatsapp" class="form-control"
                                   value="<?= e($settings['support_whatsapp'] ?? '') ?>"
                                   placeholder="919876543210 (with country code, no spaces)"
                                   maxlength="25">
                        </div>
                        <div class="form-text">If set, tenants can tap a WhatsApp support link on the UPI checkout page for payment assistance.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Payment Instructions (Shown to Tenant on Checkout)</label>
                        <textarea name="payment_instructions" rows="5" class="form-control"
                                  placeholder="Step-by-step instructions for scanning the QR and submitting the UTR..."><?= e($settings['payment_instructions'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <div class="small text-muted">
                            <?php if (!empty($settings['updated_at'])): ?>
                                Last updated: <strong><?= date('d M Y, h:i A', strtotime($settings['updated_at'])) ?></strong>
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-primary fw-semibold px-4 shadow-sm">
                            <i class="bi bi-save me-1"></i> Save UPI Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right: Live Server-Generated Dynamic QR Preview -->
    <div class="col-lg-5">
        <div class="card-custom h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-eye text-primary me-2"></i>Live Dynamic QR Preview</span>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Local Server SVG</span>
            </div>
            <div class="card-body text-center d-flex flex-column justify-content-between">
                <div>
                    <p class="small text-muted mb-3">Generated locally on your server (zero external QR websites). Scan with any UPI app to verify payee &amp; amount.</p>

                    <div class="input-group input-group-sm mx-auto mb-3" style="max-width: 240px;">
                        <span class="input-group-text">Preview ₹</span>
                        <input type="number" id="previewAmountInput" class="form-control" value="1999.00" min="1" step="1">
                        <button type="button" class="btn btn-outline-primary" id="btnRefreshPreview">
                            <i class="bi bi-arrow-clockwise"></i> Preview
                        </button>
                    </div>

                    <div id="qrPreviewBox" class="d-inline-flex align-items-center justify-content-center p-3 bg-white border rounded-4 shadow-sm mb-3" style="min-width: 236px; min-height: 236px;">
                        <?php if (!empty($previewQrSvg)): ?>
                            <?= $previewQrSvg ?>
                        <?php else: ?>
                            <div class="text-muted small px-3">
                                <i class="bi bi-qr-code fs-1 d-block mb-2 opacity-25"></i>
                                Enter a valid UPI ID to preview your dynamic QR code.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div id="qrPreviewError" class="alert alert-warning small py-2 d-none"></div>

                    <div class="small fw-semibold text-dark" id="previewPayeeLabel"><?= e($settings['payee_name'] ?? 'MYSLIP.IN') ?></div>
                    <div class="small text-primary mb-2" id="previewUpiLabel"><?= e($settings['upi_id'] ?: 'Not configured yet') ?></div>
                </div>

                <div class="text-start bg-light rounded-3 p-2 border mt-2">
                    <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.68rem;">Generated UPI Payment URI</div>
                    <code id="previewUriCode" class="small text-break text-dark"><?= e($previewUri ?: 'upi://pay?pa=...&cu=INR') ?></code>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const upiInput = document.getElementById('upiIdInput');
    const payeeInput = document.getElementById('payeeNameInput');
    const amtInput = document.getElementById('previewAmountInput');
    const box = document.getElementById('qrPreviewBox');
    const errBox = document.getElementById('qrPreviewError');
    const uriCode = document.getElementById('previewUriCode');
    const payeeLbl = document.getElementById('previewPayeeLabel');
    const upiLbl = document.getElementById('previewUpiLabel');
    let timer = null;

    function loadPreview() {
        const upi = upiInput.value.trim();
        const payee = payeeInput.value.trim() || 'MYSLIP.IN';
        const amt = parseFloat(amtInput.value) || 1999;

        payeeLbl.textContent = payee;
        upiLbl.textContent = upi || 'Not configured yet';

        if (!upi) {
            errBox.classList.add('d-none');
            box.innerHTML = '<div class="text-muted small px-3"><i class="bi bi-qr-code fs-1 d-block mb-2 opacity-25"></i>Enter a valid UPI ID to preview your dynamic QR code.</div>';
            uriCode.textContent = 'upi://pay?pa=...&cu=INR';
            return;
        }

        const qs = new URLSearchParams({ upi_id: upi, payee_name: payee, amount: amt.toFixed(2) });
        fetch('<?= url('/sakadmin/subscription-settings/upi/preview') ?>?' + qs.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                errBox.textContent = res.message || 'Invalid UPI ID.';
                errBox.classList.remove('d-none');
                return;
            }
            errBox.classList.add('d-none');
            box.innerHTML = res.data.qr_svg;
            uriCode.textContent = res.data.upi_uri;
        })
        .catch(() => {
            errBox.textContent = 'Could not generate preview.';
            errBox.classList.remove('d-none');
        });
    }

    function schedulePreview() {
        clearTimeout(timer);
        timer = setTimeout(loadPreview, 350);
    }

    upiInput.addEventListener('input', schedulePreview);
    payeeInput.addEventListener('input', schedulePreview);
    document.getElementById('btnRefreshPreview').addEventListener('click', loadPreview);

    // Copy Razorpay Webhook URL
    const btnCopyWh = document.getElementById('btnCopyWebhookUrl');
    if (btnCopyWh) {
        btnCopyWh.addEventListener('click', function() {
            const inp = document.getElementById('rzpWebhookUrlInput');
            if (!inp) return;
            navigator.clipboard.writeText(inp.value).then(() => {
                const orig = btnCopyWh.innerHTML;
                btnCopyWh.innerHTML = '<i class="bi bi-check2 text-success"></i> Copied';
                setTimeout(() => btnCopyWh.innerHTML = orig, 1800);
            });
        });
    }

    // Test Razorpay API Connection (Read-Only)
    const btnTestRzp = document.getElementById('btnTestRazorpay');
    const rzpAlert = document.getElementById('rzpTestAlert');
    if (btnTestRzp && rzpAlert) {
        btnTestRzp.addEventListener('click', function() {
            const origHtml = btnTestRzp.innerHTML;
            btnTestRzp.disabled = true;
            btnTestRzp.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Testing...';
            rzpAlert.classList.add('d-none');

            const fd = new FormData();
            fd.append('_token', '<?= e(\App\Core\Security::generateCsrfToken()) ?>');
            fd.append('razorpay_key_id', (document.getElementById('rzpKeyIdInput')?.value || '').trim());
            fd.append('razorpay_key_secret', (document.getElementById('rzpKeySecretInput')?.value || '').trim());

            fetch('<?= url('/sakadmin/subscription-settings/razorpay/test') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(r => r.json())
            .then(res => {
                rzpAlert.classList.remove('d-none', 'alert-success', 'alert-danger');
                if (res.success) {
                    rzpAlert.classList.add('alert-success');
                    rzpAlert.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> ' + (res.message || 'Connected to Razorpay API!');
                } else {
                    rzpAlert.classList.add('alert-danger');
                    rzpAlert.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + (res.message || 'Connection failed.');
                }
            })
            .catch(() => {
                rzpAlert.classList.remove('d-none', 'alert-success');
                rzpAlert.classList.add('alert-danger');
                rzpAlert.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> Network error while testing Razorpay connection.';
            })
            .finally(() => {
                btnTestRzp.disabled = false;
                btnTestRzp.innerHTML = origHtml;
            });
        });
    }
});
</script>
