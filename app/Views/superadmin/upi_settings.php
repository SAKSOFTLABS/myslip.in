<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-qr-code-scan text-primary me-2"></i>Subscription Payment Settings &mdash; UPI QR</h4>
        <p class="text-muted small mb-0">Configure your dynamic UPI QR receiver details for company subscription upgrades. Changes apply automatically to all future checkout QRs.</p>
    </div>
    <a href="<?= url('/sakadmin/subscription-payments') ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-patch-check me-1"></i> Payment Verifications Queue
    </a>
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
});
</script>
