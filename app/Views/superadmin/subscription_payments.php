<?php
$activeTab = $activeTab ?? 'upi';
$rzpCounts = $rzpCounts ?? ['all' => 0, 'success' => 0, 'pending' => 0, 'subscription' => 0, 'bill_design' => 0, 'total_revenue' => 0];
$razorpayTransactions = $razorpayTransactions ?? [];
$rzpType = $rzpType ?? '';
$rzpStatus = $rzpStatus ?? '';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-patch-check-fill text-primary me-2"></i>Online &amp; UPI Payments Management</h4>
        <p class="text-muted small mb-0">Track automatic Razorpay payments (Subscriptions &amp; Bill Designs) and verify manual UPI QR receipts.</p>
    </div>
    <a href="<?= url('/sakadmin/subscription-settings/upi') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-credit-card-2-front me-1"></i> Payment &amp; UPI Settings
    </a>
</div>

<!-- Top Navigation Tabs -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $activeTab === 'upi' ? 'active' : '' ?>" href="<?= url('/sakadmin/subscription-payments?tab=upi') ?>">
            <i class="bi bi-qr-code-scan me-1"></i> Manual UPI QR Verifications
            <?php if ((int)$counts['PENDING_VERIFICATION'] > 0): ?>
                <span class="badge bg-danger ms-1"><?= (int)$counts['PENDING_VERIFICATION'] ?></span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $activeTab === 'razorpay' ? 'active' : '' ?>" href="<?= url('/sakadmin/subscription-payments?tab=razorpay') ?>">
            <i class="bi bi-lightning-charge-fill text-primary me-1"></i> Razorpay Online Payments
            <span class="badge bg-success-subtle text-success border border-success-subtle ms-1"><?= (int)$rzpCounts['success'] ?> Paid</span>
        </a>
    </li>
</ul>

<?php if ($activeTab === 'razorpay'): ?>
<!-- RAZORPAY ONLINE PAYMENTS TAB -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Verified Razorpay Revenue</div>
            <div class="fs-4 fw-bold text-success">₹<?= number_format((float)$rzpCounts['total_revenue'], 2) ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Paid Subscriptions</div>
            <div class="fs-4 fw-bold text-primary"><?= (int)$rzpCounts['subscription'] ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Paid Bill Designs</div>
            <div class="fs-4 fw-bold text-info"><?= (int)$rzpCounts['bill_design'] ?></div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card-custom p-3">
            <div class="text-muted small">Unpaid / Pending Orders</div>
            <div class="fs-4 fw-bold text-secondary"><?= (int)$rzpCounts['pending'] ?></div>
        </div>
    </div>
</div>

