<?php
$gstEnabled = \App\Core\Session::get('gst_enabled', true);
$companyState = \App\Core\Session::get('company_state', 'Maharashtra');
$companyStateCode = \App\Core\Session::get('company_state_code', '27');
$availableUnits = $units ?? (new \App\Models\Unit())->getAvailableUnits(\App\Core\Session::getCompanyId() ?? 0);
$availableGroups = $groups ?? (new \App\Models\ItemGroup())->all([], 'name ASC');
$enableItemDiscount = isset($enableItemDiscount)
    ? (bool)$enableItemDiscount
    : \App\Services\GlobalSettingsService::isPurchaseItemDiscountEnabled((int)\App\Core\Session::getCompanyId());
$enableItemDiscountPercent = isset($enableItemDiscountPercent)
    ? (bool)$enableItemDiscountPercent
    : \App\Services\GlobalSettingsService::isPurchaseItemDiscountPercentEnabled((int)\App\Core\Session::getCompanyId());
$taxInclusive = isset($taxInclusive)
    ? (bool)$taxInclusive
    : (!empty($purchase) ? !empty($purchase['tax_inclusive']) : \App\Services\GlobalSettingsService::isPurchaseTaxInclusive((int)\App\Core\Session::getCompanyId()));
$taxInclusiveActive = $gstEnabled && $taxInclusive;
$enableSetSalePrice = isset($enableSetSalePrice)
    ? (bool)$enableSetSalePrice
    : \App\Services\GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)\App\Core\Session::getCompanyId());
$setSalePriceMode = isset($setSalePriceMode)
    ? (string)$setSalePriceMode
    : \App\Services\GlobalSettingsService::getSetSalePriceDisplayMode((int)\App\Core\Session::getCompanyId());
$salePriceInPopup = $enableSetSalePrice && $setSalePriceMode !== \App\Services\GlobalSettingsService::SALE_PRICE_MODE_GRID;
$salePriceInGrid = $enableSetSalePrice && $setSalePriceMode === \App\Services\GlobalSettingsService::SALE_PRICE_MODE_GRID;
$canEditItemPrice = can('items.edit');
$enableBarcode = \App\Services\GlobalSettingsService::isBarcodeEnabled((int)\App\Core\Session::getCompanyId());
$canPrintBarcode = $enableBarcode && can('barcode.print');
$enableItemPictureAgainstBarcode = isset($enableItemPictureAgainstBarcode)
    ? (bool)$enableItemPictureAgainstBarcode
    : \App\Services\GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)\App\Core\Session::getCompanyId());
$barcodeAutoPerRow = isset($barcodeAutoPerRow)
    ? (bool)$barcodeAutoPerRow
    : \App\Services\BarcodeService::isPurchaseAutoRowBarcodeEnabled((int)\App\Core\Session::getCompanyId());
$barcodeAllowDuplicate = isset($barcodeAllowDuplicate)
    ? (bool)$barcodeAllowDuplicate
    : !empty(\App\Services\BarcodeService::getConfig((int)\App\Core\Session::getCompanyId())['allow_duplicate']);
if (($barcodeAutoPerRow || $enableItemPictureAgainstBarcode) && (!isset($barcodeNextNumber) || !isset($barcodeUsePrefix) || !isset($barcodePrefix))) {
    $__bcCfgInit = \App\Services\BarcodeService::getConfig((int)\App\Core\Session::getCompanyId());
    $__bcPrevInit = \App\Services\BarcodeService::previewNextBarcode((int)\App\Core\Session::getCompanyId());
    $barcodeNextNumber = (int)($__bcPrevInit['next_number'] ?? $__bcCfgInit['next_number'] ?? 1000);
    $barcodeUsePrefix = !empty($__bcCfgInit['use_prefix']);
    $barcodePrefix = (string)($__bcCfgInit['prefix'] ?? '');
} else {
    $barcodeNextNumber = (int)($barcodeNextNumber ?? 1000);
    $barcodeUsePrefix = !empty($barcodeUsePrefix);
    $barcodePrefix = (string)($barcodePrefix ?? '');
}
$isCompositionPurchase = isset($isCompositionPurchase)
    ? (bool)$isCompositionPurchase
    : (!empty($purchase)
        ? (($purchase['gst_regime'] ?? '') === \App\Services\GstCompositionService::REGIME_COMPOSITION)
        : \App\Services\GstCompositionService::isCompositionCompany((int)\App\Core\Session::getCompanyId()));
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-0 text-warning">
            <i class="bi bi-bag-plus me-1"></i> <?= !empty($purchase) ? 'Edit Purchase Bill: ' . e($purchase['purchase_number']) : 'New Purchase Bill' ?>
            <?php if ($isCompositionPurchase): ?>
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fs-6 align-middle ms-1">Composition GST — No ITC</span>
            <?php endif; ?>
        </h4>
        <span class="text-muted small">
            <?= $isCompositionPurchase
                ? 'Supplier GST is recorded as non-creditable Purchase Cost (ITC not eligible). Inter-State inward purchases remain permitted.'
                : 'Record inward inventory and calculate input tax credits' ?>
        </span>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/purchases') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Bills
        </a>
    </div>
</div>

