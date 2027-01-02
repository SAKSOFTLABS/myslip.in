<?php
/**
 * Purchase Entry — Barcode-wise Unit Picture Manager & Live Camera Capture Modals
 * Included ONLY when Global Settings -> "Enable Item Picture Against Barcode" is ON.
 */
$__picCompId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$__picStorageCfg = \App\Services\BarcodePictureService::getStorageConfig($__picCompId);
$__picBcCfg = \App\Services\BarcodeService::getConfig($__picCompId);
$__picAllowDuplicate = !empty($__picBcCfg['allow_duplicate']);
$__picIsOffline = !empty($__picStorageCfg['is_offline']);
$__picMaxMb = (int)($__picStorageCfg['max_file_size_mb'] ?? 8);
$__picQuality = (int)($__picStorageCfg['jpeg_quality'] ?? 85);
$__picCloudMode = (string)($__picStorageCfg['cloud_storage_mode'] ?? 'browser_opfs');
?>

<!-- 1. Unit Barcodes & Item Pictures Manager Modal -->
<div class="modal fade" id="unitBarcodePicturesModal" tabindex="-1" aria-labelledby="unitBarcodePicturesModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <div>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="unitBarcodePicturesModalLabel">
                        <i class="bi bi-camera-fill me-2"></i> Barcode-wise Item Pictures (Physical Units)
                    </h5>
                    <div class="small opacity-75">
                        Each physical unit receives its own unique barcode &amp; individual photograph. Pictures are optional.
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="small text-muted">
                        <?php if ($__picIsOffline): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                <i class="bi bi-hdd-fill me-1"></i> Offline Local Server Storage
                            </span>
                        <?php else: ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                <i class="bi bi-laptop me-1"></i> Cloud Local Storage (<?= $__picCloudMode === 'browser_fsa' ? 'Local Folder' : 'Browser OPFS' ?>)
                            </span>
                        <?php endif; ?>
                        <span class="ms-2" id="unitPicSummaryText">0 of 0 units photographed</span>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-shield-check text-success me-1"></i>Max <?= $__picMaxMb ?> MB · JPG, PNG, WebP
                    </div>
                </div>
                <div id="unitBarcodePicturesBody">
                    <!-- Dynamically rendered per Purchase Row -->
                </div>
            </div>
            <div class="modal-footer bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="small text-muted"><i class="bi bi-info-circle me-1"></i>Captured photos are permanently linked to each barcode when you save this <?= !empty($isOpeningStockEntry) ? 'Opening Stock Entry' : 'Purchase Bill' ?>.</span>
                <button type="button" class="btn btn-sm btn-primary fw-bold px-4" data-bs-dismiss="modal">
                    <i class="bi bi-check2-circle me-1"></i> Done
                </button>
            </div>
        </div>
    </div>
</div>

<!-- 2. Live Camera Capture & Device Upload Fallback Modal -->
<div class="modal fade" id="barcodeCameraCaptureModal" tabindex="-1" aria-labelledby="barcodeCameraCaptureModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <div>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="barcodeCameraCaptureModalLabel">
                        <i class="bi bi-camera-video-fill me-2 text-warning"></i> Capture Item Photograph
                    </h5>
                    <div class="small text-white-50" id="camTargetMetaLabel">Item — Unit #1 — Barcode</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="camErrorAlert" class="alert alert-warning d-none py-2 small mb-3"></div>

                <!-- Camera Device Controls -->
                <div class="row g-2 align-items-center mb-3" id="camDeviceControlsRow">
                    <div class="col-md-8">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light"><i class="bi bi-webcam me-1"></i> Camera</span>
                            <select id="camDeviceSelect" class="form-select form-select-sm">
                                <option value="">Detecting available cameras...</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4 d-flex gap-1 justify-content-md-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCamFlip" title="Switch Front / Rear Camera">
                            <i class="bi bi-arrow-repeat me-1"></i> Switch
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnCamStartRetry" title="Start / Restart Camera">
                            <i class="bi bi-camera-video me-1"></i> Start
                        </button>
                    </div>
                </div>

                <!-- Live Preview / Captured Photo Stage -->
                <div class="position-relative rounded-3 overflow-hidden bg-black d-flex align-items-center justify-content-center mb-3" style="min-height: 300px; max-height: 420px;">
                    <video id="camLiveVideo" autoplay playsinline muted class="w-100 h-100 d-none" style="max-height: 420px; object-fit: contain;"></video>
                    <img id="camCapturedPreview" src="" alt="Captured item preview" class="w-100 h-100 d-none" style="max-height: 420px; object-fit: contain;">
                    <div id="camPlaceholderState" class="text-center text-white-50 p-4">
                        <i class="bi bi-camera fs-1 d-block mb-2"></i>
                        <div class="small" id="camPlaceholderMsg">Initializing camera preview...</div>
                    </div>
                    <canvas id="camOffscreenCanvas" class="d-none"></canvas>
                </div>

                <!-- Primary Capture Actions -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-warning fw-bold px-3 d-none" id="btnCamCapture">
                            <i class="bi bi-camera-fill me-1"></i> Capture Photo
                        </button>
                        <button type="button" class="btn btn-outline-secondary fw-semibold d-none" id="btnCamRetake">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Retake Photo
                        </button>
                    </div>

                    <!-- Fallback: Select Existing Image from Device (also supports mobile native camera input) -->
                    <div>
                        <input type="file"
                               id="camFallbackFileInput"
                               class="d-none"
                               accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
                               capture="environment">
                        <input type="file"
                               id="camUploadFileInput"
                               class="d-none"
                               accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="btnCamChooseFile">
                            <i class="bi bi-upload me-1"></i> Select Image from Device
                        </button>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2 d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" id="btnCamCancel">Cancel</button>
                <button type="button" class="btn btn-sm btn-success fw-bold px-4" id="btnCamSavePhoto" disabled>
                    <i class="bi bi-check2-circle me-1"></i> Save Photo
                </button>
            </div>
        </div>
    </div>
