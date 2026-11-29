<!-- Hero Section -->
<section class="landing-hero text-center text-lg-start">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="badge bg-info-subtle text-info fw-bold mb-3 px-3 py-2 rounded-pill">
                    <i class="bi bi-shield-check me-1"></i> 100% Indian GST & Non-GST Compliant
                </div>
                <h1 class="fw-extrabold text-white">
                    Simple Billing & Accounting for Your Business
                </h1>
                <p class="lead">
                    Create invoices, manage stock, customers, purchases, accounts, and GST reports from anywhere. Designed for fast retail, wholesale, and services.
                </p>
                <div class="d-flex flex-column flex-sm-row gap-3 justify-content-center justify-content-lg-start mb-4">
                    <a href="<?= url('/register') ?>" class="btn btn-primary btn-lg fw-bold px-4 shadow">
                        <i class="bi bi-lightning-charge-fill me-1"></i> Start 30-Day Free Trial
                    </a>
                    <a href="<?= url('/download') ?>" class="btn btn-outline-info btn-lg fw-bold px-4">
                        <i class="bi bi-windows me-1"></i> Download for Windows
                    </a>
                    <a href="#pricing" class="btn btn-outline-light btn-lg fw-bold px-3">
                        <i class="bi bi-award me-1"></i> Pricing
                    </a>
                </div>
                <div class="d-flex align-items-center gap-4 text-secondary small justify-content-center justify-content-lg-start">
                    <div><i class="bi bi-check2-circle text-success me-1"></i> No Credit Card Required</div>
                    <div><i class="bi bi-check2-circle text-success me-1"></i> Instant Setup in 2 Mins</div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="position-relative p-2 bg-white rounded-4 shadow-lg border" style="background: rgba(255,255,255,0.05) !important; border-color: rgba(255,255,255,0.15) !important;">
                    <div class="bg-dark rounded-3 p-3 text-start text-light" style="font-family: monospace; font-size: 0.85rem;">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                            <span class="text-info fw-bold"><i class="bi bi-receipt me-1"></i> MYSLIP Fast POS Terminal</span>
                            <span class="badge bg-success">GST Active (27)</span>
                        </div>
                        <div class="mb-2 text-muted">Customer: <strong class="text-white">Sharma Trading Co.</strong></div>
                        <table class="table table-dark table-sm mb-3">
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
                                    <td>LED 43 Inch TV</td>
                                    <td class="text-center">2 PCS</td>
                                    <td class="text-end">₹22,000</td>
                                    <td class="text-end">18%</td>
                                    <td class="text-end">₹51,920</td>
                                </tr>
                                <tr>
                                    <td>Wireless Speaker</td>
                                    <td class="text-center">5 NOS</td>
                                    <td class="text-end">₹1,500</td>
                                    <td class="text-end">18%</td>
                                    <td class="text-end">₹8,850</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="d-flex justify-content-between pt-2 border-top border-secondary fw-bold fs-6">
                            <span>Grand Total (Net)</span>
                            <span class="text-success fs-5">₹60,770.00</span>
                        </div>
                        <div class="mt-3 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-50"><i class="bi bi-printer me-1"></i> Print A4/Thermal</button>
                            <button class="btn btn-sm btn-success w-50"><i class="bi bi-whatsapp me-1"></i> Share WhatsApp</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Core Features Section -->
<section id="features" class="py-5 bg-white">
    <div class="container py-4">
        <div class="text-center max-w-700 mx-auto mb-5">
            <h6 class="text-primary fw-bold text-uppercase">Powerful Capabilities</h6>
            <h2 class="fw-bold">Everything Your Business Needs to Grow</h2>
            <p class="text-muted">Designed specifically for Indian MSMEs, traders, retailers, wholesalers, and service providers.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>
                    <h5 class="fw-bold mb-2">GST & Non-GST Billing</h5>
                    <p class="text-muted small">
                        One-click switch between GST tax invoices with state-level IGST / CGST+SGST calculation and clean Non-GST bills of supply.
                    </p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-box-seam"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Inventory & Stock Ledger</h5>
                    <p class="text-muted small">
                        Track stock movements with real-time quantities, low stock reorder alerts, barcode scanning, and weighted average cost tracking.
                    </p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-journal-bookmark-fill"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Double-Entry Accounting</h5>
                    <p class="text-muted small">
                        Automated ledger postings behind every sale, purchase, receipt, and payment. Trial Balance, Profit & Loss, and Balance Sheet built-in.
                    </p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-printer"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Multi-Format Printing</h5>
                    <p class="text-muted small">
                        Print professional A4 invoices, compact A5 bills, and high-speed 3-inch (80mm) thermal POS receipts with UPI QR codes.
                    </p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h5 class="fw-bold mb-2">GSTR-1 & 3B Tax Reports</h5>
                    <p class="text-muted small">
                        Instant B2B, B2C, HSN summary, and tax registers ready for your accountant or CA for monthly return filing.
                    </p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="feature-box">
                    <div class="feature-icon-wrapper">
                        <i class="bi bi-file-earmark-excel"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Excel & Cloud Backup</h5>
                    <p class="text-muted small">
                        Export all reports to Excel (XLSX/CSV) and download 1-click single-tenant backup archives of your business data.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Pricing Section -->
