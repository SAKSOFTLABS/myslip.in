<?php
$isEdit = !empty($preOrder);
$actionUrl = $isEdit ? url('/pre-orders/update/' . (int)$preOrder['id']) : url('/pre-orders/store');
$hasActiveBookings = $isEdit && ((int)($preOrder['customer_count'] ?? 0) > 0);
$selectedItemId = $isEdit ? (int)$preOrder['item_id'] : 0;
$preOrderDateVal = $isEdit ? (string)($preOrder['pre_order_date'] ?? date('Y-m-d')) : date('Y-m-d');
$deliveryDateVal = ($isEdit && !empty($preOrder['delivery_date'])) ? (string)$preOrder['delivery_date'] : '';
$maxQtyVal = $isEdit ? (float)$preOrder['max_quantity'] : '';
$defaultRateVal = $isEdit ? (float)$preOrder['default_rate'] : '';
$remarksVal = $isEdit ? (string)($preOrder['remarks'] ?? '') : '';

$companyState = trim((string)($companyState ?? \App\Core\Session::get('company_state', 'Maharashtra')));
$companyStateCode = trim((string)($companyStateCode ?? \App\Core\Session::get('company_state_code', '27')));
if ($companyState === '' && isset(INDIAN_STATES[$companyStateCode])) {
    $companyState = INDIAN_STATES[$companyStateCode];
}
$statesList = $states ?? INDIAN_STATES;

$itemsJson = [];
$selectedItemDisplay = '';
foreach (($items ?? []) as $it) {
    $itId = (int)$it['id'];
    $itName = (string)$it['name'];
    $itCode = (string)($it['code'] ?? '');
    $itemsJson[] = [
        'id' => $itId,
        'name' => $itName,
        'code' => $itCode,
        'hsn_sac' => (string)($it['hsn_sac'] ?? ''),
        'barcode' => (string)($it['barcode'] ?? ''),
        'unit' => (string)($it['unit_name'] ?? 'PCS'),
        'selling_rate' => (float)($it['selling_rate'] ?? 0),
        'gst_rate' => (float)($it['gst_rate'] ?? 0),
        'current_stock' => (float)($it['current_stock'] ?? 0),
    ];
    if ($selectedItemId === $itId) {
        $selectedItemDisplay = $itName . ($itCode !== '' ? ' [' . $itCode . ']' : '');
    }
}

