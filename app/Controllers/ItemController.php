<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Core\Database;
use App\Models\Item;
use App\Models\ItemGroup;
use App\Models\Unit;
use App\Models\AuditLog;
use App\Services\GlobalSettingsService;
use App\Services\BarcodeService;
use App\Services\GstEngine;
use App\Services\StockEngine;

class ItemController extends Controller
{
    private Item $itemModel;
    private ItemGroup $groupModel;
    private Unit $unitModel;

    public function __construct()
    {
        parent::__construct();
        $this->itemModel = new Item();
        $this->groupModel = new ItemGroup();
        $this->unitModel = new Unit();
    }

    public function index(): void
    {
        $search = $this->request->input('search');
        $groupId = $this->request->input('group_id') ? (int)$this->request->input('group_id') : null;

        $items = $this->itemModel->getItemsWithDetails($search, $groupId);
        $groups = $this->groupModel->all([], 'name ASC');

        $this->view('masters.items.index', [
            'pageTitle' => 'Items & Inventory',
            'items' => $items,
            'groups' => $groups,
            'search' => $search,
            'selectedGroup' => $groupId
        ]);
    }

    public function create(): void
    {
        $companyId = Session::getCompanyId();
        $groups = $this->groupModel->all([], 'name ASC');
        $units = $this->unitModel->getAvailableUnits($companyId);

        $this->view('masters.items.form', [
            'pageTitle' => 'Add New Item',
            'item' => null,
            'groups' => $groups,
            'units' => $units
        ]);
    }

    public function store(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();

        $name = trim($this->request->input('name', ''));
        $code = trim($this->request->input('code', ''));
        $barcode = trim($this->request->input('barcode', ''));
        $groupId = $this->request->input('group_id') ? (int)$this->request->input('group_id') : null;
        $unitId = $this->request->input('unit_id') ? (int)$this->request->input('unit_id') : null;
        $hsnSac = trim($this->request->input('hsn_sac', ''));
        $gstRate = (float)$this->request->input('gst_rate', 0.00);
        $purchaseRate = (float)$this->request->input('purchase_rate', 0.00);
        $sellingRate = (float)$this->request->input('selling_rate', 0.00);
        $mrp = (float)$this->request->input('mrp', 0.00);
        $openingStock = (float)$this->request->input('opening_stock', 0.000);
        $minStock = (float)$this->request->input('min_stock', 0.000);
        $maxStock = (float)$this->request->input('max_stock', 0.000);
        $reorderLevel = (float)$this->request->input('reorder_level', 0.000);
        $description = trim($this->request->input('description', ''));

        if (empty($name)) {
            $this->flash('danger', 'Item name is required.');
            $this->redirect('/items/create');
        }

        if ($barcode !== '' && GlobalSettingsService::isBarcodeEnabled((int)$companyId)) {
            $bcCheck = BarcodeService::validateBarcodeForItem((int)$companyId, $barcode, null);
            if (!$bcCheck['valid']) {
                $this->flash('danger', $bcCheck['error']);
                $this->redirect('/items/create');
            }
        }

        $itemId = $this->itemModel->create([
            'company_id' => $companyId,
            'name' => $name,
            'code' => $code ?: null,
            'barcode' => $barcode ?: null,
            'group_id' => $groupId,
            'unit_id' => $unitId,
            'hsn_sac' => $hsnSac ?: null,
            'gst_rate' => $gstRate,
            'purchase_rate' => $purchaseRate,
            'selling_rate' => $sellingRate,
            'mrp' => $mrp,
            'opening_stock' => $openingStock,
            'opening_stock_value' => round($openingStock * $purchaseRate, 2),
            'min_stock' => $minStock,
            'max_stock' => $maxStock,
            'reorder_level' => $reorderLevel,
            'description' => $description,
            'status' => 'active'
        ]);

        // Record opening stock movement if opening stock > 0
        if ($openingStock > 0 && $fyId) {
            StockEngine::recordMovement(
                $companyId,
                $fyId,
                $itemId,
                'opening',
                $itemId,
                null,
                date('Y-m-d'),
                $openingStock,
                0,
                $purchaseRate,
                round($openingStock * $purchaseRate, 2),
                'Initial Opening Stock'
            );
        }

        AuditLog::log('Item Created', 'Items', $itemId);
        $this->flash('success', "Item [{$name}] added successfully.");
        $this->redirect('/items');
    }

