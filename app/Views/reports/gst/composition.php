<?php
use App\Services\GstCompositionService;

$isCompActive = !empty($config['is_composition']);
$catLabel = !empty($config['composition_category'])
    ? (GstCompositionService::CATEGORY_LABELS[$config['composition_category']] ?? $config['composition_category'])
    : 'Not Configured (Regular GST)';
$exportUrl = url('/reports/gst/composition/export')
    . '?tab=' . urlencode($activeTab)
    . '&fy_id=' . (int)$selectedFyId
    . '&quarter=' . urlencode($selectedQuarter)
    . '&start_date=' . urlencode($startDate)
    . '&end_date=' . urlencode($endDate);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-layers-fill me-2 text-primary"></i>
            GST Composition Scheme Working Reports
            <?php if ($isCompActive): ?>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fs-6 align-middle ms-1">
                    <?= e($catLabel) ?> (<?= number_format((float)($config['effective_rate'] ?? 0), 2) ?>%)
                </span>
            <?php endif; ?>
        </h4>
        <p class="text-muted small mb-0">
            CMP-08 Quarterly Working, Annual GSTR-4 Working, Turnover, Non-ITC Purchases, Reverse Charge (RCM), Tax Payments &amp; Scheme Transitions
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
        <a href="<?= url('/reports/gst/gstr1') ?>" class="btn btn-outline-secondary btn-sm">GSTR-1</a>
        <a href="<?= url('/reports/gst/gstr3b') ?>" class="btn btn-outline-secondary btn-sm">GSTR-3B</a>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#recordCmp08Modal">
            <i class="bi bi-cash-coin me-1"></i> Record CMP-08 Payment
        </button>
        <a href="<?= e($exportUrl) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV / Excel
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print / PDF
        </button>
    </div>
</div>

<!-- Working-Report Disclaimer -->
<div class="alert alert-warning py-2 px-3 small mb-3 d-flex align-items-center gap-2">
    <i class="bi bi-info-circle-fill fs-5 flex-shrink-0"></i>
    <div>
        <strong>Working Report Notice:</strong> These figures are accounting &amp; statutory working summaries generated from MYSLIP.IN records to assist in preparing <strong>Form GST CMP-08</strong> and <strong>Annual GSTR-4</strong>. MYSLIP.IN does <em>not</em> electronically file returns with GSTN — always verify against GST Portal GSTR-4A / Electronic Cash Ledger before filing.
    </div>
</div>

