<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = $gstEnabled ?? \App\Core\Session::get('gst_enabled', false);
$currentSort = $filters['sort'] ?? 'invoice_date';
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

// Helper to generate sort link
function sortBillUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/sales/bill-wise?' . http_build_query($params));
}

// Helper to render sort icon
function sortBillIcon($col, $currentSort, $currentDir) {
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
.sales-report-table thead th {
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
.sales-report-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.sales-report-table th a:hover {
    color: #0d6efd;
}

.clickable-link {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.15s ease-in-out;
}
.clickable-link:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}

.payment-history-trigger {
    cursor: pointer;
    text-decoration: underline;
    text-decoration-style: dotted;
}
.payment-history-trigger:hover {
    color: #0d6efd !important;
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
    .sales-report-table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .sales-report-table th, 
    .sales-report-table td {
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
        <h5 class="text-secondary mb-1">Bill Wise Sales Report</h5>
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
            <i class="bi bi-receipt me-2"></i> Bill Wise Sales Report
        </h4>
        <p class="text-muted small mb-0">Detailed sales invoice register with taxes, discounts, received amounts, and outstanding tracking</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/sales/bill-wise/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (CSV)
        </a>
    </div>
</div>

<!-- 1. Small KPI Summary Cards (Clickable Filter Triggers) -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Total Bills -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === '' && $filters['payment_status'] === 'all') ? 'border-primary' : '' ?>" onclick="applyBillCardFilter('all')" title="Click to view all bills">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-primary-subtle text-primary">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>
                <div>
                    <div class="card-label">Total Bills</div>
                    <div class="card-value text-dark"><?= number_format((float)$summary['total_bills']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Sales -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyBillCardFilter('all')" title="Gross Total Sales">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success-subtle text-success">
                    <i class="bi bi-currency-rupee"></i>
                </div>
                <div>
                    <div class="card-label">Total Sales</div>
                    <div class="card-value text-success">₹ <?= number_format((float)$summary['total_sales'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Discount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyBillCardFilter('has_discount')" title="Click to view discounted sales">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-percent"></i>
                </div>
                <div>
                    <div class="card-label">Total Discount</div>
                    <div class="card-value text-warning-emphasis">₹ <?= number_format((float)$summary['total_discount'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($gstEnabled): ?>
    <!-- Total Tax -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-shield-check"></i>
                </div>
                <div>
                    <div class="card-label">Total Tax</div>
                    <div class="card-value text-info">₹ <?= number_format((float)$summary['total_tax'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Total Received -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'paid') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('paid')" title="Click to view fully paid invoices">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-teal-subtle text-teal">
                    <i class="bi bi-wallet2"></i>
                </div>
                <div>
                    <div class="card-label">Received</div>
                    <div class="card-value text-teal">₹ <?= number_format((float)$summary['total_received'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Outstanding -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'outstanding') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('outstanding')" title="Click to view invoices with balance due">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-danger-subtle text-danger">
                    <i class="bi bi-exclamation-circle"></i>
                </div>
                <div>
                    <div class="card-label">Outstanding</div>
                    <div class="card-value text-danger">₹ <?= number_format((float)$summary['total_outstanding'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Returns -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'returned') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('returned')" title="Click to view returned invoices">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-arrow-return-left"></i>
                </div>
                <div>
                    <div class="card-label">Sales Returns</div>
                    <div class="card-value text-secondary">₹ <?= number_format((float)$summary['total_returns'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Sales -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-success">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success text-white">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div>
                    <div class="card-label text-success">Net Sales</div>
                    <div class="card-value text-success">₹ <?= number_format((float)$summary['net_sales'], 2) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Comprehensive Filter Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/sales/bill-wise') ?>" method="GET" id="billWiseFilterForm">
            <input type="hidden" name="date_preset" id="filterDatePreset" value="<?= e($filters['date_preset']) ?>">
            <input type="hidden" name="card_filter" id="filterCardCondition" value="<?= e($filters['card_filter']) ?>">
            <input type="hidden" name="discount_filter" id="filterDiscount" value="<?= e($filters['discount_filter']) ?>">
            <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
            <input type="hidden" name="direction" value="<?= e($filters['direction']) ?>">
            <input type="hidden" name="per_page" value="<?= (int)$perPage ?>">

            <!-- Quick Date Selection Badges -->
            <div class="d-flex flex-wrap align-items-center gap-1 mb-2 pb-2 border-bottom">
                <span class="small text-muted fw-semibold me-2"><i class="bi bi-calendar3 me-1"></i> Quick Dates:</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'today' ? 'active btn-secondary text-white' : '' ?>" onclick="setBillDatePreset('today')">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_week' ? 'active btn-secondary text-white' : '' ?>" onclick="setBillDatePreset('this_week')">This Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_month' ? 'active btn-secondary text-white' : '' ?>" onclick="setBillDatePreset('this_month')">This Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'current_fy' ? 'active btn-secondary text-white' : '' ?>" onclick="setBillDatePreset('current_fy')">Current FY</button>
            </div>

            <!-- Filter Grid -->
            <div class="row g-2">
                <!-- Date Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Date Range (From &amp; To)</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="from_date" id="filterFromDate" class="form-control" value="<?= e($filters['from_date']) ?>">
                        <span class="input-group-text bg-light text-muted">to</span>
                        <input type="date" name="to_date" id="filterToDate" class="form-control" value="<?= e($filters['to_date']) ?>">
                    </div>
                </div>

                <!-- Customer Selection (Type & Select Mode) -->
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

                <!-- Invoice Number / Free Search -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Invoice Number</label>
                    <input type="text" name="invoice_number" class="form-control form-control-sm" placeholder="e.g. INV-001" value="<?= e($filters['invoice_number']) ?>">
                </div>

                <!-- Payment Status -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Payment Status</label>
                    <select name="payment_status" class="form-select form-select-sm" id="filterPaymentStatus">
                        <option value="all" <?= $filters['payment_status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="paid" <?= $filters['payment_status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                        <option value="partial" <?= $filters['payment_status'] === 'partial' ? 'selected' : '' ?>>Partially Paid</option>
                        <option value="unpaid" <?= $filters['payment_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                    </select>
                </div>

                <!-- Payment Mode -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Payment Type</label>
                    <select name="payment_type" class="form-select form-select-sm">
                        <option value="all" <?= $filters['payment_type'] === 'all' ? 'selected' : '' ?>>All Types</option>
                        <option value="cash" <?= $filters['payment_type'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="credit" <?= $filters['payment_type'] === 'credit' ? 'selected' : '' ?>>Credit</option>
                        <option value="bank" <?= $filters['payment_type'] === 'bank' ? 'selected' : '' ?>>Bank</option>
                        <option value="upi" <?= $filters['payment_type'] === 'upi' ? 'selected' : '' ?>>UPI</option>
                        <option value="cheque" <?= $filters['payment_type'] === 'cheque' ? 'selected' : '' ?>>Cheque</option>
                    </select>
                </div>

                <!-- Row 2: Secondary Filters -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Invoice Status</label>
                    <select name="invoice_status" class="form-select form-select-sm">
                        <option value="all" <?= $filters['invoice_status'] === 'all' ? 'selected' : '' ?>>All (Active &amp; Cancelled)</option>
                        <option value="active" <?= $filters['invoice_status'] === 'active' ? 'selected' : '' ?>>Active Only</option>
                        <option value="cancelled" <?= $filters['invoice_status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled Only</option>
                        <option value="returned" <?= $filters['invoice_status'] === 'returned' ? 'selected' : '' ?>>With Returns</option>
                    </select>
                </div>

                <!-- Sales User -->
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

                <!-- Min / Max Amount -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Invoice Amount</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_amount" class="form-control" placeholder="Min" value="<?= $filters['min_amount'] !== null ? e($filters['min_amount']) : '' ?>">
                        <input type="number" step="any" name="max_amount" class="form-control" placeholder="Max" value="<?= $filters['max_amount'] !== null ? e($filters['max_amount']) : '' ?>">
                    </div>
                </div>

                <!-- Min / Max Balance Due -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Balance Due</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_balance" class="form-control" placeholder="Min" value="<?= $filters['min_balance'] !== null ? e($filters['min_balance']) : '' ?>">
                        <input type="number" step="any" name="max_balance" class="form-control" placeholder="Max" value="<?= $filters['max_balance'] !== null ? e($filters['max_balance']) : '' ?>">
                    </div>
                </div>

                <!-- Text Search -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Quick Search</label>
                    <input type="search" name="search" class="form-control form-control-sm" placeholder="Invoice #, Mobile..." value="<?= e($filters['search']) ?>">
                </div>

                <!-- Actions -->
                <div class="col-md-2 d-flex gap-1 align-items-end">
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold flex-grow-1">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    <a href="<?= url('/reports/sales/bill-wise') ?>" class="btn btn-sm btn-outline-secondary" title="Reset all filters">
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
                <i class="bi bi-table me-1 text-primary"></i> Invoices List
            </span>
            <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Records</span>
        </div>
        <div class="d-flex align-items-center gap-2 d-print-none">
            <label class="small text-muted mb-0">Show:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changeBillPerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 sales-report-table">
                <thead>
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 95px;">
                            <a href="<?= sortBillUrl('invoice_date', $currentSort, $currentDir, $filters) ?>">
                                Date <?= sortBillIcon('invoice_date', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 140px;">
                            <a href="<?= sortBillUrl('invoice_number', $currentSort, $currentDir, $filters) ?>">
                                Invoice # <?= sortBillIcon('invoice_number', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="min-width: 160px;">
                            <a href="<?= sortBillUrl('customer_name', $currentSort, $currentDir, $filters) ?>">
                                Customer Name <?= sortBillIcon('customer_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 100px;" class="text-center">
                            <a href="<?= sortBillUrl('payment_mode', $currentSort, $currentDir, $filters) ?>">
                                Pay Type <?= sortBillIcon('payment_mode', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-end">
                            <a href="<?= sortBillUrl('gross_amount', $currentSort, $currentDir, $filters) ?>">
                                Subtotal <?= sortBillIcon('gross_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end">
                            <a href="<?= sortBillUrl('total_discount', $currentSort, $currentDir, $filters) ?>">
                                Discount <?= sortBillIcon('total_discount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <?php if ($gstEnabled): ?>
                        <th style="width: 110px;" class="text-end">
                            <a href="<?= sortBillUrl('taxable_amount', $currentSort, $currentDir, $filters) ?>">
                                Taxable <?= sortBillIcon('taxable_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 100px;" class="text-end">
                            <a href="<?= sortBillUrl('total_tax_amount', $currentSort, $currentDir, $filters) ?>">
                                Tax <?= sortBillIcon('total_tax_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <?php endif; ?>
                        <th style="width: 80px;" class="text-end">Round Off</th>
                        <th style="width: 120px;" class="text-end text-primary bg-primary-subtle">
                            <a href="<?= sortBillUrl('grand_total', $currentSort, $currentDir, $filters) ?>">
                                Invoice Total <?= sortBillIcon('grand_total', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-end text-success">
                            <a href="<?= sortBillUrl('paid_amount', $currentSort, $currentDir, $filters) ?>">
                                Paid <?= sortBillIcon('paid_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-end text-danger">
                            <a href="<?= sortBillUrl('balance_amount', $currentSort, $currentDir, $filters) ?>">
                                Balance Due <?= sortBillIcon('balance_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-center">
                            <a href="<?= sortBillUrl('payment_status', $currentSort, $currentDir, $filters) ?>">
                                Sales Status <?= sortBillIcon('payment_status', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 100px;">Created By</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $gstEnabled ? 15 : 13 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-receipt fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No sales bills found matching the selected criteria.</span>
                                <div class="mt-2">
                                    <a href="<?= url('/reports/sales/bill-wise') ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filters
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        foreach ($rows as $idx => $r): 
                            $isCancelled = ($r['status'] === 'cancelled');
                            $hasReturn = ((float)$r['return_amount'] > 0);
                            $isFullReturn = ((float)$r['return_amount'] >= (float)$r['grand_total'] && (float)$r['grand_total'] > 0);

                            // Status badge
                            if ($isCancelled) {
                                $badgeClass = 'bg-dark text-white';
                                $statusLabel = 'Cancelled';
                            } elseif ($isFullReturn) {
                                $badgeClass = 'bg-purple-subtle text-purple border border-purple-subtle';
                                $statusLabel = 'Returned';
                            } elseif ($r['payment_status'] === 'paid') {
                                $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                $statusLabel = 'Paid';
                            } elseif ($r['payment_status'] === 'partial') {
                                $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                $statusLabel = 'Partially Paid';
                            } else {
                                $badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                                $statusLabel = 'Unpaid';
                            }
                        ?>
                            <tr class="<?= $isCancelled ? 'opacity-75 table-light' : '' ?>">
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>
                                
                                <td><?= date('d-m-Y', strtotime($r['invoice_date'])) ?></td>
                                
                                <!-- Invoice Number (Hyperlink to View Invoice) -->
                                <td>
                                    <a href="<?= url('/sales/view/' . (int)$r['id']) ?>" class="clickable-link font-monospace d-inline-flex align-items-center gap-1" title="Click to view Sales Invoice">
                                        <span><?= e($r['invoice_number']) ?></span>
                                        <i class="bi bi-box-arrow-up-right small text-muted" style="font-size: 0.7rem;"></i>
                                    </a>
                                    <?php if ($hasReturn): ?>
                                        <span class="badge bg-secondary-subtle text-secondary ms-1" style="font-size: 9px;" title="Contains Sales Return">Ret: ₹<?= number_format((float)$r['return_amount'], 2) ?></span>
                                    <?php endif; ?>
                                </td>

                                <!-- Customer Name (Hyperlink to Customer Ledger) -->
                                <td>
                                    <a href="<?= url('/customers/ledger/' . (int)$r['customer_id']) ?>" class="text-dark fw-semibold text-decoration-none hover-underline" title="View Customer Ledger">
                                        <?= e($r['customer_name']) ?>
                                    </a>
                                    <?php if (!empty($r['customer_mobile'])): ?>
                                        <div class="text-muted" style="font-size: 11px;"><?= e($r['customer_mobile']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <span class="badge bg-light text-dark border px-2 text-uppercase"><?= e($r['payment_mode']) ?></span>
                                </td>

                                <td class="text-end font-monospace text-secondary">
                                    <?= number_format((float)$r['gross_amount'], 2) ?>
                                </td>

                                <td class="text-end font-monospace <?= (float)$r['total_discount'] > 0 ? 'text-warning-emphasis fw-semibold' : 'text-muted' ?>">
                                    <?= (float)$r['total_discount'] > 0 ? number_format((float)$r['total_discount'], 2) : '-' ?>
                                </td>

                                <?php if ($gstEnabled): ?>
                                <td class="text-end font-monospace">
                                    <?= number_format((float)$r['taxable_amount'], 2) ?>
                                </td>

                                <td class="text-end font-monospace text-muted">
                                    <?= number_format((float)$r['total_tax_amount'], 2) ?>
                                </td>
                                <?php endif; ?>

                                <td class="text-end font-monospace text-muted" style="font-size: 11px;">
                                    <?= (float)$r['round_off'] != 0 ? number_format((float)$r['round_off'], 2) : '0.00' ?>
                                </td>

                                <!-- Invoice Total -->
                                <td class="text-end font-monospace fw-bold text-primary bg-primary-subtle fs-6">
                                    ₹ <?= number_format((float)$r['grand_total'], 2) ?>
                                </td>

                                <!-- Paid Amount (Clickable to open Payment History) -->
                                <td class="text-end font-monospace text-success fw-semibold">
                                    <span class="payment-history-trigger text-success" onclick="openPaymentHistoryModal(<?= (int)$r['id'] ?>)" title="Click to view Payment &amp; Receipt History">
                                        ₹ <?= number_format((float)$r['paid_amount'], 2) ?>
                                    </span>
                                </td>

                                <!-- Balance Due (Clickable to open Payment History) -->
                                <td class="text-end font-monospace <?= (float)$r['balance_amount'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>">
                                    <span class="payment-history-trigger <?= (float)$r['balance_amount'] > 0 ? 'text-danger' : 'text-muted' ?>" onclick="openPaymentHistoryModal(<?= (int)$r['id'] ?>)" title="Click to view Payment &amp; Receipt History">
                                        ₹ <?= number_format((float)$r['balance_amount'], 2) ?>
                                    </span>
                                </td>

                                <!-- Sales Status (Clickable to open Payment History) -->
                                <td class="text-center">
                                    <span class="badge <?= $badgeClass ?> px-2 py-1 fw-semibold payment-history-trigger" onclick="openPaymentHistoryModal(<?= (int)$r['id'] ?>)" title="Click to view Payment details">
                                        <?= $statusLabel ?>
                                    </span>
                                </td>

                                <td class="text-muted small"><?= e($r['created_by_name'] ?: 'Admin') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

                <!-- Summary Row -->
                <?php if (!empty($rows)): ?>
                <tfoot class="table-light border-top border-2 fw-bold small">
                    <tr>
                        <td colspan="5" class="text-uppercase text-end pe-3">Grand Total (Current Selection):</td>
                        <td class="text-end font-monospace">-</td>
                        <td class="text-end font-monospace text-warning-emphasis">
                            ₹ <?= number_format((float)$summary['total_discount'], 2) ?>
                        </td>
                        <?php if ($gstEnabled): ?>
                        <td class="text-end font-monospace">-</td>
                        <td class="text-end font-monospace text-info">
                            ₹ <?= number_format((float)$summary['total_tax'], 2) ?>
                        </td>
                        <?php endif; ?>
                        <td class="text-end">-</td>
                        <td class="text-end font-monospace fs-6 text-primary bg-primary-subtle">
                            ₹ <?= number_format((float)$summary['total_sales'], 2) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-success">
                            ₹ <?= number_format((float)$summary['total_received'], 2) ?>
                        </td>
                        <td class="text-end font-monospace fs-6 text-danger">
                            ₹ <?= number_format((float)$summary['total_outstanding'], 2) ?>
                        </td>
                        <td colspan="2" class="text-center text-muted">
                            Net Sales: <strong class="text-success">₹ <?= number_format((float)$summary['net_sales'], 2) ?></strong>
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
            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong> (<?= number_format($totalRecords) ?> total records)
        </div>
        <nav aria-label="Bill wise report pagination">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/bill-wise?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/bill-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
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
                        <a class="page-link" href="<?= url('/reports/sales/bill-wise?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <?php if ($endPage < $totalPages): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/bill-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/sales/bill-wise?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- 5. Payment & Receipt History Modal -->
<div class="modal fade" id="paymentHistoryModal" tabindex="-1" aria-labelledby="paymentHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light py-2">
                <h6 class="modal-title fw-bold text-primary" id="paymentHistoryModalLabel">
                    <i class="bi bi-clock-history me-1"></i> Payment &amp; Receipt History: <span id="modalInvoiceNumber" class="text-dark font-monospace"></span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="modalLoading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="small text-muted mt-2">Loading payment records...</div>
                </div>

                <div id="modalContent" style="display: none;">
                    <!-- Invoice Summary Mini-Bar -->
                    <div class="p-2 mb-3 bg-light rounded border d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                        <div>Customer: <strong id="modalCustomerName" class="text-dark"></strong></div>
                        <div>Invoice Total: <strong id="modalGrandTotal" class="text-primary font-monospace"></strong></div>
                        <div>Total Paid: <strong id="modalPaidAmount" class="text-success font-monospace"></strong></div>
                        <div>Balance Due: <strong id="modalBalanceAmount" class="text-danger font-monospace"></strong></div>
                    </div>

                    <!-- Payments Table -->
                    <h6 class="fw-bold small text-secondary mb-2"><i class="bi bi-credit-card me-1"></i> Receipts &amp; Recorded Payments</h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered table-sm align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Date</th>
                                    <th>Receipt / Voucher #</th>
                                    <th>Payment Mode</th>
                                    <th>Cash / Bank Account</th>
                                    <th class="text-end">Amount Received</th>
                                    <th>Reference / Note</th>
                                </tr>
                            </thead>
                            <tbody id="modalPaymentsTbody" class="small">
                                <!-- Populated via JS -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Returns Section (if any) -->
                    <div id="modalReturnsSection" style="display: none;">
                        <h6 class="fw-bold small text-secondary mb-2 text-warning-emphasis"><i class="bi bi-arrow-return-left me-1"></i> Associated Sales Returns</h6>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th>Return Date</th>
                                        <th>Return #</th>
                                        <th class="text-end">Return Total</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody id="modalReturnsTbody" class="small">
                                    <!-- Populated via JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 bg-light d-flex justify-content-between">
                <a href="#" id="modalViewInvoiceBtn" class="btn btn-sm btn-outline-primary" target="_blank">
                    <i class="bi bi-box-arrow-up-right me-1"></i> View Full Invoice
                </a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Quick Date Preset buttons
function setBillDatePreset(preset) {
    document.getElementById('filterDatePreset').value = preset;
    if (preset === 'all_time') {
        document.getElementById('filterFromDate').value = '';
        document.getElementById('filterToDate').value = '';
    }
    document.getElementById('billWiseFilterForm').submit();
}

// KPI Card Click Trigger
function applyBillCardFilter(type) {
    const cardInput = document.getElementById('filterCardCondition');
    const paymentStatusSelect = document.getElementById('filterPaymentStatus');
    const discountInput = document.getElementById('filterDiscount');

    if (type === 'all') {
        cardInput.value = '';
        paymentStatusSelect.value = 'all';
        discountInput.value = 'all';
    } else if (type === 'outstanding') {
        cardInput.value = 'outstanding';
    } else if (type === 'unpaid') {
        paymentStatusSelect.value = 'unpaid';
    } else if (type === 'paid') {
        paymentStatusSelect.value = 'paid';
    } else if (type === 'returned') {
        cardInput.value = 'returned';
    } else if (type === 'has_discount') {
        discountInput.value = 'has_discount';
    }

    document.getElementById('billWiseFilterForm').submit();
}

// Per-page selector
function changeBillPerPage(perPage) {
    const urlParams = new URLSearchParams(window.location.search);
    urlParams.set('per_page', perPage);
    urlParams.set('page', 1);
    window.location.search = urlParams.toString();
}

// Open Payment & Receipt History Modal
function openPaymentHistoryModal(saleId) {
    const modalEl = document.getElementById('paymentHistoryModal');
    const modal = new bootstrap.Modal(modalEl);
    
    document.getElementById('modalLoading').style.display = 'block';
    document.getElementById('modalContent').style.display = 'none';
    modal.show();

    fetch('<?= url('/reports/sales/payments/') ?>' + saleId)
        .then(res => res.json())
        .then(data => {
            document.getElementById('modalLoading').style.display = 'none';
            if (!data.success) {
                alert(data.message || 'Error loading payment details');
                modal.hide();
                return;
            }

            const inv = data.data.invoice;
            document.getElementById('modalInvoiceNumber').innerText = inv.invoice_number;
            document.getElementById('modalCustomerName').innerText = inv.customer_name;
            document.getElementById('modalGrandTotal').innerText = '₹ ' + inv.grand_total.toFixed(2);
            document.getElementById('modalPaidAmount').innerText = '₹ ' + inv.paid_amount.toFixed(2);
            document.getElementById('modalBalanceAmount').innerText = '₹ ' + inv.balance_amount.toFixed(2);
            document.getElementById('modalViewInvoiceBtn').href = '<?= url('/sales/view/') ?>' + inv.id;

            // Payments Table
            const pTbody = document.getElementById('modalPaymentsTbody');
            pTbody.innerHTML = '';
            const payments = data.data.payments || [];
            if (payments.length === 0) {
                pTbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-2">No payment or receipt recorded yet.</td></tr>';
            } else {
                payments.forEach(p => {
                    let receiptLink = p.receipt_number;
                    if (p.receipt_id) {
                        receiptLink = `<a href="<?= url('/vouchers/receipts') ?>" class="clickable-link" title="Open Receipt Vouchers">${p.receipt_number} <i class="bi bi-box-arrow-up-right small"></i></a>`;
                    }
                    pTbody.innerHTML += `
                        <tr>
                            <td>${p.date}</td>
                            <td>${receiptLink}</td>
                            <td><span class="badge bg-light text-dark border">${p.payment_mode}</span></td>
                            <td>${p.account_name}</td>
                            <td class="text-end font-monospace text-success fw-bold">₹ ${p.amount.toFixed(2)}</td>
                            <td class="text-muted small">${p.reference_no}</td>
                        </tr>
                    `;
                });
            }

            // Returns Table
            const returnsSection = document.getElementById('modalReturnsSection');
            const rTbody = document.getElementById('modalReturnsTbody');
            const returns = data.data.returns || [];
            if (returns.length > 0) {
                returnsSection.style.display = 'block';
                rTbody.innerHTML = '';
                returns.forEach(r => {
                    rTbody.innerHTML += `
                        <tr>
                            <td>${r.return_date}</td>
                            <td><a href="<?= url('/returns') ?>" class="clickable-link">${r.return_number}</a></td>
                            <td class="text-end font-monospace text-danger fw-bold">₹ ${parseFloat(r.grand_total).toFixed(2)}</td>
                            <td class="text-muted small">${r.reason || '-'}</td>
                        </tr>
                    `;
                });
            } else {
                returnsSection.style.display = 'none';
            }

            document.getElementById('modalContent').style.display = 'block';
        })
        .catch(err => {
            console.error(err);
            document.getElementById('modalLoading').style.display = 'none';
            alert('Failed to fetch payment details. Please check connection.');
            modal.hide();
        });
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
