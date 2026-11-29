<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-boxes me-2 text-primary"></i> Opening Stock Entries
        </h4>
        <p class="text-muted small mb-0">Record and manage opening inventory balances, physical stock counts, and valuations</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/items') ?>" class="btn btn-outline-secondary btn-sm d-flex align-items-center gap-1">
            <i class="bi bi-box-seam"></i> Item Catalog & Stock
        </a>
        <a href="<?= url('/settings/opening-stock/create') ?>" class="btn btn-primary shadow-sm fw-bold d-flex align-items-center gap-1">
            <i class="bi bi-plus-lg"></i> New Opening Stock Entry
        </a>
    </div>
</div>

<!-- KPI Summary Cards (Same workflow aesthetic as Purchases) -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card-custom p-3 border-start border-4 border-primary">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small text-uppercase fw-semibold">Total Entries</div>
                    <div class="fs-4 fw-bold text-dark mt-1"><?= number_format((int)($summaryStats['total_entries'] ?? count($entries))) ?></div>
                </div>
                <div class="rounded-circle bg-primary-subtle p-3 text-primary">
                    <i class="bi bi-journal-text fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-custom p-3 border-start border-4 border-success">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small text-uppercase fw-semibold">Total Stock Qty Added</div>
                    <div class="fs-4 fw-bold text-success mt-1">+ <?= number_format((float)($summaryStats['total_qty_sum'] ?? 0), 3) ?></div>
                </div>
                <div class="rounded-circle bg-success-subtle p-3 text-success">
                    <i class="bi bi-box-arrow-in-down fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-custom p-3 border-start border-4 border-info">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small text-uppercase fw-semibold">Total Opening Valuation</div>
                    <div class="fs-4 fw-bold text-primary mt-1">₹ <?= number_format((float)($summaryStats['total_value_sum'] ?? 0), 2) ?></div>
                </div>
                <div class="rounded-circle bg-info-subtle p-3 text-info">
                    <i class="bi bi-cash-stack fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card-custom">
    <!-- Filter Bar (Identical to Purchase Bill index) -->
    <div class="card-header bg-light">
        <form action="<?= url('/settings/opening-stock') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100 align-items-center">
            <div class="input-group input-group-sm" style="max-width: 300px;">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search entry #, remarks..." value="<?= e($search ?? '') ?>" autofocus>
            </div>

            <div class="input-group input-group-sm" style="max-width: 320px;">
                <span class="input-group-text bg-white">Dates</span>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
            </div>

            <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">Filter</button>
            <?php if (!empty($search) || !empty($startDate) || !empty($endDate)): ?>
                <a href="<?= url('/settings/opening-stock') ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            <?php endif; ?>

            <div class="ms-auto text-muted small">
                Showing <strong><?= count($entries) ?></strong> entries
            </div>
        </form>
    </div>

    <!-- Entries Table -->
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 160px;">Entry #</th>
                        <th style="width: 120px;">Date</th>
                        <th style="width: 110px;" class="text-center">Items</th>
                        <th style="width: 140px;" class="text-end">Qty Added</th>
                        <th style="width: 150px;" class="text-end">Valuation (₹)</th>
                        <th>Remarks / Notes</th>
                        <th style="width: 150px;">Recorded By</th>
                        <th style="width: 130px;" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($entries)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No opening stock entries found.</span>
                                <p class="small text-muted mt-1">Get started by creating your initial opening stock adjustment.</p>
                                <a href="<?= url('/settings/opening-stock/create') ?>" class="btn btn-sm btn-primary fw-bold mt-2">
                                    <i class="bi bi-plus-lg me-1"></i> Add Opening Stock
                                </a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($entries as $e): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('/settings/opening-stock/view/' . $e['id']) ?>" class="fw-bold text-primary font-monospace text-decoration-none">
                                        <?= e($e['entry_number']) ?>
                                    </a>
                                </td>
                                <td><?= date('d-m-Y', strtotime($e['entry_date'])) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border fw-semibold">
                                        <?= (int)$e['total_items'] ?> <?= (int)$e['total_items'] === 1 ? 'item' : 'items' ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-success">
                                    + <?= number_format((float)$e['total_qty'], 3) ?>
                                </td>
                                <td class="text-end fw-semibold">
                                    ₹ <?= number_format((float)$e['total_value'], 2) ?>
                                </td>
                                <td>
                                    <span class="text-muted small">
                                        <?= e($e['notes'] ?: 'Opening Stock Entry') ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="small fw-semibold text-secondary"><?= e($e['user_name'] ?: 'Admin') ?></div>
                                    <div class="text-muted" style="font-size: 11px;"><?= date('d M Y, h:i A', strtotime($e['created_at'])) ?></div>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/settings/opening-stock/view/' . $e['id']) ?>" class="btn btn-outline-primary" title="View Voucher">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= url('/settings/opening-stock/edit/' . $e['id']) ?>" class="btn btn-outline-success" title="Edit Entry">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger" title="Delete Entry" onclick="confirmDeleteOpeningStock(<?= (int)$e['id'] ?>, '<?= e($e['entry_number']) ?>')">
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

<!-- Delete Opening Stock Confirmation Modal (Exact same modal as Purchase workflow) -->
<div class="modal fade" id="deleteOpeningStockModal" tabindex="-1" aria-labelledby="deleteOpeningStockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white py-2">
                <h5 class="modal-title fs-6 fw-bold" id="deleteOpeningStockModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Delete Opening Stock Entry
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="deleteOpeningStockForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Opening Stock voucher <strong id="deleteEntryNum" class="text-danger"></strong>?</p>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-info-circle me-1"></i> 
                        <strong>Warning:</strong> All inward stock quantities recorded by this entry will be automatically deducted from your inventory and stock movement ledger. This action cannot be undone.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-danger fw-bold px-3">
                        <i class="bi bi-trash me-1"></i> Delete Voucher
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmDeleteOpeningStock(id, entryNumber) {
    document.getElementById('deleteEntryNum').textContent = entryNumber;
    document.getElementById('deleteOpeningStockForm').action = '<?= url('/settings/opening-stock/delete/') ?>' + id;
    new bootstrap.Modal(document.getElementById('deleteOpeningStockModal')).show();
}
</script>
