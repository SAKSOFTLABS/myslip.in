<?php
$gstEnabled = \App\Core\Session::get('gst_enabled', true);
$companyState = \App\Core\Session::get('company_state', 'Maharashtra');
$companyStateCode = \App\Core\Session::get('company_state_code', '27');
$availableUnits = $units ?? (new \App\Models\Unit())->getAvailableUnits(\App\Core\Session::getCompanyId() ?? 0);
$availableGroups = $groups ?? (new \App\Models\ItemGroup())->all([], 'name ASC');
$enableItemDiscount = isset($enableItemDiscount)
    ? (bool)$enableItemDiscount
    : \App\Services\GlobalSettingsService::isSalesItemDiscountEnabled((int)\App\Core\Session::getCompanyId());
$enableItemDiscountPercent = isset($enableItemDiscountPercent)
    ? (bool)$enableItemDiscountPercent
    : \App\Services\GlobalSettingsService::isSalesItemDiscountPercentEnabled((int)\App\Core\Session::getCompanyId());
$taxInclusive = isset($taxInclusive)
    ? (bool)$taxInclusive
    : (!empty($sale) ? !empty($sale['tax_inclusive']) : \App\Services\GlobalSettingsService::isSalesTaxInclusive((int)\App\Core\Session::getCompanyId()));
$taxInclusiveActive = $gstEnabled && $taxInclusive;
$showPurchaseCostInSales = isset($showPurchaseCostInSales)
    ? (bool)$showPurchaseCostInSales
    : \App\Services\GlobalSettingsService::isShowPurchaseCostInSalesEnabled((int)\App\Core\Session::getCompanyId());
$purchaseTaxInclusive = isset($purchaseTaxInclusive)
    ? (bool)$purchaseTaxInclusive
    : \App\Services\GlobalSettingsService::isPurchaseTaxInclusive((int)\App\Core\Session::getCompanyId());
$isCompositionSale = isset($isCompositionSale)
    ? (bool)$isCompositionSale
    : (!empty($sale)
        ? (($sale['gst_regime'] ?? '') === \App\Services\GstCompositionService::REGIME_COMPOSITION)
        : \App\Services\GstCompositionService::isCompositionCompany((int)\App\Core\Session::getCompanyId()));
$compositionConfig = $compositionConfig ?? ($isCompositionSale ? \App\Services\GstCompositionService::getCompanyConfig((int)\App\Core\Session::getCompanyId()) : null);
$collectGstOnSale = $gstEnabled && !$isCompositionSale;
$taxInclusiveActive = $collectGstOnSale && $taxInclusive;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-primary">
            <i class="bi bi-receipt-cutoff me-1"></i>
            <?php if ($isCompositionSale): ?>
                <?= !empty($sale) ? 'Edit Bill of Supply: ' . e($sale['invoice_number']) : 'New Bill of Supply' ?>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fs-6 align-middle ms-1">Composition GST</span>
            <?php else: ?>
                <?= !empty($sale) ? 'Edit Sales Invoice: ' . e($sale['invoice_number']) : 'New Sales Invoice' ?>
            <?php endif; ?>
        </h4>
        <span class="text-muted small">Place of Supply: <strong><?= e($companyState) ?></strong> (State Code: <?= e($companyStateCode) ?>)</span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/sales') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Invoices
        </a>
    </div>
</div>

<?php if ($isCompositionSale): ?>
<div class="alert alert-info py-2 px-3 mb-3 small d-flex flex-wrap justify-content-between align-items-center gap-2 border-info-subtle">
    <div>
        <i class="bi bi-shield-check me-1 fw-bold"></i>
        <strong>Composition Bill of Supply:</strong>
        <?= e($compositionConfig['declaration_text'] ?? \App\Services\GstCompositionService::DEFAULT_DECLARATION) ?>
        <span class="text-muted ms-1">(No CGST/SGST/IGST is collected from customer; inter-State outward sales are restricted.)</span>
    </div>
    <span class="badge bg-primary-subtle text-primary">
        <?= e(\App\Services\GstCompositionService::CATEGORY_LABELS[$compositionConfig['composition_category'] ?? 'trader'] ?? 'Composition') ?>
        — Sec <?= e($compositionConfig['applicable_section'] ?? '10(1)') ?> (<?= number_format((float)($compositionConfig['effective_rate'] ?? 1), 2) ?>%)
    </span>
</div>
<?php endif; ?>

