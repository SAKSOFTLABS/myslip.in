<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Company;
use App\Models\InvoiceSetting;
use App\Models\CompanyBillSetting;
use App\Models\BillTemplate;
use App\Services\BillTemplateEngine;
use App\Services\CustomInvoiceDesignService;
use App\Services\CustomInvoiceRendererService;
use App\Services\WhatsAppTemplateEngine;
use App\Services\GstCompositionService;

class InvoicePrintController extends Controller
{
    private Sale $saleModel;
    private Customer $customerModel;
    private Company $companyModel;
    private InvoiceSetting $invoiceSettingModel;
    private CompanyBillSetting $companyBillSettingModel;
    private BillTemplate $billTemplateModel;

    public function __construct()
    {
        parent::__construct();
        $this->saleModel = new Sale();
        $this->customerModel = new Customer();
        $this->companyModel = new Company();
        $this->invoiceSettingModel = new InvoiceSetting();
        $this->companyBillSettingModel = new CompanyBillSetting();
        $this->billTemplateModel = new BillTemplate();
    }

    public function printInvoice(int $id): void
    {
        $companyId = Session::getCompanyId();
        $sale = $this->saleModel->getSaleWithItems($id);
        
        if (!$sale) {
            $this->flash('danger', 'Invoice not found.');
            $this->redirect('/sales');
            return;
        }
        if (!\App\Services\PermissionService::canAccessRecord(isset($sale['created_by']) ? (int)$sale['created_by'] : null)
            || (!empty($sale['customer_id']) && !\App\Services\PermissionService::canAccessCustomer((int)$sale['customer_id']))) {
            \App\Middleware\PermissionMiddleware::deny($this->request, 'You do not have permission to print this invoice.');
        }

        $sale['bill_adjustments'] = \App\Services\BillAdjustmentService::getVoucherAdjustments((int)$companyId, 'sale', (int)$sale['id']);
        $sale['additional_charges'] = array_reduce($sale['bill_adjustments'], static fn($c, $a) => $c + (float)($a['signed_amount'] ?? 0), 0.0);

        // If customer_mobile is empty on sale, fallback to customer profile mobile
        if (empty($sale['customer_mobile']) && !empty($sale['customer_id'])) {
            $customer = $this->customerModel->find((int)$sale['customer_id']);
            if ($customer && !empty($customer['mobile'])) {
                $sale['customer_mobile'] = $customer['mobile'];
            }
        }

        $company = $this->companyModel->find($companyId);
        $settings = $this->invoiceSettingModel->getSettingsForCompany($companyId);
        GstCompositionService::ensureSchema();
        $compCfg = GstCompositionService::getCompanyConfig((int)$companyId);
        $isCompositionBill = (($sale['gst_regime'] ?? '') === GstCompositionService::REGIME_COMPOSITION)
            || (empty($sale['gst_regime']) && GstCompositionService::isCompositionCompany((int)$companyId, $sale['invoice_date'] ?? null));
        $compositionDeclaration = $isCompositionBill ? (string)($compCfg['declaration_text'] ?: GstCompositionService::DEFAULT_DECLARATION) : '';
        $docLabel = $isCompositionBill ? 'Bill of Supply ' : 'Invoice ';

        // Check if specific template_key or format is requested
        $templateKey = $this->request->input('template_key');
        $format = $this->request->input('format');
        $customDesignIdReq = (int)$this->request->input('custom_design_id', 0);

        $token = substr(hash('sha256', $sale['id'] . $sale['invoice_number'] . ($sale['created_at'] ?? 'myslip')), 0, 16);
        $publicInvoiceUrl = full_url('/invoices/view/' . $sale['id'] . '?token=' . $token);
        $whatsappMessage = WhatsAppTemplateEngine::renderForInvoice(
            $settings['whatsapp_message_template'] ?? null,
            $sale,
            $company,
            $publicInvoiceUrl
        );

        // If no explicit legacy template_key/format override is requested, check for an active Custom Drag & Drop Design
        $activeCustom = null;
        if ($customDesignIdReq > 0) {
            $activeCustom = CustomInvoiceDesignService::findById((int)$companyId, $customDesignIdReq);
        } elseif (!$templateKey && !$format) {
            $activeCustom = CustomInvoiceDesignService::getActiveForDocument((int)$companyId, 'sales_invoice');
        }

        if ($activeCustom && !empty($activeCustom['design'])) {
            $customerRow = !empty($sale['customer_id']) ? ($this->customerModel->find((int)$sale['customer_id']) ?: null) : null;
            $ctx = CustomInvoiceRendererService::buildDataContext(
                $company ?: [],
                $sale,
                $settings ?: [],
                $customerRow,
                'sales_invoice',
                $publicInvoiceUrl
            );
            $renderedHtml = CustomInvoiceRendererService::renderHtml($activeCustom['design'], $ctx, false);

            $this->view('invoices.templates.custom_design', [
                'pageTitle' => $docLabel . $sale['invoice_number'],
                'sale' => $sale,
                'company' => $company,
                'settings' => $settings,
                'isCompositionBill' => $isCompositionBill,
                'compositionDeclaration' => $compositionDeclaration,
                'format' => !empty($activeCustom['is_thermal']) ? 'thermal' : strtolower((string)$activeCustom['paper_format']),
                'customDesign' => $activeCustom['design'],
                'customRenderedHtml' => $renderedHtml,
                'documentType' => 'sales_invoice',
                'isPreview' => false,
                'isPublicView' => false,
                'customerMobile' => $sale['customer_mobile'] ?? '',
                'publicInvoiceUrl' => $publicInvoiceUrl,
                'whatsappMessage' => $whatsappMessage
            ], 'print');
            return;
        }

        if (!$templateKey) {
            if ($format) {
                $templateKey = match($format) {
                    'thermal' => 'thermal-80mm',
                    'a5' => 'retail-pos',
                    default => 'classic-gst'
                };
            } else {
                // Read company's active bill design setting
                $activeSetting = $this->companyBillSettingModel->getActiveTemplate($companyId, 'sales_invoice');
                if ($activeSetting && !empty($activeSetting['template_key'])) {
                    $templateKey = $activeSetting['template_key'];
                }
            }
        }

        if (empty($templateKey)) {
            $templateKey = 'classic-gst';
        }

        $template = $this->billTemplateModel->findByKey($templateKey);
        if ($template && !empty($template['template_config'])) {
            $tplConfig = json_decode($template['template_config'], true) ?: [];
            $settings = array_merge($settings, $tplConfig);
        }

        $viewFile = BillTemplateEngine::getViewPath($templateKey);

        $this->view($viewFile, [
            'pageTitle' => $docLabel . $sale['invoice_number'],
            'sale' => $sale,
            'company' => $company,
            'settings' => $settings,
            'isCompositionBill' => $isCompositionBill,
            'compositionDeclaration' => $compositionDeclaration,
            'format' => $format ?: ($template['paper_size'] ?? 'A4'),
            'template' => $template,
            'isPreview' => false,
            'isPublicView' => false,
            'customerMobile' => $sale['customer_mobile'] ?? '',
            'publicInvoiceUrl' => $publicInvoiceUrl,
            'whatsappMessage' => $whatsappMessage
        ], 'print');
    }

