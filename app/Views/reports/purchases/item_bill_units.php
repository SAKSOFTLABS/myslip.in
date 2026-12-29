<?php
$companyName = \App\Core\Session::get('company_name', 'MYSLIP');
$historyBackUrl = url('/reports/purchases/item-history/' . (int)$item['id'] . (!empty($returnQueryString) ? '?return_query=' . rawurlencode($returnQueryString) : ''));
$unitsList = is_array($units ?? null) ? $units : [];
$linesList = is_array($purchaseLines ?? null) ? $purchaseLines : [];

$totalLineQty = 0.0;
$totalLineAmount = 0.0;
foreach ($linesList as $pl) {
    $totalLineQty += (float)($pl['quantity'] ?? 0);
    $totalLineAmount += (float)($pl['total_amount'] ?? 0);
}
$photoCount = 0;
foreach ($unitsList as $u) {
    if (!empty($u['picture_id'])) {
        $photoCount++;
    }
}
?>

<!-- Page Header -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
    <div>
        <nav aria-label="breadcrumb" class="mb-1">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= url('/reports/purchases/item-wise') ?>" class="text-decoration-none">Item-wise Purchase Report</a></li>
                <li class="breadcrumb-item"><a href="<?= $historyBackUrl ?>" class="text-decoration-none"><?= e($item['name']) ?></a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($purchase['purchase_number']) ?></li>
            </ol>
        </nav>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-upc-scan me-2"></i>Purchased Units &amp; Barcodes — <?= e($item['name']) ?>
        </h4>
        <div class="text-muted small">
            Purchase Bill <strong class="font-monospace text-dark"><?= e($purchase['purchase_number']) ?></strong>
            &bull; Dated <?= date('d-m-Y', strtotime($purchase['purchase_date'])) ?>
            &bull; Supplier: <strong class="text-dark"><?= e($purchase['vendor_name']) ?></strong>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $historyBackUrl ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Item History
        </a>
        <a href="<?= url('/purchases/view/' . (int)$purchase['id']) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-receipt me-1"></i> Open Full Purchase Bill
        </a>
    </div>
</div>

<!-- Purchase & Item Summary Card -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-6">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary-subtle text-primary p-3">
                        <i class="bi bi-box-seam fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e($item['name']) ?></h5>
                        <div class="small text-muted">
                            Bill: <strong class="font-monospace text-dark"><?= e($purchase['purchase_number']) ?></strong>
                            <?php if (!empty($purchase['supplier_invoice_number'])): ?>
                                &bull; Supplier Inv: <strong class="font-monospace text-dark"><?= e($purchase['supplier_invoice_number']) ?></strong>
                            <?php endif; ?>
                            &bull; Date: <strong><?= date('d-m-Y', strtotime($purchase['purchase_date'])) ?></strong>
                        </div>
                        <div class="small text-muted">
                            Vendor: <strong class="text-dark"><?= e($purchase['vendor_name']) ?></strong>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted" style="font-size: 11px;">PURCHASED QTY</div>
                            <div class="fw-bold fs-6 text-dark"><?= formatQty($totalLineQty) ?> <span class="small text-muted"><?= e($item['unit_name']) ?></span></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted" style="font-size: 11px;">UNIT BARCODES</div>
                            <div class="fw-bold fs-6 text-primary"><?= number_format(count($unitsList)) ?></div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded bg-light">
                            <div class="text-muted" style="font-size: 11px;">PICTURES SAVED</div>
                            <div class="fw-bold fs-6 text-success"><?= number_format($photoCount) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Individual Purchased Units / Barcodes Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold small text-dark">
            <i class="bi bi-list-ol me-1 text-primary"></i> Individual Physical Units / Barcodes
        </span>
        <span class="badge bg-secondary-subtle text-dark border"><?= count($unitsList) ?> Unit<?= count($unitsList) === 1 ? '' : 's' ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 13px;">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 60px;">Sl. No.</th>
                        <th style="width: 90px;">Unit</th>
                        <th>Barcode</th>
                        <th class="text-end">Purchase Rate</th>
                        <th class="text-end">Sale Price</th>
                        <th class="text-center" style="width: 180px;">Picture</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($unitsList)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="bi bi-upc fs-2 d-block mb-2 text-secondary"></i>
                                <div class="fw-semibold">No individual unit barcodes recorded for this purchase line.</div>
                                <div class="small mt-1">Enable <strong>Enable Item Picture Against Barcode</strong> in Global Settings to generate per-unit barcodes and attach photographs during Purchase Entry.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($unitsList as $idx => $u):
                            $picId = !empty($u['picture_id']) ? (int)$u['picture_id'] : 0;
                            $unitSeq = !empty($u['unit_sequence']) ? (int)$u['unit_sequence'] : ($idx + 1);
                            $initQty = isset($u['initial_qty']) && (float)$u['initial_qty'] > 1 ? (float)$u['initial_qty'] : null;
                            $unitDisp = $initQty !== null ? ('Batch (' . formatQty($initQty) . ' ' . ($u['unit_name'] ?? $item['unit_name']) . ')') : ('Unit #' . $unitSeq);
                        ?>
                            <tr>
                                <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                <td class="fw-semibold text-secondary"><?= e($unitDisp) ?></td>
                                <td>
                                    <span class="badge bg-light text-primary border font-monospace px-2 py-1" style="font-size: 0.85rem;">
                                        <i class="bi bi-upc me-1"></i><?= e($u['barcode']) ?>
                                    </span>
                                </td>
                                <td class="text-end font-monospace"><?= formatCurrency((float)($u['purchase_rate'] ?? $u['line_rate'] ?? 0)) ?></td>
                                <td class="text-end font-monospace"><?= $u['selling_rate'] !== null && (float)$u['selling_rate'] > 0 ? formatCurrency((float)$u['selling_rate']) : '<span class="text-muted">-</span>' ?></td>
                                <td class="text-center">
                                    <?php if ($picId > 0): ?>
                                        <a href="javascript:void(0)"
                                           class="link-primary fw-semibold text-decoration-none d-inline-flex align-items-center gap-1"
                                           onclick="openBarcodePictureViewer(<?= $picId ?>)">
                                            <i class="bi bi-image-fill"></i>
                                            <span class="text-decoration-underline">View Picture</span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small"><i class="bi bi-dash-circle me-1 opacity-50"></i>No picture</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- View Picture Modal -->