<!-- Filters Bar -->
<div class="card-custom mb-3 no-print">
    <div class="card-body py-2 px-3">
        <form method="GET" action="<?= url('/reports/gst/composition') ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Financial Year</label>
                <select name="fy_id" class="form-select form-select-sm">
                    <?php foreach ($financialYears as $fy): ?>
                        <option value="<?= (int)$fy['id'] ?>" <?= (int)$fy['id'] === (int)$selectedFyId ? 'selected' : '' ?>>
                            <?= e($fy['fy_name'] ?? $fy['name'] ?? ('FY #' . $fy['id'])) ?> (<?= formatDate($fy['start_date']) ?> – <?= formatDate($fy['end_date']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Quarter (CMP-08)</label>
                <select name="quarter" class="form-select form-select-sm">
                    <?php foreach (['Q1' => 'Q1 (Apr–Jun)', 'Q2' => 'Q2 (Jul–Sep)', 'Q3' => 'Q3 (Oct–Dec)', 'Q4' => 'Q4 (Jan–Mar)'] as $qKey => $qLbl): ?>
                        <option value="<?= $qKey ?>" <?= $selectedQuarter === $qKey ? 'selected' : '' ?>><?= $qLbl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($startDate) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($endDate) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Apply Filters
                </button>
                <a href="<?= url('/settings/company') ?>" class="btn btn-outline-secondary btn-sm" title="Configure GST Composition Rules">
                    <i class="bi bi-gear"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- 10 Report Tabs -->
<ul class="nav nav-pills flex-wrap gap-1 mb-3 no-print">
    <?php foreach ($tabs as $tKey => $tLabel): ?>
        <?php
        $tabUrl = url('/reports/gst/composition')
            . '?tab=' . urlencode($tKey)
            . '&fy_id=' . (int)$selectedFyId
            . '&quarter=' . urlencode($selectedQuarter)
            . '&start_date=' . urlencode($startDate)
            . '&end_date=' . urlencode($endDate);
        ?>
        <li class="nav-item">
            <a class="nav-link btn-sm py-1 px-3 <?= $activeTab === $tKey ? 'active fw-bold' : 'bg-white border text-dark' ?>" href="<?= e($tabUrl) ?>">
                <?= e($tLabel) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<!-- Report Content -->
<?php if ($activeTab === 'cmp08'): ?>
    <?php
    $c = $reportData['calc'] ?? [];
    $payments = $reportData['payments'] ?? [];
    $qPaidTotal = array_sum(array_map(fn($p) => (float)$p['total_paid'], $payments));
    $qBal = max(0.0, round((float)($c['total_tax_payable'] ?? 0) - $qPaidTotal, 2));
    ?>
    <div class="card-custom mb-3">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <span class="fw-bold"><i class="bi bi-file-earmark-check me-1"></i> Form GST CMP-08 Working — <?= e($reportData['quarter_label'] ?? $selectedQuarter) ?></span>
            <span class="badge bg-light text-primary">Section <?= e($c['section'] ?? '10(1)') ?> • Rate <?= number_format((float)($c['total_rate'] ?? 0), 2) ?>% (CGST <?= number_format((float)($c['cgst_rate'] ?? 0), 2) ?>% + SGST <?= number_format((float)($c['sgst_rate'] ?? 0), 2) ?>%)</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-custom mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>CMP-08 Table / Description</th>
                            <th class="text-end">Value (₹)</th>
                            <th class="text-end">IGST (₹)</th>
                            <th class="text-end">CGST (₹)</th>
                            <th class="text-end">SGST (₹)</th>
                            <th class="text-end">Total Tax (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <strong>1. Outward Supplies (including exempt supplies)</strong>
                                <div class="text-muted small">
                                    Gross Bills: ₹<?= formatCurrency($c['gross_sales'] ?? 0, false) ?>
                                    | Less Returns: ₹<?= formatCurrency($c['sales_returns'] ?? 0, false) ?>
                                    | Turnover Base: <strong><?= ($c['turnover_base'] ?? '') === 'taxable_supplies' ? 'Taxable Supplies Only (Trader Rule 7)' : 'Total State Turnover (Taxable + Exempt)' ?></strong>
                                </div>
                            </td>
                            <td class="text-end fw-bold"><?= formatCurrency($c['liable_turnover'] ?? 0, false) ?></td>
                            <td class="text-end text-muted">0.00</td>
                            <td class="text-end text-primary fw-semibold"><?= formatCurrency($c['cgst_liability'] ?? 0, false) ?></td>
                            <td class="text-end text-primary fw-semibold"><?= formatCurrency($c['sgst_liability'] ?? 0, false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($c['composition_tax_total'] ?? 0, false) ?></td>
                        </tr>
                        <tr>
                            <td>
                                <strong>2. Inward Supplies attracting Reverse Charge (RCM u/s 9(3)/9(4))</strong>
                                <div class="text-muted small">Paid 100% in cash; ITC not available under Composition Scheme</div>
                            </td>
                            <td class="text-end"><?= formatCurrency($c['rcm_taxable'] ?? 0, false) ?></td>
                            <td class="text-end"><?= formatCurrency($c['rcm_igst'] ?? 0, false) ?></td>
                            <td class="text-end"><?= formatCurrency($c['rcm_cgst'] ?? 0, false) ?></td>
                            <td class="text-end"><?= formatCurrency($c['rcm_sgst'] ?? 0, false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($c['rcm_tax_total'] ?? 0, false) ?></td>
                        </tr>
                        <tr class="table-dark fw-bold">
                            <td>3. Total Tax Payable for <?= e($selectedQuarter) ?> (1 + 2)</td>
                            <td class="text-end"><?= formatCurrency(($c['liable_turnover'] ?? 0) + ($c['rcm_taxable'] ?? 0), false) ?></td>
                            <td class="text-end"><?= formatCurrency($c['rcm_igst'] ?? 0, false) ?></td>
                            <td class="text-end"><?= formatCurrency(($c['cgst_liability'] ?? 0) + ($c['rcm_cgst'] ?? 0), false) ?></td>
                            <td class="text-end"><?= formatCurrency(($c['sgst_liability'] ?? 0) + ($c['rcm_sgst'] ?? 0), false) ?></td>
                            <td class="text-end fs-6"><?= formatCurrency($c['total_tax_payable'] ?? 0, false) ?></td>
                        </tr>
                        <tr class="table-light">
                            <td colspan="5" class="text-end fw-semibold">Less: CMP-08 Challan Payments Recorded for <?= e($selectedQuarter) ?>:</td>
                            <td class="text-end text-success fw-bold"><?= formatCurrency($qPaidTotal, false) ?></td>
                        </tr>
                        <tr>
                            <td colspan="5" class="text-end fw-bold">Net Balance Payable:</td>
                            <td class="text-end fw-bold <?= $qBal > 0 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($qBal, false) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<?php elseif ($activeTab === 'turnover_summary'): ?>
    <?php $s = $reportData['summary'] ?? []; $invs = $reportData['invoices'] ?? []; ?>
    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Total State Turnover</div><div class="fs-5 fw-bold"><?= formatCurrency($s['total_state_turnover'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Taxable Supplies</div><div class="fs-5 fw-bold text-primary"><?= formatCurrency($s['taxable_supplies'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Exempt / Nil-Rated</div><div class="fs-5 fw-bold text-secondary"><?= formatCurrency($s['exempt_goods'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Est. Composition Tax (<?= number_format((float)($s['total_rate'] ?? 0), 2) ?>%)</div><div class="fs-5 fw-bold text-success"><?= formatCurrency($s['composition_tax_total'] ?? 0) ?></div></div></div>
    </div>
    <div class="card-custom">
        <div class="card-header fw-bold">Bills of Supply Register (<?= count($invs) ?> bills)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-hover table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Bill #</th><th>Date</th><th>Customer</th><th>Place of Supply</th><th>Supply Classification</th><th>E-Com</th><th class="text-end">Net Value (₹)</th><th class="text-end">Grand Total (₹)</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($invs)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">No Composition Bills of Supply in the selected date range.</td></tr>
                    <?php else: foreach ($invs as $inv): ?>
                        <tr>
                            <td><a href="<?= url('/sales/view/' . $inv['id']) ?>" class="fw-bold"><?= e($inv['invoice_number']) ?></a></td>
                            <td><?= formatDate($inv['invoice_date']) ?></td>
                            <td><?= e($inv['customer_name']) ?></td>
                            <td><?= e($inv['place_of_supply']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e(GstCompositionService::SUPPLY_CLASSIFICATIONS[$inv['supply_classification']] ?? $inv['supply_classification']) ?></span></td>
                            <td><?= !empty($inv['is_ecommerce_supply']) ? '<span class="badge bg-info-subtle text-info-emphasis">Yes</span>' : '-' ?></td>
                            <td class="text-end"><?= formatCurrency($inv['taxable_amount'], false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($inv['grand_total'], false) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'category_turnover'): ?>
    <?php $rows = $reportData['rows'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold">Category-wise Supply Classification Turnover</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Supply Classification</th><th class="text-center">Bills</th><th class="text-end">Gross (₹)</th><th class="text-end">Discount (₹)</th><th class="text-end">Net Turnover (₹)</th><th class="text-end">Grand Total (₹)</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No Composition sales recorded in this period.</td></tr>
                    <?php else: foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e(GstCompositionService::SUPPLY_CLASSIFICATIONS[$r['supply_classification']] ?? $r['supply_classification']) ?></td>
                            <td class="text-center"><?= (int)$r['invoice_count'] ?></td>
                            <td class="text-end"><?= formatCurrency($r['gross_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($r['discount_amount'], false) ?></td>
                            <td class="text-end fw-bold text-primary"><?= formatCurrency($r['net_turnover'], false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($r['grand_total'], false) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'quarterly_liability'): ?>
    <?php $quarters = $reportData['quarters'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold">Quarterly Composition Tax Liability (Q1 – Q4)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Quarter</th>
                        <th class="text-end">State Turnover</th>
                        <th class="text-end">Liable Base</th>
                        <th class="text-center">Rate</th>
                        <th class="text-end">CGST</th>
                        <th class="text-end">SGST</th>
                        <th class="text-end">RCM Tax</th>
                        <th class="text-end">Total Payable</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $tState = $tLiab = $tCg = $tSg = $tRcm = $tTot = $tPaid = $tBal = 0.0;
                    foreach ($quarters as $q):
                        $tState += (float)$q['total_state_turnover'];
                        $tLiab += (float)$q['liable_turnover'];
                        $tCg += (float)$q['cgst_liability'];
                        $tSg += (float)$q['sgst_liability'];
                        $tRcm += (float)$q['rcm_tax_total'];
                        $tTot += (float)$q['total_tax_payable'];
                        $tPaid += (float)$q['amount_paid'];
                        $tBal += (float)$q['balance_payable'];
                    ?>
                    <tr>
                        <td class="fw-bold"><?= e($q['quarter_label']) ?></td>
                        <td class="text-end"><?= formatCurrency($q['total_state_turnover'], false) ?></td>
                        <td class="text-end fw-semibold"><?= formatCurrency($q['liable_turnover'], false) ?></td>
                        <td class="text-center"><?= number_format((float)$q['total_rate'], 2) ?>%</td>
                        <td class="text-end"><?= formatCurrency($q['cgst_liability'], false) ?></td>
                        <td class="text-end"><?= formatCurrency($q['sgst_liability'], false) ?></td>
                        <td class="text-end"><?= formatCurrency($q['rcm_tax_total'], false) ?></td>
                        <td class="text-end fw-bold"><?= formatCurrency($q['total_tax_payable'], false) ?></td>
                        <td class="text-end text-success fw-semibold"><?= formatCurrency($q['amount_paid'], false) ?></td>
                        <td class="text-end fw-bold <?= $q['balance_payable'] > 0 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($q['balance_payable'], false) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td>Financial Year Total</td>
                        <td class="text-end"><?= formatCurrency($tState, false) ?></td>
                        <td class="text-end"><?= formatCurrency($tLiab, false) ?></td>
                        <td></td>
                        <td class="text-end"><?= formatCurrency($tCg, false) ?></td>
                        <td class="text-end"><?= formatCurrency($tSg, false) ?></td>
                        <td class="text-end"><?= formatCurrency($tRcm, false) ?></td>
                        <td class="text-end"><?= formatCurrency($tTot, false) ?></td>
                        <td class="text-end text-success"><?= formatCurrency($tPaid, false) ?></td>
                        <td class="text-end <?= $tBal > 0 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($tBal, false) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'gstr4'): ?>
    <?php
    $ann = $reportData['annual'] ?? [];
    $inw = $reportData['inward_summary'] ?? [];
    $paidFy = (float)($reportData['total_paid_fy'] ?? 0);
    ?>
    <div class="card-custom mb-3">
        <div class="card-header bg-dark text-white fw-bold">Annual GSTR-4 Working — Table 6 (Outward Liability Summary)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Description</th><th class="text-end">Turnover / Base (₹)</th><th class="text-center">Rate</th><th class="text-end">CGST (₹)</th><th class="text-end">SGST (₹)</th><th class="text-end">Total Tax (₹)</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Outward Supplies (Composition — <?= e($ann['category_label'] ?? '') ?>)</strong></td>
                        <td class="text-end fw-bold"><?= formatCurrency($ann['liable_turnover'] ?? 0, false) ?></td>
                        <td class="text-center"><?= number_format((float)($ann['total_rate'] ?? 0), 2) ?>%</td>
                        <td class="text-end"><?= formatCurrency($ann['cgst_liability'] ?? 0, false) ?></td>
                        <td class="text-end"><?= formatCurrency($ann['sgst_liability'] ?? 0, false) ?></td>
                        <td class="text-end fw-bold"><?= formatCurrency($ann['composition_tax_total'] ?? 0, false) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Inward Supplies attracting Reverse Charge (RCM)</strong></td>
                        <td class="text-end"><?= formatCurrency($ann['rcm_taxable'] ?? 0, false) ?></td>
                        <td class="text-center">RCM</td>
                        <td class="text-end"><?= formatCurrency($ann['rcm_cgst'] ?? 0, false) ?></td>
                        <td class="text-end"><?= formatCurrency($ann['rcm_sgst'] ?? 0, false) ?></td>
                        <td class="text-end fw-bold"><?= formatCurrency($ann['rcm_tax_total'] ?? 0, false) ?></td>
                    </tr>
                    <tr class="table-light fw-bold">
                        <td colspan="5">Total Annual Liability vs Total CMP-08 Paid (₹<?= formatCurrency($paidFy, false) ?>) — Net Annual Balance:</td>
                        <td class="text-end <?= (($ann['total_tax_payable'] ?? 0) - $paidFy) > 0 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency(max(0, ($ann['total_tax_payable'] ?? 0) - $paidFy), false) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-custom">
        <div class="card-header fw-bold">Annual GSTR-4 Working — Table 4A / 4B (Inward Supplies Summary — No ITC Eligible)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Supplier Category</th><th class="text-center">RCM</th><th class="text-center">Bills</th><th class="text-end">Taxable (₹)</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">Landed Total</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($inw)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">No inward purchases recorded in this Financial Year.</td></tr>
                    <?php else: foreach ($inw as $row): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($row['supplier_type']) ?></td>
                            <td class="text-center"><?= !empty($row['is_reverse_charge']) ? '<span class="badge bg-danger-subtle text-danger">Yes</span>' : 'No' ?></td>
                            <td class="text-center"><?= (int)$row['bill_count'] ?></td>
                            <td class="text-end"><?= formatCurrency($row['taxable_value'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($row['cgst_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($row['sgst_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($row['igst_amount'], false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($row['grand_total'], false) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'purchase_no_itc'): ?>
    <?php $rows = $reportData['rows'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold">Purchase GST Summary — ITC Not Eligible (Composition Landed Cost)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-hover table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Purchase #</th><th>Supplier Inv</th><th>Date</th><th>Vendor</th><th>GSTIN</th><th class="text-end">Taxable</th><th class="text-end">Non-ITC GST</th><th class="text-end">Landed Cost Total</th><th class="text-center">ITC Status</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No non-ITC / Composition purchase bills in this period.</td></tr>
                    <?php else: foreach ($rows as $r): ?>
                        <tr>
                            <td><a href="<?= url('/purchases/view/' . $r['id']) ?>" class="fw-bold"><?= e($r['purchase_number']) ?></a></td>
                            <td><?= e($r['supplier_invoice_number'] ?: '-') ?></td>
                            <td><?= formatDate($r['purchase_date']) ?></td>
                            <td><?= e($r['vendor_name']) ?></td>
                            <td><span class="small font-monospace"><?= e($r['vendor_gstin'] ?: 'Unregistered') ?></span></td>
                            <td class="text-end"><?= formatCurrency($r['taxable_amount'], false) ?></td>
                            <td class="text-end text-warning fw-semibold"><?= formatCurrency($r['total_tax_amount'], false) ?></td>
                            <td class="text-end fw-bold"><?= formatCurrency($r['grand_total'], false) ?></td>
                            <td class="text-center"><span class="badge bg-secondary-subtle text-secondary">Not Eligible (Cost)</span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'reverse_charge'): ?>
    <?php $rows = $reportData['rows'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold">Reverse Charge (RCM) Liability Summary — Section 9(3) / 9(4)</div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Purchase #</th><th>Date</th><th>Vendor</th><th>GSTIN</th><th class="text-end">Taxable (₹)</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">IGST</th><th class="text-end">RCM Tax Payable (₹)</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No Reverse Charge (RCM) inward bills recorded in this period.</td></tr>
                    <?php else: foreach ($rows as $r): $rcmAmt = (float)$r['rcm_tax_amount'] > 0 ? (float)$r['rcm_tax_amount'] : (float)$r['total_tax_amount']; ?>
                        <tr>
                            <td><a href="<?= url('/purchases/view/' . $r['id']) ?>" class="fw-bold"><?= e($r['purchase_number']) ?></a></td>
                            <td><?= formatDate($r['purchase_date']) ?></td>
                            <td><?= e($r['vendor_name']) ?></td>
                            <td><?= e($r['vendor_gstin'] ?: 'Unregistered') ?></td>
                            <td class="text-end"><?= formatCurrency($r['taxable_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($r['cgst_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($r['sgst_amount'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($r['igst_amount'], false) ?></td>
                            <td class="text-end fw-bold text-danger"><?= formatCurrency($rcmAmt, false) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'payment_history'): ?>
    <?php $rows = $reportData['rows'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold d-flex justify-content-between align-items-center">
            <span>Composition Tax &amp; CMP-08 Payment History</span>
            <button type="button" class="btn btn-sm btn-success no-print" data-bs-toggle="modal" data-bs-target="#recordCmp08Modal">+ Record Payment</button>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Quarter</th><th>Date</th><th>Challan / CPIN</th><th>ARN</th><th>Mode</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">RCM</th><th class="text-end">Total Paid</th><th>Status</th><th class="no-print">Action</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="11" class="text-center py-4 text-muted">No CMP-08 payments recorded yet for this Financial Year.</td></tr>
                    <?php else: foreach ($rows as $r): $rcmP = (float)$r['rcm_igst_paid'] + (float)$r['rcm_cgst_paid'] + (float)$r['rcm_sgst_paid']; ?>
                        <tr>
                            <td class="fw-bold"><?= e($r['quarter']) ?></td>
                            <td><?= formatDate($r['payment_date']) ?></td>
                            <td><?= e($r['challan_no'] ?: '-') ?></td>
                            <td><?= e($r['arn_no'] ?: '-') ?></td>
                            <td class="text-uppercase small"><?= e($r['payment_mode']) ?></td>
                            <td class="text-end"><?= formatCurrency($r['cgst_paid'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($r['sgst_paid'], false) ?></td>
                            <td class="text-end"><?= formatCurrency($rcmP, false) ?></td>
                            <td class="text-end fw-bold text-success"><?= formatCurrency($r['total_paid'], false) ?></td>
                            <td><span class="badge <?= $r['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>"><?= strtoupper(e($r['status'])) ?></span></td>
                            <td class="no-print">
                                <?php if ($r['status'] === 'active'): ?>
                                    <form method="POST" action="<?= url('/reports/gst/composition/payment/cancel/' . $r['id']) ?>" onsubmit="return confirm('Reverse this CMP-08 payment and cancel its accounting voucher?');">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2">Reverse</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">Reversed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'eligibility_turnover'): ?>
    <?php $ev = $reportData['eval'] ?? []; ?>
    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Statutory PAN Limit</div><div class="fs-5 fw-bold"><?= formatCurrency($ev['threshold'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Current FY PAN Aggregate</div><div class="fs-5 fw-bold text-primary"><?= formatCurrency($ev['curr_fy_pan_turnover'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Remaining Headroom</div><div class="fs-5 fw-bold <?= ($ev['remaining_headroom'] ?? 0) <= 0 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($ev['remaining_headroom'] ?? 0) ?></div></div></div>
        <div class="col-md-3"><div class="card-custom p-3"><div class="small text-muted">Eligibility Status</div><div class="fs-5 fw-bold text-uppercase <?= ($ev['status'] ?? '') === 'ineligible' ? 'text-danger' : (($ev['status'] ?? '') === 'warning' ? 'text-warning' : 'text-success') ?>"><?= e($ev['status'] ?? 'eligible') ?></div></div></div>
    </div>
    <div class="card-custom p-3">
        <h6 class="fw-bold mb-2">Statutory Checks, PAN Verification &amp; Section 10(1) Mixed-Service Cap</h6>
        <p class="small mb-2">
            Section 10(1) Ancillary Services Used: <strong><?= formatCurrency($ev['curr_fy_ancillary_services'] ?? 0) ?></strong>
            / Permitted Limit: <strong><?= formatCurrency($ev['mixed_service_limit'] ?? 0) ?></strong>
            (10% of preceding FY State turnover or ₹5,00,000, whichever is higher).
        </p>
        <?php if (!empty($ev['errors'])): ?>
            <div class="alert alert-danger py-2 small mb-2"><strong>Blocking Ineligibility Findings:</strong><ul class="mb-0"><?php foreach ($ev['errors'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <?php if (!empty($ev['warnings'])): ?>
            <div class="alert alert-warning py-2 small mb-0"><strong>Advisories &amp; Manual PAN Verification Warnings:</strong><ul class="mb-0"><?php foreach ($ev['warnings'] as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
    </div>

<?php elseif ($activeTab === 'transitions'): ?>
    <?php $rows = $reportData['rows'] ?? []; ?>
    <div class="card-custom">
        <div class="card-header fw-bold d-flex justify-content-between align-items-center">
            <span>GST Scheme Transition Audit Trail (Regular ↔ Composition)</span>
            <a href="<?= url('/settings/company') ?>" class="btn btn-sm btn-outline-primary no-print">Record Transition in Company Settings</a>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-custom mb-0">
                <thead class="table-light">
                    <tr><th>Effective Date</th><th>From</th><th>To</th><th>New Category</th><th>Form</th><th>Portal Ref / ARN</th><th class="text-end">Opening Stock</th><th class="text-end">ITC-03 Reversal</th><th>Remarks</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No GST scheme transitions recorded for this company.</td></tr>
                    <?php else: foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-bold"><?= formatDate($r['effective_date']) ?></td>
                            <td class="text-uppercase"><?= e($r['previous_type']) ?></td>
                            <td class="text-uppercase fw-bold text-primary"><?= e($r['new_type']) ?></td>
                            <td><?= $r['new_category'] ? e(GstCompositionService::CATEGORY_LABELS[$r['new_category']] ?? $r['new_category']) : '-' ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($r['compliance_form']) ?></span></td>
                            <td><?= e($r['portal_reference'] ?: '-') ?></td>
                            <td class="text-end"><?= formatCurrency($r['opening_stock_value'], false) ?></td>
                            <td class="text-end text-danger fw-semibold"><?= formatCurrency($r['itc_reversal_amount'], false) ?> <?= !empty($r['itc_reversal_posted']) ? '<span class="badge bg-success ms-1">Posted</span>' : '' ?></td>
                            <td class="small"><?= e($r['remarks'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Record CMP-08 Payment Modal -->
<div class="modal fade no-print" id="recordCmp08Modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-cash-coin me-2"></i>Record CMP-08 / Composition Tax Payment</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= url('/reports/gst/composition/payment') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="financial_year_id" value="<?= (int)$selectedFyId ?>">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Quarter *</label>
                            <select name="quarter" class="form-select form-select-sm" required>
                                <?php foreach (['Q1', 'Q2', 'Q3', 'Q4', 'ANNUAL'] as $qOpt): ?>
                                    <option value="<?= $qOpt ?>" <?= $selectedQuarter === $qOpt ? 'selected' : '' ?>><?= $qOpt ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Payment Date *</label>
                            <input type="date" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Payment Mode</label>
                            <select name="payment_mode" class="form-select form-select-sm">
                                <option value="bank">Bank / Electronic Cash Ledger</option>
                                <option value="upi">UPI / NetBanking</option>
                                <option value="cash">Cash</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">GST Challan / CPIN No</label>
                            <input type="text" name="challan_no" class="form-control form-control-sm" placeholder="e.g. 26120001234567">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">CMP-08 ARN</label>
                            <input type="text" name="arn_no" class="form-control form-control-sm" placeholder="Optional portal ARN">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Composition CGST Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="cgst_paid" class="form-control form-control-sm text-end" value="<?= isset($reportData['calc']['cgst_liability']) ? number_format((float)$reportData['calc']['cgst_liability'], 2, '.', '') : '0.00' ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Composition SGST Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="sgst_paid" class="form-control form-control-sm text-end" value="<?= isset($reportData['calc']['sgst_liability']) ? number_format((float)$reportData['calc']['sgst_liability'], 2, '.', '') : '0.00' ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Interest / Late Fee (₹)</label>
                            <input type="number" step="0.01" min="0" name="interest_late_fee" class="form-control form-control-sm text-end" value="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">RCM IGST Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="rcm_igst_paid" class="form-control form-control-sm text-end" value="<?= isset($reportData['calc']['rcm_igst']) ? number_format((float)$reportData['calc']['rcm_igst'], 2, '.', '') : '0.00' ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">RCM CGST Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="rcm_cgst_paid" class="form-control form-control-sm text-end" value="<?= isset($reportData['calc']['rcm_cgst']) ? number_format((float)$reportData['calc']['rcm_cgst'], 2, '.', '') : '0.00' ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">RCM SGST Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="rcm_sgst_paid" class="form-control form-control-sm text-end" value="<?= isset($reportData['calc']['rcm_sgst']) ? number_format((float)$reportData['calc']['rcm_sgst'], 2, '.', '') : '0.00' ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Remarks / Notes</label>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional challan remarks...">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-bold px-3">Post Payment &amp; Accounting Entry</button>
                </div>
            </form>
        </div>
    </div>
</div>
