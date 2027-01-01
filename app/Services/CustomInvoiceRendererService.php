<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;

/**
 * MYSLIP.IN — Unified Custom Invoice Design Rendering Engine
 *
 * Used identically for:
 *  - On-screen Designer Preview & Print Test
 *  - Browser Printing (A4/A5 Portrait & Landscape, Thermal 58mm/80mm, Custom mm)
 *  - PDF Download (html2pdf / jsPDF exact physical paper size & orientation)
 *  - Public Guest WhatsApp Invoice View
 *  - Cloud, Offline Standalone, and Offline LAN Editions
 */
class CustomInvoiceRendererService
{
    /**
     * Resolve all safe dynamic field values strictly from actual MYSLIP company, customer, invoice, and settings arrays.
     */
    public static function buildDataContext(
        array $company,
        array $invoice,
        array $settings = [],
        ?array $customer = null,
        string $documentType = 'sales_invoice',
        string $publicUrl = ''
    ): array {
        $hasGstEnabled = !empty($company['gst_enabled']) && (int)$company['gst_enabled'] === 1;
        $isCompositionBill = ($documentType === 'sales_invoice') && (
            (($invoice['gst_regime'] ?? '') === GstCompositionService::REGIME_COMPOSITION)
            || (empty($invoice['gst_regime']) && !empty($company['id']) && GstCompositionService::isCompositionCompany((int)$company['id'], $invoice['invoice_date'] ?? null))
        );
        $compositionDeclaration = '';
        if ($isCompositionBill) {
            $compCfg = !empty($company['id']) ? GstCompositionService::getCompanyConfig((int)$company['id']) : [];
            $compositionDeclaration = (string)($compCfg['declaration_text'] ?? GstCompositionService::DEFAULT_DECLARATION);
        }
        $isGst = $hasGstEnabled && !$isCompositionBill;
        $isInterstate = !$isCompositionBill && !empty($invoice['is_interstate']);
        $currency = trim((string)($company['currency_symbol'] ?? Session::get('currency_symbol', '₹') ?? '₹'));
        if ($currency === '' || str_contains($currency, 'Ô') || str_contains($currency, 'â') || str_contains($currency, 'Ã')) {
            $currency = '₹';
        }

        // Resolve full company address
        $compAddrParts = array_filter([
            trim((string)($company['address_line1'] ?? '')),
            trim((string)($company['address_line2'] ?? '')),
            trim((string)($company['city'] ?? '')),
            trim((string)($company['district'] ?? '')),
            trim((string)($company['state'] ?? '')),
            trim((string)($company['pin_code'] ?? '')),
        ], fn($v) => $v !== '');
        $compAddress = implode(', ', $compAddrParts);

        // Resolve company bank details cleanly
        $bankLines = [];
        if (!empty($company['bank_name'])) {
            $bankLines[] = 'Bank: ' . trim((string)$company['bank_name']);
        }
        if (!empty($company['bank_account_no'])) {
            $bankLines[] = 'A/c No: ' . trim((string)$company['bank_account_no']);
        }
        if (!empty($company['bank_ifsc'])) {
            $bankLines[] = 'IFSC: ' . trim((string)$company['bank_ifsc']);
        }
        if (!empty($company['bank_branch'])) {
            $bankLines[] = 'Branch: ' . trim((string)$company['bank_branch']);
        }
        if (!empty($company['upi_id'])) {
            $bankLines[] = 'UPI ID: ' . trim((string)$company['upi_id']);
        }
        $bankDetails = implode("\n", $bankLines);

        // Load customer profile if not supplied and customer_id is available
        if ($customer === null && !empty($invoice['customer_id']) && !empty($company['id'])) {
            try {
                $db = Database::getInstance();
                $customer = $db->fetchOne(
                    "SELECT * FROM `customers` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => (int)$invoice['customer_id'], 'cid' => (int)$company['id']]
                ) ?: null;
            } catch (\Throwable $e) {
                $customer = null;
            }
        }

        $custAddrParts = array_filter([
            trim((string)($customer['billing_address'] ?? $customer['address'] ?? $invoice['customer_address'] ?? '')),
            trim((string)($customer['city'] ?? '')),
            trim((string)($customer['state'] ?? $invoice['customer_state'] ?? '')),
            trim((string)($customer['pin_code'] ?? '')),
        ], fn($v) => $v !== '');
        $custAddress = implode(', ', array_unique($custAddrParts));

        // Document title
        $salesType = strtolower(trim((string)($invoice['sales_type'] ?? '')));
        $docTitle = match ($documentType) {
            'purchase_invoice' => 'PURCHASE BILL',
            'sales_return' => 'CREDIT NOTE / SALES RETURN',
            'purchase_return' => 'DEBIT NOTE / PURCHASE RETURN',
            default => $isCompositionBill
                ? 'BILL OF SUPPLY'
                : ($isGst
                    ? ($salesType === 'bill_of_supply' ? 'BILL OF SUPPLY' : 'TAX INVOICE')
                    : 'INVOICE'),
        };

        // Financial Year label
        $fyLabel = (string)($invoice['financial_year_name'] ?? Session::get('financial_year_name', '') ?? '');
        if ($fyLabel === '' && !empty($invoice['financial_year_id'])) {
            try {
                $db = Database::getInstance();
                $fyRow = $db->fetchOne("SELECT `fy_name` FROM `financial_years` WHERE `id` = :id LIMIT 1", ['id' => (int)$invoice['financial_year_id']]);
                if ($fyRow && !empty($fyRow['fy_name'])) {
                    $fyLabel = (string)$fyRow['fy_name'];
                }
            } catch (\Throwable $e) {}
        }

        $invDateRaw = (string)($invoice['invoice_date'] ?? $invoice['purchase_date'] ?? date('Y-m-d'));
        $dueDateRaw = (string)($invoice['due_date'] ?? '');

        $grossSub = (float)($invoice['gross_amount'] ?? 0);
        $totalDisc = (float)($invoice['item_discount_amount'] ?? $invoice['discount_amount'] ?? 0) + (float)($invoice['bill_discount_amount'] ?? 0);
        $taxable = (float)($invoice['taxable_amount'] ?? 0);
        $cgst = $isGst ? (float)($invoice['cgst_amount'] ?? 0) : 0.0;
        $sgst = $isGst ? (float)($invoice['sgst_amount'] ?? 0) : 0.0;
        $igst = $isGst ? (float)($invoice['igst_amount'] ?? 0) : 0.0;
        $totalTax = $isGst ? (float)($invoice['total_tax_amount'] ?? ($cgst + $sgst + $igst)) : 0.0;
        $addCharges = (float)($invoice['additional_charges'] ?? 0);
        $roundOff = (float)($invoice['round_off'] ?? 0);
        $grandTotal = (float)($invoice['grand_total'] ?? 0);
        $paid = (float)($invoice['paid_amount'] ?? 0);
        $balance = (float)($invoice['balance_amount'] ?? max(0, $grandTotal - $paid));

        $logoUrl = self::resolvePublicMediaUrl((string)($company['logo_url'] ?? ''));
        $sigUrl = self::resolvePublicMediaUrl((string)($company['signature_url'] ?? ''));

        $upiId = trim((string)($company['upi_id'] ?? ''));
        $upiUri = $upiId !== ''
            ? 'upi://pay?pa=' . rawurlencode($upiId)
              . '&pn=' . rawurlencode((string)($company['company_name'] ?? 'Business'))
              . '&am=' . number_format($grandTotal, 2, '.', '')
              . '&cu=INR'
            : '';

        $placeOfSupply = trim((string)($invoice['place_of_supply'] ?? ''));
        if ($placeOfSupply === '' && !empty($invoice['customer_state'])) {
            $placeOfSupply = trim((string)$invoice['customer_state'])
                . (!empty($invoice['customer_state_code']) ? ' (' . $invoice['customer_state_code'] . ')' : '');
        }

        $fmtMoney = fn(float $amt) => $currency . ' ' . self::formatNumber($amt, 'indian');

        $fields = [
            // Company Information
            'company.name' => (string)($company['company_name'] ?? ''),
            'company.business_name' => (string)($company['business_name'] ?? $company['company_name'] ?? ''),
            'company.address' => $compAddress,
            'company.phone' => (string)($company['mobile'] ?? ''),
            'company.email' => (string)($company['email'] ?? ''),
            'company.website' => (string)($company['website'] ?? ''),
            'company.gstin' => $hasGstEnabled ? (string)($company['gstin'] ?? '') : '',
            'company.pan' => (string)($company['pan'] ?? ''),
            'company.state' => (string)($company['state'] ?? ''),
            'company.state_code' => (string)($company['state_code'] ?? ''),
            'company.bank_details' => $bankDetails,
            'company.upi_id' => $upiId,

            // Invoice Information
            'invoice.title' => $docTitle,
            'invoice.invoice_number' => (string)($invoice['invoice_number'] ?? $invoice['purchase_number'] ?? ''),
            'invoice.invoice_date' => function_exists('formatDate') ? formatDate($invDateRaw) : $invDateRaw,
            'invoice.due_date' => $dueDateRaw !== '' ? (function_exists('formatDate') ? formatDate($dueDateRaw) : $dueDateRaw) : '',
            'invoice.payment_mode' => ucfirst((string)($invoice['payment_mode'] ?? '')),
            'invoice.place_of_supply' => $placeOfSupply,
            'invoice.reverse_charge' => !empty($invoice['reverse_charge']) ? 'Yes' : 'No',
            'invoice.financial_year' => $fyLabel,
            'invoice.reference_no' => (string)($invoice['reference_no'] ?? $invoice['supplier_invoice_number'] ?? ''),
            'invoice.payment_status' => strtoupper((string)($invoice['payment_status'] ?? '')),

            // Customer / Supplier Information
            'customer.name' => (string)($invoice['customer_name'] ?? $invoice['vendor_name'] ?? ($customer['name'] ?? '')),
            'customer.address' => $custAddress,
            'customer.billing_address' => $custAddress,
            'customer.shipping_address' => (string)($invoice['shipping_address'] ?? $custAddress),
            'customer.phone' => (string)($invoice['customer_mobile'] ?? ($customer['mobile'] ?? '')),
            'customer.email' => (string)($customer['email'] ?? ''),
            'customer.gstin' => $hasGstEnabled ? (string)($invoice['customer_gstin'] ?? $invoice['vendor_gstin'] ?? ($customer['gstin'] ?? '')) : '',
            'customer.state' => (string)($invoice['customer_state'] ?? $invoice['vendor_state'] ?? ($customer['state'] ?? '')),
            'customer.state_code' => (string)($invoice['customer_state_code'] ?? $invoice['vendor_state_code'] ?? ($customer['state_code'] ?? '')),

            // Totals
            'totals.gross_subtotal' => $fmtMoney($grossSub),
            'totals.total_discount' => $totalDisc > 0 ? $fmtMoney($totalDisc) : '',
            'totals.taxable_amount' => $fmtMoney($taxable),
            'totals.cgst_total' => ($isGst && !$isInterstate && $cgst > 0) ? $fmtMoney($cgst) : '',
            'totals.sgst_total' => ($isGst && !$isInterstate && $sgst > 0) ? $fmtMoney($sgst) : '',
            'totals.igst_total' => ($isGst && $isInterstate && $igst > 0) ? $fmtMoney($igst) : '',
            'totals.total_tax' => ($isGst && $totalTax > 0) ? $fmtMoney($totalTax) : '',
            'totals.additional_charges' => $addCharges != 0.0 ? $fmtMoney($addCharges) : '',
            'totals.round_off' => $roundOff != 0.0 ? (($roundOff > 0 ? '+' : '-') . $currency . ' ' . self::formatNumber(abs($roundOff), 'indian')) : '',
            'totals.grand_total' => $fmtMoney($grandTotal),
            'totals.amount_in_words' => self::amountToIndianWords($grandTotal),
            'totals.amount_paid' => $fmtMoney($paid),
            'totals.balance_due' => $fmtMoney($balance),

            // Notes / Terms / Settings
            'invoice.notes' => (string)($invoice['notes'] ?? ''),
            'invoice.payment_terms' => (string)($invoice['terms'] ?? ''),
            'settings.terms_conditions' => (string)($settings['terms_conditions'] ?? "1. Goods once sold will not be taken back.\n2. Subject to local jurisdiction."),
            'settings.declaration' => $isCompositionBill
                ? $compositionDeclaration
                : (string)($settings['declaration'] ?? 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.'),
            'settings.signature_label' => (string)($settings['signature_label'] ?? ('For ' . ($company['company_name'] ?? 'Authorized Signatory'))),
        ];

        return [
            'is_gst' => $isGst,
            'is_interstate' => $isInterstate,
            'currency' => $currency,
            'logo_url' => $logoUrl,
            'signature_url' => $sigUrl,
            'upi_uri' => $upiUri,
            'public_url' => $publicUrl,
            'fields' => $fields,
            'items' => is_array($invoice['items'] ?? null) ? $invoice['items'] : [],
            'bill_adjustments' => is_array($invoice['bill_adjustments'] ?? null) ? $invoice['bill_adjustments'] : [],
        ];
    }

    /**
     * Render complete HTML + scoped physical-mm CSS for a custom invoice design.
     * Supports:
     *  - Standard paginated paper (A4/A5 Portrait & Landscape, Custom mm): exact physical pages with
     *    complete repeating invoice header + repeating item table column headings on every page,
     *    unsplit item rows, and non-clipped totals/footer placement (1:1 parity across Print Preview,
     *    Browser Print, and Downloaded PDF).
     *  - Thermal 58/80mm: continuous dynamic-height roll layout.
     */
    public static function renderHtml(array $design, array $ctx, bool $isPreview = false): string
    {
        $design = CustomInvoiceDesignService::validateAndSanitizeDesign($design);
        $pw = (float)$design['paper_width_mm'];
        $ph = (float)$design['paper_height_mm'];
        $isThermal = !empty($design['is_thermal']);
        $orientation = (string)$design['orientation'];
        $bgColor = (string)$design['background_color'];
        $margins = $design['margins'];
        $elements = $design['elements'];

        // Sort elements by z-index while preserving order
        usort($elements, fn($a, $b) => ((int)($a['z_index'] ?? 1)) <=> ((int)($b['z_index'] ?? 1)));

        // Locate primary dynamic item_table element (if present) for 3-band hybrid multi-page layout
        $tableEl = null;
        foreach ($elements as $el) {
            if (($el['type'] ?? '') === 'item_table' && !empty($el['visible'])) {
                $tableEl = $el;
                break;
            }
        }

        $topEls = [];
        $bottomEls = [];
        $tableTopY = 0.0;
        $tableBottomY = 0.0;

        if ($tableEl !== null) {
            $tableTopY = (float)$tableEl['y_mm'];
            $tableBottomY = $tableTopY + (float)$tableEl['h_mm'];
            foreach ($elements as $el) {
                if (empty($el['visible'])) continue;
                if ($el['id'] === $tableEl['id']) continue;
                $elY = (float)$el['y_mm'];
                if ($elY < $tableTopY) {
                    $topEls[] = $el;
                } else {
                    $bottomEls[] = $el;
                }
            }
        } else {
            foreach ($elements as $el) {
                if (!empty($el['visible'])) {
                    $topEls[] = $el;
                }
            }
        }

        // Compute top band height
        $topBandHeight = $tableEl !== null ? max(5.0, $tableTopY) : max(20.0, self::computeBandHeight($topEls, $isThermal ? 40.0 : $ph));

        // Compute bottom band relative offset & height
        $bottomBandStartY = $tableBottomY;
        if (!empty($bottomEls)) {
            $minBottomY = min(array_map(fn($e) => (float)$e['y_mm'], $bottomEls));
            $bottomBandStartY = min($tableBottomY, $minBottomY);
        }
        $bottomBandHeight = 0.0;
        foreach ($bottomEls as $be) {
            $relBottom = ((float)$be['y_mm'] - $bottomBandStartY) + (float)$be['h_mm'];
            if ($relBottom > $bottomBandHeight) {
                $bottomBandHeight = $relBottom;
            }
        }
        $bottomGapMm = max(2.0, min(8.0, $bottomBandStartY > $tableBottomY ? ($bottomBandStartY - $tableBottomY) : 3.0));
        $billAdjRows = is_array($ctx['bill_adjustments'] ?? null) ? $ctx['bill_adjustments'] : [];
        $adjBandHtml = !empty($billAdjRows) ? self::renderBillAdjustmentsBand($billAdjRows, $ctx, $tableEl, $pw, $margins) : '';
        $adjBandHeightMm = !empty($billAdjRows) ? round(2.0 + (count($billAdjRows) * 5.2), 2) : 0.0;
        $safeBottomH = (!empty($bottomEls) || !empty($billAdjRows)) ? max(10.0, $bottomBandHeight + 2.0 + $adjBandHeightMm) : 0.0;

        // ── THERMAL CONTINUOUS ROLL MODE (with dynamic auto-cut page sizing) ──
        if ($isThermal) {
            $autoCut = array_key_exists('auto_cut', $design) ? !empty($design['auto_cut']) : true;
            $feedBottomMm = $autoCut ? max(6.0, (float)($margins['bottom'] ?? 6.0)) : max(0.0, (float)($margins['bottom'] ?? 4.0));
            $pageSizeRule = "{$pw}mm auto";
            $rootId = 'cid_th_' . substr(md5(uniqid('', true)), 0, 8);
            $containerAttrs = sprintf(
                'id="%s" class="cid-invoice-root print-container cid-thermal" data-pdf-width-mm="%s" data-pdf-height-mm="%s" data-pdf-orientation="%s" data-is-thermal="1" data-auto-cut="%d" data-feed-bottom-mm="%s" data-paged="0"',
                $rootId,
                $pw,
                $ph,
                htmlspecialchars($orientation, ENT_QUOTES, 'UTF-8'),
                $autoCut ? 1 : 0,
                $feedBottomMm
            );

            $html = '';
            $html .= "<style id=\"cidThermalBaseStyle\">\n";
            $html .= ".cid-invoice-root.cid-thermal {\n";
            $html .= "    width: {$pw}mm;\n";
            $html .= "    min-height: auto;\n";
            $html .= "    margin: 0 auto;\n";
            $html .= "    background: {$bgColor};\n";
            $html .= "    color: #000000;\n";
            $html .= "    box-sizing: border-box;\n";
            $html .= "    position: relative;\n";
            $html .= "    padding-bottom: {$feedBottomMm}mm;\n";
            $html .= "    -webkit-print-color-adjust: exact !important;\n";
            $html .= "    print-color-adjust: exact !important;\n";
            $html .= "}\n";
            $html .= ".cid-thermal .cid-el img:not(.cid-qr-img) { filter: grayscale(100%) contrast(1.25); }\n";
            $html .= ".cid-band { position: relative; width: 100%; box-sizing: border-box; }\n";
            $html .= ".cid-band-bottom { page-break-inside: avoid; break-inside: avoid; margin-top: {$bottomGapMm}mm; }\n";
            $html .= ".cid-el { position: absolute; box-sizing: border-box; overflow: hidden; line-height: 1.25; }\n";
            $html .= ".cid-table-band { width: 100%; box-sizing: border-box; }\n";
            $html .= ".cid-items-table { border-collapse: collapse; table-layout: fixed; }\n";
            $html .= ".cid-items-table thead { display: table-header-group; }\n";
            $html .= ".cid-items-table tr { page-break-inside: avoid; break-inside: avoid; }\n";
            $html .= ".cid-items-table th, .cid-items-table td { box-sizing: border-box; word-wrap: break-word; overflow-wrap: break-word; vertical-align: top; }\n";
            $html .= "@media print {\n";
            $html .= "    html, body, body.print-preview-body { width: {$pw}mm !important; min-width: 0 !important; max-width: {$pw}mm !important; height: auto !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; background: #ffffff !important; overflow: visible !important; }\n";
            $html .= "    #invoiceScalerContainer, #invoiceBoxWrapper, .print-preview-wrapper, .invoice-scaler-container, .invoice-box-wrapper { width: {$pw}mm !important; min-width: 0 !important; max-width: {$pw}mm !important; height: auto !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important; display: block !important; overflow: visible !important; }\n";
            $html .= "    .cid-invoice-root.print-container.cid-thermal {\n";
            $html .= "        width: {$pw}mm !important; max-width: {$pw}mm !important; min-width: {$pw}mm !important;\n";
            $html .= "        height: auto !important; min-height: 0 !important; max-height: none !important;\n";
            $html .= "        margin: 0 !important; padding: 0 0 {$feedBottomMm}mm 0 !important;\n";
            $html .= "        box-shadow: none !important; border: none !important;\n";
            $html .= "        display: block !important; page-break-after: auto !important; break-after: auto !important; page-break-inside: auto !important;\n";
            $html .= "    }\n";
            $html .= "}\n";
            $html .= "</style>\n";
            $html .= "<style id=\"cidThermalPageStyle\">@page { size: {$pageSizeRule}; margin: 0; }</style>\n";

            $html .= "<div {$containerAttrs}>\n";
            $html .= "  <div class=\"cid-band cid-band-top\" style=\"height: {$topBandHeight}mm;\">\n";
            foreach ($topEls as $el) {
                $html .= self::renderElement($el, $ctx, 0.0, $isPreview, 1, 1);
            }
            $html .= "  </div>\n";
            if ($tableEl !== null) {
                $html .= self::renderItemTableBand($tableEl, $ctx);
            }
            if (!empty($bottomEls) || !empty($adjBandHtml)) {
                $html .= "  <div class=\"cid-band cid-band-bottom\" style=\"height: {$safeBottomH}mm;\">\n";
                if ($adjBandHtml !== '') {
                    $html .= $adjBandHtml;
                }
                foreach ($bottomEls as $el) {
                    $html .= self::renderElement($el, $ctx, $bottomBandStartY - $adjBandHeightMm, $isPreview, 1, 1);
                }
                $html .= "  </div>\n";
            }
            $html .= "</div>\n";
            if ($autoCut) {
                $html .= self::buildThermalAutoCutScript($rootId, $pw);
            }
            return $html;
        }

        // ── STANDARD PAGED PAPER MODE (A4 / A5 / Custom mm) ─────────────
        // Paginate items into discrete physical pages with complete repeating header & table headings
        $marginBottomMm = max(2.0, (float)($margins['bottom'] ?? 8.0));
        $pagesSpec = self::buildPaginatedPagesSpec(
            $tableEl,
            $ctx,
            $ph,
            $marginBottomMm,
            $topBandHeight,
            $safeBottomH,
            $bottomGapMm,
            !empty($bottomEls) || !empty($adjBandHtml)
        );
        $totalPages = max(1, count($pagesSpec));

        $pageSizeRule = "{$pw}mm {$ph}mm";
        $rootId = 'cid_root_' . substr(md5(uniqid('', true)), 0, 8);
        $containerAttrs = sprintf(
            'id="%s" class="cid-invoice-root print-container cid-paged-root" data-pdf-width-mm="%s" data-pdf-height-mm="%s" data-pdf-orientation="%s" data-is-thermal="0" data-paged="1" data-margin-bottom-mm="%s" data-bottom-gap-mm="%s" data-total-pages="%d"',
            $rootId,
            $pw,
            $ph,
            htmlspecialchars($orientation, ENT_QUOTES, 'UTF-8'),
            $marginBottomMm,
            $bottomGapMm,
            $totalPages
        );

        $html = '';
        $html .= "<style>\n";
        $html .= "@page { size: {$pageSizeRule}; margin: 0; }\n";
        $html .= ".cid-invoice-root.cid-paged-root {\n";
        $html .= "    width: {$pw}mm;\n";
        $html .= "    margin: 0 auto;\n";
        $html .= "    padding: 0;\n";
        $html .= "    background: transparent;\n";
        $html .= "    color: #0f172a;\n";
        $html .= "    box-sizing: border-box;\n";
        $html .= "    display: flex;\n";
        $html .= "    flex-direction: column;\n";
        $html .= "    align-items: center;\n";
        $html .= "    gap: 16px;\n";
        $html .= "    -webkit-print-color-adjust: exact !important;\n";
        $html .= "    print-color-adjust: exact !important;\n";
        $html .= "}\n";
        $html .= ".cid-page {\n";
        $html .= "    width: {$pw}mm;\n";
        $html .= "    height: {$ph}mm;\n";
        $html .= "    min-height: {$ph}mm;\n";
        $html .= "    max-height: {$ph}mm;\n";
        $html .= "    margin: 0 auto;\n";
        $html .= "    padding: 0 0 {$marginBottomMm}mm 0;\n";
        $html .= "    background: {$bgColor};\n";
        $html .= "    color: #0f172a;\n";
        $html .= "    box-sizing: border-box;\n";
        $html .= "    position: relative;\n";
        $html .= "    overflow: hidden;\n";
        $html .= "    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.30);\n";
        $html .= "    -webkit-print-color-adjust: exact !important;\n";
        $html .= "    print-color-adjust: exact !important;\n";
        $html .= "}\n";
        $html .= ".cid-band { position: relative; width: 100%; box-sizing: border-box; flex-shrink: 0; }\n";
        $html .= ".cid-band-bottom { page-break-inside: avoid; break-inside: avoid; margin-top: {$bottomGapMm}mm; }\n";
        $html .= ".cid-el { position: absolute; box-sizing: border-box; overflow: hidden; line-height: 1.25; }\n";
        $html .= ".cid-table-band { width: 100%; box-sizing: border-box; }\n";
        $html .= ".cid-items-table { border-collapse: collapse; table-layout: fixed; }\n";
        $html .= ".cid-items-table thead { display: table-header-group; }\n";
        $html .= ".cid-items-table tr { page-break-inside: avoid; break-inside: avoid; }\n";
        $html .= ".cid-items-table th, .cid-items-table td { box-sizing: border-box; word-wrap: break-word; overflow-wrap: break-word; vertical-align: top; }\n";
        $html .= "@media print {\n";
        $html .= "    html, body, body.print-preview-body { width: {$pw}mm !important; min-width: 0 !important; margin: 0 !important; padding: 0 !important; background: #ffffff !important; }\n";
        $html .= "    #invoiceScalerContainer, #invoiceBoxWrapper, .print-preview-wrapper, .invoice-scaler-container, .invoice-box-wrapper { width: {$pw}mm !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important; background: #ffffff !important; display: block !important; }\n";
        $html .= "    .cid-invoice-root.print-container.cid-paged-root {\n";
        $html .= "        width: {$pw}mm !important; max-width: {$pw}mm !important; min-width: {$pw}mm !important;\n";
        $html .= "        height: auto !important; min-height: 0 !important; max-height: none !important;\n";
        $html .= "        margin: 0 !important; padding: 0 !important; gap: 0 !important;\n";
        $html .= "        background: #ffffff !important; box-shadow: none !important;\n";
        $html .= "        display: block !important;\n";
        $html .= "        page-break-after: auto !important; page-break-inside: auto !important; page-break-before: auto !important;\n";
        $html .= "    }\n";
        $html .= "    .cid-page {\n";
        $html .= "        width: {$pw}mm !important; max-width: {$pw}mm !important; min-width: {$pw}mm !important;\n";
        $html .= "        height: {$ph}mm !important; min-height: {$ph}mm !important; max-height: {$ph}mm !important;\n";
        $html .= "        margin: 0 !important; padding: 0 0 {$marginBottomMm}mm 0 !important;\n";
        $html .= "        box-shadow: none !important; border: none !important; overflow: hidden !important;\n";
        $html .= "        page-break-after: always !important; break-after: page !important;\n";
        $html .= "        page-break-inside: avoid !important; break-inside: avoid !important;\n";
        $html .= "    }\n";
        $html .= "    .cid-page:last-child {\n";
        $html .= "        page-break-after: auto !important; break-after: auto !important;\n";
        $html .= "    }\n";
        $html .= "}\n";
        $html .= "</style>\n";

        $html .= "<div {$containerAttrs}>\n";
        foreach ($pagesSpec as $idx => $pg) {
            $pageNum = $idx + 1;
            $html .= "  <div class=\"cid-page\" data-page-number=\"{$pageNum}\" data-total-pages=\"{$totalPages}\">\n";

            // 1. Complete Invoice Header repeated on EVERY page
            $html .= "    <div class=\"cid-band cid-band-top\" style=\"height: {$topBandHeight}mm;\">\n";
            foreach ($topEls as $el) {
                $html .= self::renderElement($el, $ctx, 0.0, $isPreview, $pageNum, $totalPages);
            }
            $html .= "    </div>\n";

            // 2. Item Table slice with repeating column headings (rendered when page carries items, or empty-items placeholder on page 1)
            if ($tableEl !== null && (!empty($pg['items']) || !empty($pg['show_empty_table']))) {
                $html .= self::renderItemTableBand($tableEl, $ctx, $pg['items'], (int)$pg['start_sr_no']);
            }

            // 3. Totals & Footer Band on the final page (moved cleanly to its own page with full header if insufficient space remains)
            if (!empty($pg['has_footer']) && (!empty($bottomEls) || $adjBandHtml !== '')) {
                $html .= "    <div class=\"cid-band cid-band-bottom\" style=\"height: {$safeBottomH}mm;\">\n";
                if ($adjBandHtml !== '') {
                    $html .= $adjBandHtml;
                }
                foreach ($bottomEls as $el) {
                    $html .= self::renderElement($el, $ctx, $bottomBandStartY - $adjBandHeightMm, $isPreview, $pageNum, $totalPages);
                }
                $html .= "    </div>\n";
            }

            $html .= "  </div>\n";
        }
        $html .= "</div>\n";

        // Attach idempotent pixel-exact DOM repaginator so actual browser row-wrapping heights match 1:1
        $html .= self::buildClientPaginatorScript($rootId);
        return $html;
    }

    /**
     * Server-side physical-mm pagination for A4 / A5 / Custom paper sheets.
     * Guarantees every page carries the full invoice header + table headings, never clips a row,
     * and moves the complete totals/footer block to a fresh page with header if space is insufficient.
     */
    private static function buildPaginatedPagesSpec(
        ?array $tableEl,
        array $ctx,
        float $paperHeightMm,
        float $marginBottomMm,
        float $topBandHeightMm,
        float $footerHeightMm,
        float $bottomGapMm,
        bool $hasFooter
    ): array {
        if ($tableEl === null) {
            return [[
                'items' => [],
                'start_sr_no' => 1,
                'show_empty_table' => false,
                'has_footer' => $hasFooter,
            ]];
        }

        $items = is_array($ctx['items'] ?? null) ? array_values($ctx['items']) : [];
        $usableH = max(40.0, $paperHeightMm - $marginBottomMm - 1.5);

        if (empty($items)) {
            $emptyTableH = 16.0;
            $rem = $usableH - $topBandHeightMm - $emptyTableH;
            if (!$hasFooter || $rem >= ($footerHeightMm + $bottomGapMm)) {
                return [[
                    'items' => [],
                    'start_sr_no' => 1,
                    'show_empty_table' => true,
                    'has_footer' => $hasFooter,
                ]];
            }
            return [
                ['items' => [], 'start_sr_no' => 1, 'show_empty_table' => true, 'has_footer' => false],
                ['items' => [], 'start_sr_no' => 1, 'show_empty_table' => false, 'has_footer' => true],
            ];
        }

        $tc = is_array($tableEl['table_config'] ?? null) ? $tableEl['table_config'] : [];
        $hdrFs = (float)($tc['header_font_size'] ?? 8.5);
        $rowFs = (float)($tc['row_font_size'] ?? 8.5);
        $pad = (float)($tc['cell_padding'] ?? 2.0);
        $bw = (float)($tc['border_width'] ?? 0.3);
        $tableWidthMm = max(40.0, (float)($tableEl['w_mm'] ?? 186.0));

        // Resolve visible columns to estimate text wrapping accurately
        $isGst = !empty($ctx['is_gst']);
        $allCols = is_array($tc['columns'] ?? null) ? $tc['columns'] : CustomInvoiceDesignService::getTableColumnLibrary();
        $visibleCols = [];
        foreach ($allCols as $c) {
            if (empty($c['visible'])) continue;
            if (!$isGst && in_array($c['key'], ['hsn_sac', 'gst_percent', 'cgst', 'sgst', 'igst'], true)) continue;
            $visibleCols[] = $c;
        }
        $sumW = max(1.0, array_sum(array_map(fn($c) => max(1.0, (float)($c['width_pct'] ?? 10)), $visibleCols)));
        $itemNameWidthMm = $tableWidthMm * 0.35;
        foreach ($visibleCols as $vc) {
            if (($vc['key'] ?? '') === 'item_name') {
                $itemNameWidthMm = $tableWidthMm * (max(1.0, (float)($vc['width_pct'] ?? 30)) / $sumW);
                break;
            }
        }

        // Convert pt -> mm (1pt = 0.3528mm), line-height ~1.3
        $hdrLineMm = $hdrFs * 0.3528 * 1.3;
        $theadHeightMm = $hdrLineMm + ($pad * 2.0) + ($bw * 2.0) + 1.0;

        $rowLineMm = $rowFs * 0.3528 * 1.35;
        $avgCharWidthMm = max(1.2, $rowFs * 0.3528 * 0.58);
        $charsPerLine = max(12, (int)floor(max(10.0, $itemNameWidthMm - ($pad * 2.0)) / $avgCharWidthMm));

        $availForRowsMm = max(25.0, $usableH - $topBandHeightMm - $theadHeightMm);

        $pages = [];
        $currentItems = [];
        $currentStartSr = 1;
        $usedRowsMm = 0.0;

        foreach ($items as $idx => $it) {
            $nameText = trim((string)($it['item_name'] ?? $it['name'] ?? ''));
            $lines = max(1, (int)ceil(max(1, mb_strlen($nameText)) / $charsPerLine));
            if (str_contains($nameText, "\n")) {
                $lines = max($lines, substr_count($nameText, "\n") + 1);
            }
            $rowMm = ($lines * $rowLineMm) + ($pad * 2.0) + $bw + 0.55;

            if (!empty($currentItems) && ($usedRowsMm + $rowMm) > $availForRowsMm) {
                $pages[] = [
                    'items' => $currentItems,
                    'start_sr_no' => $currentStartSr,
                    'show_empty_table' => false,
                    'has_footer' => false,
                    '_used_rows_mm' => $usedRowsMm,
                ];
                $currentItems = [];
                $currentStartSr = $idx + 1;
                $usedRowsMm = 0.0;
            }

            $currentItems[] = $it;
            $usedRowsMm += $rowMm;
        }

        if (!empty($currentItems)) {
            $pages[] = [
                'items' => $currentItems,
                'start_sr_no' => $currentStartSr,
                'show_empty_table' => false,
                'has_footer' => false,
                '_used_rows_mm' => $usedRowsMm,
            ];
        }

        // Attach footer to last page if it fits cleanly; otherwise create a dedicated final page with complete header
        if ($hasFooter && !empty($pages)) {
            $lastIdx = count($pages) - 1;
            $usedOnLast = $topBandHeightMm + $theadHeightMm + (float)$pages[$lastIdx]['_used_rows_mm'];
            $remOnLast = $usableH - $usedOnLast;
            if ($remOnLast >= ($footerHeightMm + $bottomGapMm)) {
                $pages[$lastIdx]['has_footer'] = true;
            } else {
                $pages[] = [
                    'items' => [],
                    'start_sr_no' => count($items) + 1,
                    'show_empty_table' => false,
                    'has_footer' => true,
                    '_used_rows_mm' => 0.0,
                ];
            }
        }

        return $pages;
    }

    /**
     * Lightweight, zero-dependency, pixel-exact DOM repaginator for paged custom invoices.
     * Runs once after layout so actual rendered row heights (multi-line wraps, custom fonts)
     * determine exact A4 page breaks with repeating invoice header & table column headings.
     */
    private static function buildClientPaginatorScript(string $rootId): string
    {
        $jsRootId = json_encode($rootId);
        return <<<HTML
<script>
(function () {
    if (!window.cidPaginateCustomInvoice) {
        window.cidPaginateCustomInvoice = function (root) {
            if (!root || root.dataset.paged !== '1' || root.dataset.isThermal === '1') return;
            var existingPages = Array.prototype.slice.call(root.querySelectorAll(':scope > .cid-page'));
            if (!existingPages.length) return;

            var firstPage = existingPages[0];
            var pageRect = firstPage.getBoundingClientRect();
            // Skip if hidden (e.g., inside closed modal) — server-side pagination remains intact
            if (!pageRect || pageRect.height < 50) return;

            var paperHMm = parseFloat(root.dataset.pdfHeightMm || '297') || 297;
            var marginBottomMm = parseFloat(root.dataset.marginBottomMm || '8') || 8;
            var bottomGapMm = parseFloat(root.dataset.bottomGapMm || '3') || 3;
            var pxPerMm = pageRect.height / paperHMm;
            if (!pxPerMm || !isFinite(pxPerMm)) return;

            var usableHeightPx = pageRect.height - (marginBottomMm * pxPerMm) - 2;

            var headerTpl = firstPage.querySelector(':scope > .cid-band-top');
            var headerH = headerTpl ? headerTpl.getBoundingClientRect().height : 0;

            var footerEl = root.querySelector('.cid-band-bottom');
            var footerH = footerEl ? footerEl.getBoundingClientRect().height : 0;
            var bottomGapPx = bottomGapMm * pxPerMm;

            // Gather table template and every rendered item row + its exact measured pixel height
            var firstTableBand = root.querySelector('.cid-table-band');
            var allRowItems = [];
            var theadH = 0;
            var hasRealRows = false;

            if (firstTableBand) {
                var firstThead = firstTableBand.querySelector('thead');
                if (firstThead) {
                    theadH = firstThead.getBoundingClientRect().height;
                }
                existingPages.forEach(function (pg) {
                    var trs = pg.querySelectorAll('.cid-items-table tbody tr');
                    Array.prototype.forEach.call(trs, function (tr) {
                        var h = tr.getBoundingClientRect().height;
                        if (h <= 0) h = 22;
                        if (!tr.hasAttribute('data-cid-empty-row')) {
                            hasRealRows = true;
                        }
                        allRowItems.push({ el: tr, height: h });
                    });
                });
            }

            if (!firstTableBand || (!hasRealRows && allRowItems.length <= 1)) {
                // Single-page or empty-table invoice: still verify footer fits cleanly
                var singleRem = usableHeightPx - headerH - theadH - (allRowItems[0] ? allRowItems[0].height : 0);
                if (footerEl && existingPages.length === 1 && singleRem < (footerH + bottomGapPx)) {
                    var pg2 = document.createElement('div');
                    pg2.className = 'cid-page';
                    if (headerTpl) pg2.appendChild(headerTpl.cloneNode(true));
                    pg2.appendChild(footerEl);
                    root.appendChild(pg2);
                }
                updatePageNumbers(root);
                return;
            }

            // Build clean empty table shell (with full thead, widths, styling) for cloning per page
            var tableShell = firstTableBand.cloneNode(true);
            var shellTbody = tableShell.querySelector('tbody');
            if (shellTbody) shellTbody.innerHTML = '';

            var availForRows = Math.max(40, usableHeightPx - headerH - theadH);
            var pageBuckets = [];
            var currentBucket = [];
            var usedRowsH = 0;

            for (var i = 0; i < allRowItems.length; i++) {
                var item = allRowItems[i];
                if (currentBucket.length > 0 && (usedRowsH + item.height) > availForRows) {
                    pageBuckets.push({ rows: currentBucket, rowsH: usedRowsH, hasFooter: false });
                    currentBucket = [];
                    usedRowsH = 0;
                }
                currentBucket.push(item.el);
                usedRowsH += item.height;
            }
            if (currentBucket.length > 0) {
                pageBuckets.push({ rows: currentBucket, rowsH: usedRowsH, hasFooter: false });
            }

            if (footerEl) {
                var lastBucket = pageBuckets[pageBuckets.length - 1];
                var usedLast = headerH + theadH + lastBucket.rowsH;
                var remLast = usableHeightPx - usedLast;
                if (remLast >= (footerH + bottomGapPx)) {
                    lastBucket.hasFooter = true;
                } else {
                    pageBuckets.push({ rows: [], rowsH: 0, hasFooter: true });
                }
            }

            var headerCloneSource = headerTpl ? headerTpl.cloneNode(true) : null;
            var frag = document.createDocumentFragment();
            var totalPages = pageBuckets.length;

            for (var p = 0; p < totalPages; p++) {
                var b = pageBuckets[p];
                var pageDiv = document.createElement('div');
                pageDiv.className = 'cid-page';
                pageDiv.dataset.pageNumber = String(p + 1);
                pageDiv.dataset.totalPages = String(totalPages);

                if (headerCloneSource) {
                    pageDiv.appendChild(headerCloneSource.cloneNode(true));
                }

                if (b.rows.length > 0) {
                    var tblBand = tableShell.cloneNode(true);
                    var tb = tblBand.querySelector('tbody');
                    for (var r = 0; r < b.rows.length; r++) {
                        tb.appendChild(b.rows[r]);
                    }
                    pageDiv.appendChild(tblBand);
                }

                if (b.hasFooter && footerEl) {
                    pageDiv.appendChild(footerEl);
                }

                frag.appendChild(pageDiv);
            }

            root.innerHTML = '';
            root.appendChild(frag);
            root.dataset.totalPages = String(totalPages);
            updatePageNumbers(root);
        };

        function updatePageNumbers(root) {
            var pages = root.querySelectorAll(':scope > .cid-page');
            var total = pages.length || 1;
            root.dataset.totalPages = String(total);
            Array.prototype.forEach.call(pages, function (pg, idx) {
                var pNo = idx + 1;
                pg.dataset.pageNumber = String(pNo);
                pg.dataset.totalPages = String(total);
                var pnEls = pg.querySelectorAll('[data-cid-page-number="1"]');
                Array.prototype.forEach.call(pnEls, function (el) {
                    var pre = el.getAttribute('data-prefix') || '';
                    var suf = el.getAttribute('data-suffix') || '';
                    var span = el.querySelector('span');
                    var label = pre + 'Page ' + pNo + ' of ' + total + suf;
                    if (span) span.textContent = label;
                    else el.textContent = label;
                });
            });
        }
    }

    function runPagination() {
        var el = document.getElementById({$jsRootId});
        if (el && typeof window.cidPaginateCustomInvoice === 'function') {
            window.cidPaginateCustomInvoice(el);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runPagination);
    } else {
        setTimeout(runPagination, 0);
    }
    window.addEventListener('load', runPagination);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(runPagination).catch(function () {});
    }
})();
</script>
HTML;
    }

