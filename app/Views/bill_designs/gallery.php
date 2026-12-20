<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-palette text-primary me-2"></i> Bill Designs &amp; Custom Invoice Designer</h4>
        <p class="text-muted small mb-0">Choose an existing predesigned template or build your own visual Drag &amp; Drop invoice design with local <code>.myslipdesign</code> import/export.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= url('/settings/bill-designs/designer') ?>" class="btn btn-primary btn-sm fw-bold shadow-sm">
            <i class="bi bi-layout-text-window-reverse me-1"></i> Create Custom Invoice Design
        </a>
        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" onclick="if(typeof openImportInvoiceDesignModal==='function') openImportInvoiceDesignModal();">
            <i class="bi bi-upload me-1"></i> Import Design
        </button>
        <a href="<?= url('/settings') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Company Settings
        </a>
    </div>
</div>

<!-- Active Design System Indicator & Custom Drag & Drop Designs Section -->
<?php
$__customDesigns = $customDesigns ?? [];
$__usingCustomSales = !empty($usingCustomSalesDesign);
$__activeCustomSales = $activeCustomSales ?? null;
$__docTypesMap = $documentTypes ?? \App\Services\CustomInvoiceDesignService::DOCUMENT_TYPES;
$__paperPresetsMap = $paperPresets ?? \App\Services\CustomInvoiceDesignService::PAPER_PRESETS;
?>
<div class="card-custom mb-4 bg-white overflow-hidden">
    <div class="card-header bg-light py-3 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="fw-bold text-dark"><i class="bi bi-brush-fill text-primary me-2"></i>Custom Drag &amp; Drop Invoice Designs</span>
            <?php if ($__usingCustomSales && $__activeCustomSales): ?>
                <span class="badge bg-success ms-2"><i class="bi bi-check-circle-fill me-1"></i>Active Mode: Custom Design (<?= e($__activeCustomSales['name']) ?>)</span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary border ms-2">Active Mode: Existing Built-In Design</span>
            <?php endif; ?>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($__usingCustomSales): ?>
                <form method="POST" action="<?= url('/settings/bill-designs/custom/deactivate') ?>" class="d-inline" onsubmit="return confirm('Switch Sales Invoice printing back to your Existing Built-In Bill Design?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="document_type" value="sales_invoice">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Use Existing Built-In Design
                    </button>
                </form>
            <?php endif; ?>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-primary dropdown-toggle fw-semibold" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-plus-circle me-1"></i> Quick New Starter
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a4_gst') ?>"><i class="bi bi-file-earmark-text me-2 text-primary"></i>A4 Portrait (210×297 mm)</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a4_landscape') ?>"><i class="bi bi-file-earmark-spreadsheet me-2 text-primary"></i>A4 Landscape (297×210 mm)</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a5_compact') ?>"><i class="bi bi-file-earmark me-2 text-info"></i>A5 Compact (148×210 mm)</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=thermal_80mm') ?>"><i class="bi bi-receipt me-2 text-dark"></i>Thermal 80 mm Receipt</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=thermal_58mm') ?>"><i class="bi bi-receipt-cutoff me-2 text-dark"></i>Thermal 58 mm Mini</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=blank') ?>"><i class="bi bi-square me-2 text-muted"></i>Blank Custom Canvas</a></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="card-body p-3">
        <?php if (empty($__customDesigns)): ?>
            <div class="text-center py-3">
                <div class="text-muted small mb-2">
                    You have not created or imported any custom Drag &amp; Drop invoice designs yet. Your existing built-in bill designs continue working as usual.
                </div>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <a href="<?= url('/settings/bill-designs/designer?preset=a4_gst') ?>" class="btn btn-sm btn-primary fw-semibold">
                        <i class="bi bi-magic me-1"></i> Design Your Own Bill
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="if(typeof openImportInvoiceDesignModal==='function') openImportInvoiceDesignModal();">
                        <i class="bi bi-upload me-1"></i> Import .myslipdesign File
                    </button>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($__customDesigns as $cd):
                    $cdActive = !empty($cd['is_active']);
                    $cdDocLabel = $__docTypesMap[$cd['document_type']] ?? $cd['document_type'];
                    $cdPaperLabel = $__paperPresetsMap[$cd['paper_format']]['label'] ?? ($cd['paper_width_mm'] . '×' . $cd['paper_height_mm'] . ' mm');
                    $elCount = is_array($cd['design']['elements'] ?? null) ? count($cd['design']['elements']) : 0;
                ?>
                    <div class="col-xl-4 col-md-6">
                        <div class="border rounded-3 p-3 h-100 d-flex flex-column justify-content-between <?= $cdActive ? 'border-success bg-success-subtle bg-opacity-10 shadow-sm' : 'bg-white' ?>">
                            <div>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <h6 class="fw-bold text-dark mb-0"><?= e($cd['name']) ?></h6>
                                    <?php if ($cdActive): ?>
                                        <span class="badge bg-success"><i class="bi bi-check2-circle me-1"></i>ACTIVE</span>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    <span class="badge bg-primary-subtle text-primary border" style="font-size: 0.7rem;"><?= e($cdDocLabel) ?></span>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.7rem;"><?= e($cdPaperLabel) ?></span>
                                    <span class="badge bg-light text-muted border" style="font-size: 0.7rem;"><?= $elCount ?> elements</span>
                                </div>
                            </div>
                            <div class="border-top pt-2 mt-2 d-flex flex-column gap-2">
                                <div class="d-flex gap-1 flex-wrap">
                                    <a href="<?= url('/settings/bill-designs/designer?id=' . (int)$cd['id']) ?>" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                                        <i class="bi bi-pencil-square me-1"></i> Edit
                                    </a>
                                    <a href="<?= url('/settings/bill-designs/custom/preview/' . (int)$cd['id']) ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Preview & Print Test">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                    <a href="<?= url('/settings/bill-designs/custom/export/' . (int)$cd['id']) ?>" class="btn btn-sm btn-outline-secondary" title="Export .myslipdesign">
                                        <i class="bi bi-download"></i>
                                    </a>
                                    <form method="POST" action="<?= url('/settings/bill-designs/custom/duplicate/' . (int)$cd['id']) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Duplicate"><i class="bi bi-files"></i></button>
                                    </form>
                                    <form method="POST" action="<?= url('/settings/bill-designs/custom/delete/' . (int)$cd['id']) ?>" class="d-inline" onsubmit="return confirm('Delete custom design <?= e(addslashes($cd['name'])) ?>?');">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                                <?php if ($cdActive): ?>
                                    <button type="button" class="btn btn-sm btn-success w-100 fw-bold" disabled>
                                        <i class="bi bi-check-circle-fill me-1"></i> Active Default for <?= e($cdDocLabel) ?>
                                    </button>
                                <?php else: ?>
                                    <form method="POST" action="<?= url('/settings/bill-designs/custom/activate/' . (int)$cd['id']) ?>" onsubmit="return confirm('Activate <?= e(addslashes($cd['name'])) ?> as your default <?= e($cdDocLabel) ?> design?');">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-success w-100 fw-bold">
                                            <i class="bi bi-lightning-charge-fill me-1"></i> Set as Default Design
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-2">
    <h6 class="fw-bold text-uppercase text-muted small mb-0"><i class="bi bi-grid-1x2 me-1"></i> Existing Predesigned Bill Templates</h6>
