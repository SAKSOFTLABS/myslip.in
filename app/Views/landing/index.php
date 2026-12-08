<?php
$waNum = preg_replace('/[^0-9]/', '', (string)($supportWhatsapp ?? ''));
$waStandaloneText = "Hello MYSLIP Team,\nI would like to order MYSLIP Offline Standalone Edition (₹6,999). Please share installation & license details.";
$waLanDefaultText = "Hello MYSLIP Team,\nI would like to order MYSLIP Offline Server-Client LAN Edition:\n- 1 Server PC: ₹6,999\n- 1 Client PC: ₹1,500\n- Estimated Total: ₹8,499\nPlease share setup & license details.";
$waStandaloneUrl = $waNum !== '' ? ('https://wa.me/' . $waNum . '?text=' . rawurlencode($waStandaloneText)) : url('/register');
$waLanDefaultUrl = $waNum !== '' ? ('https://wa.me/' . $waNum . '?text=' . rawurlencode($waLanDefaultText)) : url('/register');
?>

<!-- ==================== 1. HERO SECTION ==================== -->
<section class="landing-hero text-center text-lg-start">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="badge bg-info-subtle text-info fw-bold mb-3 px-3 py-2 rounded-pill">
                    <i class="bi bi-shield-check me-1"></i> 100% Indian GST &amp; Non-GST Compliant
                </div>
                <h1 class="text-white">
                    Complete Billing, Inventory &amp; Accounting &mdash; <span class="text-info">Cloud</span> or <span class="text-warning">Offline</span>
                </h1>
                <p class="hero-lead">
                    Run ultra-fast POS invoicing, barcode stock control, double-entry accounting, multi-user RBAC, and GSTR-1/3B filing. Choose <strong>Cloud SaaS</strong> for anywhere access or <strong>Myslip - Electron Offline</strong> for 100% internet-free shop &amp; LAN billing.
                </p>

                <div class="hero-edition-pills justify-content-center justify-content-lg-start">
                    <a href="#cloud-edition" class="hero-edition-pill hero-pill-cloud">
                        <i class="bi bi-cloud-check-fill text-info"></i>
                        <span>Cloud Edition &mdash; 30-Day Free Trial</span>
                    </a>
                    <a href="#offline-edition" class="hero-edition-pill hero-pill-offline">
                        <i class="bi bi-pc-display-horizontal text-warning"></i>
                        <span>Offline Edition &mdash; From &#8377;6,999</span>
                    </a>
                </div>

                <div class="d-flex flex-column flex-sm-row gap-3 justify-content-center justify-content-lg-start mb-4">
                    <a href="<?= url('/register') ?>" class="btn btn-primary btn-lg fw-bold px-4 shadow">
                        <i class="bi bi-lightning-charge-fill me-1"></i> Start 30-Day Cloud Trial
                    </a>
                    <a href="#offline-edition" class="btn btn-warning btn-lg fw-bold px-4 text-dark shadow-sm">
                        <i class="bi bi-windows me-1"></i> Offline Pricing
                    </a>
                    <a href="#modules" class="btn btn-outline-light btn-lg fw-semibold px-3">
                        <i class="bi bi-grid-1x2 me-1"></i> Modules
                    </a>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-4 text-secondary small justify-content-center justify-content-lg-start">
                    <div><i class="bi bi-check2-circle text-success me-1"></i> No Credit Card Required</div>
                    <div><i class="bi bi-check2-circle text-success me-1"></i> A4, A5 &amp; 3&quot; Thermal POS</div>
                    <div><i class="bi bi-check2-circle text-success me-1"></i> Standalone &amp; Multi-PC LAN</div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="position-relative p-2 rounded-4 shadow-lg border" style="background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.16) !important;">
                    <div class="bg-dark rounded-3 p-3 p-sm-4 text-start text-light" style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.84rem;">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                            <span class="text-info fw-bold"><i class="bi bi-receipt me-1"></i> MYSLIP Fast POS Terminal</span>
                            <div class="d-flex gap-1">
                                <span class="badge bg-primary">Cloud / Offline</span>
                                <span class="badge bg-success">GST Active</span>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between small mb-2 text-secondary">
                            <span>Customer: <strong class="text-white">Sharma Trading Co.</strong></span>
                            <span>Shortcut: <kbd class="bg-secondary">F2</kbd> New Sale</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-dark table-sm mb-3 align-middle">
                                <thead>
                                    <tr class="text-secondary">
                                        <th>Item</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Rate</th>
                                        <th class="text-end">GST</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>LED 43&quot; Smart TV</td>
                                        <td class="text-center">2 PCS</td>
                                        <td class="text-end">&#8377;22,000</td>
                                        <td class="text-end">18%</td>
                                        <td class="text-end">&#8377;51,920</td>
                                    </tr>
                                    <tr>
                                        <td>Bluetooth Soundbar</td>
                                        <td class="text-center">5 NOS</td>
                                        <td class="text-end">&#8377;1,500</td>
                                        <td class="text-end">18%</td>
                                        <td class="text-end">&#8377;8,850</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary fw-bold">
                            <span class="text-light">Grand Total (Auto Ledger &amp; Stock Sync)</span>
                            <span class="text-success fs-5">&#8377;60,770.00</span>
                        </div>
                        <div class="mt-3 d-flex gap-2">
                            <span class="btn btn-sm btn-primary w-50 disabled opacity-100"><i class="bi bi-printer me-1"></i> Print A4 / 80mm Thermal</span>
                            <span class="btn btn-sm btn-success w-50 disabled opacity-100"><i class="bi bi-whatsapp me-1"></i> WhatsApp PDF + UPI QR</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Quick Capability Strip -->
