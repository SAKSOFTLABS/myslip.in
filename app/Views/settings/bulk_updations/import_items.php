<?php
$fields = $targetFields ?? \App\Services\BulkItemImportService::getTargetFields();
$unitLabels = array_map(static fn($u) => (string)$u['short_name'], $units ?? []);
$unitHint = !empty($unitLabels) ? implode(', ', array_slice($unitLabels, 0, 12)) : 'PCS, NOS, KG, BOX';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i> Bulk Updations &mdash; Import Items</h4>
        <p class="text-muted small mb-0">Upload an Excel file (<code>.xlsx</code> or <code>.xls</code>), map columns to Item Master fields, preview &amp; validate duplicates, and confirm bulk import.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('/settings/bulk-updations/import-items/template') ?>" class="btn btn-outline-success btn-sm fw-semibold">
            <i class="bi bi-file-earmark-excel me-1"></i> Download Excel Template (.xlsx)
        </a>
        <a href="<?= url('/items') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-box-seam me-1"></i> View Item Master
        </a>
    </div>
</div>

<!-- 4-Step Wizard Indicator -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-2 px-3">
        <div class="row g-2 text-center small fw-semibold" id="importStepBar">
            <div class="col-6 col-md-3">
                <div class="p-2 rounded bg-primary text-white" data-step-pill="1">
                    <i class="bi bi-1-circle me-1"></i> Upload Excel File
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded bg-light text-muted border" data-step-pill="2">
                    <i class="bi bi-2-circle me-1"></i> Map Columns
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded bg-light text-muted border" data-step-pill="3">
                    <i class="bi bi-3-circle me-1"></i> Preview &amp; Validate
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded bg-light text-muted border" data-step-pill="4">
                    <i class="bi bi-4-circle me-1"></i> Import Results
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Global Alert Area -->
<div id="importGlobalAlert" class="alert d-none mb-3"></div>

<!-- STEP 1: Upload Excel File -->
<div id="importStep1" class="card-custom mb-4">
    <div class="card-header fw-bold"><i class="bi bi-cloud-arrow-up text-primary me-2"></i> Step 1: Upload Excel File (.xlsx / .xls)</div>
    <div class="card-body">
        <div class="row g-4 align-items-stretch">
            <div class="col-lg-7">
                <form id="excelUploadForm" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="border border-2 border-dashed rounded-3 p-4 text-center bg-light mb-3" id="excelDropZone" style="cursor:pointer;">
                        <i class="bi bi-file-earmark-excel text-success" style="font-size: 2.5rem;"></i>
                        <div class="fw-bold text-dark mt-2">Choose or Drop your Excel File here</div>
                        <div class="small text-muted mb-3">Supported formats: <strong>.xlsx</strong>, <strong>.xls</strong> (up to 5,000 rows &amp; 10 MB)</div>
                        <input type="file" name="excel_file" id="excelFileInput" class="form-control form-control-sm mx-auto" style="max-width: 380px;" accept=".xlsx,.xls,.csv" required>
                    </div>
                    <button type="submit" id="btnUploadExcel" class="btn btn-primary fw-bold px-4">
                        <i class="bi bi-arrow-right-circle me-1"></i> Upload &amp; Continue to Column Mapping
                    </button>
                </form>
            </div>
            <div class="col-lg-5">
                <div class="p-3 bg-light border rounded-3 h-100 small">
                    <div class="fw-bold text-dark mb-2"><i class="bi bi-info-circle text-primary me-1"></i> Excel Preparation Guidelines</div>
                    <ul class="mb-3 ps-3 text-muted">
                        <li class="mb-1">Row 1 must contain column headers (e.g., <strong>Item Name</strong>, <strong>Unit</strong>, <strong>Selling Rate</strong>).</li>
                        <li class="mb-1"><strong>Item Name</strong> is the only mandatory field. All other fields are optional.</li>
                        <li class="mb-1">Duplicate items (matching existing Item Name, Item Code, or Barcode in your company) are automatically detected and flagged.</li>
                        <li class="mb-1">If <strong>Opening Stock</strong> &gt; 0 is provided, opening stock movements are recorded automatically in the active Financial Year.</li>
                        <li class="mb-1">Available Units: <code><?= e($unitHint) ?></code> (defaults to <code>PCS</code> if left blank).</li>
                    </ul>
                    <a href="<?= url('/settings/bulk-updations/import-items/template') ?>" class="btn btn-sm btn-success fw-semibold w-100">
                        <i class="bi bi-download me-1"></i> Download Ready-to-Use Excel Template (.xlsx)
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- STEP 2: Column Mapping -->
<div id="importStep2" class="card-custom mb-4 d-none">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-diagram-3 text-primary me-2"></i> Step 2: Match Excel Columns with Item Master Fields</span>
        <span class="badge bg-primary-subtle text-primary border" id="uploadedFileMetaBadge"></span>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="small text-muted">Columns were auto-matched by header name. Review or adjust any mapping below.</div>
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="optAutoCreateGroups" checked>
                <label class="form-check-label small fw-semibold" for="optAutoCreateGroups">Auto-create missing Item Groups in this company</label>
            </div>
        </div>

        <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm align-middle mb-0" style="font-size: 0.87rem;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 30%;">Item Master Field</th>
                        <th style="width: 35%;">Mapped Excel Column</th>
                        <th style="width: 35%;">Sample Values from Uploaded File</th>
                    </tr>
                </thead>
                <tbody id="columnMappingBody">
                    <?php foreach ($fields as $fKey => $meta): ?>
                        <tr>
                            <td class="fw-semibold text-dark px-3">
                                <?= e($meta['label']) ?>
                                <?php if (!empty($meta['required'])): ?>
                                    <span class="text-danger">*</span>
                                    <span class="badge bg-danger-subtle text-danger ms-1" style="font-size:0.7rem;">Required</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <select class="form-select form-select-sm map-field-select" data-field="<?= e($fKey) ?>">
                                    <option value="">-- Skip / Do Not Import --</option>
                                </select>
                            </td>
                            <td class="small text-muted map-sample-cell" data-sample-field="<?= e($fKey) ?>">—</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnBackToStep1">
                <i class="bi bi-arrow-left me-1"></i> Upload Different File
            </button>
            <button type="button" class="btn btn-primary fw-bold px-4" id="btnRunPreview">
                <i class="bi bi-check2-square me-1"></i> Validate &amp; Preview Data
            </button>
        </div>
    </div>
