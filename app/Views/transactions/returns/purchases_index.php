<?php
$hasFilter = !empty($search) || !empty($fromDate) || !empty($toDate);
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-arrow-return-right me-2 text-warning"></i> Purchase Returns (Debit Notes)</h4>
        <p class="text-muted small mb-0">Record vendor purchase returns with automated stock deduction, ITC reversal, and vendor debit note posting</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= url('/returns/purchases/create') ?>" class="btn btn-primary-custom shadow-sm">
            <i class="bi bi-plus-lg me-1"></i> New Purchase Return (Debit Note)
        </a>
    </div>
</div>

<div class="card-custom">
    <div class="card-header">
        <form action="<?= url('/returns/purchases') ?>" method="GET" class="d-flex flex-wrap align-items-center gap-2 w-100">
            <div class="input-group input-group-sm" style="max-width: 280px;">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="search" name="search" class="form-control" placeholder="Search return #, vendor, reason..." value="<?= e($search ?? '') ?>">
            </div>
            <input type="date" name="from_date" class="form-control form-control-sm" style="max-width: 155px;" value="<?= e($fromDate ?? '') ?>" title="From Date">
            <input type="date" name="to_date" class="form-control form-control-sm" style="max-width: 155px;" value="<?= e($toDate ?? '') ?>" title="To Date">
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
            <?php if ($hasFilter): ?>
                <a href="<?= url('/returns/purchases') ?>" class="btn btn-sm btn-light border">Reset</a>
            <?php endif; ?>
            <span class="badge bg-light text-secondary border ms-auto">
                <?= count($purchaseReturns) ?> <?= count($purchaseReturns) === 1 ? 'Return' : 'Returns' ?>
            </span>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Return #</th>
                        <th>Date</th>
                        <th>Vendor</th>
                        <th>Reason</th>
                        <th class="text-end">Taxable Amount</th>
                        <th class="text-end">Total Debit Amount</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchaseReturns)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted small">
                                <i class="bi bi-arrow-return-right fs-3 d-block mb-1 opacity-50"></i>
                                <?php if ($hasFilter): ?>
                                    No purchase returns match your search criteria. <a href="<?= url('/returns/purchases') ?>">Reset filters</a>
                                <?php else: ?>
                                    No purchase returns recorded yet. Click <strong>"New Purchase Return (Debit Note)"</strong> to create one.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($purchaseReturns as $pr): ?>
                            <tr>
                                <td><strong><?= e($pr['return_number']) ?></strong></td>
                                <td><?= formatDate($pr['return_date']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($pr['vendor_name']) ?></div>
                                    <?php if (!empty($pr['vendor_phone'])): ?>
                                        <div class="text-muted small"><?= e($pr['vendor_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($pr['reason'] ?: '-') ?></td>
                                <td class="text-end"><?= formatCurrency($pr['taxable_amount']) ?></td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($pr['grand_total']) ?></td>
                                <td class="text-center">
                                    <?php if (($pr['status'] ?? 'active') === 'cancelled'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary">Cancelled</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">Active</span>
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
