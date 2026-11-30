<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = $gstEnabled ?? \App\Core\Session::get('gst_enabled', false);
$currentSort = $filters['sort'] ?? 'purchase_date';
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

function sortPurUrl($col, $currentSort, $currentDir, $filters) {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    $params = array_merge($filters, ['sort' => $col, 'direction' => $nextDir, 'page' => 1]);
    return url('/reports/purchases/bill-wise?' . http_build_query($params));
}

function sortPurIcon($col, $currentSort, $currentDir) {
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
.purchase-report-table thead th {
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
.purchase-report-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.purchase-report-table th a:hover {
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
        <h5 class="text-secondary mb-1">Bill Wise Purchase Report</h5>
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
            <i class="bi bi-receipt me-2"></i>Bill Wise Purchase Report
        </h4>
        <div class="text-muted small">
            Detailed purchase bills, supplier dues, returns & payment breakdown
        </div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Report">
            <i class="bi bi-printer me-1"></i> Print
        </button>
        <a href="<?= url('/reports/purchases/bill-wise/export?' . http_build_query($filters)) ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel (CSV)
        </a>
    </div>
</div>

<!-- 1. Small KPI Summary Cards (Clickable Filter Triggers) -->
<div class="row g-2 mb-3 d-print-none">
    <!-- Total Bills -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === '' && $filters['payment_status'] === 'all') ? 'border-primary' : '' ?>" onclick="applyBillCardFilter('all')" title="Click to view all purchase bills">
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

    <!-- Total Purchases -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyBillCardFilter('all')" title="Gross Total Purchases">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-success-subtle text-success">
                    <i class="bi bi-currency-rupee"></i>
                </div>
                <div>
                    <div class="card-label">Total Purchases</div>
                    <div class="card-value text-success"><?= formatCurrency($summary['total_purchases']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Discount -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100" onclick="applyBillCardFilter('has_discount')" title="Click to view discounted purchases">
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
        <div class="card summary-card-small p-2 h-100">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-info-subtle text-info">
                    <i class="bi bi-shield-check"></i>
                </div>
                <div>
                    <div class="card-label">Total Tax</div>
                    <div class="card-value text-info"><?= formatCurrency($summary['total_tax']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Total Paid -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'paid') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('paid')" title="Click to view fully paid purchase bills">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-teal-subtle text-teal">
                    <i class="bi bi-wallet2"></i>
                </div>
                <div>
                    <div class="card-label">Paid Amount</div>
                    <div class="card-value text-primary"><?= formatCurrency($summary['total_paid']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Outstanding / Dues -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'outstanding') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('outstanding')" title="Click to view bills with pending balance to pay">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-danger-subtle text-danger">
                    <i class="bi bi-exclamation-circle"></i>
                </div>
                <div>
                    <div class="card-label">Balance Due</div>
                    <div class="card-value text-danger"><?= formatCurrency($summary['total_outstanding']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Purchase Returns -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 <?= ($filters['card_filter'] === 'returned') ? 'active-filter' : '' ?>" onclick="applyBillCardFilter('returned')" title="Click to view bills with purchase returns (debit notes)">
            <div class="d-flex align-items-center gap-2">
                <div class="card-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-arrow-return-right"></i>
                </div>
                <div>
                    <div class="card-label">Purchase Returns</div>
                    <div class="card-value text-secondary"><?= formatCurrency($summary['total_returns']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Net Purchases -->
    <div class="col-6 col-sm-4 col-md-3 col-xl">
        <div class="card summary-card-small p-2 h-100 border-success">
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

<!-- 2. Comprehensive Filter Panel -->
<div class="card-custom mb-3 filter-panel d-print-none">
    <div class="card-body p-3">
        <form action="<?= url('/reports/purchases/bill-wise') ?>" method="GET" id="billWiseFilterForm">
            <input type="hidden" name="date_preset" id="filterDatePreset" value="<?= e($filters['date_preset']) ?>">
            <input type="hidden" name="card_filter" id="filterCardCondition" value="<?= e($filters['card_filter']) ?>">

            <!-- Quick Date Buttons -->
            <div class="d-flex flex-wrap gap-1 mb-2 pb-2 border-bottom align-items-center">
                <span class="small text-muted fw-semibold me-2"><i class="bi bi-calendar3 me-1"></i> Quick Dates:</span>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'today' ? 'active btn-secondary text-white' : '' ?>" onclick="setDatePreset('today')">Today</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_week' ? 'active btn-secondary text-white' : '' ?>" onclick="setDatePreset('this_week')">This Week</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'this_month' ? 'active btn-secondary text-white' : '' ?>" onclick="setDatePreset('this_month')">This Month</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 <?= $filters['date_preset'] === 'current_fy' ? 'active btn-secondary text-white' : '' ?>" onclick="setDatePreset('current_fy')">Current FY</button>
            </div>

            <!-- Filter Inputs Grid -->
            <div class="row g-2">
                <!-- Date Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Date Range</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="from_date" id="filterFromDate" class="form-control" value="<?= e($filters['from_date']) ?>">
                        <span class="input-group-text bg-light text-muted">to</span>
                        <input type="date" name="to_date" id="filterToDate" class="form-control" value="<?= e($filters['to_date']) ?>">
                    </div>
                </div>

                <!-- Vendor / Supplier Filter (Type & Select Mode) -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Vendor / Supplier</label>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="vendor_id" id="filterVendorId" value="<?= $selectedVendorId ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-person-search"></i></span>
                            <input type="text" 
                                   id="vendorSearchInput" 
                                   class="form-control form-control-sm" 
                                   placeholder="Type name, phone or code..." 
                                   value="<?= e($selectedVendorDisplay) ?>" 
                                   autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary btn-sm <?= $selectedVendorId > 0 ? '' : 'd-none' ?>" id="btnClearVendor" title="Clear selection (All Vendors)">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow rounded-2 border d-none" id="vendorDropdownList"></div>
                    </div>
                </div>

                <!-- Search Bill / Supplier Inv / Phone -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Search Details</label>
                    <input type="search" name="search" class="form-control form-control-sm" placeholder="Purchase #, Inv #, vendor..." value="<?= e($filters['search']) ?>">
                </div>

                <!-- Created By User -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Recorded By</label>
                    <select name="created_by" class="form-select form-select-sm">
                        <option value="0">All Users</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= $filters['created_by'] == $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Payment Mode -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Payment Mode</label>
                    <select name="payment_type" class="form-select form-select-sm">
                        <option value="all" <?= $filters['payment_type'] === 'all' ? 'selected' : '' ?>>All Modes</option>
                        <option value="cash" <?= $filters['payment_type'] === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="bank" <?= $filters['payment_type'] === 'bank' ? 'selected' : '' ?>>Bank</option>
                        <option value="credit" <?= $filters['payment_type'] === 'credit' ? 'selected' : '' ?>>Credit</option>
                        <option value="upi" <?= $filters['payment_type'] === 'upi' ? 'selected' : '' ?>>UPI</option>
                        <option value="cheque" <?= $filters['payment_type'] === 'cheque' ? 'selected' : '' ?>>Cheque</option>
                        <option value="other" <?= $filters['payment_type'] === 'other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <!-- Payment Status -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Payment Status</label>
                    <select name="payment_status" class="form-select form-select-sm">
                        <option value="all" <?= $filters['payment_status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="paid" <?= $filters['payment_status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                        <option value="partial" <?= $filters['payment_status'] === 'partial' ? 'selected' : '' ?>>Partially Paid</option>
                        <option value="unpaid" <?= $filters['payment_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                    </select>
                </div>

                <!-- Bill Status -->
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Bill Status</label>
                    <select name="bill_status" class="form-select form-select-sm">
                        <option value="all" <?= $filters['bill_status'] === 'all' ? 'selected' : '' ?>>All Records</option>
                        <option value="active" <?= $filters['bill_status'] === 'active' ? 'selected' : '' ?>>Active Only</option>
                        <option value="returned" <?= $filters['bill_status'] === 'returned' ? 'selected' : '' ?>>Has Returns</option>
                        <option value="cancelled" <?= $filters['bill_status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>

                <!-- Amount Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Bill Amount Range (₹)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_amount" class="form-control" placeholder="Min ₹" value="<?= $filters['min_amount'] !== null ? e($filters['min_amount']) : '' ?>">
                        <input type="number" step="any" name="max_amount" class="form-control" placeholder="Max ₹" value="<?= $filters['max_amount'] !== null ? e($filters['max_amount']) : '' ?>">
                    </div>
                </div>

                <!-- Balance Due Range -->
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Balance Due Range (₹)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="any" name="min_balance" class="form-control" placeholder="Min ₹" value="<?= $filters['min_balance'] !== null ? e($filters['min_balance']) : '' ?>">
                        <input type="number" step="any" name="max_balance" class="form-control" placeholder="Max ₹" value="<?= $filters['max_balance'] !== null ? e($filters['max_balance']) : '' ?>">
                    </div>
                </div>

                <!-- Actions -->
                <div class="col-12 d-flex justify-content-end gap-2 mt-2 pt-2 border-top">
                    <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                        <i class="bi bi-funnel-fill me-1"></i> Apply Filters
                    </button>
                    <a href="<?= url('/reports/purchases/bill-wise') ?>" class="btn btn-sm btn-outline-secondary px-3" title="Reset all filters">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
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
                <i class="bi bi-table me-1 text-primary"></i> Purchase Transactions
            </span>
            <span class="badge bg-secondary"><?= number_format($totalRecords) ?> Records</span>
        </div>
        <div class="d-flex align-items-center gap-2 d-print-none">
            <label class="small text-muted mb-0">Show:</label>
            <select class="form-select form-select-sm" style="width: 75px;" onchange="changePerPage(this.value)">
                <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25</option>
                <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50</option>
                <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100</option>
            </select>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 purchase-report-table">
                <thead>
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 95px;">
                            <a href="<?= sortPurUrl('purchase_date', $currentSort, $currentDir, $filters) ?>">
                                Date <?= sortPurIcon('purchase_date', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 120px;">
                            <a href="<?= sortPurUrl('purchase_number', $currentSort, $currentDir, $filters) ?>">
                                Purchase # <?= sortPurIcon('purchase_number', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 120px;">
                            <a href="<?= sortPurUrl('supplier_invoice_number', $currentSort, $currentDir, $filters) ?>">
                                Supplier Inv # <?= sortPurIcon('supplier_invoice_number', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="min-width: 160px;">
                            <a href="<?= sortPurUrl('vendor_name', $currentSort, $currentDir, $filters) ?>">
                                Vendor / Supplier <?= sortPurIcon('vendor_name', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;">
                            <a href="<?= sortPurUrl('payment_mode', $currentSort, $currentDir, $filters) ?>">
                                Mode <?= sortPurIcon('payment_mode', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 105px;" class="text-end">
                            <a href="<?= sortPurUrl('gross_amount', $currentSort, $currentDir, $filters) ?>">
                                Subtotal <?= sortPurIcon('gross_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 90px;" class="text-end text-muted">
                            <a href="<?= sortPurUrl('discount_amount', $currentSort, $currentDir, $filters) ?>">
                                Discount <?= sortPurIcon('discount_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <?php if ($gstEnabled): ?>
                        <th style="width: 105px;" class="text-end">
                            <a href="<?= sortPurUrl('taxable_amount', $currentSort, $currentDir, $filters) ?>">
                                Taxable <?= sortPurIcon('taxable_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 95px;" class="text-end text-muted">
                            <a href="<?= sortPurUrl('total_tax_amount', $currentSort, $currentDir, $filters) ?>">
                                Tax <?= sortPurIcon('total_tax_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <?php endif; ?>
                        <th style="width: 75px;" class="text-end text-muted">Round</th>
                        <th style="width: 120px;" class="text-end fw-bold">
                            <a href="<?= sortPurUrl('grand_total', $currentSort, $currentDir, $filters) ?>">
                                Total (₹) <?= sortPurIcon('grand_total', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 105px;" class="text-end text-primary">
                            <a href="<?= sortPurUrl('paid_amount', $currentSort, $currentDir, $filters) ?>">
                                Paid (₹) <?= sortPurIcon('paid_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 105px;" class="text-end text-danger">
                            <a href="<?= sortPurUrl('balance_amount', $currentSort, $currentDir, $filters) ?>">
                                Balance <?= sortPurIcon('balance_amount', $currentSort, $currentDir) ?>
                            </a>
                        </th>
                        <th style="width: 110px;" class="text-center">Status</th>
                        <th style="width: 100px;">Created By</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= $gstEnabled ? 16 : 14 ?>" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                <span class="fw-semibold">No purchase records found matching the selected filters.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php 
                        $pageStartNumber = (($currentPage - 1) * $perPage);
                        foreach ($rows as $idx => $r): 
                            $isCancelled = ($r['status'] === 'cancelled');
                            $hasReturn = ((float)$r['return_amount'] > 0);
                            $isFullyReturned = ($hasReturn && (float)$r['return_amount'] >= (float)$r['grand_total'] && (float)$r['grand_total'] > 0);
                        ?>
                            <tr class="<?= $isCancelled ? 'table-light text-muted text-decoration-line-through' : '' ?>">
                                <td class="text-center text-muted fw-semibold"><?= $pageStartNumber + $idx + 1 ?></td>
                                <td><?= date('d-m-Y', strtotime($r['purchase_date'])) ?></td>
                                
                                <!-- Purchase Number -->
                                <td>
                                    <a href="<?= url('/purchases/view/' . $r['id']) ?>" class="clickable-link font-monospace" title="View Purchase Bill">
                                        <?= e($r['purchase_number']) ?>
                                    </a>
                                </td>

                                <!-- Supplier Invoice Number -->
                                <td class="font-monospace text-secondary">
                                    <?= e($r['supplier_invoice_number'] ?: '-') ?>
                                </td>

                                <!-- Vendor Name -->
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($r['vendor_name']) ?></div>
                                    <?php if (!empty($r['vendor_code'])): ?>
                                        <div class="text-muted" style="font-size: 11px;"><?= e($r['vendor_code']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Payment Mode -->
                                <td>
                                    <span class="badge bg-light text-dark border text-uppercase" style="font-size: 11px;">
                                        <?= e($r['payment_mode']) ?>
                                    </span>
                                </td>

                                <!-- Subtotal -->
                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$r['gross_amount'], 2) ?>
                                </td>

                                <!-- Discount -->
                                <td class="text-end font-monospace text-muted">
                                    <?= (float)$r['discount_amount'] > 0 ? '₹ ' . number_format((float)$r['discount_amount'], 2) : '-' ?>
                                </td>

                                <?php if ($gstEnabled): ?>
                                <!-- Taxable Amount -->
                                <td class="text-end font-monospace">
                                    ₹ <?= number_format((float)$r['taxable_amount'], 2) ?>
                                </td>

                                <!-- Tax Amount -->
                                <td class="text-end font-monospace text-muted">
                                    ₹ <?= number_format((float)$r['total_tax_amount'], 2) ?>
                                </td>
                                <?php endif; ?>

                                <!-- Round off -->
                                <td class="text-end font-monospace text-muted">
                                    <?= (float)$r['round_off'] != 0 ? number_format((float)$r['round_off'], 2) : '-' ?>
                                </td>

                                <!-- Purchase Total -->
                                <td class="text-end font-monospace fw-bold text-dark fs-6">
                                    ₹ <?= number_format((float)$r['grand_total'], 2) ?>
                                </td>

                                <!-- Paid Amount (Clickable for Payment History) -->
                                <td class="text-end font-monospace">
                                    <span class="payment-history-trigger text-primary fw-semibold" onclick="showPurchasePaymentHistory(<?= $r['id'] ?>)" title="Click to view payment voucher allocations">
                                        ₹ <?= number_format((float)$r['paid_amount'], 2) ?>
                                    </span>
                                </td>

                                <!-- Balance Due (Clickable for Payment History) -->
                                <td class="text-end font-monospace">
                                    <?php if ((float)$r['balance_amount'] > 0 && !$isCancelled): ?>
                                        <span class="payment-history-trigger text-danger fw-bold" onclick="showPurchasePaymentHistory(<?= $r['id'] ?>)" title="Pending to pay">
                                            ₹ <?= number_format((float)$r['balance_amount'], 2) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Status Badges -->
                                <td class="text-center">
                                    <?php if ($isCancelled): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Cancelled</span>
                                    <?php elseif ($isFullyReturned): ?>
                                        <span class="badge bg-secondary text-white">Returned</span>
                                    <?php elseif ($r['payment_status'] === 'paid'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Paid</span>
                                    <?php elseif ($r['payment_status'] === 'partial'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partial</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Unpaid</span>
                                    <?php endif; ?>

                                    <?php if ($hasReturn && !$isFullyReturned): ?>
                                        <span class="badge bg-info-subtle text-info border border-info-subtle d-block mt-1" style="font-size: 10px;" title="Debit note issued">
                                            Ret: ₹ <?= number_format((float)$r['return_amount'], 2) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Created By -->
                                <td class="text-muted small text-truncate" style="max-width: 100px;">
                                    <?= e($r['created_by_name'] ?: 'Admin') ?>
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
                            ₹ <?= number_format((float)$summary['total_purchases'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-muted">
                            ₹ <?= number_format((float)$summary['total_discount'], 2) ?>
                        </td>
                        <?php if ($gstEnabled): ?>
                        <td colspan="2" class="text-end font-monospace text-muted">
                            Tax: ₹ <?= number_format((float)$summary['total_tax'], 2) ?>
                        </td>
                        <?php endif; ?>
                        <td></td>
                        <td class="text-end font-monospace fs-6 text-dark">
                            ₹ <?= number_format((float)$summary['total_purchases'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-primary">
                            ₹ <?= number_format((float)$summary['total_paid'], 2) ?>
                        </td>
                        <td class="text-end font-monospace text-danger">
                            ₹ <?= number_format((float)$summary['total_outstanding'], 2) ?>
                        </td>
                        <td colspan="2"></td>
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
            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong> (<?= number_format($totalRecords) ?> bills)
        </div>
        <nav aria-label="Purchase report pagination">
            <ul class="pagination pagination-sm mb-0">
                <!-- First Page -->
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/bill-wise?' . http_build_query(array_merge($filters, ['page' => 1]))) ?>">
                        <i class="bi bi-chevron-double-left"></i>
                    </a>
                </li>
                <!-- Previous Page -->
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/bill-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage - 1]))) ?>">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>

                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                for ($p = $startPage; $p <= $endPage; $p++): 
                ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= url('/reports/purchases/bill-wise?' . http_build_query(array_merge($filters, ['page' => $p]))) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <!-- Next Page -->
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/bill-wise?' . http_build_query(array_merge($filters, ['page' => $currentPage + 1]))) ?>">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
                <!-- Last Page -->
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url('/reports/purchases/bill-wise?' . http_build_query(array_merge($filters, ['page' => $totalPages]))) ?>">
                        <i class="bi bi-chevron-double-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Payment History Modal -->
<div class="modal fade d-print-none" id="purchasePaymentModal" tabindex="-1" aria-labelledby="purchasePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-light py-2">
                <h6 class="modal-title fw-bold" id="purchasePaymentModalLabel">
                    <i class="bi bi-wallet2 text-primary me-2"></i>Payment & Return Breakdown
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="purchasePaymentModalBody">
                <div class="text-center py-4 text-muted">
                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div> Loading payment records...
                </div>
            </div>
            <div class="modal-footer bg-light py-1">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
// Vendor data for Type & Select autocomplete
const vendorDataset = <?= json_encode(array_map(function($v) {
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
    const searchInput = document.getElementById('vendorSearchInput');
    const hiddenIdInput = document.getElementById('filterVendorId');
    const dropdownList = document.getElementById('vendorDropdownList');
    const btnClear = document.getElementById('btnClearVendor');

    if (!searchInput || !hiddenIdInput || !dropdownList) return;

    function renderVendorDropdown(query) {
        const q = (query || '').toLowerCase().trim();
        const matches = vendorDataset.filter(v => {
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
function setDatePreset(preset) {
    const form = document.getElementById('billWiseFilterForm');
    const presetInput = document.getElementById('filterDatePreset');
    const fromInput = document.getElementById('filterFromDate');
    const toInput = document.getElementById('filterToDate');

    presetInput.value = preset;
    fromInput.value = '';
    toInput.value = '';
    form.submit();
}

// Summary Card Quick Filters
function applyBillCardFilter(type) {
    const form = document.getElementById('billWiseFilterForm');
    const cardInput = document.getElementById('filterCardCondition');
    cardInput.value = type;
    form.submit();
}

// Pagination Per Page Handler
function changePerPage(limit) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', limit);
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
}

// Payment & Return Breakdown Modal Loader
function showPurchasePaymentHistory(purchaseId) {
    const modal = new bootstrap.Modal(document.getElementById('purchasePaymentModal'));
    const modalBody = document.getElementById('purchasePaymentModalBody');
    modal.show();

    modalBody.innerHTML = `
        <div class="text-center py-4 text-muted">
            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div> Fetching payment & debit note records...
        </div>
    `;

    fetch(`<?= url('/reports/purchases/payments/') ?>${purchaseId}`)
        .then(res => res.json())
        .then(data => {
            if (!data.success) {
                modalBody.innerHTML = `<div class="alert alert-danger py-2 small">${data.message || 'Error loading records.'}</div>`;
                return;
            }

            const p = data.data.purchase;
            const payments = data.data.payments || [];
            const returns = data.data.returns || [];

            let html = `
                <div class="bg-light p-3 rounded mb-3 border">
                    <div class="row g-2 small">
                        <div class="col-sm-6"><strong>Purchase #:</strong> <span class="font-monospace">${p.purchase_number}</span></div>
                        <div class="col-sm-6"><strong>Supplier Inv #:</strong> <span class="font-monospace">${p.supplier_invoice_number || '-'}</span></div>
                        <div class="col-sm-6"><strong>Vendor:</strong> ${p.vendor_name}</div>
                        <div class="col-sm-6"><strong>Date:</strong> ${p.purchase_date}</div>
                        <div class="col-sm-4 text-dark"><strong>Bill Total:</strong> ₹ ${parseFloat(p.grand_total).toFixed(2)}</div>
                        <div class="col-sm-4 text-success"><strong>Paid Amount:</strong> ₹ ${parseFloat(p.paid_amount).toFixed(2)}</div>
                        <div class="col-sm-4 text-danger"><strong>Balance Due:</strong> ₹ ${parseFloat(p.balance_amount).toFixed(2)}</div>
                    </div>
                </div>

                <h6 class="fw-bold small mb-2"><i class="bi bi-wallet2 me-1 text-primary"></i> Recorded Payments</h6>
            `;

            if (payments.length === 0) {
                html += `<div class="text-muted small py-2 text-center mb-3">No payments recorded against this purchase yet.</div>`;
            } else {
                html += `
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 12px;">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Voucher / Ref #</th>
                                    <th>Mode</th>
                                    <th>Account</th>
                                    <th class="text-end">Amount (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                `;
                let totalPmt = 0;
                payments.forEach(pm => {
                    totalPmt += parseFloat(pm.amount);
                    html += `
                        <tr>
                            <td>${pm.date}</td>
                            <td class="font-monospace">${pm.receipt_number || '-'}</td>
                            <td><span class="badge bg-light text-dark border">${pm.payment_mode}</span></td>
                            <td>${pm.account_name}</td>
                            <td class="text-end font-monospace fw-bold text-success">₹ ${parseFloat(pm.amount).toFixed(2)}</td>
                        </tr>
                    `;
                });
                html += `
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="4" class="text-end">Total Paid:</td>
                                    <td class="text-end font-monospace text-success">₹ ${totalPmt.toFixed(2)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                `;
            }

            if (returns.length > 0) {
                html += `
                    <h6 class="fw-bold small mb-2 text-secondary"><i class="bi bi-arrow-return-right me-1"></i> Debit Notes / Purchase Returns</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 12px;">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Debit Note #</th>
                                    <th>Reason</th>
                                    <th class="text-end">Return Amount (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                `;
                let totalRet = 0;
                returns.forEach(rt => {
                    totalRet += parseFloat(rt.grand_total);
                    html += `
                        <tr>
                            <td>${rt.return_date}</td>
                            <td class="font-monospace text-primary">${rt.return_number}</td>
                            <td class="text-muted">${rt.reason || '-'}</td>
                            <td class="text-end font-monospace fw-bold text-secondary">₹ ${parseFloat(rt.grand_total).toFixed(2)}</td>
                        </tr>
                    `;
                });
                html += `
                            </tbody>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="3" class="text-end">Total Returned:</td>
                                    <td class="text-end font-monospace text-secondary">₹ ${totalRet.toFixed(2)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                `;
            }

            modalBody.innerHTML = html;
        })
        .catch(err => {
            modalBody.innerHTML = `<div class="alert alert-danger py-2 small">Failed to load payment history.</div>`;
        });
}
</script>
