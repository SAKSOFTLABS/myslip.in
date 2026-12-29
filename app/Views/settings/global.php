<?php
$sections = $settingsSchema ?? \App\Services\GlobalSettingsService::getSchema();
$currentSettings = $globalSettings ?? [];
$voucherTypesList = $voucherTypes ?? \App\Services\GlobalSettingsService::getSupportedVoucherTypes();
$vPrefixCfg = $voucherPrefixConfig ?? \App\Services\GlobalSettingsService::getVoucherPrefixConfig();
$vNextSeqs = $voucherNextSequences ?? [];
$prefixFeatureEnabled = !empty($currentSettings[\App\Services\GlobalSettingsService::KEY_VOUCHER_NUMBER_PREFIX_ENABLED]);
$salePriceFeatureEnabled = !empty($currentSettings[\App\Services\GlobalSettingsService::KEY_SET_SALE_PRICE_IN_PURCHASE]);
$salePriceMode = isset($salePriceDisplayMode)
    ? (string)$salePriceDisplayMode
    : \App\Services\GlobalSettingsService::getSetSalePriceDisplayMode();
$barcodeFeatureEnabled = !empty($currentSettings[\App\Services\GlobalSettingsService::KEY_ENABLE_BARCODE]);
$bcCfg = $barcodeConfig ?? \App\Services\BarcodeService::DEFAULT_CONFIG;
$bcPreview = $barcodePreview ?? ['barcode' => '1000', 'symbology' => 'CODE128', 'valid' => true, 'error' => null];
$bcPrinter = $barcodePrinterConfig ?? \App\Services\BarcodeService::DEFAULT_PRINTER_CONFIG;
$bcTemplates = $barcodeTemplates ?? [];
$bcPresets = $barcodeLabelPresets ?? \App\Services\BarcodeService::LABEL_PRESETS;
$bcEnt = $barcodeEntitlement ?? \App\Services\BarcodeLicenseService::getEntitlement();
$bcIsOffline = !empty($bcEnt['is_offline']);
$bcEntitled = !empty($bcEnt['entitled']);
$bcReq = $barcodeRequestData ?? null;
$itemPicEnabled = !empty($currentSettings[\App\Services\GlobalSettingsService::KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE]);
$itemPicCfg = $itemPictureStorageConfig ?? \App\Services\BarcodePictureService::getStorageConfig((int)(\App\Core\Session::getCompanyId() ?? 0));
$itemPicIsOffline = !empty($itemPicCfg['is_offline']);
$canManageBarcode = can_any(['barcode.manage_config', 'settings.manage']);
$canDesignBarcode = can_any(['barcode.design', 'barcode.manage_config', 'settings.manage']);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0">
        <i class="bi bi-sliders2 text-primary me-2"></i> Global Settings
    </h4>
</div>

<form id="globalSettingsForm" action="<?= url('/settings/global/update') ?>" method="POST">
    <?= csrf_field() ?>
    <input type="hidden"
           name="<?= e(\App\Services\GlobalSettingsService::KEY_SET_SALE_PRICE_DISPLAY_MODE) ?>"
           id="globalSetting_purchase_set_sale_price_mode"
           value="<?= e($salePriceMode) ?>">

    <div class="row">
        <div class="col-lg-8 col-xl-7">
            <?php foreach ($sections as $section): ?>
                <div class="card-custom mb-3">
                    <div class="card-header bg-white py-3 px-4 border-bottom">
                        <h6 class="fw-bold text-uppercase mb-0 text-dark" style="letter-spacing: 0.04em;">
                            <?= e($section['title']) ?>
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            <?php $serial = 1; ?>
                            <?php foreach ($section['items'] as $item):
                                $key = $item['key'];
                                $inputId = 'globalSetting_' . $key;
                                $isChecked = !empty($currentSettings[$key]);
                                $configModalId = $item['configure_modal'] ?? null;
                                $isBarcodeRow = ($key === \App\Services\GlobalSettingsService::KEY_ENABLE_BARCODE);
                                $isCloudLockedBarcode = ($isBarcodeRow && !$bcIsOffline && !$bcEntitled);
                                $isOfflineLockedBarcode = ($isBarcodeRow && $bcIsOffline && !$bcEntitled);
                                if ($isCloudLockedBarcode || $isOfflineLockedBarcode) {
                                    $isChecked = false;
                                }
                            ?>
                                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center py-3 px-4 gap-2">
                                    <label class="form-check-label d-flex flex-wrap align-items-center gap-2 mb-0 flex-grow-1" for="<?= e($inputId) ?>" style="cursor: <?= $isCloudLockedBarcode ? 'not-allowed' : 'pointer' ?>;">
                                        <span class="fw-bold text-muted" style="min-width: 24px;"><?= $serial++ ?>.</span>
                                        <span class="fw-semibold text-dark"><?= e($item['label']) ?></span>
                                        <?php if ($isBarcodeRow): ?>
                                            <?php if ($isCloudLockedBarcode): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">
                                                    <i class="bi bi-lock-fill me-1"></i>Premium Enterprise Only
                                                </span>
                                            <?php elseif (!$bcIsOffline && $bcEntitled): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">
                                                    <i class="bi bi-patch-check-fill me-1"></i>Premium Enterprise
                                                </span>
                                            <?php elseif ($isOfflineLockedBarcode): ?>
                                                <span id="bcLicenseStatusBadge" class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">
                                                    <i class="bi bi-key-fill me-1"></i>Add-On License Required
                                                </span>
                                            <?php elseif ($bcIsOffline && $bcEntitled): ?>
                                                <span id="bcLicenseStatusBadge" class="badge bg-success-subtle text-success border border-success-subtle ms-1">
                                                    <i class="bi bi-patch-check-fill me-1"></i><?= !empty($bcEnt['is_lifetime']) ? 'Licensed (Lifetime)' : ('Licensed till ' . formatDate($bcEnt['expiry_date'])) ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </label>
                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <?php if ($isCloudLockedBarcode): ?>
                                            <a href="<?= url('/subscription') ?>" class="btn btn-sm btn-warning fw-semibold px-3">
                                                <i class="bi bi-stars me-1"></i> Upgrade to Premium Enterprise
                                            </a>
                                        <?php elseif ($isOfflineLockedBarcode): ?>
                                            <button type="button"
                                                    id="btnActivateBarcodeLicense"
                                                    class="btn btn-sm btn-warning fw-semibold px-3"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#barcodeLicenseActivationModal">
                                                <i class="bi bi-key-fill me-1"></i> Activate License
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($configModalId && !$isCloudLockedBarcode):
                                            $hideWhenOff = (!empty($item['configure_requires_enabled']) && !$isChecked) || $isOfflineLockedBarcode;
                                        ?>
                                            <button type="button"
                                                    id="btnConfigure_<?= e($key) ?>"
                                                    class="btn btn-sm btn-outline-primary fw-semibold px-3 <?= $hideWhenOff ? 'd-none' : '' ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#<?= e($configModalId) ?>">
                                                <i class="bi bi-gear me-1"></i> Configure
                                            </button>
                                        <?php endif; ?>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input"
                                                   type="checkbox"
                                                   role="switch"
                                                   style="width: 2.75rem; height: 1.4rem; cursor: <?= $isCloudLockedBarcode ? 'not-allowed' : 'pointer' ?>;"
                                                   id="<?= e($inputId) ?>"
                                                   name="<?= e($key) ?>"
                                                   value="1"
                                                   <?= $isChecked ? 'checked' : '' ?>
                                                   <?= $isCloudLockedBarcode ? 'disabled title="Available exclusively in Premium Enterprise Cloud Plan"' : '' ?>>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="d-flex justify-content-end mb-4">
                <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm" data-enter-save="true">
                    <i class="bi bi-check2-circle me-1"></i> Save Settings
                </button>
            </div>
        </div>
    </div>
</form>

