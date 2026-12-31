<?php
/**
 * Reusable 3-Column Bill Adjustments Grid for Sales & Purchase Entry.
 *
 * Strictly displays ONLY the 3 required columns:
 *   Particulars | Percentage (%) | Amount (₹)
 *
 * Expected variables:
 *   $billAdjContext        ('sale' | 'purchase')
 *   $billAdjMasters        (array of active bill_adjustment_masters for this voucher)
 *   $existingBillAdjustments (array of saved voucher_bill_adjustments snapshots)
 */
$baCtx = ($billAdjContext ?? 'sale') === 'purchase' ? 'purchase' : 'sale';
$baMasters = is_array($billAdjMasters ?? null) ? $billAdjMasters : [];
$baExisting = is_array($existingBillAdjustments ?? null) ? $existingBillAdjustments : [];
?>
<div class="mb-2" id="billAdjustmentsWrap">
    <div class="d-flex justify-content-between align-items-center mb-1">
        <label class="form-label fw-semibold small mb-0">
            <i class="bi bi-sliders text-primary me-1"></i>Bill Adjustments / Additional Charges
        </label>
        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;" onclick="addBillAdjustmentRow()">
            <i class="bi bi-plus-lg me-1"></i>Add Row
        </button>
    </div>
    <div class="table-responsive border rounded">
        <table class="table table-sm align-middle mb-0" id="billAdjustmentsTable">
            <thead class="table-light small">
                <tr>
                    <th style="width: 48%;" class="ps-2">Particulars</th>
                    <th style="width: 22%;" class="text-end">Percentage (%)</th>
                    <th style="width: 30%;" class="text-end pe-2">Amount (₹)</th>
                </tr>
            </thead>
            <tbody id="billAdjustmentsBody">
                <!-- Rows dynamically rendered by bill-adjustments.js -->
            </tbody>
        </table>
    </div>
</div>

<script>
window.BILL_ADJ_CONFIG = {
    context: <?= json_encode($baCtx) ?>,
    enabled: true,
    masters: <?= json_encode(array_values($baMasters)) ?>,
    existing: <?= json_encode(array_values($baExisting)) ?>
};
</script>
<script src="<?= asset('js/bill-adjustments.js') ?>?v=<?= time() ?>"></script>
