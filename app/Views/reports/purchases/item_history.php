<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = $gstEnabled ?? \App\Core\Session::get('gst_enabled', false);
$backUrl = url('/reports/purchases/item-wise' . (!empty($returnQueryString) ? '?' . $returnQueryString : ''));

$totalQty = 0;
$totalTaxable = 0;
$totalTax = 0;
$totalAmount = 0;
$transactions = is_array($transactions ?? null) ? $transactions : [];
foreach ($transactions as $t) {
    $totalQty += (float)($t['quantity'] ?? 0);
    $totalTaxable += (float)($t['taxable_amount'] ?? 0);
    $totalTax += (float)($t['tax_amount'] ?? 0);
    $totalAmount += (float)($t['total_amount'] ?? 0);
}
?>

<style>
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
        font-size: 10pt;
    }
    .d-print-none,
    .app-sidebar,
    .navbar,
    .header-area,
    .filter-panel,
    .btn {
        display: none !important;
    }
    .app-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    .print-only-header {
        display: block !important;
        margin-bottom: 20px;
    }
    .table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .table th, .table td {
        border: 1px solid #cccccc !important;
        padding: 4px 6px !important;
    }
}
.print-only-header {
    display: none;
}
.clickable-item {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
}
.clickable-item:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}
</style>

<!-- Print Only Header -->
<div class="print-only-header">
    <div class="text-center pb-2 border-bottom">
        <h3 class="fw-bold mb-0"><?= e($companyName) ?></h3>
        <h5 class="text-secondary mb-1">Item Purchase History: <?= e($item['name']) ?></h5>
        <div class="small text-muted">
            Code: <?= e($item['code'] ?? 'N/A') ?> | Unit: <?= e($item['unit_name']) ?> | Printed on <?= date('d M Y, h:i A') ?>
        </div>
    </div>
</div>

<!-- Page Header & Action Buttons -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-clock-history me-2"></i>Item Purchase History
        </h4>
        <div class="text-muted small">
            Chronological purchase transactions for <strong class="text-dark"><?= e($item['name']) ?></strong>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Item Wise Report
        </a>
        <a href="<?= url('/reports/stock/history/' . $item['id']) ?>" class="btn btn-outline-info btn-sm">
            <i class="bi bi-boxes me-1"></i>View Stock Ledger
        </a>
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Print History
        </button>
    </div>
</div>

<!-- Item Details Header Card -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3">
        <div class="row align-items-center">
            <div class="col-md-7">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-3">
                        <i class="bi bi-box-seam fs-3"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e($item['name']) ?></h5>
                        <div class="d-flex flex-wrap gap-2 text-muted small">
                            <?php if (!empty($item['code'])): ?>
                                <span><i class="bi bi-tag me-1"></i>Code: <strong class="text-dark font-monospace"><?= e($item['code']) ?></strong></span>
                                <span class="text-secondary">•</span>
                            <?php endif; ?>
                            <?php if (!empty($item['barcode'])): ?>
                                <span><i class="bi bi-upc-scan me-1"></i>Barcode: <strong class="text-dark font-monospace"><?= e($item['barcode']) ?></strong></span>
                                <span class="text-secondary">•</span>
                            <?php endif; ?>
                            <span><i class="bi bi-folder2 me-1"></i>Group: <span class="badge bg-light text-dark border"><?= e($item['group_name']) ?></span></span>
                            <span class="text-secondary">•</span>
                            <span><i class="bi bi-rulers me-1"></i>Unit: <strong class="text-dark"><?= e($item['unit_name']) ?></strong></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-5 mt-3 mt-md-0">
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted small" style="font-size: 11px;">PURCHASE BILLS</div>
                            <div class="fw-bold fs-6 text-primary"><?= number_format(count($transactions)) ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted small" style="font-size: 11px;">TOTAL QTY BOUGHT</div>
                            <div class="fw-bold fs-6 text-success"><?= number_format($totalQty, 2) ?> <span class="small text-muted"><?= e($item['unit_name']) ?></span></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted small" style="font-size: 11px;">TOTAL PURCHASES</div>
                            <div class="fw-bold fs-6 text-dark"><?= formatCurrency($totalAmount) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filter Panel -->
