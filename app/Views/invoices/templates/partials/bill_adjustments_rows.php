<?php
/**
 * Shared Bill Adjustments display partial for all MYSLIP invoice templates (A4, A5, Thermal).
 * Outputs ZERO markup when no bill adjustments exist on the invoice.
 *
 * Expected:
 *   $sale['bill_adjustments'] (array)
 *   $baRenderMode ('table' | 'flex_mb2' | 'flex_mb1' | 'flex_py1' | 'thermal')
 */
$__baRows = is_array($sale['bill_adjustments'] ?? null) ? $sale['bill_adjustments'] : [];
if (empty($__baRows)) {
    return;
}
$__baMode = $baRenderMode ?? 'flex_mb2';
foreach ($__baRows as $__ba):
    $__isAdd = ($__ba['nature'] ?? '') === 'addition';
    $__sign = $__isAdd ? '+' : '−';
    $__lbl = (string)($__ba['adjustment_name'] ?? 'Adjustment');
    if (($__ba['input_mode'] ?? '') === 'percent' && (float)($__ba['percentage'] ?? 0) > 0) {
        $__lbl .= ' (' . rtrim(rtrim(number_format((float)$__ba['percentage'], 2), '0'), '.') . '%)';
    }
    $__amtTxt = $__sign . ' ' . formatCurrency($__ba['amount'] ?? 0);
    if ($__baMode === 'table'): ?>
<tr>
    <td class="text-muted small"><?= e($__lbl) ?>:</td>
    <td class="text-end small fw-semibold"><?= e($__amtTxt) ?></td>
</tr>
<?php elseif ($__baMode === 'thermal'): ?>
<div style="display: flex; justify-content: space-between; font-size: 10px;">
    <span><?= e($__lbl) ?>:</span>
    <span><?= e($__amtTxt) ?></span>
</div>
<?php elseif ($__baMode === 'flex_mb1'): ?>
<div class="d-flex justify-content-between mb-1 small"><span><?= e($__lbl) ?>:</span> <span><?= e($__amtTxt) ?></span></div>
<?php elseif ($__baMode === 'flex_py1'): ?>
<div class="d-flex justify-content-between py-1 small"><span class="text-muted"><?= e($__lbl) ?></span><span><?= e($__amtTxt) ?></span></div>
<?php else: ?>
<div class="d-flex justify-content-between small mb-2"><span class="text-muted"><?= e($__lbl) ?>:</span> <span><?= e($__amtTxt) ?></span></div>
<?php endif;
endforeach; ?>
