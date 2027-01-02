<?php
$isEdit = !empty($isEdit) && !empty($entry);
$companyId = \App\Core\Session::getCompanyId() ?? 0;
$availableUnits = $units ?? (new \App\Models\Unit())->getAvailableUnits($companyId);
$availableGroups = $groups ?? (new \App\Models\ItemGroup())->all([], 'name ASC');
$existingItemsJson = !empty($entry['items']) ? json_encode($entry['items']) : '[]';
$enableBarcode = isset($enableBarcode) ? (bool)$enableBarcode : \App\Services\GlobalSettingsService::isBarcodeEnabled((int)$companyId);
$enableItemPictureAgainstBarcode = isset($enableItemPictureAgainstBarcode)
    ? (bool)$enableItemPictureAgainstBarcode
    : \App\Services\GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
$enableSetSalePrice = isset($enableSetSalePrice)
    ? (bool)$enableSetSalePrice
    : \App\Services\GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId);
$setSalePriceMode = isset($setSalePriceMode)
    ? (string)$setSalePriceMode
    : \App\Services\GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId);
$salePriceInPopup = $enableSetSalePrice && $setSalePriceMode !== \App\Services\GlobalSettingsService::SALE_PRICE_MODE_GRID;
$salePriceInGrid = $enableSetSalePrice && $setSalePriceMode === \App\Services\GlobalSettingsService::SALE_PRICE_MODE_GRID;
$canEditItemPrice = \App\Services\PermissionService::can(null, 'items.edit');
$taxInclusiveActive = false;
$isOpeningStockEntry = true;

$barcodeEffective = ($enableBarcode || $enableItemPictureAgainstBarcode);
$barcodeAllowDuplicate = isset($barcodeAllowDuplicate)
    ? (bool)$barcodeAllowDuplicate
    : ($barcodeEffective ? !empty(\App\Services\BarcodeService::getConfig((int)$companyId)['allow_duplicate']) : false);
if ($barcodeEffective && (!isset($barcodeNextNumber) || !isset($barcodePrefix))) {
    $_osBcCfg = \App\Services\BarcodeService::getConfig((int)$companyId);
    $_osBcPrev = \App\Services\BarcodeService::previewNextBarcode((int)$companyId);
    $barcodeNextNumber = (int)($_osBcPrev['next_number'] ?? $_osBcCfg['next_number'] ?? 1000);
    $barcodeUsePrefix = !empty($_osBcCfg['use_prefix']);
    $barcodePrefix = (string)($_osBcCfg['prefix'] ?? '');
} else {
    $barcodeNextNumber = (int)($barcodeNextNumber ?? 1000);
    $barcodeUsePrefix = !empty($barcodeUsePrefix);
    $barcodePrefix = (string)($barcodePrefix ?? '');
}
$canPrintBarcode = $barcodeEffective && can('barcode.print');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-boxes me-2"></i> <?= $isEdit ? 'Edit Opening Stock: ' . e($entry['entry_number']) : 'New Opening Stock & Inventory Adjustment' ?>
        </h4>
        <span class="text-muted small">Update stock quantities: New Stock = Existing Stock + Opening Stock Value</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/settings/opening-stock') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Opening Stock List
        </a>
        <a href="<?= url('/items') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-box-seam me-1"></i> View Items & Stock
        </a>
    </div>
</div>

<form id="openingStockForm" action="<?= $isEdit ? url('/settings/opening-stock/update/' . $entry['id']) : url('/settings/opening-stock/store') ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Top Card: Entry Meta & Controls (Same style as Purchase Bill) -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Opening Stock Entry #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary font-monospace" 
                           value="<?= e($isEdit ? $entry['entry_number'] : $nextEntryNumber) ?>" readonly>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Entry Date <span class="text-danger">*</span></label>
                    <input type="date" name="entry_date" class="form-control form-control-sm" 
                           value="<?= e($isEdit ? $entry['entry_date'] : date('Y-m-d')) ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Reference / Remarks (Optional)</label>
                    <input type="text" name="notes" class="form-control form-control-sm" 
                           value="<?= e($isEdit ? ($entry['notes'] ?? '') : '') ?>"
                           placeholder="e.g. Initial inventory onboarding / Physical warehouse count">
                </div>
            </div>

            <!-- Quick Barcode & Add Line Bar (Same as Purchase Bill) -->
            <div class="row mt-2 pt-2 border-top g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-warning text-dark fw-bold">
                            <i class="bi bi-upc-scan me-1"></i> Scan Barcode
                        </span>
                        <input type="text" 
                               id="barcodeScannerInput" 
                               data-enter-skip="true"
                               class="form-control" 
                               placeholder="Scan barcode & press Enter..." 
                               onkeydown="if(event.key==='Enter'){event.preventDefault(); handleBarcodeScan(this.value); this.value='';}">
                    </div>
                </div>
                <div class="col-md-7 text-end d-flex justify-content-end gap-2">
                    <?php if ($canPrintBarcode): ?>
                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="openOpeningStockBarcodePrint()" title="Print Barcodes for Opening Stock Items">
                        <i class="bi bi-upc-scan me-1"></i> Print Barcode
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#quickProductModal" title="Quick Add New Product">
                        <i class="bi bi-box-seam me-1"></i> + Add Product
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" data-grid-add-row="true" onclick="addOpeningStockRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Item Line
                    </button>
                    <?php if ($enableItemPictureAgainstBarcode): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="btnOsAddPicture" onclick="openPurchaseUnitPicturesModal()" title="Capture or upload individual photographs against each unit barcode">
                        <i class="bi bi-camera-fill me-1"></i> Add Picture <span id="osPicTotalBadge" class="badge bg-primary text-white ms-1 d-none">0</span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Items Grid Table (Same design as Purchase Bill) -->
    <div class="card-custom mb-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table billing-grid-table table-bordered mb-0">
                    <thead class="table-light">
                        <tr class="align-middle">
                            <th style="width: 45px;" class="text-center">#</th>
                            <th style="min-width: 240px;">Item Description</th>
                            <?php if ($barcodeEffective): ?>
                            <th style="width: 170px;" class="text-center text-primary">Barcode</th>
                            <?php endif; ?>
                            <th style="width: 140px;" class="text-center bg-info-subtle text-info-emphasis">Current Stock</th>
                            <th style="width: 150px;" class="text-center text-primary">Opening Stock (+ Qty)</th>
                            <th style="width: 120px;" class="text-center">Unit</th>
                            <th style="width: 130px;" class="text-end">Cost Rate (₹)</th>
                            <?php if ($salePriceInGrid): ?>
                            <th style="width: 110px;" class="text-end text-success">Markup %</th>
                            <th style="width: 130px;" class="text-end text-success">Sale Price (₹)</th>
                            <?php endif; ?>
                            <th style="width: 140px;" class="text-center bg-success-subtle text-success-emphasis">New Total Stock</th>
                            <th style="width: 140px;" class="text-end">Total Value (₹)</th>
                            <th style="width: 50px;" class="text-center"><i class="bi bi-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody id="openingStockItemsBody">
                        <!-- Dynamically populated rows -->
                    </tbody>
                </table>
            </div>
            <div id="emptyGridMessage" class="text-center py-4 text-muted small">
                <i class="bi bi-inbox fs-3 d-block mb-1 text-secondary"></i>
                No items added yet. Click <strong>"Add Item Line"</strong> or scan a barcode to add items.
            </div>
        </div>
    </div>

    <!-- Bottom Summary (Same design as Purchase Bill) -->
    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card-custom h-100">
                <div class="card-body">
                    <label class="form-label fw-semibold small">Stock Adjustment Notes / Audit Reason</label>
                    <textarea name="notes" data-grid-narration="true" class="form-control" rows="5" placeholder="Reason for opening stock entry (e.g. FY 2026-2027 opening inventory setup, warehouse count matching, or initial master stock upload)..."><?= e($isEdit ? ($entry['notes'] ?? '') : '') ?></textarea>
                    <div class="form-text small text-muted mt-2">
                        <i class="bi bi-info-circle me-1"></i> Saving will automatically update each item's stock (<strong>Existing Stock + Opening Stock Value</strong>) and sync the inventory ledger.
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
                                <td class="text-muted">Total Base / Current Stock:</td>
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
                        <a href="<?= url('/settings/opening-stock') ?>" class="btn btn-outline-secondary">
                            <i class="bi bi-x-circle me-1"></i> Cancel
                        </a>
                        <button type="button" data-enter-save="true" class="btn btn-primary fw-bold px-4 shadow-sm" onclick="submitOpeningStockForm()">
                            <i class="bi bi-check-circle-fill me-1"></i> <?= $isEdit ? 'Update & Re-calculate Stock' : 'Save & Update Stock' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Product Modal (Identical to Purchase Bill modal) -->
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

                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Purchase / Cost Rate (₹)</label>
                            <input type="number" step="0.01" name="purchase_rate" id="quickProductPurchaseRate" class="form-control form-control-sm" placeholder="0.00" value="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Selling Rate (₹)</label>
                            <input type="number" step="0.01" name="selling_rate" id="quickProductSellingRate" class="form-control form-control-sm" placeholder="0.00" value="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">MRP (₹)</label>
                            <input type="number" step="0.01" name="mrp" id="quickProductMrp" class="form-control form-control-sm" placeholder="0.00" value="0.00">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="saveQuickProductBtn" class="btn btn-sm btn-success fw-bold px-3">
                        <i class="bi bi-save me-1"></i> Save & Select Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($salePriceInPopup): ?>
