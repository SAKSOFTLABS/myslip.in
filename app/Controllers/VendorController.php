<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Security;
use App\Core\Database;
use App\Models\Vendor;
use App\Models\AuditLog;
use App\Services\AccountingEngine;

class VendorController extends Controller
{
    private Vendor $vendorModel;

    public function __construct()
    {
        parent::__construct();
        $this->vendorModel = new Vendor();
    }

    public function index(): void
    {
        $search = trim((string)$this->request->input('search', ''));
        $state = trim((string)$this->request->input('state', ''));
        $gstFilter = trim((string)$this->request->input('gst_status', ''));
        $balanceFilter = trim((string)$this->request->input('balance', ''));

        $vendors = $this->vendorModel->getVendorsWithOutstanding(
            $search !== '' ? $search : null,
            $state !== '' ? $state : null,
            $gstFilter !== '' ? $gstFilter : null,
            $balanceFilter !== '' ? $balanceFilter : null
        );
        $states = $this->vendorModel->getDistinctStates();

        $this->view('masters.vendors.index', [
            'pageTitle' => 'Vendor Directory',
            'vendors' => $vendors,
            'states' => $states,
            'search' => $search,
            'selectedState' => $state,
            'selectedGst' => $gstFilter,
            'selectedBalance' => $balanceFilter,
        ]);
    }

    public function create(): void
    {
        $this->view('masters.vendors.form', [
            'pageTitle' => 'Add New Vendor',
            'vendor' => null,
            'states' => INDIAN_STATES
        ]);
    }

    public function store(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId() ?: (int)$this->request->input('company_id');
        $db = Database::getInstance();
        if (!$companyId || !$db->fetchOne("SELECT id FROM `companies` WHERE id = :id LIMIT 1", ['id' => $companyId])) {
            $userId = Session::getUserId();
            $comp = $db->fetchOne(
                "SELECT c.* FROM `companies` c JOIN `company_users` cu ON c.id = cu.company_id WHERE cu.user_id = :uid AND cu.status = 'active' ORDER BY c.id ASC LIMIT 1",
                ['uid' => $userId]
            ) ?: $db->fetchOne("SELECT * FROM `companies` ORDER BY id ASC LIMIT 1");

            if ($comp) {
                $fy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `company_id` = :cid AND `is_current` = 1 LIMIT 1", ['cid' => $comp['id']]);
                Session::setTenant($comp, $fy, 1);
                $companyId = (int)$comp['id'];
            } else {
                $this->flash('danger', 'No active company found. Please create or select a company first.');
                $this->redirect('/company/create');
                return;
            }
        }

        $name = trim($this->request->input('name', ''));
        $contactPerson = trim($this->request->input('contact_person', ''));
        $mobile = trim($this->request->input('mobile', ''));
        $alternateMobile = trim($this->request->input('alternate_mobile', ''));
        $email = trim($this->request->input('email', ''));
        $address = trim($this->request->input('address', ''));
        $city = trim($this->request->input('city', ''));
        $district = trim($this->request->input('district', ''));
        $state = $this->request->input('state', Session::get('company_state', 'Maharashtra'));
        $pinCode = trim($this->request->input('pin_code', ''));
        $gstin = strtoupper(trim($this->request->input('gstin', '')));
        $pan = strtoupper(trim($this->request->input('pan', '')));
        $creditLimit = (float)$this->request->input('credit_limit', 0.00);
        $creditDays = (int)$this->request->input('credit_days', 0);
        $openingBalance = (float)$this->request->input('opening_balance', 0.00);
        $balanceType = $this->request->input('balance_type', 'CR');
        $notes = trim($this->request->input('notes', ''));

        if (empty($name)) {
            $this->flash('danger', 'Vendor Name is required.');
            $this->redirect('/vendors/create');
        }

        $stateCode = '27';
        if (!empty($gstin) && strlen($gstin) >= 2) {
            $stateCode = substr($gstin, 0, 2);
        } else {
            foreach (INDIAN_STATES as $code => $stName) {
                if (strcasecmp($stName, $state) === 0) {
                    $stateCode = $code;
                    break;
                }
            }
        }

        $vendorId = $this->vendorModel->create([
            'company_id' => $companyId,
            'name' => $name,
            'contact_person' => $contactPerson ?: null,
            'mobile' => $mobile ?: null,
            'alternate_mobile' => $alternateMobile ?: null,
            'email' => $email ?: null,
            'address' => $address ?: null,
            'city' => $city ?: null,
            'district' => $district ?: null,
            'state' => $state,
            'state_code' => $stateCode,
            'pin_code' => $pinCode ?: null,
            'gstin' => $gstin ?: null,
            'pan' => $pan ?: null,
            'credit_limit' => $creditLimit,
            'credit_days' => $creditDays,
            'opening_balance' => $openingBalance,
            'balance_type' => $balanceType,
            'notes' => $notes ?: null,
            'status' => 'active'
        ]);

        AccountingEngine::getVendorAccountId($companyId, $vendorId, $name);
        AuditLog::log('Vendor Created', 'Vendors', $vendorId);

        $this->flash('success', "Vendor [{$name}] added successfully.");
        $this->redirect('/vendors');
    }

