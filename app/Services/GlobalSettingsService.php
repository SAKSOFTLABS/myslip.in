<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;

/**
 * Tenant-Scoped Global Application Settings Service (Shared across Cloud & Offline Editions)
 *
 * Persists extensible per-company customization flags in `company_settings`.
 * Every setting defaults safely so existing companies keep unchanged behavior.
 */
class GlobalSettingsService
{
    public const KEY_SALES_ITEM_DISCOUNT = 'sales_amount_wise_discount';
    public const KEY_SALES_ITEM_DISCOUNT_PCT = 'sales_percent_wise_discount';
    public const KEY_PURCHASE_ITEM_DISCOUNT = 'purchase_amount_wise_discount';
    public const KEY_PURCHASE_ITEM_DISCOUNT_PCT = 'purchase_percent_wise_discount';
    public const KEY_VOUCHER_NUMBER_PREFIX_ENABLED = 'voucher_number_prefix_enabled';
    public const KEY_VOUCHER_NUMBER_PREFIX_CONFIG = 'voucher_number_prefix_config';
    public const KEY_SET_SALE_PRICE_IN_PURCHASE = 'purchase_set_sale_price';
    public const KEY_SET_SALE_PRICE_DISPLAY_MODE = 'purchase_set_sale_price_mode';
    public const KEY_SHOW_PURCHASE_COST_IN_SALES = 'sales_show_purchase_cost';
    public const KEY_ENABLE_PRE_ORDER = 'enable_pre_order';
    public const KEY_ENABLE_SALES_SETTLEMENT = 'sales_enable_settlement_window';
    public const KEY_ENABLE_PURCHASE_SETTLEMENT = 'purchase_enable_settlement_window';
    public const KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE = 'enable_item_picture_against_barcode';
    public const KEY_ENABLE_DELIVERY_STATUS_UPDATE = 'enable_delivery_status_update';
    public const KEY_ENABLE_BILL_ADJUSTMENTS_SALES = 'enable_bill_adjustments_sales';
    public const KEY_ENABLE_BILL_ADJUSTMENTS_PURCHASE = 'enable_bill_adjustments_purchase';
    public const KEY_ENABLE_SALES_POS = 'enable_sales_pos_window';
    public const KEY_ENABLE_BARCODE = 'enable_barcode';
    public const KEY_SALES_TAX_INCLUSIVE = 'sales_tax_inclusive';
    public const KEY_PURCHASE_TAX_INCLUSIVE = 'purchase_tax_inclusive';

    public const SALE_PRICE_MODE_POPUP = 'popup';
    public const SALE_PRICE_MODE_GRID = 'grid';

    // Backward-compatible constant aliases
    public const KEY_SALES_AMOUNT_DISCOUNT = self::KEY_SALES_ITEM_DISCOUNT;
    public const KEY_PURCHASE_AMOUNT_DISCOUNT = self::KEY_PURCHASE_ITEM_DISCOUNT;

    /**
     * Authoritative defaults for all Global Settings keys.
     * Add future Global Settings keys here.
     */
    public const DEFAULTS = [
        self::KEY_SALES_ITEM_DISCOUNT => false,
        self::KEY_SALES_ITEM_DISCOUNT_PCT => true,
        self::KEY_PURCHASE_ITEM_DISCOUNT => false,
        self::KEY_PURCHASE_ITEM_DISCOUNT_PCT => true,
        self::KEY_VOUCHER_NUMBER_PREFIX_ENABLED => false,
        self::KEY_SET_SALE_PRICE_IN_PURCHASE => false,
        self::KEY_SET_SALE_PRICE_DISPLAY_MODE => self::SALE_PRICE_MODE_POPUP,
        self::KEY_SHOW_PURCHASE_COST_IN_SALES => false,
        self::KEY_ENABLE_PRE_ORDER => false,
        self::KEY_ENABLE_SALES_SETTLEMENT => false,
        self::KEY_ENABLE_PURCHASE_SETTLEMENT => false,
        self::KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE => false,
        self::KEY_ENABLE_DELIVERY_STATUS_UPDATE => false,
        self::KEY_ENABLE_BILL_ADJUSTMENTS_SALES => false,
        self::KEY_ENABLE_BILL_ADJUSTMENTS_PURCHASE => false,
        self::KEY_ENABLE_SALES_POS => false,
        self::KEY_ENABLE_BARCODE => false,
        self::KEY_SALES_TAX_INCLUSIVE => false,
        self::KEY_PURCHASE_TAX_INCLUSIVE => false,
    ];

