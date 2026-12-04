<?php
namespace App\Services;

/**
 * WhatsApp Invoice Message Template Engine
 *
 * Centralizes available dynamic variables, default template, sample preview data,
 * and runtime variable substitution for real sales invoices.
 */
class WhatsAppTemplateEngine
{
    /**
     * Default customizable WhatsApp message template for sales invoices
     */
    public static function getDefaultTemplate(): string
    {
        return "Hello {{customer_name}},\n\n"
            . "Thank you for your business with *{{company_name}}*!\n"
            . "Here are your invoice details:\n\n"
            . "• *Invoice No:* {{invoice_number}}\n"
            . "• *Date:* {{invoice_date}}\n"
            . "• *Invoice Total:* {{invoice_total}}\n"
            . "• *Paid Amount:* {{paid_amount}}\n"
            . "• *Balance Amount:* {{balance_amount}}\n\n"
            . "*View / Print Invoice:*\n"
            . "{{invoice_link}}\n\n"
            . "For any queries, contact us at {{company_phone}}.\n"
            . "{{company_address}}\n\n"
            . "Best regards,\n"
            . "*{{company_name}}*";
    }

    /**
     * Categorized clickable dynamic variables for the template editor UI
     */
    public static function getVariableCategories(?array $company = null): array
    {
        $companyName = trim((string)($company['company_name'] ?? '')) ?: 'MYSLIP Traders';
        $companyPhone = trim((string)($company['mobile'] ?? '')) ?: '9876500000';
        $companyAddress = self::formatCompanyAddress($company) ?: 'MG Road, Kochi, Kerala - 682016';

        return [
            [
                'key' => 'customer',
                'title' => 'Customer Information',
                'icon' => 'bi-person-badge',
                'badge_class' => 'wa-cat-customer',
                'variables' => [
                    [
                        'key' => 'customer_name',
                        'token' => '{{customer_name}}',
                        'label' => 'Customer Name',
                        'icon' => 'bi-person',
                        'description' => "Automatically inserts the customer's name into your WhatsApp message.",
                        'sample' => 'John'
                    ],
                    [
                        'key' => 'customer_mobile',
                        'token' => '{{customer_mobile}}',
                        'label' => 'Customer Mobile',
                        'icon' => 'bi-phone',
                        'description' => "Automatically inserts the customer's mobile number.",
                        'sample' => '9876543210'
                    ],
                ],
            ],
            [
                'key' => 'invoice',
                'title' => 'Invoice Information',
                'icon' => 'bi-receipt-cutoff',
                'badge_class' => 'wa-cat-invoice',
                'variables' => [
                    [
                        'key' => 'invoice_number',
                        'token' => '{{invoice_number}}',
                        'label' => 'Invoice Number',
                        'icon' => 'bi-hash',
                        'description' => 'Automatically inserts the invoice number.',
                        'sample' => 'INV-2026-001'
                    ],
                    [
                        'key' => 'invoice_date',
                        'token' => '{{invoice_date}}',
                        'label' => 'Invoice Date',
                        'icon' => 'bi-calendar-event',
                        'description' => 'Automatically inserts the invoice date.',
                        'sample' => date('d-m-Y')
                    ],
                    [
                        'key' => 'invoice_total',
                        'token' => '{{invoice_total}}',
                        'label' => 'Invoice Total',
                        'icon' => 'bi-currency-rupee',
                        'description' => 'Automatically inserts the total invoice amount.',
                        'sample' => formatCurrency(2450.00)
                    ],
                    [
                        'key' => 'paid_amount',
                        'token' => '{{paid_amount}}',
                        'label' => 'Paid Amount',
                        'icon' => 'bi-check-circle',
                        'description' => 'Automatically inserts the amount paid against the invoice.',
                        'sample' => formatCurrency(2000.00)
                    ],
                    [
                        'key' => 'balance_amount',
                        'token' => '{{balance_amount}}',
                        'label' => 'Balance Amount',
                        'icon' => 'bi-hourglass-split',
                        'description' => 'Automatically inserts the remaining balance due.',
                        'sample' => formatCurrency(450.00)
                    ],
                    [
                        'key' => 'invoice_link',
                        'token' => '{{invoice_link}}',
                        'label' => 'Invoice Link',
                        'icon' => 'bi-link-45deg',
                        'description' => 'Automatically inserts the online link to view or print the invoice.',
                        'sample' => full_url('/invoices/view/103?token=a5e877f777929f71')
                    ],
                ],
            ],
            [
                'key' => 'business',
                'title' => 'Business Information',
                'icon' => 'bi-building',
                'badge_class' => 'wa-cat-business',
                'variables' => [
                    [
                        'key' => 'company_name',
                        'token' => '{{company_name}}',
                        'label' => 'Company Name',
                        'icon' => 'bi-shop',
                        'description' => 'Automatically inserts your company or business name.',
                        'sample' => $companyName
                    ],
                    [
                        'key' => 'company_phone',
                        'token' => '{{company_phone}}',
                        'label' => 'Company Phone',
                        'icon' => 'bi-telephone',
                        'description' => 'Automatically inserts your business phone number.',
                        'sample' => $companyPhone
                    ],
                    [
                        'key' => 'company_address',
                        'token' => '{{company_address}}',
                        'label' => 'Company Address',
                        'icon' => 'bi-geo-alt',
                        'description' => 'Automatically inserts your business address.',
                        'sample' => $companyAddress
                    ],
                ],
            ],
        ];
    }

