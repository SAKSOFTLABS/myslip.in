<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-credit-card-2-back me-1"></i> New Payment Voucher
        </h4>
        <span class="text-muted small">Record outward payments to suppliers or direct expense accounts, settle bills, and update ledgers</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/vouchers/payments') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Payments
        </a>
        <button type="button" onclick="document.getElementById('paymentVoucherForm').requestSubmit()" class="btn btn-sm btn-primary fw-bold shadow-sm">
            <i class="bi bi-check2-circle me-1"></i> Save Payment (F8)
        </button>
    </div>
</div>

<form id="paymentVoucherForm" action="<?= url('/vouchers/payments/store') ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Main Voucher Header Card -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Payee Selection (Vendor Type & Select vs Direct Expense) -->
                <div class="col-md-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <div class="btn-group btn-group-sm" role="group">
                            <input type="radio" class="btn-check" name="payee_type" id="payeeVendor" value="vendor" checked onchange="togglePayeeType('vendor')">
                            <label class="btn btn-outline-primary btn-xs py-0 px-2 fw-semibold" for="payeeVendor">
                                <i class="bi bi-building me-1"></i> Supplier / Vendor
                            </label>
                            <input type="radio" class="btn-check" name="payee_type" id="payeeExpense" value="expense" onchange="togglePayeeType('expense')">
                            <label class="btn btn-outline-secondary btn-xs py-0 px-2 fw-semibold" for="payeeExpense">
                                <i class="bi bi-wallet2 me-1"></i> Direct Expense
                            </label>
                        </div>

                        <div id="vendorQuickAddBtnWrapper">
                            <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickVendorModal" title="Add New Supplier / Vendor">
                                <i class="bi bi-plus-circle-fill text-primary me-1"></i> New Vendor
                            </button>
                        </div>
                    </div>

                    <!-- Vendor Search Input Container -->
                    <div id="vendorSelectSection">
                        <div class="type-select-wrapper position-relative">
                            <input type="hidden" name="vendor_id" id="vendorSelect" value="">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" 
                                       id="vendorSearchInput" 
                                       class="form-control form-control-sm type-select-input" 
                                       placeholder="Type vendor name, phone, or GSTIN..." 
                                       autocomplete="off" 
                                       autofocus>
                                <button type="button" class="btn btn-outline-secondary btn-clear-selection d-none" id="btnClearVendor" title="Clear vendor">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                                <button type="button" class="btn btn-primary fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickVendorModal" title="Quick Add Vendor">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                            <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="vendorDropdownList"></div>
                        </div>
                        <div id="vendorInfoBadge" class="small mt-1 text-muted"></div>
                    </div>

                    <!-- Direct Expense Select Container -->
                    <div id="expenseSelectSection" class="d-none">
                        <select name="expense_account_id" id="expenseSelect" class="form-select form-select-sm">
                            <option value="">-- Choose Expense Account --</option>
                            <?php foreach ($expenseAccounts as $acc): ?>
                                <option value="<?= $acc['id'] ?>"><?= e($acc['account_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="small text-muted mt-1">Select the nominal or expense account for this voucher.</div>
                    </div>
                </div>

                <!-- Payment Number -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= e($nextPaymentNumber ?? 'PAY-AUTO') ?>" readonly>
                </div>

                <!-- Payment Date -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment Date <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="paymentDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                </div>

                <!-- Paid From (Cash / Bank) -->
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Paid From (Cash / Bank) <span class="text-danger">*</span></label>
                    <select name="paid_from_account_id" id="paidFromAccountId" class="form-select form-select-sm" required>
                        <?php foreach ($cashBankAccounts as $cb): ?>
                            <option value="<?= $cb['id'] ?>" data-is-cash="<?= $cb['is_cash'] ? '1' : '0' ?>">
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
                            <input type="text" name="cheque_no" id="chequeNo" class="form-control form-control-sm" placeholder="Cheque # if applicable">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">UTR / Transaction Reference</label>
                            <input type="text" name="utr_no" id="utrNo" class="form-control form-control-sm" placeholder="Bank UTR / IMPS / NEFT ref">
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small">Narration / Remarks</label>
                        <textarea name="notes" id="voucherNotes" class="form-control" rows="3" placeholder="Enter payment remarks, bill numbers, or purpose of payment..."></textarea>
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
                                <tr id="outstandingRow">
                                    <td class="text-muted fw-semibold">Current Outstanding Payable:</td>
                                    <td class="text-end fw-bold fs-6 text-danger">
                                        ₹ <span id="displayOutstandingPayable">0.00</span>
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
                                                   placeholder="0.00" 
                                                   required 
                                                   oninput="calculateVoucherBalances()">
                                        </div>
                                    </td>
                                </tr>
                                <tr id="remainingRow">
                                    <td class="text-muted fw-semibold">Remaining Payable After Voucher:</td>
                                    <td class="text-end fw-bold fs-6">
                                        ₹ <span id="displayRemainingPayable">0.00</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                        <a href="<?= url('/vouchers/payments') ?>" class="btn btn-outline-secondary fw-semibold px-3">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm" id="btnSubmitPayment">
                            <i class="bi bi-check2-circle me-1"></i> Save Payment (F8)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Vendor Modal -->
<div class="modal fade" id="quickVendorModal" tabindex="-1" aria-labelledby="quickVendorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="quickVendorModalLabel">
                    <i class="bi bi-person-plus-fill me-2"></i> Add New Supplier / Vendor
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickVendorForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e($companyId ?? \App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickVendorAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Supplier / Vendor Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="quickVendorName" class="form-control form-control-sm" placeholder="e.g. Reliance Logistics / Apex Supplies" required>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Phone</label>
                            <input type="tel" name="mobile" id="quickVendorMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="quickVendorGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State</label>
                            <select name="state" id="quickVendorState" class="form-select form-select-sm" required>
                                <option value="Kerala">Kerala</option>
                                <option value="Maharashtra" selected>Maharashtra</option>
                                <option value="Tamil Nadu">Tamil Nadu</option>
                                <option value="Karnataka">Karnataka</option>
                                <option value="Delhi">Delhi</option>
                                <option value="Gujarat">Gujarat</option>
                                <option value="Uttar Pradesh">Uttar Pradesh</option>
                                <option value="West Bengal">West Bengal</option>
                                <option value="Rajasthan">Rajasthan</option>
                                <option value="Telangana">Telangana</option>
                                <option value="Andhra Pradesh">Andhra Pradesh</option>
                                <option value="Madhya Pradesh">Madhya Pradesh</option>
                                <option value="Punjab">Punjab</option>
                                <option value="Haryana">Haryana</option>
                                <option value="Bihar">Bihar</option>
                                <option value="Odisha">Odisha</option>
                                <option value="Assam">Assam</option>
                                <option value="Goa">Goa</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email Address</label>
                            <input type="email" name="email" id="quickVendorEmail" class="form-control form-control-sm" placeholder="vendor@example.com">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Vendor Address</label>
                        <input type="text" name="address" id="quickVendorAddress" class="form-control form-control-sm" placeholder="Street / Area / City">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickVendor" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Vendor
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= asset('js/billing.js') ?>"></script>
<script>
window.AVAILABLE_VENDORS = <?= json_encode($vendors) ?>;
let selectedVendorPayable = 0;
let currentPayeeType = 'vendor';

function togglePayeeType(type) {
    currentPayeeType = type;
    const vendorSection = document.getElementById('vendorSelectSection');
    const expenseSection = document.getElementById('expenseSelectSection');
    const quickAddBtn = document.getElementById('vendorQuickAddBtnWrapper');
    const outstandingRow = document.getElementById('outstandingRow');
    const remainingRow = document.getElementById('remainingRow');
    const vendorInput = document.getElementById('vendorSelect');
    const expenseInput = document.getElementById('expenseSelect');

    if (type === 'vendor') {
        vendorSection?.classList.remove('d-none');
        expenseSection?.classList.add('d-none');
        quickAddBtn?.classList.remove('d-none');
        outstandingRow?.classList.remove('d-none');
        remainingRow?.classList.remove('d-none');
        if (expenseInput) expenseInput.value = '';
        calculateVoucherBalances();
        document.getElementById('vendorSearchInput')?.focus();
    } else {
        vendorSection?.classList.add('d-none');
        expenseSection?.classList.remove('d-none');
        quickAddBtn?.classList.add('d-none');
        outstandingRow?.classList.add('d-none');
        remainingRow?.classList.add('d-none');
        if (vendorInput) vendorInput.value = '';
        selectedVendorPayable = 0;
        calculateVoucherBalances();
        expenseInput?.focus();
    }
}

function calculateVoucherBalances() {
    const amountInput = document.getElementById('voucherAmountInput');
    const displayPayable = document.getElementById('displayOutstandingPayable');
    const displayRem = document.getElementById('displayRemainingPayable');

    const enteredAmount = parseFloat(amountInput ? amountInput.value : 0) || 0;
    const remaining = Math.max(0, selectedVendorPayable - enteredAmount);

    if (displayPayable) {
        displayPayable.textContent = selectedVendorPayable.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    if (displayRem) {
        displayRem.textContent = remaining.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        displayRem.className = remaining > 0 ? 'text-danger fw-bold' : 'text-success fw-bold';
    }
}

function fillFullPayable() {
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && selectedVendorPayable > 0) {
        amountInput.value = selectedVendorPayable.toFixed(2);
        calculateVoucherBalances();
        amountInput.focus();
    }
}

function onVendorSelected(vendor) {
    if (!vendor) return;
    const phone = vendor.mobile || '';
    const state = vendor.state || '';
    const gstin = vendor.gstin || '';
    selectedVendorPayable = parseFloat(vendor.bill_outstanding || 0);

    const badgeEl = document.getElementById('vendorInfoBadge');
    if (badgeEl) {
        badgeEl.innerHTML = `
            <span class="me-2"><i class="bi bi-telephone me-1"></i> ${escapeHtml(phone || 'No phone')}</span>
            ${state ? `<span class="me-2"><i class="bi bi-geo-alt me-1"></i> ${escapeHtml(state)}</span>` : ''}
            ${gstin ? `<span class="me-2"><i class="bi bi-shield-check me-1"></i> GST: ${escapeHtml(gstin)}</span>` : ''}
            <span class="badge ${selectedVendorPayable > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'} fw-bold me-1">
                Payable: ₹${selectedVendorPayable.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
            </span>
            ${selectedVendorPayable > 0 ? `
                <a href="javascript:void(0)" onclick="fillFullPayable()" class="badge bg-primary text-white text-decoration-none" title="Auto-fill total payable into Amount">
                    <i class="bi bi-lightning-fill me-1"></i> Settle Full Payable
                </a>
            ` : ''}
        `;
    }

    calculateVoucherBalances();

    // Auto-focus amount input for speedy entry
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && !amountInput.value) {
        if (selectedVendorPayable > 0) {
            amountInput.value = selectedVendorPayable.toFixed(2);
            calculateVoucherBalances();
        }
        amountInput.focus();
        amountInput.select();
    }
}

function onVendorCleared() {
    selectedVendorPayable = 0;
    const badgeEl = document.getElementById('vendorInfoBadge');
    if (badgeEl) badgeEl.innerHTML = '';
    calculateVoucherBalances();
}

// Quick Vendor Modal AJAX Creation
const quickVendorModalEl = document.getElementById('quickVendorModal');
if (quickVendorModalEl) {
    quickVendorModalEl.addEventListener('shown.bs.modal', function () {
        document.getElementById('quickVendorName')?.focus();
    });
}

const quickVendorForm = document.getElementById('quickVendorForm');
if (quickVendorForm) {
    quickVendorForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const alertEl = document.getElementById('quickVendorAlert');
        const submitBtn = document.getElementById('btnSubmitQuickVendor');
        const originalBtnHtml = submitBtn.innerHTML;

        alertEl.classList.add('d-none');
        alertEl.textContent = '';
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Creating...';

        try {
            const formData = new FormData(this);
            const response = await fetch('<?= url('/vendors/quick-store') ?>', {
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
                alertEl.textContent = 'Server response error: ' + (text.substring(0, 100) || 'Unknown response');
                alertEl.classList.remove('d-none');
                return;
            }

            if (!res.success) {
                alertEl.textContent = res.error || res.message || 'Failed to create vendor.';
                alertEl.classList.remove('d-none');
                return;
            }

            const vendor = res.data;
            if (!vendor) {
                alertEl.textContent = 'Unexpected server response.';
                alertEl.classList.remove('d-none');
                return;
            }

            // Prepend to available vendors
            if (Array.isArray(window.AVAILABLE_VENDORS)) {
                window.AVAILABLE_VENDORS.unshift(vendor);
            }

            // Auto-select in payment form
            const vendorSelect = document.getElementById('vendorSelect');
            const vendorSearchInput = document.getElementById('vendorSearchInput');
            const btnClear = document.getElementById('btnClearVendor');

            if (vendorSelect) vendorSelect.value = vendor.id;
            if (vendorSearchInput) vendorSearchInput.value = vendor.name + (vendor.mobile ? ' (' + vendor.mobile + ')' : '');
            if (btnClear) btnClear.classList.remove('d-none');

            onVendorSelected(vendor);

            // Hide modal & reset form
            const modalInstance = window.bootstrap?.Modal?.getInstance(quickVendorModalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(quickVendorModalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                quickVendorModalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }
            quickVendorForm.reset();
        } catch (err) {
            console.error('Quick vendor creation error:', err);
            alertEl.textContent = 'Network or server error occurred. Please try again.';
            alertEl.classList.remove('d-none');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
        }
    });
}

// Enter Key navigation between input fields like POS/billing
document.addEventListener('DOMContentLoaded', function() {
    initEntitySearch({
        inputId: 'vendorSearchInput',
        hiddenId: 'vendorSelect',
        dropdownId: 'vendorDropdownList',
        clearBtnId: 'btnClearVendor',
        dataList: window.AVAILABLE_VENDORS,
        entityType: 'vendor',
        onSelect: onVendorSelected,
        onClear: onVendorCleared
    });

    const formInputs = [
        'vendorSearchInput',
        'expenseSelect',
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
                const dropdown = document.getElementById('vendorDropdownList');
                if (id === 'vendorSearchInput' && dropdown && !dropdown.classList.contains('d-none')) {
                    // Let autocomplete handle enter
                    return;
                }
                e.preventDefault();
                let nextIdx = index + 1;
                while (nextIdx < formInputs.length) {
                    const nextEl = document.getElementById(formInputs[nextIdx]);
                    if (nextEl && nextEl.offsetParent !== null) {
                        nextEl.focus();
                        if (typeof nextEl.select === 'function') nextEl.select();
                        break;
                    }
                    nextIdx++;
                }
                if (nextIdx >= formInputs.length) {
                    document.getElementById('btnSubmitPayment')?.click();
                }
            }
        });
    });

    // F8 or Ctrl+Enter to save payment
    document.addEventListener('keydown', function(e) {
        if (e.key === 'F8' || (e.ctrlKey && e.key === 'Enter')) {
            e.preventDefault();
            document.getElementById('paymentVoucherForm')?.requestSubmit();
        }
    });
});
</script>
