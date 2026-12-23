<?php
/**
 * MYSLIP.IN — Pre-Order Customer Booking Invoice (A4 Full-Height Print Template)
 * - Displays Company, Customer, Pre-Order Batch & Booking Details
 * - Prints Dynamic UPI QR Code automatically when Payment Type is Credit / Pending (balance_amount > 0)
 */
$b = $booking;
$poInvoiceNo = (string)($sale['invoice_number'] ?? ('PO-' . ($b['voucher_number'] ?? '') . '-' . str_pad((string)$b['id'], 3, '0', STR_PAD_LEFT)));
$totalAmount = round((float)($b['total_amount'] ?? 0), 2);
$paidAmount = round((float)($b['paid_amount'] ?? 0), 2);
$balanceDue = max(0.0, round((float)($b['balance_amount'] ?? ($totalAmount - $paidAmount)), 2));
$payStatus = (string)($b['payment_status'] ?? 'unpaid');
$payments = $b['payments'] ?? [];
$activePayments = array_values(array_filter($payments, static fn($p) => ($p['status'] ?? 'active') !== 'reversed'));

$isCreditPending = ($balanceDue > 0.009 || $payStatus !== 'paid');
$paymentTypeLabel = !empty($activePayments)
    ? strtoupper(implode(' / ', array_unique(array_map(static fn($p) => (string)$p['payment_mode'], $activePayments))))
    : 'CREDIT (PENDING)';

$companyUpiId = trim((string)($company['upi_id'] ?? ''));
$companyNameClean = trim((string)($company['company_name'] ?? 'MYSLIP'));
$qrAmountStr = number_format($balanceDue, 2, '.', '');
$upiNote = 'PreOrder ' . $poInvoiceNo;
$upiString = ($isCreditPending && $balanceDue > 0.009 && $companyUpiId !== '')
    ? 'upi://pay?pa=' . rawurlencode($companyUpiId)
        . '&pn=' . rawurlencode($companyNameClean)
        . '&am=' . $qrAmountStr
        . '&cu=INR'
        . '&tn=' . rawurlencode($upiNote)
    : '';
$qrUrl = $upiString !== ''
    ? 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=6&data=' . urlencode($upiString)
    : '';

$fmtQty = static function ($q): string {
    $v = (float)$q;
    return floor($v) == $v ? number_format($v, 0) : rtrim(rtrim(number_format($v, 3), '0'), '.');
};
?>

<style>
.po-invoice-a4 {
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    min-height: 268mm !important;
    box-sizing: border-box !important;
    font-family: 'Segoe UI', Arial, sans-serif !important;
    color: #000000 !important;
    background: #ffffff !important;
}
.po-invoice-a4 .a4-table-wrapper {
    flex-grow: 1;
    display: flex;
    flex-direction: column;
    margin: 10px 0 14px 0;
}
.po-invoice-a4 .a4-items-table {
    width: 100%;
    height: 100%;
    flex-grow: 1;
    border-collapse: collapse !important;
    border: 1.5px solid #000000 !important;
    margin-bottom: 0 !important;
}
.po-invoice-a4 .a4-items-table thead th {
    background-color: #f1f5f9 !important;
    color: #000000 !important;
    border: 1px solid #000000 !important;
    border-bottom: 1.5px solid #000000 !important;
    padding: 7px 9px !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    text-transform: uppercase;
}
.po-invoice-a4 .a4-items-table tbody tr.item-row {
    height: 1px !important;
}
.po-invoice-a4 .a4-items-table tbody tr.item-row td {
    border-left: 1px solid #000000 !important;
    border-right: 1px solid #000000 !important;
    border-top: none !important;
    border-bottom: 1px dashed #cbd5e1 !important;
    padding: 8px 9px !important;
    vertical-align: top !important;
    font-size: 12px !important;
    color: #000000 !important;
}
.po-invoice-a4 .a4-items-table tbody tr.spacer-row td {
    border-left: 1px solid #000000 !important;
    border-right: 1px solid #000000 !important;
    border-top: none !important;
    border-bottom: 1.5px solid #000000 !important;
    height: 100% !important;
    padding: 0 !important;
    background: transparent !important;
}
.po-qr-card {
    border: 1.5px solid #000000;
    border-radius: 6px;
    padding: 10px 12px;
    background: #fafafa;
    text-align: center;
}
.po-status-stamp {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    border: 1.5px solid;
}
.po-status-stamp.paid {
    color: #15803d;
    border-color: #15803d;
    background: #f0fdf4;
}
.po-status-stamp.credit {
    color: #b91c1c;
    border-color: #b91c1c;
    background: #fef2f2;
}
.po-status-stamp.partial {
    color: #b45309;
    border-color: #b45309;
    background: #fffbeb;
}
</style>

