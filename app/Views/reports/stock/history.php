<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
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
</style>

<!-- Print Only Header -->
<div class="print-only-header">
    <div class="text-center pb-2 border-bottom">
        <h3 class="fw-bold mb-0"><?= e($companyName) ?></h3>
        <h5 class="text-secondary mb-1">Stock Transaction Ledger / Movement History</h5>
        <div class="fw-bold text-dark fs-6"><?= e($item['name']) ?> <?= $item['code'] ? '[' . e($item['code']) . ']' : '' ?></div>
        <div class="small text-muted">
            Printed on <?= date('d M Y, h:i A') ?> 
            <?= !empty($filters['from_date']) ? ' | Period: ' . date('d-m-Y', strtotime($filters['from_date'])) . ' to ' . (!empty($filters['to_date']) ? date('d-m-Y', strtotime($filters['to_date'])) : 'Today') : ' | Complete Ledger' ?>
        </div>
    </div>
</div>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-clock-history me-2"></i> Stock History: <span class="text-dark"><?= e($item['name']) ?></span>
        </h4>
        <p class="text-muted small mb-0">Chronological stock transaction ledger with running balances and voucher audit links</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/reports/stock') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Stock Report
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()" title="Print Stock Ledger">
            <i class="bi bi-printer me-1"></i> Print Ledger
        </button>
        <a href="<?= url('/reports/stock/history/' . $item['id'] . '/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export Ledger to CSV / Excel">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel / CSV
        </a>
    </div>
</div>