<div class="card-custom mb-4">
    <div class="card-body py-3">
        <form action="<?= url('/sakadmin/subscription-payments') ?>" method="GET" class="row g-2 align-items-center">
            <input type="hidden" name="tab" value="razorpay">
            <div class="col-md-3">
                <select name="rzp_type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Payment Types</option>
                    <option value="subscription" <?= $rzpType === 'subscription' ? 'selected' : '' ?>>Subscriptions / Renewals</option>
                    <option value="bill_design" <?= $rzpType === 'bill_design' ? 'selected' : '' ?>>Bill Design Purchases</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="rzp_status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="success" <?= $rzpStatus === 'success' ? 'selected' : '' ?>>Paid &amp; Activated</option>
                    <option value="pending" <?= $rzpStatus === 'pending' ? 'selected' : '' ?>>Pending / Abandoned</option>
                    <option value="failed" <?= $rzpStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-6">
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search company, order_id, payment_id, item...">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Search</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Company</th>
                        <th>Type &amp; Purchased Item</th>
                        <th class="text-end">Amount</th>
                        <th>Razorpay Order &amp; Payment ID</th>
                        <th>Method &amp; Source</th>
                        <th class="text-center">Status</th>
                        <th class="pe-3">Date &amp; Time (IST)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($razorpayTransactions)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-lightning-charge fs-2 d-block mb-2 opacity-50"></i>
                                No Razorpay online transactions recorded yet.
                            </td>
                        </tr>
                    <?php else: foreach ($razorpayTransactions as $tx):
                        $payload = json_decode((string)($tx['payload_json'] ?? '{}'), true) ?: [];
                        $ptype = $tx['payment_type'] ?? 'subscription';
                        $st = strtolower((string)$tx['status']);
                        $stBadge = match ($st) {
                            'success' => 'bg-success-subtle text-success border border-success-subtle',
                            'pending' => 'bg-warning-subtle text-warning-emphasis border border-warning',
                            default => 'bg-danger-subtle text-danger border border-danger-subtle',
                        };
                    ?>
                    <tr>
                        <td class="ps-3">
                            <div class="fw-bold text-dark"><?= e($tx['company_name'] ?: ('Company #' . $tx['company_id'])) ?></div>
                            <div class="text-muted" style="font-size: 0.72rem;">By: <?= e($tx['user_name'] ?: '-') ?> (ID #<?= (int)$tx['company_id'] ?>)</div>
                        </td>
                        <td>
                            <?php if ($ptype === 'bill_design'): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle mb-1">Bill Design</span>
                            <?php else: ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1">Subscription</span>
                            <?php endif; ?>
                            <div class="fw-semibold text-dark"><?= e($tx['item_name'] ?: ($tx['plan_name'] ?: ($tx['template_name'] ?: '—'))) ?></div>
                        </td>
                        <td class="text-end fw-bold text-dark fs-6">₹<?= number_format((float)$tx['amount'], 2) ?></td>
                        <td>
                            <div><span class="text-muted">Order:</span> <code><?= e($tx['order_id'] ?: '—') ?></code></div>
                            <?php if (!empty($tx['payment_id'])): ?>
                                <div class="mt-1"><span class="text-muted">Payment:</span> <code class="text-success fw-semibold"><?= e($tx['payment_id']) ?></code></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($payload['razorpay_method'] ?? 'Online') ?></div>
                            <?php if (!empty($payload['verification_source'])): ?>
                                <div class="text-muted" style="font-size: 0.72rem;">Verified via <?= e(ucfirst($payload['verification_source'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $stBadge ?> px-2 py-1"><?= e(strtoupper($st === 'success' ? 'PAID & ACTIVATED' : $st)) ?></span>
                        </td>
                        <td class="pe-3">
                            <div><?= date('d M Y, h:i A', strtotime($tx['fulfilled_at'] ?: $tx['created_at'])) ?></div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php else: ?>
<!-- MANUAL UPI QR VERIFICATIONS TAB -->
<!-- Filter Tabs & Search -->
<div class="card-custom mb-4">
    <div class="card-body py-3">
        <div class="row g-2 align-items-center">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= url('/sakadmin/subscription-payments') ?>" class="btn btn-sm <?= $statusFilter === '' ? 'btn-dark' : 'btn-light border' ?>">
                        All <span class="badge bg-secondary ms-1"><?= (int)$counts['all'] ?></span>
                    </a>
                    <a href="<?= url('/sakadmin/subscription-payments?status=PENDING_VERIFICATION') ?>" class="btn btn-sm <?= $statusFilter === 'PENDING_VERIFICATION' ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' ?>">
                        Pending Verification <span class="badge bg-danger text-white ms-1"><?= (int)$counts['PENDING_VERIFICATION'] ?></span>
                    </a>
                    <a href="<?= url('/sakadmin/subscription-payments?status=APPROVED') ?>" class="btn btn-sm <?= $statusFilter === 'APPROVED' ? 'btn-success' : 'btn-outline-success' ?>">
                        Approved <span class="badge bg-success-subtle text-success ms-1"><?= (int)$counts['APPROVED'] ?></span>
                    </a>
                    <a href="<?= url('/sakadmin/subscription-payments?status=REJECTED') ?>" class="btn btn-sm <?= $statusFilter === 'REJECTED' ? 'btn-danger' : 'btn-outline-danger' ?>">
                        Rejected <span class="badge bg-danger-subtle text-danger ms-1"><?= (int)$counts['REJECTED'] ?></span>
                    </a>
                </div>
            </div>
            <div class="col-lg-4">
                <form action="<?= url('/sakadmin/subscription-payments') ?>" method="GET" class="input-group input-group-sm">
                    <?php if ($statusFilter !== ''): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Search company, UTR, reference...">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Verification Queue Table -->
<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Company</th>
                        <th>Plan Transition</th>
                        <th class="text-end">Amount</th>
                        <th>Reference &amp; UTR</th>
                        <th>Dates</th>
                        <th class="text-center">Proof</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-3">Verification Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                                No subscription payment requests found matching this filter.
                            </td>
                        </tr>
                    <?php else: foreach ($requests as $r):
                        $st = $r['status'];
                        $badge = match ($st) {
                            'PENDING_VERIFICATION' => 'bg-warning-subtle text-warning-emphasis border border-warning',
                            'APPROVED' => 'bg-success-subtle text-success border border-success-subtle',
                            'REJECTED' => 'bg-danger-subtle text-danger border border-danger-subtle',
                            default => 'bg-secondary-subtle text-secondary border',
                        };
                    ?>
                    <tr>
                        <td class="ps-3">
                            <div class="fw-bold text-dark"><?= e($r['company_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.74rem;">
                                Company ID: <strong>#<?= (int)$r['company_id'] ?></strong>
                                <?php if (($r['company_status'] ?? 'active') !== 'active'): ?>
                                    <span class="badge bg-danger ms-1">Suspended</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted" style="font-size: 0.72rem;">By: <?= e($r['submitted_by_name'] ?: '-') ?></div>
                        </td>
                        <td>
                            <div class="text-muted" style="font-size: 0.74rem;">Current: <?= e($r['current_plan_name'] ?: 'None / Trial') ?></div>
                            <div class="fw-bold text-primary">
                                <i class="bi bi-arrow-right-short"></i><?= e($r['requested_plan_name']) ?>
                                <span class="badge bg-light text-dark border fw-normal"><?= (int)$r['duration_days'] ?>d</span>
                            </div>
                        </td>
                        <td class="text-end fw-bold text-dark fs-6">
                            ₹<?= number_format((float)$r['amount'], 2) ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><code><?= e($r['payment_reference']) ?></code></div>
                            <div class="mt-1">UTR: <strong class="text-dark"><?= e($r['utr_number'] ?: '—') ?></strong></div>
                            <div class="text-muted" style="font-size: 0.72rem;">To: <?= e($r['upi_id_snapshot']) ?></div>
                            <?php if (!empty($r['user_remarks'])): ?>
                                <div class="text-muted fst-italic mt-1" style="font-size: 0.72rem;">Note: <?= e($r['user_remarks']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div>Paid: <strong><?= !empty($r['payment_date']) ? date('d M Y', strtotime($r['payment_date'])) : '—' ?></strong></div>
                            <div class="text-muted" style="font-size: 0.72rem;">Submitted: <?= !empty($r['submitted_at']) ? date('d M Y, h:i A', strtotime($r['submitted_at'])) : date('d M Y', strtotime($r['created_at'])) ?></div>
                        </td>
                        <td class="text-center">
                            <?php if (!empty($r['proof_file_path'])): ?>
                                <button type="button"
                                        class="btn btn-xs btn-outline-info py-1 px-2 btn-view-proof"
                                        data-proof-url="<?= url('/sakadmin/subscription-payments/proof/' . $r['id']) ?>"
                                        data-proof-mime="<?= e($r['proof_mime_type'] ?? '') ?>"
                                        data-proof-ref="<?= e($r['payment_reference']) ?>">
                                    <i class="bi bi-file-earmark-image me-1"></i>View
                                </button>
                            <?php else: ?>
                                <span class="text-muted">None</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $badge ?> px-2 py-1"><?= e(str_replace('_', ' ', $st)) ?></span>
                            <?php if (!empty($r['verified_at'])): ?>
                                <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                    <?= e($r['verified_by_name'] ?: 'Admin') ?><br>
                                    <?= date('d M, h:i A', strtotime($r['verified_at'])) ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($st === 'REJECTED' && !empty($r['rejection_reason'])): ?>
                                <div class="text-danger mt-1" style="font-size: 0.72rem; max-width: 180px;">
                                    <?= e($r['rejection_reason']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-3">
                            <?php if ($st === 'PENDING_VERIFICATION'): ?>
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-sm btn-success fw-semibold btn-open-approve"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-company="<?= e($r['company_name']) ?> (#<?= (int)$r['company_id'] ?>)"
                                            data-plan="<?= e($r['requested_plan_name']) ?> (<?= (int)$r['duration_days'] ?> days)"
                                            data-amount="₹<?= number_format((float)$r['amount'], 2) ?>"
                                            data-ref="<?= e($r['payment_reference']) ?>"
                                            data-utr="<?= e($r['utr_number']) ?>"
                                            data-upi="<?= e($r['upi_id_snapshot']) ?>">
                                        <i class="bi bi-check2-circle me-1"></i>Approve
                                    </button>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger btn-open-reject"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-company="<?= e($r['company_name']) ?>"
                                            data-ref="<?= e($r['payment_reference']) ?>"
                                            data-utr="<?= e($r['utr_number']) ?>">
                                        <i class="bi bi-x-circle me-1"></i>Reject
                                    </button>
                                </div>
                            <?php elseif (!empty($r['admin_remarks'])): ?>
                                <span class="text-muted fst-italic" title="<?= e($r['admin_remarks']) ?>">
                                    <?= e(mb_substr($r['admin_remarks'], 0, 40)) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted">Completed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Proof Viewer Modal -->
<div class="modal fade" id="proofViewerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-check text-info me-2"></i>Payment Proof: <span id="proofRefTitle"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center bg-light p-3" id="proofViewerBody" style="min-height: 360px;"></div>
            <div class="modal-footer">
                <a href="#" id="proofOpenTabBtn" target="_blank" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Open in New Tab
                </a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Approve Payment Modal -->
<div class="modal fade" id="approvePaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="approvePaymentForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header bg-success-subtle">
                    <h6 class="modal-title fw-bold text-success"><i class="bi bi-check2-circle me-2"></i>Approve &amp; Activate Subscription</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 bg-light border rounded-3 small mb-3">
                        <div class="d-flex justify-content-between mb-1"><span class="text-muted">Company:</span><strong id="appCompany"></strong></div>
                        <div class="d-flex justify-content-between mb-1"><span class="text-muted">Requested Plan:</span><strong id="appPlan" class="text-primary"></strong></div>
                        <div class="d-flex justify-content-between mb-1"><span class="text-muted">Payable Amount:</span><strong id="appAmount" class="text-success fs-6"></strong></div>
                        <div class="d-flex justify-content-between mb-1"><span class="text-muted">Payment Ref:</span><code id="appRef"></code></div>
                        <div class="d-flex justify-content-between mb-1"><span class="text-muted">Submitted UTR:</span><strong id="appUtr"></strong></div>
                        <div class="d-flex justify-content-between"><span class="text-muted">UPI Account:</span><span id="appUpi"></span></div>
                    </div>

                    <div class="form-check p-3 border border-warning rounded-3 bg-warning-subtle mb-3">
                        <input class="form-check-input ms-0 me-2" type="checkbox" name="confirmed_received" value="1" id="confirmReceivedCheck" required>
                        <label class="form-check-label small fw-semibold text-dark" for="confirmReceivedCheck">
                            I have verified in our bank/UPI statement that the exact payable amount with this UTR was actually received.
                        </label>
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Internal Verification Remarks (Optional)</label>
                        <textarea name="admin_remarks" rows="2" class="form-control form-control-sm" placeholder="e.g., Matched in HDFC bank statement"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-bold px-3">
                        <i class="bi bi-check2-all me-1"></i> Confirm &amp; Activate Plan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Payment Modal -->
<div class="modal fade" id="rejectPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="rejectPaymentForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header bg-danger-subtle">
                    <h6 class="modal-title fw-bold text-danger"><i class="bi bi-x-circle me-2"></i>Reject Payment Request</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Rejecting payment <code id="rejRef"></code> (UTR: <strong id="rejUtr"></strong>) for <strong id="rejCompany"></strong>. The company's subscription will NOT be activated.
                    </p>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Rejection Reason (Shown to Company User) <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" rows="3" class="form-control form-control-sm" required
                                  placeholder="e.g., UTR not found in bank statement, or amount paid does not match plan price."></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Internal Admin Remarks (Optional)</label>
                        <textarea name="admin_remarks" rows="2" class="form-control form-control-sm" placeholder="Internal notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-x-lg me-1"></i> Reject Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const proofModal = new bootstrap.Modal(document.getElementById('proofViewerModal'));
    const approveModal = new bootstrap.Modal(document.getElementById('approvePaymentModal'));
    const rejectModal = new bootstrap.Modal(document.getElementById('rejectPaymentModal'));

    document.querySelectorAll('.btn-view-proof').forEach(btn => {
        btn.addEventListener('click', function() {
            const url = this.dataset.proofUrl;
            const mime = this.dataset.proofMime || '';
            document.getElementById('proofRefTitle').textContent = this.dataset.proofRef;
            document.getElementById('proofOpenTabBtn').href = url;
            const body = document.getElementById('proofViewerBody');
            if (mime === 'application/pdf') {
                body.innerHTML = `<iframe src="${url}" style="width:100%;height:500px;border:0;" class="rounded"></iframe>`;
            } else {
                body.innerHTML = `<img src="${url}" alt="Payment Proof" class="img-fluid rounded shadow-sm" style="max-height:520px;">`;
            }
            proofModal.show();
        });
    });

    document.querySelectorAll('.btn-open-approve').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('approvePaymentForm').action = '<?= url('/sakadmin/subscription-payments/approve/') ?>' + this.dataset.id;
            document.getElementById('appCompany').textContent = this.dataset.company;
            document.getElementById('appPlan').textContent = this.dataset.plan;
            document.getElementById('appAmount').textContent = this.dataset.amount;
            document.getElementById('appRef').textContent = this.dataset.ref;
            document.getElementById('appUtr').textContent = this.dataset.utr;
            document.getElementById('appUpi').textContent = this.dataset.upi;
            document.getElementById('confirmReceivedCheck').checked = false;
            approveModal.show();
        });
    });

    document.querySelectorAll('.btn-open-reject').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('rejectPaymentForm').action = '<?= url('/sakadmin/subscription-payments/reject/') ?>' + this.dataset.id;
            document.getElementById('rejCompany').textContent = this.dataset.company;
            document.getElementById('rejRef').textContent = this.dataset.ref;
            document.getElementById('rejUtr').textContent = this.dataset.utr;
            rejectModal.show();
        });
    });
});
</script>
<?php endif; ?>