</div>

<script src="<?= asset('js/barcode-picture-storage.js') ?>"></script>
<script>
(function () {
    'use strict';

    const CFG = {
        companyId: <?= $__picCompId ?>,
        allowDuplicateBarcode: <?= $__picAllowDuplicate ? 'true' : 'false' ?>,
        isOffline: <?= $__picIsOffline ? 'true' : 'false' ?>,
        cloudStorageMode: <?= json_encode($__picCloudMode) ?>,
        maxFileSizeMb: <?= $__picMaxMb ?>,
        jpegQuality: <?= $__picQuality ?> / 100,
        stageUploadUrl: <?= json_encode(url('/api/barcode-pictures/stage')) ?>,
        discardStageUrl: <?= json_encode(url('/api/barcode-pictures/discard-stage')) ?>,
        csrfToken: <?= json_encode(\App\Core\Security::generateCsrfToken()) ?>
    };

    const ADAPTER = Object.assign({
        rowSelector: '#billingItemsBody tr.billing-row',
        rowIdPrefix: 'row_',
        itemIdSelector: '.item-id-input',
        itemNameSelector: '.item-name-input',
        itemSearchSelector: '.item-search-input',
        qtySelector: '.item-qty',
        unitSelector: '.item-unit-input',
        unitIsText: false,
        barcodeSelector: '.item-barcode-input',
        cellSelector: 'td.item-cell',
        globalBadgeId: 'purchasePicTotalBadge',
        voucherLabel: 'Purchase Bill',
        getCatalog: () => (Array.isArray(window.AVAILABLE_ITEMS) ? window.AVAILABLE_ITEMS : []),
        getSeqConfig: () => (window.BARCODE_SEQ_CONFIG || { nextNumber: 1000, usePrefix: false, prefix: '' }),
        setSeqConfig: (cfg) => { window.BARCODE_SEQ_CONFIG = cfg; },
    }, window.BARCODE_PIC_ADAPTER || {});

    const getRowEl = (rowId) => document.getElementById(`${ADAPTER.rowIdPrefix}${rowId}`);
    const parseRowId = (r) => parseInt(String(r?.id || '').replace(ADAPTER.rowIdPrefix, ''), 10);
    const getUnitLabel = (r) => {
        const el = r?.querySelector(ADAPTER.unitSelector);
        if (!el) return 'PCS';
        return (ADAPTER.unitIsText ? el.textContent : el.value) || 'PCS';
    };

    const MAX_UNITS_PER_ROW = 200;

    // Per-row state: rowId => { units: [ { unit_seq, barcode, barcode_auto, picture: { ... } | null } ] }
    const rowUnitsState = new Map();

    // Camera capture modal state
    let activeStream = null;
    let activeFacingMode = 'environment';
    let availableCameras = [];
    let pendingBlob = null;
    let pendingFilename = 'photo.jpg';
    let pendingObjectUrl = null;
    let activeTarget = null; // { rowId, unitIdx }

    function escapeHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function getAllUsedUnitBarcodes(excludeRowId, excludeUnitIdx) {
        const used = new Set();
        document.querySelectorAll(ADAPTER.rowSelector).forEach(r => {
            const rid = parseRowId(r);
            const st = rowUnitsState.get(rid);
            if (st && Array.isArray(st.units)) {
                st.units.forEach((u, idx) => {
                    if (rid === excludeRowId && idx === excludeUnitIdx) return;
                    const bc = String(u.barcode || '').trim().toLowerCase();
                    if (bc) used.add(bc);
                });
            } else {
                const rowBc = String(r.querySelector(ADAPTER.barcodeSelector)?.value || '').trim().toLowerCase();
                if (rowBc && rid !== excludeRowId) used.add(rowBc);
            }
        });
        return used;
    }

    function formatSeqBarcode(num) {
        const cfg = ADAPTER.getSeqConfig();
        const pfx = cfg.usePrefix ? String(cfg.prefix || '').trim() : '';
        return pfx + String(num);
    }

    function allocateNextUniqueUnitBarcode(excludeRowId, excludeUnitIdx) {
        const cfg = ADAPTER.getSeqConfig();
        let num = Math.max(1, parseInt(cfg.nextNumber || 1000, 10) || 1000);
        const used = getAllUsedUnitBarcodes(excludeRowId, excludeUnitIdx);
        let guard = 0;
        let candidate = formatSeqBarcode(num);
        while (used.has(candidate.toLowerCase()) && guard < 10000) {
            num++;
            candidate = formatSeqBarcode(num);
            guard++;
        }
        cfg.nextNumber = num + 1;
        ADAPTER.setSeqConfig(cfg);
        return candidate;
    }

    function computeRowUnitCount(row) {
        const rawQty = parseFloat(row.querySelector(ADAPTER.qtySelector)?.value || '0') || 0;
        if (rawQty <= 0) return 0;
        // When "Allow Duplicate Barcodes" is disabled in Barcode Configuration,
        // keep ONE barcode for the entire line quantity (e.g. Qty 10 -> 1 barcode, 1 photo slot).
        if (!CFG.allowDuplicateBarcode) {
            return 1;
        }
        const rounded = Math.ceil(rawQty);
        return Math.max(1, Math.min(MAX_UNITS_PER_ROW, rounded));
    }

    /**
     * Ensure rowUnitsState[rowId] has exact number of unique unit barcodes matching row Qty.
     * Never overwrites existing unit barcodes or pictures when Qty increases/decreases.
     */
    function ensureRowUnits(rowId, preloadedUnits) {
        const row = getRowEl(rowId);
        if (!row) return [];
        const itemId = parseInt(row.querySelector(ADAPTER.itemIdSelector)?.value || '0', 10);
        if (!itemId) {
            rowUnitsState.delete(rowId);
            updateRowPictureBadge(rowId);
            return [];
        }

        let st = rowUnitsState.get(rowId);
        if (!st) {
            st = { units: [] };
            rowUnitsState.set(rowId, st);
        }

        // Hydrate from server-provided existing units (Edit Purchase Bill)
        if (Array.isArray(preloadedUnits) && preloadedUnits.length > 0 && st.units.length === 0) {
            preloadedUnits.forEach((pu, idx) => {
                const picObj = pu.picture_id ? {
                    picture_id: parseInt(pu.picture_id, 10),
                    storage_driver: pu.storage_driver || '',
                    storage_ref: pu.storage_ref || '',
                    original_filename: pu.original_filename || 'photo.jpg',
                    mime_type: pu.mime_type || 'image/jpeg',
                    file_size: parseInt(pu.file_size || 0, 10),
                    device_label: pu.device_label || '',
                    previewUrl: pu.image_url || ''
                } : null;
                st.units.push({
                    unit_seq: idx + 1,
                    barcode: String(pu.barcode || '').trim() || allocateNextUniqueUnitBarcode(rowId, idx),
                    barcode_auto: 0,
                    picture: picObj
                });
            });
        }

        const desired = computeRowUnitCount(row);
        // Preserve row's primary barcode input (or Item Master barcode when duplicate barcodes are disabled
        // AND not already claimed by another line in this Purchase Bill!) as Unit #1
        if (st.units.length === 0 && desired > 0) {
            const usedOther = getAllUsedUnitBarcodes(rowId, 0);
            const rawRowBc = String(row.querySelector(ADAPTER.barcodeSelector)?.value || '').trim();
            const existingRowBc = (rawRowBc && !usedOther.has(rawRowBc.toLowerCase())) ? rawRowBc : '';
            let masterBc = '';
            const catalogArr = ADAPTER.getCatalog();
            if (!CFG.allowDuplicateBarcode && Array.isArray(catalogArr)) {
                const cat = catalogArr.find(it => parseInt(it.id, 10) === itemId);
                const candMaster = String(cat?.barcode || '').trim();
                if (candMaster && !usedOther.has(candMaster.toLowerCase())) {
                    masterBc = candMaster;
                }
            }
            const firstBc = existingRowBc || masterBc || allocateNextUniqueUnitBarcode(rowId, 0);
            st.units.push({ unit_seq: 1, barcode: firstBc, barcode_auto: (existingRowBc || masterBc) ? 0 : 1, picture: null });
        }

        while (st.units.length < desired) {
            const nextIdx = st.units.length;
            st.units.push({
                unit_seq: nextIdx + 1,
                barcode: allocateNextUniqueUnitBarcode(rowId, nextIdx),
                barcode_auto: 1,
                picture: null
            });
        }

        if (st.units.length > desired) {
            st.units = st.units.slice(0, desired);
        }

        st.units.forEach((u, i) => { u.unit_seq = i + 1; });

        // Keep row's barcode input synced with Unit #1 (including when re-allocated to avoid cross-line duplicates)
        const bcInput = row.querySelector(ADAPTER.barcodeSelector);
        if (bcInput && st.units[0]) {
            const curVal = bcInput.value.trim();
            const usedOtherSync = getAllUsedUnitBarcodes(rowId, 0);
            if (!curVal || usedOtherSync.has(curVal.toLowerCase())) {
                bcInput.value = st.units[0].barcode;
            }
        }

        updateRowPictureBadge(rowId);
        return st.units;
    }

    function updateRowPictureBadge(rowId) {
        const row = getRowEl(rowId);
        if (row) {
            const btn = row.querySelector('.btn-row-add-picture');
            if (btn) {
                const itemId = parseInt(row.querySelector(ADAPTER.itemIdSelector)?.value || '0', 10);
                if (!itemId) {
                    btn.classList.add('d-none');
                } else {
                    btn.classList.remove('d-none');
                    const st = rowUnitsState.get(rowId);
                    const total = st ? st.units.length : computeRowUnitCount(row);
                    const captured = st ? st.units.filter(u => !!u.picture).length : 0;
                    const lbl = btn.querySelector('.row-pic-count');
                    if (lbl) lbl.textContent = `${captured}/${total}`;
                    btn.classList.toggle('btn-primary', captured > 0);
                    btn.classList.toggle('text-white', captured > 0);
                    btn.classList.toggle('btn-outline-primary', captured === 0);
                }
            }
        }
        updateGlobalPictureBadge();
    }

    function updateGlobalPictureBadge() {
        let totalPics = 0;
        document.querySelectorAll(ADAPTER.rowSelector).forEach(r => {
            const rid = parseRowId(r);
            const st = rowUnitsState.get(rid);
            if (st && Array.isArray(st.units)) {
                totalPics += st.units.filter(u => !!u.picture).length;
            }
        });
        const badge = document.getElementById(ADAPTER.globalBadgeId);
        if (badge) {
            badge.textContent = String(totalPics);
            badge.classList.toggle('d-none', totalPics === 0);
        }
    }

    async function resolveCloudPreviewForUnit(unit) {
        if (!unit || !unit.picture || unit.picture.previewUrl) return;
        if (CFG.isOffline) return;
        if (!window.MyslipBarcodePictureStorage) return;
        try {
            const res = await window.MyslipBarcodePictureStorage.loadImage({
                storage_driver: unit.picture.storage_driver,
                storage_ref: unit.picture.storage_ref
            });
            if (res && res.ok && res.objectUrl) {
                unit.picture.previewUrl = res.objectUrl;
            }
        } catch (_) {}
    }

    async function renderUnitPicturesManager(focusRowId) {
        const container = document.getElementById('unitBarcodePicturesBody');
        const summaryEl = document.getElementById('unitPicSummaryText');
        if (!container) return;

        const rows = Array.from(document.querySelectorAll(ADAPTER.rowSelector));
        const activeRows = [];
        let grandUnits = 0;
        let grandCaptured = 0;

        for (const r of rows) {
            const rid = parseRowId(r);
            const itemId = parseInt(r.querySelector(ADAPTER.itemIdSelector)?.value || '0', 10);
            if (!itemId) continue;
            const units = ensureRowUnits(rid);
            if (!units.length) continue;

            for (const u of units) {
                await resolveCloudPreviewForUnit(u);
            }
            const itemName = r.querySelector(ADAPTER.itemNameSelector)?.value || r.querySelector(ADAPTER.itemSearchSelector)?.value || 'Item';
            const qty = parseFloat(r.querySelector(ADAPTER.qtySelector)?.value || '1') || 1;
            const unitLabel = getUnitLabel(r);
            grandUnits += units.length;
            grandCaptured += units.filter(u => !!u.picture).length;
            activeRows.push({ rowId: rid, itemName, qty, unitLabel, units });
        }

        if (summaryEl) {
            summaryEl.innerHTML = `<strong>${grandCaptured}</strong> of <strong>${grandUnits}</strong> unit(s) photographed`;
        }

        if (!activeRows.length) {
            window.BARCODE_PIC_ADAPTER = window.BARCODE_PIC_ADAPTER || {};
            if (typeof ADAPTER.getCatalog === 'function') {
                // Ensure modal alert uses active voucher label
            }
            container.innerHTML = `
                <div class="text-center py-5 text-muted bg-white rounded-3 border">
                    <i class="bi bi-box-seam fs-1 d-block mb-2"></i>
                    <div class="fw-semibold">No items added to ${escapeHtml(ADAPTER.voucherLabel)} yet.</div>
                    <div class="small">Select an item and quantity in the grid first, then click Add Picture.</div>
                </div>`;
            return;
        }

        let html = '';
        activeRows.forEach(group => {
            const capturedCnt = group.units.filter(u => !!u.picture).length;
            const highlight = (focusRowId && focusRowId === group.rowId) ? 'border-primary shadow-sm' : '';
            html += `
                <div class="card mb-3 ${highlight}" data-pic-group-row="${group.rowId}">
                    <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="fw-bold text-dark">${escapeHtml(group.itemName)}</span>
                            <span class="badge bg-light text-dark border ms-2">Qty: ${group.qty} ${escapeHtml(group.unitLabel)}</span>
                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1">${CFG.allowDuplicateBarcode ? `${group.units.length} Unique Barcode${group.units.length > 1 ? 's' : ''}` : `1 Barcode for ${group.qty} ${escapeHtml(group.unitLabel)}`}</span>
                        </div>
                        <span class="badge ${capturedCnt > 0 ? 'bg-success' : 'bg-secondary'}">${capturedCnt} / ${group.units.length} Photographed</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th style="width: 75px;" class="text-center">Unit</th>
                                        <th style="width: 240px;">Unique Barcode</th>
                                        <th style="width: 110px;" class="text-center">Preview</th>
                                        <th>Picture Status</th>
                                        <th style="width: 220px;" class="text-end pe-3">Action</th>
                                    </tr>
                                </thead>
                                <tbody>`;

            group.units.forEach((u, idx) => {
                const pic = u.picture;
                const thumbHtml = (pic && pic.previewUrl)
                    ? `<img src="${escapeHtml(pic.previewUrl)}" alt="Unit ${u.unit_seq}" class="rounded border" style="width: 56px; height: 42px; object-fit: cover;">`
                    : (pic
                        ? `<span class="badge bg-success-subtle text-success border"><i class="bi bi-image"></i> Saved</span>`
                        : `<span class="text-muted small"><i class="bi bi-image-alt"></i> None</span>`);

                const statusHtml = pic
                    ? `<div class="small fw-semibold text-success"><i class="bi bi-check-circle-fill me-1"></i>${escapeHtml(pic.original_filename || 'Captured photo')}</div>
                       <div class="text-muted" style="font-size: 0.72rem;">${Math.max(1, Math.round((pic.file_size || 0) / 1024))} KB</div>`
                    : `<span class="small text-muted">No photograph attached yet</span>`;

                const unitLabelCell = CFG.allowDuplicateBarcode ? `#${u.unit_seq}` : `Batch (${group.qty} ${escapeHtml(group.unitLabel)})`;
                html += `
                    <tr>
                        <td class="text-center fw-semibold text-muted">${unitLabelCell}</td>
                        <td>
                            <input type="text"
                                   class="form-control form-control-sm font-monospace fw-semibold text-primary unit-barcode-field"
                                   data-row-id="${group.rowId}"
                                   data-unit-idx="${idx}"
                                   value="${escapeHtml(u.barcode)}"
                                   maxlength="100"
                                   placeholder="Barcode">
                        </td>
                        <td class="text-center">${thumbHtml}</td>
                        <td>${statusHtml}</td>
                        <td class="text-end pe-3">
                            <button type="button"
                                    class="btn btn-xs ${pic ? 'btn-outline-primary' : 'btn-primary'} fw-semibold px-2 py-1"
                                    onclick="window.openBarcodeCameraCapture(${group.rowId}, ${idx})">
                                <i class="bi bi-camera-fill me-1"></i>${pic ? 'Retake / Change' : 'Add Picture'}
                            </button>
                            ${pic ? `
                            <button type="button"
                                    class="btn btn-xs btn-outline-danger px-2 py-1 ms-1"
                                    onclick="window.removeUnitBarcodePicture(${group.rowId}, ${idx})"
                                    title="Remove picture">
                                <i class="bi bi-trash"></i>
                            </button>` : ''}
                        </td>
                    </tr>`;
            });

            html += `
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>`;
        });

        container.innerHTML = html;

        // Bind manual barcode edits cleanly
        container.querySelectorAll('.unit-barcode-field').forEach(inp => {
            inp.addEventListener('change', function () {
                const rid = parseInt(this.dataset.rowId, 10);
                const uidx = parseInt(this.dataset.unitIdx, 10);
                const st = rowUnitsState.get(rid);
                if (!st || !st.units[uidx]) return;
                const val = this.value.trim();
                if (!val) {
                    this.value = st.units[uidx].barcode;
                    return;
                }
                const used = getAllUsedUnitBarcodes(rid, uidx);
                if (used.has(val.toLowerCase())) {
                    alert(`Barcode "${val}" is already used by another unit in this ${ADAPTER.voucherLabel}. Please enter a unique barcode.`);
                    this.value = st.units[uidx].barcode;
                    return;
                }
                st.units[uidx].barcode = val;
                st.units[uidx].barcode_auto = 0;
                if (uidx === 0) {
                    const rowBc = getRowEl(rid)?.querySelector(ADAPTER.barcodeSelector);
                    if (rowBc) rowBc.value = val;
                }
            });
        });
    }

    // ==================== LIVE CAMERA CAPTURE & UPLOAD FALLBACK ====================

    function stopActiveStream() {
        if (activeStream) {
            try {
                activeStream.getTracks().forEach(t => t.stop());
            } catch (_) {}
            activeStream = null;
        }
        const video = document.getElementById('camLiveVideo');
        if (video) {
            video.srcObject = null;
            video.classList.add('d-none');
        }
    }

    function clearPendingCapture() {
        if (pendingObjectUrl) {
            try { URL.revokeObjectURL(pendingObjectUrl); } catch (_) {}
            pendingObjectUrl = null;
        }
        pendingBlob = null;
        const img = document.getElementById('camCapturedPreview');
        if (img) { img.src = ''; img.classList.add('d-none'); }
        const saveBtn = document.getElementById('btnCamSavePhoto');
        if (saveBtn) saveBtn.disabled = true;
    }

    function showCamAlert(msg, type) {
        const el = document.getElementById('camErrorAlert');
        if (!el) return;
        if (!msg) {
            el.classList.add('d-none');
            el.textContent = '';
            return;
        }
        el.className = `alert alert-${type || 'warning'} py-2 small mb-3`;
        el.innerHTML = msg;
        el.classList.remove('d-none');
    }

    async function refreshCameraDeviceList(selectedDeviceId) {
        const sel = document.getElementById('camDeviceSelect');
        if (!sel || !navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') return;
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            availableCameras = devices.filter(d => d.kind === 'videoinput');
            sel.innerHTML = '';
            if (availableCameras.length === 0) {
                sel.innerHTML = '<option value="">No camera detected — use Select Image from Device</option>';
                return;
            }
            availableCameras.forEach((cam, idx) => {
                const opt = document.createElement('option');
                opt.value = cam.deviceId;
                opt.textContent = cam.label || `Camera ${idx + 1}`;
                if (selectedDeviceId && cam.deviceId === selectedDeviceId) opt.selected = true;
                sel.appendChild(opt);
            });
            const flipBtn = document.getElementById('btnCamFlip');
            if (flipBtn) flipBtn.classList.toggle('d-none', availableCameras.length < 2);
        } catch (_) {}
    }

    async function startCamera(deviceId) {
        stopActiveStream();
        clearPendingCapture();
        showCamAlert('');

        const video = document.getElementById('camLiveVideo');
        const placeholder = document.getElementById('camPlaceholderState');
        const placeholderMsg = document.getElementById('camPlaceholderMsg');
        const btnCapture = document.getElementById('btnCamCapture');
        const btnRetake = document.getElementById('btnCamRetake');

        if (btnCapture) btnCapture.classList.add('d-none');
        if (btnRetake) btnRetake.classList.add('d-none');
        if (placeholder) placeholder.classList.remove('d-none');
        if (placeholderMsg) placeholderMsg.textContent = 'Starting camera...';

        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            const secHint = !window.isSecureContext
                ? ' Camera access requires HTTPS or localhost.'
                : '';
            showCamAlert(`<i class="bi bi-camera-video-off me-1"></i>Live camera API is unavailable in this browser.${secHint} Use <strong>Select Image from Device</strong> below to attach a photo.`, 'warning');
            if (placeholderMsg) placeholderMsg.textContent = 'Camera unavailable — please use "Select Image from Device" below.';
            return;
        }

        const videoConstraints = deviceId
            ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 960 } }
            : { facingMode: { ideal: activeFacingMode }, width: { ideal: 1280 }, height: { ideal: 960 } };

        try {
            activeStream = await navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false });
        } catch (primaryErr) {
            // Fallback: try generic { video: true } if facingMode/ideal constraints fail on desktop USB webcams
            if (!deviceId) {
                try {
                    activeStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                } catch (fallbackErr) {
                    handleCameraError(fallbackErr);
                    return;
                }
            } else {
                handleCameraError(primaryErr);
                return;
            }
        }

        const activeTrack = activeStream.getVideoTracks()[0];
        const activeDeviceId = activeTrack && activeTrack.getSettings ? activeTrack.getSettings().deviceId : deviceId;
        await refreshCameraDeviceList(activeDeviceId);

        if (video) {
            video.srcObject = activeStream;
            video.classList.remove('d-none');
            try { await video.play(); } catch (_) {}
        }
        if (placeholder) placeholder.classList.add('d-none');
        if (btnCapture) btnCapture.classList.remove('d-none');
    }

    function handleCameraError(err) {
        stopActiveStream();
        const placeholderMsg = document.getElementById('camPlaceholderMsg');
        const name = (err && err.name) ? err.name : '';
        let msg = 'Unable to access camera. You can still attach a photo using <strong>Select Image from Device</strong> below.';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            msg = '<i class="bi bi-shield-exclamation me-1"></i><strong>Camera permission denied.</strong> Allow camera access in your browser settings, or click <strong>Select Image from Device</strong> below.';
        } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            msg = '<i class="bi bi-webcam me-1"></i><strong>No camera detected on this device.</strong> Connect a webcam/USB camera or click <strong>Select Image from Device</strong> below.';
        } else if (name === 'NotReadableError' || name === 'TrackStartError') {
            msg = '<i class="bi bi-exclamation-triangle me-1"></i><strong>Camera is in use by another application.</strong> Close other camera apps or click <strong>Select Image from Device</strong> below.';
        }
        showCamAlert(msg, 'warning');
        if (placeholderMsg) placeholderMsg.textContent = 'Use "Select Image from Device" below to choose an image (JPG, PNG, WebP).';
    }

    function showCapturedPreview(blob, filename) {
        stopActiveStream();
        clearPendingCapture();
        pendingBlob = blob;
        pendingFilename = filename || 'photo.jpg';
        pendingObjectUrl = URL.createObjectURL(blob);

        const img = document.getElementById('camCapturedPreview');
        const placeholder = document.getElementById('camPlaceholderState');
        const btnCapture = document.getElementById('btnCamCapture');
        const btnRetake = document.getElementById('btnCamRetake');
        const saveBtn = document.getElementById('btnCamSavePhoto');

        if (img) { img.src = pendingObjectUrl; img.classList.remove('d-none'); }
        if (placeholder) placeholder.classList.add('d-none');
        if (btnCapture) btnCapture.classList.add('d-none');
        if (btnRetake) btnRetake.classList.remove('d-none');
        if (saveBtn) saveBtn.disabled = false;
    }

    function captureCurrentFrame() {
        const video = document.getElementById('camLiveVideo');
        const canvas = document.getElementById('camOffscreenCanvas');
        if (!video || !canvas || !video.videoWidth || !video.videoHeight) {
            showCamAlert('Camera video stream is not ready yet. Please wait a moment and try again.', 'warning');
            return;
        }
        const maxDim = 1600;
        let w = video.videoWidth;
        let h = video.videoHeight;
        if (w > maxDim || h > maxDim) {
            const ratio = Math.min(maxDim / w, maxDim / h);
            w = Math.round(w * ratio);
            h = Math.round(h * ratio);
        }
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, w, h);

        canvas.toBlob(function (blob) {
            if (!blob) {
                showCamAlert('Failed to capture photo frame. Please try again.', 'danger');
                return;
            }
            const bc = getActiveTargetUnit()?.barcode || 'unit';
            showCapturedPreview(blob, `barcode_${bc}.jpg`);
        }, 'image/jpeg', CFG.jpegQuality);
    }

    function getActiveTargetUnit() {
        if (!activeTarget) return null;
        const st = rowUnitsState.get(activeTarget.rowId);
        return (st && st.units[activeTarget.unitIdx]) ? st.units[activeTarget.unitIdx] : null;
    }

    async function discardOldUnitPicture(oldPic) {
        if (!oldPic) return;
        if (oldPic.stage_token && CFG.isOffline) {
            try {
                const fd = new FormData();
                fd.append('_token', CFG.csrfToken);
                fd.append('stage_token', oldPic.stage_token);
                await fetch(CFG.discardStageUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            } catch (_) {}
        } else if (!CFG.isOffline && !oldPic.picture_id && oldPic.storage_ref && window.MyslipBarcodePictureStorage) {
            await window.MyslipBarcodePictureStorage.deleteImage(oldPic);
        }
    }

    async function saveCapturedPhoto() {
        const unit = getActiveTargetUnit();
        if (!unit || !pendingBlob) return;

        const maxBytes = CFG.maxFileSizeMb * 1024 * 1024;
        if (pendingBlob.size > maxBytes) {
            showCamAlert(`Selected image exceeds the maximum allowed size of ${CFG.maxFileSizeMb} MB.`, 'danger');
            return;
        }

        const saveBtn = document.getElementById('btnCamSavePhoto');
        const origHtml = saveBtn ? saveBtn.innerHTML : '';
        if (saveBtn) {
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
        }
        showCamAlert('');

        try {
            const oldPic = unit.picture;
            if (CFG.isOffline) {
                const fd = new FormData();
                fd.append('_token', CFG.csrfToken);
                fd.append('barcode', unit.barcode);
                fd.append('picture', pendingBlob, pendingFilename);
                const resp = await fetch(CFG.stageUploadUrl, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success || !res.data) {
                    throw new Error((res && res.message) ? res.message : 'Failed to save picture on local server.');
                }
                unit.picture = {
                    stage_token: res.data.stage_token,
                    storage_driver: 'offline_local',
                    storage_ref: '',
                    original_filename: res.data.original_filename || pendingFilename,
                    mime_type: res.data.mime_type || pendingBlob.type || 'image/jpeg',
                    file_size: res.data.file_size || pendingBlob.size,
                    device_label: window.MyslipBarcodePictureStorage ? window.MyslipBarcodePictureStorage.getDeviceLabel() : 'Desktop',
                    previewUrl: res.data.preview_url || URL.createObjectURL(pendingBlob)
                };
            } else {
                if (!window.MyslipBarcodePictureStorage) {
                    throw new Error('Local browser storage module is not available.');
                }
                const savedLocal = await window.MyslipBarcodePictureStorage.saveImage({
                    companyId: CFG.companyId,
                    barcode: unit.barcode,
                    blob: pendingBlob,
                    originalFilename: pendingFilename,
                    preferredMode: CFG.cloudStorageMode
                });
                unit.picture = savedLocal;
            }

            if (oldPic) {
                await discardOldUnitPicture(oldPic);
            }

            updateRowPictureBadge(activeTarget.rowId);
            const camModalEl = document.getElementById('barcodeCameraCaptureModal');
            window.bootstrap?.Modal?.getInstance(camModalEl)?.hide();
            await renderUnitPicturesManager(activeTarget.rowId);
            if (typeof showToast === 'function') {
                showToast(`Picture saved for barcode ${unit.barcode}.`, 'success');
            }
        } catch (err) {
            showCamAlert(`<i class="bi bi-exclamation-octagon-fill me-1"></i>${escapeHtml(err.message || 'Failed to save photograph.')}`, 'danger');
            if (saveBtn) saveBtn.disabled = false;
        } finally {
            if (saveBtn) saveBtn.innerHTML = origHtml;
        }
    }

    // ==================== PUBLIC WINDOW HOOKS ====================

    window.openPurchaseUnitPicturesModal = async function (focusRowId) {
        await renderUnitPicturesManager(focusRowId || null);
        const modalEl = document.getElementById('unitBarcodePicturesModal');
        if (modalEl && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    window.openBarcodeCameraCapture = function (rowId, unitIdx) {
        const units = ensureRowUnits(rowId);
        const unit = units[unitIdx];
        if (!unit) return;

        activeTarget = { rowId, unitIdx };
        const row = getRowEl(rowId);
        const itemName = row ? (row.querySelector(ADAPTER.itemNameSelector)?.value || 'Item') : 'Item';
        const metaEl = document.getElementById('camTargetMetaLabel');
        if (metaEl) {
            metaEl.textContent = `${itemName}  •  Unit #${unit.unit_seq}  •  Barcode: ${unit.barcode}`;
        }

        const camModalEl = document.getElementById('barcodeCameraCaptureModal');
        if (camModalEl && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(camModalEl).show();
        }
    };

    window.removeUnitBarcodePicture = async function (rowId, unitIdx) {
        const st = rowUnitsState.get(rowId);
        if (!st || !st.units[unitIdx] || !st.units[unitIdx].picture) return;
        const oldPic = st.units[unitIdx].picture;
        st.units[unitIdx].picture = null;
        await discardOldUnitPicture(oldPic);
        updateRowPictureBadge(rowId);
        await renderUnitPicturesManager(rowId);
    };

    window.onPurchaseRowUnitsChanged = function (rowId, preloadedUnits) {
        ensureRowUnits(rowId, preloadedUnits);
    };

    window.onPurchaseRowRemoved = function (rowId) {
        const st = rowUnitsState.get(rowId);
        if (st && Array.isArray(st.units)) {
            st.units.forEach(u => { if (u.picture) discardOldUnitPicture(u.picture); });
        }
        rowUnitsState.delete(rowId);
        updateGlobalPictureBadge();
    };

    /**
     * Inject hidden inputs (`items[rowId][unit_barcodes_json]` & `items[rowId][unit_pictures_json]`)
     * right before submitting `#purchaseBillForm`.
     */
    window.syncPurchaseUnitPictureInputs = function () {
        document.querySelectorAll(ADAPTER.rowSelector).forEach(r => {
            const rid = parseRowId(r);
            const itemId = parseInt(r.querySelector(ADAPTER.itemIdSelector)?.value || '0', 10);
            if (!itemId) return;
            const units = ensureRowUnits(rid);
            let bcHidden = r.querySelector('.item-unit-barcodes-json');
            let picHidden = r.querySelector('.item-unit-pictures-json');
            if (!bcHidden) {
                bcHidden = document.createElement('input');
                bcHidden.type = 'hidden';
                bcHidden.name = `items[${rid}][unit_barcodes_json]`;
                bcHidden.className = 'item-unit-barcodes-json';
                r.querySelector(ADAPTER.cellSelector)?.appendChild(bcHidden);
            }
            if (!picHidden) {
                picHidden = document.createElement('input');
                picHidden.type = 'hidden';
                picHidden.name = `items[${rid}][unit_pictures_json]`;
                picHidden.className = 'item-unit-pictures-json';
                r.querySelector(ADAPTER.cellSelector)?.appendChild(picHidden);
            }

            bcHidden.value = JSON.stringify(units.map(u => ({
                unit_seq: u.unit_seq,
                barcode: u.barcode,
                barcode_auto: u.barcode_auto ? 1 : 0
            })));

            const picMap = {};
            units.forEach(u => {
                if (!u.picture) return;
                picMap[String(u.unit_seq)] = {
                    picture_id: u.picture.picture_id || 0,
                    stage_token: u.picture.stage_token || '',
                    storage_driver: u.picture.storage_driver || '',
                    storage_ref: u.picture.storage_ref || '',
                    original_filename: u.picture.original_filename || 'photo.jpg',
                    mime_type: u.picture.mime_type || 'image/jpeg',
                    file_size: u.picture.file_size || 0,
                    device_label: u.picture.device_label || ''
                };
            });
            picHidden.value = JSON.stringify(picMap);
        });
    };

    /**
     * Expand rows into individual unit barcodes for Purchase Entry's Print Barcode modal when enabled.
     */
    window.getExpandedUnitBarcodesForRow = function (rowId) {
        const units = ensureRowUnits(rowId);
        return units.map(u => u.barcode);
    };

    /**
     * Expose all barcodes allocated in rowUnitsState across other rows so billing.js never collides with unit #2..#N.
     */
    window.getPurchaseRowAllocatedBarcodes = function (excludeRowId) {
        const list = [];
        rowUnitsState.forEach((st, rid) => {
            if (excludeRowId && rid === excludeRowId) return;
            if (st && Array.isArray(st.units)) {
                st.units.forEach(u => {
                    const bc = String(u.barcode || '').trim();
                    if (bc) list.push(bc);
                });
            }
        });
        return list;
    };

    // ==================== DOM EVENT BINDINGS ====================

    document.addEventListener('DOMContentLoaded', function () {
        const camModalEl = document.getElementById('barcodeCameraCaptureModal');
        if (camModalEl) {
            camModalEl.addEventListener('shown.bs.modal', function () {
                const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');
                activeFacingMode = isMobile ? 'environment' : 'user';
                startCamera(null);
            });
            camModalEl.addEventListener('hidden.bs.modal', function () {
                stopActiveStream();
                clearPendingCapture();
            });
        }

        document.getElementById('btnCamCapture')?.addEventListener('click', captureCurrentFrame);
        document.getElementById('btnCamRetake')?.addEventListener('click', function () {
            const selId = document.getElementById('camDeviceSelect')?.value || null;
            startCamera(selId);
        });
        document.getElementById('btnCamStartRetry')?.addEventListener('click', function () {
            const selId = document.getElementById('camDeviceSelect')?.value || null;
            startCamera(selId);
        });
        document.getElementById('btnCamFlip')?.addEventListener('click', function () {
            activeFacingMode = (activeFacingMode === 'environment') ? 'user' : 'environment';
            if (availableCameras.length >= 2) {
                const sel = document.getElementById('camDeviceSelect');
                const nextIdx = ((sel ? sel.selectedIndex : 0) + 1) % availableCameras.length;
                if (sel) sel.selectedIndex = nextIdx;
                startCamera(availableCameras[nextIdx].deviceId);
            } else {
                startCamera(null);
            }
        });
        document.getElementById('camDeviceSelect')?.addEventListener('change', function () {
            if (this.value) startCamera(this.value);
        });
        document.getElementById('btnCamSavePhoto')?.addEventListener('click', saveCapturedPhoto);

        const uploadInput = document.getElementById('camUploadFileInput');
        document.getElementById('btnCamChooseFile')?.addEventListener('click', function () {
            if (uploadInput) {
                uploadInput.value = '';
                uploadInput.click();
            }
        });
        uploadInput?.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (!allowed.includes((file.type || '').toLowerCase())) {
                showCamAlert('Unsupported image format. Please choose a JPG, JPEG, PNG, or WebP image.', 'danger');
                return;
            }
            if (file.size > CFG.maxFileSizeMb * 1024 * 1024) {
                showCamAlert(`Image exceeds maximum allowed size of ${CFG.maxFileSizeMb} MB.`, 'danger');
                return;
            }
            showCamAlert('');
            showCapturedPreview(file, file.name);
        });
    });
})();
</script>
