<?php
$hasFilter = !empty($search) || !empty($startDate) || !empty($endDate);
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-journal-check me-2 text-primary"></i> Journal Vouchers</h4>
        <p class="text-muted small mb-0">Double-entry adjusting vouchers, depreciation, transfers, and corrections</p>
    </div>
    <a href="<?= url('/vouchers/journals/create') ?>" class="btn btn-primary-custom shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> New Journal Entry
    </a>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/vouchers/journals') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 280px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search journal #, narration..." value="<?= e($search ?? '') ?>" autofocus>
            </div>

            <div class="input-group input-group-sm" style="max-width: 320px;">
                <span class="input-group-text bg-light">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>

            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <?php if ($hasFilter): ?>
                <a href="<?= url('/vouchers/journals') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Journal #</th>
                        <th>Date</th>
                        <th>Narration / Particulars</th>
                        <th class="text-center">Lines</th>
                        <th class="text-end">Total Debit (Dr)</th>
                        <th class="text-end">Total Credit (Cr)</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($journals)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted small">
                                <?php if ($hasFilter): ?>
                                    No journal vouchers match your search criteria. <a href="<?= url('/vouchers/journals') ?>">Reset filters</a>
                                <?php else: ?>
                                    No journal vouchers created yet.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($journals as $j): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/vouchers/journals/view/' . $j['id']) ?>" class="fw-bold text-primary text-decoration-none">
                                        <?= e($j['journal_number']) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= formatDate($j['journal_date']) ?></td>
                                <td><?= e($j['narration']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-light text-secondary border"><?= (int)($j['line_count'] ?? 2) ?></span>
                                </td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($j['total_debit']) ?></td>
                                <td class="text-end fw-bold text-danger"><?= formatCurrency($j['total_credit']) ?></td>
                                <td class="text-center"><span class="badge bg-success-subtle text-success">Balanced</span></td>
                                <td class="text-center text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/vouchers/journals/view/' . $j['id']) ?>" class="btn btn-outline-info" title="View Journal">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/vouchers/journals/edit/' . $j['id']) ?>" class="btn btn-outline-primary" title="Edit Journal">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button"
                                                class="btn btn-outline-danger"
                                                title="Delete Journal"
                                                onclick="openDeleteJournalModal(<?= (int)$j['id'] ?>, '<?= e($j['journal_number']) ?>', '<?= e(formatCurrency($j['total_debit'])) ?>')">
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

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteJournalIndexModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <form id="deleteJournalIndexForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-header bg-danger text-white py-2">
                    <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-trash-fill me-2"></i> Delete Journal Voucher</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Journal <strong id="delJrnNum" class="text-danger"></strong> (<span id="delJrnAmt" class="fw-semibold"></span>)?</p>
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

<script>
function openDeleteJournalModal(id, number, amount) {
    const form = document.getElementById('deleteJournalIndexForm');
    const numEl = document.getElementById('delJrnNum');
    const amtEl = document.getElementById('delJrnAmt');
    const modalEl = document.getElementById('deleteJournalIndexModal');
    if (form) form.action = '<?= url('/vouchers/journals/delete/') ?>' + id;
    if (numEl) numEl.textContent = number;
    if (amtEl) amtEl.textContent = amount;
    if (modalEl && window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}
</script>
