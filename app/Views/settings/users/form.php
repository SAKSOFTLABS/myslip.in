<?php
$isEdit = !empty($member);
$actionUrl = $isEdit ? url('/settings/users/update/' . $member['user_id']) : url('/settings/users/store');
$assignedRoleSet = array_flip(array_map('intval', $assignedRoleIds ?? []));
$assignedCompanySet = array_flip(array_map('intval', $assignedCompanyIds ?? []));
$allowedFySet = array_flip(array_map('intval', $restrictions['allowed_financial_year_ids'] ?? []));
$allowedCustSet = array_flip(array_map('intval', $restrictions['allowed_customer_ids'] ?? []));
$allowedRepSet = array_flip($restrictions['allowed_report_keys'] ?? []);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">
            <i class="bi <?= $isEdit ? 'bi-person-gear' : 'bi-person-plus-fill' ?> text-primary me-2"></i>
            <?= $isEdit ? 'Edit User: ' . e($member['full_name']) : 'Add Team User' ?>
        </h4>
        <p class="text-muted small mb-0">Configure user identity, multi-role assignments, company access, and fine-grained operational restrictions.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($isEdit && can_any(['users.manage_overrides', 'users.manage'])): ?>
        <a href="<?= url('/settings/users/permissions/' . $member['user_id']) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-sliders me-1"></i> Individual Permission Overrides
        </a>
        <?php endif; ?>
        <a href="<?= url('/settings/users') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Users
        </a>
    </div>
</div>

<?php if ($isTargetOwner): ?>
<div class="alert alert-warning small d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-shield-lock-fill fs-5"></i>
    <div><strong>Primary Company Admin Protection:</strong> This account is the company owner. Its active status, Company Admin role, and unrestricted company access are protected to prevent accidental lockout.</div>
</div>
<?php endif; ?>