</div>

<!-- Filters Bar & Search -->
<div class="card-custom mb-4 p-3 bg-white">
    <form method="GET" action="<?= url('/settings/bill-designs') ?>" id="galleryFilterForm">
        <div class="row g-2 align-items-center">
            <!-- Search -->
            <div class="col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search designs by name or category..." value="<?= e($filters['search'] ?? '') ?>">
                </div>
            </div>

            <!-- Pricing Filter -->
            <div class="col-md-2">
                <select name="pricing_type" class="form-select form-select-sm" onchange="document.getElementById('galleryFilterForm').submit()">
                    <option value="all" <?= ($filters['pricing_type'] ?? '') === 'all' ? 'selected' : '' ?>>All Pricing (Free & Paid)</option>
                    <option value="free" <?= ($filters['pricing_type'] ?? '') === 'free' ? 'selected' : '' ?>>Free Designs</option>
                    <option value="paid" <?= ($filters['pricing_type'] ?? '') === 'paid' ? 'selected' : '' ?>>Paid Premium Designs</option>
                </select>
            </div>

            <!-- Category Filter -->
            <div class="col-md-3">
                <select name="category" class="form-select form-select-sm" onchange="document.getElementById('galleryFilterForm').submit()">
                    <option value="all" <?= ($filters['category'] ?? '') === 'all' ? 'selected' : '' ?>>All Categories</option>
                    <option value="GST Invoice" <?= ($filters['category'] ?? '') === 'GST Invoice' ? 'selected' : '' ?>>GST Tax Invoice</option>
                    <option value="Non-GST Invoice" <?= ($filters['category'] ?? '') === 'Non-GST Invoice' ? 'selected' : '' ?>>Non-GST / Bill of Supply</option>
                    <option value="Retail Invoice" <?= ($filters['category'] ?? '') === 'Retail Invoice' ? 'selected' : '' ?>>Retail Invoice (A5)</option>
                    <option value="Wholesale Invoice" <?= ($filters['category'] ?? '') === 'Wholesale Invoice' ? 'selected' : '' ?>>Wholesale & B2B Grid</option>
                    <option value="Thermal Receipt" <?= ($filters['category'] ?? '') === 'Thermal Receipt' ? 'selected' : '' ?>>Thermal Receipt (80mm)</option>
                    <option value="POS Receipt" <?= ($filters['category'] ?? '') === 'POS Receipt' ? 'selected' : '' ?>>POS Mini (58mm)</option>
                </select>
            </div>

            <!-- Sort By -->
            <div class="col-md-2">
                <select name="sort" class="form-select form-select-sm" onchange="document.getElementById('galleryFilterForm').submit()">
                    <option value="display_order ASC" <?= $sort === 'display_order ASC' ? 'selected' : '' ?>>Featured First</option>
                    <option value="name ASC" <?= $sort === 'name ASC' ? 'selected' : '' ?>>Name: A to Z</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Added</option>
                    <option value="price ASC" <?= $sort === 'price ASC' ? 'selected' : '' ?>>Price: Low to High</option>
                </select>
            </div>

            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100" title="Apply filter">Filter</button>
                <?php if (!empty($filters['search']) || ($filters['pricing_type'] ?? 'all') !== 'all' || ($filters['category'] ?? 'all') !== 'all'): ?>
                    <a href="<?= url('/settings/bill-designs') ?>" class="btn btn-sm btn-outline-secondary" title="Reset filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- Gallery Grid -->