    public function quickStore(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.');
            return;
        }

        $companyId = Session::getCompanyId();
        if (!$companyId) {
            $this->jsonError('No active company found. Please select a company first.', [], 403);
            return;
        }
        $db = Database::getInstance();

        $fyId = Session::getFinancialYearId();
        $name = trim($this->request->input('name', ''));
        $code = trim($this->request->input('code', ''));
        $barcode = trim($this->request->input('barcode', ''));
        $unitId = $this->request->input('unit_id') ? (int)$this->request->input('unit_id') : null;
        $groupId = $this->request->input('group_id') ? (int)$this->request->input('group_id') : null;
        $hsnSac = trim($this->request->input('hsn_sac', ''));
        $gstRate = (float)$this->request->input('gst_rate', 0.00);
        $sellingRate = (float)$this->request->input('selling_rate', 0.00);
        $purchaseRate = (float)$this->request->input('purchase_rate', 0.00);
        if ($sellingRate <= 0 && $purchaseRate > 0) {
            $sellingRate = $purchaseRate;
        }
        if ($purchaseRate <= 0 && $sellingRate > 0) {
            $purchaseRate = $sellingRate;
        }
        $mrp = (float)$this->request->input('mrp', 0.00);
        if ($mrp <= 0 && $sellingRate > 0) {
            $mrp = $sellingRate;
        }
        $openingStock = (float)$this->request->input('opening_stock', 0.000);

        if (empty($name)) {
            $this->jsonError('Item / Product Name is required.');
            return;
        }

        // Tenant-scoped server-side duplicate item protection (case-insensitive, trimmed)
        $existingItem = $db->fetchOne(
            "SELECT `id`, `name` FROM `items` WHERE `company_id` = :comp_id AND `is_deleted` = 0 AND LOWER(TRIM(`name`)) = LOWER(:name) LIMIT 1",
            ['comp_id' => $companyId, 'name' => $name]
        );
        if ($existingItem) {
            $this->jsonError("Product \"{$existingItem['name']}\" already exists. Please select it from the item search list.");
            return;
        }

        if ($barcode !== '' && GlobalSettingsService::isBarcodeEnabled((int)$companyId)) {
            $bcCheck = BarcodeService::validateBarcodeForItem((int)$companyId, $barcode, null);
            if (!$bcCheck['valid']) {
                $this->jsonError($bcCheck['error'], [], 422);
                return;
            }
        }

        // Default to first active unit if not provided
        if (!$unitId) {
            $defaultUnit = $db->fetchOne("SELECT id FROM `units` WHERE `status` = 'active' ORDER BY `id` ASC LIMIT 1");
            if ($defaultUnit) {
                $unitId = (int)$defaultUnit['id'];
            }
        }