<div class="modal fade" id="barcodePictureViewerModal" tabindex="-1" aria-labelledby="barcodePictureViewerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <div>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="barcodePictureViewerModalLabel">
                        <i class="bi bi-image-fill me-2 text-warning"></i> Item Photograph
                    </h5>
                    <div class="small text-white-50" id="picViewerSubtitle">Loading...</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom small">
                    <div>
                        <span class="text-muted">Barcode:</span>
                        <span class="badge bg-primary font-monospace fs-6 ms-1" id="picViewerBarcode">-</span>
                    </div>
                    <div class="text-muted" id="picViewerPurchaseRef">-</div>
                </div>

                <div id="picViewerLoading" class="text-center py-5 text-muted">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small">Loading item photograph...</div>
                </div>

                <div id="picViewerErrorBox" class="alert alert-warning d-none small mb-0">
                    <div id="picViewerErrorText"></div>
                    <div id="picViewerReconnectWrap" class="mt-2 d-none">
                        <button type="button" class="btn btn-sm btn-primary fw-semibold" id="btnViewerReconnectFolder">
                            <i class="bi bi-folder2-open me-1"></i> Reconnect Local Folder
                        </button>
                    </div>
                </div>

                <div id="picViewerImageWrap" class="text-center bg-light rounded-3 p-2 border d-none">
                    <img id="picViewerImg" src="" alt="Barcode Item Photograph" class="img-fluid rounded" style="max-height: 65vh; object-fit: contain;">
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 small text-muted" id="picViewerMetaFooter">
                    <span id="picViewerStorageBadge"></span>
                    <span id="picViewerCapturedAt"></span>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= asset('js/barcode-picture-storage.js') ?>"></script>
