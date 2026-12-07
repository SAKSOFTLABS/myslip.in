<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\OfflineLicenseCrypto;
use App\Services\OfflineLicenseMigrationService;

/**
 * Cloud Super Admin — Offline License Key Generator & Ledger (/sakadmin/offline-licenses)
 *
 * Allows Super Admin to take a customer's Local System ID from Myslip - Electron and generate
 * cryptographically signed ECDSA P-256 licenses for 1 Month, 6 Months, 1 Year, or Custom Dates.
 */
class SuperAdminOfflineLicenseController extends Controller
{
    private function getActiveSigningKey(Database $db): ?array
    {
        $row = $db->fetchOne(
            "SELECT * FROM `offline_license_signing_keys` WHERE `key_label` = 'primary_ecdsa_p256' AND `is_active` = 1 LIMIT 1"
        );
        if ($row && !empty($row['private_key_pem'])) {
            return $row;
        }
        // Optional .env fallback (never committed to Git)
        $envB64 = trim((string)env('OFFLINE_LICENSE_PRIVATE_KEY_B64', ''));
        if ($envB64 !== '') {
            $pem = OfflineLicenseCrypto::decodePrivateKeyInput($envB64);
            if (OfflineLicenseCrypto::validateKeypairMatch($pem)) {
                return [
                    'public_key_pem' => OfflineLicenseCrypto::DEFAULT_PUBLIC_KEY_PEM,
                    'private_key_pem' => $pem,
                    'source' => 'env',
                ];
            }
        }
        return null;
    }

