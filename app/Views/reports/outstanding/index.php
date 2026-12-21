<?php
$isReceivable = ($mode ?? 'receivable') === 'receivable';
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$baseRoute = $isReceivable ? '/reports/outstanding/receivable' : '/reports/outstanding/payable';
$exportRoute = $baseRoute . '/export';
$partyLabel = $isReceivable ? 'Customer' : 'Supplier';
$partyParam = $isReceivable ? 'customer_id' : 'vendor_id';
$voucherViewPrefix = $isReceivable ? '/sales/view/' : '/purchases/view/';
$currentSort = $filters['sort'] ?? 'voucher_date';
$currentDir = $filters['direction'] ?? 'desc';
$accentClass = $isReceivable ? 'text-success' : 'text-danger';

$buildQuery = static function (array $overrides = []) use ($filters, $partyParam, $perPage): string {
    $q = [
        'date_preset' => $filters['date_preset'] ?? '',
        'from_date' => $filters['from_date'] ?? '',
        'to_date' => $filters['to_date'] ?? '',
        $partyParam => !empty($filters['party_id']) ? (int)$filters['party_id'] : '',
        'payment_status' => $filters['payment_status'] ?? 'all',
        'search' => $filters['search'] ?? '',
        'sort' => $filters['sort'] ?? 'voucher_date',
        'direction' => $filters['direction'] ?? 'desc',
        'per_page' => $perPage ?? 25,
    ];
    foreach ($overrides as $k => $v) {
        $q[$k] = $v;
    }
    return http_build_query(array_filter($q, static fn($v) => $v !== '' && $v !== null));
};

$sortUrl = static function (string $col) use ($baseRoute, $currentSort, $currentDir, $buildQuery): string {
    $nextDir = ($currentSort === $col && $currentDir === 'asc') ? 'desc' : 'asc';
    return url($baseRoute . '?' . $buildQuery(['sort' => $col, 'direction' => $nextDir, 'page' => 1]));
};

$sortIcon = static function (string $col) use ($currentSort, $currentDir): string {
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted opacity-50 ms-1 small"></i>';
    }
    return $currentDir === 'asc'
        ? '<i class="bi bi-sort-up text-primary ms-1"></i>'
        : '<i class="bi bi-sort-down text-primary ms-1"></i>';
};
?>

<style>
.outstanding-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}
.outstanding-kpi-card.clickable {
    cursor: pointer;
}
.outstanding-kpi-card.clickable:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
}
.outstanding-kpi-card.active-card {
    border-color: #0d6efd;
    box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.2);
}
.outstanding-kpi-card .kpi-label {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.4px;
    color: #64748b;
}
.outstanding-kpi-card .kpi-value {
    font-size: 18px;
    font-weight: 700;
    line-height: 1.25;
}
.outstanding-table thead th {
    background: #f8fafc;
    border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}
.outstanding-table th a {
    color: inherit;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}
.outstanding-table th a:hover {
    color: #0d6efd;
}
.print-only-header { display: none; }
@media print {
    .no-print, .d-print-none, .app-sidebar, .navbar, .btn { display: none !important; }
    .print-only-header { display: block !important; margin-bottom: 16px; }
    .app-content { margin: 0 !important; padding: 0 !important; }
}
</style>

<!-- Print Header -->
<div class="print-only-header text-center pb-2 border-bottom">
    <h4 class="fw-bold mb-0"><?= e($companyName) ?></h4>
    <div class="fw-semibold text-secondary"><?= $isReceivable ? 'Outstanding Report — Amount Receivable' : 'Outstanding Report — Amount Payable' ?></div>
    <div class="small text-muted">
        Period: <?= !empty($filters['from_date']) ? formatDate($filters['from_date']) : 'All' ?> to <?= !empty($filters['to_date']) ? formatDate($filters['to_date']) : 'Present' ?>
        | Printed on <?= date('d-m-Y h:i A') ?>
    </div>
</div>

