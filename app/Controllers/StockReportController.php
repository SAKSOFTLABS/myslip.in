<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Item;
use App\Models\ItemGroup;
use App\Services\StockEngine;
use App\Services\ExportEngine;

class StockReportController extends Controller
{
    /**
     * Display Detailed Stock Report with Dashboard Summary & Filters
     */
    public function index(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $db = Database::getInstance();

        $this->ensureOpeningStockTables();

        // 1. Capture & Sanitize Filter Parameters
        $search = trim($this->request->input('search', ''));
        $groupId = (int)$this->request->input('group_id', 0);
        $stockStatus = trim($this->request->input('stock_status', 'all'));
        $datePreset = trim($this->request->input('date_preset', ''));
        $rawFromDate = $this->request->input('from_date');
        $rawToDate = $this->request->input('to_date');
        
        $minQty = ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null;
        $maxQty = ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null;
        $qtyCondition = trim($this->request->input('qty_condition', 'all'));

        $minValue = ($this->request->input('min_value') !== null && $this->request->input('min_value') !== '') ? (float)$this->request->input('min_value') : null;
        $maxValue = ($this->request->input('max_value') !== null && $this->request->input('max_value') !== '') ? (float)$this->request->input('max_value') : null;

        $sort = trim($this->request->input('sort', 'item_name'));
        $direction = strtolower(trim($this->request->input('direction', 'asc'))) === 'desc' ? 'desc' : 'asc';

        $perPage = (int)$this->request->input('per_page', 25);
        if (!in_array($perPage, [25, 50, 100], true)) {
            $perPage = 25;
        }
        $page = max(1, (int)$this->request->input('page', 1));

        // 2. Resolve Quick Date Range Presets
        $fromDate = '';
        $toDate = '';

        if (!empty($datePreset)) {
            switch ($datePreset) {
                case 'today':
                    $fromDate = date('Y-m-d');
                    $toDate = date('Y-m-d');
                    break;
                case 'this_week':
                    $fromDate = date('Y-m-d', strtotime('monday this week'));
                    $toDate = date('Y-m-d');
                    break;
                case 'this_month':
                    $fromDate = date('Y-m-01');
                    $toDate = date('Y-m-t');
                    break;
                case 'prev_month':
                    $fromDate = date('Y-m-01', strtotime('first day of last month'));
                    $toDate = date('Y-m-t', strtotime('last day of last month'));
                    break;
                case 'fy':
                    $m = (int)date('n');
                    $y = (int)date('Y');
                    $fyStart = ($m >= 4) ? $y : ($y - 1);
                    $fromDate = "{$fyStart}-04-01";
                    $toDate = ($fyStart + 1) . "-03-31";
                    break;
                case 'all_time':
                    $fromDate = '';
                    $toDate = '';
                    break;
            }
        } else {
            $fromDate = parseDateToDb($rawFromDate) ?: '';
            $toDate = parseDateToDb($rawToDate) ?: '';
        }

        // 3. Construct Queries & Build Dataset
        $queryResult = $this->buildStockReportDataset(
            $companyId,
            $search,
            $groupId,
            $stockStatus,
            $fromDate,
            $toDate,
            $minQty,
            $maxQty,
            $qtyCondition,
            $minValue,
            $maxValue,
            $sort,
            $direction,
            $perPage,
            $page
        );

        // Fetch groups for filter dropdown
        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        $this->view('reports.stock.index', [
            'pageTitle' => 'Stock Report & Inventory Valuation',
            'summaryStats' => $queryResult['summaryStats'],
            'items' => $queryResult['rows'],
            'totalRecords' => $queryResult['totalRecords'],
            'totalPages' => $queryResult['totalPages'],
            'currentPage' => $page,
            'perPage' => $perPage,
            'groups' => $groups,
            'filters' => [
                'search' => $search,
                'group_id' => $groupId,
                'stock_status' => $stockStatus,
                'date_preset' => $datePreset,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'min_qty' => $minQty,
                'max_qty' => $maxQty,
                'qty_condition' => $qtyCondition,
                'min_value' => $minValue,
                'max_value' => $maxValue,
                'sort' => $sort,
                'direction' => $direction
            ]
        ]);
    }

