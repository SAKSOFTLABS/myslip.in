<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card-custom">
            <div class="card-header">
                <span class="fw-bold"><i class="bi bi-building-gear me-2 text-primary"></i> Company Set Up</span>
            </div>
            <div class="card-body">
                <form action="<?= url('/settings/company/update') ?>" method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>

                    <!-- Company Logo Upload Section -->
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <div class="row align-items-center g-3">
                            <div class="col-md-3 text-center">
                                <div class="p-2 border rounded-3 bg-white shadow-sm d-flex flex-column align-items-center justify-content-center" style="min-height: 120px; max-height: 140px; overflow: hidden;" id="logoPreviewContainer">
                                    <?php if (!empty($company['logo_url'])): ?>
                                        <img src="<?= asset($company['logo_url']) ?>" alt="Company Logo" class="img-fluid" id="logoPreviewImg" style="max-height: 110px; max-width: 100%; object-fit: contain;">
                                    <?php else: ?>
                                        <div id="noLogoPlaceholder" class="text-muted text-center py-3">
                                            <i class="bi bi-image fs-1 text-secondary opacity-50 d-block mb-1"></i>
                                            <span class="small fw-semibold">No Logo Uploaded</span>
                                        </div>
                                        <img src="" alt="Preview" class="img-fluid d-none" id="logoPreviewImg" style="max-height: 110px; max-width: 100%; object-fit: contain;">
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="col-md-9">
                                <h6 class="fw-bold text-dark mb-1"><i class="bi bi-image text-primary me-1"></i> Company Brand Logo</h6>
                                <p class="text-muted small mb-2">Upload your business logo to display on all invoices, cash receipts, and bill designs. Supported formats: <strong>PNG, JPG, JPEG, WEBP, SVG</strong> (Max 3MB).</p>
                                
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <div class="flex-grow-1" style="max-width: 380px;">
                                        <input type="file" name="logo" id="logoFileInput" class="form-control form-control-sm" accept="image/png, image/jpeg, image/webp, image/svg+xml" onchange="previewLogo(this)">
                                    </div>
                                    <?php if (!empty($company['logo_url'])): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="removeLogoCheck" onchange="toggleRemoveLogo(this)">
                                            <label class="form-check-label small text-danger fw-semibold" for="removeLogoCheck">
                                                <i class="bi bi-trash3 me-1"></i> Remove Current Logo
                                            </label>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Company / Business Legal Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" class="form-control" value="<?= e($company['company_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Trade Name / Brand Name</label>
                            <input type="text" name="business_name" class="form-control" value="<?= e($company['business_name'] ?? '') ?>" placeholder="Optional Trade Name">
                        </div>
                    </div>

                    <!-- GST Configuration Box -->
                    <?php
                    $compCfg = $gstCompConfig ?? \App\Services\GstCompositionService::getCompanyConfig((int)($company['id'] ?? 0));
                    $regType = $compCfg['registration_type'] ?? 'regular';
                    $selCat = $compCfg['composition_category'] ?? 'trader';
                    $rulesMap = $gstCompRules ?? \App\Services\GstCompositionService::getAllActiveRules();
                    $evalInfo = $gstCompEval ?? null;
                    ?>
                    <div class="p-3 bg-light rounded-3 border mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <h6 class="fw-bold text-primary mb-0"><i class="bi bi-shield-check me-1"></i> GST Registration Mode</h6>
                                <?php if (!empty($company['gst_enabled']) && $regType === 'composition'): ?>
                                    <span class="badge bg-warning text-dark mt-1">Composition GST &mdash; <?= e(\App\Services\GstCompositionService::CATEGORY_LABELS[$selCat] ?? $selCat) ?> (<?= e((string)$compCfg['effective_rate']) ?>%)</span>
                                <?php elseif (!empty($company['gst_enabled'])): ?>
                                    <span class="badge bg-success-subtle text-success border mt-1">Regular GST Taxpayer</span>
                                <?php endif; ?>
                            </div>
                            <div class="form-check form-switch">
                                <input type="hidden" name="gst_enabled" value="<?= $company['gst_enabled'] ? '1' : '0' ?>">
                                <input class="form-check-input" type="checkbox" name="gst_enabled" value="1" id="gstToggle" <?= $company['gst_enabled'] ? 'checked' : '' ?> onchange="toggleGstFields()">
                                <label class="form-check-label fw-bold small text-dark" for="gstToggle">GST Billing Enabled</label>
                            </div>
                        </div>

                        <div id="gstFieldsDiv" style="<?= !$company['gst_enabled'] ? 'display:none;' : '' ?>">
                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold small">GST Registration Type <span class="text-danger">*</span></label>
                                    <select name="gst_registration_type" id="gstRegistrationType" class="form-select" onchange="toggleCompositionFields()">
                                        <option value="regular" <?= $regType !== 'composition' ? 'selected' : '' ?>>Regular GST (Tax Invoice + ITC)</option>
                                        <option value="composition" <?= $regType === 'composition' ? 'selected' : '' ?>>Composition GST (Bill of Supply, No ITC)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold small">GSTIN (15 Digits)</label>
                                    <input type="text" name="gstin" class="form-control text-uppercase" value="<?= e($company['gstin'] ?? '') ?>" placeholder="27AAAAA0000A1Z5" maxlength="15">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-semibold small">PAN Number</label>
                                    <input type="text" name="pan" class="form-control text-uppercase" value="<?= e($company['pan'] ?? '') ?>" placeholder="AAAAA0000A" maxlength="10">
                                </div>
                            </div>

                            <!-- Composition Scheme Configuration Sub-Panel -->
                            <div id="compositionFieldsDiv" class="p-3 bg-white rounded-3 border border-warning-subtle" style="<?= $regType !== 'composition' ? 'display:none;' : '' ?>">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <h6 class="fw-bold text-dark mb-0"><i class="bi bi-sliders me-1 text-warning"></i> GST Composition Scheme Configuration</h6>
                                    <?php if ($evalInfo): ?>
                                        <?php
                                        $elSt = $evalInfo['status'] ?? 'eligible';
                                        $elCls = $elSt === 'eligible' ? 'bg-success' : ($elSt === 'warning' ? 'bg-warning text-dark' : 'bg-danger');
                                        ?>
                                        <span class="badge <?= $elCls ?> text-uppercase">Eligibility: <?= e($elSt) ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($evalInfo && (!empty($evalInfo['errors']) || !empty($evalInfo['warnings']))): ?>
                                    <?php if (!empty($evalInfo['errors'])): ?>
                                        <div class="alert alert-danger py-2 px-3 small mb-2">
                                            <div class="fw-bold mb-1"><i class="bi bi-x-octagon-fill me-1"></i> Statutory Ineligibility Alerts:</div>
                                            <ul class="mb-0 ps-3">
                                                <?php foreach ($evalInfo['errors'] as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($evalInfo['warnings'])): ?>
                                        <div class="alert alert-warning py-2 px-3 small mb-3">
                                            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Compliance Advisories:</div>
                                            <ul class="mb-0 ps-3">
                                                <?php foreach ($evalInfo['warnings'] as $wr): ?><li><?= e($wr) ?></li><?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-5">
                                        <label class="form-label fw-semibold small">Composition Scheme Category <span class="text-danger">*</span></label>
                                        <select name="composition_category" id="compositionCategorySelect" class="form-select form-select-sm" onchange="syncCompositionRulePreview()">
                                            <?php foreach (\App\Services\GstCompositionService::CATEGORY_LABELS as $ck => $clabel): ?>
                                                <option value="<?= e($ck) ?>" <?= $selCat === $ck ? 'selected' : '' ?>><?= e($clabel) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label fw-semibold small">Applicable Section</label>
                                        <input type="text" id="compSectionDisplay" class="form-control form-control-sm bg-light fw-bold" value="<?= e($compCfg['applicable_section'] ?? '10(1)') ?>" readonly>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label fw-semibold small">Statutory Rate (%)</label>
                                        <input type="text" id="compRateDisplay" class="form-control form-control-sm bg-light fw-bold text-primary" value="<?= e((string)$compCfg['effective_rate']) ?>%" readonly>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold small">Rate Override % (Optional)</label>
                                        <input type="number" step="0.01" min="0" max="28" name="custom_rate_override" class="form-control form-control-sm" value="<?= e((string)($compCfg['custom_rate_override'] ?? '')) ?>" placeholder="Leave blank for rule rate">
                                    </div>
                                </div>

                                <div class="small text-muted bg-light border rounded p-2 mb-3" id="compRuleNotesBox">
                                    <i class="bi bi-info-circle text-primary me-1"></i>
                                    <span id="compRuleNotesText"><?= e($compCfg['active_rule']['notes'] ?? 'Select a Composition Category to view applicable section, turnover base, and statutory threshold.') ?></span>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold small">Effective Date</label>
                                        <input type="text" name="composition_effective_date" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY" value="<?= !empty($compCfg['effective_date']) ? e(formatDate($compCfg['effective_date'])) : '' ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold small">Scheme Start Date</label>
                                        <input type="text" name="scheme_start_date" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY" value="<?= !empty($compCfg['scheme_start_date']) ? e(formatDate($compCfg['scheme_start_date'])) : '' ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold small">Scheme Exit Date (If Any)</label>
                                        <input type="text" name="scheme_exit_date" class="form-control form-control-sm myslip-date" placeholder="DD-MM-YYYY" value="<?= !empty($compCfg['scheme_exit_date']) ? e(formatDate($compCfg['scheme_exit_date'])) : '' ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold small">Financial Year</label>
                                        <select name="composition_fy_id" class="form-select form-select-sm">
                                            <?php foreach (($financialYears ?? []) as $fyRow): ?>
                                                <option value="<?= (int)$fyRow['id'] ?>" <?= ((int)($compCfg['financial_year_id'] ?? 0) === (int)$fyRow['id']) ? 'selected' : '' ?>><?= e($fyRow['fy_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold small">Prev. FY PAN Aggregate Turnover (₹)</label>
                                        <input type="number" step="0.01" min="0" name="prev_fy_pan_turnover" class="form-control form-control-sm" value="<?= e(number_format((float)($compCfg['prev_fy_pan_turnover'] ?? 0), 2, '.', '')) ?>">
                                        <div class="form-text">All-India PAN-level aggregate turnover across all GSTINs.</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold small">Prev. FY State Turnover (₹)</label>
                                        <input type="number" step="0.01" min="0" name="prev_fy_state_turnover" class="form-control form-control-sm" value="<?= e(number_format((float)($compCfg['prev_fy_state_turnover'] ?? 0), 2, '.', '')) ?>">
                                        <div class="form-text">Used for Sec 10(1) 10% / ₹5L mixed-service cap.</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold small">Curr. FY Other GSTIN Turnover (Same PAN)</label>
                                        <input type="number" step="0.01" min="0" name="curr_fy_other_gstin_turnover" class="form-control form-control-sm" value="<?= e(number_format((float)($compCfg['curr_fy_other_gstin_turnover'] ?? 0), 2, '.', '')) ?>">
                                        <div class="form-text">Added to this company's FY sales for PAN threshold check.</div>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3 small">
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="pan_turnover_verified" value="1" id="chkPanVerified" <?= !empty($compCfg['pan_turnover_verified']) ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-semibold text-success" for="chkPanVerified">Authorised User Confirmation: PAN-level turnover across all GSTINs has been verified</label>
                                        </div>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" name="allow_mixed_services" value="1" id="chkMixedServices" <?= !empty($compCfg['allow_mixed_services']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="chkMixedServices">Allow permitted ancillary/mixed services under Sec 10(1) (up to higher of 10% or ₹5 Lakh)</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="text-danger fw-semibold mb-1">Statutory Exclusions (Tick only if applicable — renders ineligible):</div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="manufactures_notified_goods" value="1" id="chkMfgNotified" <?= !empty($compCfg['manufactures_notified_goods']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="chkMfgNotified">Manufactures notified goods (Ice cream, Pan masala, Tobacco, Aerated water, notified bricks)</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="is_casual_or_nrtp" value="1" id="chkCasualNrtp" <?= !empty($compCfg['is_casual_or_nrtp']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="chkCasualNrtp">Casual Taxable Person / Non-Resident Taxable Person (NRTP)</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="is_isd_or_tds_tcs" value="1" id="chkIsdTds" <?= !empty($compCfg['is_isd_or_tds_tcs']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="chkIsdTds">ISD / TDS Deductor / TCS Collector</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="supplies_non_taxable_goods" value="1" id="chkNonTaxGoods" <?= !empty($compCfg['supplies_non_taxable_goods']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="chkNonTaxGoods">Supplies non-taxable goods under GST (Liquor, Petroleum, etc.)</label>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label class="form-label fw-semibold small">Bill of Supply Statutory Declaration</label>
                                    <input type="text" name="composition_declaration_text" class="form-control form-control-sm" value="<?= e($compCfg['declaration_text'] ?? \App\Services\GstCompositionService::DEFAULT_DECLARATION) ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Address & Location -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Address Line 1</label>
                            <input type="text" name="address_line1" class="form-control" value="<?= e($company['address_line1'] ?? '') ?>" placeholder="Shop / Office No, Street">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Address Line 2</label>
                            <input type="text" name="address_line2" class="form-control" value="<?= e($company['address_line2'] ?? '') ?>" placeholder="Landmark, Area">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">State (Primary Place of Business) <span class="text-danger">*</span></label>
                            <select name="state" class="form-select" required>
                                <?php foreach ($states as $code => $stName): ?>
                                    <option value="<?= $stName ?>" <?= (strcasecmp($stName, $company['state']) === 0) ? 'selected' : '' ?>>
                                        <?= $code ?> - <?= $stName ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">City</label>
                            <input type="text" name="city" class="form-control" value="<?= e($company['city'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">PIN Code</label>
                            <input type="text" name="pin_code" class="form-control" value="<?= e($company['pin_code'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Business Mobile / WhatsApp <span class="text-danger">*</span></label>
                            <input type="tel" name="mobile" class="form-control" value="<?= e($company['mobile']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Official Email Address</label>
                            <input type="email" name="email" class="form-control" value="<?= e($company['email'] ?? '') ?>">
                        </div>
                    </div>

                    <!-- Bank Details for Invoices -->
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <h6 class="fw-bold text-dark mb-3"><i class="bi bi-bank me-1"></i> Bank Account & UPI Details (Printed on Invoices)</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold small">Bank Name</label>
                                <input type="text" name="bank_name" class="form-control" value="<?= e($company['bank_name'] ?? '') ?>" placeholder="e.g. HDFC Bank">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold small">Bank Account Number</label>
                                <input type="text" name="bank_account_no" class="form-control" value="<?= e($company['bank_account_no'] ?? '') ?>" placeholder="Account Number">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold small">IFSC Code</label>
                                <input type="text" name="bank_ifsc" class="form-control text-uppercase" value="<?= e($company['bank_ifsc'] ?? '') ?>" placeholder="HDFC0001234">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Branch Name</label>
                                <input type="text" name="bank_branch" class="form-control" value="<?= e($company['bank_branch'] ?? '') ?>" placeholder="Main Branch">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">UPI ID / VPA (For Dynamic QR)</label>
                                <input type="text" name="upi_id" class="form-control" value="<?= e($company['upi_id'] ?? '') ?>" placeholder="business@okhdfcbank">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm">
                            <i class="bi bi-check2-circle me-1"></i> Save Company Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Controlled GST Scheme Switching Card (Regular <-> Composition, CMP-02 / ITC-03 / CMP-04) -->
        <?php if (!empty($company['gst_enabled'])): ?>
        <div class="card-custom mt-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold"><i class="bi bi-arrow-left-right text-warning me-2"></i> Controlled GST Scheme Transition (Regular &harr; Composition)</span>
                <a href="<?= url('/reports/gst/composition?tab=transitions') ?>" class="btn btn-xs btn-outline-primary py-0 px-2 small">View Transition Report</a>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    Switch cleanly between <strong>Regular GST</strong> and <strong>Composition GST</strong> from an official effective date. Historical invoices, past ledgers, and prior GST calculations are <strong>never rewritten</strong>.
                </p>
                <form action="<?= url('/settings/company/gst-transition') ?>" method="POST" class="row g-3" onsubmit="return confirm('Record this GST Scheme Transition? The new tax treatment will apply from the Effective Date without altering historical invoices.');">
                    <?= csrf_field() ?>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Switch To <span class="text-danger">*</span></label>
                        <select name="new_type" id="transNewType" class="form-select form-select-sm" onchange="toggleTransCat()">
                            <option value="composition" <?= ($regType !== 'composition') ? 'selected' : '' ?>>Composition GST</option>
                            <option value="regular" <?= ($regType === 'composition') ? 'selected' : '' ?>>Regular GST (Exit Composition)</option>
                        </select>
                    </div>
                    <div class="col-md-3" id="transCatWrap" style="<?= ($regType === 'composition') ? 'display:none;' : '' ?>">
                        <label class="form-label fw-semibold small">Composition Category</label>
                        <select name="new_category" class="form-select form-select-sm">
                            <?php foreach (\App\Services\GstCompositionService::CATEGORY_LABELS as $ck => $clabel): ?>
                                <option value="<?= e($ck) ?>" <?= $selCat === $ck ? 'selected' : '' ?>><?= e($clabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Effective Date <span class="text-danger">*</span></label>
                        <input type="text" name="effective_date" class="form-control form-control-sm myslip-date" required value="<?= e(date('d-m-Y')) ?>" placeholder="DD-MM-YYYY">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">GST Form / Portal Ref (ARN)</label>
                        <input type="text" name="portal_reference" class="form-control form-control-sm" placeholder="e.g. CMP-02 / ITC-03 ARN">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Compliance Form</label>
                        <select name="compliance_form" class="form-select form-select-sm">
                            <option value="CMP-02 / ITC-03">CMP-02 + ITC-03 (Regular → Composition)</option>
                            <option value="CMP-03">CMP-03 (Stock Intimation)</option>
                            <option value="CMP-04 / ITC-01">CMP-04 + ITC-01 (Composition → Regular)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Stock Value on Transition (₹)</label>
                        <input type="number" step="0.01" min="0" name="opening_stock_value" class="form-control form-control-sm" value="0.00">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">ITC-03 Reversal Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="itc_reversal_amount" class="form-control form-control-sm" value="0.00">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check small">
                            <input class="form-check-input" type="checkbox" name="post_itc_reversal_voucher" value="1" id="chkPostItc03">
                            <label class="form-check-label fw-semibold" for="chkPostItc03">Post ITC-03 Reversal Ledger Entry</label>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label fw-semibold small">Transition Remarks</label>
                        <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Reason for opt-in / mandatory exit (e.g., turnover threshold crossed)">
                    </div>
                    <div class="col-md-3 d-grid align-items-end">
                        <button type="submit" class="btn btn-sm btn-warning fw-bold"><i class="bi bi-arrow-left-right me-1"></i> Record Scheme Transition</button>
                    </div>
                </form>

                <?php if (!empty($gstTransitions)): ?>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr><th>Effective Date</th><th>Transition</th><th>Form / ARN</th><th class="text-end">Stock Value</th><th class="text-end">ITC Reversal</th><th>Remarks</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($gstTransitions, 0, 5) as $tr): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= formatDate($tr['effective_date']) ?></td>
                                        <td><span class="text-uppercase"><?= e($tr['previous_type']) ?></span> &rarr; <strong class="text-uppercase text-primary"><?= e($tr['new_type']) ?></strong></td>
                                        <td><?= e($tr['compliance_form'] ?: '—') ?><?= !empty($tr['portal_reference']) ? ' · ' . e($tr['portal_reference']) : '' ?></td>
                                        <td class="text-end"><?= formatCurrency($tr['opening_stock_value'] ?? 0) ?></td>
                                        <td class="text-end text-danger"><?= formatCurrency($tr['itc_reversal_amount'] ?? 0) ?></td>
                                        <td class="text-muted"><?= e($tr['remarks'] ?: '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
const MYSLIP_COMP_RULES = <?= json_encode($rulesMap ?? [], JSON_UNESCAPED_UNICODE) ?>;

function toggleGstFields() {
    const isGst = document.getElementById('gstToggle').checked;
    const hidden = document.querySelector('input[type="hidden"][name="gst_enabled"]');
    if (hidden) hidden.value = isGst ? '1' : '0';
    document.getElementById('gstFieldsDiv').style.display = isGst ? 'block' : 'none';
}

function toggleCompositionFields() {
    const sel = document.getElementById('gstRegistrationType');
    const div = document.getElementById('compositionFieldsDiv');
    if (!sel || !div) return;
    div.style.display = (sel.value === 'composition') ? 'block' : 'none';
    if (sel.value === 'composition') {
        syncCompositionRulePreview();
    }
}

function syncCompositionRulePreview() {
    const cat = document.getElementById('compositionCategorySelect')?.value || 'trader';
    const r = MYSLIP_COMP_RULES[cat];
    if (!r) return;
    const secEl = document.getElementById('compSectionDisplay');
    const rateEl = document.getElementById('compRateDisplay');
    const notesEl = document.getElementById('compRuleNotesText');
    if (secEl) secEl.value = r.applicable_section || '10(1)';
    if (rateEl) rateEl.value = (parseFloat(r.total_rate || 0)).toFixed(2) + '%';
    if (notesEl) notesEl.textContent = r.notes || '';
}

function toggleTransCat() {
    const sel = document.getElementById('transNewType');
    const wrap = document.getElementById('transCatWrap');
    if (sel && wrap) {
        wrap.style.display = (sel.value === 'composition') ? 'block' : 'none';
    }
}

function previewLogo(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        if (file.size > 3 * 1024 * 1024) {
            alert('File size exceeds 3MB limit.');
            input.value = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            const previewImg = document.getElementById('logoPreviewImg');
            const placeholder = document.getElementById('noLogoPlaceholder');
            if (placeholder) placeholder.classList.add('d-none');
            if (previewImg) {
                previewImg.src = e.target.result;
                previewImg.classList.remove('d-none');
                previewImg.style.opacity = '1';
            }
            const removeCheck = document.getElementById('removeLogoCheck');
            if (removeCheck) removeCheck.checked = false;
        };
        reader.readAsDataURL(file);
    }
}

function toggleRemoveLogo(checkbox) {
    const previewImg = document.getElementById('logoPreviewImg');
    const fileInput = document.getElementById('logoFileInput');
    if (checkbox.checked) {
        if (previewImg) previewImg.style.opacity = '0.25';
        if (fileInput) fileInput.value = '';
    } else {
        if (previewImg) previewImg.style.opacity = '1';
    }
}
</script>
