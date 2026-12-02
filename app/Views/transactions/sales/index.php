<?php
$currentSort = $sort ?? 'invoice_date';
$currentDir = $dir ?? 'desc';
$salesSortUrl = function (string $col, string $defaultDir = 'asc') use ($currentSort, $currentDir, $search, $startDate, $endDate): string {
    $nextDir = ($currentSort === $col) ? ($currentDir === 'asc' ? 'desc' : 'asc') : $defaultDir;
    $q = ['sort' => $col, 'dir' => $nextDir];
    if (!empty($search)) $q['search'] = $search;
    if (!empty($startDate)) $q['start_date'] = $startDate;
    if (!empty($endDate)) $q['end_date'] = $endDate;
    return url('/sales?' . http_build_query($q));
};
$salesSortIcon = function (string $col) use ($currentSort, $currentDir): string {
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
        <h4 class="fw-bold mb-1"><i class="bi bi-file-earmark-text me-2 text-primary"></i> Sales Invoices</h4>
        <p class="text-muted small mb-0">Track all tax invoices, retail bills, payments, and print statuses</p>
    </div>
    <a href="<?= url('/sales/create') ?>" class="btn btn-primary-custom shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> Create Sale <span class="kbd-shortcut ms-1">F2</span>
    </a>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/sales') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
            <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

            <div class="input-group input-group-sm" style="max-width: 280px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search invoice #, customer..." value="<?= e($search ?? '') ?>" autofocus>
            </div>

            <div class="input-group input-group-sm" style="max-width: 320px;">
                <span class="input-group-text bg-light">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>

            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <?php if (!empty($search) || !empty($startDate) || !empty($endDate) || $currentSort !== 'invoice_date' || $currentDir !== 'desc'): ?>
                <a href="<?= url('/sales') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th class="sortable-th <?= $currentSort === 'invoice_number' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('invoice_number', 'asc') ?>" title="Sort by Invoice #">
                                Invoice # <?= $salesSortIcon('invoice_number') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'invoice_date' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('invoice_date', 'desc') ?>" title="Sort by Date">
                                Date <?= $salesSortIcon('invoice_date') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'customer_name' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('customer_name', 'asc') ?>" title="Sort by Customer Name">
                                Customer Name <?= $salesSortIcon('customer_name') ?>
                            </a>
                        </th>
                        <th class="sortable-th <?= $currentSort === 'payment_mode' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('payment_mode', 'asc') ?>" title="Sort by Payment Mode">
                                Payment Mode <?= $salesSortIcon('payment_mode') ?>
                            </a>
                        </th>
                        <th class="text-end sortable-th <?= $currentSort === 'taxable_amount' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('taxable_amount', 'desc') ?>" class="justify-content-end w-100" title="Sort by Taxable Amount">
                                Taxable <?= $salesSortIcon('taxable_amount') ?>
                            </a>
                        </th>
                        <?php if ($isGst): ?>
                            <th class="text-end sortable-th <?= $currentSort === 'total_tax_amount' ? 'active-sort' : '' ?>">
                                <a href="<?= $salesSortUrl('total_tax_amount', 'desc') ?>" class="justify-content-end w-100" title="Sort by Total Tax">
                                    Total Tax <?= $salesSortIcon('total_tax_amount') ?>
                                </a>
                            </th>
                        <?php endif; ?>
                        <th class="text-end sortable-th <?= $currentSort === 'grand_total' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('grand_total', 'desc') ?>" class="justify-content-end w-100" title="Sort by Grand Total">
                                Grand Total <?= $salesSortIcon('grand_total') ?>
                            </a>
                        </th>
                        <th class="text-center sortable-th <?= $currentSort === 'status' ? 'active-sort' : '' ?>">
                            <a href="<?= $salesSortUrl('status', 'asc') ?>" class="justify-content-center w-100" title="Sort by Status">
                                Status <?= $salesSortIcon('status') ?>
                            </a>
                        </th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sales)): ?>
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">
                                <i class="bi bi-receipt fs-3 d-block mb-1"></i>
                                No sales invoices found. Click <strong>"Create Sale"</strong> to create an invoice.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sales as $s): ?>
                            <tr class="<?= $s['status'] === 'cancelled' ? 'table-danger opacity-75' : '' ?>">
                                <td>
                                    <a href="<?= url('/sales/view/' . $s['id']) ?>" class="fw-bold text-primary text-decoration-none">
                                        <?= e($s['invoice_number']) ?>
                                    </a>
                                </td>
                                <td><?= formatDate($s['invoice_date']) ?></td>
                                <td>
                                    <div class="fw-bold"><?= e($s['customer_name']) ?></div>
                                    <?php if ($s['customer_phone']): ?>
                                        <div class="text-muted small"><?= e($s['customer_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border text-uppercase" style="font-size: 0.72rem;">
                                        <?= e($s['payment_mode']) ?>
                                    </span>
                                </td>
                                <td class="text-end"><?= formatCurrency($s['taxable_amount']) ?></td>
                                <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                                    <td class="text-end"><?= formatCurrency($s['total_tax_amount']) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-bold"><?= formatCurrency($s['grand_total']) ?></td>
                                <td class="text-center">
                                    <?php if ($s['status'] === 'cancelled'): ?>
                                        <span class="badge bg-danger">Cancelled</span>
                                    <?php else: ?>
                                        <span class="badge bg-<?= $s['payment_status'] === 'paid' ? 'success' : ($s['payment_status'] === 'partial' ? 'warning' : 'danger') ?>-subtle text-<?= $s['payment_status'] === 'paid' ? 'success' : ($s['payment_status'] === 'partial' ? 'warning' : 'danger') ?>">
                                            <?= ucfirst($s['payment_status']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/invoices/print/' . $s['id']) ?>" class="btn btn-outline-dark" title="Print Invoice" target="_blank">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                        <a href="<?= url('/sales/view/' . $s['id']) ?>" class="btn btn-outline-primary" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/sales/edit/' . $s['id']) ?>" class="btn btn-outline-success" title="Edit Invoice">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger" title="Delete Invoice" onclick="confirmDeleteSale(<?= $s['id'] ?>, '<?= e($s['invoice_number']) ?>')">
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

<!-- Delete Invoice Modal -->
<div class="modal fade" id="deleteSaleModal" tabindex="-1" aria-labelledby="deleteSaleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-2">
                <h5 class="modal-title fs-6 fw-bold" id="deleteSaleModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Sales Invoice
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="deleteSaleForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Sales Invoice <strong id="deleteSaleInvoiceNum" class="text-danger"></strong>?</p>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-info-circle me-1"></i> Line items, outward stock movements, and ledger postings will be permanently removed. This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Delete Invoice
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDeleteSale(id, invoiceNumber) {
    document.getElementById('deleteSaleInvoiceNum').textContent = invoiceNumber;
    document.getElementById('deleteSaleForm').action = '<?= url('/sales/delete/') ?>' + id;
    new bootstrap.Modal(document.getElementById('deleteSaleModal')).show();
}
</script>
