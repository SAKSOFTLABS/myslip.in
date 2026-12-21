<?php
$isReceivable = ($mode ?? 'receivable') === 'receivable';
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$party = $detail['party'];
$s = $detail['summary'];
$vouchers = $detail['vouchers'] ?? [];
$payments = $detail['payments'] ?? [];
$returns = $detail['returns'] ?? [];
$statement = $detail['statement'] ?? [];

$partyLabel = $isReceivable ? 'Customer' : 'Supplier';
$billLabel = $isReceivable ? 'Sales Vouchers' : 'Purchase Vouchers';
$paymentLabel = $isReceivable ? 'Receipt Entries' : 'Payment Entries';
$baseSummaryRoute = $isReceivable ? '/reports/outstanding/receivable' : '/reports/outstanding/payable';
$detailRoute = $baseSummaryRoute . '/party/' . (int)$party['id'];
$exportRoute = $detailRoute . '/export';
$voucherViewPrefix = $isReceivable ? '/sales/view/' : '/purchases/view/';
$ledgerRoute = ($isReceivable ? '/customers/ledger/' : '/vendors/ledger/') . (int)$party['id'];
$accentClass = $isReceivable ? 'text-success' : 'text-danger';

$dateQuery = http_build_query(array_filter([
    'date_preset' => $filters['date_preset'] ?? '',
    'from_date' => $filters['from_date'] ?? '',
    'to_date' => $filters['to_date'] ?? '',
], static fn($v) => $v !== '' && $v !== null));

$backUrl = url($baseSummaryRoute . ($dateQuery !== '' ? '?' . $dateQuery : ''));
$exportUrl = url($exportRoute . ($dateQuery !== '' ? '?' . $dateQuery : ''));
?>