    /**
     * Export Full Filtered Stock Report to CSV / Excel
     */
    public function export(): void
    {
        $companyId = Session::getCompanyId();
        $companyName = Session::get('company_name', 'MYSLIP');

        $search = trim($this->request->input('search', ''));
        $groupId = (int)$this->request->input('group_id', 0);
        $stockStatus = trim($this->request->input('stock_status', 'all'));
        $datePreset = trim($this->request->input('date_preset', ''));
        $rawFromDate = $this->request->input('from_date');
        $rawToDate = $this->request->input('to_date');
        
        $minQty = ($this->request->input('min_qty') !== null && $this->request->input('min_qty') !== '') ? (float)$this->request->input('min_qty') : null;
        $maxQty = ($this->request->input('max_qty') !== null && $this->request->input('max_qty') !== '') ? (float)$this->request->input('max_qty') : null;
        $qtyCondition = trim($this->request->input('qty_condition', 'all'));

        $minValue = ($this->request->input('min_value') !== null && $this->request->input('min_value') !== '') ? (float)$this->request->input('min_value') : null;
        $maxValue = ($this->request->input('max_value') !== null && $this->request->input('max_value') !== '') ? (float)$this->request->input('max_value') : null;

        $sort = trim($this->request->input('sort', 'item_name'));
        $direction = strtolower(trim($this->request->input('direction', 'asc'))) === 'desc' ? 'desc' : 'asc';

        $fromDate = parseDateToDb($rawFromDate) ?: '';
        $toDate = parseDateToDb($rawToDate) ?: '';

        // Fetch without pagination limit
        $queryResult = $this->buildStockReportDataset(
            $companyId,
            $search,
            $groupId,
            $stockStatus,
            $fromDate,
            $toDate,
            $minQty,
            $maxQty,
            $qtyCondition,
            $minValue,
            $maxValue,
            $sort,
            $direction,
            null,
            null
        );

        $headers = [
            'Sl. No.',
            'Item Name',
            'Item Group',
            'Unit',
            'Opening Stock',
            'Stock In',
            'Stock Out',
            'Current Stock',
            'Stock Status',
            'Purchase Rate (₹)',
            'Stock Value (₹)'
        ];

        $csvRows = [];
        $totalStockQty = 0.000;
        $totalStockVal = 0.00;

        foreach ($queryResult['rows'] as $index => $row) {
            $totalStockQty += (float)$row['current_stock'];
            $totalStockVal += (float)$row['stock_value'];

            $statusText = 'In Stock';
            if ((float)$row['current_stock'] < 0) {
                $statusText = 'Negative Stock';
            } elseif ((float)$row['current_stock'] == 0) {
                $statusText = 'Out of Stock';
            } elseif ((float)$row['reorder_level'] > 0 && (float)$row['current_stock'] <= (float)$row['reorder_level']) {
                $statusText = 'Low Stock';
            }

            $csvRows[] = [
                $index + 1,
                $row['item_name'],
                $row['group_name'] ?: 'General',
                $row['unit_name'] ?: 'PCS',
                number_format((float)$row['opening_stock'], 3, '.', ''),
                number_format((float)$row['stock_in'], 3, '.', ''),
                number_format((float)$row['stock_out'], 3, '.', ''),
                number_format((float)$row['current_stock'], 3, '.', ''),
                $statusText,
                number_format((float)$row['purchase_rate'], 2, '.', ''),
                number_format((float)$row['stock_value'], 2, '.', '')
            ];
        }

        $summaryRow = [
            '', 'TOTAL', '', '',
            '', '', '',
            number_format($totalStockQty, 3, '.', ''),
            '', '',
            number_format($totalStockVal, 2, '.', '')
        ];

        $filename = 'stock_report_' . date('Ymd_His');
        ExportEngine::exportCsv($filename, $headers, $csvRows, $summaryRow);
    }

    /**
     * Display Detailed Stock History Ledger for a specific item
     */
    public function history(mixed $id = null): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $this->ensureOpeningStockTables();

        $itemId = (int)($id ?: $this->request->input('id') ?: $this->request->input('item_id'));
        if ($itemId <= 0) {
            $this->flash('danger', 'Please select an item to view its stock history.');
            $this->redirect('/reports/stock');
            return;
        }

        // 1. Verify Item & Tenant Isolation
        $item = $db->fetchOne(
            "SELECT i.*, 
                    COALESCE(ig.name, 'General') as group_name, 
                    COALESCE(u.short_name, 'PCS') as unit_name,
                    COALESCE(u.name, 'Pieces') as unit_full_name
             FROM `items` i
             LEFT JOIN `item_groups` ig ON i.group_id = ig.id
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE i.id = :item_id AND i.company_id = :comp_id AND i.is_deleted = 0",
            ['item_id' => $itemId, 'comp_id' => $companyId]
        );

        if (!$item) {
            $this->flash('danger', 'Selected item does not exist or has been removed.');
            $this->redirect('/reports/stock');
            return;
        }

        // 2. Filters
        $fromDate = parseDateToDb($this->request->input('from_date')) ?: '';
        $toDate = parseDateToDb($this->request->input('to_date')) ?: '';
        $txType = trim($this->request->input('tx_type', 'all'));
        $search = trim($this->request->input('search', ''));