<form id="purchaseBillForm" action="<?= !empty($purchase) ? url('/purchases/update/' . $purchase['id']) : url('/purchases/store') ?>" method="POST">
    <?= csrf_field() ?>

    <div class="card-custom mb-3">
        <div class="card-body p-3">
            <div class="row g-3">
                <!-- Supplier / Vendor (Type & Select with Quick Shortcut) -->
                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-semibold small mb-0">Supplier / Vendor <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-warning text-dark py-0 px-2 fw-semibold rounded-pill" data-bs-toggle="modal" data-bs-target="#quickVendorModal" title="Add New Supplier / Vendor">
                            <i class="bi bi-plus-circle-fill text-warning me-1"></i> New Vendor
                        </button>
                    </div>
                    <div class="type-select-wrapper position-relative">
                        <input type="hidden" name="vendor_id" id="vendorSelect" value="<?= !empty($purchase) ? (int)$purchase['vendor_id'] : '' ?>" required>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" 
                                   id="vendorSearchInput" 
                                   class="form-control form-control-sm type-select-input" 
                                   placeholder="Type vendor name, phone, or GSTIN..." 
                                   value="<?= !empty($purchase) ? e($purchase['vendor_name'] . ($purchase['vendor_gstin'] ? ' (' . $purchase['vendor_gstin'] . ')' : '')) : '' ?>"
                                   autocomplete="off" 
                                   autofocus 
                                   required>
                            <button type="button" class="btn btn-outline-secondary btn-clear-selection <?= !empty($purchase) ? '' : 'd-none' ?>" id="btnClearVendor" title="Clear vendor">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-warning text-dark fw-bold px-2" data-bs-toggle="modal" data-bs-target="#quickVendorModal" title="Quick Add Vendor">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div class="type-select-dropdown shadow-lg rounded-2 border d-none" id="vendorDropdownList"></div>
                    </div>
                    <div id="vendorInfoBadge" class="small mt-1 text-muted"></div>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Purchase #</label>
                    <input type="text" class="form-control form-control-sm bg-light fw-bold text-warning" value="<?= !empty($purchase) ? e($purchase['purchase_number']) : e($nextPurchaseNumber) ?>" readonly>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Supplier Invoice No</label>
                    <input type="text" name="supplier_invoice_number" class="form-control form-control-sm" placeholder="e.g. REL-8941" value="<?= !empty($purchase) ? e($purchase['supplier_invoice_number']) : '' ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Purchase Date <span class="text-danger">*</span></label>
                    <input type="date" name="purchase_date" class="form-control form-control-sm" value="<?= !empty($purchase) ? e($purchase['purchase_date']) : date('Y-m-d') ?>" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small">Payment Mode</label>
                    <select name="payment_mode" id="paymentModeSelect" class="form-select form-select-sm" onchange="calculateBillingTotals()">
                        <?php $pMode = $purchase['payment_mode'] ?? 'credit'; ?>
                        <option value="credit" <?= $pMode === 'credit' ? 'selected' : '' ?>>Credit (Pending)</option>
                        <option value="cash" <?= $pMode === 'cash' ? 'selected' : '' ?>>Cash Payment</option>
                        <option value="bank" <?= $pMode === 'bank' ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="cheque" <?= $pMode === 'cheque' ? 'selected' : '' ?>>Cheque</option>
                    </select>
                </div>
            </div>

            <div class="row mt-2 pt-2 border-top g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-warning text-dark fw-bold"><i class="bi bi-upc-scan me-1"></i> Scan Barcode</span>
                        <input type="text" id="barcodeScannerInput" data-enter-skip="true" class="form-control" placeholder="Scan barcode & press Enter..." onkeydown="if(event.key==='Enter'){event.preventDefault(); handleBarcodeScan(this.value); this.value='';}">
                    </div>
                </div>
                <div class="col-md-7 text-end d-flex justify-content-end gap-2">
                    <?php if ($canPrintBarcode): ?>
                    <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="openPurchaseBarcodePrint()" title="Print Barcodes for Purchase Items">
                        <i class="bi bi-upc-scan me-1"></i> Print Barcode
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#quickProductModal" title="Quick Add New Product">
                        <i class="bi bi-box-seam me-1"></i> + Add Product
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-bold" data-grid-add-row="true" onclick="addBillingRow(null, { focusItem: true })">
                        <i class="bi bi-plus-circle me-1"></i> Add Purchase Line
                    </button>
                    <?php if ($enableItemPictureAgainstBarcode): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="btnPurchaseAddPicture" onclick="openPurchaseUnitPicturesModal()" title="Capture or upload individual photographs against each unit barcode">
                        <i class="bi bi-camera-fill me-1"></i> Add Picture <span id="purchasePicTotalBadge" class="badge bg-primary text-white ms-1 d-none">0</span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Items Grid -->
    <div class="card-custom mb-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table billing-grid-table table-bordered mb-0">
                    <thead class="table-light">
                        <tr class="align-middle">
                            <th style="width: 40px;" class="text-center">#</th>
                            <th style="min-width: 240px;">Item Description</th>
                            <?php if ($barcodeAutoPerRow): ?>
                                <th style="width: 140px;" class="text-center"><i class="bi bi-upc me-1 text-primary"></i>Barcode</th>
                            <?php endif; ?>
                            <?php if ($gstEnabled): ?>
                                <th style="width: 110px;" class="text-center">HSN/SAC</th>
                            <?php endif; ?>
                            <th style="width: 130px;" class="text-center">Quantity</th>
                            <th style="width: 120px;" class="text-end">Cost Rate (₹)<?= $taxInclusiveActive ? ' <span class="badge bg-info-subtle text-info-emphasis fw-normal" style="font-size:0.65rem;">Incl.</span>' : '' ?></th>
                            <?php if ($enableItemDiscountPercent): ?>
                                <th style="width: 100px;" class="text-end">Disc %</th>
                            <?php endif; ?>
                            <?php if ($enableItemDiscount): ?>
                                <th style="width: 125px;" class="text-end">Disc (₹)</th>
                            <?php endif; ?>
                            <th style="width: 120px;" class="text-end">Taxable (₹)</th>
                            <?php if ($gstEnabled): ?>
                                <th style="width: 95px;" class="text-center">GST %</th>
                            <?php endif; ?>
                            <th style="width: 130px;" class="text-end">Total (₹)</th>
                            <?php if ($salePriceInGrid): ?>
                                <th style="width: 110px;" class="text-end text-success">Sale %</th>
                                <th style="width: 130px;" class="text-end text-success">Sale Price (₹)</th>
                            <?php endif; ?>
                            <th style="width: 50px;" class="text-center"><i class="bi bi-trash"></i></th>
                        </tr>
                    </thead>
                    <tbody id="billingItemsBody">
                        <!-- Dynamically populated -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bottom Summary -->
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card-custom h-100">
                <div class="card-body">
                    <?php if (!empty($enableBillAdjustments)): ?>
                        <?php
                        $billAdjContext = 'purchase';
                        $billAdjMasters = $billAdjustmentMasters ?? [];
                        $existingBillAdjustments = $existingAdjustments ?? [];
                        require __DIR__ . '/../../partials/bill_adjustments_grid.php';
                        $existingNotesVal = !empty($purchase) ? (string)($purchase['notes'] ?? '') : '';
                        $notesHasNewline = str_contains($existingNotesVal, "\n") || str_contains($existingNotesVal, "\r");
                        ?>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">Supplier Remarks / Notes</label>
                            <?php if ($notesHasNewline): ?>
                                <textarea name="notes" data-grid-narration="true" class="form-control form-control-sm" rows="1" style="height:31px;min-height:31px;resize:vertical;" placeholder="Purchase notes..."><?= e($existingNotesVal) ?></textarea>
                            <?php else: ?>
                                <input type="text" name="notes" data-grid-narration="true" class="form-control form-control-sm" placeholder="Purchase notes..." value="<?= e($existingNotesVal) ?>">
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <label class="form-label fw-semibold small">Supplier Remarks / Notes</label>
                        <textarea name="notes" data-grid-narration="true" class="form-control" rows="3" placeholder="Purchase notes..."><?= !empty($purchase) ? e($purchase['notes']) : '' ?></textarea>
                    <?php endif; ?>
                    <?php if ($gstEnabled): ?>
                    <div class="mt-3 pt-2 border-top d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_reverse_charge" id="chkPurchaseRcm" value="1" <?= !empty($purchase['is_reverse_charge']) ? 'checked' : '' ?> onchange="document.getElementById('rcmTaxWrap').classList.toggle('d-none', !this.checked);">
                            <label class="form-check-label small fw-semibold" for="chkPurchaseRcm">
                                Reverse Charge Applicable (RCM u/s 9(3) / 9(4))
                            </label>
                            <?php if ($isCompositionPurchase): ?>
                                <div class="text-muted" style="font-size:0.75rem;">Payable separately in CMP-08; non-creditable under Composition Scheme.</div>
                            <?php endif; ?>
                        </div>
                        <div id="rcmTaxWrap" class="<?= !empty($purchase['is_reverse_charge']) ? '' : 'd-none' ?>" style="min-width: 190px;">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">RCM Tax ₹</span>
                                <input type="number" step="0.01" min="0" name="rcm_tax_amount" class="form-control text-end" placeholder="Auto / Manual" value="<?= !empty($purchase['rcm_tax_amount']) ? e(number_format((float)$purchase['rcm_tax_amount'], 2, '.', '')) : '' ?>">
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-custom">
                <div class="card-body p-3">
                    <table class="table table-sm table-borderless mb-0">
                        <tbody>
                            <tr>
                                <td class="text-muted">Gross Amount:</td>
                                <td class="text-end fw-semibold">₹ <span id="displayGrossAmount">0.00</span></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Taxable Total:</td>
                                <td class="text-end fw-semibold">₹ <span id="displayTaxableAmount">0.00</span></td>
                            </tr>
                            <?php if ($gstEnabled): ?>
                                <tr id="cgstRow">
                                    <td class="text-muted"><?= $isCompositionPurchase ? 'Supplier CGST (No ITC):' : 'Input CGST:' ?></td>
                                    <td class="text-end text-warning">₹ <span id="displayCgstAmount">0.00</span></td>
                                </tr>
                                <tr id="sgstRow">
                                    <td class="text-muted"><?= $isCompositionPurchase ? 'Supplier SGST (No ITC):' : 'Input SGST:' ?></td>
                                    <td class="text-end text-warning">₹ <span id="displaySgstAmount">0.00</span></td>
                                </tr>
                                <tr id="igstRow" style="display: none;">
                                    <td class="text-muted"><?= $isCompositionPurchase ? 'Supplier IGST (No ITC):' : 'Input IGST (Interstate):' ?></td>
                                    <td class="text-end text-warning">₹ <span id="displayIgstAmount">0.00</span></td>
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
                                    <input type="number" name="paid_amount" id="inputPaidAmount" class="form-control form-control-sm text-end fw-bold d-inline-block" style="max-width: 140px;" step="0.01" value="<?= !empty($purchase) ? (float)$purchase['paid_amount'] : '0.00' ?>" <?= !empty($purchase) ? 'data-manual="true"' : '' ?> oninput="this.dataset.manual='true'; calculateBillingTotals();">
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted fw-semibold">Balance Payable:</td>
                                <td class="text-end fw-bold text-danger">₹ <span id="displayBalanceAmount">0.00</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <input type="hidden" name="gross_amount" id="inputGrossAmount" value="0.00">
                    <input type="hidden" name="taxable_amount" id="inputTaxableAmount" value="0.00">
                    <input type="hidden" name="cgst_amount" id="inputCgstAmount" value="0.00">
                    <input type="hidden" name="sgst_amount" id="inputSgstAmount" value="0.00">
                    <input type="hidden" name="igst_amount" id="inputIgstAmount" value="0.00">
                    <input type="hidden" name="total_tax_amount" id="inputTotalTaxAmount" value="0.00">
                    <input type="hidden" name="round_off" id="inputRoundOff" value="0.00">
                    <input type="hidden" name="grand_total" id="inputGrandTotal" value="0.00">
                    <input type="hidden" name="balance_amount" id="inputBalanceAmount" value="0.00">
                    <input type="hidden" name="submit_token" value="<?= e($submitToken ?? '') ?>">
                    <input type="hidden" name="settlement_window_used" id="inputSettlementWindowUsed" value="0">
                    <div id="settlementHiddenInputs"></div>

                    <div class="d-flex justify-content-end gap-2 mt-3 pt-3 border-top">
                        <button type="button" data-enter-save="true" onclick="submitPurchaseBill()" class="btn btn-warning fw-bold px-4 shadow-sm">
                            <?= !empty($purchase) ? '<i class="bi bi-check-circle me-1"></i> Update Purchase Bill' : '<i class="bi bi-check2-circle me-1"></i> Save Purchase Bill' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Quick Add Vendor Modal -->
