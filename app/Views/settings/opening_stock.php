<?php
$companyId = \App\Core\Session::getCompanyId() ?? 0;
$availableUnits = $units ?? (new \App\Models\Unit())->getAvailableUnits($companyId);
$availableGroups = $groups ?? (new \App\Models\ItemGroup())->all([], 'name ASC');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-boxes me-2"></i> Opening Stock & Inventory Adjustment
        </h4>
        <span class="text-muted small">Update stock quantities: New Stock = Existing Stock + Opening Stock Value</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/items') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-box-seam me-1"></i> View Stock / Items
        </a>
        <a href="<?= url('/settings') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Settings
        </a>
    </div>
</div>

<form id="openingStockForm" action="<?= url('/settings/opening-stock') ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Top Card: Entry Meta & Controls (Same style as Purchase) -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Opening Stock Entry #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= e($nextEntryNumber) ?>" readonly>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Entry Date <span class="text-danger">*</span></label>
                    <input type="date" name="entry_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Reference / Remarks (Optional)</label>
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="e.g. Initial inventory onboarding / Physical stock verification">
                </div>
            </div>

            <!-- Quick Barcode & Add Line Bar (Same as Purchase) -->
            <div class="row mt-2 pt-2 border-top g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-warning text-dark fw-bold">
                            <i class="bi bi-upc-scan me-1"></i> Scan Barcode
                        </span>
                        <input type="text" 
                               id="barcodeScannerInput" 
                               class="form-control" 
                               placeholder="Scan barcode & press Enter..." 
                               onkeydown="if(event.key==='Enter'){event.preventDefault(); handleBarcodeScan(this.value); this.value='';}">
                    </div>
                </div>
                <div class="col-md-7 text-end d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#quickProductModal" title="Quick Add New Product">
                        <i class="bi bi-box-seam me-1"></i> + Add Product
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="addOpeningStockRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Item Line
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Items Grid Table (Same design as Purchase) -->
    <div class="card-custom mb-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table billing-grid-table table-bordered mb-0">
                    <thead class="table-light">
                        <tr class="align-middle">
                            <th style="width: 45px;" class="text-center">#</th>
                            <th style="min-width: 250px;">Item Description</th>
                            <th style="width: 140px;" class="text-center bg-info-subtle text-info-emphasis">Current Stock</th>
                            <th style="width: 150px;" class="text-center text-primary">Opening Stock (+ Qty)</th>
                            <th style="width: 120px;" class="text-center">Unit</th>
                            <th style="width: 130px;" class="text-end">Cost Rate (₹)</th>
                            <th style="width: 140px;" class="text-center bg-success-subtle text-success-emphasis">New Total Stock</th>
                            <th style="width: 140px;" class="text-end">Total Value (₹)</th>
                            <th style="width: 50px;" class="text-center"><i class="bi bi-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody id="openingStockItemsBody">
                        <!-- Dynamically populated -->
                    </tbody>
                </table>
            </div>
            <div id="emptyGridMessage" class="text-center py-4 text-muted small">
                <i class="bi bi-inbox fs-3 d-block mb-1 text-secondary"></i>
                No items added yet. Click <strong>"Add Item Line"</strong> or scan a barcode to add items.
            </div>
        </div>
    </div>

    <!-- Bottom Summary (Same design as Purchase) -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card-custom h-100">
                <div class="card-body">
                    <label class="form-label fw-semibold small">Stock Adjustment Notes / Audit Reason</label>
                    <textarea name="remarks" class="form-control" rows="5" placeholder="Reason for opening stock entry (e.g. FY 2026-2027 opening inventory setup, warehouse count matching, or initial master stock upload)..."></textarea>
                    <div class="form-text small text-muted mt-2">
                        <i class="bi bi-info-circle me-1"></i> Saving will automatically increment each item's stock (<strong>Existing Stock + Opening Stock Value</strong>) and update the stock movement ledger.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-custom">
                <div class="card-body p-3">
                    <table class="table table-sm table-borderless mb-0">
                        <tbody>
                            <tr>
                                <td class="text-muted">Total Line Items:</td>
                                <td class="text-end fw-semibold"><span id="displayTotalItems">0</span></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total Current Stock:</td>
                                <td class="text-end fw-semibold text-secondary"><span id="displayTotalCurrentStock">0.000</span></td>
                            </tr>
                            <tr class="bg-primary-subtle rounded">
                                <td class="text-primary fw-bold">Total Opening Stock Added:</td>
                                <td class="text-end text-primary fw-bold fs-5">+ <span id="displayTotalAddQty">0.000</span></td>
                            </tr>
                            <tr>
                                <td class="text-muted fw-semibold">Resulting Total Stock:</td>
                                <td class="text-end fw-bold text-success fs-5"><span id="displayTotalNewStock">0.000</span></td>
                            </tr>
                            <tr class="border-top border-2">
                                <td class="fs-5 fw-bold text-dark">Total Added Valuation:</td>
                                <td class="text-end fs-4 fw-bold text-success">₹ <span id="displayTotalValue">0.00</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="mt-3 pt-3 border-top d-flex gap-2 justify-content-end">
                        <button type="button" class="btn btn-outline-secondary" onclick="resetOpeningStockForm()">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-primary fw-bold px-4 shadow-sm" onclick="submitOpeningStockForm()">
                            <i class="bi bi-check-circle-fill me-1"></i> Save & Update Stock
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Recent Entries History Section -->
<?php if (!empty($recentEntries)): ?>
<div class="card-custom mb-4">
    <div class="card-header bg-light d-flex justify-content-between align-items-center py-2 px-3">
        <h6 class="fw-bold mb-0 text-dark">
            <i class="bi bi-clock-history me-1 text-primary"></i> Recent Opening Stock Entries
        </h6>
        <span class="badge bg-secondary"><?= count($recentEntries) ?> Entries</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th class="ps-3">Entry #</th>
                        <th>Date</th>
                        <th class="text-center">Items Count</th>
                        <th class="text-end">Qty Added</th>
                        <th class="text-end">Added Value (₹)</th>
                        <th>Remarks / Notes</th>
                        <th class="pe-3">Recorded By</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php foreach ($recentEntries as $entry): ?>
                        <tr>
                            <td class="ps-3 fw-bold text-primary font-monospace"><?= e($entry['entry_number']) ?></td>
                            <td><?= date('d M Y', strtotime($entry['entry_date'])) ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$entry['total_items'] ?></span></td>
                            <td class="text-end fw-bold text-success">+ <?= number_format((float)$entry['total_qty'], 3) ?></td>
                            <td class="text-end fw-semibold">₹ <?= number_format((float)$entry['total_value'], 2) ?></td>
                            <td class="text-muted"><?= e($entry['notes'] ?: 'Opening Stock Entry') ?></td>
                            <td class="pe-3 text-muted small"><?= e($entry['user_name'] ?: 'Admin') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Quick Add Product Modal (Identical to Purchase bill) -->
