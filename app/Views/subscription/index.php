<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-star-fill me-2 text-warning"></i> Subscription &amp; SaaS Plans</h4>
        <p class="text-muted small mb-0">Manage your subscription, plan limits, UPI QR renewals, and payment history</p>
    </div>
</div>

<!-- Suspended Company Alert Banner -->
<?php if (!empty($isCompanySuspended)): ?>
<div class="alert alert-danger border-danger shadow-sm d-flex align-items-start gap-3 mb-4">
    <i class="bi bi-exclamation-octagon-fill fs-3 text-danger flex-shrink-0"></i>
    <div>
        <h6 class="fw-bold mb-1">Your Company Account is Currently Suspended</h6>
        <p class="small mb-2">
            Access to billing, inventory, accounting, and reports is paused until your subscription is renewed or reactivated.
            <?php if (!empty($razorpayAvailable)): ?>
                Pay online below via <strong>Razorpay (UPI / Card / NetBanking)</strong> for <strong>instant automatic reactivation</strong><?= !empty($upiAvailable) ? ', or pay via manual UPI QR' : '' ?>.
            <?php elseif (!empty($upiAvailable)): ?>
                You can pay for a plan below via <strong>UPI QR</strong> and submit your UTR for verification, or contact support.
            <?php else: ?>
                You can review our available plans below and contact support to restore full access immediately.
            <?php endif; ?>
        </p>
        <div class="small fw-semibold">
            <i class="bi bi-envelope-fill me-1"></i> Support: <a href="mailto:support@myslip.in" class="alert-link">support@myslip.in</a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Active Subscription Status Banner -->
