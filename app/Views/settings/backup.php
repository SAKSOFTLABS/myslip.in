<?php
$editionLabel = !empty($isOfflineEdition) ? 'Myslip Offline Edition' : 'MYSLIP Cloud Edition';
$targetEditionLabel = !empty($isOfflineEdition) ? 'MYSLIP Cloud Edition' : 'Myslip Offline Edition';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><i class="bi bi-database-check text-primary me-2"></i> Backup &amp; Restore (Cloud &harr; Offline)</h4>
        <p class="text-muted small mb-0">Create a portable company backup in <strong><?= e($editionLabel) ?></strong> and restore it seamlessly into <strong><?= e($targetEditionLabel) ?></strong> or on the same installation.</p>
    </div>
    <span class="badge bg-primary-subtle text-primary border px-3 py-2">
        <i class="bi bi-arrow-left-right me-1"></i> Cloud &harr; Offline Compatible (.json)
    </span>
</div>

<div class="row g-4 mb-4">
    <!-- Download Backup Column -->
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header bg-primary-subtle">
                <span class="fw-bold text-primary"><i class="bi bi-cloud-arrow-down-fill me-2"></i> Download Portable Company Backup</span>
            </div>
            <div class="card-body d-flex flex-column">
                <p class="text-muted small mb-3">
                    Exports a complete, SHA-256 verified portable <code>.json</code> snapshot of your current company that can be imported directly into <strong>Cloud</strong> or <strong>Offline</strong> without ID conflicts.
                </p>

                <div class="p-3 bg-light rounded-3 border mb-4 small">
                    <div class="fw-bold text-dark mb-2"><i class="bi bi-check2-all text-success me-1"></i> Included in Every Backup:</div>
                    <div class="row g-1 text-muted">
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Company Profile &amp; Logo</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Global &amp; Invoice Settings</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Items, Groups, Units &amp; Barcodes</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Customers, Vendors &amp; Accounts</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Sales, Purchases &amp; Returns</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Receipts, Payments &amp; Journals</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Ledgers, Stock &amp; All Reports</div>
                        <div class="col-6"><i class="bi bi-dot text-primary"></i> Opening Stock, Designs &amp; Pre-Orders</div>
                    </div>
                </div>

                <div class="mt-auto">
                    <a href="<?= url('/settings/backup/download') ?>" class="btn btn-primary fw-bold w-100 py-2">
                        <i class="bi bi-download me-1"></i> Download Portable Company Backup (.json)
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Restore Backup Column -->
    <div class="col-lg-6">
        <div class="card-custom h-100">
            <div class="card-header bg-warning-subtle">
                <span class="fw-bold text-dark"><i class="bi bi-cloud-arrow-up-fill me-2 text-warning"></i> Restore / Import Company Backup</span>
            </div>
            <div class="card-body d-flex flex-column">
                <div class="alert alert-warning small mb-3">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>Caution:</strong> Restoring replaces all Masters, Transactions, Ledger/Report data, and Global Settings of the currently active company with the uploaded backup. Your login account, permissions, and Offline license remain untouched. An automatic safety backup is saved before restoring.
                </div>

                <form action="<?= url('/settings/backup/restore') ?>" method="POST" enctype="multipart/form-data" class="mt-auto" id="backupRestoreForm">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Select Backup File (from Cloud or Offline — <code>.json</code>)</label>
                        <input type="file" name="backup_file" class="form-control" accept=".json,application/json,.enc" required>
                        <div class="form-text">Supports Portable v3 (<code>.json</code>), Legacy Cloud (<code>.json</code>), and local Offline encrypted backups.</div>
                    </div>
                    <button type="submit" id="btnSubmitRestore" class="btn btn-danger fw-bold w-100 py-2" onclick="return confirm('Restore this backup into the current company? All existing masters, transactions, and settings for this company will be replaced.');">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Upload &amp; Restore Company Database
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($recentBackups)): ?>
<div class="card-custom">
    <div class="card-header fw-bold"><i class="bi bi-clock-history text-primary me-2"></i> Recent Backups for This Company</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Backup File</th>
                        <th>Format Version</th>
                        <th class="text-end">Size</th>
                        <th>Created At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentBackups as $bk): ?>
                        <tr>
                            <td class="font-monospace fw-semibold"><?= e($bk['file_name']) ?></td>
                            <td><span class="badge bg-light text-dark border">v<?= e($bk['version'] ?? '1.0.0') ?></span></td>
                            <td class="text-end"><?= number_format(((float)($bk['file_size'] ?? 0)) / 1024, 1) ?> KB</td>
                            <td class="text-muted"><?= e(date('d-m-Y H:i', strtotime((string)$bk['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function() {
    const form = document.getElementById('backupRestoreForm');
    const btn = document.getElementById('btnSubmitRestore');
    if (form && btn) {
        form.addEventListener('submit', function() {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Restoring company data... please wait';
        });
    }
})();
</script>