<!-- Voucher Number Configuration Modal -->
<div class="modal fade" id="voucherPrefixModal" tabindex="-1" aria-labelledby="voucherPrefixModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="voucherPrefixModalLabel">
                    <i class="bi bi-hash me-2"></i> Voucher Number Configuration
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="voucherPrefixConfigForm">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <div id="voucherPrefixAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 30%;">Voucher Type</th>
                                    <th style="width: 28%;">Prefix</th>
                                    <th style="width: 20%;" class="text-center">Number of Digits</th>
                                    <th style="width: 22%;" class="text-end">Preview</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($voucherTypesList as $vType => $meta):
                                    $rowCfg = $vPrefixCfg[$vType] ?? ['prefix' => '', 'digits' => (int)$meta['default_digits']];
                                    $nextSeq = max(1, (int)($vNextSeqs[$vType] ?? 1));
                                    $previewVal = \App\Services\NumberingEngine::formatNumber($nextSeq, true, (string)$rowCfg['prefix'], (int)$rowCfg['digits']);
                                ?>
                                    <tr class="voucher-prefix-row" data-voucher-type="<?= e($vType) ?>" data-next-seq="<?= $nextSeq ?>">
                                        <td class="fw-semibold text-dark px-2"><?= e($meta['label']) ?></td>
                                        <td>
                                            <input type="text"
                                                   name="vouchers[<?= e($vType) ?>][prefix]"
                                                   class="form-control form-control-sm vp-prefix-input"
                                                   maxlength="20"
                                                   placeholder="<?= e($meta['placeholder']) ?>"
                                                   value="<?= e($rowCfg['prefix']) ?>">
                                        </td>
                                        <td>
                                            <input type="number"
                                                   name="vouchers[<?= e($vType) ?>][digits]"
                                                   class="form-control form-control-sm text-center vp-digits-input"
                                                   min="1"
                                                   max="10"
                                                   step="1"
                                                   value="<?= (int)$rowCfg['digits'] ?>"
                                                   required>
                                        </td>
                                        <td class="text-end px-2">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace fs-6 vp-preview-badge">
                                                <?= e($previewVal) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" id="btnCancelVoucherPrefix">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4" id="btnSaveVoucherPrefix" data-enter-save="true">
                        <i class="bi bi-check2-circle me-1"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Set Sale Price in Purchase Configuration Modal -->
<div class="modal fade" id="salePricePurchaseModal" tabindex="-1" aria-labelledby="salePricePurchaseModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="salePricePurchaseModalLabel">
                    <i class="bi bi-tag-fill me-2"></i> Set Sale Price in Purchase Configuration
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="salePriceConfigForm">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <div id="salePriceConfigAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <p class="small text-muted mb-3">Choose where to show the Sale Price calculation (<strong>%</strong> and <strong>Amount</strong>) during Purchase Entry:</p>

                    <div class="d-grid gap-2">
                        <label class="border rounded-3 p-3 d-flex align-items-start gap-3 sale-price-mode-option" for="salePriceModePopup" style="cursor: pointer;">
                            <input class="form-check-input mt-1"
                                   type="radio"
                                   name="display_mode"
                                   id="salePriceModePopup"
                                   value="popup"
                                   <?= $salePriceMode !== 'grid' ? 'checked' : '' ?>>
                            <div>
                                <div class="fw-bold text-dark">1. Popup</div>
                                <div class="small text-muted">Open the Update Item Sale Price popup window (% and Amount) after entering Purchase Rate.</div>
                            </div>
                        </label>

                        <label class="border rounded-3 p-3 d-flex align-items-start gap-3 sale-price-mode-option" for="salePriceModeGrid" style="cursor: pointer;">
                            <input class="form-check-input mt-1"
                                   type="radio"
                                   name="display_mode"
                                   id="salePriceModeGrid"
                                   value="grid"
                                   <?= $salePriceMode === 'grid' ? 'checked' : '' ?>>
                            <div>
                                <div class="fw-bold text-dark">2. Item Grid</div>
                                <div class="small text-muted">Show Sale Price (% and Amount) columns directly inside the Purchase Entry item grid.</div>
                            </div>
                        </label>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" id="btnCancelSalePriceConfig">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4" id="btnSaveSalePriceConfig" data-enter-save="true">
                        <i class="bi bi-check2-circle me-1"></i> Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Item Picture Against Barcode — Storage Configuration Modal -->
