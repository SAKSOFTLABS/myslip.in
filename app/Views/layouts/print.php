<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1024, user-scalable=yes">
    <title><?= isset($pageTitle) ? e($pageTitle) : 'Invoice Print' ?> — MYSLIP.IN</title>
    
    <!-- Favicon & Touch Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/favicon-32x32.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= url('/favicon-16x16.png') ?>?v=<?= time() ?>">
    <link rel="icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="shortcut icon" type="image/x-icon" href="<?= url('/favicon.ico') ?>?v=<?= time() ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= url('/apple-touch-icon.png') ?>?v=<?= time() ?>">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= asset('css/print.css') ?>?v=<?= time() ?>" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <style>
    @media print {
        /* Standard Page Setup: zero browser margins to allow true 100% paper fit */
        @page {
            size: <?= (!empty($format) && $format === 'thermal') ? 'auto' : ((!empty($format) && strtolower($format) === 'a5') ? 'A5 portrait' : 'A4 portrait') ?>;
            margin: 0;
        }

        html,
        body,
        body.print-preview-body {
            min-width: 0 !important;
            max-width: 100% !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #ffffff !important;
            color: #000000 !important;
            font-family: 'Segoe UI', Arial, sans-serif !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            overflow: visible !important;
        }

        /* Screen wrappers must have zero transform, zero margins, full printable dimensions */
        #invoiceScalerContainer,
        #invoiceBoxWrapper,
        .print-preview-wrapper,
        .invoice-scaler-container,
        .invoice-box-wrapper {
            position: static !important;
            top: auto !important;
            left: auto !important;
            padding: 0 !important;
            margin: 0 !important;
            background: transparent !important;
            display: block !important;
            min-width: 0 !important;
            max-width: 100% !important;
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            border: none !important;
            box-shadow: none !important;
            transform: none !important;
            -webkit-transform: none !important;
            transform-origin: 0 0 !important;
            overflow: visible !important;
        }

        /* 100% Paper Fit: full printable width & full printable height (295mm) matching screen preview & PDF */
        .invoice-a4-box,
        .invoice-classic-gst,
        .invoice-a4-fullheight,
        .invoice-creative-emerald,
        .invoice-executive-gold,
        .invoice-minimal,
        .invoice-modern-blue,
        .invoice-wholesale-grid,
        .print-container:not(.cid-paged-root):not(.cid-thermal) {
            width: 210mm !important;
            max-width: 210mm !important;
            min-width: 210mm !important;
            height: 295mm !important;
            min-height: 295mm !important;
            max-height: 297mm !important;
            margin: 0 auto !important;
            padding: 10mm 12mm !important;
            box-sizing: border-box !important;
            background: #ffffff !important;
            box-shadow: none !important;
            border: none !important;
            transform: none !important;
            -webkit-transform: none !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            page-break-after: avoid !important;
            page-break-inside: avoid !important;
            page-break-before: avoid !important;
        }

        /* Standard A5 Page Setup */
        .invoice-a5-box,
        .invoice-retail-a5,
        .format-a5 {
            width: 148mm !important;
            max-width: 148mm !important;
            min-width: 148mm !important;
            height: 208mm !important;
            min-height: 208mm !important;
            max-height: 210mm !important;
            margin: 0 auto !important;
            padding: 8mm 10mm !important;
            box-sizing: border-box !important;
            background: #ffffff !important;
            box-shadow: none !important;
            border: none !important;
            transform: none !important;
            -webkit-transform: none !important;
            page-break-after: avoid !important;
            page-break-inside: avoid !important;
        }

        /* 3-Inch Thermal Printer Setup (80mm) */
        .format-thermal,
        .invoice-thermal-box,
        .thermal-receipt-80mm {
            width: 78mm !important;
            max-width: 78mm !important;
            min-height: auto !important;
            height: auto !important;
            font-family: 'Courier New', Courier, monospace !important;
            font-size: 11px !important;
            line-height: 1.25 !important;
            margin: 0 auto !important;
            padding: 2mm !important;
            page-break-after: avoid !important;
            page-break-inside: avoid !important;
        }

        .thermal-receipt-58mm {
            width: 56mm !important;
            max-width: 56mm !important;
            font-size: 10px !important;
            margin: 0 auto !important;
            padding: 1mm !important;
        }

        .classic-table-wrapper,
        .a4-table-wrapper {
            flex-grow: 1 !important;
            display: flex !important;
            flex-direction: column !important;
            min-height: 120mm !important;
        }

        .classic-gst-table,
        .a4-items-table {
            height: 100% !important;
            flex-grow: 1 !important;
            width: 100% !important;
        }

        .classic-gst-table tbody tr.spacer-row td,
        .a4-items-table tbody tr.spacer-row td {
            height: 100% !important;
            border-top: none !important;
            border-bottom: 1.5px solid #000000 !important;
            border-left: 1px solid #000000 !important;
            border-right: 1px solid #000000 !important;
            padding: 0 !important;
        }

        .classic-bottom-section,
        .a4-bottom-section {
            flex-shrink: 0 !important;
            margin-top: auto !important;
            page-break-inside: avoid !important;
        }
    }
    </style>