<?php require dirname(__DIR__, 2) . '/partials/update_sale_price_modal.php'; ?>
<?php endif; ?>

<script>
// Catalog items loaded from backend
let catalogItems = <?= json_encode($items ?? []) ?>;
const existingEntryItems = <?= $existingItemsJson ?>;
const OS_ENABLE_BARCODE = <?= $barcodeEffective ? 'true' : 'false' ?>;
const OS_BARCODE_ALLOW_DUPLICATE = <?= $barcodeAllowDuplicate ? 'true' : 'false' ?>;
const OS_ENABLE_ITEM_PIC = <?= $enableItemPictureAgainstBarcode ? 'true' : 'false' ?>;
const OS_ENABLE_SET_SALE_PRICE = <?= $enableSetSalePrice ? 'true' : 'false' ?>;
const OS_SET_SALE_PRICE_MODE = <?= json_encode($setSalePriceMode) ?>;
const OS_SALE_PRICE_IN_POPUP = <?= $salePriceInPopup ? 'true' : 'false' ?>;
const OS_SALE_PRICE_IN_GRID = <?= $salePriceInGrid ? 'true' : 'false' ?>;
const OS_CAN_EDIT_ITEM_PRICE = <?= $canEditItemPrice ? 'true' : 'false' ?>;
window.OS_BARCODE_SEQ_CONFIG = {
    nextNumber: <?= (int)$barcodeNextNumber ?>,
    usePrefix: <?= $barcodeUsePrefix ? 'true' : 'false' ?>,
    prefix: <?= json_encode($barcodePrefix) ?>
};
window.BARCODE_PIC_ADAPTER = {
    rowSelector: '#openingStockItemsBody tr',
    rowIdPrefix: 'stockRow_',
    itemIdSelector: '.row-item-id',
    itemNameSelector: '.row-item-name',
    itemSearchSelector: '.row-item-name',
    qtySelector: '.row-add-qty',
    unitSelector: '.row-unit-label',
    unitIsText: true,
    barcodeSelector: '.row-barcode-input',
    cellSelector: 'td.os-item-cell',
    globalBadgeId: 'osPicTotalBadge',
    voucherLabel: 'Opening Stock Entry',
    getCatalog: () => (Array.isArray(catalogItems) ? catalogItems : []),
    getSeqConfig: () => (window.OS_BARCODE_SEQ_CONFIG || { nextNumber: 1000, usePrefix: false, prefix: '' }),
    setSeqConfig: (cfg) => { window.OS_BARCODE_SEQ_CONFIG = cfg; },
};
let rowIndexCounter = 0;
const openingStockHighlightedIdx = {};
const osRowUnitsState = new Map();

function osFormatSeqBarcode(num) {
    const cfg = window.OS_BARCODE_SEQ_CONFIG || { nextNumber: 1000, usePrefix: false, prefix: '' };
    const pfx = cfg.usePrefix ? String(cfg.prefix || '').trim() : '';
    return pfx + String(Math.max(1, parseInt(num, 10) || 1));
}

function osGetAllUsedBarcodes(excludeRowIdx, excludeUnitIdx) {
    const used = new Set();
    document.querySelectorAll('#openingStockItemsBody tr').forEach(r => {
        const rid = parseInt(String(r.id || '').replace('stockRow_', ''), 10);
        const list = osRowUnitsState.get(rid);
        if (Array.isArray(list) && list.length > 0) {
            list.forEach((u, idx) => {
                if (rid === excludeRowIdx && idx === excludeUnitIdx) return;
                const bc = String(u.barcode || '').trim().toLowerCase();
                if (bc) used.add(bc);
            });
        } else if (rid !== excludeRowIdx) {
            const bc = String(r.querySelector('.row-barcode-input')?.value || '').trim().toLowerCase();
            if (bc) used.add(bc);
        }
    });
    return used;
}

function osAllocateNextUniqueBarcode(excludeRowIdx, excludeUnitIdx) {
    const cfg = window.OS_BARCODE_SEQ_CONFIG || { nextNumber: 1000, usePrefix: false, prefix: '' };
    let num = Math.max(1, parseInt(cfg.nextNumber || 1000, 10) || 1000);
    const used = osGetAllUsedBarcodes(excludeRowIdx, excludeUnitIdx);
    let cand = osFormatSeqBarcode(num);
    let guard = 0;
    while (used.has(cand.toLowerCase()) && guard < 10000) {
        num++;
        cand = osFormatSeqBarcode(num);
        guard++;
    }
    cfg.nextNumber = num + 1;
    window.OS_BARCODE_SEQ_CONFIG = cfg;
    return cand;
}

function osEnsureRowBarcodes(rowIndex, preloadedUnits) {
    if (!OS_ENABLE_BARCODE) return [];
    const row = document.getElementById('stockRow_' + rowIndex);
    if (!row) return [];
    const itemId = parseInt(row.querySelector('.row-item-id')?.value || '0', 10);
    if (!itemId) {
        osRowUnitsState.delete(rowIndex);
        const badge = row.querySelector('.row-bc-count-badge');
        if (badge) badge.classList.add('d-none');
        return [];
    }

    let units = osRowUnitsState.get(rowIndex);
    if (!Array.isArray(units)) {
        units = [];
    }
    if (Array.isArray(preloadedUnits) && preloadedUnits.length > 0 && units.length === 0) {
        preloadedUnits.forEach((pu, idx) => {
            const bc = String(pu.barcode || '').trim();
            units.push({
                unit_seq: idx + 1,
                barcode: bc || osAllocateNextUniqueBarcode(rowIndex, idx),
                is_saved: true
            });
        });
    }

    const rawQty = parseFloat(row.querySelector('.row-add-qty')?.value || '0') || 0;
    const desired = OS_BARCODE_ALLOW_DUPLICATE
        ? (rawQty > 0 ? Math.max(1, Math.min(200, Math.ceil(rawQty))) : 0)
        : (rawQty > 0 ? 1 : 0);

    if (units.length === 0 && desired > 0) {
        const usedOther = osGetAllUsedBarcodes(rowIndex, 0);
        const rawBc = String(row.querySelector('.row-barcode-input')?.value || '').trim();
        let firstBc = (rawBc && !usedOther.has(rawBc.toLowerCase())) ? rawBc : '';
        if (!firstBc && !OS_BARCODE_ALLOW_DUPLICATE) {
            const cat = catalogItems.find(it => parseInt(it.id, 10) === itemId);
            const masterBc = String(cat?.barcode || '').trim();
            if (masterBc && !usedOther.has(masterBc.toLowerCase())) {
                firstBc = masterBc;
            }
        }
        if (!firstBc) {
            firstBc = osAllocateNextUniqueBarcode(rowIndex, 0);
        }
        units.push({ unit_seq: 1, barcode: firstBc, is_saved: false });
    }

    while (units.length < desired) {
        const nextIdx = units.length;
        units.push({
            unit_seq: nextIdx + 1,
            barcode: osAllocateNextUniqueBarcode(rowIndex, nextIdx),
            is_saved: false
        });
    }
    if (units.length > desired) {
        units = units.slice(0, desired);
    }
    units.forEach((u, i) => { u.unit_seq = i + 1; });
    osRowUnitsState.set(rowIndex, units);

    const bcInp = row.querySelector('.row-barcode-input');
    if (bcInp && units[0]) {
        bcInp.value = units[0].barcode;
    }
    const jsonInp = row.querySelector('.row-unit-barcodes-json');
    if (jsonInp) {
        jsonInp.value = JSON.stringify(units.map(u => ({ unit_seq: u.unit_seq, barcode: u.barcode })));
    }
    const badge = row.querySelector('.row-bc-count-badge');
    if (badge) {
        if (OS_BARCODE_ALLOW_DUPLICATE && units.length > 1) {
            badge.textContent = `${units.length} unique (${units[0].barcode} … ${units[units.length - 1].barcode})`;
            badge.classList.remove('d-none');
        } else if (units.length === 1) {
            badge.textContent = OS_BARCODE_ALLOW_DUPLICATE ? '1 unique' : '1 batch barcode';
            badge.classList.remove('d-none');
        } else {
            badge.classList.add('d-none');
        }
    }
    return units;
}

