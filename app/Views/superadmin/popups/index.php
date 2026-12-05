<?php
$today = date('Y-m-d');
$activeCount = count(array_filter($popups, static fn(array $p): bool => (int)$p['is_active'] === 1));
$totalViews = array_sum(array_column($popups, 'total_views'));
$totalClicks = array_sum(array_column($popups, 'total_clicks'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-megaphone-fill me-2 text-primary"></i> Tenant Popups &amp; Announcements</h4>
        <p class="text-muted small mb-0">Create dynamic feature launches and announcements targeted to All, Selected, GST, or Non-GST tenants</p>
    </div>
    <a href="<?= url('/sakadmin/popups/create') ?>" class="btn btn-primary shadow-sm fw-semibold">
        <i class="bi bi-plus-lg me-1"></i> Create New Popup
    </a>
</div>

<!-- Summary KPIs -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="small text-muted fw-semibold text-uppercase">Total Popups</div>
                <div class="fs-4 fw-bold text-dark"><?= count($popups) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="small text-muted fw-semibold text-uppercase">Active Campaigns</div>
                <div class="fs-4 fw-bold text-success"><?= $activeCount ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="small text-muted fw-semibold text-uppercase">Total Impressions</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format($totalViews) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="small text-muted fw-semibold text-uppercase">CTA Clicks</div>
                <div class="fs-4 fw-bold text-info"><?= number_format($totalClicks) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Popups Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Popup Campaign</th>
                        <th>Target Audience</th>
                        <th>Schedule (From – To)</th>
                        <th>Display Rules</th>
                        <th class="text-center">Delay</th>
                        <th class="text-center">Analytics</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($popups)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-megaphone fs-2 d-block mb-2 opacity-50"></i>
                                No tenant popups created yet. Click <strong>"Create New Popup"</strong> to launch your first announcement.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($popups as $p):
                            $targetLabel = match ($p['target_type']) {
                                'all' => '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">All Tenants</span>',
                                'gst' => '<span class="badge bg-success-subtle text-success border border-success-subtle">GST Users Only</span>',
                                'non_gst' => '<span class="badge bg-secondary-subtle text-secondary border">Non-GST Users Only</span>',
                                'selected' => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Selected (' . (int)$p['target_company_count'] . ')</span>',
                                default => '<span class="badge bg-light text-dark">All</span>',
                            };
                            $scheduleState = 'Live Window';
                            $scheduleClass = 'text-success';
                            if (!empty($p['start_date']) && $today < $p['start_date']) {
                                $scheduleState = 'Scheduled';
                                $scheduleClass = 'text-info';
                            } elseif (!empty($p['end_date']) && $today > $p['end_date']) {
                                $scheduleState = 'Expired';
                                $scheduleClass = 'text-danger';
                            }
                        ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($p['name']) ?></div>
                                    <div class="small text-muted">
                                        <?= e(trim(($p['title_prefix'] ?? '') . ' ' . ($p['title_highlight'] ?? ''))) ?>
                                    </div>
                                </td>
                                <td><?= $targetLabel ?></td>
                                <td class="small">
                                    <div>
                                        <?= !empty($p['start_date']) ? formatDate($p['start_date']) : 'Anytime' ?>
                                        &rarr;
                                        <?= !empty($p['end_date']) ? formatDate($p['end_date']) : 'No Expiry' ?>
                                    </div>
                                    <div class="fw-semibold <?= $scheduleClass ?>" style="font-size: 11px;"><?= $scheduleState ?></div>
                                </td>
                                <td class="small">
                                    <div>
                                        <span class="badge bg-light text-dark border">
                                            <?= $p['display_frequency'] === 'one_time' ? 'One Time' : 'Every Refresh' ?>
                                        </span>
                                    </div>
                                    <div class="text-muted mt-1" style="font-size: 11px;">
                                        <?= $p['page_scope'] === 'all_pages'
                                            ? 'All Pages'
                                            : ('Selected Pages (' . count($p['selected_pages_list']) . ')') ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info-subtle text-info-emphasis"><?= (int)$p['delay_seconds'] ?>s</span>
                                </td>
                                <td class="text-center small">
                                    <span class="me-2" title="Views"><i class="bi bi-eye text-muted"></i> <?= (int)$p['total_views'] ?></span>
                                    <span class="me-2 text-primary" title="CTA Clicks"><i class="bi bi-cursor"></i> <?= (int)$p['total_clicks'] ?></span>
                                    <span class="text-muted" title="Dismissals"><i class="bi bi-x-circle"></i> <?= (int)$p['total_dismissals'] ?></span>
                                </td>
                                <td class="text-center">
                                    <form method="POST" action="<?= url('/sakadmin/popups/toggle/' . (int)$p['id']) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm <?= (int)$p['is_active'] === 1 ? 'btn-success' : 'btn-outline-secondary' ?> py-0 px-2" style="font-size: 12px;">
                                            <?= (int)$p['is_active'] === 1 ? 'Active' : 'Paused' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= url('/sakadmin/popups/edit/' . (int)$p['id']) ?>" class="btn btn-sm btn-outline-primary" title="Edit Popup">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST" action="<?= url('/sakadmin/popups/reset/' . (int)$p['id']) ?>" class="d-inline" onsubmit="return confirm('Reset view/dismissal history for this popup? One-time popups will show again.')">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-warning" title="Reset User Views">
                                            <i class="bi bi-arrow-counterclockwise"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="<?= url('/sakadmin/popups/delete/' . (int)$p['id']) ?>" class="d-inline" onsubmit="return confirm('Permanently delete this popup?')">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Popup">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