<?php if (!empty($enableSettlementWindow)): ?>
    <?php
    $settlementContext = 'purchase';
    require __DIR__ . '/../../partials/settlement_modal.php';
    ?>
<?php endif; ?>
<div class="modal fade" id="quickVendorModal" tabindex="-1" aria-labelledby="quickVendorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-warning text-dark py-3">
                <h5 class="modal-title fw-bold" id="quickVendorModalLabel">
                    <i class="bi bi-building-add me-2"></i> Add New Supplier / Vendor
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="quickVendorForm">
                <?= csrf_field() ?>
                <input type="hidden" name="company_id" value="<?= e($companyId ?? \App\Core\Session::getCompanyId()) ?>">
                <div class="modal-body p-3">
                    <div id="quickVendorAlert" class="alert alert-danger d-none py-2 small"></div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Supplier / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="quickVendorName" class="form-control form-control-sm" placeholder="e.g. Reliable Traders Pvt Ltd" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Number</label>
                            <input type="tel" name="mobile" id="quickVendorMobile" class="form-control form-control-sm" placeholder="10-digit mobile" maxlength="10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">GSTIN (Optional)</label>
                            <input type="text" name="gstin" id="quickVendorGstin" class="form-control form-control-sm text-uppercase" placeholder="27ABCDE1234F1Z5" maxlength="15">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State <span class="text-danger">*</span></label>
                            <select name="state" id="quickVendorState" class="form-select form-select-sm" required>
                                <?php foreach (INDIAN_STATES as $code => $stName): ?>
                                    <option value="<?= e($stName) ?>" <?= (strcasecmp($stName, $companyState) === 0) ? 'selected' : '' ?>>
                                        <?= e($stName) ?> (<?= $code ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email (Optional)</label>
                            <input type="email" name="email" id="quickVendorEmail" class="form-control form-control-sm" placeholder="supplier@example.com">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Address / City (Optional)</label>
                        <input type="text" name="address" id="quickVendorAddress" class="form-control form-control-sm" placeholder="Shop / Office address">
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSubmitQuickVendor" class="btn btn-sm btn-warning text-dark fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Create Vendor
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
                            <label class="form-label fw-semibold small">Purchase / Cost Rate (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="purchase_rate" id="quickProductPurchaseRate" class="form-control form-control-sm text-end fw-bold" placeholder="0.00" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Selling Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="selling_rate" id="quickProductSellingRate" class="form-control form-control-sm text-end" placeholder="0.00">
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

<?php if ($salePriceInPopup): ?>
<!-- Update Item Sale Price Modal (Global Settings: Set Sale Price in Purchase) -->
<div class="modal fade" id="updateSalePriceModal" tabindex="-1" aria-labelledby="updateSalePriceModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-success text-white py-3">
                <h5 class="modal-title fs-6 fw-bold" id="updateSalePriceModalLabel">
                    <i class="bi bi-tag-fill me-2"></i> Update Item Sale Price
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="updateSalePriceForm">
                <?= csrf_field() ?>
                <input type="hidden" name="item_id" id="spItemId" value="">
                <input type="hidden" name="quantity" id="spRawQty" value="1">
                <input type="hidden" name="rate" id="spRawRate" value="0">
                <input type="hidden" name="discount_percent" id="spRawDiscPct" value="0">
                <input type="hidden" name="discount_amount" id="spRawDiscAmt" value="0">
                <input type="hidden" name="discount_mode" id="spRawDiscMode" value="percent">
                <input type="hidden" name="gst_rate" id="spRawGstRate" value="0">
                <input type="hidden" name="tax_inclusive" id="spRawTaxIncl" value="<?= $taxInclusiveActive ? '1' : '0' ?>">
                <input type="hidden" name="cost_basis" id="spCostBasisInput" value="0">

                <div class="modal-body p-3">
                    <div id="spAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <?php if (!$canEditItemPrice): ?>
                        <div class="alert alert-warning py-2 small mb-3">
                            <i class="bi bi-shield-lock me-1"></i> You do not have permission (<code>items.edit</code>) to update Item Master sale prices.
                        </div>
                    <?php endif; ?>

                    <!-- Item & Purchase Cost Breakdown -->
                    <div class="p-3 bg-light border rounded-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-bold text-dark" id="spItemNameDisplay">—</div>
                            <span class="badge bg-secondary-subtle text-dark border" id="spCurrentSaleBadge">Current Sale: ₹0.00</span>
                        </div>
                        <div class="row g-2 small text-muted">
                            <div class="col-6">Purchase Qty: <strong class="text-dark" id="spQtyDisplay">0</strong></div>
                            <div class="col-6 text-end">Purchase Rate: <strong class="text-dark" id="spRateDisplay">₹0.00</strong></div>
                            <div class="col-6">Discount: <strong class="text-dark" id="spDiscountDisplay">₹0.00 (0%)</strong></div>
                            <div class="col-6 text-end">GST: <strong class="text-dark" id="spGstDisplay">0%</strong></div>
                        </div>
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small fw-semibold text-primary">Purchase Cost Basis (Per Unit)</div>
                                <div class="text-muted" style="font-size: 0.72rem;" id="spCostBasisNote">Net taxable unit cost (excludes recoverable Input GST)</div>
                            </div>
                            <div class="fs-5 fw-bold text-primary" id="spCostBasisDisplay">₹0.00</div>
                        </div>
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small fw-semibold text-dark">Cost + GST (Per Unit)</div>
                                <div class="text-muted" style="font-size: 0.72rem;" id="spCostWithGstNote">Landing price including GST</div>
                            </div>
                            <div class="fs-5 fw-bold text-dark" id="spCostWithGstDisplay">₹0.00</div>
                        </div>
                    </div>

                    <!-- Calculation Method Selection -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-2">Calculation Method</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="calculation_method" id="spMethodPercentage" value="percentage" checked>
                                <label class="form-check-label small fw-semibold" for="spMethodPercentage">Calculate Sale Price by Percentage</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="calculation_method" id="spMethodManual" value="manual">
                                <label class="form-check-label small fw-semibold" for="spMethodManual">Enter Sale Price Manually</label>
                            </div>
                        </div>
                    </div>

                    <!-- Interconnected Two-Way Inputs -->
                    <div class="row g-3 mb-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="spMarkupPercent">Profit / Markup Percentage (%)</label>
                            <div class="input-group input-group-sm">
                                <input type="number" name="markup_percent" id="spMarkupPercent" class="form-control text-end fw-semibold" step="0.01" value="0.00" placeholder="0.00">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small" for="spSalePrice">Sale Price (₹) <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" name="sale_price" id="spSalePrice" class="form-control text-end fw-bold text-success" step="0.01" min="0" value="0.00" placeholder="0.00" required>
                            </div>
                        </div>
                    </div>

                    <div id="spBelowCostWarning" class="alert alert-warning py-2 small d-none mb-0 mt-2">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> Warning: Entered Sale Price is lower than the Purchase Cost Basis.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSaveSalePrice" class="btn btn-sm btn-success fw-bold px-3" data-enter-save="true" <?= !$canEditItemPrice ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i> Save Sale Price
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="<?= asset('js/billing.js') ?>"></script>
<script>
window.AVAILABLE_VENDORS = <?= json_encode($vendors) ?>;
window.AVAILABLE_ITEMS = <?= json_encode($items) ?>;
window.COMPANY_STATE_CODE = "<?= e($companyStateCode) ?>";
window.IS_INTERSTATE = false;
window.IS_PURCHASE = true; // Use purchase_rate when populating rows
window.ENABLE_ITEM_DISCOUNT = <?= $enableItemDiscount ? 'true' : 'false' ?>;
window.ENABLE_ITEM_DISCOUNT_PERCENT = <?= $enableItemDiscountPercent ? 'true' : 'false' ?>;
window.ENABLE_AMOUNT_WISE_DISCOUNT = window.ENABLE_ITEM_DISCOUNT;
window.TAX_INCLUSIVE = <?= $taxInclusiveActive ? 'true' : 'false' ?>;
window.ENABLE_SET_SALE_PRICE_IN_PURCHASE = <?= $enableSetSalePrice ? 'true' : 'false' ?>;
window.SET_SALE_PRICE_MODE = "<?= e($setSalePriceMode) ?>";
window.CAN_EDIT_ITEM_PRICE = <?= $canEditItemPrice ? 'true' : 'false' ?>;
window.PURCHASE_AUTO_ROW_BARCODE = <?= $barcodeAutoPerRow ? 'true' : 'false' ?>;
window.BARCODE_ALLOW_DUPLICATE = <?= $barcodeAllowDuplicate ? 'true' : 'false' ?>;
window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE = <?= $enableItemPictureAgainstBarcode ? 'true' : 'false' ?>;
window.BARCODE_SEQ_CONFIG = {
    nextNumber: <?= (int)$barcodeNextNumber ?>,
    usePrefix: <?= $barcodeUsePrefix ? 'true' : 'false' ?>,
    prefix: <?= json_encode($barcodePrefix) ?>
};

function onVendorSelected(vendor) {
    if (!vendor) return;
    const state = vendor.state || '';
    const stateCode = vendor.state_code || '27';
    const gstin = vendor.gstin || '';
    const outstanding = parseFloat(vendor.bill_outstanding || 0);

    window.IS_INTERSTATE = (stateCode !== window.COMPANY_STATE_CODE);

    const isGst = window.GST_ENABLED;
    if (isGst) {
        const cgstEl = document.getElementById('cgstRow');
        const sgstEl = document.getElementById('sgstRow');
        const igstEl = document.getElementById('igstRow');
        if (cgstEl) cgstEl.style.display = window.IS_INTERSTATE ? 'none' : 'table-row';
        if (sgstEl) sgstEl.style.display = window.IS_INTERSTATE ? 'none' : 'table-row';
        if (igstEl) igstEl.style.display = window.IS_INTERSTATE ? 'table-row' : 'none';
    }

    document.getElementById('vendorInfoBadge').innerHTML = `
        <span class="me-2"><i class="bi bi-geo-alt"></i> ${state} (${stateCode})</span>
        <span class="me-2"><i class="bi bi-shield-check"></i> ${gstin || 'Unregistered'}</span>
        <span class="text-warning fw-bold">Payable: ₹${outstanding.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
    `;

    calculateBillingTotals();
}

function onVendorCleared() {
    document.getElementById('vendorInfoBadge').innerHTML = '';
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

function submitPurchaseBill() {
    const form = document.getElementById('purchaseBillForm');
    const vendorSelect = document.getElementById('vendorSelect');

    if (!vendorSelect || !vendorSelect.value) {
        alert('Please type and select a supplier / vendor from the suggestions.');
        const searchInput = document.getElementById('vendorSearchInput');
        if (searchInput) searchInput.focus();
        return;
    }

    if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.syncPurchaseUnitPictureInputs === 'function') {
        window.syncPurchaseUnitPictureInputs();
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
            r.querySelectorAll('input, select').forEach(el => el.disabled = true);
        }
    });

    if (validCount === 0) {
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
        alert('Please select at least one item with a valid quantity.');
        return;
    }

    const settlementEnabled = <?= !empty($enableSettlementWindow) ? 'true' : 'false' ?>;
    if (settlementEnabled && typeof window.openVoucherSettlementModal === 'function') {
        rows.forEach(r => r.querySelectorAll('input, select').forEach(el => el.disabled = false));
        const grandVal = parseFloat(document.getElementById('inputGrandTotal')?.value || 0);

        window.openVoucherSettlementModal(grandVal, function(entries) {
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
        }, { confirmLabel: '<i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save Bill' });
        return;
    }

    if (form.dataset.submitting === '1') return;
    form.dataset.submitting = '1';
    form.submit();
}

