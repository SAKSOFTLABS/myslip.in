<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$partyName = $receipt['source_account_name'] ?: ($receipt['party_name'] ?: ($receipt['customer_name'] ?? 'Account'));
$resolvedAccId = (int)($receipt['resolved_account_id'] ?? 0);
$ledgerEntries = $receipt['ledger_entries'] ?? [];
?>

<style>
@media print {
    .d-print-none,
    .app-sidebar,
    .app-navbar,
    .sidebar-backdrop,
    .btn {
        display: none !important;
    }
    .app-main,
    .content-body {
        margin: 0 !important;
        padding: 0 !important;
    }
    .print-voucher-header {
        display: block !important;
    }
}
.print-voucher-header {
    display: none;
}
</style>

<!-- Print Only Header -->
<div class="print-voucher-header text-center border-bottom pb-2 mb-3">
    <h3 class="fw-bold mb-0"><?= e($companyName) ?></h3>
    <div class="text-uppercase small fw-semibold text-secondary">Receipt Voucher</div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-success">
            <i class="bi bi-cash-stack me-2"></i> Receipt: <?= e($receipt['receipt_number']) ?>
        </h4>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-<?= ($receipt['status'] ?? 'active') === 'active' ? 'success' : 'danger' ?> text-uppercase">
                <?= ucfirst(e($receipt['status'] ?? 'active')) ?>
            </span>
            <span class="text-muted small">Dated: <?= formatDate($receipt['receipt_date']) ?></span>
            <span class="badge bg-secondary-subtle text-secondary text-uppercase"><?= e($receipt['payment_mode']) ?></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/vouchers/receipts') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Receipts
        </a>
        <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Voucher
        </button>
        <a href="<?= url('/vouchers/receipts/edit/' . $receipt['id']) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil me-1"></i> Edit Receipt
        </a>
        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteReceiptModal">
            <i class="bi bi-trash me-1"></i> Delete Receipt
        </button>
    </div>
</div>

<!-- Voucher Amount Banner -->
<div class="card-custom mb-4 border-start border-4 border-success">
    <div class="card-body py-3 px-4">
        <div class="row align-items-center g-3">
            <div class="col-md-7">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Received From (Account Head)</div>
                <h5 class="fw-bold text-dark mb-1">
                    <?php if ($resolvedAccId > 0): ?>
                        <a href="<?= url('/accounts/ledger/' . $resolvedAccId) ?>" class="text-dark text-decoration-none" title="View Account Ledger">
                            <?= e($partyName) ?> <i class="bi bi-box-arrow-up-right small text-muted ms-1 d-print-none" style="font-size: 0.75rem;"></i>
                        </a>
                    <?php else: ?>
                        <?= e($partyName) ?>
                    <?php endif; ?>
                </h5>
                <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                    <?php if (!empty($receipt['source_group_name'])): ?>
                        <span class="badge bg-light text-dark border"><?= e($receipt['source_group_name']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($receipt['customer_mobile'])): ?>
                        <span><i class="bi bi-telephone me-1"></i><?= e($receipt['customer_mobile']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($receipt['customer_gstin'])): ?>
                        <span><i class="bi bi-shield-check me-1"></i>GSTIN: <?= e($receipt['customer_gstin']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-5 text-md-end">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Amount Received</div>
                <div class="fs-2 fw-bold text-success"><?= formatCurrency($receipt['amount']) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Voucher Metadata Cards -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header"><span class="fw-bold">Voucher &amp; Deposit Details</span></div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Receipt Number:</span>
                    <span class="fw-bold text-success"><?= e($receipt['receipt_number']) ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Receipt Date:</span>
                    <span class="fw-semibold"><?= formatDate($receipt['receipt_date']) ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Deposited Into:</span>
                    <span class="fw-semibold">
                        <a href="<?= url('/accounts/ledger/' . $receipt['deposit_account_id']) ?>" class="text-decoration-none">
                            <?= !empty($receipt['deposit_is_cash']) ? '💵 ' : '🏦 ' ?><?= e($receipt['deposit_account_name']) ?>
                        </a>
                    </span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Payment Mode:</span>
                    <span class="badge bg-secondary-subtle text-secondary text-uppercase"><?= e($receipt['payment_mode']) ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header"><span class="fw-bold">Reference &amp; Audit Info</span></div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Cheque Number:</span>
                    <span class="fw-semibold"><?= e($receipt['cheque_no'] ?: '-') ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">UTR / Transaction Ref:</span>
                    <span class="fw-semibold"><?= e($receipt['utr_no'] ?: '-') ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Recorded By:</span>
                    <span class="fw-semibold"><?= e($receipt['created_by_name'] ?: 'System') ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Recorded On:</span>
                    <span class="text-muted small"><?= !empty($receipt['created_at']) ? date('d M Y, h:i A', strtotime($receipt['created_at'])) : '-' ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($receipt['notes'])): ?>
<div class="card-custom mb-4">
    <div class="card-header"><span class="fw-bold">Narration / Remarks</span></div>
    <div class="card-body">
        <p class="mb-0 text-dark"><?= nl2br(e($receipt['notes'])) ?></p>
    </div>
</div>
<?php endif; ?>

<!-- Double-Entry Accounting Impact -->
<?php if (!empty($ledgerEntries)): ?>
<div class="card-custom mb-4">
    <div class="card-header">
        <span class="fw-bold"><i class="bi bi-journal-check me-2 text-success"></i> Accounting Ledger Posting</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-bordered mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Account Head</th>
                        <th>Narration</th>
                        <th class="text-end" style="width: 160px;">Debit (Dr)</th>
                        <th class="text-end" style="width: 160px;">Credit (Cr)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ledgerEntries as $le): ?>
                        <tr>
                            <td>
                                <a href="<?= url('/accounts/ledger/' . $le['account_id']) ?>" class="fw-semibold text-dark text-decoration-none">
                                    <?= e($le['account_name']) ?>
                                </a>
                            </td>
                            <td class="text-muted small"><?= e($le['narration'] ?: '-') ?></td>
                            <td class="text-end fw-semibold"><?= (float)$le['debit'] > 0 ? formatCurrency($le['debit']) : '-' ?></td>
                            <td class="text-end fw-semibold"><?= (float)$le['credit'] > 0 ? formatCurrency($le['credit']) : '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Receipt Confirmation Modal -->
<div class="modal fade d-print-none" id="deleteReceiptModal" tabindex="-1" aria-labelledby="deleteReceiptModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold" id="deleteReceiptModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Receipt Voucher
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Are you sure you want to permanently delete receipt voucher <strong><?= e($receipt['receipt_number']) ?></strong> (<?= formatCurrency($receipt['amount']) ?>)?</p>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-info-circle me-1"></i> This will permanently reverse its accounting ledger entries and cannot be undone.
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form action="<?= url('/vouchers/receipts/delete/' . $receipt['id']) ?>" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Yes, Delete Permanently
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