    public function quickStore(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.');
            return;
        }

        $companyId = Session::getCompanyId() ?: (int)$this->request->input('company_id');
        $db = Database::getInstance();
        if (!$companyId || !$db->fetchOne("SELECT id FROM `companies` WHERE id = :id LIMIT 1", ['id' => $companyId])) {
            $userId = Session::getUserId();
            $comp = $db->fetchOne(
                "SELECT c.* FROM `companies` c JOIN `company_users` cu ON c.id = cu.company_id WHERE cu.user_id = :uid AND cu.status = 'active' ORDER BY c.id ASC LIMIT 1",
                ['uid' => $userId]
            ) ?: $db->fetchOne("SELECT * FROM `companies` ORDER BY id ASC LIMIT 1");

            if ($comp) {
                $fy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `company_id` = :cid AND `is_current` = 1 LIMIT 1", ['cid' => $comp['id']]);
                Session::setTenant($comp, $fy, 1);
                $companyId = (int)$comp['id'];
            } else {
                $this->jsonError('No active company found. Please create or select a company first.');
                return;
            }
        }
        $name = trim($this->request->input('name', ''));
        $mobile = trim($this->request->input('mobile', ''));
        $state = $this->request->input('state', Session::get('company_state', 'Maharashtra'));
        $gstin = strtoupper(trim($this->request->input('gstin', '')));
        $email = trim($this->request->input('email', ''));
        $address = trim($this->request->input('address', ''));

        if (empty($name)) {
            $this->jsonError('Vendor Name is required.');
            return;
        }

        $stateCode = '27';
        if (!empty($gstin) && strlen($gstin) >= 2) {
            $stateCode = substr($gstin, 0, 2);
        } else {
            foreach (INDIAN_STATES as $code => $stName) {
                if (strcasecmp($stName, $state) === 0) {
                    $stateCode = $code;
                    break;
                }
            }
        }