function onOpeningStockBarcodeManualInput(inputEl, rowIndex) {
    const val = String(inputEl?.value || '').trim();
    const units = osRowUnitsState.get(rowIndex);
    if (Array.isArray(units) && units.length > 0 && val) {
        units[0].barcode = val;
        const row = document.getElementById('stockRow_' + rowIndex);
        const jsonInp = row ? row.querySelector('.row-unit-barcodes-json') : null;
        if (jsonInp) jsonInp.value = JSON.stringify(units.map(u => ({ unit_seq: u.unit_seq, barcode: u.barcode })));
    }
}

document.addEventListener('DOMContentLoaded', function() {
    if (existingEntryItems && existingEntryItems.length > 0) {
        existingEntryItems.forEach(item => {
            // In edit mode, previous_stock represents the stock before this entry
            const prevStock = parseFloat(item.previous_stock || 0);
            const qty = parseFloat(item.quantity || 0);
            const rate = parseFloat(item.rate || 0);

            addOpeningStockRow({
                openingStockItemId: item.id || '',
                itemId: item.item_id,
                name: item.item_name || 'Selected Item',
                code: item.item_code || '',
                barcode: item.barcode || item.item_barcode || '',
                unitBarcodes: Array.isArray(item.unit_barcodes) ? item.unit_barcodes : null,
                currentStock: prevStock,
                addQty: qty,
                unit: item.unit_name || 'PCS',
                rate: rate,
                sellingRate: parseFloat(item.selling_rate || item.item_selling_rate || 0) || 0
            });
        });
    } else {
        // Add 1 blank row for convenience
        addOpeningStockRow();
    }

    const quickProdModalEl = document.getElementById('quickProductModal');
    if (quickProdModalEl) {
        quickProdModalEl.addEventListener('shown.bs.modal', function() {
            this.dataset.quickOpening = '';
            const nameInput = document.getElementById('quickProductName');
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
        quickProdModalEl.addEventListener('hidden.bs.modal', function() {
            const targetRowIdx = parseInt(this.dataset.targetRowIndex || '0', 10);
            const justCreatedIdx = parseInt(this.dataset.justCreatedRowIndex || '0', 10);
            this.dataset.quickOpening = '';
            this.dataset.pendingPrefill = '';
            this.dataset.targetRowIndex = '';
            this.dataset.justCreatedRowIndex = '';
            if (justCreatedIdx > 0) {
                const qtyEl = document.querySelector(`#stockRow_${justCreatedIdx} .row-add-qty`);
                if (qtyEl) {
                    qtyEl.focus();
                    try { qtyEl.select(); } catch (err) {}
                }
            } else if (targetRowIdx > 0) {
                const row = document.getElementById(`stockRow_${targetRowIdx}`);
                const idEl = row ? row.querySelector('.row-item-id') : null;
                const nameEl = row ? row.querySelector('.row-item-name') : null;
                if (nameEl && (!idEl || !idEl.value)) {
                    nameEl.focus();
                }
            }
        });
    }

    // Quick product form submission
    document.getElementById('quickProductForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        if (this.dataset.submitting === '1') return;
        this.dataset.submitting = '1';
        const alertBox = document.getElementById('quickProductAlert');
        const submitBtn = document.getElementById('saveQuickProductBtn');
        const originalBtnHtml = submitBtn.innerHTML;
        alertBox.classList.add('d-none');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

        try {
            const formData = new FormData(this);
            const response = await fetch('<?= url('/items/quick-store') ?>', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            const data = await response.json();
            const created = data && (data.data || data.item);

            if (response.ok && data && data.success && created) {
                const newItem = {
                    id: created.id,
                    name: created.name,
                    code: created.code || '',
                    barcode: created.barcode || '',
                    purchase_rate: parseFloat(created.purchase_rate || 0),
                    unit_name: created.unit_name || 'PCS',
                    current_stock: parseFloat(created.current_stock || 0)
                };
                catalogItems.unshift(newItem);

                // Prefer the exact row that triggered Enter-to-Create; else reuse first blank row
                let filledExistingRow = false;
                let selectedRowNum = 0;
                const modalElForTarget = document.getElementById('quickProductModal');
                const requestedRowIdx = modalElForTarget ? parseInt(modalElForTarget.dataset.targetRowIndex || '0', 10) : 0;
                if (requestedRowIdx > 0 && document.getElementById('stockRow_' + requestedRowIdx)) {
                    selectRowItem(requestedRowIdx, newItem.id);
                    selectedRowNum = requestedRowIdx;
                    filledExistingRow = true;
                } else {
                    const rows = document.querySelectorAll('#openingStockItemsBody tr');
                    for (let i = 0; i < rows.length; i++) {
                        const idInput = rows[i].querySelector('.row-item-id');
                        if (idInput && !idInput.value) {
                            const rowNum = parseInt(rows[i].id.replace('stockRow_', ''), 10);
                            if (!isNaN(rowNum)) {
                                selectRowItem(rowNum, newItem.id);
                                selectedRowNum = rowNum;
                                filledExistingRow = true;
                                break;
                            }
                        }
                    }
                }

                if (!filledExistingRow) {
                    addOpeningStockRow({
                        itemId: newItem.id,
                        name: newItem.name,
                        code: newItem.code,
                        barcode: newItem.barcode,
                        currentStock: newItem.current_stock,
                        addQty: 1,
                        unit: newItem.unit_name,
                        rate: newItem.purchase_rate
                    });
                    selectedRowNum = rowIndexCounter;
                }

                // Reset and close modal
                this.reset();
                const modalEl = document.getElementById('quickProductModal');
                if (modalEl) {
                    modalEl.dataset.justCreatedRowIndex = String(selectedRowNum);
                    modalEl.dataset.pendingPrefill = '';
                }
                const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
                modalInstance.hide();

                if (typeof showToast === 'function') {
                    showToast(data.message || ('Product [' + newItem.name + '] added and selected.'), 'success');
                }
            } else {
                alertBox.textContent = (data && data.message) ? data.message : 'Failed to save product.';
                alertBox.classList.remove('d-none');
            }
        } catch (err) {
            alertBox.textContent = 'Server communication error.';
            alertBox.classList.remove('d-none');
        } finally {
            this.dataset.submitting = '';
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
        }
    });
});

function addOpeningStockRow(presetData = null) {
    const tbody = document.getElementById('openingStockItemsBody');
    document.getElementById('emptyGridMessage').style.display = 'none';

    rowIndexCounter++;
    const rowId = 'stockRow_' + rowIndexCounter;

    const tr = document.createElement('tr');
    tr.id = rowId;
    tr.className = 'align-middle';

    const osItemId = presetData ? (presetData.openingStockItemId || '') : '';
    const itemId = presetData ? presetData.itemId : '';
    const itemName = presetData ? presetData.name : '';
    const itemCode = presetData ? presetData.code : '';
    const itemBarcode = presetData ? (presetData.barcode || '') : '';
    const currentStock = presetData ? parseFloat(presetData.currentStock || 0) : 0.000;
    const addQty = presetData ? parseFloat(presetData.addQty || 0) : '';
    const unit = presetData ? presetData.unit : 'PCS';
    const rate = presetData ? parseFloat(presetData.rate || 0) : '0.00';
    const newStock = presetData ? (currentStock + (parseFloat(addQty) || 0)) : currentStock;
    const lineTotal = presetData ? ((parseFloat(addQty) || 0) * (parseFloat(rate) || 0)).toFixed(2) : '0.00';

    const osSellingRate = presetData ? (parseFloat(presetData.sellingRate || 0) || 0) : 0;
    const osMarkupPct = (parseFloat(rate) > 0 && osSellingRate > 0)
        ? (((osSellingRate - parseFloat(rate)) / parseFloat(rate)) * 100).toFixed(2)
        : '0.00';

    tr.innerHTML = `
        <td class="text-center fw-bold text-muted row-index">${tbody.children.length + 1}</td>
        
        <td class="os-item-cell">
            <div class="position-relative">
                <input type="hidden" name="items[${rowIndexCounter}][opening_stock_item_id]" class="row-os-item-id" value="${osItemId}">
                <input type="hidden" name="items[${rowIndexCounter}][item_id]" class="row-item-id" value="${itemId}">
                ${OS_ENABLE_BARCODE ? `<input type="hidden" name="items[${rowIndexCounter}][unit_barcodes_json]" class="item-unit-barcodes-json row-unit-barcodes-json" value="[]">` : ''}
                ${OS_ENABLE_ITEM_PIC ? `<input type="hidden" name="items[${rowIndexCounter}][unit_pictures_json]" class="item-unit-pictures-json" value="{}">` : ''}
                <div class="input-group input-group-sm">
                    <input type="text" 
                           class="form-control row-item-name" 
                           placeholder="Type to search name, code, barcode..." 
                           value="${itemName ? itemName + (itemCode ? ' [' + itemCode + ']' : '') : ''}" 
                           autocomplete="off"
                           oninput="handleItemSearch(this, ${rowIndexCounter})"
                           onfocus="handleItemSearch(this, ${rowIndexCounter})"
                           onkeydown="navigateOpeningStockDropdown(event, ${rowIndexCounter})">
                    ${OS_SALE_PRICE_IN_POPUP ? `
                    <button type="button" class="btn btn-outline-success btn-set-sale-price p-0 px-2 ${itemId ? '' : 'd-none'}" onclick="openOsSalePriceModalForRow(${rowIndexCounter})" title="Set / Update Sale Price">
                        <i class="bi bi-tag-fill"></i>
                    </button>` : ''}
                    ${OS_ENABLE_ITEM_PIC ? `
                    <button type="button" class="btn btn-outline-primary btn-row-add-picture p-0 px-2 ${itemId ? '' : 'd-none'}" onclick="openPurchaseUnitPicturesModal(${rowIndexCounter})" title="Add / Manage Barcode-wise Item Pictures">
                        <i class="bi bi-camera-fill"></i> <span class="row-pic-count small fw-semibold">0/1</span>
                    </button>` : ''}
                    ${itemId ? `<button type="button" class="btn btn-outline-secondary" onclick="clearRowItem(${rowIndexCounter})" title="Change Item"><i class="bi bi-x"></i></button>` : ''}
                </div>
                <div class="dropdown-menu w-100 shadow item-autocomplete-dropdown p-0" id="dropdown_${rowIndexCounter}" style="max-height: 250px; overflow-y: auto;"></div>
            </div>
            ${itemCode ? `<div class="small text-muted mt-1 font-monospace">Code: ${itemCode}</div>` : ''}
        </td>

        ${OS_ENABLE_BARCODE ? `
        <td class="text-center">
            <input type="text"
                   name="items[${rowIndexCounter}][barcode]"
                   class="form-control form-control-sm text-center font-monospace fw-semibold text-primary row-barcode-input"
                   value="${escapeHtml(itemBarcode)}"
                   placeholder="Auto"
                   data-enter-skip="true"
                   oninput="onOpeningStockBarcodeManualInput(this, ${rowIndexCounter})">
            <div class="small text-muted row-bc-count-badge d-none" style="font-size:0.68rem;"></div>
        </td>` : ''}

        <!-- Current Stock (Read Only) -->
        <td class="text-center bg-info-subtle">
            <input type="text" 
                   class="form-control form-control-sm text-center fw-bold bg-white text-info-emphasis border-info-subtle row-current-stock" 
                   value="${currentStock.toFixed(3)}" 
                   readonly>
        </td>

        <!-- Opening Stock (+ Qty) -->
        <td>
            <input type="number" 
                   step="0.001" 
                   name="items[${rowIndexCounter}][quantity]" 
                   class="form-control form-control-sm text-center fw-bold text-primary border-primary row-add-qty" 
                   value="${addQty}" 
                   placeholder="0.000"
                   oninput="recalcRow(${rowIndexCounter})"
                   required>
        </td>

        <!-- Unit -->
        <td class="text-center">
            <span class="badge bg-light text-dark border px-2 py-1 row-unit-label">${unit}</span>
        </td>

        <!-- Cost Rate (₹) -->
        <td>
            <input type="number" 
                   step="0.01" 
                   name="items[${rowIndexCounter}][rate]" 
                   class="form-control form-control-sm text-end row-rate" 
                   value="${rate}" 
                   placeholder="0.00"
                   oninput="recalcRow(${rowIndexCounter})">
        </td>
        ${OS_SALE_PRICE_IN_GRID ? `
        <td>
            <div class="input-group input-group-sm">
                <input type="number" name="items[${rowIndexCounter}][sale_markup_percent]" class="form-control text-end row-sale-pct" step="0.01" value="${osMarkupPct}" oninput="onOsRowSaleMarkupInput(${rowIndexCounter})" ${OS_CAN_EDIT_ITEM_PRICE ? '' : 'readonly title="Requires items.edit permission"'}>
                <span class="input-group-text">%</span>
            </div>
            <input type="hidden" name="items[${rowIndexCounter}][sale_price_mode]" class="row-sale-price-mode" value="manual">
            <input type="hidden" name="items[${rowIndexCounter}][sale_price_modified]" class="row-sale-price-modified" value="0">
        </td>
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text text-success fw-semibold">₹</span>
                <input type="number" name="items[${rowIndexCounter}][sale_price]" class="form-control text-end fw-bold text-success row-sale-price" step="0.01" min="0" value="${osSellingRate.toFixed(2)}" oninput="onOsRowSalePriceInput(${rowIndexCounter})" ${OS_CAN_EDIT_ITEM_PRICE ? '' : 'readonly title="Requires items.edit permission"'}>
            </div>
        </td>` : ''}

        <!-- New Total Stock (Read Only, Green Highlight) -->
        <td class="text-center bg-success-subtle">
            <input type="text" 
                   class="form-control form-control-sm text-center fw-bold bg-white text-success border-success-subtle row-new-stock" 
                   value="${newStock.toFixed(3)}" 
                   readonly>
        </td>

        <!-- Total Value (Read Only) -->
        <td class="text-end">
            <input type="text" 
                   class="form-control form-control-sm text-end fw-bold bg-light row-line-total" 
                   value="${lineTotal}" 
                   readonly>
        </td>

        <!-- Remove -->
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger border-0 p-1" onclick="removeStockRow('${rowId}')" title="Remove line">
                <i class="bi bi-trash fs-6"></i>
            </button>
        </td>
    `;

    tbody.appendChild(tr);
    if (OS_ENABLE_BARCODE && itemId) {
        osEnsureRowBarcodes(rowIndexCounter, (presetData && Array.isArray(presetData.unitBarcodes)) ? presetData.unitBarcodes : null);
    }
    if (OS_ENABLE_ITEM_PIC && itemId && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowIndexCounter, (presetData && Array.isArray(presetData.unitBarcodes)) ? presetData.unitBarcodes : null);
    }
    recalcAllTotals();

    // Auto focus on name input if it's a freshly added blank row
    if (!presetData) {
        tr.querySelector('.row-item-name').focus();
    }
}

function removeStockRow(rowId) {
    const row = document.getElementById(rowId);
    if (row) {
        const ridNum = parseInt(String(rowId).replace('stockRow_', ''), 10);
        if (!isNaN(ridNum)) {
            osRowUnitsState.delete(ridNum);
            if (OS_ENABLE_ITEM_PIC && typeof window.onPurchaseRowRemoved === 'function') {
                window.onPurchaseRowRemoved(ridNum);
            }
        }
        row.remove();
        renumberRows();
        recalcAllTotals();
    }
}

function renumberRows() {
    const tbody = document.getElementById('openingStockItemsBody');
    const rows = tbody.querySelectorAll('tr');
    if (rows.length === 0) {
        document.getElementById('emptyGridMessage').style.display = 'block';
    } else {
        document.getElementById('emptyGridMessage').style.display = 'none';
        rows.forEach((r, idx) => {
            r.querySelector('.row-index').textContent = idx + 1;
        });
    }
}

function handleItemSearch(input, rowIndex) {
    const dropdown = document.getElementById('dropdown_' + rowIndex);
    const row = dropdown ? dropdown.closest('tr') : null;
    const idInput = row ? row.querySelector('.row-item-id') : null;
    if (idInput && idInput.value && input.value.trim() === '') {
        idInput.value = '';
    }
    const rawTrimmed = input.value.trim();
    const query = rawTrimmed.toLowerCase();
    openingStockHighlightedIdx[rowIndex] = -1;
    const hasExact = rawTrimmed ? catalogItems.some(it =>
        (it.name && it.name.trim().toLowerCase() === query) ||
        (it.code && it.code.trim().toLowerCase() === query) ||
        (it.barcode && it.barcode.trim().toLowerCase() === query)
    ) : false;

    const matches = catalogItems.filter(item => {
        const nameMatch = (item.name || '').toLowerCase().includes(query);
        const codeMatch = (item.code || '').toLowerCase().includes(query);
        const barMatch = (item.barcode || '').toLowerCase().includes(query);
        return nameMatch || codeMatch || barMatch;
    }).slice(0, 15);

    if (matches.length === 0) {
        dropdown.innerHTML = `
            <div class="p-3 text-muted small text-center">
                <div class="mb-2">No matching product found for <strong>"${escapeHtml(rawTrimmed)}"</strong></div>
                <button type="button" class="btn btn-sm btn-outline-success fw-semibold os-quick-create-btn">
                    <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(rawTrimmed)}" as New Product <kbd class="ms-1 bg-success text-white">Enter</kbd>
                </button>
            </div>
        `;
        dropdown.querySelector('.os-quick-create-btn')?.addEventListener('mousedown', function(e) {
            e.preventDefault();
            dropdown.classList.remove('show');
            openQuickModalWithName(rawTrimmed, rowIndex);
        });
        dropdown.classList.add('show');
        return;
    }

    let html = '';
    matches.forEach((item, idx) => {
        const currentStock = parseFloat(item.current_stock || 0);
        html += `
            <a href="javascript:void(0)" class="dropdown-item py-2 px-3 border-bottom" data-item-id="${item.id}" data-idx="${idx}" onmousedown="event.preventDefault(); selectRowItem(${rowIndex}, ${item.id})">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <strong class="text-dark">${escapeHtml(item.name)}</strong>
                        <div class="small text-muted font-monospace">${item.code ? 'Code: ' + escapeHtml(item.code) : ''} ${item.barcode ? '| Barcode: ' + escapeHtml(item.barcode) : ''}</div>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-info-subtle text-info-emphasis">In Hand: ${currentStock.toFixed(3)} ${item.unit_name || 'PCS'}</span>
                        <div class="small text-muted">Cost: ₹${parseFloat(item.purchase_rate || 0).toFixed(2)}</div>
                    </div>
                </div>
            </a>
        `;
    });

    if (rawTrimmed && !hasExact && (!idInput || !idInput.value)) {
        html += `
            <div class="border-top bg-light px-3 py-2 d-flex justify-content-between align-items-center small os-quick-create-btn" style="cursor:pointer;">
                <span class="text-success fw-semibold"><i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(rawTrimmed)}" as New Product</span>
                <span class="badge bg-success-subtle text-success">Press Enter</span>
            </div>
        `;
    }

    dropdown.innerHTML = html;
    dropdown.classList.add('show');

    dropdown.querySelector('.os-quick-create-btn')?.addEventListener('mousedown', function(e) {
        e.preventDefault();
        dropdown.classList.remove('show');
        openQuickModalWithName(rawTrimmed, rowIndex);
    });
}

function navigateOpeningStockDropdown(event, rowIndex) {
    const dropdown = document.getElementById('dropdown_' + rowIndex);
    const row = dropdown ? dropdown.closest('tr') : event.target.closest('tr');
    const nameInput = row ? row.querySelector('.row-item-name') : event.target;
    const idInput = row ? row.querySelector('.row-item-id') : null;
    const isDropdownOpen = !!(dropdown && dropdown.classList.contains('show'));
    const options = isDropdownOpen ? dropdown.querySelectorAll('.dropdown-item[data-item-id]') : [];
    let idx = openingStockHighlightedIdx[rowIndex] ?? -1;

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (!isDropdownOpen) {
            handleItemSearch(nameInput, rowIndex);
            const freshOpts = dropdown.querySelectorAll('.dropdown-item[data-item-id]');
            if (freshOpts.length) {
                openingStockHighlightedIdx[rowIndex] = 0;
                freshOpts[0].classList.add('active');
                try { freshOpts[0].scrollIntoView({ block: 'nearest' }); } catch (err) {}
            }
            return;
        }
        if (options.length) {
            idx = Math.min(idx + 1, options.length - 1);
            openingStockHighlightedIdx[rowIndex] = idx;
            options.forEach((el, i) => {
                el.classList.toggle('active', i === idx);
                if (i === idx) { try { el.scrollIntoView({ block: 'nearest' }); } catch (err) {} }
            });
        }
        return;
    }

    if (event.key === 'ArrowUp') {
        if (!isDropdownOpen || !options.length) return;
        event.preventDefault();
        idx = Math.max(idx - 1, 0);
        openingStockHighlightedIdx[rowIndex] = idx;
        options.forEach((el, i) => {
            el.classList.toggle('active', i === idx);
            if (i === idx) { try { el.scrollIntoView({ block: 'nearest' }); } catch (err) {} }
        });
        return;
    }

    if (event.key === 'Escape') {
        if (dropdown) {
            dropdown.classList.remove('show');
        }
        openingStockHighlightedIdx[rowIndex] = -1;
        return;
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        event.stopPropagation();

        // 1. Highlighted autocomplete option -> select it
        if (isDropdownOpen && idx >= 0 && options[idx]) {
            const itemId = parseInt(options[idx].getAttribute('data-item-id'), 10);
            selectRowItem(rowIndex, itemId);
            return;
        }

        const rawQuery = String(nameInput?.value || '').trim();
        const hasSelectedId = !!(idInput && String(idInput.value || '').trim());

        // 2. Empty Item Description -> close dropdown & jump directly to Narration textarea
        if (!hasSelectedId && !rawQuery) {
            if (dropdown) dropdown.classList.remove('show');
            openingStockHighlightedIdx[rowIndex] = -1;
            if (typeof window.focusGridNarration === 'function') {
                window.focusGridNarration(nameInput);
            }
            return;
        }

        // 3. Item already selected -> close dropdown & move to next editable field (Qty)
        if (hasSelectedId) {
            if (dropdown) dropdown.classList.remove('show');
            openingStockHighlightedIdx[rowIndex] = -1;
            if (typeof window.focusNextFormField === 'function') {
                window.focusNextFormField(nameInput);
            }
            return;
        }

        // 4. Exact match by name/code/barcode -> select existing item (avoids duplicates)
        const qLower = rawQuery.toLowerCase();
        const exact = catalogItems.find(it =>
            (it.name && it.name.trim().toLowerCase() === qLower) ||
            (it.code && it.code.trim().toLowerCase() === qLower) ||
            (it.barcode && it.barcode.trim().toLowerCase() === qLower)
        );
        if (exact) {
            selectRowItem(rowIndex, exact.id);
            return;
        }

        // 5. No exact match -> open Add New Product modal prefilled with typed name
        if (dropdown) dropdown.classList.remove('show');
        openingStockHighlightedIdx[rowIndex] = -1;
        openQuickModalWithName(rawQuery, rowIndex);
    }
}

