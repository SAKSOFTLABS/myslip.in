<?php
$statusBadge = static function (string $status): string {
    return match ($status) {
        'converted' => '<span class="badge bg-success">Converted</span>',
        'partially_converted' => '<span class="badge bg-info text-dark">Partially Converted</span>',
        'fully_allocated' => '<span class="badge bg-primary">Fully Allocated</span>',
        'partially_allocated' => '<span class="badge bg-warning text-dark">Partially Allocated</span>',
        'cancelled' => '<span class="badge bg-danger">Cancelled</span>',
        default => '<span class="badge bg-secondary-subtle text-secondary border">Open</span>',
    };
};
$allocBadge = static function (string $status): string {
    return match ($status) {
        'fully_allocated' => '<span class="badge bg-success-subtle text-success border border-success-subtle">Allocated</span>',
        'partially_allocated' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partial</span>',
        default => '<span class="badge bg-light text-muted border">Not Allocated</span>',
    };
};
$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
$canCreate = \App\Services\PermissionService::can(null, 'pre_order.create');
$canEdit = \App\Services\PermissionService::can(null, 'pre_order.edit');
$canCancel = \App\Services\PermissionService::can(null, 'pre_order.cancel');
$canDelete = \App\Services\PermissionService::can(null, 'pre_order.delete');
$canAddBooking = \App\Services\PermissionService::can(null, 'pre_order.add_booking');
$canGenDraft = \App\Services\PermissionService::can(null, 'pre_order.generate_draft');
$canReports = \App\Services\PermissionService::can(null, 'pre_order.view_reports');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-calendar2-check me-2 text-primary"></i> Pre-Orders</h4>
        <p class="text-muted small mb-0">Manage item-wise pre-order batches, customer advance bookings, FIFO purchase stock allocation, and Sales Draft conversion</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/pre-orders/drafts') ?>" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-file-earmark-check"></i> Sales Drafts
            <?php if (($openDraftsCount ?? 0) > 0): ?>
                <span class="badge bg-danger rounded-pill"><?= (int)$openDraftsCount ?></span>
            <?php endif; ?>
        </a>
        <?php if ($canReports): ?>
            <a href="<?= url('/pre-orders/reports') ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-bar-chart-line"></i> Reports
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a href="<?= url('/pre-orders/create') ?>" class="btn btn-primary-custom btn-sm shadow-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-plus-lg"></i> Create Pre-Order
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Dashboard KPI Cards (9 KPIs across 2 clean rows) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Active Pre-Orders</div>
                <div class="fs-5 fw-bold text-primary"><?= (int)($kpis['active_pre_orders'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Booked / Cap. Left</div>
                <div class="fs-5 fw-bold text-dark">
                    <?= $fmtQty($kpis['total_booked_qty'] ?? 0) ?>
                    <span class="small fw-normal text-muted">/ <?= $fmtQty($kpis['total_remaining_capacity'] ?? 0) ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Allocated / Pending</div>
                <div class="fs-5 fw-bold text-success">
                    <?= $fmtQty($kpis['total_allocated_qty'] ?? 0) ?>
                    <span class="small fw-normal text-warning-emphasis">/ <?= $fmtQty($kpis['total_pending_allocation'] ?? 0) ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Booking Value</div>
                <div class="fs-6 fw-bold text-dark"><?= formatCurrency($kpis['total_booking_amount'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Advance Received</div>
                <div class="fs-6 fw-bold text-success"><?= formatCurrency($kpis['total_amount_received'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Outstanding / Converted</div>
                <div class="fs-6 fw-bold text-danger"><?= formatCurrency($kpis['total_outstanding_amount'] ?? 0) ?></div>
                <div class="small text-muted" style="font-size:0.72rem;">Conv: <?= formatCurrency($kpis['total_converted_sales_amount'] ?? 0) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Filterable 14-Column Pre-Order List -->
<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/pre-orders') ?>" method="GET" class="row g-2 align-items-end w-100">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Voucher #</label>
                <input type="text" name="voucher_number" class="form-control form-control-sm" placeholder="Search PO #..." value="<?= e($rawFilters['voucher_number'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Item</label>
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All Items</option>
                    <?php foreach (($items ?? []) as $it): ?>
                        <option value="<?= (int)$it['id'] ?>" <?= ((string)($rawFilters['item_id'] ?? '') === (string)$it['id']) ? 'selected' : '' ?>>
                            <?= e($it['name']) ?><?= !empty($it['code']) ? ' (' . e($it['code']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <?php $st = $rawFilters['status'] ?? 'all'; ?>
                    <option value="all" <?= $st === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="active_only" <?= $st === 'active_only' ? 'selected' : '' ?>>Active / Pending</option>
                    <option value="open" <?= $st === 'open' ? 'selected' : '' ?>>Open</option>
                    <option value="partially_allocated" <?= $st === 'partially_allocated' ? 'selected' : '' ?>>Partially Allocated</option>
                    <option value="fully_allocated" <?= $st === 'fully_allocated' ? 'selected' : '' ?>>Fully Allocated</option>
                    <option value="partially_converted" <?= $st === 'partially_converted' ? 'selected' : '' ?>>Partially Converted</option>
                    <option value="converted" <?= $st === 'converted' ? 'selected' : '' ?>>Converted</option>
                    <option value="cancelled" <?= $st === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Payment Status</label>
                <select name="payment_status" class="form-select form-select-sm">
                    <?php $pst = $rawFilters['payment_status'] ?? 'all'; ?>
                    <option value="all" <?= $pst === 'all' ? 'selected' : '' ?>>All Payments</option>
                    <option value="unpaid" <?= $pst === 'unpaid' ? 'selected' : '' ?>>Pending (Unpaid)</option>
                    <option value="partial" <?= $pst === 'partial' ? 'selected' : '' ?>>Partially Paid</option>
                    <option value="paid" <?= $pst === 'paid' ? 'selected' : '' ?>>Paid</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Date Range</label>
                <div class="input-group input-group-sm">
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e(parseDateToDb($rawFilters['start_date'] ?? '') ?: '') ?>">
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e(parseDateToDb($rawFilters['end_date'] ?? '') ?: '') ?>">
                </div>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="<?= url('/pre-orders') ?>" class="btn btn-sm btn-light border">Reset</a>
            </div>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" style="font-size: 0.87rem;">
                <thead>
                    <tr>
                        <th>PO #</th>
                        <th>Date</th>
                        <th>Item</th>
                        <th class="text-end">Max Qty</th>
                        <th class="text-end">Booked</th>
                        <th class="text-end">Allocated</th>
                        <th class="text-end">Booking Amt</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Pending</th>
                        <th>Delivery</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($preOrders)): ?>
                        <tr>
                            <td colspan="12" class="text-center py-5 text-muted">
                                <i class="bi bi-calendar2-check fs-2 d-block mb-2 opacity-50"></i>
                                No Pre-Order vouchers found.
                                <?php if ($canCreate): ?>
                                    Click <strong>"Create Pre-Order"</strong> to launch your first Pre-Order batch.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($preOrders as $po): ?>
                            <?php
                                $isCancelled = ($po['status'] ?? '') === 'cancelled';
                                $isConverted = ($po['status'] ?? '') === 'converted';
                                $canAddMore = !$isCancelled && !$isConverted && (float)$po['remaining_qty'] > 0.0001;
                                $hasEligibleDraft = !$isCancelled && (float)($po['eligible_draft_qty'] ?? 0) > 0.0001;
                            ?>
                            <tr class="<?= $isCancelled ? 'table-danger opacity-75' : '' ?>">
                                <td>
                                    <a href="<?= url('/pre-orders/view/' . (int)$po['id']) ?>" class="fw-bold text-primary text-decoration-none">
                                        <?= e($po['voucher_number']) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= formatDate($po['pre_order_date']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($po['item_name']) ?></div>
                                    <?php if (!empty($po['item_code'])): ?>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= e($po['item_code']) ?> · <?= e($po['unit_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold"><?= $fmtQty($po['max_quantity']) ?></td>
                                <td class="text-end fw-bold text-primary"><?= $fmtQty($po['booked_qty']) ?></td>
                                <td class="text-end">
                                    <span class="fw-semibold"><?= $fmtQty($po['allocated_qty']) ?></span>
                                    <div style="font-size:0.7rem;"><?= $allocBadge((string)($po['allocation_status'] ?? 'not_allocated')) ?></div>
                                </td>
                                <td class="text-end"><?= formatCurrency($po['total_booking_amount']) ?></td>
                                <td class="text-end text-success fw-semibold"><?= formatCurrency($po['total_paid_amount']) ?></td>
                                <td class="text-end <?= (float)$po['total_pending_amount'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= formatCurrency($po['total_pending_amount']) ?></td>
                                <td class="text-nowrap"><?= !empty($po['delivery_date']) ? formatDate($po['delivery_date']) : '<span class="text-muted">—</span>' ?></td>
                                <td class="text-center"><?= $statusBadge((string)($po['status'] ?? 'open')) ?></td>
                                <td class="text-center text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('/pre-orders/view/' . (int)$po['id']) ?>" class="btn btn-outline-primary" title="View Pre-Order Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <?php if ($canAddBooking && $canAddMore): ?>
                                            <a href="<?= url('/pre-orders/view/' . (int)$po['id'] . '?add_customer=1') ?>" class="btn btn-outline-success" title="Add Customer Booking">
                                                <i class="bi bi-person-plus"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canEdit && !$isCancelled): ?>
                                            <a href="<?= url('/pre-orders/edit/' . (int)$po['id']) ?>" class="btn btn-outline-secondary" title="Edit Pre-Order">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canGenDraft && $hasEligibleDraft): ?>
                                            <form action="<?= url('/pre-orders/' . (int)$po['id'] . '/generate-drafts') ?>" method="POST" class="d-inline" onsubmit="return confirm('Generate customer Sales Invoice Draft(s) for allocated items?');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-outline-dark" title="Generate Sales Drafts">
                                                    <i class="bi bi-file-earmark-arrow-up"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canCancel && !$isCancelled && !$isConverted): ?>
                                            <form action="<?= url('/pre-orders/cancel/' . (int)$po['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('Cancel Pre-Order <?= e($po['voucher_number']) ?>?');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-outline-warning text-dark" title="Cancel Pre-Order">
                                                    <i class="bi bi-x-circle"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canDelete): ?>
                                            <form action="<?= url('/pre-orders/delete/' . (int)$po['id']) ?>" method="POST" class="d-inline" onsubmit="return confirm('PERMANENTLY DELETE Pre-Order <?= e($po['voucher_number']) ?> and ALL related transactions (bookings, advance receipts, ledger entries, stock allocations, sales drafts & finalised sales invoices)?\n\nThis action cannot be undone.');">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-outline-danger" title="Delete Pre-Order & All Related Transactions">
                                                    <i class="bi bi-trash"></i>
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
