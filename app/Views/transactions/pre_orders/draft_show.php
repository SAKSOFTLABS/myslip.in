<?php
$d = $draft;
$isOpen = ($d['status'] ?? '') === 'draft';
$isFinalised = ($d['status'] ?? '') === 'finalised';
$isCancelled = ($d['status'] ?? '') === 'cancelled';
$isGst = \App\Core\Session::get('gst_enabled', true);
$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
$advanceApplied = (float)($d['advance_applied'] ?? 0);
$grandTotal = (float)($d['grand_total'] ?? 0);
$balanceAfterAdvance = max(0.0, round($grandTotal - $advanceApplied, 2));
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0"><i class="bi bi-file-earmark-check me-1 text-primary"></i> Sales Draft: <?= e($d['draft_number']) ?></h4>
            <?php if ($isFinalised): ?>
                <span class="badge bg-success">Finalised · Invoice <?= e($d['invoice_number']) ?></span>
            <?php elseif ($isCancelled): ?>
                <span class="badge bg-danger">Cancelled</span>
            <?php else: ?>
                <span class="badge bg-warning text-dark">Draft — Awaiting Staff Finalisation</span>
            <?php endif; ?>
        </div>
        <div class="small text-muted mt-1">
            Customer: <strong><?= e($d['customer_name']) ?></strong>
            <?php if (!empty($d['customer_mobile'])): ?> · <?= e($d['customer_mobile']) ?><?php endif; ?>
            <?php if (!empty($d['customer_gstin'])): ?> · GSTIN: <?= e($d['customer_gstin']) ?><?php endif; ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/pre-orders/drafts') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Drafts</a>
        <?php if ($isFinalised && !empty($d['sale_id'])): ?>
            <a href="<?= url('/sales/view/' . (int)$d['sale_id']) ?>" class="btn btn-success btn-sm"><i class="bi bi-receipt me-1"></i> Open Final Sales Invoice</a>
            <a href="<?= url('/invoices/print/' . (int)$d['sale_id']) ?>" target="_blank" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer me-1"></i> Print Invoice</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($isOpen): ?>
<div class="alert alert-info py-2 small d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-info-circle-fill fs-5"></i>
    <div>
        <strong>Review before Finalising:</strong> Verify allocated Purchase Batch Barcodes, adjust Rate or Discount if needed, and click <strong>Finalise Sales Invoice</strong>.
        Once finalised, stock will be deducted via StockEngine, Pre-Order advance (<?= formatCurrency($advanceApplied) ?>) will be cleanly adjusted from <em>Customer Advances (Pre-Order)</em> without duplicate ledger entries, and an official Sales Invoice will be generated.
    </div>
</div>
<?php endif; ?>

