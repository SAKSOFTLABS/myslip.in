<?php
$isEdit = !empty($payment);
$formAction = $isEdit ? url('/vouchers/payments/update/' . $payment['id']) : url('/vouchers/payments/store');
$backUrl = $isEdit ? url('/vouchers/payments/view/' . $payment['id']) : url('/vouchers/payments');
$initialAccountId = $isEdit ? (int)($payment['resolved_account_id'] ?? $payment['expense_account_id'] ?? 0) : 0;
$initialAmount = $isEdit ? (float)($payment['amount'] ?? 0) : 0.00;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-credit-card-2-back me-1"></i> <?= $isEdit ? 'Edit Payment Voucher — ' . e($payment['payment_number']) : 'New Payment Voucher' ?>
        </h4>
        <span class="text-muted small"><?= $isEdit ? 'Modify payment details and automatically update cash/bank and account ledgers' : 'Record outward payment to any account head and update cash/bank ledgers' ?></span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $backUrl ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= $isEdit ? 'Back to Voucher' : 'Back to Payments' ?>
        </a>
        <button type="button" onclick="document.getElementById('paymentVoucherForm').requestSubmit()" class="btn btn-sm btn-primary fw-bold shadow-sm">
            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Payment (F8)' : 'Save Payment (F8)' ?>
        </button>
    </div>
</div>

<form id="paymentVoucherForm" action="<?= $formAction ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Main Voucher Header Card -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Account Head Selection (Type, Search & Select) -->
                <div class="col-md-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0" for="accountSearchInput">Paid To (Account Head) <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickAccountModal" title="Add New Ledger Account">
                            <i class="bi bi-plus-circle-fill text-primary me-1"></i> New Account
                        </button>
                    </div>

                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="account_id" id="accountSelect" value="<?= $initialAccountId ?: '' ?>" required>
                        <input type="hidden" name="vendor_id" id="vendorIdInput" value="<?= $isEdit && !empty($payment['vendor_id']) ? (int)$payment['vendor_id'] : '' ?>">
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
                            <button type="button" class="btn btn-primary fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickAccountModal" title="New Account">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="accountDropdownList"></div>
                    </div>
                    <div id="accountInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <!-- Payment Number -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= e($nextPaymentNumber ?? 'PAY-AUTO') ?>" readonly>
                </div>

                <!-- Payment Date -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment Date <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="paymentDate" class="form-control form-control-sm" value="<?= e($isEdit ? $payment['payment_date'] : date('Y-m-d')) ?>" required>
                </div>

                <!-- Paid From (Cash / Bank) -->
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Paid From (Cash / Bank) <span class="text-danger">*</span></label>
                    <select name="paid_from_account_id" id="paidFromAccountId" class="form-select form-select-sm" required>
                        <?php foreach ($cashBankAccounts as $cb): ?>
                            <option value="<?= $cb['id'] ?>"
                                    data-is-cash="<?= $cb['is_cash'] ? '1' : '0' ?>"
                                    <?= ($isEdit && (int)$payment['paid_from_account_id'] === (int)$cb['id']) ? 'selected' : '' ?>>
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
                            <input type="text" name="cheque_no" id="chequeNo" class="form-control form-control-sm" value="<?= e($isEdit ? ($payment['cheque_no'] ?? '') : '') ?>" placeholder="Cheque # if applicable">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">UTR / Transaction Reference</label>
                            <input type="text" name="utr_no" id="utrNo" class="form-control form-control-sm" value="<?= e($isEdit ? ($payment['utr_no'] ?? '') : '') ?>" placeholder="Bank UTR / IMPS / NEFT ref">
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small">Narration / Remarks</label>
                        <textarea name="notes" id="voucherNotes" class="form-control" rows="3" placeholder="Enter payment remarks, bill numbers, or purpose of payment..."><?= e($isEdit ? ($payment['notes'] ?? '') : '') ?></textarea>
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
                                    <td class="text-muted fw-semibold"><?= $isEdit ? 'Balance Before This Payment:' : 'Current Account Balance:' ?></td>
                                    <td class="text-end fw-bold fs-6">
                                        <span id="displayCurrentBalance" class="text-dark">₹ 0.00</span>
                                    </td>
                                </tr>
                                <tr class="border-top">
                                    <td class="align-middle fw-bold fs-6 text-dark py-2">
                                        Amount Paid (₹): <span class="text-danger">*</span>
                                    </td>
                                    <td class="text-end py-2">
                                        <div class="input-group input-group-sm justify-content-end ms-auto" style="max-width: 220px;">
                                            <span class="input-group-text bg-light fw-bold text-danger">₹</span>
                                            <input type="number"
                                                   name="amount"
                                                   id="voucherAmountInput"
                                                   class="form-control form-control-sm text-end fw-bold text-danger fs-5"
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
                                    <td class="text-muted fw-semibold">Balance After Payment:</td>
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
                        <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm" id="btnSubmitPayment">
                            <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Update Payment (F8)' : 'Save Payment (F8)' ?>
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

