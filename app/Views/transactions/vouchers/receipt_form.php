<?php
$isEdit = !empty($receipt);
$formAction = $isEdit ? url('/vouchers/receipts/update/' . $receipt['id']) : url('/vouchers/receipts/store');
$backUrl = $isEdit ? url('/vouchers/receipts/view/' . $receipt['id']) : url('/vouchers/receipts');
$initialAccountId = $isEdit ? (int)($receipt['resolved_account_id'] ?? $receipt['account_id'] ?? 0) : 0;
$initialAmount = $isEdit ? (float)($receipt['amount'] ?? 0) : 0.00;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-success">
            <i class="bi bi-cash-stack me-1"></i> <?= $isEdit ? 'Edit Receipt Voucher — ' . e($receipt['receipt_number']) : 'New Receipt Voucher' ?>
        </h4>
        <span class="text-muted small"><?= $isEdit ? 'Modify receipt details and automatically update cash/bank and account ledgers' : 'Record inward receipt from any account head and update cash/bank ledgers' ?></span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= $isEdit ? 'Back to Voucher' : 'Back to Receipts' ?>
        </a>
        <button type="button" onclick="document.getElementById('receiptVoucherForm').requestSubmit()" class="btn btn-sm btn-success fw-bold shadow-sm">
            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Receipt (F8)' : 'Save Receipt (F8)' ?>
        </button>
    </div>
</div>

