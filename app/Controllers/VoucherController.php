<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Receipt;
use App\Models\Payment;
use App\Models\Journal;
use App\Models\Customer;
use App\Models\Vendor;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\AuditLog;
use App\Services\AccountingEngine;
use App\Services\NumberingEngine;
use App\Services\SettlementEngine;
use Exception;

class VoucherController extends Controller
{
    private Receipt $receiptModel;
    private Payment $paymentModel;
    private Journal $journalModel;
    private Customer $customerModel;
    private Vendor $vendorModel;
    private Account $accountModel;
    private AccountGroup $accountGroupModel;

    public function __construct()
    {
        parent::__construct();
        $this->receiptModel = new Receipt();
        $this->paymentModel = new Payment();
        $this->journalModel = new Journal();
        $this->customerModel = new Customer();
        $this->vendorModel = new Vendor();
        $this->accountModel = new Account();
        $this->accountGroupModel = new AccountGroup();
    }

    /**
     * Build unified list of ALL active ledger account heads (including Customers, Vendors,
     * Income, Expenses, Assets, Liabilities, Capital, Cash/Bank) with live balances.
     */
    private function getAllAccountHeads(int $companyId): array
    {
        $db = Database::getInstance();

        // 1. Ensure every active customer has a corresponding ledger account
        $missingCustomers = $db->fetchAll(
            "SELECT c.id, c.name
             FROM `customers` c
             LEFT JOIN `accounts` a
                ON a.company_id = c.company_id
               AND a.account_name = CONCAT('Customer - ', c.name)
               AND a.is_deleted = 0
             WHERE c.company_id = :comp_id AND c.is_deleted = 0 AND c.status = 'active' AND a.id IS NULL",
            ['comp_id' => $companyId]
        );
        foreach ($missingCustomers as $mc) {
            AccountingEngine::getCustomerAccountId($companyId, (int)$mc['id'], (string)$mc['name']);
        }

        // 2. Ensure every active vendor has a corresponding ledger account
        $missingVendors = $db->fetchAll(
            "SELECT v.id, v.name
             FROM `vendors` v
             LEFT JOIN `accounts` a
                ON a.company_id = v.company_id
               AND a.account_name = CONCAT('Vendor - ', v.name)
               AND a.is_deleted = 0
             WHERE v.company_id = :comp_id AND v.is_deleted = 0 AND v.status = 'active' AND a.id IS NULL",
            ['comp_id' => $companyId]
        );
        foreach ($missingVendors as $mv) {
            AccountingEngine::getVendorAccountId($companyId, (int)$mv['id'], (string)$mv['name']);
        }

        // 3. Index customers & vendors by their ledger account name for enrichment
        $customers = $this->customerModel->getCustomersWithOutstanding();
        $customerByAccName = [];
        foreach ($customers as $c) {
            $key = strtolower('Customer - ' . trim((string)$c['name']));
            $customerByAccName[$key] = $c;
        }

        $vendors = $this->vendorModel->getVendorsWithOutstanding();
        $vendorByAccName = [];
        foreach ($vendors as $v) {
            $key = strtolower('Vendor - ' . trim((string)$v['name']));
            $vendorByAccName[$key] = $v;
        }

        // 4. Fetch all active ledger accounts with balances
        $accounts = $this->accountModel->getAccountsWithBalances();
        $heads = [];

        foreach ($accounts as $a) {
            if (($a['status'] ?? 'active') !== 'active') {
                continue;
            }

            $accName = (string)$a['account_name'];
            $accKey = strtolower(trim($accName));

            $openingSigned = (($a['balance_type'] ?? 'DR') === 'DR')
                ? (float)$a['opening_balance']
                : -(float)$a['opening_balance'];
            $netSigned = $openingSigned + (float)$a['total_debit'] - (float)$a['total_credit'];
            $balanceAbs = round(abs($netSigned), 2);
            $balanceSide = ($netSigned >= 0) ? 'DR' : 'CR';

            $entityType = 'account';
            $customerId = null;
            $vendorId = null;
            $mobile = '';
            $state = '';
            $gstin = '';
            $outstanding = 0.00;

            if (isset($customerByAccName[$accKey])) {
                $c = $customerByAccName[$accKey];
                $entityType = 'customer';
                $customerId = (int)$c['id'];
                $mobile = (string)($c['mobile'] ?? '');
                $state = (string)($c['state'] ?? '');
                $gstin = (string)($c['gstin'] ?? '');
                $outstanding = (float)($c['invoice_outstanding'] ?? 0.00);
            } elseif (isset($vendorByAccName[$accKey])) {
                $v = $vendorByAccName[$accKey];
                $entityType = 'vendor';
                $vendorId = (int)$v['id'];
                $mobile = (string)($v['mobile'] ?? '');
                $state = (string)($v['state'] ?? '');
                $gstin = (string)($v['gstin'] ?? '');
                $outstanding = (float)($v['bill_outstanding'] ?? 0.00);
            }

            $heads[] = [
                'id' => (int)$a['id'],
                'name' => $accName,
                'group_name' => (string)($a['group_name'] ?? 'General'),
                'category' => (string)($a['category'] ?? 'assets'),
                'entity_type' => $entityType,
                'customer_id' => $customerId,
                'vendor_id' => $vendorId,
                'mobile' => $mobile,
                'state' => $state,
                'gstin' => $gstin,
                'is_cash' => (int)($a['is_cash'] ?? 0),
                'is_bank' => (int)($a['is_bank'] ?? 0),
                'balance' => $balanceAbs,
                'balance_side' => $balanceSide,
                'net_signed' => round($netSigned, 2),
                'outstanding' => $outstanding
            ];
        }

        usort($heads, static function (array $x, array $y): int {
            return strcasecmp($x['name'], $y['name']);
        });

        return $heads;
    }

    // ==========================================
    // 1. RECEIPTS
    // ==========================================
    public function receiptsIndex(): void
    {
        $startDate = $this->request->input('start_date');
        $endDate = $this->request->input('end_date');
        $receipts = $this->receiptModel->getReceiptList([
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate)
        ]);