        try {
            $itemId = $this->itemModel->create([
                'company_id' => $companyId,
                'name' => $name,
                'code' => $code ?: null,
                'barcode' => $barcode ?: null,
                'group_id' => $groupId,
                'unit_id' => $unitId,
                'hsn_sac' => $hsnSac ?: null,
                'gst_rate' => $gstRate,
                'purchase_rate' => $purchaseRate,
                'selling_rate' => $sellingRate,
                'mrp' => $mrp,
                'opening_stock' => $openingStock,
                'opening_stock_value' => round($openingStock * $purchaseRate, 2),
                'min_stock' => 0.000,
                'max_stock' => 0.000,
                'reorder_level' => 0.000,
                'description' => null,
                'status' => 'active'
            ]);

            if ($openingStock > 0 && $fyId) {
                StockEngine::recordMovement(
                    $companyId,
                    $fyId,
                    $itemId,
                    'opening',
                    $itemId,
                    null,
                    date('Y-m-d'),
                    $openingStock,
                    0,
                    $purchaseRate,
                    round($openingStock * $purchaseRate, 2),
                    'Initial Opening Stock (Quick Shortcut)'
                );
            }

            AuditLog::log('Item Created (Quick Shortcut)', 'Items', $itemId);

            $item = $db->fetchOne(
                "SELECT i.*, ig.name as group_name, COALESCE(u.short_name, 'PCS') as unit_name,
                        COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.is_cancelled = 0), 0) as current_stock
                 FROM `items` i
                 LEFT JOIN `item_groups` ig ON i.group_id = ig.id
                 LEFT JOIN `units` u ON i.unit_id = u.id
                 WHERE i.id = :id LIMIT 1",
                ['id' => $itemId]
            );

            $this->jsonSuccess("Product [{$name}] created successfully.", $item);
        } catch (\Throwable $e) {
            error_log("Failed to quick create item: " . $e->getMessage());
            $this->jsonError('Failed to create product: ' . $e->getMessage());
        }
    }

    /**
     * Authoritatively calculate and update only an item's selling_rate from Purchase Entry.
     * Protected by `items.edit` permission middleware, CSRF token, tenant isolation, and AuditLog.
     */
    public function updateSalePrice(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company found. Please select a company first.', [], 403);
            return;
        }

        if (!GlobalSettingsService::isSetSalePriceInPurchaseEnabled($companyId)) {
            $this->jsonError('Set Sale Price in Purchase is disabled in Global Settings.', [], 403);
            return;
        }

        $itemId = (int)$this->request->input('item_id', 0);
        if ($itemId <= 0) {
            $this->jsonError('Please select a valid item.', [], 422);
            return;
        }

        $item = $this->itemModel->find($itemId);
        if (!$item || (int)($item['company_id'] ?? 0) !== $companyId) {
            $this->jsonError('Item not found or access denied.', [], 404);
            return;
        }

        $method = strtolower(trim((string)$this->request->input('calculation_method', 'manual')));
        if (!in_array($method, ['percentage', 'manual'], true)) {
            $method = 'manual';
        }

        // Recompute authoritative unit cost basis server-side using shared GstEngine & StockEngine costing policy
        $qty = max(0.0, (float)$this->request->input('quantity', 0));
        $rate = max(0.0, (float)$this->request->input('rate', 0));
        $discPct = max(0.0, (float)$this->request->input('discount_percent', 0));
        $discAmt = max(0.0, (float)$this->request->input('discount_amount', 0));
        $discMode = strtolower(trim((string)$this->request->input('discount_mode', 'percent')));
        $gstRate = max(0.0, (float)$this->request->input('gst_rate', 0));
        $gstEnabled = (bool)Session::get('gst_enabled', true);
        $rawTaxIncl = $this->request->input('tax_inclusive', null);
        $taxInclusive = $rawTaxIncl !== null
            ? ($rawTaxIncl === '1' || $rawTaxIncl === 1 || $rawTaxIncl === true || $rawTaxIncl === 'true')
            : ($gstEnabled && GlobalSettingsService::isPurchaseTaxInclusive($companyId));

        if ($qty > 0.0 && $rate > 0.0) {
            $computedLine = GstEngine::computeLineItem(
                $qty,
                $rate,
                $discPct,
                $discAmt,
                $gstRate,
                false,
                $gstEnabled,
                $discMode === 'amount' ? 'amount' : 'percent',
                $gstEnabled && $taxInclusive
            );
            $costBasis = round($computedLine['taxable_amount'] / $qty, 2);
        } else {
            $costBasis = max(0.0, round((float)$this->request->input('cost_basis', $item['purchase_rate'] ?? 0), 2));
        }

        if ($method === 'percentage') {
            $rawPct = $this->request->input('markup_percent', '');
            if ($rawPct === '' || !is_numeric($rawPct)) {
                $this->jsonError('Please enter a valid Profit / Markup Percentage.', [], 422);
                return;
            }
            $markupPercent = round((float)$rawPct, 2);
            if ($markupPercent < -100.0) {
                $this->jsonError('Percentage cannot produce a negative Sale Price.', [], 422);
                return;
            }
            $newSalePrice = round($costBasis * (1 + ($markupPercent / 100)), 2);
            if ($newSalePrice < 0.0) {
                $this->jsonError('Calculated Sale Price cannot be negative.', [], 422);
                return;
            }
        } else {
            $rawPrice = $this->request->input('sale_price', '');
            if ($rawPrice === '' || !is_numeric($rawPrice)) {
                $this->jsonError('Please enter a valid Sale Price.', [], 422);
                return;
            }
            $newSalePrice = round((float)$rawPrice, 2);
            if ($newSalePrice < 0.0) {
                $this->jsonError('Sale Price cannot be negative.', [], 422);
                return;
            }
            $markupPercent = $costBasis > 0.0
                ? round((($newSalePrice - $costBasis) / $costBasis) * 100, 2)
                : 0.00;
        }

        $oldSalePrice = round((float)($item['selling_rate'] ?? 0.00), 2);

        try {
            $db = Database::getInstance();
            // Update ONLY selling_rate — never alter purchase_rate, gst_rate, hsn_sac, unit_id, or opening_stock
            $db->execute(
                "UPDATE `items` SET `selling_rate` = :selling_rate, `updated_at` = NOW()
                 WHERE `id` = :id AND `company_id` = :comp_id AND `is_deleted` = 0",
                [
                    'selling_rate' => $newSalePrice,
                    'id' => $itemId,
                    'comp_id' => $companyId
                ]
            );

            AuditLog::log('Item Sale Price Updated (Purchase Entry)', 'Items', $itemId, [
                'item_id' => $itemId,
                'item_name' => $item['name'],
                'company_id' => $companyId,
                'user_id' => $userId,
                'old_selling_rate' => $oldSalePrice,
                'new_selling_rate' => $newSalePrice,
                'cost_basis' => $costBasis,
                'calculation_method' => $method,
                'markup_percent' => $markupPercent,
                'below_cost' => ($costBasis > 0.0 && $newSalePrice < $costBasis),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            $this->jsonSuccess("Sale Price for [{$item['name']}] updated to ₹" . number_format($newSalePrice, 2) . '.', [
                'id' => $itemId,
                'name' => $item['name'],
                'old_selling_rate' => $oldSalePrice,
                'selling_rate' => $newSalePrice,
                'cost_basis' => $costBasis,
                'markup_percent' => $markupPercent,
                'calculation_method' => $method
            ]);
        } catch (\Throwable $e) {
            error_log('ItemController::updateSalePrice failed: ' . $e->getMessage());
            $this->jsonError('Failed to update Sale Price: ' . $e->getMessage(), [], 500);
        }
    }

    public function edit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $item = $this->itemModel->find($id);

        if (!$item) {
            $this->flash('danger', 'Item not found or access denied.');
            $this->redirect('/items');
        }

        $groups = $this->groupModel->all([], 'name ASC');
        $units = $this->unitModel->getAvailableUnits($companyId);

        $this->view('masters.items.form', [
            'pageTitle' => 'Edit Item — ' . $item['name'],
            'item' => $item,
            'groups' => $groups,
            'units' => $units
        ]);
    }

    public function update(int $id): void
    {
        $this->validateCsrf();
        $item = $this->itemModel->find($id);

        if (!$item) {
            $this->flash('danger', 'Item not found.');
            $this->redirect('/items');
        }

        $name = trim($this->request->input('name', ''));
        $code = trim($this->request->input('code', ''));
        $barcode = trim($this->request->input('barcode', ''));
        $groupId = $this->request->input('group_id') ? (int)$this->request->input('group_id') : null;
        $unitId = $this->request->input('unit_id') ? (int)$this->request->input('unit_id') : null;
        $hsnSac = trim($this->request->input('hsn_sac', ''));
        $gstRate = (float)$this->request->input('gst_rate', 0.00);
        $purchaseRate = (float)$this->request->input('purchase_rate', 0.00);
        $sellingRate = (float)$this->request->input('selling_rate', 0.00);
        $mrp = (float)$this->request->input('mrp', 0.00);
        $minStock = (float)$this->request->input('min_stock', 0.000);
        $maxStock = (float)$this->request->input('max_stock', 0.000);
        $reorderLevel = (float)$this->request->input('reorder_level', 0.000);
        $description = trim($this->request->input('description', ''));
        $companyId = (int)(Session::getCompanyId() ?? 0);

        if ($barcode !== '' && GlobalSettingsService::isBarcodeEnabled($companyId)) {
            $bcCheck = BarcodeService::validateBarcodeForItem($companyId, $barcode, $id);
            if (!$bcCheck['valid']) {
                $this->flash('danger', $bcCheck['error']);
                $this->redirect('/items/edit/' . $id);
                return;
            }
        }

        $this->itemModel->update($id, [
            'name' => $name,
            'code' => $code ?: null,
            'barcode' => $barcode ?: null,
            'group_id' => $groupId,
            'unit_id' => $unitId,
            'hsn_sac' => $hsnSac ?: null,
            'gst_rate' => $gstRate,
            'purchase_rate' => $purchaseRate,
            'selling_rate' => $sellingRate,
            'mrp' => $mrp,
            'min_stock' => $minStock,
            'max_stock' => $maxStock,
            'reorder_level' => $reorderLevel,
            'description' => $description
        ]);

        AuditLog::log('Item Updated', 'Items', $id);
        $this->flash('success', "Item [{$name}] updated successfully.");
        $this->redirect('/items');
    }

    public function delete(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $item = $this->itemModel->find($id);
        if (!$item || (int)$item['company_id'] !== $companyId) {
            $this->flash('danger', 'Item not found.');
            $this->redirect('/items');
            return;
        }

        // Check if item is linked to active transactions
        $reasons = [];

        // 1. Sales Invoices
        $salesCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `sales_items` si 
             JOIN `sales` s ON si.sale_id = s.id 
             WHERE si.item_id = :id AND si.company_id = :comp_id AND s.status != 'cancelled'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($salesCount > 0) {
            $reasons[] = "{$salesCount} Sales Invoice(s)";
        }

        // 2. Purchase Bills
        $purchaseCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `purchase_items` pi 
             JOIN `purchases` p ON pi.purchase_id = p.id 
             WHERE pi.item_id = :id AND pi.company_id = :comp_id AND p.status != 'cancelled'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($purchaseCount > 0) {
            $reasons[] = "{$purchaseCount} Purchase Bill(s)";
        }

        // 3. Stock Movements (Inward/Outward movements)
        $stockMovementsCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `stock_movements` 
             WHERE `item_id` = :id AND `company_id` = :comp_id AND `is_cancelled` = 0",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($stockMovementsCount > 0) {
            $reasons[] = "{$stockMovementsCount} Stock Movement(s)";
        }

        // 4. Returns (Sales / Purchase returns)
        $returnCount = (int)$db->fetchValue(
            "SELECT (
                (SELECT COUNT(*) FROM `sales_return_items` WHERE item_id = :id1 AND company_id = :comp_id1) +
                (SELECT COUNT(*) FROM `purchase_return_items` WHERE item_id = :id2 AND company_id = :comp_id2)
             )",
            ['id1' => $id, 'comp_id1' => $companyId, 'id2' => $id, 'comp_id2' => $companyId]
        );
        if ($returnCount > 0) {
            $reasons[] = "{$returnCount} Return Voucher(s)";
        }

        // 5. Current Physical Stock on hand
        $currentStock = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(qty_in - qty_out), 0) FROM `stock_movements` 
             WHERE `item_id` = :id AND `company_id` = :comp_id AND `is_cancelled` = 0",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($currentStock > 0) {
            $reasons[] = "Current Stock: {$currentStock} units";
        }

        if (!empty($reasons)) {
            $this->flash(
                'danger', 
                "Cannot delete Item [{$item['name']}]. It is linked to active transactions: " . implode(', ', $reasons) . ". To preserve financial and tax audit integrity, items with transactions cannot be deleted."
            );
            $this->redirect('/items');
            return;
        }

        $this->itemModel->delete($id);
        AuditLog::log('Item Deleted', 'Items', $id);
        $this->flash('success', "Item [{$item['name']}] deleted successfully.");
        $this->redirect('/items');
    }

    public function search(): void
    {
        $query = $this->request->input('q', '');
        $items = $this->itemModel->getItemsWithDetails($query);
        if (!\App\Services\PermissionService::can(null, 'items.view_purchase_cost')) {
            foreach ($items as &$it) {
                unset($it['purchase_rate']);
            }
            unset($it);
        }
        $this->json(['success' => true, 'items' => $items]);
    }

    public function findByBarcode(string $code): void
    {
        $item = $this->itemModel->findByBarcode($code);
        if ($item) {
            if (!\App\Services\PermissionService::can(null, 'items.view_purchase_cost')) {
                unset($item['purchase_rate']);
            }
            $this->json(['success' => true, 'item' => $item]);
        } else {
            $this->json(['success' => false, 'message' => 'Item not found for barcode: ' . $code], 404);
        }
    }

    // Units and Groups Management
    public function units(): void
    {
        $this->unitsIndex();
    }

    public function unitsIndex(): void
    {
        $companyId = Session::getCompanyId();
        $units = $this->unitModel->getAvailableUnits($companyId);
        $groups = $this->groupModel->all([], 'name ASC');

        $this->view('masters.units.index', [
            'pageTitle' => 'Units & Item Groups',
            'units' => $units,
            'groups' => $groups
        ]);
    }

    public function storeUnit(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $name = trim($this->request->input('name', ''));
        $shortName = strtoupper(trim($this->request->input('short_name', '')));
        $decimals = (int)$this->request->input('decimal_places', 0);

        if (!empty($name) && !empty($shortName)) {
            $this->unitModel->create([
                'company_id' => $companyId,
                'name' => $name,
                'short_name' => $shortName,
                'decimal_places' => $decimals,
                'is_system' => 0,
                'status' => 'active'
            ]);
            $this->flash('success', "Unit [{$shortName}] added.");
        }
        $this->redirect('/units');
    }

    public function storeGroup(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $name = trim($this->request->input('name', ''));
        $description = trim($this->request->input('description', ''));

        if (!empty($name)) {
            $this->groupModel->create([
                'company_id' => $companyId,
                'name' => $name,
                'description' => $description,
                'status' => 'active'
            ]);
            $this->flash('success', "Item group [{$name}] added.");
        }
        $this->redirect('/units');
    }

    public function deleteUnit(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $unit = $this->unitModel->find($id);
        if (!$unit || (int)$unit['company_id'] !== $companyId) {
            $this->flash('danger', 'Unit not found.');
            $this->redirect('/units');
            return;
        }

        if ($unit['is_system']) {
            $this->flash('danger', 'Standard system measurement units cannot be deleted.');
            $this->redirect('/units');
            return;
        }

        // Check if any active items use this unit
        $itemsCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `items` WHERE `unit_id` = :id AND `company_id` = :comp_id AND `is_deleted` = 0",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($itemsCount > 0) {
            $this->flash('danger', "Cannot delete Unit [{$unit['short_name']}]. It is currently assigned to {$itemsCount} active item(s).");
            $this->redirect('/units');
            return;
        }

        $this->unitModel->delete($id);
        AuditLog::log('Unit Deleted', 'Units', $id);
        $this->flash('success', "Unit [{$unit['short_name']}] deleted successfully.");
        $this->redirect('/units');
    }

    public function deleteGroup(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $group = $this->groupModel->find($id);
        if (!$group || (int)$group['company_id'] !== $companyId) {
            $this->flash('danger', 'Item group not found.');
            $this->redirect('/units');
            return;
        }

        // Check if any active items use this group
        $itemsCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `items` WHERE `group_id` = :id AND `company_id` = :comp_id AND `is_deleted` = 0",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($itemsCount > 0) {
            $this->flash('danger', "Cannot delete Group [{$group['name']}]. It is currently assigned to {$itemsCount} active item(s).");
            $this->redirect('/units');
            return;
        }

        $this->groupModel->delete($id);
        AuditLog::log('Item Group Deleted', 'Item Groups', $id);
        $this->flash('success', "Item group [{$group['name']}] deleted successfully.");
        $this->redirect('/units');
    }
}