    /**
     * Ordered sections & settings registry for the Global Settings UI.
     * Add future settings here to automatically render with serial numbers and toggles.
     */
    public static function getSchema(): array
    {
        return [
            [
                'title' => 'VOUCHER SETTINGS',
                'items' => [
                    [
                        'key' => self::KEY_SALES_ITEM_DISCOUNT,
                        'label' => 'Item-Wise Discount in Sales',
                    ],
                    [
                        'key' => self::KEY_SALES_ITEM_DISCOUNT_PCT,
                        'label' => 'Item-Wise Discount% in Sales',
                    ],
                    [
                        'key' => self::KEY_PURCHASE_ITEM_DISCOUNT,
                        'label' => 'Item-Wise Discount in Purchase',
                    ],
                    [
                        'key' => self::KEY_PURCHASE_ITEM_DISCOUNT_PCT,
                        'label' => 'Item-Wise Discount% in Purchase',
                    ],
                    [
                        'key' => self::KEY_VOUCHER_NUMBER_PREFIX_ENABLED,
                        'label' => 'Voucher Number Prefix',
                        'configure_modal' => 'voucherPrefixModal',
                    ],
                    [
                        'key' => self::KEY_SET_SALE_PRICE_IN_PURCHASE,
                        'label' => 'Set Sale Price in Purchase',
                        'configure_modal' => 'salePricePurchaseModal',
                    ],
                    [
                        'key' => self::KEY_SHOW_PURCHASE_COST_IN_SALES,
                        'label' => 'Show Purchase Cost in Sales',
                    ],
                    [
                        'key' => self::KEY_ENABLE_PRE_ORDER,
                        'label' => 'Enable Pre-Order',
                    ],
                    [
                        'key' => self::KEY_ENABLE_SALES_SETTLEMENT,
                        'label' => 'Enable Settlement Window in Sales',
                    ],
                    [
                        'key' => self::KEY_ENABLE_PURCHASE_SETTLEMENT,
                        'label' => 'Enable Settlement Window in Purchase',
                    ],
                    [
                        'key' => self::KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE,
                        'label' => 'Enable Item Picture Against Barcode',
                        'configure_modal' => 'itemPictureStorageModal',
                    ],
                    [
                        'key' => self::KEY_ENABLE_DELIVERY_STATUS_UPDATE,
                        'label' => 'Enable Delivery Status Update',
                    ],
                    [
                        'key' => self::KEY_ENABLE_BILL_ADJUSTMENTS_SALES,
                        'label' => 'Enable Bill Adjustments in Sales',
                    ],
                    [
                        'key' => self::KEY_ENABLE_BILL_ADJUSTMENTS_PURCHASE,
                        'label' => 'Enable Bill Adjustments in Purchase',
                    ],
                    [
                        'key' => self::KEY_ENABLE_SALES_POS,
                        'label' => 'Enable Sales POS Window',
                    ],
                ],
            ],
            [
                'title' => 'PRICING & TAX CONFIGURATION',
                'items' => [
                    [
                        'key' => self::KEY_SALES_TAX_INCLUSIVE,
                        'label' => 'Tax Inclusive Pricing in Sales',
                    ],
                    [
                        'key' => self::KEY_PURCHASE_TAX_INCLUSIVE,
                        'label' => 'Tax Inclusive Pricing in Purchase',
                    ],
                ],
            ],
            [
                'title' => 'PREMIUM FEATURES',
                'items' => [
                    [
                        'key' => self::KEY_ENABLE_BARCODE,
                        'label' => 'Enable Barcode',
                        'configure_modal' => 'barcodeConfigModal',
                        'configure_requires_enabled' => true,
                    ],
                ],
            ],
        ];
    }

