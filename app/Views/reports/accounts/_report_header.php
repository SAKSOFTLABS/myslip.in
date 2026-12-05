<?php
/**
 * Shared Accounts Report Header, Styles, Print/PDF Engine & Helpers
 *
 * Expected variables:
 *   $company (array)
 *   $reportTitle (string)
 *   $reportIcon (string)
 *   $reportPeriod (string)
 *   $reportBasePath (string)
 *   $pdfOrientation (string, optional: 'portrait' | 'landscape', default 'portrait')
 *   $pdfFilename (string, optional)
 *   $disableExports (bool, optional)
 */

$company = $company ?? [];
$companyName = $company['company_name'] ?? \App\Core\Session::get('company_name', 'MYSLIP');
$gstEnabled = !empty($company['gst_enabled']);
$gstin = trim((string)($company['gstin'] ?? ''));
$logoFile = trim((string)($company['logo'] ?? ''));
$logoUrl = '';
if ($logoFile !== '') {
    $publicDir = dirname(__DIR__, 4) . '/public';
    $logoRel = ltrim(str_replace('\\', '/', $logoFile), '/');
    if (file_exists($publicDir . '/' . $logoRel)) {
        $logoUrl = url('/' . $logoRel);
    } elseif (file_exists($publicDir . '/uploads/logos/' . basename($logoRel))) {
        $logoUrl = url('/uploads/logos/' . basename($logoRel));
    } elseif (file_exists($publicDir . '/uploads/' . $logoRel)) {
        $logoUrl = url('/uploads/' . $logoRel);
    }
}
$pdfOrientation = $pdfOrientation ?? 'portrait';
$pdfFilename = $pdfFilename ?? (strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $reportTitle ?? 'report')) . '_' . date('Ymd') . '.pdf');
$disableExports = !empty($disableExports);

if (!function_exists('acctBuildUrl')) {
    function acctBuildUrl(string $basePath, array $overrides = []): string
    {
        $query = $_GET;
        unset($query['export']);
        foreach ($overrides as $k => $v) {
            if ($v === null) {
                unset($query[$k]);
            } else {
                $query[$k] = $v;
            }
        }
        $qs = http_build_query($query);
        return url($basePath . ($qs !== '' ? ('?' . $qs) : ''));
    }
}

if (!function_exists('acctFmtBalHtml')) {
    function acctFmtBalHtml(float $signedAmount): string
    {
        if (abs($signedAmount) < 0.005) {
            return '<span class="text-muted">₹ 0.00</span>';
        }
        $isDr = $signedAmount >= 0;
        $badge = $isDr
            ? '<span class="badge bg-primary-subtle text-primary ms-1" style="font-size:10px;">Dr</span>'
            : '<span class="badge bg-danger-subtle text-danger ms-1" style="font-size:10px;">Cr</span>';
        return '<span class="fw-semibold">' . formatCurrency(abs($signedAmount)) . '</span>' . $badge;
    }
}

if (!function_exists('acctVoucherBadgeClass')) {
    function acctVoucherBadgeClass(string $voucherType): string
    {
        return match ($voucherType) {
            'sale' => 'bg-success-subtle text-success border border-success-subtle',
            'purchase' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'receipt' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
            'payment' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'sales_return', 'purchase_return' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'journal' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            default => 'bg-light text-dark border'
        };
    }
}