<section class="hero-stat-strip">
    <div class="container">
        <div class="row g-3 text-center text-md-start">
            <div class="col-6 col-lg-3">
                <div class="hero-stat-item">
                    <div class="hero-stat-icon bg-primary-subtle text-primary"><i class="bi bi-receipt-cutoff"></i></div>
                    <div>
                        <div class="fw-bold small text-dark">GST &amp; Non-GST</div>
                        <div class="text-muted" style="font-size: 0.78rem;">Auto CGST/SGST/IGST</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="hero-stat-item">
                    <div class="hero-stat-icon bg-success-subtle text-success"><i class="bi bi-boxes"></i></div>
                    <div>
                        <div class="fw-bold small text-dark">Real-Time Stock</div>
                        <div class="text-muted" style="font-size: 0.78rem;">Barcode &amp; Opening Stock</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="hero-stat-item">
                    <div class="hero-stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-journal-check"></i></div>
                    <div>
                        <div class="fw-bold small text-dark">Full Accounting</div>
                        <div class="text-muted" style="font-size: 0.78rem;">P&amp;L, Trial Balance &amp; B/S</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="hero-stat-item">
                    <div class="hero-stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-people-fill"></i></div>
                    <div>
                        <div class="fw-bold small text-dark">Multi-User RBAC</div>
                        <div class="text-muted" style="font-size: 0.78rem;">Role &amp; Permission Control</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ==================== 2. COMPLETE MODULE DETAILS SECTION ==================== -->