function selectRowItem(rowIndex, itemId) {
    const item = catalogItems.find(i => i.id == itemId);
    if (!item) return;

    const row = document.getElementById('dropdown_' + rowIndex).closest('tr');
    row.querySelector('.row-item-id').value = item.id;
    row.querySelector('.row-item-name').value = item.name + (item.code ? ' [' + item.code + ']' : '');
    
    const stockVal = parseFloat(item.current_stock || 0);
    row.querySelector('.row-current-stock').value = stockVal.toFixed(3);
    row.querySelector('.row-unit-label').textContent = item.unit_name || 'PCS';
    
    const rateInput = row.querySelector('.row-rate');
    if (!rateInput.value || parseFloat(rateInput.value) === 0) {
        rateInput.value = parseFloat(item.purchase_rate || 0).toFixed(2);
    }

    const qtyInput = row.querySelector('.row-add-qty');
    if (!qtyInput.value || parseFloat(qtyInput.value) === 0) {
        qtyInput.value = 1;
    }

    // Hide dropdown
    const dropdown = document.getElementById('dropdown_' + rowIndex);
    dropdown.classList.remove('show');
    dropdown.innerHTML = '';

    // Reset previous row barcode state before allocating fresh unique barcode(s) for this line
    if (OS_ENABLE_BARCODE) {
        osRowUnitsState.delete(rowIndex);
        const bcInp = row.querySelector('.row-barcode-input');
        if (bcInp) bcInp.value = '';
    }
    if (OS_SALE_PRICE_IN_GRID) {
        const spInp = row.querySelector('.row-sale-price');
        const pctInp = row.querySelector('.row-sale-pct');
        const modeInp = row.querySelector('.row-sale-price-mode');
        const modInp = row.querySelector('.row-sale-price-modified');
        const curSale = parseFloat(item.selling_rate || 0) || 0;
        const costVal = parseFloat(rateInput.value || item.purchase_rate || 0) || 0;
        if (spInp) spInp.value = (curSale > 0 ? curSale : costVal).toFixed(2);
        if (pctInp) pctInp.value = (costVal > 0 && curSale > 0 ? (((curSale - costVal) / costVal) * 100) : 0).toFixed(2);
        if (modeInp) modeInp.value = 'manual';
        if (modInp) modInp.value = '0';
        row.dataset.salePriceSource = 'manual';
    }
    const spBtn = row.querySelector('.btn-set-sale-price');
    if (spBtn) spBtn.classList.remove('d-none');
    recalcRow(rowIndex);
    if (OS_ENABLE_ITEM_PIC && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowIndex);
    }
    qtyInput.focus();
    qtyInput.select();
}

