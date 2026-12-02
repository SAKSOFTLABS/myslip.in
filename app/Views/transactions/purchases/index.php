<?php
$currentSort = $sort ?? 'purchase_date';
$currentDir = $dir ?? 'desc';
$purchaseSortUrl = function (string $col, string $defaultDir = 'asc') use ($currentSort, $currentDir, $search, $startDate, $endDate): string {
    $nextDir = ($currentSort === $col) ? ($currentDir === 'asc' ? 'desc' : 'asc') : $defaultDir;
    $q = ['sort' => $col, 'dir' => $nextDir];
    if (!empty($search)) $q['search'] = $search;
    if (!empty($startDate)) $q['start_date'] = $startDate;
    if (!empty($endDate)) $q['end_date'] = $endDate;
    return url('/purchases?' . http_build_query($q));
};
$purchaseSortIcon = function (string $col) use ($currentSort, $currentDir): string {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1" style="font-size: 0.72rem;"></i>';
    }
    return $currentDir === 'asc'
        ? '<i class="bi bi-arrow-up text-primary ms-1" style="font-size: 0.78rem;"></i>'
        : '<i class="bi bi-arrow-down text-primary ms-1" style="font-size: 0.78rem;"></i>';
};
$isGst = \App\Core\Session::get('gst_enabled', true);
?>

<style>
.sortable-th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}
.sortable-th a:hover {
    color: var(--bs-primary, #0d6efd);
}
.sortable-th.active-sort a {
    color: var(--bs-primary, #0d6efd);
    font-weight: 700;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-bag-check me-2 text-warning"></i> Purchase Bills</h4>
        <p class="text-muted small mb-0">Record inward supplier goods, inventory stock updates, and payables</p>
    </div>
    <a href="<?= url('/purchases/create') ?>" class="btn btn-warning shadow-sm fw-bold">
        <i class="bi bi-plus-lg me-1"></i> New Purchase Bill
    </a>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/purchases') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
            <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

            <div class="input-group input-group-sm" style="max-width: 280px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search purchase #, vendor..." value="<?= e($search ?? '') ?>" autofocus>
            </div>

            <div class="input-group input-group-sm" style="max-width: 320px;">
                <span class="input-group-text bg-light">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>

            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <?php if (!empty($search) || !empty($startDate) || !empty($endDate) || $currentSort !== 'purchase_date' || $currentDir !== 'desc'): ?>
                <a href="<?= url('/purchases') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th class="sortable-th <?= $currentSort === 'purchase_number' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('purchase_number', 'asc') ?>" title="Sort by Purchase #">
                                Purchase # <?= $purchaseSortIcon('purchase_number') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'supplier_invoice_number' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('supplier_invoice_number', 'asc') ?>" title="Sort by Supplier Invoice #">
                                Supplier Inv # <?= $purchaseSortIcon('supplier_invoice_number') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'purchase_date' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('purchase_date', 'desc') ?>" title="Sort by Date">
                                Date <?= $purchaseSortIcon('purchase_date') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'vendor_name' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('vendor_name', 'asc') ?>" title="Sort by Vendor Name">
                                Vendor Name <?= $purchaseSortIcon('vendor_name') ?>
                            </a>
                        </th>
                        <th class="text-end sortable-th <?= $currentSort === 'taxable_amount' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('taxable_amount', 'desc') ?>" class="justify-content-end w-100" title="Sort by Taxable Amount">
                                Taxable <?= $purchaseSortIcon('taxable_amount') ?>
                            </a>
                        </th>
                        <?php if ($isGst): ?>
                            <th class="text-end sortable-th <?= $currentSort === 'total_tax_amount' ? 'active-sort' : '' ?>">
                                <a href="<?= $purchaseSortUrl('total_tax_amount', 'desc') ?>" class="justify-content-end w-100" title="Sort by Total Tax">
                                    Total Tax <?= $purchaseSortIcon('total_tax_amount') ?>
                                </a>
                            </th>
                        <?php endif; ?>
                        <th class="text-end sortable-th <?= $currentSort === 'grand_total' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('grand_total', 'desc') ?>" class="justify-content-end w-100" title="Sort by Grand Total">
                                Grand Total <?= $purchaseSortIcon('grand_total') ?>
                            </a>
                        </th>
                        <th class="text-center sortable-th <?= $currentSort === 'status' ? 'active-sort' : '' ?>">
                            <a href="<?= $purchaseSortUrl('status', 'asc') ?>" class="justify-content-center w-100" title="Sort by Status">
                                Status <?= $purchaseSortIcon('status') ?>
                            </a>
                        </th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchases)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">
                                <i class="bi bi-bag-x fs-3 d-block mb-1"></i>
                                No purchase bills recorded yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($purchases as $p): ?>
                            <tr class="<?= $p['status'] === 'cancelled' ? 'table-danger opacity-75' : '' ?>">
                                <td>
                                    <a href="<?= url('/purchases/view/' . $p['id']) ?>" class="fw-bold text-warning text-decoration-none">
                                        <?= e($p['purchase_number']) ?>
                                    </a>
                                </td>
                                <td><?= e($p['supplier_invoice_number'] ?: '-') ?></td>
                                <td><?= formatDate($p['purchase_date']) ?></td>
                                <td>
                                    <div class="fw-bold"><?= e($p['vendor_name']) ?></div>
                                    <?php if ($p['vendor_phone']): ?>
                                        <div class="text-muted small"><?= e($p['vendor_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= formatCurrency($p['taxable_amount']) ?></td>
                                <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                                    <td class="text-end"><?= formatCurrency($p['total_tax_amount']) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-bold"><?= formatCurrency($p['grand_total']) ?></td>
                                <td class="text-center">
                                    <?php if ($p['status'] === 'cancelled'): ?>
                                        <span class="badge bg-danger">Cancelled</span>
                                    <?php else: ?>
                                        <span class="badge bg-<?= $p['payment_status'] === 'paid' ? 'success' : ($p['payment_status'] === 'partial' ? 'warning' : 'danger') ?>-subtle text-<?= $p['payment_status'] === 'paid' ? 'success' : ($p['payment_status'] === 'partial' ? 'warning' : 'danger') ?>">
                                            <?= ucfirst($p['payment_status']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/purchases/view/' . $p['id']) ?>" class="btn btn-outline-primary" title="View Bill">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/purchases/edit/' . $p['id']) ?>" class="btn btn-outline-success" title="Edit Bill">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger" title="Delete Bill" onclick="confirmDeletePurchase(<?= $p['id'] ?>, '<?= e($p['purchase_number']) ?>')">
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

<!-- Delete Purchase Bill Modal -->
<div class="modal fade" id="deletePurchaseModal" tabindex="-1" aria-labelledby="deletePurchaseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-2">
                <h5 class="modal-title fs-6 fw-bold" id="deletePurchaseModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Purchase Bill
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="deletePurchaseForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Purchase Bill <strong id="deletePurchaseNum" class="text-danger"></strong>?</p>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-info-circle me-1"></i> Line items, inward stock movements, and ledger postings will be permanently removed. This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Delete Bill
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDeletePurchase(id, purchaseNumber) {
    document.getElementById('deletePurchaseNum').textContent = purchaseNumber;
    document.getElementById('deletePurchaseForm').action = '<?= url('/purchases/delete/') ?>' + id;
    new bootstrap.Modal(document.getElementById('deletePurchaseModal')).show();
}
</script>
