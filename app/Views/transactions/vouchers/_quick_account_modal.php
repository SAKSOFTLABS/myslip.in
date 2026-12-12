<?php
$modalAccent = $modalAccent ?? 'primary';
$cashBankSelectId = $cashBankSelectId ?? '';
$groupsList = $accountGroups ?? [];
?>
<!-- Quick Add Ledger Account Modal (Shortcut without leaving Voucher Window) -->
<div class="modal fade" id="quickAccountModal" tabindex="-1" aria-labelledby="quickAccountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-<?= e($modalAccent) ?> text-white py-3">
                <h5 class="modal-title fw-bold" id="quickAccountModalLabel">
                    <i class="bi bi-journal-plus me-2"></i> Add New Ledger Account
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickAccountForm" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e($companyId ?? \App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickAccountAlert" class="alert alert-danger d-none py-2 small mb-3"></div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="form-label fw-semibold small" for="quickAccountName">Account Name <span class="text-danger">*</span></label>
                            <input type="text" name="account_name" id="quickAccountName" class="form-control form-control-sm" placeholder="e.g. Office Rent Expense, ICICI Current A/c" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold small" for="quickAccountGroup">Account Group <span class="text-danger">*</span></label>
                            <select name="group_id" id="quickAccountGroup" class="form-select form-select-sm" required>
                                <?php foreach ($groupsList as $g): ?>
                                    <option value="<?= (int)$g['id'] ?>">
                                        <?= e($g['name']) ?> (<?= ucfirst(e($g['category'])) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Cash / Bank Options -->
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <h6 class="fw-bold small mb-2 text-dark">Account Type Classification</h6>
                        <div class="d-flex flex-wrap gap-4 mb-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_cash" value="1" id="quickIsCashCheck">
                                <label class="form-check-label small" for="quickIsCashCheck">This is a Cash Account</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_bank" value="1" id="quickIsBankCheck" onchange="toggleQuickBankFields()">
                                <label class="form-check-label small" for="quickIsBankCheck">This is a Bank Account</label>
                            </div>
                        </div>

                        <div id="quickBankFieldsDiv" class="row g-2 mt-1" style="display:none;">
                            <div class="col-md-6">
                                <label class="form-label small mb-1" for="quickBankAccountNo">Bank Account Number</label>
                                <input type="text" name="bank_account_no" id="quickBankAccountNo" class="form-control form-control-sm" placeholder="Account No">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1" for="quickBankIfsc">Bank IFSC Code</label>
                                <input type="text" name="bank_ifsc" id="quickBankIfsc" class="form-control form-control-sm text-uppercase" placeholder="IFSC">
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="quickOpeningBalance">Opening Balance (₹)</label>
                            <input type="number" name="opening_balance" id="quickOpeningBalance" class="form-control form-control-sm text-end" step="0.01" value="0.00">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="quickBalanceType">Opening Balance Type</label>
                            <select name="balance_type" id="quickBalanceType" class="form-select form-select-sm">
                                <option value="DR">Debit (DR)</option>
                                <option value="CR">Credit (CR)</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 d-flex justify-content-between align-items-center">
                    <a href="<?= url('/accounts/create') ?>" target="_blank" rel="noopener" class="small text-muted text-decoration-none" title="Open full Add Ledger Account page in a new tab">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Open Full Page
                    </a>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="btnSubmitQuickAccount" class="btn btn-sm btn-<?= e($modalAccent) ?> fw-bold px-3">
                            <i class="bi bi-check2-circle me-1"></i> Create Account
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleQuickBankFields() {
    const isBank = document.getElementById('quickIsBankCheck')?.checked;
    const bankDiv = document.getElementById('quickBankFieldsDiv');
    if (bankDiv) {
        bankDiv.style.display = isBank ? 'flex' : 'none';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('quickAccountModal');
    const formEl = document.getElementById('quickAccountForm');
    if (!modalEl || !formEl) return;

    modalEl.addEventListener('shown.bs.modal', function() {
        this.dataset.quickOpening = '';
        const alertEl = document.getElementById('quickAccountAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }

        // Pre-fill account name from Enter-to-create or unmatched search input text
        const nameInput = document.getElementById('quickAccountName');
        const hiddenAcc = document.getElementById('accountSelect');
        const searchInput = document.getElementById('accountSearchInput');
        if (nameInput) {
            const pendingPrefill = (this.dataset.pendingPrefill || '').trim();
            if (pendingPrefill) {
                nameInput.value = pendingPrefill;
            } else if (!nameInput.value.trim() && hiddenAcc && !hiddenAcc.value && searchInput && searchInput.value.trim()) {
                nameInput.value = searchInput.value.trim();
            }
            nameInput.focus();
            if (nameInput.value) {
                const len = nameInput.value.length;
                nameInput.setSelectionRange(len, len);
            }
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function() {
        const returnFocusId = this.dataset.returnFocusId || 'accountSearchInput';
        this.dataset.quickOpening = '';
        this.dataset.pendingPrefill = '';
        this.dataset.returnFocusId = '';
        formEl.reset();
        toggleQuickBankFields();
        const alertEl = document.getElementById('quickAccountAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const hiddenAcc = document.getElementById('accountSelect');
        if (hiddenAcc && !hiddenAcc.value) {
            document.getElementById(returnFocusId)?.focus();
        }
    });

    formEl.addEventListener('submit', async function(e) {
        e.preventDefault();
        const alertEl = document.getElementById('quickAccountAlert');
        const submitBtn = document.getElementById('btnSubmitQuickAccount');
        const nameInput = document.getElementById('quickAccountName');
        const groupSelect = document.getElementById('quickAccountGroup');
        const originalBtnHtml = submitBtn.innerHTML;

        alertEl.classList.add('d-none');
        alertEl.textContent = '';

        if (!nameInput.value.trim() || !groupSelect.value) {
            alertEl.textContent = 'Account Name and Account Group are required.';
            alertEl.classList.remove('d-none');
            nameInput.focus();
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Creating...';

        try {
            const formData = new FormData(formEl);
            const response = await fetch('<?= url('/accounts/quick-store') ?>', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const text = await response.text();
            let res;
            try {
                res = JSON.parse(text);
            } catch (jsonErr) {
                alertEl.textContent = 'Server response error: ' + (text.substring(0, 120) || 'Unknown response');
                alertEl.classList.remove('d-none');
                return;
            }

            if (!res.success) {
                alertEl.textContent = res.error || res.message || 'Failed to create account.';
                alertEl.classList.remove('d-none');
                return;
            }

            const newAccount = res.data;
            if (!newAccount || !newAccount.id) {
                alertEl.textContent = 'Unexpected server response.';
                alertEl.classList.remove('d-none');
                return;
            }

            // 1. Add newly created account to searchable AVAILABLE_ACCOUNTS list
            if (Array.isArray(window.AVAILABLE_ACCOUNTS)) {
                window.AVAILABLE_ACCOUNTS.unshift(newAccount);
            }

            // 2. If Cash/Bank account, also append to Deposit Into / Paid From dropdown
            const cashBankSelectId = '<?= e($cashBankSelectId) ?>';
            if (cashBankSelectId && (parseInt(newAccount.is_cash, 10) === 1 || parseInt(newAccount.is_bank, 10) === 1)) {
                const cbSelect = document.getElementById(cashBankSelectId);
                if (cbSelect) {
                    const opt = document.createElement('option');
                    opt.value = newAccount.id;
                    opt.dataset.isCash = parseInt(newAccount.is_cash, 10) === 1 ? '1' : '0';
                    const isCash = parseInt(newAccount.is_cash, 10) === 1;
                    opt.textContent = (isCash ? '💵 ' : '🏦 ') + newAccount.name + ' (' + (isCash ? 'Cash' : 'Bank') + ')';
                    cbSelect.appendChild(opt);
                }
            }

            // 3. Close the modal first so focus cleanly moves to the voucher window
            const modalInstance = window.bootstrap?.Modal?.getInstance(modalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(modalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                modalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }

            // 4. Auto-select the newly created account in the voucher's Account field
            if (typeof accountSearchApi !== 'undefined' && accountSearchApi && typeof accountSearchApi.selectAccount === 'function') {
                accountSearchApi.selectAccount(newAccount);
            } else {
                const hiddenAcc = document.getElementById('accountSelect');
                const searchInput = document.getElementById('accountSearchInput');
                const clearBtn = document.getElementById('btnClearAccount');
                if (hiddenAcc) hiddenAcc.value = newAccount.id;
                if (searchInput) {
                    searchInput.value = newAccount.name;
                    searchInput.classList.remove('is-invalid');
                }
                if (clearBtn) clearBtn.classList.remove('d-none');
                if (typeof onAccountSelected === 'function') {
                    onAccountSelected(newAccount);
                }
            }

            // Ensure focus lands smoothly on the voucher Amount field after modal backdrop clears
            setTimeout(function() {
                const amtInput = document.getElementById('voucherAmountInput');
                if (amtInput) {
                    amtInput.focus();
                    amtInput.select();
                }
            }, 250);
        } catch (err) {
            console.error('Quick account creation error:', err);
            alertEl.textContent = 'Network or server error occurred. Please try again.';
            alertEl.classList.remove('d-none');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
        }
    });
});
</script>
