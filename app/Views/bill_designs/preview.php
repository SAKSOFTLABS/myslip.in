<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 no-print">
    <div class="d-flex align-items-center gap-3">
        <a href="<?= url('/settings/bill-designs') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Gallery
        </a>
        <div>
            <h4 class="fw-bold mb-0">Preview: <?= e($template['name']) ?></h4>
            <div class="small text-muted">
                Category: <span class="badge bg-light text-dark border me-2"><?= e($template['category']) ?></span>
                Paper Size: <span class="badge bg-secondary-subtle text-secondary me-2"><?= e($template['paper_size']) ?></span>
                Version: <span class="text-muted">v<?= e($template['version']) ?></span>
            </div>
        </div>
    </div>

    <!-- Actions -->
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Sample
        </button>

        <?php if ($isActive): ?>
            <span class="btn btn-sm btn-success fw-bold disabled">
                <i class="bi bi-check2-circle me-1"></i> Active Design
            </span>
        <?php elseif ($hasAccess): ?>
            <form method="POST" action="<?= url('/settings/bill-designs/activate/' . $template['id']) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-primary fw-bold">
                    <i class="bi bi-lightning-charge-fill me-1"></i> Activate This Design
                </button>
            </form>
        <?php else: ?>
            <?php if (!empty($razorpayAvailable) && (float)($template['price'] ?? 0) > 0): ?>
                <button type="button"
                        class="btn btn-sm btn-primary fw-bold btn-razorpay-design shadow-sm"
                        data-template-id="<?= (int)$template['id'] ?>"
                        data-template-name="<?= e($template['name']) ?>">
                    <i class="bi bi-lightning-charge-fill me-1"></i> Buy &amp; Unlock Now (₹<?= number_format((float)$template['price']) ?>)
                </button>
            <?php endif; ?>
            <a href="<?= e($whatsappUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-<?= (!empty($razorpayAvailable) && (float)($template['price'] ?? 0) > 0) ? 'outline-success' : 'success fw-bold' ?>" <?= (empty($razorpayAvailable) || (float)($template['price'] ?? 0) <= 0) ? 'style="background-color: #25D366; border-color: #25D366;"' : '' ?>>
                <i class="bi bi-whatsapp me-1"></i> <?= (!empty($razorpayAvailable) && (float)($template['price'] ?? 0) > 0) ? 'WhatsApp Support' : 'Contact on WhatsApp for Activation' ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Preview Information Callout -->
<div class="alert alert-info d-flex align-items-center justify-content-between mb-4 no-print shadow-sm" role="alert">
    <div class="d-flex align-items-center gap-2">
        <i class="bi bi-info-circle-fill fs-5 text-primary"></i>
        <div>
            <strong>Interactive Company Sample Preview:</strong> 
            This live preview renders your registered company name, address, phone, GSTIN, and banking information with sample line items.
        </div>
    </div>
    <div>
        <?php if ($template['pricing_type'] === 'paid'): ?>
            <span class="badge bg-warning text-dark fs-6 px-3 py-1 fw-bold">PAID (<?= ((float)$template['price'] > 0) ? formatCurrency($template['price']) : 'Contact for Price' ?>)</span>
        <?php else: ?>
            <span class="badge bg-success fs-6 px-3 py-1 fw-bold">FREE TEMPLATE</span>
        <?php endif; ?>
    </div>
</div>

<!-- Template Canvas Container -->
<div class="preview-bill-canvas mx-auto shadow-lg rounded-3 mb-5" style="max-width: 900px; background-color: #525659; padding: 24px 15px; display: flex; justify-content: center; overflow-x: auto; border: 1px solid #475569;">
    <?php
    // Inject the resolved invoice template view with sample sale and authenticated company
    \App\Core\View::partial($templateView, [
        'sale' => $sampleSale,
        'company' => $company,
        'settings' => $settings,
        'template' => $template,
        'format' => $template['paper_size'] ?? 'A4',
        'isPreview' => true
    ]);
    ?>
</div>

<div class="text-center no-print pb-5">
    <a href="<?= url('/settings/bill-designs') ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Return to Bill Designs Gallery
    </a>
</div>

<?php if (!empty($razorpayAvailable) && !$isActive && !$hasAccess && (float)($template['price'] ?? 0) > 0): ?>
<div id="rzpPreviewOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center no-print" style="background: rgba(15, 23, 42, 0.72); z-index: 9999;">
    <div class="bg-white rounded-4 p-4 text-center shadow-lg" style="max-width: 360px;">
        <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
        <h6 class="fw-bold mb-1">Unlocking &amp; Activating Bill Design...</h6>
        <p class="text-muted small mb-0">Please wait while we verify your Razorpay payment.</p>
    </div>
</div>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = '<?= e(\App\Core\Security::generateCsrfToken()) ?>';
    const overlay = document.getElementById('rzpPreviewOverlay');

    function setOverlay(show) {
        if (!overlay) return;
        overlay.classList.toggle('d-none', !show);
        overlay.classList.toggle('d-flex', show);
    }

    document.querySelectorAll('.btn-razorpay-design').forEach(btn => {
        btn.addEventListener('click', async function() {
            if (typeof Razorpay === 'undefined') {
                alert('Razorpay checkout script failed to load. Please refresh and try again.');
                return;
            }
            const templateId = this.dataset.templateId;
            const origHtml = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating Order...';

            try {
                const res = await fetch('<?= url('/razorpay/order/bill-design/') ?>' + encodeURIComponent(templateId), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ _token: csrfToken })
                });
                const json = await res.json();
                if (!json.success || !json.data || !json.data.order_id) {
                    throw new Error(json.message || 'Unable to create Razorpay order.');
                }

                const d = json.data;
                const rzp = new Razorpay({
                    key: d.key_id,
                    amount: d.amount_paise,
                    currency: d.currency || 'INR',
                    name: d.name || 'MYSLIP.IN',
                    description: d.description || 'Bill Design Purchase',
                    order_id: d.order_id,
                    prefill: d.prefill || {},
                    notes: d.notes || {},
                    theme: { color: '#2563eb' },
                    handler: async function(response) {
                        setOverlay(true);
                        try {
                            const vRes = await fetch('<?= url('/razorpay/verify') ?>', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrfToken
                                },
                                body: JSON.stringify({
                                    _token: csrfToken,
                                    razorpay_order_id: response.razorpay_order_id,
                                    razorpay_payment_id: response.razorpay_payment_id,
                                    razorpay_signature: response.razorpay_signature
                                })
                            });
                            const vJson = await vRes.json();
                            if (!vJson.success) {
                                throw new Error(vJson.message || 'Payment verification failed.');
                            }
                            window.location.href = (vJson.data && vJson.data.redirect_url) ? vJson.data.redirect_url : '<?= url('/settings/bill-designs') ?>';
                        } catch (vErr) {
                            setOverlay(false);
                            alert(vErr.message || 'Verification failed. Contact support with Payment ID: ' + (response.razorpay_payment_id || ''));
                        }
                    },
                    modal: {
                        ondismiss: function() {
                            btn.disabled = false;
                            btn.innerHTML = origHtml;
                        }
                    }
                });

                rzp.on('payment.failed', function(failResp) {
                    const desc = (failResp && failResp.error && failResp.error.description) ? failResp.error.description : 'Payment failed or cancelled.';
                    alert('Razorpay Payment Failed: ' + desc);
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                });

                rzp.open();
            } catch (err) {
                alert(err.message || 'Could not start Razorpay checkout.');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    });
});
</script>
<?php endif; ?>
