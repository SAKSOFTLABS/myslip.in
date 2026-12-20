<?php
namespace App\Services;

use App\Core\Database;

/**
 * Voucher & Invoice Numbering Sequence Engine (Shared across Cloud & Offline Editions)
 *
 * - Default (Voucher Number Prefix disabled): simple sequential numbers (1, 2, 3, 4...)
 *   with independent per-voucher-type, per-company, per-financial-year sequences.
 * - Enabled (Voucher Number Prefix enabled): applies per-voucher-type custom prefix and
 *   minimum zero-padding digit width (e.g. INV-001, PUR-0001, 001 when prefix is empty),
 *   expanding naturally if sequence exceeds digit width.
 * - Preserves full sequence continuity when toggling prefix mode ON or OFF.
 * - Guaranteed atomic & concurrency-safe via FOR UPDATE row locking + collision check.
 */
class NumberingEngine
{
    private static array $voucherTables = [
        'sale'            => ['table' => 'sales',                 'column' => 'invoice_number'],
        'purchase'        => ['table' => 'purchases',             'column' => 'purchase_number'],
        'sales_return'    => ['table' => 'sales_returns',         'column' => 'return_number'],
        'purchase_return' => ['table' => 'purchase_returns',      'column' => 'return_number'],
        'receipt'         => ['table' => 'receipts',              'column' => 'receipt_number'],
        'payment'         => ['table' => 'payments',              'column' => 'payment_number'],
        'journal'         => ['table' => 'journals',              'column' => 'journal_number'],
        'opening_stock'   => ['table' => 'opening_stock_entries', 'column' => 'entry_number'],
        'pre_order'       => ['table' => 'pre_orders',            'column' => 'voucher_number'],
    ];

    /**
     * Format a positive sequence integer according to prefix-enabled flag, custom prefix, and minimum digit count.
     */
    public static function formatNumber(int $sequenceNumber, bool $prefixEnabled, string $prefix = '', int $digits = 3): string
    {
        $seq = max(1, $sequenceNumber);
        if (!$prefixEnabled) {
            return (string)$seq;
        }
        $cleanPrefix = trim($prefix);
        $padWidth = max(1, min(10, $digits));
        $padded = str_pad((string)$seq, $padWidth, '0', STR_PAD_LEFT);
        return $cleanPrefix . $padded;
    }

    /**
     * Extract trailing integer sequence number from any voucher string (plain numeric or prefixed).
     * Examples:
     *   "1" -> 1, "5" -> 5, "INV-006" -> 6, "INV-00005" -> 5,
     *   "OPN-2026-0004" -> 4, "001" -> 1, "INV-00005-2026" (suffix=2026) -> 5
     */
    public static function extractNumber(string $voucherNumber, string $prefix = '', string $suffix = ''): ?int
    {
        $str = trim($voucherNumber);
        if ($str === '') {
            return null;
        }

        if ($prefix !== '') {
            $escapedPrefix = preg_quote($prefix, '/');
            if (preg_match('/^' . $escapedPrefix . '[\-_ \/]?(.*)$/i', $str, $pMatches)) {
                $str = $pMatches[1];
            } else {
                return null;
            }
        }

        if ($suffix !== '') {
            $escapedSuffix = preg_quote($suffix, '/');
            if (preg_match('/^(.*)[\-_ \/]?' . $escapedSuffix . '$/i', $str, $sMatches)) {
                $str = $sMatches[1];
            }
        }

        // Prefer the trailing numeric sequence (avoids picking year like 2026 in "OPN-2026-0004")
        if (preg_match('/(\d+)\s*$/', $str, $matches)) {
            return (int)$matches[1];
        }

        if (preg_match_all('/(\d+)/', $str, $allMatches) && !empty($allMatches[1])) {
            return (int)end($allMatches[1]);
        }

        return null;
    }

    /**
     * Find highest existing sequence integer across ALL vouchers of this type in the given
     * company & financial year (regardless of historical prefix format) to guarantee sequence continuity.
     */
    public static function getHighestExistingNumber(int $companyId, int $financialYearId, string $voucherType, string $prefix = '', string $suffix = ''): int
    {
        $db = Database::getInstance();
        $config = self::$voucherTables[$voucherType] ?? null;
        if (!$config) {
            return 0;
        }

        $table = $config['table'];
        $column = $config['column'];

        try {
            $sql = "SELECT `{$column}` FROM `{$table}`
                    WHERE `company_id` = :company_id
                      AND `financial_year_id` = :fy_id";
            $params = [
                'company_id' => $companyId,
                'fy_id' => $financialYearId
            ];

            $rows = $db->fetchAll($sql, $params);
        } catch (\Throwable $e) {
            // Table may not exist yet (e.g. opening_stock_entries on a brand-new install)
            return 0;
        }

        $highest = 0;
        foreach ($rows as $row) {
            $rawNumber = (string)($row[$column] ?? '');
            // Always pass empty prefix here so both legacy ("INV-00005") and plain ("5") vouchers contribute to continuity
            $num = self::extractNumber($rawNumber, '', $suffix);
            if ($num !== null && $num > $highest) {
                $highest = $num;
            }
        }

        return $highest;
    }