        $this->view('transactions.vouchers.receipts_index', [
            'pageTitle' => 'Receipt Vouchers',
            'receipts' => $receipts,
            'startDate' => $startDate,
            'endDate' => $endDate
        ]);
    }

    public function createReceipt(): void
    {
        $this->receiptModel->ensureSchema();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $accountHeads = $this->getAllAccountHeads($companyId);
        $cashBankAccounts = $this->accountModel->getCashAndBankAccounts();
        $accountGroups = $this->accountGroupModel->getGroups($companyId);
        $nextReceiptNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'receipt');

        $this->view('transactions.vouchers.receipt_form', [
            'pageTitle' => 'New Receipt Voucher',
            'accountHeads' => $accountHeads,
            'cashBankAccounts' => $cashBankAccounts,
            'accountGroups' => $accountGroups,
            'nextReceiptNumber' => $nextReceiptNumber,
            'companyId' => $companyId
        ]);
    }

    public function storeReceipt(): void
    {
        $this->validateCsrf();
        $this->receiptModel->ensureSchema();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();

        $accountId = (int)$this->request->input('account_id', 0);
        $customerId = $this->request->input('customer_id') ? (int)$this->request->input('customer_id') : null;
        $depositAccountId = (int)$this->request->input('deposit_account_id');
        $receiptDate = parseDateToDb($this->request->input('receipt_date')) ?: date('Y-m-d');
        $amount = (float)$this->request->input('amount', 0.00);
        $chequeNo = trim((string)$this->request->input('cheque_no', ''));
        $utrNo = trim((string)$this->request->input('utr_no', ''));
        $notes = trim((string)$this->request->input('notes', ''));

        // Backward compatibility if only customer_id was submitted
        $customer = null;
        if ($customerId) {
            $customer = $this->customerModel->find($customerId);
            if (!$customer) {
                $customerId = null;
            }
        }
        if ($accountId <= 0 && $customer) {
            $accountId = AccountingEngine::getCustomerAccountId($companyId, $customerId, $customer['name']);
        }

        // Auto-determine payment mode without needing manual Payment Mode field
        $paymentMode = $this->request->input('payment_mode');
        if (empty($paymentMode)) {
            $depositAcc = $this->accountModel->find($depositAccountId);
            if ($depositAcc && !empty($depositAcc['is_cash'])) {
                $paymentMode = 'cash';
            } elseif (!empty($chequeNo)) {
                $paymentMode = 'cheque';
            } elseif (!empty($utrNo)) {
                $paymentMode = 'neft_rtgs';
            } else {
                $paymentMode = 'bank';
            }
        }

        if ($accountId <= 0 || $depositAccountId <= 0 || $amount <= 0) {
            $this->flash('danger', 'Please select a valid account head, deposit account, and amount.');
            $this->redirect('/vouchers/receipts/create');
            return;
        }

        if ($accountId === $depositAccountId) {
            $this->flash('danger', 'Received From account and Deposit Into account cannot be the same.');
            $this->redirect('/vouchers/receipts/create');
            return;
        }

        $sourceAccount = $this->accountModel->find($accountId);
        if (!$sourceAccount) {
            $this->flash('danger', 'Selected account head was not found.');
            $this->redirect('/vouchers/receipts/create');
            return;
        }

        $db = Database::getInstance();

        // Automatically link customer_id if the chosen account head is a Customer ledger
        if (!$customerId && str_starts_with((string)$sourceAccount['account_name'], 'Customer - ')) {
            $custName = trim(substr((string)$sourceAccount['account_name'], strlen('Customer - ')));
            $matchedCustomer = $db->fetchOne(
                "SELECT * FROM `customers` WHERE `company_id` = :comp_id AND `name` = :name AND `is_deleted` = 0 LIMIT 1",
                ['comp_id' => $companyId, 'name' => $custName]
            );
            if ($matchedCustomer) {
                $customerId = (int)$matchedCustomer['id'];
                $customer = $matchedCustomer;
            }
        }

        $partyName = $customer ? (string)$customer['name'] : (string)$sourceAccount['account_name'];
        SettlementEngine::ensureSchema();

        try {
            $receiptId = $db->transaction(function(Database $db) use (
                $companyId, $fyId, $userId, $customerId, $accountId, $partyName, $depositAccountId,
                $receiptDate, $amount, $paymentMode, $chequeNo, $utrNo, $notes
            ) {
                $receiptNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'receipt');

                $sql = "INSERT INTO `receipts` 
                    (`company_id`, `financial_year_id`, `receipt_number`, `receipt_date`, `customer_id`, `account_id`, `deposit_account_id`, `amount`, `payment_mode`, `cheque_no`, `utr_no`, `notes`, `status`, `created_by`) 
                    VALUES 
                    (:comp_id, :fy_id, :rnum, :rdate, :cid, :acc_id, :dep_acc, :amount, :pmode, :cheque, :utr, :notes, 'active', :uid)";

                $db->execute($sql, [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'rnum' => $receiptNumber,
                    'rdate' => $receiptDate,
                    'cid' => $customerId,
                    'acc_id' => $accountId,
                    'dep_acc' => $depositAccountId,
                    'amount' => $amount,
                    'pmode' => $paymentMode,
                    'cheque' => $chequeNo ?: null,
                    'utr' => $utrNo ?: null,
                    'notes' => $notes ?: null,
                    'uid' => $userId
                ]);

                $receiptId = $db->lastInsertId();

                // Double-Entry Ledger: Debit Cash/Bank, Credit Selected Account Head
                $ledgerLines = [
                    ['account_id' => $depositAccountId, 'debit' => $amount, 'credit' => 0.00, 'narration' => "Receipt {$receiptNumber} from {$partyName}"],
                    ['account_id' => $accountId, 'debit' => 0.00, 'credit' => $amount, 'narration' => "Receipt {$receiptNumber} — {$partyName}"]
                ];

                AccountingEngine::postVoucher($companyId, $fyId, 'receipt', $receiptId, $receiptNumber, $receiptDate, $ledgerLines);

                if ($customerId) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$customerId, $db);
                }

                AuditLog::log('Receipt Created', 'Receipts', $receiptId, ['amount' => $amount, 'account' => $partyName]);
                return $receiptId;
            });

            $this->flash('success', "Receipt voucher recorded successfully.");
            $this->redirect('/vouchers/receipts');

        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/receipts/create');
        }
    }

    public function viewReceipt(int $id): void
    {
        $this->receiptModel->ensureSchema();
        $receipt = $this->receiptModel->getReceiptWithDetails($id);
        if (!$receipt) {
            $this->flash('danger', 'Receipt voucher not found.');
            $this->redirect('/vouchers/receipts');
            return;
        }

        $this->view('transactions.vouchers.receipt_view', [
            'pageTitle' => 'Receipt ' . $receipt['receipt_number'],
            'receipt' => $receipt
        ]);
    }

    public function editReceipt(int $id): void
    {
        $this->receiptModel->ensureSchema();
        $companyId = Session::getCompanyId();
        $receipt = $this->receiptModel->getReceiptWithDetails($id);
        if (!$receipt) {
            $this->flash('danger', 'Receipt voucher not found.');
            $this->redirect('/vouchers/receipts');
            return;
        }

        $accountHeads = $this->getAllAccountHeads($companyId);
        $cashBankAccounts = $this->accountModel->getCashAndBankAccounts();
        $accountGroups = $this->accountGroupModel->getGroups($companyId);

        $this->view('transactions.vouchers.receipt_form', [
            'pageTitle' => 'Edit Receipt ' . $receipt['receipt_number'],
            'receipt' => $receipt,
            'accountHeads' => $accountHeads,
            'cashBankAccounts' => $cashBankAccounts,
            'accountGroups' => $accountGroups,
            'nextReceiptNumber' => $receipt['receipt_number'],
            'companyId' => $companyId
        ]);
    }

    public function updateReceipt(int $id): void
    {
        $this->validateCsrf();
        $this->receiptModel->ensureSchema();
        $companyId = Session::getCompanyId();

        $existing = $this->receiptModel->find($id);
        if (!$existing || (int)$existing['company_id'] !== $companyId) {
            $this->flash('danger', 'Receipt voucher not found.');
            $this->redirect('/vouchers/receipts');
            return;
        }

        $accountId = (int)$this->request->input('account_id', 0);
        $customerId = $this->request->input('customer_id') ? (int)$this->request->input('customer_id') : null;
        $depositAccountId = (int)$this->request->input('deposit_account_id');
        $receiptDate = parseDateToDb($this->request->input('receipt_date')) ?: $existing['receipt_date'];
        $amount = (float)$this->request->input('amount', 0.00);
        $chequeNo = trim((string)$this->request->input('cheque_no', ''));
        $utrNo = trim((string)$this->request->input('utr_no', ''));
        $notes = trim((string)$this->request->input('notes', ''));

        $customer = null;
        if ($customerId) {
            $customer = $this->customerModel->find($customerId);
            if (!$customer) {
                $customerId = null;
            }
        }
        if ($accountId <= 0 && $customer) {
            $accountId = AccountingEngine::getCustomerAccountId($companyId, $customerId, $customer['name']);
        }

        $paymentMode = $this->request->input('payment_mode');
        if (empty($paymentMode)) {
            $depositAcc = $this->accountModel->find($depositAccountId);
            if ($depositAcc && !empty($depositAcc['is_cash'])) {
                $paymentMode = 'cash';
            } elseif (!empty($chequeNo)) {
                $paymentMode = 'cheque';
            } elseif (!empty($utrNo)) {
                $paymentMode = 'neft_rtgs';
            } else {
                $paymentMode = 'bank';
            }
        }

        if ($accountId <= 0 || $depositAccountId <= 0 || $amount <= 0) {
            $this->flash('danger', 'Please select a valid account head, deposit account, and amount.');
            $this->redirect('/vouchers/receipts/edit/' . $id);
            return;
        }

        if ($accountId === $depositAccountId) {
            $this->flash('danger', 'Received From account and Deposit Into account cannot be the same.');
            $this->redirect('/vouchers/receipts/edit/' . $id);
            return;
        }

        $sourceAccount = $this->accountModel->find($accountId);
        if (!$sourceAccount) {
            $this->flash('danger', 'Selected account head was not found.');
            $this->redirect('/vouchers/receipts/edit/' . $id);
            return;
        }

        $db = Database::getInstance();

        if (!$customerId && str_starts_with((string)$sourceAccount['account_name'], 'Customer - ')) {
            $custName = trim(substr((string)$sourceAccount['account_name'], strlen('Customer - ')));
            $matchedCustomer = $db->fetchOne(
                "SELECT * FROM `customers` WHERE `company_id` = :comp_id AND `name` = :name AND `is_deleted` = 0 LIMIT 1",
                ['comp_id' => $companyId, 'name' => $custName]
            );
            if ($matchedCustomer) {
                $customerId = (int)$matchedCustomer['id'];
                $customer = $matchedCustomer;
            }
        }

        $partyName = $customer ? (string)$customer['name'] : (string)$sourceAccount['account_name'];
        $receiptNumber = (string)$existing['receipt_number'];
        $fyId = (int)$existing['financial_year_id'];
        $oldCustomerId = !empty($existing['customer_id']) ? (int)$existing['customer_id'] : null;
        SettlementEngine::ensureSchema();

        try {
            $db->transaction(function(Database $db) use (
                $id, $companyId, $fyId, $receiptNumber, $oldCustomerId, $customerId, $accountId, $partyName, $depositAccountId,
                $receiptDate, $amount, $paymentMode, $chequeNo, $utrNo, $notes
            ) {
                // 1. Update receipt voucher header
                $db->execute(
                    "UPDATE `receipts`
                     SET `receipt_date` = :rdate,
                         `customer_id` = :cid,
                         `account_id` = :acc_id,
                         `deposit_account_id` = :dep_acc,
                         `amount` = :amount,
                         `payment_mode` = :pmode,
                         `cheque_no` = :cheque,
                         `utr_no` = :utr,
                         `notes` = :notes
                     WHERE `id` = :id AND `company_id` = :comp_id",
                    [
                        'rdate' => $receiptDate,
                        'cid' => $customerId,
                        'acc_id' => $accountId,
                        'dep_acc' => $depositAccountId,
                        'amount' => $amount,
                        'pmode' => $paymentMode,
                        'cheque' => $chequeNo ?: null,
                        'utr' => $utrNo ?: null,
                        'notes' => $notes ?: null,
                        'id' => $id,
                        'comp_id' => $companyId
                    ]
                );

                // 2. Replace double-entry ledger entries cleanly
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'receipt' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                $ledgerLines = [
                    ['account_id' => $depositAccountId, 'debit' => $amount, 'credit' => 0.00, 'narration' => "Receipt {$receiptNumber} from {$partyName}"],
                    ['account_id' => $accountId, 'debit' => 0.00, 'credit' => $amount, 'narration' => "Receipt {$receiptNumber} — {$partyName}"]
                ];
                AccountingEngine::postVoucher($companyId, $fyId, 'receipt', $id, $receiptNumber, $receiptDate, $ledgerLines);

                if ($oldCustomerId && $oldCustomerId !== (int)$customerId) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, $oldCustomerId, $db);
                }
                if ($customerId) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$customerId, $db);
                }

                AuditLog::log('Receipt Updated', 'Receipts', $id, [
                    'receipt_number' => $receiptNumber,
                    'amount' => $amount,
                    'account' => $partyName
                ]);
            });

            $this->flash('success', "Receipt [{$receiptNumber}] updated successfully.");
            $this->redirect('/vouchers/receipts/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/receipts/edit/' . $id);
        }
    }

    public function deleteReceipt(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->validateCsrf();
        }

        $this->receiptModel->ensureSchema();
        $companyId = Session::getCompanyId();
        $receipt = $this->receiptModel->find($id);
        if (!$receipt || (int)$receipt['company_id'] !== $companyId) {
            $this->flash('danger', 'Receipt voucher not found.');
            $this->redirect('/vouchers/receipts');
            return;
        }

        $db = Database::getInstance();
        SettlementEngine::ensureSchema();
        try {
            $db->transaction(function(Database $db) use ($companyId, $id, $receipt) {
                // 1. Delete associated ledger entries
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'receipt' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Delete associated receipt allocations (if any)
                $db->execute(
                    "DELETE FROM `receipt_allocations`
                     WHERE `company_id` = :comp_id AND `receipt_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete receipt record
                $db->execute(
                    "DELETE FROM `receipts`
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // Reconcile customer sales balances after receipt deletion
                if (!empty($receipt['customer_id'])) {
                    SettlementEngine::reconcileCustomerReceivables((int)$companyId, (int)$receipt['customer_id'], $db);
                }

                // 4. Synchronize numbering series
                $fyId = (int)$receipt['financial_year_id'];
                $highestRemaining = NumberingEngine::getHighestExistingNumber($companyId, $fyId, 'receipt');
                $db->execute(
                    "UPDATE `numbering_series` SET `next_number` = :next_num
                     WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `voucher_type` = 'receipt'",
                    ['next_num' => $highestRemaining + 1, 'comp_id' => $companyId, 'fy_id' => $fyId]
                );

                AuditLog::log('Receipt Deleted', 'Receipts', $id, [
                    'receipt_number' => $receipt['receipt_number'],
                    'amount' => $receipt['amount']
                ]);
            });

            $this->flash('success', "Receipt [{$receipt['receipt_number']}] has been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete receipt {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete receipt: ' . $e->getMessage());
        }

        $this->redirect('/vouchers/receipts');
    }

    // ==========================================
    // 2. PAYMENTS
    // ==========================================
    public function paymentsIndex(): void
    {
        $startDate = $this->request->input('start_date');
        $endDate = $this->request->input('end_date');
        $payments = $this->paymentModel->getPaymentList([
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate)
        ]);

        $this->view('transactions.vouchers.payments_index', [
            'pageTitle' => 'Payment Vouchers',
            'payments' => $payments,
            'startDate' => $startDate,
            'endDate' => $endDate
        ]);
    }

    public function createPayment(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $accountHeads = $this->getAllAccountHeads($companyId);
        $cashBankAccounts = $this->accountModel->getCashAndBankAccounts();
        $accountGroups = $this->accountGroupModel->getGroups($companyId);
        $nextPaymentNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'payment');

        $this->view('transactions.vouchers.payment_form', [
            'pageTitle' => 'New Payment Voucher',
            'accountHeads' => $accountHeads,
            'cashBankAccounts' => $cashBankAccounts,
            'accountGroups' => $accountGroups,
            'nextPaymentNumber' => $nextPaymentNumber,
            'companyId' => $companyId
        ]);
    }

    public function storePayment(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();

        $accountId = (int)($this->request->input('account_id') ?: $this->request->input('expense_account_id') ?: 0);
        $vendorId = $this->request->input('vendor_id') ? (int)$this->request->input('vendor_id') : null;
        $paidFromAccountId = (int)$this->request->input('paid_from_account_id');
        $paymentDate = parseDateToDb($this->request->input('payment_date')) ?: date('Y-m-d');
        $amount = (float)$this->request->input('amount', 0.00);
        $chequeNo = trim((string)$this->request->input('cheque_no', ''));
        $utrNo = trim((string)$this->request->input('utr_no', ''));
        $notes = trim((string)$this->request->input('notes', ''));

        // Backward compatibility if only vendor_id was submitted
        $vendor = null;
        if ($vendorId) {
            $vendor = $this->vendorModel->find($vendorId);
            if (!$vendor) {
                $vendorId = null;
            }
        }
        if ($accountId <= 0 && $vendor) {
            $accountId = AccountingEngine::getVendorAccountId($companyId, $vendorId, $vendor['name']);
        }

        // Auto-determine payment mode without needing manual Payment Mode field
        $paymentMode = $this->request->input('payment_mode');
        if (empty($paymentMode)) {
            $fromAcc = $this->accountModel->find($paidFromAccountId);
            if ($fromAcc && !empty($fromAcc['is_cash'])) {
                $paymentMode = 'cash';
            } elseif (!empty($chequeNo)) {
                $paymentMode = 'cheque';
            } elseif (!empty($utrNo)) {
                $paymentMode = 'neft_rtgs';
            } else {
                $paymentMode = 'bank';
            }
        }

        if ($accountId <= 0 || $paidFromAccountId <= 0 || $amount <= 0) {
            $this->flash('danger', 'Please select a valid account head, payment source, and amount.');
            $this->redirect('/vouchers/payments/create');
            return;
        }

        if ($accountId === $paidFromAccountId) {
            $this->flash('danger', 'Paid To account and Paid From account cannot be the same.');
            $this->redirect('/vouchers/payments/create');
            return;
        }

        $targetAccount = $this->accountModel->find($accountId);
        if (!$targetAccount) {
            $this->flash('danger', 'Selected account head was not found.');
            $this->redirect('/vouchers/payments/create');
            return;
        }

        $db = Database::getInstance();

        // Automatically link vendor_id if the chosen account head is a Vendor ledger
        if (!$vendorId && str_starts_with((string)$targetAccount['account_name'], 'Vendor - ')) {
            $vendName = trim(substr((string)$targetAccount['account_name'], strlen('Vendor - ')));
            $matchedVendor = $db->fetchOne(
                "SELECT * FROM `vendors` WHERE `company_id` = :comp_id AND `name` = :name AND `is_deleted` = 0 LIMIT 1",
                ['comp_id' => $companyId, 'name' => $vendName]
            );
            if ($matchedVendor) {
                $vendorId = (int)$matchedVendor['id'];
                $vendor = $matchedVendor;
            }
        }

        $partyName = $vendor ? (string)$vendor['name'] : (string)$targetAccount['account_name'];
        SettlementEngine::ensureSchema();

        try {
            $paymentId = $db->transaction(function(Database $db) use (
                $companyId, $fyId, $userId, $vendorId, $accountId, $partyName, $paidFromAccountId,
                $paymentDate, $amount, $paymentMode, $chequeNo, $utrNo, $notes
            ) {
                $paymentNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'payment');

                $sql = "INSERT INTO `payments` 
                    (`company_id`, `financial_year_id`, `payment_number`, `payment_date`, `vendor_id`, `expense_account_id`, `paid_from_account_id`, `amount`, `payment_mode`, `cheque_no`, `utr_no`, `notes`, `status`, `created_by`) 
                    VALUES 
                    (:comp_id, :fy_id, :pnum, :pdate, :vid, :exp_acc, :from_acc, :amount, :pmode, :cheque, :utr, :notes, 'active', :uid)";

                $db->execute($sql, [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'pnum' => $paymentNumber,
                    'pdate' => $paymentDate,
                    'vid' => $vendorId,
                    'exp_acc' => $accountId,
                    'from_acc' => $paidFromAccountId,
                    'amount' => $amount,
                    'pmode' => $paymentMode,
                    'cheque' => $chequeNo ?: null,
                    'utr' => $utrNo ?: null,
                    'notes' => $notes ?: null,
                    'uid' => $userId
                ]);

                $paymentId = $db->lastInsertId();

                // Double-Entry Ledger: Debit Selected Account Head, Credit Cash/Bank
                $ledgerLines = [
                    ['account_id' => $accountId, 'debit' => $amount, 'credit' => 0.00, 'narration' => "Payment {$paymentNumber} to {$partyName}"],
                    ['account_id' => $paidFromAccountId, 'debit' => 0.00, 'credit' => $amount, 'narration' => "Paid via {$paymentNumber}"]
                ];

                AccountingEngine::postVoucher($companyId, $fyId, 'payment', $paymentId, $paymentNumber, $paymentDate, $ledgerLines);

                if ($vendorId) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$vendorId, $db);
                }

                AuditLog::log('Payment Created', 'Payments', $paymentId, ['amount' => $amount, 'account' => $partyName]);
                return $paymentId;
            });

            $this->flash('success', "Payment voucher recorded successfully.");
            $this->redirect('/vouchers/payments');

        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/payments/create');
        }
    }

    public function viewPayment(int $id): void
    {
        $payment = $this->paymentModel->getPaymentWithDetails($id);
        if (!$payment) {
            $this->flash('danger', 'Payment voucher not found.');
            $this->redirect('/vouchers/payments');
            return;
        }

        $this->view('transactions.vouchers.payment_view', [
            'pageTitle' => 'Payment ' . $payment['payment_number'],
            'payment' => $payment
        ]);
    }

    public function editPayment(int $id): void
    {
        $companyId = Session::getCompanyId();
        $payment = $this->paymentModel->getPaymentWithDetails($id);
        if (!$payment) {
            $this->flash('danger', 'Payment voucher not found.');
            $this->redirect('/vouchers/payments');
            return;
        }

        $accountHeads = $this->getAllAccountHeads($companyId);
        $cashBankAccounts = $this->accountModel->getCashAndBankAccounts();
        $accountGroups = $this->accountGroupModel->getGroups($companyId);

        $this->view('transactions.vouchers.payment_form', [
            'pageTitle' => 'Edit Payment ' . $payment['payment_number'],
            'payment' => $payment,
            'accountHeads' => $accountHeads,
            'cashBankAccounts' => $cashBankAccounts,
            'accountGroups' => $accountGroups,
            'nextPaymentNumber' => $payment['payment_number'],
            'companyId' => $companyId
        ]);
    }

    public function updatePayment(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();

        $existing = $this->paymentModel->find($id);
        if (!$existing || (int)$existing['company_id'] !== $companyId) {
            $this->flash('danger', 'Payment voucher not found.');
            $this->redirect('/vouchers/payments');
            return;
        }

        $accountId = (int)($this->request->input('account_id') ?: $this->request->input('expense_account_id') ?: 0);
        $vendorId = $this->request->input('vendor_id') ? (int)$this->request->input('vendor_id') : null;
        $paidFromAccountId = (int)$this->request->input('paid_from_account_id');
        $paymentDate = parseDateToDb($this->request->input('payment_date')) ?: $existing['payment_date'];
        $amount = (float)$this->request->input('amount', 0.00);
        $chequeNo = trim((string)$this->request->input('cheque_no', ''));
        $utrNo = trim((string)$this->request->input('utr_no', ''));
        $notes = trim((string)$this->request->input('notes', ''));

        $vendor = null;
        if ($vendorId) {
            $vendor = $this->vendorModel->find($vendorId);
            if (!$vendor) {
                $vendorId = null;
            }
        }
        if ($accountId <= 0 && $vendor) {
            $accountId = AccountingEngine::getVendorAccountId($companyId, $vendorId, $vendor['name']);
        }

        $paymentMode = $this->request->input('payment_mode');
        if (empty($paymentMode)) {
            $fromAcc = $this->accountModel->find($paidFromAccountId);
            if ($fromAcc && !empty($fromAcc['is_cash'])) {
                $paymentMode = 'cash';
            } elseif (!empty($chequeNo)) {
                $paymentMode = 'cheque';
            } elseif (!empty($utrNo)) {
                $paymentMode = 'neft_rtgs';
            } else {
                $paymentMode = 'bank';
            }
        }

        if ($accountId <= 0 || $paidFromAccountId <= 0 || $amount <= 0) {
            $this->flash('danger', 'Please select a valid account head, payment source, and amount.');
            $this->redirect('/vouchers/payments/edit/' . $id);
            return;
        }

        if ($accountId === $paidFromAccountId) {
            $this->flash('danger', 'Paid To account and Paid From account cannot be the same.');
            $this->redirect('/vouchers/payments/edit/' . $id);
            return;
        }

        $targetAccount = $this->accountModel->find($accountId);
        if (!$targetAccount) {
            $this->flash('danger', 'Selected account head was not found.');
            $this->redirect('/vouchers/payments/edit/' . $id);
            return;
        }

        $db = Database::getInstance();

        if (!$vendorId && str_starts_with((string)$targetAccount['account_name'], 'Vendor - ')) {
            $vendName = trim(substr((string)$targetAccount['account_name'], strlen('Vendor - ')));
            $matchedVendor = $db->fetchOne(
                "SELECT * FROM `vendors` WHERE `company_id` = :comp_id AND `name` = :name AND `is_deleted` = 0 LIMIT 1",
                ['comp_id' => $companyId, 'name' => $vendName]
            );
            if ($matchedVendor) {
                $vendorId = (int)$matchedVendor['id'];
                $vendor = $matchedVendor;
            }
        }

        $partyName = $vendor ? (string)$vendor['name'] : (string)$targetAccount['account_name'];
        $paymentNumber = (string)$existing['payment_number'];
        $fyId = (int)$existing['financial_year_id'];
        $oldVendorId = !empty($existing['vendor_id']) ? (int)$existing['vendor_id'] : null;
        SettlementEngine::ensureSchema();

        try {
            $db->transaction(function(Database $db) use (
                $id, $companyId, $fyId, $paymentNumber, $oldVendorId, $vendorId, $accountId, $partyName, $paidFromAccountId,
                $paymentDate, $amount, $paymentMode, $chequeNo, $utrNo, $notes
            ) {
                // 1. Update payment voucher header
                $db->execute(
                    "UPDATE `payments`
                     SET `payment_date` = :pdate,
                         `vendor_id` = :vid,
                         `expense_account_id` = :exp_acc,
                         `paid_from_account_id` = :from_acc,
                         `amount` = :amount,
                         `payment_mode` = :pmode,
                         `cheque_no` = :cheque,
                         `utr_no` = :utr,
                         `notes` = :notes
                     WHERE `id` = :id AND `company_id` = :comp_id",
                    [
                        'pdate' => $paymentDate,
                        'vid' => $vendorId,
                        'exp_acc' => $accountId,
                        'from_acc' => $paidFromAccountId,
                        'amount' => $amount,
                        'pmode' => $paymentMode,
                        'cheque' => $chequeNo ?: null,
                        'utr' => $utrNo ?: null,
                        'notes' => $notes ?: null,
                        'id' => $id,
                        'comp_id' => $companyId
                    ]
                );

                // 2. Replace double-entry ledger entries cleanly
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'payment' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                $ledgerLines = [
                    ['account_id' => $accountId, 'debit' => $amount, 'credit' => 0.00, 'narration' => "Payment {$paymentNumber} to {$partyName}"],
                    ['account_id' => $paidFromAccountId, 'debit' => 0.00, 'credit' => $amount, 'narration' => "Paid via {$paymentNumber}"]
                ];
                AccountingEngine::postVoucher($companyId, $fyId, 'payment', $id, $paymentNumber, $paymentDate, $ledgerLines);

                if ($oldVendorId && $oldVendorId !== (int)$vendorId) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, $oldVendorId, $db);
                }
                if ($vendorId) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$vendorId, $db);
                }

                AuditLog::log('Payment Updated', 'Payments', $id, [
                    'payment_number' => $paymentNumber,
                    'amount' => $amount,
                    'account' => $partyName
                ]);
            });

            $this->flash('success', "Payment [{$paymentNumber}] updated successfully.");
            $this->redirect('/vouchers/payments/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/payments/edit/' . $id);
        }
    }

    public function deletePayment(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->validateCsrf();
        }

        $companyId = Session::getCompanyId();
        $payment = $this->paymentModel->find($id);
        if (!$payment || (int)$payment['company_id'] !== $companyId) {
            $this->flash('danger', 'Payment voucher not found.');
            $this->redirect('/vouchers/payments');
            return;
        }

        $db = Database::getInstance();
        SettlementEngine::ensureSchema();
        try {
            $db->transaction(function(Database $db) use ($companyId, $id, $payment) {
                // 1. Delete associated ledger entries
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'payment' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Delete associated payment allocations (if any)
                $db->execute(
                    "DELETE FROM `payment_allocations`
                     WHERE `company_id` = :comp_id AND `payment_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete payment record
                $db->execute(
                    "DELETE FROM `payments`
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // Reconcile vendor purchase balances after payment deletion
                if (!empty($payment['vendor_id'])) {
                    SettlementEngine::reconcileVendorPayables((int)$companyId, (int)$payment['vendor_id'], $db);
                }

                // 4. Synchronize numbering series
                $fyId = (int)$payment['financial_year_id'];
                $highestRemaining = NumberingEngine::getHighestExistingNumber($companyId, $fyId, 'payment');
                $db->execute(
                    "UPDATE `numbering_series` SET `next_number` = :next_num
                     WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `voucher_type` = 'payment'",
                    ['next_num' => $highestRemaining + 1, 'comp_id' => $companyId, 'fy_id' => $fyId]
                );

                AuditLog::log('Payment Deleted', 'Payments', $id, [
                    'payment_number' => $payment['payment_number'],
                    'amount' => $payment['amount']
                ]);
            });

            $this->flash('success', "Payment [{$payment['payment_number']}] has been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete payment {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete payment: ' . $e->getMessage());
        }

        $this->redirect('/vouchers/payments');
    }

    // ==========================================
    // 3. JOURNAL ENTRIES
    // ==========================================
    public function journalsIndex(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $db = Database::getInstance();

        $search = trim((string)$this->request->input('search', ''));
        $startDate = parseDateToDb($this->request->input('start_date'));
        $endDate = parseDateToDb($this->request->input('end_date'));

        $sql = "SELECT j.*,
                       (SELECT COUNT(*) FROM `journal_entries` je WHERE je.journal_id = j.id AND je.company_id = :comp_id_cnt) as line_count
                FROM `journals` j
                WHERE j.company_id = :comp_id";
        $params = [
            'comp_id_cnt' => $companyId,
            'comp_id' => $companyId,
        ];
        if ($fyId > 0) {
            $sql .= " AND j.financial_year_id = :fy_id";
            $params['fy_id'] = $fyId;
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $sql .= " AND (j.journal_number LIKE :s1 OR j.narration LIKE :s2)";
            $params['s1'] = $like;
            $params['s2'] = $like;
        }
        if ($startDate) {
            $sql .= " AND j.journal_date >= :start_date";
            $params['start_date'] = $startDate;
        }
        if ($endDate) {
            $sql .= " AND j.journal_date <= :end_date";
            $params['end_date'] = $endDate;
        }

        $sql .= " ORDER BY j.journal_date DESC, j.id DESC";
        $journals = $db->fetchAll($sql, $params);

        $this->view('transactions.vouchers.journals_index', [
            'pageTitle' => 'Journal Vouchers',
            'journals' => $journals,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function createJournal(): void
    {
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $accountHeads = $this->getAllAccountHeads($companyId);
        $accountGroups = $this->accountGroupModel->getGroups($companyId);
        $nextJournalNumber = NumberingEngine::previewNextNumber($companyId, $fyId, 'journal');

        $this->view('transactions.vouchers.journal_form', [
            'pageTitle' => 'New Journal Voucher',
            'journal' => null,
            'accountHeads' => $accountHeads,
            'accountGroups' => $accountGroups,
            'nextJournalNumber' => $nextJournalNumber,
        ]);
    }

    public function storeJournal(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();

        $journalDate = parseDateToDb($this->request->input('journal_date')) ?: date('Y-m-d');
        $narration = trim((string)$this->request->input('narration', ''));
        $rawLines = $this->request->input('lines', []);

        if ($narration === '' || empty($rawLines)) {
            $this->flash('danger', 'Narration and journal lines are required.');
            $this->redirect('/vouchers/journals/create');
            return;
        }

        $db = Database::getInstance();

        try {
            $journalId = $db->transaction(function (Database $db) use ($companyId, $fyId, $userId, $journalDate, $narration, $rawLines) {
                $journalNumber = NumberingEngine::getNextNumber($companyId, $fyId, 'journal');

                $totalDebit = 0.00;
                $totalCredit = 0.00;
                $validLines = [];

                foreach ($rawLines as $l) {
                    $accId = (int)($l['account_id'] ?? 0);
                    $debit = round((float)($l['debit'] ?? 0), 2);
                    $credit = round((float)($l['credit'] ?? 0), 2);
                    $lineNarration = trim((string)($l['narration'] ?? '')) ?: $narration;

                    if ($accId <= 0 || ($debit == 0 && $credit == 0)) {
                        continue;
                    }
                    if ($debit < 0 || $credit < 0) {
                        throw new Exception("Debit and Credit amounts must be non-negative.");
                    }

                    $accRow = $this->accountModel->find($accId);
                    if (!$accRow || (int)$accRow['company_id'] !== $companyId) {
                        throw new Exception("One of the selected accounts is invalid.");
                    }

                    $totalDebit = round($totalDebit + $debit, 2);
                    $totalCredit = round($totalCredit + $credit, 2);

                    $validLines[] = [
                        'account_id' => $accId,
                        'debit' => $debit,
                        'credit' => $credit,
                        'narration' => $lineNarration
                    ];
                }

                if (count($validLines) < 2) {
                    throw new Exception("Journal must contain at least 2 valid lines (one debit and one credit).");
                }

                if (abs($totalDebit - $totalCredit) > 0.01) {
                    throw new Exception("Total Debit (₹{$totalDebit}) must equal Total Credit (₹{$totalCredit}).");
                }

                // Insert Journal Header
                $db->execute(
                    "INSERT INTO `journals` (`company_id`, `financial_year_id`, `journal_number`, `journal_date`, `narration`, `total_debit`, `total_credit`, `status`, `created_by`) 
                     VALUES (:comp_id, :fy_id, :jnum, :jdate, :narration, :tdebit, :tcredit, 'active', :uid)",
                    [
                        'comp_id' => $companyId,
                        'fy_id' => $fyId,
                        'jnum' => $journalNumber,
                        'jdate' => $journalDate,
                        'narration' => $narration,
                        'tdebit' => $totalDebit,
                        'tcredit' => $totalCredit,
                        'uid' => $userId
                    ]
                );

                $journalId = $db->lastInsertId();

                // Insert Journal Detail Lines
                $stmtLine = $db->getConnection()->prepare(
                    "INSERT INTO `journal_entries` (`company_id`, `journal_id`, `account_id`, `debit`, `credit`, `narration`) 
                     VALUES (:comp_id, :jid, :acc_id, :debit, :credit, :narration)"
                );

                foreach ($validLines as $vl) {
                    $stmtLine->execute([
                        'comp_id' => $companyId,
                        'jid' => $journalId,
                        'acc_id' => $vl['account_id'],
                        'debit' => $vl['debit'],
                        'credit' => $vl['credit'],
                        'narration' => $vl['narration']
                    ]);
                }

                // Post directly into General Ledger
                AccountingEngine::postVoucher($companyId, $fyId, 'journal', $journalId, $journalNumber, $journalDate, $validLines);

                AuditLog::log('Journal Created', 'Journals', $journalId, ['journal_number' => $journalNumber, 'total' => $totalDebit]);
                return $journalId;
            });

            $this->flash('success', "Journal voucher posted successfully.");
            $this->redirect('/vouchers/journals/view/' . $journalId);
        } catch (Exception $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/journals/create');
        }
    }

    public function viewJournal(int $id): void
    {
        $journal = $this->journalModel->getJournalWithEntries($id);
        if (!$journal) {
            $this->flash('danger', 'Journal voucher not found.');
            $this->redirect('/vouchers/journals');
            return;
        }

        $this->view('transactions.vouchers.journal_view', [
            'pageTitle' => 'Journal ' . $journal['journal_number'],
            'journal' => $journal,
        ]);
    }

    public function editJournal(int $id): void
    {
        $companyId = Session::getCompanyId();
        $journal = $this->journalModel->getJournalWithEntries($id);
        if (!$journal) {
            $this->flash('danger', 'Journal voucher not found.');
            $this->redirect('/vouchers/journals');
            return;
        }

        $accountHeads = $this->getAllAccountHeads($companyId);
        $accountGroups = $this->accountGroupModel->getGroups($companyId);

        $this->view('transactions.vouchers.journal_form', [
            'pageTitle' => 'Edit Journal: ' . $journal['journal_number'],
            'journal' => $journal,
            'accountHeads' => $accountHeads,
            'accountGroups' => $accountGroups,
            'nextJournalNumber' => $journal['journal_number'],
        ]);
    }

    public function updateJournal(int $id): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();

        $existing = $this->journalModel->find($id);
        if (!$existing || (int)$existing['company_id'] !== $companyId) {
            $this->flash('danger', 'Journal voucher not found.');
            $this->redirect('/vouchers/journals');
            return;
        }

        $journalNumber = (string)$existing['journal_number'];
        $journalFyId = (int)($existing['financial_year_id'] ?: $fyId);
        $journalDate = parseDateToDb($this->request->input('journal_date')) ?: (string)$existing['journal_date'];
        $narration = trim((string)$this->request->input('narration', ''));
        $rawLines = $this->request->input('lines', []);

        if ($narration === '' || empty($rawLines)) {
            $this->flash('danger', 'Narration and journal lines are required.');
            $this->redirect('/vouchers/journals/edit/' . $id);
            return;
        }

        $db = Database::getInstance();

        try {
            $db->transaction(function (Database $db) use ($companyId, $journalFyId, $id, $journalNumber, $journalDate, $narration, $rawLines) {
                $totalDebit = 0.00;
                $totalCredit = 0.00;
                $validLines = [];

                foreach ($rawLines as $l) {
                    $accId = (int)($l['account_id'] ?? 0);
                    $debit = round((float)($l['debit'] ?? 0), 2);
                    $credit = round((float)($l['credit'] ?? 0), 2);
                    $lineNarration = trim((string)($l['narration'] ?? '')) ?: $narration;

                    if ($accId <= 0 || ($debit == 0 && $credit == 0)) {
                        continue;
                    }
                    if ($debit < 0 || $credit < 0) {
                        throw new Exception("Debit and Credit amounts must be non-negative.");
                    }

                    $accRow = $this->accountModel->find($accId);
                    if (!$accRow || (int)$accRow['company_id'] !== $companyId) {
                        throw new Exception("One of the selected accounts is invalid.");
                    }

                    $totalDebit = round($totalDebit + $debit, 2);
                    $totalCredit = round($totalCredit + $credit, 2);

                    $validLines[] = [
                        'account_id' => $accId,
                        'debit' => $debit,
                        'credit' => $credit,
                        'narration' => $lineNarration
                    ];
                }

                if (count($validLines) < 2) {
                    throw new Exception("Journal must contain at least 2 valid lines (one debit and one credit).");
                }

                if (abs($totalDebit - $totalCredit) > 0.01) {
                    throw new Exception("Total Debit (₹{$totalDebit}) must equal Total Credit (₹{$totalCredit}).");
                }

                // 1. Delete old ledger entries & old journal detail lines
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'journal' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );
                $db->execute(
                    "DELETE FROM `journal_entries`
                     WHERE `company_id` = :comp_id AND `journal_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Update Journal Header
                $db->execute(
                    "UPDATE `journals`
                     SET `journal_date` = :jdate,
                         `narration` = :narration,
                         `total_debit` = :tdebit,
                         `total_credit` = :tcredit
                     WHERE `id` = :id AND `company_id` = :comp_id",
                    [
                        'jdate' => $journalDate,
                        'narration' => $narration,
                        'tdebit' => $totalDebit,
                        'tcredit' => $totalCredit,
                        'id' => $id,
                        'comp_id' => $companyId,
                    ]
                );

                // 3. Insert fresh Journal Detail Lines
                $stmtLine = $db->getConnection()->prepare(
                    "INSERT INTO `journal_entries` (`company_id`, `journal_id`, `account_id`, `debit`, `credit`, `narration`)
                     VALUES (:comp_id, :jid, :acc_id, :debit, :credit, :narration)"
                );
                foreach ($validLines as $vl) {
                    $stmtLine->execute([
                        'comp_id' => $companyId,
                        'jid' => $id,
                        'acc_id' => $vl['account_id'],
                        'debit' => $vl['debit'],
                        'credit' => $vl['credit'],
                        'narration' => $vl['narration']
                    ]);
                }

                // 4. Re-post balanced General Ledger entries
                AccountingEngine::postVoucher($companyId, $journalFyId, 'journal', $id, $journalNumber, $journalDate, $validLines);

                AuditLog::log('Journal Updated', 'Journals', $id, ['journal_number' => $journalNumber, 'total' => $totalDebit]);
            });

            $this->flash('success', "Journal [{$journalNumber}] updated successfully.");
            $this->redirect('/vouchers/journals/view/' . $id);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/vouchers/journals/edit/' . $id);
        }
    }

    public function deleteJournal(int $id): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->validateCsrf();
        }

        $companyId = Session::getCompanyId();
        $journal = $this->journalModel->find($id);
        if (!$journal || (int)$journal['company_id'] !== $companyId) {
            $this->flash('danger', 'Journal voucher not found.');
            $this->redirect('/vouchers/journals');
            return;
        }

        $db = Database::getInstance();
        try {
            $db->transaction(function (Database $db) use ($companyId, $id, $journal) {
                // 1. Delete associated ledger entries
                $db->execute(
                    "DELETE FROM `ledger_entries`
                     WHERE `company_id` = :comp_id AND `voucher_type` = 'journal' AND `voucher_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 2. Delete journal detail lines
                $db->execute(
                    "DELETE FROM `journal_entries`
                     WHERE `company_id` = :comp_id AND `journal_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete journal header
                $db->execute(
                    "DELETE FROM `journals`
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 4. Synchronize numbering series
                $fyId = (int)$journal['financial_year_id'];
                $highestRemaining = NumberingEngine::getHighestExistingNumber($companyId, $fyId, 'journal');
                $db->execute(
                    "UPDATE `numbering_series` SET `next_number` = :next_num
                     WHERE `company_id` = :comp_id AND `financial_year_id` = :fy_id AND `voucher_type` = 'journal'",
                    ['next_num' => $highestRemaining + 1, 'comp_id' => $companyId, 'fy_id' => $fyId]
                );

                AuditLog::log('Journal Deleted', 'Journals', $id, [
                    'journal_number' => $journal['journal_number'],
                    'total' => $journal['total_debit']
                ]);
            });

            $this->flash('success', "Journal [{$journal['journal_number']}] has been permanently deleted.");
        } catch (\Throwable $e) {
            error_log("Failed to delete journal {$id}: " . $e->getMessage());
            $this->flash('danger', 'Failed to delete journal: ' . $e->getMessage());
        }

        $this->redirect('/vouchers/journals');
    }
}
