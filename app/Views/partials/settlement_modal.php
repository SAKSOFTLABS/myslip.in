<?php
/**
 * Reusable Multiple Payment Mode Settlement (Split Payment) Modal
 * Used in Sales Entry (`$settlementContext = 'sale'`) and Purchase Entry (`$settlementContext = 'purchase'`).
 *
 * Expected variables:
 *   - string $settlementContext ('sale' | 'purchase')
 *   - array  $settlementModes   (from VoucherSettlementService::getAvailablePaymentModes)
 *   - array  $existingSettlements (optional, for edit screens)
 */
$isSaleCtx = (($settlementContext ?? 'sale') === 'sale');
$headerBg = $isSaleCtx ? 'bg-primary text-white' : 'bg-warning text-dark';
$closeBtnClass = $isSaleCtx ? 'btn-close-white' : '';
$confirmBtnClass = $isSaleCtx ? 'btn-primary' : 'btn-warning text-dark';
$balanceLabel = $isSaleCtx ? 'Balance Due (Receivable)' : 'Balance Payable';
$partyRoleLabel = $isSaleCtx ? 'Customer Outstanding' : 'Supplier Payable';
$curr = \App\Core\Session::get('currency_symbol', '₹');
?>
<div class="modal fade" id="voucherSettlementModal" tabindex="-1" aria-labelledby="voucherSettlementModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header <?= $headerBg ?> py-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="voucherSettlementModalLabel">
                        <i class="bi bi-wallet2 me-2"></i><?= $isSaleCtx ? 'Sales Payment Settlement' : 'Purchase Payment Settlement' ?>
                    </h5>
                    <div class="small opacity-75">Distribute payment across one or more payment modes or leave balance as <?= $partyRoleLabel ?></div>
                </div>
                <button type="button" class="btn-close <?= $closeBtnClass ?>" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-3 p-md-4">
                <!-- Live KPI Summary Strip -->
                <div class="row g-2 mb-3 text-center">
                    <div class="col-6 col-md-4">
                        <div class="p-2 rounded border bg-light h-100">
                            <div class="text-muted small"><?= $isSaleCtx ? 'Invoice Total' : 'Purchase Total' ?></div>
                            <div class="fs-5 fw-bold text-dark"><?= e($curr) ?> <span id="swGrandTotal">0.00</span></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="p-2 rounded border bg-success-subtle h-100">
                            <div class="text-success small fw-semibold">Total Settled</div>
                            <div class="fs-5 fw-bold text-success"><?= e($curr) ?> <span id="swTotalSettled">0.00</span></div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="p-2 rounded border bg-danger-subtle h-100" id="swBalanceBox">
                            <div class="text-danger small fw-semibold" id="swBalanceTitle"><?= $balanceLabel ?></div>
                            <div class="fs-5 fw-bold text-danger" id="swBalanceAmountWrap"><?= e($curr) ?> <span id="swBalanceDue">0.00</span></div>
                        </div>
                    </div>
                </div>

                <!-- Excess Amount / Validation Alert -->
                <div id="swValidationAlert" class="alert alert-danger py-2 px-3 small d-none mb-3" role="alert"></div>

                <!-- Dynamic Payment Modes Input List -->
                <div class="table-responsive border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3" style="width: 48%;">Payment Mode &amp; Account</th>
                                <th class="text-end" style="width: 34%;">Amount (<?= e($curr) ?>)</th>
                                <th class="text-center" style="width: 18%;">Quick Fill</th>
                            </tr>
                        </thead>
                        <tbody id="swModesTableBody">
                            <?php foreach ($settlementModes as $idx => $mode): ?>
                            <tr class="sw-mode-row"
                                data-mode-key="<?= e($mode['key']) ?>"
                                data-payment-mode="<?= e($mode['payment_mode']) ?>"
                                data-mode-label="<?= e($mode['label']) ?>"
                                data-account-id="<?= (int)$mode['account_id'] ?>">
                                <td class="ps-3 py-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="bi <?= e($mode['icon']) ?> fs-5"></i>
                                        <div>
                                            <div class="fw-semibold text-dark"><?= e($mode['label']) ?></div>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($mode['account_name']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-2">
                                    <input type="number"
                                           class="form-control form-control-sm text-end fw-bold sw-amount-input"
                                           min="0"
                                           step="0.01"
                                           placeholder="0.00"
                                           inputmode="decimal"
                                           data-enter-skip="true"
                                           data-sw-index="<?= (int)$idx ?>"
                                           value="">
                                </td>
                                <td class="text-center py-2">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2 sw-fill-rem-btn"
                                            title="Fill remaining balance into <?= e($mode['label']) ?>">
                                        <i class="bi bi-lightning-charge-fill"></i> Fill
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2">
                    <div class="small text-muted">
                        <i class="bi bi-keyboard me-1"></i> Press <kbd>Enter</kbd> to move across payment modes &bull; <kbd>Esc</kbd> to cancel
                    </div>
                    <button type="button" class="btn btn-link btn-sm text-decoration-none text-danger p-0" id="swBtnClearAll">
                        <i class="bi bi-x-circle me-1"></i>Clear All
                    </button>
                </div>
            </div>

            <div class="modal-footer bg-light d-flex justify-content-between flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold" id="swBtnFullCredit">
                    <i class="bi bi-clock-history me-1"></i> Save as Full Credit (₹0 Paid)
                </button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn <?= $confirmBtnClass ?> fw-bold px-4" id="swBtnConfirmSave">
                        <i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const EXISTING_SETTLEMENTS = <?= json_encode(array_values($existingSettlements ?? [])) ?>;
    const IS_SALE = <?= $isSaleCtx ? 'true' : 'false' ?>;
    const CURR = <?= json_encode($curr) ?>;
    let swGrandTotal = 0;
    let swOnConfirmCallback = null;
    let swInitializedFromExisting = false;
    let swSubmitting = false;

    const modalEl = document.getElementById('voucherSettlementModal');
    if (!modalEl) return;

    const totalEl = document.getElementById('swGrandTotal');
    const settledEl = document.getElementById('swTotalSettled');
    const balanceEl = document.getElementById('swBalanceDue');
    const balanceBox = document.getElementById('swBalanceBox');
    const balanceTitle = document.getElementById('swBalanceTitle');
    const balanceAmtWrap = document.getElementById('swBalanceAmountWrap');
    const alertEl = document.getElementById('swValidationAlert');
    const btnConfirm = document.getElementById('swBtnConfirmSave');
    const btnFullCredit = document.getElementById('swBtnFullCredit');
    const btnClear = document.getElementById('swBtnClearAll');

    function getRows() {
        return Array.from(modalEl.querySelectorAll('.sw-mode-row'));
    }

    function getInputs() {
        return Array.from(modalEl.querySelectorAll('.sw-amount-input'));
    }

    function parseAmt(val) {
        const s = String(val ?? '').trim();
        if (s === '') return 0;
        const n = parseFloat(s);
        return isNaN(n) ? NaN : Math.round(n * 100) / 100;
    }

    function recalculate() {
        let totalSettled = 0;
        let hasNegative = false;
        let hasInvalid = false;

        getInputs().forEach(inp => {
            const v = parseAmt(inp.value);
            if (isNaN(v)) {
                hasInvalid = true;
                inp.classList.add('is-invalid');
            } else if (v < 0) {
                hasNegative = true;
                inp.classList.add('is-invalid');
            } else {
                inp.classList.remove('is-invalid');
                totalSettled = Math.round((totalSettled + v) * 100) / 100;
            }
        });

        const diff = Math.round((swGrandTotal - totalSettled) * 100) / 100;
        const excess = diff < -0.005 ? Math.abs(diff) : 0;
        const balance = diff > 0.005 ? diff : 0;

        totalEl.textContent = swGrandTotal.toFixed(2);
        settledEl.textContent = totalSettled.toFixed(2);

        if (excess > 0) {
            balanceBox.className = 'p-2 rounded border bg-danger text-white h-100';
            balanceTitle.className = 'small fw-semibold text-white';
            balanceTitle.textContent = 'Excess Amount (Not Allowed)';
            balanceAmtWrap.className = 'fs-5 fw-bold text-white';
            balanceEl.textContent = excess.toFixed(2);
        } else if (balance > 0) {
            balanceBox.className = 'p-2 rounded border bg-danger-subtle h-100';
            balanceTitle.className = 'text-danger small fw-semibold';
            balanceTitle.textContent = IS_SALE ? 'Balance Due (Receivable)' : 'Balance Payable';
            balanceAmtWrap.className = 'fs-5 fw-bold text-danger';
            balanceEl.textContent = balance.toFixed(2);
        } else {
            balanceBox.className = 'p-2 rounded border bg-success-subtle h-100';
            balanceTitle.className = 'text-success small fw-semibold';
            balanceTitle.textContent = 'Fully Settled';
            balanceAmtWrap.className = 'fs-5 fw-bold text-success';
            balanceEl.textContent = '0.00';
        }

        let errMsg = '';
        if (hasInvalid) {
            errMsg = 'Please enter valid numeric amounts.';
        } else if (hasNegative) {
            errMsg = 'Payment amounts cannot be negative.';
        } else if (excess > 0) {
            errMsg = `Total settled (${CURR}${totalSettled.toFixed(2)}) exceeds voucher total (${CURR}${swGrandTotal.toFixed(2)}) by ${CURR}${excess.toFixed(2)}.`;
        }

        if (errMsg) {
            alertEl.textContent = errMsg;
            alertEl.classList.remove('d-none');
            btnConfirm.disabled = true;
        } else {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
            btnConfirm.disabled = false;
        }

        return { totalSettled, balance, excess, valid: !errMsg };
    }

    function collectEntries() {
        const entries = [];
        getRows().forEach(row => {
            const inp = row.querySelector('.sw-amount-input');
            const amt = parseAmt(inp ? inp.value : '');
            if (!isNaN(amt) && amt > 0.004) {
                entries.push({
                    key: row.dataset.modeKey || '',
                    payment_mode: row.dataset.paymentMode || 'other',
                    mode_label: row.dataset.modeLabel || '',
                    account_id: row.dataset.accountId || '0',
                    amount: amt.toFixed(2),
                });
            }
        });
        return entries;
    }

    function finalizeAndSubmit(forceFullCredit) {
        if (swSubmitting) return;

        let entries = [];
        if (forceFullCredit) {
            getInputs().forEach(inp => { inp.value = ''; });
            recalculate();
            entries = [];
        } else {
            const state = recalculate();
            if (!state.valid) return;
            entries = collectEntries();
            if (entries.length === 0 && swGrandTotal > 0.005) {
                alertEl.textContent = 'Enter at least one payment amount, or click "Save as Full Credit (₹0 Paid)" to record the entire amount as outstanding.';
                alertEl.classList.remove('d-none');
                const firstInp = getInputs()[0];
                if (firstInp) firstInp.focus();
                return;
            }
        }

        swSubmitting = true;
        btnConfirm.disabled = true;
        btnFullCredit.disabled = true;
        btnConfirm.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

        if (typeof swOnConfirmCallback === 'function') {
            swOnConfirmCallback(entries);
        }
    }

    // Bind live recalculation & Enter navigation
    getInputs().forEach((inp, idx, arr) => {
        inp.addEventListener('input', recalculate);
        inp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                e.stopPropagation();
                if (idx + 1 < arr.length) {
                    arr[idx + 1].focus();
                    arr[idx + 1].select();
                } else {
                    btnConfirm.focus();
                }
            }
        });
    });

    // Quick Fill Remaining button on each payment mode row
    modalEl.querySelectorAll('.sw-fill-rem-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const row = this.closest('.sw-mode-row');
            const inp = row ? row.querySelector('.sw-amount-input') : null;
            if (!inp) return;
            const currentVal = parseAmt(inp.value) || 0;
            const state = recalculate();
            const otherSum = Math.max(0, Math.round((state.totalSettled - currentVal) * 100) / 100);
            const fillVal = Math.max(0, Math.round((swGrandTotal - otherSum) * 100) / 100);
            inp.value = fillVal > 0 ? fillVal.toFixed(2) : '';
            recalculate();
            inp.focus();
            inp.select();
        });
    });

    if (btnClear) {
        btnClear.addEventListener('click', function() {
            getInputs().forEach(inp => { inp.value = ''; });
            recalculate();
            const first = getInputs()[0];
            if (first) first.focus();
        });
    }

    btnConfirm.addEventListener('click', () => finalizeAndSubmit(false));
    btnFullCredit.addEventListener('click', () => finalizeAndSubmit(true));

    modalEl.addEventListener('shown.bs.modal', function() {
        const first = getInputs()[0];
        if (first) {
            first.focus();
            first.select();
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function() {
        swSubmitting = false;
        btnConfirm.disabled = false;
        btnFullCredit.disabled = false;
        btnConfirm.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save';
    });

    // Public opener called by Sales / Purchase submit functions when Settlement Window is enabled
    window.openVoucherSettlementModal = function(grandTotal, onConfirm, options) {
        swGrandTotal = Math.max(0, Math.round((parseFloat(grandTotal) || 0) * 100) / 100);
        swOnConfirmCallback = onConfirm;
        swSubmitting = false;
        btnConfirm.disabled = false;
        btnFullCredit.disabled = false;
        btnConfirm.innerHTML = (options && options.confirmLabel)
            ? options.confirmLabel
            : '<i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save';

        // Pre-populate existing settlements once on Edit screens
        if (!swInitializedFromExisting && Array.isArray(EXISTING_SETTLEMENTS) && EXISTING_SETTLEMENTS.length > 0) {
            swInitializedFromExisting = true;
            getInputs().forEach(inp => { inp.value = ''; });
            EXISTING_SETTLEMENTS.forEach(es => {
                const matchKey = (es.payment_mode || '') + ':' + (es.account_id || '');
                let targetRow = modalEl.querySelector(`.sw-mode-row[data-mode-key="${matchKey}"]`);
                if (!targetRow) {
                    targetRow = modalEl.querySelector(`.sw-mode-row[data-payment-mode="${es.payment_mode}"]`);
                }
                if (targetRow) {
                    const inp = targetRow.querySelector('.sw-amount-input');
                    if (inp) {
                        const prev = parseAmt(inp.value) || 0;
                        inp.value = (prev + (parseFloat(es.amount) || 0)).toFixed(2);
                    }
                }
            });
        }

        recalculate();
        const bsModal = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
        if (bsModal) {
            bsModal.show();
        }
    };
})();
</script>