function clearRowItem(rowIndex) {
    const row = document.getElementById('dropdown_' + rowIndex).closest('tr');
    row.querySelector('.row-item-id').value = '';
    const osIdEl = row.querySelector('.row-os-item-id');
    if (osIdEl) osIdEl.value = '';
    const nameInput = row.querySelector('.row-item-name');
    nameInput.value = '';
    if (OS_ENABLE_BARCODE) {
        osRowUnitsState.delete(rowIndex);
        const bcInp = row.querySelector('.row-barcode-input');
        if (bcInp) bcInp.value = '';
        const jsonInp = row.querySelector('.row-unit-barcodes-json');
        if (jsonInp) jsonInp.value = '[]';
        const badge = row.querySelector('.row-bc-count-badge');
        if (badge) badge.classList.add('d-none');
    }
    if (OS_ENABLE_ITEM_PIC && typeof window.onPurchaseRowRemoved === 'function') {
        window.onPurchaseRowRemoved(rowIndex);
    }
    const spBtn = row.querySelector('.btn-set-sale-price');
    if (spBtn) spBtn.classList.add('d-none');
    if (OS_SALE_PRICE_IN_GRID) {
        const spInp = row.querySelector('.row-sale-price');
        const pctInp = row.querySelector('.row-sale-pct');
        const modeInp = row.querySelector('.row-sale-price-mode');
        const modInp = row.querySelector('.row-sale-price-modified');
        if (spInp) { spInp.value = '0.00'; spInp.classList.remove('border-warning', 'bg-warning-subtle'); }
        if (pctInp) { pctInp.value = '0.00'; pctInp.classList.remove('border-warning', 'bg-warning-subtle'); }
        if (modeInp) modeInp.value = 'manual';
        if (modInp) modInp.value = '0';
    }
    row.querySelector('.row-current-stock').value = '0.000';
    row.querySelector('.row-add-qty').value = '';
    row.querySelector('.row-new-stock').value = '0.000';
    row.querySelector('.row-line-total').value = '0.00';
    nameInput.focus();
    recalcAllTotals();
}