// Auto-focus & prefill Vendor Name when quick vendor modal opens; clean reset on close
const quickVendorModalEl = document.getElementById('quickVendorModal');
if (quickVendorModalEl) {
    quickVendorModalEl.addEventListener('shown.bs.modal', function () {
        this.dataset.quickOpening = '';
        const alertEl = document.getElementById('quickVendorAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const nameInput = document.getElementById('quickVendorName');
        const hiddenVend = document.getElementById('vendorSelect');
        const searchInput = document.getElementById('vendorSearchInput');
        if (nameInput) {
            const prefill = (this.dataset.pendingPrefill || '').trim()
                || ((!hiddenVend || !hiddenVend.value) && searchInput ? searchInput.value.trim() : '');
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

    quickVendorModalEl.addEventListener('hidden.bs.modal', function () {
        const returnFocusId = this.dataset.returnFocusId || 'vendorSearchInput';
        this.dataset.quickOpening = '';
        this.dataset.pendingPrefill = '';
        this.dataset.returnFocusId = '';
        const formEl = document.getElementById('quickVendorForm');
        if (formEl) formEl.reset();
        const alertEl = document.getElementById('quickVendorAlert');
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
        const hiddenVend = document.getElementById('vendorSelect');
        if (hiddenVend && !hiddenVend.value) {
            document.getElementById(returnFocusId)?.focus();
        }
    });
}

// Quick Vendor Form Submit via AJAX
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
                console.error('Non-JSON response:', text);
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

            // Add new vendor to available list
            if (Array.isArray(window.AVAILABLE_VENDORS)) {
                window.AVAILABLE_VENDORS.unshift(vendor);
            }

            // Auto-select in purchase form via shared autocomplete API
            if (window.vendorSearchApi && typeof window.vendorSearchApi.selectEntity === 'function') {
                window.vendorSearchApi.selectEntity(vendor);
            } else {
                const vendorSelect = document.getElementById('vendorSelect');
                const vendorSearchInput = document.getElementById('vendorSearchInput');
                const btnClear = document.getElementById('btnClearVendor');
                if (vendorSelect) vendorSelect.value = vendor.id;
                if (vendorSearchInput) vendorSearchInput.value = vendor.name + (vendor.mobile ? ' (' + vendor.mobile + ')' : '');
                if (btnClear) btnClear.classList.remove('d-none');
                onVendorSelected(vendor);
            }

            // Hide modal & reset form
            const modalInstance = window.bootstrap?.Modal?.getInstance(quickVendorModalEl) || (window.bootstrap?.Modal ? new bootstrap.Modal(quickVendorModalEl) : null);
            if (modalInstance) {
                modalInstance.hide();
            } else {
                quickVendorModalEl.querySelector('[data-bs-dismiss="modal"]')?.click();
            }
            quickVendorForm.reset();

            // Notify user
            if (typeof showToast === 'function') {
                showToast(`Vendor "${vendor.name}" created and selected!`, 'success');
            }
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

window.EXISTING_ITEMS = <?= !empty($purchase['items']) ? json_encode($purchase['items']) : '[]' ?>;
window.SELECTED_VENDOR = <?= !empty($purchase) ? json_encode([
    'id' => $purchase['vendor_id'],
    'name' => $purchase['vendor_name'],
    'state' => $purchase['vendor_state'] ?? '',
    'state_code' => $purchase['vendor_state_code'] ?? '27',
    'gstin' => $purchase['vendor_gstin'] ?? '',
    'bill_outstanding' => 0
]) : 'null' ?>;

document.addEventListener('DOMContentLoaded', function() {
    window.vendorSearchApi = initEntitySearch({
        inputId: 'vendorSearchInput',
        hiddenId: 'vendorSelect',
        dropdownId: 'vendorDropdownList',
        clearBtnId: 'btnClearVendor',
        dataList: window.AVAILABLE_VENDORS,
        entityType: 'vendor',
        onSelect: onVendorSelected,
        onClear: onVendorCleared,
        quickCreate: {
            modalId: 'quickVendorModal',
            formId: 'quickVendorForm',
            nameInputId: 'quickVendorName',
            alertId: 'quickVendorAlert',
            label: 'Vendor'
        }
    });

    if (window.SELECTED_VENDOR) {
        onVendorSelected(window.SELECTED_VENDOR);
    }

    if (Array.isArray(window.EXISTING_ITEMS) && window.EXISTING_ITEMS.length > 0) {
        window.EXISTING_ITEMS.forEach(it => {
            addBillingRow(it);
        });
    } else {
        addBillingRow();
    }
});

// Update Item Sale Price Popup Controller (Global Settings: Set Sale Price in Purchase)
(function() {
    const modalEl = document.getElementById('updateSalePriceModal');
    const formEl = document.getElementById('updateSalePriceForm');
    if (!modalEl || !formEl) return;

    const alertEl = document.getElementById('spAlert');
    const belowCostEl = document.getElementById('spBelowCostWarning');
    const pctInput = document.getElementById('spMarkupPercent');
    const priceInput = document.getElementById('spSalePrice');
    const methodPctRadio = document.getElementById('spMethodPercentage');
    const methodManualRadio = document.getElementById('spMethodManual');
    const saveBtn = document.getElementById('btnSaveSalePrice');

    let currentCostBasis = 0.00;
    let activeRowId = 0;
    let openedFromRateEnter = false;

    function toggleBelowCostWarning(saleVal) {
        if (!belowCostEl) return;
        const show = currentCostBasis > 0 && Number.isFinite(saleVal) && saleVal < currentCostBasis;
        belowCostEl.classList.toggle('d-none', !show);
    }

    function syncFromPercentage() {
        if (methodPctRadio) methodPctRadio.checked = true;
        const raw = parseFloat(pctInput.value);
        if (!Number.isFinite(raw)) {
            toggleBelowCostWarning(NaN);
            return;
        }
        const res = window.calculateSalePriceTwoWay({
            costBasis: currentCostBasis,
            source: 'percentage',
            markupPercent: raw
        });
        priceInput.value = res.salePrice.toFixed(2);
        toggleBelowCostWarning(res.salePrice);
    }

    function syncFromManualPrice() {
        if (methodManualRadio) methodManualRadio.checked = true;
        const raw = parseFloat(priceInput.value);
        if (!Number.isFinite(raw)) {
            toggleBelowCostWarning(NaN);
            return;
        }
        if (raw < 0) {
            priceInput.value = '0.00';
            pctInput.value = currentCostBasis > 0 ? '-100.00' : '0.00';
            toggleBelowCostWarning(0);
            return;
        }
        const res = window.calculateSalePriceTwoWay({
            costBasis: currentCostBasis,
            source: 'manual',
            salePrice: raw
        });
        pctInput.value = res.markupPercent.toFixed(2);
        toggleBelowCostWarning(res.salePrice);
    }

    pctInput.addEventListener('input', syncFromPercentage);
    priceInput.addEventListener('input', syncFromManualPrice);

    methodPctRadio?.addEventListener('change', function() {
        if (this.checked) {
            pctInput.focus();
            try { pctInput.select(); } catch (err) {}
        }
    });
    methodManualRadio?.addEventListener('change', function() {
        if (this.checked) {
            priceInput.focus();
            try { priceInput.select(); } catch (err) {}
        }
    });

    window.openSalePriceModalForRow = function(rowId, opts = null) {
        if (window.ENABLE_SET_SALE_PRICE_IN_PURCHASE !== true || window.SET_SALE_PRICE_MODE === 'grid') return;
        const row = document.getElementById(`row_${rowId}`);
        if (!row) return;

        const itemId = parseInt(row.querySelector('.item-id-input')?.value || '0', 10);
        if (!itemId) {
            if (typeof showToast === 'function') {
                showToast('Please select an item first before setting its Sale Price.', 'warning');
            }
            row.querySelector('.item-search-input')?.focus();
            return;
        }

        const itemObj = (window.AVAILABLE_ITEMS || []).find(it => parseInt(it.id, 10) === itemId);
        const itemName = row.querySelector('.item-name-input')?.value || itemObj?.name || 'Item';
        const currentSale = parseFloat(itemObj?.selling_rate || 0) || 0;
        const unitLabel = row.querySelector('.item-unit-input')?.value || itemObj?.unit_name || 'PCS';
        const costInfo = window.computePurchaseRowCostBasis(row);
        if (!costInfo) return;

        activeRowId = rowId;
        openedFromRateEnter = !!(opts && opts.fromRateEnter === true);
        currentCostBasis = costInfo.unitCostBasis;

        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }

        document.getElementById('spItemId').value = String(itemId);
        document.getElementById('spRawQty').value = String(costInfo.qty);
        document.getElementById('spRawRate').value = String(costInfo.rate);
        document.getElementById('spRawDiscPct').value = String(costInfo.discPct);
        document.getElementById('spRawDiscAmt').value = String(costInfo.discAmt);
        document.getElementById('spRawDiscMode').value = costInfo.discMode;
        document.getElementById('spRawGstRate').value = String(costInfo.gstRate);
        document.getElementById('spRawTaxIncl').value = costInfo.taxInclusive ? '1' : '0';
        document.getElementById('spCostBasisInput').value = currentCostBasis.toFixed(2);

        document.getElementById('spItemNameDisplay').textContent = itemName;
        document.getElementById('spCurrentSaleBadge').textContent = `Current Sale: ₹${currentSale.toFixed(2)}`;
        document.getElementById('spQtyDisplay').textContent = `${costInfo.qty} ${unitLabel}`;
        document.getElementById('spRateDisplay').textContent = `₹${costInfo.rate.toFixed(2)}`;
        document.getElementById('spDiscountDisplay').textContent = `₹${costInfo.discAmt.toFixed(2)} (${costInfo.discPct.toFixed(2)}%)`;

        const gstText = !costInfo.gstEnabled
            ? 'Non-GST'
            : `${costInfo.gstRate}% (${costInfo.taxInclusive ? 'Inclusive' : 'Exclusive'}, ₹${costInfo.taxAmt.toFixed(2)})`;
        document.getElementById('spGstDisplay').textContent = gstText;
        document.getElementById('spCostBasisDisplay').textContent = `₹${currentCostBasis.toFixed(2)}`;
        document.getElementById('spCostBasisNote').textContent = costInfo.gstEnabled && costInfo.gstRate > 0
            ? 'Net taxable unit cost (excludes recoverable Input GST)'
            : 'Net unit purchase cost after item discount';
        document.getElementById('spCostWithGstDisplay').textContent = `₹${costInfo.unitCostWithGst.toFixed(2)}`;
        document.getElementById('spCostWithGstNote').textContent = costInfo.gstEnabled && costInfo.gstRate > 0
            ? `₹${currentCostBasis.toFixed(2)} cost + ₹${costInfo.unitTaxAmt.toFixed(2)} GST (${costInfo.gstRate}%)`
            : 'No GST applicable';

        // Initialize two-way inputs cleanly from current saved Sale Price (or Cost Basis if unset)
        if (currentSale > 0) {
            const initRes = window.calculateSalePriceTwoWay({
                costBasis: currentCostBasis,
                source: 'manual',
                salePrice: currentSale
            });
            priceInput.value = initRes.salePrice.toFixed(2);
            pctInput.value = initRes.markupPercent.toFixed(2);
            if (methodPctRadio) methodPctRadio.checked = true;
            toggleBelowCostWarning(initRes.salePrice);
        } else {
            pctInput.value = '0.00';
            priceInput.value = currentCostBasis.toFixed(2);
            if (methodPctRadio) methodPctRadio.checked = true;
            toggleBelowCostWarning(currentCostBasis);
        }

        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };

    modalEl.addEventListener('shown.bs.modal', function() {
        const focusEl = (methodManualRadio && methodManualRadio.checked) ? priceInput : pctInput;
        focusEl.focus();
        try { focusEl.select(); } catch (err) {}
    });

    modalEl.addEventListener('hidden.bs.modal', function() {
        const wasFromRateEnter = openedFromRateEnter;
        openedFromRateEnter = false;
        if (activeRowId > 0) {
            const row = document.getElementById(`row_${activeRowId}`);
            const rateEl = row ? row.querySelector('.item-rate') : null;
            if (wasFromRateEnter && rateEl && typeof window.focusNextFormField === 'function') {
                window.focusNextFormField(rateEl);
            } else {
                const fallbackEl = rateEl || (row ? row.querySelector('.item-qty') : null);
                if (fallbackEl) fallbackEl.focus();
            }
        }
    });

    // Auto-initiate Update Sale Price popup when Enter is pressed after entering Purchase Rate
    const gridTbody = document.getElementById('billingItemsBody');
    if (gridTbody) {
        gridTbody.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter') return;
            if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
            if (window.ENABLE_SET_SALE_PRICE_IN_PURCHASE !== true || window.SET_SALE_PRICE_MODE === 'grid') return;
            const target = e.target;
            if (!target || !target.classList || !target.classList.contains('item-rate')) return;
            if (modalEl.classList.contains('show')) return;

            const row = target.closest('tr.billing-row');
            if (!row || !row.id) return;
            const itemId = parseInt(row.querySelector('.item-id-input')?.value || '0', 10);
            const rateVal = parseFloat(target.value || '0') || 0;
            if (itemId <= 0 || rateVal <= 0) return;

            const promptKey = `${itemId}:${rateVal.toFixed(2)}`;
            if (row.dataset.salePricePromptedKey === promptKey) {
                return;
            }

            e.preventDefault();
            e.stopPropagation();
            row.dataset.salePricePromptedKey = promptKey;
            const rowId = parseInt(row.id.replace('row_', ''), 10);
            if (!isNaN(rowId) && rowId > 0) {
                window.openSalePriceModalForRow(rowId, { fromRateEnter: true });
            }
        });
    }

    formEl.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (formEl.dataset.submitting === '1') return;

        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }

        if (window.CAN_EDIT_ITEM_PRICE !== true) {
            alertEl.textContent = 'You do not have permission (items.edit) to update Item Master sale prices.';
            alertEl.classList.remove('d-none');
            return;
        }

        const saleVal = parseFloat(priceInput.value);
        if (!Number.isFinite(saleVal) || saleVal < 0) {
            alertEl.textContent = 'Please enter a valid non-negative Sale Price.';
            alertEl.classList.remove('d-none');
            priceInput.focus();
            return;
        }

        formEl.dataset.submitting = '1';
        const origHtml = saveBtn.innerHTML;
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';

        try {
            const formData = new FormData(formEl);
            const response = await fetch('<?= url('/items/update-sale-price') ?>', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            });

            const res = await response.json();
            if (!response.ok || !res.success || !res.data) {
                alertEl.textContent = (res && res.message) ? res.message : 'Failed to update Sale Price.';
                alertEl.classList.remove('d-none');
                return;
            }

            const updatedId = parseInt(res.data.id, 10);
            const updatedPrice = parseFloat(res.data.selling_rate || 0);

            // Sync AVAILABLE_ITEMS and all duplicate rows referencing this item in current Purchase Entry
            if (Array.isArray(window.AVAILABLE_ITEMS)) {
                const catalogMatch = window.AVAILABLE_ITEMS.find(it => parseInt(it.id, 10) === updatedId);
                if (catalogMatch) {
                    catalogMatch.selling_rate = updatedPrice;
                }
            }
            document.querySelectorAll('#billingItemsBody tr.billing-row').forEach(function(r) {
                const rid = parseInt(r.querySelector('.item-id-input')?.value || '0', 10);
                if (rid === updatedId) {
                    const btn = r.querySelector('.btn-set-sale-price');
                    if (btn) {
                        btn.classList.remove('btn-outline-success');
                        btn.classList.add('btn-success', 'text-white');
                        btn.title = `Sale Price Updated: ₹${updatedPrice.toFixed(2)} — Click to Edit`;
                    }
                }
            });

            const instance = window.bootstrap?.Modal?.getInstance(modalEl);
            if (instance) instance.hide();

            if (typeof showToast === 'function') {
                showToast(res.message || `Sale Price updated to ₹${updatedPrice.toFixed(2)}.`, 'success');
            }
        } catch (err) {
            alertEl.textContent = 'Network or server error occurred. Please try again.';
            alertEl.classList.remove('d-none');
        } finally {
            formEl.dataset.submitting = '';
            saveBtn.disabled = false;
            saveBtn.innerHTML = origHtml;
        }
    });
})();

