<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Company;
use App\Models\InvoiceSetting;
use App\Models\User;
use App\Models\Item;
use App\Models\Unit;
use App\Models\ItemGroup;
use App\Models\AuditLog;
use App\Services\StockEngine;

class SettingsController extends Controller
{
    private Company $companyModel;
    private InvoiceSetting $invoiceSettingModel;
    private User $userModel;

    public function __construct()
    {
        parent::__construct();
        $this->companyModel = new Company();
        $this->invoiceSettingModel = new InvoiceSetting();
        $this->userModel = new User();
    }

    public function index(): void
    {
        $this->company();
    }

    public function company(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->companyModel->find($companyId);

        $this->view('settings.company', [
            'pageTitle' => 'Company Profile & Settings',
            'company' => $company,
            'states' => INDIAN_STATES
        ]);
    }

    public function updateCompany(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();

        $companyName = trim($this->request->input('company_name', ''));
        $businessName = trim($this->request->input('business_name', ''));
        $rawGst = $this->request->input('gst_enabled');
        $gstEnabled = ($rawGst === '1' || $rawGst === 1 || $rawGst === 'on' || $rawGst === true) ? 1 : 0;
        $gstin = $gstEnabled ? strtoupper(trim($this->request->input('gstin', ''))) : '';
        $pan = strtoupper(trim($this->request->input('pan', '')));
        $state = $this->request->input('state', 'Maharashtra');
        $addressLine1 = trim($this->request->input('address_line1', ''));
        $addressLine2 = trim($this->request->input('address_line2', ''));
        $city = trim($this->request->input('city', ''));
        $pinCode = trim($this->request->input('pin_code', ''));
        $mobile = trim($this->request->input('mobile', ''));
        $email = trim($this->request->input('email', ''));
        $bankName = trim($this->request->input('bank_name', ''));
        $bankAccountNo = trim($this->request->input('bank_account_no', ''));
        $bankIfsc = strtoupper(trim($this->request->input('bank_ifsc', '')));
        $bankBranch = trim($this->request->input('bank_branch', ''));
        $upiId = trim($this->request->input('upi_id', ''));

        if (empty($companyName)) {
            $this->flash('danger', 'Company Name is required.');
            $this->redirect('/settings/company');
            return;
        }

        $existingCompany = $this->companyModel->find($companyId);
        $logoUrl = $existingCompany['logo_url'] ?? null;

        // Handle Logo Removal
        $removeLogo = $this->request->input('remove_logo');
        if ($removeLogo === '1' || $removeLogo === 1 || $removeLogo === 'true') {
            if (!empty($logoUrl)) {
                $oldFile = dirname(__DIR__, 2) . '/public' . '/' . ltrim($logoUrl, '/');
                if (file_exists($oldFile) && is_file($oldFile)) {
                    @unlink($oldFile);
                }
            }
            $logoUrl = null;
        }

        // Handle New Logo Upload
        if (isset($_FILES['logo']) && is_array($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK && $_FILES['logo']['size'] > 0) {
            $uploadedLogo = $this->processLogoUpload($_FILES['logo'], $companyId, $logoUrl);
            if ($uploadedLogo['success']) {
                $logoUrl = $uploadedLogo['path'];
            } else {
                $this->flash('danger', $uploadedLogo['error']);
                $this->redirect('/settings/company');
                return;
            }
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

        $this->companyModel->update($companyId, [
            'company_name' => $companyName,
            'business_name' => $businessName ?: null,
            'logo_url' => $logoUrl,
            'gst_enabled' => $gstEnabled,
            'gstin' => $gstin ?: null,
            'pan' => $pan ?: null,
            'state' => $state,
            'state_code' => $stateCode,
            'address_line1' => $addressLine1 ?: null,
            'address_line2' => $addressLine2 ?: null,
            'city' => $city ?: null,
            'pin_code' => $pinCode ?: null,
            'mobile' => $mobile,
            'email' => $email ?: null,
            'bank_name' => $bankName ?: null,
            'bank_account_no' => $bankAccountNo ?: null,
            'bank_ifsc' => $bankIfsc ?: null,
            'bank_branch' => $bankBranch ?: null,
            'upi_id' => $upiId ?: null
        ]);

        // Refresh tenant context in session
        Session::set('company_name', $companyName);
        Session::set('company_logo', $logoUrl);
        Session::set('company_state', $state);
        Session::set('company_state_code', $stateCode);
        Session::set('gst_enabled', (bool)$gstEnabled);

        AuditLog::log('Company Profile Updated', 'Settings', $companyId);
        $this->flash('success', 'Company profile, logo, and configurations saved successfully.');
        $this->redirect('/settings/company');
    }

    /**
     * Process and validate uploaded company logo
     */
    private function processLogoUpload(array $file, int $companyId, ?string $oldLogoUrl): array
    {
        $allowedExts = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
        $allowedMimes = ['image/png', 'image/jpeg', 'image/pjpeg', 'image/webp', 'image/svg+xml'];

        $origName = $file['name'] ?? '';
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $fileSize = (int)($file['size'] ?? 0);
        $maxSize = 3 * 1024 * 1024; // 3 MB

        if (!in_array($ext, $allowedExts, true)) {
            return ['success' => false, 'error' => 'Invalid file extension. Allowed formats: PNG, JPG, JPEG, WEBP, SVG.'];
        }

        if ($fileSize > $maxSize) {
            return ['success' => false, 'error' => 'Logo image size must not exceed 3MB.'];
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if ($mimeType && !in_array($mimeType, $allowedMimes, true)) {
                if ($ext === 'svg' && (str_contains($mimeType, 'xml') || str_contains($mimeType, 'svg'))) {
                    // Valid SVG
                } else {
                    return ['success' => false, 'error' => 'Invalid image content type: ' . $mimeType];
                }
            }
        }

        $publicDir = dirname(__DIR__, 2) . '/public';
        $uploadDir = $publicDir . '/uploads/logos';

        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        // Delete old logo file if it exists
        if (!empty($oldLogoUrl)) {
            $oldPath = $publicDir . '/' . ltrim($oldLogoUrl, '/');
            if (file_exists($oldPath) && is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $newFileName = 'logo_' . $companyId . '_' . time() . '.' . $ext;
        $targetPath = $uploadDir . '/' . $newFileName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            return ['success' => false, 'error' => 'Failed to save uploaded logo to server directory. Please check file permissions.'];
        }

        return [
            'success' => true,
            'path' => '/uploads/logos/' . $newFileName
        ];
    }

    public function invoice(): void
    {
        $companyId = Session::getCompanyId();
        $settings = $this->invoiceSettingModel->getSettingsForCompany($companyId);

        $this->view('settings.invoice', [
            'pageTitle' => 'Invoice Customization & Print Settings',
            'settings' => $settings
        ]);
    }

    public function updateInvoice(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();

        $defaultFormat = $this->request->input('default_format', 'a4');
        $primaryColor = $this->request->input('primary_color', '#1e3a8a');
        $terms = trim($this->request->input('terms_conditions', ''));
        $declaration = trim($this->request->input('declaration', ''));
        $signatureLabel = trim($this->request->input('signature_label', 'Authorized Signatory'));
        $thermalFooter = trim($this->request->input('thermal_footer_note', ''));
        $showBank = (int)$this->request->input('show_bank_details', 0);
        $showUpi = (int)$this->request->input('show_upi_qr', 0);

        $db = Database::getInstance();
        $exists = $db->fetchOne("SELECT id FROM `invoice_settings` WHERE `company_id` = :comp_id", ['comp_id' => $companyId]);

        if ($exists) {
            $this->invoiceSettingModel->update($exists['id'], [
                'default_format' => $defaultFormat,
                'primary_color' => $primaryColor,
                'terms_conditions' => $terms,
                'declaration' => $declaration,
                'signature_label' => $signatureLabel,
                'thermal_footer_note' => $thermalFooter,
                'show_bank_details' => $showBank,
                'show_upi_qr' => $showUpi
            ]);
        } else {
            $this->invoiceSettingModel->create([
                'company_id' => $companyId,
                'default_format' => $defaultFormat,
                'primary_color' => $primaryColor,
                'terms_conditions' => $terms,
                'declaration' => $declaration,
                'signature_label' => $signatureLabel,
                'thermal_footer_note' => $thermalFooter,
                'show_bank_details' => $showBank,
                'show_upi_qr' => $showUpi
            ]);
        }

        AuditLog::log('Invoice Settings Updated', 'Settings', $companyId);
        $this->flash('success', 'Invoice layout and printing settings updated.');
        $this->redirect('/settings/invoice');
    }

    public function users(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $companyUsers = $db->fetchAll(
            "SELECT u.id, u.name, u.email, u.mobile, u.status, r.name as role_name, u.created_at 
             FROM `company_users` cu 
             JOIN `users` u ON cu.user_id = u.id 
             JOIN `roles` r ON cu.role_id = r.id 
             WHERE cu.company_id = :comp_id",
            ['comp_id' => $companyId]
        );

        $roles = $db->fetchAll("SELECT * FROM `roles` WHERE `is_system` = 1 ORDER BY `id` ASC");

        $this->view('settings.users', [
            'pageTitle' => 'Team & Staff Users',
            'users' => $companyUsers,
            'roles' => $roles
        ]);
    }

    /**
     * Display Opening Stock Entry Interface (Designed same as Purchase)
     */
    public function openingStock(): void
    {
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $db = Database::getInstance();

        $itemModel = new Item();
        $items = $itemModel->getItemsWithDetails();

        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);

        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        // Generate next entry number
        $count = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `opening_stock_entries` WHERE `company_id` = :comp_id",
            ['comp_id' => $companyId]
        );
        $nextEntryNumber = sprintf("OPN-%s-%04d", date('Y'), $count + 1);

        // Fetch recent opening stock entries for history ledger
        $recentEntries = $db->fetchAll(
            "SELECT ose.*, u.full_name as user_name 
             FROM `opening_stock_entries` ose 
             LEFT JOIN `users` u ON ose.created_by = u.id 
             WHERE ose.company_id = :comp_id 
             ORDER BY ose.id DESC LIMIT 20",
            ['comp_id' => $companyId]
        );

        $this->view('settings.opening_stock', [
            'pageTitle' => 'Opening Stock & Inventory Adjustment',
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextEntryNumber' => $nextEntryNumber,
            'recentEntries' => $recentEntries
        ]);
    }

    /**
     * Save Opening Stock Entry & Update Quantities (existing stock + opening stock value)
     */
    public function saveOpeningStock(): void
    {
        $this->validateCsrf();
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();

        $entryDate = trim($this->request->input('entry_date', date('Y-m-d')));
        if (empty($entryDate)) {
            $entryDate = date('Y-m-d');
        }
        $notes = trim($this->request->input('notes', ''));
        $rawItems = $this->request->input('items', []);

        // Filter valid items with positive quantity
        $validItems = [];
        $totalQty = 0.000;
        $totalValue = 0.00;

        if (is_array($rawItems)) {
            foreach ($rawItems as $row) {
                $itemId = isset($row['item_id']) ? (int)$row['item_id'] : 0;
                $qty = isset($row['quantity']) ? (float)$row['quantity'] : 0.0;
                $rate = isset($row['rate']) ? (float)$row['rate'] : 0.0;

                if ($itemId > 0 && $qty > 0) {
                    $lineTotal = round($qty * $rate, 2);
                    $totalQty += $qty;
                    $totalValue += $lineTotal;

                    $validItems[] = [
                        'item_id' => $itemId,
                        'quantity' => $qty,
                        'rate' => $rate,
                        'total_value' => $lineTotal
                    ];
                }
            }
        }

        if (empty($validItems)) {
            $this->flash('danger', 'Please enter at least one item with a valid opening stock quantity.');
            $this->redirect('/settings/opening-stock');
        }

        $db = Database::getInstance();
        $createdEntryNumber = '';

        $db->transaction(function(Database $db) use (
            $companyId, $fyId, $userId, $entryDate, $notes, $validItems, $totalQty, $totalValue, &$createdEntryNumber
        ) {
            // Generate official entry number
            $count = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `opening_stock_entries` WHERE `company_id` = :comp_id",
                ['comp_id' => $companyId]
            );
            $createdEntryNumber = sprintf("OPN-%s-%04d", date('Y', strtotime($entryDate)), $count + 1);

            // 1. Insert master record
            $db->execute(
                "INSERT INTO `opening_stock_entries` 
                 (`company_id`, `financial_year_id`, `entry_number`, `entry_date`, `total_items`, `total_qty`, `total_value`, `notes`, `created_by`) 
                 VALUES 
                 (:comp_id, :fy_id, :entry_no, :entry_date, :tot_items, :tot_qty, :tot_val, :notes, :user_id)",
                [
                    'comp_id' => $companyId,
                    'fy_id' => $fyId,
                    'entry_no' => $createdEntryNumber,
                    'entry_date' => $entryDate,
                    'tot_items' => count($validItems),
                    'tot_qty' => $totalQty,
                    'tot_val' => $totalValue,
                    'notes' => $notes,
                    'user_id' => $userId
                ]
            );
            $entryId = (int)$db->lastInsertId();

            // 2. Insert item lines and record stock movements
            foreach ($validItems as $row) {
                $itemId = $row['item_id'];
                $qty = $row['quantity'];
                $rate = $row['rate'];
                $lineTotal = $row['total_value'];

                // Get current stock before this transaction
                $currentStock = StockEngine::getItemStock($companyId, $itemId);
                $newStock = $currentStock + $qty;

                // Line record
                $db->execute(
                    "INSERT INTO `opening_stock_entry_items` 
                     (`opening_stock_entry_id`, `company_id`, `item_id`, `previous_stock`, `quantity`, `new_stock`, `rate`, `total_value`) 
                     VALUES 
                     (:entry_id, :comp_id, :item_id, :prev_stock, :qty, :new_stock, :rate, :total_val)",
                    [
                        'entry_id' => $entryId,
                        'comp_id' => $companyId,
                        'item_id' => $itemId,
                        'prev_stock' => $currentStock,
                        'qty' => $qty,
                        'new_stock' => $newStock,
                        'rate' => $rate,
                        'total_val' => $lineTotal
                    ]
                );

                // Record Stock Movement ledger entry
                StockEngine::recordMovement(
                    $companyId,
                    $fyId,
                    $itemId,
                    'opening',
                    $entryId,
                    null,
                    $entryDate,
                    $qty,
                    0,
                    $rate,
                    $lineTotal,
                    'Opening Stock Entry #' . $createdEntryNumber . ($notes ? ' — ' . $notes : '')
                );

                // Update items master catalog
                if ($rate > 0) {
                    $db->execute(
                        "UPDATE `items` 
                         SET `opening_stock` = `opening_stock` + :qty, 
                             `opening_stock_value` = `opening_stock_value` + :val,
                             `purchase_rate` = CASE WHEN (`purchase_rate` IS NULL OR `purchase_rate` <= 0) THEN :rate ELSE `purchase_rate` END
                         WHERE `id` = :id AND `company_id` = :comp_id",
                        [
                            'qty' => $qty,
                            'val' => $lineTotal,
                            'rate' => $rate,
                            'id' => $itemId,
                            'comp_id' => $companyId
                        ]
                    );
                } else {
                    $db->execute(
                        "UPDATE `items` 
                         SET `opening_stock` = `opening_stock` + :qty, 
                             `opening_stock_value` = `opening_stock_value` + :val
                         WHERE `id` = :id AND `company_id` = :comp_id",
                        [
                            'qty' => $qty,
                            'val' => $lineTotal,
                            'id' => $itemId,
                            'comp_id' => $companyId
                        ]
                    );
                }
            }

            AuditLog::log('Opening Stock Updated: ' . $createdEntryNumber, 'Inventory', $entryId);
        });

        $this->flash('success', "Opening Stock [{$createdEntryNumber}] recorded successfully! Updated quantities for " . count($validItems) . " items.");
        $this->redirect('/settings/opening-stock');
    }

