<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Core\Session;
use App\Services\PermissionService;
use App\Services\RazorpayService;

/**
 * Razorpay Payment Gateway Controller
 *
 * Handles:
 *  - POST /razorpay/order/subscription/{id}  (Subscription Plan Upgrade & Renewal)
 *  - POST /razorpay/order/bill-design/{id}   (Paid Bill Design Purchase & Auto-Unlock)
 *  - POST /razorpay/verify                   (HMAC-SHA256 + Server API Verification & Fulfillment)
 *  - POST /api/webhooks/razorpay             (Public HMAC-Signed Razorpay Webhook)
 */
class RazorpayController extends Controller
{
    /**
     * Validate CSRF token for JSON/AJAX endpoints without redirecting
     */
    private function validateJsonCsrf(): bool
    {
        $token = (string)($this->request->input('_token') ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if (!Security::validateCsrfToken($token)) {
            $this->jsonError('Invalid or expired security token. Please refresh the page and try again.', [], 419);
            return false;
        }
        return true;
    }

    /**
     * Create a Razorpay Order for Subscription Plan Upgrade or Renewal
     */
    public function createSubscriptionOrder(int $planId): void
    {
        if (!$this->validateJsonCsrf()) {
            return;
        }

        $companyId = (int)Session::getCompanyId();
        $userId = (int)Session::getUserId();

        if ($companyId <= 0 || $userId <= 0) {
            $this->jsonError('Please sign in to continue.', [], 401);
            return;
        }

        $company = Database::getInstance()->fetchOne("SELECT `status` FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $isCompanySuspended = ($company && !in_array($company['status'] ?? 'active', ['active', 'trial'], true));

        // Active companies require settings.manage_subscription; suspended companies may pay to reactivate
        if (!$isCompanySuspended && !PermissionService::can(null, 'settings.manage_subscription')) {
            $this->jsonError('You do not have permission to manage company subscriptions.', [], 403);
            return;
        }

        try {
            $orderPayload = RazorpayService::createSubscriptionOrder($companyId, $userId, $planId);
            $this->jsonSuccess('Razorpay subscription order created.', $orderPayload);
        } catch (\Throwable $e) {
            error_log('Razorpay subscription order error: ' . $e->getMessage());
            $this->jsonError($e->getMessage(), [], 400);
        }
    }

    /**
     * Create a Razorpay Order for Purchasing a Paid Bill Design Template
     */
    public function createBillDesignOrder(int $templateId): void
    {
        if (!$this->validateJsonCsrf()) {
            return;
        }

        $companyId = (int)Session::getCompanyId();
        $userId = (int)Session::getUserId();

        if ($companyId <= 0 || $userId <= 0) {
            $this->jsonError('Please sign in to continue.', [], 401);
            return;
        }

        if (!PermissionService::can(null, 'settings.manage_bill_designs')) {
            $this->jsonError('You do not have permission to purchase or manage bill designs.', [], 403);
            return;
        }

        try {
            $orderPayload = RazorpayService::createBillDesignOrder($companyId, $userId, $templateId);
            $this->jsonSuccess('Razorpay bill design order created.', $orderPayload);
        } catch (\Throwable $e) {
            error_log('Razorpay bill design order error: ' . $e->getMessage());
            $this->jsonError($e->getMessage(), [], 400);
        }
    }

    /**
     * Verify Razorpay Checkout signature + Payment status and atomically fulfill purchase
     */
    public function verifyPayment(): void
    {
        if (!$this->validateJsonCsrf()) {
            return;
        }

        $companyId = (int)Session::getCompanyId();
        $userId = (int)Session::getUserId();

        if ($companyId <= 0 || $userId <= 0) {
            $this->jsonError('Session expired. If payment was debited, it will auto-activate via webhook shortly.', [], 401);
            return;
        }

        $orderId = trim((string)$this->request->input('razorpay_order_id', ''));
        $paymentId = trim((string)$this->request->input('razorpay_payment_id', ''));
        $signature = trim((string)$this->request->input('razorpay_signature', ''));

        try {
            $result = RazorpayService::verifyAndFulfillCheckout($companyId, $userId, $orderId, $paymentId, $signature);

            $flashMessage = $result['message'] ?? 'Payment verified and activated successfully!';
            if (!empty($result['already_fulfilled'])) {
                $flashMessage = ($result['payment_type'] === 'bill_design')
                    ? 'Payment confirmed! Your bill design is unlocked and active.'
                    : 'Payment confirmed! Your subscription is active.';
                $result['redirect_url'] = ($result['payment_type'] === 'bill_design')
                    ? '/settings/bill-designs'
                    : '/subscription/plans#payment-history';
            }

            $this->flash('success', $flashMessage);
            $this->jsonSuccess($flashMessage, $result);
        } catch (\Throwable $e) {
            error_log('Razorpay verification error: ' . $e->getMessage());
            $this->jsonError($e->getMessage(), [], 400);
        }
    }

    /**
     * Public Razorpay Webhook Endpoint (POST /api/webhooks/razorpay)
     * Verified strictly via X-Razorpay-Signature HMAC-SHA256 using configured Webhook Secret.
     */
    public function webhook(): void
    {
        $rawBody = (string)file_get_contents('php://input');
        $signature = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');

        if ($rawBody === '' || $signature === '') {
            $this->jsonError('Missing webhook payload or signature header.', [], 400);
            return;
        }

        try {
            $result = RazorpayService::handleWebhook($rawBody, $signature);
            $this->jsonSuccess('Webhook processed.', $result, 200);
        } catch (\Throwable $e) {
            error_log('Razorpay webhook error: ' . $e->getMessage());
            $this->jsonError($e->getMessage(), [], 400);
        }
    }
}