<!-- Page Title & Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi <?= $isReceivable ? 'bi-arrow-down-left-circle text-success' : 'bi-arrow-up-right-circle text-danger' ?> me-2"></i>
            <?= $isReceivable ? 'Amount Receivable' : 'Amount Payable' ?>
            <span class="badge bg-light text-secondary border fs-6 fw-normal ms-1">Outstanding Report</span>
        </h4>
        <p class="text-muted small mb-0">
            <?= $isReceivable
                ? 'Unpaid and partially paid Sales Vouchers with pending customer balances'
                : 'Unpaid and partially paid Purchase Vouchers with pending supplier balances' ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('reports.view_sales') && can('reports.view_purchases')): ?>
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?= url('/reports/outstanding/receivable') ?>" class="btn <?= $isReceivable ? 'btn-primary fw-semibold' : 'btn-outline-primary' ?>">
                <i class="bi bi-arrow-down-left-circle me-1"></i> Receivable
            </a>
            <a href="<?= url('/reports/outstanding/payable') ?>" class="btn <?= !$isReceivable ? 'btn-primary fw-semibold' : 'btn-outline-primary' ?>">
                <i class="bi bi-arrow-up-right-circle me-1"></i> Payable
            </a>
        </div>
        <?php endif; ?>
        <?php if (!empty($canExport)): ?>
        <a href="<?= url($exportRoute . '?' . $buildQuery()) ?>" class="btn btn-sm btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print
        </button>
    </div>
</div>

<!-- Summary KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <a href="<?= url($baseRoute . '?' . $buildQuery(['payment_status' => 'all', 'page' => 1])) ?>" class="text-decoration-none text-reset d-block">
            <div class="outstanding-kpi-card clickable p-3 h-100 <?= ($filters['payment_status'] ?? 'all') === 'all' ? 'active-card' : '' ?>">
                <div class="kpi-label">Total Outstanding <?= $isReceivable ? 'Receivable' : 'Payable' ?></div>
                <div class="kpi-value <?= $accentClass ?> mt-1"><?= formatCurrency($summary['total_outstanding']) ?></div>
                <div class="small text-muted mt-1">
                    <?= (int)$summary['total_vouchers'] ?> voucher(s) &bull; <?= (int)$summary['total_parties'] ?> <?= strtolower($partyLabel) ?>(s)
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <div class="outstanding-kpi-card p-3 h-100">
            <div class="kpi-label">Voucher Value / Paid</div>
            <div class="kpi-value text-dark mt-1"><?= formatCurrency($summary['total_voucher_amount']) ?></div>
            <div class="small text-muted mt-1">
                Paid: <strong class="text-success"><?= formatCurrency($summary['total_paid_amount']) ?></strong>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= url($baseRoute . '?' . $buildQuery(['payment_status' => 'unpaid', 'page' => 1])) ?>" class="text-decoration-none text-reset d-block">
            <div class="outstanding-kpi-card clickable p-3 h-100 <?= ($filters['payment_status'] ?? '') === 'unpaid' ? 'active-card' : '' ?>">
                <div class="kpi-label">Unpaid Vouchers</div>
                <div class="kpi-value text-danger mt-1"><?= formatCurrency($summary['unpaid_amount']) ?></div>
                <div class="small text-muted mt-1"><?= (int)$summary['unpaid_count'] ?> unpaid voucher(s)</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= url($baseRoute . '?' . $buildQuery(['payment_status' => 'partial', 'page' => 1])) ?>" class="text-decoration-none text-reset d-block">
            <div class="outstanding-kpi-card clickable p-3 h-100 <?= ($filters['payment_status'] ?? '') === 'partial' ? 'active-card' : '' ?>">
                <div class="kpi-label">Partially Paid</div>
                <div class="kpi-value text-warning mt-1"><?= formatCurrency($summary['partial_amount']) ?></div>
                <div class="small text-muted mt-1">
                    <?= (int)$summary['partial_count'] ?> partial
                    <?php if ((int)$summary['overdue_count'] > 0): ?>
                        &bull; <span class="text-danger fw-semibold"><?= (int)$summary['overdue_count'] ?> overdue</span>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Filters Card -->
