<?php
$isReceivable = ($mode ?? 'receivable') === 'receivable';
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$baseRoute = $isReceivable ? '/reports/outstanding/receivable' : '/reports/outstanding/payable';
$exportRoute = $baseRoute . '/export';
$partyDetailPrefix = $baseRoute . '/party/';
$partyLabel = $isReceivable ? 'Customer' : 'Supplier';
$currentSort = $filters['sort'] ?? 'total_outstanding';
$currentDir = $filters['direction'] ?? 'desc';
$accentClass = $isReceivable ? 'text-success' : 'text-danger';

$buildQuery = static function (array $overrides = []) use ($filters, $perPage): string {
    $q = [
        'date_preset' => $filters['date_preset'] ?? '',
        'from_date' => $filters['from_date'] ?? '',
        'to_date' => $filters['to_date'] ?? '',
        'search' => $filters['search'] ?? '',
        'sort' => $filters['sort'] ?? 'total_outstanding',
        'direction' => $filters['direction'] ?? 'desc',
        'per_page' => $perPage ?? 25,
    ];
    foreach ($overrides as $k => $v) {
        $q[$k] = $v;
    }
    return http_build_query(array_filter($q, static fn($v) => $v !== '' && $v !== null));
};

$dateOnlyQuery = http_build_query(array_filter([
    'date_preset' => $filters['date_preset'] ?? '',
    'from_date' => $filters['from_date'] ?? '',
    'to_date' => $filters['to_date'] ?? '',
], static fn($v) => $v !== '' && $v !== null));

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
.outstanding-table thead th {
    background: #f8fafc;
    border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #475569;
    padding: 12px 16px;
}
.outstanding-table tbody td {
    padding: 12px 16px;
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
.party-drilldown-link {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 3px;
    text-decoration-color: rgba(13, 110, 253, 0.35);
    transition: color 0.15s ease, text-decoration-color 0.15s ease;
}
.party-drilldown-link:hover {
    color: #0a58ca;
    text-decoration-color: #0a58ca;
}
.print-only-header { display: none; }
@media print {
    .no-print, .d-print-none, .app-sidebar, .navbar, .btn { display: none !important; }
    .print-only-header { display: block !important; margin-bottom: 16px; }
    .app-content { margin: 0 !important; padding: 0 !important; }
    .party-drilldown-link { color: #000 !important; text-decoration: none !important; }
}
</style>

<!-- Print Header -->
<div class="print-only-header text-center pb-2 border-bottom">
    <h4 class="fw-bold mb-0"><?= e($companyName) ?></h4>
    <div class="fw-semibold text-secondary"><?= $isReceivable ? 'Outstanding Report — Amount Receivable (Customer-wise Summary)' : 'Outstanding Report — Amount Payable (Supplier-wise Summary)' ?></div>
    <div class="small text-muted">
        Period: <?= !empty($filters['from_date']) ? formatDate($filters['from_date']) : 'All Time' ?>
        <?= !empty($filters['to_date']) ? ' to ' . formatDate($filters['to_date']) : (!empty($filters['from_date']) ? ' to Present' : '') ?>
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
                ? 'Customer-wise outstanding summary — click any customer name to view detailed invoices and receipts'
                : 'Supplier-wise outstanding summary — click any supplier name to view detailed purchase bills and payments' ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (can('reports.view_sales') && can('reports.view_purchases')): ?>
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?= url('/reports/outstanding/receivable' . ($dateOnlyQuery !== '' ? '?' . $dateOnlyQuery : '')) ?>" class="btn <?= $isReceivable ? 'btn-primary fw-semibold' : 'btn-outline-primary' ?>">
                <i class="bi bi-arrow-down-left-circle me-1"></i> Receivable
            </a>
            <a href="<?= url('/reports/outstanding/payable' . ($dateOnlyQuery !== '' ? '?' . $dateOnlyQuery : '')) ?>" class="btn <?= !$isReceivable ? 'btn-primary fw-semibold' : 'btn-outline-primary' ?>">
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

<!-- Dashboard-style Summary KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Total Outstanding <?= $isReceivable ? 'Receivable' : 'Payable' ?></div>
                <div class="stat-value <?= $accentClass ?>"><?= formatCurrency($summary['total_outstanding']) ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?= (int)$summary['total_parties'] ?> <?= strtolower($partyLabel) ?>(s) with balance due
                </div>
            </div>
            <div class="stat-icon <?= $isReceivable ? 'success' : 'danger' ?>">
                <i class="bi <?= $isReceivable ? 'bi-cash-coin' : 'bi-credit-card-2-back' ?>"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label"><?= $partyLabel ?>s with Dues</div>
                <div class="stat-value text-primary"><?= (int)$summary['total_parties'] ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?= (int)$summary['open_vouchers'] ?> open voucher(s) pending
                </div>
            </div>
            <div class="stat-icon primary">
                <i class="bi bi-people-fill"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Period Billed / Settled</div>
                <div class="stat-value text-dark"><?= formatCurrency($summary['total_billed']) ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    Paid: <strong class="text-success"><?= formatCurrency($summary['total_paid']) ?></strong>
                </div>
            </div>
            <div class="stat-icon info">
                <i class="bi bi-receipt-cutoff"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Overdue Balance</div>
                <div class="stat-value <?= (float)$summary['overdue_amount'] > 0 ? 'text-warning' : 'text-success' ?>">
                    <?= formatCurrency($summary['overdue_amount']) ?>
                </div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?= (int)$summary['unpaid_count'] ?> unpaid &bull; <?= (int)$summary['partial_count'] ?> partial
                    <?php if ((int)$summary['overdue_count'] > 0): ?>
                        &bull; <span class="text-danger fw-semibold"><?= (int)$summary['overdue_count'] ?> overdue</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="stat-icon warning">
                <i class="bi bi-clock-history"></i>
            </div>
        </div>
    </div>
</div>

<!-- Date & Search Filter Bar -->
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
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search <?= $partyLabel ?></label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search <?= strtolower($partyLabel) ?> name, mobile, GSTIN..." value="<?= e($filters['search'] ?? '') ?>">
            </div>
            <div class="col-md-3 d-flex justify-content-end gap-2">
                <a href="<?= url($baseRoute) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                    <i class="bi bi-funnel me-1"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Party-wise Outstanding Summary Table (3 Columns Only) -->
<div class="card-custom">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-bold">
            <i class="bi bi-list-check text-primary me-1"></i>
            <?= $isReceivable ? 'Customer-wise Outstanding Summary' : 'Supplier-wise Outstanding Summary' ?>
        </span>
        <?php if (!empty($filters['from_date']) || !empty($filters['to_date'])): ?>
            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                <i class="bi bi-calendar-range me-1"></i>
                <?= !empty($filters['from_date']) ? formatDate($filters['from_date']) : 'Beginning' ?>
                to
                <?= !empty($filters['to_date']) ? formatDate($filters['to_date']) : 'Present' ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 outstanding-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 85px;">Sl. No.</th>
                        <th>
                            <a href="<?= e($sortUrl('party_name')) ?>">
                                <?= $partyLabel ?> Name <?= $sortIcon('party_name') ?>
                            </a>
                        </th>
                        <th class="text-end" style="width: 240px;">
                            <a href="<?= e($sortUrl('total_outstanding')) ?>" class="justify-content-end">
                                Total Outstanding Amount <?= $sortIcon('total_outstanding') ?>
                            </a>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $pageOutstandingTotal = 0.0;
                    $slStart = (($currentPage - 1) * $perPage) + 1;
                    ?>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="3" class="text-center py-5 text-muted">
                                <i class="bi bi-check-circle text-success fs-3 d-block mb-2"></i>
                                No <?= strtolower($partyLabel) ?>s with pending outstanding <?= $isReceivable ? 'receivable' : 'payable' ?> balances for the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $i => $r):
                            $outAmt = (float)$r['total_outstanding'];
                            $pageOutstandingTotal += $outAmt;
                            $detailUrl = url($partyDetailPrefix . (int)$r['party_id'] . ($dateOnlyQuery !== '' ? '?' . $dateOnlyQuery : ''));
                        ?>
                            <tr>
                                <td class="text-center text-muted fw-medium"><?= $slStart + $i ?></td>
                                <td>
                                    <a href="<?= e($detailUrl) ?>" class="party-drilldown-link" title="Click to view detailed <?= strtolower($partyLabel) ?> vouchers &amp; payments">
                                        <?= e($r['party_name']) ?>
                                    </a>
                                </td>
                                <td class="text-end fw-bold <?= $accentClass ?> fs-6">
                                    <?= formatCurrency($outAmt) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                <tfoot>
                    <?php if ($totalPages > 1): ?>
                    <tr class="table-light fw-semibold">
                        <td colspan="2" class="text-end">Page Sub-Total:</td>
                        <td class="text-end <?= $accentClass ?>"><?= formatCurrency($pageOutstandingTotal) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="table-dark fw-bold">
                        <td colspan="2" class="text-end text-white">
                            Total Outstanding <?= $isReceivable ? 'Receivable' : 'Payable' ?> (<?= (int)$summary['total_parties'] ?> <?= $partyLabel ?>(s)):
                        </td>
                        <td class="text-end text-warning fs-6"><?= formatCurrency($summary['total_outstanding']) ?></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 no-print">
        <div class="small text-muted">
            Showing <?= $slStart ?>–<?= min($totalRecords, $slStart + count($rows) - 1) ?> of <strong><?= (int)$totalRecords ?></strong> <?= strtolower($partyLabel) ?>(s) with outstanding balances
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
