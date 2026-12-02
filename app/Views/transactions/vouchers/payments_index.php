<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-credit-card-2-back me-2 text-primary"></i> Payment Vouchers</h4>
        <p class="text-muted small mb-0">Record outward payments to any account head and update cash/bank ledgers</p>
    </div>
    <a href="<?= url('/vouchers/payments/create') ?>" class="btn btn-primary-custom shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> New Payment Entry
    </a>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/vouchers/payments') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 340px;">
                <span class="input-group-text bg-light">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <?php if (!empty($startDate) || !empty($endDate)): ?>
                <a href="<?= url('/vouchers/payments') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Payment #</th>
                        <th>Date</th>
                        <th>Paid To (Party / Account)</th>
                        <th>Paid From (Cash / Bank)</th>
                        <th>Mode</th>
                        <th>Ref / UTR / Cheque</th>
                        <th class="text-end">Amount Paid</th>
                        <th class="text-center" style="width: 130px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted small">No payment vouchers recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/vouchers/payments/view/' . $p['id']) ?>" class="fw-bold text-primary text-decoration-none">
                                        <?= e($p['payment_number']) ?>
                                    </a>
                                </td>
                                <td><?= formatDate($p['payment_date']) ?></td>
                                <td><strong><?= e($p['vendor_name'] ?: ($p['expense_account_name'] ?? '-')) ?></strong></td>
                                <td><span class="badge bg-light text-dark border"><?= e($p['paid_from_name']) ?></span></td>
                                <td><span class="badge bg-secondary-subtle text-secondary text-uppercase"><?= e($p['payment_mode']) ?></span></td>
                                <td><?= e($p['utr_no'] ?: ($p['cheque_no'] ?: '-')) ?></td>
                                <td class="text-end fw-bold text-danger"><?= formatCurrency($p['amount']) ?></td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/vouchers/payments/view/' . $p['id']) ?>" class="btn btn-outline-primary" title="View Payment">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/vouchers/payments/edit/' . $p['id']) ?>" class="btn btn-outline-success" title="Edit Payment">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button"
                                                class="btn btn-outline-danger"
                                                title="Delete Payment"
                                                onclick="confirmDeletePayment(<?= (int)$p['id'] ?>, '<?= e($p['payment_number']) ?>', '<?= e(formatCurrency($p['amount'])) ?>')">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Delete Payment Modal -->
<div class="modal fade" id="deletePaymentModal" tabindex="-1" aria-labelledby="deletePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold" id="deletePaymentModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Payment Voucher
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to permanently delete payment <strong id="delPaymentNumber"></strong> (<span id="delPaymentAmount" class="fw-bold"></span>)?</p>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-info-circle me-1"></i> This will permanently reverse its accounting ledger postings and cannot be undone.
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form id="deletePaymentForm" method="POST" action="" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Yes, Delete Permanently
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDeletePayment(id, paymentNumber, amountFormatted) {
    document.getElementById('delPaymentNumber').textContent = paymentNumber;
    document.getElementById('delPaymentAmount').textContent = amountFormatted;
    document.getElementById('deletePaymentForm').action = '<?= url('/vouchers/payments/delete/') ?>' + id;
    const modalEl = document.getElementById('deletePaymentModal');
    const modal = window.bootstrap?.Modal?.getOrCreateInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
}
</script>
