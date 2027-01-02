<?php
$currentUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedPath = parse_url($currentUri, PHP_URL_PATH) ?? '/';
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($parsedPath, $scriptDir)) {
    $parsedPath = substr($parsedPath, strlen($scriptDir));
}
$path = '/' . trim($parsedPath, '/');
$path = ($path === '/') ? '/' : rtrim($path, '/');

$gstEnabled = \App\Core\Session::get('gst_enabled', true);
$isSuperAdmin = \App\Core\Session::isSuperAdmin();

// Detect active parent sections strictly by path prefix (preventing cross-section overlaps)
$isMasterActive = str_starts_with($path, '/items') ||
                  str_starts_with($path, '/customers') ||
                  str_starts_with($path, '/vendors') ||
                  str_starts_with($path, '/accounts') ||
                  str_starts_with($path, '/units') ||
                  str_starts_with($path, '/adjustments');

$isReportsActive = str_starts_with($path, '/reports');
$isSalesReportActive = $isReportsActive && (
    str_starts_with($path, '/reports/sales') ||
    str_starts_with($path, '/reports/profit-report') ||
    str_starts_with($path, '/reports/item-profit')
);
$isPurchaseReportActive = $isReportsActive && (
    str_starts_with($path, '/reports/purchases') ||
    str_starts_with($path, '/reports/purchase')
);
$isOutstandingReportActive = $isReportsActive && str_starts_with($path, '/reports/outstanding');
$isAccountsReportActive = $isReportsActive && (
    str_starts_with($path, '/reports/accounts') ||
    str_starts_with($path, '/reports/cash-book') ||
    str_starts_with($path, '/reports/bank-book') ||
    str_starts_with($path, '/reports/day-book') ||
    str_starts_with($path, '/reports/ledger') ||
    str_starts_with($path, '/reports/profit-loss') ||
    str_starts_with($path, '/reports/trial-balance') ||
    str_starts_with($path, '/reports/balance-sheet')
);

// Transactions must NOT be active when viewing /reports/*
$isTransactionsActive = !$isReportsActive && (
    str_starts_with($path, '/sales') ||
    str_starts_with($path, '/purchases') ||
    str_starts_with($path, '/returns') ||
    str_starts_with($path, '/purchase-returns') ||
    str_starts_with($path, '/pre-orders') ||
    str_starts_with($path, '/vouchers') ||
    str_starts_with($path, '/delivery-status')
);

$isSettingsActive = str_starts_with($path, '/settings') ||
                    str_starts_with($path, '/subscription') ||
                    str_starts_with($path, '/backup');
$isUserMgmtActive = str_starts_with($path, '/settings/users') ||
                    str_starts_with($path, '/settings/roles');
$isBulkUpdationsActive = str_starts_with($path, '/settings/bulk-updations');

$isAdminActive = str_starts_with($path, '/sakadmin') || str_starts_with($path, '/admin');