<script>
(function () {
    'use strict';

    let activeViewerObjectUrl = null;
    let activeMeta = null;

    function revokeViewerUrl() {
        if (activeViewerObjectUrl) {
            try { URL.revokeObjectURL(activeViewerObjectUrl); } catch (_) {}
            activeViewerObjectUrl = null;
        }
    }

    async function loadCloudLocalPicture(meta) {
        const loadingEl = document.getElementById('picViewerLoading');
        const errBox = document.getElementById('picViewerErrorBox');
        const errText = document.getElementById('picViewerErrorText');
        const reconWrap = document.getElementById('picViewerReconnectWrap');
        const imgWrap = document.getElementById('picViewerImageWrap');
        const imgEl = document.getElementById('picViewerImg');

        if (!window.MyslipBarcodePictureStorage) {
            loadingEl.classList.add('d-none');
            errText.innerHTML = 'Local browser storage helper is unavailable. Please refresh the page.';
            errBox.classList.remove('d-none');
            return;
        }

        const res = await window.MyslipBarcodePictureStorage.loadImage({
            storage_driver: meta.storage_driver,
            storage_ref: meta.storage_ref
        });
        loadingEl.classList.add('d-none');

        if (res && res.ok && res.objectUrl) {
            revokeViewerUrl();
            activeViewerObjectUrl = res.objectUrl;
            imgEl.src = res.objectUrl;
            imgWrap.classList.remove('d-none');
            errBox.classList.add('d-none');
        } else {
            const devInfo = meta.device_label ? ` (captured on <strong>${meta.device_label}</strong>)` : '';
            errText.innerHTML = `<strong>Local Photo Not Accessible on This Device</strong>${devInfo}<br>${(res && res.reason) ? res.reason : 'File could not be loaded from local storage.'}`;
            errBox.classList.remove('d-none');
            if (reconWrap) {
                reconWrap.classList.toggle('d-none', !(res && res.needsFolderReconnect));
            }
        }
    }

    window.openBarcodePictureViewer = async function (pictureId) {
        revokeViewerUrl();
        activeMeta = null;

        const modalEl = document.getElementById('barcodePictureViewerModal');
        const loadingEl = document.getElementById('picViewerLoading');
        const errBox = document.getElementById('picViewerErrorBox');
        const errText = document.getElementById('picViewerErrorText');
        const reconWrap = document.getElementById('picViewerReconnectWrap');
        const imgWrap = document.getElementById('picViewerImageWrap');
        const imgEl = document.getElementById('picViewerImg');
        const bcEl = document.getElementById('picViewerBarcode');
        const subEl = document.getElementById('picViewerSubtitle');
        const refEl = document.getElementById('picViewerPurchaseRef');
        const drvEl = document.getElementById('picViewerStorageBadge');
        const dtEl = document.getElementById('picViewerCapturedAt');

        loadingEl.classList.remove('d-none');
        errBox.classList.add('d-none');
        if (reconWrap) reconWrap.classList.add('d-none');
        imgWrap.classList.add('d-none');
        imgEl.src = '';
        bcEl.textContent = '...';
        subEl.textContent = 'Loading picture details...';
        refEl.textContent = '';
        drvEl.innerHTML = '';
        dtEl.textContent = '';

        if (modalEl && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        try {
            const metaUrl = <?= json_encode(url('/api/barcode-pictures/')) ?> + encodeURIComponent(String(pictureId)) + '/meta';
            const resp = await fetch(metaUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
            const res = await resp.json();
            if (!resp.ok || !res.success || !res.data) {
                throw new Error((res && res.message) ? res.message : 'Unable to load picture metadata.');
            }
            const meta = res.data;
            activeMeta = meta;

            bcEl.textContent = meta.barcode;
            subEl.textContent = `${meta.item_name} • Unit #${meta.unit_sequence}`;
            refEl.innerHTML = `Bill: <strong class="font-monospace">${meta.purchase_number}</strong> • ${meta.vendor_name}`;
            dtEl.textContent = meta.created_at ? `Captured: ${meta.created_at}` : '';

            const driverLabels = {
                offline_local: '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-hdd-fill me-1"></i>Offline Local Server Storage</span>',
                browser_opfs: '<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-laptop me-1"></i>Local Browser Storage (OPFS)</span>',
                browser_fsa: '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><i class="bi bi-folder2 me-1"></i>Local Computer Folder</span>',
                browser_idb: '<span class="badge bg-secondary-subtle text-dark border"><i class="bi bi-database me-1"></i>Local Browser Storage</span>'
            };
            drvEl.innerHTML = driverLabels[meta.storage_driver] || '';

            if (meta.storage_driver === 'offline_local') {
                if (meta.file_exists === false) {
                    loadingEl.classList.add('d-none');
                    errText.innerHTML = '<strong>Image File Missing on Local Server</strong><br>The photograph file could not be found in the configured local storage directory.';
                    errBox.classList.remove('d-none');
                    return;
                }
                imgEl.onload = function () {
                    loadingEl.classList.add('d-none');
                    imgWrap.classList.remove('d-none');
                };
                imgEl.onerror = function () {
                    loadingEl.classList.add('d-none');
                    errText.innerHTML = 'Failed to load photograph from local storage.';
                    errBox.classList.remove('d-none');
                };
                imgEl.src = meta.image_url + '?t=' + Date.now();
            } else {
                await loadCloudLocalPicture(meta);
            }
        } catch (err) {
            loadingEl.classList.add('d-none');
            errText.textContent = err.message || 'Failed to load item photograph.';
            errBox.classList.remove('d-none');
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('barcodePictureViewerModal')?.addEventListener('hidden.bs.modal', revokeViewerUrl);
        document.getElementById('btnViewerReconnectFolder')?.addEventListener('click', async function () {
            if (!window.MyslipBarcodePictureStorage || !activeMeta) return;
            try {
                await window.MyslipBarcodePictureStorage.pickLocalFolder();
                document.getElementById('picViewerErrorBox')?.classList.add('d-none');
                document.getElementById('picViewerLoading')?.classList.remove('d-none');
                await loadCloudLocalPicture(activeMeta);
            } catch (_) {}
        });
    });
})();
</script>
