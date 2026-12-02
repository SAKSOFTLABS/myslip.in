<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-cash-stack me-2 text-success"></i> Receipt Vouchers</h4>
        <p class="text-muted small mb-0">Record inward receipts from any account head and update cash/bank ledgers</p>
    </div>
    <a href="<?= url('/vouchers/receipts/create') ?>" class="btn btn-success fw-bold shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> New Receipt Entry
    </a>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/vouchers/receipts') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 340px;">
                <span class="input-group-text bg-light">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-sm btn-success">Filter</button>
            <?php if (!empty($startDate) || !empty($endDate)): ?>
                <a href="<?= url('/vouchers/receipts') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Date</th>
                        <th>Received From (Account / Party)</th>
                        <th>Deposited Into</th>
                        <th>Mode</th>
                        <th>Ref / UTR / Cheque</th>
                        <th class="text-end">Amount Received</th>
                        <th class="text-center" style="width: 130px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($receipts)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted small">No receipts recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($receipts as $r): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/vouchers/receipts/view/' . $r['id']) ?>" class="fw-bold text-success text-decoration-none">
                                        <?= e($r['receipt_number']) ?>
                                    </a>
                                </td>
                                <td><?= formatDate($r['receipt_date']) ?></td>
                                <td><strong><?= e($r['party_name'] ?: ($r['customer_name'] ?: ($r['source_account_name'] ?? '-'))) ?></strong></td>
                                <td><span class="badge bg-light text-dark border"><?= e($r['deposit_account_name']) ?></span></td>
                                <td><span class="badge bg-secondary-subtle text-secondary text-uppercase"><?= e($r['payment_mode']) ?></span></td>
                                <td><?= e($r['utr_no'] ?: ($r['cheque_no'] ?: '-')) ?></td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($r['amount']) ?></td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/vouchers/receipts/view/' . $r['id']) ?>" class="btn btn-outline-primary" title="View Receipt">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/vouchers/receipts/edit/' . $r['id']) ?>" class="btn btn-outline-success" title="Edit Receipt">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button"
                                                class="btn btn-outline-danger"
                                                title="Delete Receipt"
                                                onclick="confirmDeleteReceipt(<?= (int)$r['id'] ?>, '<?= e($r['receipt_number']) ?>', '<?= e(formatCurrency($r['amount'])) ?>')">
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

<!-- Delete Receipt Modal -->
<div class="modal fade" id="deleteReceiptModal" tabindex="-1" aria-labelledby="deleteReceiptModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold" id="deleteReceiptModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Receipt Voucher
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to permanently delete receipt <strong id="delReceiptNumber"></strong> (<span id="delReceiptAmount" class="fw-bold"></span>)?</p>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-info-circle me-1"></i> This will permanently reverse its accounting ledger postings and cannot be undone.
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form id="deleteReceiptForm" method="POST" action="" class="d-inline">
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
function confirmDeleteReceipt(id, receiptNumber, amountFormatted) {
    document.getElementById('delReceiptNumber').textContent = receiptNumber;
    document.getElementById('delReceiptAmount').textContent = amountFormatted;
    document.getElementById('deleteReceiptForm').action = '<?= url('/vouchers/receipts/delete/') ?>' + id;
    const modalEl = document.getElementById('deleteReceiptModal');
    const modal = window.bootstrap?.Modal?.getOrCreateInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
}
</script>