let selectedAccountNetSigned = 0; // base net balance BEFORE this payment (positive = DR, negative = CR)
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
    // Payment debits the selected account head => netSigned increases by enteredAmount
    const afterNet = selectedAccountNetSigned + enteredAmount;

    if (displayCurrent) {
        displayCurrent.textContent = formatSignedBalance(selectedAccountNetSigned);
        displayCurrent.className = selectedAccountNetSigned < 0 ? 'text-danger fw-bold' : 'text-dark fw-bold';
    }

    if (displayAfter) {
        displayAfter.textContent = formatSignedBalance(afterNet);
        displayAfter.className = afterNet < 0 ? 'text-danger fw-bold' : 'text-success fw-bold';
    }
}

function fillFullPayable() {
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && selectedAccountNetSigned < 0) {
        amountInput.value = Math.abs(selectedAccountNetSigned).toFixed(2);
        calculateVoucherBalances();
        amountInput.focus();
    }
}

function onAccountSelected(account) {
    if (!account) return;
    selectedAccountObj = account;
    let baseNet = parseFloat(account.net_signed || 0);
    // In edit mode, subtract the existing payment amount when viewing the originally saved account
    if (IS_EDIT_MODE && parseInt(account.id, 10) === INITIAL_ACCOUNT_ID) {
        baseNet -= INITIAL_VOUCHER_AMOUNT;
    }
    selectedAccountNetSigned = baseNet;

    const vendInput = document.getElementById('vendorIdInput');
    if (vendInput) vendInput.value = account.vendor_id ? account.vendor_id : '';

    const badgeEl = document.getElementById('accountInfoBadge');
    if (badgeEl) {
        const balText = formatSignedBalance(selectedAccountNetSigned);
        badgeEl.innerHTML = `
            <span class="badge bg-secondary-subtle text-secondary me-1">${escapeHtml(account.group_name || 'Account')}</span>
            ${account.mobile ? `<span class="me-2"><i class="bi bi-telephone me-1"></i>${escapeHtml(account.mobile)}</span>` : ''}
            ${account.gstin ? `<span class="me-2"><i class="bi bi-shield-check me-1"></i>GST: ${escapeHtml(account.gstin)}</span>` : ''}
            <span class="badge ${selectedAccountNetSigned < 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'} fw-bold me-1">
                Bal: ${balText}
            </span>
            ${selectedAccountNetSigned < 0 ? `
                <a href="javascript:void(0)" onclick="fillFullPayable()" class="badge bg-primary text-white text-decoration-none" title="Auto-fill full payable credit balance into Amount">
                    <i class="bi bi-lightning-fill me-1"></i> Settle Full Balance
                </a>
            ` : ''}
        `;
    }

    calculateVoucherBalances();

    // Auto-focus amount input for speedy entry (skip during initial edit hydration)
    const amountInput = document.getElementById('voucherAmountInput');
    if (!isInitialHydration && amountInput && !amountInput.value) {
        if (selectedAccountNetSigned < 0 && account.entity_type === 'vendor') {
            amountInput.value = Math.abs(selectedAccountNetSigned).toFixed(2);
            calculateVoucherBalances();
        }
        amountInput.focus();
        amountInput.select();
    }
}

function onAccountCleared() {
    selectedAccountObj = null;
    selectedAccountNetSigned = 0;
    const vendInput = document.getElementById('vendorIdInput');
    if (vendInput) vendInput.value = '';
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

    const paymentForm = document.getElementById('paymentVoucherForm');
    if (paymentForm) {
        paymentForm.addEventListener('submit', function(e) {
            const hiddenAcc = document.getElementById('accountSelect');
            const searchInput = document.getElementById('accountSearchInput');
            const paidFromSelect = document.getElementById('paidFromAccountId');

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

            if (paidFromSelect && parseInt(hiddenAcc.value, 10) === parseInt(paidFromSelect.value, 10)) {
                e.preventDefault();
                alert('Paid To account and Paid From account cannot be the same.');
                paidFromSelect.focus();
                return;
            }
        });
    }

    const formInputs = [
        'accountSearchInput',
        'paymentDate',
        'paidFromAccountId',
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
                    document.getElementById('btnSubmitPayment')?.click();
                }
            }
        });
    });

    // F8 or Ctrl+Enter to save payment (only when Quick Account modal is closed)
    document.addEventListener('keydown', function(e) {
        const quickModal = document.getElementById('quickAccountModal');
        if (quickModal && quickModal.classList.contains('show')) return;
        if (e.key === 'F8' || (e.ctrlKey && e.key === 'Enter')) {
            e.preventDefault();
            document.getElementById('paymentVoucherForm')?.requestSubmit();
        }
    });
});
</script>

<?php
\App\Core\View::partial('transactions.vouchers._quick_account_modal', [
    'modalAccent' => 'primary',
    'cashBankSelectId' => 'paidFromAccountId',
    'accountGroups' => $accountGroups ?? [],
    'companyId' => $companyId ?? \App\Core\Session::getCompanyId()
]);
?>