        // 3. Calculate Opening Balance (Snapshot-anchored + in-FY movements before $fromDate)
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $snapId = $fyId > 0 ? StockEngine::getActiveOpeningSnapshotId($companyId, $fyId) : null;
        $openingBalance = 0.000;
        if ($fyId > 0 && $snapId !== null) {
            $openingBalance = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(`opening_qty`), 0) FROM `fy_opening_stock_batches`
                 WHERE `company_id` = :comp_id AND `snapshot_id` = :sid AND `item_id` = :item_id",
                ['comp_id' => $companyId, 'sid' => $snapId, 'item_id' => $itemId]
            );
        }
        if (!empty($fromDate)) {
            $preParams = ['comp_id' => $companyId, 'item_id' => $itemId, 'from_date' => $fromDate];
            $fyPreSql = '';
            if ($fyId > 0) {
                $fyPreSql = " AND `financial_year_id` = :fy_id";
                $preParams['fy_id'] = $fyId;
            }
            $openingBalance += (float)$db->fetchValue(
                "SELECT COALESCE(SUM(qty_in - qty_out), 0) 
                 FROM `stock_movements` 
                 WHERE `company_id` = :comp_id{$fyPreSql}
                   AND `item_id` = :item_id 
                   AND `transaction_date` < :from_date 
                   AND `is_cancelled` = 0",
                $preParams
            );
        }

        // 4. Fetch Ledger Movements Chronologically
        $sql = "SELECT 
                    sm.id,
                    sm.transaction_type,
                    sm.transaction_id,
                    sm.transaction_date,
                    sm.qty_in,
                    sm.qty_out,
                    sm.rate,
                    sm.total_value,
                    sm.remarks,
                    sm.created_at,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.purchase_number
                        WHEN sm.transaction_type = 'sale' THEN s.invoice_number
                        WHEN sm.transaction_type = 'opening' THEN COALESCE(ose.entry_number, 'OPN-ENTRY')
                        WHEN sm.transaction_type = 'sales_return' THEN sr.return_number
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.return_number
                        ELSE CONCAT(UCASE(sm.transaction_type), '-', sm.transaction_id)
                    END as voucher_number,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.supplier_invoice_number
                        WHEN sm.transaction_type = 'sale' THEN s.reference_no
                        WHEN sm.transaction_type = 'opening' THEN ose.notes
                        WHEN sm.transaction_type = 'sales_return' THEN sr.reason
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.reason
                        ELSE sm.remarks
                    END as reference_number,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.vendor_name
                        WHEN sm.transaction_type = 'sale' THEN s.customer_name
                        WHEN sm.transaction_type = 'opening' THEN 'Initial Opening Stock'
                        WHEN sm.transaction_type = 'sales_return' THEN sr.customer_name
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.vendor_name
                        ELSE 'Internal Stock'
                    END as party_name,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN u_p.full_name
                        WHEN sm.transaction_type = 'sale' THEN u_s.full_name
                        WHEN sm.transaction_type = 'opening' THEN u_ose.full_name
                        ELSE 'System'
                    END as created_by_name,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN CONCAT('/purchases/view/', p.id)
                        WHEN sm.transaction_type = 'sale' THEN CONCAT('/sales/view/', s.id)
                        WHEN sm.transaction_type = 'opening' AND ose.id IS NOT NULL THEN CONCAT('/settings/opening-stock/view/', ose.id)
                        WHEN sm.transaction_type = 'sales_return' THEN '/returns'
                        WHEN sm.transaction_type = 'purchase_return' THEN '/returns'
                        ELSE NULL
                    END as voucher_view_url,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN CONCAT('/purchases/edit/', p.id)
                        WHEN sm.transaction_type = 'sale' THEN CONCAT('/sales/edit/', s.id)
                        WHEN sm.transaction_type = 'opening' AND ose.id IS NOT NULL THEN CONCAT('/settings/opening-stock/edit/', ose.id)
                        ELSE NULL
                    END as voucher_edit_url
                FROM `stock_movements` sm
                LEFT JOIN `purchases` p ON sm.transaction_type = 'purchase' AND sm.transaction_id = p.id
                LEFT JOIN `sales` s ON sm.transaction_type = 'sale' AND sm.transaction_id = s.id
                LEFT JOIN `opening_stock_entries` ose ON sm.transaction_type = 'opening' AND sm.transaction_id = ose.id
                LEFT JOIN `sales_returns` sr ON sm.transaction_type = 'sales_return' AND sm.transaction_id = sr.id
                LEFT JOIN `purchase_returns` pr ON sm.transaction_type = 'purchase_return' AND sm.transaction_id = pr.id
                LEFT JOIN `users` u_p ON p.created_by = u_p.id
                LEFT JOIN `users` u_s ON s.created_by = u_s.id
                LEFT JOIN `users` u_ose ON ose.created_by = u_ose.id
                WHERE sm.company_id = :comp_id 
                  AND sm.item_id = :item_id 
                  AND sm.is_cancelled = 0";

        $params = ['comp_id' => $companyId, 'item_id' => $itemId];
        if ($fyId > 0) {
            $sql .= " AND sm.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($fromDate)) {
            $sql .= " AND sm.transaction_date >= :from_date";
            $params['from_date'] = $fromDate;
        }

        if (!empty($toDate)) {
            $sql .= " AND sm.transaction_date <= :to_date";
            $params['to_date'] = $toDate;
        }

        if (!empty($txType) && $txType !== 'all') {
            $sql .= " AND sm.transaction_type = :tx_type";
            $params['tx_type'] = $txType;
        }

        if (!empty($search)) {
            $sql .= " AND (
                p.purchase_number LIKE :search1 OR 
                s.invoice_number LIKE :search2 OR 
                ose.entry_number LIKE :search3 OR 
                p.vendor_name LIKE :search4 OR 
                s.customer_name LIKE :search5 OR 
                sm.remarks LIKE :search6
            )";
            $searchWildcard = "%{$search}%";
            $params['search1'] = $searchWildcard;
            $params['search2'] = $searchWildcard;
            $params['search3'] = $searchWildcard;
            $params['search4'] = $searchWildcard;
            $params['search5'] = $searchWildcard;
            $params['search6'] = $searchWildcard;
        }

        $sql .= " ORDER BY sm.transaction_date ASC, sm.id ASC";
        $movements = $db->fetchAll($sql, $params);

        // 5. Calculate Running Balance
        $runningBalance = $openingBalance;
        $totalIn = 0.000;
        $totalOut = 0.000;
        $totalInVal = 0.00;
        $totalOutVal = 0.00;

        foreach ($movements as &$m) {
            $in = (float)$m['qty_in'];
            $out = (float)$m['qty_out'];
            $totalIn += $in;
            $totalOut += $out;

            if ($in > 0) {
                $totalInVal += (float)$m['total_value'];
            } else {
                $totalOutVal += (float)$m['total_value'];
            }

            $runningBalance += ($in - $out);
            $m['running_balance'] = $runningBalance;
        }
        unset($m);

        // Live stock & valuation info
        $currentStock = StockEngine::getItemStock($companyId, $itemId);
        $costRate = StockEngine::getItemCostRate($companyId, $itemId);
        $stockValue = round($currentStock * $costRate, 2);

        $this->view('reports.stock.history', [
            'pageTitle' => 'Stock History: ' . $item['name'],
            'item' => $item,
            'movements' => $movements,
            'openingBalance' => $openingBalance,
            'closingBalance' => $runningBalance,
            'totalIn' => $totalIn,
            'totalOut' => $totalOut,
            'currentStock' => $currentStock,
            'costRate' => $costRate,
            'stockValue' => $stockValue,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'tx_type' => $txType,
                'search' => $search
            ]
        ]);
    }

    /**
     * Export Item Stock History to CSV / Excel
     */
    public function exportHistory(mixed $id = null): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $this->ensureOpeningStockTables();

        $itemId = (int)($id ?: $this->request->input('id') ?: $this->request->input('item_id'));
        if ($itemId <= 0) {
            $this->redirect('/reports/stock');
            return;
        }

        $item = $db->fetchOne("SELECT * FROM `items` WHERE id = :id AND company_id = :comp_id", [
            'id' => $itemId,
            'comp_id' => $companyId
        ]);

        if (!$item) {
            $this->redirect('/reports/stock');
            return;
        }

        $fromDate = parseDateToDb($this->request->input('from_date')) ?: '';
        $toDate = parseDateToDb($this->request->input('to_date')) ?: '';
        $txType = trim($this->request->input('tx_type', 'all'));
        $search = trim($this->request->input('search', ''));

        $openingBalance = 0.000;
        if (!empty($fromDate)) {
            $openingBalance = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(qty_in - qty_out), 0) 
                 FROM `stock_movements` 
                 WHERE `company_id` = :comp_id 
                   AND `item_id` = :item_id 
                   AND `transaction_date` < :from_date 
                   AND `is_cancelled` = 0",
                ['comp_id' => $companyId, 'item_id' => $itemId, 'from_date' => $fromDate]
            );
        }

        $sql = "SELECT 
                    sm.transaction_type,
                    sm.transaction_date,
                    sm.qty_in,
                    sm.qty_out,
                    sm.rate,
                    sm.total_value,
                    sm.remarks,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.purchase_number
                        WHEN sm.transaction_type = 'sale' THEN s.invoice_number
                        WHEN sm.transaction_type = 'opening' THEN COALESCE(ose.entry_number, 'OPN-ENTRY')
                        WHEN sm.transaction_type = 'sales_return' THEN sr.return_number
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.return_number
                        ELSE CONCAT(UCASE(sm.transaction_type), '-', sm.transaction_id)
                    END as voucher_number,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.supplier_invoice_number
                        WHEN sm.transaction_type = 'sale' THEN s.reference_no
                        WHEN sm.transaction_type = 'opening' THEN ose.notes
                        WHEN sm.transaction_type = 'sales_return' THEN sr.reason
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.reason
                        ELSE sm.remarks
                    END as reference_number,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN p.vendor_name
                        WHEN sm.transaction_type = 'sale' THEN s.customer_name
                        WHEN sm.transaction_type = 'opening' THEN 'Initial Opening Stock'
                        WHEN sm.transaction_type = 'sales_return' THEN sr.customer_name
                        WHEN sm.transaction_type = 'purchase_return' THEN pr.vendor_name
                        ELSE 'Internal Stock'
                    END as party_name,
                    CASE 
                        WHEN sm.transaction_type = 'purchase' THEN u_p.full_name
                        WHEN sm.transaction_type = 'sale' THEN u_s.full_name
                        WHEN sm.transaction_type = 'opening' THEN u_ose.full_name
                        ELSE 'System'
                    END as created_by_name
                FROM `stock_movements` sm
                LEFT JOIN `purchases` p ON sm.transaction_type = 'purchase' AND sm.transaction_id = p.id
                LEFT JOIN `sales` s ON sm.transaction_type = 'sale' AND sm.transaction_id = s.id
                LEFT JOIN `opening_stock_entries` ose ON sm.transaction_type = 'opening' AND sm.transaction_id = ose.id
                LEFT JOIN `sales_returns` sr ON sm.transaction_type = 'sales_return' AND sm.transaction_id = sr.id
                LEFT JOIN `purchase_returns` pr ON sm.transaction_type = 'purchase_return' AND sm.transaction_id = pr.id
                LEFT JOIN `users` u_p ON p.created_by = u_p.id
                LEFT JOIN `users` u_s ON s.created_by = u_s.id
                LEFT JOIN `users` u_ose ON ose.created_by = u_ose.id
                WHERE sm.company_id = :comp_id 
                  AND sm.item_id = :item_id 
                  AND sm.is_cancelled = 0";

        $params = ['comp_id' => $companyId, 'item_id' => $itemId];
        if ($fyId > 0) {
            $sql .= " AND sm.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if (!empty($fromDate)) {
            $sql .= " AND sm.transaction_date >= :from_date";
            $params['from_date'] = $fromDate;
        }
        if (!empty($toDate)) {
            $sql .= " AND sm.transaction_date <= :to_date";
            $params['to_date'] = $toDate;
        }
        if (!empty($txType) && $txType !== 'all') {
            $sql .= " AND sm.transaction_type = :tx_type";
            $params['tx_type'] = $txType;
        }

        $sql .= " ORDER BY sm.transaction_date ASC, sm.id ASC";
        $movements = $db->fetchAll($sql, $params);

        $headers = [
            'Date',
            'Transaction Type',
            'Voucher #',
            'Reference #',
            'Party Name',
            'Stock In',
            'Stock Out',
            'Running Balance',
            'Rate (₹)',
            'Stock Value (₹)',
            'Created By'
        ];

        $csvRows = [];
        $runningBalance = $openingBalance;

        if (!empty($fromDate)) {
            $csvRows[] = [
                formatDate($fromDate),
                'OPENING BALANCE',
                '-',
                '-',
                'Balance B/F',
                '-',
                '-',
                number_format($openingBalance, 3, '.', ''),
                '-',
                '-',
                'System'
            ];
        }

        foreach ($movements as $m) {
            $in = (float)$m['qty_in'];
            $out = (float)$m['qty_out'];
            $runningBalance += ($in - $out);

            $csvRows[] = [
                formatDate($m['transaction_date']),
                strtoupper(str_replace('_', ' ', $m['transaction_type'])),
                $m['voucher_number'],
                $m['reference_number'] ?: '-',
                $m['party_name'] ?: '-',
                $in > 0 ? number_format($in, 3, '.', '') : '0.000',
                $out > 0 ? number_format($out, 3, '.', '') : '0.000',
                number_format($runningBalance, 3, '.', ''),
                number_format((float)$m['rate'], 2, '.', ''),
                number_format((float)$m['total_value'], 2, '.', ''),
                $m['created_by_name'] ?: 'Admin'
            ];
        }

        $filename = 'stock_history_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $item['name']) . '_' . date('Ymd');
        ExportEngine::exportCsv($filename, $headers, $csvRows);
    }

    /**
     * Helper to build and query Stock Report dataset with full filters and summary KPIs
     */
    private function buildStockReportDataset(
        int $companyId,
        string $search,
        int $groupId,
        string $stockStatus,
        string $fromDate,
        string $toDate,
        ?float $minQty,
        ?float $maxQty,
        string $qtyCondition,
        ?float $minValue,
        ?float $maxValue,
        string $sort,
        string $direction,
        ?int $limit,
        ?int $page
    ): array {
        $db = Database::getInstance();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $snapId = $fyId > 0 ? StockEngine::getActiveOpeningSnapshotId($companyId, $fyId) : null;
        $params = ['comp_id_main' => $companyId];

        // 1. Opening stock expression (Snapshot-anchored for carried-forward FYs!)
        if ($fyId > 0 && $snapId !== null) {
            $snapExpr = "(SELECT COALESCE(SUM(osb.opening_qty), 0) FROM `fy_opening_stock_batches` osb WHERE osb.item_id = i.id AND osb.company_id = :comp_id_osb AND osb.snapshot_id = :snap_id_osb)";
            $params['comp_id_osb'] = $companyId;
            $params['snap_id_osb'] = $snapId;
            if (!empty($fromDate)) {
                $openingExpr = "({$snapExpr} + (SELECT COALESCE(SUM(sm_pre.qty_in - sm_pre.qty_out), 0) FROM `stock_movements` sm_pre WHERE sm_pre.item_id = i.id AND sm_pre.company_id = :comp_id_open AND sm_pre.financial_year_id = :fy_open AND sm_pre.transaction_date < :from_date_open AND sm_pre.is_cancelled = 0))";
                $params['comp_id_open'] = $companyId;
                $params['fy_open'] = $fyId;
                $params['from_date_open'] = $fromDate;
            } else {
                $openingExpr = $snapExpr;
            }
        } elseif (!empty($fromDate)) {
            $fyOpenSql = $fyId > 0 ? " AND sm_pre.financial_year_id = :fy_open" : "";
            if ($fyId > 0) $params['fy_open'] = $fyId;
            $openingExpr = "(SELECT COALESCE(SUM(sm_pre.qty_in - sm_pre.qty_out), 0) 
                             FROM `stock_movements` sm_pre 
                             WHERE sm_pre.item_id = i.id 
                               AND sm_pre.company_id = :comp_id_open{$fyOpenSql}
                               AND sm_pre.transaction_date < :from_date_open 
                               AND sm_pre.is_cancelled = 0)";
            $params['comp_id_open'] = $companyId;
            $params['from_date_open'] = $fromDate;
        } else {
            $fyOpenSql = $fyId > 0 ? " AND sm_pre.financial_year_id = :fy_open" : "";
            if ($fyId > 0) $params['fy_open'] = $fyId;
            $openingExpr = "COALESCE((SELECT SUM(sm_pre.qty_in) 
                                      FROM `stock_movements` sm_pre 
                                      WHERE sm_pre.item_id = i.id 
                                        AND sm_pre.company_id = :comp_id_open{$fyOpenSql}
                                        AND sm_pre.transaction_type = 'opening' 
                                        AND sm_pre.is_cancelled = 0), i.opening_stock, 0)";
            $params['comp_id_open'] = $companyId;
        }

        // 2. Stock In expression (Strictly isolated to active Financial Year)
        $inWhere = "sm_in.item_id = i.id AND sm_in.company_id = :comp_id_in AND sm_in.is_cancelled = 0";
        $params['comp_id_in'] = $companyId;
        if ($fyId > 0) {
            $inWhere .= " AND sm_in.financial_year_id = :fy_in";
            $params['fy_in'] = $fyId;
        }
        if (!empty($fromDate) && !empty($toDate)) {
            $inWhere .= " AND sm_in.transaction_date >= :from_date_in AND sm_in.transaction_date <= :to_date_in";
            $params['from_date_in'] = $fromDate;
            $params['to_date_in'] = $toDate;
        } elseif (!empty($fromDate)) {
            $inWhere .= " AND sm_in.transaction_date >= :from_date_in";
            $params['from_date_in'] = $fromDate;
        } elseif (!empty($toDate)) {
            $inWhere .= " AND sm_in.transaction_date <= :to_date_in";
            $params['to_date_in'] = $toDate;
        } else {
            $inWhere .= " AND sm_in.transaction_type != 'opening'";
        }
        $stockInExpr = "(SELECT COALESCE(SUM(sm_in.qty_in), 0) FROM `stock_movements` sm_in WHERE {$inWhere})";

        // 3. Stock Out expression (Strictly isolated to active Financial Year)
        $outWhere = "sm_out.item_id = i.id AND sm_out.company_id = :comp_id_out AND sm_out.is_cancelled = 0";
        $params['comp_id_out'] = $companyId;
        if ($fyId > 0) {
            $outWhere .= " AND sm_out.financial_year_id = :fy_out";
            $params['fy_out'] = $fyId;
        }
        if (!empty($fromDate) && !empty($toDate)) {
            $outWhere .= " AND sm_out.transaction_date >= :from_date_out AND sm_out.transaction_date <= :to_date_out";
            $params['from_date_out'] = $fromDate;
            $params['to_date_out'] = $toDate;
        } elseif (!empty($fromDate)) {
            $outWhere .= " AND sm_out.transaction_date >= :from_date_out";
            $params['from_date_out'] = $fromDate;
        } elseif (!empty($toDate)) {
            $outWhere .= " AND sm_out.transaction_date <= :to_date_out";
            $params['to_date_out'] = $toDate;
        }
        $stockOutExpr = "(SELECT COALESCE(SUM(sm_out.qty_out), 0) FROM `stock_movements` sm_out WHERE {$outWhere})";

        // 4. Valuation Rate expression (WAC from inward movements -> latest purchase bill -> item master purchase_rate)
        $params['comp_id_wac'] = $companyId;
        $params['comp_id_latest_pi'] = $companyId;
        $valuationRateExpr = "COALESCE(
            NULLIF((SELECT ROUND(SUM(total_value) / SUM(qty_in), 2) FROM `stock_movements` sm_wac WHERE sm_wac.item_id = i.id AND sm_wac.company_id = :comp_id_wac AND sm_wac.qty_in > 0 AND sm_wac.is_cancelled = 0), 0),
            NULLIF((SELECT pi.rate FROM `purchase_items` pi WHERE pi.item_id = i.id AND pi.company_id = :comp_id_latest_pi ORDER BY pi.id DESC LIMIT 1), 0),
            NULLIF(i.purchase_rate, 0),
            0.00
        )";

        // 5. Item master filtering
        $innerWhere = "i.company_id = :comp_id_main AND i.is_deleted = 0";
        if ($groupId > 0) {
            $innerWhere .= " AND i.group_id = :filter_group_id";
            $params['filter_group_id'] = $groupId;
        }

        if (!empty($search)) {
            $innerWhere .= " AND (i.name LIKE :search_name OR i.code LIKE :search_code OR i.barcode LIKE :search_barcode)";
            $wildcard = "%{$search}%";
            $params['search_name'] = $wildcard;
            $params['search_code'] = $wildcard;
            $params['search_barcode'] = $wildcard;
        }

        // Outer conditions on calculated stock metrics
        $outerConditions = [];

        if ($stockStatus === 'in_stock') {
            $outerConditions[] = "(current_stock > 0 AND (reorder_level <= 0 OR current_stock > reorder_level))";
        } elseif ($stockStatus === 'low_stock') {
            $outerConditions[] = "(current_stock > 0 AND current_stock <= reorder_level AND reorder_level > 0)";
        } elseif ($stockStatus === 'out_of_stock') {
            $outerConditions[] = "current_stock = 0";
        } elseif ($stockStatus === 'negative_stock') {
            $outerConditions[] = "current_stock < 0";
        }

        if ($qtyCondition === 'below_reorder') {
            $outerConditions[] = "(current_stock <= reorder_level AND reorder_level > 0)";
        } elseif ($qtyCondition === 'zero_stock') {
            $outerConditions[] = "current_stock = 0";
        } elseif ($qtyCondition === 'negative_stock') {
            $outerConditions[] = "current_stock < 0";
        } elseif ($qtyCondition === 'positive_stock') {
            $outerConditions[] = "current_stock > 0";
        }

        if ($minQty !== null) {
            $outerConditions[] = "current_stock >= :filter_min_qty";
            $params['filter_min_qty'] = $minQty;
        }
        if ($maxQty !== null) {
            $outerConditions[] = "current_stock <= :filter_max_qty";
            $params['filter_max_qty'] = $maxQty;
        }

        if ($minValue !== null) {
            $outerConditions[] = "stock_value >= :filter_min_val";
            $params['filter_min_val'] = $minValue;
        }
        if ($maxValue !== null) {
            $outerConditions[] = "stock_value <= :filter_max_val";
            $params['filter_max_val'] = $maxValue;
        }

        $outerWhereSql = !empty($outerConditions) ? " WHERE " . implode(" AND ", $outerConditions) : "";

        // Base subquery projecting all stock metrics
        $subquery = "
            SELECT 
                stock_metrics.*,
                (stock_metrics.opening_stock + stock_metrics.stock_in - stock_metrics.stock_out) as current_stock,
                0.000 as reserved_stock,
                (stock_metrics.opening_stock + stock_metrics.stock_in - stock_metrics.stock_out) as available_stock,
                ROUND((stock_metrics.opening_stock + stock_metrics.stock_in - stock_metrics.stock_out) * stock_metrics.purchase_rate, 2) as stock_value
            FROM (
                SELECT 
                    i.id,
                    i.code as item_code,
                    i.name as item_name,
                    i.barcode,
                    COALESCE(i.reorder_level, 0.000) as reorder_level,
                    i.min_stock,
                    i.max_stock,
                    COALESCE(ig.name, 'General') as group_name,
                    COALESCE(u.short_name, 'PCS') as unit_name,
                    {$openingExpr} as opening_stock,
                    {$stockInExpr} as stock_in,
                    {$stockOutExpr} as stock_out,
                    {$valuationRateExpr} as purchase_rate
                FROM `items` i
                LEFT JOIN `item_groups` ig ON i.group_id = ig.id
                LEFT JOIN `units` u ON i.unit_id = u.id
                WHERE {$innerWhere}
            ) as stock_metrics
        ";

        // Summary Statistics Query
        $summarySql = "SELECT 
                           COUNT(*) as total_items,
                           COALESCE(SUM(CASE WHEN current_stock > 0 AND (reorder_level <= 0 OR current_stock > reorder_level) THEN 1 ELSE 0 END), 0) as in_stock_items,
                           COALESCE(SUM(CASE WHEN current_stock = 0 THEN 1 ELSE 0 END), 0) as out_of_stock_items,
                           COALESCE(SUM(CASE WHEN current_stock > 0 AND current_stock <= reorder_level AND reorder_level > 0 THEN 1 ELSE 0 END), 0) as low_stock_items,
                           COALESCE(SUM(CASE WHEN current_stock < 0 THEN 1 ELSE 0 END), 0) as negative_stock_items,
                           COALESCE(SUM(current_stock), 0) as total_qty,
                           COALESCE(SUM(stock_value), 0) as total_value
                       FROM ({$subquery}) as stock_data
                       {$outerWhereSql}";

        $summaryStats = $db->fetchOne($summarySql, $params) ?: [
            'total_items' => 0,
            'in_stock_items' => 0,
            'out_of_stock_items' => 0,
            'low_stock_items' => 0,
            'negative_stock_items' => 0,
            'total_qty' => 0,
            'total_value' => 0
        ];

        $totalRecords = (int)$summaryStats['total_items'];

        // Sorting
        $allowedSorts = [
            'item_name' => 'stock_data.item_name',
            'item_code' => 'stock_data.item_code',
            'group_name' => 'stock_data.group_name',
            'opening_stock' => 'stock_data.opening_stock',
            'stock_in' => 'stock_data.stock_in',
            'stock_out' => 'stock_data.stock_out',
            'current_stock' => 'stock_data.current_stock',
            'reorder_level' => 'stock_data.reorder_level',
            'purchase_rate' => 'stock_data.purchase_rate',
            'stock_value' => 'stock_data.stock_value'
        ];
        $sortCol = $allowedSorts[$sort] ?? 'stock_data.item_name';
        $sortDir = (strtolower($direction) === 'desc') ? 'DESC' : 'ASC';

        $dataSql = "SELECT stock_data.* FROM ({$subquery}) as stock_data {$outerWhereSql} ORDER BY {$sortCol} {$sortDir}";

        if ($limit !== null && $page !== null) {
            $offset = ($page - 1) * $limit;
            $dataSql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
        }

        $rows = $db->fetchAll($dataSql, $params);
        $totalPages = $limit ? (int)ceil($totalRecords / $limit) : 1;

        return [
            'summaryStats' => $summaryStats,
            'rows' => $rows,
            'totalRecords' => $totalRecords,
            'totalPages' => max(1, $totalPages)
        ];
    }

    /**
     * Ensure opening stock tables exist to avoid missing table SQL errors
     */
    private function ensureOpeningStockTables(): void
    {
        try {
            $db = Database::getInstance();
            $db->execute("CREATE TABLE IF NOT EXISTS `opening_stock_entries` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `company_id` INT UNSIGNED NOT NULL,
                `financial_year_id` INT UNSIGNED NOT NULL,
                `entry_number` VARCHAR(50) NOT NULL,
                `entry_date` DATE NOT NULL,
                `total_items` INT UNSIGNED NOT NULL DEFAULT 0,
                `total_qty` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
                `total_value` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
                `notes` TEXT NULL,
                `created_by` INT UNSIGNED NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ose_comp_fy` (`company_id`, `financial_year_id`),
                INDEX `idx_ose_date` (`entry_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

            $db->execute("CREATE TABLE IF NOT EXISTS `opening_stock_entry_items` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `opening_stock_entry_id` INT UNSIGNED NOT NULL,
                `company_id` INT UNSIGNED NOT NULL,
                `item_id` INT UNSIGNED NOT NULL,
                `previous_stock` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
                `quantity` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
                `new_stock` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
                `rate` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
                `total_value` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
                INDEX `idx_osei_entry` (`opening_stock_entry_id`),
                INDEX `idx_osei_item` (`item_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        } catch (\Throwable $e) {
            // Ignore if already created or insufficient DDL privileges
        }
    }
}
