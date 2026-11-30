<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = $gstEnabled ?? \App\Core\Session::get('gst_enabled', false);
$currentSort = $filters['sort'] ?? 'gross_purchases';
$currentDir = $filters['direction'] ?? 'desc';

$selectedVendorId = (int)($filters['vendor_id'] ?? 0);
$selectedVendorDisplay = '';
if ($selectedVendorId > 0 && !empty($vendors)) {
    foreach ($vendors as $v) {
        if ((int)$v['id'] === $selectedVendorId) {
            $selectedVendorDisplay = $v['name'] . (!empty($v['mobile']) ? ' (' . $v['mobile'] . ')' : '');
            break;
        }
    }
}

function sortPurItemUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/purchases/item-wise?' . http_build_query($params));
}

function sortPurItemIcon($col, $currentSort, $currentDir) {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1 small"></i>';
    }
    return $currentDir === 'asc' 
        ? '<i class="bi bi-sort-alpha-down text-primary ms-1"></i>' 
        : '<i class="bi bi-sort-alpha-up text-primary ms-1"></i>';
}
?>

<style>
/* Type & Select Vendor Dropdown */
.type-select-wrapper {
    position: relative;
}
.type-select-dropdown {
    position: absolute;
    top: calc(100% + 2px);
    left: 0;
    right: 0;
    z-index: 1050;
    max-height: 250px;
    overflow-y: auto;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
}
.type-select-option {
    padding: 7px 10px;
    cursor: pointer;
    border-bottom: 1px solid #f1f5f9;
    font-size: 12px;
    transition: background-color 0.1s ease;
}
.type-select-option:last-child {
    border-bottom: none;
}
.type-select-option:hover,
.type-select-option.active {
    background-color: #f0f7ff;
    color: #0d6efd;
}
.type-select-option .ven-title {
    font-weight: 600;
}
.type-select-option .ven-meta {
    font-size: 11px;
    color: #64748b;
}

/* Compact Summary Cards */
.summary-card-small {
    transition: all 0.2s ease-in-out;
    cursor: pointer;
    border-radius: 8px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
}
.summary-card-small:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}
.summary-card-small.active-filter {
    border-color: #0d6efd;
    box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.25);
}
.summary-card-small .card-icon {
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    font-size: 15px;
}
.summary-card-small .card-label {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
    color: #64748b;
}
.summary-card-small .card-value {
    font-size: 16px;
    font-weight: 700;
    line-height: 1.2;
}

/* Sticky and clean table headers */
.purchase-item-table thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    background: #f8fafc;
    border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}
.purchase-item-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.purchase-item-table th a:hover {
    color: #0d6efd;
}

.item-pur-row {
    cursor: pointer;
    transition: background-color 0.15s ease-in-out;
}
.item-pur-row:hover {
    background-color: #f0f7ff !important;
}
.item-pur-link {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
}
.item-pur-link:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}

/* Print layout */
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
    .pagination-container,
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
        <h5 class="text-secondary mb-1">Item Wise Purchase Report</h5>
        <div class="small text-muted">
            Period: <?= !empty($filters['from_date']) ? date('d-m-Y', strtotime($filters['from_date'])) : 'All' ?> to <?= !empty($filters['to_date']) ? date('d-m-Y', strtotime($filters['to_date'])) : 'Present' ?>
            | Printed on <?= date('d M Y, h:i A') ?>
        </div>
    </div>
</div>

<!-- Page Action Bar -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-box-seam me-2"></i>Item Wise Purchase Report
        </h4>
        <div class="text-muted small">
            Product-level procurement analysis, returned quantities, and purchase amounts
        </div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/purchases/item-wise/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (CSV)
        </a>
    </div>
</div>