<form action="<?= url('/pre-orders/drafts/' . (int)$d['id'] . '/finalise') ?>" method="POST" id="draftFinaliseForm">
    <?= csrf_field() ?>

    <!-- Allocated Draft Items Table -->
    <div class="card-custom mb-4">
        <div class="card-header fw-bold"><i class="bi bi-list-ul me-1 text-primary"></i> Allocated Pre-Order Line Items (<?= count($d['items'] ?? []) ?>)</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" style="font-size:0.86rem;">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Pre-Order #</th>
                            <th>Item</th>
                            <th>Purchase Batch Barcode</th>
                            <th class="text-end">Allocated Qty</th>
                            <th class="text-end" style="width:130px;">Rate (₹)</th>
                            <th class="text-end" style="width:120px;">Discount (₹)</th>
                            <?php if ($isGst): ?>
                                <th class="text-end">GST %</th>
                                <th class="text-end">Tax (₹)</th>
                            <?php endif; ?>
                            <th class="text-end">Line Total (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($d['items'] ?? []) as $idx => $line): ?>
                            <tr class="draft-line-row"
                                data-qty="<?= e((string)$line['quantity']) ?>"
                                data-gst="<?= e((string)($isGst ? ($line['gst_rate'] ?? 0) : 0)) ?>">
                                <td class="text-muted"><?= $idx + 1 ?></td>
                                <td>
                                    <a href="<?= url('/pre-orders/view/' . (int)$line['pre_order_id']) ?>" class="fw-semibold text-decoration-none">
                                        <?= e($line['voucher_number'] ?? ('PO #' . $line['pre_order_id'])) ?>
                                    </a>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($line['item_name']) ?></div>
                                    <?php if (!empty($line['hsn_sac'])): ?><div class="small text-muted">HSN: <?= e($line['hsn_sac']) ?></div><?php endif; ?>
                                </td>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= e($line['barcode'] ?: '—') ?></span></td>
                                <td class="text-end fw-bold"><?= $fmtQty($line['quantity']) ?> <?= e($line['unit_name']) ?></td>
                                <td>
                                    <?php if ($isOpen): ?>
                                        <input type="number" step="0.01" min="0" name="rates[<?= (int)$line['id'] ?>]"
                                               class="form-control form-control-sm text-end draft-rate-input"
                                               value="<?= e(number_format((float)$line['rate'], 2, '.', '')) ?>" required>
                                    <?php else: ?>
                                        <div class="text-end"><?= formatCurrency($line['rate']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isOpen): ?>
                                        <input type="number" step="0.01" min="0" name="discounts[<?= (int)$line['id'] ?>]"
                                               class="form-control form-control-sm text-end draft-disc-input"
                                               value="<?= e(number_format((float)($line['discount_amount'] ?? 0), 2, '.', '')) ?>">
                                    <?php else: ?>
                                        <div class="text-end"><?= formatCurrency($line['discount_amount'] ?? 0) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if ($isGst): ?>
                                    <td class="text-end"><?= e((string)($line['gst_rate'] ?? 0)) ?>%</td>
                                    <td class="text-end draft-line-tax"><?= formatCurrency($line['tax_amount'] ?? 0) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-bold draft-line-total"><?= formatCurrency($line['total_amount'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bottom Summary & Finalisation Controls -->
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card-custom h-100">
                <div class="card-header fw-bold"><i class="bi bi-sliders me-1 text-primary"></i> Invoice Finalisation Details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Invoice Date</label>
                            <input type="text" name="invoice_date" class="form-control form-control-sm myslip-date"
                                   value="<?= e(formatDate($d['draft_date'] ?? date('Y-m-d'))) ?>" <?= $isOpen ? 'required' : 'disabled' ?>>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Due Date</label>
                            <input type="text" name="due_date" class="form-control form-control-sm myslip-date"
                                   value="<?= e(date('d-m-Y', strtotime('+15 days'))) ?>" <?= $isOpen ? '' : 'disabled' ?>>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Balance Payment Mode</label>
                            <select name="payment_mode" class="form-select form-select-sm" <?= $isOpen ? '' : 'disabled' ?>>
                                <option value="credit">Credit (Keep Balance Due)</option>
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Additional Payment Collected Now (₹)</label>
                            <input type="number" step="0.01" min="0" name="extra_paid" id="draftExtraPaid"
                                   class="form-control form-control-sm" value="0.00" <?= $isOpen ? '' : 'disabled' ?>>
                            <div class="form-text">Pre-Order Advance (<?= formatCurrency($advanceApplied) ?>) is applied automatically.</div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Invoice Notes / Remarks</label>
                            <input type="text" name="notes" class="form-control form-control-sm"
                                   value="<?= e((string)($d['notes'] ?? '')) ?>" <?= $isOpen ? '' : 'disabled' ?>>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2 small">
                        <span class="text-muted">Taxable Subtotal:</span>
                        <span class="fw-semibold" id="draftTaxableDisp"><?= formatCurrency($d['taxable_amount'] ?? 0) ?></span>
                    </div>
                    <?php if ($isGst): ?>
                    <div class="d-flex justify-content-between mb-2 small">
                        <span class="text-muted">Total GST:</span>
                        <span class="fw-semibold" id="draftTaxDisp"><?= formatCurrency($d['total_tax_amount'] ?? 0) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between mb-2 fs-5 fw-bold border-top pt-2">
                        <span>Grand Total:</span>
                        <span class="text-primary" id="draftGrandDisp"><?= formatCurrency($grandTotal) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2 small text-success fw-semibold">
                        <span>Less: Pre-Order Advance Applied:</span>
                        <span>- <?= formatCurrency($advanceApplied) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-3 fw-bold text-danger border-top pt-2">
                        <span>Net Balance Payable:</span>
                        <span id="draftNetBalDisp"><?= formatCurrency($balanceAfterAdvance) ?></span>
                    </div>

                    <?php if ($isOpen): ?>
                        <div class="d-grid gap-2">
                            <?php if (!empty($canFinaliseSale)): ?>
                                <button type="submit" class="btn btn-success fw-bold" onclick="return confirm('Finalise this Sales Draft into an official Sales Invoice?');">
                                    <i class="bi bi-check2-circle me-1"></i> Finalise Sales Invoice
                                </button>
                            <?php else: ?>
                                <div class="alert alert-warning py-2 small mb-0">You require <code>sales.create</code> permission to finalise this Sales Invoice.</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</form>

