<?php
/**
 * Dedicated Barcode-Based Sales POS Window
 * Fast retail billing optimized for continuous USB/Bluetooth barcode scanning & keyboard operation.
 * Reuses existing SalesController::store(), Settlement Window, Quick Customer creation & Bill Adjustments.
 */
$curr = \App\Core\Session::get('currency_symbol', '₹') ?? '₹';
if ($curr === '' || str_contains($curr, 'Ô') || str_contains($curr, 'â') || str_contains($curr, 'Ã')) {
    $curr = '₹';
}
$collectGst = !empty($gstEnabled) && empty($isCompositionSale);
$showDiscAmount = !empty($enableItemDiscount) && !empty($canApplyDiscount);
$showDiscPct = !empty($enableItemDiscountPercent) && !empty($canApplyDiscount);
$showAnyDiscount = $showDiscAmount || $showDiscPct;
$taxInclusiveActive = $collectGst && !empty($taxInclusive);
?>
<style>
.pos-shell { display: flex; flex-direction: column; gap: 12px; }
.pos-scanner-card {
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    border-radius: 12px;
    padding: 14px 16px;
    color: #ffffff;
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.16);
}
.pos-scan-input {
    font-size: 1.15rem !important;
    font-weight: 600;
    letter-spacing: 0.02em;
    padding: 11px 14px !important;
    border: 2px solid #38bdf8 !important;
    box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.2) !important;
}
.pos-scan-input:focus {
    border-color: #22d3ee !important;
    box-shadow: 0 0 0 4px rgba(34, 211, 238, 0.32) !important;
}
.pos-search-dropdown {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    background: #ffffff;
    color: #0f172a;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    max-height: 310px;
    overflow-y: auto;
    z-index: 1050;
}
.pos-search-item {
    padding: 8px 12px;
    border-bottom: 1px solid #f1f5f9;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}
.pos-search-item:hover, .pos-search-item.active { background: #eff6ff; }
.pos-grid-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
.pos-table thead th {
    font-size: 0.74rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #475569;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}
.pos-table tbody td { vertical-align: middle; font-size: 0.88rem; }
.pos-table tbody tr.pos-row-flash { animation: posRowFlash 0.9s ease; }
@keyframes posRowFlash {
    0% { background-color: #dcfce7; }
    100% { background-color: transparent; }
}
.pos-qty-box { display: inline-flex; align-items: center; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; background: #fff; }
.pos-qty-box button { border: none; background: #f1f5f9; width: 26px; height: 28px; font-weight: 700; color: #0f172a; padding: 0; }
.pos-qty-box button:hover { background: #e2e8f0; }
.pos-qty-box input { width: 58px; height: 28px; border: none; text-align: center; font-weight: 700; font-size: 0.88rem; outline: none; }
.pos-summary-bar {
    position: sticky;
    bottom: 0;
    z-index: 20;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    padding: 12px 16px;
    box-shadow: 0 -4px 18px rgba(15, 23, 42, 0.08);
}
.pos-grand-total { font-size: 1.75rem; font-weight: 800; color: #1d4ed8; line-height: 1.05; }
#posCustomerModal .modal-body { overflow: visible; }
#posCustomerModal .type-select-dropdown {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    background: #ffffff;
    max-height: 280px;
    overflow-y: auto;
    z-index: 1080;
}
#posCustomerModal .type-select-option { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f1f5f9; }
#posCustomerModal .type-select-option:last-child { border-bottom: none; }
#posCustomerModal .type-select-option:hover,
#posCustomerModal .type-select-option.active { background: #eff6ff; }
#posSuccessModal .pos-success-action:focus {
    outline: none;
    box-shadow: 0 0 0 0.25rem rgba(37, 99, 235, 0.5) !important;
    transform: translateY(-1px);
}
.pos-kbd { background: rgba(255,255,255,0.14); color: #e2e8f0; padding: 1px 6px; border-radius: 4px; font-size: 0.7rem; font-family: monospace; }
</style>

<div class="pos-shell" id="salesPosRoot">
    <!-- Top Header & Document Info -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4 class="fw-bold mb-0 text-dark">
                <i class="bi bi-upc-scan text-primary me-2"></i>Sales POS
            </h4>
            <?php if (!empty($isCompositionSale)): ?>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Composition GST — Bill of Supply</span>
            <?php elseif ($taxInclusiveActive): ?>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Tax Inclusive</span>
            <?php elseif ($collectGst): ?>
                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">GST Tax Invoice</span>
            <?php else: ?>
                <span class="badge bg-secondary-subtle text-secondary-emphasis border">Non-GST</span>
            <?php endif; ?>
            <?php if (empty($barcodeEnabled)): ?>
                <span class="badge bg-light text-muted border" title="Sales POS works independently. Enable Barcode Configuration in Global Settings only if you need auto-generated barcode sequences/labels.">
                    <i class="bi bi-info-circle me-1"></i>Manual / Existing Barcodes
                </span>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="input-group input-group-sm" style="width: 175px;">
                <span class="input-group-text bg-light text-muted fw-semibold">#</span>
                <input type="text" id="posInvoiceNoPreview" class="form-control fw-bold text-primary bg-light" value="<?= e($nextInvoiceNumber) ?>" readonly title="Next invoice number preview">
            </div>
            <div class="input-group input-group-sm" style="width: 165px;">
                <span class="input-group-text bg-light text-muted"><i class="bi bi-calendar3"></i></span>
                <input type="date" id="posInvoiceDate" class="form-control fw-semibold" value="<?= date('Y-m-d') ?>" required>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="posBtnToggleSound" title="Toggle scan sound">
                <i class="bi bi-volume-up-fill" id="posSoundIcon"></i>
            </button>
            <a href="<?= url('/sales') ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-list-ul me-1"></i> Sales Register
            </a>
        </div>
    </div>

    <!-- Hero Continuous Barcode Scanner Input Bar (NO customer required before scanning!) -->
    <div class="pos-scanner-card">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-9 position-relative">
                <div class="input-group input-group-lg">
                    <span class="input-group-text bg-info text-dark fw-bold border-0">
                        <i class="bi bi-upc-scan me-1"></i> SCAN
                    </span>
                    <input type="text"
                           id="posBarcodeInput"
                           class="form-control pos-scan-input"
                           placeholder="Scan barcode and press Enter, or type item name to search..."
                           autocomplete="off"
                           autocapitalize="off"
                           spellcheck="false"
                           autofocus>
                    <button type="button" class="btn btn-light fw-semibold px-3" id="posBtnSearchItem" title="Search item manually (F4)">
                        <i class="bi bi-search me-1"></i> <span class="d-none d-sm-inline">Search</span>
                    </button>
                </div>
                <div id="posSearchDropdown" class="pos-search-dropdown shadow-lg d-none"></div>
            </div>
            <div class="col-12 col-lg-3 d-flex flex-wrap justify-content-lg-end gap-2 small">
                <span class="pos-kbd">F2 Scan</span>
                <span class="pos-kbd">F4 Search</span>
                <span class="pos-kbd">F9 Save &amp; Pay</span>
                <span class="pos-kbd">Esc Clear</span>
            </div>
        </div>
        <div id="posScanFeedback" class="mt-2 small d-none" role="status" aria-live="polite"></div>
    </div>

    <!-- Scanned Sales Item Grid -->
    <div class="pos-grid-card">
        <div class="table-responsive" style="min-height: 280px;">
            <table class="table table-hover pos-table mb-0" id="posItemsTable">
                <thead>
                    <tr>
                        <th class="ps-3" style="width: 38px;">#</th>
                        <th>Item Name</th>
                        <th style="width: 125px;">Barcode</th>
                        <th class="text-center" style="width: 145px;">Qty / Unit</th>
                        <th class="text-end" style="width: 115px;">Rate (<?= e($curr) ?>)</th>
                        <?php if ($showDiscPct): ?>
                            <th class="text-end" style="width: 82px;">Disc %</th>
                        <?php endif; ?>
                        <?php if ($showDiscAmount): ?>
                            <th class="text-end" style="width: 90px;">Disc (<?= e($curr) ?>)</th>
                        <?php endif; ?>
                        <?php if ($collectGst): ?>
                            <th class="text-center" style="width: 72px;">GST %</th>
                        <?php endif; ?>
                        <th class="text-end" style="width: 120px;">Amount (<?= e($curr) ?>)</th>
                        <th class="text-center pe-3" style="width: 52px;">Del</th>
                    </tr>
                </thead>
                <tbody id="posCartBody">
                    <tr id="posEmptyRow">
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="bi bi-upc-scan display-5 d-block mb-2 text-primary opacity-50"></i>
                            <div class="fw-semibold text-dark">Ready to scan!</div>
                            <div class="small">Point your barcode scanner at an item or press <kbd>F4</kbd> to search manually. Customer is selected when saving.</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($enableBillAdjustments)): ?>
        <!-- Reuse Existing Bill Adjustments Grid -->
        <div class="card-custom p-3">
            <?php
            $baVoucherType = 'sale';
            $baMasters = $billAdjustmentMasters ?? [];
            $baExisting = $existingAdjustments ?? [];
            require __DIR__ . '/../../partials/bill_adjustments_grid.php';
            ?>
        </div>
    <?php endif; ?>

    <!-- Sticky Bottom Summary & Action Bar -->
    <div class="pos-summary-bar">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-lg-7">
                <div class="d-flex flex-wrap gap-3 align-items-center small text-muted">
                    <div>Items: <strong class="text-dark fs-6" id="posSumItemCount">0</strong></div>
                    <div>Total Qty: <strong class="text-dark fs-6" id="posSumTotalQty">0</strong></div>
                    <div>Subtotal: <strong class="text-dark" id="posSumSubtotal"><?= e($curr) ?> 0.00</strong></div>
                    <?php if ($showAnyDiscount): ?>
                        <div>Discount: <strong class="text-danger" id="posSumDiscount"><?= e($curr) ?> 0.00</strong></div>
                    <?php endif; ?>
                    <div id="posSumAdjWrap" class="d-none">Adj: <strong class="text-dark" id="posSumAdj"><?= e($curr) ?> 0.00</strong></div>
                    <?php if ($collectGst): ?>
                        <div>GST: <strong class="text-dark" id="posSumGst"><?= e($curr) ?> 0.00</strong></div>
                    <?php endif; ?>
                    <div>Round Off: <strong class="text-dark" id="posSumRoundOff"><?= e($curr) ?> 0.00</strong></div>
                </div>
            </div>
            <div class="col-12 col-lg-5">
                <div class="d-flex flex-wrap align-items-center justify-content-lg-end gap-3">
                    <div class="text-end">
                        <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.05em;">Grand Total</div>
                        <div class="pos-grand-total" id="posSumGrandTotal"><?= e($curr) ?> 0.00</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-danger fw-semibold" id="posBtnClearBill" title="Clear current bill">
                            <i class="bi bi-trash3 me-1"></i> Clear
                        </button>
                        <button type="button" class="btn btn-primary btn-lg fw-bold px-4" id="posBtnSaveProceed" <?= empty($canCreateSale) ? 'disabled' : '' ?>>
                            <i class="bi bi-check2-circle me-1"></i> Save / Pay <span class="badge bg-white text-primary ms-1 small">F9</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Customer Selection Modal (Shown ONLY at Save Stage — Reuses exact Normal Sales Entry Customer Selector!) -->
<div class="modal fade" id="posCustomerModal" tabindex="-1" aria-labelledby="posCustomerModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="posCustomerModalLabel">
                        <i class="bi bi-person-check me-2"></i>Select Customer to Save Bill
                    </h5>
                    <div class="small opacity-75">Bill Total: <strong id="posCustModalTotal"><?= e($curr) ?> 0.00</strong> &bull; <span id="posCustModalItems">0 items</span></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div id="posCustModalAlert" class="alert alert-danger py-2 px-3 small d-none mb-2"></div>

                <!-- Exact Normal Sales Entry Type & Select Customer Component -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0" for="customerSearchInput">Customer <span class="text-danger">*</span></label>
                        <?php if (!empty($canCreateCustomer)): ?>
                        <span class="small text-muted">Type name &amp; press <kbd>Enter</kbd> to select or add new</span>
                        <?php endif; ?>
                    </div>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" id="customerSelect" value="">
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text"
                                   id="customerSearchInput"
                                   class="form-control type-select-input"
                                   placeholder="Type customer name, phone, or GSTIN..."
                                   autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection d-none" id="btnClearCustomer" title="Clear customer">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <?php if (!empty($canCreateCustomer)): ?>
                            <button type="button" class="btn btn-primary fw-bold px-3" id="posBtnOpenQuickCustomer" title="Add New Customer">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="customerDropdownList"></div>
                    </div>
                    <div id="customerInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <?php if (empty($enableSettlementWindow)): ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-5">
                        <label class="form-label small fw-semibold mb-1">Payment Mode</label>
                        <select id="posDirectPaymentMode" class="form-select form-select-sm fw-semibold">
                            <option value="cash" selected>Cash Payment</option>
                            <option value="upi">UPI / Online QR</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                            <option value="credit">Credit (Pending)</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 d-none" id="posDirectPaidWrap">
                        <label class="form-label small fw-semibold mb-1">Paid Now (<?= e($curr) ?>)</label>
                        <input type="number" id="posDirectPaidAmount" class="form-control form-control-sm text-end fw-bold" min="0" step="0.01" value="0.00">
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer bg-light d-flex justify-content-between flex-wrap gap-2 py-2 px-3">
                <div class="small text-muted">
                    Selected: <strong class="text-dark" id="posSelectedCustLabel">None selected</strong>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Back to Scan</button>
                    <button type="button" class="btn btn-primary fw-bold px-4" id="posBtnConfirmCustomer">
                        <?php if (!empty($enableSettlementWindow)): ?>
                            Continue to Payment Settlement <i class="bi bi-arrow-right ms-1"></i>
                        <?php else: ?>
                            <i class="bi bi-check2-circle me-1"></i> Save Invoice
                        <?php endif; ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Reuse Existing Quick Add Customer Modal (exact IDs, fields & endpoint as Normal Sales Entry!) -->
<?php if (!empty($canCreateCustomer)): ?>
<div class="modal fade" id="quickCustomerModal" tabindex="-1" aria-labelledby="quickCustomerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="quickCustomerModalLabel">
                    <i class="bi bi-person-plus-fill me-2"></i> Add New Customer
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickCustomerForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e(\App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickCustomerAlert" class="alert alert-danger d-none py-2 small"></div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Customer / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="quickCustomerName" class="form-control form-control-sm" placeholder="e.g. Acme Corp / Rahul Sharma" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Number</label>
                            <input type="tel" name="mobile" id="quickCustomerMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="quickCustomerGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State <span class="text-danger">*</span></label>
                            <select name="state" id="quickCustomerState" class="form-select form-select-sm" required>
                                <?php foreach (($states ?? INDIAN_STATES) as $stCode => $stName): ?>
                                    <option value="<?= e($stName) ?>" <?= (strcasecmp((string)$stName, (string)($companyState ?? '')) === 0) ? 'selected' : '' ?>>
                                        <?= e($stName) ?> (<?= e($stCode) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email (Optional)</label>
                            <input type="email" name="email" id="quickCustomerEmail" class="form-control form-control-sm" placeholder="customer@example.com">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Billing Address / City (Optional)</label>
                        <input type="text" name="address" id="quickCustomerAddress" class="form-control form-control-sm" placeholder="Street / Area / City">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickCustomer" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Customer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Reuse Existing Sales Settlement Window Modal (ONLY when enabled in Global Settings!) -->
<?php if (!empty($enableSettlementWindow)): ?>
    <?php
    $settlementContext = 'sale';
    require __DIR__ . '/../../partials/settlement_modal.php';
    ?>
<?php endif; ?>

<!-- Post-Save Success Modal -->
<div class="modal fade" id="posSuccessModal" tabindex="-1" aria-labelledby="posSuccessModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg text-center">
            <div class="modal-body p-4">
                <div class="mb-2 text-success"><i class="bi bi-check-circle-fill display-4"></i></div>
                <h5 class="fw-bold mb-1" id="posSuccessModalLabel">Invoice Saved!</h5>
                <div class="fs-4 fw-bold text-primary mb-2" id="posSavedInvNo">INV-0001</div>
                <div class="small text-muted mb-3" id="posSavedSummary"></div>
                <div id="posSavedWarnings" class="alert alert-warning small py-2 d-none text-start mb-3"></div>
                <div class="d-flex flex-wrap justify-content-center gap-2" id="posSuccessActions">
                    <?php if (!empty($canPrint)): ?>
                    <a href="#" id="posSavedPrintBtn" target="_blank" class="btn btn-dark fw-bold px-3 pos-success-action">
                        <i class="bi bi-printer-fill me-1"></i> Print / PDF
                    </a>
                    <?php endif; ?>
                    <a href="#" id="posSavedViewBtn" class="btn btn-outline-primary fw-semibold px-3 pos-success-action">
                        <i class="bi bi-eye me-1"></i> View Invoice
                    </a>
                    <button type="button" class="btn btn-success fw-bold px-4 pos-success-action" id="posBtnNewBill" data-bs-dismiss="modal">
                        <i class="bi bi-upc-scan me-1"></i> New Bill
                    </button>
                </div>
                <div class="text-muted mt-3" style="font-size: 0.72rem;">
                    Use <kbd>←</kbd> <kbd>→</kbd> <kbd>↑</kbd> <kbd>↓</kbd> to switch &bull; <kbd>Enter</kbd> to open &bull; <kbd>Esc</kbd> for New Bill
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.GST_ENABLED = <?= $collectGst ? 'true' : 'false' ?>;
window.IS_INTERSTATE = false;
window.SALES_POS_CONFIG = {
    csrfToken: <?= json_encode(\App\Core\Security::generateCsrfToken()) ?>,
    currency: <?= json_encode($curr) ?>,
    submitToken: <?= json_encode($submitToken ?? '') ?>,
    companyState: <?= json_encode($companyState ?? 'Maharashtra') ?>,
    companyStateCode: <?= json_encode($companyStateCode ?? '27') ?>,
    collectGst: <?= $collectGst ? 'true' : 'false' ?>,
    isCompositionSale: <?= !empty($isCompositionSale) ? 'true' : 'false' ?>,
    taxInclusive: <?= $taxInclusiveActive ? 'true' : 'false' ?>,
    enableItemDiscount: <?= $showDiscAmount ? 'true' : 'false' ?>,
    enableItemDiscountPercent: <?= $showDiscPct ? 'true' : 'false' ?>,
    enableSettlementWindow: <?= !empty($enableSettlementWindow) ? 'true' : 'false' ?>,
    enableBillAdjustments: <?= !empty($enableBillAdjustments) ? 'true' : 'false' ?>,
    canCreateSale: <?= !empty($canCreateSale) ? 'true' : 'false' ?>,
    canEditRate: <?= !empty($canEditRate) ? 'true' : 'false' ?>,
    canApplyDiscount: <?= !empty($canApplyDiscount) ? 'true' : 'false' ?>,
    defaultWalkInCustomerId: <?= (int)($defaultWalkInCustomerId ?? 0) ?>,
    customers: <?= json_encode(array_map(static fn($c) => [
        'id' => (int)$c['id'],
        'name' => (string)($c['name'] ?? ''),
        'mobile' => (string)($c['mobile'] ?? ''),
        'gstin' => (string)($c['gstin'] ?? ''),
        'state' => (string)($c['state'] ?? ''),
        'state_code' => (string)($c['state_code'] ?? ''),
        'invoice_outstanding' => (float)($c['invoice_outstanding'] ?? $c['current_balance'] ?? $c['outstanding'] ?? 0),
    ], $customers ?? [])) ?>,
    urls: {
        lookup: <?= json_encode(url('/sales-pos/lookup')) ?>,
        searchItems: <?= json_encode(url('/items/search')) ?>,
        store: <?= json_encode(url('/sales-pos/store')) ?>,
        quickCustomer: <?= json_encode(url('/customers/quick-store')) ?>,
    }
};
window.AVAILABLE_CUSTOMERS = window.SALES_POS_CONFIG.customers;
</script>
<script src="<?= asset('js/billing.js') ?>?v=<?= time() ?>"></script>
<script src="<?= asset('js/sales-pos.js') ?>?v=<?= time() ?>"></script>
