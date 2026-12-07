<?php
namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\BillTemplate;
use App\Models\CompanyBillSetting;
use App\Models\CompanyBillTemplateAccess;
use App\Models\SubscriptionPaymentSetting;

/**
 * Razorpay Live/Test Payment Gateway Service (Zero-Dependency PHP cURL + HMAC-SHA256)
 *
 * Handles:
 *  1. Subscription Plan Upgrades & Renewals (active, trial, expired, and suspended companies)
 *  2. Paid Bill Design Purchases (automatic entitlement unlock + immediate activation)
 *  3. Signed Razorpay Webhooks (`payment.captured`, `order.paid`) for fail-safe background fulfillment
 */
class RazorpayService
{
    private const API_BASE = 'https://api.razorpay.com/v1';

    /**
     * Make an authenticated JSON request to Razorpay REST API via PHP cURL
     */
    private static function apiRequest(string $method, string $endpoint, ?array $body, string $keyId, string $keySecret): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('PHP cURL extension is required for Razorpay API integration.');
        }

        $url = self::API_BASE . '/' . ltrim($endpoint, '/');
        $ch = curl_init($url);

        $headers = ['Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $keyId . ':' . $keySecret,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        $method = strtoupper($method);
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $payload = json_encode($body ?? []);
            $opts[CURLOPT_POSTFIELDS] = $payload;
            $headers[] = 'Content-Type: application/json';
        } elseif ($method !== 'GET') {
            $opts[CURLOPT_CUSTOMREQUEST] = $method;
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = json_encode($body);
                $headers[] = 'Content-Type: application/json';
            }
        }

        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);

        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $curlErr !== '') {
            throw new \RuntimeException('Razorpay network error: ' . ($curlErr ?: 'Empty response'));
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException("Razorpay returned unexpected HTTP {$httpCode} response.");
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errMsg = $decoded['error']['description'] ?? $decoded['error']['reason'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException('Razorpay API error: ' . $errMsg);
        }

        return $decoded;
    }

    /**
     * Read-only API authentication test (safe in Live & Test modes)
     */
    public static function testConnection(?string $keyId = null, ?string $keySecret = null): array
    {
        $cfg = (new SubscriptionPaymentSetting())->getRazorpayConfig();
        $kid = ($keyId !== null && trim($keyId) !== '') ? trim($keyId) : $cfg['key_id'];
        $ksec = ($keySecret !== null && trim($keySecret) !== '') ? trim($keySecret) : $cfg['key_secret'];

        if ($kid === '' || $ksec === '') {
            throw new \InvalidArgumentException('Razorpay Key ID and Key Secret are required.');
        }

        $res = self::apiRequest('GET', 'orders?count=1', null, $kid, $ksec);
        return [
            'connected' => true,
            'mode' => str_starts_with($kid, 'rzp_test_') ? 'test' : 'live',
            'entity' => $res['entity'] ?? 'collection',
            'orders_checked' => isset($res['count']) ? (int)$res['count'] : 0,
        ];
    }

    /**
     * Create a server-signed Razorpay Order for a Subscription Plan Upgrade or Renewal
     */
    public static function createSubscriptionOrder(int $companyId, int $userId, int $planId): array
    {
        $settingModel = new SubscriptionPaymentSetting();
        $cfg = $settingModel->getRazorpayConfig();
        if (!$settingModel->isRazorpayAvailable()) {
            throw new \RuntimeException('Razorpay online payment is currently disabled or not configured.');
        }

        $db = Database::getInstance();
        $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `id` = :id AND `status` = 'active' LIMIT 1", ['id' => $planId]);
        if (!$plan) {
            throw new \RuntimeException('Selected subscription plan is not available.');
        }

        $pricing = SubscriptionEngine::calculatePlanPayable($plan);
        if ($pricing['amount'] <= 0) {
            throw new \RuntimeException('Online payment is only available for paid subscription plans.');
        }

        $company = $db->fetchOne("SELECT `company_name`, `email`, `mobile` FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $user = $db->fetchOne("SELECT `full_name`, `email`, `mobile` FROM `users` WHERE `id` = :id LIMIT 1", ['id' => $userId]);

        $amountPaise = (int)round($pricing['amount'] * 100);
        $receipt = 'SUB-' . date('Ymd') . '-C' . $companyId . '-' . strtoupper(bin2hex(random_bytes(3)));

        $order = self::apiRequest('POST', 'orders', [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => $receipt,
            'notes' => [
                'payment_type' => 'subscription',
                'company_id' => (string)$companyId,
                'user_id' => (string)$userId,
                'plan_id' => (string)$planId,
                'plan_name' => (string)$plan['name'],
                'duration_days' => (string)$pricing['duration_days'],
            ],
        ], $cfg['key_id'], $cfg['key_secret']);

        $orderId = (string)($order['id'] ?? '');
        if ($orderId === '') {
            throw new \RuntimeException('Razorpay did not return a valid order ID.');
        }

        self::ensureGatewaySchema($db);

        $db->execute(
            "INSERT INTO `payment_gateway_transactions`
             (`company_id`, `user_id`, `payment_type`, `plan_id`, `bill_template_id`, `item_name`, `gateway`, `order_id`, `amount`, `currency`, `status`, `payload_json`)
             VALUES
             (:comp_id, :uid, 'subscription', :plan_id, NULL, :item_name, 'razorpay', :order_id, :amt, 'INR', 'pending', :payload)",
            [
                'comp_id' => $companyId,
                'uid' => $userId,
                'plan_id' => $planId,
                'item_name' => $plan['name'] . ' (' . $pricing['duration_days'] . ' Days)',
                'order_id' => $orderId,
                'amt' => $pricing['amount'],
                'payload' => json_encode([
                    'receipt' => $receipt,
                    'billing_cycle' => $pricing['billing_cycle'],
                    'duration_days' => $pricing['duration_days'],
                    'razorpay_order' => $order,
                ]),
            ]
        );

        return [
            'key_id' => $cfg['key_id'],
            'order_id' => $orderId,
            'amount_paise' => $amountPaise,
            'amount' => $pricing['amount'],
            'currency' => 'INR',
            'name' => $cfg['payee_name'],
            'description' => $plan['name'] . ' Subscription (' . $pricing['duration_days'] . ' Days)',
            'prefill' => [
                'name' => $user['full_name'] ?? ($company['company_name'] ?? ''),
                'email' => $user['email'] ?? ($company['email'] ?? ''),
                'contact' => preg_replace('/[^0-9+]/', '', (string)($user['mobile'] ?: ($company['mobile'] ?? ''))),
            ],
            'notes' => [
                'company_name' => $company['company_name'] ?? '',
                'payment_type' => 'subscription',
                'plan' => $plan['name'],
            ],
        ];
    }

    /**
     * Create a server-signed Razorpay Order for Purchasing a Paid Bill Design Template
     */
    public static function createBillDesignOrder(int $companyId, int $userId, int $templateId): array
    {
        $settingModel = new SubscriptionPaymentSetting();
        $cfg = $settingModel->getRazorpayConfig();
        if (!$settingModel->isRazorpayAvailable()) {
            throw new \RuntimeException('Razorpay online payment is currently disabled or not configured.');
        }

        $db = Database::getInstance();
        $tplModel = new BillTemplate();
        $template = $tplModel->find($templateId);

        if (!$template || $template['status'] !== 'published') {
            throw new \RuntimeException('Selected bill design is not available for purchase.');
        }
        if ($template['pricing_type'] !== 'paid') {
            throw new \RuntimeException('This bill design is already free and can be activated directly.');
        }

        $accessModel = new CompanyBillTemplateAccess();
        if ($accessModel->hasAccess($companyId, $templateId)) {
            throw new \RuntimeException('Your company already owns this bill design! You can activate it directly.');
        }

        $price = round((float)($template['price'] ?? 0.00), 2);
        if ($price <= 0) {
            throw new \RuntimeException('This bill design does not have an online price configured yet. Please contact support.');
        }

        $company = $db->fetchOne("SELECT `company_name`, `email`, `mobile` FROM `companies` WHERE `id` = :id LIMIT 1", ['id' => $companyId]);
        $user = $db->fetchOne("SELECT `full_name`, `email`, `mobile` FROM `users` WHERE `id` = :id LIMIT 1", ['id' => $userId]);

        $amountPaise = (int)round($price * 100);
        $receipt = 'BLD-' . date('Ymd') . '-C' . $companyId . '-' . strtoupper(bin2hex(random_bytes(3)));

        $order = self::apiRequest('POST', 'orders', [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => $receipt,
            'notes' => [
                'payment_type' => 'bill_design',
                'company_id' => (string)$companyId,
                'user_id' => (string)$userId,
                'bill_template_id' => (string)$templateId,
                'template_name' => (string)$template['name'],
            ],
        ], $cfg['key_id'], $cfg['key_secret']);

        $orderId = (string)($order['id'] ?? '');
        if ($orderId === '') {
            throw new \RuntimeException('Razorpay did not return a valid order ID.');
        }

        self::ensureGatewaySchema($db);

        $db->execute(
            "INSERT INTO `payment_gateway_transactions`
             (`company_id`, `user_id`, `payment_type`, `plan_id`, `bill_template_id`, `item_name`, `gateway`, `order_id`, `amount`, `currency`, `status`, `payload_json`)
             VALUES
             (:comp_id, :uid, 'bill_design', NULL, :tpl_id, :item_name, 'razorpay', :order_id, :amt, 'INR', 'pending', :payload)",
            [
                'comp_id' => $companyId,
                'uid' => $userId,
                'tpl_id' => $templateId,
                'item_name' => 'Bill Design: ' . $template['name'],
                'order_id' => $orderId,
                'amt' => $price,
                'payload' => json_encode([
                    'receipt' => $receipt,
                    'template_key' => $template['template_key'],
                    'template_version' => $template['version'],
                    'razorpay_order' => $order,
                ]),
            ]
        );

        return [
            'key_id' => $cfg['key_id'],
            'order_id' => $orderId,
            'amount_paise' => $amountPaise,
            'amount' => $price,
            'currency' => 'INR',
            'name' => $cfg['payee_name'],
            'description' => 'Bill Design License — ' . $template['name'],
            'prefill' => [
                'name' => $user['full_name'] ?? ($company['company_name'] ?? ''),
                'email' => $user['email'] ?? ($company['email'] ?? ''),
                'contact' => preg_replace('/[^0-9+]/', '', (string)($user['mobile'] ?: ($company['mobile'] ?? ''))),
            ],
            'notes' => [
                'company_name' => $company['company_name'] ?? '',
                'payment_type' => 'bill_design',
                'template' => $template['name'],
            ],
        ];
    }

    /**
     * Cryptographically verify Razorpay Checkout response (HMAC-SHA256 + Server API fetch)
     * and atomically fulfill the Subscription or Bill Design purchase.
     */
    public static function verifyAndFulfillCheckout(
        int $companyId,
        int $userId,
        string $orderId,
        string $paymentId,
        string $signature
    ): array {
        $orderId = trim($orderId);
        $paymentId = trim($paymentId);
        $signature = trim($signature);

        if ($orderId === '' || $paymentId === '' || $signature === '') {
            throw new \InvalidArgumentException('Incomplete Razorpay payment verification parameters.');
        }

        $cfg = (new SubscriptionPaymentSetting())->getRazorpayConfig();
        if ($cfg['key_id'] === '' || $cfg['key_secret'] === '') {
            throw new \RuntimeException('Razorpay credentials are not configured.');
        }

        // 1. Cryptographic HMAC-SHA256 signature verification
        $expectedSignature = hash_hmac('sha256', $orderId . '|' . $paymentId, $cfg['key_secret']);
        if (!hash_equals($expectedSignature, $signature)) {
            throw new \RuntimeException('Payment signature verification failed. Please contact support if amount was debited.');
        }

        $db = Database::getInstance();
        $tx = $db->fetchOne(
            "SELECT * FROM `payment_gateway_transactions` WHERE `order_id` = :oid AND `company_id` = :cid LIMIT 1",
            ['oid' => $orderId, 'cid' => $companyId]
        );
        if (!$tx) {
            throw new \RuntimeException('Payment order not found for your company.');
        }

        // 2. Independent server-to-server verification against Razorpay Payments API
        $remotePayment = self::apiRequest('GET', 'payments/' . rawurlencode($paymentId), null, $cfg['key_id'], $cfg['key_secret']);

        if (($remotePayment['order_id'] ?? '') !== $orderId) {
            throw new \RuntimeException('Razorpay payment order mismatch.');
        }

        $expectedPaise = (int)round((float)$tx['amount'] * 100);
        if ((int)($remotePayment['amount'] ?? 0) !== $expectedPaise) {
            throw new \RuntimeException('Paid amount does not match the order amount.');
        }

        $remoteStatus = strtolower((string)($remotePayment['status'] ?? ''));
        if ($remoteStatus === 'authorized') {
            // Auto-capture authorized payment so settlement completes cleanly
            $remotePayment = self::apiRequest('POST', 'payments/' . rawurlencode($paymentId) . '/capture', [
                'amount' => $expectedPaise,
                'currency' => 'INR',
            ], $cfg['key_id'], $cfg['key_secret']);
            $remoteStatus = strtolower((string)($remotePayment['status'] ?? ''));
        }

        if ($remoteStatus !== 'captured') {
            throw new \RuntimeException("Payment is not captured yet (status: {$remoteStatus}).");
        }

        // 3. Atomic locked fulfillment
        return self::fulfillTransaction($orderId, $paymentId, $signature, $remotePayment, 'checkout', $userId);
    }

    /**
     * Handle incoming Razorpay Webhook (`POST /api/webhooks/razorpay`)
     * Verifies X-Razorpay-Signature HMAC-SHA256 using configured Webhook Secret.
     */
    public static function handleWebhook(string $rawBody, string $signatureHeader): array
    {
        $cfg = (new SubscriptionPaymentSetting())->getRazorpayConfig();
        $webhookSecret = $cfg['webhook_secret'];

        if ($webhookSecret === '') {
            throw new \RuntimeException('Razorpay webhook secret is not configured.');
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if (!hash_equals($expected, trim($signatureHeader))) {
            throw new \RuntimeException('Invalid Razorpay webhook signature.');
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            throw new \InvalidArgumentException('Invalid webhook JSON payload.');
        }

        $eventType = (string)($event['event'] ?? '');
        if (!in_array($eventType, ['payment.captured', 'order.paid'], true)) {
            return ['handled' => false, 'event' => $eventType, 'message' => 'Event ignored'];
        }

        $paymentEntity = $event['payload']['payment']['entity'] ?? [];
        $orderId = (string)($paymentEntity['order_id'] ?? ($event['payload']['order']['entity']['id'] ?? ''));
        $paymentId = (string)($paymentEntity['id'] ?? '');

        if ($orderId === '' || $paymentId === '') {
            return ['handled' => false, 'event' => $eventType, 'message' => 'Missing order_id or payment_id'];
        }

        $result = self::fulfillTransaction($orderId, $paymentId, $signatureHeader, $paymentEntity, 'webhook', null);
        return ['handled' => true, 'event' => $eventType, 'result' => $result];
    }

    /**
     * Atomic, idempotent fulfillment of a verified Razorpay order (Subscription OR Bill Design)
     */
    public static function fulfillTransaction(
        string $orderId,
        string $paymentId,
        string $signature,
        array $remotePayment,
        string $source = 'checkout',
        ?int $actingUserId = null
    ): array {
        $db = Database::getInstance();

        return $db->transaction(function (Database $db) use ($orderId, $paymentId, $signature, $remotePayment, $source, $actingUserId) {
            // Lock transaction row to guarantee idempotency across simultaneous checkout + webhook calls
            $tx = $db->fetchOne(
                "SELECT * FROM `payment_gateway_transactions` WHERE `order_id` = :oid FOR UPDATE",
                ['oid' => $orderId]
            );

            if (!$tx) {
                throw new \RuntimeException("Order [{$orderId}] not found in transaction ledger.");
            }

            if ($tx['status'] === 'success' && !empty($tx['fulfilled_at'])) {
                return [
                    'already_fulfilled' => true,
                    'payment_type' => $tx['payment_type'] ?? 'subscription',
                    'order_id' => $orderId,
                    'payment_id' => $tx['payment_id'] ?: $paymentId,
                    'item_name' => $tx['item_name'] ?? '',
                    'subscription_id' => $tx['activated_subscription_id'] ? (int)$tx['activated_subscription_id'] : null,
                    'bill_template_id' => $tx['bill_template_id'] ? (int)$tx['bill_template_id'] : null,
                ];
            }

            // Prevent reusing a Razorpay payment_id on a different order
            $dupPay = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM `payment_gateway_transactions` WHERE `payment_id` = :pid AND `id` != :id",
                ['pid' => $paymentId, 'id' => (int)$tx['id']]
            );
            if ($dupPay > 0) {
                throw new \RuntimeException("Razorpay Payment ID [{$paymentId}] has already been applied to another order.");
            }

            $companyId = (int)$tx['company_id'];
            $userId = $actingUserId ?: (int)$tx['user_id'];
            $paymentType = (string)($tx['payment_type'] ?? 'subscription');
            $amount = round((float)$tx['amount'], 2);
            $rzpMethod = strtoupper((string)($remotePayment['method'] ?? 'ONLINE'));
            $methodLabel = "Razorpay ({$rzpMethod})";

            $existingPayload = json_decode((string)($tx['payload_json'] ?? '{}'), true) ?: [];
            $existingPayload['verification_source'] = $source;
            $existingPayload['razorpay_method'] = $rzpMethod;
            $existingPayload['razorpay_payment'] = [
                'id' => $paymentId,
                'method' => $remotePayment['method'] ?? null,
                'vpa' => $remotePayment['vpa'] ?? null,
                'bank' => $remotePayment['bank'] ?? null,
                'wallet' => $remotePayment['wallet'] ?? null,
                'email' => $remotePayment['email'] ?? null,
                'contact' => $remotePayment['contact'] ?? null,
                'status' => $remotePayment['status'] ?? 'captured',
            ];

            $activatedSubId = null;
            $billTemplateId = null;
            $redirectUrl = '/subscription/plans';
            $message = 'Payment verified and activated successfully!';

            if ($paymentType === 'bill_design') {
                $billTemplateId = (int)$tx['bill_template_id'];
                $tplModel = new BillTemplate();
                $template = $tplModel->find($billTemplateId);
                if (!$template) {
                    throw new \RuntimeException('Purchased bill design template could not be located.');
                }

                // 1. Grant permanent active entitlement in company_bill_template_access
                $accessModel = new CompanyBillTemplateAccess();
                $accessModel->grantAccess(
                    $companyId,
                    $billTemplateId,
                    $userId,
                    "Purchased online via {$methodLabel} | Order: {$orderId} | Payment: {$paymentId}"
                );

                // 2. Automatically activate the newly purchased design as company's active format
                $billSettingModel = new CompanyBillSetting();
                $billSettingModel->activateTemplate(
                    $companyId,
                    $billTemplateId,
                    $template['version'] ?? '1.0',
                    'sales_invoice',
                    $userId
                );

                $redirectUrl = '/settings/bill-designs';
                $message = "Payment successful! Bill Design [{$template['name']}] has been unlocked and activated for your company.";

                AuditLog::log('Bill Design Purchased via Razorpay', 'BillDesigns', $billTemplateId, [
                    'company_id' => $companyId,
                    'template_name' => $template['name'],
                    'amount' => $amount,
                    'order_id' => $orderId,
                    'payment_id' => $paymentId,
                    'method' => $rzpMethod,
                    'source' => $source,
                ]);
            } else {
                // Subscription Upgrade / Renewal
                $planId = (int)$tx['plan_id'];
                $durationDays = (int)($existingPayload['duration_days'] ?? 365);

                $activatedSubId = SubscriptionEngine::activateSubscription($companyId, $planId, [
                    'duration_days' => $durationDays,
                    'amount_paid' => $amount,
                    'payment_method' => $methodLabel,
                    'gateway_tx_id' => $paymentId,
                    'notes' => "Razorpay Verified ({$rzpMethod}) | Order: {$orderId} | Payment: {$paymentId}",
                ]);

                $redirectUrl = '/subscription/plans#payment-history';
                $message = "Payment successful! Your [{$tx['item_name']}] subscription is now active.";

                AuditLog::log('Subscription Activated via Razorpay', 'Subscriptions', $activatedSubId, [
                    'company_id' => $companyId,
                    'plan_id' => $planId,
                    'item_name' => $tx['item_name'],
                    'amount' => $amount,
                    'order_id' => $orderId,
                    'payment_id' => $paymentId,
                    'method' => $rzpMethod,
                    'source' => $source,
                ]);
            }

            // Update transaction ledger atomically
            $db->execute(
                "UPDATE `payment_gateway_transactions`
                 SET `payment_id` = :pid,
                     `signature` = :sig,
                     `status` = 'success',
                     `fulfilled_at` = NOW(),
                     `activated_subscription_id` = :sub_id,
                     `payload_json` = :payload,
                     `updated_at` = NOW()
                 WHERE `id` = :id",
                [
                    'pid' => $paymentId,
                    'sig' => $signature,
                    'sub_id' => $activatedSubId,
                    'payload' => json_encode($existingPayload),
                    'id' => (int)$tx['id'],
                ]
            );

            return [
                'already_fulfilled' => false,
                'payment_type' => $paymentType,
                'order_id' => $orderId,
                'payment_id' => $paymentId,
                'item_name' => $tx['item_name'] ?? '',
                'subscription_id' => $activatedSubId,
                'bill_template_id' => $billTemplateId,
                'redirect_url' => $redirectUrl,
                'message' => $message,
            ];
        });
    }

    /**
     * Fetch Razorpay online transactions for Super Admin dashboard/ledger
     */
    public static function getAdminTransactions(?string $paymentType = null, ?string $status = null, ?string $search = null, int $limit = 150): array
    {
        $db = Database::getInstance();
        $limit = max(1, min(500, $limit));

        try {
            $sql = "SELECT pgt.*, c.company_name, u.full_name as user_name, u.email as user_email,
                           p.name as plan_name, bt.name as template_name
                    FROM `payment_gateway_transactions` pgt
                    LEFT JOIN `companies` c ON c.id = pgt.company_id
                    LEFT JOIN `users` u ON u.id = pgt.user_id
                    LEFT JOIN `plans` p ON p.id = pgt.plan_id
                    LEFT JOIN `bill_templates` bt ON bt.id = pgt.bill_template_id
                    WHERE pgt.gateway = 'razorpay'";

            $params = [];
            if ($paymentType && in_array($paymentType, ['subscription', 'bill_design'], true)) {
                $sql .= " AND pgt.payment_type = :ptype";
                $params['ptype'] = $paymentType;
            }
            if ($status && in_array($status, ['pending', 'success', 'failed', 'refunded'], true)) {
                $sql .= " AND pgt.status = :st";
                $params['st'] = $status;
            }
            if ($search !== null && trim($search) !== '') {
                $like = '%' . trim($search) . '%';
                $sql .= " AND (c.company_name LIKE :s1 OR pgt.order_id LIKE :s2 OR pgt.payment_id LIKE :s3 OR pgt.item_name LIKE :s4)";
                $params['s1'] = $like;
                $params['s2'] = $like;
                $params['s3'] = $like;
                $params['s4'] = $like;
            }

            $sql .= " ORDER BY pgt.id DESC LIMIT {$limit}";
            return $db->fetchAll($sql, $params);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function ensureGatewaySchema(Database $db): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        try {
            $hasCol = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_gateway_transactions' AND COLUMN_NAME = 'payment_type'"
            );
            if ($hasCol === 0) {
                UpiSubscriptionMigrationService::run();
            }
        } catch (\Throwable $e) {
            // Silent
        }
    }
}