<div class="card border-0 shadow-sm mb-3 d-print-none">
    <div class="card-body p-3">
        <form method="GET" action="<?= url('/reports/purchases/item-history/' . $item['id']) ?>" class="row g-2 align-items-end">
            <?php if (!empty($returnQueryString)): ?>
                <input type="hidden" name="return_query" value="<?= e($returnQueryString) ?>">
            <?php endif; ?>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filters['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filters['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1">Vendor / Supplier</label>
                <select name="vendor_id" class="form-select form-select-sm">
                    <option value="">All Vendors</option>
                    <?php foreach ($vendors as $v): ?>
                        <option value="<?= $v['id'] ?>" <?= ((int)($filters['vendor_id'] ?? 0) === (int)$v['id']) ? 'selected' : '' ?>>
                            <?= e($v['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold text-muted mb-1">Purchase / Inv #</label>
                <input type="text" name="purchase_number" class="form-control form-control-sm" placeholder="Search bill #" value="<?= e($filters['purchase_number'] ?? '') ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100" title="Apply Filter">
                    <i class="bi bi-funnel-fill"></i>
                </button>
                <a href="<?= url('/reports/purchases/item-history/' . $item['id'] . (!empty($returnQueryString) ? '?return_query=' . rawurlencode($returnQueryString) : '')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Transactions Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 13px;">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 50px;">#</th>
                        <th>Purchase Date</th>
                        <th>Purchase #</th>
                        <th>Supplier Inv #</th>
                        <th>Vendor Name</th>
                        <th class="text-end">Qty Bought</th>
                        <th class="text-end">Purchase Rate</th>
                        <th class="text-end">Line Discount</th>
                        <?php if ($gstEnabled): ?>
                            <th class="text-end">Taxable Amt</th>
                            <th class="text-end">Tax Amt</th>
                        <?php endif; ?>
                        <th class="text-end">Net Total</th>
                        <th class="text-center">Bill Status</th>
                        <th class="text-center">Payment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="<?= $gstEnabled ? 13 : 11 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                                No purchase transactions found for this item with the selected filters.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php
                        $statsMap = is_array($unitPicStats ?? null) ? $unitPicStats : [];
                        $picFeatureOn = !empty($itemPictureEnabled);
                        foreach ($transactions as $index => $row):
                            $lineId = (int)($row['line_id'] ?? 0);
                            $lineStat = $statsMap[$lineId] ?? ['unit_count' => 0, 'picture_count' => 0];
                            $hasUnitDrilldown = ($picFeatureOn || $lineStat['unit_count'] > 0 || $lineStat['picture_count'] > 0);
                            $billLink = $hasUnitDrilldown
                                ? url('/reports/purchases/item-bill/' . (int)$row['purchase_id'] . '/' . (int)$item['id'] . (!empty($returnQueryString) ? '?return_query=' . rawurlencode($returnQueryString) : ''))
                                : url('/purchases/view/' . (int)$row['purchase_id']);
                        ?>
                            <tr>
                                <td class="text-center text-muted"><?= $index + 1 ?></td>
                                <td><?= date('d-m-Y', strtotime($row['purchase_date'])) ?></td>
                                <td>
                                    <a href="<?= $billLink ?>" class="clickable-item font-monospace" title="<?= $hasUnitDrilldown ? 'Open Purchase Bill Units & Pictures' : 'View Purchase Bill' ?>">
                                        <?= e($row['purchase_number']) ?>
                                    </a>
                                    <?php if ($lineStat['picture_count'] > 0): ?>
                                        <a href="<?= $billLink ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none ms-1" title="View barcode-wise item pictures">
                                            <i class="bi bi-camera-fill me-1"></i><?= (int)$lineStat['picture_count'] ?><?= $lineStat['unit_count'] > 0 ? '/' . (int)$lineStat['unit_count'] : '' ?>
                                        </a>
                                    <?php elseif ($lineStat['unit_count'] > 1): ?>
                                        <a href="<?= $billLink ?>" class="badge bg-light text-secondary border text-decoration-none ms-1" title="View individual unit barcodes">
                                            <i class="bi bi-upc me-1"></i><?= (int)$lineStat['unit_count'] ?> units
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace text-secondary">
                                    <?= e($row['supplier_invoice_number'] ?: '-') ?>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= e($row['vendor_name']) ?></span>
                                </td>
                                <td class="text-end fw-bold text-dark">
                                    <?= number_format((float)$row['quantity'], 2) ?>
                                    <span class="small text-muted fw-normal"><?= e($item['unit_name']) ?></span>
                                </td>
                                <td class="text-end"><?= formatCurrency($row['rate']) ?></td>
                                <td class="text-end text-muted"><?= (float)$row['discount_amount'] > 0 ? formatCurrency($row['discount_amount']) : '-' ?></td>
                                <?php if ($gstEnabled): ?>
                                    <td class="text-end"><?= formatCurrency($row['taxable_amount']) ?></td>
                                    <td class="text-end text-muted"><?= formatCurrency($row['tax_amount']) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-bold text-primary"><?= formatCurrency($row['total_amount']) ?></td>
                                <td class="text-center">
                                    <?php
                                    $status = strtolower($row['bill_status'] ?? 'active');
                                    $statusBadge = match($status) {
                                        'active' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
                                        'cancelled' => 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25',
                                        default => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25'
                                    };
                                    ?>
                                    <span class="badge <?= $statusBadge ?> px-2 py-1"><?= ucfirst($status) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php
                                    $pStatus = strtolower($row['payment_status'] ?? 'unpaid');
                                    $pBadge = match($pStatus) {
                                        'paid' => 'bg-success text-white',
                                        'partial', 'partially_paid' => 'bg-warning text-dark',
                                        'unpaid' => 'bg-danger text-white',
                                        default => 'bg-secondary text-white'
                                    };
                                    ?>
                                    <span class="badge <?= $pBadge ?> px-2 py-1"><?= ucfirst($pStatus) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($transactions)): ?>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="5" class="text-end text-uppercase">Total Summary:</td>
                            <td class="text-end text-success"><?= number_format($totalQty, 2) ?> <span class="small"><?= e($item['unit_name']) ?></span></td>
                            <td class="text-end">-</td>
                            <td class="text-end">-</td>
                            <?php if ($gstEnabled): ?>
                                <td class="text-end"><?= formatCurrency($totalTaxable) ?></td>
                                <td class="text-end"><?= formatCurrency($totalTax) ?></td>
                            <?php endif; ?>
                            <td class="text-end text-primary fs-6"><?= formatCurrency($totalAmount) ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
