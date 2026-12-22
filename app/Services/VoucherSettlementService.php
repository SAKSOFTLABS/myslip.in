<?php
namespace App\Services;

use App\Core\Database;

/**
 * Multiple Payment Mode Settlement (Split Payment) Service for Sales & Purchase
 *
 * - Dynamically loads available Cash/Bank/UPI/Cheque/Card payment modes from the tenant's
 *   actual Chart of Accounts (`accounts`) and configured payment methods.
 * - Validates split amounts (no negatives, total <= grand total, treats blanks as 0).
 * - Persists split breakdown atomically inside the Sales/Purchase transaction in `voucher_settlements`.
 * - Generates exact double-entry ledger lines mapped to each mode's Cash/Bank account +
 *   Customer/Vendor account for any unpaid balance (zero duplicate ledger postings).
 * - Shared seamlessly across Cloud SaaS, Offline Standalone, and Offline LAN Editions.
 */
class VoucherSettlementService
{
    private static bool $schemaChecked = false;

    /**
     * Idempotently ensure `voucher_settlements` table exists (never runs DDL inside a DB transaction).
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
                "CREATE TABLE IF NOT EXISTS `voucher_settlements` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `financial_year_id` INT UNSIGNED NOT NULL,
                    `voucher_type` ENUM('sale', 'purchase') NOT NULL,
                    `voucher_id` INT UNSIGNED NOT NULL,
                    `payment_mode` VARCHAR(30) NOT NULL,
                    `mode_label` VARCHAR(120) NOT NULL,
                    `account_id` INT UNSIGNED NOT NULL,
                    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                    `reference_no` VARCHAR(100) NULL DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_vs_comp_vouch` (`company_id`, `voucher_type`, `voucher_id`),
                    INDEX `idx_vs_comp_fy` (`company_id`, `financial_year_id`),
                    INDEX `idx_vs_account` (`company_id`, `account_id`),
                    CONSTRAINT `fk_vs_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
                    CONSTRAINT `fk_vs_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            self::$schemaChecked = true;
        } catch (\Throwable $e) {
            error_log('VoucherSettlementService::ensureSchema warning: ' . $e->getMessage());
        }
    }

    /**
     * Dynamically load all available payment modes & their mapped Cash/Bank accounts for `$companyId`.
     * Inspects actual `accounts` (Cash group 1 / is_cash=1, Bank group 2 / is_bank=1) so every
     * tenant's configured Cash, UPI, Bank, Cheque, Card, and extra bank/cash accounts appear automatically.
     */
    public static function getAvailablePaymentModes(int $companyId): array
    {
        if ($companyId <= 0) {
            return [];
        }

        $db = Database::getInstance();
        $primaryCashId = AccountingEngine::getPrimaryCashAccountId($companyId);
        $primaryBankId = AccountingEngine::getPrimaryBankAccountId($companyId);

        $accounts = $db->fetchAll(
            "SELECT `id`, `account_name`, `group_id`, `is_cash`, `is_bank`
             FROM `accounts`
             WHERE `company_id` = :cid
               AND `is_deleted` = 0
               AND (`status` = 'active' OR `status` IS NULL)
               AND (`is_cash` = 1 OR `is_bank` = 1 OR `group_id` IN (1, 2))
             ORDER BY `is_cash` DESC, `group_id` ASC, `id` ASC",
            ['cid' => $companyId]
        );

        $cashAccounts = [];
        $bankAccounts = [];
        $upiAccount = null;
        $cardAccount = null;

        foreach ($accounts as $acc) {
            $aid = (int)$acc['id'];
            $name = trim((string)$acc['account_name']);
            $lower = strtolower($name);
            $isCash = !empty($acc['is_cash']) || (int)$acc['group_id'] === 1;
            $isBank = !empty($acc['is_bank']) || (int)$acc['group_id'] === 2;

            if ($isCash) {
                $cashAccounts[] = $acc;
            } elseif ($isBank) {
                $bankAccounts[] = $acc;
                if ($upiAccount === null && (str_contains($lower, 'upi') || str_contains($lower, 'gpay') || str_contains($lower, 'phonepe') || str_contains($lower, 'paytm') || str_contains($lower, 'qr'))) {
                    $upiAccount = $acc;
                }
                if ($cardAccount === null && (str_contains($lower, 'card') || str_contains($lower, 'pos') || str_contains($lower, 'swipe'))) {
                    $cardAccount = $acc;
                }
            }
        }

        $primaryCashName = 'Cash Account';
        foreach ($cashAccounts as $ca) {
            if ((int)$ca['id'] === $primaryCashId) {
                $primaryCashName = (string)$ca['account_name'];
                break;
            }
        }
        $primaryBankName = 'Primary Bank Account';
        foreach ($bankAccounts as $ba) {
            if ((int)$ba['id'] === $primaryBankId) {
                $primaryBankName = (string)$ba['account_name'];
                break;
            }
        }

        $upiAccId = $upiAccount ? (int)$upiAccount['id'] : $primaryBankId;
        $upiAccName = $upiAccount ? (string)$upiAccount['account_name'] : $primaryBankName;
        $cardAccId = $cardAccount ? (int)$cardAccount['id'] : $primaryBankId;
        $cardAccName = $cardAccount ? (string)$cardAccount['account_name'] : $primaryBankName;

        // 1. Standard MYSLIP payment modes mapped to real tenant accounts
        $modes = [
            [
                'key' => 'cash:' . $primaryCashId,
                'payment_mode' => 'cash',
                'label' => 'Cash',
                'account_id' => $primaryCashId,
                'account_name' => $primaryCashName,
                'icon' => 'bi-cash-stack text-success',
            ],
            [
                'key' => 'upi:' . $upiAccId,
                'payment_mode' => 'upi',
                'label' => 'UPI / Online QR',
                'account_id' => $upiAccId,
                'account_name' => $upiAccName,
                'icon' => 'bi-qr-code-scan text-primary',
            ],
            [
                'key' => 'bank:' . $primaryBankId,
                'payment_mode' => 'bank',
                'label' => 'Bank Transfer',
                'account_id' => $primaryBankId,
                'account_name' => $primaryBankName,
                'icon' => 'bi-bank text-info',
            ],
            [
                'key' => 'cheque:' . $primaryBankId,
                'payment_mode' => 'cheque',
                'label' => 'Cheque',
                'account_id' => $primaryBankId,
                'account_name' => $primaryBankName,
                'icon' => 'bi-card-text text-secondary',
            ],
            [
                'key' => 'card:' . $cardAccId,
                'payment_mode' => 'card',
                'label' => 'Card / POS',
                'account_id' => $cardAccId,
                'account_name' => $cardAccName,
                'icon' => 'bi-credit-card text-warning',
            ],
        ];

        // 2. Append any additional custom Cash/Bank accounts configured by this company in Chart of Accounts
        $coveredAccountIds = [$primaryCashId, $primaryBankId];
        if ($upiAccount) $coveredAccountIds[] = (int)$upiAccount['id'];
        if ($cardAccount) $coveredAccountIds[] = (int)$cardAccount['id'];

        foreach ($accounts as $acc) {
            $aid = (int)$acc['id'];
            if (in_array($aid, $coveredAccountIds, true)) {
                continue;
            }
            $isCash = !empty($acc['is_cash']) || (int)$acc['group_id'] === 1;
            $pm = $isCash ? 'cash' : 'bank';
            $modes[] = [
                'key' => $pm . ':' . $aid,
                'payment_mode' => $pm,
                'label' => (string)$acc['account_name'],
                'account_id' => $aid,
                'account_name' => (string)$acc['account_name'],
                'icon' => $isCash ? 'bi-cash text-success' : 'bi-building-check text-primary',
            ];
            $coveredAccountIds[] = $aid;
        }

        return $modes;
    }