<?php if ($canPrintBarcode): ?>
function openPurchaseBarcodePrint() {
    const rows = document.querySelectorAll('#billingItemsBody tr.billing-row');
    const items = [];
    const usedPreviewBcs = new Set();
    const seqCfg = window.BARCODE_SEQ_CONFIG || { nextNumber: 1000, usePrefix: false, prefix: '' };
    const seqPfx = seqCfg.usePrefix ? String(seqCfg.prefix || '').trim() : '';
    let seqCursor = Math.max(1, parseInt(seqCfg.nextNumber || 1000, 10) || 1000);
    const nextUniquePreviewBc = () => {
        let cand = seqPfx + String(seqCursor);
        let guard = 0;
        while (usedPreviewBcs.has(cand.toLowerCase()) && guard < 10000) {
            seqCursor++;
            cand = seqPfx + String(seqCursor);
            guard++;
        }
        seqCursor++;
        usedPreviewBcs.add(cand.toLowerCase());
        return cand;
    };
    rows.forEach(r => {
        const itemId = parseInt(r.querySelector('.item-id-input')?.value || '0', 10);
        if (!itemId) return;
        const catalog = (window.AVAILABLE_ITEMS || []).find(it => parseInt(it.id, 10) === itemId) || {};
        const qty = parseFloat(r.querySelector('.item-qty')?.value || '1') || 1;
        const rate = parseFloat(r.querySelector('.item-rate')?.value || catalog.purchase_rate || '0') || 0;
        const gridSaleInp = r.querySelector('.item-sale-price');
        const salePrice = gridSaleInp ? (parseFloat(gridSaleInp.value || '0') || 0) : (parseFloat(catalog.selling_rate || '0') || 0);
        const gstRate = parseFloat(r.querySelector('.item-gst-rate')?.value || catalog.gst_rate || '0') || 0;
        const rowIdNum = parseInt(r.id.replace('row_', ''), 10);
        const itemName = r.querySelector('.item-name-input')?.value || catalog.name || 'Item';
        const mrpVal = parseFloat(catalog.mrp || '0') || 0;

        if (window.BARCODE_ALLOW_DUPLICATE === true) {
            if (typeof window.getExpandedUnitBarcodesForRow === 'function') {
                const unitBcs = window.getExpandedUnitBarcodesForRow(rowIdNum) || [];
                if (unitBcs.length > 0) {
                    unitBcs.forEach(ubc => {
                        usedPreviewBcs.add(String(ubc || '').toLowerCase());
                        items.push({
                            item_id: itemId,
                            name: itemName,
                            code: catalog.code || '',
                            barcode: ubc,
                            quantity: 1,
                            copies: 1,
                            purchase_rate: rate,
                            selling_rate: salePrice,
                            mrp: mrpVal,
                            gst_rate: gstRate
                        });
                    });
                    return;
                }
            }
            // Fallback expansion when picture module is disabled (still 1 unique barcode per physical unit!)
            const unitCount = Math.max(1, Math.min(200, Math.ceil(qty)));
            const rowBc = (r.querySelector('.item-barcode-input')?.value || '').trim();
            const existingUnitList = (Array.isArray(window.EXISTING_ITEMS) ? window.EXISTING_ITEMS : [])
                .find(it => parseInt(it.id || 0, 10) === parseInt(r.querySelector('.item-purchase-line-id')?.value || '0', 10))?.unit_barcodes || [];
            for (let uIdx = 0; uIdx < unitCount; uIdx++) {
                let ubc = '';
                if (existingUnitList[uIdx] && existingUnitList[uIdx].barcode) {
                    ubc = String(existingUnitList[uIdx].barcode).trim();
                } else if (uIdx === 0 && rowBc && !usedPreviewBcs.has(rowBc.toLowerCase())) {
                    ubc = rowBc;
                }
                if (!ubc || usedPreviewBcs.has(ubc.toLowerCase())) {
                    ubc = nextUniquePreviewBc();
                } else {
                    usedPreviewBcs.add(ubc.toLowerCase());
                }
                items.push({
                    item_id: itemId,
                    name: itemName,
                    code: catalog.code || '',
                    barcode: ubc,
                    quantity: 1,
                    copies: 1,
                    purchase_rate: rate,
                    selling_rate: salePrice,
                    mrp: mrpVal,
                    gst_rate: gstRate
                });
            }
            return;
        }

        let barcode = (r.querySelector('.item-barcode-input')?.value || catalog.barcode || '').trim();
        if (!barcode || usedPreviewBcs.has(barcode.toLowerCase())) {
            barcode = nextUniquePreviewBc();
        } else {
            usedPreviewBcs.add(barcode.toLowerCase());
        }
        items.push({
            item_id: itemId,
            name: itemName,
            code: catalog.code || '',
            barcode,
            quantity: qty,
            copies: Math.max(1, Math.round(qty)),
            purchase_rate: rate,
            selling_rate: salePrice,
            mrp: mrpVal,
            gst_rate: gstRate
        });
    });
    if (!items.length) {
        if (typeof showToast === 'function') showToast('Please add at least one item to the Purchase grid first.', 'warning');
        else alert('Please add at least one item to the Purchase grid first.');
        return;
    }
    if (typeof window.openBarcodePrintModal === 'function') {
        window.openBarcodePrintModal(items, { title: 'Print Purchase Item Barcodes' });
    }
}
<?php endif; ?>
</script>
<?php require dirname(__DIR__, 2) . '/partials/barcode_print_modal.php'; ?>
<?php if ($enableItemPictureAgainstBarcode): ?>
<?php require dirname(__DIR__, 2) . '/partials/barcode_picture_modals.php'; ?>
<?php endif; ?>
