<?php
namespace App\Models;

use App\Core\Model;

class SubscriptionPaymentSetting extends Model
{
    protected string $table = 'subscription_payment_settings';
    protected bool $tenantScoped = false;

    /**
     * Fetch the single global Super Admin UPI payment configuration row
     */
    public function getSettings(): array
    {
        try {
            $row = $this->db->fetchOne("SELECT * FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
            if ($row) {
                return $row;
            }
        } catch (\Throwable $e) {
            // Table not migrated yet
        }

        return [
            'id' => null,
            'upi_enabled' => 0,
            'upi_id' => '',
            'payee_name' => 'MYSLIP.IN',
            'payment_instructions' => "1. Scan the QR code using any UPI app.\n2. Pay the exact payable amount.\n3. Submit your UTR / Transaction Reference Number below.",
            'support_whatsapp' => '',
            'updated_by' => null,
            'updated_at' => null,
        ];
    }

    /**
     * Check whether UPI QR payment is enabled and properly configured with a valid UPI ID
     */
    public function isUpiAvailable(): bool
    {
        $s = $this->getSettings();
        return !empty($s['upi_enabled']) && !empty(trim((string)($s['upi_id'] ?? '')));
    }

    /**
     * Save or update the global UPI payment configuration.
     * Auto-creates the UPI subscription tables if the migration has not been run yet.
     */
    public function saveSettings(array $data, ?int $updatedBy = null): void
    {
        try {
            $existing = $this->db->fetchOne("SELECT `id` FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
        } catch (\Throwable $e) {
            // Auto-provision UPI subscription tables on first save if migration hasn't been executed yet
            \App\Services\UpiSubscriptionMigrationService::run();
            $existing = $this->db->fetchOne("SELECT `id` FROM `subscription_payment_settings` ORDER BY `id` ASC LIMIT 1");
        }

        $params = [
            'upi_enabled' => !empty($data['upi_enabled']) ? 1 : 0,
            'upi_id' => trim((string)($data['upi_id'] ?? '')),
            'payee_name' => trim((string)($data['payee_name'] ?? 'MYSLIP.IN')) ?: 'MYSLIP.IN',
            'payment_instructions' => trim((string)($data['payment_instructions'] ?? '')),
            'support_whatsapp' => trim((string)($data['support_whatsapp'] ?? '')) ?: null,
            'updated_by' => $updatedBy
        ];

        if ($existing) {
            $params['id'] = (int)$existing['id'];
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
        } else {
            $this->db->execute(
                "INSERT INTO `subscription_payment_settings`
                 (`upi_enabled`, `upi_id`, `payee_name`, `payment_instructions`, `support_whatsapp`, `updated_by`)
                 VALUES (:upi_enabled, :upi_id, :payee_name, :payment_instructions, :support_whatsapp, :updated_by)",
                $params
            );
        }
    }
}