<section id="modules" class="py-5 bg-white">
    <div class="container py-4">
        <div class="text-center mx-auto mb-5" style="max-width: 760px;">
            <div class="section-eyebrow bg-primary-subtle text-primary">
                <i class="bi bi-grid-3x3-gap-fill"></i> Complete Software Modules
            </div>
            <h2 class="section-heading mb-3">All-In-One Business Suite Built for Indian MSMEs</h2>
            <p class="text-muted mb-0">
                Every module works seamlessly together &mdash; creating a sale automatically updates your stock ledger, customer balance, GST tax registers, and Profit &amp; Loss account in real time. Available identically in both <strong>Cloud</strong> and <strong>Offline</strong> editions.
            </p>
        </div>

        <div class="row g-4">
            <!-- Module 1: Sales & Fast POS Billing -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge bg-primary-subtle text-primary">
                        <i class="bi bi-cart-check-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-1">Sales &amp; Fast POS Billing</h5>
                    <p class="text-muted small mb-2">Built for high-speed retail counters, wholesalers, and service billing.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GST &amp; Non-GST Modes:</strong> Auto CGST+SGST / IGST calculation by state or clean Non-GST bills of supply.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Fast Counter Shortcuts:</strong> Keyboard shortcuts (<kbd>F2</kbd> Sale, <kbd>F4</kbd> Search), USB barcode scanning, and Quick-Add Customer/Item modals.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Sales Returns &amp; Credit Notes:</strong> Instant stock restoration and party ledger credit adjustment.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Multi-Format Print &amp; WhatsApp:</strong> A4, A5, 3-inch (80mm) Thermal POS, Custom Bill Design Gallery, and WhatsApp PDF with UPI QR.</span></li>
                    </ul>
                </div>
            </div>

            <!-- Module 2: Purchases & Vendor Management -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge bg-info-subtle text-info-emphasis">
                        <i class="bi bi-truck"></i>
                    </div>
                    <h5 class="fw-bold mb-1">Purchases &amp; Supplier Control</h5>
                    <p class="text-muted small mb-2">Track supplier bills, input GST credits, and vendor payables effortlessly.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Purchase Invoicing:</strong> Record supplier bills with GST input tax breakdown, discounts, and quick-add vendor/item support.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Purchase Returns &amp; Debit Notes:</strong> Deduct damaged/returned stock and adjust vendor balances automatically.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Vendor Master &amp; Payables:</strong> Complete supplier contact book, GSTIN tracking, and bill-by-bill payable ledger.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Purchase Analytics:</strong> Vendor-wise and item-wise purchase registers with Excel export.</span></li>
                    </ul>
                </div>
            </div>

            <!-- Module 3: Inventory & Stock Engine -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge bg-success-subtle text-success">
                        <i class="bi bi-box-seam-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-1">Inventory &amp; Stock Ledger</h5>
                    <p class="text-muted small mb-2">Accurate, audit-ready stock tracking across every inward and outward movement.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Complete Item Master:</strong> SKU/Item Code, Barcode, HSN/SAC, Categories/Groups, Units, Cost Rate, Selling Rate, and MRP.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Opening Stock &amp; Adjustments:</strong> Dedicated Opening Stock vouchers with instant stock valuation and quick product creation.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Stock History &amp; Reorder Alerts:</strong> Full item-wise stock movement ledger, low-stock dashboard alerts, and stock valuation.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Item-Wise Profit Margin:</strong> Analyze real profit and margin per product and category.</span></li>
                    </ul>
                </div>
            </div>

            <!-- Module 4: Double-Entry Accounting & Vouchers -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge bg-warning-subtle text-warning-emphasis">
                        <i class="bi bi-journal-bookmark-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-1">Double-Entry Accounting</h5>
                    <p class="text-muted small mb-2">Automated CA-grade accounting engine built right into your billing workflow.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Vouchers Suite:</strong> Receipt Vouchers, Payment Vouchers, Journal Entries, and customizable Chart of Accounts.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Books of Account:</strong> Real-time Cash Book, Bank Book, Day Book, and Customer/Vendor Party Ledgers.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Financial Statements:</strong> Instant Trial Balance, Profit &amp; Loss Statement, and Balance Sheet per Financial Year.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Automated Postings:</strong> Zero manual double-entry needed &mdash; every transaction balances automatically.</span></li>
                    </ul>
                </div>
            </div>

            <!-- Module 5: GST Compliance & Business Reports -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge bg-danger-subtle text-danger">
                        <i class="bi bi-file-earmark-bar-graph-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-1">GST Filing &amp; MIS Reports</h5>
                    <p class="text-muted small mb-2">Ready-to-file tax registers and executive business reports in one click.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GSTR-1 Ready:</strong> B2B invoices, B2C Large/Small summary, Credit/Debit notes, and HSN-wise summary.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GSTR-3B &amp; Tax Registers:</strong> Output GST vs Input ITC summary ready for your CA or accountant.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Sales &amp; Profit Reports:</strong> Daily/monthly sales summaries, item-wise sales, receivables &amp; payables ageing.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>1-Click Exports:</strong> Download any report to Excel (XLSX/CSV) or clean printable PDF format.</span></li>
                    </ul>
                </div>
            </div>

            <!-- Module 6: Multi-User RBAC, Multi-Company & Backups -->
            <div class="col-md-6 col-lg-4">
                <div class="module-card">
                    <div class="module-icon-badge" style="background: #eef2ff; color: #4f46e5;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-1">Team RBAC, Security &amp; Backups</h5>
                    <p class="text-muted small mb-2">Enterprise-grade access control, audit trails, and peace-of-mind backups.</p>
                    <ul class="module-bullet-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Granular Role Permissions:</strong> Prebuilt Owner, Manager, Cashier &amp; Accountant roles plus custom roles and per-user overrides.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Multi-Company &amp; FY Switching:</strong> Manage multiple firms and financial years cleanly with strict data isolation.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Audit Logs &amp; Session Control:</strong> Track user actions and revoke active staff sessions anytime.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Encrypted Backups &amp; Restore:</strong> 1-click JSON backups in Cloud and AES-256-GCM scheduled backups in Offline edition.</span></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ==================== 3. CLOUD EDITION — DETAILS & PRICING ==================== -->
