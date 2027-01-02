<!-- Shared Update Item Sale Price Modal (Global Settings: Set Sale Price in Purchase) -->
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
                <input type="hidden" name="tax_inclusive" id="spRawTaxIncl" value="<?= !empty($taxInclusiveActive) ? '1' : '0' ?>">
                <input type="hidden" name="cost_basis" id="spCostBasisInput" value="0">

                <div class="modal-body p-3">
                    <div id="spAlert" class="alert alert-danger d-none py-2 small mb-3"></div>
                    <?php if (empty($canEditItemPrice)): ?>
                        <div class="alert alert-warning py-2 small mb-3">
                            <i class="bi bi-shield-lock me-1"></i> You do not have permission (<code>items.edit</code>) to update Item Master sale prices.
                        </div>
                    <?php endif; ?>

                    <!-- Item & Cost Breakdown -->
                    <div class="p-3 bg-light border rounded-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-bold text-dark" id="spItemNameDisplay">—</div>
                            <span class="badge bg-secondary-subtle text-dark border" id="spCurrentSaleBadge">Current Sale: ₹0.00</span>
                        </div>
                        <div class="row g-2 small text-muted">
                            <div class="col-6"><span id="spQtyLabel">Purchase Qty:</span> <strong class="text-dark" id="spQtyDisplay">0</strong></div>
                            <div class="col-6 text-end"><span id="spRateLabel">Purchase Rate:</span> <strong class="text-dark" id="spRateDisplay">₹0.00</strong></div>
                            <div class="col-6" id="spDiscountWrap">Discount: <strong class="text-dark" id="spDiscountDisplay">₹0.00 (0%)</strong></div>
                            <div class="col-6 text-end" id="spGstWrap">GST: <strong class="text-dark" id="spGstDisplay">0%</strong></div>
                        </div>
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small fw-semibold text-primary" id="spCostBasisLabel">Purchase Cost Basis (Per Unit)</div>
                                <div class="text-muted" style="font-size: 0.72rem;" id="spCostBasisNote">Net taxable unit cost (excludes recoverable Input GST)</div>
                            </div>
                            <div class="fs-5 fw-bold text-primary" id="spCostBasisDisplay">₹0.00</div>
                        </div>
                        <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center" id="spCostWithGstRow">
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
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> Warning: Entered Sale Price is lower than the Cost Basis.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnSaveSalePrice" class="btn btn-sm btn-success fw-bold px-3" data-enter-save="true" <?= empty($canEditItemPrice) ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i> Save Sale Price
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
