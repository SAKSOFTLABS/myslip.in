<?php
$reportTitle = 'Trial Balance';
$reportIcon = 'bi-scale';
$reportPeriod = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
$reportBasePath = '/reports/accounts/trial-balance';
$pdfOrientation = 'landscape';
$pdfFilename = 'trial_balance_' . date('Ymd') . '.pdf';
require __DIR__ . '/_report_header.php';

$t = $data['totals'];
$ledgerLink = static function (int $accountId) use ($data): string {
    return url('/reports/accounts/ledger?account_id=' . $accountId . '&from_date=' . urlencode($data['from_date']) . '&to_date=' . urlencode($data['to_date']));
};
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/trial-balance') ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Financial Year</label>
                <select name="financial_year_id" class="form-select form-select-sm" onchange="applyTbFy(this)">
                    <?php foreach ($data['financial_years'] as $fy): ?>
                        <option value="<?= (int)$fy['id'] ?>"
                                data-start="<?= e($fy['start_date']) ?>"
                                data-end="<?= e($fy['end_date']) ?>"
                                <?= (int)$data['financial_year_id'] === (int)$fy['id'] ? 'selected' : '' ?>>
                            <?= e($fy['fy_name'] ?? $fy['name'] ?? ($fy['start_date'] . ' - ' . $fy['end_date'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" id="tbFromDate" class="form-control form-control-sm" value="<?= e($data['from_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">As on / To Date</label>
                <input type="date" name="as_on_date" id="tbToDate" class="form-control form-control-sm" value="<?= e($data['to_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Account Group</label>
                <select name="group_id" class="form-select form-select-sm">
                    <option value="0">All Groups</option>
                    <?php foreach ($data['groups_list'] as $g): ?>
                        <option value="<?= (int)$g['id'] ?>" <?= (int)$data['group_id'] === (int)$g['id'] ? 'selected' : '' ?>>
                            <?= e($g['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-7 col-md-2">
                <label class="form-label small fw-semibold mb-1">Search Account</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Account or group..." value="<?= e($data['search']) ?>">
            </div>
            <div class="col-5 col-md-2 d-flex align-items-center justify-content-between gap-2">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" name="show_zero" value="1" id="tbShowZero" <?= $data['show_zero'] ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="tbShowZero">Zero Bal</label>
                </div>
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel"></i></button>
            </div>
        </form>
    </div>

    <!-- Balance Verification Banner -->
    <?php if ((int)$data['group_id'] === 0 && $data['search'] === ''): ?>
        <?php if ($data['is_balanced']): ?>
            <div class="alert alert-success d-flex align-items-center justify-content-between py-2 px-3 mb-3">
                <div class="d-flex align-items-center gap-2 small fw-semibold">
                    <i class="bi bi-check-circle-fill fs-5"></i>
                    <span>Trial Balance Tallied — Total Closing Debit equals Total Closing Credit (Difference: ₹ 0.00).</span>
                </div>
                <span class="badge bg-success">Balanced</span>
            </div>
        <?php else: ?>
            <div class="alert alert-danger d-flex align-items-center justify-content-between py-2 px-3 mb-3">
                <div class="d-flex align-items-center gap-2 small fw-semibold">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <span>Trial Balance Mismatch Detected — Closing Debit vs Credit Difference: <strong><?= formatCurrency($data['difference']) ?></strong>. Check Opening Balances in Chart of Accounts.</span>
                </div>
                <span class="badge bg-danger">Diff: <?= formatCurrency($data['difference']) ?></span>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Trial Balance Table -->
    <div class="card-custom overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold"><i class="bi bi-table me-2 text-primary"></i>Group-Wise Trial Balance (<?= count($data['flat_rows']) ?> Accounts)</span>
            <div class="d-flex align-items-center gap-2 no-print">
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllTbGroups(true)">Expand All</button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllTbGroups(false)">Collapse All</button>
            </div>
        </div>
        <div class="acct-table-scroll">
            <table class="table table-hover acct-report-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="align-middle">Account Head / Group</th>
                        <th colspan="2" class="text-center border-start">Opening Balance</th>
                        <th colspan="2" class="text-center border-start">Period Transactions</th>
                        <th colspan="2" class="text-center border-start">Closing Balance</th>
                    </tr>
                    <tr>
                        <th class="acct-num border-start">Debit</th>
                        <th class="acct-num">Credit</th>
                        <th class="acct-num border-start">Debit</th>
                        <th class="acct-num">Credit</th>
                        <th class="acct-num border-start">Debit</th>
                        <th class="acct-num">Credit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($data['grouped'])): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-4 d-block mb-1 opacity-50"></i>
                                No accounts with balances or transactions found for this period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($data['grouped'] as $grp): $gid = (int)$grp['group_id']; ?>
                            <tr class="acct-group-header fw-bold" data-tb-group="<?= $gid ?>" onclick="toggleTbGroup(this, <?= $gid ?>)">
                                <td>
                                    <i class="bi bi-chevron-down acct-group-chevron me-2 text-primary"></i>
                                    <span><?= e($grp['group_name']) ?></span>
                                    <span class="badge bg-white text-secondary border ms-1 fw-normal text-capitalize"><?= e($grp['category']) ?></span>
                                </td>
                                <td class="acct-num border-start"><?= $grp['opening_debit'] > 0 ? formatCurrency($grp['opening_debit']) : '—' ?></td>
                                <td class="acct-num"><?= $grp['opening_credit'] > 0 ? formatCurrency($grp['opening_credit']) : '—' ?></td>
                                <td class="acct-num border-start text-success"><?= $grp['period_debit'] > 0 ? formatCurrency($grp['period_debit']) : '—' ?></td>
                                <td class="acct-num text-danger"><?= $grp['period_credit'] > 0 ? formatCurrency($grp['period_credit']) : '—' ?></td>
                                <td class="acct-num border-start text-primary"><?= $grp['closing_debit'] > 0 ? formatCurrency($grp['closing_debit']) : '—' ?></td>
                                <td class="acct-num text-primary"><?= $grp['closing_credit'] > 0 ? formatCurrency($grp['closing_credit']) : '—' ?></td>
                            </tr>
                            <?php foreach ($grp['accounts'] as $acc): ?>
                                <tr class="acct-clickable-row tb-child-<?= $gid ?>" onclick="window.location.href='<?= e($ledgerLink($acc['account_id'])) ?>'" title="View ledger for <?= e($acc['account_name']) ?>">
                                    <td class="ps-4">
                                        <a href="<?= e($ledgerLink($acc['account_id'])) ?>" class="acct-account-link" onclick="event.stopPropagation();">
                                            <?= e($acc['account_name']) ?>
                                        </a>
                                    </td>
                                    <td class="acct-num border-start text-muted"><?= $acc['opening_debit'] > 0 ? formatCurrency($acc['opening_debit']) : '—' ?></td>
                                    <td class="acct-num text-muted"><?= $acc['opening_credit'] > 0 ? formatCurrency($acc['opening_credit']) : '—' ?></td>
                                    <td class="acct-num border-start"><?= $acc['period_debit'] > 0 ? formatCurrency($acc['period_debit']) : '—' ?></td>
                                    <td class="acct-num"><?= $acc['period_credit'] > 0 ? formatCurrency($acc['period_credit']) : '—' ?></td>
                                    <td class="acct-num border-start fw-semibold"><?= $acc['closing_debit'] > 0 ? formatCurrency($acc['closing_debit']) : '—' ?></td>
                                    <td class="acct-num fw-semibold"><?= $acc['closing_credit'] > 0 ? formatCurrency($acc['closing_credit']) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="text-end">GRAND TOTAL</td>
                        <td class="acct-num border-start"><?= formatCurrency($t['opening_debit']) ?></td>
                        <td class="acct-num"><?= formatCurrency($t['opening_credit']) ?></td>
                        <td class="acct-num border-start text-success"><?= formatCurrency($t['period_debit']) ?></td>
                        <td class="acct-num text-danger"><?= formatCurrency($t['period_credit']) ?></td>
                        <td class="acct-num border-start text-primary"><?= formatCurrency($t['closing_debit']) ?></td>
                        <td class="acct-num text-primary"><?= formatCurrency($t['closing_credit']) ?></td>
                    </tr>
                    <?php if (!$data['is_balanced'] && (int)$data['group_id'] === 0 && $data['search'] === ''): ?>
                        <tr class="table-danger">
                            <td colspan="5" class="text-end text-danger fw-bold">DIFFERENCE IN TRIAL BALANCE</td>
                            <td colspan="2" class="acct-num text-danger fw-bold"><?= formatCurrency($data['difference']) ?></td>
                        </tr>
                    <?php endif; ?>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<script>
function toggleTbGroup(headerRow, gid) {
    const collapsed = headerRow.classList.toggle('collapsed');
    document.querySelectorAll('.tb-child-' + gid).forEach(function(tr) {
        tr.style.display = collapsed ? 'none' : '';
    });
}
function toggleAllTbGroups(expand) {
    document.querySelectorAll('.acct-group-header[data-tb-group]').forEach(function(hdr) {
        const gid = hdr.getAttribute('data-tb-group');
        hdr.classList.toggle('collapsed', !expand);
        document.querySelectorAll('.tb-child-' + gid).forEach(function(tr) {
            tr.style.display = expand ? '' : 'none';
        });
    });
}
function applyTbFy(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt) return;
    acctSetDateInput('tbFromDate', opt.getAttribute('data-start'));
    acctSetDateInput('tbToDate', opt.getAttribute('data-end'));
}
</script>
