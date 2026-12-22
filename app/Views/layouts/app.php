<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>MYSLIP.IN Billing & Accounting</title>
    
    <!-- Favicon & Touch Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32x32.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16x16.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="shortcut icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png') ?>?v=<?= time() ?>">
    
    <!-- Bootstrap 5 CSS & Icons CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    
    <!-- Application CSS -->
    <link href="<?= asset('css/app.css') ?>?v=<?= time() ?>" rel="stylesheet">
    <link href="<?= asset('css/print.css') ?>?v=<?= time() ?>" rel="stylesheet">
    <link rel="manifest" href="<?= asset('manifest.json') ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    
    <script>
        window.APP_URL = "<?= url() ?>";
        window.GST_ENABLED = <?= \App\Core\Session::get('gst_enabled', true) ? 'true' : 'false' ?>;
        window.CURRENCY_SYMBOL = "<?= \App\Core\Session::get('currency_symbol', '₹') ?>";
    </script>
</head>
<body>
<?php \App\Core\View::partial('preloader'); ?>

<div class="app-wrapper">
    <!-- Sidebar -->
    <?php \App\Core\View::partial('sidebar'); ?>

    <!-- Main Content -->
    <div class="app-main">
        <!-- Top Navbar -->
        <?php \App\Core\View::partial('navbar'); ?>

        <!-- Content Area -->
        <main class="content-body">
            <!-- Flash Messages -->
            <?php \App\Core\View::partial('alerts'); ?>

            <!-- Financial Year Status Banners (Closed Read-Only / Reopened / Reconciliation Needed) -->
            <?php
            $bannerFyName = \App\Core\Session::get('financial_year_name', '');
            $bannerFyClosed = \App\Core\Session::isFinancialYearClosed();
            $bannerFyStatus = \App\Core\Session::getFinancialYearStatus();
            $bannerFyOpStatus = \App\Core\Session::getFinancialYearOpeningStatus();
            ?>
            <?php if ($bannerFyClosed): ?>
                <div class="alert alert-secondary border-dark d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 py-2 shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-lock-fill fs-5 text-dark"></i>
                        <div>
                            <strong>Historical Financial Year — FY <?= e($bannerFyName) ?> (Closed / Read-Only):</strong>
                            <span>You can view, print, and export all records from this year, but creating or modifying transactions is locked.</span>
                        </div>
                    </div>
                    <a href="<?= url('/settings/financial-years') ?>" class="btn btn-sm btn-dark fw-semibold">
                        <i class="bi bi-calendar2-range me-1"></i> Financial Years
                    </a>
                </div>
            <?php elseif ($bannerFyStatus === 'reopened'): ?>
                <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 py-2 shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-unlock-fill fs-5"></i>
                        <div>
                            <strong>FY <?= e($bannerFyName) ?> is Reopened for Audit Adjustments:</strong>
                            <span>Any changes made here will require re-closing and reconciling the next Financial Year's opening balances.</span>
                        </div>
                    </div>
                    <a href="<?= url('/settings/financial-years') ?>" class="btn btn-sm btn-warning fw-semibold">
                        <i class="bi bi-check2-square me-1"></i> Re-Close &amp; Reconcile
                    </a>
                </div>
            <?php elseif ($bannerFyOpStatus === 'reconciliation_required'): ?>
                <div class="alert alert-warning border-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 py-2 shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-arrow-repeat fs-5"></i>
                        <div>
                            <strong>Opening Balance Sync Recommended (FY <?= e($bannerFyName) ?>):</strong>
                            <span>Transactions were modified in the previous Financial Year after provisional opening balances were generated.</span>
                        </div>
                    </div>
                    <a href="<?= url('/settings/financial-years') ?>" class="btn btn-sm btn-warning fw-semibold">
                        <i class="bi bi-arrow-repeat me-1"></i> Review &amp; Sync Openings
                    </a>
                </div>
            <?php endif; ?>

            <!-- Subscription Expiry Warning Banner -->
            <?php if (\App\Core\Session::get('is_subscription_expired')): ?>
                <div class="alert alert-danger d-flex align-items-center justify-content-between mb-4 shadow-sm" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-exclamation-octagon-fill fs-4"></i>
                        <div>
                            <strong>Subscription Expired!</strong>
                            <span>Your company license has expired. New transactions are locked. Please renew to continue seamless operations.</span>
                        </div>
                    </div>
                    <a href="<?= url('/subscription/plans') ?>" class="btn btn-sm btn-danger fw-bold">
                        <i class="bi bi-arrow-repeat me-1"></i> Renew Plan
                    </a>
                </div>
            <?php endif; ?>

            <!-- View Injected Content -->
            <?= $content ?>
        </main>

        <!-- Footer -->
        <?php \App\Core\View::partial('footer'); ?>
    </div>
