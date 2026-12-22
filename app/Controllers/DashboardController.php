<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Sale;
use App\Models\Purchase;
use App\Models\Customer;
use App\Models\Vendor;
use App\Models\Item;
use App\Services\StockEngine;
use App\Services\SettlementEngine;

class DashboardController extends Controller
{
    public function index(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $db = Database::getInstance();
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $monthEnd = date('Y-m-t');
        $fyStart = Session::getFinancialYearStart();
        $fyEnd = Session::getFinancialYearEnd();

        // If viewing a historical/non-current FY where today falls outside [fyStart, fyEnd],
        // anchor monthly window to the final month of that FY so KPIs & charts stay meaningful!
        $fyFilterSql = $fyId > 0 ? " AND `financial_year_id` = :fy_id" : "";
        $fyParam = $fyId > 0 ? ['fy_id' => $fyId] : [];
        if ($fyStart && $fyEnd && ($today < $fyStart || $today > $fyEnd)) {
            $monthStart = date('Y-m-01', strtotime($fyEnd));
            $monthEnd = $fyEnd;
        }

        // 1. KPI Stats (Strictly isolated to active Financial Year)
        // Today's Sales
        $todaySales = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(grand_total), 0) FROM `sales` WHERE `company_id` = :comp_id{$fyFilterSql} AND `invoice_date` = :today AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'today' => $today], $fyParam)
        );

        // Today's Purchase
        $todayPurchase = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(grand_total), 0) FROM `purchases` WHERE `company_id` = :comp_id{$fyFilterSql} AND `purchase_date` = :today AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'today' => $today], $fyParam)
        );

        // Today's Receipts
        $todayReceipts = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM `receipts` WHERE `company_id` = :comp_id{$fyFilterSql} AND `receipt_date` = :today AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'today' => $today], $fyParam)
        );

        // Today's Payments
        $todayPayments = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM `payments` WHERE `company_id` = :comp_id{$fyFilterSql} AND `payment_date` = :today AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'today' => $today], $fyParam)
        );

        // This Month Sales & Purchases (scoped to active FY)
        $monthSales = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(grand_total), 0) FROM `sales` WHERE `company_id` = :comp_id{$fyFilterSql} AND `invoice_date` BETWEEN :start AND :end AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        $monthPurchase = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(grand_total), 0) FROM `purchases` WHERE `company_id` = :comp_id{$fyFilterSql} AND `purchase_date` BETWEEN :start AND :end AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        // Outstanding Receivables & Payables (FY-aware)
        $receivables = SettlementEngine::getCompanyReceivableTotal((int)$companyId, $fyId > 0 ? $fyId : null);
        $payables = SettlementEngine::getCompanyPayableTotal((int)$companyId, $fyId > 0 ? $fyId : null);

        // Current Stock Value (FY-aware & snapshot-anchored)
        $stockValue = StockEngine::getTotalStockAssetValue($companyId, $fyId > 0 ? $fyId : null);

        // Month Gross Profit Calculation (Scoped to active FY)
        $sFyFilter = $fyId > 0 ? " AND s.financial_year_id = :fy_id" : "";
        $srFyFilter = $fyId > 0 ? " AND sr.financial_year_id = :fy_id" : "";
        $cogs = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(si.quantity * CASE WHEN si.cost_rate > 0 THEN si.cost_rate ELSE COALESCE(NULLIF(i.purchase_rate, 0), 0) END), 0) 
             FROM `sales_items` si
             JOIN `sales` s ON si.sale_id = s.id
             LEFT JOIN `items` i ON si.item_id = i.id
             WHERE s.company_id = :comp_id{$sFyFilter} AND s.invoice_date BETWEEN :start AND :end AND s.status = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        $monthTaxableSales = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(taxable_amount), 0) 
             FROM `sales` 
             WHERE `company_id` = :comp_id{$fyFilterSql} AND `invoice_date` BETWEEN :start AND :end AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        $monthSalesReturns = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(taxable_amount), 0) 
             FROM `sales_returns` 
             WHERE `company_id` = :comp_id{$fyFilterSql} AND `return_date` BETWEEN :start AND :end AND `status` = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        $monthReturnCogs = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(sri.quantity * CASE WHEN si.cost_rate > 0 THEN si.cost_rate ELSE COALESCE(NULLIF(i.purchase_rate, 0), 0) END), 0)
             FROM `sales_return_items` sri
             JOIN `sales_returns` sr ON sri.sales_return_id = sr.id
             LEFT JOIN `sales_items` si ON sr.original_sale_id = si.sale_id AND sri.item_id = si.item_id
             LEFT JOIN `items` i ON sri.item_id = i.id
             WHERE sr.company_id = :comp_id{$srFyFilter} AND sr.return_date BETWEEN :start AND :end AND sr.status = 'active'",
            array_merge(['comp_id' => $companyId, 'start' => $monthStart, 'end' => $monthEnd], $fyParam)
        );

        $netSales = max(0, $monthTaxableSales - $monthSalesReturns);
        $netCogs = max(0, $cogs - $monthReturnCogs);
        $monthProfit = $netSales - $netCogs;
        $monthProfitMargin = $netSales > 0 ? round(($monthProfit / $netSales) * 100, 1) : 0.0;

        // 2. Recent Sales & Purchases (Respecting Phase 8 record scope & permissions)
        $restrictions = \App\Services\PermissionService::getRestrictions();
        $isOwnOnly = ($restrictions['record_scope'] ?? 'all') === 'own';
        $allowedCustIds = $restrictions['allowed_customer_ids'] ?? [];

        $saleModel = new Sale();
        $recentSales = [];
        if (\App\Services\PermissionService::can(null, 'sales.view')) {
            $sFilters = ['limit' => 5];
            if ($isOwnOnly) $sFilters['created_by'] = Session::getUserId();
            if (!empty($allowedCustIds)) $sFilters['allowed_customer_ids'] = $allowedCustIds;
            $recentSales = $saleModel->getSalesList($sFilters);
        }

        $purchaseModel = new Purchase();
        $recentPurchases = [];
        if (\App\Services\PermissionService::can(null, 'purchases.view')) {
            $pFilters = ['limit' => 5];
            if ($isOwnOnly) $pFilters['created_by'] = Session::getUserId();
            $recentPurchases = $purchaseModel->getPurchaseList($pFilters);
        }

        // Mask restricted KPIs server-side
        $canViewFinancialKpis = \App\Services\PermissionService::can(null, 'dashboard.view_financial_kpis');
        $canViewProfitKpis = \App\Services\PermissionService::canAny(null, ['dashboard.view_profit_kpis', 'sales.view_profit_margin']);
        $canViewStockValuation = \App\Services\PermissionService::can(null, 'items.view_stock_valuation');

        if (!$canViewStockValuation) {
            $stockValue = 0.00;
        }
        if (!$canViewProfitKpis) {
            $monthProfit = 0.00;
            $monthProfitMargin = 0.0;
        }
        if (!$canViewFinancialKpis) {
            $receivables = 0.00;
            $payables = 0.00;
        }

        // 3. Low Stock Items (FY-aware & snapshot-anchored)
        $snapId = $fyId > 0 ? StockEngine::getActiveOpeningSnapshotId((int)$companyId, $fyId) : null;
        if ($fyId > 0 && $snapId !== null) {
            $lowStockExpr = "(COALESCE((SELECT SUM(osb.opening_qty) FROM `fy_opening_stock_batches` osb WHERE osb.item_id = i.id AND osb.company_id = :cid_osb AND osb.snapshot_id = :sid_osb), 0) + COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :cid_sm AND sm.financial_year_id = :fy_sm AND sm.is_cancelled = 0), 0))";
            $lowStockParams = ['cid_osb' => $companyId, 'sid_osb' => $snapId, 'cid_sm' => $companyId, 'fy_sm' => $fyId, 'comp_id' => $companyId];
        } elseif ($fyId > 0) {
            $lowStockExpr = "COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :cid_sm AND sm.financial_year_id = :fy_sm AND sm.is_cancelled = 0), 0)";
            $lowStockParams = ['cid_sm' => $companyId, 'fy_sm' => $fyId, 'comp_id' => $companyId];
        } else {
            $lowStockExpr = "COALESCE((SELECT SUM(qty_in - qty_out) FROM `stock_movements` sm WHERE sm.item_id = i.id AND sm.company_id = :cid_sm AND sm.is_cancelled = 0), 0)";
            $lowStockParams = ['cid_sm' => $companyId, 'comp_id' => $companyId];
        }
        $lowStockItems = $db->fetchAll(
            "SELECT i.id, i.name, i.code, i.reorder_level, u.short_name as unit_name,
                    {$lowStockExpr} as current_stock
             FROM `items` i
             LEFT JOIN `units` u ON i.unit_id = u.id
             WHERE i.company_id = :comp_id AND i.is_deleted = 0
             HAVING current_stock <= i.reorder_level
             ORDER BY current_stock ASC LIMIT 6",
            $lowStockParams
        );

        // 4. Monthly Trend Data (Last 6 Months within Active FY) for Chart.js
        $monthlyLabels = [];
        $monthlySalesData = [];
        $monthlyPurchasesData = [];
        $chartAnchorTs = ($fyEnd && $today > $fyEnd) ? strtotime($fyEnd) : time();

        for ($i = 5; $i >= 0; $i--) {
            $mStart = date('Y-m-01', strtotime("-{$i} month", $chartAnchorTs));
            $mEnd = date('Y-m-t', strtotime("-{$i} month", $chartAnchorTs));
            $mLabel = date('M Y', strtotime("-{$i} month", $chartAnchorTs));

            $monthlyLabels[] = $mLabel;

            $sVal = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(grand_total), 0) FROM `sales` WHERE `company_id` = :comp_id{$fyFilterSql} AND `invoice_date` BETWEEN :st AND :en AND `status` = 'active'",
                array_merge(['comp_id' => $companyId, 'st' => $mStart, 'en' => $mEnd], $fyParam)
            );
            $pVal = (float)$db->fetchValue(
                "SELECT COALESCE(SUM(grand_total), 0) FROM `purchases` WHERE `company_id` = :comp_id{$fyFilterSql} AND `purchase_date` BETWEEN :st AND :en AND `status` = 'active'",
                array_merge(['comp_id' => $companyId, 'st' => $mStart, 'en' => $mEnd], $fyParam)
            );

            $monthlySalesData[] = $sVal;
            $monthlyPurchasesData[] = $pVal;
        }

        $this->view('dashboard.index', [
            'pageTitle' => 'Dashboard Overview',
            'stats' => [
                'todaySales' => $todaySales,
                'todayPurchase' => $todayPurchase,
                'todayReceipts' => $todayReceipts,
                'todayPayments' => $todayPayments,
                'monthSales' => $monthSales,
                'monthPurchase' => $monthPurchase,
                'receivables' => $receivables,
                'payables' => $payables,
                'stockValue' => $stockValue,
                'monthProfit' => $monthProfit,
                'monthProfitMargin' => $monthProfitMargin,
                'netSales' => $netSales
            ],
            'recentSales' => $recentSales,
            'recentPurchases' => $recentPurchases,
            'lowStockItems' => $lowStockItems,
            'canViewFinancialKpis' => $canViewFinancialKpis,
            'canViewProfitKpis' => $canViewProfitKpis,
            'canViewStockValuation' => $canViewStockValuation,
            'chart' => [
                'labels' => $monthlyLabels,
                'sales' => $monthlySalesData,
                'purchases' => $monthlyPurchasesData
            ]
        ]);
    }
}
