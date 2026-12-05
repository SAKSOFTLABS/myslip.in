<?php
$reportTitle = 'Day Book';
$reportIcon = 'bi-calendar2-week';
$reportPeriod = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
$reportBasePath = '/reports/accounts/day-book';
$pdfOrientation = 'landscape';
$pdfFilename = 'day_book_' . date('Ymd') . '.pdf';
require __DIR__ . '/_report_header.php';

$nextDir = ($data['sort_dir'] === 'asc') ? 'desc' : 'asc';
$voucherTypes = [
    'all' => 'All Voucher Types',
    'sale' => 'Sales',
    'purchase' => 'Purchase',
    'sales_return' => 'Sales Return',
    'purchase_return' => 'Purchase Return',
    'receipt' => 'Receipt',
    'payment' => 'Payment',
    'journal' => 'Journal Entry',
    'opening' => 'Opening',
];
$diff = round(abs($data['total_debit'] - $data['total_credit']), 2);
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/day-book') ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($data['from_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($data['to_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Voucher Type</label>
                <select name="voucher_type" class="form-select form-select-sm">
                    <?php foreach ($voucherTypes as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= $data['voucher_type'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Account</label>
                <select name="account_id" class="form-select form-select-sm">
                    <option value="0">All Accounts</option>
                    <?php foreach ($data['accounts'] as $acc): ?>
                        <option value="<?= (int)$acc['id'] ?>" <?= (int)$data['account_id'] === (int)$acc['id'] ? 'selected' : '' ?>>
                            <?= e($acc['account_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-8 col-md-2">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Voucher #, narration..." value="<?= e($data['search']) ?>">
            </div>
            <div class="col-4 col-md-1">
                <label class="form-label small fw-semibold mb-1">Rows</label>
                <select name="per_page" class="form-select form-select-sm">
                    <?php foreach ([25, 50, 100, 250] as $pp): ?>
                        <option value="<?= $pp ?>" <?= (int)$data['per_page'] === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-1 d-grid">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Apply</button>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-primary">
                <div class="acct-kpi-label">Total Vouchers</div>
                <div class="acct-kpi-value text-primary"><?= number_format($data['total_vouchers']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-secondary">
                <div class="acct-kpi-label">Ledger Postings</div>
                <div class="acct-kpi-value text-dark"><?= number_format($data['total_rows']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-success">
                <div class="acct-kpi-label">Overall Debit Total</div>
                <div class="acct-kpi-value text-success"><?= formatCurrency($data['total_debit']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-danger">
                <div class="acct-kpi-label">Overall Credit Total</div>
                <div class="acct-kpi-value text-danger"><?= formatCurrency($data['total_credit']) ?></div>
            </div>
        </div>
    </div>

    <!-- Day Book Grouped Table -->
    <div class="card-custom overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold"><i class="bi bi-journal-text me-2 text-primary"></i>Date-Wise Transaction Register</span>
            <div class="d-flex align-items-center gap-2 no-print">
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllDayBookGroups(true)">Expand All</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllDayBookGroups(false)">Collapse All</button>
            </div>
        </div>
        <div class="acct-table-scroll">
            <table class="table table-hover acct-report-table">
                <thead>
                    <tr>
                        <th>
                            <a href="<?= e(acctBuildUrl('/reports/accounts/day-book', ['direction' => $nextDir, 'page' => 1])) ?>" class="text-decoration-none text-dark">
                                Date <i class="bi bi-arrow-<?= $data['sort_dir'] === 'asc' ? 'up' : 'down' ?> text-primary"></i>
                            </a>
                        </th>
                        <th>Voucher #</th>
                        <th>Type</th>
                        <th>Particulars (Account)</th>
                        <th>Narration</th>
                        <th class="acct-num">Debit</th>
                        <th class="acct-num">Credit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($data['grouped_by_date'])): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="bi bi-calendar-x fs-4 d-block mb-1 opacity-50"></i>
                                No financial transactions recorded in this date range.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $groupIndex = 0; foreach ($data['grouped_by_date'] as $dt => $dayGroup): $groupIndex++; ?>
                            <tr class="acct-group-header fw-bold" data-day-group="<?= $groupIndex ?>" onclick="toggleDayBookGroup(this, <?= $groupIndex ?>)">
                                <td colspan="5">
                                    <i class="bi bi-chevron-down acct-group-chevron me-2 text-primary"></i>
                                    <span><?= e(formatDate($dt)) ?></span>
                                    <span class="badge bg-white text-secondary border ms-2 fw-normal"><?= count($dayGroup['entries']) ?> entries</span>
                                </td>
                                <td class="acct-num text-success"><?= formatCurrency($dayGroup['daily_debit']) ?></td>
                                <td class="acct-num text-danger"><?= formatCurrency($dayGroup['daily_credit']) ?></td>
                            </tr>
                            <?php foreach ($dayGroup['entries'] as $row): ?>
                                <tr class="acct-clickable-row daybook-child-<?= $groupIndex ?>" onclick="window.location.href='<?= e($row['voucher_url']) ?>'" title="Open <?= e($row['voucher_type_label']) ?> voucher">
                                    <td class="text-nowrap ps-4 text-muted small"><?= e(formatDate($row['voucher_date'])) ?></td>
                                    <td class="text-nowrap">
                                        <a href="<?= e($row['voucher_url']) ?>" class="fw-semibold text-primary text-decoration-none" onclick="event.stopPropagation();">
                                            <?= e($row['voucher_number']) ?>
                                        </a>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge <?= acctVoucherBadgeClass($row['voucher_type']) ?>"><?= e($row['voucher_type_label']) ?></span>
                                    </td>
                                    <td>
                                        <a href="<?= e(url('/reports/accounts/ledger?account_id=' . (int)$row['account_id'] . '&from_date=' . urlencode($data['from_date']) . '&to_date=' . urlencode($data['to_date']))) ?>"
                                           class="acct-account-link" onclick="event.stopPropagation();" title="View account ledger">
                                            <?= e($row['account_name']) ?>
                                        </a>
                                        <span class="text-muted small ms-1">(<?= e($row['group_name']) ?>)</span>
                                    </td>
                                    <td class="text-muted small"><?= e($row['narration'] ?: '—') ?></td>
                                    <td class="acct-num text-success fw-semibold"><?= (float)$row['debit'] > 0 ? formatCurrency($row['debit']) : '—' ?></td>
                                    <td class="acct-num text-danger fw-semibold"><?= (float)$row['credit'] > 0 ? formatCurrency($row['credit']) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5" class="text-end">
                            Overall Totals
                            <?php if ((int)$data['account_id'] === 0 && $data['search'] === ''): ?>
                                <?php if ($diff < 0.01): ?>
                                    <span class="badge bg-success-subtle text-success ms-2">Dr = Cr Balanced</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis ms-2">Diff: <?= formatCurrency($diff) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="acct-num text-success"><?= formatCurrency($data['total_debit']) ?></td>
                        <td class="acct-num text-danger"><?= formatCurrency($data['total_credit']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php acctRenderPagination('/reports/accounts/day-book', $data['page'], $data['total_pages'], $data['total_rows'], $data['per_page']); ?>
    </div>
</div>

<script>
function toggleDayBookGroup(headerRow, groupId) {
    const collapsed = headerRow.classList.toggle('collapsed');
    document.querySelectorAll('.daybook-child-' + groupId).forEach(function(tr) {
        tr.style.display = collapsed ? 'none' : '';
    });
}
function toggleAllDayBookGroups(expand) {
    document.querySelectorAll('.acct-group-header[data-day-group]').forEach(function(hdr) {
        const gid = hdr.getAttribute('data-day-group');
        hdr.classList.toggle('collapsed', !expand);
        document.querySelectorAll('.daybook-child-' + gid).forEach(function(tr) {
            tr.style.display = expand ? '' : 'none';
        });
    });
}
</script>
