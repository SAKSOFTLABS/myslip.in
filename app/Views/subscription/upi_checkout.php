<?php
$ref = $paymentRequest['payment_reference'];
$upiId = $paymentRequest['upi_id_snapshot'];
$payeeName = $paymentRequest['payee_name_snapshot'];
$amount = (float)$paymentRequest['amount'];
$upiUri = (string)$paymentRequest['upi_uri'];
$durationDays = (int)$paymentRequest['duration_days'];
$cycleLabel = ucfirst((string)$paymentRequest['billing_cycle']);
$instructionsLines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($upiSettings['payment_instructions'] ?? ''))));
$supportWa = preg_replace('/[^0-9]/', '', (string)($upiSettings['support_whatsapp'] ?? ''));
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-qr-code-scan text-primary me-2"></i>UPI QR Subscription Checkout</h4>
        <p class="text-muted small mb-0">Complete your payment securely via any UPI app and submit the transaction reference (UTR) for verification.</p>
    </div>
    <a href="<?= url('/subscription/plans') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Plans
    </a>
</div>

<div class="row g-4">
    <!-- Left Column: Dynamic QR Code & Payment Details -->
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-upc-scan text-primary me-2"></i>Step 1: Scan &amp; Pay via UPI</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">INR Only</span>
            </div>
            <div class="card-body p-4">
                <!-- Plan & Amount Highlight -->
                <div class="p-3 rounded-3 bg-light border mb-4">
                    <div class="row align-items-center g-2">
                        <div class="col-7">
                            <div class="text-muted small">Selected Plan</div>
                            <div class="fw-bold fs-5 text-dark"><?= e($plan['name']) ?></div>
                            <div class="small text-muted">Duration: <strong><?= $durationDays ?> Days</strong> (<?= e($cycleLabel) ?>)</div>
                        </div>
                        <div class="col-5 text-end">
                            <div class="text-muted small">Payable Amount</div>
                            <div class="fw-bold fs-3 text-primary">₹<?= number_format($amount, 2) ?></div>
                        </div>
                    </div>
                </div>

                <!-- Dynamic SVG QR Box -->
                <div class="text-center mb-4">
                    <div class="d-inline-block p-3 bg-white border border-2 border-primary-subtle rounded-4 shadow-sm">
                        <?= $qrSvg ?>
                    </div>
                    <div class="mt-2 small text-muted">
                        Scan using <strong>Google Pay · PhonePe · Paytm · BHIM · Any UPI App</strong>
                    </div>

                    <!-- Mobile-Friendly Open UPI App Deep Link -->
                    <div class="mt-3 d-flex flex-wrap justify-content-center gap-2">
                        <a href="<?= e($upiUri) ?>" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm">
                            <i class="bi bi-phone-vibrate me-1"></i> Open UPI App / Pay Now
                        </a>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="btnCopyUpiId" data-copy="<?= e($upiId) ?>">
                            <i class="bi bi-clipboard me-1"></i> Copy UPI ID
                        </button>
                    </div>
                </div>

                <!-- Payee & Reference Details -->
                <div class="border rounded-3 p-3 small mb-3">
                    <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                        <span class="text-muted">Payee Name</span>
                        <strong class="text-dark"><?= e($payeeName) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                        <span class="text-muted">UPI ID / VPA</span>
                        <span class="d-inline-flex align-items-center gap-2">
                            <code class="fw-bold text-primary fs-6"><?= e($upiId) ?></code>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-1">
                        <span class="text-muted">Payment Reference</span>
                        <span class="d-inline-flex align-items-center gap-2">
                            <code class="fw-bold text-dark" id="paymentRefCode"><?= e($ref) ?></code>
                            <button type="button" class="btn btn-link btn-sm p-0 text-secondary" id="btnCopyRef" data-copy="<?= e($ref) ?>" title="Copy Reference">
                                <i class="bi bi-clipboard"></i>
                            </button>
                        </span>
                    </div>
                </div>

                <!-- Payment Instructions -->
                <?php if (!empty($instructionsLines)): ?>
                <div class="bg-primary-subtle bg-opacity-25 border border-primary-subtle rounded-3 p-3 small">
                    <div class="fw-bold text-primary mb-2"><i class="bi bi-info-circle-fill me-1"></i>Payment Instructions</div>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($instructionsLines as $line): ?>
                            <li class="mb-1"><?= e(preg_replace('/^\d+\.\s*/', '', $line)) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if (!empty($supportWa)): ?>
                <div class="mt-3 text-center">
                    <a href="https://api.whatsapp.com/send?phone=<?= e($supportWa) ?>&text=<?= rawurlencode("Hello MYSLIP Support, I need assistance with subscription payment reference {$ref} for {$plan['name']} plan (₹" . number_format($amount, 2) . ").") ?>"
                       target="_blank" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-whatsapp me-1"></i> Payment Support on WhatsApp
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column: Step 2 Payment Submission Form -->
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="bi bi-send-check text-success me-2"></i>Step 2: Submit Payment Confirmation</span>
                <?php if (!empty($alreadyPending)): ?>
                    <span class="badge bg-warning text-dark">Pending Verification</span>
                <?php else: ?>
                    <span class="badge bg-light text-muted border">Verification Required</span>
                <?php endif; ?>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($alreadyPending)): ?>
                    <div class="alert alert-warning border-warning mb-4">
                        <h6 class="fw-bold mb-1"><i class="bi bi-hourglass-split me-1"></i>Payment Already Submitted</h6>
                        <p class="small mb-0">
                            You have already submitted payment details for the <strong><?= e($plan['name']) ?></strong> plan. Our Super Admin team is reviewing it and will activate your subscription once payment receipt is confirmed.
                        </p>
                    </div>

                    <div class="border rounded-3 p-3 small bg-light mb-4">
                        <div class="d-flex justify-content-between py-1 border-bottom">
                            <span class="text-muted">Payment Reference</span>
                            <code><?= e($paymentRequest['payment_reference']) ?></code>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-bottom">
                            <span class="text-muted">Submitted UTR</span>
                            <strong><?= e($paymentRequest['utr_number']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-bottom">
                            <span class="text-muted">Payment Date</span>
                            <strong><?= !empty($paymentRequest['payment_date']) ? date('d M Y', strtotime($paymentRequest['payment_date'])) : '—' ?></strong>
                        </div>
                        <div class="d-flex justify-content-between py-1">
                            <span class="text-muted">Current Status</span>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">PENDING VERIFICATION</span>
                        </div>
                    </div>

                    <a href="<?= url('/subscription/plans#payment-history') ?>" class="btn btn-outline-primary w-100">
                        <i class="bi bi-clock-history me-1"></i> View Payment History
                    </a>
                <?php else: ?>
                    <div class="alert alert-light border small mb-4">
                        <i class="bi bi-shield-check text-primary me-1"></i>
                        After completing the UPI transfer of <strong>₹<?= number_format($amount, 2) ?></strong>, submit your UTR / Transaction Reference Number below. Your subscription will activate once verified by our administrator.
                    </div>

                    <form action="<?= url('/subscription/upi-submit') ?>" method="POST" enctype="multipart/form-data" id="upiSubmitForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="payment_reference" value="<?= e($ref) ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">UPI Transaction ID / UTR / Reference Number <span class="text-danger">*</span></label>
                            <input type="text" name="utr_number" class="form-control" required
                                   minlength="6" maxlength="64"
                                   pattern="[A-Za-z0-9\-_\/]{6,64}"
                                   placeholder="e.g., 434128901234">
                            <div class="form-text">Usually a 12-digit UTR number shown in your UPI payment receipt.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control"
                                   value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Payment Screenshot / Receipt <span class="text-muted fw-normal">(Optional, JPG/PNG/WEBP/PDF, max 5 MB)</span></label>
                            <input type="file" name="payment_proof" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
                            <div class="form-text">Stored privately and accessible only to you and the Super Admin verification team.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Remarks <span class="text-muted fw-normal">(Optional)</span></label>
                            <textarea name="user_remarks" rows="2" class="form-control" maxlength="500"
                                      placeholder="Any notes for the verification team (e.g. paid from partner account)..."></textarea>
                        </div>

                        <button type="submit" class="btn btn-success fw-bold w-100 py-2 shadow-sm" id="btnSubmitUpiProof">
                            <i class="bi bi-check2-circle me-1"></i> Submit Payment for Verification
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function bindCopy(btnId, successLabel) {
        const btn = document.getElementById(btnId);
        if (!btn) return;
        btn.addEventListener('click', function() {
            const val = this.dataset.copy;
            if (!val) return;
            navigator.clipboard.writeText(val).then(() => {
                const orig = this.innerHTML;
                this.innerHTML = '<i class="bi bi-check2 text-success me-1"></i>' + successLabel;
                setTimeout(() => { this.innerHTML = orig; }, 1800);
            });
        });
    }
    bindCopy('btnCopyUpiId', 'Copied!');
    bindCopy('btnCopyRef', '');

    const form = document.getElementById('upiSubmitForm');
    if (form) {
        form.addEventListener('submit', function() {
            const btn = document.getElementById('btnSubmitUpiProof');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Submitting...';
            }
        });
    }
});
</script>