// Dynamic permission-driven menu visibility (backed by strict server-side route enforcement)
$showMasterMenu = can_any(['items.view', 'customers.view', 'vendors.view', 'accounts.view', 'items.manage_units', 'adjustments.view']);
$preOrderModuleEnabled = \App\Services\GlobalSettingsService::isPreOrderEnabled((int)(\App\Core\Session::getCompanyId() ?? 0));
$deliveryStatusEnabled = \App\Services\GlobalSettingsService::isDeliveryStatusUpdateEnabled((int)(\App\Core\Session::getCompanyId() ?? 0));
$salesPosEnabled = \App\Services\GlobalSettingsService::isSalesPosEnabled((int)(\App\Core\Session::getCompanyId() ?? 0));
$showTransactionsMenu = can_any(['sales.view', 'purchases.view', 'returns.view', 'returns.view_purchase', 'receipts.view', 'payments.view', 'journals.view']) || ($salesPosEnabled && can('sales_pos.view')) || ($preOrderModuleEnabled && can('pre_order.view')) || ($deliveryStatusEnabled && can('delivery_status.view'));
$showSalesReportsMenu = can_any(['reports.view_sales', 'reports.view_profit', 'sales.view_profit_margin']);
$showPurchaseReportsMenu = can('reports.view_purchases');
$showOutstandingReportsMenu = can_any(['reports.view_sales', 'reports.view_purchases']);
$showAccountsReportsMenu = can_any(['reports.view_cash_book', 'reports.view_bank_book', 'reports.view_day_book', 'reports.view_ledger', 'reports.view_profit_loss', 'reports.view_trial_balance', 'reports.view_balance_sheet']);
$showReportsMenu = can_any(['reports.view', 'reports.view_stock', 'gst_reports.view']) || $showSalesReportsMenu || $showPurchaseReportsMenu || $showOutstandingReportsMenu || $showAccountsReportsMenu;
$showUserMgmtMenu = can_any(['users.view', 'users.manage_roles', 'users.manage']);
$showBulkUpdationsMenu = can('items.create');
$showSettingsMenu = can_any(['settings.manage', 'items.adjust_stock', 'settings.manage_bill_designs', 'settings.manage_whatsapp', 'settings.manage_subscription', 'backup.create']) || $showUserMgmtMenu || $showBulkUpdationsMenu;
?>
<style>
/* Scoped Sidebar Resets and Fixes */
.app-sidebar,
.app-sidebar * {
    box-sizing: border-box;
}

/* 1. Bullet Resets: Remove any browser or bootstrap list bullets */
.app-sidebar ul,
.app-sidebar ul.sidebar-menu,
.app-sidebar ul.submenu,
.app-sidebar li,
.app-sidebar li.menu-item,
.app-sidebar li.submenu-item {
    list-style: none !important;
    list-style-type: none !important;
    padding-left: 0 !important;
    margin-left: 0 !important;
}

/* 2. Link Resets: Zero underlines, clean text */
.app-sidebar a,
.app-sidebar a:visited,
.app-sidebar a:hover,
.app-sidebar a:focus,
.app-sidebar a.menu-link,
.app-sidebar a.submenu-link {
    text-decoration: none !important;
    outline: none !important;
}

/* 3. Header & Collapse Toggle Button */
.sidebar-collapse-btn {
    width: 28px !important;
    height: 28px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    border-radius: 6px !important;
    color: #94a3b8 !important;
    background: rgba(255, 255, 255, 0.08) !important;
    border: 1px solid rgba(255, 255, 255, 0.15) !important;
    padding: 0 !important;
    cursor: pointer !important;
    outline: none !important;
    box-shadow: none !important;
    transition: all 0.2s ease !important;
}

.sidebar-collapse-btn:hover {
    color: #ffffff !important;
    background: rgba(255, 255, 255, 0.18) !important;
    border-color: rgba(255, 255, 255, 0.3) !important;
}

/* 4. Main Menu Items */
.app-sidebar .menu-link {
    display: flex !important;
    align-items: center !important;
    padding: 9px 12px !important;
    color: #94a3b8 !important;
    text-decoration: none !important;
    border-radius: 8px !important;
    font-size: 0.88rem !important;
    font-weight: 500 !important;
    transition: background-color 0.2s ease, color 0.2s ease !important;
    cursor: pointer !important;
}

.app-sidebar .menu-link:hover {
    background-color: rgba(255, 255, 255, 0.08) !important;
    color: #ffffff !important;
    text-decoration: none !important;
}

.app-sidebar .menu-link:hover .menu-icon {
    color: #38bdf8 !important;
}

.app-sidebar .menu-item.active:not(.menu-dropdown) > .menu-link {
    background-color: rgba(56, 189, 248, 0.12) !important;
    color: #38bdf8 !important;
    font-weight: 600 !important;
    border-left: 3px solid #38bdf8 !important;
}

.app-sidebar .menu-item.active:not(.menu-dropdown) > .menu-link .menu-icon {
    color: #38bdf8 !important;
}

.app-sidebar .menu-dropdown.active > .menu-link {
    color: #ffffff !important;
}

.app-sidebar .menu-dropdown.active > .menu-link .menu-icon {
    color: #38bdf8 !important;
}

