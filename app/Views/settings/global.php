<?php
$sections = $settingsSchema ?? \App\Services\GlobalSettingsService::getSchema();
$currentSettings = $globalSettings ?? [];
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0">
        <i class="bi bi-sliders2 text-primary me-2"></i> Global Settings
    </h4>
</div>

<form id="globalSettingsForm" action="<?= url('/settings/global/update') ?>" method="POST">
    <?= csrf_field() ?>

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
                            ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center py-3 px-4">
                                    <label class="form-check-label d-flex align-items-center gap-3 mb-0 flex-grow-1" for="<?= e($inputId) ?>" style="cursor: pointer;">
                                        <span class="fw-bold text-muted" style="min-width: 24px;"><?= $serial++ ?>.</span>
                                        <span class="fw-semibold text-dark"><?= e($item['label']) ?></span>
                                    </label>
                                    <div class="form-check form-switch mb-0 flex-shrink-0">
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
