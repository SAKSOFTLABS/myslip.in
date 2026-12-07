<?php
namespace App\Models;

use App\Core\Model;

class SubscriptionPaymentSetting extends Model
{
    protected string $table = 'subscription_payment_settings';
    protected bool $tenantScoped = false;

    /**
     * Fetch the single global Super Admin payment settings row (UPI QR + Razorpay)
     */
    public function getSettings(): array
    {
        $defaults = [
            'id' => null,
            'upi_enabled' => 0,
            'upi_id' => '',
            'payee_name' => 'MYSLIP.IN',
            'payment_instructions' => "1. Scan the QR code using any UPI app.\n2. Pay the exact payable amount.\n3. Submit your UTR / Transaction Reference Number below.",
            'support_whatsapp' => '',
            'razorpay_enabled' => (int)(env('RAZORPAY_ENABLED', 0) ? 1 : 0),
            'razorpay_mode' => env('RAZORPAY_MODE', 'live') === 'test' ? 'test' : 'live',
            'razorpay_key_id' => trim((string)env('RAZORPAY_KEY_ID', '')),
            'razorpay_key_secret' => trim((string)env('RAZORPAY_KEY_SECRET', '')),
            'razorpay_webhook_secret' => trim((string)env('RAZORPAY_WEBHOOK_SECRET', '')),
            'updated_by' => null,
            'updated_at' => null,
        ];

        try {
            $row = $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
            if ($row) {
                $merged = array_merge($defaults, $row);
                // Fallback to .env ONLY if DB fields are empty
                if (trim((string)($merged['razorpay_key_id'] ?? '')) === '' && $defaults['razorpay_key_id'] !== '') {
                    $merged['razorpay_key_id'] = $defaults['razorpay_key_id'];
                    $merged['razorpay_key_secret'] = $defaults['razorpay_key_secret'];
                    $merged['razorpay_webhook_secret'] = $defaults['razorpay_webhook_secret'];
                    if ($defaults['razorpay_enabled']) {
                        $merged['razorpay_enabled'] = 1;
                    }
                }
                return $merged;
            }
        } catch (\Throwable $e) {
            // Table not migrated yet
        }

        return $defaults;
    }

    /**
     * Check whether manual UPI QR payment is enabled and configured with a valid UPI ID
     */
    public function isUpiAvailable(): bool
    {
        $s = $this->getSettings();
        return !empty($s['upi_enabled']) && !empty(trim((string)($s['upi_id'] ?? '')));
    }

    /**
     * Check whether Razorpay Checkout is enabled and configured with Key ID + Key Secret
     */
    public function isRazorpayAvailable(): bool
    {
        $s = $this->getSettings();
        return !empty($s['razorpay_enabled'])
            && !empty(trim((string)($s['razorpay_key_id'] ?? '')))
            && !empty(trim((string)($s['razorpay_key_secret'] ?? '')));
    }

    /**
     * Get active Razorpay configuration array
     */
    public function getRazorpayConfig(): array
    {
        $s = $this->getSettings();
        return [
            'enabled' => !empty($s['razorpay_enabled']),
            'mode' => (($s['razorpay_mode'] ?? 'live') === 'test') ? 'test' : 'live',
            'key_id' => trim((string)($s['razorpay_key_id'] ?? '')),
            'key_secret' => trim((string)($s['razorpay_key_secret'] ?? '')),
            'webhook_secret' => trim((string)($s['razorpay_webhook_secret'] ?? '')),
            'payee_name' => trim((string)($s['payee_name'] ?? 'MYSLIP.IN')) ?: 'MYSLIP.IN',
        ];
    }

    /**
     * Save or update manual UPI QR settings (preserves Razorpay columns)
     */
    public function saveSettings(array $data, ?int $updatedBy = null): void
    {
        $existing = $this->ensureSettingsRow();

        $params = [
            'upi_enabled' => !empty($data['upi_enabled']) ? 1 : 0,
            'upi_id' => trim((string)($data['upi_id'] ?? '')),
            'payee_name' => trim((string)($data['payee_name'] ?? 'MYSLIP.IN')) ?: 'MYSLIP.IN',
            'payment_instructions' => trim((string)($data['payment_instructions'] ?? '')),
            'support_whatsapp' => trim((string)($data['support_whatsapp'] ?? '')) ?: null,
            'updated_by' => $updatedBy,
            'id' => (int)$existing['id']
        ];

        $this->db->execute(
            "UPDATE `subscription_payment_settings`
             SET `upi_enabled` = :upi_enabled,
                 `upi_id` = :upi_id,
                 `payee_name` = :payee_name,
                 `payment_instructions` = :payment_instructions,
                 `support_whatsapp` = :support_whatsapp,
                 `updated_by` = :updated_by
             WHERE `id` = :id",
            $params
        );
    }

    /**
     * Save or update Razorpay Gateway settings (preserves existing secret if left blank)
     */
    public function saveRazorpaySettings(array $data, ?int $updatedBy = null): void
    {
        $existing = $this->ensureSettingsRow();

        $keyId = trim((string)($data['razorpay_key_id'] ?? ''));
        $newSecret = trim((string)($data['razorpay_key_secret'] ?? ''));
        $finalSecret = ($newSecret !== '') ? $newSecret : trim((string)($existing['razorpay_key_secret'] ?? ''));

        $newWebhookSecret = isset($data['razorpay_webhook_secret']) ? trim((string)$data['razorpay_webhook_secret']) : '';
        $finalWebhookSecret = ($newWebhookSecret !== '') ? $newWebhookSecret : ($existing['razorpay_webhook_secret'] ?? null);

        $mode = str_starts_with($keyId, 'rzp_test_') ? 'test' : (($data['razorpay_mode'] ?? 'live') === 'test' ? 'test' : 'live');

        $this->db->execute(
            "UPDATE `subscription_payment_settings`
             SET `razorpay_enabled` = :enabled,
                 `razorpay_mode` = :mode,
                 `razorpay_key_id` = :kid,
                 `razorpay_key_secret` = :ksec,
                 `razorpay_webhook_secret` = :wsec,
                 `updated_by` = :updated_by
             WHERE `id` = :id",
            [
                'enabled' => !empty($data['razorpay_enabled']) ? 1 : 0,
                'mode' => $mode,
                'kid' => $keyId,
                'ksec' => $finalSecret,
                'wsec' => $finalWebhookSecret ?: null,
                'updated_by' => $updatedBy,
                'id' => (int)$existing['id'],
            ]
        );
    }

    private function ensureSettingsRow(): array
    {
        try {
            $row = $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
            if ($row && array_key_exists('razorpay_key_id', $row)) {
                return $row;
            }
            \App\Services\UpiSubscriptionMigrationService::run();
            $row = $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
            if ($row) {
                return $row;
            }
        } catch (\Throwable $e) {
            \App\Services\UpiSubscriptionMigrationService::run();
            $row = $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
            if ($row) {
                return $row;
            }
        }

        $this->db->execute(
            "INSERT INTO `subscription_payment_settings` (`upi_enabled`, `upi_id`, `payee_name`) VALUES (0, '', 'MYSLIP.IN')"
        );
        return $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
    }
}