<section id="pricing" class="py-5 bg-light">
<style>
/* Equal Height Pricing Cards with Blue-Based Theming */
#pricing .pricing-card {
    border-radius: 18px !important;
    padding: 34px 24px 26px !important;
    position: relative !important;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease !important;
    display: flex !important;
    flex-direction: column !important;
    height: 100% !important;
    width: 100% !important;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05) !important;
    box-sizing: border-box !important;
}

#pricing .pricing-card:hover {
    transform: translateY(-5px) !important;
}

/* Card 1: 30-Day Free Trial (Fresh Ice / Sky Blue) */
#pricing .pricing-card.plan-theme-trial {
    background: linear-gradient(180deg, #f0f7ff 0%, #e0effe 100%) !important;
    border: 1px solid #bae0fd !important;
}
#pricing .pricing-card.plan-theme-trial:hover {
    border-color: #60a5fa !important;
    box-shadow: 0 14px 28px rgba(96, 165, 250, 0.2) !important;
}

/* Card 2: Starter Business (Clean Light Azure Blue) */
#pricing .pricing-card.plan-theme-starter {
    background: linear-gradient(180deg, #ecfeff 0%, #dbeafe 100%) !important;
    border: 1px solid #a5f3fc !important;
}
#pricing .pricing-card.plan-theme-starter:hover {
    border-color: #38bdf8 !important;
    box-shadow: 0 14px 28px rgba(14, 165, 233, 0.2) !important;
}

/* Card 3: Standard Growth - Most Popular (Radiant Cobalt/Royal Blue) */
#pricing .pricing-card.plan-theme-standard,
#pricing .pricing-card.popular {
    background: linear-gradient(180deg, #e0f2fe 0%, #cbe5fe 100%) !important;
    border: 2px solid #2563eb !important;
    box-shadow: 0 10px 28px rgba(37, 99, 235, 0.16) !important;
}
#pricing .pricing-card.plan-theme-standard:hover,
#pricing .pricing-card.popular:hover {
    border-color: #1d4ed8 !important;
    box-shadow: 0 16px 32px rgba(37, 99, 235, 0.24) !important;
}

/* Card 4: Premium Enterprise (Deep Periwinkle / Indigo Blue) */
#pricing .pricing-card.plan-theme-premium {
    background: linear-gradient(180deg, #eef2ff 0%, #dbe4fe 100%) !important;
    border: 1px solid #c7d2fe !important;
}
#pricing .pricing-card.plan-theme-premium:hover {
    border-color: #6366f1 !important;
    box-shadow: 0 14px 28px rgba(99, 102, 241, 0.2) !important;
}

#pricing .popular-badge {
    position: absolute !important;
    top: -13px !important;
    left: 50% !important;
    transform: translateX(-50%) !important;
    background: #1d4ed8 !important;
    color: #ffffff !important;
    padding: 4px 16px !important;
    font-size: 0.72rem !important;
    font-weight: 700 !important;
    border-radius: 20px !important;
    text-transform: uppercase !important;
    letter-spacing: 0.05em !important;
    box-shadow: 0 4px 12px rgba(29, 78, 216, 0.35) !important;
    white-space: nowrap !important;
    z-index: 2 !important;
}

#pricing .pricing-header {
    margin-bottom: 8px !important;
}

#pricing .pricing-title {
    font-size: 1.25rem !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    margin-bottom: 8px !important;
    min-height: 28px !important;
    display: flex !important;
    align-items: center !important;
}

#pricing .pricing-price {
    font-size: 2.15rem !important;
    font-weight: 800 !important;
    color: #0f172a !important;
    margin: 8px 0 !important;
    line-height: 1.15 !important;
    min-height: 52px !important;
    display: flex !important;
    align-items: baseline !important;
    flex-wrap: wrap !important;
    gap: 4px !important;
}

