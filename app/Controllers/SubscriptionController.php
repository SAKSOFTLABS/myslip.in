<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Database;
use App\Models\Subscription;
use App\Models\Plan;
use App\Models\AuditLog;
use App\Models\SubscriptionPaymentSetting;
use App\Models\SubscriptionPaymentRequest;
use App\Services\SubscriptionEngine;
use App\Services\UpiPaymentService;
use App\Services\PermissionService;
use App\Middleware\PermissionMiddleware;

class SubscriptionController extends Controller
{
    private Subscription $subscriptionModel;
    private Plan $planModel;
    private SubscriptionPaymentSetting $upiSettingModel;
    private SubscriptionPaymentRequest $paymentRequestModel;

    public function __construct()
    {
        parent::__construct();
        $this->subscriptionModel = new Subscription();
        $this->planModel = new Plan();
        $this->upiSettingModel = new SubscriptionPaymentSetting();
        $this->paymentRequestModel = new SubscriptionPaymentRequest();
    }

    public function index(): void
    {
        $companyId = Session::getCompanyId();
        $company = Database::getInstance()->fetchOne("SELECT * FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $isCompanySuspended = ($company && !in_array($company['status'] ?? 'active', ['active', 'trial'], true));

        // For active companies, enforce settings.manage_subscription permission; suspended companies can always view plans/notice
        if (!$isCompanySuspended && !PermissionService::can(null, 'settings.manage_subscription')) {
            PermissionMiddleware::deny($this->request, 'You do not have permission to access subscription settings (settings.manage_subscription).');
        }

        $sub = SubscriptionEngine::getCompanySubscription($companyId);
        $plans = $this->planModel->all(['status' => 'active'], 'price ASC');
        $daysRemaining = SubscriptionEngine::getDaysRemaining($sub);

        $upiSettings = $this->upiSettingModel->getSettings();
        $upiAvailable = $this->upiSettingModel->isUpiAvailable();
        $razorpayAvailable = $this->upiSettingModel->isRazorpayAvailable();
        $razorpayConfig = $this->upiSettingModel->getRazorpayConfig();
        $paymentHistory = $this->paymentRequestModel->getCombinedPaymentHistoryForCompany($companyId);

        $this->view('subscription.index', [
            'pageTitle' => 'Subscription & SaaS Plans',
            'company' => $company,
            'isCompanySuspended' => $isCompanySuspended,
            'subscription' => $sub,
            'plans' => $plans,
            'daysRemaining' => $daysRemaining,
            'upiAvailable' => $upiAvailable,
            'upiSettings' => $upiSettings,
            'razorpayAvailable' => $razorpayAvailable,
            'razorpayMode' => $razorpayConfig['mode'] ?? 'live',
            'paymentHistory' => $paymentHistory,
        ]);
    }

    /**
     * Phase 3: Dynamic UPI QR Checkout page for selected subscription plan
     */
    public function upiCheckout(int $planId): void
    {
        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();

        $company = Database::getInstance()->fetchOne("SELECT * FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $isCompanySuspended = ($company && !in_array($company['status'] ?? 'active', ['active', 'trial'], true));

        if (!$isCompanySuspended && !PermissionService::can(null, 'settings.manage_subscription')) {
            PermissionMiddleware::deny($this->request, 'You do not have permission to manage company subscriptions.');
        }

        $forceNew = $this->request->input('new') === '1';

        try {
            $checkout = UpiPaymentService::initiateCheckoutRequest($companyId, (int)$userId, $planId, $forceNew);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            $this->redirect('/subscription/plans');
            return;
        }

        $this->view('subscription.upi_checkout', [
            'pageTitle' => 'Pay via UPI QR — ' . $checkout['plan']['name'],
            'company' => $company,
            'isCompanySuspended' => $isCompanySuspended,
            'plan' => $checkout['plan'],
            'paymentRequest' => $checkout['request'],
            'upiSettings' => $checkout['settings'],
            'qrSvg' => $checkout['qr_svg'],
            'alreadyPending' => $checkout['already_pending'],
        ]);
    }

    /**
     * Phase 4: Submit UTR / Transaction ID, payment date, proof screenshot, and remarks
     * Strictly creates a PENDING_VERIFICATION request — never auto-activates subscription.
     */
    public function submitUpiPayment(): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();
        $userId = Session::getUserId();

        $company = Database::getInstance()->fetchOne("SELECT `status` FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $isCompanySuspended = ($company && !in_array($company['status'] ?? 'active', ['active', 'trial'], true));

        if (!$isCompanySuspended && !PermissionService::can(null, 'settings.manage_subscription')) {
            PermissionMiddleware::deny($this->request, 'You do not have permission to submit subscription payments.');
        }

        $paymentReference = trim((string)$this->request->input('payment_reference', ''));
        $utrNumber = trim((string)$this->request->input('utr_number', ''));
        $paymentDate = parseDateToDb($this->request->input('payment_date')) ?: date('Y-m-d');
        $remarks = trim((string)$this->request->input('user_remarks', ''));
        $proofFile = $this->request->file('payment_proof');

        try {
            $submitted = UpiPaymentService::submitPaymentProof(
                $companyId,
                (int)$userId,
                $paymentReference,
                $utrNumber,
                $paymentDate,
                $remarks,
                $proofFile
            );
            $this->flash(
                'success',
                "Payment submitted for verification (Ref: {$submitted['payment_reference']}, UTR: {$submitted['utr_number']}). Your subscription will be activated once verified by our Super Admin team."
            );
            $this->redirect('/subscription/plans#payment-history');
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
            // Return to checkout for the same plan if possible
            $existing = $this->paymentRequestModel->findByReferenceForCompany($paymentReference, $companyId);
            if ($existing) {
                $this->redirect('/subscription/upi-checkout/' . (int)$existing['plan_id']);
            } else {
                $this->redirect('/subscription/plans');
            }
        }
    }

    /**
     * Stream payment proof strictly for the owning company user
     */
    public function viewOwnProof(int $id): void
    {
        $companyId = Session::getCompanyId();
        $req = $this->paymentRequestModel->findForCompany($id, $companyId);

        if (!$req || empty($req['proof_file_path'])) {
            \App\Core\Response::abort(404, 'Payment proof not found or access denied.');
        }

        UpiPaymentService::streamProofFile($req);
    }

    /**
     * Existing direct upgrade handler preserved for backward compatibility
     * (fixed to use authoritative SubscriptionEngine::activateSubscription pricing & duration).
     */
    public function upgrade(int $planId): void
    {
        $this->validateCsrf();
        $companyId = Session::getCompanyId();

        // Prevent suspended companies from bypassing Super Admin suspension via direct self-upgrade
        $company = Database::getInstance()->fetchOne("SELECT `status` FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        if (!Session::isSuperAdmin() && $company && !in_array($company['status'] ?? 'active', ['active', 'trial'], true)) {
            $this->flash('danger', 'Your company account is currently suspended. Please pay via UPI QR or contact support to reactivate your account.');
            $this->redirect('/subscription/plans');
            return;
        }

        $plan = $this->planModel->find($planId);
        if (!$plan) {
            $this->flash('danger', 'Selected plan does not exist.');
            $this->redirect('/subscription');
            return;
        }

        $pricing = SubscriptionEngine::calculatePlanPayable($plan);

        $db = Database::getInstance();
        $db->transaction(function () use ($companyId, $planId, $plan, $pricing) {
            SubscriptionEngine::activateSubscription($companyId, $planId, [
                'duration_days' => $pricing['duration_days'],
                'amount_paid' => $pricing['amount'],
                'payment_method' => 'upi_direct',
                'notes' => 'Upgraded to ' . $plan['name'],
            ]);
        });

        AuditLog::log('Plan Upgraded', 'Subscriptions', $planId, ['plan' => $plan['name'], 'amount' => $pricing['amount']]);
        $this->flash('success', "Upgraded to [{$plan['name']}] successfully.");
        $this->redirect('/subscription');
    }
}
