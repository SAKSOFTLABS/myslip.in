<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Core\Response;
use App\Services\GstCompositionService;

class GstReportController extends Controller
{
    public const COMPOSITION_REPORT_TABS = [
        'cmp08'                => 'CMP-08 Working',
        'turnover_summary'     => 'Turnover Summary',
        'category_turnover'    => 'Category Turnover',
        'quarterly_liability'  => 'Quarterly Liability',
        'gstr4'                => 'Annual GSTR-4 Working',
        'purchase_no_itc'      => 'Purchase GST (No ITC)',
        'reverse_charge'       => 'Reverse Charge (RCM)',
        'payment_history'      => 'Tax Payments',
        'eligibility_turnover' => 'FY Eligibility & Turnover',
        'transitions'          => 'Scheme Transitions',
    ];

    public function __construct()
    {
        parent::__construct();
        if (!Session::get('gst_enabled', true)) {
            $this->flash('warning', 'GST reporting is only available when GST mode is enabled for the company.');
            $this->redirect('/reports');
        }
    }

    public function index(): void
    {
        $companyId = (int)Session::getCompanyId();
        GstCompositionService::ensureSchema();
        if (GstCompositionService::isCompositionCompany($companyId)) {
            $this->composition();
            return;
        }
        $this->gstr1();
    }

    public function gstr1(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();
        GstCompositionService::ensureSchema();

        $startDate = parseDateToDb($this->request->input('start_date')) ?: date('Y-m-01');
        $endDate = parseDateToDb($this->request->input('end_date')) ?: date('Y-m-t');

        // 1. B2B Invoices (Regular GST Customers with GSTIN; excludes Composition Bills of Supply)
        $b2bInvoices = $db->fetchAll(
            "SELECT * FROM `sales` 
             WHERE `company_id` = :comp_id 
               AND `invoice_date` BETWEEN :st AND :en 
               AND `customer_gstin` IS NOT NULL 
               AND `customer_gstin` != '' 
               AND `status` = 'active'
               AND COALESCE(`gst_regime`, 'regular') != 'composition'
             ORDER BY `invoice_date` ASC",
            ['comp_id' => $companyId, 'st' => $startDate, 'en' => $endDate]
        );

        // 2. B2C Invoices (Regular GST Unregistered / Consumers)
        $b2cInvoices = $db->fetchAll(
            "SELECT * FROM `sales` 
             WHERE `company_id` = :comp_id 
               AND `invoice_date` BETWEEN :st AND :en 
               AND (`customer_gstin` IS NULL OR `customer_gstin` = '') 
               AND `status` = 'active'
               AND COALESCE(`gst_regime`, 'regular') != 'composition'
             ORDER BY `invoice_date` ASC",
            ['comp_id' => $companyId, 'st' => $startDate, 'en' => $endDate]
        );

        // 3. HSN Summary of Outward Supplies (Regular GST)
        $hsnSummary = $db->fetchAll(
            "SELECT si.hsn_sac, u.short_name as unit_name,
                    SUM(si.quantity) as total_qty,
                    SUM(si.total_amount) as total_val,
                    SUM(si.taxable_amount) as total_taxable,
                    SUM(si.cgst_amount) as total_cgst,
                    SUM(si.sgst_amount) as total_sgst,
                    SUM(si.igst_amount) as total_igst
             FROM `sales_items` si
             JOIN `sales` s ON si.sale_id = s.id
             LEFT JOIN `units` u ON si.unit_name = u.short_name
             WHERE s.company_id = :comp_id AND s.invoice_date BETWEEN :st AND :en AND s.status = 'active'
               AND COALESCE(s.gst_regime, 'regular') != 'composition'
             GROUP BY si.hsn_sac, u.short_name
             ORDER BY si.hsn_sac ASC",
            ['comp_id' => $companyId, 'st' => $startDate, 'en' => $endDate]
        );

        $this->view('reports.gst.gstr1', [
            'pageTitle' => 'GSTR-1 Outward Supplies Report',
            'b2bInvoices' => $b2bInvoices,
            'b2cInvoices' => $b2cInvoices,
            'hsnSummary' => $hsnSummary,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'isCompositionCompany' => GstCompositionService::isCompositionCompany((int)$companyId),
        ]);
    }