#pricing .pricing-price .price-period {
    font-size: 0.88rem !important;
    font-weight: 500 !important;
    color: #64748b !important;
}

#pricing .pricing-desc {
    font-size: 0.85rem !important;
    color: #64748b !important;
    min-height: 38px !important;
    line-height: 1.35 !important;
    margin-bottom: 0 !important;
}

#pricing .pricing-features {
    flex-grow: 1 !important;
    margin: 16px 0 !important;
    padding: 16px 0 !important;
    border-top: 1px dashed rgba(15, 23, 42, 0.12) !important;
    border-bottom: 1px dashed rgba(15, 23, 42, 0.12) !important;
    list-style: none !important;
    padding-left: 0 !important;
}

#pricing .pricing-features li {
    display: flex !important;
    align-items: flex-start !important;
    margin-bottom: 10px !important;
    font-size: 0.85rem !important;
    color: #334155 !important;
    line-height: 1.35 !important;
}

#pricing .pricing-features li:last-child {
    margin-bottom: 0 !important;
}

#pricing .pricing-features i {
    font-size: 0.95rem !important;
    color: #059669 !important;
    margin-right: 8px !important;
    flex-shrink: 0 !important;
    margin-top: 1px !important;
}

#pricing .pricing-footer {
    margin-top: auto !important;
    padding-top: 14px !important;
}

#pricing .pricing-footer .btn {
    border-radius: 10px !important;
    font-weight: 700 !important;
    letter-spacing: -0.2px !important;
    padding: 10px 16px !important;
    transition: all 0.2s ease !important;
}

#pricing .pricing-footer .btn-outline-dark {
    background: #ffffff !important;
    border-color: #cbd5e1 !important;
    color: #1e293b !important;
}

#pricing .pricing-footer .btn-outline-dark:hover {
    background: #0f172a !important;
    border-color: #0f172a !important;
    color: #ffffff !important;
}

#pricing .pricing-footer .btn-primary {
    background: #1d4ed8 !important;
    border-color: #1d4ed8 !important;
    color: #ffffff !important;
    box-shadow: 0 4px 14px rgba(29, 78, 216, 0.35) !important;
}

#pricing .pricing-footer .btn-primary:hover {
    background: #1e40af !important;
    border-color: #1e40af !important;
}
</style>
    <div class="container py-4">
        <div class="text-center mb-5">
            <h6 class="text-primary fw-bold text-uppercase">Transparent Pricing</h6>
            <h2 class="fw-bold">Simple, Affordable Plans for Every Stage</h2>
            <p class="text-muted">Start with our risk-free 30-day trial. Upgrade whenever you are ready.</p>
        </div>

        <div class="row g-4 justify-content-center align-items-stretch">
            <?php 
            $planThemeMap = [
                1 => 'trial',
                2 => 'starter',
                3 => 'standard',
                4 => 'premium'
            ];
            $pIdx = 0;
            foreach ($plans as $plan): 
                $pIdx++;
                $themeSlug = !empty($plan['slug']) ? $plan['slug'] : ($planThemeMap[$pIdx] ?? 'trial');
                $themeClass = 'plan-theme-' . $themeSlug;
            ?>
            <div class="col-lg-3 col-md-6 d-flex align-items-stretch">
                <div class="pricing-card w-100 <?= $themeClass ?> <?= $plan['is_popular'] ? 'popular' : '' ?>">
                    <?php if ($plan['is_popular']): ?>
                        <div class="popular-badge">Most Popular</div>
                    <?php endif; ?>

                    <div class="pricing-header">
                        <h5 class="pricing-title"><?= e($plan['name']) ?></h5>
                        <div class="pricing-price">
                            <span class="price-val"><?= (float)$plan['price'] == 0 ? 'Free' : formatCurrency($plan['price']) ?></span>
                            <?php if ((float)$plan['price'] > 0): ?>
                                <span class="price-period">/ year</span>
                            <?php endif; ?>
                        </div>
                        <p class="pricing-desc">
                            <?= (float)$plan['price'] == 0 ? 'Full feature access for 30 days.' : 'Includes continuous updates & cloud storage.' ?>
                        </p>
                    </div>

                    <ul class="pricing-features">
                        <li><i class="bi bi-check-circle-fill"></i><span>Up to <strong><?= $plan['max_users'] ?> Team Users</strong></span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong><?= $plan['max_items'] ?></strong> Item Catalog</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GST & Non-GST</strong> Billing</span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span>A4, A5 & <strong>3-inch Thermal</strong></span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span>Double-Entry <strong>Accounting</strong></span></li>
                        <li><i class="bi bi-check-circle-fill"></i><span><strong>GSTR-1 & 3B</strong> Tax Registers</span></li>
                    </ul>

                    <div class="pricing-footer">
                        <a href="<?= url('/register') ?>" class="btn <?= $plan['is_popular'] ? 'btn-primary' : 'btn-outline-dark' ?> w-100">
                            <?= (float)$plan['price'] == 0 ? 'Start 30-Day Trial' : 'Choose ' . e($plan['name']) ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Windows Desktop Application Banner Section -->
