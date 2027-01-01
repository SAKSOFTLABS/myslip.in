<?php
namespace App\Services;

use App\Core\Database;

/**
 * MYSLIP.IN — Custom Drag & Drop Invoice Design Storage, Schema Validation & Portable Import/Export Service
 *
 * Shared across Cloud, Offline Standalone, and Offline LAN Server/Client Editions.
 * Operates alongside the existing `bill_templates` system without replacing or modifying it.
 */
class CustomInvoiceDesignService
{
    public const DESIGN_FORMAT_ID = 'myslip.invoice.design';
    public const DESIGN_FORMAT_VERSION = '1.0';
    public const SCHEMA_VERSION = 1;
    public const MAX_IMPORT_BYTES = 2097152; // 2 MB
    public const MAX_ELEMENTS = 120;
    public const MAX_IMAGE_DATA_BYTES = 524288; // 512 KB per embedded static image

    public const DOCUMENT_TYPES = [
        'sales_invoice' => 'Sales Invoice',
        'purchase_invoice' => 'Purchase Invoice',
        'sales_return' => 'Sales Return / Credit Note',
        'purchase_return' => 'Purchase Return / Debit Note',
    ];

    public const PAPER_PRESETS = [
        'a4_portrait' => [
            'label' => 'A4 Portrait (210 × 297 mm)',
            'width_mm' => 210.0,
            'height_mm' => 297.0,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 8.0, 'right' => 8.0, 'bottom' => 8.0, 'left' => 8.0],
        ],
        'a4_landscape' => [
            'label' => 'A4 Landscape (297 × 210 mm)',
            'width_mm' => 297.0,
            'height_mm' => 210.0,
            'orientation' => 'landscape',
            'is_thermal' => false,
            'margins' => ['top' => 8.0, 'right' => 8.0, 'bottom' => 8.0, 'left' => 8.0],
        ],
        'a5_portrait' => [
            'label' => 'A5 Portrait (148 × 210 mm)',
            'width_mm' => 148.0,
            'height_mm' => 210.0,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 6.0, 'right' => 6.0, 'bottom' => 6.0, 'left' => 6.0],
        ],
        'a5_landscape' => [
            'label' => 'A5 Landscape (210 × 148 mm)',
            'width_mm' => 210.0,
            'height_mm' => 148.0,
            'orientation' => 'landscape',
            'is_thermal' => false,
            'margins' => ['top' => 6.0, 'right' => 6.0, 'bottom' => 6.0, 'left' => 6.0],
        ],
        'thermal_80mm' => [
            'label' => 'Thermal 80 mm Roll',
            'width_mm' => 80.0,
            'height_mm' => 180.0,
            'orientation' => 'portrait',
            'is_thermal' => true,
            'margins' => ['top' => 3.0, 'right' => 3.0, 'bottom' => 4.0, 'left' => 3.0],
        ],
        'thermal_58mm' => [
            'label' => 'Thermal 58 mm Roll',
            'width_mm' => 58.0,
            'height_mm' => 165.0,
            'orientation' => 'portrait',
            'is_thermal' => true,
            'margins' => ['top' => 2.0, 'right' => 2.0, 'bottom' => 3.0, 'left' => 2.0],
        ],
        'custom' => [
            'label' => 'Custom Paper Size',
            'width_mm' => 210.0,
            'height_mm' => 297.0,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 8.0, 'right' => 8.0, 'bottom' => 8.0, 'left' => 8.0],
        ],
    ];

    public const ALLOWED_ELEMENT_TYPES = [
        'field',
        'static_text',
        'item_table',
        'company_logo',
        'signature',
        'image',
        'upi_qr',
        'qr_code',
        'line_h',
        'line_v',
        'rectangle',
        'page_number',
    ];

    public const ALLOWED_FONTS = [
        'Segoe UI',
        'Arial',
        'Helvetica',
        'Verdana',
        'Tahoma',
        'Trebuchet MS',
        'Georgia',
        'Times New Roman',
        'Courier New',
        'Consolas',
    ];

    public const ALLOWED_BORDER_STYLES = ['none', 'solid', 'dashed', 'dotted'];

    private static bool $schemaChecked = false;

    /**
     * Idempotently ensure `custom_invoice_designs` exists (never runs DDL inside an active transaction).
     */
    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            $db->execute(
                "CREATE TABLE IF NOT EXISTS `custom_invoice_designs` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `name` VARCHAR(150) NOT NULL,
                    `document_type` VARCHAR(40) NOT NULL DEFAULT 'sales_invoice',
                    `paper_format` VARCHAR(30) NOT NULL DEFAULT 'a4_portrait',
                    `paper_width_mm` DECIMAL(8,2) NOT NULL DEFAULT 210.00,
                    `paper_height_mm` DECIMAL(8,2) NOT NULL DEFAULT 297.00,
                    `orientation` VARCHAR(20) NOT NULL DEFAULT 'portrait',
                    `is_thermal` TINYINT(1) NOT NULL DEFAULT 0,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
                    `design_version` VARCHAR(20) NOT NULL DEFAULT '1.0',
                    `schema_version` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                    `design_json` LONGTEXT NOT NULL,
                    `created_by` INT UNSIGNED NULL DEFAULT NULL,
                    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY `idx_cid_company_doc` (`company_id`, `document_type`, `is_active`),
                    CONSTRAINT `fk_cid_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('CustomInvoiceDesignService::ensureSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Authoritative dynamic field library mapped strictly to real MYSLIP database fields.
     */
    public static function getFieldLibrary(): array
    {
        return [
            'Company Information' => [
                ['key' => 'company.logo', 'label' => 'Company Logo', 'el_type' => 'company_logo', 'default_w' => 30, 'default_h' => 16],
                ['key' => 'company.name', 'label' => 'Company Name', 'el_type' => 'field', 'default_w' => 95, 'default_h' => 8, 'bold' => true, 'font_size' => 15],
                ['key' => 'company.address', 'label' => 'Company Address', 'el_type' => 'field', 'default_w' => 95, 'default_h' => 10, 'font_size' => 8.5, 'wrap' => true],
                ['key' => 'company.phone', 'label' => 'Company Phone', 'el_type' => 'field', 'prefix' => 'Ph: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'company.email', 'label' => 'Company Email', 'el_type' => 'field', 'prefix' => 'Email: ', 'default_w' => 65, 'default_h' => 5.5],
                ['key' => 'company.website', 'label' => 'Company Website', 'el_type' => 'field', 'default_w' => 65, 'default_h' => 5.5],
                ['key' => 'company.gstin', 'label' => 'Company GSTIN', 'el_type' => 'field', 'prefix' => 'GSTIN: ', 'default_w' => 65, 'default_h' => 5.5, 'bold' => true],
                ['key' => 'company.pan', 'label' => 'Company PAN', 'el_type' => 'field', 'prefix' => 'PAN: ', 'default_w' => 50, 'default_h' => 5.5],
                ['key' => 'company.state', 'label' => 'Company State', 'el_type' => 'field', 'prefix' => 'State: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'company.state_code', 'label' => 'State Code', 'el_type' => 'field', 'prefix' => 'Code: ', 'default_w' => 35, 'default_h' => 5.5],
                ['key' => 'company.bank_details', 'label' => 'Company Bank Details', 'el_type' => 'field', 'default_w' => 90, 'default_h' => 18, 'font_size' => 8, 'wrap' => true],
                ['key' => 'company.upi_id', 'label' => 'UPI ID', 'el_type' => 'field', 'prefix' => 'UPI: ', 'default_w' => 65, 'default_h' => 5.5],
                ['key' => 'company.upi_qr', 'label' => 'UPI QR Code', 'el_type' => 'upi_qr', 'default_w' => 26, 'default_h' => 26],
            ],
            'Invoice Information' => [
                ['key' => 'invoice.title', 'label' => 'Invoice Title', 'el_type' => 'field', 'default_w' => 60, 'default_h' => 8, 'bold' => true, 'font_size' => 13, 'align' => 'right'],
                ['key' => 'invoice.invoice_number', 'label' => 'Invoice Number', 'el_type' => 'field', 'prefix' => 'Invoice #: ', 'default_w' => 60, 'default_h' => 5.5, 'bold' => true],
                ['key' => 'invoice.invoice_date', 'label' => 'Invoice Date', 'el_type' => 'field', 'prefix' => 'Date: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'invoice.due_date', 'label' => 'Due Date', 'el_type' => 'field', 'prefix' => 'Due Date: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'invoice.payment_mode', 'label' => 'Payment Mode', 'el_type' => 'field', 'prefix' => 'Payment: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'invoice.place_of_supply', 'label' => 'Place of Supply', 'el_type' => 'field', 'prefix' => 'Place of Supply: ', 'default_w' => 70, 'default_h' => 5.5],
                ['key' => 'invoice.reverse_charge', 'label' => 'Reverse Charge', 'el_type' => 'field', 'prefix' => 'Reverse Charge: ', 'default_w' => 50, 'default_h' => 5.5],
                ['key' => 'invoice.financial_year', 'label' => 'Financial Year', 'el_type' => 'field', 'prefix' => 'FY: ', 'default_w' => 45, 'default_h' => 5.5],
                ['key' => 'invoice.reference_no', 'label' => 'Reference / PO Number', 'el_type' => 'field', 'prefix' => 'Ref #: ', 'default_w' => 55, 'default_h' => 5.5],
                ['key' => 'invoice.payment_status', 'label' => 'Payment Status', 'el_type' => 'field', 'prefix' => 'Status: ', 'default_w' => 45, 'default_h' => 5.5],
            ],
            'Customer / Supplier Info' => [
                ['key' => 'customer.name', 'label' => 'Customer / Party Name', 'el_type' => 'field', 'default_w' => 85, 'default_h' => 6.5, 'bold' => true, 'font_size' => 10],
                ['key' => 'customer.billing_address', 'label' => 'Billing Address', 'el_type' => 'field', 'default_w' => 85, 'default_h' => 11, 'font_size' => 8.5, 'wrap' => true],
                ['key' => 'customer.shipping_address', 'label' => 'Shipping Address', 'el_type' => 'field', 'default_w' => 85, 'default_h' => 11, 'font_size' => 8.5, 'wrap' => true],
                ['key' => 'customer.address', 'label' => 'Customer Address', 'el_type' => 'field', 'default_w' => 85, 'default_h' => 10, 'font_size' => 8.5, 'wrap' => true],
                ['key' => 'customer.phone', 'label' => 'Customer Phone', 'el_type' => 'field', 'prefix' => 'Mobile: ', 'default_w' => 60, 'default_h' => 5.5],
                ['key' => 'customer.email', 'label' => 'Customer Email', 'el_type' => 'field', 'prefix' => 'Email: ', 'default_w' => 65, 'default_h' => 5.5],
                ['key' => 'customer.gstin', 'label' => 'Customer GSTIN', 'el_type' => 'field', 'prefix' => 'GSTIN: ', 'default_w' => 65, 'default_h' => 5.5],
                ['key' => 'customer.state', 'label' => 'Customer State', 'el_type' => 'field', 'prefix' => 'State: ', 'default_w' => 60, 'default_h' => 5.5],
            ],
            'Item Table' => [
                ['key' => 'items', 'label' => 'Dynamic Invoice Item Table', 'el_type' => 'item_table', 'default_w' => 194, 'default_h' => 75],
            ],
            'Invoice Totals' => [
                ['key' => 'totals.gross_subtotal', 'label' => 'Gross Subtotal', 'el_type' => 'field', 'prefix' => 'Gross Subtotal: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.total_discount', 'label' => 'Total Discount', 'el_type' => 'field', 'prefix' => 'Discount: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.taxable_amount', 'label' => 'Total Taxable Amount', 'el_type' => 'field', 'prefix' => 'Taxable Value: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.cgst_total', 'label' => 'CGST Total', 'el_type' => 'field', 'prefix' => 'CGST: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.sgst_total', 'label' => 'SGST Total', 'el_type' => 'field', 'prefix' => 'SGST: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.igst_total', 'label' => 'IGST Total', 'el_type' => 'field', 'prefix' => 'IGST: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.total_tax', 'label' => 'Total Tax (GST)', 'el_type' => 'field', 'prefix' => 'Total GST: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.additional_charges', 'label' => 'Additional Charges', 'el_type' => 'field', 'prefix' => 'Other Charges: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.round_off', 'label' => 'Round Off', 'el_type' => 'field', 'prefix' => 'Round Off: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.grand_total', 'label' => 'Grand Total', 'el_type' => 'field', 'prefix' => 'Grand Total: ', 'default_w' => 76, 'default_h' => 8, 'bold' => true, 'font_size' => 11.5, 'align' => 'right'],
                ['key' => 'totals.amount_in_words', 'label' => 'Amount in Words', 'el_type' => 'field', 'prefix' => 'Amount in Words: ', 'default_w' => 115, 'default_h' => 10, 'font_size' => 8.5, 'wrap' => true],
                ['key' => 'totals.amount_paid', 'label' => 'Amount Paid', 'el_type' => 'field', 'prefix' => 'Paid: ', 'default_w' => 72, 'default_h' => 5.5, 'align' => 'right'],
                ['key' => 'totals.balance_due', 'label' => 'Balance Due', 'el_type' => 'field', 'prefix' => 'Balance Due: ', 'default_w' => 72, 'default_h' => 6, 'bold' => true, 'align' => 'right'],
            ],
            'Additional Elements' => [
                ['key' => 'invoice.notes', 'label' => 'Customer Notes', 'el_type' => 'field', 'prefix' => 'Notes: ', 'default_w' => 100, 'default_h' => 10, 'font_size' => 8, 'wrap' => true],
                ['key' => 'invoice.payment_terms', 'label' => 'Payment Terms', 'el_type' => 'field', 'prefix' => 'Payment Terms: ', 'default_w' => 95, 'default_h' => 8, 'font_size' => 8, 'wrap' => true],
                ['key' => 'settings.terms_conditions', 'label' => 'Terms & Conditions', 'el_type' => 'field', 'default_w' => 105, 'default_h' => 16, 'font_size' => 7.5, 'wrap' => true],
                ['key' => 'settings.declaration', 'label' => 'Declaration', 'el_type' => 'field', 'default_w' => 105, 'default_h' => 12, 'font_size' => 7.5, 'wrap' => true],
                ['key' => 'settings.signature_label', 'label' => 'Authorized Signature', 'el_type' => 'field', 'default_w' => 55, 'default_h' => 6, 'align' => 'center', 'bold' => true, 'font_size' => 8.5],
                ['key' => 'company.signature', 'label' => 'Digital Signature Image', 'el_type' => 'signature', 'default_w' => 45, 'default_h' => 16],
                ['key' => 'custom.image', 'label' => 'Stamp / Custom Image', 'el_type' => 'image', 'default_w' => 28, 'default_h' => 28],
                ['key' => 'custom.qr', 'label' => 'QR Code (Invoice URL / Text)', 'el_type' => 'qr_code', 'default_w' => 24, 'default_h' => 24],
                ['key' => 'custom.static_text', 'label' => 'Static Text / Custom Label', 'el_type' => 'static_text', 'default_w' => 60, 'default_h' => 6.5],
                ['key' => 'custom.line_h', 'label' => 'Horizontal Line', 'el_type' => 'line_h', 'default_w' => 190, 'default_h' => 1],
                ['key' => 'custom.line_v', 'label' => 'Vertical Line', 'el_type' => 'line_v', 'default_w' => 1, 'default_h' => 30],
                ['key' => 'custom.rectangle', 'label' => 'Rectangle / Box', 'el_type' => 'rectangle', 'default_w' => 80, 'default_h' => 25],
                ['key' => 'page.number', 'label' => 'Page Number', 'el_type' => 'page_number', 'default_w' => 35, 'default_h' => 5.5, 'align' => 'right', 'font_size' => 8],
            ],
        ];
    }

    /**
     * Flat whitelist of allowed dynamic binding keys.
     */
    public static function getAllowedBindingKeys(): array
    {
        $keys = [];
        foreach (self::getFieldLibrary() as $group) {
            foreach ($group as $f) {
                $keys[] = $f['key'];
            }
        }
        return array_values(array_unique($keys));
    }

    /**
     * Configurable columns for the dynamic invoice item table.
     */
    public static function getTableColumnLibrary(): array
    {
        return [
            ['key' => 'sr_no',            'label' => '#',           'width_pct' => 5,  'align' => 'center', 'visible' => true],
            ['key' => 'item_name',        'label' => 'Item',        'width_pct' => 28, 'align' => 'left',   'visible' => true],
            ['key' => 'item_description', 'label' => 'Description', 'width_pct' => 16, 'align' => 'left',   'visible' => false],
            ['key' => 'item_code',        'label' => 'Code',        'width_pct' => 9,  'align' => 'center', 'visible' => false],
            ['key' => 'hsn_sac',          'label' => 'HSN/SAC',     'width_pct' => 10, 'align' => 'center', 'visible' => true],
            ['key' => 'quantity',         'label' => 'Qty',         'width_pct' => 8,  'align' => 'center', 'visible' => true],
            ['key' => 'unit',             'label' => 'Unit',        'width_pct' => 7,  'align' => 'center', 'visible' => true],
            ['key' => 'rate',             'label' => 'Rate',        'width_pct' => 11, 'align' => 'right',  'visible' => true],
            ['key' => 'discount_percent', 'label' => 'Disc %',      'width_pct' => 7,  'align' => 'right',  'visible' => false],
            ['key' => 'discount_amount',  'label' => 'Disc',        'width_pct' => 8,  'align' => 'right',  'visible' => false],
            ['key' => 'taxable_amount',   'label' => 'Taxable',     'width_pct' => 12, 'align' => 'right',  'visible' => true],
            ['key' => 'gst_percent',      'label' => 'GST %',       'width_pct' => 8,  'align' => 'center', 'visible' => true],
            ['key' => 'cgst',             'label' => 'CGST',        'width_pct' => 9,  'align' => 'right',  'visible' => false],
            ['key' => 'sgst',             'label' => 'SGST',        'width_pct' => 9,  'align' => 'right',  'visible' => false],
            ['key' => 'igst',             'label' => 'IGST',        'width_pct' => 9,  'align' => 'right',  'visible' => false],
            ['key' => 'item_total',       'label' => 'Total',       'width_pct' => 13, 'align' => 'right',  'visible' => true],
        ];
    }

    /**
     * Built-in starter designs for rapid custom invoice creation.
     */
    public static function getStarterDesign(string $preset = 'a4_gst'): array
    {
        return match ($preset) {
            'a4_landscape' => self::starterA4Landscape(),
            'a5_compact' => self::starterA5Compact(),
            'thermal_80mm' => self::starterThermal(80.0),
            'thermal_58mm' => self::starterThermal(58.0),
            'blank' => self::starterBlank(),
            default => self::starterA4Gst(),
        };
    }

    private static function starterA4Gst(): array
    {
        return self::validateAndSanitizeDesign([
            'paper_format' => 'a4_portrait',
            'paper_width_mm' => 210,
            'paper_height_mm' => 297,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8],
            'background_color' => '#ffffff',
            'grid_step_mm' => 2,
            'elements' => [
                ['id' => 'el_logo', 'type' => 'company_logo', 'binding' => 'company.logo', 'x_mm' => 8, 'y_mm' => 8, 'w_mm' => 26, 'h_mm' => 16, 'z_index' => 2],
                ['id' => 'el_cname', 'type' => 'field', 'binding' => 'company.name', 'x_mm' => 36, 'y_mm' => 8, 'w_mm' => 96, 'h_mm' => 7.5, 'font_size' => 15, 'bold' => true, 'color' => '#0f172a', 'z_index' => 3],
                ['id' => 'el_caddr', 'type' => 'field', 'binding' => 'company.address', 'x_mm' => 36, 'y_mm' => 16, 'w_mm' => 96, 'h_mm' => 8.5, 'font_size' => 8.5, 'color' => '#334155', 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_cgstin', 'type' => 'field', 'binding' => 'company.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => 36, 'y_mm' => 25, 'w_mm' => 60, 'h_mm' => 5, 'font_size' => 8.5, 'bold' => true, 'color' => '#0f172a', 'z_index' => 3],
                ['id' => 'el_cphone', 'type' => 'field', 'binding' => 'company.phone', 'prefix' => 'Ph: ', 'x_mm' => 96, 'y_mm' => 25, 'w_mm' => 40, 'h_mm' => 5, 'font_size' => 8.5, 'color' => '#334155', 'z_index' => 3],
                ['id' => 'el_title', 'type' => 'field', 'binding' => 'invoice.title', 'x_mm' => 140, 'y_mm' => 8, 'w_mm' => 62, 'h_mm' => 8, 'font_size' => 14, 'bold' => true, 'align' => 'right', 'color' => '#1d4ed8', 'z_index' => 3],
                ['id' => 'el_invno', 'type' => 'field', 'binding' => 'invoice.invoice_number', 'prefix' => 'Invoice #: ', 'x_mm' => 140, 'y_mm' => 17, 'w_mm' => 62, 'h_mm' => 5.5, 'font_size' => 9.5, 'bold' => true, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_invdate', 'type' => 'field', 'binding' => 'invoice.invoice_date', 'prefix' => 'Date: ', 'x_mm' => 140, 'y_mm' => 22.5, 'w_mm' => 62, 'h_mm' => 5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_pos', 'type' => 'field', 'binding' => 'invoice.place_of_supply', 'prefix' => 'Place of Supply: ', 'x_mm' => 140, 'y_mm' => 27.5, 'w_mm' => 62, 'h_mm' => 5, 'font_size' => 8, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_hdr_line', 'type' => 'line_h', 'x_mm' => 8, 'y_mm' => 34, 'w_mm' => 194, 'h_mm' => 0.8, 'border_color' => '#1d4ed8', 'border_width' => 0.5, 'z_index' => 2],
                ['id' => 'el_billto_lbl', 'type' => 'static_text', 'text' => 'BILL TO', 'x_mm' => 8, 'y_mm' => 37, 'w_mm' => 40, 'h_mm' => 4.5, 'font_size' => 7.5, 'bold' => true, 'color' => '#64748b', 'z_index' => 3],
                ['id' => 'el_cust_name', 'type' => 'field', 'binding' => 'customer.name', 'x_mm' => 8, 'y_mm' => 42, 'w_mm' => 100, 'h_mm' => 6, 'font_size' => 10.5, 'bold' => true, 'z_index' => 3],
                ['id' => 'el_cust_addr', 'type' => 'field', 'binding' => 'customer.billing_address', 'x_mm' => 8, 'y_mm' => 48, 'w_mm' => 100, 'h_mm' => 9, 'font_size' => 8.5, 'color' => '#334155', 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_cust_gstin', 'type' => 'field', 'binding' => 'customer.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => 8, 'y_mm' => 57.5, 'w_mm' => 60, 'h_mm' => 5, 'font_size' => 8.5, 'z_index' => 3],
                ['id' => 'el_cust_phone', 'type' => 'field', 'binding' => 'customer.phone', 'prefix' => 'Mobile: ', 'x_mm' => 70, 'y_mm' => 57.5, 'w_mm' => 45, 'h_mm' => 5, 'font_size' => 8.5, 'z_index' => 3],
                ['id' => 'el_pmode', 'type' => 'field', 'binding' => 'invoice.payment_mode', 'prefix' => 'Payment Mode: ', 'x_mm' => 130, 'y_mm' => 42, 'w_mm' => 72, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_duedate', 'type' => 'field', 'binding' => 'invoice.due_date', 'prefix' => 'Due Date: ', 'x_mm' => 130, 'y_mm' => 48, 'w_mm' => 72, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_refno', 'type' => 'field', 'binding' => 'invoice.reference_no', 'prefix' => 'Ref / PO #: ', 'x_mm' => 130, 'y_mm' => 54, 'w_mm' => 72, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                [
                    'id' => 'el_items_table',
                    'type' => 'item_table',
                    'binding' => 'items',
                    'x_mm' => 8,
                    'y_mm' => 66,
                    'w_mm' => 194,
                    'h_mm' => 98,
                    'z_index' => 4,
                    'table_config' => [
                        'header_bg' => '#1e293b',
                        'header_color' => '#ffffff',
                        'header_font_size' => 8.5,
                        'row_font_size' => 8.5,
                        'border_color' => '#cbd5e1',
                        'border_width' => 0.3,
                        'cell_padding' => 2.0,
                        'striped_rows' => true,
                        'repeat_header' => true,
                        'number_format' => 'indian',
                        'columns' => self::getTableColumnLibrary(),
                    ],
                ],
                ['id' => 'el_words', 'type' => 'field', 'binding' => 'totals.amount_in_words', 'prefix' => 'Amount in Words: ', 'x_mm' => 8, 'y_mm' => 170, 'w_mm' => 112, 'h_mm' => 11, 'font_size' => 8.5, 'bold' => true, 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_bank', 'type' => 'field', 'binding' => 'company.bank_details', 'x_mm' => 8, 'y_mm' => 183, 'w_mm' => 84, 'h_mm' => 20, 'font_size' => 8, 'color' => '#334155', 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_upi_qr', 'type' => 'upi_qr', 'binding' => 'company.upi_qr', 'x_mm' => 94, 'y_mm' => 183, 'w_mm' => 24, 'h_mm' => 24, 'z_index' => 3],
                ['id' => 'el_taxable', 'type' => 'field', 'binding' => 'totals.taxable_amount', 'prefix' => 'Taxable Amount: ', 'x_mm' => 126, 'y_mm' => 170, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_cgst', 'type' => 'field', 'binding' => 'totals.cgst_total', 'prefix' => 'CGST: ', 'x_mm' => 126, 'y_mm' => 175.5, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_sgst', 'type' => 'field', 'binding' => 'totals.sgst_total', 'prefix' => 'SGST: ', 'x_mm' => 126, 'y_mm' => 181, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_igst', 'type' => 'field', 'binding' => 'totals.igst_total', 'prefix' => 'IGST: ', 'x_mm' => 126, 'y_mm' => 186.5, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_round', 'type' => 'field', 'binding' => 'totals.round_off', 'prefix' => 'Round Off: ', 'x_mm' => 126, 'y_mm' => 192, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right', 'z_index' => 3],
                ['id' => 'el_grand', 'type' => 'field', 'binding' => 'totals.grand_total', 'prefix' => 'Grand Total: ', 'x_mm' => 126, 'y_mm' => 198, 'w_mm' => 76, 'h_mm' => 8.5, 'font_size' => 11.5, 'bold' => true, 'align' => 'right', 'bg_color' => '#eff6ff', 'bg_transparent' => false, 'color' => '#1e3a8a', 'border_style' => 'solid', 'border_color' => '#93c5fd', 'border_width' => 0.3, 'padding' => 1.5, 'z_index' => 4],
                ['id' => 'el_paid', 'type' => 'field', 'binding' => 'totals.amount_paid', 'prefix' => 'Amount Paid: ', 'x_mm' => 126, 'y_mm' => 208, 'w_mm' => 76, 'h_mm' => 5, 'font_size' => 8.5, 'align' => 'right', 'color' => '#15803d', 'z_index' => 3],
                ['id' => 'el_bal', 'type' => 'field', 'binding' => 'totals.balance_due', 'prefix' => 'Balance Due: ', 'x_mm' => 126, 'y_mm' => 213.5, 'w_mm' => 76, 'h_mm' => 5.5, 'font_size' => 8.5, 'bold' => true, 'align' => 'right', 'color' => '#b91c1c', 'z_index' => 3],
                ['id' => 'el_terms', 'type' => 'field', 'binding' => 'settings.terms_conditions', 'x_mm' => 8, 'y_mm' => 214, 'w_mm' => 110, 'h_mm' => 22, 'font_size' => 7.5, 'color' => '#475569', 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_sig_img', 'type' => 'signature', 'binding' => 'company.signature', 'x_mm' => 146, 'y_mm' => 224, 'w_mm' => 52, 'h_mm' => 16, 'z_index' => 3],
                ['id' => 'el_sig_lbl', 'type' => 'field', 'binding' => 'settings.signature_label', 'x_mm' => 142, 'y_mm' => 241, 'w_mm' => 60, 'h_mm' => 6, 'font_size' => 8.5, 'bold' => true, 'align' => 'center', 'z_index' => 3],
                ['id' => 'el_decl', 'type' => 'field', 'binding' => 'settings.declaration', 'x_mm' => 8, 'y_mm' => 248, 'w_mm' => 150, 'h_mm' => 10, 'font_size' => 7.5, 'color' => '#64748b', 'wrap' => true, 'z_index' => 3],
                ['id' => 'el_pageno', 'type' => 'page_number', 'binding' => 'page.number', 'x_mm' => 164, 'y_mm' => 252, 'w_mm' => 38, 'h_mm' => 5, 'font_size' => 7.5, 'align' => 'right', 'color' => '#64748b', 'z_index' => 3],
            ],
        ]);
    }

    private static function starterA4Landscape(): array
    {
        $cols = self::getTableColumnLibrary();
        foreach ($cols as &$c) {
            if (in_array($c['key'], ['discount_amount', 'cgst', 'sgst'], true)) {
                $c['visible'] = true;
            }
        }
        unset($c);

        return self::validateAndSanitizeDesign([
            'paper_format' => 'a4_landscape',
            'paper_width_mm' => 297,
            'paper_height_mm' => 210,
            'orientation' => 'landscape',
            'is_thermal' => false,
            'margins' => ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8],
            'background_color' => '#ffffff',
            'grid_step_mm' => 2,
            'elements' => [
                ['id' => 'el_logo', 'type' => 'company_logo', 'binding' => 'company.logo', 'x_mm' => 8, 'y_mm' => 8, 'w_mm' => 24, 'h_mm' => 15],
                ['id' => 'el_cname', 'type' => 'field', 'binding' => 'company.name', 'x_mm' => 34, 'y_mm' => 8, 'w_mm' => 120, 'h_mm' => 7.5, 'font_size' => 15, 'bold' => true],
                ['id' => 'el_caddr', 'type' => 'field', 'binding' => 'company.address', 'x_mm' => 34, 'y_mm' => 16, 'w_mm' => 120, 'h_mm' => 7, 'font_size' => 8.5, 'wrap' => true],
                ['id' => 'el_cgstin', 'type' => 'field', 'binding' => 'company.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => 34, 'y_mm' => 23.5, 'w_mm' => 70, 'h_mm' => 5, 'font_size' => 8.5, 'bold' => true],
                ['id' => 'el_title', 'type' => 'field', 'binding' => 'invoice.title', 'x_mm' => 205, 'y_mm' => 8, 'w_mm' => 84, 'h_mm' => 8, 'font_size' => 14, 'bold' => true, 'align' => 'right', 'color' => '#0f172a'],
                ['id' => 'el_invno', 'type' => 'field', 'binding' => 'invoice.invoice_number', 'prefix' => 'Invoice #: ', 'x_mm' => 205, 'y_mm' => 16.5, 'w_mm' => 84, 'h_mm' => 5.5, 'font_size' => 9.5, 'bold' => true, 'align' => 'right'],
                ['id' => 'el_invdate', 'type' => 'field', 'binding' => 'invoice.invoice_date', 'prefix' => 'Date: ', 'x_mm' => 205, 'y_mm' => 22, 'w_mm' => 84, 'h_mm' => 5, 'font_size' => 8.5, 'align' => 'right'],
                ['id' => 'el_hdr_line', 'type' => 'line_h', 'x_mm' => 8, 'y_mm' => 30, 'w_mm' => 281, 'h_mm' => 0.8, 'border_color' => '#0f172a', 'border_width' => 0.4],
                ['id' => 'el_cust_name', 'type' => 'field', 'binding' => 'customer.name', 'prefix' => 'Customer: ', 'x_mm' => 8, 'y_mm' => 33, 'w_mm' => 135, 'h_mm' => 6, 'font_size' => 10, 'bold' => true],
                ['id' => 'el_cust_gstin', 'type' => 'field', 'binding' => 'customer.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => 150, 'y_mm' => 33, 'w_mm' => 70, 'h_mm' => 5.5, 'font_size' => 8.5],
                ['id' => 'el_pos', 'type' => 'field', 'binding' => 'invoice.place_of_supply', 'prefix' => 'Place of Supply: ', 'x_mm' => 222, 'y_mm' => 33, 'w_mm' => 67, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right'],
                [
                    'id' => 'el_items_table',
                    'type' => 'item_table',
                    'binding' => 'items',
                    'x_mm' => 8,
                    'y_mm' => 42,
                    'w_mm' => 281,
                    'h_mm' => 95,
                    'table_config' => [
                        'header_bg' => '#0f172a',
                        'header_color' => '#ffffff',
                        'header_font_size' => 8.5,
                        'row_font_size' => 8.5,
                        'border_color' => '#cbd5e1',
                        'border_width' => 0.3,
                        'cell_padding' => 1.8,
                        'striped_rows' => true,
                        'repeat_header' => true,
                        'number_format' => 'indian',
                        'columns' => $cols,
                    ],
                ],
                ['id' => 'el_words', 'type' => 'field', 'binding' => 'totals.amount_in_words', 'prefix' => 'Amount in Words: ', 'x_mm' => 8, 'y_mm' => 142, 'w_mm' => 170, 'h_mm' => 9, 'font_size' => 8.5, 'bold' => true, 'wrap' => true],
                ['id' => 'el_terms', 'type' => 'field', 'binding' => 'settings.terms_conditions', 'x_mm' => 8, 'y_mm' => 154, 'w_mm' => 150, 'h_mm' => 20, 'font_size' => 7.5, 'wrap' => true],
                ['id' => 'el_taxable', 'type' => 'field', 'binding' => 'totals.taxable_amount', 'prefix' => 'Taxable: ', 'x_mm' => 205, 'y_mm' => 142, 'w_mm' => 84, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right'],
                ['id' => 'el_tax', 'type' => 'field', 'binding' => 'totals.total_tax', 'prefix' => 'Total GST: ', 'x_mm' => 205, 'y_mm' => 148, 'w_mm' => 84, 'h_mm' => 5.5, 'font_size' => 8.5, 'align' => 'right'],
                ['id' => 'el_grand', 'type' => 'field', 'binding' => 'totals.grand_total', 'prefix' => 'Grand Total: ', 'x_mm' => 205, 'y_mm' => 155, 'w_mm' => 84, 'h_mm' => 8, 'font_size' => 12, 'bold' => true, 'align' => 'right', 'bg_color' => '#f1f5f9', 'bg_transparent' => false, 'padding' => 1.5],
                ['id' => 'el_sig_lbl', 'type' => 'field', 'binding' => 'settings.signature_label', 'x_mm' => 225, 'y_mm' => 175, 'w_mm' => 64, 'h_mm' => 6, 'font_size' => 8.5, 'bold' => true, 'align' => 'center'],
            ],
        ]);
    }

    private static function starterA5Compact(): array
    {
        $cols = self::getTableColumnLibrary();
        foreach ($cols as &$c) {
            $c['visible'] = in_array($c['key'], ['sr_no', 'item_name', 'quantity', 'rate', 'gst_percent', 'item_total'], true);
        }
        unset($c);

        return self::validateAndSanitizeDesign([
            'paper_format' => 'a5_portrait',
            'paper_width_mm' => 148,
            'paper_height_mm' => 210,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 6, 'right' => 6, 'bottom' => 6, 'left' => 6],
            'background_color' => '#ffffff',
            'grid_step_mm' => 2,
            'elements' => [
                ['id' => 'el_cname', 'type' => 'field', 'binding' => 'company.name', 'x_mm' => 6, 'y_mm' => 6, 'w_mm' => 86, 'h_mm' => 6.5, 'font_size' => 12.5, 'bold' => true],
                ['id' => 'el_caddr', 'type' => 'field', 'binding' => 'company.address', 'x_mm' => 6, 'y_mm' => 13, 'w_mm' => 86, 'h_mm' => 8, 'font_size' => 7.5, 'wrap' => true],
                ['id' => 'el_cgstin', 'type' => 'field', 'binding' => 'company.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => 6, 'y_mm' => 21.5, 'w_mm' => 65, 'h_mm' => 4.5, 'font_size' => 7.5, 'bold' => true],
                ['id' => 'el_title', 'type' => 'field', 'binding' => 'invoice.title', 'x_mm' => 94, 'y_mm' => 6, 'w_mm' => 48, 'h_mm' => 6.5, 'font_size' => 11, 'bold' => true, 'align' => 'right', 'color' => '#1d4ed8'],
                ['id' => 'el_invno', 'type' => 'field', 'binding' => 'invoice.invoice_number', 'prefix' => '# ', 'x_mm' => 94, 'y_mm' => 13, 'w_mm' => 48, 'h_mm' => 5, 'font_size' => 8.5, 'bold' => true, 'align' => 'right'],
                ['id' => 'el_invdate', 'type' => 'field', 'binding' => 'invoice.invoice_date', 'prefix' => 'Date: ', 'x_mm' => 94, 'y_mm' => 18.5, 'w_mm' => 48, 'h_mm' => 4.5, 'font_size' => 7.5, 'align' => 'right'],
                ['id' => 'el_line1', 'type' => 'line_h', 'x_mm' => 6, 'y_mm' => 27, 'w_mm' => 136, 'h_mm' => 0.6, 'border_color' => '#334155', 'border_width' => 0.4],
                ['id' => 'el_cust_name', 'type' => 'field', 'binding' => 'customer.name', 'prefix' => 'To: ', 'x_mm' => 6, 'y_mm' => 29.5, 'w_mm' => 86, 'h_mm' => 5.5, 'font_size' => 9, 'bold' => true],
                ['id' => 'el_cust_phone', 'type' => 'field', 'binding' => 'customer.phone', 'prefix' => 'Ph: ', 'x_mm' => 94, 'y_mm' => 29.5, 'w_mm' => 48, 'h_mm' => 5, 'font_size' => 8, 'align' => 'right'],
                [
                    'id' => 'el_items_table',
                    'type' => 'item_table',
                    'binding' => 'items',
                    'x_mm' => 6,
                    'y_mm' => 37,
                    'w_mm' => 136,
                    'h_mm' => 90,
                    'table_config' => [
                        'header_bg' => '#f1f5f9',
                        'header_color' => '#0f172a',
                        'header_font_size' => 8,
                        'row_font_size' => 8,
                        'border_color' => '#94a3b8',
                        'border_width' => 0.3,
                        'cell_padding' => 1.5,
                        'striped_rows' => false,
                        'repeat_header' => true,
                        'number_format' => 'indian',
                        'columns' => $cols,
                    ],
                ],
                ['id' => 'el_taxable', 'type' => 'field', 'binding' => 'totals.taxable_amount', 'prefix' => 'Taxable: ', 'x_mm' => 78, 'y_mm' => 132, 'w_mm' => 64, 'h_mm' => 5, 'font_size' => 8, 'align' => 'right'],
                ['id' => 'el_tax', 'type' => 'field', 'binding' => 'totals.total_tax', 'prefix' => 'GST: ', 'x_mm' => 78, 'y_mm' => 137.5, 'w_mm' => 64, 'h_mm' => 5, 'font_size' => 8, 'align' => 'right'],
                ['id' => 'el_grand', 'type' => 'field', 'binding' => 'totals.grand_total', 'prefix' => 'Total: ', 'x_mm' => 78, 'y_mm' => 143.5, 'w_mm' => 64, 'h_mm' => 7.5, 'font_size' => 11, 'bold' => true, 'align' => 'right', 'bg_color' => '#eff6ff', 'bg_transparent' => false, 'padding' => 1.2],
                ['id' => 'el_notes', 'type' => 'field', 'binding' => 'invoice.notes', 'x_mm' => 6, 'y_mm' => 134, 'w_mm' => 68, 'h_mm' => 18, 'font_size' => 7.5, 'wrap' => true],
                ['id' => 'el_sig', 'type' => 'field', 'binding' => 'settings.signature_label', 'x_mm' => 92, 'y_mm' => 170, 'w_mm' => 50, 'h_mm' => 5.5, 'font_size' => 8, 'bold' => true, 'align' => 'center'],
            ],
        ]);
    }

    private static function starterThermal(float $widthMm): array
    {
        $is58 = $widthMm <= 62.0;
        $margin = $is58 ? 2.0 : 3.0;
        $cw = $widthMm - ($margin * 2);
        $fs = $is58 ? 7.5 : 8.5;

        $cols = self::getTableColumnLibrary();
        foreach ($cols as &$c) {
            if ($c['key'] === 'item_name') {
                $c['visible'] = true;
                $c['width_pct'] = 44;
            } elseif ($c['key'] === 'quantity') {
                $c['visible'] = true;
                $c['width_pct'] = 14;
            } elseif ($c['key'] === 'rate') {
                $c['visible'] = true;
                $c['width_pct'] = 20;
            } elseif ($c['key'] === 'item_total') {
                $c['visible'] = true;
                $c['width_pct'] = 22;
            } else {
                $c['visible'] = false;
            }
        }
        unset($c);

        return self::validateAndSanitizeDesign([
            'paper_format' => $is58 ? 'thermal_58mm' : 'thermal_80mm',
            'paper_width_mm' => $widthMm,
            'paper_height_mm' => $is58 ? 165 : 180,
            'orientation' => 'portrait',
            'is_thermal' => true,
            'margins' => ['top' => $margin, 'right' => $margin, 'bottom' => 4, 'left' => $margin],
            'background_color' => '#ffffff',
            'grid_step_mm' => 1,
            'elements' => [
                ['id' => 'el_cname', 'type' => 'field', 'binding' => 'company.name', 'x_mm' => $margin, 'y_mm' => 3, 'w_mm' => $cw, 'h_mm' => 6, 'font_family' => 'Courier New', 'font_size' => $is58 ? 10 : 11.5, 'bold' => true, 'align' => 'center'],
                ['id' => 'el_caddr', 'type' => 'field', 'binding' => 'company.address', 'x_mm' => $margin, 'y_mm' => 9.5, 'w_mm' => $cw, 'h_mm' => 8, 'font_family' => 'Courier New', 'font_size' => $fs - 0.5, 'align' => 'center', 'wrap' => true],
                ['id' => 'el_cphone', 'type' => 'field', 'binding' => 'company.phone', 'prefix' => 'Ph: ', 'x_mm' => $margin, 'y_mm' => 18, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs - 0.5, 'align' => 'center'],
                ['id' => 'el_cgstin', 'type' => 'field', 'binding' => 'company.gstin', 'prefix' => 'GSTIN: ', 'x_mm' => $margin, 'y_mm' => 22.5, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs - 0.5, 'align' => 'center'],
                ['id' => 'el_line1', 'type' => 'line_h', 'x_mm' => $margin, 'y_mm' => 28, 'w_mm' => $cw, 'h_mm' => 0.6, 'border_style' => 'dashed', 'border_color' => '#000000', 'border_width' => 0.3],
                ['id' => 'el_invno', 'type' => 'field', 'binding' => 'invoice.invoice_number', 'prefix' => 'Bill: ', 'x_mm' => $margin, 'y_mm' => 30, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs, 'bold' => true],
                ['id' => 'el_invdate', 'type' => 'field', 'binding' => 'invoice.invoice_date', 'prefix' => 'Date: ', 'x_mm' => $margin, 'y_mm' => 34.5, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs],
                ['id' => 'el_cust', 'type' => 'field', 'binding' => 'customer.name', 'prefix' => 'Cust: ', 'x_mm' => $margin, 'y_mm' => 39, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs],
                [
                    'id' => 'el_items_table',
                    'type' => 'item_table',
                    'binding' => 'items',
                    'x_mm' => $margin,
                    'y_mm' => 45,
                    'w_mm' => $cw,
                    'h_mm' => 58,
                    'font_family' => 'Courier New',
                    'table_config' => [
                        'header_bg' => '#ffffff',
                        'header_color' => '#000000',
                        'header_font_size' => $fs,
                        'row_font_size' => $fs,
                        'border_color' => '#000000',
                        'border_width' => 0.25,
                        'cell_padding' => 1.0,
                        'striped_rows' => false,
                        'repeat_header' => false,
                        'number_format' => 'standard',
                        'columns' => $cols,
                    ],
                ],
                ['id' => 'el_taxable', 'type' => 'field', 'binding' => 'totals.taxable_amount', 'prefix' => 'Subtotal: ', 'x_mm' => $margin, 'y_mm' => 106, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs, 'align' => 'right'],
                ['id' => 'el_tax', 'type' => 'field', 'binding' => 'totals.total_tax', 'prefix' => 'GST: ', 'x_mm' => $margin, 'y_mm' => 110.5, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs, 'align' => 'right'],
                ['id' => 'el_line2', 'type' => 'line_h', 'x_mm' => $margin, 'y_mm' => 116, 'w_mm' => $cw, 'h_mm' => 0.6, 'border_style' => 'dashed', 'border_color' => '#000000', 'border_width' => 0.3],
                ['id' => 'el_grand', 'type' => 'field', 'binding' => 'totals.grand_total', 'prefix' => 'TOTAL: ', 'x_mm' => $margin, 'y_mm' => 118, 'w_mm' => $cw, 'h_mm' => 6.5, 'font_family' => 'Courier New', 'font_size' => $is58 ? 10 : 11.5, 'bold' => true, 'align' => 'right'],
                ['id' => 'el_paid', 'type' => 'field', 'binding' => 'totals.amount_paid', 'prefix' => 'Paid: ', 'x_mm' => $margin, 'y_mm' => 125, 'w_mm' => $cw, 'h_mm' => 4.5, 'font_family' => 'Courier New', 'font_size' => $fs, 'align' => 'right'],
                ['id' => 'el_thanks', 'type' => 'static_text', 'text' => 'Thank you! Visit Again.', 'x_mm' => $margin, 'y_mm' => 134, 'w_mm' => $cw, 'h_mm' => 5.5, 'font_family' => 'Courier New', 'font_size' => $fs, 'bold' => true, 'align' => 'center'],
            ],
        ]);
    }

    private static function starterBlank(): array
    {
        return self::validateAndSanitizeDesign([
            'paper_format' => 'a4_portrait',
            'paper_width_mm' => 210,
            'paper_height_mm' => 297,
            'orientation' => 'portrait',
            'is_thermal' => false,
            'margins' => ['top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8],
            'background_color' => '#ffffff',
            'grid_step_mm' => 2,
            'elements' => [],
        ]);
    }

    /**
     * Strictly validate and sanitize a custom invoice design JSON payload.
     * Prevents XSS, arbitrary code injection, invalid dimensions, and unsupported bindings.
     */
    public static function validateAndSanitizeDesign(array $raw): array
    {
        $paperFormat = (string)($raw['paper_format'] ?? 'a4_portrait');
        if (!array_key_exists($paperFormat, self::PAPER_PRESETS)) {
            $paperFormat = 'custom';
        }
        $preset = self::PAPER_PRESETS[$paperFormat];

        $orientation = strtolower(trim((string)($raw['orientation'] ?? $preset['orientation'])));
        if (!in_array($orientation, ['portrait', 'landscape'], true)) {
            $orientation = $preset['orientation'];
        }

        $isThermal = isset($raw['is_thermal'])
            ? (bool)$raw['is_thermal']
            : (bool)$preset['is_thermal'];

        $paperW = isset($raw['paper_width_mm']) && is_numeric($raw['paper_width_mm'])
            ? (float)$raw['paper_width_mm']
            : (float)$preset['width_mm'];
        $paperH = isset($raw['paper_height_mm']) && is_numeric($raw['paper_height_mm'])
            ? (float)$raw['paper_height_mm']
            : (float)$preset['height_mm'];

        $paperW = round(max(40.0, min(420.0, $paperW)), 2);
        $paperH = round(max(40.0, min(600.0, $paperH)), 2);

        $rawMargins = is_array($raw['margins'] ?? null) ? $raw['margins'] : $preset['margins'];
        $margins = [
            'top'    => round(max(0.0, min(50.0, (float)($rawMargins['top'] ?? $preset['margins']['top']))), 2),
            'right'  => round(max(0.0, min(50.0, (float)($rawMargins['right'] ?? $preset['margins']['right']))), 2),
            'bottom' => round(max(0.0, min(50.0, (float)($rawMargins['bottom'] ?? $preset['margins']['bottom']))), 2),
            'left'   => round(max(0.0, min(50.0, (float)($rawMargins['left'] ?? $preset['margins']['left']))), 2),
        ];

        $bgColor = self::sanitizeColor((string)($raw['background_color'] ?? '#ffffff'), '#ffffff');
        $gridStep = isset($raw['grid_step_mm']) && is_numeric($raw['grid_step_mm'])
            ? round(max(0.5, min(10.0, (float)$raw['grid_step_mm'])), 2)
            : 2.0;

        $allowedBindings = self::getAllowedBindingKeys();
        $rawElements = is_array($raw['elements'] ?? null) ? $raw['elements'] : [];
        if (count($rawElements) > self::MAX_ELEMENTS) {
            throw new \InvalidArgumentException('Design exceeds maximum allowed element limit (' . self::MAX_ELEMENTS . ').');
        }

        $elements = [];
        $usedIds = [];
        foreach ($rawElements as $idx => $el) {
            if (!is_array($el)) {
                continue;
            }
            $type = strtolower(trim((string)($el['type'] ?? 'static_text')));
            if (!in_array($type, self::ALLOWED_ELEMENT_TYPES, true)) {
                continue;
            }

            $rawId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($el['id'] ?? ''));
            if ($rawId === '' || isset($usedIds[$rawId])) {
                $rawId = 'el_' . ($idx + 1) . '_' . substr(md5($type . $idx), 0, 5);
            }
            $usedIds[$rawId] = true;

            $binding = trim((string)($el['binding'] ?? ''));
            if ($type === 'field' && !in_array($binding, $allowedBindings, true)) {
                $binding = 'company.name';
            } elseif ($type === 'item_table') {
                $binding = 'items';
            } elseif ($type === 'company_logo') {
                $binding = 'company.logo';
            } elseif ($type === 'signature') {
                $binding = 'company.signature';
            } elseif ($type === 'upi_qr') {
                $binding = 'company.upi_qr';
            } elseif ($type === 'page_number') {
                $binding = 'page.number';
            }

            $x = round(max(0.0, min($paperW - 1.0, (float)($el['x_mm'] ?? $margins['left']))), 2);
            $y = round(max(0.0, min(max($paperH, 600.0) - 1.0, (float)($el['y_mm'] ?? $margins['top']))), 2);
            $minW = ($type === 'line_v') ? 0.3 : 3.0;
            $minH = ($type === 'line_h') ? 0.3 : 2.5;
            $w = round(max($minW, min($paperW, (float)($el['w_mm'] ?? 45.0))), 2);
            $h = round(max($minH, min(max($paperH, 600.0), (float)($el['h_mm'] ?? 8.0))), 2);

            $fontFamily = (string)($el['font_family'] ?? 'Segoe UI');
            if (!in_array($fontFamily, self::ALLOWED_FONTS, true)) {
                $fontFamily = 'Segoe UI';
            }

            $align = strtolower((string)($el['align'] ?? 'left'));
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                $align = 'left';
            }
            $valign = strtolower((string)($el['valign'] ?? 'top'));
            if (!in_array($valign, ['top', 'middle', 'bottom'], true)) {
                $valign = 'top';
            }
            $borderStyle = strtolower((string)($el['border_style'] ?? ($type === 'line_h' || $type === 'line_v' || $type === 'rectangle' ? 'solid' : 'none')));
            if (!in_array($borderStyle, self::ALLOWED_BORDER_STYLES, true)) {
                $borderStyle = 'none';
            }

            $clean = [
                'id' => $rawId,
                'type' => $type,
                'binding' => $binding,
                'text' => self::sanitizeText((string)($el['text'] ?? ''), 1000),
                'prefix' => self::sanitizeText((string)($el['prefix'] ?? ''), 120),
                'suffix' => self::sanitizeText((string)($el['suffix'] ?? ''), 120),
                'x_mm' => $x,
                'y_mm' => $y,
                'w_mm' => $w,
                'h_mm' => $h,
                'z_index' => max(1, min(100, (int)($el['z_index'] ?? ($idx + 1)))),
                'visible' => array_key_exists('visible', $el) ? (bool)$el['visible'] : true,
                'font_family' => $fontFamily,
                'font_size' => round(max(5.0, min(48.0, (float)($el['font_size'] ?? 9.0))), 1),
                'bold' => !empty($el['bold']),
                'italic' => !empty($el['italic']),
                'underline' => !empty($el['underline']),
                'align' => $align,
                'valign' => $valign,
                'wrap' => !empty($el['wrap']),
                'color' => self::sanitizeColor((string)($el['color'] ?? '#0f172a'), '#0f172a'),
                'bg_color' => self::sanitizeColor((string)($el['bg_color'] ?? '#ffffff'), '#ffffff'),
                'bg_transparent' => array_key_exists('bg_transparent', $el) ? (bool)$el['bg_transparent'] : true,
                'border_style' => $borderStyle,
                'border_color' => self::sanitizeColor((string)($el['border_color'] ?? '#94a3b8'), '#94a3b8'),
                'border_width' => round(max(0.0, min(5.0, (float)($el['border_width'] ?? ($borderStyle !== 'none' ? 0.3 : 0.0)))), 2),
                'border_radius' => round(max(0.0, min(20.0, (float)($el['border_radius'] ?? 0.0))), 2),
                'padding' => round(max(0.0, min(15.0, (float)($el['padding'] ?? 0.0))), 2),
                'margin' => round(max(0.0, min(15.0, (float)($el['margin'] ?? 0.0))), 2),
            ];

            if ($type === 'image') {
                $clean['image_data'] = self::sanitizeEmbeddedImageData((string)($el['image_data'] ?? ''));
            }

            if ($type === 'qr_code') {
                $clean['qr_value'] = self::sanitizeText((string)($el['qr_value'] ?? ''), 400);
            }

            if ($type === 'item_table') {
                $clean['table_config'] = self::sanitizeTableConfig(is_array($el['table_config'] ?? null) ? $el['table_config'] : []);
            }

            $elements[] = $clean;
        }

        return [
            'paper_format' => $paperFormat,
            'paper_width_mm' => $paperW,
            'paper_height_mm' => $paperH,
            'orientation' => $orientation,
            'is_thermal' => $isThermal,
            'auto_cut' => array_key_exists('auto_cut', $raw) ? (bool)$raw['auto_cut'] : $isThermal,
            'margins' => $margins,
            'background_color' => $bgColor,
            'grid_step_mm' => $gridStep,
            'elements' => $elements,
        ];
    }

    private static function sanitizeTableConfig(array $raw): array
    {
        $defaultCols = self::getTableColumnLibrary();
        $allowedByKey = [];
        foreach ($defaultCols as $c) {
            $allowedByKey[$c['key']] = $c;
        }

        $cleanCols = [];
        $seen = [];
        $rawCols = is_array($raw['columns'] ?? null) ? $raw['columns'] : $defaultCols;
        foreach ($rawCols as $rc) {
            if (!is_array($rc)) continue;
            $k = (string)($rc['key'] ?? '');
            if (!isset($allowedByKey[$k]) || isset($seen[$k])) continue;
            $seen[$k] = true;
            $def = $allowedByKey[$k];
            $align = strtolower((string)($rc['align'] ?? $def['align']));
            if (!in_array($align, ['left', 'center', 'right'], true)) {
                $align = $def['align'];
            }
            $cleanCols[] = [
                'key' => $k,
                'label' => self::sanitizeText((string)($rc['label'] ?? $def['label']), 40) ?: $def['label'],
                'width_pct' => round(max(3.0, min(70.0, (float)($rc['width_pct'] ?? $def['width_pct']))), 1),
                'align' => $align,
                'visible' => array_key_exists('visible', $rc) ? (bool)$rc['visible'] : (bool)$def['visible'],
            ];
        }
        // Append any missing standard columns as hidden so users can always re-enable them
        foreach ($defaultCols as $def) {
            if (!isset($seen[$def['key']])) {
                $def['visible'] = false;
                $cleanCols[] = $def;
            }
        }

        $numFmt = strtolower((string)($raw['number_format'] ?? 'indian'));
        if (!in_array($numFmt, ['indian', 'standard'], true)) {
            $numFmt = 'indian';
        }

        $borderStyle = strtolower(trim((string)($raw['border_style'] ?? 'solid')));
        if (!in_array($borderStyle, self::ALLOWED_BORDER_STYLES, true)) {
            $borderStyle = 'solid';
        }
        $rawBw = array_key_exists('border_width', $raw) && is_numeric($raw['border_width'])
            ? (float)$raw['border_width']
            : ($borderStyle === 'none' ? 0.0 : 0.3);

        $layoutMode = strtolower(trim((string)($raw['layout_mode'] ?? 'standard')));
        if (!in_array($layoutMode, ['standard', 'thermal_compact', 'thermal_table'], true)) {
            $layoutMode = 'standard';
        }

        return [
            'layout_mode' => $layoutMode,
            'header_bg' => self::sanitizeColor((string)($raw['header_bg'] ?? '#1e293b'), '#1e293b'),
            'header_color' => self::sanitizeColor((string)($raw['header_color'] ?? '#ffffff'), '#ffffff'),
            'header_font_size' => round(max(5.0, min(24.0, (float)($raw['header_font_size'] ?? 8.5))), 1),
            'header_bold' => array_key_exists('header_bold', $raw) ? (bool)$raw['header_bold'] : true,
            'header_italic' => !empty($raw['header_italic']),
            'row_font_size' => round(max(5.0, min(24.0, (float)($raw['row_font_size'] ?? 8.5))), 1),
            'row_bold' => !empty($raw['row_bold']),
            'row_italic' => !empty($raw['row_italic']),
            'row_color' => self::sanitizeColor((string)($raw['row_color'] ?? '#0f172a'), '#0f172a'),
            'border_style' => $borderStyle,
            'border_color' => self::sanitizeColor((string)($raw['border_color'] ?? '#cbd5e1'), '#cbd5e1'),
            'border_width' => round(max(0.0, min(3.0, $rawBw)), 2),
            'cell_padding' => round(max(0.5, min(6.0, (float)($raw['cell_padding'] ?? 2.0))), 2),
            'striped_rows' => !empty($raw['striped_rows']),
            'repeat_header' => array_key_exists('repeat_header', $raw) ? (bool)$raw['repeat_header'] : true,
            'number_format' => $numFmt,
            'columns' => $cleanCols,
        ];
    }

    private static function sanitizeColor(string $val, string $fallback): string
    {
        $v = trim($val);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $v) || preg_match('/^#[0-9a-fA-F]{3}$/', $v)) {
            return strtolower($v);
        }
        return $fallback;
    }

    private static function sanitizeText(string $val, int $maxLen): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $val) ?? '';
        $clean = str_replace(['<?php', '<?=', '?>'], '', $clean);
        if (mb_strlen($clean) > $maxLen) {
            $clean = mb_substr($clean, 0, $maxLen);
        }
        return $clean;
    }

    /**
     * Validate embedded static raster images only (PNG, JPEG, WebP). Blocks SVG/HTML/JS/paths.
     */
    public static function sanitizeEmbeddedImageData(string $dataUri): string
    {
        $v = trim($dataUri);
        if ($v === '') {
            return '';
        }
        if (strlen($v) > (int)(self::MAX_IMAGE_DATA_BYTES * 1.4)) {
            throw new \InvalidArgumentException('Embedded image exceeds 512 KB limit.');
        }
        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,([A-Za-z0-9+\/=]+)$/', $v, $m)) {
            throw new \InvalidArgumentException('Only PNG, JPEG, or WebP images are allowed in invoice designs.');
        }
        $decoded = base64_decode($m[2], true);
        if ($decoded === false || strlen($decoded) === 0 || strlen($decoded) > self::MAX_IMAGE_DATA_BYTES) {
            throw new \InvalidArgumentException('Invalid or oversized embedded image data.');
        }
        // Verify magic bytes so non-image payloads disguised as base64 are rejected
        $mime = strtolower($m[1]);
        $validMagic = match ($mime) {
            'png' => str_starts_with($decoded, "\x89PNG\r\n\x1a\n"),
            'jpeg', 'jpg' => str_starts_with($decoded, "\xFF\xD8\xFF"),
            'webp' => str_starts_with($decoded, "RIFF") && substr($decoded, 8, 4) === 'WEBP',
            default => false,
        };
        if (!$validMagic) {
            throw new \InvalidArgumentException('Embedded image file header is invalid.');
        }
        return $v;
    }

    /* =========================================================================
     * CRUD OPERATIONS (Company-Scoped)
     * ========================================================================= */

    public static function listByCompany(int $companyId, ?string $documentType = null): array
    {
        self::ensureSchema();
        if ($companyId <= 0) {
            return [];
        }
        $db = Database::getInstance();
        $sql = "SELECT * FROM `custom_invoice_designs` WHERE `company_id` = :cid";
        $params = ['cid' => $companyId];
        if ($documentType !== null && array_key_exists($documentType, self::DOCUMENT_TYPES)) {
            $sql .= " AND `document_type` = :doc";
            $params['doc'] = $documentType;
        }
        $sql .= " ORDER BY `is_active` DESC, `updated_at` DESC, `id` DESC";
        $rows = $db->fetchAll($sql, $params);
        foreach ($rows as &$r) {
            $decoded = json_decode((string)$r['design_json'], true);
            $r['design'] = is_array($decoded) ? self::validateAndSanitizeDesign($decoded) : self::starterA4Gst();
            $r['is_active'] = !empty($r['is_active']);
            $r['is_thermal'] = !empty($r['is_thermal']);
        }
        unset($r);
        return $rows;
    }

    public static function findById(int $companyId, int $designId): ?array
    {
        self::ensureSchema();
        if ($companyId <= 0 || $designId <= 0) {
            return null;
        }
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT * FROM `custom_invoice_designs` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
            ['id' => $designId, 'cid' => $companyId]
        );
        if (!$row) {
            return null;
        }
        $decoded = json_decode((string)$row['design_json'], true);
        $row['design'] = is_array($decoded) ? self::validateAndSanitizeDesign($decoded) : self::starterA4Gst();
        $row['is_active'] = !empty($row['is_active']);
        $row['is_thermal'] = !empty($row['is_thermal']);
        return $row;
    }

    public static function getActiveForDocument(int $companyId, string $documentType = 'sales_invoice'): ?array
    {
        self::ensureSchema();
        if ($companyId <= 0) {
            return null;
        }
        if (!array_key_exists($documentType, self::DOCUMENT_TYPES)) {
            $documentType = 'sales_invoice';
        }
        $db = Database::getInstance();
        $row = $db->fetchOne(
            "SELECT * FROM `custom_invoice_designs`
             WHERE `company_id` = :cid AND `document_type` = :doc AND `is_active` = 1
             ORDER BY `updated_at` DESC LIMIT 1",
            ['cid' => $companyId, 'doc' => $documentType]
        );
        if (!$row) {
            return null;
        }
        $decoded = json_decode((string)$row['design_json'], true);
        $row['design'] = is_array($decoded) ? self::validateAndSanitizeDesign($decoded) : self::starterA4Gst();
        $row['is_active'] = true;
        $row['is_thermal'] = !empty($row['is_thermal']);
        return $row;
    }

    public static function save(
        int $companyId,
        int $userId,
        string $name,
        string $documentType,
        array $rawDesign,
        ?int $designId = null,
        bool $setActive = false
    ): array {
        self::ensureSchema();
        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Active company is required.');
        }
        $cleanName = trim(self::sanitizeText($name, 140));
        if ($cleanName === '') {
            throw new \InvalidArgumentException('Design name is required.');
        }
        if (!array_key_exists($documentType, self::DOCUMENT_TYPES)) {
            $documentType = 'sales_invoice';
        }

        $design = self::validateAndSanitizeDesign($rawDesign);
        $json = json_encode($design, JSON_UNESCAPED_UNICODE);

        $db = Database::getInstance();
        $savedId = $db->transaction(function (Database $db) use ($companyId, $userId, $cleanName, $documentType, $design, $json, $designId, $setActive): int {
            if ($setActive) {
                $db->execute(
                    "UPDATE `custom_invoice_designs` SET `is_active` = 0 WHERE `company_id` = :cid AND `document_type` = :doc",
                    ['cid' => $companyId, 'doc' => $documentType]
                );
            }

            if ($designId !== null && $designId > 0) {
                $existing = $db->fetchOne(
                    "SELECT `id`, `is_active` FROM `custom_invoice_designs` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $designId, 'cid' => $companyId]
                );
                if ($existing) {
                    $activeVal = $setActive ? 1 : (int)$existing['is_active'];
                    $db->execute(
                        "UPDATE `custom_invoice_designs`
                         SET `name` = :name, `document_type` = :doc, `paper_format` = :pf,
                             `paper_width_mm` = :pw, `paper_height_mm` = :ph, `orientation` = :ori,
                             `is_thermal` = :th, `is_active` = :act, `design_json` = :json,
                             `updated_by` = :uid, `updated_at` = NOW()
                         WHERE `id` = :id AND `company_id` = :cid",
                        [
                            'name' => $cleanName,
                            'doc' => $documentType,
                            'pf' => $design['paper_format'],
                            'pw' => $design['paper_width_mm'],
                            'ph' => $design['paper_height_mm'],
                            'ori' => $design['orientation'],
                            'th' => $design['is_thermal'] ? 1 : 0,
                            'act' => $activeVal,
                            'json' => $json,
                            'uid' => $userId ?: null,
                            'id' => $designId,
                            'cid' => $companyId,
                        ]
                    );
                    return $designId;
                }
            }

            $db->execute(
                "INSERT INTO `custom_invoice_designs`
                 (`company_id`, `name`, `document_type`, `paper_format`, `paper_width_mm`, `paper_height_mm`, `orientation`, `is_thermal`, `is_active`, `design_version`, `schema_version`, `design_json`, `created_by`, `updated_by`, `created_at`, `updated_at`)
                 VALUES
                 (:cid, :name, :doc, :pf, :pw, :ph, :ori, :th, :act, :dver, :sver, :json, :cby, :uby, NOW(), NOW())",
                [
                    'cid' => $companyId,
                    'name' => $cleanName,
                    'doc' => $documentType,
                    'pf' => $design['paper_format'],
                    'pw' => $design['paper_width_mm'],
                    'ph' => $design['paper_height_mm'],
                    'ori' => $design['orientation'],
                    'th' => $design['is_thermal'] ? 1 : 0,
                    'act' => $setActive ? 1 : 0,
                    'dver' => self::DESIGN_FORMAT_VERSION,
                    'sver' => self::SCHEMA_VERSION,
                    'json' => $json,
                    'cby' => $userId ?: null,
                    'uby' => $userId ?: null,
                ]
            );
            return (int)$db->lastInsertId();
        });

        return self::findById($companyId, $savedId);
    }

    public static function setActive(int $companyId, int $designId, int $userId = 0): array
    {
        self::ensureSchema();
        $row = self::findById($companyId, $designId);
        if (!$row) {
            throw new \InvalidArgumentException('Custom invoice design not found.');
        }
        $db = Database::getInstance();
        $db->transaction(function (Database $db) use ($companyId, $designId, $row, $userId) {
            $db->execute(
                "UPDATE `custom_invoice_designs` SET `is_active` = 0 WHERE `company_id` = :cid AND `document_type` = :doc",
                ['cid' => $companyId, 'doc' => $row['document_type']]
            );
            $db->execute(
                "UPDATE `custom_invoice_designs` SET `is_active` = 1, `updated_by` = :uid, `updated_at` = NOW() WHERE `id` = :id AND `company_id` = :cid",
                ['uid' => $userId ?: null, 'id' => $designId, 'cid' => $companyId]
            );
        });
        return self::findById($companyId, $designId);
    }

    public static function deactivateAllForDocument(int $companyId, string $documentType = 'sales_invoice'): void
    {
        self::ensureSchema();
        if ($companyId <= 0) {
            return;
        }
        $db = Database::getInstance();
        $db->execute(
            "UPDATE `custom_invoice_designs` SET `is_active` = 0 WHERE `company_id` = :cid AND `document_type` = :doc",
            ['cid' => $companyId, 'doc' => $documentType]
        );
    }

    public static function duplicate(int $companyId, int $designId, int $userId = 0): array
    {
        $row = self::findById($companyId, $designId);
        if (!$row) {
            throw new \InvalidArgumentException('Custom invoice design not found.');
        }
        $copyName = mb_substr($row['name'], 0, 125) . ' (Copy)';
        return self::save($companyId, $userId, $copyName, $row['document_type'], $row['design'], null, false);
    }

    public static function delete(int $companyId, int $designId): bool
    {
        self::ensureSchema();
        $row = self::findById($companyId, $designId);
        if (!$row) {
            return false;
        }
        $db = Database::getInstance();
        $db->execute(
            "DELETE FROM `custom_invoice_designs` WHERE `id` = :id AND `company_id` = :cid",
            ['id' => $designId, 'cid' => $companyId]
        );
        return true;
    }

    /* =========================================================================
     * PORTABLE `.myslipdesign` EXPORT & VALIDATED IMPORT
     * ========================================================================= */

    /**
     * Build a clean, portable `.myslipdesign` export structure with ZERO tenant IDs or transaction data.
     */
    public static function buildExportPackage(array $designRow): array
    {
        $design = is_array($designRow['design'] ?? null)
            ? self::validateAndSanitizeDesign($designRow['design'])
            : self::validateAndSanitizeDesign(json_decode((string)($designRow['design_json'] ?? '{}'), true) ?: []);

        return [
            'format' => self::DESIGN_FORMAT_ID,
            'format_version' => self::DESIGN_FORMAT_VERSION,
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'template' => [
                'name' => (string)($designRow['name'] ?? 'Custom Invoice Design'),
                'version' => (string)($designRow['design_version'] ?? '1.0'),
                'document_type' => (string)($designRow['document_type'] ?? 'sales_invoice'),
                'paper_format' => $design['paper_format'],
                'paper_width_mm' => $design['paper_width_mm'],
                'paper_height_mm' => $design['paper_height_mm'],
                'orientation' => $design['orientation'],
                'is_thermal' => $design['is_thermal'],
                'auto_cut' => !empty($design['auto_cut']),
                'margins' => $design['margins'],
                'background_color' => $design['background_color'],
                'grid_step_mm' => $design['grid_step_mm'],
                'elements' => $design['elements'],
            ],
        ];
    }

    /**
     * Generate safe local download filename ending in `.myslipdesign`.
     */
    public static function buildExportFilename(string $templateName): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $templateName), '-'));
        if ($slug === '') {
            $slug = 'custom-invoice-design';
        }
        return substr($slug, 0, 64) . '.myslipdesign';
    }

    /**
     * Strictly validate and parse an imported `.myslipdesign` JSON string.
     * Rejects corrupted JSON, unsupported versions, script/PHP injection, and oversized payloads.
     */
    public static function validateAndParseImport(string $rawContent): array
    {
        if (trim($rawContent) === '') {
            throw new \InvalidArgumentException('Uploaded design file is empty.');
        }
        if (strlen($rawContent) > self::MAX_IMPORT_BYTES) {
            throw new \InvalidArgumentException('Design file exceeds the 2 MB maximum size limit.');
        }
        // Reject raw script/PHP tags anywhere in the file before parsing
        if (preg_match('/<\?php|<\?=|<script\b|javascript:/i', $rawContent)) {
            throw new \InvalidArgumentException('Security violation: design file contains disallowed script or executable markup.');
        }

        $decoded = json_decode($rawContent, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Invalid .myslipdesign file: malformed JSON content.');
        }

        $format = (string)($decoded['format'] ?? '');
        if ($format !== self::DESIGN_FORMAT_ID) {
            throw new \InvalidArgumentException('Unsupported file format. Please upload a valid MYSLIP .myslipdesign file.');
        }

        $formatVersion = (string)($decoded['format_version'] ?? '');
        if (!in_array($formatVersion, ['1.0'], true)) {
            throw new \InvalidArgumentException("Unsupported .myslipdesign format version [{$formatVersion}].");
        }

        $tpl = $decoded['template'] ?? null;
        if (!is_array($tpl)) {
            throw new \InvalidArgumentException('Invalid .myslipdesign file: missing template definition.');
        }

        $docType = (string)($tpl['document_type'] ?? 'sales_invoice');
        if (!array_key_exists($docType, self::DOCUMENT_TYPES)) {
            $docType = 'sales_invoice';
        }

        $sanitizedDesign = self::validateAndSanitizeDesign($tpl);
        $suggestedName = trim(self::sanitizeText((string)($tpl['name'] ?? 'Imported Invoice Design'), 140));
        if ($suggestedName === '') {
            $suggestedName = 'Imported Invoice Design';
        }

        return [
            'format_version' => $formatVersion,
            'name' => $suggestedName,
            'document_type' => $docType,
            'document_type_label' => self::DOCUMENT_TYPES[$docType] ?? 'Sales Invoice',
            'paper_format' => $sanitizedDesign['paper_format'],
            'paper_label' => self::PAPER_PRESETS[$sanitizedDesign['paper_format']]['label'] ?? 'Custom',
            'paper_width_mm' => $sanitizedDesign['paper_width_mm'],
            'paper_height_mm' => $sanitizedDesign['paper_height_mm'],
            'orientation' => $sanitizedDesign['orientation'],
            'is_thermal' => $sanitizedDesign['is_thermal'],
            'element_count' => count($sanitizedDesign['elements']),
            'has_item_table' => !empty(array_filter($sanitizedDesign['elements'], fn($e) => ($e['type'] ?? '') === 'item_table')),
            'design' => $sanitizedDesign,
        ];
    }
}
