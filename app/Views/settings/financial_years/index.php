<?php
$curr = \App\Core\Session::get('currency_symbol', '₹');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-calendar2-range text-primary me-2"></i>Financial Years &amp; Closing Management</h4>
        <p class="text-muted small mb-0">Indian Financial Year (April 1 – March 31) lifecycle, provisional openings, prior-year reconciliation &amp; audit closing.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can_any(['fy.view_audit', 'fy.view', 'settings.manage'])): ?>
        <a href="<?= url('/settings/financial-years/audit') ?>" class="btn btn-outline-secondary btn-sm fw-semibold">
            <i class="bi bi-shield-check me-1"></i> Audit Trail
        </a>
        <?php endif; ?>
        <?php if (can_any(['fy.create', 'settings.manage'])): ?>
        <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#createFyModal">
            <i class="bi bi-plus-lg me-1"></i> New Financial Year
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- Financial Years Table -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="bi bi-list-ul text-primary me-2"></i>Company Financial Years</h6>
        <span class="badge bg-light text-dark border"><?= count($financialYears) ?> Year(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Financial Year</th>
                    <th>Period (Apr – Mar)</th>
                    <th>Status</th>
                    <th>Opening Balances</th>
                    <th class="text-center">Vouchers</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($financialYears as $fy):
                $fid = (int)$fy['id'];
                $isActiveSession = ($fid === (int)$activeFyId);
                $status = (string)($fy['status'] ?? (!empty($fy['is_closed']) ? 'closed' : 'active'));
                $opStatus = (string)($fy['opening_status'] ?? 'initial');
                $isClosed = \App\Services\FinancialYearService::isLocked($fy);
                $snap = $fy['active_snapshot'] ?? null;
                $conflicts = (int)($fy['pending_conflicts'] ?? 0);

                $statusBadge = match ($status) {
                    'closed' => '<span class="badge bg-dark"><i class="bi bi-lock-fill me-1"></i>Closed</span>',
                    'reopened' => '<span class="badge bg-warning text-dark"><i class="bi bi-unlock-fill me-1"></i>Reopened</span>',
                    'provisional_open' => '<span class="badge bg-info text-dark"><i class="bi bi-clock-history me-1"></i>Provisional Open</span>',
                    'closing_in_progress' => '<span class="badge bg-secondary">Closing...</span>',
                    default => '<span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Open</span>',
                };

                $opBadge = match ($opStatus) {
                    'finalized' => '<span class="badge bg-success-subtle text-success border">Finalized</span>',
                    'reconciliation_required' => '<span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill me-1"></i>Sync Needed</span>',
                    'provisional' => '<span class="badge bg-info-subtle text-info border">Provisional</span>',
                    default => '<span class="badge bg-light text-muted border">Initial Year</span>',
                };
            ?>
                <tr class="<?= $isActiveSession ? 'table-primary bg-opacity-10' : '' ?>">
                    <td>
                        <div class="fw-bold d-flex align-items-center gap-2">
                            <span>FY <?= e($fy['fy_name']) ?></span>
                            <?php if ($isActiveSession): ?>
                                <span class="badge bg-primary" style="font-size:0.65rem;">CURRENT SESSION</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($fy['previous_fy_name'])): ?>
                            <div class="text-muted small">Carried from FY <?= e($fy['previous_fy_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?= formatDate($fy['start_date']) ?> &ndash; <?= formatDate($fy['end_date']) ?>
                    </td>
                    <td>
                        <?= $statusBadge ?>
                        <?php if ($isClosed && !empty($fy['closed_at'])): ?>
                            <div class="text-muted" style="font-size:0.72rem;">Closed <?= date('d-m-Y', strtotime($fy['closed_at'])) ?><?= !empty($fy['closed_by_name']) ? ' by ' . e($fy['closed_by_name']) : '' ?></div>
                        <?php elseif ($status === 'reopened' && !empty($fy['reopen_reason'])): ?>
                            <div class="text-warning-emphasis" style="font-size:0.72rem;" title="<?= e($fy['reopen_reason']) ?>"><i class="bi bi-info-circle me-1"></i><?= e(mb_substr($fy['reopen_reason'], 0, 45)) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <?= $opBadge ?>
                            <?php if ($snap): ?>
                                <span class="badge bg-light text-dark border">v<?= (int)$snap['version_no'] ?></span>
                            <?php endif; ?>
                            <?php if ($conflicts > 0): ?>
                                <span class="badge bg-danger"><?= $conflicts ?> Conflict(s)</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($snap): ?>
                            <div class="text-muted mt-1" style="font-size:0.72rem;">
                                Stock: <?= $curr . number_format((float)$snap['total_stock_value'], 2) ?> &bull;
                                Rec: <?= $curr . number_format((float)$snap['total_receivable_opening'], 2) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center small">
                        <span class="badge bg-light text-dark border" title="Sales Invoices"><i class="bi bi-receipt me-1"></i><?= (int)$fy['sales_count'] ?></span>
                        <span class="badge bg-light text-dark border" title="Purchase Bills"><i class="bi bi-cart me-1"></i><?= (int)$fy['purchases_count'] ?></span>
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                            <?php if (!$isActiveSession): ?>
                                <a href="<?= url('/settings/financial-years/switch/' . $fid) ?>" class="btn btn-sm btn-outline-primary" title="Switch workspace to this Financial Year">
                                    <i class="bi bi-box-arrow-in-right me-1"></i>Switch
                                </a>
                            <?php endif; ?>

                            <?php if ($snap || !empty($fy['previous_fy_id'])): ?>
                                <a href="<?= url('/settings/financial-years/snapshot/' . $fid) ?>" class="btn btn-sm btn-outline-info" title="Inspect Opening Balances, Bill-Wise Carry-Forward & Barcode Stock">
                                    <i class="bi bi-layers me-1"></i>Openings
                                </a>
                            <?php endif; ?>

                            <?php if (!$isClosed && !empty($fy['previous_fy_id']) && can_any(['fy.reconcile', 'fy.close', 'settings.manage'])): ?>
                                <form method="POST" action="<?= url('/settings/financial-years/reconcile/' . $fid) ?>" class="d-inline" onsubmit="return confirm('Sync opening balances of FY <?= e($fy['fy_name']) ?> with the latest closing balances from FY <?= e($fy['previous_fy_name']) ?>? Existing FY <?= e($fy['fy_name']) ?> vouchers will NOT be modified.');">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm <?= $opStatus === 'reconciliation_required' ? 'btn-warning fw-semibold' : 'btn-outline-secondary' ?>" title="Reconcile & Update Provisional Opening Balances">
                                        <i class="bi bi-arrow-repeat me-1"></i>Sync
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if (!$isClosed && can_any(['fy.close', 'settings.manage'])): ?>
                                <a href="<?= url('/settings/financial-years/close/' . $fid) ?>" class="btn btn-sm btn-dark fw-semibold" title="Run Pre-Close Health Checks & Finalize Financial Year">
                                    <i class="bi bi-lock me-1"></i>Close FY
                                </a>
                            <?php elseif ($isClosed && can_any(['fy.reopen', 'settings.manage'])): ?>
                                <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-semibold btn-open-reopen"
                                        data-fy-id="<?= $fid ?>"
                                        data-fy-name="<?= e($fy['fy_name']) ?>"
                                        data-bs-toggle="modal" data-bs-target="#reopenFyModal">
                                    <i class="bi bi-unlock me-1"></i>Reopen
                                </button>
                            <?php endif; ?>

                            <?php if (can_any(['fy.create', 'fy.close', 'settings.manage'])): ?>
                                <?php if (!empty($fy['can_delete'])): ?>
                                    <form method="POST" action="<?= url('/settings/financial-years/delete/' . $fid) ?>" class="d-inline" onsubmit="return confirm('Permanently delete Financial Year FY <?= e($fy['fy_name']) ?>? This action cannot be undone.');">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete empty Financial Year">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary opacity-50" disabled title="<?= e($fy['delete_block_reason'] ?? 'Cannot delete this Financial Year') ?>">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- How It Works Info Card -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold text-primary mb-2"><i class="bi bi-lightning-charge me-1"></i>Non-Blocking April 1 Rollover</h6>
                <p class="small text-muted mb-0">On April 1, MYSLIP automatically creates the new Financial Year with <strong>Provisional Opening Balances</strong> so billing continues immediately without waiting for prior-year audit completion.</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold text-success mb-2"><i class="bi bi-upc-scan me-1"></i>Zero Duplicate Vouchers or Barcodes</h6>
                <p class="small text-muted mb-0">Unpaid invoices carry forward with their exact original invoice references, and shelf inventory preserves existing <strong>purchase-batch barcodes</strong> and costs without creating duplicate bills.</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h6 class="fw-bold text-dark mb-2"><i class="bi bi-shield-lock me-1"></i>Independent of Subscription &amp; License</h6>
                <p class="small text-muted mb-0">Financial Year boundaries follow the Indian accounting calendar (Apr 1 – Mar 31) and operate independently of Cloud SaaS subscription dates or Offline license validity.</p>
            </div>
        </div>
    </div>
</div>

<!-- Recent Audit Activity -->
<?php if (!empty($recentAudit)): ?>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-secondary me-2"></i>Recent Financial Year Audit Events</h6>
        <a href="<?= url('/settings/financial-years/audit') ?>" class="small fw-semibold text-decoration-none">View Full Audit Log &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>FY</th>
                    <th>Event</th>
                    <th>Actor</th>
                    <th>Reason / Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentAudit as $ev): ?>
                <tr>
                    <td class="small text-muted"><?= date('d-m-Y h:i A', strtotime($ev['created_at'])) ?></td>
                    <td class="small fw-semibold">FY <?= e($ev['fy_name'] ?? '-') ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($ev['event_type']) ?></span></td>
                    <td class="small"><?= e($ev['actor_name'] ?? 'System') ?></td>
                    <td class="small text-muted"><?= e($ev['reason'] ?? '-') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Create Financial Year Modal -->
<div class="modal fade" id="createFyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('/settings/financial-years/create') ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-plus text-primary me-2"></i>Create New Financial Year</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Financial Year Start Year (April 1)</label>
                    <input type="number" name="start_year" id="fyStartYearInput" class="form-control" min="2000" max="2098" value="<?= (int)$suggestedStartYear ?>" required>
                    <div class="form-text" id="fyPreviewText">
                        Creates <strong>FY <?= (int)$suggestedStartYear ?>-<?= (int)$suggestedStartYear + 1 ?></strong> (01-04-<?= (int)$suggestedStartYear ?> to 31-03-<?= (int)$suggestedStartYear + 1 ?>) with fresh voucher numbering starting at 1.
                    </div>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="generate_opening" value="1" id="chkGenOpen" checked>
                    <label class="form-check-label small" for="chkGenOpen">
                        Automatically generate Provisional Opening Balances (Permanent Accounts, Bill-Wise Outstandings &amp; Purchase-Batch Barcode Stock) from previous FY
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="set_current" value="1" id="chkSetCur" checked>
                    <label class="form-check-label small" for="chkSetCur">
                        Switch my active session to this new Financial Year immediately
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-semibold">Create Financial Year</button>
            </div>
        </form>
    </div>
</div>

<!-- Authorized Reopen Modal -->
<div class="modal fade" id="reopenFyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="reopenFyForm" action="" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header bg-warning-subtle">
                <h5 class="modal-title fw-bold"><i class="bi bi-unlock-fill text-warning me-2"></i>Reopen Closed Financial Year</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">
                    <strong>Audit Notice:</strong> Reopening <strong id="reopenFyLabel"></strong> will soft-reverse its system closing journal and revert the next Financial Year's opening balances to <em>Provisional</em> until re-closed. This action is permanently logged.
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Mandatory Audit Reason <span class="text-danger">*</span></label>
                    <textarea name="reopen_reason" class="form-control" rows="3" minlength="10" required placeholder="e.g., Statutory audit depreciation adjustment and GSTR-9 reconciliation per CA memo..."></textarea>
                    <div class="form-text">Minimum 10 characters. Recorded permanently in the immutable FY Audit Log.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning fw-bold">Confirm Authorized Reopen</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var yrInput = document.getElementById('fyStartYearInput');
    var preview = document.getElementById('fyPreviewText');
    if (yrInput && preview) {
        yrInput.addEventListener('input', function() {
            var y = parseInt(this.value, 10);
            if (!isNaN(y) && y >= 2000 && y <= 2098) {
                preview.innerHTML = 'Creates <strong>FY ' + y + '-' + (y + 1) + '</strong> (01-04-' + y + ' to 31-03-' + (y + 1) + ') with fresh voucher numbering starting at 1.';
            }
        });
    }

    document.querySelectorAll('.btn-open-reopen').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var fid = this.getAttribute('data-fy-id');
            var fname = this.getAttribute('data-fy-name');
            var form = document.getElementById('reopenFyForm');
            var lbl = document.getElementById('reopenFyLabel');
            if (form) form.action = '<?= url('/settings/financial-years/reopen/') ?>' + fid;
            if (lbl) lbl.textContent = 'FY ' + fname;
        });
    });
});
</script>