<?php if ($isOpen && \App\Services\PermissionService::can(null, 'pre_order.generate_draft')): ?>
<div class="mt-3 text-end">
    <form action="<?= url('/pre-orders/drafts/' . (int)$d['id'] . '/cancel') ?>" method="POST" class="d-inline" onsubmit="return confirm('Cancel this Sales Draft? Allocated Pre-Order stock remains safely reserved for the customer.');">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i> Cancel Draft</button>
    </form>
</div>
<?php endif; ?>

<script>
(function() {
    const advanceAmt = <?= json_encode(round($advanceApplied, 2)) ?>;
    const extraEl = document.getElementById('draftExtraPaid');
    function recalcDraft() {
        let taxable = 0, tax = 0;
        document.querySelectorAll('tr.draft-line-row').forEach(tr => {
            const qty = parseFloat(tr.getAttribute('data-qty') || 0) || 0;
            const gst = parseFloat(tr.getAttribute('data-gst') || 0) || 0;
            const rate = parseFloat(tr.querySelector('.draft-rate-input')?.value || 0) || 0;
            const disc = parseFloat(tr.querySelector('.draft-disc-input')?.value || 0) || 0;
            const gross = qty * rate;
            const lineTaxable = Math.max(0, gross - disc);
            const lineTax = lineTaxable * (gst / 100);
            const lineTotal = lineTaxable + lineTax;
            taxable += lineTaxable;
            tax += lineTax;
            const taxCell = tr.querySelector('.draft-line-tax');
            if (taxCell) taxCell.textContent = '₹' + lineTax.toFixed(2);
            const totCell = tr.querySelector('.draft-line-total');
            if (totCell) totCell.textContent = '₹' + lineTotal.toFixed(2);
        });
        const grand = Math.round(taxable + tax);
        const extra = parseFloat(extraEl?.value || 0) || 0;
        const netBal = Math.max(0, grand - Math.min(advanceAmt, grand) - extra);
        const tDisp = document.getElementById('draftTaxableDisp');
        const gDisp = document.getElementById('draftTaxDisp');
        const grDisp = document.getElementById('draftGrandDisp');
        const nbDisp = document.getElementById('draftNetBalDisp');
        if (tDisp) tDisp.textContent = '₹' + taxable.toFixed(2);
        if (gDisp) gDisp.textContent = '₹' + tax.toFixed(2);
        if (grDisp) grDisp.textContent = '₹' + grand.toFixed(2);
        if (nbDisp) nbDisp.textContent = '₹' + netBal.toFixed(2);
    }
    document.querySelectorAll('.draft-rate-input, .draft-disc-input').forEach(el => el.addEventListener('input', recalcDraft));
    if (extraEl) extraEl.addEventListener('input', recalcDraft);
})();
</script>
