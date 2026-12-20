<?php
$type = $reportType ?? 'register';
$tabs = [
    'register' => ['label' => 'Pre-Order Register', 'icon' => 'bi-journal-text'],
    'item_wise' => ['label' => 'Item-wise Summary', 'icon' => 'bi-box-seam'],
    'customer_wise' => ['label' => 'Customer-wise Summary', 'icon' => 'bi-people'],
    'pending_allocation' => ['label' => 'Pending Allocation', 'icon' => 'bi-hourglass-split'],
    'payments' => ['label' => 'Advance Payments', 'icon' => 'bi-cash-stack'],
    'outstanding_payments' => ['label' => 'Outstanding Payments', 'icon' => 'bi-exclamation-circle'],
    'sales_conversion' => ['label' => 'Sales Conversion', 'icon' => 'bi-file-earmark-check'],
    'delivery_pending' => ['label' => 'Delivery Date Pending', 'icon' => 'bi-truck'],
];
$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-bar-chart-line me-2 text-primary"></i> Pre-Order Reports</h4>
        <p class="text-muted small mb-0">Comprehensive operational, payment, stock allocation, and conversion analytics</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/pre-orders') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Pre-Orders</a>
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
    </div>
</div>

<!-- KPI Summary Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Active Pre-Orders / Booked</div>
            <div class="fs-5 fw-bold text-primary"><?= (int)($kpis['active_pre_orders'] ?? 0) ?> <span class="small text-dark fw-normal">(<?= $fmtQty($kpis['total_booked_qty'] ?? 0) ?> qty)</span></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Allocated / Pending Alloc.</div>
            <div class="fs-5 fw-bold text-success"><?= $fmtQty($kpis['total_allocated_qty'] ?? 0) ?> <span class="small text-warning-emphasis fw-normal">/ <?= $fmtQty($kpis['total_pending_allocation'] ?? 0) ?></span></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Advance Received / Outstanding</div>
            <div class="fs-6 fw-bold text-success"><?= formatCurrency($kpis['total_amount_received'] ?? 0) ?> <span class="small text-danger fw-normal">/ <?= formatCurrency($kpis['total_outstanding_amount'] ?? 0) ?></span></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Converted Sales Value</div>
            <div class="fs-5 fw-bold text-dark"><?= formatCurrency($kpis['total_converted_sales_amount'] ?? 0) ?></div>
        </div></div>
    </div>
</div>

<!-- 8 Report Tabs -->
<ul class="nav nav-pills flex-wrap gap-1 mb-3">
    <?php foreach ($tabs as $key => $meta): ?>
        <li class="nav-item">
            <a href="<?= url('/pre-orders/reports?type=' . $key) ?>" class="nav-link py-1 px-3 small <?= $type === $key ? 'active' : 'bg-white border text-dark' ?>">
                <i class="bi <?= $meta['icon'] ?> me-1"></i> <?= e($meta['label']) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<!-- Filters & Report Table -->