<style>
.detail-table thead th {
    background: #f8fafc;
    border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    color: #475569;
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
    <div class="fw-semibold text-secondary">
        <?= $partyLabel ?> Outstanding Details — <?= e($party['name']) ?>
    </div>
    <div class="small text-muted">
        Period: <?= !empty($filters['from_date']) ? formatDate($filters['from_date']) : 'All Time' ?>
        <?= !empty($filters['to_date']) ? ' to ' . formatDate($filters['to_date']) : (!empty($filters['from_date']) ? ' to Present' : '') ?>
        | Printed on <?= date('d-m-Y h:i A') ?>
    </div>
</div>

<!-- Header & Navigation Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <a href="<?= e($backUrl) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to <?= $isReceivable ? 'Amount Receivable' : 'Amount Payable' ?>
            </a>
            <span class="badge bg-light text-secondary border"><?= $partyLabel ?> Transaction Details</span>
        </div>
        <h4 class="fw-bold mb-1">
            <i class="bi <?= $isReceivable ? 'bi-person-lines-fill text-success' : 'bi-truck text-danger' ?> me-2"></i>
            <?= e($party['name']) ?>
        </h4>
        <div class="text-muted small d-flex flex-wrap gap-3">
            <?php if (!empty($party['mobile'])): ?>
                <span><i class="bi bi-telephone me-1"></i><?= e($party['mobile']) ?></span>
            <?php endif; ?>
            <?php if (!empty($party['email'])): ?>
                <span><i class="bi bi-envelope me-1"></i><?= e($party['email']) ?></span>
            <?php endif; ?>
            <span><i class="bi bi-building me-1"></i>GSTIN: <?= e($party['gstin'] ?: 'Unregistered') ?></span>
            <?php if (!empty($party['state'])): ?>
                <span><i class="bi bi-geo-alt me-1"></i><?= e($party['state']) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php if (!empty($canViewLedger)): ?>
        <a href="<?= url($ledgerRoute) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-journal-text me-1"></i> Full <?= $partyLabel ?> Ledger
        </a>
        <?php endif; ?>
        <?php if (!empty($canExport)): ?>
        <a href="<?= e($exportUrl) ?>" class="btn btn-sm btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
        </a>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print
        </button>
    </div>
</div>

<!-- Dashboard-style KPI Cards for Selected Party -->
<div class="row g-3 mb-3">
    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Opening Outstanding</div>
                <div class="stat-value text-dark"><?= formatCurrency(abs((float)$s['opening_outstanding'])) ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?php if ((float)$s['opening_outstanding'] > 0.005): ?>
                        <?= $isReceivable ? 'Dr (Receivable B/F)' : 'Cr (Payable B/F)' ?>
                    <?php elseif ((float)$s['opening_outstanding'] < -0.005): ?>
                        Advance B/F
                    <?php else: ?>
                        Nil Opening Balance
                    <?php endif; ?>
                </div>
            </div>
            <div class="stat-icon info">
                <i class="bi bi-hourglass-split"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label"><?= $billLabel ?> Total</div>
                <div class="stat-value text-primary"><?= formatCurrency($s['period_billed']) ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?= (int)$s['voucher_count'] ?> voucher(s) in period
                </div>
            </div>
            <div class="stat-icon primary">
                <i class="bi bi-receipt"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Total Paid / Adjusted</div>
                <div class="stat-value text-success"><?= formatCurrency((float)$s['period_paid'] + (float)$s['period_returns']) ?></div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?= (int)$s['payment_count'] ?> <?= $isReceivable ? 'receipt(s)' : 'payment(s)' ?>
                    <?php if ((float)$s['period_initial_paid'] > 0.005): ?>
                        &bull; Bill Paid: <?= formatCurrency($s['period_initial_paid']) ?>
                    <?php endif; ?>
                    <?php if ((float)$s['period_returns'] > 0.005): ?>
                        &bull; Returns: <?= formatCurrency($s['period_returns']) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="stat-icon success">
                <i class="bi bi-check2-circle"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-sm-6">
        <div class="stat-card h-100">
            <div>
                <div class="stat-label">Closing Outstanding</div>
                <div class="stat-value <?= (float)$s['closing_outstanding'] > 0.005 ? $accentClass : 'text-success' ?>">
                    <?= formatCurrency(abs((float)$s['closing_outstanding'])) ?>
                </div>
                <div class="text-muted mt-1" style="font-size: 11px;">
                    <?php if ((float)$s['closing_outstanding'] > 0.005): ?>
                        <?= $isReceivable ? 'Net Receivable (Dr)' : 'Net Payable (Cr)' ?>
                    <?php elseif ((float)$s['closing_outstanding'] < -0.005): ?>
                        Advance Balance
                    <?php else: ?>
                        Fully Settled
                    <?php endif; ?>
                </div>
            </div>
            <div class="stat-icon <?= (float)$s['closing_outstanding'] > 0.005 ? ($isReceivable ? 'success' : 'danger') : 'success' ?>">
                <i class="bi <?= (float)$s['closing_outstanding'] > 0.005 ? 'bi-exclamation-circle' : 'bi-patch-check' ?>"></i>
            </div>
        </div>
    </div>
</div>

<!-- Date Filter Bar -->
<div class="card-custom mb-3 no-print">
    <div class="card-body p-3">
        <form action="<?= url($detailRoute) ?>" method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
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
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filters['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filters['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-3 d-flex justify-content-end gap-2">
                <a href="<?= url($detailRoute) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                    <i class="bi bi-funnel me-1"></i> Apply
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 1. Chronological Outstanding Statement (Reconciles 100% with Party Ledger) -->
<div class="card-custom mb-3">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-bold">
            <i class="bi bi-journal-check text-primary me-1"></i>
            Running Outstanding Statement (Ledger Reconciliation)
        </span>
        <span class="small text-muted">Opening + Vouchers &minus; Payments = Closing Outstanding</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 detail-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Voucher Type</th>
                        <th>Voucher #</th>
                        <th>Reference</th>
                        <th class="text-end">Billed Amount</th>
                        <th class="text-end">Paid / Adjusted</th>
                        <th class="text-end">Running Outstanding</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="table-light">
                        <td colspan="4" class="fw-semibold">
                            Opening Outstanding Balance
                            <?php if (!empty($filters['from_date'])): ?>
                                <span class="text-muted fw-normal small">(prior to <?= formatDate($filters['from_date']) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end"><?= (float)$s['opening_outstanding'] > 0.005 ? formatCurrency($s['opening_outstanding'], false) : '-' ?></td>
                        <td class="text-end"><?= (float)$s['opening_outstanding'] < -0.005 ? formatCurrency(abs((float)$s['opening_outstanding']), false) : '-' ?></td>
                        <td class="text-end fw-bold">
                            <?= formatCurrency(abs((float)$s['opening_outstanding'])) ?>
                            <?php if ((float)$s['opening_outstanding'] > 0.005): ?>
                                <span class="small text-muted"><?= $isReceivable ? 'Dr' : 'Cr' ?></span>
                            <?php elseif ((float)$s['opening_outstanding'] < -0.005): ?>
                                <span class="small text-success">Adv</span>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <?php if (empty($statement)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-3 text-muted small">
                                No transactions recorded within the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($statement as $ev):
                            $run = (float)$ev['running_balance'];
                            $isBill = in_array($ev['type'], ['sale', 'purchase'], true);
                        ?>
                            <tr>
                                <td class="text-nowrap"><?= formatDate($ev['voucher_date']) ?></td>
                                <td>
                                    <span class="badge <?= $isBill ? 'bg-primary-subtle text-primary' : 'bg-success-subtle text-success' ?>">
                                        <?= e($ev['type_label']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isBill): ?>
                                        <a href="<?= url($voucherViewPrefix . (int)$ev['voucher_id']) ?>" class="fw-bold text-decoration-none">
                                            <?= e($ev['voucher_number']) ?>
                                        </a>
                                    <?php else: ?>
                                        <strong><?= e($ev['voucher_number']) ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e($ev['reference'] ?: '-') ?></td>
                                <td class="text-end"><?= (float)$ev['billed_amount'] > 0.005 ? formatCurrency($ev['billed_amount'], false) : '-' ?></td>
                                <td class="text-end text-success"><?= (float)$ev['paid_amount'] > 0.005 ? formatCurrency($ev['paid_amount'], false) : '-' ?></td>
                                <td class="text-end fw-bold <?= $run > 0.005 ? $accentClass : 'text-success' ?>">
                                    <?= formatCurrency(abs($run)) ?>
                                    <?php if ($run > 0.005): ?>
                                        <span class="small"><?= $isReceivable ? 'Dr' : 'Cr' ?></span>
                                    <?php elseif ($run < -0.005): ?>
                                        <span class="small text-success">Adv</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-dark fw-bold">
                        <td colspan="4" class="text-end text-white">Net Closing Outstanding:</td>
                        <td class="text-end text-white"><?= formatCurrency($s['period_billed']) ?></td>
                        <td class="text-end text-success"><?= formatCurrency((float)$s['period_paid'] + (float)$s['period_returns']) ?></td>
                        <td class="text-end text-warning fs-6">
                            <?= formatCurrency(abs((float)$s['closing_outstanding'])) ?>
                            <?php if ((float)$s['closing_outstanding'] > 0.005): ?>
                                <span class="small"><?= $isReceivable ? 'Dr' : 'Cr' ?></span>
                            <?php elseif ((float)$s['closing_outstanding'] < -0.005): ?>
                                <span class="small">Adv</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- 2. Purchase / Sales Vouchers Breakdown -->
<div class="card-custom mb-3">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-bold">
            <i class="bi bi-file-earmark-text text-primary me-1"></i>
            <?= $billLabel ?> (<?= count($vouchers) ?>)
        </span>
        <span class="small text-muted">Voucher-wise Amount, Paid, Outstanding &amp; Status</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 detail-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 55px;">#</th>
                        <th>Voucher #</th>
                        <th>Date</th>
                        <th>Due Date</th>
                        <th class="text-end">Voucher Amount</th>
                        <th class="text-end">Paid Amount</th>
                        <th class="text-end">Outstanding Balance</th>
                        <th class="text-center">Payment Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $vTotal = 0.0;
                    $vPaidTotal = 0.0;
                    $vOutTotal = 0.0;
                    ?>
                    <?php if (empty($vouchers)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted small">
                                No <?= strtolower($billLabel) ?> found in the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($vouchers as $idx => $v):
                            $vAmt = (float)$v['voucher_amount'];
                            $pAmt = (float)$v['paid_amount'];
                            $oAmt = (float)$v['outstanding_amount'];
                            $vTotal += $vAmt;
                            $vPaidTotal += $pAmt;
                            $vOutTotal += $oAmt;
                            $st = (string)$v['payment_status'];
                            $overdueDays = (int)($v['overdue_days'] ?? 0);
                        ?>
                            <tr>
                                <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                                <td>
                                    <a href="<?= url($voucherViewPrefix . (int)$v['id']) ?>" class="fw-bold text-decoration-none">
                                        <?= e($v['voucher_number']) ?>
                                    </a>
                                    <?php if (!$isReceivable && !empty($v['reference_no'])): ?>
                                        <div class="text-muted" style="font-size: 11px;">Sup Inv: <?= e($v['reference_no']) ?></div>
                                    <?php elseif ($isReceivable && !empty($v['reference_no'])): ?>
                                        <div class="text-muted" style="font-size: 11px;">Ref: <?= e($v['reference_no']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= formatDate($v['voucher_date']) ?></td>
                                <td class="text-nowrap">
                                    <?php if (!empty($v['due_date'])): ?>
                                        <?= formatDate($v['due_date']) ?>
                                        <?php if ($overdueDays > 0): ?>
                                            <span class="badge bg-danger-subtle text-danger ms-1" style="font-size: 10px;"><?= $overdueDays ?>d overdue</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= formatCurrency($vAmt, false) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($pAmt, false) ?></td>
                                <td class="text-end fw-bold <?= $oAmt > 0.005 ? $accentClass : 'text-muted' ?>"><?= formatCurrency($oAmt, false) ?></td>
                                <td class="text-center">
                                    <?php if ($st === 'paid'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Paid</span>
                                    <?php elseif ($st === 'partial'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partially Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Unpaid</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($vouchers)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="4" class="text-end">Total <?= $billLabel ?>:</td>
                        <td class="text-end"><?= formatCurrency($vTotal) ?></td>
                        <td class="text-end text-success"><?= formatCurrency($vPaidTotal) ?></td>
                        <td class="text-end <?= $accentClass ?>"><?= formatCurrency($vOutTotal) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- 3. Payment / Receipt Entries -->
<div class="card-custom<?= !empty($returns) ? ' mb-3' : '' ?>">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-bold">
            <i class="bi bi-wallet2 text-success me-1"></i>
            <?= $paymentLabel ?> (<?= count($payments) ?>)
        </span>
        <span class="small text-muted"><?= $isReceivable ? 'Receipts recorded from customer' : 'Payments made to supplier' ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 detail-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 55px;">#</th>
                        <th><?= $isReceivable ? 'Receipt #' : 'Payment #' ?></th>
                        <th>Date</th>
                        <th>Mode</th>
                        <th>Reference / Notes</th>
                        <th class="text-end" style="width: 180px;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $pmtSum = 0.0; ?>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-3 text-muted small">
                                No separate <?= strtolower($paymentLabel) ?> recorded in the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $idx => $pmt):
                            $amt = (float)$pmt['amount'];
                            $pmtSum += $amt;
                        ?>
                            <tr>
                                <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                                <td class="fw-bold"><?= e($pmt['voucher_number']) ?></td>
                                <td class="text-nowrap"><?= formatDate($pmt['voucher_date']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= strtoupper(e($pmt['payment_mode'] ?: 'CASH')) ?></span></td>
                                <td class="small text-muted">
                                    <?= e(trim(($pmt['reference_number'] ? 'Ref: ' . $pmt['reference_number'] : '') . ($pmt['notes'] ? ($pmt['reference_number'] ? ' · ' : '') . $pmt['notes'] : '')) ?: '-') ?>
                                </td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($amt, false) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($payments)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="5" class="text-end">Total <?= $paymentLabel ?>:</td>
                        <td class="text-end text-success"><?= formatCurrency($pmtSum) ?></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- 4. Returns / Debit or Credit Notes (shown only when present in period) -->
<?php if (!empty($returns)): ?>
<div class="card-custom">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <span class="fw-bold">
            <i class="bi bi-arrow-return-left text-info me-1"></i>
            <?= $isReceivable ? 'Sales Returns / Credit Notes' : 'Purchase Returns / Debit Notes' ?> (<?= count($returns) ?>)
        </span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 detail-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 55px;">#</th>
                        <th>Return #</th>
                        <th>Date</th>
                        <th>Reason</th>
                        <th class="text-end" style="width: 180px;">Adjusted Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $retSum = 0.0; foreach ($returns as $idx => $ret): $amt = (float)$ret['amount']; $retSum += $amt; ?>
                        <tr>
                            <td class="text-center text-muted small"><?= $idx + 1 ?></td>
                            <td class="fw-bold"><?= e($ret['voucher_number']) ?></td>
                            <td class="text-nowrap"><?= formatDate($ret['voucher_date']) ?></td>
                            <td class="small text-muted"><?= e($ret['reason'] ?: '-') ?></td>
                            <td class="text-end fw-bold text-success"><?= formatCurrency($amt, false) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="4" class="text-end">Total Returns Adjusted:</td>
                        <td class="text-end text-success"><?= formatCurrency($retSum) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