</div>

<!-- Bootstrap 5 Bundle JS & Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="<?= asset('js/app.js') ?>?v=<?= time() ?>"></script>

<?php if (!\App\Core\Session::isSuperAdmin()): ?>
<script>
(function() {
    // 1. Manual Fullscreen Toggle (Auto-fullscreen disabled)
    try {
        localStorage.removeItem('myslip_fullscreen_locked');
        sessionStorage.removeItem('myslip_auto_fullscreen');
        sessionStorage.removeItem('myslip_fullscreen_disabled');
    } catch(e) {}

    function toggleFullscreen() {
        if (!document.fullscreenElement) {
            const el = document.documentElement;
            const rfs = el.requestFullscreen || el.webkitRequestFullscreen || el.mozRequestFullScreen || el.msRequestFullscreen;
            if (rfs) {
                rfs.call(el).catch(function() {});
            }
        } else {
            const efs = document.exitFullscreen || document.webkitExitFullscreen || document.mozCancelFullScreen || document.msExitFullscreen;
            if (efs) {
                efs.call(document).catch(function() {});
            }
        }
    }

    function updateIcon() {
        const isFs = !!document.fullscreenElement;
        const icon = document.getElementById('fsIcon');
        if (icon) {
            icon.className = isFs ? 'bi bi-fullscreen-exit text-primary' : 'bi bi-arrows-fullscreen';
        }
        const btn = document.getElementById('btnToggleFullscreen');
        if (btn) {
            btn.title = isFs ? 'Exit Fullscreen' : 'Enter Fullscreen (F11)';
        }
    }

    // 2. Seamless In-App Sidebar Navigation
    // Keeps document alive so browser NEVER drops out of fullscreen when clicking sidebar menus
    function navigateSeamless(url) {
        const mainContent = document.querySelector('.content-body');
        if (mainContent) {
            mainContent.style.opacity = '0.5';
            mainContent.style.transition = 'opacity 0.15s ease';
        }

        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function(res) {
            if (!res.ok) {
                window.location.href = url;
                return null;
            }
            if (res.url && res.url.includes('/login')) {
                window.location.href = res.url;
                return null;
            }
            return res.text();
        })
        .then(function(html) {
            if (!html) return;
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            // 1. Update Title
            if (doc.title) {
                document.title = doc.title;
            }

            // 2. Update Sidebar (active state)
            const newMenu = doc.querySelector('.sidebar-menu');
            const curMenu = document.querySelector('.sidebar-menu');
            if (newMenu && curMenu) {
                curMenu.innerHTML = newMenu.innerHTML;
            }

            // 3. Update Navbar Content
            const newNavbar = doc.querySelector('.app-navbar');
            const curNavbar = document.querySelector('.app-navbar');
            if (newNavbar && curNavbar) {
                curNavbar.innerHTML = newNavbar.innerHTML;
            }

            // 4. Update Main Content & Execute Scripts
            const newBody = doc.querySelector('.content-body');
            const curBody = document.querySelector('.content-body');
            if (newBody && curBody) {
                curBody.innerHTML = newBody.innerHTML;
                curBody.style.opacity = '1';

                const scripts = Array.from(curBody.querySelectorAll('script'));
                scripts.forEach(function(oldScript) {
                    const newScript = document.createElement('script');
                    Array.from(oldScript.attributes).forEach(function(attr) {
                        newScript.setAttribute(attr.name, attr.value);
                    });
                    if (oldScript.src) {
                        newScript.src = oldScript.src;
                    } else {
                        newScript.text = oldScript.innerHTML;
                    }
                    oldScript.parentNode.replaceChild(newScript, oldScript);
                });
            }

            // 5. Update browser history & internal Esc navigation stack
            window.history.pushState({ url: url }, '', url);
            if (typeof window.myslipOnPageNavigated === 'function') {
                window.myslipOnPageNavigated(url);
            }

            // 6. Scroll to top
            window.scrollTo(0, 0);

            // 7. Re-initialize Global Datepickers
            if (typeof initGlobalDatepickers === 'function') {
                initGlobalDatepickers();
            }

            // 8. Close mobile sidebar if open
            const sidebar = document.querySelector('.app-sidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (sidebar && sidebar.classList.contains('show')) {
                sidebar.classList.remove('show');
                if (backdrop) backdrop.classList.remove('show');
                document.body.classList.remove('sidebar-open');
            }

            // 9. Dispatch DOMContentLoaded for newly loaded page listeners
            document.dispatchEvent(new Event('DOMContentLoaded'));
            updateIcon();

            // 10. Check targeted tenant popups for the newly navigated page
            if (typeof window.myslipCheckTenantPopup === 'function') {
                window.myslipCheckTenantPopup();
            }
        })
        .catch(function(err) {
            console.error('Seamless load fallback:', err);
            window.location.href = url;
        });
    }

    // Expose seamless navigation helper for global Esc back navigation
    window.myslipNavigateSeamless = navigateSeamless;

    // Listen to browser Back/Forward navigation
    window.addEventListener('popstate', function() {
        if (window.location.href) {
            navigateSeamless(window.location.href);
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        updateIcon();

        // Delegate Click on Sidebar Menu Links & Navbar Links
        document.addEventListener('click', function(e) {
            const link = e.target.closest('.app-sidebar a, .navbar-brand-mobile, a.seamless-link');
            if (!link) return;

            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            if (link.target === '_blank' || link.hasAttribute('download')) return;
            if (href.includes('/logout') || href.includes('/invoices/print') || href.includes('/invoices/view') || href.includes('/export')) return;

            // Internal link -> navigate seamlessly
            if (href.startsWith('/') || href.startsWith(window.location.origin)) {
                e.preventDefault();
                navigateSeamless(href);
            }
        });

        // Fullscreen Toggle Button in Navbar (delegated)
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('#btnToggleFullscreen');
            if (btn) {
                e.preventDefault();
                e.stopPropagation();
                toggleFullscreen();
            }
        });
    });

    document.addEventListener('fullscreenchange', updateIcon);
    document.addEventListener('webkitfullscreenchange', updateIcon);
})();
</script>
<?php endif; ?>

