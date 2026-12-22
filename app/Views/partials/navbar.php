<?php
$companyName = \App\Core\Session::get('company_name', 'My Company');
$companyId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$fyId = (int)(\App\Core\Session::getFinancialYearId() ?? 0);
$fyName = \App\Core\Session::get('financial_year_name', '2026-2027');
$fyStatus = \App\Core\Session::getFinancialYearStatus();
$fyOpeningStatus = \App\Core\Session::getFinancialYearOpeningStatus();
$fyIsClosed = \App\Core\Session::isFinancialYearClosed();
$allowedFys = $companyId > 0 ? \App\Services\FinancialYearService::getAllowedFinancialYears($companyId) : [];
$userName = \App\Core\Session::get('user_name', 'User');
$userEmail = \App\Core\Session::get('user_email', '');
$gstEnabled = \App\Core\Session::get('gst_enabled', true);
?>
<header class="app-navbar">
    <div class="d-flex align-items-center gap-3">
        <button type="button" class="btn btn-sm btn-light border d-flex align-items-center justify-content-center" id="sidebarToggle" title="Toggle Navigation Menu (Ctrl + B)" style="width: 32px; height: 32px;">
            <i class="bi bi-list fs-5"></i>
        </button>
        <span class="navbar-brand-mobile">MYSLIP</span>

        <!-- Company & FY Badge -->
        <div class="d-flex align-items-center gap-2">
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-dark dropdown-toggle fw-bold d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-building text-primary"></i>
                    <span><?= e($companyName) ?></span>
                </button>
                <ul class="dropdown-menu shadow">
                    <li><h6 class="dropdown-header">Switch Company</h6></li>
                    <li><a class="dropdown-item" href="<?= url('/company/switch') ?>"><i class="bi bi-arrow-repeat me-2"></i> Select Another Company</a></li>
                    <?php if (can('settings.create_company')): ?>
                    <li><a class="dropdown-item" href="<?= url('/company/create') ?>"><i class="bi bi-plus-circle me-2"></i> Add New Company</a></li>
                    <?php endif; ?>
                    <?php if (can('settings.manage')): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= url('/settings') ?>"><i class="bi bi-gear me-2"></i> Company Settings</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <?php
            $fyBtnClass = 'btn-outline-secondary';
            $fyIcon = 'bi-calendar3';
            if ($fyIsClosed) {
                $fyBtnClass = 'btn-outline-dark bg-dark-subtle';
                $fyIcon = 'bi-lock-fill text-dark';
            } elseif ($fyStatus === 'reopened') {
                $fyBtnClass = 'btn-outline-warning text-dark';
                $fyIcon = 'bi-unlock-fill text-warning';
            } elseif ($fyOpeningStatus === 'reconciliation_required') {
                $fyBtnClass = 'btn-outline-warning text-dark';
                $fyIcon = 'bi-exclamation-triangle-fill text-warning';
            } elseif ($fyStatus === 'provisional_open') {
                $fyBtnClass = 'btn-outline-info text-dark';
                $fyIcon = 'bi-calendar2-check text-info';
            }
            ?>
            <div class="dropdown d-none d-md-inline-block">
                <button class="btn btn-sm <?= $fyBtnClass ?> dropdown-toggle fw-semibold d-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown" title="Switch Financial Year">
                    <i class="bi <?= $fyIcon ?>"></i>
                    <span>FY: <?= e($fyName) ?></span>
                    <?php if ($fyIsClosed): ?>
                        <span class="badge bg-dark text-white ms-1" style="font-size: 0.65rem;">CLOSED</span>
                    <?php elseif ($fyStatus === 'reopened'): ?>
                        <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;">REOPENED</span>
                    <?php elseif ($fyOpeningStatus === 'reconciliation_required'): ?>
                        <span class="badge bg-warning text-dark ms-1" style="font-size: 0.65rem;">SYNC</span>
                    <?php elseif ($fyStatus === 'provisional_open'): ?>
                        <span class="badge bg-info text-dark ms-1" style="font-size: 0.65rem;">PROVISIONAL</span>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu shadow" style="min-width: 265px;">
                    <li><h6 class="dropdown-header d-flex justify-content-between align-items-center"><span>Select Financial Year</span><span class="text-muted fw-normal">Apr – Mar</span></h6></li>
                    <?php foreach ($allowedFys as $optFy):
                        $optId = (int)$optFy['id'];
                        $optActive = ($optId === $fyId);
                        $optStatus = (string)($optFy['status'] ?? (!empty($optFy['is_closed']) ? 'closed' : 'active'));
                        $optOpStatus = (string)($optFy['opening_status'] ?? 'initial');
                        $optBadge = match (true) {
                            $optStatus === 'closed' => '<span class="badge bg-secondary" style="font-size:0.65rem;">Closed</span>',
                            $optStatus === 'reopened' => '<span class="badge bg-warning text-dark" style="font-size:0.65rem;">Reopened</span>',
                            $optOpStatus === 'reconciliation_required' => '<span class="badge bg-warning text-dark" style="font-size:0.65rem;">Sync Needed</span>',
                            $optStatus === 'provisional_open' => '<span class="badge bg-info text-dark" style="font-size:0.65rem;">Provisional</span>',
                            default => '<span class="badge bg-success-subtle text-success border" style="font-size:0.65rem;">Open</span>',
                        };
                    ?>
                    <li>
                        <a class="dropdown-item d-flex align-items-center justify-content-between gap-2 <?= $optActive ? 'active fw-bold' : '' ?>" href="<?= url('/settings/financial-years/switch/' . $optId) ?>">
                            <span>
                                <i class="bi <?= $optActive ? 'bi-check-circle-fill me-1' : 'bi-calendar3 me-1 opacity-50' ?>"></i>
                                FY <?= e($optFy['fy_name']) ?>
                            </span>
                            <?= $optBadge ?>
                        </a>
                    </li>
                    <?php endforeach; ?>
                    <?php if (can_any(['fy.view', 'fy.close', 'settings.manage'])): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item fw-semibold text-primary" href="<?= url('/settings/financial-years') ?>">
                            <i class="bi bi-calendar2-range me-2"></i> Manage &amp; Close Financial Years
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>

            <?php if ($gstEnabled): ?>
                <span class="badge bg-success-subtle text-success border d-none d-sm-inline-block">
                    <i class="bi bi-check2-circle me-1"></i> GST ON
                </span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-muted border d-none d-sm-inline-block">
                    NON-GST Mode
                </span>
            <?php endif; ?>

            <button type="button"
                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 fw-semibold"
                    id="btnHardReindex"
                    title="Hard Refresh &amp; Clear Cache (Ctrl + Shift + R)">
                <i class="bi bi-arrow-clockwise" id="reindexIcon"></i>
                <span>Reindex</span>
            </button>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        <!-- Quick Action: New Sale (F2) -->
        <?php if (can('sales.create')): ?>
        <a href="<?= url('/sales/create') ?>" class="btn btn-sm btn-primary-custom d-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-plus-lg"></i>
            <span class="d-none d-md-inline">New Sale</span>
            <span class="kbd-shortcut d-none d-lg-inline ms-1">F2</span>
        </a>
        <?php endif; ?>

        <?php if (!\App\Core\Session::isSuperAdmin()): ?>
        <!-- Fullscreen Toggle Button -->
        <button type="button" class="btn btn-sm btn-light border d-flex align-items-center justify-content-center" id="btnToggleFullscreen" title="Toggle Fullscreen" style="width: 32px; height: 32px;">
            <i class="bi bi-arrows-fullscreen" id="fsIcon"></i>
        </button>
        <?php endif; ?>

        <!-- User Profile Dropdown -->
        <div class="dropdown">
            <button class="btn btn-sm btn-light border dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width: 26px; height: 26px; font-size: 0.75rem; font-weight: 700;">
                    <?= strtoupper(substr($userName, 0, 1)) ?>
                </div>
                <span class="d-none d-md-inline fw-semibold"><?= e($userName) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
                <li>
                    <div class="px-3 py-2">
                        <div class="fw-bold"><?= e($userName) ?></div>
                        <div class="text-muted small"><?= e($userEmail) ?></div>
                        <?php $navRoles = \App\Core\Session::getRoleNames(); if (!empty($navRoles)): ?>
                        <div class="mt-1 d-flex flex-wrap gap-1">
                            <?php foreach ($navRoles as $rn): ?>
                                <span class="badge bg-primary-subtle text-primary border" style="font-size: 0.65rem;"><?= e($rn) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <?php if (can('settings.manage_subscription')): ?>
                <li><a class="dropdown-item" href="<?= url('/subscription/plans') ?>"><i class="bi bi-award me-2"></i> My Subscription</a></li>
                <?php endif; ?>
                <?php if (can('settings.manage')): ?>
                <li><a class="dropdown-item" href="<?= url('/settings') ?>"><i class="bi bi-gear me-2"></i> Settings</a></li>
                <?php endif; ?>
                <?php if (can_any(['users.view', 'users.manage'])): ?>
                <li><a class="dropdown-item" href="<?= url('/settings/users') ?>"><i class="bi bi-people me-2"></i> Users &amp; Team</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="<?= url('/logout') ?>"><i class="bi bi-box-arrow-right me-2"></i> Sign Out</a></li>
            </ul>
        </div>
    </div>
</header>
