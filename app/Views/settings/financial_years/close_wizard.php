<?php
$curr = \App\Core\Session::get('currency_symbol', '₹');
$m = $health['metrics'] ?? [];
$blockers = $health['blockers'] ?? [];
$warnings = $health['warnings'] ?? [];
$canClose = !empty($health['can_close']);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-lock-fill text-dark me-2"></i>Final Closing Wizard — FY <?= e($fy['fy_name']) ?></h4>
        <p class="text-muted small mb-0">Pre-close health checks, year-end nominal account closing journal, P&amp;L transfer, and read-only archival lock.</p>
    </div>
    <a href="<?= url('/settings/financial-years') ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Financial Years
    </a>
</div>

<!-- Closing Financial Summary -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Trial Balance (as of <?= formatDate($fy['end_date']) ?>)</div>
                <div class="fw-bold fs-5 mt-1"><?= $curr . number_format((float)($m['tb_closing_debit'] ?? 0), 2) ?></div>
                <div class="small <?= (float)($m['tb_difference'] ?? 0) < 0.05 ? 'text-success' : 'text-danger' ?>">
                    <?= (float)($m['tb_difference'] ?? 0) < 0.05 ? '<i class="bi bi-check-circle-fill me-1"></i>Balanced' : 'Out of Balance: ' . $curr . number_format((float)$m['tb_difference'], 2) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Ledger Net Profit / (Loss)</div>
                <?php $lpl = (float)($m['ledger_net_profit'] ?? 0); ?>
                <div class="fw-bold fs-5 mt-1 <?= $lpl >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= $curr . number_format(abs($lpl), 2) ?> <?= $lpl >= 0 ? 'Profit' : 'Loss' ?>
                </div>
                <div class="small text-muted"><?= (int)($m['nominal_account_count'] ?? 0) ?> nominal account(s) will close to ₹0.00</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Closing Outstandings (Carry-Forward)</div>
                <div class="fw-bold text-primary mt-1">Rec: <?= $curr . number_format((float)($m['receivable_closing'] ?? 0), 2) ?> (<?= (int)($m['receivable_parties'] ?? 0) ?>)</div>
                <div class="fw-bold text-danger">Pay: <?= $curr . number_format((float)($m['payable_closing'] ?? 0), 2) ?> (<?= (int)($m['payable_parties'] ?? 0) ?>)</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Closing Stock (Batches &amp; Barcodes)</div>
                <div class="fw-bold fs-5 mt-1"><?= $curr . number_format((float)($m['stock_closing_value'] ?? 0), 2) ?></div>
                <div class="small text-muted"><?= number_format((float)($m['stock_closing_qty'] ?? 0), 3) ?> qty across <?= (int)($m['stock_batch_count'] ?? 0) ?> batch(es)</div>
            </div>
        </div>
    </div>
</div>

<!-- Hard Blockers -->
<?php if (!empty($blockers)): ?>
<div class="alert alert-danger shadow-sm mb-4">
    <h6 class="fw-bold mb-2"><i class="bi bi-x-octagon-fill me-2"></i>Blocking Issues Found — Resolve Before Closing</h6>
    <ul class="mb-0 small">
        <?php foreach ($blockers as $b): ?>
            <li class="mb-1"><strong><?= e($b['title']) ?>:</strong> <?= e($b['detail']) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php else: ?>
<div class="alert alert-success shadow-sm mb-4">
    <i class="bi bi-check-circle-fill me-2"></i><strong>All Hard Accounting Pre-Checks Passed!</strong> Trial Balance is balanced and ready for Final Closing.
</div>
<?php endif; ?>

<!-- Soft Warnings -->
<?php if (!empty($warnings)): ?>
<div class="alert alert-warning shadow-sm mb-4">
    <h6 class="fw-bold mb-2"><i class="bi bi-exclamation-triangle-fill me-2"></i>Advisory Warnings (Review &amp; Acknowledge)</h6>
    <ul class="mb-0 small">
        <?php foreach ($warnings as $w): ?>
            <li class="mb-1"><strong><?= e($w['title']) ?>:</strong> <?= e($w['detail']) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<!-- Final Closing Execution Form -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-journal-check text-primary me-2"></i>Closing Configuration &amp; Confirmation</h6>
    </div>
    <form method="POST" action="<?= url('/settings/financial-years/close/' . (int)$fy['id']) ?>" class="card-body"
          onsubmit="return confirm('Permanently close and lock FY <?= e($fy['fy_name']) ?>? Nominal Income/Expense accounts will be zeroed into the selected Equity account and the next Financial Year opening balances will be finalized.');">
        <?= csrf_field() ?>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Profit &amp; Loss Transfer Target Account <span class="text-danger">*</span></label>
                <select name="profit_transfer_account_id" class="form-select" required <?= !$canClose ? 'disabled' : '' ?>>
                    <?php foreach ($health['equity_accounts'] ?? [] as $acc): ?>
                        <option value="<?= (int)$acc['id'] ?>" <?= ((int)$acc['id'] === (int)($health['default_transfer_account_id'] ?? 0)) ? 'selected' : '' ?>>
                            <?= e($acc['account_name']) ?> (<?= e($acc['group_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Recommended: <em>Retained Earnings (Profit &amp; Loss A/c)</em> or <em>Owner Capital Account</em> for sole proprietorships.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Closing Audit Notes (Optional)</label>
                <input type="text" name="closing_notes" class="form-control" maxlength="250" placeholder="e.g., Audited & approved by CA firm on <?= date('d-m-Y') ?>" <?= !$canClose ? 'disabled' : '' ?>>
            </div>
        </div>

        <?php if (!empty($warnings)): ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="acknowledge_warnings" value="1" id="chkAckWarn" required <?= !$canClose ? 'disabled' : '' ?>>
            <label class="form-check-label fw-semibold text-warning-emphasis" for="chkAckWarn">
                I have reviewed all advisory warnings above and confirm I want to proceed with Final Closing of FY <?= e($fy['fy_name']) ?>.
            </label>
        </div>
        <?php else: ?>
            <input type="hidden" name="acknowledge_warnings" value="1">
        <?php endif; ?>

        <div class="d-flex justify-content-end gap-2">
            <a href="<?= url('/settings/financial-years') ?>" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-dark fw-bold px-4" <?= !$canClose ? 'disabled' : '' ?>>
                <i class="bi bi-lock-fill me-1"></i> Execute Final Closing &amp; Lock FY <?= e($fy['fy_name']) ?>
            </button>
        </div>
    </form>
</div>
