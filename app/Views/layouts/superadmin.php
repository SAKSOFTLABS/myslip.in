<?php
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$isOverviewActive = ($currentUri === '/sakadmin' || $currentUri === '/sakadmin/' || str_contains($currentUri, '/sakadmin/dashboard') || $currentUri === '/admin' || $currentUri === '/admin/' || str_contains($currentUri, '/admin/dashboard'));
$isCompaniesActive = str_contains($currentUri, '/sakadmin/companies') || str_contains($currentUri, '/admin/companies');
$isUsersActive = str_contains($currentUri, '/sakadmin/users') || str_contains($currentUri, '/admin/users');
$isPlansActive = str_contains($currentUri, '/sakadmin/plans') || str_contains($currentUri, '/admin/plans');
$isUpiSettingsActive = str_contains($currentUri, '/sakadmin/subscription-settings/upi');
$isUpiPaymentsActive = str_contains($currentUri, '/sakadmin/subscription-payments');
$isOfflineLicActive = str_contains($currentUri, '/sakadmin/offline-licenses');
$isBarcodeLicActive = str_contains($currentUri, '/sakadmin/barcode-licenses');
$pendingUpiPaymentsCount = \App\Models\SubscriptionPaymentRequest::countPending();
$isBillDesignsActive = (str_contains($currentUri, '/sakadmin/bill-designs') || str_contains($currentUri, '/admin/bill-designs')) && !str_contains($currentUri, '/bill-designs/settings') && !str_contains($currentUri, '/bill-designs/entitlements');
$isEntitlementsActive = str_contains($currentUri, '/sakadmin/bill-designs/entitlements') || str_contains($currentUri, '/admin/bill-designs/entitlements');
$isWhatsappActive = str_contains($currentUri, '/sakadmin/bill-designs/settings') || str_contains($currentUri, '/admin/bill-designs/settings');
$isPopupsActive = str_contains($currentUri, '/sakadmin/popups') || str_contains($currentUri, '/admin/popups');
$isLogsActive = str_contains($currentUri, '/sakadmin/logs') || str_contains($currentUri, '/admin/logs');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>Super Admin | MYSLIP.IN</title>
    
    <!-- Favicon & Touch Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32x32.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16x16.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="shortcut icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png') ?>?v=<?= time() ?>">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    <link href="<?= asset('css/app.css') ?>?v=<?= time() ?>" rel="stylesheet">

    <style>
    /* Scoped Super Admin Sidebar Styles */
    .app-sidebar.superadmin-sidebar {
        background: linear-gradient(180deg, #1e1b4b 0%, #0f172a 100%) !important;
        border-right: 1px solid rgba(255, 255, 255, 0.08) !important;
    }

    .superadmin-sidebar ul.sidebar-menu,
    .superadmin-sidebar li.menu-item {
        list-style: none !important;
        list-style-type: none !important;
        padding-left: 0 !important;
        margin-left: 0 !important;
    }

    .superadmin-sidebar a.menu-link {
        display: flex !important;
        align-items: center !important;
        padding: 10px 14px !important;
        color: #cbd5e1 !important;
        text-decoration: none !important;
        border-radius: 8px !important;
        font-size: 0.88rem !important;
        font-weight: 500 !important;
        margin: 3px 10px !important;
        transition: background-color 0.2s ease, color 0.2s ease !important;
        cursor: pointer !important;
    }

    .superadmin-sidebar a.menu-link:hover {
        background-color: rgba(255, 255, 255, 0.08) !important;
        color: #ffffff !important;
        text-decoration: none !important;
    }

    .superadmin-sidebar a.menu-link .menu-icon {
        font-size: 1.15rem !important;
        width: 22px !important;
        text-align: center !important;
        flex-shrink: 0 !important;
        margin-right: 12px !important;
        color: #a5b4fc !important;
        transition: color 0.2s ease !important;
    }

    .superadmin-sidebar a.menu-link:hover .menu-icon {
        color: #38bdf8 !important;
    }

    .superadmin-sidebar li.menu-item.active > a.menu-link {
        background-color: rgba(99, 102, 241, 0.22) !important;
        color: #ffffff !important;
        font-weight: 600 !important;
        border-left: 3px solid #818cf8 !important;
    }

    .superadmin-sidebar li.menu-item.active > a.menu-link .menu-icon {
        color: #818cf8 !important;
    }

    .superadmin-sidebar .menu-header {
        padding: 16px 20px 6px !important;
        font-size: 0.72rem !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.08em !important;
        color: #94a3b8 !important;
        list-style: none !important;
        display: block !important;
        border-top: 1px solid rgba(255, 255, 255, 0.08) !important;
        margin-top: 12px !important;
    }

    .superadmin-sidebar .sidebar-header {
        height: 60px !important;
        padding: 0 16px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
        flex-shrink: 0 !important;
    }

    .superadmin-sidebar .sidebar-brand {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        text-decoration: none !important;
        font-size: 1.15rem !important;
        font-weight: 800 !important;
        letter-spacing: -0.5px !important;
        color: #f43f5e !important;
    }

    .superadmin-sidebar .sidebar-brand .brand-icon {
        font-size: 1.35rem !important;
        color: #f43f5e !important;
    }

    .superadmin-sidebar .sidebar-brand span.brand-text {
        color: #ffffff !important;
    }

    .superadmin-sidebar .sidebar-brand span.brand-text span {
        color: #f43f5e !important;
    }

    .superadmin-sidebar .sidebar-collapse-btn {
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

    .superadmin-sidebar .sidebar-collapse-btn:hover {
        color: #ffffff !important;
        background: rgba(255, 255, 255, 0.18) !important;
        border-color: rgba(255, 255, 255, 0.3) !important;
    }
    </style>
</head>
<body>
<?php \App\Core\View::partial('preloader'); ?>

<div class="app-wrapper">
    <!-- Super Admin Sidebar -->
    <aside class="app-sidebar superadmin-sidebar" id="appSidebar">
        <!-- Sidebar Header & Brand -->
        <div class="sidebar-header">
            <a href="<?= url('/sakadmin') ?>" class="sidebar-brand">
                <i class="bi bi-shield-lock-fill brand-icon"></i>
                <span class="brand-text">SUPER<span>ADMIN</span></span>
            </a>
            <button type="button" class="sidebar-collapse-btn d-none d-lg-flex" id="sidebarCollapseBtn" title="Collapse Sidebar (Ctrl + B)">
                <i class="bi bi-chevron-left" id="sidebarCollapseIcon"></i>
            </button>
            <button type="button" class="btn-close btn-close-white d-lg-none me-1" id="sidebarCloseMobile" aria-label="Close"></button>
        </div>

        <div class="sidebar-menu-wrapper">
            <ul class="sidebar-menu">
                <li class="menu-item <?= $isOverviewActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Overview & KPIs">
                        <i class="bi bi-speedometer2 menu-icon"></i>
                        <span class="menu-title">Overview & KPIs</span>
                    </a>
                </li>
                <li class="menu-item <?= $isCompaniesActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/companies') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Tenant Companies">
                        <i class="bi bi-buildings menu-icon"></i>
                        <span class="menu-title">Tenant Companies</span>
                    </a>
                </li>
                <li class="menu-item <?= $isUsersActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/users') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Registered Users">
                        <i class="bi bi-people menu-icon"></i>
                        <span class="menu-title">Registered Users</span>
                    </a>
                </li>
                <li class="menu-item <?= $isPlansActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/plans') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="SaaS Plans & Pricing">
                        <i class="bi bi-award menu-icon"></i>
                        <span class="menu-title">SaaS Plans & Pricing</span>
                    </a>
                </li>
                <li class="menu-item <?= $isUpiPaymentsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/subscription-payments') ?>" class="menu-link d-flex align-items-center justify-content-between" data-bs-toggle="tooltip" data-bs-placement="right" title="Payments & UPI Verifications">
                        <span class="d-flex align-items-center">
                            <i class="bi bi-patch-check-fill text-warning menu-icon"></i>
                            <span class="menu-title">Payments &amp; Verifications</span>
                        </span>
                        <?php if ($pendingUpiPaymentsCount > 0): ?>
                            <span class="badge bg-danger rounded-pill ms-2"><?= (int)$pendingUpiPaymentsCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="menu-item <?= $isUpiSettingsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/subscription-settings/upi') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Razorpay & UPI Payment Settings">
                        <i class="bi bi-credit-card-2-front-fill text-info menu-icon"></i>
                        <span class="menu-title">Payment &amp; UPI Settings</span>
                    </a>
                </li>
                <li class="menu-item <?= $isOfflineLicActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/offline-licenses') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Offline License Generator">
                        <i class="bi bi-key-fill text-warning menu-icon"></i>
                        <span class="menu-title">Offline Licenses</span>
                    </a>
                </li>
                <li class="menu-item <?= $isBarcodeLicActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/barcode-licenses') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Offline Barcode Feature Licenses">
                        <i class="bi bi-upc-scan text-warning menu-icon"></i>
                        <span class="menu-title">Barcode Licenses</span>
                    </a>
                </li>
                <li class="menu-item <?= $isBillDesignsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/bill-designs') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Bill Designs">
                        <i class="bi bi-palette2 menu-icon"></i>
                        <span class="menu-title">Bill Designs</span>
                    </a>
                </li>
                <li class="menu-item <?= $isEntitlementsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/bill-designs/entitlements') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Company Template Access">
                        <i class="bi bi-key menu-icon"></i>
                        <span class="menu-title">Template Access</span>
                    </a>
                </li>
                <li class="menu-item <?= $isWhatsappActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/bill-designs/settings') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="WhatsApp Settings">
                        <i class="bi bi-whatsapp text-success menu-icon"></i>
                        <span class="menu-title">WhatsApp Settings</span>
                    </a>
                </li>
                <li class="menu-item <?= $isPopupsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/popups') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Tenant Popups">
                        <i class="bi bi-megaphone-fill text-info menu-icon"></i>
                        <span class="menu-title">Tenant Popups</span>
                    </a>
                </li>
                <li class="menu-item <?= $isLogsActive ? 'active' : '' ?>">
                    <a href="<?= url('/sakadmin/logs') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="System Audit Logs">
                        <i class="bi bi-activity menu-icon"></i>
                        <span class="menu-title">System Audit Logs</span>
                    </a>
                </li>

                <li class="menu-header">Tenant View</li>

                <li class="menu-item">
                    <a href="<?= url('/dashboard') ?>" class="menu-link" data-bs-toggle="tooltip" data-bs-placement="right" title="Return to App">
                        <i class="bi bi-box-arrow-left menu-icon"></i>
                        <span class="menu-title">Return to App</span>
                    </a>
                </li>
            </ul>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="app-main">
        <header class="app-navbar bg-white border-bottom">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-sm btn-light border d-flex align-items-center justify-content-center" id="sidebarToggle" title="Toggle Navigation Menu (Ctrl + B)" style="width: 32px; height: 32px;">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <span class="badge bg-danger fs-6"><i class="bi bi-shield-lock-fill me-1"></i> Developer Super Admin</span>
            </div>
            <div>
                <a href="<?= url('/logout') ?>" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-box-arrow-right me-1"></i> Sign Out
                </a>
            </div>
        </header>

        <main class="content-body">
            <?php \App\Core\View::partial('alerts'); ?>
            <?= $content ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="<?= asset('js/app.js') ?>?v=<?= time() ?>"></script>
</body>
</html>
