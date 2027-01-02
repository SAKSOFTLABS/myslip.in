<?php
$po = $preOrder;
$isCancelled = ($po['status'] ?? '') === 'cancelled';
$isConverted = ($po['status'] ?? '') === 'converted';
$remainingQty = (float)($po['remaining_qty'] ?? 0);
$bookedQty = (float)($po['booked_qty'] ?? 0);
$maxQty = max(0.001, (float)($po['max_quantity'] ?? 1));
$fillPct = min(100, round(($bookedQty / $maxQty) * 100, 1));

$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
$statusBadge = static function (string $s): string {
    return match ($s) {
        'converted' => '<span class="badge bg-success">Converted</span>',
        'partially_converted' => '<span class="badge bg-info text-dark">Partially Converted</span>',
        'fully_allocated' => '<span class="badge bg-primary">Fully Allocated</span>',
        'partially_allocated' => '<span class="badge bg-warning text-dark">Partially Allocated</span>',
        'cancelled' => '<span class="badge bg-danger">Cancelled</span>',
        default => '<span class="badge bg-secondary-subtle text-secondary border">Open</span>',
    };
};
$payBadge = static function (string $s): string {
    return match ($s) {
        'paid' => '<span class="badge bg-success-subtle text-success border border-success-subtle">Paid</span>',
        'partial' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partially Paid</span>',
        default => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Pending</span>',
    };
};
$allocBadge = static function (string $s): string {
    return match ($s) {
        'fully_allocated' => '<span class="badge bg-success-subtle text-success border">Fully Allocated</span>',
        'partially_allocated' => '<span class="badge bg-warning-subtle text-warning-emphasis border">Partially Allocated</span>',
        default => '<span class="badge bg-light text-muted border">Not Allocated</span>',
    };
};

$canEdit = \App\Services\PermissionService::can(null, 'pre_order.edit');
$canCancel = \App\Services\PermissionService::can(null, 'pre_order.cancel');
$canDelete = \App\Services\PermissionService::can(null, 'pre_order.delete');
$canAddBooking = \App\Services\PermissionService::can(null, 'pre_order.add_booking');
$canCancelBooking = \App\Services\PermissionService::can(null, 'pre_order.cancel_booking');
$canRecordPayment = \App\Services\PermissionService::can(null, 'pre_order.record_payment');
$canAllocate = \App\Services\PermissionService::can(null, 'pre_order.allocate_stock');
$canGenDraft = \App\Services\PermissionService::can(null, 'pre_order.generate_draft');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h4 class="fw-bold mb-0"><i class="bi bi-calendar2-check me-1 text-primary"></i> Pre-Order: <?= e($po['voucher_number']) ?></h4>
            <?= $statusBadge((string)$po['status']) ?>
        </div>
        <div class="text-muted small mt-1">
            Date: <strong><?= formatDate($po['pre_order_date']) ?></strong>
            <?php if (!empty($po['delivery_date'])): ?>
                · Expected Delivery: <strong><?= formatDate($po['delivery_date']) ?></strong>
            <?php endif; ?>
            · Created by: <?= e($po['created_by_name'] ?? 'System') ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/pre-orders') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to List</a>
        <?php if ($canAddBooking && !$isCancelled && !$isConverted && $remainingQty > 0.0001): ?>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="collapse" data-bs-target="#addCustomerBookingPanel" aria-expanded="<?= !empty($openAddCustomer) ? 'true' : 'false' ?>">
                <i class="bi bi-person-plus me-1"></i> Add Customer Booking
            </button>
        <?php endif; ?>
        <?php if ($canAllocate && !$isCancelled && !$isConverted && $bookedQty > (float)$po['allocated_qty']): ?>
            <form action="<?= url('/pre-orders/' . (int)$po['id'] . '/allocate') ?>" method="POST" class="d-inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-primary btn-sm" title="Allocate available unreserved Purchase Batch stock FIFO">
                    <i class="bi bi-boxes me-1"></i> Allocate Available Stock
                </button>
            </form>
        <?php endif; ?>
        <?php if ($canGenDraft && !$isCancelled && (float)($po['eligible_draft_qty'] ?? 0) > 0.0001): ?>
            <form action="<?= url('/pre-orders/' . (int)$po['id'] . '/generate-drafts') ?>" method="POST" class="d-inline" onsubmit="return confirm('Generate customer-wise Sales Invoice Draft(s) for all allocated items ready for billing?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-file-earmark-arrow-up me-1"></i> Generate Sales Drafts (<?= $fmtQty($po['eligible_draft_qty']) ?>)
                </button>
            </form>
        <?php endif; ?>
        <?php if ($canEdit && !$isCancelled): ?>
            <a href="<?= url('/pre-orders/edit/' . (int)$po['id']) ?>" class="btn btn-outline-dark btn-sm"><i class="bi bi-pencil me-1"></i> Edit</a>
        <?php endif; ?>
        <?php if ($canCancel && !$isCancelled && !$isConverted): ?>
            <form action="<?= url('/pre-orders/cancel/' . (int)$po['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('Cancel Pre-Order <?= e($po['voucher_number']) ?> and release any unconverted reservations?');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-warning text-dark btn-sm"><i class="bi bi-x-circle me-1"></i> Cancel</button>
            </form>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <form action="<?= url('/pre-orders/delete/' . (int)$po['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('PERMANENTLY DELETE Pre-Order <?= e($po['voucher_number']) ?> and ALL related transactions (bookings, advance receipts, ledger entries, stock allocations, sales drafts & finalised sales invoices)?\n\nThis action cannot be undone.');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash me-1"></i> Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Header Summary & Capacity Bar -->
