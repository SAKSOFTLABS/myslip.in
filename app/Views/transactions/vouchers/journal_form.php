<?php
$isEdit = !empty($journal);
$formAction = $isEdit ? url('/vouchers/journals/update/' . (int)$journal['id']) : url('/vouchers/journals/store');
$existingEntries = $isEdit ? ($journal['entries'] ?? []) : [];
?>

<style>
.journal-grid-wrap {
    overflow: visible !important;
}
.journal-account-cell {
    position: relative;
    min-width: 280px;
}
.journal-account-cell .type-select-dropdown {
    position: absolute;
    top: calc(100% + 2px);
    left: 0;
    right: 0;
    z-index: 1080;
    max-height: 260px;
    overflow-y: auto;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
}
.journal-account-cell .type-select-option {
    padding: 8px 12px;
    cursor: pointer;
    border-bottom: 1px solid #f1f5f9;
    transition: background-color 0.1s ease;
}
.journal-account-cell .type-select-option:last-child {
    border-bottom: none;
}
.journal-account-cell .type-select-option:hover,
.journal-account-cell .type-select-option.active {
    background-color: #eff6ff;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-journal-<?= $isEdit ? 'text' : 'plus' ?> me-1"></i>
            <?= $isEdit ? ('Edit Journal Voucher: ' . e($journal['journal_number'])) : 'New Double-Entry Journal Voucher' ?>
        </h4>
        <span class="text-muted small">Type &amp; select any ledger account head — Total Debit must exactly equal Total Credit</span>
    </div>
    <div class="d-flex gap-2">
        <?php if ($isEdit): ?>
            <a href="<?= url('/vouchers/journals/view/' . (int)$journal['id']) ?>" class="btn btn-sm btn-outline-info">
                <i class="bi bi-eye me-1"></i> View Voucher
            </a>
        <?php endif; ?>
        <a href="<?= url('/vouchers/journals') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Journals
        </a>
    </div>
</div>

<form id="journalForm" action="<?= $formAction ?>" method="POST">
    <?= csrf_field() ?>

    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Journal #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= e($nextJournalNumber ?? ($journal['journal_number'] ?? '')) ?>" readonly>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Journal Date <span class="text-danger">*</span></label>
                    <input type="date" name="journal_date" class="form-control form-control-sm" value="<?= $isEdit ? e($journal['journal_date']) : date('Y-m-d') ?>" required autofocus>
                </div>
                <div class="col-md-7">
                    <label class="form-label fw-semibold small">General Narration <span class="text-danger">*</span></label>
                    <input type="text" name="narration" class="form-control form-control-sm" placeholder="e.g. Being depreciation on computers recorded for the year" value="<?= $isEdit ? e($journal['narration']) : '' ?>" required>
                </div>
            </div>
        </div>
    </div>

    <!-- Journal Grid -->
    <div class="card-custom mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold">Journal Lines</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-success" onclick="openQuickAccountForJournal(null)">
                    <i class="bi bi-plus-circle me-1"></i> New Account
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addJournalRow()">
                    <i class="bi bi-plus-lg me-1"></i> Add Line
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive journal-grid-wrap">
                <table class="table billing-grid-table table-bordered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 42px;" class="text-center">#</th>
                            <th style="min-width: 300px;">Particulars (Account Head) <span class="text-danger">*</span></th>
                            <th style="width: 155px;" class="text-end">Debit (Dr) ₹</th>
                            <th style="width: 155px;" class="text-end">Credit (Cr) ₹</th>
                            <th>Line Narration (Optional)</th>
                            <th style="width: 48px;" class="text-center"><i class="bi bi-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody id="journalGridBody"></tbody>
                    <tfoot class="table-light">
                        <tr class="fw-bold">
                            <td colspan="2" class="text-end">Totals:</td>
                            <td class="text-end text-success" id="totalDebitCell">₹ 0.00</td>
                            <td class="text-end text-danger" id="totalCreditCell">₹ 0.00</td>
                            <td colspan="2">
                                <span id="balanceIndicator" class="badge bg-danger">Difference: ₹ 0.00 (Unbalanced)</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <a href="<?= $isEdit ? url('/vouchers/journals/view/' . (int)$journal['id']) : url('/vouchers/journals') ?>" class="btn btn-light border">Cancel</a>
        <button type="submit" id="saveJournalBtn" class="btn btn-primary fw-bold px-4" disabled>
            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Journal' : 'Save & Post Journal' ?>
        </button>
    </div>
</form>

<?php
$quickAccountModalTheme = 'primary';
$cashBankSelectId = '';
require __DIR__ . '/_quick_account_modal.php';
?>

<script src="<?= asset('js/billing.js') ?>"></script>
<script>
window.AVAILABLE_ACCOUNTS = <?= json_encode($accountHeads ?? [], JSON_UNESCAPED_UNICODE) ?>;
const EXISTING_JOURNAL_ENTRIES = <?= json_encode($existingEntries, JSON_UNESCAPED_UNICODE) ?>;
let journalRowCount = 0;
const journalRowApis = {};
window.accountSearchApi = null;

function openQuickAccountForJournal(rowId) {
    if (rowId && journalRowApis[rowId]) {
        window.accountSearchApi = journalRowApis[rowId];
    } else {
        // Target the first row without a selected account, or last row
        let fallbackApi = null;
        document.querySelectorAll('#journalGridBody tr').forEach(function(tr) {
            const rid = tr.getAttribute('data-row-id');
            const hid = tr.querySelector('.j-account-id');
            if (!fallbackApi && hid && !hid.value && journalRowApis[rid]) {
                fallbackApi = journalRowApis[rid];
            }
        });
        window.accountSearchApi = fallbackApi;
    }

    const modalEl = document.getElementById('quickAccountModal');
    if (modalEl && window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function addJournalRow(prefill = null) {
    journalRowCount++;
    const rid = journalRowCount;
    const tbody = document.getElementById('journalGridBody');
    const row = document.createElement('tr');
    row.id = `jrow_${rid}`;
    row.setAttribute('data-row-id', String(rid));
    row.className = 'align-middle';

    const initAccId = prefill ? (prefill.account_id || '') : '';
    const initAccName = prefill ? (prefill.account_name || '') : '';
    const initDebit = prefill ? parseFloat(prefill.debit || 0).toFixed(2) : '0.00';
    const initCredit = prefill ? parseFloat(prefill.credit || 0).toFixed(2) : '0.00';
    const initNarration = prefill ? (prefill.narration || '') : '';

    row.innerHTML = `
        <td class="text-center row-num">${tbody.children.length + 1}</td>
        <td class="journal-account-cell">
            <input type="hidden" name="lines[${rid}][account_id]" id="jAccId_${rid}" class="j-account-id" value="">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                <input type="text"
                       id="jAccSearch_${rid}"
                       class="form-control form-control-sm j-account-search"
                       placeholder="Type to search account head..."
                       autocomplete="off">
                <button type="button" id="jAccClear_${rid}" class="btn btn-outline-secondary px-2 d-none" title="Clear selection">
                    <i class="bi bi-x-lg"></i>
                </button>
                <button type="button" class="btn btn-outline-primary px-2" onclick="openQuickAccountForJournal(${rid})" title="Quick Add New Account">
                    <i class="bi bi-plus-lg"></i>
                </button>
            </div>
            <div id="jAccDropdown_${rid}" class="type-select-dropdown shadow-lg d-none"></div>
        </td>
        <td>
            <input type="number" name="lines[${rid}][debit]" class="form-control form-control-sm text-end j-debit" step="0.01" min="0" value="${initDebit}" oninput="onDebitInput(this, ${rid})" required>
        </td>
        <td>
            <input type="number" name="lines[${rid}][credit]" class="form-control form-control-sm text-end j-credit" step="0.01" min="0" value="${initCredit}" oninput="onCreditInput(this, ${rid})" required>
        </td>
        <td>
            <input type="text" name="lines[${rid}][narration]" class="form-control form-control-sm" placeholder="Line narration..." value="${escapeHtml(initNarration)}">
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger border-0" onclick="removeJournalRow(${rid})" title="Remove line">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(row);

    const api = initAccountHeadSearch({
        inputId: `jAccSearch_${rid}`,
        hiddenId: `jAccId_${rid}`,
        dropdownId: `jAccDropdown_${rid}`,
        clearBtnId: `jAccClear_${rid}`,
        dataList: window.AVAILABLE_ACCOUNTS,
        onSelect: function() {
            calculateJournalTotals();
        },
        onClear: function() {
            calculateJournalTotals();
        }
    });
    journalRowApis[rid] = api;

    if (initAccId) {
        const matched = (window.AVAILABLE_ACCOUNTS || []).find(a => String(a.id) === String(initAccId));
        if (matched && api && typeof api.selectAccount === 'function') {
            api.selectAccount(matched);
        } else {
            const hid = document.getElementById(`jAccId_${rid}`);
            const inp = document.getElementById(`jAccSearch_${rid}`);
            const clr = document.getElementById(`jAccClear_${rid}`);
            if (hid) hid.value = initAccId;
            if (inp) inp.value = initAccName;
            if (clr) clr.classList.remove('d-none');
        }
    }

    calculateJournalTotals();
}

function onDebitInput(input, rowId) {
    const val = parseFloat(input.value || 0);
    if (val > 0) {
        const crEl = document.getElementById(`jrow_${rowId}`)?.querySelector('.j-credit');
        if (crEl) crEl.value = '0.00';
    }
    calculateJournalTotals();
}

function onCreditInput(input, rowId) {
    const val = parseFloat(input.value || 0);
    if (val > 0) {
        const drEl = document.getElementById(`jrow_${rowId}`)?.querySelector('.j-debit');
        if (drEl) drEl.value = '0.00';
    }
    calculateJournalTotals();
}

function removeJournalRow(rowId) {
    const r = document.getElementById(`jrow_${rowId}`);
    if (r) {
        r.remove();
        delete journalRowApis[rowId];
        updateJournalRowNumbers();
        calculateJournalTotals();
    }
}

function updateJournalRowNumbers() {
    document.querySelectorAll('#journalGridBody tr').forEach((r, idx) => {
        const numCell = r.querySelector('.row-num');
        if (numCell) numCell.innerText = idx + 1;
    });
}

function calculateJournalTotals() {
    let totDebit = 0.00;
    let totCredit = 0.00;
    let validLineCount = 0;
    let missingAccountOnAmountRow = false;

    document.querySelectorAll('#journalGridBody tr').forEach(r => {
        const accId = parseInt(r.querySelector('.j-account-id')?.value || '0', 10);
        const d = parseFloat(r.querySelector('.j-debit')?.value || 0);
        const c = parseFloat(r.querySelector('.j-credit')?.value || 0);
        totDebit += d;
        totCredit += c;
        if (d > 0 || c > 0) {
            if (accId > 0) {
                validLineCount++;
            } else {
                missingAccountOnAmountRow = true;
            }
        }
    });

    totDebit = Math.round(totDebit * 100) / 100;
    totCredit = Math.round(totCredit * 100) / 100;

    document.getElementById('totalDebitCell').innerText = '₹ ' + totDebit.toFixed(2);
    document.getElementById('totalCreditCell').innerText = '₹ ' + totCredit.toFixed(2);

    const diff = Math.abs(totDebit - totCredit);
    const indicator = document.getElementById('balanceIndicator');
    const saveBtn = document.getElementById('saveJournalBtn');

    if (totDebit > 0 && diff < 0.01 && validLineCount >= 2 && !missingAccountOnAmountRow) {
        indicator.className = 'badge bg-success';
        indicator.innerHTML = '<i class="bi bi-check-circle me-1"></i> Balanced';
        saveBtn.disabled = false;
    } else if (missingAccountOnAmountRow) {
        indicator.className = 'badge bg-warning text-dark';
        indicator.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i> Select an account head for every entered line';
        saveBtn.disabled = true;
    } else {
        indicator.className = 'badge bg-danger';
        indicator.innerHTML = `Difference: ₹ ${diff.toFixed(2)} (Unbalanced)`;
        saveBtn.disabled = true;
    }
}

document.getElementById('journalForm')?.addEventListener('submit', function(e) {
    let hasMissing = false;
    document.querySelectorAll('#journalGridBody tr').forEach(r => {
        const accId = parseInt(r.querySelector('.j-account-id')?.value || '0', 10);
        const d = parseFloat(r.querySelector('.j-debit')?.value || 0);
        const c = parseFloat(r.querySelector('.j-credit')?.value || 0);
        const searchEl = r.querySelector('.j-account-search');
        if ((d > 0 || c > 0) && accId <= 0) {
            hasMissing = true;
            if (searchEl) searchEl.classList.add('is-invalid');
        } else if (searchEl) {
            searchEl.classList.remove('is-invalid');
        }
    });
    if (hasMissing) {
        e.preventDefault();
        alert('Please select a valid account head from the dropdown for every journal line with an amount.');
    }
});

(function initJournalRows() {
    const tbody = document.getElementById('journalGridBody');
    if (!tbody || tbody.children.length > 0) return;

    if (Array.isArray(EXISTING_JOURNAL_ENTRIES) && EXISTING_JOURNAL_ENTRIES.length > 0) {
        EXISTING_JOURNAL_ENTRIES.forEach(entry => addJournalRow(entry));
    } else {
        addJournalRow();
        addJournalRow();
    }
})();
</script>