    /**
     * Public guest view of invoice for customer via secure WhatsApp token
     */
    public function publicView(int $id): void
    {
        $sale = $this->saleModel->getSaleWithItemsPublic($id);
        if (!$sale) {
            http_response_code(404);
            \App\Core\View::renderError(404, "Invoice not found or no longer active.");
            return;
        }

        $expectedToken = substr(hash('sha256', $sale['id'] . $sale['invoice_number'] . ($sale['created_at'] ?? 'myslip')), 0, 16);
        $providedToken = (string)$this->request->input('token');

        if (!$providedToken || !hash_equals($expectedToken, $providedToken)) {
            http_response_code(403);
            \App\Core\View::renderError(403, "Invalid security token or expired invoice link.");
            return;
        }

        $companyId = (int)$sale['company_id'];
        $sale['bill_adjustments'] = \App\Services\BillAdjustmentService::getVoucherAdjustments($companyId, 'sale', (int)$sale['id']);
        $sale['additional_charges'] = array_reduce($sale['bill_adjustments'], static fn($c, $a) => $c + (float)($a['signed_amount'] ?? 0), 0.0);
        $company = $this->companyModel->find($companyId);
        $settings = $this->invoiceSettingModel->getSettingsForCompany($companyId);
        GstCompositionService::ensureSchema();
        $compCfg = GstCompositionService::getCompanyConfig($companyId);
        $isCompositionBill = (($sale['gst_regime'] ?? '') === GstCompositionService::REGIME_COMPOSITION)
            || (empty($sale['gst_regime']) && GstCompositionService::isCompositionCompany($companyId, $sale['invoice_date'] ?? null));
        $compositionDeclaration = $isCompositionBill ? (string)($compCfg['declaration_text'] ?: GstCompositionService::DEFAULT_DECLARATION) : '';
        $docLabel = $isCompositionBill ? 'Bill of Supply ' : 'Invoice ';

        // Check for active Custom Drag & Drop Invoice Design first (for public guest view parity)
        $activeCustom = CustomInvoiceDesignService::getActiveForDocument($companyId, 'sales_invoice');
        if ($activeCustom && !empty($activeCustom['design'])) {
            $publicUrl = full_url('/invoices/view/' . $sale['id'] . '?token=' . $providedToken);
            $ctx = CustomInvoiceRendererService::buildDataContext(
                $company ?: [],
                $sale,
                $settings ?: [],
                null,
                'sales_invoice',
                $publicUrl
            );
            $renderedHtml = CustomInvoiceRendererService::renderHtml($activeCustom['design'], $ctx, false);

            $this->view('invoices.templates.custom_design', [
                'pageTitle' => $docLabel . $sale['invoice_number'],
                'sale' => $sale,
                'company' => $company,
                'settings' => $settings,
                'isCompositionBill' => $isCompositionBill,
                'compositionDeclaration' => $compositionDeclaration,
                'format' => !empty($activeCustom['is_thermal']) ? 'thermal' : strtolower((string)$activeCustom['paper_format']),
                'customDesign' => $activeCustom['design'],
                'customRenderedHtml' => $renderedHtml,
                'documentType' => 'sales_invoice',
                'isPreview' => false,
                'isPublicView' => true,
                'customerMobile' => $sale['customer_mobile'] ?? '',
                'publicInvoiceUrl' => $publicUrl
            ], 'print');
            return;
        }

        // Read company's active bill design setting
        $templateKey = 'classic-gst';
        $activeSetting = $this->companyBillSettingModel->getActiveTemplate($companyId, 'sales_invoice');
        if ($activeSetting && !empty($activeSetting['template_key'])) {
            $templateKey = $activeSetting['template_key'];
        }

        $template = $this->billTemplateModel->findByKey($templateKey);
        if ($template && !empty($template['template_config'])) {
            $tplConfig = json_decode($template['template_config'], true) ?: [];
            $settings = array_merge($settings, $tplConfig);
        }

        $viewFile = BillTemplateEngine::getViewPath($templateKey);

        $this->view($viewFile, [
            'pageTitle' => $docLabel . $sale['invoice_number'],
            'sale' => $sale,
            'company' => $company,
            'settings' => $settings,
            'isCompositionBill' => $isCompositionBill,
            'compositionDeclaration' => $compositionDeclaration,
            'format' => $template['paper_size'] ?? 'A4',
            'template' => $template,
            'isPreview' => false,
            'isPublicView' => true,
            'customerMobile' => $sale['customer_mobile'] ?? '',
            'publicInvoiceUrl' => full_url('/invoices/view/' . $sale['id'] . '?token=' . $providedToken)
        ], 'print');
    }
}
