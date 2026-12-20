<?php
$__imCompanyId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$__imBarcodeEnabled = $__imCompanyId > 0 && \App\Services\GlobalSettingsService::isBarcodeEnabled($__imCompanyId);
$__imCanPrintBarcode = $__imBarcodeEnabled && can('barcode.print');
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-box-seam me-2 text-primary"></i> Item & Inventory Master</h4>
        <p class="text-muted small mb-0">Manage products, services, rates, GST tax slabs, and stock levels</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if ($__imCanPrintBarcode): ?>
        <button type="button" class="btn btn-outline-dark fw-semibold" id="btnPrintSelectedItemBarcodes" onclick="openSelectedItemsBarcodePrint()" disabled>
            <i class="bi bi-upc-scan me-1"></i> Print Barcodes <span class="badge bg-dark text-white ms-1 d-none" id="selectedBarcodeCountBadge">0</span>
        </button>
        <?php endif; ?>
        <?php if (can('items.manage_units')): ?>
        <a href="<?= url('/units') ?>" class="btn btn-outline-secondary">
            <i class="bi bi-rulers me-1"></i> Units &amp; Groups
        </a>
        <?php endif; ?>
        <?php if (can('items.create')): ?>
        <a href="<?= url('/items/create') ?>" class="btn btn-primary-custom shadow-sm">
            <i class="bi bi-plus-lg me-1"></i> Add New Item
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/items') ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 320px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search by name, barcode, code, HSN..." value="<?= e($search ?? '') ?>" autofocus>
            </div>

            <select name="group_id" class="form-select form-select-sm" style="max-width: 200px;" onchange="this.form.submit()">
                <option value="">All Item Groups</option>
                <?php foreach ($groups as $grp): ?>
                    <option value="<?= $grp['id'] ?>" <?= (isset($selectedGroup) && $selectedGroup == $grp['id']) ? 'selected' : '' ?>>
                        <?= e($grp['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            <?php if (!empty($search) || !empty($selectedGroup)): ?>
                <a href="<?= url('/items') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <?php if ($__imCanPrintBarcode): ?>
                            <th style="width: 36px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="imSelectAllBarcodes" title="Select all items for barcode printing">
                            </th>
                        <?php endif; ?>
                        <th>Item Name</th>
                        <th>Code / Barcode</th>
                        <th>Group</th>
                        <th>HSN/SAC</th>
                        <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                            <th class="text-center">GST Rate</th>
                        <?php endif; ?>
                        <th class="text-end">Selling Rate</th>
                        <th class="text-end">Current Stock</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="<?= $__imCanPrintBarcode ? '9' : '8' ?>" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                No inventory items found. Click <strong>"Add New Item"</strong> to create one.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item):
                            $__imItemPayload = [
                                'item_id' => (int)$item['id'],
                                'name' => (string)$item['name'],
                                'code' => (string)($item['code'] ?? ''),
                                'barcode' => trim((string)($item['barcode'] ?? '')),
                                'quantity' => 1,
                                'copies' => 1,
                                'purchase_rate' => (float)($item['purchase_rate'] ?? 0),
                                'selling_rate' => (float)($item['selling_rate'] ?? 0),
                                'mrp' => (float)($item['mrp'] ?? 0),
                                'gst_rate' => (float)($item['gst_rate'] ?? 0),
                            ];
                        ?>
                            <tr>
                                <?php if ($__imCanPrintBarcode): ?>
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input im-barcode-check" data-item='<?= e(json_encode($__imItemPayload)) ?>'>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($item['name']) ?></div>
                                    <?php if ($item['description']): ?>
                                        <div class="text-muted small"><?= e(substr($item['description'], 0, 50)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item['code']): ?><span class="badge bg-light text-dark border me-1"><?= e($item['code']) ?></span><?php endif; ?>
                                    <span data-item-barcode-slot="<?= (int)$item['id'] ?>">
                                        <?php if ($item['barcode']): ?><span class="badge bg-secondary-subtle text-secondary"><i class="bi bi-upc-scan"></i> <?= e($item['barcode']) ?></span><?php endif; ?>
                                    </span>
                                </td>
                                <td><?= e($item['group_name'] ?: '-') ?></td>
                                <td><?= e($item['hsn_sac'] ?: '-') ?></td>
                                <?php if (\App\Core\Session::get('gst_enabled', true)): ?>
                                    <td class="text-center">
                                        <span class="badge bg-primary-subtle text-primary"><?= (float)$item['gst_rate'] ?>%</span>
                                    </td>
                                <?php endif; ?>
                                <td class="text-end fw-bold"><?= formatCurrency($item['selling_rate']) ?></td>
                                <td class="text-end">
                                    <?php 
                                    $isLow = (float)$item['current_stock'] <= (float)$item['reorder_level'];
                                    ?>
                                    <span class="badge bg-<?= $isLow ? 'danger' : 'success' ?>-subtle text-<?= $isLow ? 'danger' : 'success' ?> border border-<?= $isLow ? 'danger' : 'success' ?>">
                                        <?= formatQty($item['current_stock']) ?> <?= e($item['unit_name'] ?: 'PCS') ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <?php if ($__imCanPrintBarcode): ?>
                                        <button type="button" class="btn btn-outline-dark" title="Print Barcode" onclick='openSingleItemBarcodePrint(<?= json_encode($__imItemPayload) ?>)'>
                                            <i class="bi bi-upc-scan"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if (can('items.edit')): ?>
                                        <a href="<?= url('/items/edit/' . $item['id']) ?>" class="btn btn-outline-primary" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <?php endif; ?>
                                        <?php if (can('items.delete')): ?>
                                        <a href="<?= url('/items/delete/' . $item['id']) ?>" class="btn btn-outline-danger" title="Delete" onclick="return confirm('Are you sure you want to delete this item?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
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

<?php if ($__imCanPrintBarcode): ?>
<script>
function openSingleItemBarcodePrint(itemObj) {
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal([itemObj], { title: 'Print Barcode — ' + (itemObj.name || 'Item') });
    }
}

function updateSelectedBarcodeBtn() {
    const checked = document.querySelectorAll('.im-barcode-check:checked');
    const btn = document.getElementById('btnPrintSelectedItemBarcodes');
    const badge = document.getElementById('selectedBarcodeCountBadge');
    if (btn) btn.disabled = checked.length === 0;
    if (badge) {
        badge.textContent = String(checked.length);
        badge.classList.toggle('d-none', checked.length === 0);
    }
}

document.getElementById('imSelectAllBarcodes')?.addEventListener('change', function() {
    const ch = this.checked;
    document.querySelectorAll('.im-barcode-check').forEach(cb => { cb.checked = ch; });
    updateSelectedBarcodeBtn();
});
document.querySelectorAll('.im-barcode-check').forEach(cb => {
    cb.addEventListener('change', updateSelectedBarcodeBtn);
});

function openSelectedItemsBarcodePrint() {
    const selected = [];
    document.querySelectorAll('.im-barcode-check:checked').forEach(cb => {
        try {
            const parsed = JSON.parse(cb.getAttribute('data-item') || '{}');
            if (parsed && parsed.item_id) selected.push(parsed);
        } catch (e) {}
    });
    if (!selected.length) return;
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal(selected, { title: `Print Barcodes (${selected.length} Selected Items)` });
    }
}
</script>
<?php require dirname(__DIR__, 2) . '/partials/barcode_print_modal.php'; ?>
<?php endif; ?>
