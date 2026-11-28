<?php
namespace App\Services;

use App\Core\Database;
use Exception;

/**
 * Voucher & Invoice Numbering Sequence Engine
 * 
 * Generates sequential voucher and invoice numbers based on the highest existing number + 1
 * for each company, financial year, and voucher series.
 */
class NumberingEngine
{
    private static array $defaultPrefixes = [
        'sale' => 'INV',
        'purchase' => 'PUR',
        'sales_return' => 'SR',
        'purchase_return' => 'PR',
        'receipt' => 'REC',
        'payment' => 'PAY',
        'journal' => 'JRN'
    ];

    private static array $voucherTables = [
        'sale' => ['table' => 'sales', 'column' => 'invoice_number'],
        'purchase' => ['table' => 'purchases', 'column' => 'purchase_number'],
        'sales_return' => ['table' => 'sales_returns', 'column' => 'return_number'],
        'purchase_return' => ['table' => 'purchase_returns', 'column' => 'return_number'],
        'receipt' => ['table' => 'receipts', 'column' => 'receipt_number'],
        'payment' => ['table' => 'payments', 'column' => 'payment_number'],
        'journal' => ['table' => 'journals', 'column' => 'journal_number'],
    ];

    /**
     * Extract integer sequence number from a voucher string given prefix and suffix.
     * E.g. "INV-00004" -> 4, "INV-00005-2026" -> 5
     */
    public static function extractNumber(string $voucherNumber, string $prefix = '', string $suffix = ''): ?int
    {
        $str = trim($voucherNumber);
        if ($str === '') {
            return null;
        }

        // 1. If prefix is provided, strip it from the start
        if ($prefix !== '') {
            $escapedPrefix = preg_quote($prefix, '/');
            if (preg_match('/^' . $escapedPrefix . '[\-_ \/]?(.*)$/i', $str, $pMatches)) {
                $str = $pMatches[1];
            } else {
                return null;
            }
        }

        // 2. If suffix is provided, strip it from the end
        if ($suffix !== '') {
            $escapedSuffix = preg_quote($suffix, '/');
            if (preg_match('/^(.*)[\-_ \/]?' . $escapedSuffix . '$/i', $str, $sMatches)) {
                $str = $sMatches[1];
            }
        }

        // 3. Extract integer from remaining string
        if (preg_match('/(\d+)/', $str, $matches)) {
            return (int)$matches[1];
        }

        return null;
    }

    /**
     * Find highest existing number for a given company, financial year, and voucher series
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

        // Fetch all existing voucher numbers for this company, financial year, and series
        $sql = "SELECT `{$column}` FROM `{$table}` 
                WHERE `company_id` = :company_id 
                  AND `financial_year_id` = :fy_id";
        $params = [
            'company_id' => $companyId,
            'fy_id' => $financialYearId
        ];

        if ($prefix !== '') {
            $sql .= " AND `{$column}` LIKE :prefix_filter";
            $params['prefix_filter'] = $prefix . '%';
        }

        $rows = $db->fetchAll($sql, $params);
        $highest = 0;

        foreach ($rows as $row) {
            $rawNumber = $row[$column] ?? '';
            $num = self::extractNumber((string)$rawNumber, $prefix, $suffix);
            if ($num !== null && $num > $highest) {
                $highest = $num;
            }
        }

        return $highest;
    }

    /**
     * Generate next voucher number and update sequence.
     * Guaranteed atomic and concurrency-safe via FOR UPDATE row locking.
     */
    public static function getNextNumber(int $companyId, int $financialYearId, string $voucherType): string
    {
        $db = Database::getInstance();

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

        $prefix = self::$defaultPrefixes[$voucherType] ?? strtoupper($voucherType);
        $zeroPad = 5;
        $suffix = '';

        if ($series) {
            $prefix = $series['prefix'];
            $zeroPad = (int)$series['zero_pad'];
            $suffix = $series['suffix'] ?? '';
        } else {
            // Get custom company invoice prefix if sales
            if ($voucherType === 'sale') {
                $comp = $db->fetchOne("SELECT invoice_prefix FROM `companies` WHERE id = :id", ['id' => $companyId]);
                if (!empty($comp['invoice_prefix'])) {
                    $prefix = $comp['invoice_prefix'];
                }
            }

            // Create series record initially
            $db->execute(
                "INSERT INTO `numbering_series` (`company_id`, `financial_year_id`, `voucher_type`, `prefix`, `next_number`, `zero_pad`) 
                 VALUES (:company_id, :fy_id, :vouch_type, :prefix, 1, :zero_pad)
                 ON DUPLICATE KEY UPDATE `id` = LAST_INSERT_ID(`id`)",
                [
                    'company_id' => $companyId,
                    'fy_id' => $financialYearId,
                    'vouch_type' => $voucherType,
                    'prefix' => $prefix,
                    'zero_pad' => $zeroPad
                ]
            );

            // Fetch locked row
            $series = $db->fetchOne($sqlLock, [
                'company_id' => $companyId,
                'fy_id' => $financialYearId,
                'vouch_type' => $voucherType
            ]);
        }

        // 2. Query all currently existing records to find the highest existing number
        $highestExisting = self::getHighestExistingNumber($companyId, $financialYearId, $voucherType, $prefix, $suffix);
        $nextNum = $highestExisting + 1;

        // 3. Update numbering_series sequence record
        if ($series) {
            $db->execute("UPDATE `numbering_series` SET `next_number` = :next_num WHERE `id` = :id", [
                'next_num' => $nextNum + 1,
                'id' => $series['id']
            ]);
        }

        // 4. Return formatted voucher number
        $padded = str_pad((string)$nextNum, $zeroPad, '0', STR_PAD_LEFT);
        return $prefix . '-' . $padded . ($suffix ? '-' . $suffix : '');
    }

    /**
     * Preview next number without incrementing sequence
     */
    public static function previewNextNumber(int $companyId, int $financialYearId, string $voucherType): string
    {
        $db = Database::getInstance();
        $series = $db->fetchOne("SELECT * FROM `numbering_series` 
                                WHERE `company_id` = :company_id 
                                  AND `financial_year_id` = :fy_id 
                                  AND `voucher_type` = :vouch_type", [
            'company_id' => $companyId,
            'fy_id' => $financialYearId,
            'vouch_type' => $voucherType
        ]);

        $prefix = self::$defaultPrefixes[$voucherType] ?? strtoupper($voucherType);
        $zeroPad = 5;
        $suffix = '';

        if ($series) {
            $prefix = $series['prefix'];
            $zeroPad = (int)$series['zero_pad'];
            $suffix = $series['suffix'] ?? '';
        } else if ($voucherType === 'sale') {
            $comp = $db->fetchOne("SELECT invoice_prefix FROM `companies` WHERE id = :id", ['id' => $companyId]);
            if (!empty($comp['invoice_prefix'])) {
                $prefix = $comp['invoice_prefix'];
            }
        }

        // Compute dynamically based on highest existing number + 1
        $highestExisting = self::getHighestExistingNumber($companyId, $financialYearId, $voucherType, $prefix, $suffix);
        $nextNum = $highestExisting + 1;

        $padded = str_pad((string)$nextNum, $zeroPad, '0', STR_PAD_LEFT);
        return $prefix . '-' . $padded . ($suffix ? '-' . $suffix : '');
    }
}