$customersJson = [];
foreach (($customers ?? []) as $c) {
    $customersJson[] = [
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

<style>
.po-floating-dropdown {
    position: fixed !important;
    z-index: 1080 !important;
    background: #fff;
    max-height: 280px;
    overflow-y: auto;
    border-radius: 0.375rem;
    border: 1px solid #dee2e6;
    box-shadow: 0 0.5rem 1.25rem rgba(15, 23, 42, 0.16);
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-calendar2-plus me-2 text-primary"></i>
            <?= $isEdit ? 'Edit Pre-Order: ' . e($preOrder['voucher_number']) : 'Create Pre-Order Voucher' ?>
        </h4>
        <p class="text-muted small mb-0">Single-item Pre-Order batch with server-side quantity limit &amp; optional initial customer bookings</p>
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
                <!-- Item Selection: Type, Search & Select Mode -->
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Item (from Item Master) <span class="text-danger">*</span></label>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="item_id" id="poItemId" value="<?= $selectedItemId > 0 ? $selectedItemId : '' ?>" required>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text"
                                   id="poItemSearchInput"
                                   class="form-control form-control-sm type-select-input"
                                   placeholder="Type item name, code, HSN, or barcode..."
                                   value="<?= e($selectedItemDisplay) ?>"
                                   autocomplete="off"
                                   data-enter-skip="true"
                                   <?= $hasActiveBookings ? 'readonly' : 'autofocus' ?>
                                   required>
                            <?php if (!$hasActiveBookings): ?>
                                <button type="button"
                                        class="btn btn-outline-secondary btn-clear-selection <?= $selectedItemId > 0 ? '' : 'd-none' ?>"
                                        id="btnClearPoItem"
                                        title="Clear selected item">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="poItemDropdownList"></div>
                    </div>
                    <?php if ($hasActiveBookings): ?>
                        <div class="form-text text-warning-emphasis">Item cannot be changed while active customer bookings exist.</div>
                    <?php endif; ?>
                    <div id="poItemMeta" class="small text-muted mt-1"></div>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Max Pre-Order Qty <span class="text-danger">*</span></label>
                    <input type="number" step="0.001" min="<?= $isEdit ? max(0.001, (float)($preOrder['booked_qty'] ?? 0)) : '0.001' ?>"
                           name="max_quantity" id="poMaxQty" class="form-control form-control-sm" required
                           value="<?= e((string)$maxQtyVal) ?>" placeholder="e.g. 20">
                    <?php if ($isEdit): ?>
                        <div class="form-text">Currently booked: <?= (float)($preOrder['booked_qty'] ?? 0) ?></div>
                    <?php endif; ?>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Default Rate (₹) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0" name="default_rate" id="poDefaultRate" class="form-control form-control-sm" required
                           value="<?= e($defaultRateVal !== '' ? number_format((float)$defaultRateVal, 2, '.', '') : '') ?>" placeholder="0.00">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Pre-Order Date <span class="text-danger">*</span></label>
                    <input type="date" name="pre_order_date" class="form-control form-control-sm" required value="<?= e($preOrderDateVal) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Expected Delivery Date</label>
                    <input type="date" name="delivery_date" class="form-control form-control-sm" value="<?= e($deliveryDateVal) ?>">
                </div>

                <div class="col-md-9">
                    <label class="form-label small fw-semibold">Remarks / Narration</label>
                    <input type="text" name="remarks" class="form-control form-control-sm" value="<?= e($remarksVal) ?>" placeholder="Optional notes about batch arrival, supplier commitment, etc.">
                </div>
            </div>
        </div>
    </div>

    <?php if (!$isEdit): ?>
    <div class="card-custom mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-bold"><i class="bi bi-people me-1 text-primary"></i> Initial Customer Bookings (Optional)</span>
                <span class="small text-muted ms-2">Type to search customers or type a new name &amp; press Enter to Quick Add.</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border" id="poCapacityBadge">Booked: 0 / Remaining: 0</span>
                <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="btnHeaderQuickCustomer">
                    <i class="bi bi-plus-circle-fill text-primary me-1"></i> New Customer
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
                            <th style="min-width:290px;">Customer (Type &amp; Select)</th>
                            <th style="width:105px;">Quantity</th>
                            <th style="width:115px;">Rate (₹)</th>
                            <th style="width:115px;" class="text-end">Total (₹)</th>
                            <th style="width:125px;">Advance Paid (₹)</th>
                            <th style="width:130px;">Payment Mode</th>
                            <th style="width:46px;"></th>
                        </tr>
                    </thead>
                    <tbody id="initialBookingsBody">
                        <tr id="emptyInitialRow">
                            <td colspan="8" class="text-center text-muted py-3 small">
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
        <button type="submit" data-enter-save="true" class="btn btn-primary-custom px-4">
            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Pre-Order' : 'Save Pre-Order Voucher' ?>
        </button>
    </div>
</form>

<!-- Quick Add Customer Modal (Exact match to Sales Entry Quick Customer Add) -->
<div class="modal fade" id="quickCustomerModal" tabindex="-1" aria-labelledby="quickCustomerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="quickCustomerModalLabel">
                    <i class="bi bi-person-plus-fill me-2"></i> Add New Customer
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickCustomerForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e(\App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickCustomerAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Customer / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="quickCustomerName" class="form-control form-control-sm" placeholder="e.g. Acme Corp / Rahul Sharma" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Number</label>
                            <input type="tel" name="mobile" id="quickCustomerMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="quickCustomerGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State <span class="text-danger">*</span></label>
                            <select name="state" id="quickCustomerState" class="form-select form-select-sm" required>
                                <?php foreach ($statesList as $code => $stName): ?>
                                    <?php $isCompState = (strcasecmp($stName, $companyState) === 0 || ($companyState === '' && (string)$code === (string)$companyStateCode)); ?>
                                    <option value="<?= e($stName) ?>" data-code="<?= e((string)$code) ?>" <?= $isCompState ? 'selected' : '' ?>>
                                        <?= e($stName) ?> (<?= e((string)$code) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email (Optional)</label>
                            <input type="email" name="email" id="quickCustomerEmail" class="form-control form-control-sm" placeholder="customer@example.com">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Billing Address / City (Optional)</label>
                        <input type="text" name="address" id="quickCustomerAddress" class="form-control form-control-sm" placeholder="Street / Area / City">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickCustomer" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Customer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const HAS_ACTIVE_BOOKINGS = <?= $hasActiveBookings ? 'true' : 'false' ?>;
    const COMPANY_STATE = <?= json_encode($companyState) ?>;
    const COMPANY_STATE_CODE = <?= json_encode($companyStateCode) ?>;

    window.PO_ITEMS = <?= json_encode($itemsJson) ?>;
    window.PO_CUSTOMERS = <?= json_encode($customersJson) ?>;
    const depositAccounts = <?= json_encode(array_map(fn($a) => ['id' => (int)$a['id'], 'name' => (string)$a['account_name']], $depositAccounts ?? [])) ?>;

    const formEl = document.getElementById('preOrderForm');
    const itemIdInput = document.getElementById('poItemId');
    const itemSearchInput = document.getElementById('poItemSearchInput');
    const itemDropdown = document.getElementById('poItemDropdownList');
    const itemClearBtn = document.getElementById('btnClearPoItem');
    const rateInput = document.getElementById('poDefaultRate');
    const maxQtyInput = document.getElementById('poMaxQty');
    const metaEl = document.getElementById('poItemMeta');
    const bodyEl = document.getElementById('initialBookingsBody');
    const badgeEl = document.getElementById('poCapacityBadge');

    let rowIndex = 0;
    let activeFloatingDropdown = null;
    let activeFloatingAnchor = null;
    let quickCustomerTargetRow = null;

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function normalizeText(s) {
        return String(s || '').trim().toLowerCase();
    }

    function positionFloatingDropdown(anchorEl, dropdownEl) {
        if (!anchorEl || !dropdownEl) return;
        const rect = anchorEl.getBoundingClientRect();
        const spaceBelow = window.innerHeight - rect.bottom;
        const dropHeight = Math.min(280, dropdownEl.scrollHeight || 220);
        const width = Math.max(rect.width, 300);
        let left = rect.left;
        if (left + width > window.innerWidth - 12) {
            left = Math.max(12, window.innerWidth - width - 12);
        }
        dropdownEl.style.width = width + 'px';
        dropdownEl.style.left = left + 'px';
        if (spaceBelow < 180 && rect.top > dropHeight) {
            dropdownEl.style.top = Math.max(8, rect.top - dropHeight - 4) + 'px';
        } else {
            dropdownEl.style.top = (rect.bottom + 2) + 'px';
        }
    }

    function closeAllFloatingDropdowns() {
        if (activeFloatingDropdown) {
            activeFloatingDropdown.classList.add('d-none');
            activeFloatingDropdown = null;
            activeFloatingAnchor = null;
        }
    }

    window.addEventListener('scroll', () => {
        if (activeFloatingDropdown && activeFloatingAnchor && !activeFloatingDropdown.classList.contains('d-none')) {
            positionFloatingDropdown(activeFloatingAnchor, activeFloatingDropdown);
        }
    }, true);
    window.addEventListener('resize', () => {
        if (activeFloatingDropdown && activeFloatingAnchor && !activeFloatingDropdown.classList.contains('d-none')) {
            positionFloatingDropdown(activeFloatingAnchor, activeFloatingDropdown);
        }
    });

    // =========================================================================
    // 1. ITEM SELECTION — TYPE, SEARCH & SELECT MODE
    // =========================================================================
    let itemHighlightIdx = -1;
    let currentFilteredItems = [];

    function renderItemMeta(item) {
        if (!metaEl) return;
        if (!item) {
            metaEl.innerHTML = '';
            return;
        }
        const parts = [];
        if (item.code) parts.push('Code: <strong>' + escapeHtml(item.code) + '</strong>');
        parts.push('Unit: ' + escapeHtml(item.unit || 'PCS'));
        if (item.hsn_sac) parts.push('HSN: ' + escapeHtml(item.hsn_sac));
        parts.push('GST: ' + (item.gst_rate ?? 0) + '%');
        parts.push('Stock: <span class="' + (item.current_stock > 0 ? 'text-success fw-semibold' : 'text-muted') + '">' + Number(item.current_stock || 0) + '</span>');
        metaEl.innerHTML = parts.join(' &middot; ');
    }

    function selectPreOrderItem(item, autoRate = true, moveFocus = false) {
        if (!item) return;
        if (itemIdInput) itemIdInput.value = String(item.id);
        if (itemSearchInput) {
            itemSearchInput.value = item.name + (item.code ? ' [' + item.code + ']' : '');
        }
        if (itemClearBtn) itemClearBtn.classList.remove('d-none');
        if (itemDropdown) itemDropdown.classList.add('d-none');
        itemHighlightIdx = -1;
        renderItemMeta(item);

        if (autoRate && rateInput) {
            const cur = parseFloat(rateInput.value || '0') || 0;
            if (!rateInput.value || cur === 0) {
                rateInput.value = Number(item.selling_rate || 0).toFixed(2);
                // Sync rate into any blank initial booking rows
                if (bodyEl) {
                    bodyEl.querySelectorAll('.po-row-rate').forEach(rIn => {
                        if (!rIn.value || parseFloat(rIn.value) === 0) {
                            rIn.value = rateInput.value;
                        }
                    });
                    recalcCapacity();
                }
            }
        }
        if (moveFocus && maxQtyInput) {
            maxQtyInput.focus();
            try { maxQtyInput.select(); } catch (err) {}
        }
    }

    function clearPreOrderItem() {
        if (HAS_ACTIVE_BOOKINGS) return;
        if (itemIdInput) itemIdInput.value = '';
        if (itemSearchInput) {
            itemSearchInput.value = '';
            itemSearchInput.focus();
        }
        if (itemClearBtn) itemClearBtn.classList.add('d-none');
        renderItemMeta(null);
        renderItemDropdown('');
    }

    function filterItems(query) {
        const q = normalizeText(query);
        if (!q) return window.PO_ITEMS.slice(0, 30);
        return window.PO_ITEMS.filter(it =>
            (it.name && it.name.toLowerCase().includes(q)) ||
            (it.code && it.code.toLowerCase().includes(q)) ||
            (it.hsn_sac && it.hsn_sac.toLowerCase().includes(q)) ||
            (it.barcode && it.barcode.toLowerCase().includes(q))
        ).slice(0, 30);
    }

    function renderItemDropdown(rawQuery) {
        if (!itemDropdown || HAS_ACTIVE_BOOKINGS) return;
        currentFilteredItems = filterItems(rawQuery);
        if (!currentFilteredItems.length) {
            itemDropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No matching item found for <strong>"${escapeHtml(rawQuery)}"</strong></div>`;
            itemDropdown.classList.remove('d-none');
            return;
        }
        if (itemHighlightIdx >= currentFilteredItems.length) itemHighlightIdx = 0;

        let html = '';
        currentFilteredItems.forEach((it, idx) => {
            html += `
                <div class="type-select-option ${idx === itemHighlightIdx ? 'active' : ''}" data-idx="${idx}" data-id="${it.id}">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <div class="fw-bold text-dark">
                                ${escapeHtml(it.name)}
                                ${it.code ? '<span class="badge bg-light text-secondary border ms-1 fw-normal">' + escapeHtml(it.code) + '</span>' : ''}
                            </div>
                            <div class="text-muted small">
                                Unit: ${escapeHtml(it.unit || 'PCS')}
                                ${it.hsn_sac ? ' &bull; HSN: ' + escapeHtml(it.hsn_sac) : ''}
                                &bull; GST: ${it.gst_rate ?? 0}%
                                &bull; Stock: <span class="${it.current_stock > 0 ? 'text-success fw-semibold' : 'text-muted'}">${Number(it.current_stock || 0)}</span>
                            </div>
                        </div>
                        <div class="text-end text-nowrap">
                            <span class="badge bg-primary-subtle text-primary border">₹${Number(it.selling_rate || 0).toFixed(2)}</span>
                        </div>
                    </div>
                </div>
            `;
        });
        itemDropdown.innerHTML = html;
        itemDropdown.classList.remove('d-none');

        itemDropdown.querySelectorAll('.type-select-option').forEach(opt => {
            opt.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const idx = parseInt(this.dataset.idx, 10);
                if (currentFilteredItems[idx]) {
                    selectPreOrderItem(currentFilteredItems[idx], true, true);
                }
            });
        });
    }

    if (itemSearchInput && !HAS_ACTIVE_BOOKINGS) {
        itemSearchInput.addEventListener('focus', function() {
            closeAllFloatingDropdowns();
            itemHighlightIdx = -1;
            renderItemDropdown(itemIdInput.value ? '' : this.value);
        });
        itemSearchInput.addEventListener('input', function() {
            itemIdInput.value = '';
            if (itemClearBtn) itemClearBtn.classList.add('d-none');
            renderItemMeta(null);
            itemHighlightIdx = 0;
            renderItemDropdown(this.value);
        });
        itemSearchInput.addEventListener('keydown', function(e) {
            const isOpen = itemDropdown && !itemDropdown.classList.contains('d-none');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    itemHighlightIdx = 0;
                    renderItemDropdown(this.value);
                } else if (currentFilteredItems.length) {
                    itemHighlightIdx = (itemHighlightIdx + 1) % currentFilteredItems.length;
                    renderItemDropdown(this.value);
                    itemDropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (isOpen && currentFilteredItems.length) {
                    itemHighlightIdx = (itemHighlightIdx - 1 + currentFilteredItems.length) % currentFilteredItems.length;
                    renderItemDropdown(this.value);
                    itemDropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (isOpen && itemHighlightIdx >= 0 && currentFilteredItems[itemHighlightIdx]) {
                    selectPreOrderItem(currentFilteredItems[itemHighlightIdx], true, true);
                } else if (itemIdInput.value) {
                    if (itemDropdown) itemDropdown.classList.add('d-none');
                    if (maxQtyInput) { maxQtyInput.focus(); try { maxQtyInput.select(); } catch (err) {} }
                } else if (currentFilteredItems.length === 1) {
                    selectPreOrderItem(currentFilteredItems[0], true, true);
                } else {
                    const q = normalizeText(this.value);
                    const exact = window.PO_ITEMS.find(it => normalizeText(it.name) === q || normalizeText(it.code) === q || normalizeText(it.barcode) === q);
                    if (exact) {
                        selectPreOrderItem(exact, true, true);
                    }
                }
            } else if (e.key === 'Escape') {
                if (isOpen) {
                    e.preventDefault();
                    e.stopPropagation();
                    itemDropdown.classList.add('d-none');
                    itemHighlightIdx = -1;
                }
            }
        });
        itemSearchInput.addEventListener('blur', function() {
            setTimeout(() => {
                if (itemDropdown) itemDropdown.classList.add('d-none');
            }, 150);
        });
    }

    if (itemClearBtn) {
        itemClearBtn.addEventListener('click', clearPreOrderItem);
    }

    // Initialize meta if editing existing item
    if (itemIdInput && itemIdInput.value) {
        const initItem = window.PO_ITEMS.find(it => String(it.id) === String(itemIdInput.value));
        if (initItem) renderItemMeta(initItem);
    }

    // =========================================================================
    // 2. QUICK ADD CUSTOMER MODAL (EXACT SALES WINDOW BEHAVIOR + COMPANY STATE)
    // =========================================================================
    const quickCustomerModalEl = document.getElementById('quickCustomerModal');
    const quickCustomerForm = document.getElementById('quickCustomerForm');
    const quickCustomerStateEl = document.getElementById('quickCustomerState');

    function ensureCompanyStateSelected() {
        if (!quickCustomerStateEl) return;
        let matched = false;
        for (const opt of quickCustomerStateEl.options) {
            if (COMPANY_STATE && opt.value.toLowerCase() === COMPANY_STATE.toLowerCase()) {
                opt.selected = true;
                matched = true;
                break;
            }
        }
        if (!matched && COMPANY_STATE_CODE) {
            for (const opt of quickCustomerStateEl.options) {
                if (String(opt.dataset.code || '') === String(COMPANY_STATE_CODE)) {
                    opt.selected = true;
                    break;
                }
            }
        }
    }

    function openQuickCustomerPopup(prefillName = '', targetRow = null) {
        if (!quickCustomerModalEl) return false;
        if (quickCustomerModalEl.classList.contains('show') || quickCustomerModalEl.dataset.quickOpening === '1') {
            return false;
        }
        closeAllFloatingDropdowns();
        quickCustomerTargetRow = targetRow;
        const trimmed = String(prefillName || '').trim();
        quickCustomerModalEl.dataset.quickOpening = '1';
        quickCustomerModalEl.dataset.pendingPrefill = trimmed;

        const alertEl = document.getElementById('quickCustomerAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        if (quickCustomerForm) quickCustomerForm.reset();
        ensureCompanyStateSelected();

        const nameInput = document.getElementById('quickCustomerName');
        if (nameInput) nameInput.value = trimmed;

        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(quickCustomerModalEl).show();
            return true;
        }
        quickCustomerModalEl.dataset.quickOpening = '';
        return false;
    }

    const headerQcBtn = document.getElementById('btnHeaderQuickCustomer');
    if (headerQcBtn) {
        headerQcBtn.addEventListener('click', () => openQuickCustomerPopup('', null));
    }

    if (quickCustomerModalEl) {
        quickCustomerModalEl.addEventListener('shown.bs.modal', function() {
            this.dataset.quickOpening = '';
            ensureCompanyStateSelected();
            const alertEl = document.getElementById('quickCustomerAlert');
            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }
            const nameInput = document.getElementById('quickCustomerName');
            if (nameInput) {
                const prefill = (this.dataset.pendingPrefill || '').trim();
                if (prefill) nameInput.value = prefill;
                nameInput.focus();
                if (nameInput.value) {
                    const len = nameInput.value.length;
                    try { nameInput.setSelectionRange(len, len); } catch (err) {}
                }
            }
        });

        quickCustomerModalEl.addEventListener('hidden.bs.modal', function() {
            const returnRow = quickCustomerTargetRow;
            const created = this.dataset.justCreated === '1';
            this.dataset.quickOpening = '';
            this.dataset.pendingPrefill = '';
            this.dataset.justCreated = '';
            quickCustomerTargetRow = null;
            if (quickCustomerForm) quickCustomerForm.reset();
            ensureCompanyStateSelected();
            const alertEl = document.getElementById('quickCustomerAlert');
            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }
            if (!created && returnRow) {
                const inp = returnRow.querySelector('.po-cust-search');
                if (inp) inp.focus();
            }
        });
    }

    // Auto-select state if user enters valid 2-digit GSTIN prefix
    const qcGstinEl = document.getElementById('quickCustomerGstin');
    if (qcGstinEl && quickCustomerStateEl) {
        qcGstinEl.addEventListener('input', function() {
            const val = this.value.trim();
            if (val.length >= 2 && /^\d{2}/.test(val)) {
                const code = val.substring(0, 2);
                for (const opt of quickCustomerStateEl.options) {
                    if (String(opt.dataset.code || '') === code) {
                        opt.selected = true;
                        break;
                    }
                }
            }
        });
    }

    if (quickCustomerForm) {
        quickCustomerForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const alertEl = document.getElementById('quickCustomerAlert');
            const submitBtn = document.getElementById('btnSubmitQuickCustomer');
            const originalBtnHtml = submitBtn.innerHTML;

            alertEl.classList.add('d-none');
            alertEl.textContent = '';
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Creating...';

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
                    alertEl.textContent = res.error || res.message || 'Failed to create customer.';
                    alertEl.classList.remove('d-none');
                    return;
                }

                const customer = {
                    id: parseInt(res.data.id, 10),
                    name: String(res.data.name || ''),
                    mobile: String(res.data.mobile || ''),
                    state: String(res.data.state || COMPANY_STATE || ''),
                    state_code: String(res.data.state_code || COMPANY_STATE_CODE || ''),
                    gstin: String(res.data.gstin || ''),
                    invoice_outstanding: parseFloat(res.data.invoice_outstanding || 0) || 0,
                };
                window.PO_CUSTOMERS.unshift(customer);

                let chosenRow = quickCustomerTargetRow;
                if (!chosenRow && bodyEl) {
                    // Reuse an existing empty customer row if available, otherwise add a new row
                    const rows = bodyEl.querySelectorAll('tr.po-booking-row');
                    for (const r of rows) {
                        const hid = r.querySelector('.po-cust-id');
                        if (hid && !hid.value) {
                            chosenRow = r;
                            break;
                        }
                    }
                }

                if (chosenRow && typeof chosenRow._selectCustomer === 'function') {
                    chosenRow._selectCustomer(customer, true);
                } else {
                    const newRow = addBookingRow(customer, false);
                    if (newRow) {
                        setTimeout(() => {
                            const qIn = newRow.querySelector('.po-row-qty');
                            if (qIn) { qIn.focus(); try { qIn.select(); } catch (err) {} }
                        }, 180);
                    }
                }

                quickCustomerModalEl.dataset.justCreated = '1';
                const modalInstance = window.bootstrap?.Modal?.getInstance(quickCustomerModalEl);
                if (modalInstance) modalInstance.hide();
                quickCustomerForm.reset();
                ensureCompanyStateSelected();

                if (typeof showToast === 'function') {
                    showToast(`Customer "${customer.name}" created and selected!`, 'success');
                }
            } catch (err) {
                console.error('Quick customer creation error:', err);
                alertEl.textContent = 'Network or server error occurred. Please try again.';
                alertEl.classList.remove('d-none');
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
            }
        });
    }

    // =========================================================================
    // 3. INITIAL CUSTOMER BOOKINGS — TYPE, SEARCH & SELECT PER ROW
    // =========================================================================
    function buildAccountOptions() {
        let html = '<option value="">Auto (by Mode)</option>';
        for (const a of depositAccounts) {
            html += `<option value="${a.id}">${escapeHtml(a.name)}</option>`;
        }
        return html;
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

    function filterCustomers(rawQuery) {
        const q = normalizeText(rawQuery);
        if (!q) return window.PO_CUSTOMERS.slice(0, 25);
        return window.PO_CUSTOMERS.filter(c =>
            (c.name && c.name.toLowerCase().includes(q)) ||
            (c.mobile && String(c.mobile).toLowerCase().includes(q)) ||
            (c.gstin && c.gstin.toLowerCase().includes(q))
        ).slice(0, 25);
    }

    function findExactCustomer(rawQuery) {
        const q = normalizeText(rawQuery);
        if (!q) return null;
        return window.PO_CUSTOMERS.find(c => normalizeText(c.name) === q) || null;
    }

    function attachRowCustomerSearch(tr, preselectCustomer) {
        const hiddenInput = tr.querySelector('.po-cust-id');
        const searchInput = tr.querySelector('.po-cust-search');
        const clearBtn = tr.querySelector('.po-cust-clear');
        const quickBtn = tr.querySelector('.po-cust-quick-add');
        const anchorGroup = tr.querySelector('.po-cust-input-group');
        const qtyInput = tr.querySelector('.po-row-qty');

        // Floating dropdown appended to body so table-responsive never clips it
        const dropdown = document.createElement('div');
        dropdown.className = 'po-floating-dropdown d-none';
        document.body.appendChild(dropdown);
        tr._dropdownEl = dropdown;

        let highlightIdx = -1;
        let currentFiltered = [];

        function selectCustomer(c, moveFocus = true) {
            if (!c) return;
            hiddenInput.value = String(c.id);
            searchInput.value = c.name + (c.mobile ? ' (' + c.mobile + ')' : '');
            if (clearBtn) clearBtn.classList.remove('d-none');
            dropdown.classList.add('d-none');
            if (activeFloatingDropdown === dropdown) {
                activeFloatingDropdown = null;
                activeFloatingAnchor = null;
            }
            highlightIdx = -1;
            if (moveFocus && qtyInput) {
                qtyInput.focus();
                try { qtyInput.select(); } catch (err) {}
            }
        }
        tr._selectCustomer = selectCustomer;

        function renderCustomerOptions(rawQuery) {
            closeAllFloatingDropdowns();
            const trimmed = String(rawQuery || '').trim();
            const hasExact = trimmed ? !!findExactCustomer(trimmed) : false;
            currentFiltered = filterCustomers(rawQuery);

            if (!currentFiltered.length) {
                if (trimmed) {
                    dropdown.innerHTML = `
                        <div class="p-3 text-center text-muted small">
                            <div class="mb-2"><i class="bi bi-search me-1"></i> No matching customer found for <strong>"${escapeHtml(trimmed)}"</strong></div>
                            <button type="button" class="btn btn-sm btn-outline-primary fw-semibold po-create-cust-opt">
                                <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmed)}" as New Customer <kbd class="ms-1 bg-primary text-white">Enter</kbd>
                            </button>
                        </div>
                    `;
                    dropdown.querySelector('.po-create-cust-opt')?.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        openQuickCustomerPopup(trimmed, tr);
                    });
                } else {
                    dropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No customers found. Click <strong>+</strong> to add one.</div>`;
                }
            } else {
                if (highlightIdx >= currentFiltered.length) highlightIdx = 0;
                let html = '';
                currentFiltered.forEach((c, idx) => {
                    const due = parseFloat(c.invoice_outstanding || 0);
                    html += `
                        <div class="type-select-option ${idx === highlightIdx ? 'active' : ''}" data-idx="${idx}">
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
                            <button type="button" class="btn btn-xs btn-outline-primary fw-semibold po-create-cust-opt py-1 px-2 small">
                                <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmed)}" as New Customer
                            </button>
                        </div>
                    `;
                }
                dropdown.innerHTML = html;

                dropdown.querySelectorAll('.type-select-option').forEach(opt => {
                    opt.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        const idx = parseInt(this.dataset.idx, 10);
                        if (currentFiltered[idx]) selectCustomer(currentFiltered[idx], true);
                    });
                });
                dropdown.querySelector('.po-create-cust-opt')?.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    openQuickCustomerPopup(trimmed, tr);
                });
            }

            dropdown.classList.remove('d-none');
            activeFloatingDropdown = dropdown;
            activeFloatingAnchor = anchorGroup;
            positionFloatingDropdown(anchorGroup, dropdown);
        }

        searchInput.addEventListener('focus', function() {
            highlightIdx = -1;
            renderCustomerOptions(hiddenInput.value ? '' : this.value);
        });

        searchInput.addEventListener('input', function() {
            hiddenInput.value = '';
            if (clearBtn) clearBtn.classList.add('d-none');
            highlightIdx = 0;
            renderCustomerOptions(this.value);
        });

        searchInput.addEventListener('keydown', function(e) {
            const isOpen = !dropdown.classList.contains('d-none');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    highlightIdx = 0;
                    renderCustomerOptions(this.value);
                } else if (currentFiltered.length) {
                    highlightIdx = (highlightIdx + 1) % currentFiltered.length;
                    renderCustomerOptions(this.value);
                    dropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (isOpen && currentFiltered.length) {
                    highlightIdx = (highlightIdx - 1 + currentFiltered.length) % currentFiltered.length;
                    renderCustomerOptions(this.value);
                    dropdown.querySelector('.type-select-option.active')?.scrollIntoView({ block: 'nearest' });
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const typed = this.value.trim();
                if (isOpen && highlightIdx >= 0 && currentFiltered[highlightIdx]) {
                    selectCustomer(currentFiltered[highlightIdx], true);
                    return;
                }
                if (hiddenInput.value) {
                    dropdown.classList.add('d-none');
                    if (qtyInput) { qtyInput.focus(); try { qtyInput.select(); } catch (err) {} }
                    return;
                }
                const exact = findExactCustomer(typed);
                if (exact) {
                    selectCustomer(exact, true);
                    return;
                }
                if (typed !== '') {
                    openQuickCustomerPopup(typed, tr);
                }
            } else if (e.key === 'Escape') {
                if (isOpen) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropdown.classList.add('d-none');
                    if (activeFloatingDropdown === dropdown) {
                        activeFloatingDropdown = null;
                        activeFloatingAnchor = null;
                    }
                    highlightIdx = -1;
                }
            }
        });

        searchInput.addEventListener('blur', function() {
            setTimeout(() => {
                dropdown.classList.add('d-none');
                if (activeFloatingDropdown === dropdown) {
                    activeFloatingDropdown = null;
                    activeFloatingAnchor = null;
                }
            }, 150);
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                hiddenInput.value = '';
                searchInput.value = '';
                clearBtn.classList.add('d-none');
                searchInput.focus();
            });
        }

        if (quickBtn) {
            quickBtn.addEventListener('click', function() {
                const prefill = !hiddenInput.value ? searchInput.value.trim() : '';
                openQuickCustomerPopup(prefill, tr);
            });
        }

        if (preselectCustomer) {
            selectCustomer(preselectCustomer, false);
        }
    }

    function addBookingRow(preselectCustomer = null, focusSearch = true) {
        if (!bodyEl) return null;
        const empty = document.getElementById('emptyInitialRow');
        if (empty) empty.remove();
        const idx = rowIndex++;
        const defRate = rateInput ? (parseFloat(rateInput.value) || 0).toFixed(2) : '0.00';
        const tr = document.createElement('tr');
        tr.className = 'po-booking-row';
        tr.innerHTML = `
            <td class="po-sl text-muted fw-semibold"></td>
            <td>
                <input type="hidden" name="bookings[${idx}][customer_id]" class="po-cust-id" value="" required>
                <div class="input-group input-group-sm po-cust-input-group">
                    <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                    <input type="text"
                           class="form-control form-control-sm type-select-input po-cust-search"
                           placeholder="Type customer name, phone, or GSTIN..."
                           autocomplete="off"
                           data-enter-skip="true"
                           required>
                    <button type="button" class="btn btn-outline-secondary btn-clear-selection po-cust-clear d-none" title="Clear customer">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <button type="button" class="btn btn-primary fw-bold px-2 po-cust-quick-add" title="Quick Add Customer">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>
            </td>
            <td><input type="number" step="0.001" min="0.001" name="bookings[${idx}][quantity]" class="form-control form-control-sm po-row-qty" value="1" required></td>
            <td><input type="number" step="0.01" min="0" name="bookings[${idx}][rate]" class="form-control form-control-sm po-row-rate" value="${defRate}" required></td>
            <td class="text-end fw-semibold po-row-total">₹${defRate}</td>
            <td><input type="number" step="0.01" min="0" name="bookings[${idx}][paid_amount]" class="form-control form-control-sm po-row-paid" value="0.00"></td>
            <td>
                <select name="bookings[${idx}][payment_mode]" class="form-select form-select-sm po-row-mode">
                    <option value="credit" selected>Credit (Pending)</option>
                    <option value="cash">Cash (Paid)</option>
                    <option value="upi">UPI (Paid)</option>
                    <option value="bank">Bank Transfer (Paid)</option>
                    <option value="cheque">Cheque (Paid)</option>
                </select>
            </td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 po-del-row" title="Remove"><i class="bi bi-trash"></i></button></td>
        `;
        bodyEl.appendChild(tr);

        attachRowCustomerSearch(tr, preselectCustomer);

        const syncRowPayMode = (modeChanged = false) => {
            const q = parseFloat(tr.querySelector('.po-row-qty')?.value || 0) || 0;
            const r = parseFloat(tr.querySelector('.po-row-rate')?.value || 0) || 0;
            const paidIn = tr.querySelector('.po-row-paid');
            const modeSel = tr.querySelector('.po-row-mode');
            if (!paidIn || !modeSel) return;
            if (modeSel.value === 'credit') {
                paidIn.readOnly = false;
                paidIn.classList.remove('bg-light', 'fw-semibold', 'text-success');
                if (modeChanged) paidIn.value = '0.00';
            } else {
                paidIn.value = (q * r).toFixed(2);
                paidIn.readOnly = true;
                paidIn.classList.add('bg-light', 'fw-semibold', 'text-success');
            }
        };

        tr.querySelector('.po-row-qty').addEventListener('input', () => { recalcCapacity(); syncRowPayMode(false); });
        tr.querySelector('.po-row-rate').addEventListener('input', () => { recalcCapacity(); syncRowPayMode(false); });
        tr.querySelector('.po-row-mode').addEventListener('change', () => syncRowPayMode(true));
        syncRowPayMode(false);
        tr.querySelector('.po-del-row').addEventListener('click', () => {
            if (tr._dropdownEl) tr._dropdownEl.remove();
            tr.remove();
            recalcCapacity();
        });
        recalcCapacity();

        if (focusSearch && !preselectCustomer) {
            tr.querySelector('.po-cust-search')?.focus();
        }
        return tr;
    }

    const addRowBtn = document.getElementById('btnAddInitialRow');
    if (addRowBtn) addRowBtn.addEventListener('click', () => addBookingRow(null, true));

    // Form submit validation for type-and-select hidden IDs
    if (formEl) {
        formEl.addEventListener('submit', function(e) {
            if (!itemIdInput || !itemIdInput.value) {
                e.preventDefault();
                alert('Please type and select an item from the suggestions.');
                if (itemSearchInput) itemSearchInput.focus();
                return;
            }
            if (bodyEl) {
                const rows = bodyEl.querySelectorAll('tr.po-booking-row');
                for (let i = 0; i < rows.length; i++) {
                    const hid = rows[i].querySelector('.po-cust-id');
                    const srch = rows[i].querySelector('.po-cust-search');
                    if (!hid || !hid.value) {
                        e.preventDefault();
                        alert(`Row #${i + 1}: Please type and select a customer from the suggestions (or press Enter to Quick Add).`);
                        if (srch) srch.focus();
                        return;
                    }
                }
            }
        });
    }

    // Ensure company state is selected by default on initial load
    ensureCompanyStateSelected();
})();
</script>
