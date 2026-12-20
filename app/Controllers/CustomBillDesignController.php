<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Security;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InvoiceSetting;
use App\Services\CustomInvoiceDesignService;
use App\Services\CustomInvoiceRendererService;

/**
 * MYSLIP.IN — Custom Drag & Drop Invoice Designer & Portable `.myslipdesign` Import/Export Controller
 * Shared across Cloud, Offline Standalone, and Offline LAN Server/Client Editions.
 */
class CustomBillDesignController extends Controller
{
    /**
     * GET /settings/bill-designs/designer — Open visual Drag & Drop Invoice Designer
     */
    public function designer(): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->flash('danger', 'Please select an active company first.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        CustomInvoiceDesignService::ensureSchema();
        $designs = CustomInvoiceDesignService::listByCompany($companyId);
        $editId = (int)$this->request->input('id', 0);
        $preset = trim((string)$this->request->input('preset', ''));
        $docType = trim((string)$this->request->input('document_type', 'sales_invoice'));
        if (!array_key_exists($docType, CustomInvoiceDesignService::DOCUMENT_TYPES)) {
            $docType = 'sales_invoice';
        }

        $activeRecord = null;
        if ($editId > 0) {
            $activeRecord = CustomInvoiceDesignService::findById($companyId, $editId);
        }

        if ($activeRecord) {
            $designState = $activeRecord['design'];
            $designName = (string)$activeRecord['name'];
            $docType = (string)$activeRecord['document_type'];
            $designId = (int)$activeRecord['id'];
            $isActive = !empty($activeRecord['is_active']);
        } else {
            $chosenPreset = $preset !== '' ? $preset : 'a4_gst';
            $designState = CustomInvoiceDesignService::getStarterDesign($chosenPreset);
            $presetNames = [
                'a4_gst' => 'Custom A4 GST Invoice',
                'a4_landscape' => 'Custom A4 Landscape Invoice',
                'a5_compact' => 'Custom A5 Compact Invoice',
                'thermal_80mm' => 'Custom Thermal 80mm Receipt',
                'thermal_58mm' => 'Custom Thermal 58mm Receipt',
                'blank' => 'Blank Custom Invoice',
            ];
            $designName = $presetNames[$chosenPreset] ?? 'Custom Invoice Design';
            $designId = 0;
            $isActive = false;
        }

        $company = (new Company())->find($companyId) ?: [];
        $settings = (new InvoiceSetting())->getSettingsForCompany($companyId) ?: [];
        $sampleSale = CustomInvoiceRendererService::getSampleInvoiceData($company, 3);
        $sampleCtx = CustomInvoiceRendererService::buildDataContext($company, $sampleSale, $settings, null, $docType);

        $this->view('bill_designs.designer', [
            'pageTitle' => 'Custom Drag & Drop Invoice Designer',
            'designs' => $designs,
            'designId' => $designId,
            'designName' => $designName,
            'documentType' => $docType,
            'isActive' => $isActive,
            'designState' => $designState,
            'fieldLibrary' => CustomInvoiceDesignService::getFieldLibrary(),
            'tableColumnLibrary' => CustomInvoiceDesignService::getTableColumnLibrary(),
            'paperPresets' => CustomInvoiceDesignService::PAPER_PRESETS,
            'documentTypes' => CustomInvoiceDesignService::DOCUMENT_TYPES,
            'allowedFonts' => CustomInvoiceDesignService::ALLOWED_FONTS,
            'sampleCtx' => $sampleCtx,
        ]);
    }