<?php if (empty($templates)): ?>
    <div class="card-custom p-5 text-center bg-white">
        <i class="bi bi-palette text-muted fs-1 mb-2"></i>
        <h5 class="fw-bold text-dark">No bill designs found</h5>
        <p class="text-muted small">No templates match your selected filters. Try clearing the search or category filter.</p>
        <div>
            <a href="<?= url('/settings/bill-designs') ?>" class="btn btn-sm btn-outline-primary">View All Designs</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($templates as $tpl): 
            $isPaid = $tpl['pricing_type'] === 'paid';
            $isActive = !empty($tpl['is_active']);
            $hasAccess = !empty($tpl['has_access']);
        ?>
            <div class="col-xl-4 col-md-6">
                <div class="card h-100 shadow-sm border-0 rounded-3 overflow-hidden position-relative <?= $isActive ? 'ring-2 ring-primary border-primary border' : '' ?>" style="transition: transform 0.2s, box-shadow 0.2s;">
                    
                    <!-- Preview Image & Badges -->
                    <div class="position-relative bg-light border-bottom text-center" style="height: 200px; overflow: hidden; background: #f8fafc;">
                        <?php if (!empty($tpl['preview_image']) && file_exists(dirname(__DIR__, 3) . '/public' . $tpl['preview_image'])): ?>
                            <img src="<?= asset(ltrim($tpl['preview_image'], '/')) ?>" alt="<?= e($tpl['name']) ?>" class="w-100 h-100 object-fit-contain p-2">
                        <?php else: ?>
                            <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-muted">
                                <i class="bi bi-file-earmark-text fs-1 mb-1 opacity-50"></i>
                                <span class="small fw-semibold"><?= e($tpl['name']) ?></span>
                            </div>
                        <?php endif; ?>

                        <!-- Top Left Badges -->
                        <div class="position-absolute top-0 start-0 m-2 d-flex gap-1 flex-wrap">
                            <?php if ($isPaid): ?>
                                <span class="badge bg-warning text-dark fw-bold shadow-sm">
                                    <i class="bi bi-star-fill me-1"></i> PAID
                                </span>
                            <?php else: ?>
                                <span class="badge bg-success fw-bold shadow-sm">
                                    <i class="bi bi-check-circle-fill me-1"></i> FREE
                                </span>
                            <?php endif; ?>

                            <?php if (!empty($tpl['is_featured'])): ?>
                                <span class="badge bg-primary shadow-sm">
                                    <i class="bi bi-award-fill me-1"></i> Featured
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Top Right Active Badge -->
                        <?php if ($isActive): ?>
                            <div class="position-absolute top-0 end-0 m-2">
                                <span class="badge bg-success fs-6 py-1 px-3 shadow fw-bold">
                                    <i class="bi bi-check2-circle me-1"></i> ACTIVE
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Card Body -->
                    <div class="card-body p-3 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-baseline mb-1">
                                <h6 class="fw-bold mb-0 text-dark"><?= e($tpl['name']) ?></h6>
                                <span class="badge bg-secondary-subtle text-secondary small fw-normal"><?= e($tpl['paper_size']) ?></span>
                            </div>

                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-light text-muted border text-uppercase" style="font-size: 10px;"><?= e($tpl['category']) ?></span>
                                <span class="text-muted small" style="font-size: 11px;">v<?= e($tpl['version']) ?></span>
                            </div>

                            <p class="text-muted small mb-3" style="font-size: 12px; min-height: 48px; line-height: 1.4;">
                                <?= e($tpl['description'] ?? 'Professional invoice layout ready for daily billing.') ?>
                            </p>
                        </div>

                        <!-- Card Footer Action Buttons -->
                        <div class="border-top pt-3 mt-2">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <?php if ($isPaid): ?>
                                        <div class="small text-muted" style="font-size: 11px;">Pricing:</div>
                                        <div class="fw-bold text-dark fs-6">
                                            <?= ((float)$tpl['price'] > 0) ? formatCurrency($tpl['price']) : '<span class="text-muted small">Contact for Pricing</span>' ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="small text-muted" style="font-size: 11px;">Pricing:</div>
                                        <div class="fw-bold text-success fs-6">₹ 0.00 (Free)</div>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <a href="<?= url('/settings/bill-designs/preview/' . $tpl['id']) ?>" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye me-1"></i> Preview
                                    </a>
                                </div>
                            </div>

                            <!-- Activation / WhatsApp Enquiry Logic -->
                            <?php if ($isActive): ?>
                                <button type="button" class="btn btn-sm btn-success w-100 fw-bold disabled" disabled>
                                    <i class="bi bi-check-circle-fill me-1"></i> Currently Active Format
                                </button>
                            <?php elseif (!$isPaid || $hasAccess): ?>
                                <!-- Free OR Unlocked Paid Template: Immediate Activation -->
                                <form method="POST" action="<?= url('/settings/bill-designs/activate/' . $tpl['id']) ?>" onsubmit="return confirm('Activate <?= e(addslashes($tpl['name'])) ?> as your company default invoice design?')">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold">
                                        <i class="bi bi-lightning-charge-fill me-1"></i> Select & Activate Design
                                    </button>
                                </form>
                            <?php else: ?>
                                <!-- Paid Template without active entitlement: Instant Razorpay Buy OR WhatsApp Enquiry -->
                                <div class="d-grid gap-1">
                                    <?php if (!empty($razorpayAvailable) && (float)($tpl['price'] ?? 0) > 0): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-primary w-100 fw-bold btn-razorpay-design shadow-sm"
                                                data-template-id="<?= (int)$tpl['id'] ?>"
                                                data-template-name="<?= e($tpl['name']) ?>">
                                            <i class="bi bi-lightning-charge-fill me-1"></i> Buy &amp; Unlock Now (₹<?= number_format((float)$tpl['price']) ?>)
                                        </button>
                                        <a href="<?= e($tpl['whatsapp_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-success w-100" style="font-size: 0.76rem;">
                                            <i class="bi bi-whatsapp me-1"></i> Or Enquire on WhatsApp
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= e($tpl['whatsapp_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-success w-100 fw-bold" style="background-color: #25D366; border-color: #25D366;">
                                            <i class="bi bi-whatsapp me-1"></i> Contact on WhatsApp
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($razorpayAvailable)): ?>
<div id="rzpDesignError" class="alert alert-danger d-none mt-3 small"></div>
<div id="rzpDesignOverlay" class="position-fixed top-0 start-0 w-100 h-100 d-none align-items-center justify-content-center" style="background: rgba(15, 23, 42, 0.72); z-index: 9999;">
    <div class="bg-white rounded-4 p-4 text-center shadow-lg" style="max-width: 360px;">
        <div class="spinner-border text-primary mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
        <h6 class="fw-bold mb-1">Unlocking &amp; Activating Bill Design...</h6>
        <p class="text-muted small mb-0">Please wait while we verify your Razorpay payment.</p>
    </div>
</div>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = '<?= e(\App\Core\Security::generateCsrfToken()) ?>';
    const errBox = document.getElementById('rzpDesignError');
    const overlay = document.getElementById('rzpDesignOverlay');

    function showError(msg) {
        if (!errBox) { alert(msg); return; }
        errBox.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + msg;
        errBox.classList.remove('d-none');
        errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function setOverlay(show) {
        if (!overlay) return;
        overlay.classList.toggle('d-none', !show);
        overlay.classList.toggle('d-flex', show);
    }

    document.querySelectorAll('.btn-razorpay-design').forEach(btn => {
        btn.addEventListener('click', async function() {
            if (typeof Razorpay === 'undefined') {
                showError('Razorpay checkout script failed to load. Please refresh and try again.');
                return;
            }
            if (errBox) errBox.classList.add('d-none');
            const templateId = this.dataset.templateId;
            const origHtml = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating Order...';

            try {
                const res = await fetch('<?= url('/razorpay/order/bill-design/') ?>' + encodeURIComponent(templateId), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ _token: csrfToken })
                });
                const json = await res.json();
                if (!json.success || !json.data || !json.data.order_id) {
                    throw new Error(json.message || 'Unable to create Razorpay order for this bill design.');
                }

                const d = json.data;
                const rzp = new Razorpay({
                    key: d.key_id,
                    amount: d.amount_paise,
                    currency: d.currency || 'INR',
                    name: d.name || 'MYSLIP.IN',
                    description: d.description || 'Bill Design Purchase',
                    order_id: d.order_id,
                    prefill: d.prefill || {},
                    notes: d.notes || {},
                    theme: { color: '#2563eb' },
                    handler: async function(response) {
                        setOverlay(true);
                        try {
                            const vRes = await fetch('<?= url('/razorpay/verify') ?>', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrfToken
                                },
                                body: JSON.stringify({
                                    _token: csrfToken,
                                    razorpay_order_id: response.razorpay_order_id,
                                    razorpay_payment_id: response.razorpay_payment_id,
                                    razorpay_signature: response.razorpay_signature
                                })
                            });
                            const vJson = await vRes.json();
                            if (!vJson.success) {
                                throw new Error(vJson.message || 'Payment verification failed.');
                            }
                            window.location.href = (vJson.data && vJson.data.redirect_url) ? vJson.data.redirect_url : '<?= url('/settings/bill-designs') ?>';
                        } catch (vErr) {
                            setOverlay(false);
                            showError(vErr.message || 'Verification failed. Contact support with Payment ID: ' + (response.razorpay_payment_id || ''));
                        }
                    },
                    modal: {
                        ondismiss: function() {
                            btn.disabled = false;
                            btn.innerHTML = origHtml;
                        }
                    }
                });

                rzp.on('payment.failed', function(failResp) {
                    const desc = (failResp && failResp.error && failResp.error.description) ? failResp.error.description : 'Payment failed or cancelled.';
                    showError('Razorpay Payment Failed: ' + desc);
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                });

                rzp.open();
            } catch (err) {
                showError(err.message || 'Could not start Razorpay checkout.');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/partials/import_design_modal.php'; ?>