</head>
<body class="print-preview-body">

<div class="no-print bg-dark text-white p-3 d-flex justify-content-between align-items-center gap-2 border-bottom border-secondary" style="width: 100%; min-width: 1024px; box-sizing: border-box;">
    <div class="d-flex align-items-center gap-2">
        <?php
        $toolbarDocLabel = $documentLabel ?? 'Invoice';
        $toolbarBackUrl = $backUrl ?? url('/sales');
        $toolbarBackLabel = $backLabel ?? 'Back to Invoices';
        ?>
        <?php if (!empty($isPublicView)): ?>
            <span class="fw-bold fs-6 text-white d-inline-flex align-items-center">
                <i class="bi bi-receipt-cutoff text-warning me-2"></i> <?= e($company['company_name'] ?? 'MYSLIP') ?> — <?= e($toolbarDocLabel) ?> #<?= e($sale['invoice_number'] ?? '') ?>
            </span>
        <?php else: ?>
            <a href="<?= e($toolbarBackUrl) ?>" class="btn btn-sm btn-outline-light me-1">
                <i class="bi bi-arrow-left me-1"></i> <?= e($toolbarBackLabel) ?>
            </a>
            <span class="fw-semibold text-light small">
                <?= e($toolbarDocLabel) ?> #<?= e($sale['invoice_number'] ?? '') ?>
            </span>
            <?php if (!empty($justCreatedBanner)): ?>
                <span class="badge bg-success ms-2"><i class="bi bi-check-circle me-1"></i><?= e($justCreatedBanner) ?></span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-sm btn-light fw-semibold" onclick="prepareAndPrint()">
            <i class="bi bi-printer me-1"></i> <?= !empty($isPublicView) ? 'Print / PDF' : 'Print Invoice (Ctrl + P)' ?>
        </button>
        <button type="button" id="btnDownloadInvoice" class="btn btn-sm btn-primary fw-semibold" onclick="downloadInvoicePDF()" title="Directly download invoice as PDF">
            <i class="bi bi-download me-1"></i> Download Invoice
        </button>
        <?php if (empty($isPublicView)): ?>
            <div class="btn-group">
                <button type="button" class="btn btn-sm btn-success fw-semibold" onclick="shareWhatsApp()" title="Share bill on WhatsApp">
                    <i class="bi bi-whatsapp me-1"></i> Share WhatsApp
                </button>
                <button type="button" class="btn btn-sm btn-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" title="WhatsApp Options">
                    <span class="visually-hidden">Toggle Dropdown</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="shareWhatsApp(false)">
                            <i class="bi bi-person-check text-success me-2"></i>Send to Customer <?php if (!empty($customerMobile)): ?>(<span class="fw-semibold"><?= e($customerMobile) ?></span>)<?php else: ?><span class="text-muted small">(No number)</span><?php endif; ?>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="openWhatsAppModal()">
                            <i class="bi bi-pencil-square text-primary me-2"></i>Enter Custom Number...
                        </a>
                    </li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="print-preview-wrapper">
    <div id="invoiceScalerContainer" class="invoice-scaler-container">
        <div id="invoiceBoxWrapper" class="invoice-box-wrapper">
            <?= $content ?>
        </div>
    </div>