    /**
     * Parse, sanitize, and validate submitted split settlement rows on the server.
     *
     * Rules enforced:
     *   1. Empty / blank amounts are treated as 0.00.
     *   2. Negative amounts are rejected.
     *   3. Every account_id is verified against the company's active Cash/Bank accounts.
     *   4. Total settled cannot exceed `$grandTotal` (max tolerance ₹0.01 for rounding).
     *   5. Partial settlement (< `$grandTotal`) or ₹0 full credit is supported cleanly.
     *
     * @throws \InvalidArgumentException
     */
    public static function parseAndValidateSplits(int $companyId, array $rawSplits, float $grandTotal): array
    {
        $grandTotal = max(0.0, round($grandTotal, 2));
        $availableModes = self::getAvailablePaymentModes($companyId);

        $modesByKey = [];
        $validAccountIds = [];
        foreach ($availableModes as $m) {
            $modesByKey[$m['key']] = $m;
            $validAccountIds[(int)$m['account_id']] = $m['account_name'];
        }

        // Also allow any active Cash/Bank account in `accounts`
        $db = Database::getInstance();
        $dbAccs = $db->fetchAll(
            "SELECT `id`, `account_name`, `is_cash`, `is_bank`, `group_id`
             FROM `accounts`
             WHERE `company_id` = :cid AND `is_deleted` = 0 AND (`is_cash` = 1 OR `is_bank` = 1 OR `group_id` IN (1, 2))",
            ['cid' => $companyId]
        );
        foreach ($dbAccs as $a) {
            $validAccountIds[(int)$a['id']] = (string)$a['account_name'];
        }

        $entries = [];
        $totalSettled = 0.0;

        foreach ($rawSplits as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawAmt = trim((string)($row['amount'] ?? ''));
            if ($rawAmt === '') {
                continue; // Empty payment modes treated as zero
            }
            if (!is_numeric($rawAmt)) {
                throw new \InvalidArgumentException('Invalid settlement amount entered.');
            }
            $amt = round((float)$rawAmt, 2);
            if ($amt < 0) {
                throw new \InvalidArgumentException('Settlement payment amounts cannot be negative.');
            }
            if ($amt <= 0.004) {
                continue;
            }

            $key = trim((string)($row['key'] ?? ''));
            $mode = strtolower(trim((string)($row['payment_mode'] ?? '')));
            $label = trim((string)($row['mode_label'] ?? ''));
            $accountId = (int)($row['account_id'] ?? 0);
            $refNo = trim((string)($row['reference_no'] ?? ''));

            if ($key !== '' && isset($modesByKey[$key])) {
                $def = $modesByKey[$key];
                $mode = $def['payment_mode'];
                $label = $label !== '' ? $label : $def['label'];
                $accountId = (int)$def['account_id'];
            } else {
                if (!in_array($mode, ['cash', 'upi', 'bank', 'cheque', 'card', 'other'], true)) {
                    $mode = 'other';
                }
                if ($accountId <= 0 || !isset($validAccountIds[$accountId])) {
                    $accountId = ($mode === 'cash')
                        ? AccountingEngine::getPrimaryCashAccountId($companyId)
                        : AccountingEngine::getPrimaryBankAccountId($companyId);
                }
                if ($label === '') {
                    $label = match ($mode) {
                        'cash' => 'Cash',
                        'upi' => 'UPI / Online QR',
                        'bank' => 'Bank Transfer',
                        'cheque' => 'Cheque',
                        'card' => 'Card / POS',
                        default => $validAccountIds[$accountId] ?? 'Other',
                    };
                }
            }

            $entries[] = [
                'payment_mode' => $mode,
                'mode_label' => mb_substr($label, 0, 120),
                'account_id' => $accountId,
                'amount' => $amt,
                'reference_no' => $refNo !== '' ? mb_substr($refNo, 0, 100) : null,
            ];
            $totalSettled = round($totalSettled + $amt, 2);
        }

        if ($totalSettled > $grandTotal + 0.01) {
            throw new \InvalidArgumentException(
                'Total settlement amount (₹' . number_format($totalSettled, 2) . ') cannot exceed the voucher total (₹' . number_format($grandTotal, 2) . ').'
            );
        }

        // Clamp rounding epsilon
        if ($totalSettled > $grandTotal) {
            $totalSettled = $grandTotal;
        }

        $balanceDue = max(0.0, round($grandTotal - $totalSettled, 2));
        $paymentStatus = ($balanceDue <= 0.005) ? 'paid' : (($totalSettled > 0.005) ? 'partial' : 'unpaid');

        // Determine canonical `sales.payment_mode` / `purchases.payment_mode` ENUM value:
        // ('cash', 'bank', 'credit', 'upi', 'cheque', 'other')
        if (empty($entries) || $balanceDue > 0.005) {
            $headerPaymentMode = 'credit';
        } elseif (count($entries) === 1) {
            $m = $entries[0]['payment_mode'];
            $headerPaymentMode = in_array($m, ['cash', 'bank', 'upi', 'cheque'], true) ? $m : 'other';
        } else {
            // Multiple modes settling 100% of the voucher
            $headerPaymentMode = 'other';
        }

        return [
            'entries' => $entries,
            'total_settled' => $totalSettled,
            'balance_due' => $balanceDue,
            'payment_status' => $paymentStatus,
            'header_payment_mode' => $headerPaymentMode,
        ];
    }

