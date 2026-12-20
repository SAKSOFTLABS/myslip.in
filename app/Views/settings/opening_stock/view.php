<?php
$entryNumber = $entry['entry_number'] ?? 'OPN-ENTRY';
$entryDate = !empty($entry['entry_date']) ? date('d M Y', strtotime($entry['entry_date'])) : date('d M Y');
$__osCompanyId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$__osCanPrintBarcode = $__osCompanyId > 0 && \App\Services\GlobalSettingsService::isBarcodeEnabled($__osCompanyId) && can('barcode.print');
?>

<div class="d-flex justify-content-between align-items-center mb-4 d-print-none">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-journal-check me-2 text-primary"></i> Opening Stock Voucher: <span class="font-monospace"><?= e($entryNumber) ?></span>
        </h4>
        <p class="text-muted small mb-0">Recorded on <?= e($entryDate) ?> by <?= e($entry['user_name'] ?? 'Admin') ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/settings/opening-stock') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to List
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Voucher
        </button>
        <?php if ($__osCanPrintBarcode): ?>
        <button type="button" class="btn btn-dark btn-sm fw-semibold" onclick="openSavedOpeningStockBarcodes()">
            <i class="bi bi-upc-scan me-1"></i> Print Barcode
        </button>
        <?php endif; ?>
        <a href="<?= url('/settings/opening-stock/edit/' . $entry['id']) ?>" class="btn btn-outline-success btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit Entry
        </a>
        <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDeleteOpeningStock(<?= (int)$entry['id'] ?>, '<?= e($entryNumber) ?>')">
            <i class="bi bi-trash me-1"></i> Delete
        </button>
    </div>
</div>

<div class="card-custom mb-4">
    <div class="card-body p-4">
        <!-- Voucher Top Details -->
        <div class="row border-bottom pb-3 mb-4">
            <div class="col-sm-6">
                <span class="badge bg-primary-subtle text-primary fw-bold px-3 py-1 mb-2 text-uppercase">Inventory Opening Balance Voucher</span>
                <h3 class="fw-bold text-dark font-monospace mb-1"><?= e($entryNumber) ?></h3>
                <div class="text-muted small">Date: <strong class="text-dark"><?= e($entryDate) ?></strong></div>
            </div>
            <div class="col-sm-6 text-sm-end mt-3 mt-sm-0">
                <div class="text-muted small">Recorded By</div>
                <div class="fw-bold text-dark fs-6"><?= e($entry['user_name'] ?? 'Admin') ?></div>
                <div class="text-muted small mt-1">Audit Timestamp: <?= date('d-m-Y H:i:s', strtotime($entry['created_at'])) ?></div>
            </div>
        </div>

        <?php if (!empty($entry['notes'])): ?>
            <div class="alert alert-light border py-2 px-3 mb-4 small">
                <strong class="text-secondary"><i class="bi bi-chat-left-text me-1"></i> Remarks / Reason:</strong>
                <span class="text-dark ms-1"><?= nl2br(e($entry['notes'])) ?></span>
            </div>
        <?php endif; ?>

        <!-- Line Items Breakdown -->
        <div class="table-responsive mb-4">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th>Item Description</th>
                        <th style="width: 140px;" class="text-center bg-light">Previous Stock</th>
                        <th style="width: 150px;" class="text-center text-primary bg-primary-subtle">Opening Qty Added</th>
                        <th style="width: 110px;" class="text-center">Unit</th>
                        <th style="width: 130px;" class="text-end">Cost Rate</th>
                        <th style="width: 140px;" class="text-center text-success bg-success-subtle">Resulting Stock</th>
                        <th style="width: 140px;" class="text-end">Total Valuation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($entry['items'])): ?>
                        <tr>
                            <td colspan="8" class="text-center py-3 text-muted">No line items found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($entry['items'] as $idx => $item): ?>
                            <tr>
                                <td class="text-center fw-bold text-muted"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($item['item_name']) ?></div>
                                    <?php if (!empty($item['item_code']) || !empty($item['item_barcode'])): ?>
                                        <div class="small text-muted font-monospace">
                                            <?= !empty($item['item_code']) ? 'Code: ' . e($item['item_code']) : '' ?>
                                            <?= !empty($item['item_barcode']) ? ' | Barcode: ' . e($item['item_barcode']) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-monospace text-secondary">
                                    <?= number_format((float)$item['previous_stock'], 3) ?>
                                </td>
                                <td class="text-center fw-bold text-primary font-monospace fs-6">
                                    + <?= number_format((float)$item['quantity'], 3) ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border"><?= e($item['unit_name'] ?: 'PCS') ?></span>
                                </td>
                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$item['rate'], 2) ?>
                                </td>
                                <td class="text-center fw-bold text-success font-monospace fs-6">
                                    <?= number_format((float)$item['new_stock'], 3) ?>
                                </td>
                                <td class="text-end fw-bold font-monospace">
                                    ₹ <?= number_format((float)$item['total_value'], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Totals Summary Card -->
        <div class="row justify-content-end">
            <div class="col-md-5">
                <div class="bg-light p-3 rounded border">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Total Line Items:</span>
                        <strong class="text-dark"><?= (int)($entry['total_items'] ?? count($entry['items'])) ?> items</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2 text-primary">
                        <span class="fw-bold">Total Stock Quantity Added:</span>
                        <strong class="fs-5">+ <?= number_format((float)($entry['total_qty'] ?? 0), 3) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between border-top pt-2">
                        <span class="fw-bold fs-6 text-dark">Total Opening Valuation:</span>
                        <strong class="fs-4 fw-bold text-success">₹ <?= number_format((float)($entry['total_value'] ?? 0), 2) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Opening Stock Confirmation Modal -->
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
                        <i class="bi bi-info-circle me-1"></i> All inward stock quantities recorded by this entry will be automatically deducted from your inventory and stock movements. This action cannot be undone.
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
<?php if ($__osCanPrintBarcode):
    $__db = \App\Core\Database::getInstance();
    $__osBcItems = [];
    foreach (($entry['items'] ?? []) as $__oi) {
        $__itRow = $__db->fetchOne(
            "SELECT `code`, `barcode`, `selling_rate`, `mrp`, `gst_rate` FROM `items` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => (int)$__oi['item_id'], 'cid' => $__osCompanyId]
        ) ?: [];
        $__osBcItems[] = [
            'item_id' => (int)$__oi['item_id'],
            'name' => (string)($__oi['item_name'] ?? 'Item'),
            'code' => (string)($__itRow['code'] ?? $__oi['item_code'] ?? ''),
            'barcode' => trim((string)($__itRow['barcode'] ?? $__oi['item_barcode'] ?? '')),
            'quantity' => (float)($__oi['quantity'] ?? 1),
            'copies' => max(1, (int)round((float)($__oi['quantity'] ?? 1))),
            'purchase_rate' => (float)($__oi['rate'] ?? 0),
            'selling_rate' => (float)($__itRow['selling_rate'] ?? 0),
            'mrp' => (float)($__itRow['mrp'] ?? 0),
            'gst_rate' => (float)($__itRow['gst_rate'] ?? 0),
        ];
    }
?>
function openSavedOpeningStockBarcodes() {
    const items = <?= json_encode($__osBcItems) ?>;
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal(items, { title: 'Print Barcodes — <?= e($entryNumber) ?>' });
    }
}
<?php endif; ?>
</script>
<?php if ($__osCanPrintBarcode): ?>
<?php require dirname(__DIR__, 2) . '/partials/barcode_print_modal.php'; ?>
<?php endif; ?>
