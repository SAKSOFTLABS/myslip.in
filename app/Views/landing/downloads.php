<?php
$fmtBytes = static function (int $bytes): string {
    if ($bytes <= 0) return '';
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
};

$waNum = preg_replace('/[^0-9]/', '', (string)($supportWhatsapp ?? ''));
$waOfflineReqMsg = "Hello MYSLIP Team,\nPlease share the Myslip - Electron Offline Windows Installer (.exe) download link for my PC.";
$waOfflineReqUrl = $waNum !== '' ? ('https://wa.me/' . $waNum . '?text=' . rawurlencode($waOfflineReqMsg)) : url('/register');
?>

<!-- ==================== DOWNLOAD CENTER HERO ==================== -->
<section class="landing-hero text-center" style="padding: 56px 0 64px;">
    <div class="container">
        <div class="badge bg-info-subtle text-info fw-bold mb-3 px-3 py-2 rounded-pill">
            <i class="bi bi-windows me-1"></i> Official Windows Installers
        </div>
        <h1 class="text-white mb-3">Download MYSLIP for Windows</h1>
        <p class="hero-lead mx-auto mb-0" style="max-width: 680px;">
            Choose the installer that matches your setup: <strong>Cloud Installer</strong> for anywhere online access or <strong>Offline Installer</strong> for 100% internet-free Standalone &amp; LAN billing.
        </p>
    </div>
</section>

