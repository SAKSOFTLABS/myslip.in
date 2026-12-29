<?php
$tab = ($activeTab ?? 'sales') === 'pre_orders' ? 'pre_orders' : 'sales';
$sRows = is_array($salesRows ?? null) ? $salesRows : [];
$sSum  = is_array($salesSummary ?? null) ? $salesSummary : ['total_active_units' => 0, 'pending_count' => 0, 'delivered_count' => 0, 'cancelled_count' => 0];
$sF    = is_array($salesFilters ?? null) ? $salesFilters : [];

$pRows = is_array($preOrderRows ?? null) ? $preOrderRows : [];
$pSum  = is_array($preOrderSummary ?? null) ? $preOrderSummary : ['total_active_units' => 0, 'pending_count' => 0, 'delivered_count' => 0, 'overdue_count' => 0, 'cancelled_count' => 0];
$pF    = is_array($preOrderFilters ?? null) ? $preOrderFilters : [];

$canUpdateDelivery = !empty($canUpdate);

$paymentBadge = static function (string $status): string {
    $s = strtolower(trim($status));
    return match ($s) {
        'paid'    => '<span class="badge bg-success-subtle text-success border border-success-subtle">Paid</span>',
        'partial', 'partially_paid' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Partial</span>',
        default   => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Unpaid</span>',
    };
};
?>

<style>
.delivery-kpi-card {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    padding: 0.75rem 1rem;
}
.delivery-kpi-label {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    font-weight: 700;
    color: #64748b;
}
.delivery-kpi-value {
    font-size: 1.25rem;
    font-weight: 700;
    line-height: 1.2;
}
.delivery-table thead th {
    font-size: 0.74rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    white-space: nowrap;
    background: #f8fafc;
}
.delivery-table tbody td {
    font-size: 0.83rem;
    vertical-align: middle;
}
.nav-tabs .nav-link.delivery-tab-link {
    font-weight: 600;
    color: #475569;
    border-radius: 8px 8px 0 0;
}
.nav-tabs .nav-link.delivery-tab-link.active {
    color: #0d6efd;
    background: #ffffff;
    border-color: #dee2e6 #dee2e6 #ffffff;
}
</style>

<!-- Header -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-truck me-2"></i>Delivery Status Update
        </h4>
        <div class="text-muted small">
            Operational delivery tracking for Completed Sales and Pre-Orders (tracking only — never alters accounting, stock, or invoice balances)
        </div>
    </div>
    <?php if (!$canUpdateDelivery): ?>
        <span class="badge bg-secondary-subtle text-secondary border px-3 py-2">
            <i class="bi bi-eye me-1"></i> Read-Only Mode (No Update Permission)
        </span>
    <?php endif; ?>
</div>

<!-- Separate Tabs: Completed Sales vs Pre-Orders -->
<ul class="nav nav-tabs mb-0" id="deliveryStatusTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link delivery-tab-link <?= $tab === 'sales' ? 'active' : '' ?>"
           href="<?= url('/delivery-status?' . http_build_query(array_merge($_GET, ['tab' => 'sales']))) ?>">
            <i class="bi bi-receipt me-1"></i> Completed Sales
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1" id="tabBadgeSalesPending"><?= (int)$sSum['pending_count'] ?> Pending</span>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link delivery-tab-link <?= $tab === 'pre_orders' ? 'active' : '' ?>"
           href="<?= url('/delivery-status?' . http_build_query(array_merge($_GET, ['tab' => 'pre_orders']))) ?>">
            <i class="bi bi-calendar2-check me-1"></i> Pre-Orders
            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1" id="tabBadgePoPending"><?= (int)$pSum['pending_count'] ?> Pending</span>
            <?php if ((int)$pSum['overdue_count'] > 0): ?>
                <span class="badge bg-danger ms-1"><?= (int)$pSum['overdue_count'] ?> Overdue</span>
            <?php endif; ?>
        </a>
    </li>
</ul>

<div class="bg-white border border-top-0 rounded-bottom shadow-sm p-3 mb-4">

