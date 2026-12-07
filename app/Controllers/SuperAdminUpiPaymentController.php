<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Security;
use App\Core\Session;
use App\Core\Database;
use App\Models\AuditLog;
use App\Models\SubscriptionPaymentSetting;
use App\Models\SubscriptionPaymentRequest;
use App\Services\QrCodeService;
use App\Services\RazorpayService;
use App\Services\UpiPaymentService;

class SuperAdminUpiPaymentController extends Controller
{
    private SubscriptionPaymentSetting $settingModel;
    private SubscriptionPaymentRequest $requestModel;

    public function __construct()
    {
        parent::__construct();
        $this->settingModel = new SubscriptionPaymentSetting();
        $this->requestModel = new SubscriptionPaymentRequest();
    }

    /**
     * Ensure UPI & Razorpay payment tables/columns exist (self-healing if deployed without manual migration click)
     */
    private function ensureUpiTablesExist(): void
    {
        try {
            $db = Database::getInstance();
            $cnt = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('subscription_payment_settings', 'subscription_payment_requests')"
            );
            $hasRzp = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'subscription_payment_settings'
                   AND COLUMN_NAME = 'razorpay_enabled'"
            );
            if ($cnt < 2 || $hasRzp === 0) {
                \App\Services\UpiSubscriptionMigrationService::run();
            }
        } catch (\Throwable $e) {
            // Ignore check error; downstream handler will report clearly
        }
    }

    /**
     * Build public Razorpay Webhook URL for display in Super Admin settings
     */
    private function getWebhookUrl(): string
    {
        $config = require __DIR__ . '/../Config/app.php';
        $appUrl = rtrim((string)($config['url'] ?? ''), '/');
        if ($appUrl !== '' && !str_contains($appUrl, 'localhost')) {
            return $appUrl . '/api/webhooks/razorpay';
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'myslip.in';
        return $scheme . '://' . $host . url('/api/webhooks/razorpay');
    }

    /**
     * Phase 2: Super Admin Subscription Payment Settings -> Razorpay + UPI QR Settings
     */
    public function upiSettings(): void
    {
        $this->ensureUpiTablesExist();
        $settings = $this->settingModel->getSettings();
        $razorpayConfig = $this->settingModel->getRazorpayConfig();
        $previewUri = '';
        $previewQrSvg = '';

        if (!empty($settings['upi_id']) && UpiPaymentService::validateUpiId((string)$settings['upi_id'])) {
            try {
                $previewUri = UpiPaymentService::buildUpiUri(
                    (string)$settings['upi_id'],
                    (string)($settings['payee_name'] ?: 'MYSLIP.IN'),
                    1999.00,
                    'MYSLIP-PREVIEW-001',
                    'MYSLIP Subscription Preview'
                );
                $previewQrSvg = QrCodeService::generateSvg($previewUri, 210);
            } catch (\Throwable $e) {
                error_log('UPI QR preview warning: ' . $e->getMessage());
            }
        }

        $this->view('superadmin.upi_settings', [
            'pageTitle' => 'Payment Gateway & UPI QR Settings',
            'settings' => $settings,
            'razorpayConfig' => $razorpayConfig,
            'hasRazorpaySecret' => !empty($razorpayConfig['key_secret']),
            'hasWebhookSecret' => !empty($razorpayConfig['webhook_secret']),
            'webhookUrl' => $this->getWebhookUrl(),
            'previewUri' => $previewUri,
            'previewQrSvg' => $previewQrSvg,
        ], 'superadmin');
    }

    /**
     * Save Razorpay Payment Gateway Settings (Live / Test)
     */
    public function saveRazorpaySettings(): void
    {
        $this->validateCsrf();

        $enabled = !empty($this->request->input('razorpay_enabled'));
        $keyId = trim((string)$this->request->input('razorpay_key_id', ''));
        $keySecret = trim((string)$this->request->input('razorpay_key_secret', ''));
        $webhookSecret = trim((string)$this->request->input('razorpay_webhook_secret', ''));

        $this->ensureUpiTablesExist();
        $existing = $this->settingModel->getSettings();
        $effectiveSecret = $keySecret !== '' ? $keySecret : trim((string)($existing['razorpay_key_secret'] ?? ''));

        if ($enabled && ($keyId === '' || $effectiveSecret === '')) {
            $this->flash('danger', 'Please enter both Razorpay Key ID and Key Secret before enabling Razorpay.');
            $this->redirect('/sakadmin/subscription-settings/upi');
            return;
        }

        if ($keyId !== '' && !preg_match('/^rzp_(live|test)_[A-Za-z0-9]+$/', $keyId)) {
            $this->flash('danger', 'Invalid Razorpay Key ID format. It must start with rzp_live_ or rzp_test_.');
            $this->redirect('/sakadmin/subscription-settings/upi');
            return;
        }

        $mode = str_starts_with($keyId, 'rzp_test_') ? 'test' : 'live';

        try {
            $this->settingModel->saveRazorpaySettings([
                'razorpay_enabled' => $enabled ? 1 : 0,
                'razorpay_mode' => $mode,
                'razorpay_key_id' => $keyId,
                'razorpay_key_secret' => $keySecret,
                'razorpay_webhook_secret' => $webhookSecret,
            ], Session::getUserId());

            try {
                AuditLog::log('Super Admin Razorpay Settings Updated', 'SuperAdmin', null, [
                    'razorpay_enabled' => $enabled,
                    'razorpay_mode' => $mode,
                    'key_id' => $keyId,
                    'secret_updated' => ($keySecret !== ''),
                    'webhook_secret_updated' => ($webhookSecret !== ''),
                ]);
            } catch (\Throwable $ae) {
                error_log('Razorpay Settings AuditLog warning: ' . $ae->getMessage());
            }

            $this->flash('success', 'Razorpay payment gateway settings saved successfully (' . strtoupper($mode) . ' mode).');
        } catch (\Throwable $e) {
            error_log('Failed to save Razorpay settings: ' . $e->getMessage());
            $this->flash('danger', 'Failed to save Razorpay settings: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/subscription-settings/upi');
    }

    /**
     * AJAX Read-Only Razorpay API Connection Test
     */
    public function testRazorpayConnection(): void
    {
        $token = (string)($this->request->input('_token') ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired session token. Please refresh and try again.', [], 419);
            return;
        }

        $this->ensureUpiTablesExist();
        $keyId = trim((string)$this->request->input('razorpay_key_id', ''));
        $keySecret = trim((string)$this->request->input('razorpay_key_secret', ''));

        try {
            $res = RazorpayService::testConnection($keyId !== '' ? $keyId : null, $keySecret !== '' ? $keySecret : null);
            $modeLabel = strtoupper($res['mode']);
            $this->jsonSuccess("Connected to Razorpay {$modeLabel} API successfully!", $res);
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage(), [], 400);
        }
    }

    /**
     * Save Super Admin UPI QR Settings
     */
    public function saveUpiSettings(): void
    {
        $this->validateCsrf();

        $upiEnabled = !empty($this->request->input('upi_enabled'));
        $upiId = trim((string)$this->request->input('upi_id', ''));
        $payeeName = trim((string)$this->request->input('payee_name', 'MYSLIP.IN'));
        $instructions = trim((string)$this->request->input('payment_instructions', ''));
        $supportWhatsapp = preg_replace('/[^0-9+]/', '', trim((string)$this->request->input('support_whatsapp', '')));

        if ($upiEnabled && $upiId === '') {
            $this->flash('danger', 'Please enter a valid UPI ID / VPA before enabling UPI QR payments.');
            $this->redirect('/sakadmin/subscription-settings/upi');
            return;
        }

        if ($upiId !== '' && !UpiPaymentService::validateUpiId($upiId)) {
            $this->flash('danger', 'Invalid UPI ID format. Example: businessname@okhdfcbank or myslip@icici');
            $this->redirect('/sakadmin/subscription-settings/upi');
            return;
        }

        if ($payeeName === '') {
            $payeeName = 'MYSLIP.IN';
        }

        try {
            $this->ensureUpiTablesExist();
            $this->settingModel->saveSettings([
                'upi_enabled' => $upiEnabled ? 1 : 0,
                'upi_id' => $upiId,
                'payee_name' => $payeeName,
                'payment_instructions' => $instructions,
                'support_whatsapp' => $supportWhatsapp,
            ], Session::getUserId());

            try {
                AuditLog::log('Super Admin UPI Settings Updated', 'SuperAdmin', null, [
                    'upi_enabled' => $upiEnabled,
                    'upi_id' => $upiId,
                    'payee_name' => $payeeName
                ]);
            } catch (\Throwable $ae) {
                error_log('UPI Settings AuditLog warning: ' . $ae->getMessage());
            }

            $this->flash('success', 'Subscription UPI QR payment settings saved successfully.');
        } catch (\Throwable $e) {
            error_log('Failed to save UPI settings: ' . $e->getMessage());
            $this->flash('danger', 'Failed to save UPI settings: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/subscription-settings/upi');
    }

    /**
     * Live AJAX QR Code Preview for Super Admin UPI Settings
     */
    public function previewQr(): void
    {
        $upiId = trim((string)$this->request->input('upi_id', ''));
        $payeeName = trim((string)$this->request->input('payee_name', 'MYSLIP.IN')) ?: 'MYSLIP.IN';
        $amount = max(1.00, (float)$this->request->input('amount', 1999.00));

        if (!UpiPaymentService::validateUpiId($upiId)) {
            $this->jsonError('Enter a valid UPI ID (e.g., merchant@okaxis) to generate a live QR preview.', [], 422);
            return;
        }

        $uri = UpiPaymentService::buildUpiUri($upiId, $payeeName, $amount, 'MYSLIP-PREVIEW-001', 'MYSLIP Subscription Preview');
        $svg = QrCodeService::generateSvg($uri, 210);

        $this->jsonSuccess('QR preview generated.', [
            'upi_uri' => $uri,
            'qr_svg' => $svg,
        ]);
    }

    /**
     * Phase 5: Super Admin Payment Verification Queue + Razorpay Online Transactions Ledger
     */
    public function payments(): void
    {
        $this->ensureUpiTablesExist();
        $activeTab = trim((string)$this->request->input('tab', 'upi'));
        if (!in_array($activeTab, ['upi', 'razorpay'], true)) {
            $activeTab = 'upi';
        }

        $statusFilter = trim((string)$this->request->input('status', ''));
        $search = trim((string)$this->request->input('search', ''));
        $rzpType = trim((string)$this->request->input('rzp_type', ''));
        $rzpStatus = trim((string)$this->request->input('rzp_status', ''));

        $requests = $this->requestModel->getAdminQueue($statusFilter !== '' ? $statusFilter : null, $search !== '' ? $search : null);
        $razorpayTransactions = RazorpayService::getAdminTransactions(
            $rzpType !== '' ? $rzpType : null,
            $rzpStatus !== '' ? $rzpStatus : null,
            $activeTab === 'razorpay' && $search !== '' ? $search : null
        );

        $db = Database::getInstance();
        $counts = [
            'all' => (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `status` != 'INITIATED'"),
            'PENDING_VERIFICATION' => (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `status` = 'PENDING_VERIFICATION'"),
            'APPROVED' => (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `status` = 'APPROVED'"),
            'REJECTED' => (int)$db->fetchValue("SELECT COUNT(*) FROM `subscription_payment_requests` WHERE `status` = 'REJECTED'"),
        ];

        $rzpCounts = ['all' => 0, 'success' => 0, 'pending' => 0, 'subscription' => 0, 'bill_design' => 0, 'total_revenue' => 0.0];
        try {
            $rzpCounts['all'] = (int)$db->fetchValue("SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay'");
            $rzpCounts['success'] = (int)$db->fetchValue("SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay' AND `status` = 'success'");
            $rzpCounts['pending'] = (int)$db->fetchValue("SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay' AND `status` = 'pending'");
            $rzpCounts['subscription'] = (int)$db->fetchValue("SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay' AND `payment_type` = 'subscription' AND `status` = 'success'");
            $rzpCounts['bill_design'] = (int)$db->fetchValue("SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay' AND `payment_type` = 'bill_design' AND `status` = 'success'");
            $rzpCounts['total_revenue'] = (float)$db->fetchValue("SELECT COALESCE(SUM(`amount`), 0) FROM `payment_gateway_transactions` WHERE `gateway` = 'razorpay' AND `status` = 'success'");
        } catch (\Throwable $e) {
            // Silent
        }

        $this->view('superadmin.subscription_payments', [
            'pageTitle' => 'Online & UPI Payments Management',
            'activeTab' => $activeTab,
            'requests' => $requests,
            'counts' => $counts,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'razorpayTransactions' => $razorpayTransactions,
            'rzpCounts' => $rzpCounts,
            'rzpType' => $rzpType,
            'rzpStatus' => $rzpStatus,
        ], 'superadmin');
    }

    /**
     * Stream private proof attachment strictly to authenticated Super Admin
     */
    public function viewProof(int $id): void
    {
        $req = $this->requestModel->findDetailedById($id);
        if (!$req || empty($req['proof_file_path'])) {
            \App\Core\Response::abort(404, 'Payment proof attachment not found.');
        }

        UpiPaymentService::streamProofFile($req);
    }

    /**
     * Phase 6: Approve payment request & atomically activate subscription
     */
    public function approve(int $id): void
    {
        $this->validateCsrf();

        $confirmed = $this->request->input('confirmed_received');
        if ($confirmed !== '1' && $confirmed !== 1 && $confirmed !== 'on') {
            $this->flash('danger', 'Please confirm that the payment was actually received in your configured UPI bank account before approving.');
            $this->redirect('/sakadmin/subscription-payments');
            return;
        }

        $adminRemarks = trim((string)$this->request->input('admin_remarks', ''));

        try {
            $result = UpiPaymentService::approvePaymentRequest($id, (int)Session::getUserId(), $adminRemarks);
            $this->flash(
                'success',
                "Payment approved! Plan [{$result['plan_name']}] activated for [{$result['company_name']}] (UTR: {$result['utr_number']})."
            );
        } catch (\Throwable $e) {
            $this->flash('danger', 'Approval blocked: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/subscription-payments');
    }

    /**
     * Phase 5: Reject payment request with reason displayed to company user
     */
    public function reject(int $id): void
    {
        $this->validateCsrf();

        $rejectionReason = trim((string)$this->request->input('rejection_reason', ''));
        $adminRemarks = trim((string)$this->request->input('admin_remarks', ''));

        try {
            $result = UpiPaymentService::rejectPaymentRequest($id, (int)Session::getUserId(), $rejectionReason, $adminRemarks);
            $this->flash('warning', "Payment request [{$result['payment_reference']}] rejected. The company can review your reason and submit a new payment request.");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Rejection failed: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/subscription-payments');
    }
}
