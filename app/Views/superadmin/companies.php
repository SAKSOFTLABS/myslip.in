<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-buildings me-2 text-primary"></i> Tenant Companies Directory</h4>
        <p class="text-muted small mb-0">Manage all businesses using MYSLIP.IN SaaS, monitor sales volumes, and assign paid subscription packages</p>
    </div>
</div>

<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Company Name</th>
                        <th>Owner Account</th>
                        <th>State / Phone</th>
                        <th>GSTIN</th>
                        <th>Plan & Subscription</th>
                        <th class="text-end">Total Invoices</th>
                        <th class="text-end">Total Sales</th>
                        <th class="text-center">Tenant Status</th>
                        <th class="text-center" style="min-width: 150px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($companies)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">No tenant companies found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($companies as $c): ?>
                            <tr>
                                <td>
                                    <strong><?= e($c['company_name']) ?></strong>
                                    <?php if (!empty($c['business_name'])): ?><div class="text-muted small"><?= e($c['business_name']) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <div><?= e($c['owner_name']) ?></div>
                                    <div class="text-muted small"><?= e($c['owner_email']) ?></div>
                                </td>
                                <td>
                                    <div><?= e($c['state']) ?></div>
                                    <div class="text-muted small"><?= e($c['mobile']) ?></div>
                                </td>
                                <td><?= e($c['gstin'] ?: 'Unregistered') ?></td>
                                <td>
                                    <?php 
                                    $pName = $c['plan_name'] ?? '30-Day Free Trial';
                                    $isPaid = !empty($c['plan_slug']) && $c['plan_slug'] !== 'trial';
                                    $subStatus = $c['subscription_status'] ?? $c['status'];
                                    $isExpired = (!empty($c['subscription_expiry']) && $c['subscription_expiry'] < date('Y-m-d')) || $subStatus === 'expired';
                                    $badgeClass = $isPaid ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-info-subtle text-info border border-info-subtle';
                                    if ($isExpired) {
                                        $badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                                    }
                                    ?>
                                    <span class="badge <?= $badgeClass ?> fw-bold text-uppercase">
                                        <i class="bi bi-<?= $isPaid ? 'award-fill' : 'clock' ?> me-1"></i><?= e($pName) ?>
                                    </span>
                                    <?php if (!empty($c['subscription_expiry'])): ?>
                                        <div class="mt-1" style="font-size: 0.76rem;">
                                            <?php if ($isExpired): ?>
                                                <span class="text-danger fw-semibold"><i class="bi bi-exclamation-circle me-1"></i>Expired (<?= formatDate($c['subscription_expiry']) ?>)</span>
                                            <?php else: ?>
                                                <span class="text-muted">Valid till: <strong class="text-dark"><?= formatDate($c['subscription_expiry']) ?></strong></span>
                                                <?php 
                                                $daysRemaining = (int)ceil((strtotime($c['subscription_expiry']) - strtotime(date('Y-m-d'))) / 86400);
                                                if ($daysRemaining >= 0): 
                                                ?>
                                                    <span class="badge bg-success-subtle text-success ms-1" style="font-size: 0.7rem;"><?= $daysRemaining ?>d left</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold"><?= number_format($c['total_sales_count']) ?></td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($c['total_sales_val']) ?></td>
                                <td class="text-center">
                                    <?php $isTenantActive = in_array($c['status'] ?? 'active', ['active', 'trial'], true); ?>
                                    <span class="badge bg-<?= $isTenantActive ? 'success' : 'danger' ?>-subtle text-<?= $isTenantActive ? 'success' : 'danger' ?>">
                                        <?= $isTenantActive ? 'Active' : ucfirst((string)$c['status']) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex gap-1 justify-content-center">
                                        <button type="button" 
                                                class="btn btn-sm btn-outline-success btn-manage-sub" 
                                                data-company-id="<?= $c['id'] ?>" 
                                                data-company-name="<?= e($c['company_name']) ?>" 
                                                data-owner-name="<?= e($c['owner_name']) ?>" 
                                                data-owner-email="<?= e($c['owner_email']) ?>" 
                                                data-plan-id="<?= $c['plan_id'] ?? 1 ?>" 
                                                data-plan-price="<?= $c['plan_price'] ?? 0 ?>" 
                                                data-plan-name="<?= e($c['plan_name'] ?? '30-Day Free Trial') ?>" 
                                                data-start-date="<?= $c['subscription_start'] ?: date('Y-m-d') ?>" 
                                                data-expiry-date="<?= $c['subscription_expiry'] ?: '' ?>" 
                                                data-status="<?= $c['subscription_status'] ?: 'active' ?>" 
                                                data-payment-method="<?= e($c['payment_method'] ?? 'Direct Bank Transfer') ?>" 
                                                data-amount-paid="<?= e($c['amount_paid'] ?? '') ?>" 
                                                data-notes="<?= e($c['subscription_notes'] ?? '') ?>" 
                                                title="Assign Paid Package / Manage Subscription">
                                            <i class="bi bi-award-fill"></i>
                                        </button>
                                        <a href="<?= url('/company/switch/' . $c['id']) ?>" class="btn btn-sm btn-outline-primary" title="Impersonate / Switch Tenant (View App as this company)">
                                            <i class="bi bi-box-arrow-in-right"></i>
                                        </a>
                                        <form action="<?= url('/sakadmin/companies/toggle/' . $c['id']) ?>" method="POST" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-<?= $isTenantActive ? 'warning' : 'success' ?>" title="<?= $isTenantActive ? 'Suspend Tenant' : 'Activate Tenant' ?>" onclick="return confirm('Change tenant status?')">
                                                <i class="bi bi-<?= $isTenantActive ? 'pause-circle' : 'play-circle' ?>"></i>
                                            </button>
                                        </form>
                                        <button type="button" 
                                                class="btn btn-sm btn-outline-danger btn-delete-company" 
                                                data-company-id="<?= $c['id'] ?>" 
                                                data-company-name="<?= e($c['company_name']) ?>" 
                                                title="Permanently Delete Tenant">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Assign Paid Package & Subscription Modal -->
