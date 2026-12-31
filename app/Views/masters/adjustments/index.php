<?php
$canCreate = can('adjustments.create');
$canEdit = can('adjustments.edit');
$canManage = can('adjustments.manage');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-sliders text-primary me-2"></i>Bill Adjustments Master</h4>
        <div class="text-muted small">Configure reusable bill-level additions and deductions (discounts, freight, packing, postage, loading, other charges).</div>
    </div>
    <?php if ($canCreate): ?>
        <button type="button" class="btn btn-primary btn-sm fw-bold px-3 shadow-sm" onclick="openAdjModal(null)">
            <i class="bi bi-plus-circle me-1"></i> New Adjustment
        </button>
    <?php endif; ?>
</div>

<div class="alert alert-info py-2 px-3 small d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-info-circle-fill fs-6 flex-shrink-0"></i>
    <div>
        Enable <strong>Bill Adjustments in Sales</strong> or <strong>Bill Adjustments in Purchase</strong> under
        <a href="<?= url('/settings/global') ?>" class="fw-semibold">Settings → Global Settings → Voucher Settings</a>.
        Changes made here apply only to <em>new</em> voucher entries — previously saved vouchers always keep their historical snapshots.
    </div>
</div>

<div class="card-custom">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-uppercase text-muted">
                    <tr>
                        <th class="ps-3" style="width:45px;">#</th>
                        <th>Adjustment Name</th>
                        <th>Classification</th>
                        <th>Default Method</th>
                        <th>Calculation Base</th>
                        <th>GST Treatment</th>
                        <th>Ledger Mapping</th>
                        <th>Voucher Scope</th>
                        <th class="text-center">Inv. Cap.</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-3" style="width:140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($masters)): ?>
                        <tr><td colspan="11" class="text-center text-muted py-4">No adjustment particulars configured.</td></tr>
                    <?php else: ?>
                        <?php foreach ($masters as $idx => $m): ?>
                            <?php
                            $isAdd = ($m['nature'] ?? '') === 'addition';
                            $isTradeDisc = !$isAdd && ($m['gst_treatment'] ?? '') === 'reduce_taxable_proportional';
                            $gstLabelShort = match ($m['gst_treatment'] ?? '') {
                                'reduce_taxable_proportional' => 'Reduce Taxable (Pro-Rata)',
                                'taxable_pro_rata'            => 'Taxable (Pro-Rata)',
                                'exempt'                      => 'Exempt (0%)',
                                'post_supply_no_gst'          => 'Post-Supply (No GST)',
                                default                       => 'Non-Taxable',
                            };
                            $baseLabelShort = match ($m['calc_base'] ?? '') {
                                'item_subtotal'                    => 'Item Subtotal',
                                'voucher_total_before_adjustments' => 'Total Before Adj.',
                                default                            => 'Taxable Subtotal',
                            };
                            $scopeLabel = match ($m['applicable_voucher'] ?? 'both') {
                                'sales'    => 'Sales Only',
                                'purchase' => 'Purchase Only',
                                default    => 'Sales & Purchase',
                            };
                            ?>
                            <tr class="<?= empty($m['is_active']) ? 'opacity-50' : '' ?>">
                                <td class="ps-3 text-muted small"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($m['name']) ?></div>
                                    <?php if (!empty($m['code'])): ?>
                                        <span class="badge bg-light text-muted border font-monospace" style="font-size:0.65rem;"><?= e($m['code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isAdd): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-plus-lg me-1"></i>Addition</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-dash-lg me-1"></i>Deduction</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?= ($m['default_calc_method'] ?? 'amount') === 'percent' ? 'Percentage' : 'Direct Amount' ?>
                                    <?php if ((float)($m['default_percent'] ?? 0) > 0): ?>
                                        <span class="text-muted">(<?= rtrim(rtrim(number_format((float)$m['default_percent'], 2), '0'), '.') ?>%)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e($baseLabelShort) ?></td>
                                <td><span class="badge bg-light text-dark border fw-normal"><?= e($gstLabelShort) ?></span></td>
                                <td class="small">
                                    <?php if ($isTradeDisc && empty($m['account_id'])): ?>
                                        <span class="text-muted fst-italic">Net Sales / Purchase A/c</span>
                                    <?php elseif (!empty($m['account_name'])): ?>
                                        <span class="fw-semibold"><?= e($m['account_name']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">Auto Default</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e($scopeLabel) ?></td>
                                <td class="text-center">
                                    <?php if (!empty($m['capitalize_to_inventory'])): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis border" title="Included in Purchase landed inventory cost">Yes</span>
                                    <?php else: ?>
                                        <span class="text-muted small">No</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if (!empty($m['is_active'])): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <?php if ($canEdit): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" title="Edit"
                                                onclick='openAdjModal(<?= htmlspecialchars(json_encode($m), ENT_QUOTES, "UTF-8") ?>)'>
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canManage): ?>
                                        <form method="POST" action="<?= url('/adjustments/toggle/' . (int)$m['id']) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm <?= !empty($m['is_active']) ? 'btn-outline-warning' : 'btn-outline-success' ?> py-0 px-2"
                                                    title="<?= !empty($m['is_active']) ? 'Deactivate' : 'Activate' ?>">
                                                <i class="bi <?= !empty($m['is_active']) ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="POST" action="<?= url('/adjustments/delete/' . (int)$m['id']) ?>" class="d-inline"
                                              onsubmit="return confirm('Delete adjustment particular &quot;<?= e($m['name']) ?>&quot;?');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create / Edit Adjustment Master Modal -->
<div class="modal fade" id="adjMasterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content shadow border-0">
            <form method="POST" id="adjMasterForm" action="<?= url('/adjustments/store') ?>">
                <?= csrf_field() ?>
                <div class="modal-header bg-primary text-white py-2 px-3">
                    <h6 class="modal-title fw-bold mb-0" id="adjModalTitle"><i class="bi bi-sliders me-2"></i>New Bill Adjustment</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Adjustment Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="adjName" class="form-control form-control-sm" required maxlength="120" placeholder="e.g. Freight, Special Discount">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Code (Optional)</label>
                            <input type="text" name="code" id="adjCode" class="form-control form-control-sm text-uppercase font-monospace" maxlength="40" placeholder="e.g. FREIGHT">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Sort Order</label>
                            <input type="number" name="sort_order" id="adjSortOrder" class="form-control form-control-sm text-end" value="100">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Classification <span class="text-danger">*</span></label>
                            <select name="nature" id="adjNature" class="form-select form-select-sm" onchange="syncAdjGstOptions()">
                                <option value="addition">Addition (+ Increases Bill)</option>
                                <option value="deduction">Deduction (- Reduces Bill)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Default Calculation Method</label>
                            <select name="default_calc_method" id="adjCalcMethod" class="form-select form-select-sm">
                                <option value="amount">Direct Amount (₹)</option>
                                <option value="percent">Percentage (%)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Default Percentage (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="default_percent" id="adjDefaultPct" class="form-control form-control-sm text-end" value="0">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Percentage Calculation Base</label>
                            <select name="calc_base" id="adjCalcBase" class="form-select form-select-sm">
                                <?php foreach ($calcBases as $bKey => $bLabel): ?>
                                    <option value="<?= e($bKey) ?>"><?= e($bLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Applicable Voucher Type</label>
                            <select name="applicable_voucher" id="adjApplicable" class="form-select form-select-sm">
                                <?php foreach ($applicableVouchers as $vKey => $vLabel): ?>
                                    <option value="<?= e($vKey) ?>"><?= e($vLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">GST Treatment</label>
                            <select name="gst_treatment" id="adjGstTreatment" class="form-select form-select-sm">
                                <?php foreach ($gstTreatments as $gKey => $gLabel): ?>
                                    <option value="<?= e($gKey) ?>"><?= e($gLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Default Ledger Account</label>
                            <select name="account_id" id="adjAccountId" class="form-select form-select-sm">
                                <option value="">— Auto Default (or Net Sales/Purchase for Trade Disc.) —</option>
                                <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= (int)$acc['id'] ?>"><?= e($acc['account_name']) ?> (<?= e($acc['group_name'] ?? '') ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <div class="form-check form-switch mt-1">
                                <input class="form-check-input" type="checkbox" name="capitalize_to_inventory" id="adjCapInv" value="1">
                                <label class="form-check-label small fw-semibold" for="adjCapInv">Include in Purchase Inventory Cost (Landed Cost)</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch mt-1">
                                <input class="form-check-input" type="checkbox" name="is_active" id="adjIsActive" value="1" checked>
                                <label class="form-check-label small fw-semibold" for="adjIsActive">Active (Available in Voucher Dropdown)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2 px-3">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="bi bi-check2-circle me-1"></i> Save Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const ADJ_STORE_URL = <?= json_encode(url('/adjustments/store')) ?>;
const ADJ_UPDATE_BASE = <?= json_encode(url('/adjustments/update/')) ?>;

function syncAdjGstOptions() {
    const nature = document.getElementById('adjNature').value;
    const gstSel = document.getElementById('adjGstTreatment');
    Array.from(gstSel.options).forEach(opt => {
        if (opt.value === 'reduce_taxable_proportional') {
            opt.disabled = (nature !== 'deduction');
        } else if (opt.value === 'taxable_pro_rata') {
            opt.disabled = (nature !== 'addition');
        } else if (opt.value === 'post_supply_no_gst') {
            opt.disabled = (nature !== 'deduction');
        }
    });
    if (gstSel.selectedOptions[0]?.disabled) {
        gstSel.value = (nature === 'deduction') ? 'reduce_taxable_proportional' : 'non_taxable';
    }
}

function openAdjModal(row) {
    const form = document.getElementById('adjMasterForm');
    const title = document.getElementById('adjModalTitle');
    if (row && row.id) {
        title.innerHTML = '<i class="bi bi-pencil-square me-2"></i>Edit Bill Adjustment';
        form.action = ADJ_UPDATE_BASE + row.id;
        document.getElementById('adjName').value = row.name || '';
        document.getElementById('adjCode').value = row.code || '';
        document.getElementById('adjSortOrder').value = row.sort_order ?? 0;
        document.getElementById('adjNature').value = row.nature || 'addition';
        document.getElementById('adjCalcMethod').value = row.default_calc_method || 'amount';
        document.getElementById('adjDefaultPct').value = parseFloat(row.default_percent || 0) || 0;
        document.getElementById('adjCalcBase').value = row.calc_base || 'taxable_subtotal';
        document.getElementById('adjApplicable').value = row.applicable_voucher || 'both';
        document.getElementById('adjAccountId').value = row.account_id || '';
        document.getElementById('adjCapInv').checked = parseInt(row.capitalize_to_inventory || 0, 10) === 1;
        document.getElementById('adjIsActive').checked = parseInt(row.is_active ?? 1, 10) === 1;
        syncAdjGstOptions();
        document.getElementById('adjGstTreatment').value = row.gst_treatment || 'non_taxable';
    } else {
        title.innerHTML = '<i class="bi bi-plus-circle me-2"></i>New Bill Adjustment';
        form.action = ADJ_STORE_URL;
        form.reset();
        document.getElementById('adjSortOrder').value = 100;
        document.getElementById('adjDefaultPct').value = 0;
        document.getElementById('adjIsActive').checked = true;
        document.getElementById('adjNature').value = 'addition';
        syncAdjGstOptions();
        document.getElementById('adjGstTreatment').value = 'non_taxable';
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('adjMasterModal')).show();
}
</script>