/* 5. Submenu Hierarchy & Accordion */
.app-sidebar ul.submenu {
    list-style: none !important;
    list-style-type: none !important;
    margin: 2px 0 0 0 !important;
    padding: 0 !important;
    max-height: 0;
    overflow: hidden;
    opacity: 0;
    transition: max-height 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease !important;
    background: rgba(15, 23, 42, 0.65) !important;
    border-radius: 8px !important;
}

.app-sidebar .menu-dropdown.open > ul.submenu {
    max-height: 1200px !important;
    opacity: 1 !important;
    padding: 4px 0 6px 0 !important;
}

.app-sidebar li.submenu-item {
    list-style: none !important;
    list-style-type: none !important;
    margin: 2px 6px !important;
}

.app-sidebar a.submenu-link {
    display: flex !important;
    align-items: center !important;
    padding: 7px 12px 7px 18px !important;
    color: #94a3b8 !important;
    text-decoration: none !important;
    border-radius: 6px !important;
    font-size: 0.82rem !important;
    font-weight: 500 !important;
    transition: all 0.2s ease !important;
    position: relative !important;
    background: transparent;
}

.app-sidebar a.submenu-link:hover {
    background-color: rgba(255, 255, 255, 0.08) !important;
    color: #ffffff !important;
    text-decoration: none !important;
}

.app-sidebar a.submenu-link:hover .submenu-icon {
    color: #38bdf8 !important;
}

.app-sidebar li.submenu-item.active > a.submenu-link {
    background-color: rgba(56, 189, 248, 0.12) !important;
    color: #38bdf8 !important;
    font-weight: 600 !important;
    text-decoration: none !important;
}

.app-sidebar li.submenu-item.active > a.submenu-link .submenu-icon {
    color: #38bdf8 !important;
}

.app-sidebar li.submenu-item.active:not(.nested-dropdown) > a.submenu-link::before {
    content: '' !important;
    position: absolute !important;
    left: 6px !important;
    top: 50% !important;
    transform: translateY(-50%) !important;
    width: 4px !important;
    height: 14px !important;
    background-color: #38bdf8 !important;
    border-radius: 2px !important;
}

/* 6. Arrow Animation */
.app-sidebar .menu-arrow {
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1), color 0.2s ease !important;
}

.app-sidebar .menu-dropdown.open > a.menu-link .menu-arrow {
    transform: rotate(90deg) !important;
    color: #38bdf8 !important;
}