<?php if ($tab === 'sales'): ?>
    <!-- ======================================================================= -->
    <!-- TAB 1: COMPLETED SALES                                                  -->
    <!-- ======================================================================= -->

    <!-- KPI Summary Row -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card">
                <div class="delivery-kpi-label">Active Units</div>
                <div class="delivery-kpi-value text-dark"><?= number_format((int)$sSum['total_active_units']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-warning-subtle">
                <div class="delivery-kpi-label text-warning-emphasis">Pending Delivery</div>
                <div class="delivery-kpi-value text-warning-emphasis" id="kpiSalesPending"><?= number_format((int)$sSum['pending_count']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-success-subtle">
                <div class="delivery-kpi-label text-success">Delivered</div>
                <div class="delivery-kpi-value text-success" id="kpiSalesDelivered"><?= number_format((int)$sSum['delivered_count']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-danger-subtle">
                <div class="delivery-kpi-label text-danger">Cancelled Bills</div>
                <div class="delivery-kpi-value text-danger"><?= number_format((int)$sSum['cancelled_count']) ?></div>
            </div>
        </div>
    </div>

    <!-- Completed Sales Filter Form -->
    <form method="GET" action="<?= url('/delivery-status') ?>" class="card bg-light border mb-3 p-3">
        <input type="hidden" name="tab" value="sales">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Invoice Date</label>
                <input type="date" name="s_from_date" class="form-control form-control-sm" value="<?= e($sF['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Invoice Date</label>
                <input type="date" name="s_to_date" class="form-control form-control-sm" value="<?= e($sF['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Customer / Party</label>
                <select name="s_customer_id" class="form-select form-select-sm">
                    <option value="0">All Customers</option>
                    <?php foreach (($customers ?? []) as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)($sF['customer_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Item</label>
                <select name="s_item_id" class="form-select form-select-sm">
                    <option value="0">All Items</option>
                    <?php foreach (($items ?? []) as $it): ?>
                        <option value="<?= (int)$it['id'] ?>" <?= (int)($sF['item_id'] ?? 0) === (int)$it['id'] ? 'selected' : '' ?>>
                            <?= e($it['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Delivery Status</label>
                <select name="s_status" class="form-select form-select-sm">
                    <?php $sStat = (string)($sF['delivery_status'] ?? 'all'); ?>
                    <option value="all" <?= $sStat === 'all' ? 'selected' : '' ?>>All Records</option>
                    <option value="pending" <?= $sStat === 'pending' ? 'selected' : '' ?>>Pending Only</option>
                    <option value="delivered" <?= $sStat === 'delivered' ? 'selected' : '' ?>>Delivered Only</option>
                    <option value="cancelled" <?= $sStat === 'cancelled' ? 'selected' : '' ?>>Cancelled Bills</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Search Invoice / Barcode</label>
                <input type="text" name="s_search" class="form-control form-control-sm" placeholder="Inv # or Barcode..." value="<?= e($sF['search'] ?? '') ?>">
            </div>
            <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                <a href="<?= url('/delivery-status?tab=sales') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                </a>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                    <i class="bi bi-funnel-fill me-1"></i> Apply Filter
                </button>
            </div>
        </div>
    </form>

    <!-- Completed Sales Table -->
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle delivery-table mb-0">
            <thead>
                <tr>
                    <th>Invoice Date</th>
                    <th>Invoice No.</th>
                    <th>Serial No. / Barcode</th>
                    <th>Customer</th>
                    <th>Item</th>
                    <th class="text-center">Quantity</th>
                    <th class="text-center">Invoice Status</th>
                    <th class="text-center">Payment Status</th>
                    <th class="text-center">Delivery Status</th>
                    <th class="text-center">Pending Days</th>
                    <th class="text-center" style="min-width: 170px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sRows)): ?>
                    <tr>
                        <td colspan="11" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                            No Completed Sales records found matching the selected filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sRows as $r):
                        $isCancelled = !empty($r['is_cancelled']);
                        $isDelivered = !$isCancelled && ($r['delivery_status'] === 'delivered');
                        $pm = $r['pending_meta'];
                        $rowDomId = 'ds_sale_' . (int)$r['sale_id'] . '_' . (int)$r['sales_item_id'] . '_' . preg_replace('/[^A-Za-z0-9_]/', '_', (string)$r['unit_key']);
                    ?>
                        <tr id="<?= e($rowDomId) ?>" class="<?= $isCancelled ? 'table-danger bg-opacity-10' : '' ?>"
                            data-source-type="sale"
                            data-source-id="<?= (int)$r['sale_id'] ?>"
                            data-source-item-id="<?= (int)$r['sales_item_id'] ?>"
                            data-unit-key="<?= e($r['unit_key']) ?>"
                            data-record-id="<?= (int)$r['record_id'] ?>"
                            data-ref-label="<?= e($r['invoice_number'] . ' — ' . $r['item_name'] . ($r['barcode'] ? ' (' . $r['barcode'] . ')' : '')) ?>">
                            <td class="text-nowrap"><?= date('d-m-Y', strtotime($r['invoice_date'])) ?></td>
                            <td class="text-nowrap">
                                <a href="<?= url('/sales/view/' . (int)$r['sale_id']) ?>" class="fw-bold font-monospace text-decoration-none">
                                    <?= e($r['invoice_number']) ?>
                                </a>
                            </td>
                            <td class="text-nowrap">
                                <?php if (!empty($r['barcode'])): ?>
                                    <span class="badge bg-light text-primary border font-monospace"><?= e($r['barcode']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                                <?php if ((int)$r['unit_total'] > 1): ?>
                                    <span class="badge bg-secondary-subtle text-dark ms-1" style="font-size:0.7rem;">Unit <?= (int)$r['unit_sequence'] ?>/<?= (int)$r['unit_total'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold text-dark"><?= e($r['customer_name']) ?></td>
                            <td><?= e($r['item_name']) ?></td>
                            <td class="text-center text-nowrap fw-semibold"><?= formatQty($r['quantity']) ?> <span class="text-muted fw-normal small"><?= e($r['unit_name']) ?></span></td>
                            <td class="text-center">
                                <?php if ($isCancelled): ?>
                                    <span class="badge bg-danger" title="<?= e($r['cancelled_reason'] ?: 'Cancelled Invoice') ?>">Cancelled</span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= $paymentBadge((string)$r['payment_status']) ?></td>
                            <td class="text-center ds-status-cell">
                                <?php if ($isCancelled): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Not Applicable</span>
                                <?php elseif ($isDelivered): ?>
                                    <span class="badge bg-success px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Delivered</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-clock-fill me-1"></i>Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap ds-days-cell">
                                <span class="badge <?= e($pm['badge_class']) ?> px-2 py-1"><?= e($pm['label']) ?></span>
                            </td>
                            <td class="text-center text-nowrap ds-action-cell">
                                <?php if ($isCancelled): ?>
                                    <span class="text-muted small">Cancelled</span>
                                <?php else: ?>
                                    <?php if ($canUpdateDelivery): ?>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <?php if (!$isDelivered): ?>
                                                <button type="button" class="btn btn-success fw-semibold px-2 btn-ds-toggle" data-target-status="delivered" onclick="updateDeliveryRowStatus('<?= e($rowDomId) ?>', 'delivered')">
                                                    <i class="bi bi-check2-circle me-1"></i>Delivered
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-warning text-dark fw-semibold px-2 btn-ds-toggle" data-target-status="pending" onclick="updateDeliveryRowStatus('<?= e($rowDomId) ?>', 'pending')">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Pending
                                                </button>
                                            <?php endif; ?>
                                            <button type="button"
                                                    class="btn btn-outline-secondary px-2 btn-ds-history <?= (int)$r['record_id'] > 0 ? '' : 'd-none' ?>"
                                                    onclick="openDeliveryHistoryModal('<?= e($rowDomId) ?>')"
                                                    title="View Delivery Audit History">
                                                <i class="bi bi-clock-history"></i>
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <?php if ((int)$r['record_id'] > 0): ?>
                                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="openDeliveryHistoryModal('<?= e($rowDomId) ?>')">
                                                <i class="bi bi-clock-history me-1"></i>History
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Read-only</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php else: ?>
    <!-- ======================================================================= -->
    <!-- TAB 2: PRE-ORDERS (ORGANIZED BY CUSTOMER / PARTY)                       -->
    <!-- ======================================================================= -->

    <!-- KPI Summary Row -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card">
                <div class="delivery-kpi-label">Active Pre-Order Units</div>
                <div class="delivery-kpi-value text-dark"><?= number_format((int)$pSum['total_active_units']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-warning-subtle">
                <div class="delivery-kpi-label text-warning-emphasis">Pending Delivery</div>
                <div class="delivery-kpi-value text-warning-emphasis" id="kpiPoPending"><?= number_format((int)$pSum['pending_count']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-danger-subtle">
                <div class="delivery-kpi-label text-danger">Overdue</div>
                <div class="delivery-kpi-value text-danger"><?= number_format((int)$pSum['overdue_count']) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="delivery-kpi-card border-success-subtle">
                <div class="delivery-kpi-label text-success">Delivered</div>
                <div class="delivery-kpi-value text-success" id="kpiPoDelivered"><?= number_format((int)$pSum['delivered_count']) ?></div>
            </div>
        </div>
    </div>

    <!-- Pre-Orders Filter Form -->
    <form method="GET" action="<?= url('/delivery-status') ?>" class="card bg-light border mb-3 p-3">
        <input type="hidden" name="tab" value="pre_orders">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Pre-Order Date</label>
                <input type="date" name="p_from_date" class="form-control form-control-sm" value="<?= e($pF['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Pre-Order Date</label>
                <input type="date" name="p_to_date" class="form-control form-control-sm" value="<?= e($pF['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Expected Delivery From</label>
                <input type="date" name="p_exp_from" class="form-control form-control-sm" value="<?= e($pF['expected_from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Expected Delivery To</label>
                <input type="date" name="p_exp_to" class="form-control form-control-sm" value="<?= e($pF['expected_to_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Customer / Party</label>
                <select name="p_customer_id" class="form-select form-select-sm">
                    <option value="0">All Customers</option>
                    <?php foreach (($customers ?? []) as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)($pF['customer_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Item</label>
                <select name="p_item_id" class="form-select form-select-sm">
                    <option value="0">All Items</option>
                    <?php foreach (($items ?? []) as $it): ?>
                        <option value="<?= (int)$it['id'] ?>" <?= (int)($pF['item_id'] ?? 0) === (int)$it['id'] ? 'selected' : '' ?>>
                            <?= e($it['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Delivery Status</label>
                <select name="p_status" class="form-select form-select-sm">
                    <?php $pStat = (string)($pF['delivery_status'] ?? 'all'); ?>
                    <option value="all" <?= $pStat === 'all' ? 'selected' : '' ?>>All Records</option>
                    <option value="pending" <?= $pStat === 'pending' ? 'selected' : '' ?>>Pending Only</option>
                    <option value="delivered" <?= $pStat === 'delivered' ? 'selected' : '' ?>>Delivered Only</option>
                    <option value="cancelled" <?= $pStat === 'cancelled' ? 'selected' : '' ?>>Cancelled Pre-Orders</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Search Pre-Order # / Barcode / Customer</label>
                <input type="text" name="p_search" class="form-control form-control-sm" placeholder="Pre-Order #, Barcode, Customer..." value="<?= e($pF['search'] ?? '') ?>">
            </div>
            <div class="col-md-6 d-flex justify-content-end gap-2">
                <a href="<?= url('/delivery-status?tab=pre_orders') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Filter
                </a>
                <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                    <i class="bi bi-funnel-fill me-1"></i> Apply Filter
                </button>
            </div>
        </div>
    </form>

    <!-- Pre-Orders Table (Organized by Customer / Party) -->
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle delivery-table mb-0">
            <thead>
                <tr>
                    <th>Pre-Order Date</th>
                    <th>Pre-Order No.</th>
                    <th>Customer</th>
                    <th>Item</th>
                    <th>Serial No. / Barcode</th>
                    <th class="text-center">Quantity</th>
                    <th class="text-center">Expected Delivery Date</th>
                    <th class="text-center">Invoice Status</th>
                    <th class="text-center">Payment Status</th>
                    <th class="text-center">Delivery Status</th>
                    <th class="text-center">Overdue Days</th>
                    <th class="text-center" style="min-width: 170px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pRows)): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5 text-muted">
                            <i class="bi bi-calendar2-x fs-2 d-block mb-2 opacity-50"></i>
                            No Pre-Order records found matching the selected filters.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                    $lastCustomerHeader = null;
                    foreach ($pRows as $r):
                        $isCancelled = !empty($r['is_cancelled']);
                        $isDelivered = !$isCancelled && ($r['delivery_status'] === 'delivered');
                        $om = $r['overdue_meta'];
                        $rowDomId = 'ds_po_' . (int)$r['pre_order_id'] . '_' . (int)$r['booking_id'] . '_' . preg_replace('/[^A-Za-z0-9_]/', '_', (string)$r['unit_key']);
                        if ($lastCustomerHeader !== $r['customer_name']):
                            $lastCustomerHeader = $r['customer_name'];
                    ?>
                        <tr class="table-light">
                            <td colspan="12" class="py-1 px-3 fw-bold text-primary small">
                                <i class="bi bi-person-fill me-1"></i> <?= e($r['customer_name']) ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                        <tr id="<?= e($rowDomId) ?>" class="<?= $isCancelled ? 'table-danger bg-opacity-10' : '' ?>"
                            data-source-type="pre_order"
                            data-source-id="<?= (int)$r['pre_order_id'] ?>"
                            data-source-item-id="<?= (int)$r['booking_id'] ?>"
                            data-unit-key="<?= e($r['unit_key']) ?>"
                            data-record-id="<?= (int)$r['record_id'] ?>"
                            data-ref-label="<?= e($r['pre_order_number'] . ' — ' . $r['customer_name'] . ' — ' . $r['item_name'] . ($r['barcode'] ? ' (' . $r['barcode'] . ')' : '')) ?>">
                            <td class="text-nowrap"><?= date('d-m-Y', strtotime($r['pre_order_date'])) ?></td>
                            <td class="text-nowrap">
                                <a href="<?= url('/pre-orders/view/' . (int)$r['pre_order_id']) ?>" class="fw-bold font-monospace text-decoration-none">
                                    <?= e($r['pre_order_number']) ?>
                                </a>
                            </td>
                            <td class="fw-semibold text-dark"><?= e($r['customer_name']) ?></td>
                            <td><?= e($r['item_name']) ?></td>
                            <td class="text-nowrap">
                                <?php if (!empty($r['barcode'])): ?>
                                    <span class="badge bg-light text-primary border font-monospace"><?= e($r['barcode']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap fw-semibold"><?= formatQty($r['quantity']) ?> <span class="text-muted fw-normal small"><?= e($r['unit_name']) ?></span></td>
                            <td class="text-center text-nowrap">
                                <?php if (!empty($r['expected_delivery_date']) && $r['expected_delivery_date'] !== '0000-00-00'): ?>
                                    <?= date('d-m-Y', strtotime($r['expected_delivery_date'])) ?>
                                <?php else: ?>
                                    <span class="text-muted">Not Set</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($r['invoice_status'] === 'invoiced'): ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Invoiced</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">Not Invoiced</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= $paymentBadge((string)$r['payment_status']) ?></td>
                            <td class="text-center ds-status-cell">
                                <?php if ($isCancelled): ?>
                                    <span class="badge bg-danger">Cancelled</span>
                                <?php elseif ($isDelivered): ?>
                                    <span class="badge bg-success px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Delivered</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-clock-fill me-1"></i>Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap ds-days-cell">
                                <span class="badge <?= e($om['badge_class']) ?> px-2 py-1"><?= e($om['label']) ?></span>
                            </td>
                            <td class="text-center text-nowrap ds-action-cell">
                                <?php if ($isCancelled): ?>
                                    <span class="text-muted small">Cancelled</span>
                                <?php else: ?>
                                    <?php if ($canUpdateDelivery): ?>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <?php if (!$isDelivered): ?>
                                                <button type="button" class="btn btn-success fw-semibold px-2 btn-ds-toggle" data-target-status="delivered" onclick="updateDeliveryRowStatus('<?= e($rowDomId) ?>', 'delivered')">
                                                    <i class="bi bi-check2-circle me-1"></i>Delivered
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-warning text-dark fw-semibold px-2 btn-ds-toggle" data-target-status="pending" onclick="updateDeliveryRowStatus('<?= e($rowDomId) ?>', 'pending')">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Pending
                                                </button>
                                            <?php endif; ?>
                                            <button type="button"
                                                    class="btn btn-outline-secondary px-2 btn-ds-history <?= (int)$r['record_id'] > 0 ? '' : 'd-none' ?>"
                                                    onclick="openDeliveryHistoryModal('<?= e($rowDomId) ?>')"
                                                    title="View Delivery Audit History">
                                                <i class="bi bi-clock-history"></i>
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <?php if ((int)$r['record_id'] > 0): ?>
                                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="openDeliveryHistoryModal('<?= e($rowDomId) ?>')">
                                                <i class="bi bi-clock-history me-1"></i>History
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Read-only</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</div>

<!-- Delivery Audit History Modal -->
<div class="modal fade" id="deliveryHistoryModal" tabindex="-1" aria-labelledby="deliveryHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <div>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="deliveryHistoryModalLabel">
                        <i class="bi bi-clock-history me-2 text-info"></i> Delivery Status Audit History
                    </h5>
                    <div class="small text-white-50" id="deliveryHistorySubtitle">-</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="deliveryHistoryBody" class="small text-muted text-center py-4">Loading history...</div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    const CSRF_TOKEN = <?= json_encode(\App\Core\Security::generateCsrfToken()) ?>;
    const UPDATE_URL = <?= json_encode(url('/delivery-status/update')) ?>;
    const HISTORY_BASE_URL = <?= json_encode(url('/delivery-status/history/')) ?>;

    function escapeHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    window.updateDeliveryRowStatus = async function (rowDomId, newStatus) {
        const row = document.getElementById(rowDomId);
        if (!row) return;
        const btn = row.querySelector('.btn-ds-toggle');
        if (btn && btn.disabled) return;

        if (newStatus === 'pending') {
            if (!confirm('Change delivery status back to Pending? Previous delivery history will be preserved in the audit log.')) {
                return;
            }
        }

        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        }

        try {
            const fd = new FormData();
            fd.append('_token', CSRF_TOKEN);
            fd.append('source_type', row.dataset.sourceType || '');
            fd.append('source_id', row.dataset.sourceId || '0');
            fd.append('source_item_id', row.dataset.sourceItemId || '0');
            fd.append('unit_key', row.dataset.unitKey || '');
            fd.append('new_status', newStatus);

            const resp = await fetch(UPDATE_URL, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const res = await resp.json();
            if (!resp.ok || !res.success || !res.data) {
                throw new Error((res && res.message) ? res.message : 'Failed to update delivery status.');
            }

            const d = res.data;
            row.dataset.recordId = String(d.record_id || row.dataset.recordId || '0');

            // Update Delivery Status badge
            const statusCell = row.querySelector('.ds-status-cell');
            if (statusCell) {
                statusCell.innerHTML = d.delivery_status === 'delivered'
                    ? '<span class="badge bg-success px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>Delivered</span>'
                    : '<span class="badge bg-warning text-dark px-2 py-1"><i class="bi bi-clock-fill me-1"></i>Pending</span>';
            }

            // Update Pending / Overdue / Actual Delivery Date badge
            const daysCell = row.querySelector('.ds-days-cell');
            if (daysCell && d.badge_meta) {
                daysCell.innerHTML = `<span class="badge ${escapeHtml(d.badge_meta.badge_class || 'bg-light text-dark')} px-2 py-1">${escapeHtml(d.badge_meta.label || '')}</span>`;
            }

            // Flip action button & show History button
            if (btn) {
                btn.disabled = false;
                if (d.delivery_status === 'delivered') {
                    btn.className = 'btn btn-outline-warning text-dark fw-semibold px-2 btn-ds-toggle';
                    btn.dataset.targetStatus = 'pending';
                    btn.setAttribute('onclick', `updateDeliveryRowStatus('${rowDomId}', 'pending')`);
                    btn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i>Pending';
                } else {
                    btn.className = 'btn btn-success fw-semibold px-2 btn-ds-toggle';
                    btn.dataset.targetStatus = 'delivered';
                    btn.setAttribute('onclick', `updateDeliveryRowStatus('${rowDomId}', 'delivered')`);
                    btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Delivered';
                }
            }
            const histBtn = row.querySelector('.btn-ds-history');
            if (histBtn && parseInt(row.dataset.recordId || '0', 10) > 0) {
                histBtn.classList.remove('d-none');
            }

            if (typeof showToast === 'function') {
                showToast(res.message || 'Delivery status updated.', 'success');
            }
        } catch (err) {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
            if (typeof showToast === 'function') {
                showToast(err.message || 'Failed to update delivery status.', 'danger');
            } else {
                alert(err.message || 'Failed to update delivery status.');
            }
        }
    };

    window.openDeliveryHistoryModal = async function (rowDomId) {
        const row = document.getElementById(rowDomId);
        const recId = row ? parseInt(row.dataset.recordId || '0', 10) : 0;
        if (!recId) return;

        const subEl = document.getElementById('deliveryHistorySubtitle');
        const bodyEl = document.getElementById('deliveryHistoryBody');
        const modalEl = document.getElementById('deliveryHistoryModal');

        if (subEl) subEl.textContent = row.dataset.refLabel || '';
        if (bodyEl) bodyEl.innerHTML = '<div class="py-4 text-center text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Loading audit history...</div>';
        if (modalEl && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        try {
            const resp = await fetch(HISTORY_BASE_URL + encodeURIComponent(String(recId)), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            const res = await resp.json();
            if (!resp.ok || !res.success || !res.data) {
                throw new Error((res && res.message) ? res.message : 'Unable to load history.');
            }
            const list = res.data.history || [];
            if (!list.length) {
                bodyEl.innerHTML = '<div class="py-4 text-center text-muted">No status changes recorded yet.</div>';
                return;
            }
            let html = '<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Changed At</th><th>Previous</th><th>New Status</th><th>Delivered Date/Time</th><th>Updated By</th></tr></thead><tbody>';
            list.forEach(h => {
                const prevBadge = h.previous_status === 'Delivered' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis';
                const nextBadge = h.new_status === 'Delivered' ? 'bg-success text-white' : 'bg-warning text-dark';
                html += `
                    <tr>
                        <td class="text-nowrap">${escapeHtml(h.changed_at)}</td>
                        <td><span class="badge ${prevBadge}">${escapeHtml(h.previous_status)}</span></td>
                        <td><span class="badge ${nextBadge}">${escapeHtml(h.new_status)}</span></td>
                        <td class="text-nowrap">${h.delivered_at ? escapeHtml(h.delivered_at) : '<span class="text-muted">—</span>'}</td>
                        <td class="fw-semibold">${escapeHtml(h.changed_by_name)}</td>
                    </tr>`;
            });
            html += '</tbody></table></div>';
            bodyEl.innerHTML = html;
        } catch (err) {
            bodyEl.innerHTML = `<div class="alert alert-danger py-2 mb-0 small">${escapeHtml(err.message || 'Failed to load audit history.')}</div>`;
        }
    };
})();
</script>
