<?php
/**
 * Shared Reusable Barcode Printing Popup Modal
 * Used across Purchase Entry, Opening Stock Entry, and Item Master (Cloud & Offline).
 * Rendered ONLY when Enable Barcode is active in Global Settings AND user has `barcode.print`.
 */
$__bcCompanyId = (int)(\App\Core\Session::getCompanyId() ?? 0);
$__bcEnabled = $__bcCompanyId > 0 && \App\Services\GlobalSettingsService::isBarcodeEnabled($__bcCompanyId);
$__bcCanPrint = $__bcEnabled && can('barcode.print');
$__bcCanGenerate = $__bcEnabled && can_any(['barcode.generate', 'items.edit']);
if (!$__bcCanPrint) {
    return;
}
$__bcTemplates = \App\Services\BarcodeService::getTemplates($__bcCompanyId);
?>
<div class="modal fade" id="barcodePrintModal" tabindex="-1" aria-labelledby="barcodePrintModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fs-6 fw-bold" id="barcodePrintModalLabel">
                    <i class="bi bi-upc-scan text-warning me-2"></i> Print Barcode Labels
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="bcPrintAlert" class="alert alert-danger d-none py-2 small mb-3"></div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <label class="small fw-semibold text-muted mb-0" for="bcPrintTemplateSelect">Label Template:</label>
                        <select id="bcPrintTemplateSelect" class="form-select form-select-sm" style="min-width: 220px;">
                            <?php foreach ($__bcTemplates as $tpl): ?>
                                <option value="<?= (int)$tpl['id'] ?>" <?= !empty($tpl['is_default']) ? 'selected' : '' ?>>
                                    <?= e($tpl['name']) ?> (<?= e((string)$tpl['label_width_mm']) ?>×<?= e((string)$tpl['label_height_mm']) ?> mm)<?= !empty($tpl['is_default']) ? ' ★' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="small text-muted">
                        Total Selected Labels: <strong class="text-dark fs-6" id="bcPrintTotalCopies">0</strong>
                    </div>
                </div>

                <div class="table-responsive border rounded-3">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 36px;">
                                    <input type="checkbox" class="form-check-input" id="bcPrintSelectAll" checked>
                                </th>
                                <th>Item</th>
                                <th class="text-center" style="width: 85px;">Qty</th>
                                <th style="width: 220px;">Barcode</th>
                                <th class="text-end" style="width: 110px;">Purchase Price</th>
                                <th class="text-end" style="width: 110px;">Sale Price</th>
                                <th class="text-center" style="width: 105px;">Copies</th>
                                <th class="text-center" style="width: 90px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="bcPrintTableBody"></tbody>
                    </table>
                </div>

                <div class="small text-muted mt-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Barcodes are only generated when you explicitly click <strong>Generate</strong> on an item without a barcode. Closing this popup will never alter items or consume barcode numbers.
                </div>
            </div>
            <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                <a href="<?= url('/settings/barcode/designer') ?>" class="btn btn-sm btn-outline-secondary <?= can_any(['barcode.design', 'barcode.manage_config', 'settings.manage']) ? '' : 'd-none' ?>">
                    <i class="bi bi-bounding-box me-1"></i> Label Designer
                </a>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-primary fw-bold px-4" id="btnBcPrintSelected">
                        <i class="bi bi-printer-fill me-1"></i> Print Selected Labels
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Hidden POST form for clean physical print window -->
<form id="bcHiddenPrintForm" method="POST" action="<?= url('/barcode/print') ?>" target="_blank" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="print_payload" id="bcHiddenPrintPayload" value="">
</form>