function recalcRow(rowIndex) {
    const dropdown = document.getElementById('dropdown_' + rowIndex);
    if (!dropdown) return;
    const row = dropdown.closest('tr');

    const currentStock = parseFloat(row.querySelector('.row-current-stock').value) || 0;
    const addQty = parseFloat(row.querySelector('.row-add-qty').value) || 0;
    const rate = parseFloat(row.querySelector('.row-rate').value) || 0;

    const newStock = currentStock + addQty;
    const lineTotal = addQty * rate;

    row.querySelector('.row-new-stock').value = newStock.toFixed(3);
    row.querySelector('.row-line-total').value = lineTotal.toFixed(2);

    if (OS_ENABLE_BARCODE) {
        osEnsureRowBarcodes(rowIndex);
    }
    if (OS_ENABLE_ITEM_PIC && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowIndex);
    }
    if (OS_SALE_PRICE_IN_GRID) {
        syncOsGridSalePrice(row, rate);
    }

    recalcAllTotals();
}

function recalcAllTotals() {
    const tbody = document.getElementById('openingStockItemsBody');
    const rows = tbody.querySelectorAll('tr');

    let totalItems = 0;
    let totalCurrentStock = 0;
    let totalAddQty = 0;
    let totalNewStock = 0;
    let totalValue = 0;

    rows.forEach(r => {
        const itemId = r.querySelector('.row-item-id').value;
        const currentStock = parseFloat(r.querySelector('.row-current-stock').value) || 0;
        const addQty = parseFloat(r.querySelector('.row-add-qty').value) || 0;
        const lineTotal = parseFloat(r.querySelector('.row-line-total').value) || 0;

        if (itemId && addQty > 0) {
            totalItems++;
            totalCurrentStock += currentStock;
            totalAddQty += addQty;
            totalNewStock += (currentStock + addQty);
            totalValue += lineTotal;
        }
    });

    document.getElementById('displayTotalItems').textContent = totalItems;
    document.getElementById('displayTotalCurrentStock').textContent = totalCurrentStock.toFixed(3);
    document.getElementById('displayTotalAddQty').textContent = totalAddQty.toFixed(3);
    document.getElementById('displayTotalNewStock').textContent = totalNewStock.toFixed(3);
    document.getElementById('displayTotalValue').textContent = totalValue.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function handleBarcodeScan(barcode) {
    barcode = barcode.trim();
    if (!barcode) return;

    const item = catalogItems.find(i => (i.barcode || '').toLowerCase() === barcode.toLowerCase());
    if (item) {
        // When unique unit-level barcodes are enabled, always add a fresh line instead of merging
        const tbody = document.getElementById('openingStockItemsBody');
        const existingRow = (!OS_BARCODE_ALLOW_DUPLICATE && tbody)
            ? Array.from(tbody.querySelectorAll('tr')).find(r => r.querySelector('.row-item-id').value == item.id)
            : null;

        if (existingRow) {
            const qtyInput = existingRow.querySelector('.row-add-qty');
            qtyInput.value = (parseFloat(qtyInput.value || 0) + 1).toFixed(3);
            const dropdownId = existingRow.querySelector('.item-autocomplete-dropdown').id.replace('dropdown_', '');
            recalcRow(parseInt(dropdownId));
        } else {
            addOpeningStockRow({
                itemId: item.id,
                name: item.name,
                code: item.code,
                barcode: OS_BARCODE_ALLOW_DUPLICATE ? '' : item.barcode,
                currentStock: parseFloat(item.current_stock || 0),
                addQty: 1,
                unit: item.unit_name || 'PCS',
                rate: parseFloat(item.purchase_rate || 0)
            });
        }
    } else {
        alert('Product with barcode "' + barcode + '" not found. Please click "+ Add Product" to register it.');
    }
}

function openQuickModalWithName(name, rowIndex = 0) {
    const trimmed = String(name || '').trim();
    const modalEl = document.getElementById('quickProductModal');
    if (!modalEl) return;
    if (modalEl.classList.contains('show') || modalEl.dataset.quickOpening === '1') return;

    modalEl.dataset.quickOpening = '1';
    modalEl.dataset.pendingPrefill = trimmed;
    modalEl.dataset.targetRowIndex = rowIndex ? String(rowIndex) : '';
    modalEl.dataset.justCreatedRowIndex = '';

    const formEl = document.getElementById('quickProductForm');
    if (formEl) formEl.reset();
    const alertEl = document.getElementById('quickProductAlert');
    if (alertEl) {
        alertEl.classList.add('d-none');
        alertEl.textContent = '';
    }
    const nameInput = document.getElementById('quickProductName');
    if (nameInput) nameInput.value = trimmed;

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function submitOpeningStockForm() {
    if (OS_ENABLE_ITEM_PIC && typeof window.syncPurchaseUnitPictureInputs === 'function') {
        window.syncPurchaseUnitPictureInputs();
    }
    const tbody = document.getElementById('openingStockItemsBody');
    const rows = tbody.querySelectorAll('tr');

    let validCount = 0;
    rows.forEach(r => {
        const itemId = r.querySelector('.row-item-id').value;
        const qty = parseFloat(r.querySelector('.row-add-qty').value) || 0;
        if (itemId && qty > 0) {
            validCount++;
            if (OS_ENABLE_BARCODE && !OS_ENABLE_ITEM_PIC) {
                const ridNum = parseInt(String(r.id || '').replace('stockRow_', ''), 10);
                if (!isNaN(ridNum)) osEnsureRowBarcodes(ridNum);
            }
        }
    });

    if (validCount === 0) {
        alert('Please add at least one product with an opening stock quantity greater than 0.');
        return;
    }

    document.getElementById('openingStockForm').submit();
}

// ==================== SHARED SET SALE PRICE LOGIC (Matches Purchase Entry) ====================
function osCalcSalePriceTwoWay(costBasis, source, markupPercent, salePrice) {
    const cost = Math.max(0, Math.round((parseFloat(costBasis) || 0) * 100) / 100);
    if (source === 'percentage') {
        const pct = Number.isFinite(parseFloat(markupPercent)) ? Math.round(parseFloat(markupPercent) * 100) / 100 : 0;
        const sp = Math.max(0, Math.round(cost * (1 + pct / 100) * 100) / 100);
        return { costBasis: cost, markupPercent: pct, salePrice: sp, belowCost: cost > 0 && sp < cost };
    }
    const sp = Number.isFinite(parseFloat(salePrice)) ? Math.max(0, Math.round(parseFloat(salePrice) * 100) / 100) : 0;
    const pct = cost > 0 ? Math.round(((sp - cost) / cost) * 10000) / 100 : 0;
    return { costBasis: cost, markupPercent: pct, salePrice: sp, belowCost: cost > 0 && sp < cost };
}

function onOsRowSaleMarkupInput(rowIdx) {
    const row = document.getElementById('stockRow_' + rowIdx);
    if (!row) return;
    row.dataset.salePriceSource = 'percentage';
    const modeInp = row.querySelector('.row-sale-price-mode');
    const modInp = row.querySelector('.row-sale-price-modified');
    if (modeInp) modeInp.value = 'percentage';
    if (modInp) modInp.value = '1';
    syncOsGridSalePrice(row, parseFloat(row.querySelector('.row-rate')?.value || 0) || 0, 'percentage');
}

function onOsRowSalePriceInput(rowIdx) {
    const row = document.getElementById('stockRow_' + rowIdx);
    if (!row) return;
    row.dataset.salePriceSource = 'manual';
    const modeInp = row.querySelector('.row-sale-price-mode');
    const modInp = row.querySelector('.row-sale-price-modified');
    if (modeInp) modeInp.value = 'manual';
    if (modInp) modInp.value = '1';
    syncOsGridSalePrice(row, parseFloat(row.querySelector('.row-rate')?.value || 0) || 0, 'manual');
}

function syncOsGridSalePrice(row, costBasis, forceSource) {
    const pctInp = row.querySelector('.row-sale-pct');
    const spInp = row.querySelector('.row-sale-price');
    if (!pctInp || !spInp) return;
    const src = forceSource || row.dataset.salePriceSource || row.querySelector('.row-sale-price-mode')?.value || 'manual';
    let res;
    if (src === 'percentage') {
        res = osCalcSalePriceTwoWay(costBasis, 'percentage', pctInp.value, spInp.value);
        spInp.value = res.salePrice.toFixed(2);
    } else {
        res = osCalcSalePriceTwoWay(costBasis, 'manual', pctInp.value, spInp.value);
        pctInp.value = res.markupPercent.toFixed(2);
    }
    pctInp.classList.toggle('border-warning', res.belowCost);
    pctInp.classList.toggle('bg-warning-subtle', res.belowCost);
    spInp.classList.toggle('border-warning', res.belowCost);
    spInp.classList.toggle('bg-warning-subtle', res.belowCost);
}

(function () {
    const modalEl = document.getElementById('updateSalePriceModal');
    const formEl = document.getElementById('updateSalePriceForm');
    if (!modalEl || !formEl) return;

    const alertEl = document.getElementById('spAlert');
    const belowCostEl = document.getElementById('spBelowCostWarning');
    const pctInput = document.getElementById('spMarkupPercent');
    const priceInput = document.getElementById('spSalePrice');
    const methodPctRadio = document.getElementById('spMethodPercentage');
    const methodManualRadio = document.getElementById('spMethodManual');
    const saveBtn = document.getElementById('btnSaveSalePrice');

    let currentCostBasis = 0;
    let activeRowIdx = 0;
    let openedFromRateEnter = false;

    const toggleWarn = (sp) => {
        if (belowCostEl) belowCostEl.classList.toggle('d-none', !(currentCostBasis > 0 && Number.isFinite(sp) && sp < currentCostBasis));
    };
    pctInput.addEventListener('input', function () {
        if (methodPctRadio) methodPctRadio.checked = true;
        const r = osCalcSalePriceTwoWay(currentCostBasis, 'percentage', pctInput.value, priceInput.value);
        priceInput.value = r.salePrice.toFixed(2);
        toggleWarn(r.salePrice);
    });
    priceInput.addEventListener('input', function () {
        if (methodManualRadio) methodManualRadio.checked = true;
        const r = osCalcSalePriceTwoWay(currentCostBasis, 'manual', pctInput.value, priceInput.value);
        pctInput.value = r.markupPercent.toFixed(2);
        toggleWarn(r.salePrice);
    });

    window.openOsSalePriceModalForRow = function (rowIdx, opts) {
        if (!OS_SALE_PRICE_IN_POPUP) return;
        const row = document.getElementById('stockRow_' + rowIdx);
        if (!row) return;
        const itemId = parseInt(row.querySelector('.row-item-id')?.value || '0', 10);
        if (!itemId) {
            if (typeof showToast === 'function') showToast('Please select an item first before setting its Sale Price.', 'warning');
            return;
        }
        const itemObj = catalogItems.find(i => parseInt(i.id, 10) === itemId) || {};
        const qty = parseFloat(row.querySelector('.row-add-qty')?.value || '1') || 1;
        const rate = parseFloat(row.querySelector('.row-rate')?.value || '0') || 0;
        const currentSale = parseFloat(itemObj.selling_rate || 0) || 0;
        const unitLabel = row.querySelector('.row-unit-label')?.textContent || itemObj.unit_name || 'PCS';

        activeRowIdx = rowIdx;
        openedFromRateEnter = !!(opts && opts.fromRateEnter === true);
        currentCostBasis = Math.max(0, Math.round(rate * 100) / 100);

        alertEl?.classList.add('d-none');
        document.getElementById('spItemId').value = String(itemId);
        document.getElementById('spRawQty').value = String(qty);
        document.getElementById('spRawRate').value = String(rate);
        document.getElementById('spRawDiscPct').value = '0';
        document.getElementById('spRawDiscAmt').value = '0';
        document.getElementById('spRawDiscMode').value = 'percent';
        document.getElementById('spRawGstRate').value = '0';
        document.getElementById('spRawTaxIncl').value = '0';
        document.getElementById('spCostBasisInput').value = currentCostBasis.toFixed(2);

        const qLbl = document.getElementById('spQtyLabel');
        const rLbl = document.getElementById('spRateLabel');
        const cLbl = document.getElementById('spCostBasisLabel');
        if (qLbl) qLbl.textContent = 'Opening Qty:';
        if (rLbl) rLbl.textContent = 'Cost Rate:';
        if (cLbl) cLbl.textContent = 'Cost Basis (Per Unit)';
        document.getElementById('spDiscountWrap')?.classList.add('d-none');
        document.getElementById('spGstWrap')?.classList.add('d-none');
        document.getElementById('spCostWithGstRow')?.classList.add('d-none');
        document.getElementById('spCostBasisNote').textContent = 'Per-unit opening stock cost rate';

        document.getElementById('spItemNameDisplay').textContent = itemObj.name || row.querySelector('.row-item-name')?.value || 'Item';
        document.getElementById('spCurrentSaleBadge').textContent = `Current Sale: ₹${currentSale.toFixed(2)}`;
        document.getElementById('spQtyDisplay').textContent = `${qty} ${unitLabel}`;
        document.getElementById('spRateDisplay').textContent = `₹${rate.toFixed(2)}`;
        document.getElementById('spCostBasisDisplay').textContent = `₹${currentCostBasis.toFixed(2)}`;

        if (currentSale > 0) {
            const initRes = osCalcSalePriceTwoWay(currentCostBasis, 'manual', 0, currentSale);
            priceInput.value = initRes.salePrice.toFixed(2);
            pctInput.value = initRes.markupPercent.toFixed(2);
            toggleWarn(initRes.salePrice);
        } else {
            pctInput.value = '0.00';
            priceInput.value = currentCostBasis.toFixed(2);
            toggleWarn(currentCostBasis);
        }
        if (methodPctRadio) methodPctRadio.checked = true;
        window.bootstrap?.Modal?.getOrCreateInstance(modalEl)?.show();
    };

    modalEl.addEventListener('shown.bs.modal', function () {
        const el = (methodManualRadio && methodManualRadio.checked) ? priceInput : pctInput;
        el.focus(); try { el.select(); } catch (_) {}
    });
    modalEl.addEventListener('hidden.bs.modal', function () {
        const fromEnter = openedFromRateEnter;
        openedFromRateEnter = false;
        if (activeRowIdx > 0) {
            const row = document.getElementById('stockRow_' + activeRowIdx);
            const rateEl = row ? row.querySelector('.row-rate') : null;
            if (fromEnter && rateEl && typeof window.focusNextFormField === 'function') {
                window.focusNextFormField(rateEl);
            } else if (rateEl) {
                rateEl.focus();
            }
        }
    });

    document.getElementById('openingStockItemsBody')?.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
        if (!OS_SALE_PRICE_IN_POPUP || modalEl.classList.contains('show')) return;
        if (!e.target?.classList?.contains('row-rate')) return;
        const row = e.target.closest('tr');
        if (!row) return;
        const itemId = parseInt(row.querySelector('.row-item-id')?.value || '0', 10);
        const rateVal = parseFloat(e.target.value || '0') || 0;
        if (itemId <= 0 || rateVal <= 0) return;
        const key = `${itemId}:${rateVal.toFixed(2)}`;
        if (row.dataset.salePricePromptedKey === key) return;
        e.preventDefault(); e.stopPropagation();
        row.dataset.salePricePromptedKey = key;
        const rid = parseInt(String(row.id || '').replace('stockRow_', ''), 10);
        if (!isNaN(rid) && rid > 0) window.openOsSalePriceModalForRow(rid, { fromRateEnter: true });
    });

    formEl.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (formEl.dataset.submitting === '1') return;
        alertEl?.classList.add('d-none');
        if (!OS_CAN_EDIT_ITEM_PRICE) {
            alertEl.textContent = 'You do not have permission (items.edit) to update Item Master sale prices.';
            alertEl.classList.remove('d-none');
            return;
        }
        formEl.dataset.submitting = '1';
        const origHtml = saveBtn.innerHTML;
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
        try {
            const resp = await fetch('<?= url('/items/update-sale-price') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new FormData(formEl)
            });
            const res = await resp.json();
            if (!resp.ok || !res.success || !res.data) {
                alertEl.textContent = (res && res.message) ? res.message : 'Failed to update Sale Price.';
                alertEl.classList.remove('d-none');
                return;
            }
            const updatedId = parseInt(res.data.id, 10);
            const updatedPrice = parseFloat(res.data.selling_rate || 0);
            const catItem = catalogItems.find(it => parseInt(it.id, 10) === updatedId);
            if (catItem) catItem.selling_rate = updatedPrice;
            document.querySelectorAll('#openingStockItemsBody tr').forEach(r => {
                if (parseInt(r.querySelector('.row-item-id')?.value || '0', 10) === updatedId) {
                    const btn = r.querySelector('.btn-set-sale-price');
                    if (btn) {
                        btn.classList.remove('btn-outline-success');
                        btn.classList.add('btn-success', 'text-white');
                        btn.title = `Sale Price Updated: ₹${updatedPrice.toFixed(2)} — Click to Edit`;
                    }
                }
            });
            window.bootstrap?.Modal?.getInstance(modalEl)?.hide();
            if (typeof showToast === 'function') showToast(res.message || `Sale Price updated to ₹${updatedPrice.toFixed(2)}.`, 'success');
        } catch (err) {
            alertEl.textContent = 'Network or server error occurred. Please try again.';
            alertEl.classList.remove('d-none');
        } finally {
            formEl.dataset.submitting = '';
            saveBtn.disabled = false;
            saveBtn.innerHTML = origHtml;
        }
    });
})();