<section id="desktop-app" class="py-5" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); border-top: 1px solid rgba(255,255,255,0.1); border-bottom: 1px solid rgba(255,255,255,0.1);">
    <div class="container py-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-7 text-center text-lg-start">
                <div class="badge bg-primary-subtle text-primary border border-primary-subtle fw-bold mb-3 px-3 py-2 rounded-pill">
                    <i class="bi bi-windows me-1"></i> Native Windows Desktop Experience
                </div>
                <h2 class="fw-bold text-white mb-3">Install MYSLIP Directly on Your PC</h2>
                <p class="lead mb-4" style="color: #cbd5e1; font-size: 1.05rem;">
                    Prefer desktop software? Download the official MYSLIP Windows Installer. Choose your own installation folder on your PC, get 1-click Desktop and Start Menu shortcuts, and enjoy ultra-fast billing without address bar or browser distraction.
                </p>
                <div class="d-flex flex-wrap gap-4 small mb-4 justify-content-center justify-content-lg-start" style="color: #94a3b8;">
                    <div><i class="bi bi-folder-check text-info me-1"></i> Choose Custom Installation Folder</div>
                    <div><i class="bi bi-app-indicator text-success me-1"></i> Desktop & Start Menu Shortcuts</div>
                    <div><i class="bi bi-shield-check text-warning me-1"></i> Windows 11, 10, 8 & 7 Ready</div>
                </div>
                <div class="d-flex flex-column flex-sm-row gap-3 justify-content-center justify-content-lg-start">
                    <a href="<?= url('/download') ?>" class="btn btn-primary btn-lg fw-bold px-4 py-3 shadow-lg d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-download fs-5"></i>
                        <span>Download Windows Installer (.exe)</span>
                    </a>
                    <a href="<?= url('/download/zip') ?>" class="btn btn-outline-light btn-lg fw-semibold px-4 py-3 d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-file-earmark-zip fs-5 text-warning"></i>
                        <span>Download ZIP Package</span>
                    </a>
                </div>
            </div>
            <div class="col-lg-5 text-center">
                <div class="p-4 rounded-4" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.1); box-shadow: 0 20px 40px rgba(0,0,0,0.5);">
                    <div class="d-inline-flex p-3 rounded-4 mb-3" style="background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.2);">
                        <i class="bi bi-pc-display-horizontal text-info" style="font-size: 3.5rem;"></i>
                    </div>
                    <h5 class="text-white fw-bold mb-2">MYSLIP Setup Wizard</h5>
                    <p class="text-secondary small mb-3">Custom destination folder picker, zero external dependencies, 1-click desktop shortcuts, built-in uninstaller.</p>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                        <i class="bi bi-check-circle-fill me-1"></i> Version 1.0.0 &bull; 64-Bit & 32-Bit &bull; Size: ~10 MB
                    </span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQ Section -->
<section id="faq" class="py-5 bg-white">
    <div class="container py-4">
        <div class="text-center mb-5">
            <h6 class="text-primary fw-bold text-uppercase">Frequently Asked Questions</h6>
            <h2 class="fw-bold">Got Questions? We Have Answers</h2>
        </div>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="accordion shadow-sm" id="faqAccordion">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                Can I use MYSLIP if my business does not have a GSTIN?
                            </button>
                        </h2>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Yes, absolutely! When creating your company, simply select <strong>GST Enabled: NO</strong>. The system will cleanly hide tax rates, CGST/SGST/IGST columns, and GSTIN validations, giving you a streamlined Non-GST billing experience.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                Can I print bills on standard 3-inch thermal POS receipt printers?
                            </button>
                        </h2>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Yes. MYSLIP includes dedicated printer templates for standard A4, A5, and 3-inch (80mm) thermal POS printers. You can set your company default format in Invoice Settings.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                Is my company data isolated and secure from other tenants?
                            </button>
                        </h2>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body text-muted small">
                                Yes. Every record is strictly tenant-scoped using session-authenticated company IDs and database transactions. You also have full control to download single-tenant JSON backup archives at any time.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
