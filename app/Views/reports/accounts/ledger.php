<?php
$acc = $data['account'];
$reportTitle = $acc ? ('Ledger: ' . $acc['account_name']) : 'Account Ledger';
$reportIcon = 'bi-journal-bookmark';
$reportPeriod = formatDate($data['from_date']) . ' to ' . formatDate($data['to_date'])
    . ($acc ? (' — ' . $acc['group_name'] . ' (' . ucfirst($acc['category']) . ')') : '');
$reportBasePath = '/reports/accounts/ledger';
$pdfOrientation = 'landscape';
$pdfFilename = 'ledger_' . ($acc ? preg_replace('/[^a-zA-Z0-9]+/', '_', strtolower($acc['account_name'])) : 'report') . '_' . date('Ymd') . '.pdf';
$disableExports = empty($acc);
require __DIR__ . '/_report_header.php';

$nextDir = ($data['sort_dir'] === 'asc') ? 'desc' : 'asc';
?>

    <!-- Filter Bar -->
    <div class="acct-filter-card no-print">
        <form method="GET" action="<?= url('/reports/accounts/ledger') ?>" id="ledgerFilterForm" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold mb-1">Select Account <span class="text-danger">*</span></label>
                <div class="position-relative">
                    <input type="hidden" name="account_id" id="ledgerAccountId" value="<?= $acc ? (int)$acc['id'] : 0 ?>">
                    <input type="text" id="ledgerAccountSearch" class="form-control form-control-sm"
                           placeholder="Type to search account name or group..."
                           autocomplete="off"
                           value="<?= $acc ? e($acc['account_name'] . ' (' . $acc['group_name'] . ')') : '' ?>">
                    <div id="ledgerAccountDropdown" class="border rounded shadow-sm bg-white position-absolute start-0 end-0 d-none"
                         style="top:calc(100% + 2px); z-index:1060; max-height:260px; overflow-y:auto;"></div>
                </div>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Account Group</label>
                <select name="group_id" class="form-select form-select-sm" onchange="document.getElementById('ledgerFilterForm').submit()">
                    <option value="0">All Groups</option>
                    <?php foreach ($data['groups'] as $g): ?>
                        <option value="<?= (int)$g['id'] ?>" <?= (int)$data['group_id'] === (int)$g['id'] ? 'selected' : '' ?>>
                            <?= e($g['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Account Type</label>
                <select name="party_type" class="form-select form-select-sm" onchange="document.getElementById('ledgerFilterForm').submit()">
                    <option value="all" <?= $data['party_type'] === 'all' ? 'selected' : '' ?>>All Accounts</option>
                    <option value="customer" <?= $data['party_type'] === 'customer' ? 'selected' : '' ?>>Customers (Debtors)</option>
                    <option value="vendor" <?= $data['party_type'] === 'vendor' ? 'selected' : '' ?>>Vendors (Creditors)</option>
                    <option value="cash_bank" <?= $data['party_type'] === 'cash_bank' ? 'selected' : '' ?>>Cash &amp; Bank</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Financial Year</label>
                <select name="financial_year_id" class="form-select form-select-sm" onchange="applyLedgerFy(this)">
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
                <label class="form-label small fw-semibold mb-1">Search Voucher #</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Voucher #, narration..." value="<?= e($data['search']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" id="ledgerFromDate" class="form-control form-control-sm" value="<?= e($data['from_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" id="ledgerToDate" class="form-control form-control-sm" value="<?= e($data['to_date']) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Rows Per Page</label>
                <select name="per_page" class="form-select form-select-sm">
                    <?php foreach ([25, 50, 100, 250] as $pp): ?>
                        <option value="<?= $pp ?>" <?= (int)$data['per_page'] === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 d-grid">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Load Ledger</button>
            </div>
        </form>
    </div>

    <?php if (!$acc): ?>
        <div class="card-custom">
            <div class="card-body text-center py-5">
                <i class="bi bi-journal-bookmark fs-1 text-primary opacity-50 d-block mb-2"></i>
                <h5 class="fw-bold mb-1">Select an Account to View Its Ledger</h5>
                <p class="text-muted small mb-3">Use the searchable account field above or pick from the quick list below.</p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <?php foreach (array_slice($data['accounts'], 0, 16) as $quickAcc): ?>
                        <a href="<?= e(url('/reports/accounts/ledger?account_id=' . (int)$quickAcc['id'] . '&from_date=' . urlencode($data['from_date']) . '&to_date=' . urlencode($data['to_date']))) ?>"
                           class="btn btn-sm btn-outline-primary">
                            <?= e($quickAcc['account_name']) ?>
                            <span class="badge bg-light text-secondary ms-1"><?= e($quickAcc['group_name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Summary KPI Cards -->
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3">
                <div class="acct-kpi-card border-start border-4 border-secondary">
                    <div class="acct-kpi-label">Opening Balance</div>
                    <div class="acct-kpi-value text-dark"><?= acctFmtBalHtml($data['opening_balance']) ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="acct-kpi-card border-start border-4 border-success">
                    <div class="acct-kpi-label">Total Debit (Period)</div>
                    <div class="acct-kpi-value text-success"><?= formatCurrency($data['total_debit']) ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="acct-kpi-card border-start border-4 border-danger">
                    <div class="acct-kpi-label">Total Credit (Period)</div>
                    <div class="acct-kpi-value text-danger"><?= formatCurrency($data['total_credit']) ?></div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="acct-kpi-card border-start border-4 border-primary">
                    <div class="acct-kpi-label">Closing Balance</div>
                    <div class="acct-kpi-value text-primary"><?= acctFmtBalHtml($data['closing_balance']) ?></div>
                </div>
            </div>
        </div>

        <!-- Ledger Statement Table -->
        <div class="card-custom overflow-hidden">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <span class="fw-bold"><i class="bi bi-list-columns-reverse me-2 text-primary"></i><?= e($acc['account_name']) ?></span>
                    <span class="badge bg-light text-secondary border ms-2"><?= e($acc['group_name']) ?></span>
                    <span class="badge bg-info-subtle text-info-emphasis ms-1 text-capitalize"><?= e($acc['category']) ?></span>
                </div>
                <span class="small text-muted no-print"><i class="bi bi-hand-index-thumb me-1"></i>Click any row to open the source voucher</span>
            </div>
            <div class="acct-table-scroll">
                <table class="table table-hover acct-report-table">
                    <thead>
                        <tr>
                            <th>
                                <a href="<?= e(acctBuildUrl('/reports/accounts/ledger', ['direction' => $nextDir, 'page' => 1])) ?>" class="text-decoration-none text-dark">
                                    Date <i class="bi bi-arrow-<?= $data['sort_dir'] === 'asc' ? 'up' : 'down' ?> text-primary"></i>
                                </a>
                            </th>
                            <th>Voucher Type</th>
                            <th>Voucher #</th>
                            <th>Particulars</th>
                            <th>Narration</th>
                            <th class="acct-num">Debit</th>
                            <th class="acct-num">Credit</th>
                            <th class="acct-num">Running Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="table-light fw-semibold">
                            <td><?= e(formatDate($data['from_date'])) ?></td>
                            <td><span class="badge bg-secondary-subtle text-secondary">Opening</span></td>
                            <td class="text-muted">—</td>
                            <td>Opening Balance B/F</td>
                            <td class="text-muted small">Balance brought forward</td>
                            <td class="acct-num">—</td>
                            <td class="acct-num">—</td>
                            <td class="acct-num"><?= acctFmtBalHtml($data['opening_balance']) ?></td>
                        </tr>

                        <?php if (empty($data['rows'])): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox fs-4 d-block mb-1 opacity-50"></i>
                                    No transactions posted to this account during the selected period.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($data['rows'] as $row): ?>
                                <tr class="acct-clickable-row" onclick="window.location.href='<?= e($row['voucher_url']) ?>'" title="Open original <?= e($row['voucher_type_label']) ?> voucher">
                                    <td class="text-nowrap"><?= e(formatDate($row['voucher_date'])) ?></td>
                                    <td class="text-nowrap">
                                        <span class="badge <?= acctVoucherBadgeClass($row['voucher_type']) ?>"><?= e($row['voucher_type_label']) ?></span>
                                    </td>
                                    <td class="text-nowrap">
                                        <a href="<?= e($row['voucher_url']) ?>" class="fw-semibold text-primary text-decoration-none" onclick="event.stopPropagation();">
                                            <?= e($row['voucher_number']) ?>
                                        </a>
                                    </td>
                                    <td class="fw-semibold text-dark"><?= e($row['particulars']) ?></td>
                                    <td class="text-muted small"><?= e($row['narration'] ?: '—') ?></td>
                                    <td class="acct-num text-success fw-semibold"><?= (float)$row['debit'] > 0 ? formatCurrency($row['debit']) : '—' ?></td>
                                    <td class="acct-num text-danger fw-semibold"><?= (float)$row['credit'] > 0 ? formatCurrency($row['credit']) : '—' ?></td>
                                    <td class="acct-num"><?= acctFmtBalHtml((float)$row['running_balance']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-end">Period Totals &amp; Closing Balance</td>
                            <td class="acct-num text-success"><?= formatCurrency($data['total_debit']) ?></td>
                            <td class="acct-num text-danger"><?= formatCurrency($data['total_credit']) ?></td>
                            <td class="acct-num text-primary"><?= acctFmtBalHtml($data['closing_balance']) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php acctRenderPagination('/reports/accounts/ledger', $data['page'], $data['total_pages'], $data['total_rows'], $data['per_page']); ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    const accountsList = <?= json_encode(array_map(static fn(array $a): array => [
        'id' => (int)$a['id'],
        'name' => (string)$a['account_name'],
        'group' => (string)$a['group_name'],
        'category' => (string)$a['category'],
    ], $data['accounts']), JSON_UNESCAPED_UNICODE) ?>;

    const searchInput = document.getElementById('ledgerAccountSearch');
    const hiddenInput = document.getElementById('ledgerAccountId');
    const dropdown = document.getElementById('ledgerAccountDropdown');
    const form = document.getElementById('ledgerFilterForm');

    if (!searchInput || !dropdown) return;

    function renderOptions(query) {
        const q = (query || '').trim().toLowerCase();
        const matches = accountsList.filter(a =>
            !q || a.name.toLowerCase().includes(q) || a.group.toLowerCase().includes(q)
        ).slice(0, 60);

        if (matches.length === 0) {
            dropdown.innerHTML = '<div class="p-2 small text-muted text-center">No matching accounts found</div>';
        } else {
            dropdown.innerHTML = matches.map(a =>
                '<div class="px-3 py-2 border-bottom ledger-opt" style="cursor:pointer; font-size:13px;" data-id="' + a.id + '" data-label="' +
                a.name.replace(/"/g, '&quot;') + ' (' + a.group.replace(/"/g, '&quot;') + ')">' +
                '<div class="fw-semibold text-dark">' + a.name.replace(/</g, '&lt;') + '</div>' +
                '<div class="text-muted" style="font-size:11px;">' + a.group.replace(/</g, '&lt;') + ' • ' + a.category + '</div>' +
                '</div>'
            ).join('');
        }
        dropdown.classList.remove('d-none');
    }

    searchInput.addEventListener('focus', function() {
        renderOptions('');
    });
    searchInput.addEventListener('input', function() {
        renderOptions(this.value);
    });
    dropdown.addEventListener('mousedown', function(e) {
        const opt = e.target.closest('.ledger-opt');
        if (!opt) return;
        e.preventDefault();
        hiddenInput.value = opt.getAttribute('data-id');
        searchInput.value = opt.getAttribute('data-label');
        dropdown.classList.add('d-none');
        if (form) form.submit();
    });
    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('d-none');
        }
    });
})();

function applyLedgerFy(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (!opt) return;
    acctSetDateInput('ledgerFromDate', opt.getAttribute('data-start'));
    acctSetDateInput('ledgerToDate', opt.getAttribute('data-end'));
}
</script>
