<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-clock-history text-primary me-2"></i>Security, Sessions &amp; Activity History</h4>
        <p class="text-muted small mb-0">
            Account: <strong><?= e($member['full_name']) ?></strong> (<?= e($member['email']) ?>)
            <?php if (!empty($member['last_login_at'])): ?>
                · Last Login: <strong><?= formatDateTime($member['last_login_at'], 'd M Y, h:i A') ?> IST</strong>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if (can_any(['users.revoke_sessions', 'users.manage'])): ?>
        <form action="<?= url('/settings/users/revoke-all-sessions/' . $member['user_id']) ?>" method="POST"
              onsubmit="return confirm('Force sign-out all active sessions for <?= e($member['full_name']) ?>?');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-box-arrow-right me-1"></i> Revoke All Active Sessions
            </button>
        </form>
        <?php endif; ?>
        <a href="<?= url('/settings/users') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Users
        </a>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#tabSessions" type="button">
            <i class="bi bi-laptop me-1"></i> Active &amp; Recent Sessions (<?= count($sessions) ?>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabLoginHistory" type="button">
            <i class="bi bi-door-open me-1"></i> Login History (<?= count($loginHistory) ?>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabActivityLogs" type="button">
            <i class="bi bi-activity me-1"></i> Activity History (<?= count($activityLogs) ?>)
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- 1. Active & Recent Sessions -->
    <div class="tab-pane fade show active" id="tabSessions">
        <div class="card-custom">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Session Status</th>
                                <th>IP Address</th>
                                <th>Device / Browser</th>
                                <th>Logged In</th>
                                <th>Last Activity</th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sessions)): ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">No session records found for this user yet.</td></tr>
                            <?php else: foreach ($sessions as $s):
                                $isCurrent = ($s['session_id'] === $currentSessionId);
                                $isRevoked = !empty($s['revoked_at']);
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <?php if ($isRevoked): ?>
                                        <span class="badge bg-secondary-subtle text-secondary">Revoked / Signed Out</span>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= date('d M, h:i A', strtotime($s['revoked_at'])) ?></div>
                                    <?php elseif ($isCurrent): ?>
                                        <span class="badge bg-primary">Current Session</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= e($s['ip_address'] ?: '-') ?></code></td>
                                <td class="text-truncate" style="max-width: 280px;" title="<?= e($s['user_agent'] ?: '') ?>">
                                    <?= e($s['user_agent'] ?: 'Unknown Browser') ?>
                                </td>
                                <td><?= formatDateTime($s['logged_in_at'], 'd M Y, h:i A') ?> <span class="text-muted">IST</span></td>
                                <td><?= formatDateTime($s['last_activity_at'], 'd M Y, h:i A') ?> <span class="text-muted">IST</span></td>
                                <td class="text-end pe-4">
                                    <?php if (!$isRevoked && !$isCurrent && can_any(['users.revoke_sessions', 'users.manage'])): ?>
                                    <form action="<?= url('/settings/users/revoke-session/' . $member['user_id']) ?>" method="POST" class="d-inline"
                                          onsubmit="return confirm('Revoke this active session?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="session_row_id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2">Revoke</button>
                                    </form>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Login History -->
    <div class="tab-pane fade" id="tabLoginHistory">
        <div class="card-custom">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Timestamp</th>
                                <th>Identifier Used</th>
                                <th>Result</th>
                                <th>Reason</th>
                                <th>IP Address</th>
                                <th class="pe-4">User Agent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($loginHistory)): ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">No login attempts recorded yet.</td></tr>
                            <?php else: foreach ($loginHistory as $lh): ?>
                            <tr>
                                <td class="ps-4 text-nowrap"><?= formatDateTime($lh['created_at'], 'd M Y, h:i:s A') ?> <span class="badge bg-light text-secondary border" style="font-size: 0.65rem;">IST</span></td>
                                <td><?= e($lh['login_identifier']) ?></td>
                                <td>
                                    <?php if ($lh['status'] === 'success'): ?>
                                        <span class="badge bg-success-subtle text-success">Success</span>
                                    <?php elseif ($lh['status'] === 'blocked'): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis">Blocked</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger">Failed</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted"><?= e($lh['failure_reason'] ?: '—') ?></td>
                                <td><code><?= e($lh['ip_address'] ?: '-') ?></code></td>
                                <td class="pe-4 text-truncate" style="max-width: 260px;" title="<?= e($lh['user_agent'] ?: '') ?>">
                                    <?= e($lh['user_agent'] ?: '-') ?>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Activity Audit History -->
    <div class="tab-pane fade" id="tabActivityLogs">
        <div class="card-custom">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Timestamp</th>
                                <th>Module</th>
                                <th>Action</th>
                                <th>Record ID</th>
                                <th>IP Address</th>
                                <th class="pe-4">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($activityLogs)): ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">No activity logs recorded for this user.</td></tr>
                            <?php else: foreach ($activityLogs as $al): ?>
                            <tr>
                                <td class="ps-4 text-nowrap"><?= formatDateTime($al['created_at'], 'd M Y, h:i:s A') ?> <span class="badge bg-light text-secondary border" style="font-size: 0.65rem;">IST</span></td>
                                <td><span class="badge bg-light text-dark border"><?= e($al['module'] ?: 'System') ?></span></td>
                                <td class="fw-semibold"><?= e($al['action']) ?></td>
                                <td><?= !empty($al['record_id']) ? '#' . (int)$al['record_id'] : '—' ?></td>
                                <td><code><?= e($al['ip_address'] ?: '-') ?></code></td>
                                <td class="pe-4 text-muted text-truncate" style="max-width: 300px;" title="<?= e($al['details_json'] ?: '') ?>">
                                    <?= e($al['details_json'] ?: '—') ?>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
