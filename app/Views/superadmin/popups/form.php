<?php
$isEdit = !empty($popup);
$formAction = $isEdit ? url('/sakadmin/popups/update/' . (int)$popup['id']) : url('/sakadmin/popups/store');

$val = [
    'name' => $popup['name'] ?? '',
    'show_brand_logo' => isset($popup['show_brand_logo']) ? (int)$popup['show_brand_logo'] : 1,
    'badge_text' => $popup['badge_text'] ?? 'New Feature Available',
    'badge_icon' => $popup['badge_icon'] ?? 'bi-megaphone',
    'title_prefix' => $popup['title_prefix'] ?? 'Try the New',
    'title_highlight' => $popup['title_highlight'] ?? 'Accounts Reports!',
    'description' => $popup['description'] ?? 'Cash Book, Bank Book, Day Book, Ledger, Profit & Loss, Trial Balance and Balance Sheet are now available in your MYSLIP.',
    'image_type' => $popup['image_type'] ?? 'preset',
    'image_preset' => $popup['image_preset'] ?? 'laptop_receipt',
    'image_path' => $popup['image_path'] ?? '',
    'primary_btn_text' => $popup['primary_btn_text'] ?? 'Explore Reports',
    'primary_btn_url' => $popup['primary_btn_url'] ?? '/reports/accounts/cash-book',
    'primary_btn_new_tab' => isset($popup['primary_btn_new_tab']) ? (int)$popup['primary_btn_new_tab'] : 0,
    'secondary_btn_text' => $popup['secondary_btn_text'] ?? 'Maybe Later',
    'target_type' => $popup['target_type'] ?? 'all',
    'target_company_ids' => $popup['target_company_ids'] ?? [],
    'start_date' => $popup['start_date'] ?? date('Y-m-d'),
    'end_date' => $popup['end_date'] ?? date('Y-m-d', strtotime('+30 days')),
    'display_frequency' => $popup['display_frequency'] ?? 'one_time',
    'page_scope' => $popup['page_scope'] ?? 'all_pages',
    'selected_pages_list' => $popup['selected_pages_list'] ?? ['/dashboard'],
    'delay_seconds' => isset($popup['delay_seconds']) ? (int)$popup['delay_seconds'] : 2,
    'priority' => isset($popup['priority']) ? (int)$popup['priority'] : 10,
    'is_active' => isset($popup['is_active']) ? (int)$popup['is_active'] : 1,
];

$knownPageKeys = array_keys($pageOptions);
$customPagesList = array_values(array_diff($val['selected_pages_list'], $knownPageKeys));
$existingImagePreviewUrl = '';
if ($val['image_type'] === 'upload' && $val['image_path'] !== '') {
    $existingImagePreviewUrl = url('/' . ltrim(str_replace('\\', '/', $val['image_path']), '/'));
} elseif ($val['image_type'] === 'url' && $val['image_path'] !== '') {
    $existingImagePreviewUrl = $val['image_path'];
}

$popupPreviewMode = true;
require APP_PATH . '/Views/partials/tenant_popup_renderer.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi bi-megaphone-fill me-2 text-primary"></i>
            <?= $isEdit ? 'Edit Tenant Popup' : 'Create Tenant Popup' ?>
        </h4>
        <p class="text-muted small mb-0">Customize every text, illustration, button, audience, schedule, frequency, page target, and delay</p>
    </div>
    <a href="<?= url('/sakadmin/popups') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Popups
    </a>
</div>

<!-- Live Visual Preview Banner -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2">
        <span class="fw-semibold small"><i class="bi bi-eye me-2 text-info"></i>Live Tenant Popup Preview (Updates as you type)</span>
        <span class="badge bg-info text-dark">Exact Tenant Appearance</span>
    </div>
    <div class="card-body p-4 d-flex justify-content-center align-items-center"
         style="background: linear-gradient(135deg, #1e293b 0%, #334155 55%, #1e3a5f 100%);">
        <div id="livePopupPreviewContainer" style="width: 100%; max-width: 780px;"></div>
    </div>
</div>