    /**
     * Build double-entry Debit/Credit settlement lines for a Sales or Purchase voucher.
     *
     * Sales example (Grand Total ₹10,000; Cash ₹5,000 + UPI ₹3,000 + Outstanding ₹2,000):
     *   - Debit Cash Account: ₹5,000
     *   - Debit UPI/Bank Account: ₹3,000
     *   - Debit Customer Account: ₹2,000
     *
     * Purchase example (Grand Total ₹20,000; Cash ₹5,000 + UPI ₹5,000 + Bank ₹5,000 + Payable ₹5,000):
     *   - Credit Cash Account: ₹5,000
     *   - Credit UPI/Bank Account: ₹5,000
     *   - Credit Bank Account: ₹5,000
     *   - Credit Vendor Account: ₹5,000
     */
    public static function buildLedgerLines(
        string $voucherType,
        string $voucherNumber,
        int $partyAccountId,
        array $validatedSettlement
    ): array {
        $isSale = ($voucherType === 'sale');
        $lines = [];

        foreach ($validatedSettlement['entries'] as $entry) {
            $amt = round((float)$entry['amount'], 2);
            if ($amt <= 0.004) {
                continue;
            }
            $label = (string)$entry['mode_label'];
            $refSuffix = !empty($entry['reference_no']) ? " (Ref: {$entry['reference_no']})" : '';
            if ($isSale) {
                $lines[] = [
                    'account_id' => (int)$entry['account_id'],
                    'debit' => $amt,
                    'credit' => 0.00,
                    'narration' => "{$label} Settlement for Sale {$voucherNumber}{$refSuffix}",
                ];
            } else {
                $lines[] = [
                    'account_id' => (int)$entry['account_id'],
                    'debit' => 0.00,
                    'credit' => $amt,
                    'narration' => "{$label} Settlement for Purchase {$voucherNumber}{$refSuffix}",
                ];
            }
        }

        $balanceDue = round((float)($validatedSettlement['balance_due'] ?? 0), 2);
        if ($balanceDue > 0.004) {
            if ($isSale) {
                $lines[] = [
                    'account_id' => $partyAccountId,
                    'debit' => $balanceDue,
                    'credit' => 0.00,
                    'narration' => empty($validatedSettlement['entries'])
                        ? "Credit Sale {$voucherNumber}"
                        : "Balance Receivable on Sale {$voucherNumber}",
                ];
            } else {
                $lines[] = [
                    'account_id' => $partyAccountId,
                    'debit' => 0.00,
                    'credit' => $balanceDue,
                    'narration' => empty($validatedSettlement['entries'])
                        ? "Credit Purchase {$voucherNumber}"
                        : "Balance Payable on Purchase {$voucherNumber}",
                ];
            }
        }

        return $lines;
    }

