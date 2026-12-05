<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$entries = $journal['entries'] ?? [];
$ledgerEntries = $journal['ledger_entries'] ?? [];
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
    <div class="text-uppercase small fw-semibold text-secondary">Journal Voucher</div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-journal-check me-2"></i> Journal: <?= e($journal['journal_number']) ?>
        </h4>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-success-subtle text-success text-uppercase">Balanced</span>
            <span class="text-muted small">Dated: <?= formatDate($journal['journal_date']) ?></span>
            <?php if (!empty($journal['created_by_name'])): ?>
                <span class="text-muted small">• Created by <?= e($journal['created_by_name']) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/vouchers/journals') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Journals
        </a>
        <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Voucher
        </button>
        <a href="<?= url('/vouchers/journals/edit/' . $journal['id']) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil me-1"></i> Edit Journal
        </a>
        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteJournalModal">
            <i class="bi bi-trash me-1"></i> Delete Journal
        </button>
    </div>
</div>

<!-- Voucher Summary Banner -->
<div class="card-custom mb-4 border-start border-4 border-primary">
    <div class="card-body py-3 px-4">
        <div class="row align-items-center g-3">
            <div class="col-md-7">
                <div class="text-muted small text-uppercase fw-semibold mb-1">General Narration</div>
                <h5 class="fw-bold text-dark mb-1"><?= e($journal['narration']) ?></h5>
                <div class="small text-muted">
                    Voucher #: <strong><?= e($journal['journal_number']) ?></strong>
                    &nbsp;|&nbsp;
                    Date: <strong><?= formatDate($journal['journal_date']) ?></strong>
                    &nbsp;|&nbsp;
                    Lines: <strong><?= count($entries) ?></strong>
                </div>
            </div>
            <div class="col-md-5 text-md-end">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Journal Total (Dr = Cr)</div>
                <div class="fs-2 fw-bold text-primary"><?= formatCurrency($journal['total_debit']) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Journal Lines Table -->
<div class="card-custom mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-list-ul me-2 text-primary"></i>Journal Entry Lines</span>
        <span class="badge bg-success-subtle text-success">Double-Entry Balanced</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 48px;">#</th>
                        <th>Account Head</th>
                        <th>Group</th>
                        <th>Line Narration</th>
                        <th class="text-end">Debit (Dr)</th>
                        <th class="text-end">Credit (Cr)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($entries)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No entries found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($entries as $idx => $entry): ?>
                            <tr>
                                <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                <td>
                                    <a href="<?= url('/reports/accounts/ledger?account_id=' . (int)$entry['account_id']) ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($entry['account_name']) ?>
                                    </a>
                                </td>
                                <td>
                                    <span class="badge bg-light text-secondary border"><?= e($entry['group_name'] ?: 'General') ?></span>
                                </td>
                                <td class="text-muted small"><?= e($entry['narration'] ?: '—') ?></td>
                                <td class="text-end fw-semibold text-success">
                                    <?= (float)$entry['debit'] > 0 ? formatCurrency($entry['debit']) : '—' ?>
                                </td>
                                <td class="text-end fw-semibold text-danger">
                                    <?= (float)$entry['credit'] > 0 ? formatCurrency($entry['credit']) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">Grand Total</td>
                        <td class="text-end text-success"><?= formatCurrency($journal['total_debit']) ?></td>
                        <td class="text-end text-danger"><?= formatCurrency($journal['total_credit']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- General Ledger Audit Section -->
<?php if (!empty($ledgerEntries)): ?>
<div class="card-custom d-print-none">
    <div class="card-header">
        <span class="fw-bold text-secondary"><i class="bi bi-book me-2"></i>Posted General Ledger Impact</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Voucher #</th>
                        <th>Account</th>
                        <th>Narration</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Credit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ledgerEntries as $le): ?>
                        <tr>
                            <td><?= formatDate($le['voucher_date']) ?></td>
                            <td><?= e($le['voucher_number']) ?></td>
                            <td class="fw-semibold"><?= e($le['account_name']) ?></td>
                            <td class="text-muted"><?= e($le['narration']) ?></td>
                            <td class="text-end text-success"><?= (float)$le['debit'] > 0 ? formatCurrency($le['debit']) : '—' ?></td>
                            <td class="text-end text-danger"><?= (float)$le['credit'] > 0 ? formatCurrency($le['credit']) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Journal Confirmation Modal -->
<div class="modal fade d-print-none" id="deleteJournalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST" action="<?= url('/vouchers/journals/delete/' . $journal['id']) ?>">
                <?= csrf_field() ?>
                <div class="modal-header bg-danger text-white py-2">
                    <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-trash-fill me-2"></i> Delete Journal Voucher</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Journal <strong class="text-danger"><?= e($journal['journal_number']) ?></strong> (<?= formatCurrency($journal['total_debit']) ?>)?</p>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> All associated General Ledger entries will be permanently removed. This cannot be undone.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Delete Permanently
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
