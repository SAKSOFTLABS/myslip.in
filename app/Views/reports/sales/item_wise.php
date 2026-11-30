<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = $gstEnabled ?? \App\Core\Session::get('gst_enabled', false);
$currentSort = $filters['sort'] ?? 'gross_sales';
$currentDir = $filters['direction'] ?? 'desc';

$selectedCustomerId = (int)($filters['customer_id'] ?? 0);
$selectedCustomerDisplay = '';
if ($selectedCustomerId > 0 && !empty($customers)) {
    foreach ($customers as $c) {
        if ((int)$c['id'] === $selectedCustomerId) {
            $selectedCustomerDisplay = $c['name'] . (!empty($c['mobile']) ? ' (' . $c['mobile'] . ')' : '');
            break;
        }
    }
}

function sortItemUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/sales/item-wise?' . http_build_query($params));
}

function sortItemIcon($col, $currentSort, $currentDir) {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1 small"></i>';
    }
    return $currentDir === 'asc' 
        ? '<i class="bi bi-sort-alpha-down text-primary ms-1"></i>' 
        : '<i class="bi bi-sort-alpha-up text-primary ms-1"></i>';
}
?>

<style>
/* Type & Select Customer Dropdown */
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
.type-select-option .cust-title {
    font-weight: 600;
}
.type-select-option .cust-meta {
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
.sales-item-table thead th {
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
.sales-item-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.sales-item-table th a:hover {
    color: #0d6efd;
}

.item-sales-row {
    cursor: pointer;
    transition: background-color 0.15s ease-in-out;
}
.item-sales-row:hover {
    background-color: #f0f7ff !important;
}
.item-sales-link {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
}
.item-sales-link:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}
.item-stock-link {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
}
.item-stock-link:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}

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
    .sales-item-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .sales-item-table th, 
    .sales-item-table td {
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
        <h5 class="text-secondary mb-1">Item Wise Sales Report</h5>
        <div class="small text-muted">
            Generated on <?= date('d M Y, h:i A') ?> 
            <?= !empty($filters['from_date']) ? ' | Period: ' . date('d-m-Y', strtotime($filters['from_date'])) . ' to ' . (!empty($filters['to_date']) ? date('d-m-Y', strtotime($filters['to_date'])) : 'Today') : ' | All Time' ?>
        </div>
    </div>
</div>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-box-seam me-2"></i> Item Wise Sales Report
        </h4>
        <p class="text-muted small mb-0">Item-wise sales performance aggregated from line items, including sales returns, discounts, and taxes</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/sales/item-wise/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (CSV)
        </a>
    </div>
</div>

<!-- 1. Small KPI Summary Cards -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Total Items Sold -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyItemCardFilter('all')" title="Unique items sold">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-boxes"></i>
                </div>
                <div>
                    <div class="card-label">Items Sold</div>
                    <div class="card-value text-dark"><?= number_format((float)$summary['total_items_sold']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Quantity Sold -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-cart-check"></i>
                </div>
                <div>
                    <div class="card-label">Qty Sold</div>
                    <div class="card-value text-info"><?= number_format((float)$summary['total_sold_qty'], 3) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Returned Qty -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['return_condition'] === 'returned_items') ? 'active-filter' : '' ?>" onclick="applyItemCardFilter('returned')" title="Click to view returned items">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-arrow-return-left"></i>
                </div>
                <div>
                    <div class="card-label">Qty Returned</div>
                    <div class="card-value text-warning-emphasis"><?= number_format((float)$summary['total_returned_qty'], 3) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Quantity Sold -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-teal-subtle text-teal">
                    <i class="bi bi-stack"></i>
                </div>
                <div>
                    <div class="card-label">Net Qty Sold</div>
                    <div class="card-value text-teal"><?= number_format((float)$summary['net_sold_qty'], 3) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Sales Amount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-currency-rupee"></i>
                </div>
                <div>
                    <div class="card-label">Gross Sales</div>
                    <div class="card-value text-primary">₹ <?= number_format((float)$summary['total_sales_amount'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Discount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-percent"></i>
                </div>
                <div>
                    <div class="card-label">Discount</div>
                    <div class="card-value text-secondary">₹ <?= number_format((float)$summary['total_discount'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Sales -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-success">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success text-white">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
                <div>
                    <div class="card-label text-success">Net Sales</div>
                    <div class="card-value text-success">₹ <?= number_format((float)$summary['net_sales'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Filter Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/sales/item-wise') ?>" method="GET" id="itemWiseFilterForm">
            <input type="hidden" name="date_preset" id="filterItemDatePreset" value="<?= e($filters['date_preset']) ?>">
            <input type="hidden" name="return_condition" id="filterReturnCondition" value="<?= e($filters['return_condition']) ?>">
            <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
            <input type="hidden" name="direction" value="<?= e($filters['direction']) ?>">
            <input type="hidden" name="per_page" value="<?= (int)$perPage ?>">

            <!-- Quick Date Selection Badges -->
            <div class="d-flex flex-wrap align-items-center gap-1 mb-2 pb-2 border-bottom">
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

                <!-- Customer Filter (Type & Select Mode) -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Customer / Party</label>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="customer_id" id="filterCustomerId" value="<?= $selectedCustomerId ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-person-search"></i></span>
                            <input type="text" 
                                   id="customerSearchInput" 
                                   class="form-control form-control-sm" 
                                   placeholder="Type name, phone or code..." 
                                   value="<?= e($selectedCustomerDisplay) ?>" 
                                   autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary btn-sm <?= $selectedCustomerId > 0 ? '' : 'd-none' ?>" id="btnClearCustomer" title="Clear selection (All Customers)">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow rounded-2 border d-none" id="customerDropdownList"></div>
                    </div>
                </div>

                <!-- Search Item Name / Code / Barcode -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Item Search</label>
                    <input type="search" name="search" class="form-control form-control-sm" placeholder="Name, code, barcode..." value="<?= e($filters['search']) ?>">
                </div>

                <!-- Returns Condition -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Returns Status</label>
                    <select name="return_condition_select" class="form-select form-select-sm" onchange="document.getElementById('filterReturnCondition').value = this.value">
                        <option value="all" <?= $filters['return_condition'] === 'all' ? 'selected' : '' ?>>All Items</option>
                        <option value="returned_items" <?= $filters['return_condition'] === 'returned_items' ? 'selected' : '' ?>>Returned Items Only</option>
                        <option value="no_returns" <?= $filters['return_condition'] === 'no_returns' ? 'selected' : '' ?>>Items with No Returns</option>
                    </select>
                </div>

                <!-- Min / Max Quantity Sold -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Net Quantity Range</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_qty" class="form-control" placeholder="Min Qty" value="<?= $filters['min_qty'] !== null ? e($filters['min_qty']) : '' ?>">
                        <input type="number" step="any" name="max_qty" class="form-control" placeholder="Max Qty" value="<?= $filters['max_qty'] !== null ? e($filters['max_qty']) : '' ?>">
                    </div>
                </div>

                <!-- Min / Max Net Sales Amount -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Net Sales Range (₹)</label>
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
                    <a href="<?= url('/reports/sales/item-wise') ?>" class="btn btn-sm btn-outline-secondary" title="Reset all filters">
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
                <i class="bi bi-table me-1 text-primary"></i> Aggregated Line Item Performance
            </span>
            <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Items</span>
        </div>
        <div class="d-flex align-items-center gap-2 d-print-none">
            <label class="small text-muted mb-0">Show:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changeItemPerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 sales-item-table">
                <thead>
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 100px;">
                            <a href="<?= sortItemUrl('item_code', $currentSort, $currentDir, $filters) ?>">
                                Item Code <?= sortItemIcon('item_code', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="min-width: 180px;">
                            <a href="<?= sortItemUrl('item_name', $currentSort, $currentDir, $filters) ?>">
                                Item Name <?= sortItemIcon('item_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;">Barcode</th>
                        <th style="width: 120px;">
                            <a href="<?= sortItemUrl('group_name', $currentSort, $currentDir, $filters) ?>">
                                Item Group <?= sortItemIcon('group_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 70px;" class="text-center">Unit</th>
                        <th style="width: 110px;" class="text-end">
                            <a href="<?= sortItemUrl('sold_qty', $currentSort, $currentDir, $filters) ?>">
                                Sold Qty <?= sortItemIcon('sold_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 105px;" class="text-end text-warning-emphasis">
                            <a href="<?= sortItemUrl('returned_qty', $currentSort, $currentDir, $filters) ?>">
                                Ret Qty <?= sortItemIcon('returned_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-end text-primary bg-primary-subtle">
                            <a href="<?= sortItemUrl('net_qty', $currentSort, $currentDir, $filters) ?>">
                                Net Qty <?= sortItemIcon('net_qty', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 120px;" class="text-end">
                            <a href="<?= sortItemUrl('gross_sales', $currentSort, $currentDir, $filters) ?>">
                                Gross Sales (₹) <?= sortItemIcon('gross_sales', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end text-muted">Discount</th>
                        <?php if ($gstEnabled): ?>
                        <th style="width: 115px;" class="text-end">Taxable</th>
                        <th style="width: 100px;" class="text-end text-muted">Tax</th>
                        <?php endif; ?>
                        <th style="width: 125px;" class="text-end text-success bg-success-subtle fw-bold">
                            <a href="<?= sortItemUrl('net_sales', $currentSort, $currentDir, $filters) ?>">
                                Net Sales (₹) <?= sortItemIcon('net_sales', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 80px;" class="text-center d-print-none">History</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $gstEnabled ? 15 : 13 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-box-seam fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No item sales records found matching the selected filters.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        $currentQueryString = http_build_query($filters);
                        foreach ($rows as $idx => $r): 
                            $hasReturn = ((float)$r['returned_qty'] > 0);
                            $itemHistoryUrl = url('/reports/sales/item-history/' . (int)$r['item_id'] . (!empty($currentQueryString) ? '?return_query=' . urlencode($currentQueryString) : ''));
                            $stockLedgerUrl = url('/reports/stock/history/' . (int)$r['item_id']);
                        ?>
                            <tr class="item-sales-row" onclick="window.location.href='<?= $itemHistoryUrl ?>'" title="Click to view Sales History of <?= e($r['item_name']) ?>">
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>
                                
                                <td class="font-monospace text-secondary">
                                    <?= e($r['item_code'] ?: '-') ?>
                                </td>

                                <!-- Item Name (Hyperlink to Item Sales History) -->
                                <td>
                                    <a href="<?= $itemHistoryUrl ?>" class="item-sales-link d-inline-flex align-items-center gap-1" title="Click to view Sales History of <?= e($r['item_name']) ?>" onclick="event.stopPropagation()">
                                        <span><?= e($r['item_name']) ?></span>
                                        <i class="bi bi-clock-history text-muted small ms-1" style="font-size: 0.75rem;"></i>
                                    </a>
                                </td>

                                <td class="font-monospace text-muted small"><?= e($r['barcode'] ?: '-') ?></td>
                                <td class="text-secondary"><?= e($r['group_name'] ?: 'General') ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border px-2"><?= e($r['unit_name'] ?: 'PCS') ?></span></td>

                                <td class="text-end font-monospace">
                                    <?= number_format((float)$r['sold_qty'], 3) ?>
                                </td>

                                <td class="text-end font-monospace <?= $hasReturn ? 'text-warning-emphasis fw-bold' : 'text-muted' ?>">
                                    <?= $hasReturn ? number_format((float)$r['returned_qty'], 3) : '-' ?>
                                </td>

                                <td class="text-end font-monospace fw-bold text-primary bg-primary-subtle fs-6">
                                    <?= number_format((float)$r['net_qty'], 3) ?>
                                </td>

                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$r['gross_sales'], 2) ?>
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

                                <!-- Net Sales Amount -->
                                <td class="text-end font-monospace fw-bold text-success bg-success-subtle fs-6">
                                    ₹ <?= number_format((float)$r['net_sales'], 2) ?>
                                </td>

                                <!-- Action: Sales History & Stock Ledger -->
                                <td class="text-center d-print-none text-nowrap">
                                    <a href="<?= $itemHistoryUrl ?>" class="btn btn-xs btn-outline-primary py-0 px-2" title="View all invoices containing this item" onclick="event.stopPropagation()">
                                        <i class="bi bi-clock-history me-1"></i> Sales
                                    </a>
                                    <a href="<?= $stockLedgerUrl ?>" class="btn btn-xs btn-outline-secondary py-0 px-1 ms-1" title="View Stock Ledger" onclick="event.stopPropagation()">
                                        <i class="bi bi-boxes"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

                <!-- Summary Row -->
                <?php if (!empty($rows)): ?>
                <tfoot class="table-light border-top border-2 fw-bold small">
                    <tr>
                        <td colspan="6" class="text-uppercase text-end pe-3">Grand Total (Current Selection):</td>
                        <td class="text-end font-monospace">
                            <?= number_format((float)$summary['total_sold_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace text-warning-emphasis">
                            <?= number_format((float)$summary['total_returned_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-primary bg-primary-subtle">
                            <?= number_format((float)$summary['net_sold_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace">
                            ₹ <?= number_format((float)$summary['total_sales_amount'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-muted">
                            ₹ <?= number_format((float)$summary['total_discount'], 2) ?>
                        </td>
                        <?php if ($gstEnabled): ?>
                        <td colspan="2" class="text-end">-</td>
                        <?php endif; ?>
                        <td class="text-end font-monospace fs-6 text-success bg-success-subtle">
                            ₹ <?= number_format((float)$summary['net_sales'], 2) ?>
                        </td>
                        <td class="d-print-none"></td>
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
        <nav aria-label="Item wise report pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/item-wise?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/item-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>

                <?php
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                if ($startPage > 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= url('/reports/sales/item-wise?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/item-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/item-wise?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
function setItemDatePreset(preset) {
    document.getElementById('filterItemDatePreset').value = preset;
    if (preset === 'all_time') {
        document.getElementById('filterItemFromDate').value = '';
        document.getElementById('filterItemToDate').value = '';
    }
    document.getElementById('itemWiseFilterForm').submit();
}

function applyItemCardFilter(type) {
    const returnCond = document.getElementById('filterReturnCondition');
    if (type === 'all') {
        returnCond.value = 'all';
    } else if (type === 'returned') {
        returnCond.value = 'returned_items';
    }
    document.getElementById('itemWiseFilterForm').submit();
}

function changeItemPerPage(perPage) {
    const urlParams = new URLSearchParams(window.location.search);
    urlParams.set('per_page', perPage);
    urlParams.set('page', 1);
    window.location.search = urlParams.toString();
}

// =========================================================================
// Type & Select Customer Autocomplete
// =========================================================================
(function() {
    const customersData = <?= json_encode(array_map(function($c) {
        return [
            'id' => (int)$c['id'],
            'name' => $c['name'],
            'mobile' => $c['mobile'] ?? '',
            'code' => $c['customer_code'] ?? '',
            'city' => $c['city'] ?? ''
        ];
    }, $customers)) ?>;

    const input = document.getElementById('customerSearchInput');
    const hidden = document.getElementById('filterCustomerId');
    const clearBtn = document.getElementById('btnClearCustomer');
    const dropdown = document.getElementById('customerDropdownList');
    let highlightedIndex = -1;
    let currentOptions = [];

    if (!input || !hidden || !dropdown) return;

    function renderOptions(query) {
        query = (query || '').trim().toLowerCase();
        let matches = [];

        if (!query) {
            matches = customersData.slice(0, 30);
        } else {
            matches = customersData.filter(c => {
                return (c.name && c.name.toLowerCase().includes(query)) ||
                       (c.mobile && c.mobile.toLowerCase().includes(query)) ||
                       (c.code && c.code.toLowerCase().includes(query)) ||
                       (c.city && c.city.toLowerCase().includes(query));
            }).slice(0, 35);
        }

        let html = '';
        html += `
            <div class="type-select-option text-primary fw-semibold ${highlightedIndex === 0 ? 'active' : ''}" data-idx="0" data-id="0">
                <i class="bi bi-people me-1"></i> All Customers
            </div>
        `;

        currentOptions = [{ id: 0, name: 'All Customers', mobile: '', code: '' }].concat(matches);

        if (matches.length === 0 && query) {
            html += `<div class="p-2 text-center text-muted small"><i class="bi bi-search me-1"></i> No matching customer found</div>`;
        } else {
            matches.forEach((c, i) => {
                const optIdx = i + 1;
                const isAct = (highlightedIndex === optIdx);
                html += `
                    <div class="type-select-option ${isAct ? 'active' : ''}" data-idx="${optIdx}" data-id="${c.id}">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="cust-title text-dark">${escapeHtml(c.name)}</span>
                                ${c.code ? `<span class="badge bg-light text-secondary border font-monospace ms-1">${escapeHtml(c.code)}</span>` : ''}
                            </div>
                            <div class="cust-meta text-end ps-2">
                                ${c.mobile ? `<i class="bi bi-telephone me-1"></i>${escapeHtml(c.mobile)}` : ''}
                                ${c.city ? ` • ${escapeHtml(c.city)}` : ''}
                            </div>
                        </div>
                    </div>
                `;
            });
        }

        dropdown.innerHTML = html;
        dropdown.classList.remove('d-none');

        dropdown.querySelectorAll('.type-select-option').forEach(el => {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const id = parseInt(this.getAttribute('data-id'), 10);
                selectCustomer(id);
            });
        });
    }

    function selectCustomer(id) {
        if (id === 0) {
            hidden.value = '0';
            input.value = '';
            if (clearBtn) clearBtn.classList.add('d-none');
        } else {
            const found = customersData.find(c => c.id === id);
            if (found) {
                hidden.value = found.id;
                input.value = found.name + (found.mobile ? ' (' + found.mobile + ')' : '');
                if (clearBtn) clearBtn.classList.remove('d-none');
            }
        }
        dropdown.classList.add('d-none');
        highlightedIndex = -1;
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    input.addEventListener('focus', function() {
        highlightedIndex = -1;
        renderOptions(this.value);
    });

    input.addEventListener('input', function() {
        highlightedIndex = -1;
        if (!this.value.trim()) {
            hidden.value = '0';
            if (clearBtn) clearBtn.classList.add('d-none');
        }
        renderOptions(this.value);
    });

    input.addEventListener('keydown', function(e) {
        if (dropdown.classList.contains('d-none')) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                renderOptions(this.value);
                return;
            }
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (currentOptions.length > 0) {
                highlightedIndex = (highlightedIndex + 1) % currentOptions.length;
                updateHighlight();
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (currentOptions.length > 0) {
                highlightedIndex = (highlightedIndex - 1 + currentOptions.length) % currentOptions.length;
                updateHighlight();
            }
        } else if (e.key === 'Enter') {
            if (!dropdown.classList.contains('d-none') && highlightedIndex >= 0 && currentOptions[highlightedIndex]) {
                e.preventDefault();
                selectCustomer(currentOptions[highlightedIndex].id);
            }
        } else if (e.key === 'Escape') {
            dropdown.classList.add('d-none');
        }
    });

    function updateHighlight() {
        dropdown.querySelectorAll('.type-select-option').forEach(el => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (idx === highlightedIndex) {
                el.classList.add('active');
                el.scrollIntoView({ block: 'nearest' });
            } else {
                el.classList.remove('active');
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            hidden.value = '0';
            input.value = '';
            clearBtn.classList.add('d-none');
            dropdown.classList.add('d-none');
            input.focus();
        });
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.type-select-wrapper')) {
            dropdown.classList.add('d-none');
        }
    });
})();
</script>