</div>

<!-- STEP 3: Validation & Data Preview -->
<div id="importStep3" class="card-custom mb-4 d-none">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-table text-primary me-2"></i> Step 3: Preview &amp; Validation Results</span>
        <div class="btn-group btn-group-sm" id="previewFilterBtns">
            <button type="button" class="btn btn-primary" data-pfilter="all">All (<span id="cntAll">0</span>)</button>
            <button type="button" class="btn btn-outline-success" data-pfilter="valid">Valid (<span id="cntValid">0</span>)</button>
            <button type="button" class="btn btn-outline-warning text-dark" data-pfilter="duplicate">Duplicates (<span id="cntDup">0</span>)</button>
            <button type="button" class="btn btn-outline-danger" data-pfilter="error">Errors (<span id="cntErr">0</span>)</button>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 text-center bg-light">
                    <div class="small text-muted">Total Rows</div>
                    <div class="fs-5 fw-bold text-dark" id="kpiTotal">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 text-center bg-success-subtle">
                    <div class="small text-success">Ready to Import</div>
                    <div class="fs-5 fw-bold text-success" id="kpiValid">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 text-center bg-warning-subtle">
                    <div class="small text-warning-emphasis">Duplicates (Skipped)</div>
                    <div class="fs-5 fw-bold text-warning-emphasis" id="kpiDup">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 text-center bg-danger-subtle">
                    <div class="small text-danger">Validation Errors (Skipped)</div>
                    <div class="fs-5 fw-bold text-danger" id="kpiErr">0</div>
                </div>
            </div>
        </div>

        <div class="table-responsive mb-3" style="max-height: 430px; overflow-y: auto;">
            <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.83rem;">
                <thead class="table-light sticky-top">
                    <tr>
                        <th>Row #</th>
                        <th>Status</th>
                        <th>Item Name</th>
                        <th>Code</th>
                        <th>Group</th>
                        <th>Unit</th>
                        <th>HSN</th>
                        <th class="text-end">GST %</th>
                        <th class="text-end">Purchase</th>
                        <th class="text-end">Selling</th>
                        <th class="text-end">Opening Qty</th>
                        <th>Validation Notes</th>
                    </tr>
                </thead>
                <tbody id="previewTableBody"></tbody>
            </table>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnBackToStep2">
                <i class="bi bi-arrow-left me-1"></i> Adjust Column Mapping
            </button>
            <button type="button" class="btn btn-success fw-bold px-4" id="btnConfirmImport" disabled>
                <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Import Valid Items
            </button>
        </div>
    </div>
</div>