<div class="invoice-a4-box po-invoice-a4 print-container format-a4">
    <!-- Top Section -->
    <div class="a4-top-section">
        <!-- Company & Title Header -->
        <div class="d-flex justify-content-between align-items-start border-bottom border-2 border-dark pb-3 mb-3">
            <div class="d-flex align-items-start gap-3">
                <?php if (!empty($company['logo_path']) && (!isset($settings['show_logo']) || !empty($settings['show_logo']))): ?>
                    <img src="<?= url('/' . ltrim((string)$company['logo_path'], '/')) ?>" alt="Logo" style="max-height: 62px; max-width: 130px; object-fit: contain;">
                <?php endif; ?>
                <div>
                    <h3 class="fw-bold mb-1 text-uppercase" style="font-size: 20px; letter-spacing: 0.5px;">
                        <?= e($company['company_name'] ?? 'MYSLIP') ?>
                    </h3>
                    <?php
                    $addrParts = array_filter([
                        $company['address_line1'] ?? '',
                        $company['address_line2'] ?? '',
                        $company['city'] ?? '',
                        $company['district'] ?? '',
                        $company['state'] ?? '',
                        !empty($company['pin_code']) ? 'PIN - ' . $company['pin_code'] : '',
                    ]);
                    ?>
                    <?php if (!empty($addrParts)): ?>
                        <div style="font-size: 11px; line-height: 1.4; max-width: 380px;">
                            <?= e(implode(', ', $addrParts)) ?>
                        </div>
                    <?php endif; ?>
                    <div style="font-size: 11px; margin-top: 3px;">
                        <?php if (!empty($company['mobile'])): ?>
                            <span class="me-2"><strong>Phone:</strong> <?= e($company['mobile']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($company['email'])): ?>
                            <span class="me-2"><strong>Email:</strong> <?= e($company['email']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($company['gstin'])): ?>
                        <div style="font-size: 11px;"><strong>GSTIN:</strong> <?= e($company['gstin']) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="text-end">
                <div class="fw-bold text-uppercase" style="font-size: 18px; letter-spacing: 1px;">PRE-ORDER INVOICE</div>
                <div class="mt-1">
                    <?php if ($payStatus === 'paid' && $balanceDue <= 0.009): ?>
                        <span class="po-status-stamp paid">PAID</span>
                    <?php elseif ($payStatus === 'partial'): ?>
                        <span class="po-status-stamp partial">PARTIALLY PAID (CREDIT BAL)</span>
                    <?php else: ?>
                        <span class="po-status-stamp credit">CREDIT / PAYMENT PENDING</span>
                    <?php endif; ?>
                </div>
                <div style="font-size: 11px; margin-top: 6px; line-height: 1.5;">
                    <div><strong>Pre-Order Inv #:</strong> <?= e($poInvoiceNo) ?></div>
                    <div><strong>Batch Ref #:</strong> <?= e($b['voucher_number'] ?? '') ?></div>
                    <div><strong>Booking Date:</strong> <?= formatDate($b['booking_date'] ?? date('Y-m-d')) ?></div>
                    <?php if (!empty($b['delivery_date'])): ?>
                        <div><strong>Expected Delivery:</strong> <?= formatDate($b['delivery_date']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Customer & Payment Summary Box -->
        <div class="row g-2 mb-3">
            <div class="col-7">
                <div class="border border-dark rounded p-2 h-100" style="font-size: 11.5px; line-height: 1.45;">
                    <div class="text-uppercase fw-bold border-bottom border-secondary pb-1 mb-1" style="font-size: 10px; letter-spacing: 0.5px;">Customer / Billed To</div>
                    <div class="fw-bold" style="font-size: 13.5px;"><?= e($b['customer_name'] ?? 'Customer') ?></div>
                    <?php if (!empty($b['customer_address'])): ?>
                        <div><?= e($b['customer_address']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($b['customer_state'])): ?>
                        <div>State: <?= e($b['customer_state']) ?><?= !empty($b['customer_state_code']) ? ' (' . e($b['customer_state_code']) . ')' : '' ?></div>
                    <?php endif; ?>
                    <div>
                        <?php if (!empty($b['customer_mobile'])): ?>
                            <span class="me-2"><strong>Mobile:</strong> <?= e($b['customer_mobile']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($b['customer_email'])): ?>
                            <span><strong>Email:</strong> <?= e($b['customer_email']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($b['customer_gstin'])): ?>
                        <div><strong>GSTIN:</strong> <?= e($b['customer_gstin']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-5">
                <div class="border border-dark rounded p-2 h-100" style="font-size: 11.5px; line-height: 1.55;">
                    <div class="text-uppercase fw-bold border-bottom border-secondary pb-1 mb-1" style="font-size: 10px; letter-spacing: 0.5px;">Booking Payment Details</div>
                    <div class="d-flex justify-content-between">
                        <span>Payment Type:</span>
                        <strong><?= e($paymentTypeLabel) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Booking Total:</span>
                        <strong><?= formatCurrency($totalAmount) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Paid / Advance:</span>
                        <strong class="text-success"><?= formatCurrency($paidAmount) ?></strong>
                    </div>
                    <div class="d-flex justify-content-between border-top border-secondary pt-1 mt-1">
                        <span class="fw-bold">Balance Due:</span>
                        <strong class="<?= $balanceDue > 0.009 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($balanceDue) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Item Details Table -->
    <div class="a4-table-wrapper">
        <table class="a4-items-table">
            <thead>
                <tr>
                    <th style="width: 45px;" class="text-center">#</th>
                    <th>Pre-Order Item Description</th>
                    <th style="width: 95px;" class="text-center">HSN / SAC</th>
                    <th style="width: 95px;" class="text-center">Quantity</th>
                    <th style="width: 115px;" class="text-end">Unit Rate (₹)</th>
                    <th style="width: 125px;" class="text-end">Amount (₹)</th>
                </tr>
            </thead>
            <tbody>
                <tr class="item-row">
                    <td class="text-center fw-bold">1</td>
                    <td>
                        <div class="fw-bold"><?= e($b['item_name'] ?? 'Item') ?></div>
                        <div style="font-size: 10.5px; color: #334155;">
                            <?php if (!empty($b['item_code'])): ?>
                                Code: <?= e($b['item_code']) ?> &bull;
                            <?php endif; ?>
                            Pre-Order Batch: <?= e($b['voucher_number'] ?? '') ?>
                            <?php if (!empty($b['delivery_date'])): ?>
                                &bull; Est. Delivery: <?= formatDate($b['delivery_date']) ?>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($b['remarks'])): ?>
                            <div style="font-size: 10.5px; color: #475569; margin-top: 3px;">
                                <em>Note: <?= e($b['remarks']) ?></em>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?= e($b['item_hsn_sac'] ?: '—') ?></td>
                    <td class="text-center fw-bold"><?= $fmtQty($b['quantity'] ?? 0) ?> <?= e($b['unit_name'] ?? 'PCS') ?></td>
                    <td class="text-end"><?= number_format((float)($b['rate'] ?? 0), 2) ?></td>
                    <td class="text-end fw-bold"><?= number_format($totalAmount, 2) ?></td>
                </tr>
                <tr class="spacer-row">
                    <td></td><td></td><td></td><td></td><td></td><td></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Bottom Section: Totals + Dynamic UPI QR (for Credit/Pending) + Footer -->
    <div class="a4-bottom-section">
        <!-- Amount in Words & Totals Row -->
        <div class="row g-3 align-items-stretch mb-3">
            <div class="col-7 d-flex flex-column justify-content-between">
                <div class="border border-dark rounded p-2 mb-2" style="font-size: 11px;">
                    <div class="text-uppercase fw-bold" style="font-size: 9.5px; color: #334155;">Amount in Words</div>
                    <div class="fw-semibold mt-1"><?= e(numberToWords($totalAmount)) ?></div>
                </div>

                <!-- Dynamic UPI QR Code Block (Printed strictly when Payment Type is Credit / Pending) -->
                <?php if ($isCreditPending && $balanceDue > 0.009): ?>
                    <?php if ($qrUrl !== ''): ?>
                        <div class="po-qr-card d-flex align-items-center gap-3 text-start">
                            <img src="<?= e($qrUrl) ?>"
                                 alt="Dynamic UPI QR Code"
                                 crossorigin="anonymous"
                                 style="width: 118px; height: 118px; border: 1px solid #cbd5e1; padding: 3px; background: #fff; border-radius: 4px; flex-shrink: 0;">
                            <div style="font-size: 11px; line-height: 1.45;">
                                <div class="fw-bold text-uppercase" style="font-size: 12px; letter-spacing: 0.4px;">
                                    <i class="bi bi-qr-code-scan me-1"></i> Scan &amp; Pay Pending Amount
                                </div>
                                <div class="fw-bold text-danger mt-1" style="font-size: 16px;">
                                    Payable: <?= formatCurrency($balanceDue) ?>
                                </div>
                                <div class="mt-1"><strong>UPI ID:</strong> <?= e($companyUpiId) ?></div>
                                <div><strong>Ref:</strong> <?= e($poInvoiceNo) ?></div>
                                <div class="text-muted mt-1" style="font-size: 10px;">
                                    Dynamic UPI QR &bull; Works with GPay, PhonePe, Paytm, BHIM &amp; all UPI apps
                                </div>
                            </div>
                        </div>
                    <?php elseif (empty($isPublicView)): ?>
                        <div class="alert alert-warning py-2 px-3 small mb-0 no-print border-warning">
                            <i class="bi bi-qr-code me-1"></i>
                            <strong>Dynamic UPI QR Code:</strong> Set your Company <strong>UPI ID</strong> in
                            <a href="<?= url('/settings/company') ?>" target="_blank" class="alert-link">Settings → Company Profile</a>
                            to automatically print the dynamic payment QR code on Credit Pre-Order Invoices.
                        </div>
                    <?php endif; ?>
                <?php elseif (!empty($activePayments)): ?>
                    <div class="border border-dark rounded p-2" style="font-size: 11px;">
                        <div class="fw-bold text-uppercase text-success mb-1" style="font-size: 10.5px;">
                            <i class="bi bi-check-circle-fill me-1"></i> Payment Received
                        </div>
                        <?php foreach ($activePayments as $ap): ?>
                            <div class="d-flex justify-content-between">
                                <span>
                                    Receipt #<?= e($ap['receipt_number'] ?? '') ?>
                                    (<?= e(strtoupper((string)$ap['payment_mode'])) ?>)
                                    &bull; <?= formatDate($ap['payment_date'] ?? '') ?>
                                    <?= !empty($ap['reference_no']) ? ' &bull; Ref: ' . e($ap['reference_no']) : '' ?>
                                </span>
                                <strong><?= formatCurrency($ap['amount'] ?? 0) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-5">
                <table class="table table-sm table-bordered border-dark mb-0" style="font-size: 12px;">
                    <tbody>
                        <tr>
                            <td class="bg-light fw-semibold">Booking Subtotal</td>
                            <td class="text-end fw-semibold"><?= formatCurrency($totalAmount) ?></td>
                        </tr>
                        <tr class="table-dark">
                            <td class="fw-bold fs-6">Grand Total</td>
                            <td class="text-end fw-bold fs-6"><?= formatCurrency($totalAmount) ?></td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Amount Paid</td>
                            <td class="text-end fw-bold text-success"><?= formatCurrency($paidAmount) ?></td>
                        </tr>
                        <tr>
                            <td class="fw-bold">Balance Due</td>
                            <td class="text-end fw-bold <?= $balanceDue > 0.009 ? 'text-danger' : 'text-success' ?>"><?= formatCurrency($balanceDue) ?></td>
                        </tr>
                    </tbody>
                </table>

                <?php if (!empty($company['bank_name']) || !empty($company['bank_account_no'])): ?>
                    <div class="border border-dark rounded p-2 mt-2" style="font-size: 10.5px; line-height: 1.4;">
                        <div class="fw-bold text-uppercase mb-1" style="font-size: 9.5px;">Bank Details</div>
                        <?php if (!empty($company['bank_name'])): ?><div>Bank: <strong><?= e($company['bank_name']) ?></strong></div><?php endif; ?>
                        <?php if (!empty($company['bank_account_no'])): ?><div>A/c No: <strong><?= e($company['bank_account_no']) ?></strong></div><?php endif; ?>
                        <?php if (!empty($company['bank_ifsc'])): ?><div>IFSC: <strong><?= e($company['bank_ifsc']) ?></strong><?= !empty($company['bank_branch']) ? ' (' . e($company['bank_branch']) . ')' : '' ?></div><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Terms & Signature Footer -->
        <div class="row border-top border-dark pt-2 mt-2 align-items-end" style="font-size: 10.5px;">
            <div class="col-8">
                <div class="fw-bold text-uppercase mb-1" style="font-size: 9.5px;">Pre-Order Terms &amp; Notes</div>
                <div style="white-space: pre-line; line-height: 1.35; color: #334155;">
                    <?= e(!empty($settings['terms_conditions']) ? $settings['terms_conditions'] : "1. This is a Pre-Order Booking Invoice confirming item reservation.\n2. Final Tax Invoice will be issued upon delivery / dispatch.") ?>
                </div>
            </div>
            <div class="col-4 text-end">
                <div class="fw-bold mb-4">For <?= e($company['company_name'] ?? 'MYSLIP') ?></div>
                <div class="border-top border-dark d-inline-block pt-1 px-3" style="font-size: 10px;">
                    <?= e($settings['signature_label'] ?? 'Authorized Signatory') ?>
                </div>
            </div>
        </div>
    </div>
</div>