<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Pre-Order Item</div>
                <div class="fs-5 fw-bold text-dark"><?= e($po['item_name']) ?></div>
                <div class="small text-muted mb-2">
                    <?php if (!empty($po['item_code'])): ?>Code: <strong><?= e($po['item_code']) ?></strong> · <?php endif; ?>
                    Unit: <strong><?= e($po['unit_name']) ?></strong> ·
                    Default Rate: <strong><?= formatCurrency($po['default_rate']) ?></strong> ·
                    GST: <strong><?= e((string)$po['gst_rate']) ?>%</strong>
                </div>
                <div class="small text-muted">
                    Current Physical Stock: <strong><?= $fmtQty($po['current_item_stock'] ?? 0) ?> <?= e($po['unit_name']) ?></strong>
                    · Reserved Across Pre-Orders: <strong class="text-primary"><?= $fmtQty($po['reserved_item_stock'] ?? 0) ?> <?= e($po['unit_name']) ?></strong>
                </div>
                <?php if (!empty($po['remarks'])): ?>
                    <div class="mt-2 pt-2 border-top small text-secondary"><i class="bi bi-chat-left-text me-1"></i> <?= e($po['remarks']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-muted">Booking Capacity Progress</span>
                    <span class="small fw-bold"><?= $fmtQty($bookedQty) ?> / <?= $fmtQty($po['max_quantity']) ?> <?= e($po['unit_name']) ?> (<?= $fillPct ?>%)</span>
                </div>
                <div class="progress mb-3" style="height: 10px;">
                    <div class="progress-bar <?= $fillPct >= 100 ? 'bg-success' : 'bg-primary' ?>" style="width: <?= $fillPct ?>%;"></div>
                </div>
                <div class="row g-2 text-center">
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Max Qty</div>
                            <div class="fw-bold"><?= $fmtQty($po['max_quantity']) ?></div>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Booked</div>
                            <div class="fw-bold text-primary"><?= $fmtQty($bookedQty) ?></div>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Remaining</div>
                            <div class="fw-bold text-success"><?= $fmtQty($remainingQty) ?></div>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Allocated</div>
                            <div class="fw-bold text-info"><?= $fmtQty($po['allocated_qty']) ?></div>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Paid</div>
                            <div class="fw-bold text-success" style="font-size:0.85rem;"><?= formatCurrency($po['total_paid_amount']) ?></div>
                        </div>
                    </div>
                    <div class="col-4 col-md-2">
                        <div class="border rounded p-2">
                            <div class="small text-muted" style="font-size:0.72rem;">Balance</div>
                            <div class="fw-bold text-danger" style="font-size:0.85rem;"><?= formatCurrency($po['total_pending_amount']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Customer Booking Panel (Collapsible, auto-opened with ?add_customer=1) -->
<?php if ($canAddBooking && !$isCancelled && !$isConverted && $remainingQty > 0.0001): ?>
<div class="collapse <?= !empty($openAddCustomer) ? 'show' : '' ?> mb-4" id="addCustomerBookingPanel">
    <div class="card border-success shadow-sm">
        <div class="card-header bg-success-subtle text-success-emphasis d-flex justify-content-between align-items-center py-2">
            <span class="fw-bold"><i class="bi bi-person-plus-fill me-1"></i> Add Customer Booking (Remaining Capacity: <?= $fmtQty($remainingQty) ?> <?= e($po['unit_name']) ?>)</span>
            <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 fw-semibold" id="btnShowHeaderQuickCustomer">
                <i class="bi bi-plus-circle-fill me-1"></i> Quick New Customer
            </button>
        </div>
        <div class="card-body">
            <form id="addCustomerBookingForm" action="<?= url('/pre-orders/' . (int)$po['id'] . '/bookings/store') ?>" method="POST" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Customer <span class="text-danger">*</span></label>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="customer_id" id="addBookingCustomerSelect" value="" required>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text"
                                   id="addBookingCustomerSearch"
                                   class="form-control form-control-sm type-select-input"
                                   placeholder="Type customer name, phone, or GSTIN..."
                                   autocomplete="off"
                                   data-enter-skip="true"
                                   required>
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection d-none" id="btnClearShowCustomer" title="Clear customer">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-primary fw-bold px-2" id="btnInlineShowQuickCustomer" title="Quick Add Customer">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="addBookingCustomerDropdown"></div>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Qty <span class="text-danger">*</span></label>
                    <input type="number" step="0.001" min="0.001" max="<?= e((string)$remainingQty) ?>" name="quantity" id="addBookQty" class="form-control form-control-sm" value="1" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Rate (₹) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="rate" id="addBookRate" class="form-control form-control-sm" value="<?= e(number_format((float)$po['default_rate'], 2, '.', '')) ?>" required>
                </div>
                <div class="col-md-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold mb-0">Advance Paid (₹)</label>
                        <span class="text-muted" id="addBookTotalHint" style="font-size:0.72rem;">Total: <?= formatCurrency($po['default_rate']) ?></span>
                    </div>
                    <input type="number" step="0.01" min="0" name="paid_amount" id="addBookPaid" class="form-control form-control-sm" value="0.00">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Payment Mode</label>
                    <select name="payment_mode" id="addBookPaymentMode" class="form-select form-select-sm">
                        <option value="credit" selected>Credit (Pending)</option>
                        <option value="cash">Cash (Paid)</option>
                        <option value="upi">UPI (Paid)</option>
                        <option value="bank">Bank Transfer (Paid)</option>
                        <option value="cheque">Cheque (Paid)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Booking Date</label>
                    <input type="date" name="booking_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Payment Ref / UTR</label>
                    <input type="text" name="payment_reference" class="form-control form-control-sm" placeholder="Optional UTR / Cheque #">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Remarks</label>
                    <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Optional customer note">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-check2 me-1"></i> Save Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 12-Column Customer-wise Booking Grid -->
<div class="card-custom mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-people me-1 text-primary"></i> Customer-wise Booking Grid (<?= count($po['bookings'] ?? []) ?>)</span>
        <span class="small text-muted">Payment status does not affect booking capacity or FIFO stock allocation</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" style="font-size:0.86rem;">
                <thead>
                    <tr>
                        <th>Sl No.</th>
                        <th>Customer</th>
                        <th class="text-end">Quantity</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Total Amount</th>
                        <th class="text-center">Payment Status</th>
                        <th class="text-end">Paid Amount</th>
                        <th class="text-end">Balance Amount</th>
                        <th class="text-center">Payment Method</th>
                        <th class="text-center">Booking Status</th>
                        <th class="text-center">Stock Allocation</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($po['bookings'])): ?>
                        <tr>
                            <td colspan="12" class="text-center py-4 text-muted">
                                No customer bookings added yet. Click <strong>"Add Customer Booking"</strong> above to record customer reservations.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($po['bookings'] as $idx => $b): ?>
                            <?php $bCancelled = ($b['booking_status'] ?? '') === 'cancelled'; ?>
                            <tr class="<?= $bCancelled ? 'table-danger opacity-75' : '' ?>">
                                <td class="fw-semibold text-muted"><?= $idx + 1 ?></td>
                                <td>
                                    <a href="<?= url('/pre-orders/bookings/' . (int)$b['id']) ?>" class="fw-bold text-decoration-none text-dark">
                                        <?= e($b['customer_name']) ?>
                                    </a>
                                    <div class="small text-muted" style="font-size:0.75rem;">
                                        <?= !empty($b['customer_mobile']) ? e($b['customer_mobile']) . ' · ' : '' ?>
                                        <?= formatDate($b['booking_date']) ?>
                                    </div>
                                </td>
                                <td class="text-end fw-bold text-nowrap"><?= $fmtQty($b['quantity']) ?></td>
                                <td class="text-end text-nowrap"><?= formatCurrency($b['rate']) ?></td>
                                <td class="text-end fw-semibold text-nowrap"><?= formatCurrency($b['total_amount']) ?></td>
                                <td class="text-center text-nowrap"><?= $payBadge((string)($b['payment_status'] ?? 'unpaid')) ?></td>
                                <td class="text-end text-success fw-semibold text-nowrap"><?= formatCurrency($b['paid_amount']) ?></td>
                                <td class="text-end text-nowrap <?= (float)$b['balance_amount'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= formatCurrency($b['balance_amount']) ?></td>
                                <td class="text-center">
                                    <?php if (!empty($b['last_payment_mode'])): ?>
                                        <span class="badge bg-light text-dark border text-uppercase"><?= e($b['last_payment_mode']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border text-uppercase">CREDIT</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= $statusBadge((string)($b['booking_status'] ?? 'open')) ?></td>
                                <td class="text-center">
                                    <?= $allocBadge((string)($b['allocation_status'] ?? 'not_allocated')) ?>
                                    <div class="small text-muted" style="font-size:0.72rem;">
                                        Alloc: <?= $fmtQty($b['allocated_qty']) ?> · Inv: <?= $fmtQty($b['invoiced_qty']) ?>
                                    </div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/pre-orders/bookings/' . (int)$b['id'] . '/invoice') ?>" class="btn btn-outline-dark" title="Pre-Order Invoice (Print / PDF / QR)">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                        <?php $waUrl = $bookingWhatsAppUrls[(int)$b['id']] ?? url('/pre-orders/bookings/' . (int)$b['id'] . '/invoice'); ?>
                                        <a href="<?= e($waUrl) ?>" <?= str_starts_with($waUrl, 'https://wa.me/') ? 'target="_blank" rel="noopener"' : '' ?> class="btn btn-outline-success" title="<?= !empty($b['customer_mobile']) ? 'Share Pre-Order Invoice on WhatsApp (' . e($b['customer_mobile']) . ')' : 'Open Pre-Order Invoice to Share on WhatsApp' ?>">
                                            <i class="bi bi-whatsapp"></i>
                                        </a>
                                        <a href="<?= url('/pre-orders/bookings/' . (int)$b['id']) ?>" class="btn btn-outline-primary" title="Booking Details & Timeline">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if ($canRecordPayment && !$bCancelled && (float)$b['balance_amount'] > 0.009): ?>
                                            <button type="button" class="btn btn-outline-success btn-open-pay-modal"
                                                    data-booking-id="<?= (int)$b['id'] ?>"
                                                    data-customer="<?= e($b['customer_name']) ?>"
                                                    data-balance="<?= e(number_format((float)$b['balance_amount'], 2, '.', '')) ?>"
                                                    title="Record Advance Payment">
                                                <i class="bi bi-cash-coin"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canAddBooking && !$bCancelled && (float)$b['invoiced_qty'] <= 0): ?>
                                            <button type="button" class="btn btn-outline-secondary btn-open-edit-booking"
                                                    data-booking-id="<?= (int)$b['id'] ?>"
                                                    data-customer="<?= e($b['customer_name']) ?>"
                                                    data-qty="<?= e((string)$b['quantity']) ?>"
                                                    data-rate="<?= e(number_format((float)$b['rate'], 2, '.', '')) ?>"
                                                    data-remarks="<?= e((string)($b['remarks'] ?? '')) ?>"
                                                    title="Edit Booking">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canCancelBooking && !$bCancelled && (float)$b['invoiced_qty'] <= 0): ?>
                                            <form action="<?= url('/pre-orders/bookings/cancel/' . (int)$b['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('Cancel booking for <?= e($b['customer_name']) ?>?');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-outline-danger" title="Cancel Booking">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Lower 2-Column Section: Stock Allocations (with Purchase Batch Barcodes) + Sales Drafts & Activity Timeline -->
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card-custom mb-4">
            <div class="card-header fw-bold"><i class="bi bi-upc-scan me-1 text-primary"></i> Stock Allocations & Purchase Batch Barcodes (<?= count($po['allocations'] ?? []) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.84rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Customer</th>
                                <th>Purchase Bill</th>
                                <th>Batch Barcode</th>
                                <th class="text-end">Allocated</th>
                                <th class="text-end">Drafted</th>
                                <th class="text-end">Converted</th>
                                <th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($po['allocations'])): ?>
                                <tr><td colspan="7" class="text-center py-3 text-muted">No Purchase Batch stock allocated yet. Stock allocates automatically FIFO when a Purchase is saved.</td></tr>
                            <?php else: ?>
                                <?php foreach ($po['allocations'] as $al): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($al['customer_name']) ?></td>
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
                                        <td class="text-center"><span class="badge bg-secondary-subtle text-dark border text-capitalize"><?= e(str_replace('_', ' ', (string)$al['status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card-custom">
            <div class="card-header fw-bold"><i class="bi bi-file-earmark-check me-1 text-primary"></i> Generated Sales Drafts & Invoices (<?= count($po['drafts'] ?? []) ?>)</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.84rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Draft #</th>
                                <th>Customer</th>
                                <th class="text-end">Grand Total</th>
                                <th class="text-end">Advance</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($po['drafts'])): ?>
                                <tr><td colspan="6" class="text-center py-3 text-muted">No Sales Drafts generated yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($po['drafts'] as $dr): ?>
                                    <tr>
                                        <td class="fw-bold"><?= e($dr['draft_number']) ?></td>
                                        <td><?= e($dr['customer_name']) ?></td>
                                        <td class="text-end fw-semibold"><?= formatCurrency($dr['grand_total']) ?></td>
                                        <td class="text-end text-success"><?= formatCurrency($dr['advance_applied']) ?></td>
                                        <td class="text-center">
                                            <?php if ($dr['status'] === 'finalised'): ?>
                                                <span class="badge bg-success">Finalised (<?= e($dr['invoice_number']) ?>)</span>
                                            <?php elseif ($dr['status'] === 'cancelled'): ?>
                                                <span class="badge bg-danger">Cancelled</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Draft — Pending Review</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($dr['status'] === 'finalised' && !empty($dr['sale_id'])): ?>
                                                <a href="<?= url('/sales/view/' . (int)$dr['sale_id']) ?>" class="btn btn-xs btn-outline-success py-0 px-2">View Invoice</a>
                                            <?php else: ?>
                                                <a href="<?= url('/pre-orders/drafts/' . (int)$dr['id']) ?>" class="btn btn-xs btn-outline-primary py-0 px-2">Review Draft</a>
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

    <div class="col-lg-5">
        <div class="card-custom">
            <div class="card-header fw-bold"><i class="bi bi-clock-history me-1 text-primary"></i> Activity Timeline</div>
            <div class="card-body" style="max-height: 460px; overflow-y: auto;">
                <?php if (empty($po['activities'])): ?>
                    <div class="text-muted small text-center py-3">No activities recorded yet.</div>
                <?php else: ?>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($po['activities'] as $act): ?>
                            <li class="pb-3 mb-3 border-bottom">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="fw-semibold small text-dark"><?= e($act['title']) ?></div>
                                    <div class="text-muted" style="font-size:0.72rem;"><?= e(date('d-m-Y H:i', strtotime((string)$act['created_at']))) ?></div>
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
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-cash-coin me-1"></i> Record Pre-Order Advance Payment</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="recordPaymentForm" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="redirect_to" value="/pre-orders/view/<?= (int)$po['id'] ?>">
                <div class="modal-body">
                    <div class="alert alert-light border py-2 small mb-3">
                        Customer: <strong id="payModalCustomer"></strong> · Balance Due: <strong class="text-danger" id="payModalBalance"></strong>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Amount (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="amount" id="payModalAmount" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Payment Method <span class="text-danger">*</span></label>
                            <select name="payment_mode" class="form-select form-select-sm">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Reference / UTR / Cheque No.</label>
                            <input type="text" name="reference_no" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Remarks</label>
                        <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Optional payment note">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold"><i class="bi bi-check2-circle me-1"></i> Save Receipt</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Customer Booking Modal -->
<div class="modal fade" id="editBookingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-pencil me-1"></i> Edit Customer Booking</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editBookingForm" method="POST">
                <?= csrf_field() ?>
                <div class="modal-body">
                    <div class="mb-2 small text-muted">Customer: <strong id="editBookCustomer"></strong></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.001" min="0.001" name="quantity" id="editBookQty" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Rate (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="rate" id="editBookRate" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Remarks</label>
                        <input type="text" name="remarks" id="editBookRemarks" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold">Update Booking</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Quick Add Customer Modal (Exact match to Sales Entry Quick Customer Add) -->
<?php
$showCompState = trim((string)($companyState ?? \App\Core\Session::get('company_state', 'Maharashtra')));
$showCompStateCode = trim((string)($companyStateCode ?? \App\Core\Session::get('company_state_code', '27')));
if ($showCompState === '' && isset(INDIAN_STATES[$showCompStateCode])) {
    $showCompState = INDIAN_STATES[$showCompStateCode];
}
$showCustomersJson = [];
foreach (($customers ?? []) as $c) {
    $showCustomersJson[] = [
        'id' => (int)$c['id'],
        'name' => (string)$c['name'],
        'mobile' => (string)($c['mobile'] ?? ''),
        'state' => (string)($c['state'] ?? ''),
        'state_code' => (string)($c['state_code'] ?? ''),
        'gstin' => (string)($c['gstin'] ?? ''),
        'invoice_outstanding' => (float)($c['invoice_outstanding'] ?? 0),
    ];
}
?>
<div class="modal fade" id="showQuickCustomerModal" tabindex="-1" aria-labelledby="showQuickCustomerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="showQuickCustomerModalLabel">
                    <i class="bi bi-person-plus-fill me-2"></i> Add New Customer
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="showQuickCustomerForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e(\App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="showQcAlert" class="alert alert-danger d-none py-2 small"></div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Customer / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="showQcName" class="form-control form-control-sm" placeholder="e.g. Acme Corp / Rahul Sharma" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Number</label>
                            <input type="tel" name="mobile" id="showQcMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="showQcGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State <span class="text-danger">*</span></label>
                            <select name="state" id="showQcState" class="form-select form-select-sm" required>
                                <?php foreach (($states ?? INDIAN_STATES) as $stCode => $stName): ?>
                                    <?php $isDefState = (strcasecmp($stName, $showCompState) === 0 || ($showCompState === '' && (string)$stCode === (string)$showCompStateCode)); ?>
                                    <option value="<?= e($stName) ?>" data-code="<?= e((string)$stCode) ?>" <?= $isDefState ? 'selected' : '' ?>><?= e($stName) ?> (<?= e((string)$stCode) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email (Optional)</label>
                            <input type="email" name="email" id="showQcEmail" class="form-control form-control-sm" placeholder="customer@example.com">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Billing Address / City (Optional)</label>
                        <input type="text" name="address" id="showQcAddress" class="form-control form-control-sm" placeholder="Street / Area / City">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="showQcBtn" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Customer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const SHOW_COMPANY_STATE = <?= json_encode($showCompState) ?>;
    const SHOW_COMPANY_STATE_CODE = <?= json_encode($showCompStateCode) ?>;
    window.PO_SHOW_CUSTOMERS = <?= json_encode($showCustomersJson) ?>;

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }
    function normalizeText(s) {
        return String(s || '').trim().toLowerCase();
    }

    const qtyEl = document.getElementById('addBookQty');
    const rateEl = document.getElementById('addBookRate');
    const paidEl = document.getElementById('addBookPaid');
    const modeEl = document.getElementById('addBookPaymentMode');
    const hintEl = document.getElementById('addBookTotalHint');
    function syncBookingPaymentMode(modeChanged = false) {
        if (!qtyEl || !rateEl) return;
        const tot = (parseFloat(qtyEl.value) || 0) * (parseFloat(rateEl.value) || 0);
        if (hintEl) hintEl.textContent = 'Total: ₹' + tot.toFixed(2);
        if (!paidEl || !modeEl) return;
        const mode = String(modeEl.value || 'credit').toLowerCase();
        if (mode === 'credit') {
            paidEl.readOnly = false;
            paidEl.classList.remove('bg-light', 'fw-semibold', 'text-success');
            if (modeChanged) {
                paidEl.value = '0.00';
            }
        } else {
            paidEl.value = tot.toFixed(2);
            paidEl.readOnly = true;
            paidEl.classList.add('bg-light', 'fw-semibold', 'text-success');
        }
    }
    if (qtyEl) qtyEl.addEventListener('input', () => syncBookingPaymentMode(false));
    if (rateEl) rateEl.addEventListener('input', () => syncBookingPaymentMode(false));
    if (modeEl) modeEl.addEventListener('change', () => syncBookingPaymentMode(true));
    syncBookingPaymentMode(false);

    // Record Payment Modal wiring
    document.querySelectorAll('.btn-open-pay-modal').forEach(btn => {
        btn.addEventListener('click', () => {
            const bid = btn.getAttribute('data-booking-id');
            const cust = btn.getAttribute('data-customer');
            const bal = btn.getAttribute('data-balance');
            document.getElementById('recordPaymentForm').action = '<?= url('/pre-orders/bookings') ?>/' + bid + '/payments';
            document.getElementById('payModalCustomer').textContent = cust;
            document.getElementById('payModalBalance').textContent = '₹' + parseFloat(bal).toFixed(2);
            const amtEl = document.getElementById('payModalAmount');
            amtEl.value = bal;
            amtEl.max = bal;
            new bootstrap.Modal(document.getElementById('recordPaymentModal')).show();
        });
    });

    // Edit Booking Modal wiring
    document.querySelectorAll('.btn-open-edit-booking').forEach(btn => {
        btn.addEventListener('click', () => {
            const bid = btn.getAttribute('data-booking-id');
            document.getElementById('editBookingForm').action = '<?= url('/pre-orders/bookings/update') ?>/' + bid;
            document.getElementById('editBookCustomer').textContent = btn.getAttribute('data-customer');
            document.getElementById('editBookQty').value = btn.getAttribute('data-qty');
            document.getElementById('editBookRate').value = btn.getAttribute('data-rate');
            document.getElementById('editBookRemarks').value = btn.getAttribute('data-remarks') || '';
            new bootstrap.Modal(document.getElementById('editBookingModal')).show();
        });
    });

    // =========================================================================
    // Type, Search & Select Customer Picker in Add Customer Booking Panel
    // =========================================================================
    const custHidden = document.getElementById('addBookingCustomerSelect');
    const custSearch = document.getElementById('addBookingCustomerSearch');
    const custDropdown = document.getElementById('addBookingCustomerDropdown');
    const custClearBtn = document.getElementById('btnClearShowCustomer');
    const bookingForm = document.getElementById('addCustomerBookingForm');
    const qcModalEl = document.getElementById('showQuickCustomerModal');
    const qcForm = document.getElementById('showQuickCustomerForm');
    const qcStateEl = document.getElementById('showQcState');

    let custHighlightIdx = -1;
    let custFiltered = [];

    function ensureShowCompanyStateSelected() {
        if (!qcStateEl) return;
        let matched = false;
        for (const opt of qcStateEl.options) {
            if (SHOW_COMPANY_STATE && opt.value.toLowerCase() === SHOW_COMPANY_STATE.toLowerCase()) {
                opt.selected = true;
                matched = true;
                break;
            }
        }
        if (!matched && SHOW_COMPANY_STATE_CODE) {
            for (const opt of qcStateEl.options) {
                if (String(opt.dataset.code || '') === String(SHOW_COMPANY_STATE_CODE)) {
                    opt.selected = true;
                    break;
                }
            }
        }
    }

    function openShowQuickCustomerModal(prefillName = '') {
        if (!qcModalEl) return false;
        if (qcModalEl.classList.contains('show') || qcModalEl.dataset.quickOpening === '1') return false;
        if (custDropdown) custDropdown.classList.add('d-none');
        const trimmed = String(prefillName || '').trim();
        qcModalEl.dataset.quickOpening = '1';
        qcModalEl.dataset.pendingPrefill = trimmed;
        const alertEl = document.getElementById('showQcAlert');
        if (alertEl) { alertEl.classList.add('d-none'); alertEl.textContent = ''; }
        if (qcForm) qcForm.reset();
        ensureShowCompanyStateSelected();
        const nameIn = document.getElementById('showQcName');
        if (nameIn) nameIn.value = trimmed;
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(qcModalEl).show();
            return true;
        }
        qcModalEl.dataset.quickOpening = '';
        return false;
    }

    function selectShowCustomer(c, moveFocus = true) {
        if (!c || !custHidden || !custSearch) return;
        custHidden.value = String(c.id);
        custSearch.value = c.name + (c.mobile ? ' (' + c.mobile + ')' : '');
        if (custClearBtn) custClearBtn.classList.remove('d-none');
        if (custDropdown) custDropdown.classList.add('d-none');
        custHighlightIdx = -1;
        if (moveFocus && qtyEl) {
            qtyEl.focus();
            try { qtyEl.select(); } catch (err) {}
        }
    }

    function filterShowCustomers(rawQuery) {
        const q = normalizeText(rawQuery);
        if (!q) return window.PO_SHOW_CUSTOMERS.slice(0, 25);
        return window.PO_SHOW_CUSTOMERS.filter(c =>
            (c.name && c.name.toLowerCase().includes(q)) ||
            (c.mobile && String(c.mobile).toLowerCase().includes(q)) ||
            (c.gstin && c.gstin.toLowerCase().includes(q))
        ).slice(0, 25);
    }

    function findExactShowCustomer(rawQuery) {
        const q = normalizeText(rawQuery);
        if (!q) return null;
        return window.PO_SHOW_CUSTOMERS.find(c => normalizeText(c.name) === q) || null;
    }

    function renderShowCustomerDropdown(rawQuery) {
        if (!custDropdown) return;
        const trimmed = String(rawQuery || '').trim();
        const hasExact = trimmed ? !!findExactShowCustomer(trimmed) : false;
        custFiltered = filterShowCustomers(rawQuery);

        if (!custFiltered.length) {
            if (trimmed) {
                custDropdown.innerHTML = `
                    <div class="p-3 text-center text-muted small">
                        <div class="mb-2"><i class="bi bi-search me-1"></i> No matching customer found for <strong>"${escapeHtml(trimmed)}"</strong></div>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold show-create-cust-opt">
                            <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmed)}" as New Customer <kbd class="ms-1 bg-primary text-white">Enter</kbd>
                        </button>
                    </div>
                `;
                custDropdown.querySelector('.show-create-cust-opt')?.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    openShowQuickCustomerModal(trimmed);
                });
            } else {
                custDropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No customers found. Click <strong>+</strong> to add one.</div>`;
            }
            custDropdown.classList.remove('d-none');
            return;
        }

        if (custHighlightIdx >= custFiltered.length) custHighlightIdx = 0;
        let html = '';
        custFiltered.forEach((c, idx) => {
            const due = parseFloat(c.invoice_outstanding || 0);
            html += `
                <div class="type-select-option ${idx === custHighlightIdx ? 'active' : ''}" data-idx="${idx}">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <div class="fw-bold text-dark">${escapeHtml(c.name)}</div>
                            <div class="text-muted small">
                                ${c.mobile ? '<i class="bi bi-phone me-1"></i>' + escapeHtml(c.mobile) : 'No Phone'}
                                ${c.state ? ' &bull; ' + escapeHtml(c.state) : ''}
                                ${c.gstin ? ' &bull; GST: ' + escapeHtml(c.gstin) : ''}
                            </div>
                        </div>
                        <div class="text-end text-nowrap">
                            <span class="badge ${due > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'}">
                                Due: ₹${due.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                            </span>
                        </div>
                    </div>
                </div>
            `;
        });
        if (trimmed && !hasExact) {
            html += `
                <div class="p-2 border-top bg-light text-center">
                    <button type="button" class="btn btn-xs btn-outline-primary fw-semibold show-create-cust-opt py-1 px-2 small">
                        <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmed)}" as New Customer
                    </button>
                </div>
            `;
        }
        custDropdown.innerHTML = html;
        custDropdown.classList.remove('d-none');

        custDropdown.querySelectorAll('.type-select-option').forEach(opt => {
            opt.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const idx = parseInt(this.dataset.idx, 10);
                if (custFiltered[idx]) selectShowCustomer(custFiltered[idx], true);
            });
        });
        custDropdown.querySelector('.show-create-cust-opt')?.addEventListener('mousedown', function(e) {
            e.preventDefault();
            openShowQuickCustomerModal(trimmed);
        });
    }

    if (custSearch) {
        custSearch.addEventListener('focus', function() {
            custHighlightIdx = -1;
            renderShowCustomerDropdown(custHidden && custHidden.value ? '' : this.value);
        });
        custSearch.addEventListener('input', function() {
            if (custHidden) custHidden.value = '';
            if (custClearBtn) custClearBtn.classList.add('d-none');
            custHighlightIdx = 0;
            renderShowCustomerDropdown(this.value);
        });
        custSearch.addEventListener('keydown', function(e) {
            const isOpen = custDropdown && !custDropdown.classList.contains('d-none');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    custHighlightIdx = 0;
                    renderShowCustomerDropdown(this.value);
                } else if (custFiltered.length) {
                    custHighlightIdx = (custHighlightIdx + 1) % custFiltered.length;
                    renderShowCustomerDropdown(this.value);
                    custDropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (isOpen && custFiltered.length) {
                    custHighlightIdx = (custHighlightIdx - 1 + custFiltered.length) % custFiltered.length;
                    renderShowCustomerDropdown(this.value);
                    custDropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const typed = this.value.trim();
                if (isOpen && custHighlightIdx >= 0 && custFiltered[custHighlightIdx]) {
                    selectShowCustomer(custFiltered[custHighlightIdx], true);
                    return;
                }
                if (custHidden && custHidden.value) {
                    if (custDropdown) custDropdown.classList.add('d-none');
                    if (qtyEl) { qtyEl.focus(); try { qtyEl.select(); } catch (err) {} }
                    return;
                }
                const exact = findExactShowCustomer(typed);
                if (exact) {
                    selectShowCustomer(exact, true);
                    return;
                }
                if (typed !== '') {
                    openShowQuickCustomerModal(typed);
                }
            } else if (e.key === 'Escape') {
                if (isOpen) {
                    e.preventDefault();
                    e.stopPropagation();
                    custDropdown.classList.add('d-none');
                    custHighlightIdx = -1;
                }
            }
        });
        custSearch.addEventListener('blur', function() {
            setTimeout(() => {
                if (custDropdown) custDropdown.classList.add('d-none');
            }, 150);
        });
    }

    if (custClearBtn) {
        custClearBtn.addEventListener('click', function() {
            if (custHidden) custHidden.value = '';
            if (custSearch) { custSearch.value = ''; custSearch.focus(); }
            custClearBtn.classList.add('d-none');
        });
    }

    document.getElementById('btnShowHeaderQuickCustomer')?.addEventListener('click', () => {
        const prefill = (custHidden && !custHidden.value && custSearch) ? custSearch.value.trim() : '';
        openShowQuickCustomerModal(prefill);
    });
    document.getElementById('btnInlineShowQuickCustomer')?.addEventListener('click', () => {
        const prefill = (custHidden && !custHidden.value && custSearch) ? custSearch.value.trim() : '';
        openShowQuickCustomerModal(prefill);
    });

    if (bookingForm) {
        bookingForm.addEventListener('submit', function(e) {
            if (!custHidden || !custHidden.value) {
                e.preventDefault();
                alert('Please type and select a customer from the suggestions (or press Enter to Quick Add).');
                if (custSearch) custSearch.focus();
            }
        });
    }

    // Auto-focus name & preserve company state on Quick Customer Modal events
    if (qcModalEl) {
        qcModalEl.addEventListener('shown.bs.modal', function() {
            this.dataset.quickOpening = '';
            ensureShowCompanyStateSelected();
            const nameIn = document.getElementById('showQcName');
            if (nameIn) {
                const prefill = (this.dataset.pendingPrefill || '').trim();
                if (prefill) nameIn.value = prefill;
                nameIn.focus();
                if (nameIn.value) {
                    const len = nameIn.value.length;
                    try { nameIn.setSelectionRange(len, len); } catch (err) {}
                }
            }
        });
        qcModalEl.addEventListener('hidden.bs.modal', function() {
            const created = this.dataset.justCreated === '1';
            this.dataset.quickOpening = '';
            this.dataset.pendingPrefill = '';
            this.dataset.justCreated = '';
            if (qcForm) qcForm.reset();
            ensureShowCompanyStateSelected();
            const alertEl = document.getElementById('showQcAlert');
            if (alertEl) { alertEl.classList.add('d-none'); alertEl.textContent = ''; }
            if (!created && custSearch && (!custHidden || !custHidden.value)) {
                custSearch.focus();
            }
        });
    }

    // Auto-select state if user enters valid 2-digit GSTIN prefix
    const showGstinEl = document.getElementById('showQcGstin');
    if (showGstinEl && qcStateEl) {
        showGstinEl.addEventListener('input', function() {
            const val = this.value.trim();
            if (val.length >= 2 && /^\d{2}/.test(val)) {
                const code = val.substring(0, 2);
                for (const opt of qcStateEl.options) {
                    if (String(opt.dataset.code || '') === code) {
                        opt.selected = true;
                        break;
                    }
                }
            }
        });
    }

    // Quick Add Customer AJAX wiring
    if (qcForm) {
        qcForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const alertEl = document.getElementById('showQcAlert');
            const btn = document.getElementById('showQcBtn');
            const origHtml = btn.innerHTML;
            alertEl.classList.add('d-none');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Creating...';
            try {
                const resp = await fetch('<?= url('/customers/quick-store') ?>', {
                    method: 'POST',
                    body: new FormData(this),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const text = await resp.text();
                let res;
                try {
                    res = JSON.parse(text);
                } catch (jsonErr) {
                    alertEl.textContent = 'Server response error: ' + (text.substring(0, 100) || 'Unknown response');
                    alertEl.classList.remove('d-none');
                    return;
                }
                if (!res.success || !res.data) {
                    alertEl.textContent = res.error || res.message || 'Could not create customer.';
                    alertEl.classList.remove('d-none');
                    return;
                }
                const c = {
                    id: parseInt(res.data.id, 10),
                    name: String(res.data.name || ''),
                    mobile: String(res.data.mobile || ''),
                    state: String(res.data.state || SHOW_COMPANY_STATE || ''),
                    state_code: String(res.data.state_code || SHOW_COMPANY_STATE_CODE || ''),
                    gstin: String(res.data.gstin || ''),
                    invoice_outstanding: parseFloat(res.data.invoice_outstanding || 0) || 0,
                };
                window.PO_SHOW_CUSTOMERS.unshift(c);
                selectShowCustomer(c, true);
                qcModalEl.dataset.justCreated = '1';
                this.reset();
                ensureShowCompanyStateSelected();
                const m = bootstrap.Modal.getInstance(qcModalEl);
                if (m) m.hide();
                if (typeof showToast === 'function') {
                    showToast(`Customer "${c.name}" created and selected!`, 'success');
                }
            } catch (err) {
                alertEl.textContent = 'Error: ' + err.message;
                alertEl.classList.remove('d-none');
            } finally {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    }

    ensureShowCompanyStateSelected();
})();
</script>