<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/pre-orders/reports') ?>" method="GET" class="row g-2 align-items-end w-100">
            <input type="hidden" name="type" value="<?= e($type) ?>">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Start Date</label>
                <input type="text" name="start_date" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY" value="<?= e($rawFilters['start_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">End Date</label>
                <input type="text" name="end_date" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY" value="<?= e($rawFilters['end_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Item Filter</label>
                <select name="item_id" class="form-select form-select-sm">
                    <option value="">All Items</option>
                    <?php foreach (($items ?? []) as $it): ?>
                        <option value="<?= (int)$it['id'] ?>" <?= ((string)($rawFilters['item_id'] ?? '') === (string)$it['id']) ? 'selected' : '' ?>>
                            <?= e($it['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i> Apply</button>
                <a href="<?= url('/pre-orders/reports?type=' . e($type)) ?>" class="btn btn-sm btn-light border">Reset</a>
            </div>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" style="font-size:0.86rem;">
                <?php if ($type === 'item_wise'): ?>
                    <thead>
                        <tr>
                            <th>Item</th><th class="text-center">PO Count</th><th class="text-end">Max Qty</th>
                            <th class="text-end">Booked</th><th class="text-end">Allocated</th><th class="text-end">Invoiced</th>
                            <th class="text-end">Booking Amt</th><th class="text-end">Paid Amt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No records found.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($r['item_name']) ?> <span class="text-muted small"><?= e($r['item_code'] ?? '') ?></span></td>
                                <td class="text-center"><?= (int)$r['pre_order_count'] ?></td>
                                <td class="text-end"><?= $fmtQty($r['total_max_qty']) ?></td>
                                <td class="text-end fw-bold text-primary"><?= $fmtQty($r['booked_qty']) ?></td>
                                <td class="text-end text-info"><?= $fmtQty($r['allocated_qty']) ?></td>
                                <td class="text-end text-success"><?= $fmtQty($r['invoiced_qty']) ?></td>
                                <td class="text-end"><?= formatCurrency($r['booking_amount']) ?></td>
                                <td class="text-end text-success fw-semibold"><?= formatCurrency($r['paid_amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'customer_wise'): ?>
                    <thead>
                        <tr>
                            <th>Customer</th><th class="text-center">Bookings</th><th class="text-end">Booked Qty</th>
                            <th class="text-end">Allocated</th><th class="text-end">Invoiced</th>
                            <th class="text-end">Total Amt</th><th class="text-end">Paid Amt</th><th class="text-end">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No records found.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($r['customer_name']) ?> <span class="text-muted small"><?= e($r['customer_mobile'] ?? '') ?></span></td>
                                <td class="text-center"><?= (int)$r['booking_count'] ?></td>
                                <td class="text-end fw-bold"><?= $fmtQty($r['booked_qty']) ?></td>
                                <td class="text-end text-info"><?= $fmtQty($r['allocated_qty']) ?></td>
                                <td class="text-end text-success"><?= $fmtQty($r['invoiced_qty']) ?></td>
                                <td class="text-end"><?= formatCurrency($r['total_amount']) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($r['paid_amount']) ?></td>
                                <td class="text-end text-danger fw-semibold"><?= formatCurrency($r['balance_amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'pending_allocation'): ?>
                    <thead>
                        <tr>
                            <th>PO #</th><th>Booking Date</th><th>Customer</th><th>Item</th>
                            <th class="text-end">Booked</th><th class="text-end">Allocated</th><th class="text-end">Pending Alloc.</th><th>Delivery</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">All active bookings are fully allocated!</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><a href="<?= url('/pre-orders/view/' . (int)$r['pre_order_id']) ?>" class="fw-bold text-decoration-none"><?= e($r['voucher_number']) ?></a></td>
                                <td><?= formatDate($r['booking_date']) ?></td>
                                <td><a href="<?= url('/pre-orders/bookings/' . (int)$r['id']) ?>" class="text-decoration-none"><?= e($r['customer_name']) ?></a></td>
                                <td><?= e($r['item_name']) ?></td>
                                <td class="text-end"><?= $fmtQty($r['quantity']) ?></td>
                                <td class="text-end"><?= $fmtQty($r['allocated_qty']) ?></td>
                                <td class="text-end fw-bold text-warning-emphasis"><?= $fmtQty($r['pending_alloc_qty']) ?> <?= e($r['unit_name']) ?></td>
                                <td><?= !empty($r['delivery_date']) ? formatDate($r['delivery_date']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'payments'): ?>
                    <thead>
                        <tr>
                            <th>Receipt #</th><th>Date</th><th>PO #</th><th>Customer</th><th>Item</th><th>Mode</th><th>Reference</th><th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No Pre-Order advance payments found.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="fw-bold">
                                    <?php if (!empty($r['receipt_id'])): ?>
                                        <a href="<?= url('/vouchers/receipts/view/' . (int)$r['receipt_id']) ?>" target="_blank" class="text-decoration-none"><?= e($r['receipt_number']) ?></a>
                                    <?php else: ?>
                                        <?= e($r['receipt_number']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= formatDate($r['payment_date']) ?></td>
                                <td><?= e($r['voucher_number']) ?></td>
                                <td><?= e($r['customer_name']) ?></td>
                                <td><?= e($r['item_name']) ?></td>
                                <td><span class="badge bg-light text-dark border text-uppercase"><?= e($r['payment_mode']) ?></span></td>
                                <td class="small text-muted"><?= e($r['reference_no'] ?? '—') ?></td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($r['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'outstanding_payments'): ?>
                    <thead>
                        <tr>
                            <th>PO #</th><th>Customer</th><th>Item</th><th class="text-end">Qty</th>
                            <th class="text-end">Total Amt</th><th class="text-end">Paid Amt</th><th class="text-end">Outstanding</th><th>Delivery</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No outstanding Pre-Order balances!</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><a href="<?= url('/pre-orders/view/' . (int)$r['pre_order_id']) ?>" class="fw-bold text-decoration-none"><?= e($r['voucher_number']) ?></a></td>
                                <td><a href="<?= url('/pre-orders/bookings/' . (int)$r['id']) ?>" class="text-decoration-none"><?= e($r['customer_name']) ?></a></td>
                                <td><?= e($r['item_name']) ?></td>
                                <td class="text-end"><?= $fmtQty($r['quantity']) ?></td>
                                <td class="text-end"><?= formatCurrency($r['total_amount']) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($r['paid_amount']) ?></td>
                                <td class="text-end fw-bold text-danger"><?= formatCurrency($r['balance_amount']) ?></td>
                                <td><?= !empty($r['delivery_date']) ? formatDate($r['delivery_date']) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'sales_conversion'): ?>
                    <thead>
                        <tr>
                            <th>Draft #</th><th>Date</th><th>Customer</th><th class="text-center">Lines</th>
                            <th class="text-end">Grand Total</th><th class="text-end">Advance Applied</th><th class="text-center">Status</th><th>Sales Invoice</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No Sales Drafts or conversions recorded yet.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><a href="<?= url('/pre-orders/drafts/' . (int)$r['id']) ?>" class="fw-bold text-decoration-none"><?= e($r['draft_number']) ?></a></td>
                                <td><?= formatDate($r['draft_date']) ?></td>
                                <td><?= e($r['customer_name']) ?></td>
                                <td class="text-center"><?= (int)($r['item_count'] ?? 0) ?></td>
                                <td class="text-end fw-semibold"><?= formatCurrency($r['grand_total']) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($r['advance_applied']) ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border text-capitalize"><?= e($r['status']) ?></span></td>
                                <td>
                                    <?php if (!empty($r['sale_id'])): ?>
                                        <a href="<?= url('/sales/view/' . (int)$r['sale_id']) ?>" class="fw-semibold text-success text-decoration-none"><?= e($r['invoice_number']) ?></a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php elseif ($type === 'delivery_pending'): ?>
                    <thead>
                        <tr>
                            <th>Delivery Date</th><th>PO #</th><th>Item</th><th class="text-end">Booked</th>
                            <th class="text-end">Allocated</th><th class="text-end">Invoiced</th><th class="text-end">Pending Delivery</th><th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="8" class="text-center py-4 text-muted">No pending Pre-Order deliveries.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= !empty($r['delivery_date']) ? formatDate($r['delivery_date']) : '<span class="text-muted">Not Set</span>' ?></td>
                                <td><a href="<?= url('/pre-orders/view/' . (int)$r['id']) ?>" class="fw-bold text-decoration-none"><?= e($r['voucher_number']) ?></a></td>
                                <td><?= e($r['item_name']) ?></td>
                                <td class="text-end"><?= $fmtQty($r['booked_qty']) ?></td>
                                <td class="text-end text-info"><?= $fmtQty($r['allocated_qty']) ?></td>
                                <td class="text-end text-success"><?= $fmtQty($r['invoiced_qty']) ?></td>
                                <td class="text-end fw-bold text-danger"><?= $fmtQty($r['pending_qty']) ?> <?= e($r['unit_name']) ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border text-capitalize"><?= e(str_replace('_', ' ', (string)$r['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                <?php else: /* register */ ?>
                    <thead>
                        <tr>
                            <th>PO #</th><th>Date</th><th>Item</th><th class="text-end">Max</th><th class="text-end">Booked</th>
                            <th class="text-end">Allocated</th><th class="text-end">Booking Amt</th><th class="text-end">Paid</th><th class="text-end">Pending</th><th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?><tr><td colspan="10" class="text-center py-4 text-muted">No Pre-Order vouchers found.</td></tr><?php endif; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><a href="<?= url('/pre-orders/view/' . (int)$r['id']) ?>" class="fw-bold text-decoration-none"><?= e($r['voucher_number']) ?></a></td>
                                <td><?= formatDate($r['pre_order_date']) ?></td>
                                <td><?= e($r['item_name']) ?></td>
                                <td class="text-end"><?= $fmtQty($r['max_quantity']) ?></td>
                                <td class="text-end fw-bold text-primary"><?= $fmtQty($r['booked_qty']) ?></td>
                                <td class="text-end text-info"><?= $fmtQty($r['allocated_qty']) ?></td>
                                <td class="text-end"><?= formatCurrency($r['total_booking_amount']) ?></td>
                                <td class="text-end text-success"><?= formatCurrency($r['total_paid_amount']) ?></td>
                                <td class="text-end text-danger"><?= formatCurrency($r['total_pending_amount']) ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border text-capitalize"><?= e(str_replace('_', ' ', (string)$r['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>
