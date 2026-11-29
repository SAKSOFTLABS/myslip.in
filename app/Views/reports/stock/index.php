<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$currentSort = $filters['sort'] ?? 'item_name';
$currentDir = $filters['direction'] ?? 'asc';

// Helper to generate sort link
function sortUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/stock?' . http_build_query($params));
}

// Helper to render sort icon
function sortIcon($col, $currentSort, $currentDir) {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1 small"></i>';
    }
    return $currentDir === 'asc' 
        ? '<i class="bi bi-sort-alpha-down text-primary ms-1"></i>' 
        : '<i class="bi bi-sort-alpha-up text-primary ms-1"></i>';
}
?>

<style>
/* Small Dashboard Cards styling */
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
    font-size: 17px;
    font-weight: 700;
    line-height: 1.2;
}

/* Sticky and clean table headers */
.stock-report-table thead th {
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
.stock-report-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.stock-report-table th a:hover {
    color: #0d6efd;
}

/* Print layout optimizations */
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
    .stock-report-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .stock-report-table th, 
    .stock-report-table td {
        border: 1px solid #cccccc !important;
        padding: 4px 6px !important;
    }
    .card-custom {
        border: none !important;
        box-shadow: none !important;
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
        <h5 class="text-secondary mb-1">Stock Report & Inventory Valuation</h5>
        <div class="small text-muted">
            Generated on <?= date('d M Y, h:i A') ?> 
            <?= !empty($filters['from_date']) ? ' | Period: ' . date('d-m-Y', strtotime($filters['from_date'])) . ' to ' . (!empty($filters['to_date']) ? date('d-m-Y', strtotime($filters['to_date'])) : 'Today') : ' | As of: ' . date('d M Y') ?>
        </div>
    </div>
</div>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-boxes me-2"></i> Stock Report & Inventory Valuation
        </h4>
        <p class="text-muted small mb-0">Overview of inventory levels, valuations, movements, and stock status</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()" title="Print Stock Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/stock/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel / CSV">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel / CSV
        </a>
    </div>
</div>

<!-- 1. Dashboard Summary Cards (Very Small Size & Clickable) -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Card 1: Total Items -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100 <?= ($filters['stock_status'] === 'all' && $filters['qty_condition'] === 'all') ? 'active-filter' : '' ?>" 
             onclick="applyCardFilter('all')" title="Click to view all catalog items">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-boxes"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">Total Items</div>
                    <div class="card-value text-dark"><?= number_format((int)$summaryStats['total_items']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Items In Stock -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100 <?= $filters['stock_status'] === 'in_stock' ? 'active-filter' : '' ?>" 
             onclick="applyCardFilter('in_stock')" title="Click to filter items currently In Stock">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success-subtle text-success">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">In Stock</div>
                    <div class="card-value text-success"><?= number_format((int)$summaryStats['in_stock_items']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 3: Out of Stock -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100 <?= $filters['stock_status'] === 'out_of_stock' ? 'active-filter' : '' ?>" 
             onclick="applyCardFilter('out_of_stock')" title="Click to filter items Out of Stock (0 qty)">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-danger-subtle text-danger">
                    <i class="bi bi-x-circle-fill"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">Out of Stock</div>
                    <div class="card-value text-danger"><?= number_format((int)$summaryStats['out_of_stock_items']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: Low Stock -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100 <?= $filters['stock_status'] === 'low_stock' ? 'active-filter' : '' ?>" 
             onclick="applyCardFilter('low_stock')" title="Click to filter Low Stock items (below reorder level)">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">Low Stock</div>
                    <div class="card-value text-warning"><?= number_format((int)$summaryStats['low_stock_items']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 5: Total Stock Quantity -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100 <?= $filters['qty_condition'] === 'positive_stock' ? 'active-filter' : '' ?>" 
             onclick="applyCardFilter('positive_stock')" title="Click to filter items with positive stock">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-layers-fill"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">Total Stock Qty</div>
                    <div class="card-value text-info"><?= number_format((float)$summaryStats['total_qty'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 6: Total Stock Value -->
    <div class="col-xl-2 col-md-4 col-sm-6">
        <div class="summary-card-small p-2 h-100" 
             onclick="applyCardFilter('has_value')" title="Click to filter items with inventory value">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-dark">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <div class="overflow-hidden">
                    <div class="card-label">Total Valuation</div>
                    <div class="card-value text-dark text-truncate" title="₹ <?= number_format((float)$summaryStats['total_value'], 2) ?>">
                        ₹ <?= number_format((float)$summaryStats['total_value'], 2) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Filter Options Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form id="stockReportFilterForm" action="<?= url('/reports/stock') ?>" method="GET">
            <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
            <input type="hidden" name="direction" value="<?= e($currentDir) ?>">
            <input type="hidden" name="per_page" value="<?= e($perPage) ?>">

            <!-- Basic Filter Row -->
            <div class="row g-2 align-items-end">
                <!-- Search -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Search Product / Code / Barcode</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="search" name="search" id="filterSearchInput" class="form-control" placeholder="Search name, code, barcode..." value="<?= e($filters['search']) ?>" autofocus>
                    </div>
                </div>

                <!-- Group / Category -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Category / Group</label>
                    <select name="group_id" class="form-select form-select-sm">
                        <option value="0">All Categories</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?= $g['id'] ?>" <?= ((int)$filters['group_id'] === (int)$g['id']) ? 'selected' : '' ?>>
                                <?= e($g['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Stock Status -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Stock Status</label>
                    <select name="stock_status" id="filterStockStatusSelect" class="form-select form-select-sm">
                        <option value="all" <?= $filters['stock_status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="in_stock" <?= $filters['stock_status'] === 'in_stock' ? 'selected' : '' ?>>In Stock</option>
                        <option value="low_stock" <?= $filters['stock_status'] === 'low_stock' ? 'selected' : '' ?>>Low Stock</option>
                        <option value="out_of_stock" <?= $filters['stock_status'] === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock</option>
                        <option value="negative_stock" <?= $filters['stock_status'] === 'negative_stock' ? 'selected' : '' ?>>Negative Stock</option>
                    </select>
                </div>

                <!-- Date Range (From & To) -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Period (From &amp; To Date)</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="from_date" id="filterFromDate" class="form-control" value="<?= e($filters['from_date']) ?>" placeholder="From">
                        <span class="input-group-text bg-light">to</span>
                        <input type="date" name="to_date" id="filterToDate" class="form-control" value="<?= e($filters['to_date']) ?>" placeholder="To">
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold flex-grow-1">
                        <i class="bi bi-funnel-fill me-1"></i> Apply
                    </button>
                    <a href="<?= url('/reports/stock') ?>" class="btn btn-sm btn-outline-secondary" title="Reset all filters">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#advancedFiltersPanel" title="More filter options">
                        <i class="bi bi-sliders"></i>
                    </button>
                </div>
            </div>

            <!-- Quick Date Presets Row -->
            <div class="d-flex flex-wrap align-items-center gap-1 mt-2 pt-2 border-top">
                <span class="small fw-semibold text-muted me-2"><i class="bi bi-clock-history me-1"></i> Quick Dates:</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'today' ? 'active' : '' ?>" onclick="setDatePreset('today')">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_week' ? 'active' : '' ?>" onclick="setDatePreset('this_week')">This Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_month' ? 'active' : '' ?>" onclick="setDatePreset('this_month')">This Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'prev_month' ? 'active' : '' ?>" onclick="setDatePreset('prev_month')">Previous Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'fy' ? 'active' : '' ?>" onclick="setDatePreset('fy')">Current FY</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'all_time' ? 'active' : '' ?>" onclick="setDatePreset('all_time')">All Time</button>
                <input type="hidden" name="date_preset" id="filterDatePreset" value="<?= e($filters['date_preset']) ?>">
            </div>

            <!-- Collapsible Advanced Filters -->
            <div class="collapse <?= ($filters['min_qty'] !== null || $filters['max_qty'] !== null || $filters['qty_condition'] !== 'all' || $filters['min_value'] !== null || $filters['max_value'] !== null) ? 'show' : '' ?> mt-3 pt-3 border-top" id="advancedFiltersPanel">
                <div class="row g-2">
                    <!-- Qty Condition -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Quantity Condition</label>
                        <select name="qty_condition" id="filterQtyConditionSelect" class="form-select form-select-sm">
                            <option value="all" <?= $filters['qty_condition'] === 'all' ? 'selected' : '' ?>>Any Stock Quantity</option>
                            <option value="positive_stock" <?= $filters['qty_condition'] === 'positive_stock' ? 'selected' : '' ?>>Positive Stock (> 0)</option>
                            <option value="zero_stock" <?= $filters['qty_condition'] === 'zero_stock' ? 'selected' : '' ?>>Zero Stock (= 0)</option>
                            <option value="negative_stock" <?= $filters['qty_condition'] === 'negative_stock' ? 'selected' : '' ?>>Negative Stock (< 0)</option>
                            <option value="below_reorder" <?= $filters['qty_condition'] === 'below_reorder' ? 'selected' : '' ?>>Below Reorder Level</option>
                        </select>
                    </div>

                    <!-- Min & Max Qty -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary mb-1">Stock Qty Range</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.001" name="min_qty" class="form-control" placeholder="Min Qty" value="<?= $filters['min_qty'] !== null ? e($filters['min_qty']) : '' ?>">
                            <span class="input-group-text bg-light">-</span>
                            <input type="number" step="0.001" name="max_qty" class="form-control" placeholder="Max Qty" value="<?= $filters['max_qty'] !== null ? e($filters['max_qty']) : '' ?>">
                        </div>
                    </div>

                    <!-- Min & Max Value -->
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary mb-1">Stock Value Range (₹)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.01" name="min_value" id="filterMinValue" class="form-control" placeholder="Min ₹" value="<?= $filters['min_value'] !== null ? e($filters['min_value']) : '' ?>">
                            <span class="input-group-text bg-light">-</span>
                            <input type="number" step="0.01" name="max_value" class="form-control" placeholder="Max ₹" value="<?= $filters['max_value'] !== null ? e($filters['max_value']) : '' ?>">
                        </div>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-sm btn-dark w-100 fw-semibold">
                            Filter Values
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- 3. Detailed Stock Report Table -->
<div class="card-custom mb-3">
    <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center d-print-none">
        <div class="small fw-semibold text-secondary">
            Showing <strong class="text-dark"><?= count($items) ?></strong> of <strong class="text-dark"><?= number_format($totalRecords) ?></strong> inventory items
        </div>
        <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0">Records per page:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changePerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered stock-report-table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 45px;" class="text-center">Sl.</th>
                        <th style="width: 110px;">
                            <a href="<?= sortUrl('item_code', $currentSort, $currentDir, $filters) ?>">
                                Code <?= sortIcon('item_code', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="min-width: 220px;">
                            <a href="<?= sortUrl('item_name', $currentSort, $currentDir, $filters) ?>">
                                Item Name <?= sortIcon('item_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 120px;">
                            <a href="<?= sortUrl('group_name', $currentSort, $currentDir, $filters) ?>">
                                Group <?= sortIcon('group_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;">Barcode</th>
                        <th style="width: 75px;" class="text-center">Unit</th>
                        <th style="width: 115px;" class="text-end">
                            <a href="<?= sortUrl('opening_stock', $currentSort, $currentDir, $filters) ?>">
                                Opening <?= sortIcon('opening_stock', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 100px;" class="text-end text-success">
                            <a href="<?= sortUrl('stock_in', $currentSort, $currentDir, $filters) ?>" class="text-success">
                                In (+) <?= sortIcon('stock_in', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 100px;" class="text-end text-danger">
                            <a href="<?= sortUrl('stock_out', $currentSort, $currentDir, $filters) ?>" class="text-danger">
                                Out (-) <?= sortIcon('stock_out', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 125px;" class="text-end bg-primary-subtle text-primary">
                            <a href="<?= sortUrl('current_stock', $currentSort, $currentDir, $filters) ?>" class="text-primary fw-bold">
                                Current Stock <?= sortIcon('current_stock', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end text-muted">Reserved</th>
                        <th style="width: 115px;" class="text-end">Available</th>
                        <th style="width: 100px;" class="text-end">
                            <a href="<?= sortUrl('reorder_level', $currentSort, $currentDir, $filters) ?>">
                                Reorder <?= sortIcon('reorder_level', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-center">Status</th>
                        <th style="width: 115px;" class="text-end">
                            <a href="<?= sortUrl('purchase_rate', $currentSort, $currentDir, $filters) ?>">
                                Rate (₹) <?= sortIcon('purchase_rate', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 130px;" class="text-end fw-bold">
                            <a href="<?= sortUrl('stock_value', $currentSort, $currentDir, $filters) ?>" class="text-dark">
                                Valuation (₹) <?= sortIcon('stock_value', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="16" class="text-center py-5 text-muted">
                                <i class="bi bi-box-seam fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold fs-6">No inventory items matched your selected filters.</span>
                                <p class="small text-muted mt-1">Try resetting the filters or clearing the date/status constraints.</p>
                                <a href="<?= url('/reports/stock') ?>" class="btn btn-sm btn-primary fw-semibold mt-2">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset All Filters
                                </a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        foreach ($items as $idx => $row): 
                            $currStock = (float)$row['current_stock'];
                            $reorder = (float)$row['reorder_level'];
                            $rate = (float)$row['purchase_rate'];
                            $val = (float)$row['stock_value'];

                            // Determine status
                            if ($currStock < 0) {
                                $badgeClass = 'bg-dark text-white';
                                $statusLabel = 'Negative Stock';
                            } elseif ($currStock == 0) {
                                $badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                                $statusLabel = 'Out of Stock';
                            } elseif ($reorder > 0 && $currStock <= $reorder) {
                                $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                $statusLabel = 'Low Stock';
                            } else {
                                $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                $statusLabel = 'In Stock';
                            }
                        ?>
                            <tr>
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>
                                <td class="font-monospace text-secondary"><?= e($row['item_code'] ?: '-') ?></td>
                                
                                <!-- Item Name (Hyperlink to Stock History) -->
                                <td>
                                    <a href="<?= url('/reports/stock/history/' . $row['id']) ?>" class="fw-bold text-dark text-decoration-none hover-primary" title="Click to view full stock transaction ledger">
                                        <?= e($row['item_name']) ?>
                                    </a>
                                </td>

                                <td class="text-secondary"><?= e($row['group_name'] ?: 'General') ?></td>
                                <td class="font-monospace text-muted small"><?= e($row['barcode'] ?: '-') ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border px-2"><?= e($row['unit_name'] ?: 'PCS') ?></span></td>
                                
                                <td class="text-end font-monospace text-secondary">
                                    <?= number_format((float)$row['opening_stock'], 3) ?>
                                </td>
                                
                                <td class="text-end font-monospace text-success">
                                    <?= (float)$row['stock_in'] > 0 ? '+ ' . number_format((float)$row['stock_in'], 3) : '0.000' ?>
                                </td>
                                
                                <td class="text-end font-monospace text-danger">
                                    <?= (float)$row['stock_out'] > 0 ? '- ' . number_format((float)$row['stock_out'], 3) : '0.000' ?>
                                </td>

                                <!-- Current Stock (Hyperlink to Stock History) -->
                                <td class="text-end bg-primary-subtle">
                                    <a href="<?= url('/reports/stock/history/' . $row['id']) ?>" 
                                       class="font-monospace fs-6 fw-bold text-primary text-decoration-underline" 
                                       title="Click to view Stock History for this item">
                                        <?= number_format($currStock, 3) ?>
                                    </a>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    <?= number_format((float)$row['reserved_stock'], 3) ?>
                                </td>

                                <td class="text-end font-monospace fw-semibold">
                                    <?= number_format((float)$row['available_stock'], 3) ?>
                                </td>

                                <td class="text-end font-monospace text-secondary">
                                    <?= $reorder > 0 ? number_format($reorder, 3) : '-' ?>
                                </td>

                                <td class="text-center">
                                    <span class="badge <?= $badgeClass ?> px-2 py-1 fw-semibold">
                                        <?= $statusLabel ?>
                                    </span>
                                </td>

                                <td class="text-end font-monospace">
                                    ₹ <?= number_format($rate, 2) ?>
                                </td>

                                <td class="text-end font-monospace fw-bold text-dark">
                                    ₹ <?= number_format($val, 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

                <!-- Summary Row -->
                <?php if (!empty($items)): ?>
                <tfoot class="table-light border-top border-2 fw-bold">
                    <tr>
                        <td colspan="6" class="text-uppercase text-end pe-3">Grand Total (Current Selection):</td>
                        <td class="text-end font-monospace">-</td>
                        <td class="text-end font-monospace text-success">-</td>
                        <td class="text-end font-monospace text-danger">-</td>
                        <td class="text-end font-monospace fs-6 text-primary bg-primary-subtle">
                            <?= number_format((float)$summaryStats['total_qty'], 3) ?>
                        </td>
                        <td class="text-end font-monospace">0.000</td>
                        <td class="text-end font-monospace">
                            <?= number_format((float)$summaryStats['total_qty'], 3) ?>
                        </td>
                        <td class="text-end">-</td>
                        <td class="text-center">-</td>
                        <td class="text-end">-</td>
                        <td class="text-end font-monospace fs-6 text-success">
                            ₹ <?= number_format((float)$summaryStats['total_value'], 2) ?>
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
            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>
        </div>
        <nav aria-label="Stock report pagination">
            <ul class="pagination pagination-sm mb-0">
                <!-- First & Prev -->
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/stock?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/stock?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>

                <!-- Page Number Windows -->
                <?php
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                if ($startPage > 1): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= url('/reports/stock?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <!-- Next & Last -->
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/stock?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/stock?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<script>
// Clicking summary card applies the corresponding filter
function applyCardFilter(type) {
    const form = document.getElementById('stockReportFilterForm');
    const statusSelect = document.getElementById('filterStockStatusSelect');
    const qtySelect = document.getElementById('filterQtyConditionSelect');
    const minValueInput = document.getElementById('filterMinValue');

    if (type === 'all') {
        statusSelect.value = 'all';
        if (qtySelect) qtySelect.value = 'all';
        if (minValueInput) minValueInput.value = '';
    } else if (type === 'in_stock') {
        statusSelect.value = 'in_stock';
    } else if (type === 'out_of_stock') {
        statusSelect.value = 'out_of_stock';
    } else if (type === 'low_stock') {
        statusSelect.value = 'low_stock';
    } else if (type === 'positive_stock') {
        statusSelect.value = 'all';
        if (qtySelect) qtySelect.value = 'positive_stock';
    } else if (type === 'has_value') {
        statusSelect.value = 'all';
        if (minValueInput) minValueInput.value = '0.01';
    }

    form.submit();
}

// Quick Date Range buttons
function setDatePreset(preset) {
    document.getElementById('filterDatePreset').value = preset;
    document.getElementById('filterFromDate').value = '';
    document.getElementById('filterToDate').value = '';
    document.getElementById('stockReportFilterForm').submit();
}

// Per-page selector
function changePerPage(perPage) {
    const urlParams = new URLSearchParams(window.location.search);
    urlParams.set('per_page', perPage);
    urlParams.set('page', 1);
    window.location.search = urlParams.toString();
}
</script>
