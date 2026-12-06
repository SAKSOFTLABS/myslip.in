<?php if (!empty($rbacStatus)):
    $rbacSynced = !empty($rbacStatus['synced']);
?>
<div class="alert <?= $rbacSynced ? 'alert-light border' : 'alert-warning border-warning' ?> d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 shadow-sm">
    <div class="d-flex align-items-center gap-3">
        <div class="rounded-circle p-2 px-3 <?= $rbacSynced ? 'bg-success-subtle text-success' : 'bg-warning text-dark' ?>">
            <i class="bi <?= $rbacSynced ? 'bi-shield-check fs-5' : 'bi-database-exclamation fs-5' ?>"></i>
        </div>
        <div>
            <div class="fw-bold text-dark">
                <?= $rbacSynced ? 'Multi-User & RBAC Database Synced' : 'Action Required: Sync Multi-User & RBAC Database' ?>
            </div>
            <div class="small text-muted">
                RBAC Tables: <strong><?= (int)$rbacStatus['tables_ready'] ?>/<?= (int)$rbacStatus['tables_total'] ?></strong> ·
                Permissions: <strong><?= (int)$rbacStatus['permissions_count'] ?></strong> ·
                Default Role Templates: <strong><?= (int)$rbacStatus['roles_count'] ?></strong>
                <?php if (!$rbacSynced): ?>
                    — Click the button to safely run the non-destructive RBAC schema migration &amp; permission sync.
                <?php endif; ?>
            </div>
        </div>
    </div>
    <form action="<?= url('/sakadmin/rbac/sync') ?>" method="POST" class="m-0"
          onsubmit="return confirm('Run idempotent RBAC schema & permission sync? No existing data will be deleted.');">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-sm <?= $rbacSynced ? 'btn-outline-secondary' : 'btn-primary fw-bold shadow-sm' ?>">
            <i class="bi bi-arrow-repeat me-1"></i>
            <?= $rbacSynced ? 'Re-Sync RBAC Schema' : 'Sync RBAC Database Now' ?>
        </button>
    </form>
</div>
<?php endif; ?>

<!-- KPI Stats Row -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card-custom border-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Total Tenants</div>
                        <h3 class="fw-bold mb-0 text-primary"><?= $totalCompanies ?></h3>
                    </div>
                    <div class="bg-primary-subtle text-primary p-3 rounded-circle">
                        <i class="bi bi-buildings fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card-custom border-success">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Active Companies</div>
                        <h3 class="fw-bold mb-0 text-success"><?= $activeCompanies ?></h3>
                    </div>
                    <div class="bg-success-subtle text-success p-3 rounded-circle">
                        <i class="bi bi-check-circle fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card-custom border-info">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Registered Users</div>
                        <h3 class="fw-bold mb-0 text-info"><?= $totalUsers ?></h3>
                    </div>
                    <div class="bg-info-subtle text-info p-3 rounded-circle">
                        <i class="bi bi-people fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card-custom border-warning">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">SaaS Revenue</div>
                        <h3 class="fw-bold mb-0 text-warning"><?= formatCurrency($totalRevenue) ?></h3>
                    </div>
                    <div class="bg-warning-subtle text-warning p-3 rounded-circle">
                        <i class="bi bi-currency-rupee fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Onboarded Companies -->
<div class="card-custom">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-building me-1"></i> Recently Registered Companies</span>
        <a href="<?= url('/sakadmin/companies') ?>" class="btn btn-sm btn-outline-primary">View All Tenants</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Company Name</th>
                        <th>Owner</th>
                        <th>State</th>
                        <th>GST Mode</th>
                        <th>Plan Type</th>
                        <th class="text-center">Status</th>
                        <th>Created Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentCompanies as $c): ?>
                        <tr>
                            <td><strong><?= e($c['company_name']) ?></strong></td>
                            <td>
                                <div><?= e($c['owner_name']) ?></div>
                                <div class="text-muted small"><?= e($c['owner_email']) ?></div>
                            </td>
                            <td><?= e($c['state']) ?></td>
                            <td>
                                <span class="badge bg-<?= $c['gst_enabled'] ? 'success' : 'secondary' ?>-subtle text-<?= $c['gst_enabled'] ? 'success' : 'secondary' ?>">
                                    <?= $c['gst_enabled'] ? 'GST Registered' : 'NON-GST' ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                $pName = $c['plan_name'] ?? 'Trial';
                                $isPaid = !empty($c['plan_slug']) && $c['plan_slug'] !== 'trial';
                                ?>
                                <span class="badge bg-<?= $isPaid ? 'primary' : 'secondary' ?>-subtle text-<?= $isPaid ? 'primary' : 'secondary' ?> text-uppercase"><?= e($pName) ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $c['status'] === 'active' ? 'success' : 'danger' ?>-subtle text-<?= $c['status'] === 'active' ? 'success' : 'danger' ?>">
                                    <?= ucfirst($c['status']) ?>
                                </span>
                            </td>
                            <td><?= formatDate($c['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
