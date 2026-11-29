<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-success">
            <i class="bi bi-cash-stack me-1"></i> New Customer Receipt
        </h4>
        <span class="text-muted small">Record customer inward payment, settle outstanding balances, and update cash/bank ledgers</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/vouchers/receipts') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Receipts
        </a>
        <button type="button" onclick="document.getElementById('receiptVoucherForm').requestSubmit()" class="btn btn-sm btn-success fw-bold shadow-sm">
            <i class="bi bi-check2-circle me-1"></i> Save Receipt (F8)
        </button>
    </div>
</div>

<form id="receiptVoucherForm" action="<?= url('/vouchers/receipts/store') ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Main Voucher Header Card -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Customer Selection (Type & Select with Quick Shortcut) -->
                <div class="col-md-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0">Received From (Customer) <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-success py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickCustomerModal" title="Add New Customer">
                            <i class="bi bi-plus-circle-fill text-success me-1"></i> New Customer
                        </button>
                    </div>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="customer_id" id="customerSelect" value="" required>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" 
                                   id="customerSearchInput" 
                                   class="form-control form-control-sm type-select-input" 
                                   placeholder="Type customer name, phone, or GSTIN..." 
                                   autocomplete="off" 
                                   autofocus 
                                   required>
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection d-none" id="btnClearCustomer" title="Clear customer">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-success fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickCustomerModal" title="Quick Add Customer">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="customerDropdownList"></div>
                    </div>
                    <div id="customerInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <!-- Receipt Number -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Receipt #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-success" value="<?= e($nextReceiptNumber ?? 'REC-AUTO') ?>" readonly>
                </div>

                <!-- Receipt Date -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Receipt Date <span class="text-danger">*</span></label>
                    <input type="date" name="receipt_date" id="receiptDate" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                </div>

                <!-- Deposit Into (Cash / Bank Account) -->
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Deposit Into (Cash / Bank Account) <span class="text-danger">*</span></label>
                    <select name="deposit_account_id" id="depositAccountId" class="form-select form-select-sm" required>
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
                            <input type="text" name="utr_no" id="utrNo" class="form-control form-control-sm" placeholder="e.g. Bank UTR / UPI Ref #">
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small">Narration / Remarks</label>
                        <textarea name="notes" id="voucherNotes" class="form-control" rows="3" placeholder="Enter receipt narration, invoice references, or settlement notes..."></textarea>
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
                                    <td class="text-muted fw-semibold">Current Outstanding Due:</td>
                                    <td class="text-end fw-bold fs-6 text-danger">
                                        ₹ <span id="displayOutstandingDue">0.00</span>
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
                                                   placeholder="0.00" 
                                                   required 
                                                   oninput="calculateVoucherBalances()">
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="text-muted fw-semibold">Remaining Due After Receipt:</td>
                                    <td class="text-end fw-bold fs-6">
                                        ₹ <span id="displayRemainingDue">0.00</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                        <a href="<?= url('/vouchers/receipts') ?>" class="btn btn-outline-secondary fw-semibold px-3">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-success fw-bold px-4 shadow-sm" id="btnSubmitReceipt">
                            <i class="bi bi-check2-circle me-1"></i> Save Receipt (F8)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Customer Modal -->