</div>

<?php if (empty($isPublicView)): ?>
<!-- WhatsApp Recipient Number Modal -->
<div class="modal fade no-print" id="whatsappShareModal" tabindex="-1" aria-labelledby="whatsappShareModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0 rounded-3">
            <div class="modal-header bg-success text-white py-2 px-3">
                <h6 class="modal-title fw-bold" id="whatsappShareModalLabel">
                    <i class="bi bi-whatsapp me-1"></i> Share Bill via WhatsApp
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="text-muted small mb-2">
                    <?php if (empty($customerMobile)): ?>
                        <div class="alert alert-warning py-1 px-2 small mb-2">
                            <i class="bi bi-exclamation-triangle me-1"></i> Customer <strong><?= e($sale['customer_name'] ?? 'Customer') ?></strong> has no phone number recorded.
                        </div>
                    <?php endif; ?>
                    Please enter the recipient's WhatsApp mobile number to share Invoice <strong><?= e($sale['invoice_number'] ?? '') ?></strong>:
                </div>
                
                <div class="mb-3">
                    <label for="whatsapp_mobile_input" class="form-label fw-bold small text-dark mb-1">
                        WhatsApp Mobile Number <span class="text-danger">*</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted fw-bold small">+91</span>
                        <input type="tel" 
                               id="whatsapp_mobile_input" 
                               class="form-control" 
                               placeholder="10-digit mobile number (e.g. 9876543210)" 
                               maxlength="15" 
                               autocomplete="off">
                    </div>
                    <div class="form-text text-muted" style="font-size: 11px;">
                        Enter 10-digit mobile number. Country code +91 will be applied automatically.
                    </div>
                    <div id="whatsapp_modal_error" class="alert alert-danger py-1 px-2 small mt-2 d-none" role="alert"></div>
                </div>

                <div class="bg-light p-2 rounded border small">
                    <div class="fw-semibold text-dark mb-1" style="font-size: 11px;"><i class="bi bi-receipt text-success me-1"></i> Bill Summary:</div>
                    <div class="text-muted" style="font-size: 11px; line-height: 1.4;">
                        <div><strong>Invoice:</strong> <?= e($sale['invoice_number'] ?? '') ?> (<?= formatDate($sale['invoice_date'] ?? date('Y-m-d')) ?>)</div>
                        <div><strong>Customer:</strong> <?= e($sale['customer_name'] ?? 'Customer') ?></div>
                        <div><strong>Grand Total:</strong> <?= formatCurrency($sale['grand_total'] ?? 0) ?></div>
                        <?php if ((float)($sale['balance_amount'] ?? 0) > 0): ?>
                            <div><strong>Balance Due:</strong> <?= formatCurrency($sale['balance_amount']) ?></div>
                        <?php else: ?>
                            <div><strong>Payment Status:</strong> <span class="text-success fw-bold">Fully Paid</span></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-top-0 py-2 px-3">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm px-3 fw-bold" onclick="confirmWhatsAppShare()">
                    <i class="bi bi-whatsapp me-1"></i> Send on WhatsApp
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const customerDataPhone = <?= json_encode($customerMobile ?? '') ?>;

function cleanDigits(phone) {
    if (!phone) return '';
    return phone.toString().replace(/\D/g, '');
}

function formatWhatsAppNumber(phone) {
    let digits = cleanDigits(phone);
    if (!digits) return '';

    // If 10 digits (India), prepend 91
    if (digits.length === 10) {
        return '91' + digits;
    }
    // If 11 digits starting with 0, replace 0 with 91
    if (digits.length === 11 && digits.startsWith('0')) {
        return '91' + digits.substring(1);
    }
    // If already 11+ digits (has country code)
    if (digits.length >= 11) {
        return digits;
    }
    return digits;
}