<form action="<?= $actionUrl ?>" method="POST">
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- Left Column: Identity, Roles & Company Access -->
        <div class="col-lg-7">
            <!-- 1. User Identity -->
            <div class="card-custom mb-4">
                <div class="card-header fw-bold"><i class="bi bi-person-vcard text-primary me-2"></i>Account &amp; Identity Details</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" value="<?= e($member['full_name'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Username <span class="text-muted fw-normal">(Optional login handle)</span></label>
                            <input type="text" name="username" class="form-control" value="<?= e($member['username'] ?? '') ?>" placeholder="e.g., billing_rahul" pattern="[a-zA-Z0-9._-]{3,40}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" value="<?= e($member['email'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Mobile Number</label>
                            <input type="text" name="mobile" class="form-control" value="<?= e($member['mobile'] ?? '') ?>" placeholder="10-digit mobile">
                        </div>

                        <?php if (!$isEdit): ?>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Initial Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                        <?php endif; ?>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Account Status</label>
                            <select name="status" class="form-select" <?= $isTargetOwner ? 'disabled' : '' ?>>
                                <option value="active" <?= (($member['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active (Can Login)</option>
                                <option value="inactive" <?= (($member['status'] ?? 'active') === 'inactive') ? 'selected' : '' ?>>Inactive (Access Blocked)</option>
                            </select>
                            <?php if ($isTargetOwner): ?>
                                <input type="hidden" name="status" value="active">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Multi-Role Assignment -->
            <div class="card-custom mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="bi bi-shield-check text-primary me-2"></i>Assigned Roles <span class="text-danger">*</span></span>
                    <span class="badge bg-light text-muted border small">Multi-role union policy</span>
                </div>
                <div class="card-body">
                    <p class="small text-muted mb-3">Assign one or more roles. When multiple roles are selected, the user inherits the combined permissions of all assigned roles (and individual overrides always take final precedence).</p>
                    <div class="row g-2">
                        <?php foreach ($roles as $r):
                            $rid = (int)$r['id'];
                            $isProtectedRole = !empty($r['is_protected']) || $rid === ROLE_COMPANY_ADMIN;
                            $checked = isset($assignedRoleSet[$rid]);
                            $disableRole = (!$isPrimaryOrSuper && $isProtectedRole) || ($isTargetOwner && $isProtectedRole);
                        ?>
                        <div class="col-md-6">
                            <label class="border rounded-3 p-2 px-3 d-flex align-items-start gap-2 w-100 <?= $checked ? 'border-primary bg-primary bg-opacity-10' : 'bg-white' ?>" style="cursor: <?= $disableRole ? 'not-allowed' : 'pointer' ?>;">
                                <input type="checkbox"
                                       class="form-check-input mt-1"
                                       name="role_ids[]"
                                       value="<?= $rid ?>"
                                       <?= $checked ? 'checked' : '' ?>
                                       <?= $disableRole ? 'disabled' : '' ?>>
                                <?php if ($isTargetOwner && $isProtectedRole): ?>
                                    <input type="hidden" name="role_ids[]" value="<?= $rid ?>">
                                <?php endif; ?>
                                <div>
                                    <div class="fw-semibold small text-dark">
                                        <?= e($r['role_name']) ?>
                                        <?php if ($isProtectedRole): ?>
                                            <i class="bi bi-lock-fill text-warning ms-1" title="Protected Role"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.74rem;"><?= e($r['description'] ?: 'Custom role') ?></div>
                                </div>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- 3. Multi-Company Access Assignment -->
            <?php if (count($managedCompanies) > 1): ?>
            <div class="card-custom mb-4">
                <div class="card-header fw-bold"><i class="bi bi-building text-primary me-2"></i>Company Access Assignment</div>
                <div class="card-body">
                    <p class="small text-muted mb-2">Choose which of your companies this user can switch into:</p>
                    <div class="row g-2">
                        <?php foreach ($managedCompanies as $mc):
                            $mcid = (int)$mc['id'];
                            $isCurrent = ($mcid === (int)$currentCompanyId);
                            $checked = $isCurrent || isset($assignedCompanySet[$mcid]);
                        ?>
                        <div class="col-md-6">
                            <label class="border rounded-3 p-2 px-3 d-flex align-items-center gap-2 w-100">
                                <input type="checkbox" class="form-check-input mt-0" name="company_ids[]" value="<?= $mcid ?>"
                                       <?= $checked ? 'checked' : '' ?> <?= ($isCurrent || $isTargetOwner) ? 'disabled' : '' ?>>
                                <?php if ($isCurrent): ?>
                                    <input type="hidden" name="company_ids[]" value="<?= $mcid ?>">
                                <?php endif; ?>
                                <span class="small fw-semibold"><?= e($mc['company_name']) ?></span>
                                <?php if ($isCurrent): ?>
                                    <span class="badge bg-primary-subtle text-primary ms-auto" style="font-size: 0.65rem;">Current</span>
                                <?php endif; ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php else: ?>
                <input type="hidden" name="company_ids[]" value="<?= (int)$currentCompanyId ?>">
            <?php endif; ?>
        </div>

        <!-- Right Column: Phase 8 Additional Access Restrictions -->
        <div class="col-lg-5">
            <div class="card-custom mb-4">
                <div class="card-header fw-bold"><i class="bi bi-funnel-fill text-warning me-2"></i>Additional Access Restrictions</div>
                <div class="card-body">
                    <?php if ($isTargetOwner): ?>
                        <div class="text-muted small py-3 text-center">
                            <i class="bi bi-unlock fs-3 d-block mb-2 text-success"></i>
                            Primary Company Admin has unrestricted access to all records, financial years, customers, and limits.
                        </div>
                    <?php else: ?>
                        <!-- Record Scope -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Transaction Record Scope</label>
                            <select name="record_scope" class="form-select form-select-sm">
                                <option value="all" <?= (($restrictions['record_scope'] ?? 'all') === 'all') ? 'selected' : '' ?>>All Company Records</option>
                                <option value="own" <?= (($restrictions['record_scope'] ?? 'all') === 'own') ? 'selected' : '' ?>>Own Created Records Only</option>
                            </select>
                            <div class="form-text">Restricts sales, purchases, returns, and vouchers to entries created by this user.</div>
                        </div>

                        <!-- Max Invoice & Max Discount -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Max Invoice Amount (₹)</label>
                                <input type="number" step="0.01" min="0" name="max_invoice_amount" class="form-control form-control-sm"
                                       value="<?= $restrictions['max_invoice_amount'] !== null ? e((string)$restrictions['max_invoice_amount']) : '' ?>"
                                       placeholder="Unlimited">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Max Discount (%)</label>
                                <input type="number" step="0.01" min="0" max="100" name="max_discount_percent" class="form-control form-control-sm"
                                       value="<?= $restrictions['max_discount_percent'] !== null ? e((string)$restrictions['max_discount_percent']) : '' ?>"
                                       placeholder="Unlimited">
                            </div>
                        </div>

                        <!-- Financial Year Access -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Allowed Financial Years <span class="text-muted fw-normal">(Leave empty = All)</span></label>
                            <div class="border rounded-2 p-2" style="max-height: 110px; overflow-y: auto;">
                                <?php foreach ($financialYears as $fy): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="allowed_financial_year_ids[]"
                                           value="<?= (int)$fy['id'] ?>" id="fy_<?= (int)$fy['id'] ?>"
                                           <?= isset($allowedFySet[(int)$fy['id']]) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="fy_<?= (int)$fy['id'] ?>">
                                        FY <?= e($fy['fy_name']) ?> <?= !empty($fy['is_current']) ? '<span class="badge bg-success-subtle text-success">Current</span>' : '' ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Assigned Customers -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Assigned Customers <span class="text-muted fw-normal">(Leave empty = All)</span></label>
                            <select name="allowed_customer_ids[]" class="form-select form-select-sm" multiple size="5">
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= isset($allowedCustSet[(int)$c['id']]) ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?><?= !empty($c['mobile']) ? ' (' . e($c['mobile']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Hold Ctrl / Cmd to select specific customers. Restricts customer directory, sales, and receipts to assigned parties.</div>
                        </div>

                        <!-- Selected Reports Restriction -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Allowed Reports Whitelist <span class="text-muted fw-normal">(Leave empty = By Role/Overrides)</span></label>
                            <div class="border rounded-2 p-2" style="max-height: 150px; overflow-y: auto;">
                                <?php foreach ($reportPermissions as $rp): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="allowed_report_keys[]"
                                           value="<?= e($rp['perm_key']) ?>" id="rep_<?= e(str_replace('.', '_', $rp['perm_key'])) ?>"
                                           <?= isset($allowedRepSet[$rp['perm_key']]) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="rep_<?= e(str_replace('.', '_', $rp['perm_key'])) ?>">
                                        <?= e($rp['display_name']) ?>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Branch / Warehouse Notice -->
                        <div class="alert alert-light border small mb-0">
                            <i class="bi bi-info-circle text-secondary me-1"></i>
                            <strong>Branch &amp; Warehouse Restrictions:</strong> Schema placeholders are reserved, and enforcement will activate once multi-branch / multi-warehouse inventory modules are added.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Save Actions Card -->
            <div class="card-custom">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <a href="<?= url('/settings/users') ?>" class="btn btn-light border btn-sm px-3">Cancel</a>
                    <button type="submit" class="btn btn-primary btn-sm px-4 shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Save User Changes' : 'Create Team User' ?>
                    </button>
                </div>
            </div>

            <?php if ($isEdit && !$isTargetOwner && can_any(['users.deactivate', 'users.manage'])): ?>
            <div class="mt-3 text-end">
                <button type="submit" form="deleteUnusedUserForm" class="btn btn-link btn-sm text-danger text-decoration-none">
                    <i class="bi bi-trash3 me-1"></i>Remove Unused Account
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($isEdit && !$isTargetOwner && can_any(['users.deactivate', 'users.manage'])): ?>
<form id="deleteUnusedUserForm" action="<?= url('/settings/users/delete/' . $member['user_id']) ?>" method="POST"
      onsubmit="return confirm('Attempt to permanently delete this user? Users with any transaction or audit history are protected and must be deactivated instead.');">
    <?= csrf_field() ?>
</form>
<?php endif; ?>