<div class="modal fade" id="subscriptionModal" tabindex="-1" aria-labelledby="subscriptionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);">
                <h5 class="modal-title fw-bold" id="subscriptionModalLabel">
                    <i class="bi bi-award-fill text-warning me-2"></i> Assign Paid Package to Tenant
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="subscriptionForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-body p-4">
                    <!-- Tenant Summary Banner -->
                    <div class="p-3 mb-4 rounded-3 border" style="background-color: #f8fafc;">
                        <div class="row align-items-center">
                            <div class="col-md-7">
                                <div class="text-muted small fw-semibold text-uppercase">Target Business / Tenant</div>
                                <h5 class="fw-bold mb-1 text-primary" id="subTargetCompanyName">Company Name</h5>
                                <div class="small text-muted" id="subTargetCompanyOwner">Owner info</div>
                            </div>
                            <div class="col-md-5 text-md-end mt-2 mt-md-0">
                                <span class="badge bg-secondary" id="subCurrentStatusBadge">Current: Trial</span>
                                <div class="small text-muted mt-1" id="subCurrentExpiry">Expiry Date</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <!-- Select Paid Package / Plan -->
                        <div class="col-md-6">
                            <label for="subPlanSelect" class="form-label fw-bold small text-dark">
                                Select SaaS Plan / Package <span class="text-danger">*</span>
                            </label>
                            <select name="plan_id" id="subPlanSelect" class="form-select" required>
                                <?php foreach ($plans as $p): ?>
                                    <option value="<?= $p['id'] ?>" 
                                            data-price="<?= $p['price'] ?>" 
                                            data-days="<?= $p['duration_days'] ?>" 
                                            data-slug="<?= $p['slug'] ?>">
                                        <?= e($p['name']) ?> — <?= $p['price'] > 0 ? '₹' . number_format($p['price'], 2) : 'Free / Trial' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Subscription Validity Preset -->
                        <div class="col-md-6">
                            <label for="subDurationPreset" class="form-label fw-bold small text-dark">
                                Validity / Duration Period <span class="text-danger">*</span>
                            </label>
                            <select name="duration_preset" id="subDurationPreset" class="form-select">
                                <option value="30">1 Month (30 Days)</option>
                                <option value="90">3 Months (90 Days)</option>
                                <option value="180">6 Months (180 Days)</option>
                                <option value="365" selected>1 Year (365 Days) — Standard</option>
                                <option value="730">2 Years (730 Days)</option>
                                <option value="1095">3 Years (1095 Days)</option>
                                <option value="3650">Lifetime / 10 Years</option>
                                <option value="custom">Custom Expiry Date</option>
                            </select>
                        </div>

                        <!-- Dates -->
                        <div class="col-md-6">
                            <label for="subStartDate" class="form-label fw-bold small text-dark">
                                Start Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="start_date" id="subStartDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label for="subExpiryDate" class="form-label fw-bold small text-dark">
                                Expiry Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="custom_expiry_date" id="subExpiryDate" class="form-control" required>
                            <div class="form-text small" style="font-size: 11px;">Auto-calculated from start date & duration, or set custom date.</div>
                        </div>

                        <!-- Package Status & Payment Method -->
                        <div class="col-md-6">
                            <label for="subStatus" class="form-label fw-bold small text-dark">
                                Account / Package Status <span class="text-danger">*</span>
                            </label>
                            <select name="status" id="subStatus" class="form-select" required>
                                <option value="active" selected>Active (Unlocked & Full Access)</option>
                                <option value="trial">Trial (Free 30-Day Access)</option>
                                <option value="expired">Expired (Restricted / Read-Only)</option>
                                <option value="suspended">Suspended (Blocked Access)</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="subPaymentMethod" class="form-label fw-bold small text-dark">
                                Payment Method <span class="text-danger">*</span>
                            </label>
                            <select name="payment_method" id="subPaymentMethod" class="form-select">
                                <option value="Direct Bank Transfer">Direct Bank Transfer (NEFT/RTGS/IMPS)</option>
                                <option value="UPI / QR Code">UPI / QR Code Transfer</option>
                                <option value="Cash Payment">Cash Payment</option>
                                <option value="Cheque Payment">Cheque Payment</option>
                                <option value="Card Payment">Debit / Credit Card</option>
                                <option value="Complimentary / Admin Grant">Complimentary / Admin Override (Free)</option>
                            </select>
                        </div>

                        <!-- Amount Paid & Notes -->
                        <div class="col-md-6">
                            <label for="subAmountPaid" class="form-label fw-bold small text-dark">
                                Amount Received / Paid (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">₹</span>
                                <input type="number" step="0.01" min="0" name="amount_paid" id="subAmountPaid" class="form-control" placeholder="0.00" required>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="subNotes" class="form-label fw-bold small text-dark">
                                Payment Reference / Admin Notes
                            </label>
                            <input type="text" name="notes" id="subNotes" class="form-control" placeholder="e.g. UTR No, Receipt No, Cheque #, or internal note">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success fw-bold px-4 shadow-sm">
                        <i class="bi bi-shield-check me-1"></i> Activate & Save Package
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Company Security Confirmation Modal -->
<div class="modal fade" id="deleteCompanyModal" tabindex="-1" aria-labelledby="deleteCompanyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="deleteCompanyModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Confirm Permanent Deletion
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="deleteCompanyForm" method="POST" action="">
                <?= csrf_field() ?>
                <div class="modal-body p-4">
                    <p class="text-danger fw-semibold mb-2">
                        ⚠️ Warning: You are about to permanently delete <strong id="deleteTargetCompanyName" class="text-dark"></strong>.
                    </p>
                    <p class="text-muted small mb-3">
                        This action will immediately erase all company invoices, items, ledger entries, customers, vendors, and transactions. This action cannot be reversed.
                    </p>

                    <div class="mb-3">
                        <label for="confirmWordInput" class="form-label fw-bold small text-dark">
                            Enter the confirmation word to proceed <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="confirmation_word" id="confirmWordInput" class="form-control" autocomplete="off" required>
                        <div id="spellingMistakeAlert" class="text-danger small mt-2 d-none fw-bold">
                            <i class="bi bi-x-circle-fill me-1"></i> Spelling mistake.
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger fw-bold shadow-sm">
                        <i class="bi bi-trash3-fill me-1"></i> Permanently Delete
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Subscription Management Modal
    const subModalEl = document.getElementById('subscriptionModal');
    const subModal = subModalEl && typeof bootstrap !== 'undefined' ? new bootstrap.Modal(subModalEl) : null;
    const subForm = document.getElementById('subscriptionForm');
    const subBaseUrl = "<?= url('/sakadmin/companies/subscription/') ?>";

    const subTargetName = document.getElementById('subTargetCompanyName');
    const subTargetOwner = document.getElementById('subTargetCompanyOwner');
    const subStatusBadge = document.getElementById('subCurrentStatusBadge');
    const subCurrentExpiry = document.getElementById('subCurrentExpiry');

    const planSelect = document.getElementById('subPlanSelect');
    const durationPreset = document.getElementById('subDurationPreset');
    const startDateInput = document.getElementById('subStartDate');
    const expiryDateInput = document.getElementById('subExpiryDate');
    const statusSelect = document.getElementById('subStatus');
    const paymentMethodSelect = document.getElementById('subPaymentMethod');
    const amountPaidInput = document.getElementById('subAmountPaid');
    const notesInput = document.getElementById('subNotes');

    function calculateExpiryDate() {
        if (!startDateInput || !expiryDateInput || !durationPreset) return;
        const preset = durationPreset.value;
        if (preset === 'custom') {
            return;
        }

        const days = parseInt(preset, 10);
        if (isNaN(days) || days <= 0) return;

        const startVal = startDateInput.value;
        if (!startVal) return;

        const d = new Date(startVal + 'T00:00:00');
        d.setDate(d.getDate() + days);

        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        expiryDateInput.value = `${year}-${month}-${day}`;
    }

    if (durationPreset) {
        durationPreset.addEventListener('change', function() {
            if (this.value !== 'custom') {
                calculateExpiryDate();
            } else {
                expiryDateInput.focus();
            }
        });
    }

    if (startDateInput) {
        startDateInput.addEventListener('change', calculateExpiryDate);
    }

    if (planSelect) {
        planSelect.addEventListener('change', function() {
            const selectedOpt = this.options[this.selectedIndex];
            if (selectedOpt && amountPaidInput) {
                const defaultPrice = selectedOpt.getAttribute('data-price');
                if (defaultPrice !== null && defaultPrice !== undefined) {
                    amountPaidInput.value = parseFloat(defaultPrice).toFixed(2);
                }
            }
        });
    }

    document.querySelectorAll('.btn-manage-sub').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const compId = this.getAttribute('data-company-id');
            const compName = this.getAttribute('data-company-name');
            const ownerName = this.getAttribute('data-owner-name');
            const ownerEmail = this.getAttribute('data-owner-email');
            const planId = this.getAttribute('data-plan-id');
            const planPrice = this.getAttribute('data-plan-price');
            const currentPlanName = this.getAttribute('data-plan-name');
            const startDate = this.getAttribute('data-start-date');
            const expiryDate = this.getAttribute('data-expiry-date');
            const subStatus = this.getAttribute('data-status');
            const paymentMethod = this.getAttribute('data-payment-method');
            const amountPaid = this.getAttribute('data-amount-paid');
            const notes = this.getAttribute('data-notes');

            if (subForm) subForm.action = subBaseUrl + compId;
            if (subTargetName) subTargetName.textContent = compName;
            if (subTargetOwner) subTargetOwner.textContent = `Owner: ${ownerName} (${ownerEmail})`;
            if (subStatusBadge) {
                subStatusBadge.textContent = `Current Plan: ${currentPlanName} (${subStatus.toUpperCase()})`;
                subStatusBadge.className = 'badge ' + (subStatus === 'active' ? 'bg-success' : (subStatus === 'trial' ? 'bg-info' : 'bg-danger'));
            }
            if (subCurrentExpiry) {
                subCurrentExpiry.textContent = expiryDate ? `Current Expiry: ${expiryDate}` : 'No active expiry set';
            }

            // Set Form Values
            if (planSelect) {
                if (planId && planSelect.querySelector(`option[value="${planId}"]`)) {
                    planSelect.value = planId;
                } else {
                    // Default to Starter (id 2) or standard
                    planSelect.selectedIndex = planSelect.options.length > 1 ? 1 : 0;
                }
            }

            if (durationPreset) {
                durationPreset.value = '365';
            }

            const todayStr = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
            if (startDateInput) {
                startDateInput.value = todayStr;
            }

            calculateExpiryDate();

            if (statusSelect) {
                statusSelect.value = (subStatus === 'expired' || subStatus === 'suspended') ? 'active' : (subStatus || 'active');
            }

            if (paymentMethodSelect) {
                paymentMethodSelect.value = paymentMethod || 'Direct Bank Transfer';
            }

            if (amountPaidInput) {
                const opt = planSelect ? planSelect.options[planSelect.selectedIndex] : null;
                const price = opt ? opt.getAttribute('data-price') : planPrice;
                amountPaidInput.value = (amountPaid && parseFloat(amountPaid) > 0) ? parseFloat(amountPaid).toFixed(2) : (price ? parseFloat(price).toFixed(2) : '1999.00');
            }

            if (notesInput) {
                notesInput.value = notes || '';
            }

            if (subModal) {
                subModal.show();
            }
        });
    });

    // 2. Delete Company Confirmation Modal
    const deleteModalEl = document.getElementById('deleteCompanyModal');
    const deleteModal = deleteModalEl && typeof bootstrap !== 'undefined' ? new bootstrap.Modal(deleteModalEl) : null;
    const deleteFormEl = document.getElementById('deleteCompanyForm');
    const deleteTargetNameEl = document.getElementById('deleteTargetCompanyName');
    const deleteInputEl = document.getElementById('confirmWordInput');
    const deleteErrorEl = document.getElementById('spellingMistakeAlert');
    const deleteBaseUrl = "<?= url('/sakadmin/companies/delete/') ?>";

    document.querySelectorAll('.btn-delete-company').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const compId = this.getAttribute('data-company-id');
            const compName = this.getAttribute('data-company-name');

            if (deleteFormEl) deleteFormEl.action = deleteBaseUrl + compId;
            if (deleteTargetNameEl) deleteTargetNameEl.textContent = compName;
            if (deleteInputEl) {
                deleteInputEl.value = '';
                deleteInputEl.classList.remove('is-invalid');
            }
            if (deleteErrorEl) deleteErrorEl.classList.add('d-none');

            if (deleteModal) {
                deleteModal.show();
                setTimeout(function() {
                    if (deleteInputEl) deleteInputEl.focus();
                }, 300);
            }
        });
    });

    if (deleteFormEl) {
        deleteFormEl.addEventListener('submit', function(e) {
            const typed = deleteInputEl ? deleteInputEl.value.trim().toLowerCase() : '';
            if (typed !== 'delete') {
                e.preventDefault();
                if (deleteInputEl) {
                    deleteInputEl.classList.add('is-invalid');
                    deleteInputEl.focus();
                    deleteInputEl.select();
                }
                if (deleteErrorEl) {
                    deleteErrorEl.classList.remove('d-none');
                }
                return false;
            }
        });
    }

    if (deleteInputEl) {
        deleteInputEl.addEventListener('input', function() {
            deleteInputEl.classList.remove('is-invalid');
            if (deleteErrorEl) deleteErrorEl.classList.add('d-none');
        });
    }
});
</script>
