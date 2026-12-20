<?php
$st = $statusFilter ?? 'all';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-file-earmark-check me-2 text-primary"></i> Pre-Order Sales Drafts</h4>
        <p class="text-muted small mb-0">Review allocated customer Pre-Order drafts before finalising them into official Sales Invoices</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/pre-orders') ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Pre-Orders</a>
    </div>
</div>

<div class="card-custom">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="btn-group btn-group-sm">
            <a href="<?= url('/pre-orders/drafts?status=all') ?>" class="btn <?= $st === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
            <a href="<?= url('/pre-orders/drafts?status=draft') ?>" class="btn <?= $st === 'draft' ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">Open Drafts</a>
            <a href="<?= url('/pre-orders/drafts?status=finalised') ?>" class="btn <?= $st === 'finalised' ? 'btn-success' : 'btn-outline-secondary' ?>">Finalised</a>
            <a href="<?= url('/pre-orders/drafts?status=cancelled') ?>" class="btn <?= $st === 'cancelled' ? 'btn-danger' : 'btn-outline-secondary' ?>">Cancelled</a>
        </div>
        <span class="small text-muted">Drafts do NOT impact Stock, GST, or Accounting until explicitly finalised by staff.</span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover align-middle mb-0" style="font-size:0.87rem;">
                <thead>
                    <tr>
                        <th>Draft #</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th class="text-center">Items</th>
                        <th class="text-end">Taxable</th>
                        <th class="text-end">Tax</th>
                        <th class="text-end">Grand Total</th>
                        <th class="text-end">Pre-Order Advance</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($drafts)): ?>
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="bi bi-file-earmark-text fs-2 d-block mb-2 opacity-50"></i>
                                No Pre-Order Sales Drafts found for the selected filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($drafts as $d): ?>
                            <tr class="<?= ($d['status'] ?? '') === 'cancelled' ? 'table-secondary opacity-75' : '' ?>">
                                <td class="fw-bold">
                                    <a href="<?= url('/pre-orders/drafts/' . (int)$d['id']) ?>" class="text-decoration-none text-primary">
                                        <?= e($d['draft_number']) ?>
                                    </a>
                                </td>
                                <td><?= formatDate($d['draft_date']) ?></td>
                                <td class="fw-semibold"><?= e($d['customer_name']) ?></td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)($d['line_count'] ?? 0) ?></span></td>
                                <td class="text-end"><?= formatCurrency($d['taxable_amount'] ?? 0) ?></td>
                                <td class="text-end"><?= formatCurrency($d['total_tax_amount'] ?? 0) ?></td>
                                <td class="text-end fw-bold"><?= formatCurrency($d['grand_total'] ?? 0) ?></td>
                                <td class="text-end text-success fw-semibold"><?= formatCurrency($d['advance_applied'] ?? 0) ?></td>
                                <td class="text-center">
                                    <?php if ($d['status'] === 'finalised'): ?>
                                        <span class="badge bg-success">Finalised · <?= e($d['invoice_number']) ?></span>
                                    <?php elseif ($d['status'] === 'cancelled'): ?>
                                        <span class="badge bg-danger">Cancelled</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Pending Review</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if ($d['status'] === 'finalised' && !empty($d['sale_id'])): ?>
                                        <a href="<?= url('/sales/view/' . (int)$d['sale_id']) ?>" class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-receipt me-1"></i> Sales Invoice
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= url('/pre-orders/drafts/' . (int)$d['id']) ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-check2-square me-1"></i> Review &amp; Finalise
                                        </a>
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
