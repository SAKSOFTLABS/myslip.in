<?php
$b = $booking;
$isCancelled = ($b['booking_status'] ?? '') === 'cancelled';
$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
$payBadge = static function (string $s): string {
    return match ($s) {
        'paid' => '<span class="badge bg-success">Paid</span>',
        'partial' => '<span class="badge bg-warning text-dark">Partially Paid</span>',
        default => '<span class="badge bg-danger">Pending</span>',
    };
};
$canRecordPayment = \App\Services\PermissionService::can(null, 'pre_order.record_payment');
$canGenDraft = \App\Services\PermissionService::can(null, 'pre_order.generate_draft');
$hasEligibleDraft = false;
foreach (($b['allocations'] ?? []) as $al) {
    if (($al['status'] ?? '') !== 'released' && ((float)$al['allocated_qty'] - (float)$al['drafted_qty'] - (float)$al['converted_qty']) > 0.0001) {
        $hasEligibleDraft = true;
        break;
    }
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0"><i class="bi bi-person-badge me-1 text-primary"></i> <?= e($b['customer_name']) ?></h4>
            <?= $payBadge((string)($b['payment_status'] ?? 'unpaid')) ?>
            <span class="badge bg-light text-dark border text-capitalize"><?= e(str_replace('_', ' ', (string)$b['booking_status'])) ?></span>
        </div>
        <div class="small text-muted mt-1">
            Pre-Order: <a href="<?= url('/pre-orders/view/' . (int)$b['pre_order_id']) ?>" class="fw-semibold text-decoration-none"><?= e($b['voucher_number']) ?></a>
            · Item: <strong><?= e($b['item_name']) ?></strong>
            · Booked On: <strong><?= formatDate($b['booking_date']) ?></strong>
            <?php if (!empty($b['delivery_date'])): ?> · Delivery: <strong><?= formatDate($b['delivery_date']) ?></strong><?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/pre-orders/view/' . (int)$b['pre_order_id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Pre-Order</a>
        <?php if ($canRecordPayment && !$isCancelled && (float)$b['balance_amount'] > 0.009): ?>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#bookingPayModal">
                <i class="bi bi-cash-coin me-1"></i> Record Advance Payment
            </button>
        <?php endif; ?>
        <?php if ($canGenDraft && !$isCancelled && $hasEligibleDraft): ?>
            <form action="<?= url('/pre-orders/customers/' . (int)$b['customer_id'] . '/generate-draft') ?>" method="POST" class="d-inline" onsubmit="return confirm('Generate a consolidated Sales Invoice Draft for all eligible allocated Pre-Order items for <?= e($b['customer_name']) ?>?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-file-earmark-arrow-up me-1"></i> Generate Customer Sales Draft
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Booking KPI Summary -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Booked Qty</div>
            <div class="fs-5 fw-bold text-primary"><?= $fmtQty($b['quantity']) ?> <span class="small fw-normal"><?= e($b['unit_name']) ?></span></div>
        </div></div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Allocated Qty</div>
            <div class="fs-5 fw-bold text-info"><?= $fmtQty($b['allocated_qty']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Invoiced Qty</div>
            <div class="fs-5 fw-bold text-success"><?= $fmtQty($b['invoiced_qty']) ?></div>
        </div></div>
    </div>
    <div class="col-4 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Total Amount</div>
            <div class="fs-6 fw-bold"><?= formatCurrency($b['total_amount']) ?></div>
        </div></div>
    </div>
    <div class="col-4 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Advance Paid</div>
            <div class="fs-6 fw-bold text-success"><?= formatCurrency($b['paid_amount']) ?></div>
        </div></div>
    </div>
    <div class="col-4 col-md-2">
        <div class="card border-0 shadow-sm h-100"><div class="card-body py-2 px-3">
            <div class="small text-muted">Balance Due</div>
            <div class="fs-6 fw-bold text-danger"><?= formatCurrency($b['balance_amount']) ?></div>
        </div></div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <!-- Payment History (Reused Receipts) -->
        <div class="card-custom mb-4">
            <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-receipt me-1 text-success"></i> Advance Payment History (<?= count($b['payments'] ?? []) ?>)</span>
                <span class="small text-muted">Posted to Customer Advances (Liability) — Printable via Receipt Voucher</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Receipt #</th>
                                <th>Date</th>
                                <th>Mode</th>
                                <th>Account</th>
                                <th>Ref / Remarks</th>
                                <th class="text-end">Amount</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($b['payments'])): ?>
                                <tr><td colspan="8" class="text-center py-3 text-muted">No advance payments recorded for this booking yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($b['payments'] as $p): ?>
                                    <tr class="<?= ($p['status'] ?? '') === 'reversed' ? 'table-secondary opacity-75' : '' ?>">
                                        <td class="fw-bold">
                                            <?php if (!empty($p['receipt_id'])): ?>
                                                <a href="<?= url('/vouchers/receipts/view/' . (int)$p['receipt_id']) ?>" target="_blank" class="text-decoration-none">
                                                    <?= e($p['receipt_number']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                                </a>
                                            <?php else: ?>
                                                <?= e($p['receipt_number']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= formatDate($p['payment_date']) ?></td>
                                        <td><span class="badge bg-light text-dark border text-uppercase"><?= e($p['payment_mode']) ?></span></td>
                                        <td><?= e($p['deposit_account_name'] ?? '—') ?></td>
                                        <td class="small text-muted"><?= e(trim(($p['reference_no'] ?? '') . ' ' . ($p['remarks'] ?? '')) ?: '—') ?></td>
                                        <td class="text-end fw-bold text-success"><?= formatCurrency($p['amount']) ?></td>
                                        <td class="text-center">
                                            <?= ($p['status'] ?? '') === 'active' ? '<span class="badge bg-success-subtle text-success">Active</span>' : '<span class="badge bg-danger">Reversed</span>' ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if (!empty($p['receipt_id'])): ?>
                                                <a href="<?= url('/vouchers/receipts/view/' . (int)$p['receipt_id']) ?>" target="_blank" class="btn btn-xs btn-outline-dark py-0 px-2" title="View / Print Receipt">
                                                    <i class="bi bi-printer"></i>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($canRecordPayment && ($p['status'] ?? '') === 'active' && (float)$b['invoiced_qty'] <= 0): ?>
                                                <form action="<?= url('/pre-orders/payments/reverse/' . (int)$p['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('Reverse advance payment <?= e($p['receipt_number']) ?>?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2" title="Reverse Payment"><i class="bi bi-arrow-counterclockwise"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Stock Allocation & Batch Barcode Details -->
        <div class="card-custom mb-4">
            <div class="card-header fw-bold"><i class="bi bi-upc-scan me-1 text-primary"></i> Stock Allocations & Purchase Batch Barcodes</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" style="font-size:0.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Purchase Bill</th>
                                <th>Batch Barcode</th>
                                <th class="text-end">Allocated</th>
                                <th class="text-end">Drafted</th>
                                <th class="text-end">Converted</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($b['allocations'])): ?>
                                <tr><td colspan="6" class="text-center py-3 text-muted">Awaiting Purchase stock arrival.</td></tr>
                            <?php else: ?>
                                <?php foreach ($b['allocations'] as $al): ?>
                                    <tr class="<?= ($al['status'] ?? '') === 'released' ? 'table-secondary opacity-75' : '' ?>">
                                        <td>
                                            <?php if (!empty($al['purchase_id'])): ?>
                                                <a href="<?= url('/purchases/view/' . (int)$al['purchase_id']) ?>" class="text-decoration-none"><?= e($al['purchase_number'] ?? ('#' . $al['purchase_id'])) ?></a>
                                            <?php else: ?>
                                                <span class="text-muted">Existing Stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-light text-dark border font-monospace"><?= e($al['barcode'] ?: '—') ?></span></td>
                                        <td class="text-end fw-bold"><?= $fmtQty($al['allocated_qty']) ?></td>
                                        <td class="text-end text-primary"><?= $fmtQty($al['drafted_qty']) ?></td>
                                        <td class="text-end text-success"><?= $fmtQty($al['converted_qty']) ?></td>
                                        <td class="text-center"><span class="badge bg-light text-dark border text-capitalize"><?= e(str_replace('_', ' ', (string)$al['status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Linked Sales Drafts / Invoices -->
        <div class="card-custom">
            <div class="card-header fw-bold"><i class="bi bi-file-earmark-text me-1 text-primary"></i> Sales Drafts & Finalised Invoices</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0" style="font-size:0.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Draft #</th>
                                <th>Line Qty</th>
                                <th>Batch Barcode</th>
                                <th class="text-end">Draft Total</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Link</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($b['drafts'])): ?>
                                <tr><td colspan="6" class="text-center py-3 text-muted">No Sales Drafts created for this booking yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($b['drafts'] as $dr): ?>
                                    <tr>
                                        <td class="fw-bold"><?= e($dr['draft_number']) ?></td>
                                        <td><?= $fmtQty($dr['line_qty']) ?></td>
                                        <td><span class="badge bg-light text-dark border font-monospace"><?= e($dr['line_barcode'] ?: '—') ?></span></td>
                                        <td class="text-end fw-semibold"><?= formatCurrency($dr['grand_total']) ?></td>
                                        <td class="text-center">
                                            <?php if ($dr['status'] === 'finalised'): ?>
                                                <span class="badge bg-success">Finalised (<?= e($dr['invoice_number']) ?>)</span>
                                            <?php elseif ($dr['status'] === 'cancelled'): ?>
                                                <span class="badge bg-danger">Cancelled</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($dr['status'] === 'finalised' && !empty($dr['sale_id'])): ?>
                                                <a href="<?= url('/sales/view/' . (int)$dr['sale_id']) ?>" class="btn btn-xs btn-outline-success py-0 px-2">Sales Invoice</a>
                                            <?php else: ?>
                                                <a href="<?= url('/pre-orders/drafts/' . (int)$dr['id']) ?>" class="btn btn-xs btn-outline-primary py-0 px-2">Open Draft</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Customer Info & Chronological Activity Timeline -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="small text-muted text-uppercase fw-semibold mb-2">Customer Contact</div>
                <div class="fw-bold"><?= e($b['customer_name']) ?></div>
                <?php if (!empty($b['customer_mobile'])): ?><div class="small text-muted"><i class="bi bi-telephone me-1"></i> <?= e($b['customer_mobile']) ?></div><?php endif; ?>
                <?php if (!empty($b['customer_email'])): ?><div class="small text-muted"><i class="bi bi-envelope me-1"></i> <?= e($b['customer_email']) ?></div><?php endif; ?>
                <?php if (!empty($b['customer_gstin'])): ?><div class="small text-muted"><i class="bi bi-building me-1"></i> GSTIN: <?= e($b['customer_gstin']) ?></div><?php endif; ?>
                <?php if (!empty($b['remarks'])): ?><div class="mt-2 pt-2 border-top small"><?= e($b['remarks']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="card-custom">
            <div class="card-header fw-bold"><i class="bi bi-clock-history me-1 text-primary"></i> Booking Lifecycle Timeline</div>
            <div class="card-body" style="max-height: 460px; overflow-y: auto;">
                <?php if (empty($b['activities'])): ?>
                    <div class="text-muted small text-center py-3">No timeline entries yet.</div>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($b['activities'] as $act): ?>
                            <li class="pb-3 mb-3 border-bottom">
                                <div class="d-flex justify-content-between">
                                    <span class="fw-semibold small"><?= e($act['title']) ?></span>
                                    <span class="text-muted" style="font-size:0.72rem;"><?= e(date('d-m-Y H:i', strtotime((string)$act['created_at']))) ?></span>
                                </div>
                                <?php if (!empty($act['description'])): ?>
                                    <div class="small text-secondary mt-1"><?= e($act['description']) ?></div>
                                <?php endif; ?>
                                <div class="text-muted" style="font-size:0.72rem;">By <?= e($act['actor_name'] ?? 'System') ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Record Advance Payment Modal -->
<?php if ($canRecordPayment && !$isCancelled && (float)$b['balance_amount'] > 0.009): ?>
<div class="modal fade" id="bookingPayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-cash-coin me-1"></i> Record Advance Payment</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="<?= url('/pre-orders/bookings/' . (int)$b['id'] . '/payments') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="modal-body">
                    <div class="alert alert-light border py-2 small mb-3">
                        Balance Due: <strong class="text-danger"><?= formatCurrency($b['balance_amount']) ?></strong>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Amount (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="<?= e(number_format((float)$b['balance_amount'], 2, '.', '')) ?>" name="amount" class="form-control form-control-sm" value="<?= e(number_format((float)$b['balance_amount'], 2, '.', '')) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Payment Date <span class="text-danger">*</span></label>
                            <input type="text" name="payment_date" class="form-control form-control-sm myslip-date" value="<?= date('d-m-Y') ?>" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Payment Method</label>
                            <select name="payment_mode" class="form-select form-select-sm">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Deposit Account</label>
                            <select name="deposit_account_id" class="form-select form-select-sm">
                                <option value="">Auto (by Mode)</option>
                                <?php foreach (($depositAccounts ?? []) as $acc): ?>
                                    <option value="<?= (int)$acc['id'] ?>"><?= e($acc['account_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Reference / UTR / Cheque No.</label>
                        <input type="text" name="reference_no" class="form-control form-control-sm">
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Remarks</label>
                        <input type="text" name="remarks" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold">Save Advance Receipt</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