    /**
     * Dynamically updates `@page { size: <width>mm <measured-height>mm; margin: 0; }`
     * so Windows POS thermal printer drivers (Epson, Xprinter, TVS, Rugtek, POS-80, etc.)
     * end the physical page right below the footer and trigger the hardware auto-cutter cleanly.
     */
    private static function buildThermalAutoCutScript(string $rootId, float $paperWidthMm): string
    {
        $jsRootId = json_encode($rootId);
        $jsWidth = json_encode($paperWidthMm);
        return <<<HTML
<script>
(function () {
    if (!window.cidApplyThermalPageSize) {
        window.cidApplyThermalPageSize = function (root) {
            if (!root || root.dataset.isThermal !== '1' || root.dataset.autoCut !== '1') return;
            var wMm = parseFloat(root.dataset.pdfWidthMm || {$jsWidth}) || 80;
            var rect = root.getBoundingClientRect();
            var contentPx = Math.max(root.scrollHeight || 0, rect ? rect.height : 0);
            if (!contentPx || contentPx < 40) return;
            // Convert CSS px (96 dpi) to exact physical mm + small 2mm safety clearance for cutter blade
            var heightMm = Math.max(50, Math.ceil((contentPx * 25.4 / 96) + 2));
            var styleEl = document.getElementById('cidThermalPageStyle');
            if (!styleEl) {
                styleEl = document.createElement('style');
                styleEl.id = 'cidThermalPageStyle';
                document.head.appendChild(styleEl);
            }
            styleEl.textContent = '@page { size: ' + wMm + 'mm ' + heightMm + 'mm; margin: 0; }';
            root.dataset.computedHeightMm = String(heightMm);
        };
    }

    function applyCutSize() {
        var el = document.getElementById({$jsRootId});
        if (el && typeof window.cidApplyThermalPageSize === 'function') {
            window.cidApplyThermalPageSize(el);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyCutSize);
    } else {
        setTimeout(applyCutSize, 0);
    }
    window.addEventListener('load', applyCutSize);
    window.addEventListener('beforeprint', applyCutSize);
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(applyCutSize).catch(function () {});
    }
})();
</script>
HTML;
    }

    /**
     * Render compact bill-level adjustments strip right above the footer totals (outputs empty string when none exist).
     */
    private static function renderBillAdjustmentsBand(array $rows, array $ctx, ?array $tableEl, float $pw, array $margins): string
    {
        if (empty($rows)) {
            return '';
        }
        $currency = (string)($ctx['currency'] ?? '₹');
        $x = $tableEl !== null ? (float)$tableEl['x_mm'] : (float)($margins['left'] ?? 8.0);
        $w = $tableEl !== null ? (float)$tableEl['w_mm'] : max(40.0, $pw - ($x * 2));
        $out = "      <div style=\"position:absolute;left:{$x}mm;top:0;width:{$w}mm;box-sizing:border-box;\">\n";
        $out .= "        <table style=\"width:100%;border-collapse:collapse;font-family:'Segoe UI',Arial,sans-serif;font-size:8pt;\">\n";
        foreach ($rows as $ba) {
            $isAdd = ($ba['nature'] ?? '') === 'addition';
            $sign = $isAdd ? '+' : '−';
            $col = $isAdd ? '#15803d' : '#b91c1c';
            $lbl = (string)($ba['adjustment_name'] ?? 'Adjustment');
            if (($ba['input_mode'] ?? '') === 'percent' && (float)($ba['percentage'] ?? 0) > 0) {
                $lbl .= ' (' . rtrim(rtrim(number_format((float)$ba['percentage'], 2), '0'), '.') . '%)';
            }
            $lbl .= $isAdd ? ' (Add)' : ' (Less)';
            $amtTxt = $sign . ' ' . $currency . ' ' . self::formatNumber((float)($ba['amount'] ?? 0), 'indian');
            $escLbl = htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8');
            $escAmt = htmlspecialchars($amtTxt, ENT_QUOTES, 'UTF-8');
            $out .= "          <tr><td style=\"text-align:right;padding:0.6mm 2mm;color:#334155;border-bottom:0.2mm solid #e2e8f0;\">{$escLbl}:</td>"
                  . "<td style=\"width:36mm;text-align:right;padding:0.6mm 1.5mm;font-weight:700;color:{$col};border-bottom:0.2mm solid #e2e8f0;\">{$escAmt}</td></tr>\n";
        }
        $out .= "        </table>\n      </div>\n";
        return $out;
    }

    private static function computeBandHeight(array $els, float $minHeight): float
    {
        $maxY = 0.0;
        foreach ($els as $el) {
            $b = (float)$el['y_mm'] + (float)$el['h_mm'];
            if ($b > $maxY) {
                $maxY = $b;
            }
        }
        return max($minHeight, $maxY + 4.0);
    }

    private static function renderElement(array $el, array $ctx, float $yOffsetMm, bool $isPreview, int $pageNum = 1, int $totalPages = 1): string
    {
        $type = (string)$el['type'];
        $x = (float)$el['x_mm'];
        $y = max(0.0, round((float)$el['y_mm'] - $yOffsetMm, 2));
        $w = (float)$el['w_mm'];
        $h = (float)$el['h_mm'];
        $z = (int)($el['z_index'] ?? 1);

        $baseStyle = "left:{$x}mm;top:{$y}mm;width:{$w}mm;height:{$h}mm;z-index:{$z};";

        // Shapes
        if ($type === 'line_h') {
            $bw = max(0.2, (float)($el['border_width'] ?? 0.4));
            $bs = ($el['border_style'] ?? 'solid') === 'none' ? 'solid' : $el['border_style'];
            $bc = $el['border_color'] ?? '#0f172a';
            return "    <div class=\"cid-el\" style=\"{$baseStyle}border-top:{$bw}mm {$bs} {$bc};\"></div>\n";
        }
        if ($type === 'line_v') {
            $bw = max(0.2, (float)($el['border_width'] ?? 0.4));
            $bs = ($el['border_style'] ?? 'solid') === 'none' ? 'solid' : $el['border_style'];
            $bc = $el['border_color'] ?? '#0f172a';
            return "    <div class=\"cid-el\" style=\"{$baseStyle}border-left:{$bw}mm {$bs} {$bc};\"></div>\n";
        }

        $bgStyle = empty($el['bg_transparent']) ? "background:{$el['bg_color']};" : 'background:transparent;';
        $borderStyle = '';
        if (($el['border_style'] ?? 'none') !== 'none' && (float)($el['border_width'] ?? 0) > 0) {
            $borderStyle = "border:{$el['border_width']}mm {$el['border_style']} {$el['border_color']};";
        }
        $radiusStyle = (float)($el['border_radius'] ?? 0) > 0 ? "border-radius:{$el['border_radius']}mm;" : '';
        $padStyle = (float)($el['padding'] ?? 0) > 0 ? "padding:{$el['padding']}mm;" : '';

        if ($type === 'rectangle') {
            return "    <div class=\"cid-el\" style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}\"></div>\n";
        }

        // Media & QR elements
        if ($type === 'company_logo') {
            $url = (string)($ctx['logo_url'] ?? '');
            if ($url === '') {
                return '';
            }
            $escUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            return "    <div class=\"cid-el\" style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}{$padStyle}display:flex;align-items:center;justify-content:center;\">"
                 . "<img src=\"{$escUrl}\" alt=\"Logo\" style=\"max-width:100%;max-height:100%;object-fit:contain;\">"
                 . "</div>\n";
        }

        if ($type === 'signature') {
            $url = (string)($ctx['signature_url'] ?? '');
            if ($url === '') {
                return '';
            }
            $escUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            return "    <div class=\"cid-el\" style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}{$padStyle}display:flex;align-items:center;justify-content:center;\">"
                 . "<img src=\"{$escUrl}\" alt=\"Signature\" style=\"max-width:100%;max-height:100%;object-fit:contain;\">"
                 . "</div>\n";
        }

        if ($type === 'image') {
            $dataUri = (string)($el['image_data'] ?? '');
            if ($dataUri === '') {
                return '';
            }
            $escUri = htmlspecialchars($dataUri, ENT_QUOTES, 'UTF-8');
            return "    <div class=\"cid-el\" style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}{$padStyle}display:flex;align-items:center;justify-content:center;\">"
                 . "<img src=\"{$escUri}\" alt=\"Image\" style=\"max-width:100%;max-height:100%;object-fit:contain;\">"
                 . "</div>\n";
        }

        if ($type === 'upi_qr' || $type === 'qr_code') {
            $payload = $type === 'upi_qr'
                ? (string)($ctx['upi_uri'] ?? '')
                : (trim((string)($el['qr_value'] ?? '')) !== '' ? trim((string)$el['qr_value']) : (string)($ctx['public_url'] ?? ($ctx['fields']['invoice.invoice_number'] ?? '')));
            if ($payload === '') {
                if ($isPreview && $type === 'upi_qr') {
                    $payload = 'upi://pay?pa=demo@upi&pn=MYSLIP&am=100.00&cu=INR';
                } else {
                    return '';
                }
            }
            try {
                $qrDataUri = QrCodeService::generateDataUri($payload, 240, 2);
            } catch (\Throwable $e) {
                return '';
            }
            $escQr = htmlspecialchars($qrDataUri, ENT_QUOTES, 'UTF-8');
            return "    <div class=\"cid-el\" style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}{$padStyle}display:flex;align-items:center;justify-content:center;\">"
                 . "<img class=\"cid-qr-img\" src=\"{$escQr}\" alt=\"QR Code\" style=\"width:100%;height:100%;object-fit:contain;display:block;\">"
                 . "</div>\n";
        }

        // Text / Field / Page Number elements
        $displayText = '';
        $extraAttrs = '';
        if ($type === 'static_text') {
            $displayText = (string)($el['text'] ?? '');
        } elseif ($type === 'page_number') {
            $pre = (string)($el['prefix'] ?? '');
            $suf = (string)($el['suffix'] ?? '');
            $displayText = $pre . "Page {$pageNum} of {$totalPages}" . $suf;
            $extraAttrs = ' data-cid-page-number="1" data-prefix="' . htmlspecialchars($pre, ENT_QUOTES, 'UTF-8') . '" data-suffix="' . htmlspecialchars($suf, ENT_QUOTES, 'UTF-8') . '"';
        } else {
            $binding = (string)($el['binding'] ?? '');
            $val = trim((string)($ctx['fields'][$binding] ?? ''));
            if ($val === '') {
                // Skip empty optional fields (e.g., IGST on intrastate, GSTIN on Non-GST) cleanly
                return '';
            }
            $displayText = ((string)($el['prefix'] ?? '')) . $val . ((string)($el['suffix'] ?? ''));
        }

        $ff = htmlspecialchars((string)$el['font_family'], ENT_QUOTES, 'UTF-8');
        $fs = (float)$el['font_size'];
        $fw = !empty($el['bold']) ? '700' : '400';
        $fst = !empty($el['italic']) ? 'italic' : 'normal';
        $td = !empty($el['underline']) ? 'underline' : 'none';
        $align = (string)$el['align'];
        $valign = (string)($el['valign'] ?? 'top');
        $justify = match ($align) {
            'center' => 'center',
            'right' => 'flex-end',
            default => 'flex-start',
        };
        $alignItems = match ($valign) {
            'middle' => 'center',
            'bottom' => 'flex-end',
            default => 'flex-start',
        };
        $wrapCss = !empty($el['wrap'])
            ? 'white-space:pre-wrap;word-break:break-word;'
            : 'white-space:nowrap;text-overflow:ellipsis;';

        $ffFallback = in_array((string)$el['font_family'], ['Courier New', 'Consolas'], true) ? 'monospace' : 'sans-serif';
        $textStyle = "font-family:'{$ff}',{$ffFallback};font-size:{$fs}pt;font-weight:{$fw};font-style:{$fst};text-decoration:{$td};color:{$el['color']};text-align:{$align};display:flex;align-items:{$alignItems};justify-content:{$justify};";
        $safeText = htmlspecialchars($displayText, ENT_QUOTES, 'UTF-8');

        return "    <div class=\"cid-el\"{$extraAttrs} style=\"{$baseStyle}{$bgStyle}{$borderStyle}{$radiusStyle}{$padStyle}{$textStyle}\">"
             . "<span style=\"width:100%;overflow:hidden;{$wrapCss}\">{$safeText}</span>"
             . "</div>\n";
    }

    private static function renderItemTableBand(array $tableEl, array $ctx, ?array $overrideItems = null, int $startSrNo = 1): string
    {
        $tc = is_array($tableEl['table_config'] ?? null) ? $tableEl['table_config'] : [];
        $x = (float)$tableEl['x_mm'];
        $w = (float)$tableEl['w_mm'];
        $ff = htmlspecialchars((string)($tableEl['font_family'] ?? 'Segoe UI'), ENT_QUOTES, 'UTF-8');
        $hdrBg = (string)($tc['header_bg'] ?? '#1e293b');
        $hdrCol = (string)($tc['header_color'] ?? '#ffffff');
        $hdrFs = (float)($tc['header_font_size'] ?? 8.5);
        $hdrFw = (!array_key_exists('header_bold', $tc) || !empty($tc['header_bold'])) ? '700' : '400';
        $hdrFst = !empty($tc['header_italic']) ? 'italic' : 'normal';
        $rowFs = (float)($tc['row_font_size'] ?? 8.5);
        $rowFw = !empty($tc['row_bold']) ? '700' : '400';
        $rowFst = !empty($tc['row_italic']) ? 'italic' : 'normal';
        $rowCol = (string)($tc['row_color'] ?? '#0f172a');
        $bStyle = strtolower((string)($tc['border_style'] ?? 'solid'));
        $bCol = (string)($tc['border_color'] ?? '#cbd5e1');
        $bW = array_key_exists('border_width', $tc) ? (float)$tc['border_width'] : 0.3;
        $pad = (float)($tc['cell_padding'] ?? 2.0);
        $striped = !empty($tc['striped_rows']);
        $numFmt = (string)($tc['number_format'] ?? 'indian');
        $layoutMode = strtolower((string)($tc['layout_mode'] ?? 'standard'));
        $isGst = !empty($ctx['is_gst']);

        // ── COMPACT 2-LINE THERMAL RECEIPT MODE (ITEM | PRICE, indented qty × rate) ──
        if ($layoutMode === 'thermal_compact') {
            $allCols = is_array($tc['columns'] ?? null) ? $tc['columns'] : [];
            $itemLabel = 'ITEM';
            $priceLabel = 'PRICE';
            foreach ($allCols as $c) {
                if (($c['key'] ?? '') === 'item_name' && trim((string)($c['label'] ?? '')) !== '') {
                    $itemLabel = trim((string)$c['label']);
                } elseif (($c['key'] ?? '') === 'item_total' && trim((string)($c['label'] ?? '')) !== '') {
                    $priceLabel = trim((string)$c['label']);
                }
            }
            $ruleStyle = ($bStyle !== 'none' && $bW > 0) ? "{$bW}mm {$bStyle} {$bCol}" : '0.3mm dashed #000000';
            $escItemLbl = htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8');
            $escPriceLbl = htmlspecialchars($priceLabel, ENT_QUOTES, 'UTF-8');
            $subFs = max(5.5, round($rowFs - 1.0, 1));

            $out = "    <div class=\"cid-table-band\" style=\"padding-left:{$x}mm;\">\n";
            $out .= "      <table class=\"cid-items-table cid-items-thermal-compact\" style=\"width:{$w}mm;font-family:'{$ff}',monospace;border:none;border-collapse:collapse;\">\n";
            $out .= "        <thead style=\"display:table-row-group;\">\n";
            $out .= "          <tr>\n";
            $out .= "            <th style=\"width:68%;background:{$hdrBg};color:{$hdrCol};font-size:{$hdrFs}pt;font-weight:{$hdrFw};font-style:{$hdrFst};text-align:left;padding:{$pad}mm 0;border:none;border-top:{$ruleStyle};border-bottom:{$ruleStyle};\">{$escItemLbl}</th>\n";
            $out .= "            <th style=\"width:32%;background:{$hdrBg};color:{$hdrCol};font-size:{$hdrFs}pt;font-weight:{$hdrFw};font-style:{$hdrFst};text-align:right;padding:{$pad}mm 0;border:none;border-top:{$ruleStyle};border-bottom:{$ruleStyle};\">{$escPriceLbl}</th>\n";
            $out .= "          </tr>\n";
            $out .= "        </thead>\n";
            $out .= "        <tbody>\n";

            $items = $overrideItems !== null ? $overrideItems : ($ctx['items'] ?? []);
            if (empty($items)) {
                $out .= "          <tr data-cid-empty-row=\"1\"><td colspan=\"2\" style=\"text-align:center;font-size:{$rowFs}pt;padding:3mm 0;color:#475569;border:none;\">No line items</td></tr>\n";
            } else {
                foreach ($items as $it) {
                    $name = htmlspecialchars((string)($it['item_name'] ?? $it['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $qty = (float)($it['quantity'] ?? 0);
                    $qtyStr = (floor($qty) == $qty) ? (string)(int)$qty : rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
                    $rateStr = self::formatNumber((float)($it['rate'] ?? 0), $numFmt);
                    $amtStr = self::formatNumber((float)($it['total_amount'] ?? 0), $numFmt);
                    $out .= "          <tr>\n";
                    $out .= "            <td style=\"font-size:{$rowFs}pt;font-weight:{$rowFw};font-style:{$rowFst};color:{$rowCol};text-align:left;padding:{$pad}mm 1mm 0.2mm 0;border:none;\">{$name}</td>\n";
                    $out .= "            <td style=\"font-size:{$rowFs}pt;font-weight:{$rowFw};font-style:{$rowFst};color:{$rowCol};text-align:right;padding:{$pad}mm 0 0.2mm 0;border:none;white-space:nowrap;\">{$amtStr}</td>\n";
                    $out .= "          </tr>\n";
                    $out .= "          <tr>\n";
                    $out .= "            <td colspan=\"2\" style=\"font-size:{$subFs}pt;font-weight:400;color:#475569;text-align:left;padding:0 0 {$pad}mm 3.5mm;border:none;\">{$qtyStr} x {$rateStr}</td>\n";
                    $out .= "          </tr>\n";
                }
            }
            $out .= "        </tbody>\n      </table>\n    </div>\n";
            return $out;
        }

        $allCols = is_array($tc['columns'] ?? null) ? $tc['columns'] : CustomInvoiceDesignService::getTableColumnLibrary();
        $visibleCols = [];
        foreach ($allCols as $c) {
            if (empty($c['visible'])) continue;
            // Hide GST-specific columns automatically when company is in Non-GST mode
            if (!$isGst && in_array($c['key'], ['hsn_sac', 'gst_percent', 'cgst', 'sgst', 'igst'], true)) {
                continue;
            }
            $visibleCols[] = $c;
        }
        if (empty($visibleCols)) {
            $visibleCols = [
                ['key' => 'sr_no', 'label' => '#', 'width_pct' => 8, 'align' => 'center'],
                ['key' => 'item_name', 'label' => 'Item', 'width_pct' => 48, 'align' => 'left'],
                ['key' => 'quantity', 'label' => 'Qty', 'width_pct' => 14, 'align' => 'center'],
                ['key' => 'rate', 'label' => 'Rate', 'width_pct' => 15, 'align' => 'right'],
                ['key' => 'item_total', 'label' => 'Total', 'width_pct' => 15, 'align' => 'right'],
            ];
        }

        // Normalize visible column widths so they cleanly sum to 100%
        $sumW = array_sum(array_map(fn($c) => max(1.0, (float)($c['width_pct'] ?? 10)), $visibleCols));
        $borderCss = ($bStyle !== 'none' && $bW > 0) ? "border:{$bW}mm {$bStyle} {$bCol};" : 'border:none;';
        $repeatCss = !empty($tc['repeat_header']) ? 'display:table-header-group;' : 'display:table-row-group;';
        $ffFallback = in_array((string)($tableEl['font_family'] ?? ''), ['Courier New', 'Consolas'], true) ? 'monospace' : 'sans-serif';

        // ── CLEAN MULTI-COLUMN THERMAL TABLE (no vertical borders, horizontal header/footer rules) ──
        if ($layoutMode === 'thermal_table') {
            $ruleStyle = ($bStyle !== 'none' && $bW > 0) ? "{$bW}mm {$bStyle} {$bCol}" : '0.3mm solid #000000';
            $out = "    <div class=\"cid-table-band\" style=\"padding-left:{$x}mm;\">\n";
            $out .= "      <table class=\"cid-items-table cid-items-thermal-table\" style=\"width:{$w}mm;font-family:'{$ff}',{$ffFallback};border:none;border-collapse:collapse;border-bottom:{$ruleStyle};\">\n";
            $out .= "        <thead style=\"display:table-row-group;\">\n          <tr>\n";
            foreach ($visibleCols as $col) {
                $pct = round((max(1.0, (float)($col['width_pct'] ?? 10)) / $sumW) * 100, 2);
                $lbl = htmlspecialchars((string)($col['label'] ?? $col['key']), ENT_QUOTES, 'UTF-8');
                $al = (string)($col['align'] ?? 'left');
                $out .= "            <th style=\"width:{$pct}%;background:{$hdrBg};color:{$hdrCol};font-size:{$hdrFs}pt;font-weight:{$hdrFw};font-style:{$hdrFst};text-align:{$al};padding:{$pad}mm 0.5mm;border:none;border-top:{$ruleStyle};border-bottom:{$ruleStyle};\">{$lbl}</th>\n";
            }
            $out .= "          </tr>\n        </thead>\n        <tbody>\n";

            $items = $overrideItems !== null ? $overrideItems : ($ctx['items'] ?? []);
            if (empty($items)) {
                $colCount = count($visibleCols);
                $out .= "          <tr data-cid-empty-row=\"1\"><td colspan=\"{$colCount}\" style=\"text-align:center;font-size:{$rowFs}pt;padding:3mm 0;color:#475569;border:none;\">No line items</td></tr>\n";
            } else {
                foreach ($items as $idx => $it) {
                    $srNo = $startSrNo + $idx;
                    $out .= "          <tr>\n";
                    foreach ($visibleCols as $col) {
                        $al = (string)($col['align'] ?? 'left');
                        $val = self::resolveItemCellValue((string)$col['key'], $it, $srNo, $numFmt);
                        $safeVal = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                        $out .= "            <td style=\"font-size:{$rowFs}pt;font-weight:{$rowFw};font-style:{$rowFst};color:{$rowCol};text-align:{$al};padding:{$pad}mm 0.5mm;border:none;\">{$safeVal}</td>\n";
                    }
                    $out .= "          </tr>\n";
                }
            }
            $out .= "        </tbody>\n      </table>\n    </div>\n";
            return $out;
        }

        $out = "    <div class=\"cid-table-band\" style=\"padding-left:{$x}mm;\">\n";
        $out .= "      <table class=\"cid-items-table\" style=\"width:{$w}mm;font-family:'{$ff}',sans-serif;{$borderCss}\">\n";
        $out .= "        <thead style=\"{$repeatCss}\">\n          <tr>\n";
        foreach ($visibleCols as $col) {
            $pct = round((max(1.0, (float)($col['width_pct'] ?? 10)) / $sumW) * 100, 2);
            $lbl = htmlspecialchars((string)($col['label'] ?? $col['key']), ENT_QUOTES, 'UTF-8');
            $al = (string)($col['align'] ?? 'left');
            $out .= "            <th style=\"width:{$pct}%;background:{$hdrBg};color:{$hdrCol};font-size:{$hdrFs}pt;font-weight:{$hdrFw};font-style:{$hdrFst};text-align:{$al};padding:{$pad}mm;{$borderCss}\">{$lbl}</th>\n";
        }
        $out .= "          </tr>\n        </thead>\n        <tbody>\n";

        $items = $overrideItems !== null ? $overrideItems : ($ctx['items'] ?? []);
        if (empty($items)) {
            $colCount = count($visibleCols);
            $out .= "          <tr data-cid-empty-row=\"1\"><td colspan=\"{$colCount}\" style=\"text-align:center;font-size:{$rowFs}pt;padding:4mm;color:#64748b;{$borderCss}\">No line items</td></tr>\n";
        } else {
            foreach ($items as $idx => $it) {
                $srNo = $startSrNo + $idx;
                $rowBg = ($striped && (($srNo - 1) % 2 === 1)) ? 'background:#f8fafc;' : 'background:#ffffff;';
                $out .= "          <tr style=\"{$rowBg}\">\n";
                foreach ($visibleCols as $col) {
                    $al = (string)($col['align'] ?? 'left');
                    $val = self::resolveItemCellValue((string)$col['key'], $it, $srNo, $numFmt);
                    $safeVal = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                    $out .= "            <td style=\"font-size:{$rowFs}pt;font-weight:{$rowFw};font-style:{$rowFst};color:{$rowCol};text-align:{$al};padding:{$pad}mm;{$borderCss}\">{$safeVal}</td>\n";
                }
                $out .= "          </tr>\n";
            }
        }

        $out .= "        </tbody>\n      </table>\n    </div>\n";
        return $out;
    }

    private static function resolveItemCellValue(string $key, array $it, int $srNo, string $numFmt): string
    {
        $qty = (float)($it['quantity'] ?? 0);
        $qtyStr = (floor($qty) == $qty) ? (string)(int)$qty : rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');

        return match ($key) {
            'sr_no'            => (string)$srNo,
            'item_name'        => (string)($it['item_name'] ?? $it['name'] ?? ''),
            'item_description' => (string)($it['description'] ?? $it['item_description'] ?? ''),
            'item_code'        => (string)($it['item_code'] ?? $it['code'] ?? ''),
            'hsn_sac'          => (string)($it['hsn_sac'] ?? ''),
            'quantity'         => $qtyStr,
            'unit'             => (string)($it['unit_name'] ?? 'PCS'),
            'rate'             => self::formatNumber((float)($it['rate'] ?? 0), $numFmt),
            'discount_percent' => rtrim(rtrim(number_format((float)($it['discount_percent'] ?? 0), 2, '.', ''), '0'), '.') . '%',
            'discount_amount'  => self::formatNumber((float)($it['discount_amount'] ?? 0), $numFmt),
            'taxable_amount'   => self::formatNumber((float)($it['taxable_amount'] ?? 0), $numFmt),
            'gst_percent'      => rtrim(rtrim(number_format((float)($it['gst_rate'] ?? 0), 2, '.', ''), '0'), '.') . '%',
            'cgst'             => self::formatNumber((float)($it['cgst_amount'] ?? 0), $numFmt),
            'sgst'             => self::formatNumber((float)($it['sgst_amount'] ?? 0), $numFmt),
            'igst'             => self::formatNumber((float)($it['igst_amount'] ?? 0), $numFmt),
            'item_total'       => self::formatNumber((float)($it['total_amount'] ?? 0), $numFmt),
            default            => '',
        };
    }

    public static function formatNumber(float $amount, string $format = 'indian'): string
    {
        $neg = $amount < 0;
        $abs = abs($amount);
        $fixed = sprintf('%01.2f', $abs);
        if ($format === 'standard') {
            return ($neg ? '-' : '') . number_format($abs, 2, '.', ',');
        }
        [$intPart, $decPart] = explode('.', $fixed);
        if (strlen($intPart) > 3) {
            $lastThree = substr($intPart, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($intPart, 0, -3));
            $intPart = $rest . ',' . $lastThree;
        }
        return ($neg ? '-' : '') . $intPart . '.' . $decPart;
    }

    public static function amountToIndianWords(float $amount): string
    {
        $amount = round(abs($amount), 2);
        $rupees = (int)floor($amount);
        $paise = (int)round(($amount - $rupees) * 100);
        if ($rupees === 0 && $paise === 0) {
            return 'Rupees Zero Only';
        }
        $words = 'Rupees ' . self::convertIntIndian($rupees);
        if ($paise > 0) {
            $words .= ' and ' . self::convertIntIndian($paise) . ' Paise';
        }
        return $words . ' Only';
    }

    private static function convertIntIndian(int $num): string
    {
        if ($num === 0) return 'Zero';
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $twoDigit = function (int $n) use ($ones, $tens): string {
            if ($n < 20) return $ones[$n];
            return trim($tens[(int)floor($n / 10)] . ' ' . $ones[$n % 10]);
        };

        $parts = [];
        if ($num >= 10000000) {
            $parts[] = self::convertIntIndian((int)floor($num / 10000000)) . ' Crore';
            $num %= 10000000;
        }
        if ($num >= 100000) {
            $parts[] = $twoDigit((int)floor($num / 100000)) . ' Lakh';
            $num %= 100000;
        }
        if ($num >= 1000) {
            $parts[] = $twoDigit((int)floor($num / 1000)) . ' Thousand';
            $num %= 1000;
        }
        if ($num >= 100) {
            $parts[] = $ones[(int)floor($num / 100)] . ' Hundred';
            $num %= 100;
        }
        if ($num > 0) {
            $parts[] = $twoDigit($num);
        }
        return implode(' ', array_filter($parts));
    }

    private static function resolvePublicMediaUrl(string $rawPath): string
    {
        $p = trim($rawPath);
        if ($p === '') {
            return '';
        }
        if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://') || str_starts_with($p, 'data:image/')) {
            return $p;
        }
        $clean = ltrim(str_replace('\\', '/', $p), '/');
        if (str_contains($clean, '..')) {
            return '';
        }
        return function_exists('url') ? url('/' . $clean) : ('/' . $clean);
    }

    /**
     * Generate sample invoice data with configurable item count (supports testing 2, 10, 50, 100+ items!).
     */
    public static function getSampleInvoiceData(?array $company = null, int $itemCount = 3): array
    {
        $base = BillTemplateEngine::getSampleInvoiceData($company);
        $itemCount = max(1, min(120, $itemCount));
        if ($itemCount <= 3) {
            $base['items'] = array_slice($base['items'], 0, $itemCount);
            return $base;
        }

        $catalog = $base['items'];
        $items = [];
        $taxable = 0.0;
        $cgst = 0.0;
        $sgst = 0.0;
        for ($i = 0; $i < $itemCount; $i++) {
            $src = $catalog[$i % count($catalog)];
            $src['item_name'] = $src['item_name'] . ' #' . ($i + 1);
            $src['item_code'] = sprintf('ITM-%03d', $i + 1);
            $items[] = $src;
            $taxable += (float)$src['taxable_amount'];
            $cgst += (float)$src['cgst_amount'];
            $sgst += (float)$src['sgst_amount'];
        }
        $totalTax = round($cgst + $sgst, 2);
        $grand = round($taxable + $totalTax);
        $base['items'] = $items;
        $base['gross_amount'] = round($taxable + 200.0, 2);
        $base['taxable_amount'] = round($taxable, 2);
        $base['cgst_amount'] = round($cgst, 2);
        $base['sgst_amount'] = round($sgst, 2);
        $base['total_tax_amount'] = $totalTax;
        $base['grand_total'] = $grand;
        $base['paid_amount'] = $grand;
        $base['balance_amount'] = 0.00;
        return $base;
    }
}