<!-- Item Overview & Status Meta Cards -->
<div class="card-custom mb-3">
    <div class="card-body p-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-5 border-end">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-3 bg-primary-subtle text-primary rounded-3 fs-3">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e($item['name']) ?></h5>
                        <div class="small text-muted font-monospace">
                            <?= $item['code'] ? 'Code: <strong class="text-dark">' . e($item['code']) . '</strong> | ' : '' ?>
                            <?= $item['barcode'] ? 'Barcode: <strong class="text-dark">' . e($item['barcode']) . '</strong> | ' : '' ?>
                            Group: <strong class="text-dark"><?= e($item['group_name']) ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-7">
                <div class="row g-2 text-center">
                    <div class="col-3">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Current In-Hand Stock</div>
                        <div class="fs-5 fw-bold text-primary mt-1">
                            <?= number_format((float)$currentStock, 3) ?> <span class="fs-6 text-muted fw-normal"><?= e($item['unit_name']) ?></span>
                        </div>
                    </div>
                    <div class="col-3 border-start">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Valuation Rate</div>
                        <div class="fs-5 fw-bold text-dark mt-1">
                            ₹ <?= number_format((float)$costRate, 2) ?>
                        </div>
                    </div>
                    <div class="col-3 border-start">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Stock Value</div>
                        <div class="fs-5 fw-bold text-success mt-1">
                            ₹ <?= number_format((float)$stockValue, 2) ?>
                        </div>
                    </div>
                    <div class="col-3 border-start">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Reorder Level</div>
                        <div class="fs-5 fw-bold text-secondary mt-1">
                            <?= (float)$item['reorder_level'] > 0 ? number_format((float)$item['reorder_level'], 3) : '-' ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Filter Panel for Stock History -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/stock/history/' . $item['id']) ?>" method="GET" class="row g-2 align-items-end">
            <!-- Date Range -->
            <div class="col-md-4">
                <label class="form-label small fw-semibold text-secondary mb-1">Date Period (From &amp; To)</label>
                <div class="input-group input-group-sm">
                    <input type="date" name="from_date" class="form-control" value="<?= e($filters['from_date']) ?>" placeholder="From">
                    <span class="input-group-text bg-light">to</span>
                    <input type="date" name="to_date" class="form-control" value="<?= e($filters['to_date']) ?>" placeholder="To">
                </div>
            </div>

            <!-- Transaction Type -->
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Transaction Type</label>
                <select name="tx_type" class="form-select form-select-sm">
                    <option value="all" <?= $filters['tx_type'] === 'all' ? 'selected' : '' ?>>All Transaction Types</option>
                    <option value="purchase" <?= $filters['tx_type'] === 'purchase' ? 'selected' : '' ?>>Purchase Inward</option>
                    <option value="sale" <?= $filters['tx_type'] === 'sale' ? 'selected' : '' ?>>Sales Outward</option>
                    <option value="opening" <?= $filters['tx_type'] === 'opening' ? 'selected' : '' ?>>Opening Stock Voucher</option>
                    <option value="sales_return" <?= $filters['tx_type'] === 'sales_return' ? 'selected' : '' ?>>Sales Return Inward</option>
                    <option value="purchase_return" <?= $filters['tx_type'] === 'purchase_return' ? 'selected' : '' ?>>Purchase Return Outward</option>
                    <option value="adjustment" <?= $filters['tx_type'] === 'adjustment' ? 'selected' : '' ?>>Stock Adjustment</option>
                </select>
            </div>

            <!-- Search (Voucher #, Party Name) -->
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Voucher # / Party / Note</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="search" name="search" class="form-control" placeholder="Search voucher #, party..." value="<?= e($filters['search']) ?>">
                </div>
            </div>

            <!-- Buttons -->
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary fw-semibold flex-grow-1">
                    <i class="bi bi-funnel-fill me-1"></i> Filter
                </button>
                <a href="<?= url('/reports/stock/history/' . $item['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Reset filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Stock Transaction Ledger Table -->
<div class="card-custom mb-4">
    <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0 text-dark">
            <i class="bi bi-receipt-cutoff me-1 text-primary"></i> Stock Movement Ledger
        </h6>
        <span class="badge bg-secondary"><?= count($movements) ?> Transactions</span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 110px;">Date</th>
                        <th style="width: 140px;">Type</th>
                        <th style="width: 150px;">Voucher #</th>
                        <th style="width: 130px;">Reference #</th>
                        <th style="min-width: 180px;">Party / Account</th>
                        <th style="width: 120px;" class="text-end text-success bg-success-subtle">Stock In (+)</th>
                        <th style="width: 120px;" class="text-end text-danger bg-danger-subtle">Stock Out (-)</th>
                        <th style="width: 130px;" class="text-end text-primary bg-primary-subtle fw-bold">Running Balance</th>
                        <th style="width: 110px;" class="text-end">Rate (₹)</th>
                        <th style="width: 120px;" class="text-end">Total Value</th>
                        <th style="width: 110px;">Created By</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <!-- Pre-period Opening Balance Row -->
                    <?php if (!empty($filters['from_date'])): ?>
                    <tr class="table-light fw-semibold">
                        <td class="text-center text-muted">-</td>
                        <td><?= date('d-m-Y', strtotime($filters['from_date'])) ?></td>
                        <td><span class="badge bg-secondary-subtle text-secondary border">OPENING BALANCE</span></td>
                        <td class="text-muted font-monospace">-</td>
                        <td class="text-muted">-</td>
                        <td><strong class="text-dark">Opening Balance B/F</strong></td>
                        <td class="text-end text-muted">-</td>
                        <td class="text-end text-muted">-</td>
                        <td class="text-end font-monospace fw-bold fs-6 text-primary bg-primary-subtle">
                            <?= number_format((float)$openingBalance, 3) ?>
                        </td>
                        <td class="text-end text-muted">-</td>
                        <td class="text-end text-muted">-</td>
                        <td class="text-muted small">System</td>
                    </tr>
                    <?php endif; ?>

                    <?php if (empty($movements)): ?>
                        <tr>
                            <td colspan="12" class="text-center py-5 text-muted">
                                <i class="bi bi-clock-history fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No stock movements found for the selected period.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($movements as $idx => $m): 
                            $type = $m['transaction_type'];
                            $badgeClass = 'bg-secondary';
                            $typeLabel = strtoupper(str_replace('_', ' ', $type));

                            if ($type === 'purchase') {
                                $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                $typeLabel = 'PURCHASE';
                            } elseif ($type === 'sale') {
                                $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                                $typeLabel = 'SALES';
                            } elseif ($type === 'opening') {
                                $badgeClass = 'bg-info-subtle text-info-emphasis border border-info-subtle';
                                $typeLabel = 'OPENING STOCK';
                            } elseif ($type === 'sales_return') {
                                $badgeClass = 'bg-teal-subtle text-dark border';
                                $typeLabel = 'SALES RETURN';
                            } elseif ($type === 'purchase_return') {
                                $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                $typeLabel = 'PURCHASE RETURN';
                            }
                        ?>
                            <tr>
                                <td class="text-center text-muted fw-semibold"><?= $idx + 1 ?></td>
                                <td><?= date('d-m-Y', strtotime($m['transaction_date'])) ?></td>
                                <td><span class="badge <?= $badgeClass ?> px-2 py-1"><?= $typeLabel ?></span></td>
                                
                                <!-- Voucher Number Hyperlink (Clickable to view bill/voucher!) -->
                                <td>
                                    <?php if (!empty($m['voucher_view_url'])): ?>
                                        <a href="<?= url($m['voucher_view_url']) ?>" class="fw-bold font-monospace text-primary text-decoration-none" title="Click to view voucher">
                                            <?= e($m['voucher_number']) ?> <i class="bi bi-box-arrow-up-right small ms-1"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="font-monospace text-dark"><?= e($m['voucher_number']) ?></span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-muted small"><?= e($m['reference_number'] ?: '-') ?></td>
                                
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($m['party_name']) ?></div>
                                    <?php if (!empty($m['remarks'])): ?>
                                        <div class="text-muted" style="font-size: 11px;"><?= e($m['remarks']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Stock In -->
                                <td class="text-end font-monospace text-success fw-bold bg-success-subtle">
                                    <?= (float)$m['qty_in'] > 0 ? '+ ' . number_format((float)$m['qty_in'], 3) : '-' ?>
                                </td>

                                <!-- Stock Out -->
                                <td class="text-end font-monospace text-danger fw-bold bg-danger-subtle">
                                    <?= (float)$m['qty_out'] > 0 ? '- ' . number_format((float)$m['qty_out'], 3) : '-' ?>
                                </td>

                                <!-- Running Balance -->
                                <td class="text-end font-monospace fw-bold fs-6 text-primary bg-primary-subtle">
                                    <?= number_format((float)$m['running_balance'], 3) ?>
                                </td>

                                <td class="text-end font-monospace">
                                    <?= (float)$m['rate'] > 0 ? '₹ ' . number_format((float)$m['rate'], 2) : '-' ?>
                                </td>

                                <td class="text-end font-monospace fw-semibold">
                                    <?= (float)$m['total_value'] > 0 ? '₹ ' . number_format((float)$m['total_value'], 2) : '-' ?>
                                </td>

                                <td class="small text-muted"><?= e($m['created_by_name'] ?: 'Admin') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

                <!-- Grand Summary Footers -->
                <?php if (!empty($movements)): ?>
                <tfoot class="table-light border-top border-2 fw-bold small">
                    <tr>
                        <td colspan="6" class="text-uppercase text-end pe-3">Totals for Period:</td>
                        <td class="text-end font-monospace text-success fs-6">
                            + <?= number_format((float)$totalIn, 3) ?>
                        </td>
                        <td class="text-end font-monospace text-danger fs-6">
                            - <?= number_format((float)$totalOut, 3) ?>
                        </td>
                        <td class="text-end font-monospace text-primary fs-5 bg-primary-subtle">
                            <?= number_format((float)$closingBalance, 3) ?>
                        </td>
                        <td colspan="3" class="text-muted small">
                            Closing Balance as of <?= !empty($filters['to_date']) ? date('d-m-Y', strtotime($filters['to_date'])) : 'Today' ?>
                        </td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