<div class="modal fade" id="quickProductModal" tabindex="-1" aria-labelledby="quickProductModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-success text-white py-2">
                <h5 class="modal-title fs-6 fw-bold" id="quickProductModalLabel">
                    <i class="bi bi-box-seam me-2"></i> Add New Product / Item
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickProductForm">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <div id="quickProductAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Product / Item Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="quickProductName" class="form-control form-control-sm" placeholder="e.g. Wireless Mouse / Basmati Rice 1kg" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Item Code / SKU</label>
                            <input type="text" name="code" id="quickProductCode" class="form-control form-control-sm text-uppercase" placeholder="e.g. ITM-001">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Primary Unit <span class="text-danger">*</span></label>
                            <select name="unit_id" id="quickProductUnit" class="form-select form-select-sm" required>
                                <?php foreach ($availableUnits as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= (strtoupper($u['short_name'] ?? '') === 'PCS' || strtoupper($u['name'] ?? '') === 'PIECES') ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Category / Group</label>
                            <select name="group_id" id="quickProductGroup" class="form-select form-select-sm">
                                <option value="">-- General / No Group --</option>
                                <?php foreach ($availableGroups as $g): ?>
                                    <option value="<?= $g['id'] ?>"><?= e($g['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Barcode</label>
                            <input type="text" name="barcode" id="quickProductBarcode" class="form-control form-control-sm" placeholder="Scan or enter barcode">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Purchase / Cost Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="purchase_rate" id="quickProductPurchaseRate" class="form-control form-control-sm text-end" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Selling Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="selling_rate" id="quickProductSellingRate" class="form-control form-control-sm text-end" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">GST Tax Rate</label>
                            <select name="gst_rate" id="quickProductGstRate" class="form-select form-select-sm">
                                <option value="0">0% (Nil / Exempt)</option>
                                <option value="5">5%</option>
                                <option value="12">12%</option>
                                <option value="18" selected>18%</option>
                                <option value="28">28%</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickProduct" class="btn btn-sm btn-success fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.billing-grid-table td {
    padding: 6px 8px;
    vertical-align: middle;
}
.type-select-dropdown, .item-dropdown-menu {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    max-height: 280px;
    overflow-y: auto;
    background: #ffffff;
    z-index: 1050;
    border: 1px solid #cbd5e1;
}
.item-dropdown-option {
    cursor: pointer;
    transition: background 0.15s ease;
}
.item-dropdown-option:hover, .item-dropdown-option.active {
    background: #f0f9ff !important;
}
.item-current-stock {
    background-color: #f1f5f9 !important;
    font-weight: 700;
}
.item-new-stock {
    background-color: #f0fdf4 !important;
    font-weight: 700;
    color: #166534 !important;
}
</style>

<script>
window.AVAILABLE_ITEMS = <?= json_encode($items) ?>;
let rowCounter = 0;
let currentHighlightedIndex = {};

function escapeHtml(text) {
    if (!text) return '';
    return text.toString()
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function updateEmptyMessage() {
    const tbody = document.getElementById('openingStockItemsBody');
    const msg = document.getElementById('emptyGridMessage');
    if (tbody && msg) {
        msg.classList.toggle('d-none', tbody.children.length > 0);
    }
}

/**
 * Add an Opening Stock row with Type & Select autocomplete
 */
function addOpeningStockRow(itemData = null) {
    rowCounter++;
    const tbody = document.getElementById('openingStockItemsBody');
    if (!tbody) return;

    const row = document.createElement('tr');
    row.id = `row_${rowCounter}`;
    row.className = 'opening-stock-row align-middle';

    row.innerHTML = `
        <td class="text-center row-index fw-semibold text-muted">${tbody.children.length + 1}</td>
        
        <!-- Item Search / Type & Select -->
        <td class="position-relative item-cell">
            <input type="hidden" name="items[${rowCounter}][item_id]" class="item-id-input" value="">
            <input type="hidden" name="items[${rowCounter}][item_name]" class="item-name-input" value="">
            <input type="hidden" name="items[${rowCounter}][barcode]" class="item-barcode-input" value="">

            <div class="input-group input-group-sm">
                <input type="text" 
                       class="form-control form-control-sm item-search-input" 
                       placeholder="Type item name, code, barcode..." 
                       autocomplete="off" 
                       onfocus="openDropdown(${rowCounter})" 
                       oninput="filterDropdown(this, ${rowCounter})" 
                       onkeydown="navigateDropdown(event, ${rowCounter})">
                <button type="button" class="btn btn-outline-secondary btn-clear-item p-0 px-2 d-none" onclick="clearRowItem(${rowCounter})" title="Clear selection">
                    <i class="bi bi-x"></i>
                </button>
            </div>
            <div class="item-dropdown-menu shadow-lg rounded-2 border d-none" id="dropdown_${rowCounter}"></div>
        </td>

        <!-- Current Stock (Read Only) -->
        <td>
            <div class="input-group input-group-sm">
                <input type="text" 
                       class="form-control form-control-sm text-center item-current-stock" 
                       value="0.000" 
                       readonly 
                       title="Current Stock in system (Read-Only)">
                <span class="input-group-text item-unit-badge small text-muted">PCS</span>
            </div>
        </td>

        <!-- Opening Stock Qty (Entered Qty) -->
        <td>
            <input type="number" 
                   name="items[${rowCounter}][quantity]" 
                   class="form-control form-control-sm text-center fw-bold text-primary item-add-qty" 
                   step="any" 
                   min="0.001" 
                   placeholder="0.000" 
                   value="1" 
                   oninput="calculateOpeningStockTotals()">
        </td>

        <!-- Unit (Read Only) -->
        <td class="text-center">
            <span class="badge bg-light text-dark border px-2 py-1 item-unit-text">PCS</span>
            <input type="hidden" name="items[${rowCounter}][unit_name]" class="item-unit-input" value="PCS">
        </td>

        <!-- Cost Rate (₹) -->
        <td>
            <input type="number" 
                   name="items[${rowCounter}][rate]" 
                   class="form-control form-control-sm text-end item-rate" 
                   step="0.01" 
                   min="0" 
                   value="0.00" 
                   oninput="calculateOpeningStockTotals()">
        </td>

        <!-- New Total Stock (Current + Opening) (Read Only) -->
        <td>
            <div class="input-group input-group-sm">
                <input type="text" 
                       class="form-control form-control-sm text-center item-new-stock" 
                       value="0.000" 
                       readonly 
                       title="Resulting New Stock: Current Stock + Opening Stock">
                <span class="input-group-text item-unit-badge-new small text-muted">PCS</span>
            </div>
        </td>

        <!-- Total Value (₹) -->
        <td>
            <input type="text" 
                   class="form-control form-control-sm text-end bg-light fw-bold item-total-val" 
                   value="0.00" 
                   readonly>
        </td>

        <!-- Remove Action -->
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger border-0" onclick="removeRow(${rowCounter})" title="Remove item">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(row);
    updateRowIndices();
    updateEmptyMessage();

    if (itemData) {
        selectItem(rowCounter, itemData.id);
    } else {
        const input = row.querySelector('.item-search-input');
        if (input) input.focus();
    }

    calculateOpeningStockTotals();
}

function removeRow(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (row) {
        row.remove();
        updateRowIndices();
        updateEmptyMessage();
        calculateOpeningStockTotals();
    }
}

function updateRowIndices() {
    const rows = document.querySelectorAll('#openingStockItemsBody tr');
    rows.forEach((r, idx) => {
        const indexCol = r.querySelector('.row-index');
        if (indexCol) indexCol.textContent = idx + 1;
    });
}

function closeAllDropdowns() {
    document.querySelectorAll('.item-dropdown-menu').forEach(el => el.classList.add('d-none'));
}

function openDropdown(rowId) {
    closeAllDropdowns();
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;
    const input = row.querySelector('.item-search-input');
    filterDropdown(input, rowId);
}

function filterDropdown(input, rowId) {
    const dropdown = document.getElementById(`dropdown_${rowId}`);
    const row = document.getElementById(`row_${rowId}`);
    if (!dropdown || !row) return;

    const idInput = row.querySelector('.item-id-input');
    const nameInput = row.querySelector('.item-name-input');
    const clearBtn = row.querySelector('.btn-clear-item');

    if (idInput && idInput.value && nameInput && input.value !== nameInput.value) {
        idInput.value = '';
    }
    if (clearBtn) {
        clearBtn.classList.toggle('d-none', !input.value.trim());
    }

    const query = input.value.trim().toLowerCase();
    const items = window.AVAILABLE_ITEMS || [];

    const filtered = query ? items.filter(it => 
        (it.name && it.name.toLowerCase().includes(query)) ||
        (it.code && it.code.toLowerCase().includes(query)) ||
        (it.barcode && it.barcode.toLowerCase().includes(query)) ||
        (it.hsn_sac && it.hsn_sac.toLowerCase().includes(query))
    ) : items;

    currentHighlightedIndex[rowId] = -1;

    if (!filtered.length) {
        dropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No matching items found</div>`;
        dropdown.classList.remove('d-none');
        return;
    }

    let html = '';
    filtered.slice(0, 30).forEach((it, idx) => {
        const currentStock = parseFloat(it.current_stock || 0);
        const rate = parseFloat(it.purchase_rate || 0);
        const unit = it.unit_name || 'PCS';
        html += `
            <div class="item-dropdown-option p-2 border-bottom d-flex justify-content-between align-items-center" 
                 data-item-id="${it.id}" 
                 data-idx="${idx}"
                 onmousedown="selectItem(${rowId}, ${it.id})">
                <div class="flex-grow-1 me-2">
                    <div class="fw-bold text-dark item-name">${escapeHtml(it.name)}</div>
                    <div class="text-muted small">
                        ${it.code ? '<span class="me-2">Code: ' + escapeHtml(it.code) + '</span>' : ''}
                        ${it.barcode ? '<span class="me-2"><i class="bi bi-upc-scan"></i> ' + escapeHtml(it.barcode) + '</span>' : ''}
                        ${it.group_name ? '<span class="me-2">Group: ' + escapeHtml(it.group_name) + '</span>' : ''}
                    </div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="small text-muted">Cost: ₹${rate.toFixed(2)}</div>
                    <span class="badge ${currentStock > 0 ? 'bg-info-subtle text-info-emphasis' : 'bg-secondary-subtle text-muted'}">
                        Current: ${currentStock.toFixed(3)} ${escapeHtml(unit)}
                    </span>
                </div>
            </div>
        `;
    });

    dropdown.innerHTML = html;
    dropdown.classList.remove('d-none');
}

function navigateDropdown(event, rowId) {
    const dropdown = document.getElementById(`dropdown_${rowId}`);
    if (!dropdown || dropdown.classList.contains('d-none')) {
        if (event.key === 'ArrowDown') {
            openDropdown(rowId);
        }
        return;
    }

    const options = dropdown.querySelectorAll('.item-dropdown-option');
    if (!options.length) return;

    let idx = currentHighlightedIndex[rowId] ?? -1;

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        idx = Math.min(idx + 1, options.length - 1);
        currentHighlightedIndex[rowId] = idx;
        options.forEach((el, i) => el.classList.toggle('active', i === idx));
        if (options[idx]) options[idx].scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        idx = Math.max(idx - 1, 0);
        currentHighlightedIndex[rowId] = idx;
        options.forEach((el, i) => el.classList.toggle('active', i === idx));
        if (options[idx]) options[idx].scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'Enter') {
        event.preventDefault();
        if (idx >= 0 && options[idx]) {
            const itemId = parseInt(options[idx].getAttribute('data-item-id'));
            selectItem(rowId, itemId);
        } else if (options.length === 1) {
            const itemId = parseInt(options[0].getAttribute('data-item-id'));
            selectItem(rowId, itemId);
        }
    } else if (event.key === 'Escape') {
        dropdown.classList.add('d-none');
    }
}

function selectItem(rowId, itemId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;

    const items = window.AVAILABLE_ITEMS || [];
    const item = items.find(it => parseInt(it.id) === parseInt(itemId));
    if (!item) return;

    const currentStock = parseFloat(item.current_stock || 0);
    const purchaseRate = parseFloat(item.purchase_rate || 0);
    const unit = item.unit_name || 'PCS';

    row.querySelector('.item-id-input').value = item.id;
    row.querySelector('.item-name-input').value = item.name;
    row.querySelector('.item-barcode-input').value = item.barcode || '';

    const searchInput = row.querySelector('.item-search-input');
    searchInput.value = item.name;

    row.querySelector('.btn-clear-item')?.classList.remove('d-none');

    // Display Current Stock (Read Only)
    row.querySelector('.item-current-stock').value = currentStock.toFixed(3);

    // Units
    row.querySelector('.item-unit-badge').textContent = unit;
    row.querySelector('.item-unit-text').textContent = unit;
    row.querySelector('.item-unit-badge-new').textContent = unit;
    row.querySelector('.item-unit-input').value = unit;

    // Rate
    const rateInput = row.querySelector('.item-rate');
    if (rateInput) rateInput.value = purchaseRate.toFixed(2);

    const dropdown = document.getElementById(`dropdown_${rowId}`);
    if (dropdown) dropdown.classList.add('d-none');

    // Calculate row values
    calculateOpeningStockTotals();

    // Focus on Opening Stock Quantity input
    const qtyInput = row.querySelector('.item-add-qty');
    if (qtyInput) {
        qtyInput.focus();
        qtyInput.select();
    }
}

function clearRowItem(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;

    row.querySelector('.item-id-input').value = '';
    row.querySelector('.item-name-input').value = '';
    row.querySelector('.item-barcode-input').value = '';
    row.querySelector('.item-search-input').value = '';
    row.querySelector('.item-current-stock').value = '0.000';
    row.querySelector('.item-new-stock').value = '0.000';
    row.querySelector('.item-total-val').value = '0.00';
    row.querySelector('.btn-clear-item')?.classList.add('d-none');

    calculateOpeningStockTotals();
}

/**
 * Handle Barcode Scan (Enter key on barcode input)
 */
function handleBarcodeScan(barcode) {
    const clean = barcode.trim().toLowerCase();
    if (!clean) return;

    const items = window.AVAILABLE_ITEMS || [];
    const matched = items.find(it => 
        (it.barcode && it.barcode.toLowerCase() === clean) ||
        (it.code && it.code.toLowerCase() === clean)
    );

    if (matched) {
        // Check if item already exists in table
        const existingRow = Array.from(document.querySelectorAll('#openingStockItemsBody tr')).find(r => {
            const idVal = r.querySelector('.item-id-input')?.value;
            return parseInt(idVal) === parseInt(matched.id);
        });

        if (existingRow) {
            const qtyInput = existingRow.querySelector('.item-add-qty');
            if (qtyInput) {
                qtyInput.value = (parseFloat(qtyInput.value || 0) + 1).toFixed(3);
                calculateOpeningStockTotals();
                qtyInput.focus();
                qtyInput.select();
            }
        } else {
            addOpeningStockRow(matched);
        }
    } else {
        alert(`No product found matching barcode / SKU: "${barcode}". You can click "+ Add Product" to create it.`);
    }
}

/**
 * Real-time calculation:
 * New Stock = Existing Stock + Opening Stock Value
 * Total Value = Opening Stock Value * Rate
 */
function calculateOpeningStockTotals() {
    const rows = document.querySelectorAll('#openingStockItemsBody tr');

    let totalItems = 0;
    let totalCurrentStock = 0;
    let totalAddQty = 0;
    let totalNewStock = 0;
    let totalVal = 0;

    rows.forEach(r => {
        const idInput = r.querySelector('.item-id-input');
        if (!idInput || !idInput.value) return;

        totalItems++;

        const currentStock = parseFloat(r.querySelector('.item-current-stock')?.value || 0);
        const addQty = parseFloat(r.querySelector('.item-add-qty')?.value || 0);
        const rate = parseFloat(r.querySelector('.item-rate')?.value || 0);

        // New Stock = Existing Stock + Opening Stock Value
        const newStock = currentStock + addQty;
        const lineTotal = addQty * rate;

        const newStockEl = r.querySelector('.item-new-stock');
        if (newStockEl) newStockEl.value = newStock.toFixed(3);

        const totalValEl = r.querySelector('.item-total-val');
        if (totalValEl) totalValEl.value = lineTotal.toFixed(2);

        totalCurrentStock += currentStock;
        totalAddQty += addQty;
        totalNewStock += newStock;
        totalVal += lineTotal;
    });

    document.getElementById('displayTotalItems').textContent = totalItems;
    document.getElementById('displayTotalCurrentStock').textContent = totalCurrentStock.toFixed(3);
    document.getElementById('displayTotalAddQty').textContent = totalAddQty.toFixed(3);
    document.getElementById('displayTotalNewStock').textContent = totalNewStock.toFixed(3);
    document.getElementById('displayTotalValue').textContent = totalVal.toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function submitOpeningStockForm() {
    const form = document.getElementById('openingStockForm');
    const rows = document.querySelectorAll('#openingStockItemsBody tr');

    let validCount = 0;
    rows.forEach(r => {
        const idInput = r.querySelector('.item-id-input');
        const qtyInput = r.querySelector('.item-add-qty');
        const qty = parseFloat(qtyInput?.value || 0);

        if (idInput && idInput.value && qty > 0) {
            validCount++;
            r.querySelectorAll('input, select').forEach(el => el.disabled = false);
        } else {
            r.querySelectorAll('input, select').forEach(el => el.disabled = true);
        }
    });

    if (validCount === 0) {
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
        alert('Please select at least one item with a valid opening stock quantity.');
        return;
    }

    if (confirm(`Are you sure you want to update opening stock for ${validCount} item(s)?\nExisting stock quantities will be incremented.`)) {
        form.submit();
    } else {
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
    }
}

function resetOpeningStockForm() {
    if (confirm('Are you sure you want to clear this entry?')) {
        document.getElementById('openingStockItemsBody').innerHTML = '';
        rowCounter = 0;
        updateEmptyMessage();
        calculateOpeningStockTotals();
        addOpeningStockRow();
    }
}

// Global click handler to close open autocomplete dropdowns
document.addEventListener('click', function(e) {
    if (!e.target.closest('.item-cell')) {
        closeAllDropdowns();
    }
});

// Quick Add Product Form via AJAX
const quickProductForm = document.getElementById('quickProductForm');
if (quickProductForm) {
    quickProductForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitQuickProduct');
        const alertBox = document.getElementById('quickProductAlert');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating...';
        alertBox.classList.add('d-none');

        const formData = new FormData(quickProductForm);

        fetch('<?= url('/items/quick-store') ?>', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Create Product';

            if (data.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('quickProductModal'));
                if (modal) modal.hide();
                quickProductForm.reset();

                // Add to AVAILABLE_ITEMS
                const newItem = data.item;
                window.AVAILABLE_ITEMS.unshift(newItem);

                // Add row for this newly created product
                addOpeningStockRow(newItem);
            } else {
                alertBox.textContent = data.message || 'Failed to create product.';
                alertBox.classList.remove('d-none');
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Create Product';
            alertBox.textContent = 'Server error occurred while saving product.';
            alertBox.classList.remove('d-none');
        });
    });
}

// Initialize with one empty row on load
document.addEventListener('DOMContentLoaded', function() {
    addOpeningStockRow();
});
</script>