<script>
(function() {
    if (window.__MYSLIP_BARCODE_PRINT_MODAL_INIT__) return;
    window.__MYSLIP_BARCODE_PRINT_MODAL_INIT__ = true;

    const CAN_GENERATE = <?= $__bcCanGenerate ? 'true' : 'false' ?>;
    const CSRF_TOKEN = <?= json_encode(\App\Core\Security::generateCsrfToken()) ?>;
    const ASSIGN_URL = <?= json_encode(url('/barcode/assign-item')) ?>;

    let modalItems = [];

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showErr(msg) {
        const el = document.getElementById('bcPrintAlert');
        if (!el) return;
        if (msg) {
            el.textContent = msg;
            el.classList.remove('d-none');
        } else {
            el.textContent = '';
            el.classList.add('d-none');
        }
    }

    function updateTotalCopies() {
        let total = 0;
        modalItems.forEach((it, idx) => {
            const cb = document.querySelector(`#bcPrintTableBody input.bc-row-check[data-idx="${idx}"]`);
            const cp = document.querySelector(`#bcPrintTableBody input.bc-row-copies[data-idx="${idx}"]`);
            if (cb && cb.checked && it.barcode) {
                total += Math.max(0, parseInt(cp?.value || '0', 10) || 0);
            }
        });
        const badge = document.getElementById('bcPrintTotalCopies');
        if (badge) badge.textContent = String(total);
    }

    function renderRows() {
        const tbody = document.getElementById('bcPrintTableBody');
        if (!tbody) return;
        if (!modalItems.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No items available to print.</td></tr>';
            updateTotalCopies();
            return;
        }

        tbody.innerHTML = modalItems.map((it, idx) => {
            const hasBc = !!(it.barcode && String(it.barcode).trim() !== '');
            const defaultCopies = Math.max(1, Math.round(parseFloat(it.copies ?? it.quantity ?? 1) || 1));
            const qtyDisp = parseFloat(it.quantity ?? defaultCopies) || 0;
            const purPrice = parseFloat(it.purchase_rate || 0) || 0;
            const salePrice = parseFloat(it.selling_rate || 0) || 0;

            return `
                <tr data-idx="${idx}">
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input bc-row-check" data-idx="${idx}" ${it.selected !== false ? 'checked' : ''}>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${esc(it.name || 'Item')}</div>
                        ${it.code ? `<div class="small text-muted">${esc(it.code)}</div>` : ''}
                    </td>
                    <td class="text-center font-monospace small">${qtyDisp}</td>
                    <td>
                        ${hasBc
                            ? `<span class="badge bg-light text-dark border font-monospace fs-6 px-2 py-1"><i class="bi bi-upc me-1 text-primary"></i>${esc(it.barcode)}</span>`
                            : `<div class="d-flex align-items-center gap-2">
                                   <span class="badge bg-warning-subtle text-dark border">No Barcode</span>
                                   ${CAN_GENERATE ? `<button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 fw-semibold bc-btn-gen" data-idx="${idx}"><i class="bi bi-magic me-1"></i>Generate</button>` : ''}
                               </div>`}
                    </td>
                    <td class="text-end font-monospace small">₹${purPrice.toFixed(2)}</td>
                    <td class="text-end font-monospace small fw-semibold text-success">₹${salePrice.toFixed(2)}</td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-center fw-bold bc-row-copies" data-idx="${idx}" min="1" max="500" step="1" value="${defaultCopies}">
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2 bc-btn-print-one" data-idx="${idx}" ${hasBc ? '' : 'disabled title="Generate barcode first"'}>
                            <i class="bi bi-printer"></i> Print
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('.bc-row-check').forEach(cb => {
            cb.addEventListener('change', function() {
                const i = parseInt(this.dataset.idx, 10);
                if (modalItems[i]) modalItems[i].selected = this.checked;
                updateTotalCopies();
            });
        });
        tbody.querySelectorAll('.bc-row-copies').forEach(inp => {
            inp.addEventListener('input', function() {
                const i = parseInt(this.dataset.idx, 10);
                if (modalItems[i]) modalItems[i].copies = Math.max(0, parseInt(this.value || '0', 10) || 0);
                updateTotalCopies();
            });
        });
        tbody.querySelectorAll('.bc-btn-gen').forEach(btn => {
            btn.addEventListener('click', () => generateBarcodeForModalItem(parseInt(btn.dataset.idx, 10), btn));
        });
        tbody.querySelectorAll('.bc-btn-print-one').forEach(btn => {
            btn.addEventListener('click', () => submitPrintEntries([parseInt(btn.dataset.idx, 10)]));
        });

        updateTotalCopies();
    }

    async function generateBarcodeForModalItem(idx, btnEl) {
        const it = modalItems[idx];
        if (!it || !it.item_id || btnEl.dataset.busy === '1') return;
        showErr('');
        btnEl.dataset.busy = '1';
        const orig = btnEl.innerHTML;
        btnEl.disabled = true;
        btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
            const fd = new FormData();
            fd.append('_token', CSRF_TOKEN);
            fd.append('item_id', String(it.item_id));

            const resp = await fetch(ASSIGN_URL, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const res = await resp.json();
            if (!resp.ok || !res.success || !res.data) {
                showErr(res.message || 'Failed to generate barcode.');
                return;
            }

            const newBc = res.data.barcode;
            // Sync all modal rows referencing same item_id
            modalItems.forEach(m => {
                if (parseInt(m.item_id, 10) === parseInt(it.item_id, 10)) {
                    m.barcode = newBc;
                }
            });
            // Sync window.AVAILABLE_ITEMS & any billing/opening-stock grid inputs on page
            if (Array.isArray(window.AVAILABLE_ITEMS)) {
                const match = window.AVAILABLE_ITEMS.find(x => parseInt(x.id, 10) === parseInt(it.item_id, 10));
                if (match) match.barcode = newBc;
            }
            document.querySelectorAll('tr.billing-row').forEach(r => {
                const rid = parseInt(r.querySelector('.item-id-input')?.value || '0', 10);
                if (rid === parseInt(it.item_id, 10)) {
                    const bcInp = r.querySelector('.item-barcode-input');
                    if (bcInp) bcInp.value = newBc;
                }
            });
            // Sync Item Master list table row badge if present
            const masterBadgeSlot = document.querySelector(`[data-item-barcode-slot="${it.item_id}"]`);
            if (masterBadgeSlot) {
                masterBadgeSlot.innerHTML = `<span class="badge bg-secondary-subtle text-secondary"><i class="bi bi-upc-scan"></i> ${esc(newBc)}</span>`;
            }

            renderRows();
            if (typeof showToast === 'function') showToast(res.message || `Barcode ${newBc} assigned.`, 'success');
        } catch (err) {
            showErr('Network error while generating barcode.');
        } finally {
            btnEl.dataset.busy = '';
            btnEl.disabled = false;
            btnEl.innerHTML = orig;
        }
    }

    function submitPrintEntries(indices) {
        showErr('');
        const entries = [];
        for (const idx of indices) {
            const it = modalItems[idx];
            if (!it) continue;
            const cpInp = document.querySelector(`#bcPrintTableBody input.bc-row-copies[data-idx="${idx}"]`);
            const copies = Math.max(0, parseInt(cpInp?.value || it.copies || '1', 10) || 0);
            if (!it.barcode || !String(it.barcode).trim()) {
                showErr(`Item "${it.name}" has no barcode yet. Click "Generate" first or uncheck it.`);
                return;
            }
            if (copies <= 0) continue;
            entries.push({
                item_id: parseInt(it.item_id, 10),
                barcode: String(it.barcode).trim(),
                copies,
                purchase_rate: it.purchase_rate,
                selling_rate: it.selling_rate,
                mrp: it.mrp,
                gst_rate: it.gst_rate
            });
        }

        if (!entries.length) {
            showErr('Please select at least one item with a valid barcode and copy count greater than 0.');
            return;
        }

        const tplId = parseInt(document.getElementById('bcPrintTemplateSelect')?.value || '0', 10);
        const payload = { template_id: tplId, items: entries };
        const form = document.getElementById('bcHiddenPrintForm');
        const hidden = document.getElementById('bcHiddenPrintPayload');
        if (form && hidden) {
            hidden.value = JSON.stringify(payload);
            form.submit();
        }
    }

    document.getElementById('bcPrintSelectAll')?.addEventListener('change', function() {
        const checked = this.checked;
        modalItems.forEach(it => { it.selected = checked; });
        document.querySelectorAll('#bcPrintTableBody input.bc-row-check').forEach(cb => { cb.checked = checked; });
        updateTotalCopies();
    });

    document.getElementById('btnBcPrintSelected')?.addEventListener('click', function() {
        const selectedIndices = [];
        modalItems.forEach((it, idx) => {
            const cb = document.querySelector(`#bcPrintTableBody input.bc-row-check[data-idx="${idx}"]`);
            if (cb && cb.checked) selectedIndices.push(idx);
        });
        submitPrintEntries(selectedIndices);
    });

    window.openBarcodePrintModal = function(items, opts) {
        showErr('');
        const titleEl = document.getElementById('barcodePrintModalLabel');
        if (titleEl) {
            titleEl.innerHTML = '<i class="bi bi-upc-scan text-warning me-2"></i> ' + esc((opts && opts.title) || 'Print Barcode Labels');
        }
        modalItems = (Array.isArray(items) ? items : []).map(it => Object.assign({ selected: true }, it));
        const selAll = document.getElementById('bcPrintSelectAll');
        if (selAll) selAll.checked = true;
        renderRows();

        const modalEl = document.getElementById('barcodePrintModal');
        if (modalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };
})();
</script>
