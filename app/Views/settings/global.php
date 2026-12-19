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
                            ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center py-3 px-4 gap-2">
                                    <label class="form-check-label d-flex align-items-center gap-3 mb-0 flex-grow-1" for="<?= e($inputId) ?>" style="cursor: pointer;">
                                        <span class="fw-bold text-muted" style="min-width: 24px;"><?= $serial++ ?>.</span>
                                        <span class="fw-semibold text-dark"><?= e($item['label']) ?></span>
                                    </label>
                                    <div class="d-flex align-items-center gap-3 flex-shrink-0">
                                        <?php if ($configModalId): ?>
                                            <button type="button"
                                                    id="btnConfigure_<?= e($key) ?>"
                                                    class="btn btn-sm btn-outline-primary fw-semibold px-3"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#<?= e($configModalId) ?>">
                                                <i class="bi bi-gear me-1"></i> Configure
                                            </button>
                                        <?php endif; ?>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input"
                                                   type="checkbox"
                                                   role="switch"
                                                   style="width: 2.75rem; height: 1.4rem; cursor: pointer;"
                                                   id="<?= e($inputId) ?>"
                                                   name="<?= e($key) ?>"
                                                   value="1"
                                                   <?= $isChecked ? 'checked' : '' ?>>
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
});
</script>