    /**
     * POST /settings/bill-designs/custom/save — Create or update a custom design (AJAX JSON)
     */
    public function save(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token. Please refresh the page.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $name = trim((string)$this->request->input('name', ''));
        $docType = trim((string)$this->request->input('document_type', 'sales_invoice'));
        $designId = (int)$this->request->input('design_id', 0);
        $saveAsNew = !empty($this->request->input('save_as_new'));
        $setActive = !empty($this->request->input('set_active'));

        $rawJson = $this->request->input('design_json', '');
        $rawDesign = is_string($rawJson) ? json_decode($rawJson, true) : $rawJson;
        if (!is_array($rawDesign)) {
            $this->jsonError('Invalid invoice design payload.', [], 422);
            return;
        }

        try {
            $saved = CustomInvoiceDesignService::save(
                $companyId,
                (int)(Session::getUserId() ?? 0),
                $name,
                $docType,
                $rawDesign,
                $saveAsNew ? null : ($designId > 0 ? $designId : null),
                $setActive
            );
            AuditLog::log('Custom Invoice Design Saved', 'BillDesigns', (int)$saved['id'], [
                'name' => $saved['name'],
                'document_type' => $saved['document_type'],
                'paper_format' => $saved['paper_format'],
                'is_active' => $saved['is_active'],
            ]);
            $this->jsonSuccess("Invoice design \"{$saved['name']}\" saved successfully.", [
                'design' => $saved,
                'designs' => CustomInvoiceDesignService::listByCompany($companyId),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('CustomBillDesignController::save error: ' . $e->getMessage());
            $this->jsonError('Failed to save custom invoice design: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * POST /settings/bill-designs/custom/activate/{id} — Activate custom design for its document type
     */
    public function activate(int $id): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            if ($isAjax) {
                $this->jsonError('Invalid or expired security token.', [], 419);
                return;
            }
            $this->flash('danger', 'Invalid or expired security token.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        try {
            $activated = CustomInvoiceDesignService::setActive($companyId, $id, (int)(Session::getUserId() ?? 0));
            AuditLog::log('Custom Invoice Design Activated', 'BillDesigns', $id, ['name' => $activated['name']]);
            if ($isAjax) {
                $this->jsonSuccess("Custom design \"{$activated['name']}\" is now active.", ['design' => $activated]);
                return;
            }
            $this->flash('success', "Custom Invoice Design [{$activated['name']}] is now active!");
        } catch (\Throwable $e) {
            if ($isAjax) {
                $this->jsonError($e->getMessage(), [], 422);
                return;
            }
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/settings/bill-designs');
    }

    /**
     * POST /settings/bill-designs/custom/deactivate — Switch back to Existing Predesigned Bill Template
     */
    public function deactivate(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $docType = trim((string)$this->request->input('document_type', 'sales_invoice'));
        CustomInvoiceDesignService::deactivateAllForDocument($companyId, $docType);
        $this->flash('success', 'Switched back to your Existing Predesigned Bill Design.');
        $this->redirect('/settings/bill-designs');
    }

    /**
     * POST /settings/bill-designs/custom/duplicate/{id} — Duplicate a custom invoice design
     */
    public function duplicate(int $id): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            if ($isAjax) { $this->jsonError('Invalid security token.', [], 419); return; }
            $this->flash('danger', 'Invalid security token.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        try {
            $copy = CustomInvoiceDesignService::duplicate($companyId, $id, (int)(Session::getUserId() ?? 0));
            if ($isAjax) {
                $this->jsonSuccess("Duplicated as \"{$copy['name']}\".", [
                    'design' => $copy,
                    'designs' => CustomInvoiceDesignService::listByCompany($companyId),
                ]);
                return;
            }
            $this->flash('success', "Custom design duplicated as [{$copy['name']}].");
        } catch (\Throwable $e) {
            if ($isAjax) { $this->jsonError($e->getMessage(), [], 422); return; }
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('/settings/bill-designs');
    }

    /**
     * POST /settings/bill-designs/custom/delete/{id} — Delete a custom invoice design
     */
    public function delete(int $id): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            if ($isAjax) { $this->jsonError('Invalid security token.', [], 419); return; }
            $this->flash('danger', 'Invalid security token.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        $deleted = CustomInvoiceDesignService::delete($companyId, $id);
        if ($deleted) {
            AuditLog::log('Custom Invoice Design Deleted', 'BillDesigns', $id, []);
            if ($isAjax) {
                $this->jsonSuccess('Custom invoice design deleted.', [
                    'designs' => CustomInvoiceDesignService::listByCompany($companyId),
                ]);
                return;
            }
            $this->flash('success', 'Custom invoice design deleted.');
        } else {
            if ($isAjax) { $this->jsonError('Design not found.', [], 404); return; }
            $this->flash('warning', 'Design not found.');
        }
        $this->redirect('/settings/bill-designs');
    }

    /**
     * GET /settings/bill-designs/custom/export/{id} — Export portable `.myslipdesign` file
     */
    public function export(int $id): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $row = CustomInvoiceDesignService::findById($companyId, $id);
        if (!$row) {
            $this->flash('danger', 'Custom invoice design not found for export.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        $package = CustomInvoiceDesignService::buildExportPackage($row);
        $filename = CustomInvoiceDesignService::buildExportFilename((string)$row['name']);
        $json = json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        AuditLog::log('Custom Invoice Design Exported', 'BillDesigns', $id, ['filename' => $filename]);

        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($json));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $json;
        exit;
    }

    /**
     * POST /settings/bill-designs/custom/import/preview — Validate uploaded `.myslipdesign` & return safe summary
     */
    public function importPreview(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $rawContent = $this->readUploadedDesignContent();
        if ($rawContent === null) {
            $this->jsonError('Please choose a valid .myslipdesign file to import.', [], 422);
            return;
        }

        try {
            $parsed = CustomInvoiceDesignService::validateAndParseImport($rawContent);
            $companyId = (int)(Session::getCompanyId() ?? 0);
            $company = (new Company())->find($companyId) ?: [];
            $settings = (new InvoiceSetting())->getSettingsForCompany($companyId) ?: [];
            $sampleSale = CustomInvoiceRendererService::getSampleInvoiceData($company, 3);
            $ctx = CustomInvoiceRendererService::buildDataContext($company, $sampleSale, $settings, null, $parsed['document_type']);
            $previewHtml = CustomInvoiceRendererService::renderHtml($parsed['design'], $ctx, true);

            $this->jsonSuccess('Design file validated successfully.', [
                'summary' => [
                    'name' => $parsed['name'],
                    'format_version' => $parsed['format_version'],
                    'document_type' => $parsed['document_type'],
                    'document_type_label' => $parsed['document_type_label'],
                    'paper_format' => $parsed['paper_format'],
                    'paper_label' => $parsed['paper_label'],
                    'paper_width_mm' => $parsed['paper_width_mm'],
                    'paper_height_mm' => $parsed['paper_height_mm'],
                    'orientation' => $parsed['orientation'],
                    'is_thermal' => $parsed['is_thermal'],
                    'element_count' => $parsed['element_count'],
                    'has_item_table' => $parsed['has_item_table'],
                ],
                'preview_html' => $previewHtml,
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('CustomBillDesignController::importPreview error: ' . $e->getMessage());
            $this->jsonError('Failed to inspect design file: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * POST /settings/bill-designs/custom/import/confirm — Save validated imported `.myslipdesign` into active company
     */
    public function importConfirm(): void
    {
        if (!Security::validateCsrfToken($this->request->input('_token'))) {
            $this->jsonError('Invalid or expired security token.', [], 419);
            return;
        }

        $companyId = (int)(Session::getCompanyId() ?? 0);
        if ($companyId <= 0) {
            $this->jsonError('No active company selected.', [], 403);
            return;
        }

        $rawContent = $this->readUploadedDesignContent();
        if ($rawContent === null) {
            $this->jsonError('Design file payload is missing. Please select the .myslipdesign file again.', [], 422);
            return;
        }

        try {
            $parsed = CustomInvoiceDesignService::validateAndParseImport($rawContent);
            $customName = trim((string)$this->request->input('template_name', ''));
            $finalName = $customName !== '' ? $customName : $parsed['name'];
            $setActive = !empty($this->request->input('set_active'));

            $saved = CustomInvoiceDesignService::save(
                $companyId,
                (int)(Session::getUserId() ?? 0),
                $finalName,
                $parsed['document_type'],
                $parsed['design'],
                null,
                $setActive
            );

            AuditLog::log('Custom Invoice Design Imported', 'BillDesigns', (int)$saved['id'], [
                'name' => $saved['name'],
                'paper_format' => $saved['paper_format'],
                'document_type' => $saved['document_type'],
            ]);

            $this->jsonSuccess("Design \"{$saved['name']}\" imported successfully!", [
                'design' => $saved,
                'redirect_url' => url('/settings/bill-designs/designer?id=' . (int)$saved['id']),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonError($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            error_log('CustomBillDesignController::importConfirm error: ' . $e->getMessage());
            $this->jsonError('Failed to import design: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * GET /settings/bill-designs/custom/preview/{id} — Unified Preview & Print Test (supports ?sample_items=50)
     */
    public function preview(int $id): void
    {
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $row = CustomInvoiceDesignService::findById($companyId, $id);
        if (!$row) {
            $this->flash('danger', 'Custom invoice design not found.');
            $this->redirect('/settings/bill-designs');
            return;
        }

        $sampleCount = max(1, min(100, (int)$this->request->input('sample_items', 3)));
        $this->renderCustomPreviewPage($companyId, (string)$row['name'], (string)$row['document_type'], $row['design'], $sampleCount);
    }

    /**
     * POST /settings/bill-designs/custom/preview-draft — Live preview/print of unsaved canvas JSON in new tab
     */
    public function previewDraft(): void
    {
        $this->validateCsrf();
        $companyId = (int)(Session::getCompanyId() ?? 0);
        $name = trim((string)$this->request->input('name', 'Draft Custom Invoice')) ?: 'Draft Custom Invoice';
        $docType = trim((string)$this->request->input('document_type', 'sales_invoice'));
        $sampleCount = max(1, min(100, (int)$this->request->input('sample_items', 3)));
        $rawJson = (string)$this->request->input('design_json', '{}');
        $rawDesign = json_decode($rawJson, true);
        if (!is_array($rawDesign)) {
            $this->flash('danger', 'Unable to render preview: invalid design state.');
            $this->redirect('/settings/bill-designs/designer');
            return;
        }

        $design = CustomInvoiceDesignService::validateAndSanitizeDesign($rawDesign);
        $this->renderCustomPreviewPage($companyId, $name, $docType, $design, $sampleCount);
    }

    private function renderCustomPreviewPage(int $companyId, string $name, string $docType, array $design, int $sampleCount): void
    {
        $company = (new Company())->find($companyId) ?: [];
        $settings = (new InvoiceSetting())->getSettingsForCompany($companyId) ?: [];
        $sampleSale = CustomInvoiceRendererService::getSampleInvoiceData($company, $sampleCount);
        $ctx = CustomInvoiceRendererService::buildDataContext($company, $sampleSale, $settings, null, $docType);
        $renderedHtml = CustomInvoiceRendererService::renderHtml($design, $ctx, true);

        $this->view('invoices.templates.custom_design', [
            'pageTitle' => 'Preview — ' . $name,
            'sale' => $sampleSale,
            'company' => $company,
            'settings' => $settings,
            'format' => !empty($design['is_thermal']) ? 'thermal' : strtolower((string)$design['paper_format']),
            'customDesign' => $design,
            'customRenderedHtml' => $renderedHtml,
            'documentType' => $docType,
            'isPreview' => true,
            'isPublicView' => false,
            'customerMobile' => $sampleSale['customer_mobile'] ?? '',
            'publicInvoiceUrl' => '',
            'whatsappMessage' => '',
        ], 'print');
    }

    private function readUploadedDesignContent(): ?string
    {
        if (!empty($_FILES['design_file']['tmp_name']) && is_uploaded_file($_FILES['design_file']['tmp_name'])) {
            $fileName = (string)($_FILES['design_file']['name'] ?? '');
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['myslipdesign', 'json'], true)) {
                throw new \InvalidArgumentException('Please upload a .myslipdesign file.');
            }
            $size = (int)($_FILES['design_file']['size'] ?? 0);
            if ($size <= 0 || $size > CustomInvoiceDesignService::MAX_IMPORT_BYTES) {
                throw new \InvalidArgumentException('Design file is empty or exceeds 2 MB size limit.');
            }
            $content = @file_get_contents($_FILES['design_file']['tmp_name']);
            return is_string($content) ? $content : null;
        }
        $inline = $this->request->input('design_file_content', null);
        if (is_string($inline) && trim($inline) !== '') {
            return $inline;
        }
        return null;
    }
}