<!-- 1. Small KPI Summary Cards -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Total Items -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-primary" title="Total distinct items procured">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-boxes"></i>
                </div>
                <div>
                    <div class="card-label">Total Items</div>
                    <div class="card-value text-dark"><?= number_format((float)$summary['total_items']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Quantity Purchased -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" title="Gross quantity purchased">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-box-arrow-in-down"></i>
                </div>
                <div>
                    <div class="card-label">Purchased Qty</div>
                    <div class="card-value text-info"><?= number_format((float)$summary['total_purchased_qty'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Returned Quantity -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" title="Total quantity returned to suppliers">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-arrow-return-right"></i>
                </div>
                <div>
                    <div class="card-label">Returned Qty</div>
                    <div class="card-value text-warning-emphasis"><?= number_format((float)$summary['total_returned_qty'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Quantity Purchased -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-primary" title="Net quantity retained (Purchased - Returned)">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary text-white">
                    <i class="bi bi-check2-circle"></i>
                </div>
                <div>
                    <div class="card-label text-primary">Net Qty</div>
                    <div class="card-value text-primary"><?= number_format((float)$summary['net_purchased_qty'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Gross Purchases -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" title="Total purchase value before returns">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-currency-rupee"></i>
                </div>
                <div>
                    <div class="card-label">Gross Purchases</div>
                    <div class="card-value text-dark"><?= formatCurrency($summary['total_purchase_amount']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Discount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" title="Total item purchase discounts">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-percent"></i>
                </div>
                <div>
                    <div class="card-label">Total Discount</div>
                    <div class="card-value text-warning-emphasis"><?= formatCurrency($summary['total_discount']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($gstEnabled): ?>
    <!-- Total Tax -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" title="Input Tax Credit / Total Purchase Tax">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-shield-check"></i>
                </div>
                <div>
                    <div class="card-label">Purchase Tax</div>
                    <div class="card-value text-info"><?= formatCurrency($summary['total_tax']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Net Purchases -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-success" title="Net procurement spend after debit notes/returns">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success text-white">
                    <i class="bi bi-bag-check"></i>
                </div>
                <div>
                    <div class="card-label text-success">Net Purchases</div>
                    <div class="card-value text-success"><?= formatCurrency($summary['net_purchases']) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Filter Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/purchases/item-wise') ?>" method="GET" id="itemWisePurFilterForm">
            <input type="hidden" name="date_preset" id="filterItemDatePreset" value="<?= e($filters['date_preset']) ?>">
            <input type="hidden" name="return_condition" id="filterReturnCondition" value="<?= e($filters['return_condition']) ?>">

            <!-- Quick Date Buttons -->
            <div class="d-flex flex-wrap gap-1 mb-2 pb-2 border-bottom align-items-center">
                <span class="small text-muted fw-semibold me-2"><i class="bi bi-calendar3 me-1"></i> Quick Dates:</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'today' ? 'active btn-secondary text-white' : '' ?>" onclick="setItemDatePreset('today')">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_week' ? 'active btn-secondary text-white' : '' ?>" onclick="setItemDatePreset('this_week')">This Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_month' ? 'active btn-secondary text-white' : '' ?>" onclick="setItemDatePreset('this_month')">This Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'current_fy' ? 'active btn-secondary text-white' : '' ?>" onclick="setItemDatePreset('current_fy')">Current FY</button>
            </div>

            <!-- Filter Grid -->
            <div class="row g-2">
                <!-- Date Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Date Range</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="from_date" id="filterItemFromDate" class="form-control" value="<?= e($filters['from_date']) ?>">
                        <span class="input-group-text bg-light text-muted">to</span>
                        <input type="date" name="to_date" id="filterItemToDate" class="form-control" value="<?= e($filters['to_date']) ?>">
                    </div>
                </div>

                <!-- Item Group / Category -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Item Group / Category</label>
                    <select name="group_id" class="form-select form-select-sm">
                        <option value="0">All Groups</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= $g['id'] ?>" <?= $filters['group_id'] == $g['id'] ? 'selected' : '' ?>>
                                <?= e($g['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Vendor / Supplier Filter (Type & Select Mode) -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Vendor / Supplier</label>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="vendor_id" id="filterItemVendorId" value="<?= $selectedVendorId ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-person-search"></i></span>
                            <input type="text" 
                                   id="vendorItemSearchInput" 
                                   class="form-control form-control-sm" 
                                   placeholder="Type name, phone or code..." 
                                   value="<?= e($selectedVendorDisplay) ?>" 
                                   autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary btn-sm <?= $selectedVendorId > 0 ? '' : 'd-none' ?>" id="btnClearItemVendor" title="Clear selection (All Vendors)">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow rounded-2 border d-none" id="vendorItemDropdownList"></div>
                    </div>
                </div>

                <!-- Search Item Name / Barcode / Code -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Item Search</label>
                    <input type="search" name="search" class="form-control form-control-sm" placeholder="Name, barcode, code..." value="<?= e($filters['search']) ?>">
                </div>

                <!-- Returns Status -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Returns Status</label>
                    <select name="return_condition_select" class="form-select form-select-sm" onchange="document.getElementById('filterReturnCondition').value = this.value">
                        <option value="all" <?= $filters['return_condition'] === 'all' ? 'selected' : '' ?>>All Items</option>
                        <option value="returned_items" <?= $filters['return_condition'] === 'returned_items' ? 'selected' : '' ?>>Returned Items Only</option>
                        <option value="no_returns" <?= $filters['return_condition'] === 'no_returns' ? 'selected' : '' ?>>Items with No Returns</option>
                    </select>
                </div>

                <!-- Min / Max Quantity Purchased -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Net Quantity Range</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_qty" class="form-control" placeholder="Min Qty" value="<?= $filters['min_qty'] !== null ? e($filters['min_qty']) : '' ?>">
                        <input type="number" step="any" name="max_qty" class="form-control" placeholder="Max Qty" value="<?= $filters['max_qty'] !== null ? e($filters['max_qty']) : '' ?>">
                    </div>
                </div>

                <!-- Min / Max Net Purchase Amount -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Net Purchases Range (₹)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_amount" class="form-control" placeholder="Min ₹" value="<?= $filters['min_amount'] !== null ? e($filters['min_amount']) : '' ?>">
                        <input type="number" step="any" name="max_amount" class="form-control" placeholder="Max ₹" value="<?= $filters['max_amount'] !== null ? e($filters['max_amount']) : '' ?>">
                    </div>
                </div>

                <!-- Actions -->
                <div class="col-md-2 d-flex gap-1 align-items-end ms-auto">
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold flex-grow-1">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    <a href="<?= url('/reports/purchases/item-wise') ?>" class="btn btn-sm btn-outline-secondary" title="Reset all filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- 3. Report Data Table -->
<div class="card-custom mb-4">
    <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold text-dark small">
                <i class="bi bi-table me-1 text-primary"></i> Aggregated Procurement Performance
            </span>
            <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Items</span>
        </div>
        <div class="d-flex align-items-center gap-2 d-print-none">
            <label class="small text-muted mb-0">Show:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changePurItemPerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 purchase-item-table">
                <thead>
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="min-width: 180px;">
                            <a href="<?= sortPurItemUrl('item_name', $currentSort, $currentDir, $filters) ?>">
                                Item Name <?= sortPurItemIcon('item_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;">Barcode</th>
                        <th style="width: 120px;">
                            <a href="<?= sortPurItemUrl('group_name', $currentSort, $currentDir, $filters) ?>">
                                Item Group <?= sortPurItemIcon('group_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 70px;" class="text-center">Unit</th>
                        <th style="width: 110px;" class="text-end">
                            <a href="<?= sortPurItemUrl('purchased_qty', $currentSort, $currentDir, $filters) ?>">
                                Purchased Qty <?= sortPurItemIcon('purchased_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 105px;" class="text-end text-warning-emphasis">
                            <a href="<?= sortPurItemUrl('returned_qty', $currentSort, $currentDir, $filters) ?>">
                                Ret Qty <?= sortPurItemIcon('returned_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-end text-primary bg-primary-subtle">
                            <a href="<?= sortPurItemUrl('net_qty', $currentSort, $currentDir, $filters) ?>">
                                Net Qty <?= sortPurItemIcon('net_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 120px;" class="text-end">
                            <a href="<?= sortPurItemUrl('gross_purchases', $currentSort, $currentDir, $filters) ?>">
                                Gross Purchases (₹) <?= sortPurItemIcon('gross_purchases', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end text-muted">Discount</th>
                        <?php if ($gstEnabled): ?>
                        <th style="width: 115px;" class="text-end">Taxable</th>
                        <th style="width: 100px;" class="text-end text-muted">Tax</th>
                        <?php endif; ?>
                        <th style="width: 125px;" class="text-end text-success bg-success-subtle fw-bold">
                            <a href="<?= sortPurItemUrl('net_purchases', $currentSort, $currentDir, $filters) ?>">
                                Net Purchases (₹) <?= sortPurItemIcon('net_purchases', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $gstEnabled ? 13 : 11 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-box-seam fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No purchase records found matching the selected filters.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        $currentQueryString = http_build_query($filters);
                        foreach ($rows as $idx => $r): 
                            $hasReturn = ((float)$r['returned_qty'] > 0);
                            $itemHistoryUrl = url('/reports/purchases/item-history/' . (int)$r['item_id'] . (!empty($currentQueryString) ? '?return_query=' . urlencode($currentQueryString) : ''));
                        ?>
                            <tr class="item-pur-row" onclick="window.location.href='<?= $itemHistoryUrl ?>'" title="Click to view Purchase History of <?= e($r['item_name']) ?>">
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>

                                <!-- Item Name (Hyperlink to Item Purchase History) -->
                                <td>
                                    <a href="<?= $itemHistoryUrl ?>" class="item-pur-link d-inline-flex align-items-center gap-1" title="Click to view Purchase History of <?= e($r['item_name']) ?>" onclick="event.stopPropagation()">
                                        <span><?= e($r['item_name']) ?></span>
                                        <i class="bi bi-clock-history text-muted small ms-1" style="font-size: 0.75rem;"></i>
                                    </a>
                                </td>

                                <td class="font-monospace text-muted small"><?= e($r['barcode'] ?: '-') ?></td>
                                <td class="text-secondary"><?= e($r['group_name'] ?: 'General') ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border px-2"><?= e($r['unit_name'] ?: 'PCS') ?></span></td>

                                <td class="text-end font-monospace">
                                    <?= number_format((float)$r['purchased_qty'], 3) ?>
                                </td>

                                <td class="text-end font-monospace <?= $hasReturn ? 'text-warning-emphasis fw-bold' : 'text-muted' ?>">
                                    <?= $hasReturn ? number_format((float)$r['returned_qty'], 3) : '-' ?>
                                </td>

                                <td class="text-end font-monospace fw-bold text-primary bg-primary-subtle fs-6">
                                    <?= number_format((float)$r['net_qty'], 3) ?>
                                </td>

                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$r['gross_purchases'], 2) ?>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    <?= (float)$r['discount_amount'] > 0 ? number_format((float)$r['discount_amount'], 2) : '-' ?>
                                </td>

                                <?php if ($gstEnabled): ?>
                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$r['taxable_amount'], 2) ?>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    ₹ <?= number_format((float)$r['tax_amount'], 2) ?>
                                </td>
                                <?php endif; ?>

                                <!-- Net Purchase Amount -->
                                <td class="text-end font-monospace fw-bold text-success bg-success-subtle fs-6">
                                    ₹ <?= number_format((float)$r['net_purchases'], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

                <!-- Summary Row -->
                <?php if (!empty($rows)): ?>
                <tfoot class="table-light border-top border-2 fw-bold small">
                    <tr>
                        <td colspan="5" class="text-uppercase text-end pe-3">Grand Total (Current Selection):</td>
                        <td class="text-end font-monospace">
                            <?= number_format((float)$summary['total_purchased_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace text-warning-emphasis">
                            <?= number_format((float)$summary['total_returned_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-primary bg-primary-subtle">
                            <?= number_format((float)$summary['net_purchased_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace">
                            ₹ <?= number_format((float)$summary['total_purchase_amount'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-muted">
                            ₹ <?= number_format((float)$summary['total_discount'], 2) ?>
                        </td>
                        <?php if ($gstEnabled): ?>
                        <td colspan="2" class="text-end">-</td>
                        <?php endif; ?>
                        <td class="text-end font-monospace fs-6 text-success bg-success-subtle">
                            ₹ <?= number_format((float)$summary['net_purchases'], 2) ?>
                        </td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- 4. Pagination Navigation -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-light py-2 px-3 d-flex justify-content-between align-items-center d-print-none pagination-container">
        <div class="small text-muted">
            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong> (<?= number_format($totalRecords) ?> items)
        </div>
        <nav aria-label="Purchase item report pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/item-wise?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/item-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>

                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                for ($p = $startPage; $p <= $endPage; $p++): 
                ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= url('/reports/purchases/item-wise?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/item-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/item-wise?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
// Vendor data for Type & Select autocomplete
const vendorItemDataset = <?= json_encode(array_map(function($v) {
    return [
        'id' => (int)$v['id'],
        'name' => $v['name'],
        'code' => $v['vendor_code'] ?? '',
        'mobile' => $v['mobile'] ?? '',
        'gstin' => $v['gstin'] ?? ''
    ];
}, $vendors ?? [])) ?>;

// Initialize Type & Select mode for Vendor filter
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('vendorItemSearchInput');
    const hiddenIdInput = document.getElementById('filterItemVendorId');
    const dropdownList = document.getElementById('vendorItemDropdownList');
    const btnClear = document.getElementById('btnClearItemVendor');

    if (!searchInput || !hiddenIdInput || !dropdownList) return;

    function renderVendorDropdown(query) {
        const q = (query || '').toLowerCase().trim();
        const matches = vendorItemDataset.filter(v => {
            if (!q) return true;
            return v.name.toLowerCase().includes(q) ||
                   (v.code && v.code.toLowerCase().includes(q)) ||
                   (v.mobile && v.mobile.toLowerCase().includes(q)) ||
                   (v.gstin && v.gstin.toLowerCase().includes(q));
        }).slice(0, 50);

        if (matches.length === 0) {
            dropdownList.innerHTML = '<div class="p-2 text-muted text-center small">No matching vendors found</div>';
            dropdownList.classList.remove('d-none');
            return;
        }

        let html = '';
        matches.forEach(v => {
            const isSelected = (hiddenIdInput.value == v.id);
            const metaInfo = [v.code, v.mobile, v.gstin].filter(Boolean).join(' • ');
            html += `
                <div class="type-select-option ${isSelected ? 'active' : ''}" data-id="${v.id}" data-name="${v.name}" data-mobile="${v.mobile}">
                    <div class="ven-title">${escapeHtml(v.name)}</div>
                    ${metaInfo ? `<div class="ven-meta">${escapeHtml(metaInfo)}</div>` : ''}
                </div>
            `;
        });
        dropdownList.innerHTML = html;
        dropdownList.classList.remove('d-none');
    }

    searchInput.addEventListener('focus', function() {
        renderVendorDropdown(this.value);
    });

    searchInput.addEventListener('input', function() {
        renderVendorDropdown(this.value);
        if (hiddenIdInput.value) {
            hiddenIdInput.value = '';
            if (btnClear) btnClear.classList.add('d-none');
        }
    });

    dropdownList.addEventListener('click', function(e) {
        const opt = e.target.closest('.type-select-option');
        if (!opt) return;

        const id = opt.getAttribute('data-id');
        const name = opt.getAttribute('data-name');
        const mobile = opt.getAttribute('data-mobile');

        hiddenIdInput.value = id;
        searchInput.value = name + (mobile ? ` (${mobile})` : '');
        dropdownList.classList.add('d-none');
        if (btnClear) btnClear.classList.remove('d-none');
    });

    if (btnClear) {
        btnClear.addEventListener('click', function() {
            hiddenIdInput.value = '';
            searchInput.value = '';
            btnClear.classList.add('d-none');
            searchInput.focus();
        });
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.type-select-wrapper')) {
            dropdownList.classList.add('d-none');
        }
    });

    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
});

// Quick Date Range Handler
function setItemDatePreset(preset) {
    const form = document.getElementById('itemWisePurFilterForm');
    const presetInput = document.getElementById('filterItemDatePreset');
    const fromInput = document.getElementById('filterItemFromDate');
    const toInput = document.getElementById('filterItemToDate');

    presetInput.value = preset;
    fromInput.value = '';
    toInput.value = '';
    form.submit();
}

// Pagination Per Page Handler
function changePurItemPerPage(limit) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', limit);
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
}
</script>
