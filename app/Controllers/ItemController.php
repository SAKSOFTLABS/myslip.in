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