    /**
     * Flat map of token => sample value for JS live preview
     */
    public static function getSampleMap(?array $company = null): array
    {
        $map = [];
        foreach (self::getVariableCategories($company) as $cat) {
            foreach ($cat['variables'] as $var) {
                $map[$var['token']] = [
                    'value' => $var['sample'],
                    'label' => $var['label']
                ];
            }
        }
        return $map;
    }

    /**
     * Format company address cleanly into a single readable line
     */
    public static function formatCompanyAddress(?array $company): string
    {
        if (!$company) {
            return '';
        }
        $parts = array_filter([
            trim((string)($company['address_line1'] ?? '')),
            trim((string)($company['address_line2'] ?? '')),
            trim((string)($company['city'] ?? '')),
            trim((string)($company['state'] ?? '')),
            trim((string)($company['pin_code'] ?? '')),
        ], static fn(string $v): bool => $v !== '');

        return implode(', ', $parts);
    }

    /**
     * Render a WhatsApp invoice message using real sale + company data
     */
    public static function renderForInvoice(?string $template, array $sale, ?array $company = null, ?string $publicInvoiceUrl = null): string
    {
        $tpl = trim((string)$template);
        if ($tpl === '') {
            $tpl = self::getDefaultTemplate();
        }

        $companyName = trim((string)($company['company_name'] ?? \App\Core\Session::get('company_name', 'MYSLIP')));
        $companyPhone = trim((string)($company['mobile'] ?? ''));
        $companyAddress = self::formatCompanyAddress($company);

        $invoiceLink = trim((string)$publicInvoiceUrl);
        if ($invoiceLink === '' && !empty($sale['id']) && !empty($sale['invoice_number'])) {
            $token = substr(hash('sha256', $sale['id'] . $sale['invoice_number'] . ($sale['created_at'] ?? 'myslip')), 0, 16);
            $invoiceLink = full_url('/invoices/view/' . $sale['id'] . '?token=' . $token);
        }

        $replacements = [
            '{{customer_name}}' => trim((string)($sale['customer_name'] ?? 'Customer')),
            '{{customer_mobile}}' => trim((string)($sale['customer_mobile'] ?? '')),
            '{{invoice_number}}' => trim((string)($sale['invoice_number'] ?? '')),
            '{{invoice_date}}' => formatDate($sale['invoice_date'] ?? date('Y-m-d')),
            '{{invoice_total}}' => formatCurrency($sale['grand_total'] ?? 0),
            '{{paid_amount}}' => formatCurrency($sale['paid_amount'] ?? 0),
            '{{balance_amount}}' => formatCurrency($sale['balance_amount'] ?? 0),
            '{{invoice_link}}' => $invoiceLink,
            '{{company_name}}' => $companyName,
            '{{company_phone}}' => $companyPhone,
            '{{company_address}}' => $companyAddress,
        ];

        $rendered = strtr($tpl, $replacements);

        // Collapse excessive blank lines if optional fields like company_address are empty
        $rendered = preg_replace("/\r\n|\r/", "\n", $rendered);
        $rendered = preg_replace("/\n{3,}/", "\n\n", $rendered);
        $rendered = trim($rendered);

        return $rendered;
    }
}