    public function index(): void
    {
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        $signingKey = $this->getActiveSigningKey($db);
        $signingKeyReady = ($signingKey !== null && OfflineLicenseCrypto::validateKeypairMatch($signingKey['private_key_pem']));

        $search = trim((string)$this->request->input('search', ''));
        $sql = "SELECT ol.*, u.full_name as issued_by_name
                FROM `offline_issued_licenses` ol
                LEFT JOIN `users` u ON u.id = ol.issued_by";
        $params = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= " WHERE ol.system_id LIKE :s1 OR ol.customer_name LIKE :s2 OR ol.company_name LIKE :s3 OR ol.license_id LIKE :s4 OR ol.mobile LIKE :s5";
            $params = ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like, 's5' => $like];
        }
        $sql .= " ORDER BY ol.id DESC LIMIT 200";
        $licenses = $db->fetchAll($sql, $params);

        $newlyGenerated = Session::get('_last_generated_offline_license');
        Session::remove('_last_generated_offline_license');

        $stats = [
            'total' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses`"),
            'active' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'active' AND `expiry_date` >= CURDATE()"),
            'expired' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'active' AND `expiry_date` < CURDATE()"),
            'revoked' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'revoked'"),
        ];

        $this->view('superadmin.offline_licenses', [
            'pageTitle' => 'Offline License Generator (Myslip - Electron)',
            'signingKeyReady' => $signingKeyReady,
            'licenses' => $licenses,
            'stats' => $stats,
            'search' => $search,
            'newlyGenerated' => $newlyGenerated,
        ], 'superadmin');
    }

    /**
     * Save / Import the ECDSA P-256 Private Signing Key matching Myslip - Electron's Public Key
     */
    public function saveSigningKey(): void
    {
        $this->validateCsrf();
        OfflineLicenseMigrationService::ensureTables();

        $rawKey = trim((string)$this->request->input('private_key_input', ''));
        if ($rawKey === '') {
            $this->flash('danger', 'Please paste the ECDSA P-256 Signing Private Key (Base64 or PEM).');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $privPem = OfflineLicenseCrypto::decodePrivateKeyInput($rawKey);
        if (!OfflineLicenseCrypto::validateKeypairMatch($privPem, OfflineLicenseCrypto::DEFAULT_PUBLIC_KEY_PEM)) {
            $this->flash('danger', 'Signing key validation failed: the private key does not match the official Myslip - Electron public verification key.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $db = Database::getInstance();
        $db->execute(
            "INSERT INTO `offline_license_signing_keys` (`key_label`, `public_key_pem`, `private_key_pem`, `is_active`, `updated_by`)
             VALUES ('primary_ecdsa_p256', :pub, :priv, 1, :uid)
             ON DUPLICATE KEY UPDATE `public_key_pem` = VALUES(`public_key_pem`), `private_key_pem` = VALUES(`private_key_pem`), `is_active` = 1, `updated_by` = VALUES(`updated_by`), `updated_at` = NOW()",
            [
                'pub' => OfflineLicenseCrypto::DEFAULT_PUBLIC_KEY_PEM,
                'priv' => $privPem,
                'uid' => Session::getUserId(),
            ]
        );

        AuditLog::log('Offline License Signing Key Configured', 'SuperAdmin', null, ['key_label' => 'primary_ecdsa_p256']);
        $this->flash('success', 'Offline License ECDSA Signing Key verified and stored securely! You can now generate signed licenses for Myslip - Electron.');
        $this->redirect('/sakadmin/offline-licenses');
    }

    /**
     * Generate a cryptographically signed offline license for 1 Month, 6 Months, 1 Year, or Custom Dates
     */
    public function generate(): void
    {
        $this->validateCsrf();
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        $signingKey = $this->getActiveSigningKey($db);
        if (!$signingKey || !OfflineLicenseCrypto::validateKeypairMatch($signingKey['private_key_pem'])) {
            $this->flash('danger', 'Offline License Signing Key is not configured yet. Please import your ECDSA Signing Private Key first.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $systemId = OfflineLicenseCrypto::normalizeSystemId((string)$this->request->input('system_id', ''));
        $customerName = trim((string)$this->request->input('customer_name', ''));
        $companyName = trim((string)$this->request->input('company_name', ''));
        $mobile = preg_replace('/[^0-9+]/', '', trim((string)$this->request->input('mobile', '')));
        $mode = trim((string)$this->request->input('deployment_mode', 'standalone'));
        if (!in_array($mode, ['standalone', 'lan_server'], true)) {
            $mode = 'standalone';
        }
        $maxUsers = max(1, min(500, (int)$this->request->input('max_users', $mode === 'lan_server' ? 5 : 1)));
        $durationType = trim((string)$this->request->input('duration_type', '1_year'));
        if (!in_array($durationType, ['1_month', '6_months', '1_year', 'custom'], true)) {
            $durationType = '1_year';
        }
        $graceDays = max(0, min(30, (int)$this->request->input('grace_days', 7)));
        $notes = trim((string)$this->request->input('notes', ''));

        if (!OfflineLicenseCrypto::isValidSystemId($systemId)) {
            $this->flash('danger', 'Invalid System ID format. Expected format: MYSLIP-XXXX-XXXX-XXXX-XXXX (copied from Myslip - Electron).');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }
        if ($customerName === '') {
            $this->flash('danger', 'Customer / Licensee Name is required.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $startDate = trim((string)$this->request->input('start_date', date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = date('Y-m-d');
        }

        if ($durationType === 'custom') {
            $expiryDate = trim((string)$this->request->input('expiry_date', ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate) || $expiryDate < $startDate) {
                $this->flash('danger', 'For Custom Dates, please choose a valid Expiry Date on or after the Start Date.');
                $this->redirect('/sakadmin/offline-licenses');
                return;
            }
        } else {
            $dt = new \DateTime($startDate, new \DateTimeZone('Asia/Kolkata'));
            if ($durationType === '1_month') {
                $dt->modify('+1 month');
            } elseif ($durationType === '6_months') {
                $dt->modify('+6 months');
            } else {
                $dt->modify('+1 year');
            }
            $expiryDate = $dt->format('Y-m-d');
        }

        $licenseId = 'LIC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $planName = OfflineLicenseCrypto::durationLabel($durationType) . ($mode === 'lan_server' ? " (LAN {$maxUsers} Users)" : ' (Standalone)');

        $payload = [
            'v' => 1,
            'license_id' => $licenseId,
            'system_id' => $systemId,
            'customer_name' => $customerName,
            'company_name' => $companyName !== '' ? $companyName : $customerName,
            'allowed_mode' => $mode,
            'max_users' => $maxUsers,
            'duration_type' => $durationType,
            'plan_name' => $planName,
            'start_date' => $startDate,
            'expiry_date' => $expiryDate,
            'grace_days' => $graceDays,
            'issued_at' => date('Y-m-d H:i:s'),
        ];

        try {
            $signedKey = OfflineLicenseCrypto::signLicensePayload($payload, $signingKey['private_key_pem']);

            $db->execute(
                "INSERT INTO `offline_issued_licenses`
                 (`license_id`, `system_id`, `customer_name`, `company_name`, `mobile`, `deployment_mode`, `max_users`, `duration_type`, `start_date`, `expiry_date`, `grace_days`, `license_key`, `status`, `notes`, `issued_by`)
                 VALUES (:lid, :sid, :cname, :bname, :mob, :mode, :musr, :dtype, :sdate, :edate, :gdays, :lkey, 'active', :notes, :uid)",
                [
                    'lid' => $licenseId,
                    'sid' => $systemId,
                    'cname' => $customerName,
                    'bname' => $companyName !== '' ? $companyName : null,
                    'mob' => $mobile !== '' ? $mobile : null,
                    'mode' => $mode,
                    'musr' => $maxUsers,
                    'dtype' => $durationType,
                    'sdate' => $startDate,
                    'edate' => $expiryDate,
                    'gdays' => $graceDays,
                    'lkey' => $signedKey,
                    'notes' => $notes !== '' ? $notes : null,
                    'uid' => Session::getUserId(),
                ]
            );
            $newRowId = $db->lastInsertId();

            AuditLog::log('Offline License Generated', 'SuperAdmin', $newRowId, [
                'license_id' => $licenseId,
                'system_id' => $systemId,
                'duration_type' => $durationType,
                'start_date' => $startDate,
                'expiry_date' => $expiryDate,
                'mode' => $mode,
                'max_users' => $maxUsers,
            ]);

            Session::set('_last_generated_offline_license', [
                'id' => $newRowId,
                'license_id' => $licenseId,
                'system_id' => $systemId,
                'customer_name' => $customerName,
                'company_name' => $companyName ?: $customerName,
                'mobile' => $mobile,
                'plan_name' => $planName,
                'start_date' => $startDate,
                'expiry_date' => $expiryDate,
                'license_key' => $signedKey,
            ]);

            $this->flash('success', "Signed Offline License [{$licenseId}] generated for {$customerName} (Valid: {$startDate} to {$expiryDate}).");
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to generate license: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/offline-licenses');
    }

    /**
     * Download clean .myslip-license file for customer
     */
    public function download(int $id): void
    {
        OfflineLicenseMigrationService::ensureTables();
        $row = Database::getInstance()->fetchOne("SELECT * FROM `offline_issued_licenses` WHERE `id` = :id LIMIT 1", ['id' => $id]);
        if (!$row) {
            \App\Core\Response::abort(404, 'Offline license not found.');
        }

        $doc = [
            'format' => 'MYSLIP_OFFLINE_LICENSE_V1',
            'license_id' => $row['license_id'],
            'system_id' => $row['system_id'],
            'customer_name' => $row['customer_name'],
            'start_date' => $row['start_date'],
            'expiry_date' => $row['expiry_date'],
            'license_key' => $row['license_key'],
        ];
        $fileName = preg_replace('/[^A-Za-z0-9._-]/', '_', $row['license_id'] . '_' . $row['system_id']) . '.myslip-license';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        echo json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function revoke(int $id): void
    {
        $this->validateCsrf();
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();
        $db->execute(
            "UPDATE `offline_issued_licenses` SET `status` = 'revoked', `revoked_by` = :uid, `revoked_at` = NOW() WHERE `id` = :id",
            ['uid' => Session::getUserId(), 'id' => $id]
        );
        AuditLog::log('Offline License Revoked', 'SuperAdmin', $id);
        $this->flash('warning', 'License marked as revoked in Cloud ledger.');
        $this->redirect('/sakadmin/offline-licenses');
    }
}