<?php
$subStatus = strtolower((string)($subscription['status'] ?? 'trial'));
$expiryDisplay = $subscription['expiry_date'] ?? $subscription['trial_expiry_date'] ?? date('Y-m-d', strtotime('+30 days'));
$statusBadgeClass = !empty($isCompanySuspended) || $subStatus === 'suspended' || $subStatus === 'expired'
    ? 'bg-danger-subtle text-danger'
    : ($subStatus === 'trial' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-success-subtle text-success');
$statusBadgeLabel = !empty($isCompanySuspended)
    ? 'Account Suspended'
    : ucfirst($subStatus) . ' Subscription';
?>
<div class="card-custom mb-4 bg-light border">
    <div class="card-body p-4">
        <div class="row align-items-center">
            <div class="col-md-8">
                <span class="badge <?= $statusBadgeClass ?> text-uppercase px-2 py-1 mb-2"><?= e($statusBadgeLabel) ?></span>
                <h4 class="fw-bold mb-1"><?= e($subscription['plan_name'] ?? '30-Day Free Trial') ?> Plan</h4>
                <div class="text-muted small">
                    Valid from <strong><?= formatDate($subscription['start_date'] ?? date('Y-m-d')) ?></strong> to <strong><?= formatDate($expiryDisplay) ?></strong>
                </div>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <div class="display-6 fw-bold <?= (!empty($isCompanySuspended) || $daysRemaining <= 0) ? 'text-danger' : 'text-primary' ?> mb-0"><?= max(0, (int)$daysRemaining) ?></div>
                <div class="small text-muted">Days Remaining in Cycle</div>
            </div>
        </div>
    </div>
</div>

<!-- Pricing Tier Cards -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h5 class="fw-bold mb-0">Available Upgrade &amp; Renewal Plans</h5>
    <?php if (!empty($razorpayAvailable)): ?>
        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
            <i class="bi bi-lightning-charge-fill me-1"></i> Instant Auto-Activation via Razorpay (UPI, Cards, NetBanking)
        </span>
    <?php endif; ?>
</div>
<div id="rzpSubscriptionError" class="alert alert-danger d-none mb-3 small"></div>
<div class="row g-4 mb-5">
    <?php foreach ($plans as $p):
        $isPaidPlan = (float)($p['price'] ?? 0) > 0;
        if (!$isPaidPlan && strtolower((string)$p['slug']) === 'trial') {
            continue;
        }
        $isCurrent = empty($isCompanySuspended) && (($subscription['plan_id'] ?? 0) == $p['id']) && $subStatus === 'active' && $daysRemaining > 0;
    ?>
        <div class="col-md-4">
            <div class="card-custom h-100 <?= $p['is_popular'] ? 'border-primary shadow-sm' : '' ?>">
                <?php if ($p['is_popular']): ?>
                    <div class="bg-primary text-white text-center py-1 small fw-bold">MOST POPULAR</div>
                <?php endif; ?>
                <div class="card-body p-4 text-center d-flex flex-column justify-content-between">
                    <div>
                        <h5 class="fw-bold mb-1"><?= e($p['name']) ?></h5>
                        <div class="my-3">
                            <span class="display-6 fw-bold">₹<?= number_format((float)$p['price']) ?></span>
                            <span class="text-muted small">/ <?= e($p['billing_cycle']) ?></span>
                        </div>
                        <hr>
                        <ul class="list-unstyled text-start small mb-4">
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> <?= !empty($p['max_invoices_month']) ? number_format((float)$p['max_invoices_month']) . ' Invoices / month' : 'Unlimited Invoices' ?></li>
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> <?= !empty($p['max_items']) ? number_format((float)$p['max_items']) . ' Products &amp; Items' : 'Unlimited Products' ?></li>
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> <?= (int)$p['max_users'] ?> User Accounts</li>
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> GST &amp; Non-GST Dynamic Mode</li>
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> A4, A5 &amp; 3-Inch Thermal Print</li>
                            <li class="mb-2"><i class="bi bi-check2 text-success me-2"></i> Double-Entry Accounting Engine</li>
                        </ul>
                    </div>

                    <div class="d-grid gap-2">
                        <?php if (!empty($razorpayAvailable) && $isPaidPlan): ?>
                            <button type="button"
                                    class="btn btn-<?= $p['is_popular'] ? 'primary' : 'success' ?> w-100 fw-bold btn-razorpay-plan shadow-sm"
                                    data-plan-id="<?= (int)$p['id'] ?>"
                                    data-plan-name="<?= e($p['name']) ?>">
                                <i class="bi bi-lightning-charge-fill me-1"></i>
                                <?= $isCurrent ? 'Renew Now (Instant)' : 'Pay Now — ₹' . number_format((float)$p['price']) ?>
                            </button>
                            <?php if (!empty($upiAvailable)): ?>
                                <a href="<?= url('/subscription/upi-checkout/' . $p['id']) ?>"
                                   class="btn btn-outline-secondary btn-sm w-100 fw-semibold">
                                    <i class="bi bi-qr-code-scan me-1"></i>
                                    <?= $isCurrent ? 'Or Renew via Manual UPI QR' : 'Or Pay via Manual UPI QR' ?>
                                </a>
                            <?php endif; ?>
                        <?php elseif (!empty($upiAvailable) && $isPaidPlan): ?>
                            <a href="<?= url('/subscription/upi-checkout/' . $p['id']) ?>"
                               class="btn btn-<?= $p['is_popular'] ? 'primary' : 'outline-primary' ?> w-100 fw-bold">
                                <i class="bi bi-qr-code-scan me-1"></i>
                                <?= $isCurrent ? 'Renew via UPI QR' : 'Pay via UPI QR' ?>
                            </a>
                        <?php elseif (!empty($isCompanySuspended)): ?>
                            <a href="mailto:support@myslip.in?subject=Reactivate%20MYSLIP%20-%20<?= rawurlencode($p['name']) ?>%20Plan" class="btn btn-outline-danger w-100 fw-bold">
                                <i class="bi bi-headset me-1"></i> Contact Support to Activate
                            </a>
                        <?php elseif ($isCurrent): ?>
                            <button class="btn btn-light border w-100 fw-bold" disabled>Current Active Plan</button>
                        <?php else: ?>
                            <form action="<?= url('/subscription/upgrade/' . $p['id']) ?>" method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="billing_cycle" value="<?= e($p['billing_cycle']) ?>">
                                <button type="submit" class="btn btn-<?= $p['is_popular'] ? 'primary' : 'outline-primary' ?> w-100 fw-bold">
                                    Upgrade to <?= e($p['name']) ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Phase 7: Company Subscription Payment History -->
<div class="card-custom" id="payment-history">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-clock-history text-primary me-2"></i>Subscription Payment History</span>
        <span class="badge bg-light text-muted border small"><?= count($paymentHistory ?? []) ?> record(s)</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Payment Reference</th>
                        <th>Plan &amp; Validity</th>
                        <th class="text-end">Amount</th>
                        <th>Method / UTR</th>
                        <th>Date</th>
                        <th class="text-center">Status</th>
                        <th class="pe-4">Remarks / Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($paymentHistory)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="bi bi-receipt fs-3 d-block mb-1 opacity-50"></i>
                                No subscription payment transactions recorded yet.
                            </td>
                        </tr>
                    <?php else: foreach ($paymentHistory as $ph):
                        $st = $ph['status'];
                        $isManualSub = (($ph['source'] ?? '') === 'manual_subscription');
                        $isRazorpay = (($ph['source'] ?? '') === 'razorpay');
                        $stBadge = match ($st) {
                            'PENDING_VERIFICATION' => 'bg-warning-subtle text-warning-emphasis border border-warning',
                            'APPROVED' => 'bg-success-subtle text-success border border-success-subtle',
                            'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            default => 'bg-secondary-subtle text-secondary border',
                        };
                    ?>
                    <tr>
                        <td class="ps-4">
                            <code class="fw-semibold text-dark"><?= e($ph['payment_reference']) ?></code>
                            <?php if ($isRazorpay): ?>
                                <div><span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.68rem;"><i class="bi bi-lightning-charge-fill"></i> Razorpay Online</span></div>
                            <?php elseif ($isManualSub): ?>
                                <div><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.68rem;">Admin Assigned</span></div>
                            <?php elseif (!empty($ph['proof_file_path'])): ?>
                                <div>
                                    <a href="<?= url('/subscription/payments/proof/' . $ph['id']) ?>" target="_blank" class="small text-decoration-none">
                                        <i class="bi bi-paperclip"></i> View Proof
                                    </a>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark"><?= e($ph['plan_name']) ?></div>
                            <?php if (!empty($ph['start_date']) && !empty($ph['expiry_date'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><?= formatDate($ph['start_date']) ?> &rarr; <?= formatDate($ph['expiry_date']) ?> (<?= (int)$ph['duration_days'] ?>d)</div>
                            <?php else: ?>
                                <div class="text-muted" style="font-size: 0.74rem;"><?= (int)$ph['duration_days'] ?> Days</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-bold">₹<?= number_format((float)$ph['amount'], 2) ?></td>
                        <td>
                            <div class="fw-semibold text-dark"><?= e($ph['payment_method_label'] ?? 'UPI QR Payment') ?></div>
                            <?php if (!empty($ph['utr_number'])): ?>
                                <div class="text-muted" style="font-size: 0.74rem;"><?= $isRazorpay ? 'Pay ID' : 'UTR' ?>: <strong><?= e($ph['utr_number']) ?></strong></div>
                            <?php endif; ?>
                            <?php if (!empty($ph['payment_date'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;">Paid: <?= date('d M Y', strtotime($ph['payment_date'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= !empty($ph['submitted_at']) ? date('d M Y, h:i A', strtotime($ph['submitted_at'])) : date('d M Y', strtotime($ph['created_at'])) ?></td>
                        <td class="text-center">
                            <span class="badge <?= $stBadge ?> px-2 py-1"><?= e(($isManualSub || $isRazorpay) ? 'ACTIVATED' : str_replace('_', ' ', $st)) ?></span>
                        </td>
                        <td class="pe-4">
                            <?php if ($st === 'REJECTED'): ?>
                                <?php if (!empty($ph['rejection_reason'])): ?>
                                    <div class="text-danger fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i><?= e($ph['rejection_reason']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($upiAvailable)): ?>
                                    <a href="<?= url('/subscription/upi-checkout/' . $ph['plan_id'] . '?new=1') ?>" class="btn btn-xs btn-outline-primary py-0 px-2">
                                        <i class="bi bi-arrow-repeat me-1"></i>Submit New Payment
                                    </a>
                                <?php endif; ?>
                            <?php elseif ($st === 'APPROVED'): ?>
                                <span class="text-success small"><i class="bi bi-check-circle me-1"></i><?= $isRazorpay ? 'Instant Razorpay Activation' : ($isManualSub ? 'Activated by Super Admin' : 'Verified &amp; Activated') ?></span>
                                <?php if (!empty($ph['admin_remarks'])): ?>
                                    <div class="text-muted" style="font-size: 0.74rem;"><?= e($ph['admin_remarks']) ?></div>
                                <?php endif; ?>
                            <?php elseif ($st === 'PENDING_VERIFICATION'): ?>
                                <span class="text-muted">Awaiting Super Admin verification</span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (!empty($razorpayAvailable)): ?>
<!-- Full-Screen Payment Verification Overlay -->
<div id="rzpVerifyingOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center" style="background: rgba(15, 23, 42, 0.72); z-index: 9999;">
    <div class="bg-white rounded-4 p-4 text-center shadow-lg" style="max-width: 360px;">
        <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
        <h6 class="fw-bold mb-1">Verifying Payment &amp; Activating Plan...</h6>
        <p class="text-muted small mb-0">Please do not refresh or close this window.</p>
    </div>
</div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = '<?= e(\App\Core\Security::generateCsrfToken()) ?>';
    const errBox = document.getElementById('rzpSubscriptionError');
    const overlay = document.getElementById('rzpVerifyingOverlay');

    function showError(msg) {
        if (!errBox) { alert(msg); return; }
        errBox.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + msg;
        errBox.classList.remove('d-none');
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function setOverlay(show) {
        if (!overlay) return;
        overlay.classList.toggle('d-none', !show);
        overlay.classList.toggle('d-flex', show);
    }

    document.querySelectorAll('.btn-razorpay-plan').forEach(btn => {
        btn.addEventListener('click', async function() {
            if (typeof Razorpay === 'undefined') {
                showError('Razorpay checkout script could not load. Please check your internet connection and refresh.');
                return;
            }

            if (errBox) errBox.classList.add('d-none');
            const planId = this.dataset.planId;
            const origHtml = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating Order...';

            try {
                const res = await fetch('<?= url('/razorpay/order/subscription/') ?>' + encodeURIComponent(planId), {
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
                    throw new Error(json.message || 'Unable to initiate Razorpay payment order.');
                }

                const d = json.data;
                const rzp = new Razorpay({
                    key: d.key_id,
                    amount: d.amount_paise,
                    currency: d.currency || 'INR',
                    name: d.name || 'MYSLIP.IN',
                    description: d.description || 'Subscription Payment',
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
                            const target = (vJson.data && vJson.data.redirect_url) ? vJson.data.redirect_url : '<?= url('/subscription/plans') ?>';
                            window.location.href = target;
                        } catch (vErr) {
                            setOverlay(false);
                            showError(vErr.message || 'Verification failed. Please contact support with Payment ID: ' + (response.razorpay_payment_id || ''));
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
                    showError('Razorpay Payment Failed: ' + desc);
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                });

                rzp.open();
            } catch (err) {
                showError(err.message || 'Could not start Razorpay checkout.');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    });
});
</script>
<?php endif; ?>