/* 7. Nested Submenu Hierarchy for Multi-level Reports */
.app-sidebar ul.nested-submenu {
    list-style: none !important;
    list-style-type: none !important;
    margin: 2px 0 4px 14px !important;
    padding: 0 !important;
    max-height: 0;
    overflow: hidden;
    opacity: 0;
    transition: max-height 0.25s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.2s ease !important;
    border-left: 2px solid rgba(56, 189, 248, 0.25);
}
.app-sidebar .nested-dropdown.open > ul.nested-submenu {
    max-height: 520px !important;
    opacity: 1 !important;
    padding: 2px 0 4px 0 !important;
}
.app-sidebar .nested-dropdown > .nested-toggle .nested-arrow {
    font-size: 0.65rem !important;
    transition: transform 0.2s ease, color 0.2s ease !important;
    color: #64748b;
}
.app-sidebar .nested-dropdown.open > .nested-toggle .nested-arrow {
    transform: rotate(90deg) !important;
    color: #38bdf8 !important;
}
.app-sidebar .nested-dropdown.active > .nested-toggle {
    color: #ffffff !important;
    font-weight: 600 !important;
}
.app-sidebar .nested-dropdown.active > .nested-toggle .submenu-icon,
.app-sidebar .nested-dropdown.active > .nested-toggle .nested-arrow {
    color: #38bdf8 !important;
}
.app-sidebar li.nested-item {
    list-style: none !important;
    list-style-type: none !important;
    margin: 1px 4px !important;
}
.app-sidebar a.nested-link {
    display: flex !important;
    align-items: center !important;
    padding: 6px 10px !important;
    color: #94a3b8 !important;
    text-decoration: none !important;
    border-radius: 5px !important;
    font-size: 0.78rem !important;
    font-weight: 500 !important;
    transition: all 0.15s ease !important;
}
.app-sidebar a.nested-link:hover {
    background-color: rgba(255, 255, 255, 0.08) !important;
    color: #ffffff !important;
}
.app-sidebar li.nested-item.active > a.nested-link {
    background-color: rgba(56, 189, 248, 0.15) !important;
    color: #38bdf8 !important;
    font-weight: 600 !important;
    position: relative !important;
}
.app-sidebar li.nested-item.active > a.nested-link::before {
    content: '' !important;
    position: absolute !important;
    left: 2px !important;
    top: 50% !important;
    transform: translateY(-50%) !important;
    width: 3px !important;
    height: 12px !important;
    background-color: #38bdf8 !important;
    border-radius: 2px !important;
}
.app-sidebar a.nested-link .nested-icon {
    font-size: 0.8rem !important;
    margin-right: 7px !important;
    opacity: 0.85;
}
</style>
<aside class="app-sidebar" id="appSidebar">
    <!-- Sidebar Header & Brand -->
    <div class="sidebar-header">
        <a href="<?= url('/dashboard') ?>" class="sidebar-brand">
            <i class="bi bi-receipt-cutoff brand-icon text-primary"></i>
            <span class="brand-text">MY<span>SLIP</span></span>
        </a>
        <button type="button" class="sidebar-collapse-btn d-none d-lg-flex" id="sidebarCollapseBtn" title="Collapse Sidebar (Ctrl + B)">
            <i class="bi bi-chevron-left" id="sidebarCollapseIcon"></i>
        </button>
        <button type="button" class="btn-close btn-close-white d-lg-none me-1" id="sidebarCloseMobile" aria-label="Close"></button>
    </div>

    <!-- Scrollable Menu Container -->
    <div class="sidebar-menu-wrapper">
        <ul class="sidebar-menu">
            <!-- 1. Dashboard -->
            <?php if (can('dashboard.view')): ?>
            <li class="menu-item <?= ($path === '/' || $path === '/dashboard') ? 'active' : '' ?>">
                <a href="<?= url('/dashboard') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard">
                    <i class="bi bi-speedometer2 menu-icon"></i>
                    <span class="menu-title">Dashboard</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- 2. Master Section (Expandable) -->
            <?php if ($showMasterMenu): ?>
            <li class="menu-item menu-dropdown <?= $isMasterActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Master">
                    <i class="bi bi-layers menu-icon"></i>
                    <span class="menu-title">Master</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <?php if (can('items.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/items') ? 'active' : '' ?>">
                        <a href="<?= url('/items') ?>" class="submenu-link">
                            <i class="bi bi-box-seam submenu-icon"></i>
                            <span class="submenu-title">Item &amp; Inventory</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('customers.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/customers') ? 'active' : '' ?>">
                        <a href="<?= url('/customers') ?>" class="submenu-link">
                            <i class="bi bi-people submenu-icon"></i>
                            <span class="submenu-title">Customers</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('vendors.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/vendors') ? 'active' : '' ?>">
                        <a href="<?= url('/vendors') ?>" class="submenu-link">
                            <i class="bi bi-truck submenu-icon"></i>
                            <span class="submenu-title">Vendors</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('accounts.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/accounts') ? 'active' : '' ?>">
                        <a href="<?= url('/accounts') ?>" class="submenu-link">
                            <i class="bi bi-journal-bookmark submenu-icon"></i>
                            <span class="submenu-title">Chart of Accounts</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('items.manage_units')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/units') ? 'active' : '' ?>">
                        <a href="<?= url('/units') ?>" class="submenu-link">
                            <i class="bi bi-rulers submenu-icon"></i>
                            <span class="submenu-title">Units &amp; Groups</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('adjustments.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/adjustments') ? 'active' : '' ?>">
                        <a href="<?= url('/adjustments') ?>" class="submenu-link">
                            <i class="bi bi-sliders submenu-icon"></i>
                            <span class="submenu-title">Bill Adjustments</span>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </li>
            <?php endif; ?>

            <!-- 3. Transactions Section (Expandable) -->
            <?php if ($showTransactionsMenu): ?>
            <li class="menu-item menu-dropdown <?= $isTransactionsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Transactions">
                    <i class="bi bi-receipt menu-icon"></i>
                    <span class="menu-title">Transactions</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <?php if (can('sales.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && ($path === '/sales' || (str_starts_with($path, '/sales/') && !str_starts_with($path, '/sales-pos')))) ? 'active' : '' ?>">
                        <a href="<?= url('/sales') ?>" class="submenu-link">
                            <i class="bi bi-file-earmark-text submenu-icon"></i>
                            <span class="submenu-title">Sales</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($salesPosEnabled && can('sales_pos.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/sales-pos')) ? 'active' : '' ?>">
                        <a href="<?= url('/sales-pos') ?>" class="submenu-link">
                            <i class="bi bi-upc-scan submenu-icon text-warning"></i>
                            <span class="submenu-title">Sales POS</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('purchases.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/purchases')) ? 'active' : '' ?>">
                        <a href="<?= url('/purchases') ?>" class="submenu-link">
                            <i class="bi bi-bag-check submenu-icon"></i>
                            <span class="submenu-title">Purchase</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($preOrderModuleEnabled && can('pre_order.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/pre-orders')) ? 'active' : '' ?>">
                        <a href="<?= url('/pre-orders') ?>" class="submenu-link">
                            <i class="bi bi-calendar2-check submenu-icon text-info"></i>
                            <span class="submenu-title">Pre-Orders</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('returns.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && ($path === '/returns' || str_starts_with($path, '/returns/sales'))) ? 'active' : '' ?>">
                        <a href="<?= url('/returns/sales') ?>" class="submenu-link">
                            <i class="bi bi-arrow-return-left submenu-icon"></i>
                            <span class="submenu-title">Sales Return</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can_any(['returns.view_purchase', 'returns.view'])): ?>
                    <li class="submenu-item <?= (!$isReportsActive && (str_starts_with($path, '/returns/purchases') || str_starts_with($path, '/purchase-returns'))) ? 'active' : '' ?>">
                        <a href="<?= url('/returns/purchases') ?>" class="submenu-link">
                            <i class="bi bi-arrow-return-right submenu-icon"></i>
                            <span class="submenu-title">Purchase Return</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('receipts.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/vouchers/receipts')) ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/receipts') ?>" class="submenu-link">
                            <i class="bi bi-cash-stack submenu-icon"></i>
                            <span class="submenu-title">Receipt</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('payments.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/vouchers/payments')) ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/payments') ?>" class="submenu-link">
                            <i class="bi bi-credit-card-2-back submenu-icon"></i>
                            <span class="submenu-title">Payment</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('journals.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/vouchers/journals')) ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/journals') ?>" class="submenu-link">
                            <i class="bi bi-journal-check submenu-icon"></i>
                            <span class="submenu-title">Journal Entries</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($deliveryStatusEnabled && can('delivery_status.view')): ?>
                    <li class="submenu-item <?= (!$isReportsActive && str_starts_with($path, '/delivery-status')) ? 'active' : '' ?>">
                        <a href="<?= url('/delivery-status') ?>" class="submenu-link">
                            <i class="bi bi-truck submenu-icon text-success"></i>
                            <span class="submenu-title">Delivery Status Update</span>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </li>
            <?php endif; ?>

            <!-- 4. Reports Section (Expandable) -->
            <?php if ($showReportsMenu): ?>
            <li class="menu-item menu-dropdown <?= $isReportsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Reports">
                    <i class="bi bi-bar-chart-line menu-icon"></i>
                    <span class="menu-title">Reports</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <?php if (can('reports.view')): ?>
                    <li class="submenu-item <?= ($path === '/reports') ? 'active' : '' ?>">
                        <a href="<?= url('/reports') ?>" class="submenu-link">
                            <i class="bi bi-pie-chart submenu-icon"></i>
                            <span class="submenu-title">Financial &amp; Overview</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('reports.view_stock')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/reports/stock') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/stock') ?>" class="submenu-link">
                            <i class="bi bi-boxes submenu-icon text-info"></i>
                            <span class="submenu-title">Stock Report</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <!-- Sales Report (Collapsible Submenu) -->
                    <?php if ($showSalesReportsMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isSalesReportActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-graph-up-arrow submenu-icon text-success"></i>
                                <span class="submenu-title">Sales Report</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <?php if (can('reports.view_sales')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/sales/bill-wise') || $path === '/reports/sales') ? 'active' : '' ?>">
                                <a href="<?= url('/reports/sales/bill-wise') ?>" class="nested-link">
                                    <i class="bi bi-receipt nested-icon"></i>
                                    <span>Bill Wise Sales Report</span>
                                </a>
                            </li>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/sales/item-wise') || str_starts_with($path, '/reports/sales/item-history')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/sales/item-wise') ?>" class="nested-link">
                                    <i class="bi bi-box-seam nested-icon"></i>
                                    <span>Item Wise Sales Report</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can_any(['reports.view_profit', 'sales.view_profit_margin'])): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/sales/profit') || str_starts_with($path, '/reports/profit-report') || str_starts_with($path, '/reports/item-profit')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/sales/profit') ?>" class="nested-link">
                                    <i class="bi bi-cash-coin nested-icon"></i>
                                    <span>Profit Report</span>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <!-- Purchase Report (Collapsible Submenu) -->
                    <?php if ($showPurchaseReportsMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isPurchaseReportActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-bag-check submenu-icon text-primary"></i>
                                <span class="submenu-title">Purchase Report</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <li class="nested-item <?= (str_starts_with($path, '/reports/purchases/bill-wise') || str_starts_with($path, '/reports/purchase/bill-wise') || $path === '/reports/purchases' || $path === '/reports/purchase') ? 'active' : '' ?>">
                                <a href="<?= url('/reports/purchases/bill-wise') ?>" class="nested-link">
                                    <i class="bi bi-receipt nested-icon"></i>
                                    <span>Bill Wise Purchase Report</span>
                                </a>
                            </li>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/purchases/item-wise') || str_starts_with($path, '/reports/purchase/item-wise') || str_starts_with($path, '/reports/purchases/item-history')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/purchases/item-wise') ?>" class="nested-link">
                                    <i class="bi bi-box-seam nested-icon"></i>
                                    <span>Item Wise Purchase Report</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <!-- Outstanding Report (Collapsible Submenu — Immediately After Purchase Report) -->
                    <?php if ($showOutstandingReportsMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isOutstandingReportActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-wallet2 submenu-icon text-danger"></i>
                                <span class="submenu-title">Outstanding Report</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <?php if (can('reports.view_sales')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/outstanding/receivable') || $path === '/reports/outstanding') ? 'active' : '' ?>">
                                <a href="<?= url('/reports/outstanding/receivable') ?>" class="nested-link">
                                    <i class="bi bi-arrow-down-left-circle nested-icon text-success"></i>
                                    <span>Amount Receivable</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_purchases')): ?>
                            <li class="nested-item <?= str_starts_with($path, '/reports/outstanding/payable') ? 'active' : '' ?>">
                                <a href="<?= url('/reports/outstanding/payable') ?>" class="nested-link">
                                    <i class="bi bi-arrow-up-right-circle nested-icon text-danger"></i>
                                    <span>Amount Payable</span>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <!-- Accounts Reports (Collapsible Submenu) -->
                    <?php if ($showAccountsReportsMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isAccountsReportActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-journal-check submenu-icon text-warning"></i>
                                <span class="submenu-title">Accounts</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <?php if (can('reports.view_cash_book')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/cash-book') || str_starts_with($path, '/reports/cash-book')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/cash-book') ?>" class="nested-link">
                                    <i class="bi bi-cash-coin nested-icon"></i>
                                    <span>Cash Book</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_bank_book')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/bank-book') || str_starts_with($path, '/reports/bank-book')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/bank-book') ?>" class="nested-link">
                                    <i class="bi bi-bank nested-icon"></i>
                                    <span>Bank Book</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_day_book')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/day-book') || str_starts_with($path, '/reports/day-book')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/day-book') ?>" class="nested-link">
                                    <i class="bi bi-calendar2-week nested-icon"></i>
                                    <span>Day Book</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_ledger')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/ledger') || str_starts_with($path, '/reports/ledger')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/ledger') ?>" class="nested-link">
                                    <i class="bi bi-journal-bookmark nested-icon"></i>
                                    <span>Ledger</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_profit_loss')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/profit-loss') || str_starts_with($path, '/reports/profit-loss')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/profit-loss') ?>" class="nested-link">
                                    <i class="bi bi-graph-up-arrow nested-icon"></i>
                                    <span>Profit &amp; Loss Account</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_trial_balance')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/trial-balance') || str_starts_with($path, '/reports/trial-balance')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/trial-balance') ?>" class="nested-link">
                                    <i class="bi bi-scale nested-icon"></i>
                                    <span>Trial Balance</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can('reports.view_balance_sheet')): ?>
                            <li class="nested-item <?= (str_starts_with($path, '/reports/accounts/balance-sheet') || str_starts_with($path, '/reports/balance-sheet')) ? 'active' : '' ?>">
                                <a href="<?= url('/reports/accounts/balance-sheet') ?>" class="nested-link">
                                    <i class="bi bi-bank2 nested-icon"></i>
                                    <span>Balance Sheet</span>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <?php if ($gstEnabled && can('gst_reports.view')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/reports/gst') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/gst') ?>" class="submenu-link text-warning">
                            <i class="bi bi-shield-check submenu-icon"></i>
                            <span class="submenu-title">GST Reports (GSTR-1/3B)</span>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </li>
            <?php endif; ?>

            <!-- 5. Settings Section (Expandable) -->
            <?php if ($showSettingsMenu): ?>
            <li class="menu-item menu-dropdown <?= $isSettingsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Settings">
                    <i class="bi bi-gear menu-icon"></i>
                    <span class="menu-title">Settings</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <?php if (can('settings.manage')): ?>
                    <li class="submenu-item <?= ($path === '/settings' || str_starts_with($path, '/settings/invoice') || str_starts_with($path, '/settings/company')) ? 'active' : '' ?>">
                        <a href="<?= url('/settings') ?>" class="submenu-link">
                            <i class="bi bi-building-gear submenu-icon"></i>
                            <span class="submenu-title">Company Set Up</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_starts_with($path, '/settings/global') ? 'active' : '' ?>">
                        <a href="<?= url('/settings/global') ?>" class="submenu-link">
                            <i class="bi bi-sliders2 submenu-icon text-primary"></i>
                            <span class="submenu-title">Global Settings</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($showUserMgmtMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isUserMgmtActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-person-gear submenu-icon text-info"></i>
                                <span class="submenu-title">User Management</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <?php if (can_any(['users.view', 'users.manage'])): ?>
                            <li class="nested-item <?= str_starts_with($path, '/settings/users') ? 'active' : '' ?>">
                                <a href="<?= url('/settings/users') ?>" class="nested-link">
                                    <i class="bi bi-people-fill nested-icon text-info"></i>
                                    <span>Users &amp; Team</span>
                                </a>
                            </li>
                            <?php endif; ?>
                            <?php if (can_any(['users.manage_roles', 'users.manage'])): ?>
                            <li class="nested-item <?= str_starts_with($path, '/settings/roles') ? 'active' : '' ?>">
                                <a href="<?= url('/settings/roles') ?>" class="nested-link">
                                    <i class="bi bi-shield-lock nested-icon text-warning"></i>
                                    <span>Roles &amp; Permissions</span>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <?php if (can('items.adjust_stock')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/settings/opening-stock') ? 'active' : '' ?>">
                        <a href="<?= url('/settings/opening-stock') ?>" class="submenu-link">
                            <i class="bi bi-boxes submenu-icon"></i>
                            <span class="submenu-title">Opening Stock</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($showBulkUpdationsMenu): ?>
                    <li class="submenu-item nested-dropdown <?= $isBulkUpdationsActive ? 'open active' : '' ?>">
                        <a href="javascript:void(0)" class="submenu-link nested-toggle d-flex justify-content-between align-items-center">
                            <span class="d-flex align-items-center">
                                <i class="bi bi-file-earmark-spreadsheet submenu-icon text-success"></i>
                                <span class="submenu-title">Bulk Updations</span>
                            </span>
                            <i class="bi bi-chevron-right nested-arrow"></i>
                        </a>
                        <ul class="nested-submenu">
                            <?php if (can('items.create')): ?>
                            <li class="nested-item <?= str_starts_with($path, '/settings/bulk-updations/import-items') ? 'active' : '' ?>">
                                <a href="<?= url('/settings/bulk-updations/import-items') ?>" class="nested-link">
                                    <i class="bi bi-upload nested-icon text-success"></i>
                                    <span>Import Items</span>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <?php endif; ?>
                    <?php if (can('settings.manage_bill_designs')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/settings/bill-designs') ? 'active' : '' ?>">
                        <a href="<?= url('/settings/bill-designs') ?>" class="submenu-link">
                            <i class="bi bi-palette submenu-icon"></i>
                            <span class="submenu-title">Bill Designs</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('settings.manage_whatsapp')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/settings/whatsapp-template') ? 'active' : '' ?>">
                        <a href="<?= url('/settings/whatsapp-template') ?>" class="submenu-link">
                            <i class="bi bi-whatsapp submenu-icon text-success"></i>
                            <span class="submenu-title">WhatsApp Template</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('settings.manage_subscription')): ?>
                    <li class="submenu-item <?= str_starts_with($path, '/subscription') ? 'active' : '' ?>">
                        <a href="<?= url('/subscription/plans') ?>" class="submenu-link">
                            <i class="bi bi-award submenu-icon"></i>
                            <span class="submenu-title">Subscription &amp; License</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (can('backup.create')): ?>
                    <li class="submenu-item <?= (str_starts_with($path, '/backup') || str_starts_with($path, '/settings/backup')) ? 'active' : '' ?>">
                        <a href="<?= url('/backup') ?>" class="submenu-link">
                            <i class="bi bi-cloud-arrow-down submenu-icon"></i>
                            <span class="submenu-title">Backup &amp; Restore</span>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </li>
            <?php endif; ?>

            <!-- 6. Super Admin (Authorized Only) -->
            <?php if ($isSuperAdmin): ?>
            <li class="menu-item <?= $isAdminActive ? 'active' : '' ?>">
                <a href="<?= url('/sakadmin') ?>" class="menu-link text-danger" data-bs-toggle="tooltip" data-bs-placement="right" title="Super Admin Panel">
                    <i class="bi bi-shield-lock menu-icon"></i>
                    <span class="menu-title">Super Admin Panel</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </div>

    <!-- Sidebar Footer / Company Context -->
    <div class="sidebar-footer">
        <a href="<?= url('/settings') ?>" class="sidebar-user-card" data-bs-toggle="tooltip" data-bs-placement="right" title="Company Settings">
            <div class="user-avatar">
                <i class="bi bi-building"></i>
            </div>
            <div class="user-info">
                <div class="user-name text-truncate"><?= e(\App\Core\Session::get('company_name', 'My Company')) ?></div>
                <div class="user-role text-truncate"><span class="badge bg-primary-subtle text-primary border" style="font-size: 10px;">FY <?= e(\App\Core\Session::get('financial_year_name', '2026-27')) ?></span></div>
            </div>
        </a>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<script>
// Expand/collapse nested submenus inside sidebar (enforcing accordion)
document.addEventListener('click', function(e) {
    const toggle = e.target.closest('.nested-toggle');
    if (!toggle) return;
    e.preventDefault();
    e.stopPropagation();

    const dropdown = toggle.closest('.nested-dropdown');
    if (!dropdown) return;

    const isOpen = dropdown.classList.contains('open');
    const parentSubmenu = dropdown.closest('.submenu');

    // Accordion: close sibling nested dropdowns if opening this one
    if (parentSubmenu && !isOpen) {
        parentSubmenu.querySelectorAll('.nested-dropdown.open').forEach(function(other) {
            if (other !== dropdown) {
                other.classList.remove('open');
            }
        });
    }

    dropdown.classList.toggle('open', !isOpen);
});
</script>