<div class="modal fade" id="itemPictureStorageModal" tabindex="-1" aria-labelledby="itemPictureStorageModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="itemPictureStorageModalLabel">
                    <i class="bi bi-camera-fill me-2"></i> Item Picture Storage Configuration
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="itemPictureStorageForm">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <div id="itemPicConfigAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        <strong>Barcode-wise Item Pictures:</strong> Each physical unit purchased gets its own unique barcode and individual photograph. Image files remain strictly in local storage (never uploaded to the cloud server in Cloud Edition).
                    </div>

                    <?php if ($itemPicIsOffline): ?>
                        <div class="mb-3">
                            <span class="badge bg-success-subtle text-success border border-success-subtle mb-2">
                                <i class="bi bi-hdd-fill me-1"></i> Offline / LAN Local Server Storage
                            </span>
                            <label class="form-label fw-semibold small mb-1" for="itemPicOfflineDir">Local Storage Directory Path</label>
                            <input type="text"
                                   class="form-control form-control-sm font-monospace"
                                   id="itemPicOfflineDir"
                                   name="offline_storage_dir"
                                   placeholder="<?= e($itemPicCfg['default_offline_dir'] ?? 'C:\ProgramData\MYSLIP\barcode_pictures') ?>"
                                   value="<?= e($itemPicCfg['offline_storage_dir'] ?? '') ?>">
                            <div class="form-text small">
                                Leave blank to use the default persistent folder: <code class="text-dark"><?= e($itemPicCfg['default_offline_dir'] ?? '') ?></code>.<br>
                                Authorized LAN workstations automatically view saved pictures securely through the local MYSLIP server without exposing OS file paths.
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-2">
                                <i class="bi bi-laptop me-1"></i> Cloud Edition — Local Browser / Device Storage
                            </span>
                            <p class="small text-muted mb-2">
                                Select how photographs are saved locally on this device (only metadata &amp; barcode links are stored in the database):
                            </p>
                            <div class="d-grid gap-2">
                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 item-pic-mode-opt" for="cloudPicModeOpfs" style="cursor: pointer;">
                                    <input class="form-check-input mt-1"
                                           type="radio"
                                           name="cloud_storage_mode"
                                           id="cloudPicModeOpfs"
                                           value="browser_opfs"
                                           <?= ($itemPicCfg['cloud_storage_mode'] ?? 'browser_opfs') !== 'browser_fsa' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-bold text-dark">1. Browser Origin Private File System (OPFS) <span class="badge bg-success-subtle text-success ms-1">Recommended</span></div>
                                        <div class="small text-muted">Automatically persists photos in this browser's dedicated local file storage (with IndexedDB fallback). Works across restarts with zero folder prompts.</div>
                                    </div>
                                </label>

                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 item-pic-mode-opt" for="cloudPicModeFsa" style="cursor: pointer;">
                                    <input class="form-check-input mt-1"
                                           type="radio"
                                           name="cloud_storage_mode"
                                           id="cloudPicModeFsa"
                                           value="browser_fsa"
                                           <?= ($itemPicCfg['cloud_storage_mode'] ?? '') === 'browser_fsa' ? 'checked' : '' ?>>
                                    <div class="flex-grow-1">
                                        <div class="fw-bold text-dark">2. Local Computer Folder (File System Access API)</div>
                                        <div class="small text-muted mb-2">Save actual JPG/PNG/WebP files into a folder you choose on your computer (supported on Chrome / Edge / Brave).</div>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <button type="button" class="btn btn-xs btn-outline-primary fw-semibold" id="btnPickCloudPicFolder">
                                                <i class="bi bi-folder2-open me-1"></i> Select Local Folder
                                            </button>
                                            <span id="cloudPicFolderStatus" class="small text-muted">
                                                <?= !empty($itemPicCfg['cloud_folder_label']) ? ('Selected: ' . e($itemPicCfg['cloud_folder_label'])) : 'No folder selected yet' ?>
                                            </span>
                                        </div>
                                        <input type="hidden" name="cloud_folder_label" id="itemPicCloudFolderLabel" value="<?= e($itemPicCfg['cloud_folder_label'] ?? '') ?>">
                                    </div>
                                </label>
                            </div>
                            <div class="alert alert-warning py-2 small mt-2 mb-0">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                <strong>Multi-Computer Note:</strong> Because Cloud Edition keeps photos strictly on the local device/browser where they were captured, opening the same Cloud account from a different computer will show the barcode link and device note rather than the image unless a shared local folder is reconnected.
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 pt-2 border-top">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small mb-1" for="itemPicMaxSizeMb">Max Image Size (MB)</label>
                            <input type="number" class="form-control form-control-sm" id="itemPicMaxSizeMb" name="max_file_size_mb" min="1" max="15" value="<?= (int)($itemPicCfg['max_file_size_mb'] ?? 8) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small mb-1" for="itemPicJpegQuality">Camera Capture Quality (%)</label>
                            <input type="number" class="form-control form-control-sm" id="itemPicJpegQuality" name="jpeg_quality" min="60" max="95" value="<?= (int)($itemPicCfg['jpeg_quality'] ?? 85) ?>">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4" id="btnSaveItemPicConfig" data-enter-save="true">
                        <i class="bi bi-check2-circle me-1"></i> Save Configuration
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Barcode Configuration Modal (Numbering, Printer Settings & Sticker Templates) -->
<div class="modal fade" id="barcodeConfigModal" tabindex="-1" aria-labelledby="barcodeConfigModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="barcodeConfigModalLabel">
                    <i class="bi bi-upc-scan text-warning me-2"></i> Barcode Configuration
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <ul class="nav nav-tabs px-3 pt-2 bg-light border-bottom" id="barcodeConfigTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold small" id="tab-bc-numbering" data-bs-toggle="tab" data-bs-target="#pane-bc-numbering" type="button" role="tab">
                            <i class="bi bi-123 me-1"></i> Numbering &amp; Prefix
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold small" id="tab-bc-printer" data-bs-toggle="tab" data-bs-target="#pane-bc-printer" type="button" role="tab">
                            <i class="bi bi-printer me-1"></i> Printer Settings
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold small" id="tab-bc-templates" data-bs-toggle="tab" data-bs-target="#pane-bc-templates" type="button" role="tab">
                            <i class="bi bi-bounding-box me-1"></i> Sticker Designer &amp; Templates
                        </button>
                    </li>
                </ul>

                <div class="tab-content p-3">
                    <!-- TAB 1: Numbering, Prefix & Duplicate Policy -->
                    <div class="tab-pane fade show active" id="pane-bc-numbering" role="tabpanel">
                        <form id="barcodeNumberingForm">
                            <?= csrf_field() ?>
                            <div id="bcNumberingAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                            <div class="row g-3">
                                <div class="col-lg-7">
                                    <!-- A. Duplicate Barcode Settings -->
                                    <div class="border rounded-3 p-3 mb-3 bg-white">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <div class="fw-bold small text-dark">Allow Duplicate Barcodes</div>
                                                <div class="text-muted" style="font-size: 0.78rem;">When disabled, prevents assigning a barcode already used by another item in this company.</div>
                                            </div>
                                            <div class="form-check form-switch mb-0 ms-3">
                                                <input class="form-check-input" type="checkbox" role="switch" id="bcAllowDuplicate" name="allow_duplicate" value="1" <?= !empty($bcCfg['allow_duplicate']) ? 'checked' : '' ?> style="width: 2.5rem; height: 1.3rem;">
                                            </div>
                                        </div>
                                    </div>

                                    <!-- B. Starting Number & Symbology -->
                                    <div class="border rounded-3 p-3 mb-3 bg-white">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold small" for="bcStartingNumber">Barcode Starting Number</label>
                                                <input type="number" class="form-control form-control-sm font-monospace" id="bcStartingNumber" name="starting_number" min="1" step="1" value="<?= (int)($bcCfg['starting_number'] ?? 1000) ?>" required>
                                                <div class="form-text" style="font-size: 0.74rem;">
                                                    Current next sequence: <strong class="font-monospace" id="bcCurrentNextSeq"><?= (int)($bcCfg['next_number'] ?? ($bcCfg['starting_number'] ?? 1000)) ?></strong>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold small" for="bcSymbology">Barcode Symbology</label>
                                                <select class="form-select form-select-sm" id="bcSymbology" name="symbology">
                                                    <?php $curSym = strtoupper((string)($bcCfg['symbology'] ?? 'CODE128')); ?>
                                                    <option value="CODE128" <?= $curSym === 'CODE128' ? 'selected' : '' ?>>Code 128 (Default — Alphanumeric)</option>
                                                    <option value="CODE39" <?= $curSym === 'CODE39' ? 'selected' : '' ?>>Code 39 (0-9, A-Z)</option>
                                                    <option value="EAN13" <?= $curSym === 'EAN13' ? 'selected' : '' ?>>EAN-13 (12/13 Digits)</option>
                                                    <option value="EAN8" <?= $curSym === 'EAN8' ? 'selected' : '' ?>>EAN-8 (7/8 Digits)</option>
                                                    <option value="UPCA" <?= $curSym === 'UPCA' ? 'selected' : '' ?>>UPC-A (11/12 Digits)</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" id="bcResetSequence" name="reset_sequence" value="1">
                                            <label class="form-check-label small text-muted" for="bcResetSequence">
                                                Explicitly reset next sequence to Starting Number (existing item barcodes are never changed)
                                            </label>
                                        </div>
                                    </div>

                                    <!-- C. Prefix Settings -->
                                    <div class="border rounded-3 p-3 bg-white">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div>
                                                <div class="fw-bold small text-dark">Use Barcode Prefix</div>
                                                <div class="text-muted" style="font-size: 0.78rem;">Prepend a custom prefix (e.g. MSP → MSP1000). Existing barcodes remain untouched.</div>
                                            </div>
                                            <div class="form-check form-switch mb-0 ms-3">
                                                <input class="form-check-input" type="checkbox" role="switch" id="bcUsePrefix" name="use_prefix" value="1" <?= !empty($bcCfg['use_prefix']) ? 'checked' : '' ?> style="width: 2.5rem; height: 1.3rem;">
                                            </div>
                                        </div>
                                        <div id="bcPrefixRow" class="<?= !empty($bcCfg['use_prefix']) ? '' : 'd-none' ?> mt-2">
                                            <label class="form-label fw-semibold small" for="bcPrefixInput">Barcode Prefix</label>
                                            <input type="text" class="form-control form-control-sm text-uppercase font-monospace" id="bcPrefixInput" name="prefix" maxlength="20" placeholder="e.g. MSP" value="<?= e($bcCfg['prefix'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>

                                <!-- Live Barcode Preview -->
                                <div class="col-lg-5">
                                    <div class="border rounded-3 p-3 bg-light h-100 d-flex flex-column justify-content-between">
                                        <div>
                                            <div class="fw-bold small text-uppercase text-muted mb-2">Live Barcode Preview</div>
                                            <div class="bg-white border rounded-3 p-3 text-center">
                                                <div id="bcLiveSvgBox" style="height: 68px; max-width: 260px; margin: 0 auto;"></div>
                                                <div class="font-monospace fw-bold fs-5 mt-2 text-dark" id="bcLiveTextPreview"><?= e($bcPreview['barcode'] ?? '1000') ?></div>
                                                <div class="small text-danger mt-1 d-none" id="bcLiveErrorPreview"></div>
                                            </div>
                                            <div class="small text-muted mt-3">
                                                <div><i class="bi bi-shield-check text-success me-1"></i> Atomic server-side sequence prevents duplicates under concurrent billing.</div>
                                                <div class="mt-1"><i class="bi bi-lock text-primary me-1"></i> Scoped strictly to active company.</div>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top">
                                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" class="btn btn-sm btn-primary fw-bold px-4" id="btnSaveBcNumbering" <?= !$canManageBarcode ? 'disabled' : '' ?>>
                                                <i class="bi bi-check2-circle me-1"></i> Save Numbering Settings
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- TAB 2: Barcode Printer Configuration -->
                    <div class="tab-pane fade" id="pane-bc-printer" role="tabpanel">
                        <form id="barcodePrinterForm">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" id="bpId" value="<?= (int)($bcPrinter['id'] ?? 0) ?>">
                            <div id="bcPrinterAlert" class="alert alert-danger d-none py-2 small mb-3"></div>

                            <div class="row g-3">
                                <!-- Left: Printer Settings -->
                                <div class="col-lg-6">
                                    <div class="border rounded-3 p-3 bg-white h-100">
                                        <h6 class="fw-bold small text-uppercase text-primary border-bottom pb-2 mb-3">
                                            <i class="bi bi-printer me-1"></i> Printer Settings
                                        </h6>

                                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                            <label class="form-check-label fw-semibold small" for="bpEnabled">Set Printer Configuration</label>
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" id="bpEnabled" name="enabled" value="1" <?= !empty($bcPrinter['enabled']) ? 'checked' : '' ?>>
                                            </div>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label fw-semibold small" for="bpName">Configuration Profile Name</label>
                                            <input type="text" class="form-control form-control-sm" id="bpName" name="name" value="<?= e($bcPrinter['name'] ?? 'Default Barcode Printer') ?>" required>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label fw-semibold small" for="bpPrinterName">Printer Driver / Printer Name</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control" id="bpPrinterName" name="printer_name" list="bpPrinterList" placeholder="System Default / Select Printer..." value="<?= e($bcPrinter['printer_name'] ?? '') ?>">
                                                <button type="button" class="btn btn-outline-secondary" id="btnDetectPrinters" title="Detect Local Printers (Desktop Edition)">
                                                    <i class="bi bi-arrow-clockwise"></i>
                                                </button>
                                            </div>
                                            <datalist id="bpPrinterList"></datalist>
                                            <div class="form-text" style="font-size: 0.72rem;" id="bpPrinterHint">In Cloud/browser mode, select your printer in the OS print dialog. In Myslip - Electron, click refresh to detect local Windows printers.</div>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpStyle">Printing Style</label>
                                                <select class="form-select form-select-sm" id="bpStyle" name="printing_style">
                                                    <option value="browser" <?= ($bcPrinter['printing_style'] ?? 'browser') === 'browser' ? 'selected' : '' ?>>Browser / OS Print</option>
                                                    <option value="windows" <?= ($bcPrinter['printing_style'] ?? '') === 'windows' ? 'selected' : '' ?>>Windows (Desktop)</option>
                                                    <option value="pdf" <?= ($bcPrinter['printing_style'] ?? '') === 'pdf' ? 'selected' : '' ?>>PDF Output</option>
                                                </select>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpPaperType">Select Paper Type</label>
                                                <select class="form-select form-select-sm" id="bpPaperType" name="paper_type">
                                                    <option value="continuous_roll" <?= ($bcPrinter['paper_type'] ?? 'continuous_roll') === 'continuous_roll' ? 'selected' : '' ?>>Continuous Roll</option>
                                                    <option value="sheet_labels" <?= ($bcPrinter['paper_type'] ?? '') === 'sheet_labels' ? 'selected' : '' ?>>Sheet Labels (A4)</option>
                                                    <option value="custom" <?= ($bcPrinter['paper_type'] ?? '') === 'custom' ? 'selected' : '' ?>>Custom</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="row g-2">
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpLabelsPerRow">Number of Labels in One Row</label>
                                                <input type="number" class="form-control form-control-sm text-end" id="bpLabelsPerRow" name="labels_per_row" min="1" max="12" value="<?= (int)($bcPrinter['labels_per_row'] ?? 2) ?>" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpRowsPerPage">Number of Rows in One Page</label>
                                                <input type="number" class="form-control form-control-sm text-end" id="bpRowsPerPage" name="rows_per_page" min="1" max="50" value="<?= (int)($bcPrinter['rows_per_page'] ?? 1) ?>" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpTopMargin">Top Margin (mm)</label>
                                                <input type="number" class="form-control form-control-sm text-end" id="bpTopMargin" name="top_margin_mm" step="0.001" min="0" value="<?= e((string)($bcPrinter['top_margin_mm'] ?? 0)) ?>">
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label fw-semibold small" for="bpLeftMargin">Left Margin (mm)</label>
                                                <input type="number" class="form-control form-control-sm text-end" id="bpLeftMargin" name="left_margin_mm" step="0.001" min="0" value="<?= e((string)($bcPrinter['left_margin_mm'] ?? 0)) ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Right: Label Physical Dimensions -->
                                <div class="col-lg-6">
                                    <div class="border rounded-3 p-3 bg-white h-100 d-flex flex-column justify-content-between">
                                        <div>
                                            <h6 class="fw-bold small text-uppercase text-success border-bottom pb-2 mb-3">
                                                <i class="bi bi-aspect-ratio me-1"></i> Label Settings (mm)
                                            </h6>

                                            <div class="mb-3">
                                                <label class="form-label fw-semibold small">Quick Size Preset</label>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($bcPresets as $pr): ?>
                                                        <button type="button" class="btn btn-xs btn-outline-secondary bp-preset-btn"
                                                                data-w="<?= $pr['width_mm'] ?>"
                                                                data-h="<?= $pr['height_mm'] ?>"
                                                                data-cols="<?= $pr['labels_per_row'] ?>"
                                                                style="font-size: 0.74rem; padding: 2px 8px;">
                                                            <?= e($pr['width_mm'] . '×' . $pr['height_mm'] . ' mm') ?>
                                                        </button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>

                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <label class="form-label fw-semibold small" for="bpLabelHeight">Label Height (mm)</label>
                                                    <input type="number" class="form-control form-control-sm text-end fw-semibold" id="bpLabelHeight" name="label_height_mm" step="0.001" min="10" max="300" value="<?= e((string)($bcPrinter['label_height_mm'] ?? 25)) ?>" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label fw-semibold small" for="bpLabelWidth">Label Width (mm)</label>
                                                    <input type="number" class="form-control form-control-sm text-end fw-semibold" id="bpLabelWidth" name="label_width_mm" step="0.001" min="10" max="300" value="<?= e((string)($bcPrinter['label_width_mm'] ?? 38)) ?>" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label fw-semibold small" for="bpHGap">Horizontal Gap Between Labels (mm)</label>
                                                    <input type="number" class="form-control form-control-sm text-end" id="bpHGap" name="horizontal_gap_mm" step="0.001" min="0" max="50" value="<?= e((string)($bcPrinter['horizontal_gap_mm'] ?? 2)) ?>">
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label fw-semibold small" for="bpVGap">Vertical Gap Between Labels (mm)</label>
                                                    <input type="number" class="form-control form-control-sm text-end" id="bpVGap" name="vertical_gap_mm" step="0.001" min="0" max="50" value="<?= e((string)($bcPrinter['vertical_gap_mm'] ?? 2)) ?>">
                                                </div>
                                            </div>

                                            <div class="p-2 px-3 rounded bg-light border small text-muted" id="bpTotalRollSummary">
                                                Total Row Width: <strong class="text-dark" id="bpCalcRowWidth">—</strong> mm
                                            </div>
                                        </div>

                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
                                            <div class="d-flex gap-2">
                                                <a href="<?= url('/settings/barcode/designer') ?>" class="btn btn-sm btn-outline-primary fw-semibold <?= !$canDesignBarcode ? 'disabled' : '' ?>">
                                                    <i class="bi bi-bounding-box me-1"></i> Configure Label
                                                </a>
                                                <a href="<?= url('/barcode/print-test') ?>" target="_blank" class="btn btn-sm btn-outline-dark fw-semibold">
                                                    <i class="bi bi-printer me-1"></i> Test Print
                                                </a>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-danger" id="btnResetPrinterConfig" <?= !$canManageBarcode ? 'disabled' : '' ?>>Reset</button>
                                                <button type="submit" class="btn btn-sm btn-success fw-bold px-3" id="btnSaveBcPrinter" <?= !$canManageBarcode ? 'disabled' : '' ?>>
                                                    <i class="bi bi-check2-circle me-1"></i> Save
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- TAB 3: Visual Sticker Designer & Saved Templates -->
                    <div class="tab-pane fade" id="pane-bc-templates" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <div class="fw-bold text-dark">Saved Barcode Sticker Templates</div>
                                <div class="small text-muted">Design custom labels with drag-and-drop positioning in millimetres and live database fields.</div>
                            </div>
                            <a href="<?= url('/settings/barcode/designer') ?>" class="btn btn-sm btn-primary fw-bold px-3 <?= !$canDesignBarcode ? 'disabled' : '' ?>">
                                <i class="bi bi-palette2 me-1"></i> Open Visual Barcode Label Designer
                            </a>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Template Name</th>
                                        <th class="text-center">Dimensions (W × H)</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="bcTemplatesTableBody">
                                    <?php foreach ($bcTemplates as $tpl): ?>
                                        <tr>
                                            <td class="fw-semibold text-dark px-2"><?= e($tpl['name']) ?></td>
                                            <td class="text-center font-monospace small"><?= e((string)$tpl['label_width_mm']) ?> × <?= e((string)$tpl['label_height_mm']) ?> mm</td>
                                            <td class="text-center">
                                                <?php if (!empty($tpl['is_default'])): ?>
                                                    <span class="badge bg-success">Default</span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border">Saved</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end px-2">
                                                <a href="<?= url('/settings/barcode/designer?template_id=' . (int)$tpl['id']) ?>" class="btn btn-xs btn-outline-primary py-0 px-2 small">
                                                    <i class="bi bi-pencil-square me-1"></i> Edit Design
                                                </a>
                                                <a href="<?= url('/barcode/print-test?template_id=' . (int)$tpl['id']) ?>" target="_blank" class="btn btn-xs btn-outline-dark py-0 px-2 small ms-1">
                                                    <i class="bi bi-printer"></i> Test
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($bcIsOffline): ?>
<!-- Offline Barcode Premium Add-On License Activation Modal -->
<div class="modal fade" id="barcodeLicenseActivationModal" tabindex="-1" aria-labelledby="barcodeLicenseActivationModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="barcodeLicenseActivationModalLabel">
                    <i class="bi bi-upc-scan text-warning me-2"></i> Activate Barcode Premium Add-On (Offline License)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="barcodeLicenseActivationForm">
                <?= csrf_field() ?>
                <div class="modal-body p-4">
                    <div id="bcLicAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <div id="bcLicSuccess" class="alert alert-success d-none py-2 small mb-3"></div>

                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        <strong>How to Activate:</strong> Barcode is a paid add-on in Myslip Offline. Copy your <strong>Unique System &amp; Company Key</strong> below and send it to MYSLIP Super Admin after completing payment. Paste the generated 26-character Barcode License Key below to unlock Barcode for this company.
                    </div>

                    <?php if ($bcReq): ?>
                        <div class="bg-light border rounded-3 p-3 mb-3">
                            <div class="row g-2 small mb-2">
                                <div class="col-md-6">
                                    <span class="text-muted">Company:</span>
                                    <div class="fw-bold text-dark"><?= e($bcReq['company_name']) ?> <span class="badge bg-secondary-subtle text-dark border">#<?= (int)$bcReq['company_id'] ?></span></div>
                                </div>
                                <div class="col-md-6">
                                    <span class="text-muted">Mobile / GSTIN:</span>
                                    <div class="fw-semibold text-dark"><?= e($bcReq['mobile'] ?: '—') ?><?= !empty($bcReq['gstin']) ? ' · ' . e($bcReq['gstin']) : '' ?></div>
                                </div>
                            </div>

                            <label class="form-label small fw-bold text-dark mb-1">
                                Step 1: Your Unique Barcode System Key (26 Characters &mdash; System + Company)
                            </label>
                            <div class="input-group mb-2">
                                <input type="text" id="bcUniqueRequestKeyBox" class="form-control form-control-lg font-monospace fw-bold text-primary text-center bg-white" value="<?= e($bcReq['barcode_system_key']) ?>" readonly>
                                <button type="button" class="btn btn-primary fw-semibold px-3" id="btnCopyBcRequestKey">
                                    <i class="bi bi-clipboard me-1"></i> Copy Key
                                </button>
                            </div>
                            <textarea id="bcShareDetailsBox" class="d-none" readonly><?= e($bcReq['share_text'] ?? $bcReq['barcode_system_key']) ?></textarea>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span class="form-text m-0">Share this <code>MYSLPB</code> key with MYSLIP Super Admin after payment.</span>
                                <button type="button" class="btn btn-xs btn-outline-success py-1 px-2 small fw-semibold" id="btnCopyBcWithDetails">
                                    <i class="bi bi-whatsapp me-1"></i> Copy Key + Company Details
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mb-2">
                        <label class="form-label small fw-bold text-dark">
                            Step 2: Enter Barcode License Key from Super Admin <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               name="license_key"
                               id="bcOfflineLicenseKeyInput"
                               class="form-control form-control-lg font-monospace text-uppercase text-center fw-bold"
                               placeholder="MYBCL1-XXXX-XXXX-XXXX-XXXX"
                               maxlength="32"
                               autocomplete="off"
                               required>
                        <div class="form-text">26-character license key locked strictly to this computer and company.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitBcLicense" class="btn btn-sm btn-success fw-bold px-4">
                        <i class="bi bi-shield-check me-1"></i> Verify &amp; Enable Barcode
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="<?= asset('js/barcode-encoder.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 3. Premium Features -> Enable Barcode Toggle & Configuration Modal
    (function() {
        const toggleEl = document.getElementById('globalSetting_enable_barcode');
        const configBtn = document.getElementById('btnConfigure_enable_barcode');
        const modalEl = document.getElementById('barcodeConfigModal');
        const numForm = document.getElementById('barcodeNumberingForm');
        const numAlert = document.getElementById('bcNumberingAlert');
        const printerForm = document.getElementById('barcodePrinterForm');
        const printerAlert = document.getElementById('bcPrinterAlert');

        let bcIsOffline = <?= $bcIsOffline ? 'true' : 'false' ?>;
        let bcEntitled = <?= $bcEntitled ? 'true' : 'false' ?>;
        const licModalEl = document.getElementById('barcodeLicenseActivationModal');
        const licForm = document.getElementById('barcodeLicenseActivationForm');
        const licAlert = document.getElementById('bcLicAlert');
        const licSuccess = document.getElementById('bcLicSuccess');
        const licKeyInput = document.getElementById('bcOfflineLicenseKeyInput');
        const licSubmitBtn = document.getElementById('btnSubmitBcLicense');
        const copyReqBtn = document.getElementById('btnCopyBcRequestKey');
        const activateBtn = document.getElementById('btnActivateBarcodeLicense');
        const statusBadge = document.getElementById('bcLicenseStatusBadge');

        if (!toggleEl || !modalEl) return;

        function syncConfigButtonVisibility() {
            if (configBtn) {
                configBtn.classList.toggle('d-none', !toggleEl.checked || !bcEntitled);
            }
        }
        syncConfigButtonVisibility();

        if (copyReqBtn) {
            copyReqBtn.addEventListener('click', function() {
                const box = document.getElementById('bcUniqueRequestKeyBox');
                if (!box) return;
                box.select();
                box.setSelectionRange(0, 99999);
                const done = () => {
                    copyReqBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied!';
                    setTimeout(() => { copyReqBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i> Copy Key'; }, 1800);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(box.value).then(done).catch(() => { document.execCommand('copy'); done(); });
                } else {
                    document.execCommand('copy');
                    done();
                }
            });
        }

        const copyDetailsBtn = document.getElementById('btnCopyBcWithDetails');
        if (copyDetailsBtn) {
            copyDetailsBtn.addEventListener('click', function() {
                const box = document.getElementById('bcShareDetailsBox');
                if (!box) return;
                const done = () => {
                    copyDetailsBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Copied Key + Details!';
                    setTimeout(() => { copyDetailsBtn.innerHTML = '<i class="bi bi-whatsapp me-1"></i> Copy Key + Company Details'; }, 1800);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(box.value).then(done);
                }
            });
        }

        if (licModalEl) {
            licModalEl.addEventListener('hidden.bs.modal', function() {
                if (!bcEntitled) {
                    toggleEl.checked = false;
                    syncConfigButtonVisibility();
                }
            });
        }

        if (licForm) {
            licForm.addEventListener('submit', async function(e) {
                e.preventDefault();
                if (licAlert) { licAlert.classList.add('d-none'); licAlert.textContent = ''; }
                if (licSuccess) { licSuccess.classList.add('d-none'); licSuccess.textContent = ''; }
                if (licSubmitBtn) {
                    licSubmitBtn.disabled = true;
                    licSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Verifying...';
                }
                try {
                    const r = await fetch('<?= url('/settings/barcode/activate-license') ?>', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        body: new FormData(licForm)
                    });
                    const res = await r.json();
                    if (!r.ok || !res.success) {
                        if (licAlert) {
                            licAlert.textContent = (res && res.message) ? res.message : 'License verification failed.';
                            licAlert.classList.remove('d-none');
                        }
                        return;
                    }
                    bcEntitled = true;
                    toggleEl.checked = true;
                    if (activateBtn) activateBtn.classList.add('d-none');
                    if (statusBadge) {
                        const ent = res.data && res.data.entitlement ? res.data.entitlement : {};
                        statusBadge.className = 'badge bg-success-subtle text-success border border-success-subtle ms-1';
                        statusBadge.innerHTML = '<i class="bi bi-patch-check-fill me-1"></i>' + (ent.is_lifetime ? 'Licensed (Lifetime)' : ('Licensed till ' + (ent.expiry_date || '')));
                    }
                    syncConfigButtonVisibility();
                    const inst = window.bootstrap?.Modal?.getInstance(licModalEl);
                    if (inst) inst.hide();
                    if (typeof showToast === 'function') {
                        showToast(res.message || 'Barcode license activated!', 'success');
                    }
                } catch (err) {
                    if (licAlert) {
                        licAlert.textContent = 'Verification request failed. Please try again.';
                        licAlert.classList.remove('d-none');
                    }
                } finally {
                    if (licSubmitBtn) {
                        licSubmitBtn.disabled = false;
                        licSubmitBtn.innerHTML = '<i class="bi bi-shield-check me-1"></i> Verify &amp; Enable Barcode';
                    }
                }
            });
        }

        toggleEl.addEventListener('change', async function() {
            if (this.checked && !bcEntitled) {
                this.checked = false;
                syncConfigButtonVisibility();
                if (bcIsOffline && licModalEl && window.bootstrap && window.bootstrap.Modal) {
                    if (licAlert) licAlert.classList.add('d-none');
                    if (licKeyInput) licKeyInput.value = '';
                    window.bootstrap.Modal.getOrCreateInstance(licModalEl).show();
                } else if (typeof showToast === 'function') {
                    showToast('Barcode is only available in the Premium Enterprise Cloud plan.', 'warning');
                }
                return;
            }
            syncConfigButtonVisibility();
            // Persist toggle immediately via AJAX so Configure -> Designer/Test Print work right away
            if (numForm) {
                try {
                    const fd = new FormData(numForm);
                    fd.set('enable_barcode', toggleEl.checked ? '1' : '0');
                    const r = await fetch('<?= url('/settings/barcode/config') ?>', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        body: fd
                    });
                    const res = await r.json();
                    if (!r.ok || !res.success) {
                        toggleEl.checked = false;
                        syncConfigButtonVisibility();
                        if (typeof showToast === 'function') {
                            showToast((res && res.message) ? res.message : 'Unable to enable Barcode.', 'danger');
                        }
                        return;
                    }
                    if (typeof showToast === 'function') {
                        showToast(toggleEl.checked ? 'Barcode module enabled.' : 'Barcode module disabled.', 'success');
                    }
                } catch (e) {}
            }
        });

        // Live Barcode SVG Preview inside Numbering tab
        const startInp = document.getElementById('bcStartingNumber');
        const usePrefixInp = document.getElementById('bcUsePrefix');
        const prefixRow = document.getElementById('bcPrefixRow');
        const prefixInp = document.getElementById('bcPrefixInput');
        const symSel = document.getElementById('bcSymbology');
        const resetSeqInp = document.getElementById('bcResetSequence');
        const nextSeqEl = document.getElementById('bcCurrentNextSeq');
        const svgBox = document.getElementById('bcLiveSvgBox');
        const textPreview = document.getElementById('bcLiveTextPreview');
        const errPreview = document.getElementById('bcLiveErrorPreview');

        const seqInitialized = <?= !empty($bcCfg['sequence_initialized']) ? 'true' : 'false' ?>;
        let currentNextSeq = <?= (int)($bcCfg['next_number'] ?? ($bcCfg['starting_number'] ?? 1000)) ?>;

        function refreshBarcodePreview() {
            if (!svgBox || !window.MyslipBarcodeEncoder) return;
            if (prefixRow && usePrefixInp) {
                prefixRow.classList.toggle('d-none', !usePrefixInp.checked);
            }
            const startNum = Math.max(1, parseInt(startInp?.value || '1000', 10) || 1000);
            const useNum = (!seqInitialized || (resetSeqInp && resetSeqInp.checked)) ? startNum : currentNextSeq;
            const pfx = (usePrefixInp && usePrefixInp.checked) ? String(prefixInp?.value || '').trim() : '';
            const sym = symSel ? symSel.value : 'CODE128';
            const rawVal = pfx + String(useNum);
            const check = window.MyslipBarcodeEncoder.validate(rawVal, sym);

            if (check.valid) {
                if (textPreview) textPreview.textContent = check.normalized;
                if (errPreview) { errPreview.classList.add('d-none'); errPreview.textContent = ''; }
                svgBox.innerHTML = window.MyslipBarcodeEncoder.renderSvg(check.normalized, sym, { barColor: '#000000' });
            } else {
                if (textPreview) textPreview.textContent = rawVal;
                if (errPreview) { errPreview.textContent = check.error; errPreview.classList.remove('d-none'); }
                svgBox.innerHTML = window.MyslipBarcodeEncoder.renderSvg(rawVal, sym, { barColor: '#000000' });
            }
        }

        [startInp, usePrefixInp, prefixInp, symSel, resetSeqInp].forEach(el => {
            if (!el) return;
            el.addEventListener('input', refreshBarcodePreview);
            el.addEventListener('change', refreshBarcodePreview);
        });
        modalEl.addEventListener('shown.bs.modal', refreshBarcodePreview);
        refreshBarcodePreview();

        // Save Numbering Config
        numForm?.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (numAlert) { numAlert.classList.add('d-none'); numAlert.textContent = ''; }
            const btn = document.getElementById('btnSaveBcNumbering');
            const orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
            try {
                const fd = new FormData(numForm);
                fd.set('enable_barcode', toggleEl.checked ? '1' : '0');
                const resp = await fetch('<?= url('/settings/barcode/config') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    if (numAlert) { numAlert.textContent = res.message || 'Failed to save configuration.'; numAlert.classList.remove('d-none'); }
                    return;
                }
                if (res.data && res.data.config) {
                    currentNextSeq = parseInt(res.data.config.next_number || currentNextSeq, 10);
                    if (nextSeqEl) nextSeqEl.textContent = String(currentNextSeq);
                    if (resetSeqInp) resetSeqInp.checked = false;
                }
                refreshBarcodePreview();
                if (typeof showToast === 'function') showToast(res.message || 'Barcode configuration saved.', 'success');
            } catch (err) {
                if (numAlert) { numAlert.textContent = 'Network error. Please try again.'; numAlert.classList.remove('d-none'); }
            } finally {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });

        // Printer Settings Helpers (Total Roll Width, Presets, Electron Printer Detection)
        function updateRollWidthSummary() {
            const w = parseFloat(document.getElementById('bpLabelWidth')?.value || '0') || 0;
            const cols = Math.max(1, parseInt(document.getElementById('bpLabelsPerRow')?.value || '1', 10) || 1);
            const hg = parseFloat(document.getElementById('bpHGap')?.value || '0') || 0;
            const lm = parseFloat(document.getElementById('bpLeftMargin')?.value || '0') || 0;
            const totalW = lm + (cols * w) + (Math.max(0, cols - 1) * hg);
            const out = document.getElementById('bpCalcRowWidth');
            if (out) out.textContent = totalW.toFixed(2);
        }
        ['bpLabelWidth', 'bpLabelsPerRow', 'bpHGap', 'bpLeftMargin'].forEach(id => {
            document.getElementById(id)?.addEventListener('input', updateRollWidthSummary);
        });
        updateRollWidthSummary();

        modalEl.querySelectorAll('.bp-preset-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('bpLabelWidth').value = this.dataset.w;
                document.getElementById('bpLabelHeight').value = this.dataset.h;
                document.getElementById('bpLabelsPerRow').value = this.dataset.cols;
                updateRollWidthSummary();
            });
        });

        async function detectLocalPrinters() {
            const listEl = document.getElementById('bpPrinterList');
            const hintEl = document.getElementById('bpPrinterHint');
            if (window.myslipDesktop && typeof window.myslipDesktop.getPrinters === 'function') {
                try {
                    const printers = await window.myslipDesktop.getPrinters();
                    if (Array.isArray(printers) && listEl) {
                        listEl.innerHTML = printers.map(p => `<option value="${String(p.name || '').replace(/"/g, '&quot;')}"></option>`).join('');
                        if (hintEl) hintEl.textContent = `Detected ${printers.length} local Windows printer(s).`;
                    }
                } catch (e) {}
            }
        }
        document.getElementById('btnDetectPrinters')?.addEventListener('click', detectLocalPrinters);
        detectLocalPrinters();

        printerForm?.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (printerAlert) { printerAlert.classList.add('d-none'); printerAlert.textContent = ''; }
            const btn = document.getElementById('btnSaveBcPrinter');
            const orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
            try {
                const fd = new FormData(printerForm);
                const resp = await fetch('<?= url('/settings/barcode/printer-config') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    if (printerAlert) { printerAlert.textContent = res.message || 'Failed to save printer configuration.'; printerAlert.classList.remove('d-none'); }
                    return;
                }
                if (res.data && res.data.active_printer) {
                    document.getElementById('bpId').value = String(res.data.active_printer.id || 0);
                }
                if (typeof showToast === 'function') showToast(res.message || 'Printer configuration saved.', 'success');
            } catch (err) {
                if (printerAlert) { printerAlert.textContent = 'Network error. Please try again.'; printerAlert.classList.remove('d-none'); }
            } finally {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });

        document.getElementById('btnResetPrinterConfig')?.addEventListener('click', async function() {
            if (!confirm('Reset barcode printer configuration to default values?')) return;
            try {
                const fd = new FormData();
                fd.append('_token', printerForm.querySelector('input[name="_token"]')?.value || '');
                const resp = await fetch('<?= url('/settings/barcode/printer-config/reset') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (res && res.success && res.data && res.data.active_printer) {
                    const p = res.data.active_printer;
                    document.getElementById('bpId').value = p.id || 0;
                    document.getElementById('bpName').value = p.name || 'Default Barcode Printer';
                    document.getElementById('bpEnabled').checked = !!p.enabled;
                    document.getElementById('bpPrinterName').value = p.printer_name || '';
                    document.getElementById('bpStyle').value = p.printing_style || 'browser';
                    document.getElementById('bpPaperType').value = p.paper_type || 'continuous_roll';
                    document.getElementById('bpLabelsPerRow').value = p.labels_per_row || 2;
                    document.getElementById('bpRowsPerPage').value = p.rows_per_page || 1;
                    document.getElementById('bpTopMargin').value = p.top_margin_mm || 0;
                    document.getElementById('bpLeftMargin').value = p.left_margin_mm || 0;
                    document.getElementById('bpLabelWidth').value = p.label_width_mm || 38;
                    document.getElementById('bpLabelHeight').value = p.label_height_mm || 25;
                    document.getElementById('bpHGap').value = p.horizontal_gap_mm || 2;
                    document.getElementById('bpVGap').value = p.vertical_gap_mm || 2;
                    updateRollWidthSummary();
                    if (typeof showToast === 'function') showToast('Printer configuration reset to defaults.', 'success');
                }
            } catch (e) {}
        });
    })();
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Voucher Number Prefix Configuration Modal
    (function() {
        const toggleEl = document.getElementById('globalSetting_voucher_number_prefix_enabled');
        const modalEl = document.getElementById('voucherPrefixModal');
        const formEl = document.getElementById('voucherPrefixConfigForm');
        const alertEl = document.getElementById('voucherPrefixAlert');
        const saveBtn = document.getElementById('btnSaveVoucherPrefix');

        if (!toggleEl || !modalEl || !formEl) return;

        let savedEnabledState = <?= $prefixFeatureEnabled ? 'true' : 'false' ?>;
        let openedViaToggle = false;
        let savedSuccessfully = false;

        function formatPreview(seq, prefix, digits) {
            const cleanPrefix = String(prefix || '').trim();
            const pad = Math.max(1, Math.min(10, parseInt(digits, 10) || 1));
            const numStr = String(Math.max(1, parseInt(seq, 10) || 1));
            return cleanPrefix + numStr.padStart(pad, '0');
        }

        function updateRowPreview(row) {
            const prefixInput = row.querySelector('.vp-prefix-input');
            const digitsInput = row.querySelector('.vp-digits-input');
            const badge = row.querySelector('.vp-preview-badge');
            if (!prefixInput || !digitsInput || !badge) return;
            const seq = parseInt(row.dataset.nextSeq || '1', 10) || 1;
            badge.textContent = formatPreview(seq, prefixInput.value, digitsInput.value);
        }

        modalEl.querySelectorAll('.voucher-prefix-row').forEach(function(row) {
            const prefixInput = row.querySelector('.vp-prefix-input');
            const digitsInput = row.querySelector('.vp-digits-input');
            if (prefixInput) prefixInput.addEventListener('input', function() { updateRowPreview(row); });
            if (digitsInput) {
                digitsInput.addEventListener('input', function() { updateRowPreview(row); });
                digitsInput.addEventListener('change', function() { updateRowPreview(row); });
            }
            updateRowPreview(row);
        });

        toggleEl.addEventListener('change', function() {
            if (this.checked) {
                openedViaToggle = true;
                savedSuccessfully = false;
                if (window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }
        });

        document.getElementById('btnConfigure_voucher_number_prefix_enabled')?.addEventListener('click', function() {
            openedViaToggle = false;
            savedSuccessfully = false;
        });

        modalEl.addEventListener('shown.bs.modal', function() {
            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }
            const firstInput = modalEl.querySelector('.vp-prefix-input');
            if (firstInput) firstInput.focus();
        });

        modalEl.addEventListener('hidden.bs.modal', function() {
            if (openedViaToggle && !savedSuccessfully && !savedEnabledState) {
                toggleEl.checked = false;
            }
            openedViaToggle = false;
            savedSuccessfully = false;
        });

        formEl.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (formEl.dataset.submitting === '1') return;

            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }

            const rows = modalEl.querySelectorAll('.voucher-prefix-row');
            for (let i = 0; i < rows.length; i++) {
                const label = rows[i].cells[0]?.textContent?.trim() || 'Voucher';
                const prefixInput = rows[i].querySelector('.vp-prefix-input');
                const digitsInput = rows[i].querySelector('.vp-digits-input');
                const prefixVal = String(prefixInput?.value || '').trim();
                const digitsVal = parseInt(digitsInput?.value || '0', 10);

                if (prefixVal.length > 20) {
                    alertEl.textContent = label + ' prefix cannot exceed 20 characters.';
                    alertEl.classList.remove('d-none');
                    prefixInput?.focus();
                    return;
                }
                if (prefixVal !== '' && !/^[A-Za-z0-9\-_\/.\s]+$/.test(prefixVal)) {
                    alertEl.textContent = label + ' prefix may only contain letters, numbers, spaces, and - / _ . separators.';
                    alertEl.classList.remove('d-none');
                    prefixInput?.focus();
                    return;
                }
                if (!Number.isInteger(digitsVal) || digitsVal < 1 || digitsVal > 10) {
                    alertEl.textContent = label + ' Number of Digits must be between 1 and 10.';
                    alertEl.classList.remove('d-none');
                    digitsInput?.focus();
                    return;
                }
                if (prefixInput) prefixInput.value = prefixVal;
            }

            formEl.dataset.submitting = '1';
            const origHtml = saveBtn.innerHTML;
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            try {
                const formData = new FormData(formEl);
                formData.append('enabled', '1');

                const response = await fetch('<?= url('/settings/global/voucher-prefix') ?>', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const res = await response.json();
                if (!response.ok || !res.success) {
                    alertEl.textContent = (res && res.message) ? res.message : 'Failed to save Voucher Number Configuration.';
                    alertEl.classList.remove('d-none');
                    return;
                }

                savedSuccessfully = true;
                savedEnabledState = true;
                toggleEl.checked = true;

                const instance = window.bootstrap?.Modal?.getInstance(modalEl);
                if (instance) instance.hide();

                if (typeof showToast === 'function') {
                    showToast(res.message || 'Voucher Number Prefix configuration saved successfully.', 'success');
                }
            } catch (err) {
                alertEl.textContent = 'Network or server error occurred. Please try again.';
                alertEl.classList.remove('d-none');
            } finally {
                formEl.dataset.submitting = '';
                saveBtn.disabled = false;
                saveBtn.innerHTML = origHtml;
            }
        });
    })();

    // 2. Set Sale Price in Purchase Configuration Modal (1. Popup | 2. Item Grid)
    (function() {
        const toggleEl = document.getElementById('globalSetting_purchase_set_sale_price');
        const hiddenModeEl = document.getElementById('globalSetting_purchase_set_sale_price_mode');
        const modalEl = document.getElementById('salePricePurchaseModal');
        const formEl = document.getElementById('salePriceConfigForm');
        const alertEl = document.getElementById('salePriceConfigAlert');
        const saveBtn = document.getElementById('btnSaveSalePriceConfig');

        if (!toggleEl || !modalEl || !formEl) return;

        let savedEnabledState = <?= $salePriceFeatureEnabled ? 'true' : 'false' ?>;
        let savedMode = <?= json_encode($salePriceMode) ?>;
        let openedViaToggle = false;
        let savedSuccessfully = false;

        function highlightSelectedOption() {
            modalEl.querySelectorAll('.sale-price-mode-option').forEach(function(lbl) {
                const radio = lbl.querySelector('input[type="radio"]');
                const checked = !!(radio && radio.checked);
                lbl.classList.toggle('border-primary', checked);
                lbl.classList.toggle('bg-primary-subtle', checked);
            });
        }

        function syncRadiosFromSaved() {
            const targetVal = (hiddenModeEl && hiddenModeEl.value === 'grid') ? 'grid' : 'popup';
            const radio = modalEl.querySelector(`input[name="display_mode"][value="${targetVal}"]`);
            if (radio) radio.checked = true;
            highlightSelectedOption();
        }

        modalEl.querySelectorAll('input[name="display_mode"]').forEach(function(radio) {
            radio.addEventListener('change', highlightSelectedOption);
        });
        highlightSelectedOption();

        toggleEl.addEventListener('change', function() {
            if (this.checked) {
                openedViaToggle = true;
                savedSuccessfully = false;
                syncRadiosFromSaved();
                if (window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }
        });

        document.getElementById('btnConfigure_purchase_set_sale_price')?.addEventListener('click', function() {
            openedViaToggle = false;
            savedSuccessfully = false;
            syncRadiosFromSaved();
        });

        modalEl.addEventListener('shown.bs.modal', function() {
            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }
            highlightSelectedOption();
        });

        modalEl.addEventListener('hidden.bs.modal', function() {
            if (openedViaToggle && !savedSuccessfully && !savedEnabledState) {
                toggleEl.checked = false;
            }
            if (!savedSuccessfully && hiddenModeEl) {
                hiddenModeEl.value = savedMode;
            }
            openedViaToggle = false;
            savedSuccessfully = false;
        });

        formEl.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (formEl.dataset.submitting === '1') return;

            if (alertEl) {
                alertEl.classList.add('d-none');
                alertEl.textContent = '';
            }

            const selectedRadio = formEl.querySelector('input[name="display_mode"]:checked');
            const selectedMode = selectedRadio && selectedRadio.value === 'grid' ? 'grid' : 'popup';

            formEl.dataset.submitting = '1';
            const origHtml = saveBtn.innerHTML;
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            try {
                const formData = new FormData(formEl);
                formData.set('display_mode', selectedMode);
                formData.set('enabled', (openedViaToggle || toggleEl.checked) ? '1' : '0');

                const response = await fetch('<?= url('/settings/global/sale-price-config') ?>', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const res = await response.json();
                if (!response.ok || !res.success) {
                    alertEl.textContent = (res && res.message) ? res.message : 'Failed to save configuration.';
                    alertEl.classList.remove('d-none');
                    return;
                }

                savedSuccessfully = true;
                savedMode = (res.data && res.data.mode === 'grid') ? 'grid' : 'popup';
                savedEnabledState = !!(res.data && res.data.enabled);
                toggleEl.checked = savedEnabledState;
                if (hiddenModeEl) hiddenModeEl.value = savedMode;

                const instance = window.bootstrap?.Modal?.getInstance(modalEl);
                if (instance) instance.hide();

                if (typeof showToast === 'function') {
                    showToast(res.message || 'Set Sale Price configuration saved.', 'success');
                }
            } catch (err) {
                alertEl.textContent = 'Network or server error occurred. Please try again.';
                alertEl.classList.remove('d-none');
            } finally {
                formEl.dataset.submitting = '';
                saveBtn.disabled = false;
                saveBtn.innerHTML = origHtml;
            }
        });
    })();

    // Item Picture Against Barcode — Storage Configuration Modal
    (function() {
        const toggleEl = document.getElementById('globalSetting_enable_item_picture_against_barcode');
        const modalEl = document.getElementById('itemPictureStorageModal');
        const formEl = document.getElementById('itemPictureStorageForm');
        const alertEl = document.getElementById('itemPicConfigAlert');
        const saveBtn = document.getElementById('btnSaveItemPicConfig');
        const pickFolderBtn = document.getElementById('btnPickCloudPicFolder');
        const folderStatusEl = document.getElementById('cloudPicFolderStatus');
        const folderLabelInput = document.getElementById('itemPicCloudFolderLabel');
        if (!toggleEl || !modalEl || !formEl) return;

        let savedEnabled = <?= $itemPicEnabled ? 'true' : 'false' ?>;
        let openedViaToggle = false;
        let savedOk = false;

        function highlightPicMode() {
            modalEl.querySelectorAll('.item-pic-mode-opt').forEach(function(lbl) {
                const r = lbl.querySelector('input[type="radio"]');
                const chk = !!(r && r.checked);
                lbl.classList.toggle('border-primary', chk);
                lbl.classList.toggle('bg-primary-subtle', chk);
            });
        }
        modalEl.querySelectorAll('input[name="cloud_storage_mode"]').forEach(r => r.addEventListener('change', highlightPicMode));
        highlightPicMode();

        toggleEl.addEventListener('change', function() {
            if (this.checked) {
                openedViaToggle = true;
                savedOk = false;
                if (window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }
        });

        document.getElementById('btnConfigure_enable_item_picture_against_barcode')?.addEventListener('click', function() {
            openedViaToggle = false;
            savedOk = false;
        });

        modalEl.addEventListener('shown.bs.modal', async function() {
            if (alertEl) { alertEl.classList.add('d-none'); alertEl.textContent = ''; }
            highlightPicMode();
            if (window.MyslipBarcodePictureStorage && folderStatusEl) {
                try {
                    const info = await window.MyslipBarcodePictureStorage.getFolderHandleStatus();
                    if (info && info.hasHandle) {
                        folderStatusEl.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>${info.folderName}</span> (${info.permission})`;
                        if (folderLabelInput) folderLabelInput.value = info.folderName;
                    }
                } catch (_) {}
            }
        });

        modalEl.addEventListener('hidden.bs.modal', function() {
            if (openedViaToggle && !savedOk && !savedEnabled) {
                toggleEl.checked = false;
            }
            openedViaToggle = false;
            savedOk = false;
        });

        if (pickFolderBtn) {
            pickFolderBtn.addEventListener('click', async function() {
                if (alertEl) { alertEl.classList.add('d-none'); alertEl.textContent = ''; }
                if (!window.MyslipBarcodePictureStorage) {
                    if (alertEl) { alertEl.textContent = 'Local storage helper not loaded. Please refresh the page.'; alertEl.classList.remove('d-none'); }
                    return;
                }
                try {
                    const res = await window.MyslipBarcodePictureStorage.pickLocalFolder();
                    const fsaRadio = document.getElementById('cloudPicModeFsa');
                    if (fsaRadio) fsaRadio.checked = true;
                    highlightPicMode();
                    if (folderLabelInput) folderLabelInput.value = res.folderName || '';
                    if (folderStatusEl) {
                        folderStatusEl.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>${res.folderName}</span> (Read/Write Granted)`;
                    }
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    if (alertEl) {
                        alertEl.textContent = (err && err.message) ? err.message : 'Unable to select local folder in this browser. Use OPFS mode instead.';
                        alertEl.classList.remove('d-none');
                    }
                }
            });
        }

        formEl.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (formEl.dataset.submitting === '1') return;
            if (alertEl) { alertEl.classList.add('d-none'); alertEl.textContent = ''; }

            formEl.dataset.submitting = '1';
            const origHtml = saveBtn.innerHTML;
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

            try {
                const fd = new FormData(formEl);
                fd.set('enabled', (openedViaToggle || toggleEl.checked) ? '1' : '0');
                const resp = await fetch('<?= url('/settings/global/item-picture-storage') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    alertEl.textContent = (res && res.message) ? res.message : 'Failed to save storage configuration.';
                    alertEl.classList.remove('d-none');
                    return;
                }
                savedOk = true;
                savedEnabled = !!(res.data && res.data.enabled);
                toggleEl.checked = savedEnabled;
                window.bootstrap?.Modal?.getInstance(modalEl)?.hide();
                if (typeof showToast === 'function') {
                    showToast(res.message || 'Item Picture Storage Configuration saved.', 'success');
                }
            } catch (err) {
                alertEl.textContent = 'Network or server error occurred. Please try again.';
                alertEl.classList.remove('d-none');
            } finally {
                formEl.dataset.submitting = '';
                saveBtn.disabled = false;
                saveBtn.innerHTML = origHtml;
            }
        });
    })();
});
</script>
<script src="<?= asset('js/barcode-picture-storage.js') ?>"></script>