<!-- STEP 4: Final Import Results -->
<div id="importStep4" class="card-custom mb-4 d-none">
    <div class="card-header bg-success-subtle text-success fw-bold">
        <i class="bi bi-patch-check-fill me-2"></i> Step 4: Bulk Import Summary
    </div>
    <div class="card-body">
        <div class="row g-3 mb-4 text-center">
            <div class="col-6 col-md-3">
                <div class="border rounded p-3 bg-success-subtle">
                    <div class="small text-success fw-semibold">Successfully Imported</div>
                    <div class="fs-3 fw-bold text-success" id="resImported">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-3 bg-warning-subtle">
                    <div class="small text-warning-emphasis fw-semibold">Duplicates Skipped</div>
                    <div class="fs-3 fw-bold text-warning-emphasis" id="resDup">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-3 bg-danger-subtle">
                    <div class="small text-danger fw-semibold">Failed Rows</div>
                    <div class="fs-3 fw-bold text-danger" id="resFailed">0</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="border rounded p-3 bg-light">
                    <div class="small text-muted fw-semibold">New Groups Created</div>
                    <div class="fs-3 fw-bold text-primary" id="resGroups">0</div>
                </div>
            </div>
        </div>

        <div id="resFailuresWrap" class="d-none mb-4">
            <h6 class="fw-bold text-danger mb-2"><i class="bi bi-exclamation-octagon me-1"></i> Skipped / Failed Row Details</h6>
            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                <table class="table table-sm table-bordered align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;">Excel Row</th>
                            <th style="width: 240px;">Item Name</th>
                            <th style="width: 110px;">Type</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody id="resFailuresBody"></tbody>
                </table>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="<?= url('/items') ?>" class="btn btn-primary fw-bold px-4">
                <i class="bi bi-box-seam me-1"></i> Go to Item Master
            </a>
            <button type="button" class="btn btn-outline-secondary" id="btnImportAnother">
                <i class="bi bi-arrow-repeat me-1"></i> Import Another Excel File
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    const csrfToken = document.querySelector('#excelUploadForm input[name="_token"]')?.value || '';
    const alertEl = document.getElementById('importGlobalAlert');

    let currentBatchToken = '';
    let uploadedHeaders = [];
    let uploadedSampleRows = [];
    let lastPreviewRows = [];
    let currentFilter = 'all';

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function showAlert(type, msg) {
        if (!alertEl) return;
        if (!msg) {
            alertEl.className = 'alert d-none mb-3';
            alertEl.textContent = '';
            return;
        }
        alertEl.className = 'alert alert-' + type + ' mb-3';
        alertEl.textContent = msg;
    }

    function goToStep(stepNum) {
        [1, 2, 3, 4].forEach(n => {
            const card = document.getElementById('importStep' + n);
            if (card) card.classList.toggle('d-none', n !== stepNum);
            const pill = document.querySelector(`[data-step-pill="${n}"]`);
            if (pill) {
                if (n === stepNum) {
                    pill.className = 'p-2 rounded bg-primary text-white';
                } else if (n < stepNum) {
                    pill.className = 'p-2 rounded bg-success-subtle text-success border border-success-subtle';
                } else {
                    pill.className = 'p-2 rounded bg-light text-muted border';
                }
            }
        });
    }

    function getMappingPayload() {
        const map = {};
        document.querySelectorAll('.map-field-select').forEach(sel => {
            const f = sel.getAttribute('data-field');
            if (f && sel.value !== '') {
                map[f] = parseInt(sel.value, 10);
            }
        });
        return map;
    }

    function refreshMappingSamples() {
        document.querySelectorAll('.map-field-select').forEach(sel => {
            const f = sel.getAttribute('data-field');
            const cell = document.querySelector(`[data-sample-field="${f}"]`);
            if (!cell) return;
            if (sel.value === '') {
                cell.innerHTML = '<span class="text-muted opacity-50">—</span>';
                return;
            }
            const colIdx = parseInt(sel.value, 10);
            const vals = uploadedSampleRows
                .map(r => (r[colIdx] ?? '').toString().trim())
                .filter(v => v !== '')
                .slice(0, 3);
            cell.innerHTML = vals.length > 0
                ? vals.map(v => `<span class="badge bg-light text-dark border me-1">${esc(v.substring(0, 36))}</span>`).join('')
                : '<span class="text-muted small">(blank in sample rows)</span>';
        });
    }

    // STEP 1: Upload Excel File
    const uploadForm = document.getElementById('excelUploadForm');
    const uploadBtn = document.getElementById('btnUploadExcel');
    if (uploadForm) {
        uploadForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            showAlert('', '');
            const origHtml = uploadBtn.innerHTML;
            uploadBtn.disabled = true;
            uploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Reading Excel File...';

            try {
                const resp = await fetch('<?= url('/settings/bulk-updations/import-items/upload') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: new FormData(uploadForm)
                });
                const res = await resp.json();
                if (!resp.ok || !res.success || !res.data) {
                    showAlert('danger', (res && res.message) ? res.message : 'Failed to parse Excel file.');
                    return;
                }

                currentBatchToken = res.data.batch_token;
                uploadedHeaders = res.data.headers || [];
                uploadedSampleRows = res.data.sample_rows || [];
                const autoMap = res.data.auto_mapping || {};

                const metaBadge = document.getElementById('uploadedFileMetaBadge');
                if (metaBadge) {
                    metaBadge.textContent = `${res.data.file_name} (${res.data.format}) · ${res.data.total_rows} row(s)`;
                }

                // Populate mapping dropdowns
                document.querySelectorAll('.map-field-select').forEach(sel => {
                    const f = sel.getAttribute('data-field');
                    let html = '<option value="">-- Skip / Do Not Import --</option>';
                    uploadedHeaders.forEach((h, idx) => {
                        html += `<option value="${idx}">${esc(h)} (Col ${idx + 1})</option>`;
                    });
                    sel.innerHTML = html;
                    if (autoMap[f] !== null && autoMap[f] !== undefined) {
                        sel.value = String(autoMap[f]);
                    }
                    sel.onchange = refreshMappingSamples;
                });

                refreshMappingSamples();
                goToStep(2);
            } catch (err) {
                showAlert('danger', 'Upload error: ' + err.message);
            } finally {
                uploadBtn.disabled = false;
                uploadBtn.innerHTML = origHtml;
            }
        });
    }

    // STEP 2 -> STEP 3: Validate & Preview
    const previewBtn = document.getElementById('btnRunPreview');
    if (previewBtn) {
        previewBtn.addEventListener('click', async function() {
            showAlert('', '');
            const mapping = getMappingPayload();
            if (mapping.name === undefined) {
                showAlert('danger', 'Please map the required "Item Name" column before continuing.');
                return;
            }

            const origHtml = previewBtn.innerHTML;
            previewBtn.disabled = true;
            previewBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Validating...';

            try {
                const fd = new FormData();
                fd.append('_token', csrfToken);
                fd.append('batch_token', currentBatchToken);
                fd.append('mapping', JSON.stringify(mapping));
                fd.append('auto_create_groups', document.getElementById('optAutoCreateGroups')?.checked ? '1' : '0');

                const resp = await fetch('<?= url('/settings/bulk-updations/import-items/preview') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success || !res.data) {
                    showAlert('danger', (res && res.message) ? res.message : 'Validation failed.');
                    return;
                }

                const d = res.data;
                lastPreviewRows = d.rows || [];
                document.getElementById('kpiTotal').textContent = d.total_rows;
                document.getElementById('kpiValid').textContent = d.valid_count;
                document.getElementById('kpiDup').textContent = d.duplicate_count;
                document.getElementById('kpiErr').textContent = d.error_count;
                document.getElementById('cntAll').textContent = d.total_rows;
                document.getElementById('cntValid').textContent = d.valid_count;
                document.getElementById('cntDup').textContent = d.duplicate_count;
                document.getElementById('cntErr').textContent = d.error_count;

                const confirmBtn = document.getElementById('btnConfirmImport');
                if (confirmBtn) {
                    confirmBtn.disabled = (d.valid_count <= 0);
                    confirmBtn.innerHTML = `<i class="bi bi-check2-circle me-1"></i> Confirm &amp; Import ${d.valid_count} Valid Item(s)`;
                }

                currentFilter = 'all';
                renderPreviewTable();
                goToStep(3);
            } catch (err) {
                showAlert('danger', 'Preview request failed: ' + err.message);
            } finally {
                previewBtn.disabled = false;
                previewBtn.innerHTML = origHtml;
            }
        });
    }

    function renderPreviewTable() {
        const tbody = document.getElementById('previewTableBody');
        if (!tbody) return;
        const filtered = lastPreviewRows.filter(r => currentFilter === 'all' || r.status === currentFilter);
        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="12" class="text-center py-4 text-muted">No rows match the selected filter.</td></tr>';
            return;
        }

        // Render up to 500 rows for snappy DOM performance
        const slice = filtered.slice(0, 500);
        let html = '';
        for (const r of slice) {
            const d = r.data || {};
            let rowCls = '';
            let badge = '<span class="badge bg-success">Valid</span>';
            if (r.status === 'duplicate') {
                rowCls = 'table-warning';
                badge = '<span class="badge bg-warning text-dark">Duplicate</span>';
            } else if (r.status === 'error') {
                rowCls = 'table-danger';
                badge = '<span class="badge bg-danger">Error</span>';
            }
            const notes = [];
            (r.errors || []).forEach(e => notes.push(`<div class="text-danger">${esc(e)}</div>`));
            (r.warnings || []).forEach(w => notes.push(`<div class="text-primary">${esc(w)}</div>`));

            html += `<tr class="${rowCls}">
                <td class="text-muted fw-semibold">${r.row_num}</td>
                <td>${badge}</td>
                <td class="fw-semibold">${esc(d.name || '—')}</td>
                <td class="font-monospace">${esc(d.code || '—')}</td>
                <td>${esc(d.group_name || '—')}</td>
                <td>${esc(d.unit_label || 'PCS')}</td>
                <td class="font-monospace">${esc(d.hsn_sac || '—')}</td>
                <td class="text-end">${Number(d.gst_rate || 0).toFixed(2)}%</td>
                <td class="text-end">${Number(d.purchase_rate || 0).toFixed(2)}</td>
                <td class="text-end fw-semibold">${Number(d.selling_rate || 0).toFixed(2)}</td>
                <td class="text-end">${Number(d.opening_stock || 0)}</td>
                <td class="small">${notes.join('') || '<span class="text-success">OK</span>'}</td>
            </tr>`;
        }
        if (filtered.length > 500) {
            html += `<tr><td colspan="12" class="text-center text-muted small py-2">Showing first 500 of ${filtered.length} rows. All valid rows will be imported on confirmation.</td></tr>`;
        }
        tbody.innerHTML = html;
    }

    document.querySelectorAll('#previewFilterBtns button').forEach(btn => {
        btn.addEventListener('click', () => {
            currentFilter = btn.getAttribute('data-pfilter') || 'all';
            renderPreviewTable();
        });
    });

    // STEP 3 -> STEP 4: Confirm Import
    const confirmBtn = document.getElementById('btnConfirmImport');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', async function() {
            if (!confirm('Confirm importing all valid items into Item Master? Duplicate and error rows will be skipped safely.')) {
                return;
            }
            showAlert('', '');
            const origHtml = confirmBtn.innerHTML;
            confirmBtn.disabled = true;
            confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Importing Items...';

            try {
                const fd = new FormData();
                fd.append('_token', csrfToken);
                fd.append('batch_token', currentBatchToken);
                fd.append('mapping', JSON.stringify(getMappingPayload()));
                fd.append('auto_create_groups', document.getElementById('optAutoCreateGroups')?.checked ? '1' : '0');

                const resp = await fetch('<?= url('/settings/bulk-updations/import-items/confirm') ?>', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const res = await resp.json();
                if (!resp.ok || !res.success || !res.data) {
                    showAlert('danger', (res && res.message) ? res.message : 'Bulk import failed.');
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = origHtml;
                    return;
                }

                const d = res.data;
                document.getElementById('resImported').textContent = d.imported_count ?? 0;
                document.getElementById('resDup').textContent = d.duplicate_count ?? 0;
                document.getElementById('resFailed').textContent = d.failed_count ?? 0;
                document.getElementById('resGroups').textContent = d.created_groups ?? 0;

                const failures = d.failures || [];
                const failWrap = document.getElementById('resFailuresWrap');
                const failBody = document.getElementById('resFailuresBody');
                if (failures.length > 0 && failWrap && failBody) {
                    failWrap.classList.remove('d-none');
                    failBody.innerHTML = failures.map(f => `<tr>
                        <td class="fw-semibold">Row ${f.row_num}</td>
                        <td>${esc(f.name)}</td>
                        <td>${f.status === 'duplicate' ? '<span class="badge bg-warning text-dark">Duplicate</span>' : '<span class="badge bg-danger">Failed</span>'}</td>
                        <td class="text-danger">${esc(f.reason)}</td>
                    </tr>`).join('');
                } else if (failWrap) {
                    failWrap.classList.add('d-none');
                }

                showAlert('success', res.message || 'Items imported successfully!');
                goToStep(4);
            } catch (err) {
                showAlert('danger', 'Import error: ' + err.message);
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = origHtml;
            }
        });
    }

    document.getElementById('btnBackToStep1')?.addEventListener('click', () => { showAlert('', ''); goToStep(1); });
    document.getElementById('btnBackToStep2')?.addEventListener('click', () => { showAlert('', ''); goToStep(2); });
    document.getElementById('btnImportAnother')?.addEventListener('click', () => {
        showAlert('', '');
        uploadForm?.reset();
        currentBatchToken = '';
        goToStep(1);
    });
})();
</script>
