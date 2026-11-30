<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$backUrl = url('/reports/sales/profit' . (!empty($returnQueryString) ? '?' . $returnQueryString : ''));
?>

<style>
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
        font-size: 10pt;
    }
    .d-print-none,
    .app-sidebar,
    .navbar,
    .header-area,
    .btn {
        display: none !important;
    }
    .app-content {
        margin: 0 !important;
        padding: 0 !important;
    }
    .print-only-header {
        display: block !important;
        margin-bottom: 20px;
    }
    .table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    .table th, .table td {
        border: 1px solid #cccccc !important;
        padding: 4px 6px !important;
    }
}
.print-only-header {
    display: none;
}
.clickable-item {
    color: #0d6efd;
    font-weight: 600;
    text-decoration: none;
}
.clickable-item:hover {
    color: #0a58ca;
    text-decoration: underline !important;
}
</style>

<!-- Print Only Header -->
<div class="print-only-header">
    <div class="text-center pb-2 border-bottom">
        <h3 class="fw-bold mb-0"><?= e($companyName) ?></h3>
        <h5 class="text-secondary mb-1">Item-wise Profit Details: Invoice <?= e($sale['invoice_number']) ?></h5>
        <div class="small text-muted">
            Date: <?= date('d-m-Y', strtotime($sale['invoice_date'])) ?> | Customer: <?= e($sale['customer_name']) ?> | Printed on <?= date('d M Y, h:i A') ?>
        </div>
    </div>
</div>

<!-- Header -->
<div class="d-flex justify-content-between align-items-center mb-3 d-print-none">
    <div>
        <h4 class="fw-bold mb-1 text-primary">
            <i class="bi bi-receipt-cutoff me-2"></i> Item-wise Profit Details: <span class="text-dark font-monospace"><?= e($sale['invoice_number']) ?></span>
        </h4>
        <p class="text-muted small mb-0">Detailed profitability breakdown by invoice line items with proportional bill discount allocation and COGS calculation</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Profit Report
        </a>
        <a href="<?= url('/sales/view/' . (int)$sale['id']) ?>" class="btn btn-outline-primary btn-sm" target="_blank" title="View original sales bill">
            <i class="bi bi-box-arrow-up-right me-1"></i> View Bill
        </a>
        <a href="<?= url('/invoices/print/' . (int)$sale['id']) ?>" class="btn btn-outline-dark btn-sm" target="_blank" title="Print Invoice">
            <i class="bi bi-printer me-1"></i> Print Bill
        </a>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()" title="Print Profit Sheet">
            <i class="bi bi-printer me-1"></i> Print Profit Sheet
        </button>
        <a href="<?= url('/reports/sales/profit/invoice/' . (int)$sale['id'] . '/export') ?>" class="btn btn-success btn-sm fw-semibold shadow-sm" title="Export to Excel (CSV)">
            <i class="bi bi-file-earmark-excel me-1"></i> Export Excel
        </a>
    </div>
</div>