if (!function_exists('acctRenderPagination')) {
    function acctRenderPagination(string $basePath, int $page, int $totalPages, int $totalRows, int $perPage): void
    {
        if ($totalRows <= 0) {
            return;
        }
        $startItem = (($page - 1) * $perPage) + 1;
        $endItem = min($totalRows, $page * $perPage);
        ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-top bg-light no-print">
            <div class="small text-muted">
                Showing <strong><?= $startItem ?></strong>–<strong><?= $endItem ?></strong> of <strong><?= $totalRows ?></strong> entries
            </div>
            <?php if ($totalPages > 1): ?>
            <nav aria-label="Report pagination">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $page > 1 ? e(acctBuildUrl($basePath, ['page' => $page - 1])) : '#' ?>">Prev</a>
                    </li>
                    <?php
                    $winStart = max(1, $page - 2);
                    $winEnd = min($totalPages, $page + 2);
                    if ($winStart > 1): ?>
                        <li class="page-item"><a class="page-link" href="<?= e(acctBuildUrl($basePath, ['page' => 1])) ?>">1</a></li>
                        <?php if ($winStart > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                    <?php endif;
                    for ($p = $winStart; $p <= $winEnd; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(acctBuildUrl($basePath, ['page' => $p])) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor;
                    if ($winEnd < $totalPages): ?>
                        <?php if ($winEnd < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                        <li class="page-item"><a class="page-link" href="<?= e(acctBuildUrl($basePath, ['page' => $totalPages])) ?>"><?= $totalPages ?></a></li>
                    <?php endif; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $page < $totalPages ? e(acctBuildUrl($basePath, ['page' => $page + 1])) : '#' ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
        <?php
    }
}
?>

<style>
.acct-report-wrap {
    font-size: 0.875rem;
}
.acct-header-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px 20px;
    margin-bottom: 16px;
}
.acct-company-logo {
    max-height: 44px;
    max-width: 110px;
    object-fit: contain;
    border-radius: 6px;
}
.acct-kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    height: 100%;
    transition: box-shadow 0.15s ease;
}
.acct-kpi-card:hover {
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
}
.acct-kpi-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 4px;
}
.acct-kpi-value {
    font-size: 1.2rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.25;
}
.acct-filter-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px 16px;
    margin-bottom: 16px;
}
.acct-table-scroll {
    max-height: 68vh;
    overflow: auto;
}
.acct-report-table {
    margin-bottom: 0;
    font-size: 0.84rem;
}
.acct-report-table thead th {
    position: sticky;
    top: 0;
    z-index: 4;
    background: #f8fafc;
    color: #334155;
    font-weight: 700;
    font-size: 0.76rem;
    text-transform: uppercase;
    letter-spacing: 0.35px;
    border-bottom: 2px solid #cbd5e1;
    white-space: nowrap;
    padding: 10px 12px;
}
.acct-report-table tbody td {
    padding: 8px 12px;
    vertical-align: middle;
    border-color: #eef2f6;
}
.acct-report-table tfoot td,
.acct-report-table tfoot th {
    background: #f1f5f9;
    font-weight: 700;
    border-top: 2px solid #94a3b8;
    padding: 10px 12px;
}
.acct-num {
    text-align: right !important;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.acct-clickable-row {
    cursor: pointer;
    transition: background-color 0.12s ease;
}
.acct-clickable-row:hover {
    background-color: #f0f7ff !important;
}
.acct-group-header {
    background: #f8fafc !important;
    cursor: pointer;
    user-select: none;
}
.acct-group-header:hover {
    background: #eef4fb !important;
}
.acct-group-chevron {
    display: inline-block;
    transition: transform 0.18s ease;
}
.acct-group-header.collapsed .acct-group-chevron {
    transform: rotate(-90deg);
}
.acct-account-link {
    color: #0f172a;
    text-decoration: none;
    font-weight: 500;
}
.acct-account-link:hover {
    color: #0d6efd;
    text-decoration: underline;
}
.acct-print-only-header {
    display: none;
}

@media print {
    .app-sidebar,
    .app-navbar,
    .app-footer,
    .no-print,
    .sidebar-backdrop,
    #preloader {
        display: none !important;
    }
    .app-main,
    .content-body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .acct-table-scroll {
        max-height: none !important;
        overflow: visible !important;
    }
    .acct-header-card,
    .card-custom,
    .acct-kpi-card {
        border: 1px solid #cbd5e1 !important;
        box-shadow: none !important;
    }
    .acct-report-table thead th {
        position: static !important;
        background: #f1f5f9 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    a {
        color: #0f172a !important;
        text-decoration: none !important;
    }
}
</style>

