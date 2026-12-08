<?php
$landingReqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$isDownloadsPage = str_starts_with(rtrim($landingReqPath, '/'), '/downloads');
$homeAnchor = static fn(string $hash): string => $isDownloadsPage ? url('/#' . $hash) : ('#' . $hash);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' | MYSLIP.IN' : 'MYSLIP.IN — Cloud & Offline GST Billing, Inventory & Accounting Software' ?></title>
    <meta name="description" content="Complete GST & Non-GST billing, inventory, double-entry accounting, GSTR-1/3B reports, and multi-user RBAC. Available as Cloud SaaS and 100% Offline Windows Desktop (Standalone & LAN Server-Client).">

    <!-- OpenGraph -->
    <meta property="og:title" content="MYSLIP.IN — Cloud &amp; Offline GST Billing &amp; Accounting Software">
    <meta property="og:description" content="Fast POS billing, stock control, double-entry accounting, and GST compliance — choose Cloud or 100% Offline Standalone & LAN Server-Client editions.">
    <meta property="og:url" content="<?= url('/') ?>">
    <meta property="og:type" content="website">

    <!-- Favicon & Touch Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32x32.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16x16.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="shortcut icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png') ?>?v=<?= time() ?>">

    <!-- Bootstrap 5 & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= asset('css/landing.css') ?>?v=<?= time() ?>" rel="stylesheet">
</head>
<body>
<?php \App\Core\View::partial('preloader'); ?>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-dark sticky-top shadow-sm py-3 landing-navbar">
    <div class="container">
        <a class="navbar-brand fw-bold fs-4 d-flex align-items-center gap-2" href="<?= url('/') ?>">
            <i class="bi bi-receipt text-primary"></i>
            MY<span class="text-info">SLIP</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#landingNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="landingNav">
            <ul class="navbar-nav mx-auto mb-2 mb-lg-0 fw-medium gap-lg-1">
                <li class="nav-item"><a class="nav-link text-light" href="<?= $homeAnchor('modules') ?>">Modules</a></li>
                <li class="nav-item"><a class="nav-link text-light" href="<?= $homeAnchor('cloud-edition') ?>"><i class="bi bi-cloud-check me-1 text-info"></i>Cloud Edition</a></li>
                <li class="nav-item"><a class="nav-link text-light" href="<?= $homeAnchor('offline-edition') ?>"><i class="bi bi-pc-display me-1 text-warning"></i>Offline Software</a></li>
                <li class="nav-item"><a class="nav-link <?= $isDownloadsPage ? 'text-info fw-bold' : 'text-light' ?>" href="<?= url('/downloads') ?>"><i class="bi bi-download me-1 text-info"></i>Downloads</a></li>
                <li class="nav-item"><a class="nav-link text-light" href="<?= $homeAnchor('compare') ?>">Compare</a></li>
                <li class="nav-item"><a class="nav-link text-light" href="<?= $homeAnchor('faq') ?>">FAQ</a></li>
            </ul>

            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <?php if (\App\Core\Session::isAuthenticated()): ?>
                    <a href="<?= url('/dashboard') ?>" class="btn btn-primary btn-sm px-3 fw-bold">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= url('/login') ?>" class="btn btn-outline-light btn-sm px-3 fw-bold">Cloud Login</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- Main Page Content -->
<?= $content ?>

<!-- Footer -->
<footer class="bg-dark text-light py-5" style="background-color: #070b14 !important; border-top: 1px solid rgba(255,255,255,0.08);">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <h4 class="fw-bold mb-3 d-flex align-items-center gap-2 text-white">
                    <i class="bi bi-receipt text-primary"></i> MY<span class="text-info">SLIP</span>
                </h4>
                <p class="text-secondary small mb-3">
                    Complete GST &amp; Non-GST Billing, Inventory Control, Double-Entry Accounting, and Business Reporting built for Indian retail, wholesale, distribution, and service enterprises — available on both Cloud and 100% Offline Desktop.
                </p>
                <div class="d-flex flex-wrap gap-3 small text-secondary">
                    <span><i class="bi bi-shield-check text-success me-1"></i> Tenant Isolated &amp; Encrypted</span>
                    <span><i class="bi bi-hdd-network text-info me-1"></i> Cloud &amp; Offline Ready</span>
                </div>
            </div>

            <div class="col-lg-2 col-6">
                <h6 class="text-white fw-bold mb-3">Modules</h6>
                <ul class="list-unstyled text-secondary small">
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">Sales &amp; Fast POS</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">Purchase &amp; Vendors</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">Inventory &amp; Stock</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">Double-Entry Accounts</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">GSTR-1 &amp; 3B Reports</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('modules') ?>" class="text-secondary text-decoration-none hover-white">Team Roles (RBAC)</a></li>
                </ul>
            </div>

            <div class="col-lg-2 col-6">
                <h6 class="text-white fw-bold mb-3">Editions &amp; Downloads</h6>
                <ul class="list-unstyled text-secondary small">
                    <li class="mb-2"><a href="<?= url('/downloads') ?>" class="text-info text-decoration-none fw-bold"><i class="bi bi-download me-1"></i> Download Center</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('cloud-edition') ?>" class="text-secondary text-decoration-none hover-white"><i class="bi bi-cloud me-1"></i> Cloud Plans</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('offline-edition') ?>" class="text-warning text-decoration-none fw-semibold"><i class="bi bi-pc-display me-1"></i> Offline Standalone (&#8377;6,999)</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('offline-edition') ?>" class="text-warning text-decoration-none fw-semibold"><i class="bi bi-diagram-3 me-1"></i> LAN Server + Client</a></li>
                    <li class="mb-2"><a href="<?= $homeAnchor('compare') ?>" class="text-secondary text-decoration-none hover-white">Cloud vs Offline</a></li>
                </ul>
            </div>

            <div class="col-lg-4">
                <h6 class="text-white fw-bold mb-3">Get Started Today</h6>
                <p class="text-secondary small">Try MYSLIP Cloud free for 30 days with no credit card required, or order the 100% Offline Desktop &amp; LAN edition for your store.</p>
                <div class="d-grid gap-2">
                    <a href="<?= url('/register') ?>" class="btn btn-primary fw-bold">
                        <i class="bi bi-lightning-charge-fill me-1"></i> Start 30-Day Cloud Free Trial
                    </a>
                    <a href="#offline-edition" class="btn btn-outline-warning fw-bold">
                        <i class="bi bi-pc-display me-1"></i> Explore Offline Edition Pricing
                    </a>
                </div>
            </div>
        </div>

        <hr class="border-secondary my-4">

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center text-secondary small">
            <p class="mb-0">&copy; <?= date('Y') ?> MYSLIP.IN &mdash; SAKSOFTLABS. All Rights Reserved. Made for Indian Businesses.</p>
            <div class="d-flex gap-3 mt-2 mt-md-0">
                <span>Cloud SaaS</span>
                <span>&bull;</span>
                <span>Offline Standalone</span>
                <span>&bull;</span>
                <span>LAN Server&ndash;Client</span>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