<!-- 1. Invoice Meta Header Card -->
<div class="card-custom mb-3">
    <div class="card-body p-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-4 border-end">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-3 bg-primary-subtle text-primary rounded-3 fs-3">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark font-monospace mb-1"><?= e($sale['invoice_number']) ?></h5>
                        <div class="small text-muted">
                            Date: <strong class="text-dark"><?= date('d-m-Y', strtotime($sale['invoice_date'])) ?></strong>
                        </div>
                        <div class="small text-muted">
                            Billed By: <strong class="text-dark"><?= e($sale['created_by_name'] ?: 'Admin') ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4 border-end">
                <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Customer Information</div>
                <h6 class="fw-bold text-dark mt-1 mb-1"><?= e($sale['customer_name']) ?></h6>
                <div class="small text-muted font-monospace">
                    <?= $sale['customer_code'] ? 'Code: <strong class="text-dark">' . e($sale['customer_code']) . '</strong> | ' : '' ?>
                    <?= $sale['customer_mobile'] ? 'Mobile: ' . e($sale['customer_mobile']) : '' ?>
                </div>
                <div class="small text-muted">
                    Payment: <span class="badge bg-light text-dark border text-uppercase"><?= e($sale['payment_mode']) ?></span>
                    <span class="badge bg-<?= $sale['payment_status'] === 'paid' ? 'success' : ($sale['payment_status'] === 'partial' ? 'warning' : 'danger') ?>-subtle text-<?= $sale['payment_status'] === 'paid' ? 'success' : ($sale['payment_status'] === 'partial' ? 'warning-emphasis' : 'danger') ?> border ms-1 text-capitalize">
                        <?= e($sale['payment_status']) ?>
                    </span>
                </div>
            </div>

            <div class="col-md-4">
                <div class="row g-2 text-center">
                    <div class="col-6">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Invoice Total</div>
                        <div class="fs-5 fw-bold text-primary mt-1">₹ <?= number_format((float)$sale['grand_total'], 2) ?></div>
                    </div>
                    <div class="col-6 border-start">
                        <div class="small text-muted text-uppercase fw-semibold" style="font-size: 11px;">Gross Profit</div>
                        <div class="fs-5 fw-bold text-success mt-1">₹ <?= number_format((float)$finalGrossProfit, 2) ?></div>
                        <div class="badge bg-primary-subtle text-primary border" style="font-size: 10px;"><?= number_format((float)$finalMargin, 2) ?>% Margin</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Item-wise Profit Table -->
