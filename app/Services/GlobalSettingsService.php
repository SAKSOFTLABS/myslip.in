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
    public const KEY_SALES_TAX_INCLUSIVE = 'sales_tax_inclusive';
    public const KEY_PURCHASE_TAX_INCLUSIVE = 'purchase_tax_inclusive';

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
        ];
    }

    /** @var array<int, array<string, mixed>> */
    private static array $cache = [];
    private static bool $tableChecked = false;
    /** @var array<string, bool> */
    private static array $taxInclusiveColCache = [];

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
        } else {
            unset(self::$cache[$companyId]);
        }
    }
}