<!-- ==================== TWO INSTALLERS: CLOUD & OFFLINE ==================== -->
<section class="py-5 bg-light">
    <div class="container py-3">
        <div class="row g-4 justify-content-center align-items-stretch">

            <!-- INSTALLER 1: CLOUD INSTALLER -->
            <div class="col-lg-5 col-md-6 d-flex align-items-stretch">
                <div class="card border-0 shadow-sm rounded-4 w-100 overflow-hidden d-flex flex-column">
                    <div class="p-4 text-white" style="background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <span class="badge bg-white text-primary fw-bold mb-2">
                                    <i class="bi bi-cloud-check-fill me-1"></i> Cloud Installer
                                </span>
                                <h3 class="fw-bold mb-1">MYSLIP Cloud App</h3>
                                <p class="small mb-0 opacity-75">Lightweight Windows desktop app connected to your live MYSLIP Cloud account.</p>
                            </div>
                            <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.15);">
                                <i class="bi bi-cloud-arrow-down-fill fs-2 text-white"></i>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-4 d-flex flex-column flex-grow-1">
                        <div class="row g-2 small mb-4">
                            <div class="col-6">
                                <div class="p-2 px-3 bg-light border rounded-3">
                                    <div class="text-muted" style="font-size: 0.74rem;">Package</div>
                                    <div class="fw-bold text-dark text-truncate"><?= e($cloudExe['filename']) ?></div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 px-3 bg-light border rounded-3">
                                    <div class="text-muted" style="font-size: 0.74rem;">File Size</div>
                                    <div class="fw-bold text-primary">
                                        <?= $cloudExe['size_bytes'] > 0 ? e($fmtBytes($cloudExe['size_bytes'])) : '~0.4 MB' ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <ul class="list-unstyled small text-muted mb-4 flex-grow-1">
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>Anywhere Cloud Sync:</strong> Live access to your cloud data from shop PC, laptop, or mobile.</span></li>
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>Zero Browser Clutter:</strong> Dedicated Windows app with Desktop &amp; Start Menu shortcuts.</span></li>
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>Ultra Lightweight:</strong> Fast install on Windows 11, 10, 8 &amp; 7 with automatic cloud updates.</span></li>
                            <li class="mb-0 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>30-Day Free Trial:</strong> <a href="<?= url('/register') ?>" class="text-primary fw-semibold text-decoration-none">Create your cloud account</a> in 2 minutes.</span></li>
                        </ul>

                        <div class="d-grid gap-2 mt-auto">
                            <?php if (!empty($cloudExe['available'])): ?>
                                <a href="<?= url('/download/cloud') ?>" class="btn btn-primary btn-lg fw-bold shadow-sm">
                                    <i class="bi bi-download me-2"></i> Download Cloud Installer (.exe)
                                </a>
                            <?php else: ?>
                                <button type="button" class="btn btn-secondary btn-lg fw-bold" disabled>
                                    <i class="bi bi-exclamation-circle me-1"></i> Installer Unavailable
                                </button>
                            <?php endif; ?>
                            <div class="text-center small text-muted mt-1">
                                Internet Required &bull; <a href="<?= url('/#cloud-edition') ?>" class="text-decoration-none fw-semibold">View Cloud Plans &rarr;</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- INSTALLER 2: OFFLINE INSTALLER -->
            <div class="col-lg-5 col-md-6 d-flex align-items-stretch">
                <div class="card border-0 shadow rounded-4 w-100 overflow-hidden d-flex flex-column" style="border: 2px solid #f59e0b !important;">
                    <div class="p-4 text-white" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <span class="badge bg-warning text-dark fw-bold mb-2">
                                    <i class="bi bi-wifi-off me-1"></i> Offline Installer
                                </span>
                                <h3 class="fw-bold mb-1">Myslip - Electron Offline</h3>
                                <p class="small mb-0" style="color: #cbd5e1;">100% offline Windows software for Standalone &amp; Multi-PC LAN Server&ndash;Client shops.</p>
                            </div>
                            <div class="p-3 rounded-3" style="background: rgba(245, 158, 11, 0.16);">
                                <i class="bi bi-pc-display-horizontal fs-2 text-warning"></i>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-4 d-flex flex-column flex-grow-1">
                        <div class="row g-2 small mb-4">
                            <div class="col-6">
                                <div class="p-2 px-3 bg-light border rounded-3">
                                    <div class="text-muted" style="font-size: 0.74rem;">Package</div>
                                    <div class="fw-bold text-dark text-truncate" title="<?= e($offlineExe['filename']) ?>"><?= e($offlineExe['filename']) ?></div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 px-3 bg-light border rounded-3">
                                    <div class="text-muted" style="font-size: 0.74rem;">Edition Pricing</div>
                                    <div class="fw-bold text-success">&#8377;6,999 <span class="fw-normal text-muted">/ +&#8377;1,500 Client</span></div>
                                </div>
                            </div>
                        </div>

                        <ul class="list-unstyled small text-muted mb-4 flex-grow-1">
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>All-In-One Setup:</strong> Select <strong>Standalone</strong>, <strong>LAN Server</strong>, or <strong>LAN Client</strong> inside the installer wizard.</span></li>
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>100% Offline Ready:</strong> Bundled MariaDB &amp; Apache with AES-256-GCM automatic local backups.</span></li>
                            <li class="mb-2 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>15-Day Built-In Trial:</strong> Activate offline anytime with your 26-character hardware-bound key.</span></li>
                            <li class="mb-0 d-flex gap-2"><i class="bi bi-check-circle-fill text-success mt-1"></i><span><strong>Built-In In-Place Updater:</strong> Get future updates directly inside the app via <em>Updates &rarr; Check for Updates</em>.</span></li>
                        </ul>

                        <div class="d-grid gap-2 mt-auto">
                            <?php if (!empty($offlineExe['available'])): ?>
                                <a href="<?= url('/download/offline') ?>" class="btn btn-warning btn-lg fw-bold text-dark shadow-sm">
                                    <i class="bi bi-download me-2"></i> Download Offline Installer (.exe)
                                    <?php if ($offlineExe['size_bytes'] > 0): ?>
                                        <span class="badge bg-dark text-warning ms-1"><?= e($fmtBytes($offlineExe['size_bytes'])) ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php else: ?>
                                <a href="<?= e($waOfflineReqUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-warning btn-lg fw-bold text-dark shadow-sm">
                                    <i class="bi bi-whatsapp me-2"></i> Get Offline Installer (.exe)
                                </a>
                            <?php endif; ?>
                            <div class="text-center small text-muted mt-1">
                                Windows 11 / 10 (64-bit) &bull; <a href="<?= url('/#offline-edition') ?>" class="text-decoration-none fw-semibold">View Offline Pricing &rarr;</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Compact System Requirements Bar -->
        <div class="row justify-content-center mt-4">
            <div class="col-lg-10">
                <div class="p-3 px-4 rounded-4 border bg-white shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-3 small text-muted">
                    <div><strong class="text-dark"><i class="bi bi-cpu me-1 text-primary"></i> System Requirements:</strong> Windows 10 / 11 (64-bit) &bull; 4 GB+ RAM</div>
                    <div><strong class="text-dark"><i class="bi bi-printer me-1 text-success"></i> Supported Devices:</strong> A4/A5 Printers, 80mm Thermal POS &amp; USB Barcode Scanners</div>
                </div>
            </div>
        </div>
    </div>
</section>