// Close autocomplete dropdowns on clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.position-relative')) {
        document.querySelectorAll('.item-autocomplete-dropdown').forEach(d => {
            d.classList.remove('show');
            d.innerHTML = '';
        });
    }
});

function escapeHtml(text) {
    if (!text) return '';
    return text.replace(/&/g, "&amp;")
               .replace(/</g, "&lt;")
               .replace(/>/g, "&gt;")
               .replace(/"/g, "&quot;")
               .replace(/'/g, "&#039;");
}

<?php if ($canPrintBarcode): ?>
function openOpeningStockBarcodePrint() {
    const tbody = document.getElementById('openingStockItemsBody');
    const rows = tbody ? tbody.querySelectorAll('tr') : [];
    const items = [];
    rows.forEach(r => {
        const itemId = parseInt(r.querySelector('.row-item-id')?.value || '0', 10);
        if (!itemId) return;
        const ridNum = parseInt(String(r.id || '').replace('stockRow_', ''), 10);
        const catalog = (typeof catalogItems !== 'undefined' ? catalogItems : []).find(i => parseInt(i.id, 10) === itemId) || {};
        const qty = parseFloat(r.querySelector('.row-add-qty')?.value || '1') || 1;
        const rate = parseFloat(r.querySelector('.row-rate')?.value || catalog.purchase_rate || '0') || 0;
        const itemName = catalog.name || r.querySelector('.row-item-name')?.value || 'Item';
        const mrpVal = parseFloat(catalog.mrp || '0') || 0;
        const salePrice = parseFloat(catalog.selling_rate || '0') || 0;
        const gstRate = parseFloat(catalog.gst_rate || '0') || 0;

        const units = (!isNaN(ridNum) && OS_ENABLE_BARCODE) ? osEnsureRowBarcodes(ridNum) : [];
        if (OS_BARCODE_ALLOW_DUPLICATE && units.length > 0) {
            units.forEach(u => {
                items.push({
                    item_id: itemId,
                    name: itemName,
                    code: catalog.code || '',
                    barcode: u.barcode,
                    quantity: 1,
                    copies: 1,
                    purchase_rate: rate,
                    selling_rate: salePrice,
                    mrp: mrpVal,
                    gst_rate: gstRate
                });
            });
            return;
        }
        items.push({
            item_id: itemId,
            name: itemName,
            code: catalog.code || '',
            barcode: (units[0]?.barcode || r.querySelector('.row-barcode-input')?.value || catalog.barcode || '').trim(),
            quantity: qty,
            copies: Math.max(1, Math.round(qty)),
            purchase_rate: rate,
            selling_rate: salePrice,
            mrp: mrpVal,
            gst_rate: gstRate
        });
    });
    if (!items.length) {
        if (typeof showToast === 'function') showToast('Please add at least one item to Opening Stock first.', 'warning');
        else alert('Please add at least one item to Opening Stock first.');
        return;
    }
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal(items, { title: 'Print Opening Stock Barcodes' });
    }
}
<?php endif; ?>
</script>
<?php if ($canPrintBarcode): ?>
<?php require dirname(__DIR__, 2) . '/partials/barcode_print_modal.php'; ?>
<?php endif; ?>
<?php if ($enableItemPictureAgainstBarcode): ?>
<?php require dirname(__DIR__, 2) . '/partials/barcode_picture_modals.php'; ?>
<?php endif; ?>
