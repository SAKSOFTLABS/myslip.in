<?php
$cur = $data['current'];
$prev = $data['previous'];
$reportTitle = 'Balance Sheet';
$reportIcon = 'bi-bank2';
$reportPeriod = 'As on ' . formatDate($data['as_on_date']);
$reportBasePath = '/reports/accounts/balance-sheet';
$pdfOrientation = 'landscape';
$pdfFilename = 'balance_sheet_' . date('Ymd') . '.pdf';
require __DIR__ . '/_report_header.php';

$prevGroupMap = [];
$prevAccMap = [];
if ($prev) {
    foreach (array_merge($prev['liabilities'], $prev['assets']) as $g) {
        $prevGroupMap[$g['group_id']] = $g['total'];
        foreach ($g['accounts'] as $a) {
            $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
            $prevAccMap[$key] = $a['amount'];
        }
    }
}

$accUrl = static function (array $item) use ($data): string {
    if (!empty($item['custom_url'])) {
        return $item['custom_url'];
    }
    return url('/reports/accounts/ledger?account_id=' . (int)$item['account_id'] . '&from_date=' . urlencode($data['fy_start']) . '&to_date=' . urlencode($data['as_on_date']));
};
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/balance-sheet') ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Financial Year</label>
                <select name="financial_year_id" class="form-select form-select-sm" onchange="applyBsFy(this)">
                    <?php foreach ($data['financial_years'] as $fy): ?>
                        <option value="<?= (int)$fy['id'] ?>"
                                data-end="<?= e($fy['end_date']) ?>"
                                <?= (int)$data['financial_year_id'] === (int)$fy['id'] ? 'selected' : '' ?>>
                            <?= e($fy['fy_name'] ?? $fy['name'] ?? ($fy['start_date'] . ' - ' . $fy['end_date'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">As on Date</label>
                <input type="date" name="as_on_date" id="bsAsOnDate" class="form-control form-control-sm" value="<?= e($data['as_on_date']) ?>">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Inventory Valuation</label>
                <select name="include_inventory" class="form-select form-select-sm">
                    <option value="1" <?= $data['include_inventory'] ? 'selected' : '' ?>>Include Closing Stock Valuation</option>
                    <option value="0" <?= !$data['include_inventory'] ? 'selected' : '' ?>>Ledger Balances Only</option>
                </select>
            </div>
            <div class="col-8 col-md-3">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" name="compare_prev" value="1" id="bsComparePrev" <?= $data['compare_prev'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="bsComparePrev">
                        Compare Previous Year (<?= e(formatDate($data['prev_as_on_date'])) ?>)
                    </label>
                </div>
            </div>
            <div class="col-4 col-md-2 d-grid">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Apply</button>
            </div>
        </form>
    </div>

    <!-- Balance Equation Verification Banner -->
    <?php if ($cur['is_balanced']): ?>
        <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between py-2 px-3 mb-3 gap-2">
            <div class="d-flex align-items-center gap-2 small fw-semibold">
                <i class="bi bi-check-circle-fill fs-5"></i>
                <span>Balance Sheet Tallied — Total Assets (<?= formatCurrency($cur['total_assets']) ?>) = Total Liabilities &amp; Equity (<?= formatCurrency($cur['total_liabilities_equity']) ?>).</span>
            </div>
            <span class="badge bg-success">Balanced</span>
        </div>
    <?php else: ?>
        <div class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between py-2 px-3 mb-3 gap-2">
            <div class="d-flex align-items-center gap-2 small fw-semibold">
                <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                <span>Balance Sheet Difference: <strong><?= formatCurrency($cur['difference']) ?></strong> (Assets: <?= formatCurrency($cur['total_assets']) ?> vs Liabilities &amp; Equity: <?= formatCurrency($cur['total_liabilities_equity']) ?>). Review opening balances in Chart of Accounts.</span>
            </div>
            <span class="badge bg-danger">Diff: <?= formatCurrency($cur['difference']) ?></span>
        </div>
    <?php endif; ?>

    <!-- Expand/Collapse Controls -->
    <div class="d-flex justify-content-between align-items-center mb-2 no-print">
        <span class="small text-muted"><i class="bi bi-cursor me-1"></i>Click any group header to collapse/expand, or click any account to view its Ledger.</span>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllBsGroups(true)">Expand All</button>
            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="toggleAllBsGroups(false)">Collapse All</button>
        </div>
    </div>

    <!-- Classic Two-Column Balance Sheet -->
    <div class="row g-3">
        <!-- LEFT COLUMN: LIABILITIES & EQUITY -->
        <div class="col-lg-6">
            <div class="card-custom h-100 d-flex flex-column overflow-hidden">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-danger"><i class="bi bi-shield-exclamation me-2"></i>Liabilities &amp; Owner's Equity</span>
                    <span class="badge bg-danger-subtle text-danger"><?= formatCurrency($cur['total_liabilities_equity']) ?></span>
                </div>
                <div class="table-responsive flex-grow-1">
                    <table class="table table-hover acct-report-table">
                        <thead>
                            <tr>
                                <th>Particulars</th>
                                <th class="acct-num">As on <?= e(formatDate($data['as_on_date'])) ?></th>
                                <?php if ($prev): ?>
                                    <th class="acct-num">As on <?= e(formatDate($data['prev_as_on_date'])) ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($cur['liabilities'])): ?>
                                <tr><td colspan="<?= $prev ? 3 : 2 ?>" class="text-center text-muted py-4">No liability or equity balances.</td></tr>
                            <?php else: ?>
                                <?php foreach ($cur['liabilities'] as $g): $gid = 'L' . $g['group_id']; ?>
                                    <tr class="acct-group-header fw-bold" data-bs-group="<?= e($gid) ?>" onclick="toggleBsGroup(this, '<?= e($gid) ?>')">
                                        <td>
                                            <i class="bi bi-chevron-down acct-group-chevron me-2 text-danger"></i>
                                            <?= e($g['group_name']) ?>
                                        </td>
                                        <td class="acct-num"><?= formatCurrency($g['total']) ?></td>
                                        <?php if ($prev): ?>
                                            <td class="acct-num text-muted"><?= formatCurrency($prevGroupMap[$g['group_id']] ?? 0) ?></td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php foreach ($g['accounts'] as $a):
                                        $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
                                        $href = $accUrl($a);
                                    ?>
                                        <tr class="acct-clickable-row bs-child-<?= e($gid) ?>" onclick="window.location.href='<?= e($href) ?>'">
                                            <td class="ps-4">
                                                <a href="<?= e($href) ?>" class="acct-account-link" onclick="event.stopPropagation();"><?= e($a['account_name']) ?></a>
                                            </td>
                                            <td class="acct-num <?= $a['amount'] < 0 ? 'text-danger' : '' ?>"><?= formatCurrency($a['amount']) ?></td>
                                            <?php if ($prev): ?>
                                                <td class="acct-num text-muted"><?= formatCurrency($prevAccMap[$key] ?? 0) ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="fw-bold">TOTAL LIABILITIES &amp; EQUITY</td>
                                <td class="acct-num text-danger fs-6"><?= formatCurrency($cur['total_liabilities_equity']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted fs-6"><?= formatCurrency($prev['total_liabilities_equity']) ?></td>
                                <?php endif; ?>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: ASSETS -->
        <div class="col-lg-6">
            <div class="card-custom h-100 d-flex flex-column overflow-hidden">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-primary"><i class="bi bi-building-check me-2"></i>Assets</span>
                    <span class="badge bg-primary-subtle text-primary"><?= formatCurrency($cur['total_assets']) ?></span>
                </div>
                <div class="table-responsive flex-grow-1">
                    <table class="table table-hover acct-report-table">
                        <thead>
                            <tr>
                                <th>Particulars</th>
                                <th class="acct-num">As on <?= e(formatDate($data['as_on_date'])) ?></th>
                                <?php if ($prev): ?>
                                    <th class="acct-num">As on <?= e(formatDate($data['prev_as_on_date'])) ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($cur['assets'])): ?>
                                <tr><td colspan="<?= $prev ? 3 : 2 ?>" class="text-center text-muted py-4">No asset balances.</td></tr>
                            <?php else: ?>
                                <?php foreach ($cur['assets'] as $g): $gid = 'A' . $g['group_id']; ?>
                                    <tr class="acct-group-header fw-bold" data-bs-group="<?= e($gid) ?>" onclick="toggleBsGroup(this, '<?= e($gid) ?>')">
                                        <td>
                                            <i class="bi bi-chevron-down acct-group-chevron me-2 text-primary"></i>
                                            <?= e($g['group_name']) ?>
                                        </td>
                                        <td class="acct-num"><?= formatCurrency($g['total']) ?></td>
                                        <?php if ($prev): ?>
                                            <td class="acct-num text-muted"><?= formatCurrency($prevGroupMap[$g['group_id']] ?? 0) ?></td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php foreach ($g['accounts'] as $a):
                                        $key = $a['account_id'] > 0 ? ('id:' . $a['account_id']) : ('name:' . $a['account_name']);
                                        $href = $accUrl($a);
                                    ?>
                                        <tr class="acct-clickable-row bs-child-<?= e($gid) ?>" onclick="window.location.href='<?= e($href) ?>'">
                                            <td class="ps-4">
                                                <a href="<?= e($href) ?>" class="acct-account-link" onclick="event.stopPropagation();"><?= e($a['account_name']) ?></a>
                                            </td>
                                            <td class="acct-num <?= $a['amount'] < 0 ? 'text-danger' : '' ?>"><?= formatCurrency($a['amount']) ?></td>
                                            <?php if ($prev): ?>
                                                <td class="acct-num text-muted"><?= formatCurrency($prevAccMap[$key] ?? 0) ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="fw-bold">TOTAL ASSETS</td>
                                <td class="acct-num text-primary fs-6"><?= formatCurrency($cur['total_assets']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted fs-6"><?= formatCurrency($prev['total_assets']) ?></td>
                                <?php endif; ?>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleBsGroup(headerRow, gid) {
    const collapsed = headerRow.classList.toggle('collapsed');
    document.querySelectorAll('.bs-child-' + gid).forEach(function(tr) {
        tr.style.display = collapsed ? 'none' : '';
    });
}
function toggleAllBsGroups(expand) {
    document.querySelectorAll('.acct-group-header[data-bs-group]').forEach(function(hdr) {
        const gid = hdr.getAttribute('data-bs-group');
        hdr.classList.toggle('collapsed', !expand);
        document.querySelectorAll('.bs-child-' + gid).forEach(function(tr) {
            tr.style.display = expand ? '' : 'none';
        });
    });
}
function applyBsFy(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt) return;
    acctSetDateInput('bsAsOnDate', opt.getAttribute('data-end'));
}
</script>
