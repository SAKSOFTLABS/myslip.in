<?php
$isEdit = !empty($preOrder);
$actionUrl = $isEdit ? url('/pre-orders/update/' . (int)$preOrder['id']) : url('/pre-orders/store');
$hasActiveBookings = $isEdit && ((int)($preOrder['customer_count'] ?? 0) > 0);
$selectedItemId = $isEdit ? (int)$preOrder['item_id'] : 0;
$preOrderDateVal = $isEdit ? formatDate($preOrder['pre_order_date']) : date('d-m-Y');
$deliveryDateVal = ($isEdit && !empty($preOrder['delivery_date'])) ? formatDate($preOrder['delivery_date']) : '';
$maxQtyVal = $isEdit ? (float)$preOrder['max_quantity'] : '';
$defaultRateVal = $isEdit ? (float)$preOrder['default_rate'] : '';
$remarksVal = $isEdit ? (string)($preOrder['remarks'] ?? '') : '';

$itemsJson = [];
foreach (($items ?? []) as $it) {
    $itemsJson[] = [
        'id' => (int)$it['id'],
        'name' => (string)$it['name'],
        'code' => (string)($it['code'] ?? ''),
        'unit' => (string)($it['unit_name'] ?? 'PCS'),
        'selling_rate' => (float)($it['selling_rate'] ?? 0),
        'gst_rate' => (float)($it['gst_rate'] ?? 0),
    ];
}
$customersJson = [];
foreach (($customers ?? []) as $c) {
    $customersJson[] = [
        'id' => (int)$c['id'],
        'name' => (string)$c['name'],
        'mobile' => (string)($c['mobile'] ?? ''),
    ];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-calendar2-plus me-2 text-primary"></i>
            <?= $isEdit ? 'Edit Pre-Order: ' . e($preOrder['voucher_number']) : 'Create Pre-Order Voucher' ?>
        </h4>
        <p class="text-muted small mb-0">Single-item Pre-Order batch with server-side quantity limit & optional initial customer bookings</p>
    </div>
    <a href="<?= $isEdit ? url('/pre-orders/view/' . (int)$preOrder['id']) : url('/pre-orders') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back
    </a>
</div>

<form action="<?= $actionUrl ?>" method="POST" id="preOrderForm">
    <?= csrf_field() ?>

    <div class="card-custom mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-bold"><i class="bi bi-box-seam me-1 text-primary"></i> Pre-Order Batch Details</span>
            <span class="badge bg-primary-subtle text-primary border">Voucher #: <?= e($nextVoucherNumber ?? '') ?></span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Item (from Item Master) <span class="text-danger">*</span></label>
                    <select name="item_id" id="poItemSelect" class="form-select" required <?= $hasActiveBookings ? 'disabled' : '' ?>>
                        <option value="">-- Select Existing Item --</option>
                        <?php foreach ($itemsJson as $it): ?>
                            <option value="<?= $it['id'] ?>"
                                    data-code="<?= e($it['code']) ?>"
                                    data-unit="<?= e($it['unit']) ?>"
                                    data-rate="<?= e(number_format($it['selling_rate'], 2, '.', '')) ?>"
                                    data-gst="<?= e((string)$it['gst_rate']) ?>"
                                    <?= $selectedItemId === $it['id'] ? 'selected' : '' ?>>
                                <?= e($it['name']) ?><?= $it['code'] !== '' ? ' [' . e($it['code']) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($hasActiveBookings): ?>
                        <input type="hidden" name="item_id" value="<?= $selectedItemId ?>">
                        <div class="form-text text-warning-emphasis">Item cannot be changed while active customer bookings exist.</div>
                    <?php endif; ?>
                    <div id="poItemMeta" class="small text-muted mt-1"></div>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Max Pre-Order Qty <span class="text-danger">*</span></label>
                    <input type="number" step="0.001" min="<?= $isEdit ? max(0.001, (float)($preOrder['booked_qty'] ?? 0)) : '0.001' ?>"
                           name="max_quantity" id="poMaxQty" class="form-control" required
                           value="<?= e((string)$maxQtyVal) ?>" placeholder="e.g. 20">
                    <?php if ($isEdit): ?>
                        <div class="form-text">Currently booked: <?= (float)($preOrder['booked_qty'] ?? 0) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Default Rate (₹) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="default_rate" id="poDefaultRate" class="form-control" required
                           value="<?= e($defaultRateVal !== '' ? number_format((float)$defaultRateVal, 2, '.', '') : '') ?>" placeholder="0.00">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Pre-Order Date <span class="text-danger">*</span></label>
                    <input type="text" name="pre_order_date" class="form-control myslip-date" required value="<?= e($preOrderDateVal) ?>" placeholder="DD-MM-YYYY">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Expected Delivery Date</label>
                    <input type="text" name="delivery_date" class="form-control myslip-date" value="<?= e($deliveryDateVal) ?>" placeholder="DD-MM-YYYY">
                </div>

                <div class="col-md-9">
                    <label class="form-label small fw-semibold">Remarks / Narration</label>
                    <input type="text" name="remarks" class="form-control" value="<?= e($remarksVal) ?>" placeholder="Optional notes about batch arrival, supplier commitment, etc.">
                </div>
            </div>
        </div>
    </div>

    <?php if (!$isEdit): ?>
    <div class="card-custom mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-bold"><i class="bi bi-people me-1 text-primary"></i> Initial Customer Bookings (Optional)</span>
                <span class="small text-muted ms-2">You can also add more customers later from Pre-Order Details or Pre-Order List.</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border" id="poCapacityBadge">Booked: 0 / Remaining: 0</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#poQuickCustomerModal">
                    <i class="bi bi-person-plus"></i> Quick New Customer
                </button>
                <button type="button" class="btn btn-sm btn-primary" id="btnAddInitialRow">
                    <i class="bi bi-plus-lg"></i> Add Customer Row
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="initialBookingsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:40px;">#</th>
                            <th style="min-width:240px;">Customer</th>
                            <th style="width:110px;">Quantity</th>
                            <th style="width:120px;">Rate (₹)</th>
                            <th style="width:120px;" class="text-end">Total (₹)</th>
                            <th style="width:130px;">Advance Paid (₹)</th>
                            <th style="width:120px;">Payment Mode</th>
                            <th style="width:170px;">Deposit Account</th>
                            <th style="width:50px;"></th>
                        </tr>
                    </thead>
                    <tbody id="initialBookingsBody">
                        <tr id="emptyInitialRow">
                            <td colspan="9" class="text-center text-muted py-3 small">
                                No initial customer rows added yet. Click <strong>"Add Customer Row"</strong> or save the Pre-Order first and add bookings anytime.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= $isEdit ? url('/pre-orders/view/' . (int)$preOrder['id']) : url('/pre-orders') ?>" class="btn btn-light border">Cancel</a>
        <button type="submit" class="btn btn-primary-custom px-4">
            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Pre-Order' : 'Save Pre-Order Voucher' ?>
        </button>
    </div>
</form>

<!-- Quick Add Customer Modal (Reuses existing POST /customers/quick-store) -->
<div class="modal fade" id="poQuickCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-person-plus me-1"></i> Quick Add Customer</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="poQuickCustomerForm">
                <?= csrf_field() ?>
                <div class="modal-body">
                    <div id="poQuickCustomerAlert" class="alert alert-danger d-none py-2 small"></div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Customer Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="poQcName" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Mobile</label>
                            <input type="tel" name="mobile" class="form-control form-control-sm" maxlength="15">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">GSTIN</label>
                            <input type="text" name="gstin" class="form-control form-control-sm text-uppercase" maxlength="15">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">State <span class="text-danger">*</span></label>
                            <select name="state" class="form-select form-select-sm" required>
                                <?php foreach (($states ?? []) as $stCode => $stName): ?>
                                    <option value="<?= e($stName) ?>"><?= e($stCode . ' - ' . $stName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Address</label>
                        <input type="text" name="address" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Close</button>
                    <button type="submit" id="poQcSubmitBtn" class="btn btn-sm btn-primary fw-semibold">Save & Add Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const itemSelect = document.getElementById('poItemSelect');
    const rateInput = document.getElementById('poDefaultRate');
    const maxQtyInput = document.getElementById('poMaxQty');
    const metaEl = document.getElementById('poItemMeta');
    const bodyEl = document.getElementById('initialBookingsBody');
    const badgeEl = document.getElementById('poCapacityBadge');

    window.PO_CUSTOMERS = <?= json_encode($customersJson) ?>;
    const depositAccounts = <?= json_encode(array_map(fn($a) => ['id' => (int)$a['id'], 'name' => (string)$a['account_name']], $depositAccounts ?? [])) ?>;
    let rowIndex = 0;

    function refreshItemMeta(autoRate) {
        if (!itemSelect) return;
        const opt = itemSelect.options[itemSelect.selectedIndex];
        if (!opt || !opt.value) {
            if (metaEl) metaEl.textContent = '';
            return;
        }
        const code = opt.getAttribute('data-code') || '';
        const unit = opt.getAttribute('data-unit') || 'PCS';
        const rate = opt.getAttribute('data-rate') || '0.00';
        const gst = opt.getAttribute('data-gst') || '0';
        if (metaEl) {
            metaEl.textContent = (code ? 'Code: ' + code + ' · ' : '') + 'Unit: ' + unit + ' · GST: ' + gst + '%';
        }
        if (autoRate && rateInput && (!rateInput.value || parseFloat(rateInput.value) === 0)) {
            rateInput.value = rate;
        }
    }

    if (itemSelect) {
        itemSelect.addEventListener('change', () => refreshItemMeta(true));
        refreshItemMeta(false);
    }

    function buildCustomerOptions(selectedId) {
        let html = '<option value="">-- Select Customer --</option>';
        for (const c of window.PO_CUSTOMERS) {
            const sel = (selectedId && String(c.id) === String(selectedId)) ? 'selected' : '';
            html += `<option value="${c.id}" ${sel}>${escapeHtml(c.name)}${c.mobile ? ' (' + escapeHtml(c.mobile) + ')' : ''}</option>`;
        }
        return html;
    }

    function buildAccountOptions() {
        let html = '<option value="">Auto (by Mode)</option>';
        for (const a of depositAccounts) {
            html += `<option value="${a.id}">${escapeHtml(a.name)}</option>`;
        }
        return html;
    }

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function recalcCapacity() {
        if (!bodyEl || !badgeEl) return;
        const maxQ = parseFloat(maxQtyInput ? maxQtyInput.value : 0) || 0;
        let booked = 0;
        bodyEl.querySelectorAll('tr.po-booking-row').forEach((tr, idx) => {
            const sl = tr.querySelector('.po-sl');
            if (sl) sl.textContent = String(idx + 1);
            const q = parseFloat(tr.querySelector('.po-row-qty')?.value || 0) || 0;
            const r = parseFloat(tr.querySelector('.po-row-rate')?.value || 0) || 0;
            const totEl = tr.querySelector('.po-row-total');
            if (totEl) totEl.textContent = '₹' + (q * r).toFixed(2);
            booked += q;
        });
        const rem = Math.max(0, maxQ - booked);
        badgeEl.textContent = `Booked: ${booked} / Remaining: ${rem}`;
        badgeEl.className = (maxQ > 0 && booked > maxQ + 0.0001)
            ? 'badge bg-danger text-white'
            : 'badge bg-light text-dark border';
    }

    if (maxQtyInput) maxQtyInput.addEventListener('input', recalcCapacity);

    function addBookingRow(preselectCustomerId) {
        if (!bodyEl) return;
        const empty = document.getElementById('emptyInitialRow');
        if (empty) empty.remove();
        const idx = rowIndex++;
        const defRate = rateInput ? (parseFloat(rateInput.value) || 0).toFixed(2) : '0.00';
        const tr = document.createElement('tr');
        tr.className = 'po-booking-row';
        tr.innerHTML = `
            <td class="po-sl text-muted fw-semibold"></td>
            <td><select name="bookings[${idx}][customer_id]" class="form-select form-select-sm po-cust-select" required>${buildCustomerOptions(preselectCustomerId)}</select></td>
            <td><input type="number" step="0.001" min="0.001" name="bookings[${idx}][quantity]" class="form-control form-control-sm po-row-qty" value="1" required></td>
            <td><input type="number" step="0.01" min="0" name="bookings[${idx}][rate]" class="form-control form-control-sm po-row-rate" value="${defRate}" required></td>
            <td class="text-end fw-semibold po-row-total">₹${defRate}</td>
            <td><input type="number" step="0.01" min="0" name="bookings[${idx}][paid_amount]" class="form-control form-control-sm" value="0.00"></td>
            <td>
                <select name="bookings[${idx}][payment_mode]" class="form-select form-select-sm">
                    <option value="cash">Cash</option>
                    <option value="upi">UPI</option>
                    <option value="bank">Bank Transfer</option>
                    <option value="cheque">Cheque</option>
                </select>
            </td>
            <td><select name="bookings[${idx}][deposit_account_id]" class="form-select form-select-sm">${buildAccountOptions()}</select></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 po-del-row" title="Remove"><i class="bi bi-trash"></i></button></td>
        `;
        bodyEl.appendChild(tr);
        tr.querySelector('.po-row-qty').addEventListener('input', recalcCapacity);
        tr.querySelector('.po-row-rate').addEventListener('input', recalcCapacity);
        tr.querySelector('.po-del-row').addEventListener('click', () => {
            tr.remove();
            recalcCapacity();
        });
        recalcCapacity();
    }

    const addRowBtn = document.getElementById('btnAddInitialRow');
    if (addRowBtn) addRowBtn.addEventListener('click', () => addBookingRow(null));

    // Quick Add Customer AJAX submit
    const qcForm = document.getElementById('poQuickCustomerForm');
    if (qcForm) {
        qcForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const alertEl = document.getElementById('poQuickCustomerAlert');
            const btn = document.getElementById('poQcSubmitBtn');
            alertEl.classList.add('d-none');
            btn.disabled = true;
            try {
                const resp = await fetch('<?= url('/customers/quick-store') ?>', {
                    method: 'POST',
                    body: new FormData(this),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const res = await resp.json();
                if (!res.success || !res.data) {
                    alertEl.textContent = res.error || res.message || 'Could not create customer.';
                    alertEl.classList.remove('d-none');
                    return;
                }
                const c = { id: res.data.id, name: res.data.name, mobile: res.data.mobile || '' };
                window.PO_CUSTOMERS.unshift(c);
                // Refresh all existing customer dropdowns
                document.querySelectorAll('.po-cust-select').forEach(sel => {
                    const prev = sel.value;
                    sel.innerHTML = buildCustomerOptions(prev);
                });
                addBookingRow(c.id);
                this.reset();
                const modalEl = document.getElementById('poQuickCustomerModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
            } catch (err) {
                alertEl.textContent = 'Request failed: ' + err.message;
                alertEl.classList.remove('d-none');
            } finally {
                btn.disabled = false;
            }
        });
    }
})();
</script>
