<?php
$tplList = $templates ?? [];
$curTpl = $activeTemplate ?? [];
$tplData = $curTpl['template'] ?? \App\Services\BarcodeService::getBuiltInDefaultTemplate();
$fields = $fieldLibrary ?? \App\Services\BarcodeService::getDynamicFieldLibrary();
$presets = $labelPresets ?? \App\Services\BarcodeService::LABEL_PRESETS;
$sample = $sampleData ?? [];
$sampleList = $sampleItems ?? [];
$printer = $printerConfig ?? \App\Services\BarcodeService::DEFAULT_PRINTER_CONFIG;
$bcCfg = $barcodeConfig ?? \App\Services\BarcodeService::DEFAULT_CONFIG;
$company = $companyData ?? [];
?>

<style>
.bcd-workspace { display: flex; flex-direction: column; gap: 12px; }
.bcd-toolbar { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 12px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.bcd-canvas-stage { background: #e2e8f0; border: 1px solid #cbd5e1; border-radius: 10px; padding: 24px; min-height: 360px; overflow: auto; display: flex; align-items: center; justify-content: center; position: relative; }
.bcd-ruler-wrap { position: relative; padding-top: 22px; padding-left: 24px; display: inline-block; }
.bcd-ruler-h { position: absolute; top: 0; left: 24px; height: 20px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 9px; color: #475569; overflow: hidden; user-select: none; }
.bcd-ruler-v { position: absolute; top: 22px; left: 0; width: 22px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 9px; color: #475569; overflow: hidden; user-select: none; }
.bcd-canvas { position: relative; background: #ffffff; box-shadow: 0 8px 24px rgba(15,23,42,0.18); border: 1px solid #94a3b8; overflow: hidden; user-select: none; }
.bcd-canvas.show-grid {
    background-image: linear-gradient(to right, rgba(148,163,184,0.28) 1px, transparent 1px),
                      linear-gradient(to bottom, rgba(148,163,184,0.28) 1px, transparent 1px);
}
.bcd-el { position: absolute; cursor: move; box-sizing: border-box; overflow: hidden; border: 1px dashed rgba(59,130,246,0.35); }
.bcd-el:hover { border-color: #2563eb; }
.bcd-el.selected { border: 1.5px solid #2563eb !important; outline: 1px solid rgba(37,99,235,0.25); }
.bcd-el.el-hidden { opacity: 0.35; }
.bcd-resize-handle {
    position: absolute; width: 9px; height: 9px; right: -1px; bottom: -1px;
    background: #2563eb; border: 1px solid #ffffff; cursor: nwse-resize; display: none; z-index: 20;
}
.bcd-el.selected .bcd-resize-handle { display: block; }
.bcd-guide-v { position: absolute; top: 0; bottom: 0; width: 1px; background: #ef4444; pointer-events: none; z-index: 999; display: none; }
.bcd-guide-h { position: absolute; left: 0; right: 0; height: 1px; background: #ef4444; pointer-events: none; z-index: 999; display: none; }
.bcd-props-card { max-height: 620px; overflow-y: auto; }
.bcd-preview-box { background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 10px; padding: 16px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; }
.bcd-preview-sticker { position: relative; background: #ffffff; box-shadow: 0 4px 14px rgba(15,23,42,0.15); border: 1px solid #94a3b8; overflow: hidden; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-0 text-dark">
            <i class="bi bi-bounding-box text-primary me-2"></i> Visual Barcode Label Designer
        </h4>
        <div class="small text-muted">Millimetre-accurate drag-and-drop sticker designer with live database fields &amp; vector barcodes</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/settings/global') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Global Settings
        </a>
        <a href="<?= url('/barcode/print-test?template_id=' . (int)($curTpl['id'] ?? 0)) ?>" id="btnPreviewPrintTop" target="_blank" class="btn btn-sm btn-outline-dark fw-semibold">
            <i class="bi bi-printer me-1"></i> Preview Print
        </a>
    </div>
</div>

<div class="bcd-workspace">
    <!-- Top Template & Action Bar -->
    <div class="bcd-toolbar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <label class="small fw-semibold text-muted mb-0">Template:</label>
            <select id="bcdTemplateSelect" class="form-select form-select-sm" style="width: 210px;">
                <?php foreach ($tplList as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === (int)($curTpl['id'] ?? 0) ? 'selected' : '' ?>>
                        <?= e($t['name']) ?><?= !empty($t['is_default']) ? ' ★' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" id="bcdTemplateName" class="form-control form-control-sm fw-semibold" style="width: 190px;" value="<?= e($curTpl['name'] ?? 'Default Retail Barcode') ?>" placeholder="Template name">
            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnBcdSave"><i class="bi bi-save me-1"></i> Save</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnBcdSaveAs">Save As</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdNew" title="Create New Template"><i class="bi bi-file-earmark-plus"></i> New</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdDuplicate" title="Duplicate Template"><i class="bi bi-files"></i></button>
            <button type="button" class="btn btn-sm btn-outline-success" id="btnBcdSetDefault" title="Set as Company Default"><i class="bi bi-star"></i> Default</button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnBcdDeleteTpl" title="Delete Template"><i class="bi bi-trash"></i></button>
        </div>
    </div>

    <!-- Canvas Controls & Add Control Bar -->
    <div class="bcd-toolbar justify-content-between">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <!-- Add Control Dropdown -->
            <div class="dropdown">
                <button class="btn btn-sm btn-success fw-bold dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-plus-circle me-1"></i> Add Control
                </button>
                <div class="dropdown-menu p-2 shadow-lg" style="min-width: 270px; max-height: 380px; overflow-y: auto;">
                    <h6 class="dropdown-header px-2 py-1 text-primary fw-bold">Core Controls</h6>
                    <button type="button" class="dropdown-item small rounded bcd-add-ctrl" data-type="barcode"><i class="bi bi-upc me-2 text-dark"></i> Barcode Image + Number</button>
                    <button type="button" class="dropdown-item small rounded bcd-add-ctrl" data-type="static_text"><i class="bi bi-fonts me-2 text-secondary"></i> Static Custom Text</button>
                    <button type="button" class="dropdown-item small rounded bcd-add-ctrl" data-type="image"><i class="bi bi-image me-2 text-info"></i> Company Logo Image</button>
                    <div class="dropdown-divider"></div>
                    <?php foreach ($fields as $groupName => $groupFields): ?>
                        <h6 class="dropdown-header px-2 py-1 text-uppercase" style="font-size: 0.7rem;"><?= e($groupName) ?></h6>
                        <?php foreach ($groupFields as $f):
                            if (!empty($f['is_image'])) continue;
                        ?>
                            <button type="button" class="dropdown-item small rounded bcd-add-ctrl" data-type="dynamic_field" data-field="<?= e($f['key']) ?>">
                                <i class="bi bi-database me-2 text-primary"></i> <?= e($f['label']) ?> <span class="text-muted float-end" style="font-size:0.7rem;">{<?= e($f['key']) ?>}</span>
                            </button>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="vr"></div>

            <!-- Size Presets & Physical Dimensions -->
            <select id="bcdPresetSelect" class="form-select form-select-sm" style="width: 155px;" title="Sticker Size Preset">
                <option value="">Size Preset...</option>
                <?php foreach ($presets as $p): ?>
                    <option value="<?= $p['width_mm'] ?>x<?= $p['height_mm'] ?>"><?= e($p['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="input-group input-group-sm" style="width: 112px;">
                <span class="input-group-text">W</span>
                <input type="number" id="bcdLabelW" class="form-control text-end" step="0.5" min="10" max="300" value="<?= e((string)$tplData['label_width_mm']) ?>">
                <span class="input-group-text">mm</span>
            </div>
            <div class="input-group input-group-sm" style="width: 112px;">
                <span class="input-group-text">H</span>
                <input type="number" id="bcdLabelH" class="form-control text-end" step="0.5" min="10" max="300" value="<?= e((string)$tplData['label_height_mm']) ?>">
                <span class="input-group-text">mm</span>
            </div>
        </div>

        <!-- Edit / Align / Layer / Zoom / History Controls -->
        <div class="d-flex align-items-center gap-1 flex-wrap">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdUndo" title="Undo (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdRedo" title="Redo (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
            <div class="vr mx-1"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdAlignLeft" title="Align Left"><i class="bi bi-align-start"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdAlignCenter" title="Center Horizontally"><i class="bi bi-align-center"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdAlignRight" title="Align Right"><i class="bi bi-align-end"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdForward" title="Bring Forward"><i class="bi bi-front"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdBackward" title="Send Backward"><i class="bi bi-back"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdDupEl" title="Duplicate Element"><i class="bi bi-copy"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnBcdDelEl" title="Delete Selected Element"><i class="bi bi-trash"></i></button>
            <div class="vr mx-1"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdZoomOut" title="Zoom Out"><i class="bi bi-zoom-out"></i></button>
            <span class="badge bg-light text-dark border px-2 py-1" id="bcdZoomLabel">200%</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdZoomIn" title="Zoom In"><i class="bi bi-zoom-in"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnBcdToggleGrid" title="Toggle Grid"><i class="bi bi-grid-3x3"></i></button>
            <button type="button" class="btn btn-sm btn-outline-warning text-dark" id="btnBcdResetDefault" title="Reset Canvas to Default Retail Layout"><i class="bi bi-arrow-repeat"></i> Reset</button>
        </div>
    </div>

    <!-- Main Split: Left Design Canvas + Right Properties Panel -->
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="bcd-canvas-stage" id="bcdCanvasStage">
                <div class="bcd-ruler-wrap">
                    <div class="bcd-ruler-h" id="bcdRulerH"></div>
                    <div class="bcd-ruler-v" id="bcdRulerV"></div>
                    <div class="bcd-canvas show-grid" id="bcdCanvas">
                        <div class="bcd-guide-v" id="bcdGuideV"></div>
                        <div class="bcd-guide-h" id="bcdGuideH"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Properties Panel -->
        <div class="col-lg-4">
            <div class="card-custom bcd-props-card">
                <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold small text-uppercase text-primary"><i class="bi bi-sliders me-1"></i> Element Properties</span>
                    <span class="badge bg-light text-muted border small" id="bcdSelectedTypeBadge">None</span>
                </div>
                <div class="card-body p-3">
                    <div id="bcdNoSelection" class="text-center text-muted small py-4">
                        <i class="bi bi-cursor fs-3 d-block mb-2"></i>
                        Click any element on the sticker canvas to edit its properties, or click <strong>Add Control</strong> to add fields.
                        <hr>
                        <div class="text-start">
                            <label class="form-label fw-semibold small">Sticker Background &amp; Border</label>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small text-muted">Background</label>
                                    <input type="color" id="bcdCanvasBg" class="form-control form-control-sm form-control-color w-100" value="<?= e($tplData['background_color'] ?? '#ffffff') ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-muted">Grid Snap (mm)</label>
                                    <select id="bcdGridStep" class="form-select form-select-sm">
                                        <option value="0.5">0.5 mm</option>
                                        <option value="1" selected>1.0 mm</option>
                                        <option value="2">2.0 mm</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <div class="form-check form-switch mt-1">
                                        <input class="form-check-input" type="checkbox" id="bcdCanvasBorder" <?= !empty($tplData['border_enabled']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="bcdCanvasBorder">Print Outer Sticker Border</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="bcdPropsForm" class="d-none">
                        <!-- General Properties -->
                        <div class="fw-bold small text-uppercase text-muted mb-2">General</div>
                        <div class="row g-2 mb-2">
                            <div class="col-12" id="propFieldRow">
                                <label class="form-label small fw-semibold mb-1">Database Field</label>
                                <select id="propField" class="form-select form-select-sm">
                                    <?php foreach ($fields as $gName => $gFields): ?>
                                        <optgroup label="<?= e($gName) ?>">
                                            <?php foreach ($gFields as $f): ?>
                                                <option value="<?= e($f['key']) ?>"><?= e($f['label']) ?> (<?= e($f['key']) ?>)</option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 d-none" id="propStaticTextRow">
                                <label class="form-label small fw-semibold mb-1">Static Text</label>
                                <input type="text" id="propStaticText" class="form-control form-control-sm" placeholder="e.g. MRP / Made in India">
                            </div>
                            <div class="col-12" id="propCaptionRow">
                                <label class="form-label small fw-semibold mb-1">Caption / Prefix Label</label>
                                <input type="text" id="propCaption" class="form-control form-control-sm" placeholder="e.g. Price: ">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Top (mm)</label>
                                <input type="number" id="propTop" class="form-control form-control-sm text-end" step="0.2">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Left (mm)</label>
                                <input type="number" id="propLeft" class="form-control form-control-sm text-end" step="0.2">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Width (mm)</label>
                                <input type="number" id="propWidth" class="form-control form-control-sm text-end" step="0.2" min="2">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Height (mm)</label>
                                <input type="number" id="propHeight" class="form-control form-control-sm text-end" step="0.2" min="2">
                            </div>
                        </div>

                        <!-- Barcode Properties -->
                        <div id="propBarcodeSection" class="d-none border-top pt-2 mt-2">
                            <div class="fw-bold small text-uppercase text-muted mb-2">Barcode Properties</div>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small mb-1">Symbology</label>
                                    <select id="propSymbology" class="form-select form-select-sm">
                                        <option value="CODE128">Code 128</option>
                                        <option value="CODE39">Code 39</option>
                                        <option value="EAN13">EAN-13</option>
                                        <option value="EAN8">EAN-8</option>
                                        <option value="UPCA">UPC-A</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Rotation</label>
                                    <select id="propRotation" class="form-select form-select-sm">
                                        <option value="0">0°</option>
                                        <option value="90">90°</option>
                                        <option value="180">180°</option>
                                        <option value="270">270°</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Caption Size (pt)</label>
                                    <input type="number" id="propCaptionSize" class="form-control form-control-sm text-end" step="0.5" min="4" max="36">
                                </div>
                                <div class="col-6 d-flex align-items-end">
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" id="propShowText">
                                        <label class="form-check-label small" for="propShowText">Show Number</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Text / Barcode Caption Typography Properties -->
                        <div id="propTextSection" class="border-top pt-2 mt-2">
                            <div class="fw-bold small text-uppercase text-muted mb-2" id="propTextSectionTitle">Typography</div>
                            <div class="row g-2 mb-2">
                                <div class="col-7" id="propFontFamilyWrap">
                                    <label class="form-label small mb-1">Font Name</label>
                                    <select id="propFontFamily" class="form-select form-select-sm">
                                        <option value="Arial">Arial</option>
                                        <option value="Helvetica">Helvetica</option>
                                        <option value="Segoe UI">Segoe UI</option>
                                        <option value="Verdana">Verdana</option>
                                        <option value="Tahoma">Tahoma</option>
                                        <option value="Trebuchet MS">Trebuchet MS</option>
                                        <option value="Courier New">Courier New</option>
                                        <option value="Georgia">Georgia</option>
                                        <option value="Times New Roman">Times New Roman</option>
                                    </select>
                                </div>
                                <div class="col-5" id="propFontSizeWrap">
                                    <label class="form-label small mb-1">Size (pt)</label>
                                    <input type="number" id="propFontSize" class="form-control form-control-sm text-end" step="0.5" min="4" max="48">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Alignment</label>
                                    <select id="propAlign" class="form-select form-select-sm">
                                        <option value="left">Left</option>
                                        <option value="center">Center</option>
                                        <option value="right">Right</option>
                                    </select>
                                </div>
                                <div class="col-6" id="propOrientWrap">
                                    <label class="form-label small mb-1">Orientation</label>
                                    <select id="propOrientation" class="form-select form-select-sm">
                                        <option value="horizontal">Horizontal</option>
                                        <option value="vertical">Vertical</option>
                                    </select>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2 mt-1">
                                    <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propBold"><label class="form-check-label" for="propBold"><strong>B</strong></label></div>
                                    <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propItalic"><label class="form-check-label" for="propItalic"><em>I</em></label></div>
                                    <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propUnderline"><label class="form-check-label" for="propUnderline"><u>U</u></label></div>
                                    <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propStrikeout"><label class="form-check-label" for="propStrikeout"><s>S</s></label></div>
                                    <div class="form-check form-check-inline small mb-0" id="propWrapToggle"><input class="form-check-input" type="checkbox" id="propWrap"><label class="form-check-label" for="propWrap">Wrap</label></div>
                                </div>
                                <div class="col-6" id="propMaxCharsWrap">
                                    <label class="form-label small mb-1">Max Chars (0=All)</label>
                                    <input type="number" id="propMaxChars" class="form-control form-control-sm text-end" min="0" max="200">
                                </div>
                            </div>
                        </div>

                        <!-- Appearance Properties -->
                        <div class="border-top pt-2 mt-2">
                            <div class="fw-bold small text-uppercase text-muted mb-2">Appearance</div>
                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small mb-1">Foreground</label>
                                    <input type="color" id="propColor" class="form-control form-control-sm form-control-color w-100" value="#000000">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small mb-1">Background</label>
                                    <input type="color" id="propBgColor" class="form-control form-control-sm form-control-color w-100" value="#ffffff">
                                </div>
                                <div class="col-4 d-flex align-items-end">
                                    <div class="form-check small mb-1">
                                        <input class="form-check-input" type="checkbox" id="propBgTransparent" checked>
                                        <label class="form-check-label" for="propBgTransparent">Clear BG</label>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" id="propDrawBox">
                                        <label class="form-check-label small" for="propDrawBox">Box</label>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <label class="form-label small mb-1">Border mm</label>
                                    <input type="number" id="propBorderWidth" class="form-control form-control-sm text-end" step="0.1" min="0.1" max="3">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small mb-1">Border Col</label>
                                    <input type="color" id="propBorderColor" class="form-control form-control-sm form-control-color w-100" value="#000000">
                                </div>
                                <div class="col-12 mt-2">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="propVisible" checked>
                                        <label class="form-check-label small fw-semibold" for="propVisible">Element Visible on Sticker</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Area: Live Physical Sticker Preview -->
    <div class="bcd-preview-box">
        <div>
            <div class="fw-bold small text-uppercase text-muted mb-1"><i class="bi bi-eye me-1 text-primary"></i> Live Sticker Preview (1:1 Physical Proportions)</div>
            <div class="d-flex align-items-center gap-2 mt-2 flex-wrap">
                <label class="small text-muted mb-0">Preview Item:</label>
                <select id="bcdSampleItemSelect" class="form-select form-select-sm" style="width: 240px;">
                    <option value="-1">Default Sample Item</option>
                    <?php foreach ($sampleList as $idx => $si): ?>
                        <option value="<?= $idx ?>"><?= e($si['name']) ?><?= !empty($si['barcode']) ? ' [' . e($si['barcode']) . ']' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="small text-muted" id="bcdPreviewDimsText"><?= e((string)$tplData['label_width_mm']) ?> × <?= e((string)$tplData['label_height_mm']) ?> mm</span>
            </div>
        </div>
        <div class="d-flex align-items-center justify-content-center flex-grow-1">
            <div class="bcd-preview-sticker" id="bcdLivePreview"></div>
        </div>
    </div>
</div>

<script src="<?= asset('js/barcode-encoder.js') ?>"></script>
<script>
window.BCD_INIT = {
    csrfToken: <?= json_encode(\App\Core\Security::generateCsrfToken()) ?>,
    templates: <?= json_encode($tplList) ?>,
    activeTemplate: <?= json_encode($curTpl) ?>,
    defaultSampleData: <?= json_encode($sample) ?>,
    sampleItems: <?= json_encode($sampleList) ?>,
    companyData: <?= json_encode($company) ?>,
    barcodeConfig: <?= json_encode($bcCfg) ?>,
    urls: {
        save: <?= json_encode(url('/settings/barcode/templates/save')) ?>,
        duplicate: <?= json_encode(url('/settings/barcode/templates/duplicate')) ?>,
        setDefault: <?= json_encode(url('/settings/barcode/templates/default')) ?>,
        deleteTpl: <?= json_encode(url('/settings/barcode/templates/delete')) ?>,
        printTest: <?= json_encode(url('/barcode/print-test')) ?>,
        designer: <?= json_encode(url('/settings/barcode/designer')) ?>
    }
};
</script>
<script src="<?= asset('js/barcode-designer.js') ?>"></script>