<form id="receiptVoucherForm" action="<?= $formAction ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Main Voucher Header Card -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Account Head Selection (Type, Search & Select) -->
                <div class="col-md-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0" for="accountSearchInput">Received From (Account Head) <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickAccountModal" title="Add New Ledger Account">
                            <i class="bi bi-plus-circle-fill text-success me-1"></i> New Account
                        </button>
                    </div>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="account_id" id="accountSelect" value="<?= $initialAccountId ?: '' ?>" required>
                        <input type="hidden" name="customer_id" id="customerIdInput" value="<?= $isEdit && !empty($receipt['customer_id']) ? (int)$receipt['customer_id'] : '' ?>">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text"
                                   id="accountSearchInput"
                                   class="form-control form-control-sm type-select-input"
                                   placeholder="Type account name, group, phone, or GSTIN..."
                                   autocomplete="off"
                                   <?= $isEdit ? '' : 'autofocus' ?>
                                   required>
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection d-none" id="btnClearAccount" title="Clear account">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-success fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickAccountModal" title="New Account">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="accountDropdownList"></div>
                    </div>
                    <div id="accountInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <!-- Receipt Number -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Receipt #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-success" value="<?= e($nextReceiptNumber ?? 'REC-AUTO') ?>" readonly>
                </div>

                <!-- Receipt Date -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Receipt Date <span class="text-danger">*</span></label>
                    <input type="date" name="receipt_date" id="receiptDate" class="form-control form-control-sm" value="<?= e($isEdit ? $receipt['receipt_date'] : date('Y-m-d')) ?>" required>
                </div>

                <!-- Deposit Into (Cash / Bank Account) -->
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Deposit Into (Cash / Bank Account) <span class="text-danger">*</span></label>
                    <select name="deposit_account_id" id="depositAccountId" class="form-select form-select-sm" required>
                        <?php foreach ($cashBankAccounts as $cb): ?>
                            <option value="<?= $cb['id'] ?>"
                                    data-is-cash="<?= $cb['is_cash'] ? '1' : '0' ?>"
                                    <?= ($isEdit && (int)$receipt['deposit_account_id'] === (int)$cb['id']) ? 'selected' : '' ?>>
                                <?= $cb['is_cash'] ? '💵 ' : '🏦 ' ?><?= e($cb['account_name']) ?> (<?= $cb['is_cash'] ? 'Cash' : 'Bank' ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Details & Totals Summary Grid -->
    <div class="row g-3">
        <!-- Left: Cheque/UTR Reference & Narration -->
        <div class="col-lg-7">
            <div class="card-custom h-100">
                <div class="card-body p-3">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Cheque Number</label>
                            <input type="text" name="cheque_no" id="chequeNo" class="form-control form-control-sm" value="<?= e($isEdit ? ($receipt['cheque_no'] ?? '') : '') ?>" placeholder="Cheque # if applicable">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">UTR / Transaction Reference</label>
                            <input type="text" name="utr_no" id="utrNo" class="form-control form-control-sm" value="<?= e($isEdit ? ($receipt['utr_no'] ?? '') : '') ?>" placeholder="e.g. Bank UTR / UPI Ref #">
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small">Narration / Remarks</label>
                        <textarea name="notes" id="voucherNotes" class="form-control" rows="3" placeholder="Enter receipt narration, invoice references, or settlement notes..."><?= e($isEdit ? ($receipt['notes'] ?? '') : '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Amount & Balance Summary Box -->
        <div class="col-lg-5">
            <div class="card-custom h-100">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <table class="table table-sm table-borderless mb-0">
                            <tbody>
                                <tr>
                                    <td class="text-muted fw-semibold"><?= $isEdit ? 'Balance Before This Receipt:' : 'Current Account Balance:' ?></td>
                                    <td class="text-end fw-bold fs-6">
                                        <span id="displayCurrentBalance" class="text-dark">₹ 0.00</span>
                                    </td>
                                </tr>
                                <tr class="border-top">
                                    <td class="align-middle fw-bold fs-6 text-dark py-2">
                                        Amount Received (₹): <span class="text-danger">*</span>
                                    </td>
                                    <td class="text-end py-2">
                                        <div class="input-group input-group-sm justify-content-end ms-auto" style="max-width: 220px;">
                                            <span class="input-group-text bg-light fw-bold text-success">₹</span>
                                            <input type="number"
                                                   name="amount"
                                                   id="voucherAmountInput"
                                                   class="form-control form-control-sm text-end fw-bold text-success fs-5"
                                                   step="0.01"
                                                   min="0.01"
                                                   value="<?= $isEdit ? number_format($initialAmount, 2, '.', '') : '' ?>"
                                                   placeholder="0.00"
                                                   required
                                                   oninput="calculateVoucherBalances()">
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted fw-semibold">Balance After Receipt:</td>
                                    <td class="text-end fw-bold fs-6">
                                        <span id="displayRemainingBalance" class="text-success">₹ 0.00</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                        <a href="<?= $backUrl ?>" class="btn btn-outline-secondary fw-semibold px-3">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-success fw-bold px-4 shadow-sm" id="btnSubmitReceipt">
                            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Receipt (F8)' : 'Save Receipt (F8)' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script src="<?= asset('js/billing.js') ?>?v=<?= time() ?>"></script>
<script>
window.AVAILABLE_ACCOUNTS = <?= json_encode($accountHeads) ?>;
const IS_EDIT_MODE = <?= $isEdit ? 'true' : 'false' ?>;
const INITIAL_ACCOUNT_ID = <?= (int)$initialAccountId ?>;
const INITIAL_VOUCHER_AMOUNT = <?= json_encode($initialAmount) ?>;

let selectedAccountNetSigned = 0; // base net balance BEFORE this receipt (positive = DR, negative = CR)
let selectedAccountObj = null;
let accountSearchApi = null;
let isInitialHydration = false;

function formatSignedBalance(netSigned) {
    const absVal = Math.abs(netSigned || 0);
    const formatted = '₹ ' + absVal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    if (absVal < 0.005) return '₹ 0.00';
    return formatted + (netSigned > 0 ? ' Dr' : ' Cr');
}

function calculateVoucherBalances() {
    const amountInput = document.getElementById('voucherAmountInput');
    const displayCurrent = document.getElementById('displayCurrentBalance');
    const displayAfter = document.getElementById('displayRemainingBalance');

    const enteredAmount = parseFloat(amountInput ? amountInput.value : 0) || 0;
    // Receipt credits the selected account head => netSigned decreases by enteredAmount
    const afterNet = selectedAccountNetSigned - enteredAmount;

    if (displayCurrent) {
        displayCurrent.textContent = formatSignedBalance(selectedAccountNetSigned);
        displayCurrent.className = selectedAccountNetSigned > 0 ? 'text-danger fw-bold' : 'text-dark fw-bold';
    }

    if (displayAfter) {
        displayAfter.textContent = formatSignedBalance(afterNet);
        displayAfter.className = afterNet > 0 ? 'text-danger fw-bold' : 'text-success fw-bold';
    }
}

function fillFullReceivable() {
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && selectedAccountNetSigned > 0) {
        amountInput.value = selectedAccountNetSigned.toFixed(2);
        calculateVoucherBalances();
        amountInput.focus();
    }
}

function onAccountSelected(account) {
    if (!account) return;
    selectedAccountObj = account;
    let baseNet = parseFloat(account.net_signed || 0);
    // In edit mode, add back the existing receipt amount when viewing the originally saved account
    if (IS_EDIT_MODE && parseInt(account.id, 10) === INITIAL_ACCOUNT_ID) {
        baseNet += INITIAL_VOUCHER_AMOUNT;
    }
    selectedAccountNetSigned = baseNet;

    const custInput = document.getElementById('customerIdInput');
    if (custInput) custInput.value = account.customer_id ? account.customer_id : '';

    const badgeEl = document.getElementById('accountInfoBadge');
    if (badgeEl) {
        const balText = formatSignedBalance(selectedAccountNetSigned);
        badgeEl.innerHTML = `
            <span class="badge bg-secondary-subtle text-secondary me-1">${escapeHtml(account.group_name || 'Account')}</span>
            ${account.mobile ? `<span class="me-2"><i class="bi bi-telephone me-1"></i>${escapeHtml(account.mobile)}</span>` : ''}
            ${account.gstin ? `<span class="me-2"><i class="bi bi-shield-check me-1"></i>GST: ${escapeHtml(account.gstin)}</span>` : ''}
            <span class="badge ${selectedAccountNetSigned > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'} fw-bold me-1">
                Bal: ${balText}
            </span>
            ${selectedAccountNetSigned > 0 ? `
                <a href="javascript:void(0)" onclick="fillFullReceivable()" class="badge bg-success text-white text-decoration-none" title="Auto-fill full debit balance into Amount">
                    <i class="bi bi-lightning-fill me-1"></i> Settle Full Balance
                </a>
            ` : ''}
        `;
    }

    calculateVoucherBalances();

    // Auto-focus amount input for speedy entry (skip during initial edit hydration)
    const amountInput = document.getElementById('voucherAmountInput');
    if (!isInitialHydration && amountInput && !amountInput.value) {
        if (selectedAccountNetSigned > 0 && account.entity_type === 'customer') {
            amountInput.value = selectedAccountNetSigned.toFixed(2);
            calculateVoucherBalances();
        }
        amountInput.focus();
        amountInput.select();
    }
}

function onAccountCleared() {
    selectedAccountObj = null;
    selectedAccountNetSigned = 0;
    const custInput = document.getElementById('customerIdInput');
    if (custInput) custInput.value = '';
    const badgeEl = document.getElementById('accountInfoBadge');
    if (badgeEl) badgeEl.innerHTML = '';
    calculateVoucherBalances();
}

document.addEventListener('DOMContentLoaded', function() {
    accountSearchApi = initAccountSearch({
        inputId: 'accountSearchInput',
        hiddenId: 'accountSelect',
        dropdownId: 'accountDropdownList',
        clearBtnId: 'btnClearAccount',
        dataList: window.AVAILABLE_ACCOUNTS,
        onSelect: onAccountSelected,
        onClear: onAccountCleared
    });

    // Hydrate existing account in Edit Mode
    if (IS_EDIT_MODE && INITIAL_ACCOUNT_ID > 0 && accountSearchApi) {
        const initialAcc = window.AVAILABLE_ACCOUNTS.find(a => parseInt(a.id, 10) === INITIAL_ACCOUNT_ID);
        if (initialAcc) {
            isInitialHydration = true;
            accountSearchApi.selectAccount(initialAcc);
            isInitialHydration = false;
        }
    }

    const receiptForm = document.getElementById('receiptVoucherForm');
    if (receiptForm) {
        receiptForm.addEventListener('submit', function(e) {
            const hiddenAcc = document.getElementById('accountSelect');
            const searchInput = document.getElementById('accountSearchInput');
            const depositSelect = document.getElementById('depositAccountId');

            if (!hiddenAcc.value && accountSearchApi && searchInput) {
                const exact = accountSearchApi.findExactMatch(searchInput.value);
                if (exact) {
                    accountSearchApi.selectAccount(exact);
                }
            }

            if (!hiddenAcc.value) {
                e.preventDefault();
                searchInput.classList.add('is-invalid');
                searchInput.focus();
                searchInput.dispatchEvent(new Event('focus'));
                return;
            }

            if (depositSelect && parseInt(hiddenAcc.value, 10) === parseInt(depositSelect.value, 10)) {
                e.preventDefault();
                alert('Received From account and Deposit Into account cannot be the same.');
                depositSelect.focus();
                return;
            }
        });
    }

    const formInputs = [
        'accountSearchInput',
        'receiptDate',
        'depositAccountId',
        'chequeNo',
        'utrNo',
        'voucherNotes',
        'voucherAmountInput'
    ];

    formInputs.forEach((id, index) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                const dropdown = document.getElementById('accountDropdownList');
                if (id === 'accountSearchInput' && dropdown && !dropdown.classList.contains('d-none')) {
                    return;
                }
                e.preventDefault();
                const nextId = formInputs[index + 1];
                if (nextId) {
                    const nextEl = document.getElementById(nextId);
                    if (nextEl) {
                        nextEl.focus();
                        if (typeof nextEl.select === 'function') nextEl.select();
                    }
                } else {
                    document.getElementById('btnSubmitReceipt')?.click();
                }
            }
        });
    });

    // F8 or Ctrl+Enter to save receipt (only when Quick Account modal is closed)
    document.addEventListener('keydown', function(e) {
        const quickModal = document.getElementById('quickAccountModal');
        if (quickModal && quickModal.classList.contains('show')) return;
        if (e.key === 'F8' || (e.ctrlKey && e.key === 'Enter')) {
            e.preventDefault();
            document.getElementById('receiptVoucherForm')?.requestSubmit();
        }
    });
});
</script>

<?php
\App\Core\View::partial('transactions.vouchers._quick_account_modal', [
    'modalAccent' => 'success',
    'cashBankSelectId' => 'depositAccountId',
    'accountGroups' => $accountGroups ?? [],
    'companyId' => $companyId ?? \App\Core\Session::getCompanyId()
]);
?>