<div class="acct-report-wrap" id="printableReportArea">
    <!-- Report Header -->
    <div class="acct-header-card">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div class="d-flex align-items-center gap-3">
                <?php if ($logoUrl !== ''): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="acct-company-logo border p-1">
                <?php endif; ?>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="fw-bold text-dark fs-6"><?= e($companyName) ?></span>
                        <?php if ($gstEnabled && $gstin !== ''): ?>
                            <span class="badge bg-light text-dark border small">GSTIN: <?= e($gstin) ?></span>
                        <?php endif; ?>
                    </div>
                    <h4 class="fw-bold mb-1 text-primary d-flex align-items-center gap-2">
                        <i class="bi <?= e($reportIcon ?? 'bi-journal-text') ?>"></i>
                        <span><?= e($reportTitle ?? 'Accounting Report') ?></span>
                    </h4>
                    <div class="small text-muted d-flex flex-wrap gap-3">
                        <span><i class="bi bi-calendar3 me-1"></i><strong>Period:</strong> <?= e($reportPeriod ?? '') ?></span>
                        <span><i class="bi bi-clock me-1"></i><strong>Generated:</strong> <?= date('d-m-Y h:i A') ?></span>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex flex-wrap align-items-center gap-2 no-print">
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i> Print
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" id="btnDownloadAcctPdf"
                        onclick="downloadAccountingReportPdf('<?= e($pdfFilename) ?>', '<?= e($pdfOrientation) ?>')">
                    <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                </button>
                <?php if (!$disableExports): ?>
                    <a href="<?= e(acctBuildUrl($reportBasePath, ['export' => 'excel'])) ?>" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-file-earmark-excel me-1"></i> Excel
                    </a>
                    <a href="<?= e(acctBuildUrl($reportBasePath, ['export' => 'csv'])) ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-filetype-csv me-1"></i> CSV
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

<script>
if (typeof window.acctSetDateInput !== 'function') {
    window.acctSetDateInput = function(elId, isoDate) {
        const el = document.getElementById(elId);
        if (!el || !isoDate) return;
        if (el._flatpickr) {
            el._flatpickr.setDate(isoDate, true, 'Y-m-d');
        } else {
            el.value = isoDate;
        }
    };
}
if (typeof window.downloadAccountingReportPdf !== 'function') {
    window.downloadAccountingReportPdf = function(filename, orientation) {
        const btn = document.getElementById('btnDownloadAcctPdf');
        const target = document.getElementById('printableReportArea');
        if (!target) return;

        const runExport = function() {
            const hiddenEls = target.querySelectorAll('.no-print');
            hiddenEls.forEach(el => { el.dataset.prevDisplay = el.style.display; el.style.display = 'none'; });
            const scrollEls = target.querySelectorAll('.acct-table-scroll');
            scrollEls.forEach(el => { el.dataset.prevMaxH = el.style.maxHeight; el.style.maxHeight = 'none'; el.style.overflow = 'visible'; });

            const opt = {
                margin: [8, 8, 8, 8],
                filename: filename || 'accounting_report.pdf',
                image: { type: 'jpeg', quality: 0.96 },
                html2canvas: { scale: 2, useCORS: true, logging: false },
                jsPDF: { unit: 'mm', format: 'a4', orientation: orientation || 'portrait' },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
            };

            window.html2pdf().set(opt).from(target).save().then(function() {
                hiddenEls.forEach(el => { el.style.display = el.dataset.prevDisplay || ''; });
                scrollEls.forEach(el => { el.style.maxHeight = el.dataset.prevMaxH || ''; el.style.overflow = ''; });
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-file-earmark-pdf me-1"></i> PDF'; }
            }).catch(function() {
                hiddenEls.forEach(el => { el.style.display = el.dataset.prevDisplay || ''; });
                scrollEls.forEach(el => { el.style.maxHeight = el.dataset.prevMaxH || ''; el.style.overflow = ''; });
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-file-earmark-pdf me-1"></i> PDF'; }
                window.print();
            });
        };

        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> PDF...';
        }

        if (typeof window.html2pdf === 'function') {
            runExport();
            return;
        }
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
        script.onload = runExport;
        script.onerror = function() {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-file-earmark-pdf me-1"></i> PDF'; }
            window.print();
        };
        document.head.appendChild(script);
    };
}
</script>