<div class="card-custom mb-3 no-print">
    <div class="card-body p-3">
        <form action="<?= url($baseRoute) ?>" method="GET" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Period</label>
                <select name="date_preset" class="form-select form-select-sm" onchange="if(this.value){this.form.submit();}">
                    <?php $dp = $filters['date_preset'] ?? ''; ?>
                    <option value="">Custom / All</option>
                    <option value="today" <?= $dp === 'today' ? 'selected' : '' ?>>Today</option>
                    <option value="this_week" <?= $dp === 'this_week' ? 'selected' : '' ?>>This Week</option>
                    <option value="this_month" <?= $dp === 'this_month' ? 'selected' : '' ?>>This Month</option>
                    <option value="prev_month" <?= $dp === 'prev_month' ? 'selected' : '' ?>>Last Month</option>
                    <option value="current_fy" <?= $dp === 'current_fy' ? 'selected' : '' ?>>Current FY</option>
                    <option value="all_time" <?= $dp === 'all_time' ? 'selected' : '' ?>>All Time</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filters['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filters['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1"><?= $partyLabel ?></label>
                <select name="<?= $partyParam ?>" class="form-select form-select-sm">
                    <option value="">All <?= $partyLabel ?>s</option>
                    <?php foreach ($parties as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= ((int)($filters['party_id'] ?? 0) === (int)$p['id']) ? 'selected' : '' ?>>
                            <?= e($p['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Payment Status</label>
                <select name="payment_status" class="form-select form-select-sm">
                    <?php $ps = $filters['payment_status'] ?? 'all'; ?>
                    <option value="all" <?= $ps === 'all' ? 'selected' : '' ?>>Unpaid &amp; Partial</option>
                    <option value="unpaid" <?= $ps === 'unpaid' ? 'selected' : '' ?>>Unpaid Only</option>
                    <option value="partial" <?= $ps === 'partial' ? 'selected' : '' ?>>Partially Paid Only</option>
                    <option value="overdue" <?= $ps === 'overdue' ? 'selected' : '' ?>>Overdue Only</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Voucher #, party, phone..." value="<?= e($filters['search'] ?? '') ?>">
            </div>
            <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                <a href="<?= url($baseRoute) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                    <i class="bi bi-funnel me-1"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Outstanding Table -->
<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 outstanding-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:45px;">#</th>
                        <th><a href="<?= e($sortUrl('voucher_number')) ?>">Voucher # <?= $sortIcon('voucher_number') ?></a></th>
                        <th><a href="<?= e($sortUrl('voucher_date')) ?>">Date <?= $sortIcon('voucher_date') ?></a></th>
                        <th><a href="<?= e($sortUrl('due_date')) ?>">Due Date <?= $sortIcon('due_date') ?></a></th>
                        <th><a href="<?= e($sortUrl('party_name')) ?>"><?= $partyLabel ?> Name <?= $sortIcon('party_name') ?></a></th>
                        <th class="text-end"><a href="<?= e($sortUrl('voucher_amount')) ?>">Voucher Amount <?= $sortIcon('voucher_amount') ?></a></th>
                        <th class="text-end"><a href="<?= e($sortUrl('paid_amount')) ?>">Paid Amount <?= $sortIcon('paid_amount') ?></a></th>
                        <th class="text-end"><a href="<?= e($sortUrl('outstanding_amount')) ?>">Outstanding Amount <?= $sortIcon('outstanding_amount') ?></a></th>
                        <th class="text-center"><a href="<?= e($sortUrl('payment_status')) ?>">Payment Status <?= $sortIcon('payment_status') ?></a></th>
                        <th class="text-center no-print" style="width:90px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $pageVoucherTotal = 0.0;
                    $pagePaidTotal = 0.0;
                    $pageOutstandingTotal = 0.0;
                    $slStart = (($currentPage - 1) * $perPage) + 1;
                    ?>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="bi bi-check-circle text-success fs-3 d-block mb-2"></i>
                                No unpaid or partially paid <?= $isReceivable ? 'Sales' : 'Purchase' ?> vouchers found for the selected filters.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $i => $r):
                            $vAmt = (float)$r['voucher_amount'];
                            $pAmt = (float)$r['paid_amount'];
                            $oAmt = (float)$r['outstanding_amount'];
                            $pageVoucherTotal += $vAmt;
                            $pagePaidTotal += $pAmt;
                            $pageOutstandingTotal += $oAmt;
                            $isPartial = ($r['payment_status'] === 'partial');
                            $overdueDays = (int)($r['overdue_days'] ?? 0);
                        ?>
                            <tr>
                                <td class="text-center text-muted small"><?= $slStart + $i ?></td>
                                <td>
                                    <a href="<?= url($voucherViewPrefix . (int)$r['id']) ?>" class="fw-bold text-decoration-none">
                                        <?= e($r['voucher_number']) ?>
                                    </a>
                                    <?php if (!$isReceivable && !empty($r['reference_no'])): ?>
                                        <div class="text-muted" style="font-size:11px;">Sup Inv: <?= e($r['reference_no']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= formatDate($r['voucher_date']) ?></td>
                                <td class="text-nowrap">
                                    <?php if (!empty($r['due_date'])): ?>
                                        <?= formatDate($r['due_date']) ?>
                                        <?php if ($overdueDays > 0): ?>
                                            <span class="badge bg-danger-subtle text-danger ms-1" style="font-size:10px;"><?= $overdueDays ?>d overdue</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($r['party_name']) ?></div>
                                    <?php if (!empty($r['party_mobile'])): ?>
                                        <div class="text-muted" style="font-size:11px;"><i class="bi bi-telephone me-1"></i><?= e($r['party_mobile']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= formatCurrency($vAmt, false) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($pAmt, false) ?></td>
                                <td class="text-end fw-bold <?= $accentClass ?>"><?= formatCurrency($oAmt, false) ?></td>
                                <td class="text-center">
                                    <?php if ($isPartial): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partially Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Unpaid</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center no-print">
                                    <a href="<?= url($voucherViewPrefix . (int)$r['id']) ?>" class="btn btn-xs btn-outline-primary py-0 px-2" title="View Voucher">
                                        <i class="bi bi-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                <tfoot>
                    <?php if ($totalPages > 1): ?>
                    <tr class="table-light fw-semibold">
                        <td colspan="5" class="text-end">Page Sub-Total:</td>
                        <td class="text-end"><?= formatCurrency($pageVoucherTotal, false) ?></td>
                        <td class="text-end text-success"><?= formatCurrency($pagePaidTotal, false) ?></td>
                        <td class="text-end <?= $accentClass ?>"><?= formatCurrency($pageOutstandingTotal, false) ?></td>
                        <td colspan="2"></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="table-dark fw-bold">
                        <td colspan="5" class="text-end text-white">Grand Total (All <?= (int)$summary['total_vouchers'] ?> Outstanding Vouchers):</td>
                        <td class="text-end text-white"><?= formatCurrency($summary['total_voucher_amount']) ?></td>
                        <td class="text-end text-success"><?= formatCurrency($summary['total_paid_amount']) ?></td>
                        <td class="text-end text-warning fs-6"><?= formatCurrency($summary['total_outstanding']) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 no-print">
        <div class="small text-muted">
            Showing <?= $slStart ?>–<?= min($totalRecords, $slStart + count($rows) - 1) ?> of <strong><?= (int)$totalRecords ?></strong> outstanding vouchers
        </div>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url($baseRoute . '?' . $buildQuery(['page' => max(1, $currentPage - 1)])) ?>">Prev</a>
                </li>
                <?php
                $startP = max(1, $currentPage - 2);
                $endP = min($totalPages, $currentPage + 2);
                for ($p = $startP; $p <= $endP; $p++):
                ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= url($baseRoute . '?' . $buildQuery(['page' => $p])) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= url($baseRoute . '?' . $buildQuery(['page' => min($totalPages, $currentPage + 1)])) ?>">Next</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>
