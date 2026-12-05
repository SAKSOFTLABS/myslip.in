<?php
$cur = $data['current'];
$prev = $data['previous'];
$reportTitle = 'Profit & Loss Account';
$reportIcon = 'bi-graph-up-arrow';
$reportPeriod = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']);
$reportBasePath = '/reports/accounts/profit-loss';
$pdfOrientation = $prev ? 'landscape' : 'portrait';
$pdfFilename = 'profit_and_loss_' . date('Ymd') . '.pdf';
require __DIR__ . '/_report_header.php';

$prevLookup = [];
if ($prev) {
    foreach (array_merge($prev['direct_incomes'], $prev['indirect_incomes'], $prev['direct_expenses'], $prev['indirect_expenses']) as $item) {
        $prevLookup[$item['account_id']] = $item['amount'];
    }
}

$ledgerLink = static function (int $accountId) use ($data): string {
    return url('/reports/accounts/ledger?account_id=' . $accountId . '&from_date=' . urlencode($data['from_date']) . '&to_date=' . urlencode($data['to_date']));
};
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/profit-loss') ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Financial Year</label>
                <select name="financial_year_id" class="form-select form-select-sm" onchange="applyPlFy(this)">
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
                <input type="date" name="from_date" id="plFromDate" class="form-control form-control-sm" value="<?= e($data['from_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" id="plToDate" class="form-control form-control-sm" value="<?= e($data['to_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Inventory Valuation</label>
                <select name="include_inventory" class="form-select form-select-sm">
                    <option value="1" <?= $data['include_inventory'] ? 'selected' : '' ?>>Include Opening/Closing Stock</option>
                    <option value="0" <?= !$data['include_inventory'] ? 'selected' : '' ?>>Ledger Only (Exclude Stock)</option>
                </select>
            </div>
            <div class="col-8 col-md-3">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" name="compare_prev" value="1" id="plComparePrev" <?= $data['compare_prev'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="plComparePrev">
                        Compare Previous Period
                    </label>
                </div>
            </div>
            <div class="col-4 col-md-1 d-grid">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Apply</button>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-primary">
                <div class="acct-kpi-label">Total Revenue / Income</div>
                <div class="acct-kpi-value text-primary"><?= formatCurrency($cur['total_income']) ?></div>
                <?php if ($prev): ?>
                    <div class="small text-muted mt-1">Prev: <?= formatCurrency($prev['total_income']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-warning">
                <div class="acct-kpi-label">Cost of Goods Sold (COGS)</div>
                <div class="acct-kpi-value text-dark"><?= formatCurrency($cur['cost_of_goods_sold']) ?></div>
                <?php if ($prev): ?>
                    <div class="small text-muted mt-1">Prev: <?= formatCurrency($prev['cost_of_goods_sold']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 <?= $cur['gross_profit'] >= 0 ? 'border-success' : 'border-danger' ?>">
                <div class="acct-kpi-label"><?= $cur['gross_profit'] >= 0 ? 'Gross Profit' : 'Gross Loss' ?></div>
                <div class="acct-kpi-value <?= $cur['gross_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= formatCurrency(abs($cur['gross_profit'])) ?></div>
                <?php if ($prev): ?>
                    <div class="small text-muted mt-1">Prev: <?= formatCurrency($prev['gross_profit']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 <?= $cur['net_profit'] >= 0 ? 'border-success' : 'border-danger' ?>">
                <div class="acct-kpi-label"><?= $cur['net_profit'] >= 0 ? 'Net Profit' : 'Net Loss' ?></div>
                <div class="acct-kpi-value <?= $cur['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= formatCurrency(abs($cur['net_profit'])) ?></div>
                <?php if ($prev): ?>
                    <div class="small text-muted mt-1">Prev: <?= formatCurrency($prev['net_profit']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Vertical Professional Statement: Trading Account + Profit & Loss Account -->
    <div class="card-custom overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold"><i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Trading &amp; Profit &amp; Loss Statement</span>
            <span class="small text-muted no-print"><i class="bi bi-cursor me-1"></i>Click any account to open its detailed Ledger</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover acct-report-table">
                <thead>
                    <tr>
                        <th style="width: 48%;">Particulars</th>
                        <th style="width: 22%;">Account Group</th>
                        <th class="acct-num">Current Period<br><span class="fw-normal text-muted" style="font-size:10px;"><?= e(formatDate($data['from_date'])) ?> – <?= e(formatDate($data['to_date'])) ?></span></th>
                        <?php if ($prev): ?>
                            <th class="acct-num">Previous Period<br><span class="fw-normal text-muted" style="font-size:10px;"><?= e(formatDate($data['prev_from_date'])) ?> – <?= e(formatDate($data['prev_to_date'])) ?></span></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <!-- SECTION A: TRADING ACCOUNT (DIRECT INCOME) -->
                    <tr class="table-primary bg-opacity-10 fw-bold">
                        <td colspan="<?= $prev ? 4 : 3 ?>" class="text-primary text-uppercase small py-2">
                            <i class="bi bi-arrow-up-right-circle me-1"></i> 1. Direct Income (Sales &amp; Trading Revenue)
                        </td>
                    </tr>
                    <?php if (empty($cur['direct_incomes'])): ?>
                        <tr><td colspan="<?= $prev ? 4 : 3 ?>" class="text-muted small ps-4">No direct income posted in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cur['direct_incomes'] as $item): ?>
                            <tr>
                                <td class="ps-4">
                                    <a href="<?= e($ledgerLink($item['account_id'])) ?>" class="acct-account-link"><?= e($item['account_name']) ?></a>
                                </td>
                                <td class="text-muted small"><?= e($item['group_name']) ?></td>
                                <td class="acct-num fw-semibold"><?= formatCurrency($item['amount']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted"><?= formatCurrency($prevLookup[$item['account_id']] ?? 0) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="table-light fw-bold">
                        <td colspan="2" class="text-end">Total Direct Income (A)</td>
                        <td class="acct-num text-primary"><?= formatCurrency($cur['total_direct_income']) ?></td>
                        <?php if ($prev): ?>
                            <td class="acct-num text-muted"><?= formatCurrency($prev['total_direct_income']) ?></td>
                        <?php endif; ?>
                    </tr>

                    <!-- SECTION B: COST OF GOODS SOLD / DIRECT EXPENSES -->
                    <tr class="table-warning bg-opacity-10 fw-bold">
                        <td colspan="<?= $prev ? 4 : 3 ?>" class="text-warning-emphasis text-uppercase small py-2">
                            <i class="bi bi-box-seam me-1"></i> 2. Cost of Goods Sold &amp; Direct Expenses
                        </td>
                    </tr>
                    <?php if ($data['include_inventory']): ?>
                        <tr>
                            <td class="ps-4">
                                <a href="<?= url('/settings/opening-stock') ?>" class="acct-account-link">Opening Stock</a>
                            </td>
                            <td class="text-muted small">Inventory Valuation</td>
                            <td class="acct-num"><?= formatCurrency($cur['opening_stock']) ?></td>
                            <?php if ($prev): ?>
                                <td class="acct-num text-muted"><?= formatCurrency($prev['opening_stock']) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endif; ?>
                    <?php if (empty($cur['direct_expenses'])): ?>
                        <tr><td colspan="<?= $prev ? 4 : 3 ?>" class="text-muted small ps-4">No direct expenses or purchases posted in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cur['direct_expenses'] as $item): ?>
                            <tr>
                                <td class="ps-4">
                                    <a href="<?= e($ledgerLink($item['account_id'])) ?>" class="acct-account-link"><?= e($item['account_name']) ?></a>
                                </td>
                                <td class="text-muted small"><?= e($item['group_name']) ?></td>
                                <td class="acct-num fw-semibold"><?= formatCurrency($item['amount']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted"><?= formatCurrency($prevLookup[$item['account_id']] ?? 0) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($data['include_inventory']): ?>
                        <tr>
                            <td class="ps-4 text-success">
                                <a href="<?= url('/reports/stock') ?>" class="acct-account-link text-success">Less: Closing Stock</a>
                            </td>
                            <td class="text-muted small">Inventory Valuation</td>
                            <td class="acct-num text-success">(<?= formatCurrency($cur['closing_stock']) ?>)</td>
                            <?php if ($prev): ?>
                                <td class="acct-num text-muted">(<?= formatCurrency($prev['closing_stock']) ?>)</td>
                            <?php endif; ?>
                        </tr>
                    <?php endif; ?>
                    <tr class="table-light fw-bold">
                        <td colspan="2" class="text-end">Total Cost of Goods Sold / Direct Cost (B)</td>
                        <td class="acct-num"><?= formatCurrency($cur['cost_of_goods_sold']) ?></td>
                        <?php if ($prev): ?>
                            <td class="acct-num text-muted"><?= formatCurrency($prev['cost_of_goods_sold']) ?></td>
                        <?php endif; ?>
                    </tr>

                    <!-- GROSS PROFIT / LOSS -->
                    <tr class="<?= $cur['gross_profit'] >= 0 ? 'table-success' : 'table-danger' ?> fw-bold">
                        <td colspan="2" class="text-end fs-6">
                            <?= $cur['gross_profit'] >= 0 ? 'GROSS PROFIT (A − B)' : 'GROSS LOSS (A − B)' ?>
                        </td>
                        <td class="acct-num fs-6 <?= $cur['gross_profit'] >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= formatCurrency($cur['gross_profit']) ?>
                        </td>
                        <?php if ($prev): ?>
                            <td class="acct-num fs-6"><?= formatCurrency($prev['gross_profit']) ?></td>
                        <?php endif; ?>
                    </tr>

                    <!-- SECTION C: INDIRECT INCOME -->
                    <tr class="table-info bg-opacity-10 fw-bold">
                        <td colspan="<?= $prev ? 4 : 3 ?>" class="text-info-emphasis text-uppercase small py-2">
                            <i class="bi bi-plus-circle me-1"></i> 3. Indirect Income
                        </td>
                    </tr>
                    <?php if (empty($cur['indirect_incomes'])): ?>
                        <tr><td colspan="<?= $prev ? 4 : 3 ?>" class="text-muted small ps-4">No indirect income posted in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cur['indirect_incomes'] as $item): ?>
                            <tr>
                                <td class="ps-4">
                                    <a href="<?= e($ledgerLink($item['account_id'])) ?>" class="acct-account-link"><?= e($item['account_name']) ?></a>
                                </td>
                                <td class="text-muted small"><?= e($item['group_name']) ?></td>
                                <td class="acct-num fw-semibold"><?= formatCurrency($item['amount']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted"><?= formatCurrency($prevLookup[$item['account_id']] ?? 0) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="table-light fw-bold">
                        <td colspan="2" class="text-end">Total Indirect Income (C)</td>
                        <td class="acct-num text-success"><?= formatCurrency($cur['total_indirect_income']) ?></td>
                        <?php if ($prev): ?>
                            <td class="acct-num text-muted"><?= formatCurrency($prev['total_indirect_income']) ?></td>
                        <?php endif; ?>
                    </tr>

                    <!-- SECTION D: INDIRECT EXPENSES -->
                    <tr class="table-danger bg-opacity-10 fw-bold">
                        <td colspan="<?= $prev ? 4 : 3 ?>" class="text-danger text-uppercase small py-2">
                            <i class="bi bi-dash-circle me-1"></i> 4. Indirect / Operating Expenses
                        </td>
                    </tr>
                    <?php if (empty($cur['indirect_expenses'])): ?>
                        <tr><td colspan="<?= $prev ? 4 : 3 ?>" class="text-muted small ps-4">No indirect expenses posted in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cur['indirect_expenses'] as $item): ?>
                            <tr>
                                <td class="ps-4">
                                    <a href="<?= e($ledgerLink($item['account_id'])) ?>" class="acct-account-link"><?= e($item['account_name']) ?></a>
                                </td>
                                <td class="text-muted small"><?= e($item['group_name']) ?></td>
                                <td class="acct-num fw-semibold"><?= formatCurrency($item['amount']) ?></td>
                                <?php if ($prev): ?>
                                    <td class="acct-num text-muted"><?= formatCurrency($prevLookup[$item['account_id']] ?? 0) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="table-light fw-bold">
                        <td colspan="2" class="text-end">Total Indirect Expenses (D)</td>
                        <td class="acct-num text-danger"><?= formatCurrency($cur['total_indirect_expense']) ?></td>
                        <?php if ($prev): ?>
                            <td class="acct-num text-muted"><?= formatCurrency($prev['total_indirect_expense']) ?></td>
                        <?php endif; ?>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="<?= $cur['net_profit'] >= 0 ? 'table-success' : 'table-danger' ?>">
                        <td colspan="2" class="text-end fs-5 fw-bold">
                            <?= $cur['net_profit'] >= 0 ? 'NET PROFIT (Gross Profit + C − D)' : 'NET LOSS (Gross Profit + C − D)' ?>
                        </td>
                        <td class="acct-num fs-5 fw-bold <?= $cur['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= formatCurrency($cur['net_profit']) ?>
                        </td>
                        <?php if ($prev): ?>
                            <td class="acct-num fs-5 fw-bold"><?= formatCurrency($prev['net_profit']) ?></td>
                        <?php endif; ?>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<script>
function applyPlFy(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt) return;
    acctSetDateInput('plFromDate', opt.getAttribute('data-start'));
    acctSetDateInput('plToDate', opt.getAttribute('data-end'));
}
</script>