    /**
     * Atomically replace all split settlement records for a Sales or Purchase voucher.
     * Safe to call inside an active DB transaction on both store() and update().
     */
    public static function saveVoucherSettlements(
        Database $db,
        int $companyId,
        int $financialYearId,
        string $voucherType,
        int $voucherId,
        array $entries
    ): void {
        $db->execute(
            "DELETE FROM `voucher_settlements`
             WHERE `company_id` = :cid AND `voucher_type` = :vtype AND `voucher_id` = :vid",
            ['cid' => $companyId, 'vtype' => $voucherType, 'vid' => $voucherId]
        );

        if (empty($entries)) {
            return;
        }

        $stmt = $db->getConnection()->prepare(
            "INSERT INTO `voucher_settlements`
             (`company_id`, `financial_year_id`, `voucher_type`, `voucher_id`, `payment_mode`, `mode_label`, `account_id`, `amount`, `reference_no`, `created_at`)
             VALUES
             (:cid, :fy_id, :vtype, :vid, :pmode, :mlabel, :acc_id, :amt, :ref, NOW())"
        );

        foreach ($entries as $e) {
            $amt = round((float)($e['amount'] ?? 0), 2);
            if ($amt <= 0.004) {
                continue;
            }
            $stmt->execute([
                'cid' => $companyId,
                'fy_id' => $financialYearId,
                'vtype' => $voucherType,
                'vid' => $voucherId,
                'pmode' => (string)$e['payment_mode'],
                'mlabel' => (string)$e['mode_label'],
                'acc_id' => (int)$e['account_id'],
                'amt' => $amt,
                'ref' => $e['reference_no'] ?? null,
            ]);
        }
    }

    /**
     * Delete settlement breakdown rows when a voucher is deleted.
     */
    public static function deleteVoucherSettlements(Database $db, int $companyId, string $voucherType, int $voucherId): void
    {
        try {
            $db->execute(
                "DELETE FROM `voucher_settlements`
                 WHERE `company_id` = :cid AND `voucher_type` = :vtype AND `voucher_id` = :vid",
                ['cid' => $companyId, 'vtype' => $voucherType, 'vid' => $voucherId]
            );
        } catch (\Throwable $e) {
            // Table may not exist on legacy DBs before first activation
        }
    }

    /**
     * Fetch persisted split settlement breakdown for a Sales or Purchase voucher.
     */
    public static function getVoucherSettlements(int $companyId, string $voucherType, int $voucherId): array
    {
        if ($companyId <= 0 || $voucherId <= 0) {
            return [];
        }
        try {
            self::ensureSchema();
            $db = Database::getInstance();
            return $db->fetchAll(
                "SELECT vs.*, a.account_name
                 FROM `voucher_settlements` vs
                 LEFT JOIN `accounts` a ON vs.account_id = a.id
                 WHERE vs.company_id = :cid AND vs.voucher_type = :vtype AND vs.voucher_id = :vid
                 ORDER BY vs.id ASC",
                ['cid' => $companyId, 'vtype' => $voucherType, 'vid' => $voucherId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