<section id="cloud-edition" class="cloud-section py-5">
    <div class="container py-4">
        <div class="text-center mx-auto mb-4" style="max-width: 760px;">
            <div class="section-eyebrow bg-primary text-white">
                <i class="bi bi-cloud-check-fill"></i> Edition 1 &mdash; Cloud Software (SaaS)
            </div>
            <h2 class="section-heading mb-3">MYSLIP Cloud Edition &mdash; Work From Anywhere</h2>
            <p class="text-muted mb-0">
                Hosted securely on the cloud with zero server maintenance. Log in from your shop PC, laptop, tablet, or mobile browser &mdash; or install our lightweight Cloud Windows App. Start with a <strong>30-day free trial</strong> and upgrade anytime.
            </p>
        </div>

        <!-- Cloud Feature Highlights Strip -->
        <div class="cloud-highlight-bar mb-5">
            <div class="row g-3 text-center text-md-start align-items-center">
                <div class="col-sm-6 col-lg-3">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                        <i class="bi bi-globe2 fs-3 text-primary"></i>
                        <div>
                            <div class="fw-bold small">Access Anywhere 24&times;7</div>
                            <div class="text-muted" style="font-size: 0.78rem;">PC, Mac, Tablet &amp; Mobile</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                        <i class="bi bi-arrow-repeat fs-3 text-info"></i>
                        <div>
                            <div class="fw-bold small">Auto Cloud Sync &amp; Updates</div>
                            <div class="text-muted" style="font-size: 0.78rem;">Always on the latest version</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                        <i class="bi bi-credit-card-2-front fs-3 text-success"></i>
                        <div>
                            <div class="fw-bold small">Instant Online Upgrades</div>
                            <div class="text-muted" style="font-size: 0.78rem;">Razorpay &amp; UPI QR supported</div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="d-flex align-items-center gap-3 justify-content-center justify-content-md-start">
                        <i class="bi bi-windows fs-3 text-primary"></i>
                        <div>
                            <div class="fw-bold small">Optional Windows App</div>
                            <div class="text-muted" style="font-size: 0.78rem;"><a href="<?= url('/downloads') ?>" class="text-primary text-decoration-none fw-semibold">Open Download Center &rarr;</a></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cloud Pricing Cards (Dynamically Loaded from SaaS Plans DB) -->
        <div class="row g-4 justify-content-center align-items-stretch">
            <?php
            $planThemeMap = [
                1 => 'trial',
                2 => 'starter',
                3 => 'standard',
                4 => 'premium',
            ];
            $pIdx = 0;
            foreach ($plans as $plan):
                $pIdx++;
                $themeSlug = !empty($plan['slug']) ? $plan['slug'] : ($planThemeMap[$pIdx] ?? 'trial');
                $themeClass = 'plan-theme-' . $themeSlug;
                $isFree = ((float)$plan['price'] == 0);
            ?>
            <div class="col-lg-3 col-md-6 d-flex align-items-stretch">
                <div class="pricing-card w-100 <?= e($themeClass) ?> <?= !empty($plan['is_popular']) ? 'popular' : '' ?>">
                    <?php if (!empty($plan['is_popular'])): ?>
                        <div class="popular-badge">Most Popular</div>
                    <?php endif; ?>

                    <div class="pricing-header">
                        <div class="small fw-bold text-primary text-uppercase mb-1" style="letter-spacing: 0.05em;">Cloud Plan</div>
                        <h5 class="pricing-title"><?= e($plan['name']) ?></h5>
                        <div class="pricing-price">
                            <span class="price-val"><?= $isFree ? 'Free' : formatCurrency($plan['price']) ?></span>
                            <?php if (!$isFree): ?>
                                <span class="price-period">/ year</span>
                            <?php endif; ?>
                        </div>
                        <p class="pricing-desc">
                            <?= $isFree ? 'Full cloud feature access for 30 days. No card required.' : 'Hosted cloud storage, automatic updates &amp; anywhere access.' ?>
                        </p>
                    </div>

                    <ul class="pricing-features">
                        <li><i class="bi bi-check-circle-fill"></i><span>Up to <strong><?= (int)$plan['max_users'] ?> Team User(s)</strong> (RBAC)</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong><?= number_format((int)$plan['max_items']) ?></strong> Item Catalog Limit</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GST &amp; Non-GST</strong> Fast Billing</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span>A4, A5 &amp; <strong>3-Inch Thermal</strong> Print</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span>Double-Entry <strong>Accounting</strong></span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GSTR-1 &amp; 3B</strong> + Excel Export</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span>Tenant-Isolated <strong>Cloud Backup</strong></span></li>
                    </ul>

                    <div class="pricing-footer">
                        <a href="<?= url('/register') ?>" class="btn <?= !empty($plan['is_popular']) ? 'btn-primary' : 'btn-outline-dark' ?> w-100">
                            <?= $isFree ? 'Start 30-Day Free Trial' : 'Choose ' . e($plan['name']) ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ==================== 4. OFFLINE SOFTWARE — DETAILS & PRICING ==================== -->
