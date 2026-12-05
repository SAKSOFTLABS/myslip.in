<?php
/**
 * Common Transaction Filter Bar for Sales Returns & Purchase Returns
 * Matches Sales Invoices (/sales) & Purchase Bills (/purchases) design.
 *
 * Expected variables:
 *   $filterAction      (string) e.g. '/returns/sales' or '/returns/purchases'
 *   $filterPlaceholder (string) e.g. 'Search return #, customer...'
 *   $search            (string|null)
 *   $startDate         (string|null)
 *   $endDate           (string|null)
 */
$hasFilter = !empty($search) || !empty($startDate) || !empty($endDate);
?>
<div class="card-header">
    <form action="<?= url($filterAction) ?>" method="GET" class="d-flex flex-wrap gap-2 w-100">
        <div class="input-group input-group-sm" style="max-width: 280px;">
            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
            <input type="search" name="search" class="form-control" placeholder="<?= e($filterPlaceholder) ?>" value="<?= e($search ?? '') ?>" autofocus>
        </div>

        <div class="input-group input-group-sm" style="max-width: 320px;">
            <span class="input-group-text bg-light">Dates</span>
            <input type="date" name="start_date" class="form-control" value="<?= e($startDate ?? '') ?>">
            <input type="date" name="end_date" class="form-control" value="<?= e($endDate ?? '') ?>">
        </div>

        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
        <?php if ($hasFilter): ?>
            <a href="<?= url($filterAction) ?>" class="btn btn-sm btn-light border">Reset</a>
        <?php endif; ?>
    </form>
</div>
