<?php
$designId = (int)($designId ?? 0);
$designName = (string)($designName ?? 'Custom Invoice Design');
$documentType = (string)($documentType ?? 'sales_invoice');
$isActive = !empty($isActive);
$designsList = $designs ?? [];
$state = $designState ?? \App\Services\CustomInvoiceDesignService::getStarterDesign('a4_gst');
$fieldsLib = $fieldLibrary ?? \App\Services\CustomInvoiceDesignService::getFieldLibrary();
$tableColLib = $tableColumnLibrary ?? \App\Services\CustomInvoiceDesignService::getTableColumnLibrary();
$presets = $paperPresets ?? \App\Services\CustomInvoiceDesignService::PAPER_PRESETS;
$docTypes = $documentTypes ?? \App\Services\CustomInvoiceDesignService::DOCUMENT_TYPES;
$fonts = $allowedFonts ?? \App\Services\CustomInvoiceDesignService::ALLOWED_FONTS;
$sampleContext = $sampleCtx ?? [];
$csrf = \App\Core\Security::generateCsrfToken();
?>

<style>
.cid-studio { display: flex; flex-direction: column; gap: 10px; }
.cid-bar { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 12px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.cid-grid-layout { display: grid; grid-template-columns: 250px minmax(0, 1fr) 310px; gap: 12px; align-items: start; }
@media (max-width: 1280px) { .cid-grid-layout { grid-template-columns: 225px minmax(0, 1fr) 280px; } }
@media (max-width: 991px) { .cid-grid-layout { grid-template-columns: 1fr; } }

.cid-panel { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
.cid-panel-head { background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 8px 12px; font-weight: 700; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.03em; color: #334155; display: flex; justify-content: space-between; align-items: center; }
.cid-panel-body { max-height: calc(100vh - 250px); min-height: 540px; overflow-y: auto; padding: 10px; }

.cid-lib-group-title { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #475569; margin: 10px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #f1f5f9; }
.cid-lib-group-title:first-child { margin-top: 0; }
.cid-lib-item { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 5px 8px; margin-bottom: 4px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.78rem; cursor: grab; user-select: none; transition: all 0.12s; }
.cid-lib-item:hover { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
.cid-lib-item:active { cursor: grabbing; }

.cid-stage { background: #cbd5e1; border: 1px solid #94a3b8; border-radius: 10px; padding: 24px; min-height: 600px; max-height: calc(100vh - 210px); overflow: auto; display: flex; align-items: flex-start; justify-content: center; position: relative; }
.cid-ruler-wrap { position: relative; padding-top: 22px; padding-left: 24px; display: inline-block; }
.cid-ruler-h { position: absolute; top: 0; left: 24px; height: 20px; background: #f8fafc; border: 1px solid #94a3b8; font-size: 9px; color: #475569; overflow: hidden; user-select: none; }
.cid-ruler-v { position: absolute; top: 22px; left: 0; width: 22px; background: #f8fafc; border: 1px solid #94a3b8; font-size: 9px; color: #475569; overflow: hidden; user-select: none; }
.cid-canvas { position: relative; background: #ffffff; box-shadow: 0 10px 28px rgba(15,23,42,0.22); border: 1px solid #64748b; overflow: hidden; user-select: none; }
.cid-canvas.show-grid {
    background-image: linear-gradient(to right, rgba(148,163,184,0.26) 1px, transparent 1px),
                      linear-gradient(to bottom, rgba(148,163,184,0.26) 1px, transparent 1px);
}
.cid-canvas.drag-over { outline: 3px dashed #2563eb; outline-offset: -3px; }
.cid-margin-box { position: absolute; border: 1px dashed rgba(59,130,246,0.35); pointer-events: none; z-index: 1; }
.cid-guide-v { position: absolute; top: 0; bottom: 0; width: 1px; background: #ef4444; pointer-events: none; z-index: 999; display: none; }
.cid-guide-h { position: absolute; left: 0; right: 0; height: 1px; background: #ef4444; pointer-events: none; z-index: 999; display: none; }

.cid-node { position: absolute; cursor: move; box-sizing: border-box; overflow: hidden; border: 1px dashed rgba(100,116,139,0.35); }
.cid-node:hover { border-color: #2563eb; }
.cid-node.selected { border: 1.5px solid #2563eb !important; outline: 2px solid rgba(37,99,235,0.22); }
.cid-node.node-hidden { opacity: 0.35; }
.cid-resize-se { position: absolute; width: 10px; height: 10px; right: -1px; bottom: -1px; background: #2563eb; border: 1px solid #ffffff; cursor: nwse-resize; display: none; z-index: 30; }
.cid-node.selected .cid-resize-se { display: block; }

.cid-prop-section { border-top: 1px solid #e2e8f0; padding-top: 10px; margin-top: 10px; }
.cid-prop-section:first-child { border-top: none; padding-top: 0; margin-top: 0; }
.cid-prop-title { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
.cid-col-row { display: grid; grid-template-columns: 20px 1fr 48px 46px 42px; gap: 4px; align-items: center; padding: 3px 4px; border: 1px solid #e2e8f0; border-radius: 5px; margin-bottom: 4px; background: #f8fafc; font-size: 0.75rem; }
</style>

<!-- Header Row -->
<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-0 text-dark">
            <i class="bi bi-layout-text-window-reverse text-primary me-2"></i> Drag &amp; Drop Invoice Designer
        </h4>
        <div class="small text-muted">Design custom A4, A5, Thermal &amp; custom invoices visually — export/import portable <code>.myslipdesign</code> templates</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= url('/settings/bill-designs') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Bill Designs
        </a>
        <button type="button" class="btn btn-sm btn-outline-primary" id="btnCidOpenImport">
            <i class="bi bi-upload me-1"></i> Import Design
        </button>
        <button type="button" class="btn btn-sm btn-outline-dark" id="btnCidExport" <?= $designId > 0 ? '' : 'disabled' ?> title="Export current saved design as .myslipdesign">
            <i class="bi bi-download me-1"></i> Export Design
        </button>
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-dark fw-semibold" id="btnCidPreviewDraft">
                <i class="bi bi-eye me-1"></i> Preview / Print
            </button>
            <button type="button" class="btn btn-dark dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"></button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                <li><a class="dropdown-item cid-preview-count" href="#" data-count="3"><i class="bi bi-file-earmark-text me-2"></i>Preview (3 Sample Items)</a></li>
                <li><a class="dropdown-item cid-preview-count" href="#" data-count="15"><i class="bi bi-files me-2"></i>Preview Multi-Page (15 Items)</a></li>
                <li><a class="dropdown-item cid-preview-count" href="#" data-count="50"><i class="bi bi-stack me-2"></i>Stress Test Multi-Page (50 Items)</a></li>
            </ul>
        </div>
    </div>
</div>

<div class="cid-studio">
    <!-- Top Template & Persistence Toolbar -->
    <div class="cid-bar justify-content-between">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select id="cidDesignSwitch" class="form-select form-select-sm" style="width: 210px;" title="Open saved custom design">
                <option value="0">-- New / Unsaved Design --</option>
                <?php foreach ($designsList as $d): ?>
                    <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $designId ? 'selected' : '' ?>>
                        <?= e($d['name']) ?><?= !empty($d['is_active']) ? ' ★ Active' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" id="cidDesignName" class="form-control form-control-sm fw-semibold" style="width: 210px;" value="<?= e($designName) ?>" placeholder="Invoice design name">
            <select id="cidDocType" class="form-select form-select-sm" style="width: 170px;" title="Document Type">
                <?php foreach ($docTypes as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $documentType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-stars me-1"></i> New from Preset
                </button>
                <ul class="dropdown-menu shadow-sm small">
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a4_gst') ?>">A4 Portrait — GST Tax Invoice</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a4_landscape') ?>">A4 Landscape — Wide B2B Invoice</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=a5_compact') ?>">A5 Portrait — Compact Retail Invoice</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=thermal_80mm') ?>">Thermal 80 mm POS Receipt</a></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=thermal_58mm') ?>">Thermal 58 mm Mini Receipt</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?= url('/settings/bill-designs/designer?preset=blank') ?>">Blank Canvas (Start from Scratch)</a></li>
                </ul>
            </div>
        </div>
        <div class="d-flex align-items-center gap-1 flex-wrap">
            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnCidSave"><i class="bi bi-save me-1"></i> Save</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btnCidSaveAs">Save As</button>
            <button type="button" class="btn btn-sm <?= $isActive ? 'btn-success' : 'btn-outline-success' ?> fw-semibold" id="btnCidSetActive" title="Activate as company default invoice design">
                <i class="bi bi-check2-circle me-1"></i> <?= $isActive ? 'Active Default' : 'Set Default' ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidDuplicate" <?= $designId > 0 ? '' : 'disabled' ?> title="Duplicate Design"><i class="bi bi-files"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnCidDelete" <?= $designId > 0 ? '' : 'disabled' ?> title="Delete Design"><i class="bi bi-trash"></i></button>
        </div>
    </div>

    <!-- Canvas Tools & Paper Settings Bar -->
    <div class="cid-bar justify-content-between">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="small fw-bold text-muted"><i class="bi bi-file-earmark-ruled me-1"></i>Paper:</span>
            <select id="cidPaperFormat" class="form-select form-select-sm" style="width: 195px;">
                <?php foreach ($presets as $pk => $pv): ?>
                    <option value="<?= e($pk) ?>" <?= ($state['paper_format'] ?? 'a4_portrait') === $pk ? 'selected' : '' ?>><?= e($pv['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="input-group input-group-sm" style="width: 108px;">
                <span class="input-group-text">W</span>
                <input type="number" id="cidPaperW" class="form-control text-end" min="40" max="420" step="1" value="<?= e((string)$state['paper_width_mm']) ?>">
            </div>
            <div class="input-group input-group-sm" style="width: 108px;">
                <span class="input-group-text">H</span>
                <input type="number" id="cidPaperH" class="form-control text-end" min="40" max="600" step="1" value="<?= e((string)$state['paper_height_mm']) ?>">
            </div>
            <div class="form-check form-switch mb-0 ms-1 small">
                <input class="form-check-input" type="checkbox" id="cidIsThermal" <?= !empty($state['is_thermal']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="cidIsThermal" title="Dynamic height for thermal receipt rolls">Thermal Roll</label>
            </div>
        </div>

        <div class="d-flex align-items-center gap-1 flex-wrap">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidUndo" title="Undo (Ctrl+Z)"><i class="bi bi-arrow-counterclockwise"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidRedo" title="Redo (Ctrl+Y)"><i class="bi bi-arrow-clockwise"></i></button>
            <div class="vr mx-1"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidAlignLeft" title="Align Left"><i class="bi bi-align-start"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidAlignCenter" title="Center Horizontally"><i class="bi bi-align-center"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidAlignRight" title="Align Right"><i class="bi bi-align-end"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidForward" title="Bring Forward"><i class="bi bi-front"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidBackward" title="Send Backward"><i class="bi bi-back"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidDupEl" title="Duplicate Selected (Ctrl+D)"><i class="bi bi-copy"></i></button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnCidDelEl" title="Delete Selected (Del)"><i class="bi bi-trash"></i></button>
            <div class="vr mx-1"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidZoomOut" title="Zoom Out"><i class="bi bi-zoom-out"></i></button>
            <span class="badge bg-light text-dark border px-2 py-1" id="cidZoomLabel">100%</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidZoomIn" title="Zoom In"><i class="bi bi-zoom-in"></i></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCidZoomReset" title="Reset Zoom">1:1</button>
            <button type="button" class="btn btn-sm btn-outline-secondary active" id="btnCidToggleGrid" title="Toggle Snap Grid"><i class="bi bi-grid-3x3"></i></button>
        </div>
    </div>

    <!-- 3-Panel Studio Workspace -->
    <div class="cid-grid-layout">
        <!-- LEFT PANEL: Draggable Invoice Elements Library -->
        <div class="cid-panel">
            <div class="cid-panel-head">
                <span><i class="bi bi-boxes text-primary me-1"></i> Elements Library</span>
                <span class="badge bg-primary-subtle text-primary" style="font-size:0.65rem;">Drag or Click</span>
            </div>
            <div class="p-2 border-bottom bg-light">
                <input type="text" id="cidLibSearch" class="form-control form-control-sm" placeholder="Filter elements...">
            </div>
            <div class="cid-panel-body" id="cidElementsLibrary">
                <?php foreach ($fieldsLib as $groupName => $items): ?>
                    <div class="cid-lib-group" data-group="<?= e(strtolower($groupName)) ?>">
                        <div class="cid-lib-group-title"><?= e($groupName) ?></div>
                        <?php foreach ($items as $it): ?>
                            <div class="cid-lib-item"
                                 draggable="true"
                                 data-el-spec="<?= e(json_encode($it)) ?>"
                                 data-search="<?= e(strtolower($it['label'] . ' ' . $it['key'] . ' ' . $groupName)) ?>">
                                <span class="text-truncate"><i class="bi bi-grip-vertical text-muted me-1"></i><?= e($it['label']) ?></span>
                                <i class="bi bi-plus-circle text-primary small"></i>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- CENTER PANEL: Physical-mm Visual Design Canvas -->
        <div class="cid-stage" id="cidCanvasStage">
            <div class="cid-ruler-wrap">
                <div class="cid-ruler-h" id="cidRulerH"></div>
                <div class="cid-ruler-v" id="cidRulerV"></div>
                <div class="cid-canvas show-grid" id="cidCanvas">
                    <div class="cid-margin-box" id="cidMarginBox"></div>
                    <div class="cid-guide-v" id="cidGuideV"></div>
                    <div class="cid-guide-h" id="cidGuideH"></div>
                </div>
            </div>
        </div>

        <!-- RIGHT PANEL: Element & Paper Properties Inspector -->
        <div class="cid-panel">
            <div class="cid-panel-head">
                <span><i class="bi bi-sliders text-primary me-1"></i> Properties</span>
                <span class="badge bg-light text-muted border" id="cidPropBadge">Page</span>
            </div>
            <div class="cid-panel-body">
                <!-- Page / Paper Settings (shown when no element selected) -->
                <div id="cidPageProps">
                    <div class="cid-prop-title">Page &amp; Margins (mm)</div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">Top Margin</label>
                            <input type="number" id="cidMarginTop" class="form-control form-control-sm text-end" min="0" max="50" step="0.5" value="<?= e((string)($state['margins']['top'] ?? 8)) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Bottom Margin</label>
                            <input type="number" id="cidMarginBottom" class="form-control form-control-sm text-end" min="0" max="50" step="0.5" value="<?= e((string)($state['margins']['bottom'] ?? 8)) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Left Margin</label>
                            <input type="number" id="cidMarginLeft" class="form-control form-control-sm text-end" min="0" max="50" step="0.5" value="<?= e((string)($state['margins']['left'] ?? 8)) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Right Margin</label>
                            <input type="number" id="cidMarginRight" class="form-control form-control-sm text-end" min="0" max="50" step="0.5" value="<?= e((string)($state['margins']['right'] ?? 8)) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Page Background</label>
                            <input type="color" id="cidPageBg" class="form-control form-control-sm form-control-color w-100" value="<?= e($state['background_color'] ?? '#ffffff') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Snap Grid (mm)</label>
                            <select id="cidGridStep" class="form-select form-select-sm">
                                <option value="0.5" <?= (float)($state['grid_step_mm'] ?? 2) == 0.5 ? 'selected' : '' ?>>0.5 mm</option>
                                <option value="1" <?= (float)($state['grid_step_mm'] ?? 2) == 1.0 ? 'selected' : '' ?>>1.0 mm</option>
                                <option value="2" <?= (float)($state['grid_step_mm'] ?? 2) == 2.0 ? 'selected' : '' ?>>2.0 mm</option>
                                <option value="5" <?= (float)($state['grid_step_mm'] ?? 2) == 5.0 ? 'selected' : '' ?>>5.0 mm</option>
                            </select>
                        </div>
                    </div>
                    <div class="alert alert-light border small text-muted mt-3 mb-0">
                        <i class="bi bi-cursor me-1 text-primary"></i>
                        Drag any element from the left library onto the invoice canvas, or click an element on the canvas to edit its exact position, typography, borders, and dynamic data binding.
                    </div>
                </div>

                <!-- Selected Element Inspector -->
                <div id="cidElementProps" class="d-none">
                    <div class="cid-prop-section">
                        <div class="cid-prop-title">General &amp; Position (mm)</div>
                        <div class="row g-2">
                            <div class="col-12" id="cidPropBindingWrap">
                                <label class="form-label small mb-1">Data Source</label>
                                <select id="propCidBinding" class="form-select form-select-sm">
                                    <?php foreach ($fieldsLib as $gName => $gItems): ?>
                                        <optgroup label="<?= e($gName) ?>">
                                            <?php foreach ($gItems as $gi): ?>
                                                <?php if (($gi['el_type'] ?? '') === 'field'): ?>
                                                    <option value="<?= e($gi['key']) ?>"><?= e($gi['label']) ?> (<?= e($gi['key']) ?>)</option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 d-none" id="cidPropStaticTextWrap">
                                <label class="form-label small mb-1">Static Text / Label</label>
                                <textarea id="propCidText" class="form-control form-control-sm" rows="2"></textarea>
                            </div>
                            <div class="col-6" id="cidPropPrefixWrap">
                                <label class="form-label small mb-1">Prefix Label</label>
                                <input type="text" id="propCidPrefix" class="form-control form-control-sm" placeholder="e.g. GSTIN: ">
                            </div>
                            <div class="col-6" id="cidPropSuffixWrap">
                                <label class="form-label small mb-1">Suffix</label>
                                <input type="text" id="propCidSuffix" class="form-control form-control-sm" placeholder="Optional">
                            </div>
                            <div class="col-12 d-none" id="cidPropQrWrap">
                                <label class="form-label small mb-1">QR Text / URL (Blank = Invoice Link)</label>
                                <input type="text" id="propCidQrVal" class="form-control form-control-sm" placeholder="https://... or custom text">
                            </div>
                            <div class="col-12 d-none" id="cidPropImageWrap">
                                <label class="form-label small mb-1">Upload Stamp / Custom Image (PNG/JPG/WebP)</label>
                                <input type="file" id="propCidImageUpload" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp">
                                <div class="form-text" style="font-size:0.7rem;">Embedded safely inside the design &amp; portable in .myslipdesign exports (max 512 KB).</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">X (Left mm)</label>
                                <input type="number" id="propCidX" class="form-control form-control-sm text-end" step="0.5">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Y (Top mm)</label>
                                <input type="number" id="propCidY" class="form-control form-control-sm text-end" step="0.5">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Width (mm)</label>
                                <input type="number" id="propCidW" class="form-control form-control-sm text-end" step="0.5" min="0.5">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Height (mm)</label>
                                <input type="number" id="propCidH" class="form-control form-control-sm text-end" step="0.5" min="0.5">
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch mt-1">
                                    <input class="form-check-input" type="checkbox" id="propCidVisible" checked>
                                    <label class="form-check-label small fw-semibold" for="propCidVisible">Visible on Invoice</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Typography Section -->
                    <div class="cid-prop-section" id="cidPropTypoSection">
                        <div class="cid-prop-title">Typography</div>
                        <div class="row g-2">
                            <div class="col-7">
                                <label class="form-label small mb-1">Font Family</label>
                                <select id="propCidFont" class="form-select form-select-sm">
                                    <?php foreach ($fonts as $fn): ?>
                                        <option value="<?= e($fn) ?>"><?= e($fn) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-5">
                                <label class="form-label small mb-1">Size (pt)</label>
                                <input type="number" id="propCidFontSize" class="form-control form-control-sm text-end" min="5" max="48" step="0.5">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Align</label>
                                <select id="propCidAlign" class="form-select form-select-sm">
                                    <option value="left">Left</option>
                                    <option value="center">Center</option>
                                    <option value="right">Right</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Vertical Align</label>
                                <select id="propCidValign" class="form-select form-select-sm">
                                    <option value="top">Top</option>
                                    <option value="middle">Middle</option>
                                    <option value="bottom">Bottom</option>
                                </select>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propCidBold"><label class="form-check-label" for="propCidBold"><strong>B</strong></label></div>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propCidItalic"><label class="form-check-label" for="propCidItalic"><em>I</em></label></div>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propCidUnderline"><label class="form-check-label" for="propCidUnderline"><u>U</u></label></div>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propCidWrap"><label class="form-check-label" for="propCidWrap">Wrap</label></div>
                            </div>
                        </div>
                    </div>

                    <!-- Appearance Section -->
                    <div class="cid-prop-section" id="cidPropAppearSection">
                        <div class="cid-prop-title">Appearance &amp; Border</div>
                        <div class="row g-2">
                            <div class="col-4">
                                <label class="form-label small mb-1">Text</label>
                                <input type="color" id="propCidColor" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Fill</label>
                                <input type="color" id="propCidBg" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-4 d-flex align-items-end">
                                <div class="form-check small mb-1">
                                    <input class="form-check-input" type="checkbox" id="propCidBgTrans">
                                    <label class="form-check-label" for="propCidBgTrans">Clear</label>
                                </div>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Border</label>
                                <select id="propCidBorderStyle" class="form-select form-select-sm">
                                    <option value="none">None</option>
                                    <option value="solid">Solid</option>
                                    <option value="dashed">Dashed</option>
                                    <option value="dotted">Dotted</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Width mm</label>
                                <input type="number" id="propCidBorderW" class="form-control form-control-sm text-end" min="0" max="5" step="0.1">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Color</label>
                                <input type="color" id="propCidBorderCol" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Padding (mm)</label>
                                <input type="number" id="propCidPadding" class="form-control form-control-sm text-end" min="0" max="15" step="0.5">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Radius (mm)</label>
                                <input type="number" id="propCidRadius" class="form-control form-control-sm text-end" min="0" max="20" step="0.5">
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic Item Table Configuration Section -->
                    <div class="cid-prop-section d-none" id="cidPropTableSection">
                        <div class="cid-prop-title">Item Table Typography, Borders &amp; Columns</div>
                        <div class="row g-2 mb-2">
                            <div class="col-12">
                                <label class="form-label small mb-1">Table Layout</label>
                                <select id="propTblLayout" class="form-select form-select-sm">
                                    <option value="standard">Standard Grid (Columns)</option>
                                    <option value="thermal_table">Thermal Table (ITEM | QTY | PRICE | TOTAL)</option>
                                    <option value="thermal_compact">Thermal Compact (ITEM | PRICE + Qty × Rate)</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small mb-1">Font Family</label>
                                <select id="propTblFont" class="form-select form-select-sm">
                                    <?php foreach ($fonts as $fn): ?>
                                        <option value="<?= e($fn) ?>"><?= e($fn) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Hdr Size (pt)</label>
                                <input type="number" id="propTblHdrFs" class="form-control form-control-sm text-end" min="5" max="24" step="0.5">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Hdr BG</label>
                                <input type="color" id="propTblHdrBg" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Hdr Text</label>
                                <input type="color" id="propTblHdrCol" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-3">
                                <span class="small text-muted fw-semibold">Header:</span>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propTblHdrBold"><label class="form-check-label" for="propTblHdrBold"><strong>Bold</strong></label></div>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propTblHdrItalic"><label class="form-check-label" for="propTblHdrItalic"><em>Italic</em></label></div>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Row Size (pt)</label>
                                <input type="number" id="propTblRowFs" class="form-control form-control-sm text-end" min="5" max="24" step="0.5">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Row Text</label>
                                <input type="color" id="propTblRowCol" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Pad (mm)</label>
                                <input type="number" id="propTblPad" class="form-control form-control-sm text-end" min="0.5" max="6" step="0.2">
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-3">
                                <span class="small text-muted fw-semibold">Rows:</span>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propTblRowBold"><label class="form-check-label" for="propTblRowBold"><strong>Bold</strong></label></div>
                                <div class="form-check form-check-inline small mb-0"><input class="form-check-input" type="checkbox" id="propTblRowItalic"><label class="form-check-label" for="propTblRowItalic"><em>Italic</em></label></div>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Border</label>
                                <select id="propTblBorderStyle" class="form-select form-select-sm">
                                    <option value="solid">Solid</option>
                                    <option value="dashed">Dashed</option>
                                    <option value="dotted">Dotted</option>
                                    <option value="none">None</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Width mm</label>
                                <input type="number" id="propTblBorderW" class="form-control form-control-sm text-end" min="0" max="3" step="0.1">
                            </div>
                            <div class="col-4">
                                <label class="form-label small mb-1">Border Col</label>
                                <input type="color" id="propTblBorderCol" class="form-control form-control-sm form-control-color w-100">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Number Format</label>
                                <select id="propTblNumFmt" class="form-select form-select-sm">
                                    <option value="indian">Indian (1,23,456.00)</option>
                                    <option value="standard">Standard (123,456.00)</option>
                                </select>
                            </div>
                            <div class="col-6 d-flex flex-column justify-content-end">
                                <div class="form-check small mb-0"><input class="form-check-input" type="checkbox" id="propTblStriped"><label class="form-check-label" for="propTblStriped">Striped Rows</label></div>
                                <div class="form-check small mb-0"><input class="form-check-input" type="checkbox" id="propTblRepeatHdr"><label class="form-check-label" for="propTblRepeatHdr">Repeat Header</label></div>
                            </div>
                        </div>

                        <div class="small fw-semibold text-muted mb-1">Columns (Show/Hide, Label, Width %, Align, Order):</div>
                        <div id="cidTblColsList"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Hidden Draft Preview POST Form -->
<form id="cidDraftPreviewForm" method="POST" action="<?= url('/settings/bill-designs/custom/preview-draft') ?>" target="_blank" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="name" id="cidDraftName">
    <input type="hidden" name="document_type" id="cidDraftDocType">
    <input type="hidden" name="sample_items" id="cidDraftSampleItems" value="3">
    <input type="hidden" name="design_json" id="cidDraftJson">
</form>

<!-- Import `.myslipdesign` Modal -->
<?php require __DIR__ . '/partials/import_design_modal.php'; ?>

<script>
window.CID_INIT = {
    csrfToken: <?= json_encode($csrf) ?>,
    designId: <?= $designId ?>,
    designName: <?= json_encode($designName) ?>,
    documentType: <?= json_encode($documentType) ?>,
    isActive: <?= $isActive ? 'true' : 'false' ?>,
    designState: <?= json_encode($state) ?>,
    paperPresets: <?= json_encode($presets) ?>,
    tableColumnLibrary: <?= json_encode($tableColLib) ?>,
    sampleCtx: <?= json_encode($sampleContext) ?>,
    urls: {
        designer: <?= json_encode(url('/settings/bill-designs/designer')) ?>,
        gallery: <?= json_encode(url('/settings/bill-designs')) ?>,
        save: <?= json_encode(url('/settings/bill-designs/custom/save')) ?>,
        activate: <?= json_encode(url('/settings/bill-designs/custom/activate/')) ?>,
        duplicate: <?= json_encode(url('/settings/bill-designs/custom/duplicate/')) ?>,
        deleteDesign: <?= json_encode(url('/settings/bill-designs/custom/delete/')) ?>,
        exportDesign: <?= json_encode(url('/settings/bill-designs/custom/export/')) ?>,
        importPreview: <?= json_encode(url('/settings/bill-designs/custom/import/preview')) ?>,
        importConfirm: <?= json_encode(url('/settings/bill-designs/custom/import/confirm')) ?>
    }
};
</script>
<script src="<?= asset('js/invoice-designer.js') ?>"></script>