    /**
     * Supported voucher types for Voucher Number Prefix & Digit Configuration.
     */
    public static function getSupportedVoucherTypes(): array
    {
        return [
            'sale'            => ['label' => 'Sales Invoice',    'placeholder' => 'e.g. INV-', 'default_digits' => 3],
            'purchase'        => ['label' => 'Purchase Invoice', 'placeholder' => 'e.g. PUR-', 'default_digits' => 4],
            'sales_return'    => ['label' => 'Sales Return',     'placeholder' => 'e.g. SR-',  'default_digits' => 3],
            'purchase_return' => ['label' => 'Purchase Return',  'placeholder' => 'e.g. PR-',  'default_digits' => 3],
            'receipt'         => ['label' => 'Receipt',          'placeholder' => 'e.g. REC-', 'default_digits' => 3],
            'payment'         => ['label' => 'Payment',          'placeholder' => 'e.g. PAY-', 'default_digits' => 3],
            'journal'         => ['label' => 'Journal',          'placeholder' => 'e.g. JV-',  'default_digits' => 4],
            'opening_stock'   => ['label' => 'Opening Stock',    'placeholder' => 'e.g. OPN-', 'default_digits' => 4],
            'pre_order'       => ['label' => 'Pre-Order',        'placeholder' => 'e.g. PO-',  'default_digits' => 4],
        ];
    }

    /** @var array<int, array<string, mixed>> */
    private static array $cache = [];
    /** @var array<int, array<string, array{prefix:string,digits:int}>> */
    private static array $voucherPrefixConfigCache = [];
    private static bool $tableChecked = false;
    private static bool $numberingSeriesSchemaChecked = false;
    /** @var array<string, bool> */
    private static array $taxInclusiveColCache = [];