function shareWhatsApp(forceModal = false) {
    const formatted = formatWhatsAppNumber(customerDataPhone);

    // If customer has a valid phone number (at least 10 digits) and modal not forced:
    if (!forceModal && formatted && formatted.length >= 10) {
        // Direct share using customer data!
        sendToWhatsApp(formatted);
    } else {
        // Customer has no phone number or forced modal: open the popup!
        openWhatsAppModal(customerDataPhone ? cleanDigits(customerDataPhone) : '');
    }
}

function openWhatsAppModal(prefill = '') {
    const input = document.getElementById('whatsapp_mobile_input');
    const errorDiv = document.getElementById('whatsapp_modal_error');
    
    if (errorDiv) {
        errorDiv.classList.add('d-none');
        errorDiv.textContent = '';
    }

    if (input) {
        let val = cleanDigits(prefill);
        // If 12 digits starting with 91, strip 91 since +91 addon is displayed
        if (val.length === 12 && val.startsWith('91')) {
            val = val.substring(2);
        }
        input.value = val;
    }

    const modalEl = document.getElementById('whatsappShareModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        setTimeout(() => {
            if (input) {
                input.focus();
                input.select();
            }
        }, 400);
    }
}

function confirmWhatsAppShare() {
    const input = document.getElementById('whatsapp_mobile_input');
    const errorDiv = document.getElementById('whatsapp_modal_error');
    const entered = input ? input.value.trim() : '';
    const formatted = formatWhatsAppNumber(entered);

    if (!formatted || formatted.length < 10) {
        if (errorDiv) {
            errorDiv.textContent = 'Please enter a valid 10-digit mobile number.';
            errorDiv.classList.remove('d-none');
        }
        if (input) input.focus();
        return;
    }

    const modalEl = document.getElementById('whatsappShareModal');
    if (modalEl) {
        const modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) modal.hide();
    }

    sendToWhatsApp(formatted);
}

function buildWhatsAppMessage() {
    const preRendered = <?= json_encode($whatsappMessage ?? '') ?>;
    if (preRendered && preRendered.trim() !== '') {
        return preRendered;
    }

    const companyName = <?= json_encode($company['company_name'] ?? 'MYSLIP') ?>;
    const customerName = <?= json_encode($sale['customer_name'] ?? 'Customer') ?>;
    const invNumber = <?= json_encode($sale['invoice_number'] ?? '') ?>;
    const invDate = <?= json_encode(formatDate($sale['invoice_date'] ?? date('Y-m-d'))) ?>;
    const grandTotal = <?= json_encode(formatCurrency($sale['grand_total'] ?? 0)) ?>;
    const paidAmount = <?= json_encode(formatCurrency($sale['paid_amount'] ?? 0)) ?>;
    const balanceDue = <?= (float)($sale['balance_amount'] ?? 0) ?>;
    const publicUrl = <?= json_encode($publicInvoiceUrl ?? '') ?>;

    let fullUrl = publicUrl ? publicUrl.trim() : '';
    if (fullUrl && !fullUrl.startsWith('http://') && !fullUrl.startsWith('https://')) {
        fullUrl = window.location.origin + (fullUrl.startsWith('/') ? '' : '/') + fullUrl;
    }

    let msg = `Hello ${customerName},\n\n`;
    msg += `Thank you for your business with *${companyName}*!\n`;
    msg += `Here are your invoice details:\n\n`;
    msg += `• *Invoice No:* ${invNumber}\n`;
    msg += `• *Date:* ${invDate}\n`;
    msg += `• *Grand Total:* ${grandTotal}\n`;
    msg += `• *Paid Amount:* ${paidAmount}\n`;
    if (balanceDue > 0) {
        msg += `• *Balance Due:* ₹${balanceDue.toFixed(2)}\n`;
    } else {
        msg += `• *Payment Status:* Fully Paid\n`;
    }
    if (fullUrl) {
        msg += `\n*View / Print Bill Online:*\n${fullUrl}\n`;
    }
    msg += `\nBest regards,\n*${companyName}*`;
    return msg;
}

