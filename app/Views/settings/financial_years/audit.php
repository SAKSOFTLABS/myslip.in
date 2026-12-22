<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-shield-check text-primary me-2"></i>Financial Year Audit &amp; Closing History</h4>
        <p class="text-muted small mb-0">Immutable, SHA-256 checksummed log of all Financial Year creations, rollovers, reconciliations, closings, and authorized reopens.</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <form method="GET" action="<?= url('/settings/financial-years/audit') ?>" class="d-inline-flex gap-2">
            <select name="fy_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">All Financial Years</option>
                <?php foreach ($financialYears as $fy): ?>
                    <option value="<?= (int)$fy['id'] ?>" <?= ((int)$filterFyId === (int)$fy['id']) ? 'selected' : '' ?>>FY <?= e($fy['fy_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <a href="<?= url('/settings/financial-years') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Timestamp</th>
                    <th>Financial Year</th>
                    <th>Event Type</th>
                    <th>Actor</th>
                    <th>Reason &amp; Details</th>
                    <th>SHA-256 Integrity</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($events)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No Financial Year audit events recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($events as $ev): ?>
                <tr>
                    <td class="small text-nowrap"><?= date('d-m-Y h:i:s A', strtotime($ev['created_at'])) ?></td>
                    <td class="fw-semibold small">FY <?= e($ev['fy_name'] ?? '-') ?></td>
                    <td><span class="badge bg-dark-subtle text-dark border"><?= e($ev['event_type']) ?></span></td>
                    <td class="small"><?= e($ev['actor_name'] ?? 'System') ?></td>
                    <td class="small">
                        <div><?= e($ev['reason'] ?? '-') ?></div>
                        <?php if (!empty($ev['after_state_json'])): ?>
                            <div class="text-muted mt-1" style="font-size:0.72rem; word-break:break-word;">
                                <code><?= e(mb_substr((string)$ev['after_state_json'], 0, 220)) ?></code>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted">
                        <code title="<?= e($ev['checksum_sha256']) ?>"><?= e(substr((string)$ev['checksum_sha256'], 0, 14)) ?>&hellip;</code>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