    /**
     * Check whether an exact formatted voucher number already exists for this company & FY.
     */
    private static function voucherNumberExists(int $companyId, int $financialYearId, string $voucherType, string $formattedNumber): bool
    {
        $config = self::$voucherTables[$voucherType] ?? null;
        if (!$config) {
            return false;
        }

        try {
            $db = Database::getInstance();
            $found = $db->fetchOne(
                "SELECT 1 FROM `{$config['table']}`
                 WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `{$config['column']}` = :vnum
                 LIMIT 1",
                ['comp_id' => $companyId, 'fy_id' => $financialYearId, 'vnum' => $formattedNumber]
            );
            return !empty($found);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Resolve effective active numbering settings for a company & voucher type.
     *
     * @return array{enabled:bool, prefix:string, digits:int}
     */
    public static function resolveFormattingSettings(int $companyId, string $voucherType): array
    {
        $enabled = GlobalSettingsService::isVoucherNumberPrefixEnabled($companyId);
        if (!$enabled) {
            return ['enabled' => false, 'prefix' => '', 'digits' => 1];
        }

        $allCfg = GlobalSettingsService::getVoucherPrefixConfig($companyId);
        $entry = $allCfg[$voucherType] ?? ['prefix' => '', 'digits' => 3];
        return [
            'enabled' => true,
            'prefix' => trim((string)($entry['prefix'] ?? '')),
            'digits' => max(1, min(10, (int)($entry['digits'] ?? 3))),
        ];
    }

    /**
     * Peek the next integer sequence number for a voucher type without modifying database state.
     */
    public static function previewNextSequence(int $companyId, int $financialYearId, string $voucherType): int
    {
        $db = Database::getInstance();
        $seriesNext = 1;

        try {
            $series = $db->fetchOne(
                "SELECT `next_number` FROM `numbering_series`
                 WHERE `company_id` = :company_id
                   AND `financial_year_id` = :fy_id
                   AND `voucher_type` = :vouch_type
                 LIMIT 1",
                [
                    'company_id' => $companyId,
                    'fy_id' => $financialYearId,
                    'vouch_type' => $voucherType
                ]
            );
            if ($series) {
                $seriesNext = max(1, (int)$series['next_number']);
            }
        } catch (\Throwable $e) {
            $seriesNext = 1;
        }

        $highestExisting = self::getHighestExistingNumber($companyId, $financialYearId, $voucherType);
        return max($seriesNext, $highestExisting + 1);
    }

    /**
     * Generate next voucher number and advance sequence atomically.
     * Guaranteed concurrency-safe via FOR UPDATE row locking + uniqueness guard.
     */
    public static function getNextNumber(int $companyId, int $financialYearId, string $voucherType): string
    {
        GlobalSettingsService::ensureNumberingSeriesSchema();
        $db = Database::getInstance();
        $fmt = self::resolveFormattingSettings($companyId, $voucherType);

        // 1. Lock sequence row in numbering_series for update
        $sqlLock = "SELECT * FROM `numbering_series`
                    WHERE `company_id` = :company_id
                      AND `financial_year_id` = :fy_id
                      AND `voucher_type` = :vouch_type
                    FOR UPDATE";

        $series = $db->fetchOne($sqlLock, [
            'company_id' => $companyId,
            'fy_id' => $financialYearId,
            'vouch_type' => $voucherType
        ]);

        if (!$series) {
            // Create initial series row atomically (safe under concurrent first-voucher creation)
            $db->execute(
                "INSERT INTO `numbering_series` (`company_id`, `financial_year_id`, `voucher_type`, `prefix`, `next_number`, `zero_pad`)
                 VALUES (:company_id, :fy_id, :vouch_type, :prefix, 1, :zero_pad)
                 ON DUPLICATE KEY UPDATE `id` = LAST_INSERT_ID(`id`)",
                [
                    'company_id' => $companyId,
                    'fy_id' => $financialYearId,
                    'vouch_type' => $voucherType,
                    'prefix' => $fmt['prefix'],
                    'zero_pad' => $fmt['digits']
                ]
            );

            $series = $db->fetchOne($sqlLock, [
                'company_id' => $companyId,
                'fy_id' => $financialYearId,
                'vouch_type' => $voucherType
            ]);
        }

        // 2. Compute next sequence preserving continuity across prefix mode switches
        $highestExisting = self::getHighestExistingNumber($companyId, $financialYearId, $voucherType);
        $seriesNext = $series ? max(1, (int)$series['next_number']) : 1;
        $nextNum = max($seriesNext, $highestExisting + 1);

        // 3. Format & guarantee no duplicate voucher number exists in target table
        $formatted = self::formatNumber($nextNum, $fmt['enabled'], $fmt['prefix'], $fmt['digits']);
        $guard = 0;
        while ($guard < 50 && self::voucherNumberExists($companyId, $financialYearId, $voucherType, $formatted)) {
            $nextNum++;
            $formatted = self::formatNumber($nextNum, $fmt['enabled'], $fmt['prefix'], $fmt['digits']);
            $guard++;
        }

        // 4. Advance locked numbering_series counter
        if ($series) {
            $db->execute(
                "UPDATE `numbering_series` SET `next_number` = :next_num, `prefix` = :prefix, `zero_pad` = :zero_pad WHERE `id` = :id",
                [
                    'next_num' => $nextNum + 1,
                    'prefix' => $fmt['prefix'],
                    'zero_pad' => $fmt['digits'],
                    'id' => $series['id']
                ]
            );
        }

        return $formatted;
    }

    /**
     * Preview next formatted voucher number without incrementing sequence.
     */
    public static function previewNextNumber(int $companyId, int $financialYearId, string $voucherType): string
    {
        $fmt = self::resolveFormattingSettings($companyId, $voucherType);
        $nextNum = self::previewNextSequence($companyId, $financialYearId, $voucherType);

        $formatted = self::formatNumber($nextNum, $fmt['enabled'], $fmt['prefix'], $fmt['digits']);
        $guard = 0;
        while ($guard < 50 && self::voucherNumberExists($companyId, $financialYearId, $voucherType, $formatted)) {
            $nextNum++;
            $formatted = self::formatNumber($nextNum, $fmt['enabled'], $fmt['prefix'], $fmt['digits']);
            $guard++;
        }

        return $formatted;
    }
}