<div class="modal fade" id="quickCustomerModal" tabindex="-1" aria-labelledby="quickCustomerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fw-bold" id="quickCustomerModalLabel">
                    <i class="bi bi-person-plus-fill me-2"></i> Add New Customer
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickCustomerForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e($companyId ?? \App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickCustomerAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Customer / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="quickCustomerName" class="form-control form-control-sm" placeholder="e.g. Acme Corp / Rahul Sharma" required>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Phone</label>
                            <input type="tel" name="mobile" id="quickCustomerMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="quickCustomerGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State</label>
                            <select name="state" id="quickCustomerState" class="form-select form-select-sm" required>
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
                            <input type="email" name="email" id="quickCustomerEmail" class="form-control form-control-sm" placeholder="customer@example.com">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Billing Address</label>
                        <input type="text" name="address" id="quickCustomerAddress" class="form-control form-control-sm" placeholder="Street / Area / City">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickCustomer" class="btn btn-sm btn-success fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Customer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= asset('js/billing.js') ?>"></script>
<script>
window.AVAILABLE_CUSTOMERS = <?= json_encode($customers) ?>;
let selectedCustomerOutstanding = 0;

function calculateVoucherBalances() {
    const amountInput = document.getElementById('voucherAmountInput');
    const displayDue = document.getElementById('displayOutstandingDue');
    const displayRem = document.getElementById('displayRemainingDue');

    const enteredAmount = parseFloat(amountInput ? amountInput.value : 0) || 0;
    const remaining = Math.max(0, selectedCustomerOutstanding - enteredAmount);

    if (displayDue) {
        displayDue.textContent = selectedCustomerOutstanding.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    if (displayRem) {
        displayRem.textContent = remaining.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        displayRem.className = remaining > 0 ? 'text-danger fw-bold' : 'text-success fw-bold';
    }
}

function fillFullOutstanding() {
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && selectedCustomerOutstanding > 0) {
        amountInput.value = selectedCustomerOutstanding.toFixed(2);
        calculateVoucherBalances();
        amountInput.focus();
    }
}

function onCustomerSelected(customer) {
    if (!customer) return;
    const phone = customer.mobile || '';
    const state = customer.state || '';
    const gstin = customer.gstin || '';
    selectedCustomerOutstanding = parseFloat(customer.invoice_outstanding || 0);

    const badgeEl = document.getElementById('customerInfoBadge');
    if (badgeEl) {
        badgeEl.innerHTML = `
            <span class="me-2"><i class="bi bi-telephone me-1"></i> ${escapeHtml(phone || 'No phone')}</span>
            ${state ? `<span class="me-2"><i class="bi bi-geo-alt me-1"></i> ${escapeHtml(state)}</span>` : ''}
            ${gstin ? `<span class="me-2"><i class="bi bi-shield-check me-1"></i> GST: ${escapeHtml(gstin)}</span>` : ''}
            <span class="badge ${selectedCustomerOutstanding > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success'} fw-bold me-1">
                Due: ₹${selectedCustomerOutstanding.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
            </span>
            ${selectedCustomerOutstanding > 0 ? `
                <a href="javascript:void(0)" onclick="fillFullOutstanding()" class="badge bg-success text-white text-decoration-none" title="Auto-fill total outstanding into Amount">
                    <i class="bi bi-lightning-fill me-1"></i> Settle Full Due
                </a>
            ` : ''}
        `;
    }

    calculateVoucherBalances();

    // Auto-focus amount input for speedy entry
    const amountInput = document.getElementById('voucherAmountInput');
    if (amountInput && !amountInput.value) {
        if (selectedCustomerOutstanding > 0) {
            amountInput.value = selectedCustomerOutstanding.toFixed(2);
            calculateVoucherBalances();
        }
        amountInput.focus();
        amountInput.select();
    }
}

function onCustomerCleared() {
    selectedCustomerOutstanding = 0;
    const badgeEl = document.getElementById('customerInfoBadge');
    if (badgeEl) badgeEl.innerHTML = '';
    calculateVoucherBalances();
}

// Quick Customer Modal AJAX Creation
const quickCustomerModalEl = document.getElementById('quickCustomerModal');
if (quickCustomerModalEl) {
    quickCustomerModalEl.addEventListener('shown.bs.modal', function () {
        document.getElementById('quickCustomerName')?.focus();
    });
}

const quickCustomerForm = document.getElementById('quickCustomerForm');
if (quickCustomerForm) {
    quickCustomerForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const alertEl = document.getElementById('quickCustomerAlert');
        const submitBtn = document.getElementById('btnSubmitQuickCustomer');
        const originalBtnHtml = submitBtn.innerHTML;

        alertEl.classList.add('d-none');
        alertEl.textContent = '';
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Creating...';

        try {
            const formData = new FormData(this);
            const response = await fetch('<?= url('/customers/quick-store') ?>', {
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
                alertEl.textContent = res.error || res.message || 'Failed to create customer.';
                alertEl.classList.remove('d-none');
                return;
            }

            const customer = res.data;
            if (!customer) {
                alertEl.textContent = 'Unexpected server response.';
                alertEl.classList.remove('d-none');
                return;
            }

            // Prepend to available customers
            if (Array.isArray(window.AVAILABLE_CUSTOMERS)) {
                window.AVAILABLE_CUSTOMERS.unshift(customer);
            }

            // Auto-select in receipt form
            const customerSelect = document.getElementById('customerSelect');
            const customerSearchInput = document.getElementById('customerSearchInput');
            const btnClear = document.getElementById('btnClearCustomer');

            if (customerSelect) customerSelect.value = customer.id;
            if (customerSearchInput) customerSearchInput.value = customer.name + (customer.mobile ? ' (' + customer.mobile + ')' : '');
            if (btnClear) btnClear.classList.remove('d-none');

            onCustomerSelected(customer);

            // Hide modal & reset form
            const modalInstance = window.bootstrap?.Modal?.getInstance(quickCustomerModalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(quickCustomerModalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                quickCustomerModalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }
            quickCustomerForm.reset();
        } catch (err) {
            console.error('Quick customer creation error:', err);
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
        inputId: 'customerSearchInput',
        hiddenId: 'customerSelect',
        dropdownId: 'customerDropdownList',
        clearBtnId: 'btnClearCustomer',
        dataList: window.AVAILABLE_CUSTOMERS,
        entityType: 'customer',
        onSelect: onCustomerSelected,
        onClear: onCustomerCleared
    });

    const formInputs = [
        'customerSearchInput',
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
                const dropdown = document.getElementById('customerDropdownList');
                if (id === 'customerSearchInput' && dropdown && !dropdown.classList.contains('d-none')) {
                    // Let autocomplete handle enter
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

    // F8 or Ctrl+Enter to save receipt
    document.addEventListener('keydown', function(e) {
        if (e.key === 'F8' || (e.ctrlKey && e.key === 'Enter')) {
            e.preventDefault();
            document.getElementById('receiptVoucherForm')?.requestSubmit();
        }
    });
});
</script>
