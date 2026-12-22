<?php
namespace App\Services;

use App\Core\Database;
use Exception;

/**
 * Double-Entry Accounting & General Ledger Engine
 */
class AccountingEngine
{
    /**
     * Post balanced journal lines into General Ledger
     * @param array $lines Array of ['account_id' => int, 'debit' => float, 'credit' => float, 'narration' => string]
     */
    public static function postVoucher(
        int $companyId,
        int $financialYearId,
        string $voucherType,
        int $voucherId,
        string $voucherNumber,
        string $voucherDate,
        array $lines
    ): void {
        $db = Database::getInstance();
        $totalDebit = 0.00;
        $totalCredit = 0.00;

        foreach ($lines as $line) {
            $debit = round((float)($line['debit'] ?? 0), 2);
            $credit = round((float)($line['credit'] ?? 0), 2);
            
            // Skip zero balance lines
            if ($debit == 0 && $credit == 0) {
                continue;
            }

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        $totalDebit = round($totalDebit, 2);
        $totalCredit = round($totalCredit, 2);

        // Strict Financial Year Write Lock & Date Boundary Check (skipped for system fy_closing entries)
        if ($voucherType !== 'fy_closing' && $financialYearId > 0) {
            FinancialYearService::assertWritable($companyId, $financialYearId, $voucherDate, "post {$voucherType} {$voucherNumber}");
        }

        // Strict double-entry balance check (allow max 0.02 delta for floating roundoff tolerance)
        if (abs($totalDebit - $totalCredit) > 0.02) {
            throw new Exception("Double-entry accounting error: Total Debit (₹{$totalDebit}) must equal Total Credit (₹{$totalCredit}) for Voucher {$voucherNumber}");
        }

        // Insert ledger entries
        $stmt = $db->getConnection()->prepare(
            "INSERT INTO `ledger_entries` 
             (`company_id`, `financial_year_id`, `voucher_type`, `voucher_id`, `voucher_number`, `voucher_date`, `account_id`, `debit`, `credit`, `narration`, `is_cancelled`) 
             VALUES 
             (:company_id, :fy_id, :voucher_type, :voucher_id, :voucher_number, :voucher_date, :account_id, :debit, :credit, :narration, 0)"
        );

        foreach ($lines as $line) {
            $debit = round((float)($line['debit'] ?? 0), 2);
            $credit = round((float)($line['credit'] ?? 0), 2);

            if ($debit == 0 && $credit == 0) {
                continue;
            }

            $stmt->execute([
                'company_id' => $companyId,
                'fy_id' => $financialYearId,
                'voucher_type' => $voucherType,
                'voucher_id' => $voucherId,
                'voucher_number' => $voucherNumber,
                'voucher_date' => $voucherDate,
                'account_id' => (int)$line['account_id'],
                'debit' => $debit,
                'credit' => $credit,
                'narration' => $line['narration'] ?? "Posted for {$voucherNumber}"
            ]);
        }
        // Notify successor Financial Year if this posting touches a prior FY (triggers provisional sync flag)
        if ($voucherType !== 'fy_closing' && $financialYearId > 0) {
            FinancialYearService::markSuccessorReconciliationRequired($companyId, $financialYearId, $voucherType, $voucherId);
        }
    }

    /**
     * Cancel ledger entries for a voucher
     */
    public static function cancelVoucher(int $companyId, string $voucherType, int $voucherId): void
    {
        $db = Database::getInstance();
        $existingFyId = (int)$db->fetchValue(
            "SELECT `financial_year_id` FROM `ledger_entries`
             WHERE `company_id` = :cid AND `voucher_type` = :vt AND `voucher_id` = :vid AND `is_cancelled` = 0
             LIMIT 1",
            ['cid' => $companyId, 'vt' => $voucherType, 'vid' => $voucherId]
        );
        if ($voucherType !== 'fy_closing' && $existingFyId > 0) {
            FinancialYearService::assertWritable($companyId, $existingFyId, null, "cancel or modify {$voucherType}");
        }

        $db->execute(
            "UPDATE `ledger_entries` 
             SET `is_cancelled` = 1 
             WHERE `company_id` = :company_id 
               AND `voucher_type` = :vouch_type 
               AND `voucher_id` = :vouch_id",
            [
                'company_id' => $companyId,
                'vouch_type' => $voucherType,
                'vouch_id' => $voucherId
            ]
        );

        if ($voucherType !== 'fy_closing' && $existingFyId > 0) {
            FinancialYearService::markSuccessorReconciliationRequired($companyId, $existingFyId, $voucherType, $voucherId);
        }
    }

    /**
     * Get or create a standard system account for a tenant
     */
    public static function getOrCreateAccount(int $companyId, string $accountName, string $category, int $groupId, bool $isCash = false, bool $isBank = false): int
    {
        $db = Database::getInstance();
        $acc = $db->fetchOne(
            "SELECT id FROM `accounts` WHERE `company_id` = :company_id AND `account_name` = :name AND `is_deleted` = 0",
            ['company_id' => $companyId, 'name' => $accountName]
        );

        if ($acc) {
            return (int)$acc['id'];
        }

        $db->execute(
            "INSERT INTO `accounts` (`company_id`, `group_id`, `account_name`, `opening_balance`, `balance_type`, `is_bank`, `is_cash`, `is_system`, `status`) 
             VALUES (:company_id, :group_id, :name, 0.00, 'DR', :is_bank, :is_cash, 1, 'active')",
            [
                'company_id' => $companyId,
                'group_id' => $groupId,
                'name' => $accountName,
                'is_bank' => $isBank ? 1 : 0,
                'is_cash' => $isCash ? 1 : 0
            ]
        );

        return $db->lastInsertId();
    }

    /**
     * Get or create customer ledger account
     */
    public static function getCustomerAccountId(int $companyId, int $customerId, string $customerName): int
    {
        $db = Database::getInstance();
        $accountName = "Customer - " . $customerName;
        
        $acc = $db->fetchOne(
            "SELECT id FROM `accounts` WHERE `company_id` = :comp_id AND `account_name` = :name AND `is_deleted` = 0",
            ['comp_id' => $companyId, 'name' => $accountName]
        );

        if ($acc) {
            return (int)$acc['id'];
        }

        // Group 3: Sundry Debtors
        return self::getOrCreateAccount($companyId, $accountName, 'assets', 3);
    }

    /**
     * Get or create vendor ledger account
     */
    public static function getVendorAccountId(int $companyId, int $vendorId, string $vendorName): int
    {
        $db = Database::getInstance();
        $accountName = "Vendor - " . $vendorName;
        
        $acc = $db->fetchOne(
            "SELECT id FROM `accounts` WHERE `company_id` = :comp_id AND `account_name` = :name AND `is_deleted` = 0",
            ['comp_id' => $companyId, 'name' => $accountName]
        );

        if ($acc) {
            return (int)$acc['id'];
        }

        // Group 7: Sundry Creditors
        return self::getOrCreateAccount($companyId, $accountName, 'liabilities', 7);
    }

    /**
     * Seed initial default chart of accounts for a new company
     */
    public static function seedDefaultAccountsForCompany(int $companyId): void
    {
        // 1. Cash (Group 1)
        self::getOrCreateAccount($companyId, 'Cash Account', 'assets', 1, true, false);

        // 2. Bank (Group 2)
        self::getOrCreateAccount($companyId, 'Primary Bank Account', 'assets', 2, false, true);

        // 3. Sales (Group 13)
        self::getOrCreateAccount($companyId, 'Sales Account', 'income', 13);
        self::getOrCreateAccount($companyId, 'Sales Return Account', 'income', 13);

        // 4. Purchase (Group 16)
        self::getOrCreateAccount($companyId, 'Purchase Account', 'expenses', 16);
        self::getOrCreateAccount($companyId, 'Purchase Return Account', 'expenses', 16);

        // 5. Duties & Taxes (Group 8)
        self::getOrCreateAccount($companyId, 'Output CGST', 'liabilities', 8);
        self::getOrCreateAccount($companyId, 'Output SGST', 'liabilities', 8);
        self::getOrCreateAccount($companyId, 'Output IGST', 'liabilities', 8);
        self::getOrCreateAccount($companyId, 'Input CGST', 'liabilities', 8);
        self::getOrCreateAccount($companyId, 'Input SGST', 'liabilities', 8);
        self::getOrCreateAccount($companyId, 'Input IGST', 'liabilities', 8);

        // 6. Round Off & Discounts
        self::getOrCreateAccount($companyId, 'Round Off Account', 'expenses', 18);
        self::getOrCreateAccount($companyId, 'Discount Allowed', 'expenses', 18);
        self::getOrCreateAccount($companyId, 'Discount Received', 'income', 15);

        // 7. Capital (Group 11)
        self::getOrCreateAccount($companyId, 'Owner Capital Account', 'capital', 11);
    }

    /**
     * Resolve primary Cash account for a company (preferring 'Cash Account', then any active is_cash account)
     */
    public static function getPrimaryCashAccountId(int $companyId): int
    {
        $db = Database::getInstance();
        $acc = $db->fetchOne(
            "SELECT id FROM `accounts`
             WHERE `company_id` = :comp_id AND `is_deleted` = 0 AND (`is_cash` = 1 OR `group_id` = 1)
             ORDER BY CASE WHEN `account_name` = 'Cash Account' THEN 0 ELSE 1 END, `id` ASC
             LIMIT 1",
            ['comp_id' => $companyId]
        );
        if ($acc) {
            return (int)$acc['id'];
        }
        return self::getOrCreateAccount($companyId, 'Cash Account', 'assets', 1, true, false);
    }

    /**
     * Resolve primary Bank account for a company
     */
    public static function getPrimaryBankAccountId(int $companyId): int
    {
        $db = Database::getInstance();
        $acc = $db->fetchOne(
            "SELECT id FROM `accounts`
             WHERE `company_id` = :comp_id AND `is_deleted` = 0 AND (`is_bank` = 1 OR `group_id` = 2)
             ORDER BY CASE WHEN `account_name` = 'Primary Bank Account' THEN 0 ELSE 1 END, `id` ASC
             LIMIT 1",
            ['comp_id' => $companyId]
        );
        if ($acc) {
            return (int)$acc['id'];
        }
        return self::getOrCreateAccount($companyId, 'Primary Bank Account', 'assets', 2, false, true);
    }

    private static array $syncedPartialCompanies = [];

    /**
     * Idempotently backfill missing Cash/Bank ledger lines for active Credit/Cheque
     * sales and purchases that recorded a partial paid_amount > 0 prior to the fix.
     */
    public static function syncPartialCreditLedgerEntries(int $companyId): void
    {
        if ($companyId <= 0 || isset(self::$syncedPartialCompanies[$companyId])) {
            return;
        }
        self::$syncedPartialCompanies[$companyId] = true;

        $db = Database::getInstance();

        // 1. Active credit/cheque purchases with bill-time initial_paid_amount > 0 (excluding Payment voucher allocations!) missing a Cash/Bank ledger line
        $missingPurchases = $db->fetchAll(
            "SELECT p.id, p.financial_year_id, p.purchase_number, p.purchase_date, p.vendor_id, p.vendor_name, p.payment_mode, p.grand_total,
                    GREATEST(0.00, ROUND(COALESCE(p.initial_paid_amount, p.paid_amount - COALESCE((SELECT SUM(pa.allocated_amount) FROM `payment_allocations` pa WHERE pa.purchase_id = p.id AND pa.company_id = p.company_id), 0)), 2)) AS bill_paid
             FROM `purchases` p
             WHERE p.company_id = :comp_id1
               AND p.status = 'active'
               AND p.payment_mode IN ('credit', 'cheque')
               AND NOT EXISTS (
                   SELECT 1
                   FROM `ledger_entries` le
                   JOIN `accounts` a ON le.account_id = a.id
                   WHERE le.company_id = :comp_id2
                     AND le.voucher_type = 'purchase'
                     AND le.voucher_id = p.id
                     AND le.is_cancelled = 0
                     AND (a.is_cash = 1 OR a.is_bank = 1 OR a.group_id IN (1, 2))
               )
             HAVING bill_paid > 0.005",
            ['comp_id1' => $companyId, 'comp_id2' => $companyId]
        );

        foreach ($missingPurchases as $p) {
            $paid = min((float)$p['grand_total'], round((float)$p['bill_paid'], 2));
            if ($paid <= 0) {
                continue;
            }
            $vendorAccId = self::getVendorAccountId($companyId, (int)$p['vendor_id'], (string)$p['vendor_name']);
            $payAccId = ($p['payment_mode'] === 'cheque')
                ? self::getPrimaryBankAccountId($companyId)
                : self::getPrimaryCashAccountId($companyId);
            $narrationPay = ($p['payment_mode'] === 'cheque')
                ? "Partial Cheque Paid for {$p['purchase_number']}"
                : "Partial Cash Paid for Credit Purchase {$p['purchase_number']}";

            self::postVoucher(
                $companyId,
                (int)$p['financial_year_id'],
                'purchase',
                (int)$p['id'],
                (string)$p['purchase_number'],
                (string)$p['purchase_date'],
                [
                    ['account_id' => $vendorAccId, 'debit' => $paid, 'credit' => 0.00, 'narration' => "Partial Payment Made on {$p['purchase_number']}"],
                    ['account_id' => $payAccId, 'debit' => 0.00, 'credit' => $paid, 'narration' => $narrationPay],
                ]
            );
        }

        // 2. Active credit/cheque sales with bill-time initial_paid_amount > 0 (excluding Receipt voucher allocations!) missing a Cash/Bank ledger line
        $missingSales = $db->fetchAll(
            "SELECT s.id, s.financial_year_id, s.invoice_number, s.invoice_date, s.customer_id, s.customer_name, s.payment_mode, s.grand_total,
                    GREATEST(0.00, ROUND(COALESCE(s.initial_paid_amount, s.paid_amount - COALESCE((SELECT SUM(ra.allocated_amount) FROM `receipt_allocations` ra WHERE ra.sale_id = s.id AND ra.company_id = s.company_id), 0)), 2)) AS bill_paid
             FROM `sales` s
             WHERE s.company_id = :comp_id1
               AND s.status = 'active'
               AND s.payment_mode IN ('credit', 'cheque')
               AND NOT EXISTS (
                   SELECT 1
                   FROM `ledger_entries` le
                   JOIN `accounts` a ON le.account_id = a.id
                   WHERE le.company_id = :comp_id2
                     AND le.voucher_type = 'sale'
                     AND le.voucher_id = s.id
                     AND le.is_cancelled = 0
                     AND (a.is_cash = 1 OR a.is_bank = 1 OR a.group_id IN (1, 2))
               )
             HAVING bill_paid > 0.005",
            ['comp_id1' => $companyId, 'comp_id2' => $companyId]
        );

        foreach ($missingSales as $s) {
            $paid = min((float)$s['grand_total'], round((float)$s['bill_paid'], 2));
            if ($paid <= 0) {
                continue;
            }
            $custAccId = self::getCustomerAccountId($companyId, (int)$s['customer_id'], (string)$s['customer_name']);
            $recvAccId = ($s['payment_mode'] === 'cheque')
                ? self::getPrimaryBankAccountId($companyId)
                : self::getPrimaryCashAccountId($companyId);
            $narrationRecv = ($s['payment_mode'] === 'cheque')
                ? "Partial Cheque Received on {$s['invoice_number']}"
                : "Partial Cash Received on Credit Sale {$s['invoice_number']}";

            self::postVoucher(
                $companyId,
                (int)$s['financial_year_id'],
                'sale',
                (int)$s['id'],
                (string)$s['invoice_number'],
                (string)$s['invoice_date'],
                [
                    ['account_id' => $recvAccId, 'debit' => $paid, 'credit' => 0.00, 'narration' => $narrationRecv],
                    ['account_id' => $custAccId, 'debit' => 0.00, 'credit' => $paid, 'narration' => "Partial Payment Received on {$s['invoice_number']}"],
                ]
            );
        }
    }
}