    /**
     * Self-healing helper ensuring tables exist
     */
    private function ensureOpeningStockTables(): void
    {
        $db = Database::getInstance();
        $db->execute("CREATE TABLE IF NOT EXISTS `opening_stock_entries` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `company_id` INT UNSIGNED NOT NULL,
            `financial_year_id` INT UNSIGNED NOT NULL,
            `entry_number` VARCHAR(50) NOT NULL,
            `entry_date` DATE NOT NULL,
            `total_items` INT UNSIGNED NOT NULL DEFAULT 0,
            `total_qty` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
            `total_value` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
            `notes` TEXT NULL,
            `created_by` INT UNSIGNED NOT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ose_comp_fy` (`company_id`, `financial_year_id`),
            INDEX `idx_ose_date` (`entry_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        $db->execute("CREATE TABLE IF NOT EXISTS `opening_stock_entry_items` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `opening_stock_entry_id` INT UNSIGNED NOT NULL,
            `company_id` INT UNSIGNED NOT NULL,
            `item_id` INT UNSIGNED NOT NULL,
            `previous_stock` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
            `quantity` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
            `new_stock` DECIMAL(15, 3) NOT NULL DEFAULT 0.000,
            `rate` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
            `total_value` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
            INDEX `idx_osei_entry` (`opening_stock_entry_id`),
            INDEX `idx_osei_item` (`item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    }
}