<form id="salesInvoiceForm" action="<?= !empty($sale) ? url('/sales/update/' . $sale['id']) : url('/sales/store') ?>" method="POST">
    <?= csrf_field() ?>

    <!-- Invoice Header Box -->
    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Customer Selection (Type & Select with Quick Shortcut) -->
                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0">Customer <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickCustomerModal" title="Add New Customer">
                            <i class="bi bi-plus-circle-fill text-primary me-1"></i> New Customer
                        </button>
                    </div>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="customer_id" id="customerSelect" value="<?= !empty($sale) ? (int)$sale['customer_id'] : '' ?>" required>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" 
                                   id="customerSearchInput" 
                                   class="form-control form-control-sm type-select-input" 
                                   placeholder="Type customer name, phone, or GSTIN..." 
                                   value="<?= !empty($sale) ? e($sale['customer_name'] . ($sale['customer_mobile'] ? ' (' . $sale['customer_mobile'] . ')' : '')) : '' ?>"
                                   autocomplete="off" 
                                   autofocus 
                                   required>
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection <?= !empty($sale) ? '' : 'd-none' ?>" id="btnClearCustomer" title="Clear customer">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-primary fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickCustomerModal" title="Quick Add Customer">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="customerDropdownList"></div>
                    </div>
                    <div id="customerInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <!-- Invoice Details -->
                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Invoice Number</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= !empty($sale) ? e($sale['invoice_number']) : e($nextInvoiceNumber) ?>" readonly>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Invoice Date <span class="text-danger">*</span></label>
                    <input type="date" name="invoice_date" class="form-control form-control-sm" value="<?= !empty($sale) ? e($sale['invoice_date']) : date('Y-m-d') ?>" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment Mode</label>
                    <select name="payment_mode" id="paymentModeSelect" class="form-select form-select-sm" onchange="calculateBillingTotals()">
                        <?php $pMode = $sale['payment_mode'] ?? 'cash'; ?>
                        <option value="credit" <?= $pMode === 'credit' ? 'selected' : '' ?>>Credit (Pending)</option>
                        <option value="cash" <?= $pMode === 'cash' ? 'selected' : '' ?>>Cash Payment</option>
                        <option value="upi" <?= $pMode === 'upi' ? 'selected' : '' ?>>UPI / Online QR</option>
                        <option value="bank" <?= $pMode === 'bank' ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="cheque" <?= $pMode === 'cheque' ? 'selected' : '' ?>>Cheque</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Due Date</label>
                    <input type="date" name="due_date" class="form-control form-control-sm" value="<?= !empty($sale['due_date']) ? e($sale['due_date']) : date('Y-m-d', strtotime('+15 days')) ?>">
                </div>
            </div>

            <!-- Barcode Scanner Quick Input -->
            <div class="row mt-2 pt-2 border-top g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-primary text-white"><i class="bi bi-upc-scan me-1"></i> Scan Barcode</span>
                        <input type="text" id="barcodeScannerInput" data-enter-skip="true" class="form-control" placeholder="Scan item barcode & press Enter..." onkeydown="if(event.key==='Enter'){event.preventDefault(); handleBarcodeScan(this.value); this.value='';}">
                    </div>
                </div>
                <div class="col-md-7 text-end d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#quickProductModal" title="Quick Add New Product">
                        <i class="bi bi-box-seam me-1"></i> + Add Product
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" data-grid-add-row="true" onclick="addBillingRow(null, { focusItem: true })">
                        <i class="bi bi-plus-circle me-1"></i> Add Item Line
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Dynamic Billing Grid Table -->
    <div class="card-custom mb-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table billing-grid-table table-bordered mb-0">
                    <thead class="table-light">
                        <tr class="align-middle">
                            <th style="width: 40px;" class="text-center">#</th>
                            <th style="min-width: 240px;">Item Description</th>
                            <?php if ($collectGstOnSale): ?>
                                <th style="width: 110px;" class="text-center">HSN/SAC</th>
                            <?php endif; ?>
                            <th style="width: 130px;" class="text-center">Quantity</th>
                            <th style="width: 120px;" class="text-end">Rate (₹)<?= $taxInclusiveActive ? ' <span class="badge bg-info-subtle text-info-emphasis fw-normal" style="font-size:0.65rem;">Incl.</span>' : '' ?></th>
                            <?php if ($enableItemDiscountPercent): ?>
                                <th style="width: 100px;" class="text-end">Disc %</th>
                            <?php endif; ?>
                            <?php if ($enableItemDiscount): ?>
                                <th style="width: 125px;" class="text-end">Disc (₹)</th>
                            <?php endif; ?>
                            <th style="width: 120px;" class="text-end"><?= $isCompositionSale ? 'Net Value (₹)' : 'Taxable (₹)' ?></th>
                            <?php if ($collectGstOnSale): ?>
                                <th style="width: 95px;" class="text-center">GST %</th>
                            <?php endif; ?>
                            <th style="width: 130px;" class="text-end">Total (₹)</th>
                            <th style="width: 50px;" class="text-center"><i class="bi bi-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody id="billingItemsBody">
                        <!-- Rows dynamically rendered via JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bottom Summary & Totals -->
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card-custom h-100">
                <div class="card-body">
                    <?php if (!empty($enableBillAdjustments)): ?>
                        <?php
                        $billAdjContext = 'sale';
                        $billAdjMasters = $billAdjustmentMasters ?? [];
                        $existingBillAdjustments = $existingAdjustments ?? [];
                        require __DIR__ . '/../../partials/bill_adjustments_grid.php';
                        $existingNotesVal = !empty($sale) ? (string)($sale['notes'] ?? '') : '';
                        $notesHasNewline = str_contains($existingNotesVal, "\n") || str_contains($existingNotesVal, "\r");
                        ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small mb-1">Customer Notes / Payment Terms</label>
                            <?php if ($notesHasNewline): ?>
                                <textarea name="notes" data-grid-narration="true" class="form-control form-control-sm" rows="1" style="height:31px;min-height:31px;resize:vertical;" placeholder="Thank you for your business..."><?= e($existingNotesVal) ?></textarea>
                            <?php else: ?>
                                <input type="text" name="notes" data-grid-narration="true" class="form-control form-control-sm" placeholder="Thank you for your business..." value="<?= e($existingNotesVal) ?>">
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Customer Notes / Payment Terms</label>
                            <textarea name="notes" data-grid-narration="true" class="form-control" rows="3" placeholder="Thank you for your business..."><?= !empty($sale) ? e($sale['notes']) : '' ?></textarea>
                        </div>
                    <?php endif; ?>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Reference / PO Number</label>
                            <input type="text" name="reference_no" class="form-control form-control-sm" placeholder="Ref #" value="<?= !empty($sale) ? e($sale['reference_no']) : '' ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Sales Type</label>
                            <?php if ($isCompositionSale): ?>
                                <input type="hidden" name="sales_type" value="bill_of_supply">
                                <input type="text" class="form-control form-control-sm bg-light fw-semibold" value="Bill of Supply (Composition GST)" readonly>
                            <?php else: ?>
                                <select name="sales_type" class="form-select form-select-sm">
                                    <?php $sType = $sale['sales_type'] ?? 'tax_invoice'; ?>
                                    <option value="tax_invoice" <?= $sType === 'tax_invoice' ? 'selected' : '' ?>>Tax Invoice</option>
                                    <option value="bill_of_supply" <?= $sType === 'bill_of_supply' ? 'selected' : '' ?>>Bill of Supply</option>
                                    <option value="retail_invoice" <?= $sType === 'retail_invoice' ? 'selected' : '' ?>>Retail Invoice</option>
                                </select>
                            <?php endif; ?>
                        </div>
                        <?php if ($isCompositionSale): ?>
                        <?php
                            $defaultSupplyCls = $sale['supply_classification'] ?? \App\Services\GstCompositionService::defaultSupplyClassForCategory((string)($compositionConfig['composition_category'] ?? 'trader'));
                            $isEcomChecked = !empty($sale['is_ecommerce_supply']);
                            $isEcomTcsChecked = !empty($sale['ecommerce_tcs_applicable']);
                        ?>
                        <div class="col-md-6 mt-2">
                            <label class="form-label fw-semibold small">Composition Supply Classification</label>
                            <select name="supply_classification" class="form-select form-select-sm">
                                <?php foreach (\App\Services\GstCompositionService::SUPPLY_CLASSIFICATIONS as $scKey => $scLabel): ?>
                                    <option value="<?= e($scKey) ?>" <?= $defaultSupplyCls === $scKey ? 'selected' : '' ?>><?= e($scLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mt-2 d-flex flex-column justify-content-end">
                            <div class="form-check form-check-sm">
                                <input class="form-check-input" type="checkbox" name="is_ecommerce_supply" id="chkEcomSupply" value="1" <?= $isEcomChecked ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="chkEcomSupply">Supplied via E-Commerce Operator (Intra-State Goods)</label>
                            </div>
                            <div class="form-check form-check-sm">
                                <input class="form-check-input" type="checkbox" name="ecommerce_tcs_applicable" id="chkEcomTcs" value="1" <?= $isEcomTcsChecked ? 'checked' : '' ?>>
                                <label class="form-check-label small text-muted" for="chkEcomTcs">Operator collects TCS u/s 52 (prohibited for services)</label>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-custom">
                <div class="card-body p-3">
                    <table class="table table-sm table-borderless mb-0">
                        <tbody>
                            <tr>
                                <td class="text-muted">Sub-Total (Gross):</td>
                                <td class="text-end fw-semibold">₹ <span id="displayGrossAmount">0.00</span></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total Taxable Amount:</td>
                                <td class="text-end fw-semibold">₹ <span id="displayTaxableAmount">0.00</span></td>
                            </tr>
                            <?php if ($collectGstOnSale): ?>
                                <tr id="cgstRow">
                                    <td class="text-muted">Output CGST:</td>
                                    <td class="text-end text-primary">₹ <span id="displayCgstAmount">0.00</span></td>
                                </tr>
                                <tr id="sgstRow">
                                    <td class="text-muted">Output SGST:</td>
                                    <td class="text-end text-primary">₹ <span id="displaySgstAmount">0.00</span></td>
                                </tr>
                                <tr id="igstRow" style="display: none;">
                                    <td class="text-muted">Output IGST (Interstate):</td>
                                    <td class="text-end text-primary">₹ <span id="displayIgstAmount">0.00</span></td>
                                </tr>
                            <?php endif; ?>
                            <tr>
                                <td class="text-muted">Round Off (+/-):</td>
                                <td class="text-end">₹ <span id="displayRoundOff">0.00</span></td>
                            </tr>
                            <tr class="border-top border-2">
                                <td class="fs-5 fw-bold text-dark">Grand Total:</td>
                                <td class="text-end fs-4 fw-bold text-success">₹ <span id="displayGrandTotal">0.00</span></td>
                            </tr>
                            <tr class="bg-light">
                                <td class="align-middle fw-semibold">Paid Amount:</td>
                                <td class="text-end">
                                    <input type="number" name="paid_amount" id="inputPaidAmount" class="form-control form-control-sm text-end fw-bold d-inline-block" style="max-width: 140px;" step="0.01" value="<?= !empty($sale) ? (float)$sale['paid_amount'] : '0.00' ?>" <?= !empty($sale) ? 'data-manual="true"' : '' ?> oninput="this.dataset.manual='true'; calculateBillingTotals();">
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted fw-semibold">Balance Due:</td>
                                <td class="text-end fw-bold text-danger">₹ <span id="displayBalanceAmount">0.00</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Hidden inputs for calculated totals -->
                    <input type="hidden" name="gross_amount" id="inputGrossAmount" value="0.00">
                    <input type="hidden" name="taxable_amount" id="inputTaxableAmount" value="0.00">
                    <input type="hidden" name="cgst_amount" id="inputCgstAmount" value="0.00">
                    <input type="hidden" name="sgst_amount" id="inputSgstAmount" value="0.00">
                    <input type="hidden" name="igst_amount" id="inputIgstAmount" value="0.00">
                    <input type="hidden" name="total_tax_amount" id="inputTotalTaxAmount" value="0.00">
                    <input type="hidden" name="round_off" id="inputRoundOff" value="0.00">
                    <input type="hidden" name="grand_total" id="inputGrandTotal" value="0.00">
                    <input type="hidden" name="balance_amount" id="inputBalanceAmount" value="0.00">
                    <input type="hidden" name="action" id="formSubmitAction" value="save">
                    <input type="hidden" name="submit_token" value="<?= e($submitToken ?? '') ?>">
                    <input type="hidden" name="settlement_window_used" id="inputSettlementWindowUsed" value="0">
                    <div id="settlementHiddenInputs"></div>

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                        <button type="button" data-enter-save="true" onclick="submitSalesInvoice('save')" class="btn btn-outline-primary fw-bold px-3">
                            <?= !empty($sale) ? '<i class="bi bi-check-circle me-1"></i> Update Invoice' : '<i class="bi bi-save me-1"></i> Save Invoice (F8)' ?>
                        </button>
                        <button type="button" onclick="submitSalesInvoice('save_and_print')" class="btn btn-primary fw-bold px-4 shadow-sm">
                            <?= !empty($sale) ? '<i class="bi bi-printer-fill me-1"></i> Update & Print' : '<i class="bi bi-printer-fill me-1"></i> Save & Print (F9)' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Customer Modal -->
<?php if (!empty($enableSettlementWindow)): ?>
    <?php
    $settlementContext = 'sale';
    require __DIR__ . '/../../partials/settlement_modal.php';
    ?>
<?php endif; ?>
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
                <input type="hidden" name="company_id" value="<?= e($companyId ?? \App\Core\Session::getCompanyId()) ?>">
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
                                <?php foreach (INDIAN_STATES as $code => $stName): ?>
                                    <option value="<?= e($stName) ?>" <?= (strcasecmp($stName, $companyState) === 0) ? 'selected' : '' ?>>
                                        <?= e($stName) ?> (<?= $code ?>)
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

<!-- Quick Add Product Modal -->
<div class="modal fade" id="quickProductModal" tabindex="-1" aria-labelledby="quickProductModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-success text-white py-2">
                <h5 class="modal-title fs-6 fw-bold" id="quickProductModalLabel">
                    <i class="bi bi-box-seam me-2"></i> Add New Product / Item
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickProductForm">
                <?= csrf_field() ?>
                <div class="modal-body p-3">
                    <div id="quickProductAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Product / Item Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="quickProductName" class="form-control form-control-sm" placeholder="e.g. Wireless Mouse / Basmati Rice 1kg" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Item Code / SKU</label>
                            <input type="text" name="code" id="quickProductCode" class="form-control form-control-sm text-uppercase" placeholder="e.g. ITM-001">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Primary Unit <span class="text-danger">*</span></label>
                            <select name="unit_id" id="quickProductUnit" class="form-select form-select-sm" required>
                                <?php foreach ($availableUnits as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= (strtoupper($u['short_name'] ?? '') === 'PCS' || strtoupper($u['name'] ?? '') === 'PIECES') ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Category / Group</label>
                            <select name="group_id" id="quickProductGroup" class="form-select form-select-sm">
                                <option value="">-- General / No Group --</option>
                                <?php foreach ($availableGroups as $g): ?>
                                    <option value="<?= $g['id'] ?>"><?= e($g['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Barcode</label>
                            <input type="text" name="barcode" id="quickProductBarcode" class="form-control form-control-sm" placeholder="Scan or type barcode">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Selling Rate (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="selling_rate" id="quickProductSellingRate" class="form-control form-control-sm text-end fw-bold" placeholder="0.00" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Purchase / Cost Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="purchase_rate" id="quickProductPurchaseRate" class="form-control form-control-sm text-end" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Opening Stock Qty</label>
                            <input type="number" step="any" min="0" name="opening_stock" id="quickProductOpeningStock" class="form-control form-control-sm text-end" value="0">
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">HSN / SAC Code</label>
                            <input type="text" name="hsn_sac" id="quickProductHsn" class="form-control form-control-sm" placeholder="e.g. 84713010">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GST Rate (%)</label>
                            <select name="gst_rate" id="quickProductGstRate" class="form-select form-select-sm">
                                <option value="0">0% (Exempt / Nil)</option>
                                <option value="5">5%</option>
                                <option value="12">12%</option>
                                <option value="18" selected>18%</option>
                                <option value="28">28%</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickProduct" class="btn btn-sm btn-success fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Product
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?= asset('js/billing.js') ?>"></script>
<script>
window.AVAILABLE_CUSTOMERS = <?= json_encode($customers) ?>;
window.AVAILABLE_ITEMS = <?= json_encode($items) ?>;
window.COMPANY_STATE_CODE = "<?= e($companyStateCode) ?>";
window.IS_COMPOSITION_SALE = <?= $isCompositionSale ? 'true' : 'false' ?>;
window.GST_ENABLED = <?= $collectGstOnSale ? 'true' : 'false' ?>;
window.IS_INTERSTATE = false;
window.IS_PURCHASE = false;
window.ENABLE_ITEM_DISCOUNT = <?= $enableItemDiscount ? 'true' : 'false' ?>;
window.ENABLE_ITEM_DISCOUNT_PERCENT = <?= $enableItemDiscountPercent ? 'true' : 'false' ?>;
window.ENABLE_AMOUNT_WISE_DISCOUNT = window.ENABLE_ITEM_DISCOUNT;
window.TAX_INCLUSIVE = <?= $taxInclusiveActive ? 'true' : 'false' ?>;
window.SHOW_PURCHASE_COST_IN_SALES = <?= $showPurchaseCostInSales ? 'true' : 'false' ?>;
window.PURCHASE_TAX_INCLUSIVE = <?= ($gstEnabled && $purchaseTaxInclusive) ? 'true' : 'false' ?>;

function onCustomerSelected(customer) {
    if (!customer) return;
    const state = customer.state || '';
    const stateCode = customer.state_code || '27';
    const gstin = customer.gstin || '';
    const outstanding = parseFloat(customer.invoice_outstanding || 0);

    window.IS_INTERSTATE = (stateCode !== window.COMPANY_STATE_CODE);

    // Toggle CGST/SGST vs IGST display rows
    const isGst = window.GST_ENABLED;
    if (isGst) {
        const cgstEl = document.getElementById('cgstRow');
        const sgstEl = document.getElementById('sgstRow');
        const igstEl = document.getElementById('igstRow');
        if (cgstEl) cgstEl.style.display = window.IS_INTERSTATE ? 'none' : 'table-row';
        if (sgstEl) sgstEl.style.display = window.IS_INTERSTATE ? 'none' : 'table-row';
        if (igstEl) igstEl.style.display = window.IS_INTERSTATE ? 'table-row' : 'none';
    }

    let interstateWarn = '';
    if (window.IS_COMPOSITION_SALE && window.IS_INTERSTATE) {
        interstateWarn = `<div class="text-danger fw-semibold mt-1"><i class="bi bi-exclamation-octagon-fill me-1"></i>Inter-State outward supply is prohibited under GST Composition Scheme.</div>`;
    }

    document.getElementById('customerInfoBadge').innerHTML = `
        <span class="me-2"><i class="bi bi-geo-alt"></i> ${state} (${stateCode})</span>
        <span class="me-2"><i class="bi bi-shield-check"></i> ${gstin || 'Unregistered'}</span>
        <span class="text-${outstanding > 0 ? 'danger' : 'success'} fw-bold">Due: ₹${outstanding.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
        ${interstateWarn}
    `;

    calculateBillingTotals();
}

function onCustomerCleared() {
    document.getElementById('customerInfoBadge').innerHTML = '';
    window.IS_INTERSTATE = false;
    const isGst = window.GST_ENABLED;
    if (isGst) {
        const cgstEl = document.getElementById('cgstRow');
        const sgstEl = document.getElementById('sgstRow');
        const igstEl = document.getElementById('igstRow');
        if (cgstEl) cgstEl.style.display = 'table-row';
        if (sgstEl) sgstEl.style.display = 'table-row';
        if (igstEl) igstEl.style.display = 'none';
    }
    calculateBillingTotals();
}

function submitSalesInvoice(actionType) {
    const form = document.getElementById('salesInvoiceForm');
    const customerSelect = document.getElementById('customerSelect');

    if (!customerSelect || !customerSelect.value) {
        alert('Please type and select a customer from the suggestions.');
        const searchInput = document.getElementById('customerSearchInput');
        if (searchInput) searchInput.focus();
        return;
    }

    const rows = document.querySelectorAll('#billingItemsBody tr');
    let validCount = 0;

    rows.forEach(r => {
        const itemSelect = r.querySelector('.item-select');
        const qtyInput = r.querySelector('.item-qty');
        const qty = parseFloat(qtyInput?.value || 0);

        if (itemSelect && itemSelect.value && qty > 0) {
            validCount++;
            r.querySelectorAll('input, select').forEach(el => el.disabled = false);
        } else {
            // Disable blank rows from sending empty items payload
            r.querySelectorAll('input, select').forEach(el => el.disabled = true);
        }
    });

    if (validCount === 0) {
        // Re-enable in case of validation failure
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
        alert('Please select at least one item with a valid quantity.');
        return;
    }

    document.getElementById('formSubmitAction').value = actionType;

    const settlementEnabled = <?= !empty($enableSettlementWindow) ? 'true' : 'false' ?>;
    if (settlementEnabled && typeof window.openVoucherSettlementModal === 'function') {
        // Re-enable rows temporarily in case user cancels modal and keeps editing
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
        const grandVal = parseFloat(document.getElementById('inputGrandTotal')?.value || 0);
        const confirmLabel = actionType === 'save_and_print'
            ? '<i class="bi bi-printer-fill me-1"></i> Confirm Settlement &amp; Print'
            : '<i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save';

        window.openVoucherSettlementModal(grandVal, function(entries) {
            // Disable blank item rows right before final submit
            rows.forEach(r => {
                const itemSelect = r.querySelector('.item-select');
                const qty = parseFloat(r.querySelector('.item-qty')?.value || 0);
                if (itemSelect && itemSelect.value && qty > 0) {
                    r.querySelectorAll('input, select').forEach(el => el.disabled = false);
                } else {
                    r.querySelectorAll('input, select').forEach(el => el.disabled = true);
                }
            });

            const container = document.getElementById('settlementHiddenInputs');
            container.innerHTML = '';
            entries.forEach(function(e, idx) {
                ['key', 'payment_mode', 'mode_label', 'account_id', 'amount'].forEach(function(field) {
                    const hi = document.createElement('input');
                    hi.type = 'hidden';
                    hi.name = `settlements[${idx}][${field}]`;
                    hi.value = e[field] ?? '';
                    container.appendChild(hi);
                });
            });
            document.getElementById('inputSettlementWindowUsed').value = '1';
            form.submit();
        }, { confirmLabel });
        return;
    }

    if (form.dataset.submitting === '1') return;
    form.dataset.submitting = '1';
    form.submit();
}

// Shortcut Listeners: F8 = Save, F9 = Save & Print
document.addEventListener('keydown', function(e) {
    if (e.key === 'F8') {
        e.preventDefault();
        submitSalesInvoice('save');
    }
    if (e.key === 'F9') {
        e.preventDefault();
        submitSalesInvoice('save_and_print');
    }
});

// Auto-focus & prefill Customer Name when quick customer modal opens; clean reset on close
const quickCustomerModalEl = document.getElementById('quickCustomerModal');
if (quickCustomerModalEl) {
    quickCustomerModalEl.addEventListener('shown.bs.modal', function () {
        this.dataset.quickOpening = '';
        const alertEl = document.getElementById('quickCustomerAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const nameInput = document.getElementById('quickCustomerName');
        const hiddenCust = document.getElementById('customerSelect');
        const searchInput = document.getElementById('customerSearchInput');
        if (nameInput) {
            const prefill = (this.dataset.pendingPrefill || '').trim()
                || ((!hiddenCust || !hiddenCust.value) && searchInput ? searchInput.value.trim() : '');
            if (prefill && !nameInput.value.trim()) {
                nameInput.value = prefill;
            } else if (this.dataset.pendingPrefill) {
                nameInput.value = prefill;
            }
            nameInput.focus();
            if (nameInput.value) {
                const len = nameInput.value.length;
                nameInput.setSelectionRange(len, len);
            }
        }
    });

    quickCustomerModalEl.addEventListener('hidden.bs.modal', function () {
        const returnFocusId = this.dataset.returnFocusId || 'customerSearchInput';
        this.dataset.quickOpening = '';
        this.dataset.pendingPrefill = '';
        this.dataset.returnFocusId = '';
        const formEl = document.getElementById('quickCustomerForm');
        if (formEl) formEl.reset();
        const alertEl = document.getElementById('quickCustomerAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const hiddenCust = document.getElementById('customerSelect');
        if (hiddenCust && !hiddenCust.value) {
            document.getElementById(returnFocusId)?.focus();
        }
    });
}

// Quick Customer Form Submit via AJAX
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
                console.error('Non-JSON response:', text);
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

            // Add new customer to available list
            if (Array.isArray(window.AVAILABLE_CUSTOMERS)) {
                window.AVAILABLE_CUSTOMERS.unshift(customer);
            }

            // Auto-select in sales form via shared autocomplete API
            if (window.customerSearchApi && typeof window.customerSearchApi.selectEntity === 'function') {
                window.customerSearchApi.selectEntity(customer);
            } else {
                const customerSelect = document.getElementById('customerSelect');
                const customerSearchInput = document.getElementById('customerSearchInput');
                const btnClear = document.getElementById('btnClearCustomer');
                if (customerSelect) customerSelect.value = customer.id;
                if (customerSearchInput) customerSearchInput.value = customer.name + (customer.mobile ? ' (' + customer.mobile + ')' : '');
                if (btnClear) btnClear.classList.remove('d-none');
                onCustomerSelected(customer);
            }

            // Hide modal & reset form
            const modalInstance = window.bootstrap?.Modal?.getInstance(quickCustomerModalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(quickCustomerModalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                quickCustomerModalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }
            quickCustomerForm.reset();

            // Notify user
            if (typeof showToast === 'function') {
                showToast(`Customer "${customer.name}" created and selected!`, 'success');
            }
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

// Quick Product Submission Handler
const quickProductModalEl = document.getElementById('quickProductModal');
const quickProductForm = document.getElementById('quickProductForm');
if (quickProductModalEl && quickProductForm) {
    quickProductModalEl.addEventListener('shown.bs.modal', function() {
        this.dataset.quickOpening = '';
        const alertEl = document.getElementById('quickProductAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const nameInput = document.getElementById('quickProductName');
        if (nameInput) {
            const prefill = (this.dataset.pendingPrefill || '').trim();
            if (prefill) {
                nameInput.value = prefill;
            }
            nameInput.focus();
            if (nameInput.value) {
                const len = nameInput.value.length;
                try { nameInput.setSelectionRange(len, len); } catch (err) {}
            }
        }
    });

    quickProductModalEl.addEventListener('hidden.bs.modal', function() {
        const targetRowId = parseInt(this.dataset.targetRowId || '0', 10);
        const justCreatedRowId = parseInt(this.dataset.justCreatedRowId || '0', 10);
        this.dataset.quickOpening = '';
        this.dataset.pendingPrefill = '';
        this.dataset.targetRowId = '';
        this.dataset.justCreatedRowId = '';
        quickProductForm.reset();
        const alertEl = document.getElementById('quickProductAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }

        if (justCreatedRowId > 0) {
            const qtyInput = document.querySelector(`#row_${justCreatedRowId} .item-qty`);
            if (qtyInput) {
                qtyInput.focus();
                if (typeof qtyInput.select === 'function') {
                    try { qtyInput.select(); } catch (err) {}
                }
            }
        } else if (targetRowId > 0) {
            const row = document.getElementById(`row_${targetRowId}`);
            const idInput = row ? row.querySelector('.item-id-input') : null;
            const searchInput = row ? row.querySelector('.item-search-input') : null;
            if (searchInput && (!idInput || !idInput.value)) {
                searchInput.focus();
            }
        }
    });

    quickProductForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (quickProductForm.dataset.submitting === '1') return;
        quickProductForm.dataset.submitting = '1';
        const alertEl = document.getElementById('quickProductAlert');
        const submitBtn = document.getElementById('btnSubmitQuickProduct');
        alertEl.classList.add('d-none');
        alertEl.textContent = '';

        const originalBtnHtml = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating...';

        try {
            const formData = new FormData(quickProductForm);
            const response = await fetch('<?= url('/items/quick-store') ?>', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            });

            const res = await response.json();
            if (!response.ok || !res.success) {
                alertEl.textContent = res.message || 'Failed to create product.';
                alertEl.classList.remove('d-none');
                return;
            }

            const item = res.data;
            if (!item) {
                alertEl.textContent = 'Unexpected server response.';
                alertEl.classList.remove('d-none');
                return;
            }

            // Add new item to available items list
            if (Array.isArray(window.AVAILABLE_ITEMS)) {
                window.AVAILABLE_ITEMS.unshift(item);
            }

            // Prefer the exact row that triggered Enter-to-Create; else reuse an empty row or add one
            let targetRowId = null;
            const requestedRowId = parseInt(quickProductModalEl.dataset.targetRowId || '0', 10);
            if (requestedRowId > 0 && document.getElementById(`row_${requestedRowId}`)) {
                targetRowId = requestedRowId;
            } else {
                const rows = document.querySelectorAll('#billingItemsBody tr.billing-row');
                for (let i = 0; i < rows.length; i++) {
                    const idInput = rows[i].querySelector('.item-id-input');
                    const searchInput = rows[i].querySelector('.item-search-input');
                    if ((!idInput || !idInput.value) && (!searchInput || !searchInput.value.trim())) {
                        const rowIdAttr = rows[i].id.replace('row_', '');
                        targetRowId = parseInt(rowIdAttr, 10);
                        break;
                    }
                }
            }

            if (!targetRowId) {
                addBillingRow();
                targetRowId = itemRowCount;
            }

            // Auto-select newly created item in the grid row
            selectRowItem(targetRowId, item.id);
            quickProductModalEl.dataset.justCreatedRowId = String(targetRowId);
            quickProductModalEl.dataset.pendingPrefill = '';

            // Hide modal & reset form
            const modalInstance = window.bootstrap?.Modal?.getInstance(quickProductModalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(quickProductModalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                quickProductModalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }
            quickProductForm.reset();

            // Notify user
            if (typeof showToast === 'function') {
                showToast(`Product "${item.name}" created and selected in billing grid!`, 'success');
            }
        } catch (err) {
            console.error('Quick product creation error:', err);
            alertEl.textContent = 'Network or server error occurred. Please try again.';
            alertEl.classList.remove('d-none');
        } finally {
            quickProductForm.dataset.submitting = '';
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
        }
    });
}

window.EXISTING_ITEMS = <?= !empty($sale['items']) ? json_encode($sale['items']) : '[]' ?>;
window.SELECTED_CUSTOMER = <?= !empty($sale) ? json_encode([
    'id' => $sale['customer_id'],
    'name' => $sale['customer_name'],
    'mobile' => $sale['customer_mobile'] ?? '',
    'state' => $sale['customer_state'] ?? '',
    'state_code' => $sale['customer_state_code'] ?? '27',
    'gstin' => $sale['customer_gstin'] ?? '',
    'invoice_outstanding' => 0
]) : 'null' ?>;

// Initialize customer type & select (with Enter-to-Create) and 1 clean row on load
document.addEventListener('DOMContentLoaded', function() {
    window.customerSearchApi = initEntitySearch({
        inputId: 'customerSearchInput',
        hiddenId: 'customerSelect',
        dropdownId: 'customerDropdownList',
        clearBtnId: 'btnClearCustomer',
        dataList: window.AVAILABLE_CUSTOMERS,
        entityType: 'customer',
        onSelect: onCustomerSelected,
        onClear: onCustomerCleared,
        quickCreate: {
            modalId: 'quickCustomerModal',
            formId: 'quickCustomerForm',
            nameInputId: 'quickCustomerName',
            alertId: 'quickCustomerAlert',
            label: 'Customer'
        }
    });

    if (window.SELECTED_CUSTOMER) {
        onCustomerSelected(window.SELECTED_CUSTOMER);
    }

    if (Array.isArray(window.EXISTING_ITEMS) && window.EXISTING_ITEMS.length > 0) {
        window.EXISTING_ITEMS.forEach(it => {
            addBillingRow(it);
        });
    } else {
        addBillingRow();
    }
});
</script>