<div class="card-custom mb-3">
    <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0 text-dark">
            <i class="bi bi-list-check me-1 text-primary"></i> Line Item Profitability Breakdown
        </h6>
        <span class="badge bg-secondary"><?= count($lines) ?> Items</span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th style="width: 45px;" class="text-center">#</th>
                        <th style="width: 100px;">Item Code</th>
                        <th style="min-width: 180px;">Item Name</th>
                        <th style="width: 65px;" class="text-center">Unit</th>
                        <th style="width: 85px;" class="text-end">Qty Sold</th>
                        <th style="width: 95px;" class="text-end">Sales Rate</th>
                        <th style="width: 105px;" class="text-end">Gross Sales</th>
                        <th style="width: 90px;" class="text-end text-muted">Item Disc</th>
                        <th style="width: 95px;" class="text-end text-muted">Alloc Disc</th>
                        <th style="width: 110px;" class="text-end text-dark fw-bold">Net Sales</th>
                        <th style="width: 95px;" class="text-end text-secondary">Cost Rate</th>
                        <th style="width: 105px;" class="text-end text-secondary">COGS</th>
                        <th style="width: 120px;" class="text-end text-success bg-success-subtle fw-bold">Gross Profit</th>
                        <th style="width: 95px;" class="text-end text-primary bg-primary-subtle fw-bold">Margin (%)</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php 
                    $totQty = 0.000;
                    $totGross = 0.00;
                    $totItemDisc = 0.00;
                    $totAllocDisc = 0.00;
                    $totNetSales = 0.00;
                    $totCogs = 0.00;
                    $totGrossProfit = 0.00;

                    foreach ($lines as $idx => $line): 
                        $profit = (float)$line['line_gross_profit'];
                        $margin = (float)$line['line_margin'];
                        $profitClass = $profit > 0 ? 'text-success' : ($profit < 0 ? 'text-danger' : 'text-muted');
                        $marginClass = $margin > 0 ? 'text-primary' : ($margin < 0 ? 'text-danger' : 'text-muted');

                        $totQty += (float)$line['quantity'];
                        $totGross += (float)$line['line_gross'];
                        $totItemDisc += (float)$line['discount_amount'];
                        $totAllocDisc += (float)$line['allocated_bill_discount'];
                        $totNetSales += (float)$line['line_net_sales'];
                        $totCogs += (float)$line['line_cogs'];
                        $totGrossProfit += $profit;
                    ?>
                        <tr>
                            <td class="text-center text-muted fw-semibold"><?= $idx + 1 ?></td>
                            
                            <td class="font-monospace text-secondary">
                                <?= e($line['item_code'] ?: '-') ?>
                            </td>

                            <!-- Item Name (Clickable to Stock History Ledger) -->
                            <td>
                                <a href="<?= url('/reports/stock/history/' . (int)$line['item_id']) ?>" class="clickable-item d-inline-flex align-items-center gap-1" title="Click to view Stock Transaction Ledger">
                                    <span><?= e($line['item_name']) ?></span>
                                    <i class="bi bi-clock-history text-muted small ms-1" style="font-size: 0.75rem;" title="View stock ledger"></i>
                                </a>
                            </td>

                            <td class="text-center"><span class="badge bg-light text-dark border px-2"><?= e($line['unit_short_name'] ?: 'PCS') ?></span></td>

                            <td class="text-end font-monospace">
                                <?= number_format((float)$line['quantity'], 3) ?>
                            </td>

                            <td class="text-end font-monospace">
                                ₹ <?= number_format((float)$line['rate'], 2) ?>
                            </td>

                            <td class="text-end font-monospace text-secondary">
                                ₹ <?= number_format((float)$line['line_gross'], 2) ?>
                            </td>

                            <td class="text-end font-monospace text-muted">
                                <?= (float)$line['discount_amount'] > 0 ? '₹ ' . number_format((float)$line['discount_amount'], 2) : '-' ?>
                            </td>

                            <td class="text-end font-monospace text-muted">
                                <?= (float)$line['allocated_bill_discount'] > 0 ? '₹ ' . number_format((float)$line['allocated_bill_discount'], 2) : '-' ?>
                            </td>

                            <!-- Net Sales Amount -->
                            <td class="text-end font-monospace text-dark fw-bold">
                                ₹ <?= number_format((float)$line['line_net_sales'], 2) ?>
                            </td>

                            <!-- Cost Rate Applied -->
                            <td class="text-end font-monospace text-secondary">
                                ₹ <?= number_format((float)$line['cost_rate_applied'], 2) ?>
                            </td>

                            <!-- Cost of Goods Sold -->
                            <td class="text-end font-monospace text-secondary">
                                ₹ <?= number_format((float)$line['line_cogs'], 2) ?>
                            </td>

                            <!-- Line Gross Profit -->
                            <td class="text-end font-monospace fw-bold <?= $profitClass ?> bg-success-subtle fs-6">
                                ₹ <?= number_format($profit, 2) ?>
                            </td>

                            <!-- Margin % -->
                            <td class="text-end font-monospace fw-bold <?= $marginClass ?> bg-primary-subtle">
                                <?= number_format($margin, 2) ?>%
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>

                <!-- Table Summary Footer -->
                <tfoot class="table-light border-top border-2 fw-bold small">
                    <tr>
                        <td colspan="4" class="text-uppercase text-end pe-3">Line Items Subtotal:</td>
                        <td class="text-end font-monospace"><?= number_format($totQty, 3) ?></td>
                        <td class="text-end">-</td>
                        <td class="text-end font-monospace">₹ <?= number_format($totGross, 2) ?></td>
                        <td class="text-end font-monospace text-muted">₹ <?= number_format($totItemDisc, 2) ?></td>
                        <td class="text-end font-monospace text-muted">₹ <?= number_format($totAllocDisc, 2) ?></td>
                        <td class="text-end font-monospace text-dark fs-6">₹ <?= number_format($totNetSales, 2) ?></td>
                        <td class="text-end">-</td>
                        <td class="text-end font-monospace text-secondary">₹ <?= number_format($totCogs, 2) ?></td>
                        <td class="text-end font-monospace text-success fs-6 bg-success-subtle">₹ <?= number_format($totGrossProfit, 2) ?></td>
                        <td class="text-end font-monospace text-primary bg-primary-subtle">
                            <?= $totNetSales > 0 ? number_format(round(($totGrossProfit / $totNetSales) * 100, 2), 2) : '0.00' ?>%
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- 3. Invoice-level Profit Reconciliation Card -->
<div class="row g-3 mb-4">
    <!-- Left: Calculation & Return Deductions -->
    <div class="col-md-7">
        <?php if (!empty($returns)): ?>
            <div class="card-custom h-100">
                <div class="card-header bg-warning-subtle text-warning-emphasis py-2 px-3 fw-bold small">
                    <i class="bi bi-arrow-return-left me-1"></i> Sales Returns &amp; Cost Reversal
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Return Date</th>
                                    <th>Return #</th>
                                    <th>Reason</th>
                                    <th class="text-end">Returned Taxable</th>
                                    <th class="text-end">Cost Reversal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($returns as $ret): ?>
                                    <tr>
                                        <td><?= date('d-m-Y', strtotime($ret['return_date'])) ?></td>
                                        <td><a href="<?= url('/returns') ?>" class="clickable-item font-monospace"><?= e($ret['return_number']) ?></a></td>
                                        <td class="text-muted small"><?= e($ret['reason'] ?: '-') ?></td>
                                        <td class="text-end font-monospace text-warning-emphasis fw-bold">₹ <?= number_format((float)$ret['taxable_amount'], 2) ?></td>
                                        <td class="text-end font-monospace text-secondary">₹ <?= number_format((float)$ret['return_cogs'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card-custom h-100 p-3 bg-light">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-shield-check text-success fs-4"></i>
                    <h6 class="fw-bold text-dark mb-0">Valuation &amp; Cost Verification</h6>
                </div>
                <p class="small text-muted mb-2">
                    Item costs are pulled directly from actual historical purchase rates and weighted average cost rules recorded in your inventory master.
                </p>
                <ul class="small text-muted mb-0 ps-3">
                    <li>Invoice-level bill discount (₹ <?= number_format((float)$sale['bill_discount_amount'], 2) ?>) was allocated proportionally to all invoice items.</li>
                    <li>No active sales return recorded against this invoice.</li>
                    <li>GST (₹ <?= number_format((float)$sale['total_tax_amount'], 2) ?>) is excluded from revenue calculations.</li>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right: Final Profit Summary (Matches Main Profit Report Row!) -->
    <div class="col-md-5">
        <div class="card-custom h-100 border-2 border-primary">
            <div class="card-header bg-light py-2 px-3 fw-bold text-primary small d-flex justify-content-between align-items-center">
                <span><i class="bi bi-calculator me-1"></i> Final Invoice Profit Summary</span>
                <span class="badge bg-primary-subtle text-primary">Matches Main Profit Report</span>
            </div>
            <div class="card-body p-3">
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-secondary">Gross Sales Amount:</span>
                    <span class="font-monospace fw-semibold">₹ <?= number_format((float)$sale['gross_amount'], 2) ?></span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-secondary">Total Line Discounts:</span>
                    <span class="font-monospace text-muted">- ₹ <?= number_format((float)$sale['item_discount_amount'], 2) ?></span>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-secondary">Invoice-Level Bill Discount:</span>
                    <span class="font-monospace text-muted">- ₹ <?= number_format((float)$sale['bill_discount_amount'], 2) ?></span>
                </div>
                <?php if ($totalReturnAmount > 0): ?>
                <div class="d-flex justify-content-between py-1 border-bottom small text-warning-emphasis">
                    <span>Sales Return Deduction:</span>
                    <span class="font-monospace fw-semibold">- ₹ <?= number_format($totalReturnAmount, 2) ?></span>
                </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between py-1 border-bottom small bg-light px-2 rounded">
                    <strong class="text-dark">Net Sales Revenue:</strong>
                    <strong class="font-monospace text-dark fs-6">₹ <?= number_format($finalNetSales, 2) ?></strong>
                </div>
                <div class="d-flex justify-content-between py-1 border-bottom small">
                    <span class="text-secondary">Net Cost of Goods Sold (COGS):</span>
                    <span class="font-monospace text-secondary fw-semibold">₹ <?= number_format($finalNetCogs, 2) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom bg-success-subtle px-2 rounded mt-2">
                    <strong class="text-success fs-6">Total Gross Profit:</strong>
                    <strong class="font-monospace text-success fs-5">₹ <?= number_format($finalGrossProfit, 2) ?></strong>
                </div>
                <div class="d-flex justify-content-between py-2 bg-primary-subtle px-2 rounded mt-2">
                    <strong class="text-primary">Overall Gross Profit Margin:</strong>
                    <strong class="font-monospace text-primary fs-6"><?= number_format($finalMargin, 2) ?>%</strong>
                </div>
            </div>
        </div>
    </div>
</div>