    public function gstr3b(): void
    {
        $companyId = Session::getCompanyId();
        $db = Database::getInstance();
        GstCompositionService::ensureSchema();

        $startDate = parseDateToDb($this->request->input('start_date')) ?: date('Y-m-01');
        $endDate = parseDateToDb($this->request->input('end_date')) ?: date('Y-m-t');

        // 3.1 Outward Taxable Supplies (Regular GST active Sales only)
        $outward = $db->fetchOne(
            "SELECT COALESCE(SUM(taxable_amount), 0) as taxable,
                    COALESCE(SUM(cgst_amount), 0) as cgst,
                    COALESCE(SUM(sgst_amount), 0) as sgst,
                    COALESCE(SUM(igst_amount), 0) as igst,
                    COALESCE(SUM(total_tax_amount), 0) as total_tax
             FROM `sales`
             WHERE `company_id` = :comp_id AND `invoice_date` BETWEEN :st AND :en AND `status` = 'active'
               AND COALESCE(`gst_regime`, 'regular') != 'composition'",
            ['comp_id' => $companyId, 'st' => $startDate, 'en' => $endDate]
        );

        // 4. Eligible Input Tax Credit (strictly excludes ITC-ineligible / Composition purchases!)
        $inwardItc = $db->fetchOne(
            "SELECT COALESCE(SUM(taxable_amount), 0) as taxable,
                    COALESCE(SUM(cgst_amount), 0) as cgst,
                    COALESCE(SUM(sgst_amount), 0) as sgst,
                    COALESCE(SUM(igst_amount), 0) as igst,
                    COALESCE(SUM(total_tax_amount), 0) as total_tax
             FROM `purchases`
             WHERE `company_id` = :comp_id AND `purchase_date` BETWEEN :st AND :en AND `status` = 'active'
               AND COALESCE(`itc_eligible`, 1) = 1
               AND COALESCE(`gst_regime`, 'regular') != 'composition'",
            ['comp_id' => $companyId, 'st' => $startDate, 'en' => $endDate]
        );

        $this->view('reports.gst.gstr3b', [
            'pageTitle' => 'GSTR-3B Tax Summary Report',
            'outward' => $outward,
            'inwardItc' => $inwardItc,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'isCompositionCompany' => GstCompositionService::isCompositionCompany((int)$companyId),
        ]);
    }