<?php if (\App\Core\Session::getCompanyId()): ?>
    <?php
    $popupPreviewMode = false;
    \App\Core\View::partial('tenant_popup_renderer', ['popupPreviewMode' => false]);
    ?>
<?php endif; ?>

<style>
@keyframes myslipSpin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
.myslip-spin {
    display: inline-block;
    animation: myslipSpin 0.65s linear infinite;
}
</style>
<script>
(function() {
    // Clean temporary _reindex cache-buster query param from URL bar after hard reload
    try {
        const curUrl = new URL(window.location.href);
        if (curUrl.searchParams.has('_reindex')) {
            curUrl.searchParams.delete('_reindex');
            window.history.replaceState({}, document.title, curUrl.toString());
        }
    } catch (e) {}

    // Hard Refresh ("Reindex" — equivalent to Ctrl + Shift + R)
    async function triggerHardReindex(btn) {
        if (btn) {
            btn.disabled = true;
            const icon = btn.querySelector('i');
            if (icon) icon.classList.add('myslip-spin');
        }

        // 1. Clear browser Cache Storage if available
        try {
            if ('caches' in window && typeof caches.keys === 'function') {
                const keys = await caches.keys();
                await Promise.all(keys.map(function(k) { return caches.delete(k); }));
            }
        } catch (e) {}

        // 2. Refresh Service Worker registrations if any
        try {
            if ('serviceWorker' in navigator && typeof navigator.serviceWorker.getRegistrations === 'function') {
                const regs = await navigator.serviceWorker.getRegistrations();
                await Promise.all(regs.map(function(r) { return r.update(); }));
            }
        } catch (e) {}

        // 3. Bust browser HTTP cache for current URL & hard reload
        try {
            const target = new URL(window.location.href);
            target.searchParams.set('_reindex', String(Date.now()));
            // Trigger cache-bypassing fetch first so browser revalidates current document
            fetch(target.toString(), { cache: 'reload', credentials: 'same-origin' })
                .catch(function() {})
                .finally(function() {
                    window.location.replace(target.toString());
                });
        } catch (e) {
            window.location.reload(true);
        }
    }

    // Delegated click listener so button works after seamless SPA navigation too
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('#btnHardReindex');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        triggerHardReindex(btn);
    });
})();
</script>

</body>
</html>