<form method="POST" action="<?= $formAction ?>" enctype="multipart/form-data" id="popupBuilderForm">
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- LEFT: DYNAMIC CONTENT & DESIGN -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-bold">
                    <i class="bi bi-palette me-2 text-primary"></i> 1. Popup Design &amp; Dynamic Content
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Internal Campaign Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" required
                               placeholder="e.g. Accounts Reports Launch Dec 2026"
                               value="<?= e($val['name']) ?>">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold small">Badge Icon</label>
                            <select name="badge_icon" id="pf_badge_icon" class="form-select form-select-sm popup-live-input">
                                <?php foreach ($badgeIcons as $ico => $lbl): ?>
                                    <option value="<?= e($ico) ?>" <?= $val['badge_icon'] === $ico ? 'selected' : '' ?>><?= e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold small">Badge Text <span class="text-muted fw-normal">(blank to hide)</span></label>
                            <input type="text" name="badge_text" id="pf_badge_text" class="form-control form-control-sm popup-live-input"
                                   placeholder="e.g. New Feature Available"
                                   value="<?= e($val['badge_text']) ?>">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Headline Line 1 (Dark) <span class="text-danger">*</span></label>
                            <input type="text" name="title_prefix" id="pf_title_prefix" class="form-control form-control-sm popup-live-input" required
                                   placeholder="e.g. Try the New"
                                   value="<?= e($val['title_prefix']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Headline Line 2 (Blue Highlight)</label>
                            <input type="text" name="title_highlight" id="pf_title_highlight" class="form-control form-control-sm popup-live-input"
                                   placeholder="e.g. Accounts Reports!"
                                   value="<?= e($val['title_highlight']) ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Message / Description</label>
                        <textarea name="description" id="pf_description" rows="3" class="form-control form-control-sm popup-live-input"
                                  placeholder="Enter popup announcement details..."><?= e($val['description']) ?></textarea>
                    </div>

                    <hr class="my-3">

                    <!-- Visual / Illustration -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-semibold small mb-0">Left Illustration / Image</label>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input popup-live-input" type="checkbox" name="show_brand_logo" value="1" id="pf_show_logo" <?= $val['show_brand_logo'] ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="pf_show_logo">Show MYSLIP Brand Logo</label>
                            </div>
                        </div>

                        <div class="btn-group btn-group-sm w-100 mb-2" role="group">
                            <?php
                            $imgTypes = [
                                'preset' => 'Built-in Graphic',
                                'upload' => 'Upload Image',
                                'url' => 'Image URL',
                                'none' => 'No Image',
                            ];
                            foreach ($imgTypes as $tKey => $tLbl): ?>
                                <input type="radio" class="btn-check popup-live-input" name="image_type" id="imgType_<?= $tKey ?>" value="<?= $tKey ?>" <?= $val['image_type'] === $tKey ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="imgType_<?= $tKey ?>"><?= $tLbl ?></label>
                            <?php endforeach; ?>
                        </div>

                        <div id="imgPresetWrap" class="<?= $val['image_type'] === 'preset' ? '' : 'd-none' ?>">
                            <select name="image_preset" id="pf_image_preset" class="form-select form-select-sm popup-live-input">
                                <?php foreach ($presets as $pKey => $pLbl): ?>
                                    <option value="<?= e($pKey) ?>" <?= $val['image_preset'] === $pKey ? 'selected' : '' ?>><?= e($pLbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="imgUploadWrap" class="<?= $val['image_type'] === 'upload' ? '' : 'd-none' ?>">
                            <input type="file" name="image_file" id="pf_image_file" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml">
                            <div class="form-text small">PNG, JPG, WEBP, GIF, or SVG (max 2 MB).</div>
                        </div>

                        <div id="imgUrlWrap" class="<?= $val['image_type'] === 'url' ? '' : 'd-none' ?>">
                            <input type="url" name="image_url" id="pf_image_url" class="form-control form-control-sm popup-live-input"
                                   placeholder="https://example.com/banner.png"
                                   value="<?= $val['image_type'] === 'url' ? e($val['image_path']) : '' ?>">
                        </div>
                    </div>

                    <hr class="my-3">

                    <!-- Action Buttons -->
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Primary Button Label</label>
                            <input type="text" name="primary_btn_text" id="pf_primary_btn_text" class="form-control form-control-sm popup-live-input"
                                   placeholder="e.g. Explore Reports"
                                   value="<?= e($val['primary_btn_text']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Secondary Button Label <span class="text-muted fw-normal">(blank to hide)</span></label>
                            <input type="text" name="secondary_btn_text" id="pf_secondary_btn_text" class="form-control form-control-sm popup-live-input"
                                   placeholder="e.g. Maybe Later"
                                   value="<?= e($val['secondary_btn_text']) ?>">
                        </div>
                    </div>

                    <div class="row g-2 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Primary Button Link URL</label>
                            <input type="text" name="primary_btn_url" id="pf_primary_btn_url" class="form-control form-control-sm"
                                   placeholder="/reports/accounts/cash-book or https://..."
                                   value="<?= e($val['primary_btn_url']) ?>">
                        </div>
                        <div class="col-md-4">
                            <div class="form-check form-switch mb-1">
                                <input class="form-check-input" type="checkbox" name="primary_btn_new_tab" value="1" id="pf_new_tab" <?= $val['primary_btn_new_tab'] ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="pf_new_tab">Open New Tab</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIGHT: TARGETING, SCHEDULE, FREQUENCY, PAGES & DELAY -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-bold">
                    <i class="bi bi-bullseye me-2 text-danger"></i> 2. Audience, Schedule &amp; Delivery Rules
                </div>
                <div class="card-body">
                    <!-- Target Audience -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Target Tenant Audience <span class="text-danger">*</span></label>
                        <div class="row g-2">
                            <?php
                            $targets = [
                                'all' => ['All Tenants', 'bi-globe2', 'Every company'],
                                'gst' => ['GST Users', 'bi-shield-check', 'GST enabled only'],
                                'non_gst' => ['Non-GST Users', 'bi-receipt', 'Non-GST mode only'],
                                'selected' => ['Selected Tenants', 'bi-building-check', 'Pick companies'],
                            ];
                            foreach ($targets as $tKey => [$tTitle, $tIco, $tSub]): ?>
                                <div class="col-6">
                                    <input type="radio" class="btn-check" name="target_type" id="target_<?= $tKey ?>" value="<?= $tKey ?>" <?= $val['target_type'] === $tKey ? 'checked' : '' ?>>
                                    <label class="btn btn-outline-secondary w-100 text-start py-2 px-3" for="target_<?= $tKey ?>">
                                        <div class="fw-bold small"><i class="bi <?= $tIco ?> me-1"></i><?= $tTitle ?></div>
                                        <div style="font-size: 11px; opacity: 0.78;"><?= $tSub ?></div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Selected Companies Multi-Select -->
                    <div id="selectedCompaniesBox" class="border rounded p-2 mb-3 bg-light <?= $val['target_type'] === 'selected' ? '' : 'd-none' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                            <input type="text" id="companySearchBox" class="form-control form-control-sm" placeholder="Filter companies by name...">
                            <button type="button" class="btn btn-xs btn-outline-primary text-nowrap" onclick="toggleAllCompanies(true)">All</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary text-nowrap" onclick="toggleAllCompanies(false)">Clear</button>
                        </div>
                        <div style="max-height: 170px; overflow-y: auto;" id="companyChecklist">
                            <?php foreach ($companies as $c):
                                $checked = in_array((int)$c['id'], $val['target_company_ids'], true);
                            ?>
                                <label class="d-flex align-items-center justify-content-between px-2 py-1 rounded bg-white border mb-1 company-check-item" style="cursor:pointer;" data-name="<?= e(strtolower($c['company_name'])) ?>">
                                    <span class="d-flex align-items-center gap-2 small">
                                        <input type="checkbox" class="form-check-input mt-0 company-cb" name="target_companies[]" value="<?= (int)$c['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                        <span class="fw-semibold"><?= e($c['company_name']) ?></span>
                                    </span>
                                    <span class="badge <?= !empty($c['gst_enabled']) ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>" style="font-size: 10px;">
                                        <?= !empty($c['gst_enabled']) ? 'GST' : 'Non-GST' ?>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Performing Dates (From - To) -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Performing Date From</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($val['start_date']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Performing Date To</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($val['end_date']) ?>">
                        </div>
                    </div>

                    <!-- Frequency + Delay + Priority -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Display Frequency</label>
                            <select name="display_frequency" class="form-select form-select-sm">
                                <option value="one_time" <?= $val['display_frequency'] === 'one_time' ? 'selected' : '' ?>>One Time (Per User)</option>
                                <option value="every_refresh" <?= $val['display_frequency'] === 'every_refresh' ? 'selected' : '' ?>>Every Refresh / Page Load</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Delay (Seconds)</label>
                            <input type="number" name="delay_seconds" class="form-control form-control-sm" min="0" max="300" value="<?= (int)$val['delay_seconds'] ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold small">Priority</label>
                            <input type="number" name="priority" class="form-control form-control-sm" min="0" max="999" value="<?= (int)$val['priority'] ?>" title="Higher priority shows first">
                        </div>
                    </div>

                    <!-- Page Scope -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Show On Pages</label>
                        <div class="btn-group btn-group-sm w-100 mb-2" role="group">
                            <input type="radio" class="btn-check" name="page_scope" id="scope_all" value="all_pages" <?= $val['page_scope'] === 'all_pages' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary" for="scope_all"><i class="bi bi-grid me-1"></i>All Tenant Pages</label>

                            <input type="radio" class="btn-check" name="page_scope" id="scope_selected" value="selected_pages" <?= $val['page_scope'] === 'selected_pages' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary" for="scope_selected"><i class="bi bi-check2-square me-1"></i>Selected Pages Only</label>
                        </div>

                        <div id="selectedPagesBox" class="border rounded p-2 bg-light <?= $val['page_scope'] === 'selected_pages' ? '' : 'd-none' ?>">
                            <div class="row g-1 mb-2" style="max-height: 175px; overflow-y: auto;">
                                <?php foreach ($pageOptions as $pathPat => $pathLbl):
                                    $isChecked = in_array($pathPat, $val['selected_pages_list'], true);
                                ?>
                                    <div class="col-md-6">
                                        <label class="d-flex align-items-center gap-2 small bg-white border rounded px-2 py-1" style="cursor:pointer;">
                                            <input type="checkbox" class="form-check-input mt-0" name="selected_pages[]" value="<?= e($pathPat) ?>" <?= $isChecked ? 'checked' : '' ?>>
                                            <span class="text-truncate" title="<?= e($pathPat) ?>"><?= e($pathLbl) ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div>
                                <label class="form-label small text-muted mb-1">Additional Custom URL Paths (comma-separated, supports <code>*</code> wildcard)</label>
                                <input type="text" name="custom_pages" class="form-control form-control-sm"
                                       placeholder="e.g. /reports/accounts/profit-loss, /settings/*"
                                       value="<?= e(implode(', ', $customPagesList)) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="pf_is_active" <?= $val['is_active'] ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="pf_is_active">Active (Live for Eligible Tenants)</label>
                        </div>
                        <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm">
                            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Popup' : 'Publish Popup' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function() {
    let uploadedObjectUrl = <?= json_encode($existingImagePreviewUrl) ?>;

    function getCheckedVal(name, fallback) {
        const el = document.querySelector('input[name="' + name + '"]:checked');
        return el ? el.value : fallback;
    }

    function updatePreview() {
        const imgType = getCheckedVal('image_type', 'preset');
        let imgUrl = '';
        if (imgType === 'upload') {
            imgUrl = uploadedObjectUrl;
        } else if (imgType === 'url') {
            imgUrl = (document.getElementById('pf_image_url')?.value || '').trim();
        }

        const data = {
            show_brand_logo: !!document.getElementById('pf_show_logo')?.checked,
            badge_icon: document.getElementById('pf_badge_icon')?.value || '',
            badge_text: document.getElementById('pf_badge_text')?.value || '',
            title_prefix: document.getElementById('pf_title_prefix')?.value || '',
            title_highlight: document.getElementById('pf_title_highlight')?.value || '',
            description: document.getElementById('pf_description')?.value || '',
            image_type: imgType,
            image_preset: document.getElementById('pf_image_preset')?.value || 'laptop_receipt',
            image_url: imgUrl,
            primary_btn_text: document.getElementById('pf_primary_btn_text')?.value || '',
            secondary_btn_text: document.getElementById('pf_secondary_btn_text')?.value || ''
        };

        const container = document.getElementById('livePopupPreviewContainer');
        if (container && typeof window.buildMyslipPopupCardHtml === 'function') {
            container.innerHTML = window.buildMyslipPopupCardHtml(data, true);
        }

        // Toggle image source panels
        document.getElementById('imgPresetWrap')?.classList.toggle('d-none', imgType !== 'preset');
        document.getElementById('imgUploadWrap')?.classList.toggle('d-none', imgType !== 'upload');
        document.getElementById('imgUrlWrap')?.classList.toggle('d-none', imgType !== 'url');
    }

    document.querySelectorAll('.popup-live-input').forEach(function(el) {
        el.addEventListener('input', updatePreview);
        el.addEventListener('change', updatePreview);
    });

    const fileInput = document.getElementById('pf_image_file');
    if (fileInput) {
        fileInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                uploadedObjectUrl = URL.createObjectURL(this.files[0]);
                updatePreview();
            }
        });
    }

    // Target audience panel toggle
    document.querySelectorAll('input[name="target_type"]').forEach(function(r) {
        r.addEventListener('change', function() {
            document.getElementById('selectedCompaniesBox')?.classList.toggle('d-none', getCheckedVal('target_type', 'all') !== 'selected');
        });
    });

    // Page scope panel toggle
    document.querySelectorAll('input[name="page_scope"]').forEach(function(r) {
        r.addEventListener('change', function() {
            document.getElementById('selectedPagesBox')?.classList.toggle('d-none', getCheckedVal('page_scope', 'all_pages') !== 'selected_pages');
        });
    });

    // Company search filter
    const compSearch = document.getElementById('companySearchBox');
    if (compSearch) {
        compSearch.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.company-check-item').forEach(function(item) {
                const name = item.getAttribute('data-name') || '';
                item.classList.toggle('d-none', q !== '' && !name.includes(q));
            });
        });
    }

    window.toggleAllCompanies = function(state) {
        document.querySelectorAll('.company-check-item:not(.d-none) .company-cb').forEach(function(cb) {
            cb.checked = state;
        });
    };

    updatePreview();
})();
</script>
