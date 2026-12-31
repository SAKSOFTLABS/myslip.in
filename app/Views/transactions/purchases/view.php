<?php
$__purCompanyId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$__purCanPrintBarcode = $__purCompanyId > 0 && \App\Services\GlobalSettingsService::isBarcodeEnabled($__purCompanyId) && can('barcode.print');
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">Purchase: <?= e($purchase['purchase_number']) ?></h4>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-<?= $purchase['status'] === 'active' ? 'warning text-dark' : 'danger' ?> text-uppercase">
                <?= ucfirst($purchase['status']) ?>
            </span>
            <span class="text-muted small">Dated: <?= formatDate($purchase['purchase_date']) ?></span>
            <?php if ($purchase['supplier_invoice_number']): ?>
                <span class="badge bg-light text-dark border">Supplier Inv: <?= e($purchase['supplier_invoice_number']) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/purchases') ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Bills
        </a>
        <?php if ($__purCanPrintBarcode): ?>
            <button type="button" class="btn btn-dark fw-semibold" onclick="openSavedPurchaseBarcodes()">
                <i class="bi bi-upc-scan me-1"></i> Print Barcode
            </button>
        <?php endif; ?>
        <a href="<?= url('/purchases/edit/' . $purchase['id']) ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1"></i> Edit Bill
        </a>
        <?php if ($purchase['status'] === 'active'): ?>
            <button type="button" class="btn btn-outline-warning text-dark" data-bs-toggle="modal" data-bs-target="#cancelPurchaseModal">
                <i class="bi bi-x-circle me-1"></i> Cancel Bill
            </button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deletePurchaseModal">
            <i class="bi bi-trash me-1"></i> Delete Bill
        </button>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header"><span class="fw-bold">Vendor / Supplier Details</span></div>
            <div class="card-body">
                <h5 class="fw-bold text-dark mb-1"><?= e($purchase['vendor_name']) ?></h5>
                <div class="text-muted small mb-1"><i class="bi bi-geo-alt me-1"></i> <?= e($purchase['vendor_state']) ?> (State Code: <?= e($purchase['vendor_state_code']) ?>)</div>
                <div class="text-muted small"><i class="bi bi-shield-check me-1"></i> GSTIN: <?= e($purchase['vendor_gstin'] ?: 'Unregistered') ?></div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header"><span class="fw-bold">Payment & Settlement</span></div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Payment Mode:</span>
                    <span class="fw-bold text-uppercase"><?= !empty($settlementBreakdown) && count($settlementBreakdown) > 1 ? 'SPLIT PAYMENT' : e($purchase['payment_mode']) ?></span>
                </div>
                <?php if (!empty($settlementBreakdown)): ?>
                <div class="border rounded bg-light p-2 mb-2">
                    <div class="text-muted small fw-semibold mb-1"><i class="bi bi-wallet2 me-1"></i>Settlement Breakdown</div>
                    <?php foreach ($settlementBreakdown as $sb): ?>
                    <div class="d-flex justify-content-between small py-1 border-bottom border-light-subtle">
                        <span><?= e($sb['mode_label']) ?><?= !empty($sb['account_name']) ? ' <span class="text-muted">(' . e($sb['account_name']) . ')</span>' : '' ?></span>
                        <span class="fw-semibold text-success"><?= formatCurrency($sb['amount']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Paid Amount:</span>
                    <span class="fw-bold text-success"><?= formatCurrency($purchase['paid_amount']) ?></span>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Balance Payable:</span>
                    <span class="fw-bold text-danger"><?= formatCurrency($purchase['balance_amount']) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Item Table -->
<div class="card-custom mb-4">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-bordered mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center">#</th>
                        <th>Item Description</th>
                        <th>HSN/SAC</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Cost Rate</th>
                        <th class="text-end">Taxable</th>
                        <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                            <th class="text-center">GST %</th>
                            <th class="text-end">Tax Amount</th>
                        <?php endif; ?>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $count = 1;
                    foreach ($purchase['items'] as $item): 
                        $lineTax = (float)$item['cgst_amount'] + (float)$item['sgst_amount'] + (float)$item['igst_amount'];
                    ?>
                        <tr>
                            <td class="text-center"><?= $count++ ?></td>
                            <td>
                                <strong><?= e($item['item_name']) ?></strong>
                                <?php if (!empty($item['barcode'])): ?>
                                    <div class="mt-1">
                                        <span class="badge bg-light text-dark border font-monospace" style="font-size: 0.72rem;">
                                            <i class="bi bi-upc me-1 text-primary"></i><?= e($item['barcode']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($item['hsn_sac'] ?: '-') ?></td>
                            <td class="text-center fw-bold"><?= formatQty($item['quantity']) ?> <?= e($item['unit_name']) ?></td>
                            <td class="text-end"><?= formatCurrency($item['rate'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($item['taxable_amount'], false) ?></td>
                            <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                                <td class="text-center"><span class="badge bg-warning-subtle text-dark"><?= (float)$item['gst_rate'] ?>%</span></td>
                                <td class="text-end"><?= formatCurrency($lineTax, false) ?></td>
                            <?php endif; ?>
                            <td class="text-end fw-bold"><?= formatCurrency($item['total_amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="<?= \App\Core\Session::get('gst_enabled', true) ? '8' : '6' ?>" class="text-end fw-bold">Taxable Amount:</td>
                        <td class="text-end fw-bold"><?= formatCurrency($purchase['taxable_amount']) ?></td>
                    </tr>
                    <?php if (\App\Core\Session::get('gst_enabled', true) && (float)$purchase['total_tax_amount'] > 0): ?>
                        <tr>
                            <td colspan="<?= $purchase['is_interstate'] ? '8' : '8' ?>" class="text-end text-muted">Input GST Total:</td>
                            <td class="text-end text-warning fw-bold"><?= formatCurrency($purchase['total_tax_amount']) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if (!empty($billAdjustments)): ?>
                        <?php foreach ($billAdjustments as $ba): ?>
                            <?php $baIsAdd = ($ba['nature'] ?? '') === 'addition'; ?>
                            <tr>
                                <td colspan="<?= \App\Core\Session::get('gst_enabled', true) ? '8' : '6' ?>" class="text-end text-muted small">
                                    <?= e($ba['adjustment_name']) ?>
                                    <?php if (($ba['input_mode'] ?? '') === 'percent' && (float)($ba['percentage'] ?? 0) > 0): ?>
                                        (<?= rtrim(rtrim(number_format((float)$ba['percentage'], 2), '0'), '.') ?>%)
                                    <?php endif; ?>
                                    <?= $baIsAdd ? '(Add)' : '(Less)' ?>:
                                </td>
                                <td class="text-end small fw-semibold <?= $baIsAdd ? 'text-success' : 'text-danger' ?>">
                                    <?= $baIsAdd ? '+' : '−' ?> <?= formatCurrency($ba['amount']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ((float)($purchase['round_off'] ?? 0) != 0): ?>
                        <tr>
                            <td colspan="<?= \App\Core\Session::get('gst_enabled', true) ? '8' : '6' ?>" class="text-end text-muted">Round Off:</td>
                            <td class="text-end"><?= formatCurrency($purchase['round_off']) ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr class="table-dark fs-5 fw-bold">
                        <td colspan="<?= \App\Core\Session::get('gst_enabled', true) ? '8' : '6' ?>" class="text-end text-white">Grand Total:</td>
                        <td class="text-end text-success"><?= formatCurrency($purchase['grand_total']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Cancel Purchase Modal -->
<?php if ($purchase['status'] === 'active'): ?>
<div class="modal fade" id="cancelPurchaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= url('/purchases/cancel/' . $purchase['id']) ?>" method="POST">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Cancel Purchase Bill</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">
                        Cancelling will reverse all added inward inventory stock and reverse vendor credit from accounting ledgers.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Reason for Cancellation <span class="text-danger">*</span></label>
                        <input type="text" name="cancelled_reason" class="form-control" placeholder="e.g. Duplicate entry, supplier cancelled invoice" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger fw-bold">Confirm Cancellation</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Purchase Bill Modal -->
<div class="modal fade" id="deletePurchaseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= url('/purchases/delete/' . $purchase['id']) ?>" method="POST">
                <?= csrf_field() ?>
                <div class="modal-header bg-danger text-white py-2">
                    <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-trash-fill me-2"></i> Delete Purchase Bill</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <p class="mb-2">Are you sure you want to permanently delete Purchase Bill <strong class="text-danger"><?= e($purchase['purchase_number']) ?></strong>?</p>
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

<?php if ($__purCanPrintBarcode):
    $__db = \App\Core\Database::getInstance();
    $__purBcItems = [];
    foreach (($purchase['items'] ?? []) as $__pi) {
        $__itRow = $__db->fetchOne(
            "SELECT `code`, `barcode`, `selling_rate`, `mrp`, `gst_rate` FROM `items` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => (int)$__pi['item_id'], 'cid' => $__purCompanyId]
        ) ?: [];
        $__rowBc = trim((string)($__pi['barcode'] ?? ''));
        $__unitRows = [];
        if (!empty($__pi['id'])) {
            try {
                $__unitRows = $__db->fetchAll(
                    "SELECT `barcode`, `selling_rate`, `mrp` FROM `item_barcodes` WHERE `company_id` = :cid AND `purchase_item_id` = :piid ORDER BY `id` ASC",
                    ['cid' => $__purCompanyId, 'piid' => (int)$__pi['id']]
                );
            } catch (\Throwable $__e) {
                $__unitRows = [];
            }
        }
        if (count($__unitRows) > 1) {
            foreach ($__unitRows as $__ur) {
                $__uSale = ($__ur['selling_rate'] !== null && (float)$__ur['selling_rate'] > 0)
                    ? (float)$__ur['selling_rate']
                    : (float)($__itRow['selling_rate'] ?? 0);
                $__purBcItems[] = [
                    'item_id' => (int)$__pi['item_id'],
                    'name' => (string)($__pi['item_name'] ?? 'Item'),
                    'code' => (string)($__itRow['code'] ?? ''),
                    'barcode' => trim((string)$__ur['barcode']),
                    'quantity' => 1,
                    'copies' => 1,
                    'purchase_rate' => (float)($__pi['rate'] ?? 0),
                    'selling_rate' => $__uSale,
                    'mrp' => ($__ur['mrp'] !== null && (float)$__ur['mrp'] > 0) ? (float)$__ur['mrp'] : (float)($__itRow['mrp'] ?? 0),
                    'gst_rate' => (float)($__pi['gst_rate'] ?? $__itRow['gst_rate'] ?? 0),
                ];
            }
            continue;
        }
        $__batchSale = (!empty($__unitRows[0]['selling_rate']) && (float)$__unitRows[0]['selling_rate'] > 0)
            ? (float)$__unitRows[0]['selling_rate']
            : null;
        $__purBcItems[] = [
            'item_id' => (int)$__pi['item_id'],
            'name' => (string)($__pi['item_name'] ?? 'Item'),
            'code' => (string)($__itRow['code'] ?? ''),
            'barcode' => $__rowBc !== '' ? $__rowBc : trim((string)($__itRow['barcode'] ?? '')),
            'quantity' => (float)($__pi['quantity'] ?? 1),
            'copies' => max(1, (int)round((float)($__pi['quantity'] ?? 1))),
            'purchase_rate' => (float)($__pi['rate'] ?? 0),
            'selling_rate' => $__batchSale !== null ? $__batchSale : (float)($__itRow['selling_rate'] ?? 0),
            'mrp' => (float)($__itRow['mrp'] ?? 0),
            'gst_rate' => (float)($__pi['gst_rate'] ?? $__itRow['gst_rate'] ?? 0),
        ];
    }
?>
<script>
function openSavedPurchaseBarcodes() {
    const items = <?= json_encode($__purBcItems) ?>;
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal(items, { title: 'Print Barcodes — <?= e($purchase['purchase_number']) ?>' });
    }
}
</script>
<?php require dirname(__DIR__, 2) . '/partials/barcode_print_modal.php'; ?>
<?php endif; ?>