<section id="offline-edition" class="offline-section py-5">
    <div class="container py-4">
        <div class="text-center mx-auto mb-5" style="max-width: 800px;">
            <div class="section-eyebrow" style="background: rgba(245, 158, 11, 0.18); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.4);">
                <i class="bi bi-pc-display-horizontal"></i> Edition 2 &mdash; Offline Desktop Software (Myslip - Electron)
            </div>
            <h2 class="section-heading text-white mb-3">100% Offline Windows Billing &amp; Multi-PC LAN Edition</h2>
            <p style="color: #cbd5e1; font-size: 1.02rem;" class="mb-0">
                Zero internet required &mdash; your data stays 100% on your own shop computer with bundled local MariaDB &amp; Apache, automatic AES-256-GCM encrypted backups, hardware-bound 26-character offline license activation, and fast ~3 MB in-place updates.
            </p>
        </div>

        <!-- Offline Core Architecture Highlights -->
        <div class="row g-3 mb-5">
            <div class="col-md-6 col-lg-3">
                <div class="offline-feature-chip">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-wifi-off fs-4 text-warning"></i>
                        <h6 class="fw-bold text-white mb-0">Zero Internet Needed</h6>
                    </div>
                    <p class="small mb-0" style="color: #94a3b8;">Bills never stop during internet outages. Dedicated local database &amp; server built right into the installer.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="offline-feature-chip">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-shield-lock-fill fs-4 text-success"></i>
                        <h6 class="fw-bold text-white mb-0">Encrypted Auto Backups</h6>
                    </div>
                    <p class="small mb-0" style="color: #94a3b8;">Automatic scheduled AES-256-GCM encrypted local backups keep your invoices and ledgers completely safe.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="offline-feature-chip">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-key-fill fs-4 text-info"></i>
                        <h6 class="fw-bold text-white mb-0">Offline License Key</h6>
                    </div>
                    <p class="small mb-0" style="color: #94a3b8;">26-character hardware-bound key verified 100% offline. Flexible 1M, 6M, 1Y, or custom validity renewals.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="offline-feature-chip">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-cloud-arrow-down-fill fs-4 text-primary"></i>
                        <h6 class="fw-bold text-white mb-0">Fast In-Place Updates</h6>
                    </div>
                    <p class="small mb-0" style="color: #94a3b8;">1-click ~3 MB verified ZIP patch updates (online or via USB drive) without reinstalling or losing data.</p>
                </div>
            </div>
        </div>

        <!-- Separate Offline Pricing Cards: Standalone ₹6,999 & Server-Client (Server ₹6,999 + Client ₹1,500) -->
        <div class="row g-4 justify-content-center align-items-stretch">
            <!-- Offline Card 1: Standalone Edition -->
            <div class="col-lg-5 d-flex align-items-stretch">
                <div class="offline-price-card w-100">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <span class="badge bg-info-subtle text-info border border-info-subtle mb-2">Single PC &bull; 100% Offline</span>
                            <h4 class="fw-bold text-white mb-1">Standalone Edition</h4>
                            <p class="small mb-0" style="color: #94a3b8;">Ideal for single-counter retail shops, clinics, offices &amp; traders.</p>
                        </div>
                        <div class="p-2 rounded-3" style="background: rgba(56, 189, 248, 0.14);">
                            <i class="bi bi-pc-display text-info fs-3"></i>
                        </div>
                    </div>

                    <div class="my-3">
                        <div class="d-flex align-items-baseline gap-2">
                            <span class="offline-price-amount">&#8377;6,999</span>
                            <span class="small" style="color: #94a3b8;">/ Standalone PC</span>
                        </div>
                        <div class="small text-info mt-1 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Includes full MYSLIP modules + local database bundle
                        </div>
                    </div>

                    <ul class="offline-feature-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>1 Complete Standalone PC</strong> (Myslip - Electron Windows App)</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>All 6 Core Modules Included:</strong> GST/Non-GST Billing, Inventory, Purchases, Double-Entry Accounting, GSTR-1/3B &amp; RBAC</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>1-Click Windows Setup:</strong> Bundled MariaDB + Apache (zero manual XAMPP setup, works side-by-side safely)</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>100% Local Data Ownership:</strong> Database stored securely on your PC with AES-256-GCM auto backups</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>A4, A5 &amp; 3-Inch Thermal POS</strong> printing + USB Barcode Scanner support</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Fast In-Place Patch Updates</strong> (online or USB) + 15-day built-in evaluation trial</span></li>
                    </ul>

                    <div class="mt-auto pt-2 d-grid gap-2">
                        <a href="<?= e($waStandaloneUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-info btn-lg fw-bold text-dark">
                            <i class="bi bi-whatsapp me-1"></i> Order Standalone Edition (&#8377;6,999)
                        </a>
                        <div class="text-center small" style="color: #94a3b8;">
                            Windows 11 / 10 (64-bit) &bull; Instant Offline Key Activation
                        </div>
                    </div>
                </div>
            </div>

            <!-- Offline Card 2: Server - Client LAN Edition -->
            <div class="col-lg-7 d-flex align-items-stretch">
                <div class="offline-price-card offline-featured w-100">
                    <div class="offline-badge-top"><i class="bi bi-diagram-3-fill me-1"></i> Multi-Counter LAN Network</div>

                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning mb-2">Multi-User Shop / Warehouse LAN</span>
                            <h4 class="fw-bold text-white mb-1">Server &ndash; Client Edition</h4>
                            <p class="small mb-0" style="color: #cbd5e1;">Run 1 Central Shop Server PC + connect multiple billing counter Client PCs over local Wi-Fi or Ethernet LAN with zero internet.</p>
                        </div>
                        <div class="p-2 rounded-3" style="background: rgba(245, 158, 11, 0.16);">
                            <i class="bi bi-hdd-network-fill text-warning fs-3"></i>
                        </div>
                    </div>

                    <!-- Crystal-Clear Server + Client Price Breakdown -->
                    <div class="row g-3 my-2">
                        <div class="col-sm-6">
                            <div class="offline-subprice-box h-100">
                                <div class="small text-uppercase fw-bold" style="color: #fcd34d; letter-spacing: 0.05em;">Server PC Price</div>
                                <div class="fs-2 fw-extrabold text-white mt-1">&#8377;6,999</div>
                                <div class="small" style="color: #cbd5e1;">Central LAN Database + HTTPS Local CA Server + Tray Manager</div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="offline-subprice-box h-100" style="background: rgba(16, 185, 129, 0.12); border-color: rgba(16, 185, 129, 0.35);">
                                <div class="small text-uppercase fw-bold" style="color: #6ee7b7; letter-spacing: 0.05em;">Per Client PC Price</div>
                                <div class="fs-2 fw-extrabold text-white mt-1">&#8377;1,500 <span class="fs-6 fw-normal" style="color: #a7f3d0;">/ client</span></div>
                                <div class="small" style="color: #cbd5e1;">Add any number of billing counters / cashier PCs on LAN</div>
                            </div>
                        </div>
                    </div>

                    <!-- Interactive Live LAN Total Estimator -->
                    <div class="offline-calc-box mt-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="small fw-bold text-white"><i class="bi bi-calculator me-1 text-warning"></i> Estimate Your LAN Setup</div>
                                <div class="small" style="color: #94a3b8;" id="lanCalcBreakdown">1 Server (&#8377;6,999) + 1 Client (&#8377;1,500)</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-secondary">Clients:</span>
                                <div class="input-group input-group-sm" style="width: 112px;">
                                    <button type="button" class="btn btn-outline-light fw-bold" id="btnLanClientMinus">&minus;</button>
                                    <input type="text" id="lanClientCount" class="form-control text-center fw-bold bg-dark text-white border-secondary" value="1" readonly>
                                    <button type="button" class="btn btn-outline-light fw-bold" id="btnLanClientPlus">+</button>
                                </div>
                                <div class="ms-2 text-end">
                                    <div class="small" style="color: #94a3b8; line-height: 1;">Total</div>
                                    <div class="fs-5 fw-extrabold text-warning" id="lanCalcTotal">&#8377;8,499</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <ul class="offline-feature-list">
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Dedicated LAN Server (&#8377;6,999):</strong> Runs automatically as Windows Services with real-time Tray Status Manager &amp; strict HTTPS Local CA encryption.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Multi-Counter Client PCs (&#8377;1,500 / Client):</strong> Connect cashier, billing, godown, and accounts PCs simultaneously to the shared shop database.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Real-Time Shared Stock &amp; Accounts:</strong> Every sale at Counter 1 immediately updates stock on Counter 2, Counter 3 &amp; Manager PC.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Role-Based Staff Security:</strong> Separate logins &amp; permissions for Cashiers, Store Managers, and Accountants.</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>Centralized Encrypted Backups &amp; Cloud Migration Path:</strong> Scheduled server backups + smooth upgrade to MYSLIP Cloud anytime.</span></li>
                    </ul>

                    <div class="mt-auto pt-2 d-grid gap-2">
                        <a href="<?= e($waLanDefaultUrl) ?>" id="btnOrderLanEdition" target="_blank" rel="noopener noreferrer" class="btn btn-warning btn-lg fw-bold text-dark shadow">
                            <i class="bi bi-whatsapp me-1"></i> Order Server + 1 Client Setup (&#8377;8,499)
                        </a>
                        <div class="text-center small" style="color: #cbd5e1;">
                            1 Server (&#8377;6,999) + &#8377;1,500 per additional Client PC &bull; Full Remote Installation Support
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ==================== 5. CLOUD VS OFFLINE COMPARISON TABLE ==================== -->
<section id="compare" class="py-5 bg-light">
    <div class="container py-4">
        <div class="text-center mx-auto mb-5" style="max-width: 740px;">
            <div class="section-eyebrow bg-primary-subtle text-primary">
                <i class="bi bi-columns-gap"></i> Side-by-Side Comparison
            </div>
            <h2 class="section-heading mb-2">Which MYSLIP Edition Fits Your Business?</h2>
            <p class="text-muted mb-0">All three editions share the exact same powerful GST billing, inventory, accounting, and reporting engine.</p>
        </div>

        <div class="compare-table-wrap bg-white">
            <div class="table-responsive">
                <table class="table table-hover compare-table mb-0">
                    <thead>
                        <tr class="table-light">
                            <th style="width: 31%;">Feature / Capability</th>
                            <th class="text-center text-primary" style="width: 23%;">
                                <i class="bi bi-cloud-check-fill me-1"></i> Cloud Edition
                            </th>
                            <th class="text-center text-dark" style="width: 23%;">
                                <i class="bi bi-pc-display me-1 text-info"></i> Offline Standalone
                            </th>
                            <th class="text-center text-dark" style="width: 23%; background: #fffbeb;">
                                <i class="bi bi-diagram-3-fill me-1 text-warning"></i> Offline Server &ndash; Client
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="fw-semibold">Pricing Model</td>
                            <td class="text-center"><strong class="text-primary">Annual SaaS Plans</strong><br><span class="small text-muted">30-Day Free Trial</span></td>
                            <td class="text-center"><strong class="text-dark">&#8377;6,999</strong><br><span class="small text-muted">Single PC</span></td>
                            <td class="text-center" style="background: #fffdf5;"><strong class="text-dark">&#8377;6,999</strong> Server + <strong class="text-success">&#8377;1,500</strong>/Client<br><span class="small text-muted">Multi-Counter LAN</span></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Internet Requirement</td>
                            <td class="text-center"><span class="badge bg-primary-subtle text-primary">Internet Required</span></td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success">100% Offline</span></td>
                            <td class="text-center" style="background: #fffdf5;"><span class="badge bg-success-subtle text-success">100% Offline (Shop LAN/Wi-Fi)</span></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Data Location</td>
                            <td class="text-center">Secure Cloud Servers</td>
                            <td class="text-center">Your Shop PC (Local MariaDB)</td>
                            <td class="text-center" style="background: #fffdf5;">Your Shop Server PC (Local LAN)</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Multi-User / Multi-Counter</td>
                            <td class="text-center">Yes (Anywhere via Internet)</td>
                            <td class="text-center">Single PC (Multiple Staff Logins)</td>
                            <td class="text-center" style="background: #fffdf5;"><strong>Yes &mdash; Multiple Counters on LAN</strong></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">All Modules (GST, Stock, Accounts, RBAC)</td>
                            <td class="text-center"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                            <td class="text-center"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                            <td class="text-center" style="background: #fffdf5;"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">A4, A5 &amp; 3-Inch Thermal POS Print</td>
                            <td class="text-center"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                            <td class="text-center"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                            <td class="text-center" style="background: #fffdf5;"><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Backups &amp; Updates</td>
                            <td class="text-center">Automatic Cloud + JSON Export</td>
                            <td class="text-center">AES-256 Local + In-Place ZIP Patch</td>
                            <td class="text-center" style="background: #fffdf5;">Central Server AES-256 + In-Place Patch</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Best Suited For</td>
                            <td class="text-center small text-muted">Owners checking live business from home/mobile &amp; remote branches</td>
                            <td class="text-center small text-muted">Single-counter shops wanting zero internet dependency</td>
                            <td class="text-center small text-muted" style="background: #fffdf5;">Supermarkets, hardware, wholesale &amp; multi-billing counter stores</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- ==================== 6. FAQ SECTION ==================== -->
<section id="faq" class="py-5 bg-white">
    <div class="container py-4">
        <div class="text-center mb-5">
            <div class="section-eyebrow bg-primary-subtle text-primary">
                <i class="bi bi-question-circle-fill"></i> Frequently Asked Questions
            </div>
            <h2 class="section-heading">Got Questions? We Have Clear Answers</h2>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-9">
                <div class="accordion shadow-sm" id="faqAccordion">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                What is the difference between MYSLIP Cloud Edition and Offline Edition?
                            </button>
                        </h2>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Both editions contain the exact same billing, inventory, accounting, GST, and RBAC modules. <strong>Cloud Edition</strong> runs in your browser from anywhere with internet access on annual SaaS plans (starting with a 30-day free trial). <strong>Offline Edition (Myslip - Electron)</strong> installs directly on your Windows shop PC so you can bill at full speed even with zero internet connection.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                How does Offline Server &ndash; Client pricing (&#8377;6,999 Server + &#8377;1,500 Client) work?
                            </button>
                        </h2>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                If you run a single billing PC, choose <strong>Standalone Edition at &#8377;6,999</strong>. If you have multiple counters on your shop Wi-Fi or Ethernet LAN, install the <strong>Server Edition on 1 main PC (&#8377;6,999)</strong> and add <strong>&#8377;1,500 for each additional Client PC</strong>. For example, 1 Server + 2 Billing Counters = &#8377;6,999 + &#8377;3,000 = <strong>&#8377;9,999</strong>, all sharing live stock and accounts locally without internet.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                Can I use MYSLIP if my business does not have a GSTIN?
                            </button>
                        </h2>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Yes, absolutely! During company setup, choose <strong>GST Enabled: NO</strong>. MYSLIP cleanly hides tax columns, CGST/SGST/IGST splits, and GSTIN checks so you get a fast, uncluttered Non-GST billing and accounting experience.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                                How do software updates work in the Offline Edition?
                            </button>
                        </h2>
                        <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                You never need to uninstall or re-run a full setup wizard for new features or fixes. Just click <strong>Updates &rarr; Check for Updates</strong> inside <strong>Myslip - Electron</strong> (or load a ~3 MB patch file via USB on air-gapped PCs). It automatically creates an encrypted database backup first, applies the verified patch in seconds, and preserves 100% of your data.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq5">
                                Does MYSLIP support 3-inch (80mm) thermal POS printers and barcode scanners?
                            </button>
                        </h2>
                        <div id="faq5" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Yes. MYSLIP includes built-in print templates for A4 Tax Invoices, A5 Compact Bills, and 3-inch (80mm) Thermal POS receipts with UPI QR codes, plus plug-and-play USB barcode scanner support in Sales, Purchases, and Opening Stock.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Interactive LAN Server-Client Price Estimator Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const SERVER_PRICE = 6999;
    const CLIENT_PRICE = 1500;
    const WA_NUMBER = <?= json_encode($waNum) ?>;
    const FALLBACK_URL = <?= json_encode(url('/register')) ?>;

    const countInput = document.getElementById('lanClientCount');
    const minusBtn = document.getElementById('btnLanClientMinus');
    const plusBtn = document.getElementById('btnLanClientPlus');
    const breakdownEl = document.getElementById('lanCalcBreakdown');
    const totalEl = document.getElementById('lanCalcTotal');
    const orderBtn = document.getElementById('btnOrderLanEdition');

    if (!countInput || !minusBtn || !plusBtn || !breakdownEl || !totalEl || !orderBtn) return;

    function formatInr(num) {
        return '\u20B9' + Number(num).toLocaleString('en-IN');
    }

    function updateLanEstimator(clients) {
        const c = Math.max(1, Math.min(50, parseInt(clients, 10) || 1));
        countInput.value = c;
        const clientSub = c * CLIENT_PRICE;
        const grandTotal = SERVER_PRICE + clientSub;
        const clientLabel = c === 1 ? '1 Client' : (c + ' Clients');

        breakdownEl.textContent = '1 Server (' + formatInr(SERVER_PRICE) + ') + ' + clientLabel + ' (' + formatInr(clientSub) + ')';
        totalEl.textContent = formatInr(grandTotal);
        orderBtn.innerHTML = '<i class="bi bi-whatsapp me-1"></i> Order Server + ' + clientLabel + ' Setup (' + formatInr(grandTotal) + ')';

        if (WA_NUMBER) {
            const msg = 'Hello MYSLIP Team,\nI would like to order MYSLIP Offline Server-Client LAN Edition:\n'
                + '- 1 Server PC: ' + formatInr(SERVER_PRICE) + '\n'
                + '- ' + clientLabel + ' PC(s): ' + formatInr(clientSub) + ' (' + formatInr(CLIENT_PRICE) + ' x ' + c + ')\n'
                + '- Estimated Total: ' + formatInr(grandTotal) + '\n'
                + 'Please share setup & license details.';
            orderBtn.href = 'https://wa.me/' + WA_NUMBER + '?text=' + encodeURIComponent(msg);
        } else {
            orderBtn.href = FALLBACK_URL;
        }
    }

    minusBtn.addEventListener('click', function() {
        updateLanEstimator((parseInt(countInput.value, 10) || 1) - 1);
    });
    plusBtn.addEventListener('click', function() {
        updateLanEstimator((parseInt(countInput.value, 10) || 1) + 1);
    });

    updateLanEstimator(1);
});
</script>
