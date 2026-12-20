<?php
/**
 * Shared Reusable `.myslipdesign` Local File Import Modal
 * Used on `/settings/bill-designs` Gallery and `/settings/bill-designs/designer`.
 */
$__impCsrf = \App\Core\Security::generateCsrfToken();
?>
<div class="modal fade" id="importInvoiceDesignModal" tabindex="-1" aria-labelledby="importInvoiceDesignModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fs-6 fw-bold" id="importInvoiceDesignModalLabel">
                    <i class="bi bi-upload me-2"></i> Import Invoice Design (.myslipdesign)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="cidImportError" class="alert alert-danger d-none py-2 small mb-3"></div>
                <div id="cidImportSuccess" class="alert alert-success d-none py-2 small mb-3"></div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small" for="cidImportFileInput">Select Portable Design File (<code>.myslipdesign</code>)</label>
                    <input type="file" id="cidImportFileInput" class="form-control form-control-sm" accept=".myslipdesign,.json">
                    <div class="form-text small">
                        Only layout, styling, and dynamic data bindings are imported. Your active company's own name, logo, GSTIN, customers, and invoice items will populate automatically.
                    </div>
                </div>

                <div id="cidImportPreviewSection" class="d-none border rounded-3 p-3 bg-light">
                    <div class="row g-2 mb-3 small">
                        <div class="col-md-4"><span class="text-muted">Format Version:</span> <strong id="cidImpVer">1.0</strong></div>
                        <div class="col-md-4"><span class="text-muted">Paper:</span> <strong id="cidImpPaper">A4 Portrait</strong></div>
                        <div class="col-md-4"><span class="text-muted">Elements:</span> <strong id="cidImpCount">0</strong></div>
                        <div class="col-md-6"><span class="text-muted">Document Type:</span> <strong id="cidImpDocType">Sales Invoice</strong></div>
                        <div class="col-md-6"><span class="text-muted">Dynamic Item Table:</span> <strong id="cidImpHasTbl">Yes</strong></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="cidImportNameInput">Template Name in This Company <span class="text-danger">*</span></label>
                        <input type="text" id="cidImportNameInput" class="form-control form-control-sm fw-semibold" maxlength="140" placeholder="Enter design name">
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" id="cidImportSetActive">
                        <label class="form-check-label small fw-semibold" for="cidImportSetActive">Set as Active Default Design after import</label>
                    </div>

                    <div class="small fw-semibold text-muted mb-1">Live Preview (Rendered with Your Active Company Data):</div>
                    <div class="border rounded bg-white p-2 overflow-auto" style="max-height: 290px;">
                        <div id="cidImportVisualFrame" style="transform: scale(0.42); transform-origin: top left; width: 235%;"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary fw-bold px-4" id="btnCidConfirmImport" disabled>
                    <i class="bi bi-check2-circle me-1"></i> Import &amp; Save Design
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    if (window.__MYSLIP_CID_IMPORT_INIT__) return;
    window.__MYSLIP_CID_IMPORT_INIT__ = true;

    const CSRF = <?= json_encode($__impCsrf) ?>;
    const URL_PREVIEW = <?= json_encode(url('/settings/bill-designs/custom/import/preview')) ?>;
    const URL_CONFIRM = <?= json_encode(url('/settings/bill-designs/custom/import/confirm')) ?>;

    let selectedFile = null;

    function showErr(msg) {
        const el = document.getElementById('cidImportError');
        if (!el) return;
        if (msg) { el.textContent = msg; el.classList.remove('d-none'); }
        else { el.textContent = ''; el.classList.add('d-none'); }
    }

    function resetModal() {
        selectedFile = null;
        showErr('');
        document.getElementById('cidImportSuccess')?.classList.add('d-none');
        document.getElementById('cidImportPreviewSection')?.classList.add('d-none');
        const fi = document.getElementById('cidImportFileInput');
        if (fi) fi.value = '';
        const nm = document.getElementById('cidImportNameInput');
        if (nm) nm.value = '';
        const sa = document.getElementById('cidImportSetActive');
        if (sa) sa.checked = false;
        const btn = document.getElementById('btnCidConfirmImport');
        if (btn) btn.disabled = true;
        const frame = document.getElementById('cidImportVisualFrame');
        if (frame) frame.innerHTML = '';
    }

    window.openImportInvoiceDesignModal = function() {
        resetModal();
        const modalEl = document.getElementById('importInvoiceDesignModal');
        if (modalEl && window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    document.addEventListener('change', async function(e) {
        if (!e.target || e.target.id !== 'cidImportFileInput') return;
        const file = e.target.files && e.target.files[0];
        showErr('');
        document.getElementById('cidImportPreviewSection')?.classList.add('d-none');
        const btn = document.getElementById('btnCidConfirmImport');
        if (btn) btn.disabled = true;
        if (!file) { selectedFile = null; return; }
        selectedFile = file;

        const fd = new FormData();
        fd.append('_token', CSRF);
        fd.append('design_file', file);

        try {
            const res = await fetch(URL_PREVIEW, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const json = await res.json();
            if (!res.ok || !json.success || !json.data) {
                showErr((json && json.message) ? json.message : 'Invalid .myslipdesign file.');
                return;
            }
            const s = json.data.summary;
            document.getElementById('cidImpVer').textContent = s.format_version || '1.0';
            document.getElementById('cidImpPaper').textContent = `${s.paper_label} (${s.paper_width_mm}×${s.paper_height_mm} mm)`;
            document.getElementById('cidImpCount').textContent = String(s.element_count || 0);
            document.getElementById('cidImpDocType').textContent = s.document_type_label || s.document_type;
            document.getElementById('cidImpHasTbl').textContent = s.has_item_table ? 'Yes' : 'No';
            document.getElementById('cidImportNameInput').value = s.name || 'Imported Invoice Design';
            const frame = document.getElementById('cidImportVisualFrame');
            if (frame) {
                frame.innerHTML = json.data.preview_html || '';
            }
            document.getElementById('cidImportPreviewSection')?.classList.remove('d-none');
            if (btn) btn.disabled = false;
        } catch (err) {
            showErr('Failed to read or validate design file.');
        }
    });

    document.addEventListener('click', async function(e) {
        if (!e.target || !e.target.closest('#btnCidConfirmImport')) return;
        const btn = document.getElementById('btnCidConfirmImport');
        if (!selectedFile || !btn || btn.disabled) return;
        showErr('');

        const nameVal = (document.getElementById('cidImportNameInput')?.value || '').trim();
        if (!nameVal) {
            showErr('Please enter a template name.');
            return;
        }

        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Importing...';

        try {
            const fd = new FormData();
            fd.append('_token', CSRF);
            fd.append('design_file', selectedFile);
            fd.append('template_name', nameVal);
            if (document.getElementById('cidImportSetActive')?.checked) {
                fd.append('set_active', '1');
            }
            const res = await fetch(URL_CONFIRM, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                showErr((json && json.message) ? json.message : 'Import failed.');
                btn.disabled = false;
                btn.innerHTML = orig;
                return;
            }
            if (typeof showToast === 'function') {
                showToast(json.message || 'Invoice design imported!', 'success');
            }
            window.location.href = (json.data && json.data.redirect_url) ? json.data.redirect_url : window.location.href;
        } catch (err) {
            showErr('Network or server error during import.');
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    });
})();
</script>