        try {
            $vendorId = $this->vendorModel->create([
                'company_id' => $companyId,
                'name' => $name,
                'mobile' => $mobile ?: null,
                'email' => $email ?: null,
                'address' => $address ?: null,
                'state' => $state,
                'state_code' => $stateCode,
                'gstin' => $gstin ?: null,
                'credit_limit' => 0.00,
                'credit_days' => 0,
                'opening_balance' => 0.00,
                'balance_type' => 'CR',
                'status' => 'active'
            ]);

            AccountingEngine::getVendorAccountId($companyId, $vendorId, $name);
            AuditLog::log('Vendor Created (Quick Shortcut)', 'Vendors', $vendorId);

            $vendor = $this->vendorModel->find($vendorId);
            $vendor['bill_outstanding'] = 0.00;

            $this->jsonSuccess("Vendor [{$name}] created successfully.", $vendor);
        } catch (\Throwable $e) {
            error_log("Failed to quick create vendor: " . $e->getMessage());
            $this->jsonError('Failed to create vendor: ' . $e->getMessage());
        }
    }

    public function edit(int $id): void
    {
        $vendor = $this->vendorModel->find($id);
        if (!$vendor) {
            $this->flash('danger', 'Vendor not found.');
            $this->redirect('/vendors');
        }

        $this->view('masters.vendors.form', [
            'pageTitle' => 'Edit Vendor — ' . $vendor['name'],
            'vendor' => $vendor,
            'states' => INDIAN_STATES
        ]);
    }

    public function update(int $id): void
    {
        $this->validateCsrf();
        $vendor = $this->vendorModel->find($id);
        if (!$vendor) {
            $this->flash('danger', 'Vendor not found.');
            $this->redirect('/vendors');
        }

        $name = trim($this->request->input('name', ''));
        $contactPerson = trim($this->request->input('contact_person', ''));
        $mobile = trim($this->request->input('mobile', ''));
        $alternateMobile = trim($this->request->input('alternate_mobile', ''));
        $email = trim($this->request->input('email', ''));
        $address = trim($this->request->input('address', ''));
        $city = trim($this->request->input('city', ''));
        $district = trim($this->request->input('district', ''));
        $state = $this->request->input('state', 'Maharashtra');
        $pinCode = trim($this->request->input('pin_code', ''));
        $gstin = strtoupper(trim($this->request->input('gstin', '')));
        $pan = strtoupper(trim($this->request->input('pan', '')));
        $creditLimit = (float)$this->request->input('credit_limit', 0.00);
        $creditDays = (int)$this->request->input('credit_days', 0);
        $notes = trim($this->request->input('notes', ''));

        $stateCode = '27';
        if (!empty($gstin) && strlen($gstin) >= 2) {
            $stateCode = substr($gstin, 0, 2);
        } else {
            foreach (INDIAN_STATES as $code => $stName) {
                if (strcasecmp($stName, $state) === 0) {
                    $stateCode = $code;
                    break;
                }
            }
        }

        $this->vendorModel->update($id, [
            'name' => $name,
            'contact_person' => $contactPerson ?: null,
            'mobile' => $mobile ?: null,
            'alternate_mobile' => $alternateMobile ?: null,
            'email' => $email ?: null,
            'address' => $address ?: null,
            'city' => $city ?: null,
            'district' => $district ?: null,
            'state' => $state,
            'state_code' => $stateCode,
            'pin_code' => $pinCode ?: null,
            'gstin' => $gstin ?: null,
            'pan' => $pan ?: null,
            'credit_limit' => $creditLimit,
            'credit_days' => $creditDays,
            'notes' => $notes ?: null
        ]);

        AuditLog::log('Vendor Updated', 'Vendors', $id);
        $this->flash('success', "Vendor [{$name}] updated successfully.");
        $this->redirect('/vendors');
    }

    public function delete(int $id): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $vendor = $this->vendorModel->find($id);
        if (!$vendor || (int)$vendor['company_id'] !== $companyId) {
            $this->flash('danger', 'Vendor not found.');
            $this->redirect('/vendors');
            return;
        }

        $reasons = [];

        // 1. Purchase Bills
        $purCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `purchases` WHERE `vendor_id` = :id AND `company_id` = :comp_id AND `status` != 'cancelled'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($purCount > 0) {
            $reasons[] = "{$purCount} Purchase Bill(s)";
        }

        // 2. Payments
        $payCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `payments` WHERE `vendor_id` = :id AND `company_id` = :comp_id AND `status` != 'cancelled'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($payCount > 0) {
            $reasons[] = "{$payCount} Payment Voucher(s)";
        }

        // 3. Purchase Returns
        $prCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `purchase_returns` WHERE `vendor_id` = :id AND `company_id` = :comp_id AND `status` != 'cancelled'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($prCount > 0) {
            $reasons[] = "{$prCount} Purchase Return(s)";
        }

        // 4. Outstanding Payable
        $balance = (float)$db->fetchValue(
            "SELECT COALESCE(SUM(balance_amount), 0) FROM `purchases` WHERE `vendor_id` = :id AND `company_id` = :comp_id AND `status` = 'active'",
            ['id' => $id, 'comp_id' => $companyId]
        );
        if ($balance > 0) {
            $reasons[] = "Outstanding Payable of ₹ " . number_format($balance, 2);
        }

        // 5. Vendor Ledger Entries
        $vendAccountId = $db->fetchValue(
            "SELECT id FROM `accounts` WHERE `company_id` = :comp_id AND `account_name` = :name LIMIT 1",
            ['comp_id' => $companyId, 'name' => $vendor['name']]
        );
        if ($vendAccountId) {
            $ledgerCount = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `ledger_entries` WHERE `account_id` = :acc_id AND `company_id` = :comp_id",
                ['acc_id' => $vendAccountId, 'comp_id' => $companyId]
            );
            if ($ledgerCount > 0) {
                $reasons[] = "{$ledgerCount} Accounting Ledger Entry(ies)";
            }
        }

        if (!empty($reasons)) {
            $this->flash(
                'danger',
                "Cannot delete Vendor [{$vendor['name']}]. Active transactions exist: " . implode(', ', $reasons) . ". To preserve audit history, vendors with transactions cannot be deleted."
            );
            $this->redirect('/vendors');
            return;
        }

        $this->vendorModel->delete($id);
        AuditLog::log('Vendor Deleted', 'Vendors', $id);
        $this->flash('success', "Vendor [{$vendor['name']}] deleted successfully.");
        $this->redirect('/vendors');
    }

    public function ledger(int $id): void
    {
        $companyId = Session::getCompanyId() ?: (int)$this->request->input('company_id');
        $db = Database::getInstance();
        if (!$companyId || !$db->fetchOne("SELECT id FROM `companies` WHERE id = :id LIMIT 1", ['id' => $companyId])) {
            $userId = Session::getUserId();
            $comp = $db->fetchOne(
                "SELECT c.* FROM `companies` c JOIN `company_users` cu ON c.id = cu.company_id WHERE cu.user_id = :uid AND cu.status = 'active' ORDER BY c.id ASC LIMIT 1",
                ['uid' => $userId]
            ) ?: $db->fetchOne("SELECT * FROM `companies` ORDER BY id ASC LIMIT 1");

            if ($comp) {
                $fy = $db->fetchOne("SELECT * FROM `financial_years` WHERE `company_id` = :cid AND `is_current` = 1 LIMIT 1", ['cid' => $comp['id']]);
                Session::setTenant($comp, $fy, 1);
                $companyId = (int)$comp['id'];
            } else {
                $this->jsonError('No active company found. Please create or select a company first.');
                return;
            }
        }
        $vendor = $this->vendorModel->find($id);
        if (!$vendor) {
            $this->flash('danger', 'Vendor not found.');
            $this->redirect('/vendors');
        }

        $db = Database::getInstance();
        $accountName = "Vendor - " . $vendor['name'];
        $acc = $db->fetchOne("SELECT id FROM `accounts` WHERE `company_id` = :comp_id AND `account_name` = :name", [
            'comp_id' => $companyId,
            'name' => $accountName
        ]);

        $ledgerEntries = [];
        if ($acc) {
            $ledgerEntries = $db->fetchAll(
                "SELECT * FROM `ledger_entries` 
                 WHERE `company_id` = :comp_id AND `account_id` = :acc_id AND `is_cancelled` = 0 
                 ORDER BY `voucher_date` ASC, `id` ASC",
                ['comp_id' => $companyId, 'acc_id' => $acc['id']]
            );
        }

        $this->view('masters.vendors.ledger', [
            'pageTitle' => 'Statement for ' . $vendor['name'],
            'vendor' => $vendor,
            'ledgerEntries' => $ledgerEntries
        ]);
    }
}