    /**
     * Unified GST Composition Scheme Working Reports (all 10 statutory working views).
     */
    public function composition(): void
    {
        $companyId = (int)Session::getCompanyId();
        $db = Database::getInstance();
        GstCompositionService::ensureSchema();

        $financialYears = $db->fetchAll(
            "SELECT * FROM `financial_years` WHERE `company_id` = :cid ORDER BY `start_date` DESC, `id` DESC",
            ['cid' => $companyId]
        );
        $fyId = (int)$this->request->input('fy_id', Session::getFinancialYearId() ?: 0);
        if ($fyId <= 0 && !empty($financialYears)) {
            $fyId = (int)$financialYears[0]['id'];
        }

        $reportType = strtolower(trim((string)$this->request->input('tab', 'cmp08')));
        if (!array_key_exists($reportType, self::COMPOSITION_REPORT_TABS)) {
            $reportType = 'cmp08';
        }

        $quarter = strtoupper(trim((string)$this->request->input('quarter', $this->currentIndianQuarter())));
        if (!in_array($quarter, ['Q1', 'Q2', 'Q3', 'Q4'], true)) {
            $quarter = 'Q1';
        }

        $fyRange = GstCompositionService::getQuarterDateRange($companyId, $fyId, 'ANNUAL');
        $startDate = parseDateToDb($this->request->input('start_date')) ?: $fyRange['from'];
        $endDate = parseDateToDb($this->request->input('end_date')) ?: $fyRange['to'];

        $config = GstCompositionService::getCompanyConfig($companyId, true);
        $reportData = GstCompositionService::getReportData($companyId, $fyId, $reportType, [
            'quarter' => $quarter,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $this->view('reports.gst.composition', [
            'pageTitle' => 'GST Composition Reports — ' . self::COMPOSITION_REPORT_TABS[$reportType],
            'tabs' => self::COMPOSITION_REPORT_TABS,
            'activeTab' => $reportType,
            'financialYears' => $financialYears,
            'selectedFyId' => $fyId,
            'selectedQuarter' => $quarter,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'config' => $config,
            'reportData' => $reportData,
        ]);
    }

    /**
     * CSV / Excel Export for any of the 10 Composition GST working reports.
     */
    public function exportComposition(): void
    {
        $companyId = (int)Session::getCompanyId();
        GstCompositionService::ensureSchema();

        $fyId = (int)$this->request->input('fy_id', Session::getFinancialYearId() ?: 0);
        $reportType = strtolower(trim((string)$this->request->input('tab', 'cmp08')));
        if (!array_key_exists($reportType, self::COMPOSITION_REPORT_TABS)) {
            $reportType = 'cmp08';
        }
        $quarter = strtoupper(trim((string)$this->request->input('quarter', $this->currentIndianQuarter())));
        $fyRange = GstCompositionService::getQuarterDateRange($companyId, $fyId, 'ANNUAL');
        $startDate = parseDateToDb($this->request->input('start_date')) ?: $fyRange['from'];
        $endDate = parseDateToDb($this->request->input('end_date')) ?: $fyRange['to'];

        $data = GstCompositionService::getReportData($companyId, $fyId, $reportType, [
            'quarter' => $quarter,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

        $filename = "myslip_composition_{$reportType}_" . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        switch ($reportType) {
            case 'turnover_summary':
                fputcsv($out, ['Invoice #', 'Date', 'Customer', 'Place of Supply', 'Supply Classification', 'E-Commerce', 'Net Turnover (INR)', 'Grand Total (INR)']);
                foreach ($data['invoices'] ?? [] as $row) {
                    fputcsv($out, [
                        $row['invoice_number'], $row['invoice_date'], $row['customer_name'], $row['place_of_supply'],
                        GstCompositionService::SUPPLY_CLASSIFICATIONS[$row['supply_classification']] ?? $row['supply_classification'],
                        !empty($row['is_ecommerce_supply']) ? 'Yes' : 'No',
                        number_format((float)$row['taxable_amount'], 2, '.', ''),
                        number_format((float)$row['grand_total'], 2, '.', ''),
                    ]);
                }
                break;

            case 'category_turnover':
                fputcsv($out, ['Supply Classification', 'Bills Count', 'Gross Amount', 'Discount', 'Net Turnover', 'Grand Total']);
                foreach ($data['rows'] ?? [] as $row) {
                    fputcsv($out, [
                        GstCompositionService::SUPPLY_CLASSIFICATIONS[$row['supply_classification']] ?? $row['supply_classification'],
                        (int)$row['invoice_count'],
                        number_format((float)$row['gross_amount'], 2, '.', ''),
                        number_format((float)$row['discount_amount'], 2, '.', ''),
                        number_format((float)$row['net_turnover'], 2, '.', ''),
                        number_format((float)$row['grand_total'], 2, '.', ''),
                    ]);
                }
                break;

            case 'quarterly_liability':
                fputcsv($out, ['Quarter', 'Period', 'Total State Turnover', 'Taxable Supplies', 'Liable Turnover', 'Rate %', 'CGST', 'SGST', 'Composition Tax', 'RCM Tax', 'Total Payable', 'Paid', 'Balance']);
                foreach ($data['quarters'] ?? [] as $q) {
                    fputcsv($out, [
                        $q['quarter'], $q['quarter_label'],
                        number_format((float)$q['total_state_turnover'], 2, '.', ''),
                        number_format((float)$q['taxable_supplies'], 2, '.', ''),
                        number_format((float)$q['liable_turnover'], 2, '.', ''),
                        number_format((float)$q['total_rate'], 2, '.', ''),
                        number_format((float)$q['cgst_liability'], 2, '.', ''),
                        number_format((float)$q['sgst_liability'], 2, '.', ''),
                        number_format((float)$q['composition_tax_total'], 2, '.', ''),
                        number_format((float)$q['rcm_tax_total'], 2, '.', ''),
                        number_format((float)$q['total_tax_payable'], 2, '.', ''),
                        number_format((float)$q['amount_paid'], 2, '.', ''),
                        number_format((float)$q['balance_payable'], 2, '.', ''),
                    ]);
                }
                break;

            case 'cmp08':
                $c = $data['calc'] ?? [];
                fputcsv($out, ['CMP-08 Working Item', 'Period', 'Taxable / Base Value', 'CGST', 'SGST', 'IGST', 'Total Tax']);
                fputcsv($out, ['1. Outward Supplies (incl. exempt)', $data['quarter_label'] ?? $quarter, number_format((float)($c['liable_turnover'] ?? 0), 2, '.', ''), number_format((float)($c['cgst_liability'] ?? 0), 2, '.', ''), number_format((float)($c['sgst_liability'] ?? 0), 2, '.', ''), '0.00', number_format((float)($c['composition_tax_total'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['2. Inward Supplies attracting Reverse Charge (RCM)', $data['quarter_label'] ?? $quarter, number_format((float)($c['rcm_taxable'] ?? 0), 2, '.', ''), number_format((float)($c['rcm_cgst'] ?? 0), 2, '.', ''), number_format((float)($c['rcm_sgst'] ?? 0), 2, '.', ''), number_format((float)($c['rcm_igst'] ?? 0), 2, '.', ''), number_format((float)($c['rcm_tax_total'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['3. Total Tax Payable (1 + 2)', $data['quarter_label'] ?? $quarter, '', number_format((float)(($c['cgst_liability'] ?? 0) + ($c['rcm_cgst'] ?? 0)), 2, '.', ''), number_format((float)(($c['sgst_liability'] ?? 0) + ($c['rcm_sgst'] ?? 0)), 2, '.', ''), number_format((float)($c['rcm_igst'] ?? 0), 2, '.', ''), number_format((float)($c['total_tax_payable'] ?? 0), 2, '.', '')]);
                break;

            case 'gstr4':
                fputcsv($out, ['Section', 'Quarter / Supplier Type', 'Taxable / Liable Value', 'CGST', 'SGST', 'IGST', 'Total Tax / Value']);
                foreach ($data['quarters'] ?? [] as $q) {
                    fputcsv($out, ['Outward (Table 6)', $q['quarter_label'], number_format((float)$q['liable_turnover'], 2, '.', ''), number_format((float)$q['cgst_liability'], 2, '.', ''), number_format((float)$q['sgst_liability'], 2, '.', ''), '0.00', number_format((float)$q['composition_tax_total'], 2, '.', '')]);
                }
                foreach ($data['inward_summary'] ?? [] as $inw) {
                    fputcsv($out, ['Inward (Table 4A/4B)', $inw['supplier_type'] . (!empty($inw['is_reverse_charge']) ? ' (RCM)' : ''), number_format((float)$inw['taxable_value'], 2, '.', ''), number_format((float)$inw['cgst_amount'], 2, '.', ''), number_format((float)$inw['sgst_amount'], 2, '.', ''), number_format((float)$inw['igst_amount'], 2, '.', ''), number_format((float)$inw['grand_total'], 2, '.', '')]);
                }
                break;

            case 'purchase_no_itc':
                fputcsv($out, ['Purchase #', 'Supplier Inv #', 'Date', 'Vendor', 'Vendor GSTIN', 'State', 'Taxable', 'CGST', 'SGST', 'IGST', 'Non-Creditable GST', 'Landed Total', 'RCM']);
                foreach ($data['rows'] ?? [] as $row) {
                    fputcsv($out, [
                        $row['purchase_number'], $row['supplier_invoice_number'], $row['purchase_date'], $row['vendor_name'],
                        $row['vendor_gstin'] ?: 'Unregistered', $row['vendor_state'],
                        number_format((float)$row['taxable_amount'], 2, '.', ''),
                        number_format((float)$row['cgst_amount'], 2, '.', ''),
                        number_format((float)$row['sgst_amount'], 2, '.', ''),
                        number_format((float)$row['igst_amount'], 2, '.', ''),
                        number_format((float)$row['total_tax_amount'], 2, '.', ''),
                        number_format((float)$row['grand_total'], 2, '.', ''),
                        !empty($row['is_reverse_charge']) ? 'Yes' : 'No',
                    ]);
                }
                break;

            case 'reverse_charge':
                fputcsv($out, ['Purchase #', 'Supplier Inv #', 'Date', 'Vendor', 'Vendor GSTIN', 'Taxable', 'CGST', 'SGST', 'IGST', 'RCM Payable']);
                foreach ($data['rows'] ?? [] as $row) {
                    $rcmPay = (float)$row['rcm_tax_amount'] > 0 ? (float)$row['rcm_tax_amount'] : (float)$row['total_tax_amount'];
                    fputcsv($out, [
                        $row['purchase_number'], $row['supplier_invoice_number'], $row['purchase_date'], $row['vendor_name'],
                        $row['vendor_gstin'] ?: 'Unregistered',
                        number_format((float)$row['taxable_amount'], 2, '.', ''),
                        number_format((float)$row['cgst_amount'], 2, '.', ''),
                        number_format((float)$row['sgst_amount'], 2, '.', ''),
                        number_format((float)$row['igst_amount'], 2, '.', ''),
                        number_format($rcmPay, 2, '.', ''),
                    ]);
                }
                break;

            case 'payment_history':
                fputcsv($out, ['Quarter', 'Payment Date', 'Challan / CPIN', 'ARN', 'Mode', 'CGST', 'SGST', 'RCM Total', 'Interest/Late Fee', 'Total Paid', 'Status']);
                foreach ($data['rows'] ?? [] as $row) {
                    $rcmTot = (float)$row['rcm_igst_paid'] + (float)$row['rcm_cgst_paid'] + (float)$row['rcm_sgst_paid'];
                    fputcsv($out, [
                        $row['quarter'], $row['payment_date'], $row['challan_no'], $row['arn_no'], strtoupper($row['payment_mode']),
                        number_format((float)$row['cgst_paid'], 2, '.', ''),
                        number_format((float)$row['sgst_paid'], 2, '.', ''),
                        number_format($rcmTot, 2, '.', ''),
                        number_format((float)$row['interest_late_fee'], 2, '.', ''),
                        number_format((float)$row['total_paid'], 2, '.', ''),
                        strtoupper($row['status']),
                    ]);
                }
                break;

            case 'eligibility_turnover':
                $ev = $data['eval'] ?? [];
                fputcsv($out, ['Metric', 'Value']);
                fputcsv($out, ['Eligibility Status', strtoupper((string)($ev['status'] ?? 'eligible'))]);
                fputcsv($out, ['Statutory Threshold (PAN Level)', number_format((float)($ev['threshold'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Previous FY PAN Turnover', number_format((float)($ev['prev_fy_pan_turnover'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Current FY Company Turnover', number_format((float)($ev['curr_fy_company_turnover'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Current FY PAN Aggregate Turnover', number_format((float)($ev['curr_fy_pan_turnover'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Remaining Headroom', number_format((float)($ev['remaining_headroom'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Sec 10(1) Ancillary Services Used', number_format((float)($ev['curr_fy_ancillary_services'] ?? 0), 2, '.', '')]);
                fputcsv($out, ['Sec 10(1) Ancillary Services Cap', number_format((float)($ev['mixed_service_limit'] ?? 0), 2, '.', '')]);
                break;

            case 'transitions':
                fputcsv($out, ['Effective Date', 'From Scheme', 'To Scheme', 'New Category', 'Form', 'Portal Ref / ARN', 'Opening Stock', 'ITC-03 Reversal', 'Posted', 'Remarks']);
                foreach ($data['rows'] ?? [] as $row) {
                    fputcsv($out, [
                        $row['effective_date'], strtoupper($row['previous_type']), strtoupper($row['new_type']),
                        $row['new_category'] ? (GstCompositionService::CATEGORY_LABELS[$row['new_category']] ?? $row['new_category']) : '-',
                        $row['compliance_form'], $row['portal_reference'],
                        number_format((float)$row['opening_stock_value'], 2, '.', ''),
                        number_format((float)$row['itc_reversal_amount'], 2, '.', ''),
                        !empty($row['itc_reversal_posted']) ? 'Yes' : 'No',
                        $row['remarks'],
                    ]);
                }
                break;
        }

        fclose($out);
        exit;
    }

    public function recordCompositionPayment(): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $fyId = (int)$this->request->input('financial_year_id', Session::getFinancialYearId() ?: 0);
        $userId = (int)Session::getUserId();

        try {
            $payId = GstCompositionService::recordCompositionPayment($companyId, $fyId, $userId, $this->request->all());
            $this->flash('success', "CMP-08 / Composition Tax payment #{$payId} recorded and posted to accounting ledgers.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $q = urlencode((string)$this->request->input('quarter', 'Q1'));
        $this->redirect("/reports/gst/composition?tab=payment_history&fy_id={$fyId}&quarter={$q}");
    }

    public function cancelCompositionPayment(int $id): void
    {
        $this->validateCsrf();
        $companyId = (int)Session::getCompanyId();
        $userId = (int)Session::getUserId();

        try {
            GstCompositionService::cancelCompositionPayment($companyId, $id, $userId);
            $this->flash('success', "Composition Tax payment #{$id} reversed and accounting entry cancelled.");
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }

        $this->redirect('/reports/gst/composition?tab=payment_history');
    }

    private function currentIndianQuarter(): string
    {
        $m = (int)date('n');
        if ($m >= 4 && $m <= 6) return 'Q1';
        if ($m >= 7 && $m <= 9) return 'Q2';
        if ($m >= 10 && $m <= 12) return 'Q3';
        return 'Q4';
    }
}
