<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Item;
use App\Services\BarcodeEncoder;
use App\Services\BarcodeLicenseService;
use App\Services\BarcodeService;
use App\Services\GlobalSettingsService;
use App\Services\PermissionService;

/**
 * Premium Barcode Configuration, Printer Setup, Visual Label Designer & Print Engine Controller
 * Shared across Cloud, Offline Standalone, and Offline LAN editions.
 */
class BarcodeController extends Controller
{
    private function requireBarcodeEnabledJson(): ?int
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return null;
        }
        if (!GlobalSettingsService::isBarcodeEnabled($companyId)) {
            $ent = BarcodeLicenseService::getEntitlement($companyId, true);
            $msg = empty($ent['entitled'])
                ? (string)($ent['reason'] ?: 'Barcode feature is locked.')
                : 'Barcode module is disabled in Global Settings → Premium Features.';
            $this->jsonError($msg, ['entitlement' => $ent], 403);
            return null;
        }
        return $companyId;
    }

    private function requireBarcodeEnabledPage(): ?int
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0 || !GlobalSettingsService::isBarcodeEnabled($companyId)) {
            $ent = $companyId > 0 ? BarcodeLicenseService::getEntitlement($companyId, true) : ['entitled' => false, 'reason' => ''];
            $msg = empty($ent['entitled']) && !empty($ent['reason'])
                ? (string)$ent['reason']
                : 'Enable Barcode under Settings → Global Settings → Premium Features first.';
            $this->flash('warning', $msg);
            $this->redirect('/settings/global');
            return null;
        }
        return $companyId;
    }

    /**
     * GET /settings/barcode/config — Return current numbering, printer, and template settings (AJAX)
     */
    public function getConfig(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        BarcodeService::ensureSchemaAndPermissions();
        $cfg = BarcodeService::getConfig($companyId);
        $preview = BarcodeService::previewNextBarcode($companyId);
        $printer = BarcodeService::getActivePrinterConfig($companyId);
        $printers = BarcodeService::getPrinterConfigs($companyId);
        $templates = BarcodeService::getTemplates($companyId);

        $this->jsonSuccess('Barcode configuration loaded.', [
            'enabled' => GlobalSettingsService::isBarcodeEnabled($companyId),
            'config' => $cfg,
            'preview' => $preview,
            'active_printer' => $printer,
            'printers' => $printers,
            'templates' => $templates,
        ]);
    }

    /**
     * POST /settings/barcode/config — Save numbering, duplicate policy, prefix & symbology
     */
    public function saveConfig(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $enableFlag = $this->request->input('enable_barcode', null);
        $resetSeq = !empty($this->request->input('reset_sequence', false));

        try {
            if ($enableFlag !== null) {
                $isOn = ($enableFlag === '1' || $enableFlag === 1 || $enableFlag === true || $enableFlag === 'true' || $enableFlag === 'on');
                if ($isOn) {
                    $ent = BarcodeLicenseService::getEntitlement($companyId, true);
                    if (empty($ent['entitled'])) {
                        $this->jsonError(
                            (string)($ent['reason'] ?: 'Barcode feature requires activation.'),
                            ['requires_license' => !empty($ent['requires_offline_license']), 'entitlement' => $ent],
                            403
                        );
                        return;
                    }
                }
                GlobalSettingsService::saveSettings($companyId, [GlobalSettingsService::KEY_ENABLE_BARCODE => $isOn]);
                if (!$isOn) {
                    $this->jsonSuccess('Barcode module disabled.', ['enabled' => false]);
                    return;
                }
            } elseif (!BarcodeLicenseService::hasValidEntitlement($companyId, true)) {
                $ent = BarcodeLicenseService::getEntitlement($companyId);
                $this->jsonError((string)($ent['reason'] ?: 'Barcode feature requires activation.'), ['entitlement' => $ent], 403);
                return;
            }

            $saved = BarcodeService::saveConfig($companyId, [
                'allow_duplicate' => !empty($this->request->input('allow_duplicate')),
                'starting_number' => $this->request->input('starting_number', 1000),
                'use_prefix' => !empty($this->request->input('use_prefix')),
                'prefix' => $this->request->input('prefix', ''),
                'symbology' => $this->request->input('symbology', 'CODE128'),
            ], $resetSeq);

            $preview = BarcodeService::previewNextBarcode($companyId);
            AuditLog::log('Barcode Configuration Updated', 'Barcode', $companyId, [
                'allow_duplicate' => $saved['allow_duplicate'] ? 1 : 0,
                'starting_number' => $saved['starting_number'],
                'use_prefix' => $saved['use_prefix'] ? 1 : 0,
                'prefix' => $saved['prefix'],
                'symbology' => $saved['symbology'],
                'reset_sequence' => $resetSeq ? 1 : 0,
            ]);

            $this->jsonSuccess('Barcode configuration saved successfully.', [
                'config' => $saved,
                'preview' => $preview,
                'enabled' => GlobalSettingsService::isBarcodeEnabled($companyId),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('BarcodeController::saveConfig failed: ' . $e->getMessage());
            $this->jsonError('Failed to save Barcode Configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * POST /settings/barcode/activate-license — Verify & activate Offline Barcode Add-On License Key (AJAX)
     */
    public function activateLicense(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        if (!BarcodeLicenseService::isOfflineEdition()) {
            $this->jsonError('Offline Barcode license keys are only for Myslip Offline Edition. In Cloud Edition, Barcode is exclusively included in the Premium Enterprise plan.', [], 403);
            return;
        }

        $rawKey = trim((string)$this->request->input('license_key', ''));
        if ($rawKey === '') {
            $this->jsonError('Please enter the 26-character Barcode License Key received from Super Admin.', [], 422);
            return;
        }

        try {
            $verified = BarcodeLicenseService::activateOfflineBarcodeLicense($companyId, $rawKey, (int)(Session::getUserId() ?? 0));
            AuditLog::log('Offline Barcode License Activated', 'Barcode', $companyId, [
                'license_key' => $verified['license_key'],
                'is_lifetime' => $verified['is_lifetime'] ? 1 : 0,
                'expiry_date' => $verified['expiry_date'],
            ]);

            $validityText = $verified['is_lifetime'] ? 'Lifetime' : ('Valid until ' . formatDate($verified['expiry_date']));
            $this->jsonSuccess("Barcode Premium Add-On activated ({$validityText}) and enabled for this company!", [
                'entitlement' => BarcodeLicenseService::getEntitlement($companyId, true),
                'enabled' => true,
            ]);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    /**
     * POST /settings/barcode/printer-config — Save company-scoped Printer & Label Physical Settings
     */
    public function savePrinterConfig(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $saved = BarcodeService::savePrinterConfig($companyId, (int)(Session::getUserId() ?? 0), [
                'id' => $this->request->input('id', 0),
                'name' => $this->request->input('name', 'Default Barcode Printer'),
                'enabled' => !empty($this->request->input('enabled')),
                'printer_name' => $this->request->input('printer_name', ''),
                'printing_style' => $this->request->input('printing_style', 'browser'),
                'paper_type' => $this->request->input('paper_type', 'continuous_roll'),
                'labels_per_row' => $this->request->input('labels_per_row', 2),
                'rows_per_page' => $this->request->input('rows_per_page', 1),
                'top_margin_mm' => $this->request->input('top_margin_mm', 0),
                'left_margin_mm' => $this->request->input('left_margin_mm', 0),
                'label_width_mm' => $this->request->input('label_width_mm', 38),
                'label_height_mm' => $this->request->input('label_height_mm', 25),
                'horizontal_gap_mm' => $this->request->input('horizontal_gap_mm', 2),
                'vertical_gap_mm' => $this->request->input('vertical_gap_mm', 2),
            ]);

            AuditLog::log('Barcode Printer Config Saved', 'Barcode', $saved['id'], $saved);
            $this->jsonSuccess('Barcode printer configuration saved successfully.', [
                'active_printer' => $saved,
                'printers' => BarcodeService::getPrinterConfigs($companyId),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('BarcodeController::savePrinterConfig failed: ' . $e->getMessage());
            $this->jsonError('Failed to save printer configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * POST /settings/barcode/printer-config/reset — Reset active printer config to safe defaults
     */
    public function resetPrinterConfig(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $saved = BarcodeService::resetPrinterConfig($companyId, (int)(Session::getUserId() ?? 0));
            $this->jsonSuccess('Printer configuration reset to defaults.', ['active_printer' => $saved]);
        } catch (\Throwable $e) {
            $this->jsonError('Failed to reset printer configuration: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * GET /settings/barcode/designer — Advanced Visual Barcode Label Designer
     */
    public function designer(): void
    {
        $companyId = $this->requireBarcodeEnabledPage();
        if (!$companyId) return;

        BarcodeService::ensureSchemaAndPermissions();
        $templates = BarcodeService::getTemplates($companyId);
        $selectedId = (int)$this->request->input('template_id', 0);
        $activeTemplate = $templates[0];
        if ($selectedId > 0) {
            foreach ($templates as $t) {
                if ((int)$t['id'] === $selectedId) {
                    $activeTemplate = $t;
                    break;
                }
            }
        }

        $company = (new Company())->find($companyId) ?: [];
        $itemModel = new Item();
        $sampleItems = $itemModel->getItemsWithDetails();
        $sampleItem = !empty($sampleItems) ? $sampleItems[0] : [
            'id' => 0,
            'name' => 'Sample Product',
            'code' => 'ITEM001',
            'barcode' => BarcodeService::previewNextBarcode($companyId)['barcode'],
            'hsn_sac' => '84713010',
            'unit_name' => 'PCS',
            'group_name' => 'General',
            'description' => 'Sample retail product',
            'purchase_rate' => 100.00,
            'selling_rate' => 150.00,
            'mrp' => 160.00,
            'gst_rate' => 18.00,
        ];
        if (empty($sampleItem['barcode'])) {
            $sampleItem['barcode'] = BarcodeService::previewNextBarcode($companyId)['barcode'];
        }

        $sampleData = BarcodeService::resolveStickerData($company, $sampleItem);
        $printerConfig = BarcodeService::getActivePrinterConfig($companyId);
        $barcodeConfig = BarcodeService::getConfig($companyId);

        $this->view('settings.barcode_designer', [
            'pageTitle' => 'Visual Barcode Label Designer',
            'templates' => $templates,
            'activeTemplate' => $activeTemplate,
            'fieldLibrary' => BarcodeService::getDynamicFieldLibrary(),
            'labelPresets' => BarcodeService::LABEL_PRESETS,
            'sampleData' => $sampleData,
            'sampleItems' => array_slice($sampleItems, 0, 25),
            'companyData' => $company,
            'printerConfig' => $printerConfig,
            'barcodeConfig' => $barcodeConfig,
        ]);
    }

    /**
     * POST /settings/barcode/templates/save — Create or update a visual barcode label template
     */
    public function saveTemplate(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $rawJson = $this->request->input('template_json', '');
            $decoded = is_string($rawJson) ? json_decode($rawJson, true) : $rawJson;
            if (!is_array($decoded)) {
                $this->jsonError('Invalid template design payload.', [], 422);
                return;
            }

            $saved = BarcodeService::saveTemplate($companyId, (int)(Session::getUserId() ?? 0), [
                'id' => (int)$this->request->input('id', 0),
                'name' => (string)$this->request->input('name', ''),
                'is_default' => !empty($this->request->input('is_default')),
                'template' => $decoded,
            ]);

            AuditLog::log('Barcode Label Template Saved', 'Barcode', $saved['id'], [
                'name' => $saved['name'],
                'width_mm' => $saved['label_width_mm'],
                'height_mm' => $saved['label_height_mm'],
                'elements_count' => count($saved['template']['elements'] ?? []),
            ]);

            $this->jsonSuccess("Label template \"{$saved['name']}\" saved successfully.", [
                'template' => $saved,
                'templates' => BarcodeService::getTemplates($companyId),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('BarcodeController::saveTemplate failed: ' . $e->getMessage());
            $this->jsonError('Failed to save template: ' . $e->getMessage(), [], 500);
        }
    }

    public function duplicateTemplate(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }
        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $id = (int)$this->request->input('id', 0);
            $copy = BarcodeService::duplicateTemplate($companyId, (int)(Session::getUserId() ?? 0), $id);
            $this->jsonSuccess("Template duplicated as \"{$copy['name']}\".", [
                'template' => $copy,
                'templates' => BarcodeService::getTemplates($companyId),
            ]);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    public function setDefaultTemplate(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }
        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $id = (int)$this->request->input('id', 0);
            $tpl = BarcodeService::setDefaultTemplate($companyId, $id);
            $this->jsonSuccess("\"{$tpl['name']}\" is now the default barcode template.", [
                'template' => $tpl,
                'templates' => BarcodeService::getTemplates($companyId),
            ]);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    public function deleteTemplate(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }
        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        try {
            $id = (int)$this->request->input('id', 0);
            BarcodeService::deleteTemplate($companyId, $id);
            $templates = BarcodeService::getTemplates($companyId);
            $this->jsonSuccess('Label template deleted.', [
                'templates' => $templates,
                'active_template' => $templates[0] ?? null,
            ]);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 422);
        }
    }

    /**
     * POST /barcode/assign-item — Atomically generate (or reuse existing) barcode for a saved item
     */
    public function assignItemBarcode(): void
    {
        $token = $this->request->input('_token');
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $companyId = $this->requireBarcodeEnabledJson();
        if (!$companyId) return;

        $itemId = (int)$this->request->input('item_id', 0);
        if ($itemId <= 0) {
            $this->jsonError('Please select a saved item before generating a barcode.', [], 422);
            return;
        }

        $customBarcode = $this->request->input('barcode', null);
        $customBarcode = ($customBarcode !== null && trim((string)$customBarcode) !== '') ? trim((string)$customBarcode) : null;
        $forceOverwrite = !empty($this->request->input('force_overwrite'));

        if ($forceOverwrite && !PermissionService::can(null, 'barcode.edit')) {
            $this->jsonError('You do not have permission (barcode.edit) to overwrite existing item barcodes.', [], 403);
            return;
        }

        try {
            $result = BarcodeService::ensureOrAssignItemBarcode(
                $companyId,
                $itemId,
                (int)(Session::getUserId() ?? 0),
                $customBarcode,
                $forceOverwrite
            );
            $this->jsonSuccess(
                $result['generated'] ? "Barcode {$result['barcode']} generated and assigned." : "Barcode {$result['barcode']} ready.",
                $result
            );
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('BarcodeController::assignItemBarcode failed: ' . $e->getMessage());
            $this->jsonError($e->getMessage(), [], 500);
        }
    }

    /**
     * POST /barcode/print — Render exact physical-millimetre print sheet/roll for selected items & copies
     */
    public function printLabels(): void
    {
        $this->validateCsrf();
        $companyId = $this->requireBarcodeEnabledPage();
        if (!$companyId) return;

        $rawPayload = $this->request->input('print_payload', '');
        $decoded = is_string($rawPayload) ? json_decode($rawPayload, true) : $rawPayload;
        if (!is_array($decoded) || empty($decoded['items'])) {
            $this->flash('warning', 'No items selected for barcode printing.');
            $this->redirect('/items');
            return;
        }

        $templateId = (int)($decoded['template_id'] ?? $this->request->input('template_id', 0));
        $templateRow = $templateId > 0 ? BarcodeService::getTemplateById($companyId, $templateId) : null;
        if (!$templateRow) {
            $templateRow = BarcodeService::getDefaultTemplate($companyId);
        }

        $printerConfig = BarcodeService::getActivePrinterConfig($companyId);
        $barcodeConfig = BarcodeService::getConfig($companyId);
        $company = (new Company())->find($companyId) ?: [];
        $db = Database::getInstance();

        $labels = [];
        $totalCopies = 0;
        $maxCopiesTotal = 2000;

        foreach ($decoded['items'] as $entry) {
            if (!is_array($entry)) continue;
            $itemId = (int)($entry['item_id'] ?? 0);
            $copies = max(0, min(500, (int)($entry['copies'] ?? 0)));
            if ($itemId <= 0 || $copies <= 0) continue;

            $item = $db->fetchOne(
                "SELECT i.*, ig.name AS group_name, COALESCE(u.short_name, 'PCS') AS unit_name
                 FROM `items` i
                 LEFT JOIN `item_groups` ig ON i.group_id = ig.id
                 LEFT JOIN `units` u ON i.unit_id = u.id
                 WHERE i.id = :id AND i.company_id = :cid AND i.is_deleted = 0 LIMIT 1",
                ['id' => $itemId, 'cid' => $companyId]
            );
            if (!$item) continue;

            $barcodeVal = trim((string)($entry['barcode'] ?? $item['barcode'] ?? ''));
            if ($barcodeVal === '') {
                continue;
            }

            $stickerData = BarcodeService::resolveStickerData($company, $item, [
                'barcode' => $barcodeVal,
                'purchase_rate' => $entry['purchase_rate'] ?? null,
                'selling_rate' => $entry['selling_rate'] ?? null,
                'mrp' => $entry['mrp'] ?? null,
                'gst_rate' => $entry['gst_rate'] ?? null,
            ]);

            for ($c = 0; $c < $copies && $totalCopies < $maxCopiesTotal; $c++) {
                $labels[] = $stickerData;
                $totalCopies++;
            }
        }

        if (empty($labels)) {
            $this->flash('warning', 'No items with valid barcodes were selected to print. Generate a barcode first.');
            $this->redirect('/items');
            return;
        }

        $this->renderPrintOutput($templateRow, $printerConfig, $barcodeConfig, $labels, false);
    }

    /**
     * GET /barcode/print-test — Calibration / Test Label Print using active template & printer config
     */
    public function printTest(): void
    {
        $companyId = $this->requireBarcodeEnabledPage();
        if (!$companyId) return;

        $templateId = (int)$this->request->input('template_id', 0);
        $templateRow = $templateId > 0 ? BarcodeService::getTemplateById($companyId, $templateId) : null;
        if (!$templateRow) {
            $templateRow = BarcodeService::getDefaultTemplate($companyId);
        }
        $printerConfig = BarcodeService::getActivePrinterConfig($companyId);
        $barcodeConfig = BarcodeService::getConfig($companyId);
        $company = (new Company())->find($companyId) ?: [];

        $preview = BarcodeService::previewNextBarcode($companyId);
        $sampleItem = [
            'name' => 'Sample Product (Test Label)',
            'code' => 'ITEM001',
            'barcode' => $preview['barcode'],
            'hsn_sac' => '84713010',
            'unit_name' => 'PCS',
            'group_name' => 'General',
            'description' => 'Calibration test label',
            'purchase_rate' => 100.00,
            'selling_rate' => 150.00,
            'mrp' => 160.00,
            'gst_rate' => 18.00,
        ];
        $stickerData = BarcodeService::resolveStickerData($company, $sampleItem);
        $count = max(1, (int)$printerConfig['labels_per_row']);
        $labels = array_fill(0, $count, $stickerData);

        $this->renderPrintOutput($templateRow, $printerConfig, $barcodeConfig, $labels, true);
    }

    private function renderPrintOutput(array $templateRow, array $printerConfig, array $barcodeConfig, array $labels, bool $isCalibration): void
    {
        $tpl = $templateRow['template'];
        $labelWidthMm = (float)($tpl['label_width_mm'] ?? $printerConfig['label_width_mm'] ?? 50.0);
        $labelHeightMm = (float)($tpl['label_height_mm'] ?? $printerConfig['label_height_mm'] ?? 25.0);

        // Standalone print view (does NOT load dashboard chrome — prints ONLY barcode labels at exact physical mm)
        $viewFile = dirname(__DIR__) . '/Views/barcode/print_labels.php';
        $data = [
            'pageTitle' => $isCalibration ? 'Barcode Calibration Test Print' : 'Print Barcode Labels',
            'templateRow' => $templateRow,
            'template' => $tpl,
            'printerConfig' => $printerConfig,
            'barcodeConfig' => $barcodeConfig,
            'labels' => $labels,
            'labelWidthMm' => $labelWidthMm,
            'labelHeightMm' => $labelHeightMm,
            'isCalibration' => $isCalibration,
        ];
        extract($data, EXTR_SKIP);
        require $viewFile;
        exit;
    }
}
