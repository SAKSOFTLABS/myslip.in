<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$currentSort = $filters['sort'] ?? 'invoice_date';
$currentDir = $filters['direction'] ?? 'desc';

function sortProfitUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/sales/profit?' . http_build_query($params));
}

function sortProfitIcon($col, $currentSort, $currentDir) {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1 small"></i>';
    }
    return $currentDir === 'asc' 
        ? '<i class="bi bi-sort-alpha-down text-primary ms-1"></i>' 
        : '<i class="bi bi-sort-alpha-up text-primary ms-1"></i>';
}
?>

<style>
/* Summary Cards */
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

/* Profit Table styling & Row Click interactivity */
.profit-table thead th {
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
.profit-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.profit-table th a:hover {
    color: #0d6efd;
}

/* Entire Bill Row is clickable with clear hover state */
.profit-bill-row {
    cursor: pointer;
    transition: background-color 0.15s ease-in-out;
}
.profit-bill-row:hover {
    background-color: #eff6ff !important; /* Soft blue tint */
}
.profit-bill-row:hover .bill-link {
    text-decoration: underline !important;
    color: #0a58ca !important;
}

.bill-link {
    color: #0d6efd;
    font-weight: 700;
    text-decoration: none;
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
    .profit-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .profit-table th, 
    .profit-table td {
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
        <h5 class="text-secondary mb-1">Gross Profit Report (Sale-Wise / Bill-Wise)</h5>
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
            <i class="bi bi-cash-stack me-2"></i> Gross Profit Report (Sale-Wise / Bill-Wise)
        </h4>
        <p class="text-muted small mb-0">Invoice-by-invoice profitability based on actual Cost of Goods Sold. Click any sales bill row to view item-wise breakdown.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/sales/profit/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (CSV)
        </a>
    </div>
</div>

<!-- 1. Small KPI Summary Cards -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Total Sales Bills -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyProfitCardFilter('all')" title="Total sales invoices">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>
                <div>
                    <div class="card-label">Sales Bills</div>
                    <div class="card-value text-dark"><?= number_format((float)$summary['total_bills']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Sales Amount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-currency-rupee"></i>
                </div>
                <div>
                    <div class="card-label">Gross Sales</div>
                    <div class="card-value text-info">₹ <?= number_format((float)$summary['total_sales'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Discount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-percent"></i>
                </div>
                <div>
                    <div class="card-label">Discount</div>
                    <div class="card-value text-warning-emphasis">₹ <?= number_format((float)$summary['total_discount'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Sales -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-teal-subtle text-teal">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div>
                    <div class="card-label">Net Sales</div>
                    <div class="card-value text-teal">₹ <?= number_format((float)$summary['net_sales'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Cost of Goods Sold -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-box-arrow-in-down"></i>
                </div>
                <div>
                    <div class="card-label">Total COGS</div>
                    <div class="card-value text-secondary">₹ <?= number_format((float)$summary['total_cogs'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Gross Profit -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-success <?= ($filters['profit_condition'] === 'positive') ? 'active-filter' : '' ?>" onclick="applyProfitCardFilter('positive')" title="Click to view profitable bills">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success text-white">
                    <i class="bi bi-cash"></i>
                </div>
                <div>
                    <div class="card-label text-success">Gross Profit</div>
                    <div class="card-value text-success">₹ <?= number_format((float)$summary['total_gross_profit'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Overall Margin (%) -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-primary">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary text-white">
                    <i class="bi bi-pie-chart"></i>
                </div>
                <div>
                    <div class="card-label text-primary">Profit Margin</div>
                    <div class="card-value text-primary"><?= number_format((float)$summary['overall_margin'], 2) ?>%</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Sales Returns -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-danger-subtle text-danger">
                    <i class="bi bi-arrow-return-left"></i>
                </div>
                <div>
                    <div class="card-label">Returns</div>
                    <div class="card-value text-danger">₹ <?= number_format((float)$summary['total_returns'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Filter Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/sales/profit') ?>" method="GET" id="profitReportFilterForm">
            <input type="hidden" name="date_preset" id="filterProfitDatePreset" value="<?= e($filters['date_preset']) ?>">
            <input type="hidden" name="profit_condition" id="filterProfitCondition" value="<?= e($filters['profit_condition']) ?>">
            <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
            <input type="hidden" name="direction" value="<?= e($filters['direction']) ?>">
            <input type="hidden" name="per_page" value="<?= (int)$perPage ?>">

            <!-- Quick Date Badges -->
            <div class="d-flex flex-wrap align-items-center gap-1 mb-2 pb-2 border-bottom">
                <span class="small text-muted fw-semibold me-2"><i class="bi bi-calendar3 me-1"></i> Quick Dates:</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'today' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('today')">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'yesterday' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('yesterday')">Yesterday</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_week' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('this_week')">This Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'prev_week' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('prev_week')">Prev Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_month' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('this_month')">This Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'prev_month' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('prev_month')">Prev Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'current_fy' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('current_fy')">Current FY</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'prev_fy' ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('prev_fy')">Prev FY</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= empty($filters['date_preset']) && empty($filters['from_date']) ? 'active btn-secondary text-white' : '' ?>" onclick="setProfitDatePreset('all_time')">All Time</button>
            </div>

            <!-- Filter Grid -->
            <div class="row g-2">
                <!-- Date Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Date Range</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="from_date" id="filterProfitFromDate" class="form-control" value="<?= e($filters['from_date']) ?>">
                        <span class="input-group-text bg-light text-muted">to</span>
                        <input type="date" name="to_date" id="filterProfitToDate" class="form-control" value="<?= e($filters['to_date']) ?>">
                    </div>
                </div>

                <!-- Customer Selection -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Customer</label>
                    <select name="customer_id" class="form-select form-select-sm">
                        <option value="0">All Customers</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $filters['customer_id'] == $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Invoice Number -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Invoice Number</label>
                    <input type="text" name="invoice_number" class="form-control form-control-sm" placeholder="e.g. INV-001" value="<?= e($filters['invoice_number']) ?>">
                </div>

                <!-- Item Filter (find bills containing item) -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Filter Bills By Item</label>
                    <input type="search" name="item_search" class="form-control form-control-sm" placeholder="Item name or code..." value="<?= e($filters['item_search']) ?>">
                </div>

                <!-- Profit Condition (Positive, Negative, Zero) -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Profit Condition</label>
                    <select name="profit_condition_select" class="form-select form-select-sm" onchange="document.getElementById('filterProfitCondition').value = this.value">
                        <option value="all" <?= $filters['profit_condition'] === 'all' ? 'selected' : '' ?>>All Profit Types</option>
                        <option value="positive" <?= $filters['profit_condition'] === 'positive' ? 'selected' : '' ?>>Positive Profit (> 0)</option>
                        <option value="negative" <?= $filters['profit_condition'] === 'negative' ? 'selected' : '' ?>>Negative Profit / Loss (< 0)</option>
                        <option value="zero" <?= $filters['profit_condition'] === 'zero' ? 'selected' : '' ?>>Zero Profit (= 0)</option>
                    </select>
                </div>

                <!-- Row 2 -->
                <!-- Staff / Created By -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Billed By</label>
                    <select name="created_by" class="form-select form-select-sm">
                        <option value="0">All Staff</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= $filters['created_by'] == $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Item Group -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Item Group</label>
                    <select name="group_id" class="form-select form-select-sm">
                        <option value="0">All Groups</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= $g['id'] ?>" <?= $filters['group_id'] == $g['id'] ? 'selected' : '' ?>>
                                <?= e($g['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Min / Max Profit Margin (%) -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Margin Range (%)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_margin" class="form-control" placeholder="Min %" value="<?= $filters['min_margin'] !== null ? e($filters['min_margin']) : '' ?>">
                        <span class="input-group-text bg-light text-muted">% to</span>
                        <input type="number" step="any" name="max_margin" class="form-control" placeholder="Max %" value="<?= $filters['max_margin'] !== null ? e($filters['max_margin']) : '' ?>">
                    </div>
                </div>

                <!-- Min / Max Gross Profit -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Gross Profit Range (₹)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_profit" class="form-control" placeholder="Min ₹" value="<?= $filters['min_profit'] !== null ? e($filters['min_profit']) : '' ?>">
                        <input type="number" step="any" name="max_profit" class="form-control" placeholder="Max ₹" value="<?= $filters['max_profit'] !== null ? e($filters['max_profit']) : '' ?>">
                    </div>
                </div>

                <!-- Buttons -->
                <div class="col-md-2 d-flex gap-1 align-items-end">
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold flex-grow-1">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    <a href="<?= url('/reports/sales/profit') ?>" class="btn btn-sm btn-outline-secondary" title="Reset all filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Notice banner for row-click feature -->
<div class="alert alert-info py-2 px-3 small d-flex align-items-center mb-3 d-print-none">
    <i class="bi bi-info-circle-fill me-2 fs-5 text-primary"></i>
    <div>
        <strong>Sale-Wise / Bill-Wise Profit Ledger:</strong> Each row represents one complete sales invoice. Click anywhere on any sales bill row to open its <strong>Item-wise Profit Details</strong> breakdown.
    </div>
</div>

<!-- 3. Report Data Table -->
<div class="card-custom mb-4">
    <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold text-dark small">
                <i class="bi bi-table me-1 text-primary"></i> Sales Invoices Profit Summary
            </span>
            <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Invoices</span>
        </div>
        <div class="d-flex align-items-center gap-2 d-print-none">
            <label class="small text-muted mb-0">Show:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changeProfitPerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0 profit-table">
                <thead>
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 95px;">
                            <a href="<?= sortProfitUrl('invoice_date', $currentSort, $currentDir, $filters) ?>">
                                Sales Date <?= sortProfitIcon('invoice_date', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 140px;">
                            <a href="<?= sortProfitUrl('invoice_number', $currentSort, $currentDir, $filters) ?>">
                                Invoice # <?= sortProfitIcon('invoice_number', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="min-width: 160px;">
                            <a href="<?= sortProfitUrl('customer_name', $currentSort, $currentDir, $filters) ?>">
                                Customer Name <?= sortProfitIcon('customer_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 75px;" class="text-center">Items</th>
                        <th style="width: 85px;" class="text-end">Qty Sold</th>
                        <th style="width: 110px;" class="text-end">
                            <a href="<?= sortProfitUrl('gross_sales', $currentSort, $currentDir, $filters) ?>">
                                Sales Amt (₹) <?= sortProfitIcon('gross_sales', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 90px;" class="text-end text-muted">Discount</th>
                        <th style="width: 95px;" class="text-end text-warning-emphasis">Returns</th>
                        <th style="width: 115px;" class="text-end">
                            <a href="<?= sortProfitUrl('net_sales', $currentSort, $currentDir, $filters) ?>">
                                Net Sales (₹) <?= sortProfitIcon('net_sales', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 115px;" class="text-end text-secondary">
                            <a href="<?= sortProfitUrl('net_cogs', $currentSort, $currentDir, $filters) ?>">
                                COGS (₹) <?= sortProfitIcon('net_cogs', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 125px;" class="text-end text-success bg-success-subtle fw-bold">
                            <a href="<?= sortProfitUrl('gross_profit', $currentSort, $currentDir, $filters) ?>">
                                Gross Profit (₹) <?= sortProfitIcon('gross_profit', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end text-primary bg-primary-subtle fw-bold">
                            <a href="<?= sortProfitUrl('profit_margin', $currentSort, $currentDir, $filters) ?>">
                                Margin (%) <?= sortProfitIcon('profit_margin', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 75px;" class="text-center d-print-none">Action</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="14" class="text-center py-5 text-muted">
                                <i class="bi bi-cash-stack fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No sales bills found matching the selected profit criteria.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        $currentQueryString = http_build_query($filters);

                        foreach ($rows as $idx => $r): 
                            $profit = (float)$r['gross_profit'];
                            $margin = (float)$r['profit_margin'];
                            $profitClass = $profit > 0 ? 'text-success' : ($profit < 0 ? 'text-danger' : 'text-muted');
                            $marginClass = $margin > 0 ? 'text-primary' : ($margin < 0 ? 'text-danger' : 'text-muted');
                            $detailUrl = url('/reports/sales/profit/invoice/' . (int)$r['id'] . '?return_query=' . urlencode($currentQueryString));
                        ?>
                            <!-- Clickable Sales Bill Row -->
                            <tr class="profit-bill-row" onclick="window.location.href='<?= $detailUrl ?>'" title="Click to view Item-wise Profit Details for Invoice <?= e($r['invoice_number']) ?>">
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>
                                
                                <td><?= date('d-m-Y', strtotime($r['invoice_date'])) ?></td>
                                
                                <!-- Invoice Number (Primary Hyperlink) -->
                                <td>
                                    <a href="<?= $detailUrl ?>" class="bill-link font-monospace d-inline-flex align-items-center gap-1" onclick="event.stopPropagation()">
                                        <span><?= e($r['invoice_number']) ?></span>
                                        <i class="bi bi-chevron-right small text-muted" style="font-size: 0.65rem;"></i>
                                    </a>
                                </td>

                                <td class="text-dark fw-semibold">
                                    <?= e($r['customer_name']) ?>
                                    <?php if (!empty($r['customer_code'])): ?>
                                        <span class="badge bg-light text-secondary border ms-1" style="font-size: 9px;"><?= e($r['customer_code']) ?></span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <span class="badge bg-light text-dark border"><?= (int)$r['total_items'] ?></span>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    <?= number_format((float)$r['total_qty'], 3) ?>
                                </td>

                                <td class="text-end font-monospace text-secondary">
                                    <?= number_format((float)$r['gross_sales'], 2) ?>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    <?= (float)$r['total_discount'] > 0 ? number_format((float)$r['total_discount'], 2) : '-' ?>
                                </td>

                                <td class="text-end font-monospace text-warning-emphasis">
                                    <?= (float)$r['sales_return_amount'] > 0 ? number_format((float)$r['sales_return_amount'], 2) : '-' ?>
                                </td>

                                <td class="text-end font-monospace text-dark fw-semibold">
                                    <?= number_format((float)$r['net_sales'], 2) ?>
                                </td>

                                <td class="text-end font-monospace text-secondary">
                                    <?= number_format((float)$r['net_cogs'], 2) ?>
                                </td>

                                <!-- Gross Profit -->
                                <td class="text-end font-monospace fw-bold <?= $profitClass ?> bg-success-subtle fs-6">
                                    ₹ <?= number_format($profit, 2) ?>
                                </td>

                                <!-- Margin (%) -->
                                <td class="text-end font-monospace fw-bold <?= $marginClass ?> bg-primary-subtle">
                                    <?= number_format($margin, 2) ?>%
                                </td>

                                <td class="text-center d-print-none" onclick="event.stopPropagation()">
                                    <a href="<?= $detailUrl ?>" class="btn btn-xs btn-outline-primary py-0 px-2" title="View Item-wise Profit Details">
                                        <i class="bi bi-list-ul me-1"></i> Items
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
                            ₹ <?= number_format((float)$summary['total_sales'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-muted">
                            ₹ <?= number_format((float)$summary['total_discount'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-warning-emphasis">
                            ₹ <?= number_format((float)$summary['total_returns'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-dark fs-6">
                            ₹ <?= number_format((float)$summary['net_sales'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-secondary">
                            ₹ <?= number_format((float)$summary['total_cogs'], 2) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-success bg-success-subtle">
                            ₹ <?= number_format((float)$summary['total_gross_profit'], 2) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-primary bg-primary-subtle">
                            <?= number_format((float)$summary['overall_margin'], 2) ?>%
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
            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong> (<?= number_format($totalRecords) ?> invoices)
        </div>
        <nav aria-label="Profit report pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/profit?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/profit?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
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
                        <a class="page-link" href="<?= url('/reports/sales/profit?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/profit?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/profit?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
function setProfitDatePreset(preset) {
    document.getElementById('filterProfitDatePreset').value = preset;
    if (preset === 'all_time') {
        document.getElementById('filterProfitFromDate').value = '';
        document.getElementById('filterProfitToDate').value = '';
    }
    document.getElementById('profitReportFilterForm').submit();
}

function applyProfitCardFilter(type) {
    const profitCond = document.getElementById('filterProfitCondition');
    if (type === 'all') {
        profitCond.value = 'all';
    } else if (type === 'positive') {
        profitCond.value = 'positive';
    }
    document.getElementById('profitReportFilterForm').submit();
}

function changeProfitPerPage(perPage) {
    const urlParams = new URLSearchParams(window.location.search);
    urlParams.set('per_page', perPage);
    urlParams.set('page', 1);
    window.location.search = urlParams.toString();
}
</script>
