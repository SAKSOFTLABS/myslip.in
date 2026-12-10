<?php
namespace App\Services;

use App\Core\Database;

/**
 * Subscription, Trial & License Management Engine
 */
class SubscriptionEngine
{
    /**
     * Start a 30-day trial for a newly created company
     */
    public static function startTrial(int $companyId, int $days = 30): int
    {
        $db = Database::getInstance();
        $startDate = date('Y-m-d');
        $expiryDate = date('Y-m-d', strtotime("+{$days} days"));

        // Fetch Trial Plan (Plan ID 1)
        $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `slug` = 'trial' OR `id` = 1 LIMIT 1");
        $planId = $plan ? (int)$plan['id'] : 1;

        $db->execute(
            "INSERT INTO `subscriptions` 
             (`company_id`, `plan_id`, `status`, `start_date`, `expiry_date`, `trial_start_date`, `trial_expiry_date`, `amount_paid`, `notes`) 
             VALUES 
             (:company_id, :plan_id, 'trial', :start_date, :expiry_date, :trial_start, :trial_expiry, 0.00, '30-Day Free Trial Activated')",
            [
                'company_id' => $companyId,
                'plan_id' => $planId,
                'start_date' => $startDate,
                'expiry_date' => $expiryDate,
                'trial_start' => $startDate,
                'trial_expiry' => $expiryDate
            ]
        );

        $subId = (int)$db->lastInsertId();

        // Keep tenant company account active during the 30-day free trial
        $db->execute("UPDATE `companies` SET `status` = 'active' WHERE `id` = :id", ['id' => $companyId]);

        if (\App\Core\Session::getCompanyId() === $companyId) {
            \App\Core\Session::set('is_subscription_expired', false);
            \App\Core\Session::set('subscription_expiry_date', $expiryDate);
            \App\Core\Session::set('company_status', 'active');
        }

        return $subId;
    }

    /**
     * Get current subscription info for a company
     */
    public static function getCompanySubscription(int $companyId): ?array
    {
        $db = Database::getInstance();
        $sql = "SELECT s.*, p.name as plan_name, p.slug as plan_slug, p.features_json, p.max_users, p.max_items 
                FROM `subscriptions` s
                JOIN `plans` p ON s.plan_id = p.id
                WHERE s.company_id = :comp_id 
                ORDER BY s.id DESC LIMIT 1";
        
        return $db->fetchOne($sql, ['comp_id' => $companyId]);
    }

    /**
     * Calculate remaining days in subscription/trial
     */
    public static function getDaysRemaining(?array $sub): int
    {
        if (!$sub) {
            return 0;
        }

        $expiryDate = $sub['expiry_date'];
        if ($sub['status'] === 'trial' && !empty($sub['trial_expiry_date'])) {
            $expiryDate = $sub['trial_expiry_date'];
        }

        $diff = strtotime($expiryDate) - strtotime(date('Y-m-d'));
        return (int)ceil($diff / 86400);
    }

    /**
     * Authoritative server-side pricing & duration calculation from a `plans` row.
     * Never trust client-submitted amounts or durations.
     */
    public static function calculatePlanPayable(array $plan): array
    {
        $price = round((float)($plan['price'] ?? 0.00), 2);
        $cycle = strtolower(trim((string)($plan['billing_cycle'] ?? 'yearly')));
        $durationDays = (int)($plan['duration_days'] ?? 0);

        if ($durationDays <= 0) {
            $durationDays = match ($cycle) {
                'monthly' => 30,
                'trial' => 30,
                'lifetime' => 3650,
                default => 365,
            };
        }

        return [
            'amount' => $price,
            'currency' => 'INR',
            'billing_cycle' => $cycle,
            'duration_days' => $durationDays,
        ];
    }

    /**
     * Activate, renew, or upgrade a company's subscription using MYSLIP.IN's single source of truth.
     * Safe to invoke inside an existing DB transaction.
     */
    public static function activateSubscription(int $companyId, int $planId, array $meta = []): int
    {
        $db = Database::getInstance();
        $plan = $db->fetchOne("SELECT * FROM `plans` WHERE `id` = :id LIMIT 1", ['id' => $planId]);
        if (!$plan) {
            throw new \RuntimeException('Selected subscription plan does not exist.');
        }

        $pricing = self::calculatePlanPayable($plan);
        $durationDays = (int)($meta['duration_days'] ?? $pricing['duration_days']);
        if ($durationDays <= 0) {
            $durationDays = 365;
        }
        $amountPaid = isset($meta['amount_paid']) ? round((float)$meta['amount_paid'], 2) : $pricing['amount'];
        $paymentMethod = trim((string)($meta['payment_method'] ?? 'UPI / QR Code'));
        $gatewayTxId = isset($meta['gateway_tx_id']) && trim((string)$meta['gateway_tx_id']) !== ''
            ? trim((string)$meta['gateway_tx_id'])
            : null;
        $notes = trim((string)($meta['notes'] ?? ('Activated ' . $plan['name'] . ' plan')));

        $today = date('Y-m-d');

        // Check existing subscription to apply consistent renewal/extension rule:
        // If renewing the exact same active paid plan before expiry, extend from existing expiry_date;
        // otherwise start fresh from today.
        $currentSub = $db->fetchOne(
            "SELECT * FROM `subscriptions` WHERE `company_id` = :comp_id AND `status` = 'active' ORDER BY `id` DESC LIMIT 1",
            ['comp_id' => $companyId]
        );

        $startDate = $today;
        $baseDateForExpiry = $today;
        if (
            $currentSub &&
            (int)$currentSub['plan_id'] === $planId &&
            !empty($currentSub['expiry_date']) &&
            $currentSub['expiry_date'] > $today
        ) {
            $baseDateForExpiry = $currentSub['expiry_date'];
        }
        $expiryDate = date('Y-m-d', strtotime("{$baseDateForExpiry} +{$durationDays} days"));

        // Mark previous active/trial subscriptions for this company as expired
        $db->execute(
            "UPDATE `subscriptions` SET `status` = 'expired', `updated_at` = NOW()
             WHERE `company_id` = :comp_id AND `status` IN ('active', 'trial')",
            ['comp_id' => $companyId]
        );

        // Insert new active subscription row
        $db->execute(
            "INSERT INTO `subscriptions`
             (`company_id`, `plan_id`, `status`, `start_date`, `expiry_date`, `trial_start_date`, `trial_expiry_date`, `payment_method`, `gateway_tx_id`, `amount_paid`, `notes`, `created_at`, `updated_at`)
             VALUES
             (:comp_id, :plan_id, 'active', :start_date, :expiry_date, NULL, NULL, :pmethod, :gtx, :amount, :notes, NOW(), NOW())",
            [
                'comp_id' => $companyId,
                'plan_id' => $planId,
                'start_date' => $startDate,
                'expiry_date' => $expiryDate,
                'pmethod' => $paymentMethod,
                'gtx' => $gatewayTxId,
                'amount' => $amountPaid,
                'notes' => $notes,
            ]
        );
        $newSubId = (int)$db->lastInsertId();

        // Activate company account
        $db->execute("UPDATE `companies` SET `status` = 'active' WHERE `id` = :id", ['id' => $companyId]);

        // Refresh active session markers if this company is currently loaded in session
        if (\App\Core\Session::getCompanyId() === $companyId) {
            \App\Core\Session::set('is_subscription_expired', false);
            \App\Core\Session::set('subscription_expiry_date', $expiryDate);
            \App\Core\Session::set('company_status', 'active');
        }

        return $newSubId;
    }
}
