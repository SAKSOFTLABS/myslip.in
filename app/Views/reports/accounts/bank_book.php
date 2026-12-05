<?php
$reportTitle = 'Bank Book';
$reportIcon = 'bi-bank';
$reportPeriod = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date']) . ' — ' . $data['selected_account_name'];
$reportBasePath = '/reports/accounts/bank-book';
$pdfOrientation = 'landscape';
$pdfFilename = 'bank_book_' . date('Ymd') . '.pdf';
require __DIR__ . '/_report_header.php';

$nextDir = ($data['sort_dir'] === 'asc') ? 'desc' : 'asc';
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/bank-book') ?>" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($data['from_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($data['to_date']) ?>">
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Bank Account</label>
                <select name="account_id" class="form-select form-select-sm">
                    <?php if (count($data['accounts']) > 1): ?>
                        <option value="0" <?= (int)$data['selected_account_id'] === 0 ? 'selected' : '' ?>>All Bank Accounts (Combined)</option>
                    <?php endif; ?>
                    <?php foreach ($data['accounts'] as $acc): ?>
                        <option value="<?= (int)$acc['id'] ?>" <?= (int)$data['selected_account_id'] === (int)$acc['id'] ? 'selected' : '' ?>>
                            <?= e($acc['account_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-8 col-md-3">
                <label class="form-label small fw-semibold mb-1">Search Voucher / Particulars</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Voucher #, party, narration..." value="<?= e($data['search']) ?>">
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
            <div class="acct-kpi-card border-start border-4 border-secondary">
                <div class="acct-kpi-label">Opening Bank Balance</div>
                <div class="acct-kpi-value text-dark"><?= acctFmtBalHtml($data['opening_balance']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-success">
                <div class="acct-kpi-label">Total Deposits / Receipts (Dr)</div>
                <div class="acct-kpi-value text-success"><?= formatCurrency($data['total_debit']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-danger">
                <div class="acct-kpi-label">Total Withdrawals / Payments (Cr)</div>
                <div class="acct-kpi-value text-danger"><?= formatCurrency($data['total_credit']) ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="acct-kpi-card border-start border-4 border-primary">
                <div class="acct-kpi-label">Closing Bank Balance</div>
                <div class="acct-kpi-value text-primary"><?= acctFmtBalHtml($data['closing_balance']) ?></div>
            </div>
        </div>
    </div>

    <!-- Bank Book Register Table -->
    <div class="card-custom overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold"><i class="bi bi-list-ul me-2 text-primary"></i>Bank Account Transactions</span>
            <span class="small text-muted no-print"><i class="bi bi-hand-index-thumb me-1"></i>Click any transaction row to open the original voucher</span>
        </div>
        <div class="acct-table-scroll">
            <table class="table table-hover acct-report-table">
                <thead>
                    <tr>
                        <th>
                            <a href="<?= e(acctBuildUrl('/reports/accounts/bank-book', ['direction' => $nextDir, 'page' => 1])) ?>" class="text-decoration-none text-dark">
                                Date <i class="bi bi-arrow-<?= $data['sort_dir'] === 'asc' ? 'up' : 'down' ?> text-primary"></i>
                            </a>
                        </th>
                        <th>Voucher #</th>
                        <th>Type</th>
                        <?php if (count($data['accounts']) > 1 && (int)$data['selected_account_id'] === 0): ?>
                            <th>Bank Account</th>
                        <?php endif; ?>
                        <th>Particulars</th>
                        <th>Narration</th>
                        <th class="acct-num">Deposits (Dr)</th>
                        <th class="acct-num">Withdrawals (Cr)</th>
                        <th class="acct-num">Running Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- Opening Balance Row -->
                    <tr class="table-light fw-semibold">
                        <td><?= e(formatDate($data['from_date'])) ?></td>
                        <td class="text-muted">—</td>
                        <td><span class="badge bg-secondary-subtle text-secondary">Opening</span></td>
                        <?php if (count($data['accounts']) > 1 && (int)$data['selected_account_id'] === 0): ?>
                            <td><?= e($data['selected_account_name']) ?></td>
                        <?php endif; ?>
                        <td>Opening Bank Balance B/F</td>
                        <td class="text-muted small">Balance brought forward</td>
                        <td class="acct-num">—</td>
                        <td class="acct-num">—</td>
                        <td class="acct-num"><?= acctFmtBalHtml($data['opening_balance']) ?></td>
                    </tr>

                    <?php if (empty($data['rows'])): ?>
                        <tr>
                            <td colspan="<?= (count($data['accounts']) > 1 && (int)$data['selected_account_id'] === 0) ? 9 : 8 ?>" class="text-center py-4 text-muted">
                                <i class="bi bi-bank fs-4 d-block mb-1 opacity-50"></i>
                                No bank transactions found for the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($data['rows'] as $row): ?>
                            <tr class="acct-clickable-row" onclick="window.location.href='<?= e($row['voucher_url']) ?>'" title="Open original <?= e($row['voucher_type_label']) ?> voucher">
                                <td class="text-nowrap"><?= e(formatDate($row['voucher_date'])) ?></td>
                                <td class="text-nowrap">
                                    <a href="<?= e($row['voucher_url']) ?>" class="fw-semibold text-primary text-decoration-none" onclick="event.stopPropagation();">
                                        <?= e($row['voucher_number']) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge <?= acctVoucherBadgeClass($row['voucher_type']) ?>"><?= e($row['voucher_type_label']) ?></span>
                                </td>
                                <?php if (count($data['accounts']) > 1 && (int)$data['selected_account_id'] === 0): ?>
                                    <td class="small text-muted"><?= e($row['account_name']) ?></td>
                                <?php endif; ?>
                                <td class="fw-semibold text-dark"><?= e($row['particulars']) ?></td>
                                <td class="text-muted small"><?= e($row['narration'] ?: '—') ?></td>
                                <td class="acct-num text-success fw-semibold">
                                    <?= (float)$row['debit'] > 0 ? formatCurrency($row['debit']) : '—' ?>
                                </td>
                                <td class="acct-num text-danger fw-semibold">
                                    <?= (float)$row['credit'] > 0 ? formatCurrency($row['credit']) : '—' ?>
                                </td>
                                <td class="acct-num"><?= acctFmtBalHtml((float)$row['running_balance']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="<?= (count($data['accounts']) > 1 && (int)$data['selected_account_id'] === 0) ? 6 : 5 ?>" class="text-end">
                            Period Totals &amp; Closing Bank Balance
                        </td>
                        <td class="acct-num text-success"><?= formatCurrency($data['total_debit']) ?></td>
                        <td class="acct-num text-danger"><?= formatCurrency($data['total_credit']) ?></td>
                        <td class="acct-num text-primary"><?= acctFmtBalHtml($data['closing_balance']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php acctRenderPagination('/reports/accounts/bank-book', $data['page'], $data['total_pages'], $data['total_rows'], $data['per_page']); ?>
    </div>
</div>