    /**
     * Ensure `numbering_series.voucher_type` supports all voucher types (including opening_stock).
     * Never runs DDL inside an active transaction.
     */
    public static function ensureNumberingSeriesSchema(): void
    {
        if (self::$numberingSeriesSchemaChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            $col = $db->fetchOne("SHOW COLUMNS FROM `numbering_series` LIKE 'voucher_type'");
            if ($col && stripos((string)($col['Type'] ?? ''), 'varchar') !== false) {
                self::$numberingSeriesSchemaChecked = true;
                return;
            }
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            $db->execute(
                "ALTER TABLE `numbering_series`
                 MODIFY COLUMN `voucher_type` VARCHAR(30) NOT NULL,
                 MODIFY COLUMN `prefix` VARCHAR(30) NOT NULL DEFAULT '',
                 MODIFY COLUMN `zero_pad` TINYINT UNSIGNED NOT NULL DEFAULT 3"
            );
            self::$numberingSeriesSchemaChecked = true;
        } catch (\Throwable $e) {
            error_log('GlobalSettingsService::ensureNumberingSeriesSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Safely ensure `tax_inclusive` column exists on `sales` or `purchases` outside transactions.
     */
    public static function ensureTransactionTaxInclusiveColumn(string $table): bool
    {
        if ($table !== 'sales' && $table !== 'purchases') {
            return false;
        }
        if (isset(self::$taxInclusiveColCache[$table])) {
            return self::$taxInclusiveColCache[$table];
        }
        try {
            $db = Database::getInstance();
            $cols = $db->fetchAll("SHOW COLUMNS FROM `{$table}` LIKE 'tax_inclusive'");
            if (!empty($cols)) {
                self::$taxInclusiveColCache[$table] = true;
                return true;
            }
            if ($db->getConnection()->inTransaction()) {
                return false;
            }
            $db->execute("ALTER TABLE `{$table}` ADD COLUMN `tax_inclusive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_interstate`");
            self::$taxInclusiveColCache[$table] = true;
            return true;
        } catch (\Throwable $e) {
            error_log("GlobalSettingsService::ensureTransactionTaxInclusiveColumn({$table}) warning: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ensure `company_settings` table exists (safe & idempotent for older Cloud/Offline databases)
     */
    public static function ensureTable(): void
    {
        if (self::$tableChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            $exists = $db->fetchAll("SHOW TABLES LIKE 'company_settings'");
            if (!empty($exists)) {
                self::$tableChecked = true;
                return;
            }
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            $db->execute(
                "CREATE TABLE IF NOT EXISTS `company_settings` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `setting_key` VARCHAR(100) NOT NULL,
                    `setting_value` TEXT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uk_comp_key` (`company_id`, `setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            self::$tableChecked = true;
        } catch (\Throwable $e) {
            error_log('GlobalSettingsService::ensureTable warning: ' . $e->getMessage());
        }
    }

    /**
     * Fetch all Global Settings for a company merged with safe defaults
     */
    public static function getAll(?int $companyId = null, bool $forceRefresh = false): array
    {
        $cid = $companyId ?: (int)(Session::getCompanyId() ?? 0);
        if ($cid <= 0) {
            return self::DEFAULTS;
        }

        if (!$forceRefresh && isset(self::$cache[$cid])) {
            return self::$cache[$cid];
        }

        self::ensureTable();
        $result = self::DEFAULTS;

        try {
            $db = Database::getInstance();
            $keys = array_keys(self::DEFAULTS);
            $placeholders = [];
            $params = ['comp_id' => $cid];
            foreach ($keys as $idx => $k) {
                $ph = 'k' . $idx;
                $placeholders[] = ':' . $ph;
                $params[$ph] = $k;
            }

            $rows = $db->fetchAll(
                "SELECT `setting_key`, `setting_value` FROM `company_settings`
                 WHERE `company_id` = :comp_id AND `setting_key` IN (" . implode(', ', $placeholders) . ")",
                $params
            );

            foreach ($rows as $row) {
                $k = (string)($row['setting_key'] ?? '');
                if (array_key_exists($k, self::DEFAULTS)) {
                    $defaultVal = self::DEFAULTS[$k];
                    if (is_bool($defaultVal)) {
                        $result[$k] = in_array(strtolower(trim((string)$row['setting_value'])), ['1', 'true', 'yes', 'on'], true);
                    } else {
                        $result[$k] = $row['setting_value'];
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('GlobalSettingsService::getAll warning: ' . $e->getMessage());
        }

        self::$cache[$cid] = $result;
        return $result;
    }

    public static function getBool(string $key, ?int $companyId = null): bool
    {
        $all = self::getAll($companyId);
        return !empty($all[$key]);
    }

    public static function isSalesItemDiscountEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_SALES_ITEM_DISCOUNT, $companyId);
    }

    public static function isSalesItemDiscountPercentEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_SALES_ITEM_DISCOUNT_PCT, $companyId);
    }

    public static function isPurchaseItemDiscountEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_PURCHASE_ITEM_DISCOUNT, $companyId);
    }

    public static function isPurchaseItemDiscountPercentEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_PURCHASE_ITEM_DISCOUNT_PCT, $companyId);
    }

    public static function isSalesTaxInclusive(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_SALES_TAX_INCLUSIVE, $companyId);
    }

    public static function isPurchaseTaxInclusive(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_PURCHASE_TAX_INCLUSIVE, $companyId);
    }

    public static function isVoucherNumberPrefixEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_VOUCHER_NUMBER_PREFIX_ENABLED, $companyId);
    }

    public static function isSetSalePriceInPurchaseEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_SET_SALE_PRICE_IN_PURCHASE, $companyId);
    }

    public static function isShowPurchaseCostInSalesEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_SHOW_PURCHASE_COST_IN_SALES, $companyId);
    }

    public static function isBarcodeEnabled(?int $companyId = null): bool
    {
        if (!self::getBool(self::KEY_ENABLE_BARCODE, $companyId)) {
            return false;
        }
        return BarcodeLicenseService::hasValidEntitlement($companyId);
    }

    public static function isPreOrderEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_PRE_ORDER, $companyId);
    }

    /**
     * Get display mode for Set Sale Price in Purchase ('popup' or 'grid'). Defaults to 'popup'.
     */
    public static function getSetSalePriceDisplayMode(?int $companyId = null): string
    {
        $all = self::getAll($companyId);
        $mode = strtolower(trim((string)($all[self::KEY_SET_SALE_PRICE_DISPLAY_MODE] ?? self::SALE_PRICE_MODE_POPUP)));
        return $mode === self::SALE_PRICE_MODE_GRID ? self::SALE_PRICE_MODE_GRID : self::SALE_PRICE_MODE_POPUP;
    }

    /**
     * Validate & persist Set Sale Price in Purchase enabled state and display mode ('popup' | 'grid').
     */
    public static function saveSetSalePriceConfig(int $companyId, bool $enabled, string $displayMode): array
    {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required to save Set Sale Price configuration.');
        }

        $mode = strtolower(trim($displayMode));
        if (!in_array($mode, [self::SALE_PRICE_MODE_POPUP, self::SALE_PRICE_MODE_GRID], true)) {
            throw new \InvalidArgumentException('Invalid display mode selected. Choose Popup or Item Grid.');
        }

        self::saveSettings($companyId, [
            self::KEY_SET_SALE_PRICE_IN_PURCHASE => $enabled,
            self::KEY_SET_SALE_PRICE_DISPLAY_MODE => $mode,
        ]);

        return [
            'enabled' => $enabled,
            'mode' => self::getSetSalePriceDisplayMode($companyId),
        ];
    }

    /**
     * Get per-voucher-type prefix & digit configuration for a company.
     * Defaults: empty prefix ('') and safe default digit width (3 or 4); never forces a prefix.
     *
     * @return array<string, array{prefix:string, digits:int}>
     */
    public static function getVoucherPrefixConfig(?int $companyId = null, bool $forceRefresh = false): array
    {
        $cid = $companyId ?: (int)(Session::getCompanyId() ?? 0);
        $supported = self::getSupportedVoucherTypes();
        $defaults = [];
        foreach ($supported as $type => $meta) {
            $defaults[$type] = [
                'prefix' => '',
                'digits' => (int)$meta['default_digits'],
            ];
        }

        if ($cid <= 0) {
            return $defaults;
        }

        if (!$forceRefresh && isset(self::$voucherPrefixConfigCache[$cid])) {
            return self::$voucherPrefixConfigCache[$cid];
        }

        self::ensureTable();
        $result = $defaults;

        try {
            $db = Database::getInstance();
            $row = $db->fetchOne(
                "SELECT `setting_value` FROM `company_settings`
                 WHERE `company_id` = :comp_id AND `setting_key` = :skey LIMIT 1",
                ['comp_id' => $cid, 'skey' => self::KEY_VOUCHER_NUMBER_PREFIX_CONFIG]
            );
            if ($row && !empty($row['setting_value'])) {
                $decoded = json_decode((string)$row['setting_value'], true);
                if (is_array($decoded)) {
                    foreach ($supported as $type => $meta) {
                        if (isset($decoded[$type]) && is_array($decoded[$type])) {
                            $p = trim((string)($decoded[$type]['prefix'] ?? ''));
                            $d = (int)($decoded[$type]['digits'] ?? $meta['default_digits']);
                            $result[$type] = [
                                'prefix' => mb_substr($p, 0, 20),
                                'digits' => max(1, min(10, $d)),
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('GlobalSettingsService::getVoucherPrefixConfig warning: ' . $e->getMessage());
        }

        self::$voucherPrefixConfigCache[$cid] = $result;
        return $result;
    }

    /**
     * Validate & persist Voucher Number Prefix enabled flag and per-voucher-type prefix/digits config.
     */
    public static function saveVoucherPrefixConfig(int $companyId, bool $enabled, array $rawConfig): array
    {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required to save Voucher Number Configuration.');
        }

        $supported = self::getSupportedVoucherTypes();
        $normalized = [];

        foreach ($supported as $type => $meta) {
            $entry = isset($rawConfig[$type]) && is_array($rawConfig[$type]) ? $rawConfig[$type] : [];
            $prefix = trim((string)($entry['prefix'] ?? ''));
            if (mb_strlen($prefix) > 20) {
                throw new \InvalidArgumentException("{$meta['label']} prefix cannot exceed 20 characters.");
            }
            if ($prefix !== '' && !preg_match('/^[A-Za-z0-9\-_\/.\s]+$/', $prefix)) {
                throw new \InvalidArgumentException("{$meta['label']} prefix may only contain letters, numbers, spaces, and - / _ . separators.");
            }

            $rawDigits = $entry['digits'] ?? $meta['default_digits'];
            if (!is_numeric($rawDigits) || (int)$rawDigits != (float)$rawDigits) {
                throw new \InvalidArgumentException("{$meta['label']} Number of Digits must be a whole number.");
            }
            $digits = (int)$rawDigits;
            if ($digits < 1 || $digits > 10) {
                throw new \InvalidArgumentException("{$meta['label']} Number of Digits must be between 1 and 10.");
            }

            $normalized[$type] = [
                'prefix' => $prefix,
                'digits' => $digits,
            ];
        }

        self::ensureTable();
        $db = Database::getInstance();
        $jsonValue = json_encode($normalized, JSON_UNESCAPED_UNICODE);

        $persistFn = function (Database $db) use ($companyId, $enabled, $jsonValue) {
            $pairs = [
                self::KEY_VOUCHER_NUMBER_PREFIX_ENABLED => $enabled ? '1' : '0',
                self::KEY_VOUCHER_NUMBER_PREFIX_CONFIG => $jsonValue,
            ];
            foreach ($pairs as $k => $v) {
                $db->execute(
                    "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                     VALUES (:comp_id, :skey, :sval, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                    ['comp_id' => $companyId, 'skey' => $k, 'sval' => $v]
                );
            }
        };

        if ($db->getConnection()->inTransaction()) {
            $persistFn($db);
        } else {
            $db->transaction($persistFn);
        }

        unset(self::$cache[$companyId], self::$voucherPrefixConfigCache[$companyId]);
        return [
            'enabled' => $enabled,
            'config' => self::getVoucherPrefixConfig($companyId, true),
        ];
    }

    public static function isSalesSettlementWindowEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_SALES_SETTLEMENT, $companyId);
    }

    public static function isPurchaseSettlementWindowEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_PURCHASE_SETTLEMENT, $companyId);
    }

    public static function isItemPictureAgainstBarcodeEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_ITEM_PICTURE_AGAINST_BARCODE, $companyId);
    }

    public static function isDeliveryStatusUpdateEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_DELIVERY_STATUS_UPDATE, $companyId);
    }

    public static function isBillAdjustmentsSalesEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_BILL_ADJUSTMENTS_SALES, $companyId);
    }

    public static function isBillAdjustmentsPurchaseEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_BILL_ADJUSTMENTS_PURCHASE, $companyId);
    }

    public static function isSalesPosEnabled(?int $companyId = null): bool
    {
        return self::getBool(self::KEY_ENABLE_SALES_POS, $companyId);
    }

    public static function isSalesAmountDiscountEnabled(?int $companyId = null): bool
    {
        return self::isSalesItemDiscountEnabled($companyId);
    }

    public static function isPurchaseAmountDiscountEnabled(?int $companyId = null): bool
    {
        return self::isPurchaseItemDiscountEnabled($companyId);
    }

    /**
     * Persist one or more Global Settings strictly scoped to `$companyId`
     */
    public static function saveSettings(int $companyId, array $values): array
    {
        if ($companyId <= 0) {
            throw new \RuntimeException('Active company is required to save Global Settings.');
        }

        self::ensureTable();
        $db = Database::getInstance();

        $persistFn = function (Database $db) use ($companyId, $values) {
            foreach (self::DEFAULTS as $key => $defaultVal) {
                if (!array_key_exists($key, $values)) {
                    continue;
                }
                $rawVal = $values[$key];
                if (is_bool($defaultVal)) {
                    $stored = ($rawVal === true || $rawVal === 1 || $rawVal === '1' || $rawVal === 'on' || $rawVal === 'true') ? '1' : '0';
                } else {
                    $stored = (string)$rawVal;
                }

                $db->execute(
                    "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                     VALUES (:comp_id, :skey, :sval, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                    [
                        'comp_id' => $companyId,
                        'skey' => $key,
                        'sval' => $stored,
                    ]
                );
            }
        };

        if ($db->getConnection()->inTransaction()) {
            $persistFn($db);
        } else {
            $db->transaction($persistFn);
        }

        unset(self::$cache[$companyId]);
        return self::getAll($companyId, true);
    }

    public static function clearCache(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$cache = [];
            self::$voucherPrefixConfigCache = [];
        } else {
            unset(self::$cache[$companyId], self::$voucherPrefixConfigCache[$companyId]);
        }
    }
}
