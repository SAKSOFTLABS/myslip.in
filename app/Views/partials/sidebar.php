<?php
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$gstEnabled = \App\Core\Session::get('gst_enabled', true);
$isSuperAdmin = \App\Core\Session::isSuperAdmin();

// Detect active parent sections
$isMasterActive = str_contains($currentUri, '/items') ||
                  str_contains($currentUri, '/customers') ||
                  str_contains($currentUri, '/vendors') ||
                  str_contains($currentUri, '/accounts') ||
                  str_contains($currentUri, '/units');

$isTransactionsActive = (str_contains($currentUri, '/sales') && !str_contains($currentUri, '/returns')) ||
                        (str_contains($currentUri, '/purchases') && !str_contains($currentUri, '/returns')) ||
                        str_contains($currentUri, '/returns') ||
                        str_contains($currentUri, '/vouchers/receipts') ||
                        str_contains($currentUri, '/vouchers/payments') ||
                        str_contains($currentUri, '/vouchers/journals');

$isReportsActive = str_contains($currentUri, '/reports');

$isSettingsActive = ($currentUri === '/settings' || str_contains($currentUri, '/settings/')) ||
                    str_contains($currentUri, '/subscription') ||
                    str_contains($currentUri, '/backup');

$isAdminActive = str_contains($currentUri, '/admin');
?>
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
            <li class="menu-item <?= (str_contains($currentUri, '/dashboard') || $currentUri === '/' || $currentUri === '') ? 'active' : '' ?>">
                <a href="<?= url('/dashboard') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard">
                    <i class="bi bi-speedometer2 menu-icon"></i>
                    <span class="menu-title">Dashboard</span>
                </a>
            </li>

            <!-- 2. Master Section (Expandable) -->
            <li class="menu-item menu-dropdown <?= $isMasterActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Master">
                    <i class="bi bi-layers menu-icon"></i>
                    <span class="menu-title">Master</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <li class="submenu-item <?= str_contains($currentUri, '/items') ? 'active' : '' ?>">
                        <a href="<?= url('/items') ?>" class="submenu-link">
                            <i class="bi bi-box-seam submenu-icon"></i>
                            <span class="submenu-title">Item & Inventory</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/customers') ? 'active' : '' ?>">
                        <a href="<?= url('/customers') ?>" class="submenu-link">
                            <i class="bi bi-people submenu-icon"></i>
                            <span class="submenu-title">Customers</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/vendors') ? 'active' : '' ?>">
                        <a href="<?= url('/vendors') ?>" class="submenu-link">
                            <i class="bi bi-truck submenu-icon"></i>
                            <span class="submenu-title">Vendors</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/accounts') ? 'active' : '' ?>">
                        <a href="<?= url('/accounts') ?>" class="submenu-link">
                            <i class="bi bi-journal-bookmark submenu-icon"></i>
                            <span class="submenu-title">Chart of Accounts</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/units') ? 'active' : '' ?>">
                        <a href="<?= url('/units') ?>" class="submenu-link">
                            <i class="bi bi-rulers submenu-icon"></i>
                            <span class="submenu-title">Units & Groups</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 3. Transactions Section (Expandable) -->
            <li class="menu-item menu-dropdown <?= $isTransactionsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Transactions">
                    <i class="bi bi-receipt menu-icon"></i>
                    <span class="menu-title">Transactions</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <li class="submenu-item <?= (str_contains($currentUri, '/sales') && !str_contains($currentUri, '/returns')) ? 'active' : '' ?>">
                        <a href="<?= url('/sales') ?>" class="submenu-link">
                            <i class="bi bi-file-earmark-text submenu-icon"></i>
                            <span class="submenu-title">Sales</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= (str_contains($currentUri, '/purchases') && !str_contains($currentUri, '/returns')) ? 'active' : '' ?>">
                        <a href="<?= url('/purchases') ?>" class="submenu-link">
                            <i class="bi bi-bag-check submenu-icon"></i>
                            <span class="submenu-title">Purchase</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/returns') ? 'active' : '' ?>">
                        <a href="<?= url('/returns#salesReturnTab') ?>" class="submenu-link">
                            <i class="bi bi-arrow-return-left submenu-icon"></i>
                            <span class="submenu-title">Sales Return</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/returns') ? 'active' : '' ?>">
                        <a href="<?= url('/returns#purchaseReturnTab') ?>" class="submenu-link">
                            <i class="bi bi-arrow-return-right submenu-icon"></i>
                            <span class="submenu-title">Purchase Return</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/vouchers/receipts') ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/receipts') ?>" class="submenu-link">
                            <i class="bi bi-cash-stack submenu-icon"></i>
                            <span class="submenu-title">Receipt</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/vouchers/payments') ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/payments') ?>" class="submenu-link">
                            <i class="bi bi-credit-card-2-back submenu-icon"></i>
                            <span class="submenu-title">Payment</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/vouchers/journals') ? 'active' : '' ?>">
                        <a href="<?= url('/vouchers/journals') ?>" class="submenu-link">
                            <i class="bi bi-journal-check submenu-icon"></i>
                            <span class="submenu-title">Journal Entries</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 4. Reports Section (Expandable) -->
            <li class="menu-item menu-dropdown <?= $isReportsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Reports">
                    <i class="bi bi-bar-chart-line menu-icon"></i>
                    <span class="menu-title">Reports</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <li class="submenu-item <?= ($currentUri === '/reports' || $currentUri === '/reports/') ? 'active' : '' ?>">
                        <a href="<?= url('/reports') ?>" class="submenu-link">
                            <i class="bi bi-pie-chart submenu-icon"></i>
                            <span class="submenu-title">Financial & Overview</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/reports/sales') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/sales') ?>" class="submenu-link">
                            <i class="bi bi-graph-up-arrow submenu-icon"></i>
                            <span class="submenu-title">Sales Report</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/reports/profit-loss') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/profit-loss') ?>" class="submenu-link">
                            <i class="bi bi-calculator submenu-icon"></i>
                            <span class="submenu-title">Profit & Loss</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/reports/cash-book') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/cash-book') ?>" class="submenu-link">
                            <i class="bi bi-book submenu-icon"></i>
                            <span class="submenu-title">Cash Book</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/reports/trial-balance') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/trial-balance') ?>" class="submenu-link">
                            <i class="bi bi-scale submenu-icon"></i>
                            <span class="submenu-title">Trial Balance</span>
                        </a>
                    </li>
                    <?php if ($gstEnabled): ?>
                    <li class="submenu-item <?= str_contains($currentUri, '/reports/gst') ? 'active' : '' ?>">
                        <a href="<?= url('/reports/gst') ?>" class="submenu-link text-warning">
                            <i class="bi bi-shield-check submenu-icon"></i>
                            <span class="submenu-title">GST Reports (GSTR-1/3B)</span>
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </li>

            <!-- 5. Settings Section (Expandable) -->
            <li class="menu-item menu-dropdown <?= $isSettingsActive ? 'open active' : '' ?>">
                <a href="javascript:void(0)" class="menu-link menu-toggle" data-bs-toggle="tooltip" data-bs-placement="right" title="Settings">
                    <i class="bi bi-gear menu-icon"></i>
                    <span class="menu-title">Settings</span>
                    <i class="bi bi-chevron-right menu-arrow"></i>
                </a>
                <ul class="submenu">
                    <li class="submenu-item <?= ($currentUri === '/settings' || str_contains($currentUri, '/settings/users') || str_contains($currentUri, '/settings/invoice')) ? 'active' : '' ?>">
                        <a href="<?= url('/settings') ?>" class="submenu-link">
                            <i class="bi bi-building-gear submenu-icon"></i>
                            <span class="submenu-title">Company Set Up</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/settings/bill-designs') ? 'active' : '' ?>">
                        <a href="<?= url('/settings/bill-designs') ?>" class="submenu-link">
                            <i class="bi bi-palette submenu-icon"></i>
                            <span class="submenu-title">Bill Designs</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/subscription') ? 'active' : '' ?>">
                        <a href="<?= url('/subscription/plans') ?>" class="submenu-link">
                            <i class="bi bi-award submenu-icon"></i>
                            <span class="submenu-title">Subscription & License</span>
                        </a>
                    </li>
                    <li class="submenu-item <?= str_contains($currentUri, '/backup') ? 'active' : '' ?>">
                        <a href="<?= url('/backup') ?>" class="submenu-link">
                            <i class="bi bi-cloud-arrow-down submenu-icon"></i>
                            <span class="submenu-title">Backup & Restore</span>
                        </a>
                    </li>
                </ul>
            </li>

            <!-- 6. Super Admin (Authorized Only) -->
            <?php if ($isSuperAdmin): ?>
            <li class="menu-item <?= $isAdminActive ? 'active' : '' ?>">
                <a href="<?= url('/admin') ?>" class="menu-link text-danger" data-bs-toggle="tooltip" data-bs-placement="right" title="Super Admin Panel">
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
