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
use App\Models\OpeningStockEntry;
use App\Services\GlobalSettingsService;
use App\Services\BarcodeService;
use App\Services\NumberingEngine;
use App\Services\StockEngine;
use App\Services\WhatsAppTemplateEngine;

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

    /**
     * Centralized Global Settings page (/settings/global)
     */
    public function globalSettings(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        GlobalSettingsService::ensureNumberingSeriesSchema();
        BarcodeService::ensureSchemaAndPermissions();
        \App\Services\DeliveryStatusService::ensureSchemaAndPermissions();
        \App\Services\BillAdjustmentService::ensureSchemaAndPermissions();

        $settings = GlobalSettingsService::getAll($companyId, true);
        $voucherTypes = GlobalSettingsService::getSupportedVoucherTypes();
        $voucherPrefixConfig = GlobalSettingsService::getVoucherPrefixConfig($companyId, true);
        $voucherNextSequences = [];
        foreach (array_keys($voucherTypes) as $vType) {
            $voucherNextSequences[$vType] = ($companyId > 0 && $fyId > 0)
                ? NumberingEngine::previewNextSequence($companyId, $fyId, $vType)
                : 1;
        }

        $barcodeConfig = BarcodeService::getConfig($companyId);
        $barcodePreview = BarcodeService::previewNextBarcode($companyId);
        $barcodePrinterConfig = BarcodeService::getActivePrinterConfig($companyId);
        $barcodeTemplates = BarcodeService::getTemplates($companyId);
        $barcodeEntitlement = \App\Services\BarcodeLicenseService::getEntitlement($companyId, true);
        $barcodeRequestData = null;
        if (!empty($barcodeEntitlement['is_offline']) && $companyId > 0) {
            try {
                $barcodeRequestData = \App\Services\BarcodeLicenseService::buildCompanyRequestKey($companyId);
            } catch (\Throwable $e) {
                $barcodeRequestData = null;
            }
        }
        // Reflect live entitlement state in toggle rendering
        if (empty($barcodeEntitlement['entitled'])) {
            $settings[GlobalSettingsService::KEY_ENABLE_BARCODE] = false;
        }

        $this->view('settings.global', [
            'pageTitle' => 'Global Settings',
            'globalSettings' => $settings,
            'settingsSchema' => GlobalSettingsService::getSchema(),
            'voucherTypes' => $voucherTypes,
            'voucherPrefixConfig' => $voucherPrefixConfig,
            'voucherNextSequences' => $voucherNextSequences,
            'salePriceDisplayMode' => GlobalSettingsService::getSetSalePriceDisplayMode($companyId),
            'barcodeConfig' => $barcodeConfig,
            'barcodePreview' => $barcodePreview,
            'barcodePrinterConfig' => $barcodePrinterConfig,
            'barcodeTemplates' => $barcodeTemplates,
            'barcodeLabelPresets' => BarcodeService::LABEL_PRESETS,
            'barcodeEntitlement' => $barcodeEntitlement,
            'barcodeRequestData' => $barcodeRequestData,
            'itemPictureStorageConfig' => \App\Services\BarcodePictureService::getStorageConfig($companyId),
        ]);
    }

    /**
     * Save Item Picture Against Barcode storage configuration from Global Settings modal (AJAX / POST)
     */
    public function saveItemPictureStorageConfig(): void
    {
        $token = $this->request->input('_token');
        if (!\App\Core\Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $rawEnabled = $this->request->input('enabled', null);
        $enableToggle = null;
        if ($rawEnabled !== null && $rawEnabled !== '') {
            $enableToggle = ($rawEnabled === '1' || $rawEnabled === 1 || $rawEnabled === true || $rawEnabled === 'true' || $rawEnabled === 'on');
        }

        try {
            \App\Services\BarcodePictureService::ensureSchema();
            $saved = \App\Services\BarcodePictureService::saveStorageConfig($companyId, [
                'cloud_storage_mode'  => $this->request->input('cloud_storage_mode', \App\Services\BarcodePictureService::DRIVER_BROWSER_OPFS),
                'cloud_folder_label'  => $this->request->input('cloud_folder_label', ''),
                'offline_storage_dir' => $this->request->input('offline_storage_dir', ''),
                'max_file_size_mb'    => $this->request->input('max_file_size_mb', 8),
                'jpeg_quality'        => $this->request->input('jpeg_quality', 85),
            ], $enableToggle);

            AuditLog::log('Item Picture Storage Configured', 'Settings', $companyId, [
                'enabled' => $enableToggle === null ? (GlobalSettingsService::isItemPictureAgainstBarcodeEnabled($companyId) ? 1 : 0) : ($enableToggle ? 1 : 0),
                'cloud_storage_mode' => $saved['cloud_storage_mode'],
                'offline_storage_dir' => $saved['offline_storage_dir'],
            ]);

            $this->jsonSuccess('Item Picture storage configuration saved successfully.', [
                'enabled' => GlobalSettingsService::isItemPictureAgainstBarcodeEnabled($companyId),
                'config' => $saved,
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('saveItemPictureStorageConfig failed: ' . $e->getMessage());
            $this->jsonError('Failed to save storage configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Save Set Sale Price in Purchase display mode ('popup' | 'grid') from Global Settings modal (AJAX / POST)
     */
    public function saveSalePriceConfig(): void
    {
        $token = $this->request->input('_token');
        if (!\App\Core\Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $enabled = $this->request->input('enabled', '1');
        $isEnabled = ($enabled === '1' || $enabled === 1 || $enabled === true || $enabled === 'true' || $enabled === 'on');
        $displayMode = strtolower(trim((string)$this->request->input('display_mode', GlobalSettingsService::SALE_PRICE_MODE_POPUP)));

        try {
            $saved = GlobalSettingsService::saveSetSalePriceConfig($companyId, $isEnabled, $displayMode);
            AuditLog::log('Set Sale Price in Purchase Configured', 'Settings', $companyId, [
                'enabled' => $saved['enabled'] ? 1 : 0,
                'display_mode' => $saved['mode'],
            ]);

            $modeLabel = $saved['mode'] === GlobalSettingsService::SALE_PRICE_MODE_GRID ? 'Item Grid' : 'Popup';
            $this->jsonSuccess("Set Sale Price in Purchase configured to show in {$modeLabel}.", $saved);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('saveSalePriceConfig failed: ' . $e->getMessage());
            $this->jsonError('Failed to save Set Sale Price configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Save Voucher Number Prefix configuration from the Global Settings modal (AJAX / POST)
     */
    public function saveVoucherPrefixConfig(): void
    {
        $token = $this->request->input('_token');
        if (!\App\Core\Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $enabled = $this->request->input('enabled', '1');
        $isEnabled = ($enabled === '1' || $enabled === 1 || $enabled === true || $enabled === 'true' || $enabled === 'on');
        $rawVouchers = $this->request->input('vouchers', []);
        if (!is_array($rawVouchers)) {
            $rawVouchers = [];
        }

        try {
            GlobalSettingsService::ensureNumberingSeriesSchema();
            $saved = GlobalSettingsService::saveVoucherPrefixConfig($companyId, $isEnabled, $rawVouchers);
            AuditLog::log('Voucher Number Prefix Configured', 'Settings', $companyId, [
                'enabled' => $saved['enabled'] ? 1 : 0,
                'vouchers' => $saved['config'],
            ]);

            $this->jsonSuccess('Voucher Number Prefix configuration saved successfully.', $saved);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('saveVoucherPrefixConfig failed: ' . $e->getMessage());
            $this->jsonError('Failed to save Voucher Number Configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Persist Global Settings strictly scoped to active company
     */
    public function updateGlobalSettings(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->flash('danger', 'No active company selected.');
            $this->redirect('/settings/global');
            return;
        }

        $existing = GlobalSettingsService::getAll($companyId, true);
        $payload = [];
        foreach (GlobalSettingsService::DEFAULTS as $key => $defaultVal) {
            if (is_bool($defaultVal)) {
                $payload[$key] = $this->request->input($key) ? true : false;
            } elseif ($key === GlobalSettingsService::KEY_SET_SALE_PRICE_DISPLAY_MODE) {
                $rawMode = strtolower(trim((string)$this->request->input($key, '')));
                $payload[$key] = in_array($rawMode, [GlobalSettingsService::SALE_PRICE_MODE_POPUP, GlobalSettingsService::SALE_PRICE_MODE_GRID], true)
                    ? $rawMode
                    : (string)($existing[$key] ?? $defaultVal);
            } else {
                $payload[$key] = $this->request->input($key, $existing[$key] ?? $defaultVal);
            }
        }

        $barcodeBlockedMsg = null;
        if (!empty($payload[GlobalSettingsService::KEY_ENABLE_BARCODE])) {
            $bcEnt = \App\Services\BarcodeLicenseService::getEntitlement($companyId, true);
            if (empty($bcEnt['entitled'])) {
                $payload[GlobalSettingsService::KEY_ENABLE_BARCODE] = false;
                $barcodeBlockedMsg = (string)($bcEnt['reason'] ?: 'Barcode feature requires an active license or Premium Enterprise plan.');
            }
        }

        try {
            $saved = GlobalSettingsService::saveSettings($companyId, $payload);

            $auditData = [];
            foreach ($saved as $k => $v) {
                $auditData[$k] = is_bool($v) ? ($v ? 1 : 0) : $v;
            }
            AuditLog::log('Global Settings Updated', 'Settings', $companyId, $auditData);

            if ($barcodeBlockedMsg !== null) {
                $this->flash('warning', 'Global Settings saved, but Enable Barcode was kept OFF: ' . $barcodeBlockedMsg);
            } else {
                $this->flash('success', 'Global Settings saved successfully.');
            }
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to save Global Settings: ' . $e->getMessage());
        }

        $this->redirect('/settings/global');
    }

    public function company(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $company = $this->companyModel->find($companyId);

        \App\Services\GstCompositionService::ensureSchema();
        $gstCompConfig = \App\Services\GstCompositionService::getCompanyConfig($companyId, true);
        $gstCompRules = \App\Services\GstCompositionService::getAllActiveRules();
        $gstCompEval = !empty($gstCompConfig['is_composition'])
            ? \App\Services\GstCompositionService::evaluateEligibility($companyId, $gstCompConfig, $fyId)
            : null;
        $db = Database::getInstance();
        $financialYears = $db->fetchAll(
            "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `start_date` DESC",
            ['cid' => $companyId]
        );
        $transitions = \App\Services\GstCompositionService::getReportData($companyId, $fyId, 'transitions')['rows'] ?? [];

        $this->view('settings.company', [
            'pageTitle' => 'Company Profile & Settings',
            'company' => $company,
            'states' => INDIAN_STATES,
            'gstCompConfig' => $gstCompConfig,
            'gstCompRules' => $gstCompRules,
            'gstCompEval' => $gstCompEval,
            'financialYears' => $financialYears,
            'gstTransitions' => $transitions,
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

        // Persist GST Registration Type (Regular vs Composition) & Composition Scheme Configuration
        try {
            $regType = $gstEnabled ? strtolower(trim((string)$this->request->input('gst_registration_type', 'regular'))) : 'regular';
            $savedComp = \App\Services\GstCompositionService::saveCompanyConfig((int)$companyId, (int)(Session::getUserId() ?? 0), [
                'registration_type' => $regType,
                'composition_category' => $this->request->input('composition_category', ''),
                'custom_rate_override' => $this->request->input('custom_rate_override', ''),
                'allow_mixed_services' => !empty($this->request->input('allow_mixed_services')),
                'effective_date' => $this->request->input('composition_effective_date', ''),
                'scheme_start_date' => $this->request->input('scheme_start_date', ''),
                'scheme_exit_date' => $this->request->input('scheme_exit_date', ''),
                'financial_year_id' => $this->request->input('composition_fy_id', Session::getFinancialYearId()),
                'prev_fy_pan_turnover' => $this->request->input('prev_fy_pan_turnover', 0),
                'prev_fy_state_turnover' => $this->request->input('prev_fy_state_turnover', 0),
                'curr_fy_other_gstin_turnover' => $this->request->input('curr_fy_other_gstin_turnover', 0),
                'pan_turnover_verified' => !empty($this->request->input('pan_turnover_verified')),
                'manufactures_notified_goods' => !empty($this->request->input('manufactures_notified_goods')),
                'notified_goods_notes' => $this->request->input('notified_goods_notes', ''),
                'is_casual_or_nrtp' => !empty($this->request->input('is_casual_or_nrtp')),
                'is_isd_or_tds_tcs' => !empty($this->request->input('is_isd_or_tds_tcs')),
                'supplies_non_taxable_goods' => !empty($this->request->input('supplies_non_taxable_goods')),
                'declaration_text' => $this->request->input('composition_declaration_text', ''),
            ]);
            if ($regType === 'composition' && ($savedComp['eligibility_status'] ?? '') === 'ineligible') {
                $this->flash('warning', 'Company settings saved, but Composition Scheme eligibility checks reported one or more statutory restrictions. Please review the eligibility alerts below.');
            }
        } catch (\Throwable $e) {
            $this->flash('warning', 'Company profile saved, but GST Composition configuration failed: ' . $e->getMessage());
        }

        AuditLog::log('Company Profile Updated', 'Settings', $companyId);
        $this->flash('success', 'Company profile, logo, and configurations saved successfully.');
        $this->redirect('/settings/company');
    }

    /**
     * POST /settings/company/gst-transition — Controlled Regular <-> Composition Scheme Switch
     */
    public function recordGstTransition(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        $userId = (int)(Session::getUserId() ?? 0);

        if ($companyId <= 0) {
            $this->flash('danger', 'No active company selected.');
            $this->redirect('/settings/company');
            return;
        }

        try {
            $res = \App\Services\GstCompositionService::recordSchemeTransition($companyId, $fyId, $userId, [
                'new_type' => $this->request->input('new_type', ''),
                'new_category' => $this->request->input('new_category', ''),
                'effective_date' => $this->request->input('effective_date', ''),
                'compliance_form' => $this->request->input('compliance_form', ''),
                'portal_reference' => $this->request->input('portal_reference', ''),
                'opening_stock_value' => $this->request->input('opening_stock_value', 0),
                'itc_reversal_amount' => $this->request->input('itc_reversal_amount', 0),
                'post_itc_reversal_voucher' => !empty($this->request->input('post_itc_reversal_voucher')),
                'remarks' => $this->request->input('remarks', ''),
            ]);
            $label = $res['new_type'] === 'composition' ? 'Composition GST' : 'Regular GST';
            $this->flash('success', "GST Scheme transition to {$label} recorded effective " . formatDate($res['effective_date']) . ". Historical invoices remain completely unchanged.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Scheme transition failed: ' . $e->getMessage());
        }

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
        $company = $this->companyModel->find($companyId);
        $settings = $this->invoiceSettingModel->getSettingsForCompany($companyId);

        $this->view('settings.invoice', [
            'pageTitle' => 'Invoice Customization & Print Settings',
            'company' => $company,
            'settings' => $settings,
            'variableCategories' => WhatsAppTemplateEngine::getVariableCategories($company),
            'sampleMap' => WhatsAppTemplateEngine::getSampleMap($company),
            'defaultWhatsappTemplate' => WhatsAppTemplateEngine::getDefaultTemplate()
        ]);
    }

    public function updateInvoice(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $this->invoiceSettingModel->ensureSchema();

        $defaultFormat = $this->request->input('default_format', 'a4');
        $primaryColor = $this->request->input('primary_color', '#1e3a8a');
        $terms = trim($this->request->input('terms_conditions', ''));
        $declaration = trim($this->request->input('declaration', ''));
        $signatureLabel = trim($this->request->input('signature_label', 'Authorized Signatory'));
        $thermalFooter = trim($this->request->input('thermal_footer_note', ''));
        $showBank = (int)$this->request->input('show_bank_details', 0);
        $showUpi = (int)$this->request->input('show_upi_qr', 0);
        $whatsappTemplate = $this->request->input('whatsapp_message_template');

        $payload = [
            'default_format' => $defaultFormat,
            'primary_color' => $primaryColor,
            'terms_conditions' => $terms,
            'declaration' => $declaration,
            'signature_label' => $signatureLabel,
            'thermal_footer_note' => $thermalFooter,
            'show_bank_details' => $showBank,
            'show_upi_qr' => $showUpi
        ];
        if ($whatsappTemplate !== null) {
            $payload['whatsapp_message_template'] = trim((string)$whatsappTemplate) ?: WhatsAppTemplateEngine::getDefaultTemplate();
        }

        $db = Database::getInstance();
        $exists = $db->fetchOne("SELECT id FROM `invoice_settings` WHERE `company_id` = :comp_id", ['comp_id' => $companyId]);

        if ($exists) {
            $this->invoiceSettingModel->update($exists['id'], $payload);
        } else {
            $payload['company_id'] = $companyId;
            $this->invoiceSettingModel->create($payload);
        }

        AuditLog::log('Invoice Settings Updated', 'Settings', $companyId);
        $this->flash('success', 'Invoice layout and printing settings updated.');
        $this->redirect('/settings/invoice');
    }

    public function whatsappTemplate(): void
    {
        $companyId = Session::getCompanyId();
        $company = $this->companyModel->find($companyId);
        $settings = $this->invoiceSettingModel->getSettingsForCompany($companyId);

        $this->view('settings.whatsapp_template', [
            'pageTitle' => 'WhatsApp Invoice Message Template',
            'company' => $company,
            'settings' => $settings,
            'variableCategories' => WhatsAppTemplateEngine::getVariableCategories($company),
            'sampleMap' => WhatsAppTemplateEngine::getSampleMap($company),
            'defaultWhatsappTemplate' => WhatsAppTemplateEngine::getDefaultTemplate()
        ]);
    }

    public function updateWhatsappTemplate(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $this->invoiceSettingModel->ensureSchema();

        $template = trim((string)$this->request->input('whatsapp_message_template', ''));
        if ($template === '') {
            $this->flash('danger', 'WhatsApp message template cannot be empty.');
            $this->redirect('/settings/whatsapp-template');
            return;
        }

        $db = Database::getInstance();
        $exists = $db->fetchOne("SELECT id FROM `invoice_settings` WHERE `company_id` = :comp_id", ['comp_id' => $companyId]);

        if ($exists) {
            $this->invoiceSettingModel->update($exists['id'], [
                'whatsapp_message_template' => $template
            ]);
        } else {
            $defaults = $this->invoiceSettingModel->getSettingsForCompany($companyId);
            $this->invoiceSettingModel->create([
                'company_id' => $companyId,
                'default_format' => $defaults['default_format'] ?? 'a4',
                'primary_color' => $defaults['primary_color'] ?? '#1e3a8a',
                'terms_conditions' => $defaults['terms_conditions'] ?? '',
                'declaration' => $defaults['declaration'] ?? '',
                'signature_label' => $defaults['signature_label'] ?? 'Authorized Signatory',
                'thermal_footer_note' => $defaults['thermal_footer_note'] ?? 'Thank you for your business!',
                'show_bank_details' => (int)($defaults['show_bank_details'] ?? 1),
                'show_upi_qr' => (int)($defaults['show_upi_qr'] ?? 1),
                'whatsapp_message_template' => $template
            ]);
        }

        AuditLog::log('WhatsApp Invoice Template Updated', 'Settings', $companyId);
        $this->flash('success', 'WhatsApp invoice message template saved successfully.');
        $this->redirect('/settings/whatsapp-template');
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
     * Display Opening Stock Entries List (Same workflow as Purchases)
     */
    public function openingStock(): void
    {
        $this->ensureOpeningStockTables();

        $startDate = $this->request->input('start_date');
        $endDate = $this->request->input('end_date');
        $search = $this->request->input('search');

        $entryModel = new OpeningStockEntry();
        $entries = $entryModel->getEntryList([
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate),
            'search' => $search
        ]);

        $summaryStats = $entryModel->getSummaryStats([
            'start_date' => parseDateToDb($startDate),
            'end_date' => parseDateToDb($endDate),
            'search' => $search
        ]);

        $this->view('settings.opening_stock.index', [
            'pageTitle' => 'Opening Stock Entries',
            'entries' => $entries,
            'summaryStats' => $summaryStats,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'search' => $search
        ]);
    }

    /**
     * Display Create Opening Stock Interface (Same design as Purchase Bill)
     */
    public function openingStockCreate(): void
    {
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $db = Database::getInstance();

        $itemModel = new Item();
        $items = $itemModel->getItemsWithDetails();

        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);

        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        // Preview next entry number via shared NumberingEngine
        $fyId = (int)(Session::getFinancialYearId() ?? 0);
        GlobalSettingsService::ensureNumberingSeriesSchema();
        $nextEntryNumber = ($fyId > 0)
            ? NumberingEngine::previewNextNumber((int)$companyId, $fyId, 'opening_stock')
            : '1';

        $enableBarcode = GlobalSettingsService::isBarcodeEnabled((int)$companyId);
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableSetSalePrice = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId);
        $setSalePriceMode = GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId);
        $needsBarcodeSeq = ($enableBarcode || $enableItemPictureAgainstBarcode);
        if ($needsBarcodeSeq) {
            \App\Services\BarcodeService::ensureSchemaAndPermissions();
            \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
        }
        if ($enableItemPictureAgainstBarcode) {
            \App\Services\BarcodePictureService::ensureSchema();
        }
        $bcCfg = $needsBarcodeSeq ? \App\Services\BarcodeService::getConfig((int)$companyId) : \App\Services\BarcodeService::DEFAULT_CONFIG;
        $bcPreview = $needsBarcodeSeq ? \App\Services\BarcodeService::previewNextBarcode((int)$companyId) : ['next_number' => 1000, 'barcode' => '1000'];

        $this->view('settings.opening_stock.form', [
            'pageTitle' => 'New Opening Stock & Inventory Adjustment',
            'isEdit' => false,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'nextEntryNumber' => $nextEntryNumber,
            'enableBarcode' => $enableBarcode,
            'barcodeAllowDuplicate' => !empty($bcCfg['allow_duplicate']),
            'barcodeNextNumber' => (int)($bcPreview['next_number'] ?? $bcCfg['next_number'] ?? 1000),
            'barcodeUsePrefix' => !empty($bcCfg['use_prefix']),
            'barcodePrefix' => (string)($bcCfg['prefix'] ?? ''),
            'enableItemPictureAgainstBarcode' => $enableItemPictureAgainstBarcode,
            'enableSetSalePrice' => $enableSetSalePrice,
            'setSalePriceMode' => $setSalePriceMode,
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

        $entryDate = parseDateToDb($this->request->input('entry_date')) ?: date('Y-m-d');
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
                        'total_value' => $lineTotal,
                        'barcode' => trim((string)($row['barcode'] ?? '')),
                        'unit_barcodes_json' => (string)($row['unit_barcodes_json'] ?? '[]'),
                        'unit_pictures_json' => (string)($row['unit_pictures_json'] ?? '{}'),
                        'sale_price' => $row['sale_price'] ?? null,
                        'sale_markup_percent' => $row['sale_markup_percent'] ?? null,
                        'sale_price_mode' => strtolower(trim((string)($row['sale_price_mode'] ?? 'manual'))),
                        'sale_price_modified' => (string)($row['sale_price_modified'] ?? '0'),
                    ];
                }
            }
        }

        if (empty($validItems)) {
            $this->flash('danger', 'Please enter at least one item with a valid opening stock quantity.');
            $this->redirect('/settings/opening-stock');
        }

        GlobalSettingsService::ensureNumberingSeriesSchema();
        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcode = GlobalSettingsService::isBarcodeEnabled((int)$companyId) || $enableItemPictureAgainstBarcode;
        $allowGridSalePriceSync = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId)
            && GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId) === GlobalSettingsService::SALE_PRICE_MODE_GRID
            && \App\Services\PermissionService::can(null, 'items.edit');
        $barcodeAllowDuplicate = false;
        if ($enableBarcode) {
            \App\Services\BarcodeService::ensureSchemaAndPermissions();
            \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
            $bcCfg = \App\Services\BarcodeService::getConfig((int)$companyId);
            $barcodeAllowDuplicate = !empty($bcCfg['allow_duplicate']);
        }
        if ($enableItemPictureAgainstBarcode) {
            \App\Services\BarcodePictureService::ensureSchema();
        }
        $db = Database::getInstance();
        $createdEntryNumber = '';

        $db->transaction(function(Database $db) use (
            $companyId, $fyId, $userId, $entryDate, $notes, $validItems, $totalQty, $totalValue,
            $enableBarcode, $barcodeAllowDuplicate, $enableItemPictureAgainstBarcode, $allowGridSalePriceSync, &$createdEntryNumber
        ) {
            // Generate official entry number atomically via NumberingEngine
            $createdEntryNumber = NumberingEngine::getNextNumber((int)$companyId, (int)$fyId, 'opening_stock');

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
            $usedEntryBarcodes = [];
            $gridSalePriceUpdates = [];

            // 2. Insert item lines, allocate line-level unique barcodes, and record stock movements
            foreach ($validItems as $row) {
                $itemId = $row['item_id'];
                $qty = $row['quantity'];
                $rate = $row['rate'];
                $lineTotal = $row['total_value'];
                $itemRecord = $db->fetchOne(
                    "SELECT `id`, `name`, `barcode`, `selling_rate`, `mrp` FROM `items` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $itemId, 'cid' => $companyId]
                );

                $rowUnitBarcodes = [];
                $rowPrimaryBarcode = null;
                if ($enableBarcode) {
                    $decodedUnits = json_decode((string)($row['unit_barcodes_json'] ?? '[]'), true);
                    $decodedUnits = is_array($decodedUnits) ? $decodedUnits : [];
                    $rowUnitBarcodes = \App\Services\BarcodeService::allocateLineBarcodes(
                        $db,
                        (int)$companyId,
                        $itemId,
                        (string)($itemRecord['barcode'] ?? ''),
                        $qty,
                        (string)($row['barcode'] ?? ''),
                        $decodedUnits,
                        $barcodeAllowDuplicate,
                        $usedEntryBarcodes,
                        null,
                        null
                    );
                    $rowPrimaryBarcode = $rowUnitBarcodes[0]['barcode'] ?? null;
                } elseif (!empty($row['barcode'])) {
                    $rowPrimaryBarcode = (string)$row['barcode'];
                }

                // Get current stock before this transaction
                $currentStock = StockEngine::getItemStock($companyId, $itemId);
                $newStock = $currentStock + $qty;

                // Line record (with line-level barcode when column exists)
                try {
                    $db->execute(
                        "INSERT INTO `opening_stock_entry_items` 
                         (`opening_stock_entry_id`, `company_id`, `item_id`, `barcode`, `previous_stock`, `quantity`, `new_stock`, `rate`, `total_value`) 
                         VALUES 
                         (:entry_id, :comp_id, :item_id, :barcode, :prev_stock, :qty, :new_stock, :rate, :total_val)",
                        [
                            'entry_id' => $entryId,
                            'comp_id' => $companyId,
                            'item_id' => $itemId,
                            'barcode' => $rowPrimaryBarcode,
                            'prev_stock' => $currentStock,
                            'qty' => $qty,
                            'new_stock' => $newStock,
                            'rate' => $rate,
                            'total_val' => $lineTotal
                        ]
                    );
                } catch (\Throwable $bcColErr) {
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
                }
                $osItemId = (int)$db->lastInsertId();

                $recordedItemBarcodeId = null;
                $rowSellingRate = ($allowGridSalePriceSync && isset($row['sale_price']) && is_numeric($row['sale_price']) && (float)$row['sale_price'] > 0)
                    ? round((float)$row['sale_price'], 2)
                    : (float)($itemRecord['selling_rate'] ?? 0);
                if ($enableBarcode && !empty($rowUnitBarcodes)) {
                    $rowMrp = (float)($itemRecord['mrp'] ?? 0);
                    $recordedUnits = [];
                    foreach ($rowUnitBarcodes as $uRow) {
                        $uQty = isset($uRow['unit_qty']) ? (float)$uRow['unit_qty'] : ($barcodeAllowDuplicate ? 1.0 : (float)$qty);
                        $uBcId = \App\Services\BarcodeService::recordItemBarcode(
                            $db,
                            (int)$companyId,
                            $itemId,
                            (string)$uRow['barcode'],
                            null,
                            null,
                            $rate,
                            $rowSellingRate > 0 ? $rowSellingRate : null,
                            $rowMrp > 0 ? $rowMrp : null,
                            (int)$fyId,
                            $uQty,
                            (int)($uRow['unit_seq'] ?? 1),
                            $entryId,
                            $osItemId
                        );
                        if ($recordedItemBarcodeId === null && $uBcId !== null) {
                            $recordedItemBarcodeId = $uBcId;
                        }
                        $recordedUnits[] = [
                            'unit_seq' => (int)($uRow['unit_seq'] ?? 1),
                            'barcode' => (string)$uRow['barcode'],
                            'item_barcode_id' => $uBcId,
                        ];
                    }
                    if (!$barcodeAllowDuplicate && !empty($rowPrimaryBarcode)) {
                        $db->execute(
                            "UPDATE `items` SET `barcode` = :bc WHERE `id` = :iid AND `company_id` = :cid AND (`barcode` IS NULL OR TRIM(`barcode`) = '')",
                            ['bc' => (string)$rowPrimaryBarcode, 'iid' => $itemId, 'cid' => (int)$companyId]
                        );
                    }
                    if ($enableItemPictureAgainstBarcode) {
                        $decodedPics = json_decode((string)($row['unit_pictures_json'] ?? '{}'), true);
                        $rowUnitPictures = is_array($decodedPics) ? $decodedPics : [];
                        if (!empty($rowUnitPictures)) {
                            \App\Services\BarcodePictureService::persistOpeningStockItemPictures(
                                $db,
                                (int)$companyId,
                                $entryId,
                                $osItemId,
                                $itemId,
                                $recordedUnits,
                                $rowUnitPictures,
                                (int)$userId
                            );
                        }
                    }
                }
                if ($allowGridSalePriceSync && ($row['sale_price_modified'] ?? '0') === '1') {
                    $gridSalePriceUpdates[$itemId] = [
                        'item_id' => $itemId,
                        'quantity' => $qty,
                        'rate' => $rate,
                        'taxable_amount' => $lineTotal,
                        'mode' => $row['sale_price_mode'] ?? 'manual',
                        'markup_percent' => $row['sale_markup_percent'] ?? null,
                        'sale_price' => $row['sale_price'] ?? null,
                    ];
                }

                // Record Stock Movement ledger entry
                StockEngine::recordMovement(
                    $companyId,
                    $fyId,
                    $itemId,
                    'opening',
                    $entryId,
                    $osItemId,
                    $entryDate,
                    $qty,
                    0,
                    $rate,
                    $lineTotal,
                    'Opening Stock Entry #' . $createdEntryNumber . ($notes ? ' — ' . $notes : ''),
                    $recordedItemBarcodeId,
                    $rowPrimaryBarcode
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

            if ($allowGridSalePriceSync && !empty($gridSalePriceUpdates)) {
                Item::applyGridSalePriceUpdates($db, (int)$companyId, (int)$userId, $createdEntryNumber, $gridSalePriceUpdates, 'Opening Stock Grid');
            }

            AuditLog::log('Opening Stock Updated: ' . $createdEntryNumber, 'Inventory', $entryId);
        });

        $this->flash('success', "Opening Stock [{$createdEntryNumber}] recorded successfully! Updated quantities for " . count($validItems) . " items.");
        $this->redirect('/settings/opening-stock');
    }

    /**
     * View Opening Stock Voucher Details
     */
    public function openingStockView(int $id): void
    {
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $entryModel = new OpeningStockEntry();
        $entry = $entryModel->getEntryWithItems($id);

        if (!$entry || (int)$entry['company_id'] !== $companyId) {
            $this->flash('danger', 'Opening stock entry not found.');
            $this->redirect('/settings/opening-stock');
            return;
        }

        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcode = GlobalSettingsService::isBarcodeEnabled((int)$companyId) || $enableItemPictureAgainstBarcode;
        $barcodesByLine = [];
        if ($enableItemPictureAgainstBarcode && !empty($entry['items'])) {
            \App\Services\BarcodePictureService::ensureSchema();
            $unitRows = \App\Services\BarcodePictureService::getUnitBarcodesWithPicturesForOpeningStock((int)$companyId, (int)$id);
            foreach ($unitRows as $ur) {
                if (!empty($ur['picture_id']) && ($ur['storage_driver'] ?? '') === \App\Services\BarcodePictureService::DRIVER_OFFLINE_LOCAL) {
                    $ur['image_url'] = url('/api/barcode-pictures/' . (int)$ur['picture_id'] . '/image');
                }
                $barcodesByLine[(int)$ur['opening_stock_item_id']][] = $ur;
            }
        } elseif ($enableBarcode && !empty($entry['items'])) {
            \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
            $barcodesByLine = \App\Services\BarcodeService::getOpeningStockBarcodesByLine(Database::getInstance(), (int)$companyId, (int)$id);
        }
        foreach ($entry['items'] as &$eIt) {
            $eIt['unit_barcodes'] = $barcodesByLine[(int)$eIt['id']] ?? [];
        }
        unset($eIt);

        $this->view('settings.opening_stock.view', [
            'pageTitle' => 'Opening Stock Voucher: ' . $entry['entry_number'],
            'entry' => $entry,
            'enableItemPictureAgainstBarcode' => $enableItemPictureAgainstBarcode,
        ]);
    }

    /**
     * Display Edit Opening Stock Entry Interface
     */
    public function openingStockEdit(int $id): void
    {
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $entryModel = new OpeningStockEntry();
        $entry = $entryModel->getEntryWithItems($id);

        if (!$entry || (int)$entry['company_id'] !== $companyId) {
            $this->flash('danger', 'Opening stock entry not found.');
            $this->redirect('/settings/opening-stock');
            return;
        }

        $itemModel = new Item();
        $items = $itemModel->getItemsWithDetails();

        $unitModel = new Unit();
        $units = $unitModel->getAvailableUnits($companyId);

        $groupModel = new ItemGroup();
        $groups = $groupModel->all([], 'name ASC');

        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcode = GlobalSettingsService::isBarcodeEnabled((int)$companyId);
        $enableSetSalePrice = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId);
        $setSalePriceMode = GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId);
        $needsBarcodeSeq = ($enableBarcode || $enableItemPictureAgainstBarcode);
        if ($needsBarcodeSeq) {
            \App\Services\BarcodeService::ensureSchemaAndPermissions();
            \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
        }
        if ($enableItemPictureAgainstBarcode && !empty($entry['items'])) {
            \App\Services\BarcodePictureService::ensureSchema();
            $unitRows = \App\Services\BarcodePictureService::getUnitBarcodesWithPicturesForOpeningStock((int)$companyId, (int)$id);
            $byLine = [];
            foreach ($unitRows as $ur) {
                if (!empty($ur['picture_id']) && ($ur['storage_driver'] ?? '') === \App\Services\BarcodePictureService::DRIVER_OFFLINE_LOCAL) {
                    $ur['image_url'] = url('/api/barcode-pictures/' . (int)$ur['picture_id'] . '/image');
                }
                $byLine[(int)$ur['opening_stock_item_id']][] = $ur;
            }
            foreach ($entry['items'] as &$eIt) {
                $lineBcs = $byLine[(int)$eIt['id']] ?? [];
                $eIt['unit_barcodes'] = $lineBcs;
                if (empty($eIt['barcode']) && !empty($lineBcs[0]['barcode'])) {
                    $eIt['barcode'] = (string)$lineBcs[0]['barcode'];
                }
            }
            unset($eIt);
        } elseif ($enableBarcode && !empty($entry['items'])) {
            $byLine = \App\Services\BarcodeService::getOpeningStockBarcodesByLine(Database::getInstance(), (int)$companyId, (int)$id);
            foreach ($entry['items'] as &$eIt) {
                $lineBcs = $byLine[(int)$eIt['id']] ?? [];
                $eIt['unit_barcodes'] = $lineBcs;
                if (empty($eIt['barcode']) && !empty($lineBcs[0]['barcode'])) {
                    $eIt['barcode'] = (string)$lineBcs[0]['barcode'];
                }
            }
            unset($eIt);
        }
        $bcCfg = $needsBarcodeSeq ? \App\Services\BarcodeService::getConfig((int)$companyId) : \App\Services\BarcodeService::DEFAULT_CONFIG;
        $bcPreview = $needsBarcodeSeq ? \App\Services\BarcodeService::previewNextBarcode((int)$companyId) : ['next_number' => 1000, 'barcode' => '1000'];

        $this->view('settings.opening_stock.form', [
            'pageTitle' => 'Edit Opening Stock: ' . $entry['entry_number'],
            'isEdit' => true,
            'entry' => $entry,
            'items' => $items,
            'units' => $units,
            'groups' => $groups,
            'enableBarcode' => $enableBarcode,
            'barcodeAllowDuplicate' => !empty($bcCfg['allow_duplicate']),
            'barcodeNextNumber' => (int)($bcPreview['next_number'] ?? $bcCfg['next_number'] ?? 1000),
            'barcodeUsePrefix' => !empty($bcCfg['use_prefix']),
            'barcodePrefix' => (string)($bcCfg['prefix'] ?? ''),
            'enableItemPictureAgainstBarcode' => $enableItemPictureAgainstBarcode,
            'enableSetSalePrice' => $enableSetSalePrice,
            'setSalePriceMode' => $setSalePriceMode,
        ]);
    }

    /**
     * Update Existing Opening Stock Entry (revert old adjustments and apply new)
     */
    public function openingStockUpdate(int $id): void
    {
        $this->validateCsrf();
        $this->ensureOpeningStockTables();

        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        $userId = Session::getUserId();

        $entryModel = new OpeningStockEntry();
        $entry = $entryModel->getEntryWithItems($id);
        if (!$entry || (int)$entry['company_id'] !== $companyId) {
            $this->flash('danger', 'Opening stock entry not found.');
            $this->redirect('/settings/opening-stock');
            return;
        }

        $entryDate = parseDateToDb($this->request->input('entry_date')) ?: date('Y-m-d');
        $notes = trim($this->request->input('notes', ''));
        $rawItems = $this->request->input('items', []);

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
                        'opening_stock_item_id' => isset($row['opening_stock_item_id']) ? (int)$row['opening_stock_item_id'] : 0,
                        'item_id' => $itemId,
                        'quantity' => $qty,
                        'rate' => $rate,
                        'total_value' => $lineTotal,
                        'barcode' => trim((string)($row['barcode'] ?? '')),
                        'unit_barcodes_json' => (string)($row['unit_barcodes_json'] ?? '[]'),
                        'unit_pictures_json' => (string)($row['unit_pictures_json'] ?? '{}'),
                        'sale_price' => $row['sale_price'] ?? null,
                        'sale_markup_percent' => $row['sale_markup_percent'] ?? null,
                        'sale_price_mode' => strtolower(trim((string)($row['sale_price_mode'] ?? 'manual'))),
                        'sale_price_modified' => (string)($row['sale_price_modified'] ?? '0'),
                    ];
                }
            }
        }

        if (empty($validItems)) {
            $this->flash('danger', 'Please enter at least one item with a valid opening stock quantity.');
            $this->redirect('/settings/opening-stock/edit/' . $id);
            return;
        }

        $enableItemPictureAgainstBarcode = GlobalSettingsService::isItemPictureAgainstBarcodeEnabled((int)$companyId);
        $enableBarcode = GlobalSettingsService::isBarcodeEnabled((int)$companyId) || $enableItemPictureAgainstBarcode;
        $allowGridSalePriceSync = GlobalSettingsService::isSetSalePriceInPurchaseEnabled((int)$companyId)
            && GlobalSettingsService::getSetSalePriceDisplayMode((int)$companyId) === GlobalSettingsService::SALE_PRICE_MODE_GRID
            && \App\Services\PermissionService::can(null, 'items.edit');
        $barcodeAllowDuplicate = false;
        if ($enableBarcode) {
            \App\Services\BarcodeService::ensureSchemaAndPermissions();
            \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
            $bcCfg = \App\Services\BarcodeService::getConfig((int)$companyId);
            $barcodeAllowDuplicate = !empty($bcCfg['allow_duplicate']);
        }
        $db = Database::getInstance();
        $oldPicturesById = [];
        if ($enableItemPictureAgainstBarcode) {
            \App\Services\BarcodePictureService::ensureSchema();
            $oldPicturesById = \App\Services\BarcodePictureService::getExistingPicturesByIdForOpeningStock($db, (int)$companyId, (int)$id);
        }
        $entryNumber = $entry['entry_number'];

        try {
        $db->transaction(function(Database $db) use (
            $companyId, $fyId, $userId, $id, $entry, $entryNumber, $entryDate, $notes, $validItems, $totalQty, $totalValue,
            $enableBarcode, $barcodeAllowDuplicate, $enableItemPictureAgainstBarcode, $allowGridSalePriceSync, $oldPicturesById
        ) {
            // Snapshot existing lines & barcodes BEFORE replacing lines so we preserve
            // existing/referenced barcodes, keep original barcodes on qty increase, and block unsafe reductions.
            $oldLinesById = [];
            $unmatchedOldLineIdsByItem = [];
            foreach ($entry['items'] as $oldIt) {
                $oid = (int)$oldIt['id'];
                $oldLinesById[$oid] = $oldIt;
                $unmatchedOldLineIdsByItem[(int)$oldIt['item_id']][] = $oid;
            }
            $existingBarcodesByLine = $enableBarcode ? \App\Services\BarcodeService::getOpeningStockBarcodesByLine($db, (int)$companyId, (int)$id) : [];
            $existingBarcodesByCode = [];
            $existingBarcodeById = [];
            foreach ($existingBarcodesByLine as $lineId => $bcList) {
                foreach ($bcList as $bcRow) {
                    $existingBarcodeById[(int)$bcRow['id']] = $bcRow;
                    $bcKey = strtolower(trim((string)($bcRow['barcode'] ?? '')));
                    if ($bcKey !== '') {
                        $existingBarcodesByCode[$bcKey] = $bcRow;
                    }
                }
            }
            $claimedOldLineIds = [];
            $usedEntryBarcodes = [];

            // Match each submitted line & allocate barcodes BEFORE deleting old rows
            foreach ($validItems as $vIdx => $row) {
                $itemId = (int)$row['item_id'];
                $qty = (float)$row['quantity'];
                $itemRecord = $db->fetchOne(
                    "SELECT `id`, `name`, `barcode`, `selling_rate`, `mrp` FROM `items` WHERE `id` = :id AND `company_id` = :cid LIMIT 1",
                    ['id' => $itemId, 'cid' => $companyId]
                );
                $itemName = (string)($itemRecord['name'] ?? 'Item');
                $submittedBc = (string)($row['barcode'] ?? '');
                $decodedUnits = json_decode((string)($row['unit_barcodes_json'] ?? '[]'), true);
                $decodedUnits = is_array($decodedUnits) ? $decodedUnits : [];

                $reqOldLineId = (int)($row['opening_stock_item_id'] ?? 0);
                $matchedOldLineId = 0;
                if ($reqOldLineId > 0 && isset($oldLinesById[$reqOldLineId]) && !isset($claimedOldLineIds[$reqOldLineId]) && (int)$oldLinesById[$reqOldLineId]['item_id'] === $itemId) {
                    $matchedOldLineId = $reqOldLineId;
                } elseif ($submittedBc !== '' && isset($existingBarcodesByCode[strtolower($submittedBc)])) {
                    $candRow = $existingBarcodesByCode[strtolower($submittedBc)];
                    $candLineId = (int)($candRow['opening_stock_item_id'] ?? 0);
                    if ($candLineId > 0 && !isset($claimedOldLineIds[$candLineId]) && (int)($candRow['item_id'] ?? 0) === $itemId) {
                        $matchedOldLineId = $candLineId;
                    }
                }
                if ($matchedOldLineId === 0 && !empty($unmatchedOldLineIdsByItem[$itemId])) {
                    foreach ($unmatchedOldLineIdsByItem[$itemId] as $candId) {
                        if (!isset($claimedOldLineIds[$candId])) {
                            $matchedOldLineId = $candId;
                            break;
                        }
                    }
                }
                if ($matchedOldLineId > 0) {
                    $claimedOldLineIds[$matchedOldLineId] = true;
                }
                $oldLineRows = $matchedOldLineId > 0 ? ($existingBarcodesByLine[$matchedOldLineId] ?? []) : [];
                $referencedOldRows = array_values(array_filter($oldLineRows, fn($r) => !empty($r['is_referenced'])));
                $unreferencedOldRows = array_values(array_filter($oldLineRows, fn($r) => empty($r['is_referenced'])));

                $rowUnitBarcodes = [];
                $rowPrimaryBarcode = null;
                if ($enableBarcode) {
                    if ($barcodeAllowDuplicate && (int)ceil($qty) < count($referencedOldRows)) {
                        throw new \RuntimeException("Cannot reduce quantity for \"{$itemName}\" to {$qty} because " . count($referencedOldRows) . " barcode(s) on this line have already been sold or referenced by another transaction.");
                    }
                    $preferredUnits = [];
                    $orderedExisting = array_merge($referencedOldRows, $unreferencedOldRows);
                    $desiredCount = $barcodeAllowDuplicate ? max(1, min(200, (int)ceil($qty))) : 1;
                    for ($uIdx = 0; $uIdx < $desiredCount; $uIdx++) {
                        if (isset($orderedExisting[$uIdx])) {
                            $exRow = $orderedExisting[$uIdx];
                            if (!empty($exRow['is_referenced'])) {
                                $preferredUnits[$uIdx] = ['barcode' => (string)$exRow['barcode']];
                            } else {
                                $subBc = trim((string)($decodedUnits[$uIdx]['barcode'] ?? ($uIdx === 0 ? $submittedBc : '')));
                                $preferredUnits[$uIdx] = ['barcode' => $subBc !== '' ? $subBc : (string)$exRow['barcode']];
                            }
                        } elseif (isset($decodedUnits[$uIdx])) {
                            $preferredUnits[$uIdx] = $decodedUnits[$uIdx];
                        }
                    }
                    $rowUnitBarcodes = \App\Services\BarcodeService::allocateLineBarcodes(
                        $db,
                        (int)$companyId,
                        $itemId,
                        (string)($itemRecord['barcode'] ?? ''),
                        $qty,
                        $submittedBc,
                        $preferredUnits,
                        $barcodeAllowDuplicate,
                        $usedEntryBarcodes,
                        null,
                        (int)$id
                    );
                    $rowPrimaryBarcode = $rowUnitBarcodes[0]['barcode'] ?? null;
                } elseif ($submittedBc !== '') {
                    $rowPrimaryBarcode = $submittedBc;
                }

                $validItems[$vIdx]['_item_record'] = $itemRecord;
                $validItems[$vIdx]['_unit_barcodes'] = $rowUnitBarcodes;
                $validItems[$vIdx]['_primary_barcode'] = $rowPrimaryBarcode;
            }

            // Ensure no removed line has referenced barcodes
            foreach ($oldLinesById as $oid => $oldIt) {
                if (isset($claimedOldLineIds[$oid])) continue;
                foreach ($existingBarcodesByLine[$oid] ?? [] as $bcRow) {
                    if (!empty($bcRow['is_referenced'])) {
                        throw new \RuntimeException("Cannot remove line \"{$oldIt['item_name']}\" because barcode \"{$bcRow['barcode']}\" has already been sold or referenced by another transaction.");
                    }
                }
            }

            // 1. Revert previous opening stock impacts from items catalog
            foreach ($entry['items'] as $oldItem) {
                $oldItemId = (int)$oldItem['item_id'];
                $oldQty = (float)$oldItem['quantity'];
                $oldVal = (float)$oldItem['total_value'];

                $db->execute(
                    "UPDATE `items` 
                     SET `opening_stock` = GREATEST(0, `opening_stock` - :qty), 
                         `opening_stock_value` = GREATEST(0, `opening_stock_value` - :val) 
                     WHERE `id` = :id AND `company_id` = :comp_id",
                    [
                        'qty' => $oldQty,
                        'val' => $oldVal,
                        'id' => $oldItemId,
                        'comp_id' => $companyId
                    ]
                );
            }

            // 2. Clear old stock movements and old line items (item_barcodes reconciled in-place!)
            $db->execute(
                "DELETE FROM `stock_movements` 
                 WHERE `company_id` = :comp_id AND `transaction_type` = 'opening' AND `transaction_id` = :id",
                ['comp_id' => $companyId, 'id' => $id]
            );

            $db->execute(
                "DELETE FROM `opening_stock_entry_items` 
                 WHERE `company_id` = :comp_id AND `opening_stock_entry_id` = :id",
                ['comp_id' => $companyId, 'id' => $id]
            );

            // 3. Update entry master record
            $db->execute(
                "UPDATE `opening_stock_entries` 
                 SET `entry_date` = :entry_date, 
                     `total_items` = :tot_items, 
                     `total_qty` = :tot_qty, 
                     `total_value` = :tot_val, 
                     `notes` = :notes 
                 WHERE `id` = :id AND `company_id` = :comp_id",
                [
                    'entry_date' => $entryDate,
                    'tot_items' => count($validItems),
                    'tot_qty' => $totalQty,
                    'tot_val' => $totalValue,
                    'notes' => $notes,
                    'id' => $id,
                    'comp_id' => $companyId
                ]
            );

            $keptBarcodeIds = [];
            $keptOsPicIds = [];
            $gridSalePriceUpdates = [];

            // 4. Insert updated line items, reconcile barcodes in-place, record new stock movements, update catalog
            foreach ($validItems as $row) {
                $itemId = $row['item_id'];
                $qty = $row['quantity'];
                $rate = $row['rate'];
                $lineTotal = $row['total_value'];
                $itemRecord = $row['_item_record'] ?? null;
                $rowUnitBarcodes = $row['_unit_barcodes'] ?? [];
                $rowPrimaryBarcode = $row['_primary_barcode'] ?? null;

                // Current stock after reverting old transaction
                $currentStock = StockEngine::getItemStock($companyId, $itemId);
                $newStock = $currentStock + $qty;

                try {
                    $db->execute(
                        "INSERT INTO `opening_stock_entry_items` 
                         (`opening_stock_entry_id`, `company_id`, `item_id`, `barcode`, `previous_stock`, `quantity`, `new_stock`, `rate`, `total_value`) 
                         VALUES 
                         (:entry_id, :comp_id, :item_id, :barcode, :prev_stock, :qty, :new_stock, :rate, :total_val)",
                        [
                            'entry_id' => $id,
                            'comp_id' => $companyId,
                            'item_id' => $itemId,
                            'barcode' => $rowPrimaryBarcode,
                            'prev_stock' => $currentStock,
                            'qty' => $qty,
                            'new_stock' => $newStock,
                            'rate' => $rate,
                            'total_val' => $lineTotal
                        ]
                    );
                } catch (\Throwable $bcColErr) {
                    $db->execute(
                        "INSERT INTO `opening_stock_entry_items` 
                         (`opening_stock_entry_id`, `company_id`, `item_id`, `previous_stock`, `quantity`, `new_stock`, `rate`, `total_value`) 
                         VALUES 
                         (:entry_id, :comp_id, :item_id, :prev_stock, :qty, :new_stock, :rate, :total_val)",
                        [
                            'entry_id' => $id,
                            'comp_id' => $companyId,
                            'item_id' => $itemId,
                            'prev_stock' => $currentStock,
                            'qty' => $qty,
                            'new_stock' => $newStock,
                            'rate' => $rate,
                            'total_val' => $lineTotal
                        ]
                    );
                }
                $osItemId = (int)$db->lastInsertId();

                $recordedItemBarcodeId = null;
                $recordedUnits = [];
                $rowSellingRate = ($allowGridSalePriceSync && isset($row['sale_price']) && is_numeric($row['sale_price']) && (float)$row['sale_price'] > 0)
                    ? round((float)$row['sale_price'], 2)
                    : (float)($itemRecord['selling_rate'] ?? 0);
                if ($enableBarcode && !empty($rowUnitBarcodes)) {
                    $rowMrp = (float)($itemRecord['mrp'] ?? 0);
                    foreach ($rowUnitBarcodes as $uRow) {
                        $uQty = isset($uRow['unit_qty']) ? (float)$uRow['unit_qty'] : ($barcodeAllowDuplicate ? 1.0 : (float)$qty);
                        $bcKey = strtolower(trim((string)$uRow['barcode']));
                        $existingMatch = $existingBarcodesByCode[$bcKey] ?? null;
                        if (
                            $existingMatch &&
                            (int)$existingMatch['item_id'] === $itemId &&
                            !isset($keptBarcodeIds[(int)$existingMatch['id']])
                        ) {
                            $uBcId = (int)$existingMatch['id'];
                            $db->execute(
                                "UPDATE `item_barcodes`
                                 SET `opening_stock_item_id` = :oiid,
                                     `unit_seq` = :useq,
                                     `purchase_rate` = :prate,
                                     `selling_rate` = :srate,
                                     `mrp` = :mrp,
                                     `initial_qty` = :iqty
                                 WHERE `id` = :id AND `company_id` = :cid",
                                [
                                    'oiid' => $osItemId,
                                    'useq' => (int)($uRow['unit_seq'] ?? 1),
                                    'prate' => $rate,
                                    'srate' => $rowSellingRate > 0 ? $rowSellingRate : null,
                                    'mrp' => $rowMrp > 0 ? $rowMrp : null,
                                    'iqty' => $uQty,
                                    'id' => $uBcId,
                                    'cid' => (int)$companyId,
                                ]
                            );
                        } else {
                            $uBcId = \App\Services\BarcodeService::recordItemBarcode(
                                $db,
                                (int)$companyId,
                                $itemId,
                                (string)$uRow['barcode'],
                                null,
                                null,
                                $rate,
                                $rowSellingRate > 0 ? $rowSellingRate : null,
                                $rowMrp > 0 ? $rowMrp : null,
                                (int)$fyId,
                                $uQty,
                                (int)($uRow['unit_seq'] ?? 1),
                                (int)$id,
                                $osItemId
                            );
                        }
                        if ($uBcId !== null) {
                            $keptBarcodeIds[$uBcId] = true;
                            if ($recordedItemBarcodeId === null) {
                                $recordedItemBarcodeId = $uBcId;
                            }
                        }
                        $recordedUnits[] = [
                            'unit_seq' => (int)($uRow['unit_seq'] ?? 1),
                            'barcode' => (string)$uRow['barcode'],
                            'item_barcode_id' => $uBcId,
                        ];
                    }
                    if (!$barcodeAllowDuplicate && !empty($rowPrimaryBarcode)) {
                        $db->execute(
                            "UPDATE `items` SET `barcode` = :bc WHERE `id` = :iid AND `company_id` = :cid AND (`barcode` IS NULL OR TRIM(`barcode`) = '')",
                            ['bc' => (string)$rowPrimaryBarcode, 'iid' => $itemId, 'cid' => (int)$companyId]
                        );
                    }
                    if ($enableItemPictureAgainstBarcode && !empty($recordedUnits)) {
                        $decodedPics = json_decode((string)($row['unit_pictures_json'] ?? '{}'), true);
                        $rowUnitPictures = is_array($decodedPics) ? $decodedPics : [];
                        if (!empty($rowUnitPictures)) {
                            $newPicIds = \App\Services\BarcodePictureService::persistOpeningStockItemPictures(
                                $db,
                                (int)$companyId,
                                (int)$id,
                                $osItemId,
                                $itemId,
                                $recordedUnits,
                                $rowUnitPictures,
                                (int)$userId,
                                $oldPicturesById
                            );
                            foreach ($newPicIds as $npid) {
                                $keptOsPicIds[$npid] = true;
                            }
                        }
                    }
                }
                if ($allowGridSalePriceSync && ($row['sale_price_modified'] ?? '0') === '1') {
                    $gridSalePriceUpdates[$itemId] = [
                        'item_id' => $itemId,
                        'quantity' => $qty,
                        'rate' => $rate,
                        'taxable_amount' => $lineTotal,
                        'mode' => $row['sale_price_mode'] ?? 'manual',
                        'markup_percent' => $row['sale_markup_percent'] ?? null,
                        'sale_price' => $row['sale_price'] ?? null,
                    ];
                }

                StockEngine::recordMovement(
                    $companyId,
                    $fyId,
                    $itemId,
                    'opening',
                    $id,
                    $osItemId,
                    $entryDate,
                    $qty,
                    0,
                    $rate,
                    $lineTotal,
                    'Opening Stock Entry #' . $entryNumber . ($notes ? ' — ' . $notes : ''),
                    $recordedItemBarcodeId,
                    $rowPrimaryBarcode
                );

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

            // Safely remove ONLY unreferenced old barcodes no longer assigned to any line
            if (!empty($existingBarcodeById)) {
                foreach ($existingBarcodeById as $oldBcId => $oldBcRow) {
                    if (isset($keptBarcodeIds[$oldBcId])) {
                        continue;
                    }
                    if (!empty($oldBcRow['is_referenced'])) {
                        throw new \RuntimeException("Cannot remove barcode \"{$oldBcRow['barcode']}\" because it has already been sold or referenced by another transaction.");
                    }
                    $db->execute(
                        "DELETE FROM `item_barcodes` WHERE `id` = :id AND `company_id` = :cid",
                        ['id' => (int)$oldBcId, 'cid' => (int)$companyId]
                    );
                }
            }

            // Re-point or clean removed Opening Stock pictures when picture feature is enabled
            if ($enableItemPictureAgainstBarcode && !empty($oldPicturesById)) {
                $keptRefs = [];
                foreach ($oldPicturesById as $oldPicId => $oldPicRow) {
                    if (isset($keptOsPicIds[$oldPicId])) {
                        $keptRefs[] = (string)($oldPicRow['storage_ref'] ?? '');
                    } else {
                        $db->execute(
                            "DELETE FROM `barcode_item_pictures` WHERE `id` = :id AND `company_id` = :cid",
                            ['id' => (int)$oldPicId, 'cid' => (int)$companyId]
                        );
                    }
                }
                \App\Services\BarcodePictureService::cleanupOrphanedOfflineFiles((int)$companyId, array_values($oldPicturesById), $keptRefs);
            }

            if ($allowGridSalePriceSync && !empty($gridSalePriceUpdates)) {
                Item::applyGridSalePriceUpdates($db, (int)$companyId, (int)$userId, $entryNumber, $gridSalePriceUpdates, 'Opening Stock Grid');
            }

            AuditLog::log('Opening Stock Updated: ' . $entryNumber, 'Inventory', $id);
        });

        $this->flash('success', "Opening Stock [{$entryNumber}] updated successfully! Adjusted quantities for " . count($validItems) . " items.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/settings/opening-stock/edit/' . $id);
            return;
        }
        $this->redirect('/settings/opening-stock');
    }

    /**
     * Delete Opening Stock Entry (reverts all stock movements and catalog quantities)
     */
    public function openingStockDelete(int $id): void
    {
        $this->ensureOpeningStockTables();
        \App\Services\BarcodeService::ensureLineLevelBarcodeColumns();
        \App\Services\BarcodePictureService::ensureSchema();

        $companyId = Session::getCompanyId();
        $entryModel = new OpeningStockEntry();
        $entry = $entryModel->getEntryWithItems($id);

        if (!$entry || (int)$entry['company_id'] !== $companyId) {
            $this->flash('danger', 'Opening stock entry not found.');
            $this->redirect('/settings/opening-stock');
            return;
        }

        $db = Database::getInstance();
        $entryNumber = $entry['entry_number'];
        $deletedOsPics = [];

        try {
            $db->transaction(function(Database $db) use ($companyId, $id, $entry, $entryNumber, &$deletedOsPics) {
                // Ensure no barcode generated by this opening stock entry is already sold / referenced
                $existingByLine = \App\Services\BarcodeService::getOpeningStockBarcodesByLine($db, (int)$companyId, (int)$id);
                foreach ($existingByLine as $bcList) {
                    foreach ($bcList as $bcRow) {
                        if (!empty($bcRow['is_referenced'])) {
                            throw new \RuntimeException("Cannot delete Opening Stock [{$entryNumber}] because barcode \"{$bcRow['barcode']}\" has already been sold or referenced by another transaction.");
                        }
                    }
                }

                // 1. Revert master item catalog opening stock and valuation
                if (!empty($entry['items'])) {
                    foreach ($entry['items'] as $item) {
                        $itemId = (int)$item['item_id'];
                        $qty = (float)$item['quantity'];
                        $val = (float)$item['total_value'];

                        $db->execute(
                            "UPDATE `items` 
                             SET `opening_stock` = GREATEST(0, `opening_stock` - :qty), 
                                 `opening_stock_value` = GREATEST(0, `opening_stock_value` - :val) 
                             WHERE `id` = :id AND `company_id` = :comp_id",
                            [
                                'qty' => $qty,
                                'val' => $val,
                                'id' => $itemId,
                                'comp_id' => $companyId
                            ]
                        );
                    }
                }

                // 2. Safely remove unreferenced barcodes, opening stock pictures, and stock movement ledger records
                try {
                    if (!empty($db->fetchAll("SHOW TABLES LIKE 'barcode_item_pictures'"))) {
                        $deletedOsPics = $db->fetchAll(
                            "SELECT * FROM `barcode_item_pictures` WHERE `company_id` = :cid AND `opening_stock_entry_id` = :eid",
                            ['cid' => $companyId, 'eid' => $id]
                        );
                        $db->execute(
                            "DELETE FROM `barcode_item_pictures` WHERE `company_id` = :cid AND `opening_stock_entry_id` = :eid",
                            ['cid' => $companyId, 'eid' => $id]
                        );
                    }
                } catch (\Throwable $picDelErr) {
                    // Non-fatal
                }
                \App\Services\BarcodeService::deleteOpeningStockItemBarcodes($db, (int)$companyId, (int)$id);
                $db->execute(
                    "DELETE FROM `stock_movements` 
                     WHERE `company_id` = :comp_id AND `transaction_type` = 'opening' AND `transaction_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 3. Delete entry line items
                $db->execute(
                    "DELETE FROM `opening_stock_entry_items` 
                     WHERE `company_id` = :comp_id AND `opening_stock_entry_id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                // 4. Delete master entry
                $db->execute(
                    "DELETE FROM `opening_stock_entries` 
                     WHERE `company_id` = :comp_id AND `id` = :id",
                    ['comp_id' => $companyId, 'id' => $id]
                );

                AuditLog::log('Opening Stock Deleted: ' . $entryNumber, 'Inventory', $id);
            });

            if (!empty($deletedOsPics)) {
                \App\Services\BarcodePictureService::cleanupOrphanedOfflineFiles((int)$companyId, $deletedOsPics, []);
            }

            $this->flash('success', "Opening Stock [{$entryNumber}] has been permanently deleted and stock reverted.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Error deleting opening stock voucher: ' . $e->getMessage());
        }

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
