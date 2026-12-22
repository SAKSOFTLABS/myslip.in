<?php
$curr = \App\Core\Session::get('currency_symbol', '₹');
$snap = $details['snapshot'] ?? null;
$versions = $details['versions'] ?? [];
$balances = $details['balances'] ?? [];
$receivables = $details['receivables'] ?? [];
$payables = $details['payables'] ?? [];
$stockBatches = $details['stock_batches'] ?? [];
$adjustments = $details['adjustments'] ?? [];
$isClosed = \App\Services\FinancialYearService::isLocked($fy);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-layers text-primary me-2"></i>Opening Balances &amp; Carry-Forward — FY <?= e($fy['fy_name']) ?></h4>
        <p class="text-muted small mb-0">
            Period: <?= formatDate($fy['start_date']) ?> to <?= formatDate($fy['end_date']) ?>
            <?php if ($prevFy): ?> &bull; Carried forward from <strong>FY <?= e($prevFy['fy_name']) ?></strong><?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?php if (!empty($versions)): ?>
        <form method="GET" action="<?= url('/settings/financial-years/snapshot/' . (int)$fy['id']) ?>" class="d-inline-flex align-items-center gap-1">
            <label class="small text-muted mb-0">Version:</label>
            <select name="snapshot_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($versions as $v): ?>
                    <option value="<?= (int)$v['id'] ?>" <?= ($snap && (int)$snap['id'] === (int)$v['id']) ? 'selected' : '' ?>>
                        v<?= (int)$v['version_no'] ?> — <?= ucfirst($v['snapshot_type']) ?> (<?= $v['status'] === 'active' ? 'Active' : 'Superseded' ?>) — <?= date('d-m-Y H:i', strtotime($v['created_at'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>

        <?php if (!$isClosed && $prevFy && can_any(['fy.reconcile', 'fy.close', 'settings.manage'])): ?>
        <form method="POST" action="<?= url('/settings/financial-years/reconcile/' . (int)$fy['id']) ?>" class="d-inline">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-warning btn-sm fw-semibold">
                <i class="bi bi-arrow-repeat me-1"></i> Sync / Reconcile from FY <?= e($prevFy['fy_name']) ?>
            </button>
        </form>
        <?php endif; ?>

        <a href="<?= url('/settings/financial-years') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<?php if (!$snap): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>No carried-forward opening snapshot has been generated for FY <?= e($fy['fy_name']) ?> yet.
        <?php if ($prevFy && !$isClosed): ?>
            Click <strong>Sync / Reconcile</strong> above to generate Snapshot v1 from FY <?= e($prevFy['fy_name']) ?>.
        <?php endif; ?>
    </div>
<?php else: ?>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Snapshot Status</div>
                <div class="fw-bold fs-5 mt-1">
                    v<?= (int)$snap['version_no'] ?>
                    <span class="badge <?= $snap['snapshot_type'] === 'final' ? 'bg-success' : 'bg-info text-dark' ?> fs-6 ms-1"><?= ucfirst($snap['snapshot_type']) ?></span>
                </div>
                <div class="small text-muted mt-1"><?= e($snap['trigger_reason'] ?? '') ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Opening Trial Balance</div>
                <div class="fw-bold fs-5 mt-1"><?= $curr . number_format((float)$snap['total_opening_dr'], 2) ?></div>
                <?php $diff = abs((float)$snap['total_opening_dr'] - (float)$snap['total_opening_cr']); ?>
                <div class="small <?= $diff < 0.05 ? 'text-success' : 'text-danger' ?> mt-1">
                    <?= $diff < 0.05 ? '<i class="bi bi-check-circle-fill me-1"></i>Balanced (Dr = Cr)' : 'Diff: ' . $curr . number_format($diff, 2) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Bill-Wise Outstandings B/F</div>
                <div class="fw-bold text-primary mt-1">Rec: <?= $curr . number_format((float)$snap['total_receivable_opening'], 2) ?></div>
                <div class="fw-bold text-danger">Pay: <?= $curr . number_format((float)$snap['total_payable_opening'], 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Carried-Forward Stock (Batches)</div>
                <div class="fw-bold fs-5 mt-1"><?= $curr . number_format((float)$snap['total_stock_value'], 2) ?></div>
                <div class="small text-muted mt-1"><?= number_format((float)$snap['total_stock_qty'], 3) ?> units across <?= count($stockBatches) ?> batch(es)</div>
            </div>
        </div>
    </div>
</div>

<!-- Tabbed Detailed Breakdown -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#tabBalances" type="button">Ledger Openings (<?= count($balances) ?>)</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabRec" type="button">Customer Receivables B/F (<?= count($receivables) ?>)</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabPay" type="button">Supplier Payables B/F (<?= count($payables) ?>)</button></li>
    <li class="nav-item"><button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabStock" type="button">Barcode &amp; Batch Stock B/F (<?= count($stockBatches) ?>)</button></li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabAdj" type="button">
            Reconciliation Log (<?= count($adjustments) ?>)
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- Tab 1: Permanent Ledger Balances -->
    <div class="tab-pane fade show active" id="tabBalances">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Account Name</th>
                            <th>Group</th>
                            <th>Category</th>
                            <th class="text-end">Opening Dr</th>
                            <th class="text-end">Opening Cr</th>
                            <th class="text-end">Delta vs Prev Ver</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($balances as $b): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($b['account_name']) ?></td>
                            <td class="small text-muted"><?= e($b['group_name']) ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:0.68rem;"><?= e($b['account_category']) ?></span></td>
                            <td class="text-end"><?= (float)$b['opening_debit'] > 0 ? $curr . number_format((float)$b['opening_debit'], 2) : '-' ?></td>
                            <td class="text-end"><?= (float)$b['opening_credit'] > 0 ? $curr . number_format((float)$b['opening_credit'], 2) : '-' ?></td>
                            <td class="text-end small <?= abs((float)$b['delta_from_prev_version']) >= 0.01 ? 'fw-bold text-warning-emphasis' : 'text-muted' ?>">
                                <?= abs((float)$b['delta_from_prev_version']) >= 0.01 ? ($curr . number_format((float)$b['delta_from_prev_version'], 2)) : '—' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 2: Customer Receivables B/F -->
    <div class="tab-pane fade" id="tabRec">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Customer</th>
                            <th>Origin FY</th>
                            <th>Original Invoice #</th>
                            <th>Invoice Date</th>
                            <th class="text-end">Original Total</th>
                            <th class="text-end">Paid Prior FY</th>
                            <th class="text-end">Opening Balance B/F</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($receivables)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No carried-forward customer receivables in this snapshot.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($receivables as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($r['party_name'] ?? ('Customer #' . $r['party_id'])) ?></td>
                            <td><span class="badge bg-light text-dark border">FY <?= e($r['origin_fy_name'] ?? '-') ?></span></td>
                            <td class="fw-semibold text-primary"><?= e($r['original_voucher_number']) ?></td>
                            <td class="small"><?= !empty($r['original_voucher_date']) ? formatDate($r['original_voucher_date']) : '-' ?></td>
                            <td class="text-end"><?= $curr . number_format((float)$r['original_voucher_amount'], 2) ?></td>
                            <td class="text-end text-success"><?= $curr . number_format((float)$r['settled_before_fy_start'], 2) ?></td>
                            <td class="text-end fw-bold"><?= $curr . number_format((float)$r['opening_outstanding_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 3: Supplier Payables B/F -->
    <div class="tab-pane fade" id="tabPay">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Supplier</th>
                            <th>Origin FY</th>
                            <th>Original Bill #</th>
                            <th>Bill Date</th>
                            <th class="text-end">Original Total</th>
                            <th class="text-end">Paid Prior FY</th>
                            <th class="text-end">Opening Balance B/F</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payables)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No carried-forward supplier payables in this snapshot.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($payables as $p): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($p['party_name'] ?? ('Vendor #' . $p['party_id'])) ?></td>
                            <td><span class="badge bg-light text-dark border">FY <?= e($p['origin_fy_name'] ?? '-') ?></span></td>
                            <td class="fw-semibold text-danger"><?= e($p['original_voucher_number']) ?></td>
                            <td class="small"><?= !empty($p['original_voucher_date']) ? formatDate($p['original_voucher_date']) : '-' ?></td>
                            <td class="text-end"><?= $curr . number_format((float)$p['original_voucher_amount'], 2) ?></td>
                            <td class="text-end text-success"><?= $curr . number_format((float)$p['settled_before_fy_start'], 2) ?></td>
                            <td class="text-end fw-bold"><?= $curr . number_format((float)$p['opening_outstanding_amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 4: Batch & Barcode Stock Carry-Forward -->
    <div class="tab-pane fade" id="tabStock">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Item Name</th>
                            <th>Barcode (Preserved)</th>
                            <th>Origin Purchase / FY</th>
                            <th class="text-end">Opening Qty</th>
                            <th class="text-end">Cost Rate</th>
                            <th class="text-end">Valuation</th>
                            <th class="text-end">Sale Rate / MRP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stockBatches)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No carried-forward stock batches in this snapshot.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($stockBatches as $sb): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($sb['item_name']) ?></td>
                            <td>
                                <?php if (!empty($sb['barcode'])): ?>
                                    <span class="badge bg-primary-subtle text-primary border"><i class="bi bi-upc me-1"></i><?= e($sb['barcode']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted">
                                <?= !empty($sb['purchase_number']) ? ('Bill #' . e($sb['purchase_number']) . ' &bull; ') : '' ?>
                                FY <?= e($sb['origin_fy_name'] ?? '-') ?>
                            </td>
                            <td class="text-end fw-bold <?= (float)$sb['opening_qty'] < 0 ? 'text-danger' : '' ?>">
                                <?= number_format((float)$sb['opening_qty'], 3) ?> <?= e($sb['unit_name']) ?>
                            </td>
                            <td class="text-end"><?= $curr . number_format((float)$sb['cost_rate'], 2) ?></td>
                            <td class="text-end fw-bold"><?= $curr . number_format((float)$sb['opening_value'], 2) ?></td>
                            <td class="text-end small text-muted">
                                <?= $sb['selling_rate'] !== null ? ($curr . number_format((float)$sb['selling_rate'], 2)) : '-' ?>
                                <?php if ($sb['mrp'] !== null && (float)$sb['mrp'] > 0): ?> / MRP <?= $curr . number_format((float)$sb['mrp'], 2) ?><?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 5: Reconciliation Deltas & Conflict Guards -->
    <div class="tab-pane fade" id="tabAdj">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Severity</th>
                            <th>Domain</th>
                            <th>Entity</th>
                            <th class="text-end">Previous</th>
                            <th class="text-end">Revised</th>
                            <th class="text-end">Delta</th>
                            <th>Impact &amp; Safety Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($adjustments)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No reconciliation deltas logged for this snapshot version.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($adjustments as $adj):
                            $sevBadge = match ($adj['impact_severity']) {
                                'conflict' => '<span class="badge bg-danger">CONFLICT</span>',
                                'warning' => '<span class="badge bg-warning text-dark">WARNING</span>',
                                default => '<span class="badge bg-info-subtle text-info border">INFO</span>',
                            };
                        ?>
                        <tr>
                            <td><?= $sevBadge ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:0.68rem;"><?= e($adj['domain']) ?></span></td>
                            <td class="fw-semibold small"><?= e($adj['entity_label']) ?></td>
                            <td class="text-end small"><?= $curr . number_format((float)$adj['previous_amount'], 2) ?></td>
                            <td class="text-end small fw-semibold"><?= $curr . number_format((float)$adj['new_amount'], 2) ?></td>
                            <td class="text-end small fw-bold"><?= $curr . number_format((float)$adj['delta_amount'], 2) ?></td>
                            <td class="small text-muted"><?= e($adj['impact_note'] ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