function sendToWhatsApp(phone) {
    const message = buildWhatsAppMessage();
    const whatsappUrl = `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
    window.open(whatsappUrl, '_blank');
}

function prepareAndPrint() {
    const customRoot = document.querySelector('.cid-invoice-root.cid-paged-root');
    if (customRoot && typeof window.cidPaginateCustomInvoice === 'function') {
        window.cidPaginateCustomInvoice(customRoot);
    }
    const thermalRoot = document.querySelector('.cid-invoice-root.cid-thermal');
    if (thermalRoot && typeof window.cidApplyThermalPageSize === 'function') {
        window.cidApplyThermalPageSize(thermalRoot);
    }
    window.print();
}

/**
 * Convert SVG data-URI images (e.g., UPI QR codes) to crisp PNG data URIs before html2canvas capture
 * so downloaded PDFs always render razor-sharp QR codes across all browsers.
 */
async function rasterizeSvgImagesForPdf(container) {
    const imgs = Array.from(container.querySelectorAll('img')).filter(img => {
        const src = img.getAttribute('src') || '';
        return src.startsWith('data:image/svg+xml');
    });
    const backups = [];
    for (const img of imgs) {
        const origSrc = img.getAttribute('src');
        try {
            await new Promise((resolve) => {
                if (img.complete && img.naturalWidth > 0) return resolve();
                img.onload = resolve;
                img.onerror = resolve;
            });
            const canvas = document.createElement('canvas');
            const size = 320;
            canvas.width = size;
            canvas.height = size;
            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, size, size);
                ctx.imageSmoothingEnabled = false;
                ctx.drawImage(img, 0, 0, size, size);
                const pngUrl = canvas.toDataURL('image/png');
                backups.push({ img, origSrc });
                img.setAttribute('src', pngUrl);
            }
        } catch (e) {
            // Keep original src if rasterization fails
        }
    }
    return backups;
}

async function downloadInvoicePDF() {
    const element = document.querySelector('.print-container, .invoice-a4-box, .invoice-classic-gst, .invoice-a5-box, .invoice-thermal-box');
    if (!element) return;

    const invoiceNumber = <?= json_encode($sale['invoice_number'] ?? 'invoice') ?>;
    const filename = `${invoiceNumber}.pdf`;

    const btn = document.getElementById('btnDownloadInvoice');
    const originalHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Downloading...';
    }

    if (typeof html2pdf === 'undefined') {
        prepareAndPrint();
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
        return;
    }

    const isCustom = element.classList.contains('cid-invoice-root');
    const isTh = isCustom && element.dataset.isThermal === '1';

    // Ensure pixel-accurate pagination has completed before capturing PDF pages
    if (isCustom && !isTh && typeof window.cidPaginateCustomInvoice === 'function') {
        window.cidPaginateCustomInvoice(element);
    }

    let jsPdfFormat = (element.classList.contains('invoice-a5-box') || element.classList.contains('invoice-retail-a5') || element.classList.contains('format-a5')) ? 'a5' : 'a4';
    let jsPdfOrientation = 'portrait';
    let pageW = 210;
    let pageH = 297;

    if (isCustom) {
        const wMm = parseFloat(element.dataset.pdfWidthMm || '210') || 210;
        const hMm = parseFloat(element.dataset.pdfHeightMm || '297') || 297;
        jsPdfOrientation = (element.dataset.pdfOrientation === 'landscape' && !isTh) ? 'landscape' : 'portrait';
        if (isTh) {
            const pxToMm = 25.4 / 96;
            const dynH = Math.max(80, Math.ceil((element.scrollHeight || 400) * pxToMm) + 6);
            jsPdfFormat = [wMm, dynH];
            pageW = wMm;
            pageH = dynH;
        } else {
            const shortSide = Math.min(wMm, hMm);
            const longSide = Math.max(wMm, hMm);
            if (Math.abs(shortSide - 210) < 0.5 && Math.abs(longSide - 297) < 0.5) {
                jsPdfFormat = 'a4';
            } else if (Math.abs(shortSide - 148) < 0.5 && Math.abs(longSide - 210) < 0.5) {
                jsPdfFormat = 'a5';
            } else {
                jsPdfFormat = [shortSide, longSide];
            }
            pageW = jsPdfOrientation === 'landscape' ? longSide : shortSide;
            pageH = jsPdfOrientation === 'landscape' ? shortSide : longSide;
        }
    }

    const svgBackups = await rasterizeSvgImagesForPdf(element);

    // ── PAGINATED MULTI-PAGE CAPTURE (exact 1:1 A4/A5/Custom sheets with repeating headers) ──
    const cidPages = (isCustom && !isTh) ? Array.from(element.querySelectorAll(':scope > .cid-page')) : [];
    if (cidPages.length > 0) {
        const savedShadows = cidPages.map(p => p.style.boxShadow);
        try {
            const canvases = [];
            for (let i = 0; i < cidPages.length; i++) {
                const pageEl = cidPages[i];
                pageEl.style.boxShadow = 'none';
                const canvas = await html2pdf().set({
                    margin: [0, 0, 0, 0],
                    html2canvas: {
                        scale: 2,
                        useCORS: true,
                        letterRendering: true,
                        logging: false,
                        backgroundColor: '#ffffff',
                        width: pageEl.offsetWidth,
                        height: pageEl.offsetHeight,
                        windowWidth: Math.max(document.documentElement.clientWidth, pageEl.offsetWidth),
                        scrollX: 0,
                        scrollY: 0
                    }
                }).from(pageEl).toCanvas().get('canvas');
                canvases.push(canvas);
            }

            // Initialize clean jsPDF instance matching exact paper format & orientation
            let pdf = null;
            if (window.jspdf && typeof window.jspdf.jsPDF === 'function') {
                pdf = new window.jspdf.jsPDF({ unit: 'mm', format: jsPdfFormat, orientation: jsPdfOrientation });
            } else if (typeof window.jsPDF === 'function') {
                pdf = new window.jsPDF({ unit: 'mm', format: jsPdfFormat, orientation: jsPdfOrientation });
            } else {
                const seedDiv = document.createElement('div');
                seedDiv.style.cssText = 'width:10px;height:10px;background:#ffffff;';
                pdf = await html2pdf().set({
                    margin: [0, 0, 0, 0],
                    jsPDF: { unit: 'mm', format: jsPdfFormat, orientation: jsPdfOrientation }
                }).from(seedDiv).toPdf().get('pdf');
            }

            canvases.forEach((canvas, idx) => {
                if (idx > 0) {
                    pdf.addPage(jsPdfFormat, jsPdfOrientation);
                }
                const imgData = canvas.toDataURL('image/jpeg', 0.98);
                pdf.addImage(imgData, 'JPEG', 0, 0, pageW, pageH, undefined, 'FAST');
            });

            pdf.save(filename);
        } catch (err) {
            console.error('Paginated PDF generation error:', err);
            prepareAndPrint();
        } finally {
            cidPages.forEach((p, idx) => { p.style.boxShadow = savedShadows[idx]; });
            svgBackups.forEach(({ img, origSrc }) => img.setAttribute('src', origSrc));
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }
        return;
    }

    // ── SINGLE-SHEET / THERMAL / LEGACY TEMPLATE CAPTURE ──
    const opt = {
        margin:       [0, 0, 0, 0],
        filename:     filename,
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true, letterRendering: true, logging: false },
        jsPDF:        { unit: 'mm', format: jsPdfFormat, orientation: jsPdfOrientation }
    };

    try {
        await html2pdf().set(opt).from(element).save();
    } catch (err) {
        console.error('PDF generation error:', err);
        prepareAndPrint();
    } finally {
        svgBackups.forEach(({ img, origSrc }) => img.setAttribute('src', origSrc));
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

// Support Enter key press inside modal input
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('whatsapp_mobile_input');
    if (input) {
        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                confirmWhatsAppShare();
            }
        });
    }
});
</script>

</body>
</html>
