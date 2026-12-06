<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-patch-check-fill text-primary me-2"></i>UPI Subscription Payment Verifications</h4>
        <p class="text-muted small mb-0">Verify UTR receipts against your bank/UPI account before approving and activating company subscriptions.</p>
    </div>
    <a href="<?= url('/sakadmin/subscription-settings/upi') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-qr-code me-1"></i> UPI QR Settings
    </a>
</div>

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
