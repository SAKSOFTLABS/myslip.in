<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\OfflineLicenseCrypto;
use App\Services\OfflineLicenseMigrationService;

/**
 * Cloud Super Admin — Offline Tenants & License Key Generator (/sakadmin/offline-licenses)
 *
 * Allows Super Admin to:
 *  1. Register & manage Offline Business Tenants bound to their Local System ID (`MYSLIP-XXXX-XXXX-XXXX-XXXX`).
 *  2. Instantly recall customer/business details when typing or pasting a Local System ID.
 *  3. Generate hardware-bound 26-character offline license keys for 1 Month, 6 Months, 1 Year, or Custom Dates.
 */
class SuperAdminOfflineLicenseController extends Controller
{
    /**
     * Extract and normalize a MYSLIP-XXXX-XXXX-XXXX-XXXX System ID from raw input or pasted WhatsApp text
     */
    private function extractSystemId(string $raw): string
    {
        $trimmed = trim($raw);
        if (preg_match('/MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}/i', $trimmed, $m)) {
            return strtoupper($m[0]);
        }
        return OfflineLicenseCrypto::normalizeSystemId($trimmed);
    }

    /**
     * Upsert an Offline Business Tenant record cleanly (called on manual Create/Edit AND auto-synced on license generate)
     */
    private function upsertOfflineTenant(Database $db, array $data): int
    {
        $systemId = $data['system_id'];
        $existing = $db->fetchOne(
            "SELECT * FROM `offline_tenants` WHERE `system_id` = :sid LIMIT 1",
            ['sid' => $systemId]
        );

        $companyName = trim((string)($data['company_name'] ?? ''));
        $customerName = trim((string)($data['customer_name'] ?? ''));
        if ($companyName === '') {
            $companyName = $customerName;
        }
        if ($customerName === '') {
            $customerName = $companyName;
        }

        if ($existing) {
            $db->execute(
                "UPDATE `offline_tenants`
                 SET `company_name` = :bname,
                     `customer_name` = :cname,
                     `mobile` = :mob,
                     `email` = :email,
                     `gstin` = :gstin,
                     `city` = :city,
                     `state` = :state,
                     `address` = :addr,
                     `deployment_mode` = :mode,
                     `max_users` = :musr,
                     `status` = :status,
                     `notes` = :notes
                 WHERE `id` = :id",
                [
                    'bname' => $companyName !== '' ? $companyName : $existing['company_name'],
                    'cname' => $customerName !== '' ? $customerName : $existing['customer_name'],
                    'mob' => array_key_exists('mobile', $data) && $data['mobile'] !== null && $data['mobile'] !== ''
                        ? $data['mobile']
                        : $existing['mobile'],
                    'email' => array_key_exists('email', $data) ? ($data['email'] ?: null) : $existing['email'],
                    'gstin' => array_key_exists('gstin', $data) ? ($data['gstin'] ?: null) : $existing['gstin'],
                    'city' => array_key_exists('city', $data) ? ($data['city'] ?: null) : $existing['city'],
                    'state' => array_key_exists('state', $data) ? ($data['state'] ?: null) : $existing['state'],
                    'addr' => array_key_exists('address', $data) ? ($data['address'] ?: null) : $existing['address'],
                    'mode' => $data['deployment_mode'] ?? $existing['deployment_mode'],
                    'musr' => (int)($data['max_users'] ?? $existing['max_users']),
                    'status' => $data['status'] ?? $existing['status'],
                    'notes' => array_key_exists('notes', $data) && $data['notes'] !== null && $data['notes'] !== ''
                        ? $data['notes']
                        : $existing['notes'],
                    'id' => (int)$existing['id'],
                ]
            );
            return (int)$existing['id'];
        }

        $db->execute(
            "INSERT INTO `offline_tenants`
             (`system_id`, `company_name`, `customer_name`, `mobile`, `email`, `gstin`, `city`, `state`, `address`, `deployment_mode`, `max_users`, `status`, `notes`, `created_by`)
             VALUES (:sid, :bname, :cname, :mob, :email, :gstin, :city, :state, :addr, :mode, :musr, :status, :notes, :uid)",
            [
                'sid' => $systemId,
                'bname' => $companyName,
                'cname' => $customerName,
                'mob' => ($data['mobile'] ?? '') !== '' ? $data['mobile'] : null,
                'email' => ($data['email'] ?? '') !== '' ? $data['email'] : null,
                'gstin' => ($data['gstin'] ?? '') !== '' ? $data['gstin'] : null,
                'city' => ($data['city'] ?? '') !== '' ? $data['city'] : null,
                'state' => ($data['state'] ?? '') !== '' ? $data['state'] : null,
                'addr' => ($data['address'] ?? '') !== '' ? $data['address'] : null,
                'mode' => $data['deployment_mode'] ?? 'standalone',
                'musr' => max(1, (int)($data['max_users'] ?? 1)),
                'status' => $data['status'] ?? 'active',
                'notes' => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
                'uid' => Session::getUserId(),
            ]
        );
        return (int)$db->lastInsertId();
    }

    public function index(): void
    {
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        // Compact 26-character hardware-bound license generator is always ready out of the box
        $signingKeyReady = true;

        $search = trim((string)$this->request->input('search', ''));
        $tenantSearch = trim((string)$this->request->input('tenant_search', ''));

        // 1. Registered Offline Businesses (Tenants) with latest license summary
        $tSql = "SELECT ot.*,
                    (SELECT COUNT(*) FROM `offline_issued_licenses` ol WHERE ol.`system_id` = ot.`system_id`) AS license_count,
                    (SELECT ol.`expiry_date` FROM `offline_issued_licenses` ol WHERE ol.`system_id` = ot.`system_id` AND ol.`status` = 'active' ORDER BY ol.`expiry_date` DESC, ol.`id` DESC LIMIT 1) AS latest_expiry,
                    (SELECT ol.`license_key` FROM `offline_issued_licenses` ol WHERE ol.`system_id` = ot.`system_id` AND ol.`status` = 'active' ORDER BY ol.`id` DESC LIMIT 1) AS latest_license_key
                 FROM `offline_tenants` ot";
        $tParams = [];
        if ($tenantSearch !== '') {
            $tLike = '%' . $tenantSearch . '%';
            $tSql .= " WHERE ot.`system_id` LIKE :ts1 OR ot.`company_name` LIKE :ts2 OR ot.`customer_name` LIKE :ts3 OR COALESCE(ot.`mobile`, '') LIKE :ts4 OR COALESCE(ot.`gstin`, '') LIKE :ts5 OR COALESCE(ot.`city`, '') LIKE :ts6";
            $tParams = ['ts1' => $tLike, 'ts2' => $tLike, 'ts3' => $tLike, 'ts4' => $tLike, 'ts5' => $tLike, 'ts6' => $tLike];
        }
        $tSql .= " ORDER BY ot.`id` DESC LIMIT 200";
        $tenants = $db->fetchAll($tSql, $tParams);

        // 2. Issued Offline Licenses Ledger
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
            'tenants' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_tenants`"),
            'total' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses`"),
            'active' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'active' AND `expiry_date` >= CURDATE()"),
            'expired' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'active' AND `expiry_date` < CURDATE()"),
            'revoked' => (int)$db->fetchValue("SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `status` = 'revoked'"),
        ];

        $this->view('superadmin.offline_licenses', [
            'pageTitle' => 'Offline Tenants & License Generator (MYSLIP Studio)',
            'signingKeyReady' => $signingKeyReady,
            'tenants' => $tenants,
            'licenses' => $licenses,
            'stats' => $stats,
            'search' => $search,
            'tenantSearch' => $tenantSearch,
            'newlyGenerated' => $newlyGenerated,
        ], 'superadmin');
    }

    /**
     * GET /sakadmin/offline-licenses/lookup?system_id=MYSLIP-...
     * Live AJAX recall of Offline Business / Customer details by Local System ID
     */
    public function lookupBySystemId(): void
    {
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        $raw = (string)$this->request->input('system_id', '');
        $systemId = $this->extractSystemId($raw);

        if ($systemId === '') {
            $this->jsonError('System ID is required.', ['found' => false], 422);
            return;
        }

        // 1. Primary lookup in `offline_tenants`
        $tenant = $db->fetchOne(
            "SELECT * FROM `offline_tenants` WHERE `system_id` = :sid LIMIT 1",
            ['sid' => $systemId]
        );

        // 2. Fetch license history summary for this System ID
        $latestLic = $db->fetchOne(
            "SELECT `id`, `license_id`, `customer_name`, `company_name`, `mobile`, `deployment_mode`, `max_users`,
                    `duration_type`, `start_date`, `expiry_date`, `status`, `notes`, `created_at`
             FROM `offline_issued_licenses`
             WHERE `system_id` = :sid
             ORDER BY `id` DESC
             LIMIT 1",
            ['sid' => $systemId]
        );
        $licenseCount = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM `offline_issued_licenses` WHERE `system_id` = :sid",
            ['sid' => $systemId]
        );
        $activeExpiry = $db->fetchValue(
            "SELECT MAX(`expiry_date`) FROM `offline_issued_licenses` WHERE `system_id` = :sid AND `status` = 'active'",
            ['sid' => $systemId]
        );

        // 3. Optional secondary fallback in `offline_barcode_licenses`
        $barcodeRow = null;
        if (!$tenant && !$latestLic) {
            try {
                $barcodeRow = $db->fetchOne(
                    "SELECT `company_name`, `mobile`, `gstin`, `city`, `state`
                     FROM `offline_barcode_licenses`
                     WHERE `system_id` = :sid
                     ORDER BY `id` DESC
                     LIMIT 1",
                    ['sid' => $systemId]
                );
            } catch (\Throwable $e) {
                $barcodeRow = null;
            }
        }

        if (!$tenant && !$latestLic && !$barcodeRow) {
            $this->jsonSuccess('New System ID — no registered Offline Business found yet.', [
                'found' => false,
                'system_id' => $systemId,
                'is_valid_format' => OfflineLicenseCrypto::isValidSystemId($systemId),
            ]);
            return;
        }

        $source = $tenant ? 'offline_tenant' : ($latestLic ? 'issued_license' : 'barcode_license');
        $resolved = [
            'found' => true,
            'source' => $source,
            'tenant_id' => $tenant ? (int)$tenant['id'] : null,
            'system_id' => $systemId,
            'company_name' => (string)($tenant['company_name'] ?? $latestLic['company_name'] ?? $barcodeRow['company_name'] ?? ''),
            'customer_name' => (string)($tenant['customer_name'] ?? $latestLic['customer_name'] ?? $barcodeRow['company_name'] ?? ''),
            'mobile' => (string)($tenant['mobile'] ?? $latestLic['mobile'] ?? $barcodeRow['mobile'] ?? ''),
            'email' => (string)($tenant['email'] ?? ''),
            'gstin' => (string)($tenant['gstin'] ?? $barcodeRow['gstin'] ?? ''),
            'city' => (string)($tenant['city'] ?? $barcodeRow['city'] ?? ''),
            'state' => (string)($tenant['state'] ?? $barcodeRow['state'] ?? ''),
            'address' => (string)($tenant['address'] ?? ''),
            'deployment_mode' => (string)($tenant['deployment_mode'] ?? $latestLic['deployment_mode'] ?? 'standalone'),
            'max_users' => (int)($tenant['max_users'] ?? $latestLic['max_users'] ?? 1),
            'notes' => (string)($tenant['notes'] ?? $latestLic['notes'] ?? ''),
            'license_count' => $licenseCount,
            'last_expiry_date' => $activeExpiry ? (string)$activeExpiry : ($latestLic['expiry_date'] ?? ''),
            'last_license_status' => $latestLic ? (string)$latestLic['status'] : '',
        ];

        $this->jsonSuccess('Offline Business details recalled.', $resolved);
    }

    /**
     * POST /sakadmin/offline-licenses/tenants/store — Create or Update an Offline Business (Tenant)
     */
    public function storeTenant(): void
    {
        $this->validateCsrf();
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        $tenantId = (int)$this->request->input('tenant_id', 0);
        $systemId = $this->extractSystemId((string)$this->request->input('system_id', ''));
        $companyName = trim((string)$this->request->input('company_name', ''));
        $customerName = trim((string)$this->request->input('customer_name', ''));
        $mobile = preg_replace('/[^0-9+]/', '', trim((string)$this->request->input('mobile', '')));
        $email = trim((string)$this->request->input('email', ''));
        $gstin = strtoupper(trim((string)$this->request->input('gstin', '')));
        $city = trim((string)$this->request->input('city', ''));
        $state = trim((string)$this->request->input('state', ''));
        $address = trim((string)$this->request->input('address', ''));
        $mode = trim((string)$this->request->input('deployment_mode', 'standalone'));
        if (!in_array($mode, ['standalone', 'lan_server'], true)) {
            $mode = 'standalone';
        }
        $maxUsers = max(1, min(500, (int)$this->request->input('max_users', $mode === 'lan_server' ? 5 : 1)));
        $status = $this->request->input('status', 'active') === 'inactive' ? 'inactive' : 'active';
        $notes = trim((string)$this->request->input('notes', ''));

        if (!OfflineLicenseCrypto::isValidSystemId($systemId)) {
            $this->flash('danger', 'Invalid Local System ID format. Expected: MYSLIP-XXXX-XXXX-XXXX-XXXX.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }
        if ($companyName === '' || $customerName === '') {
            $this->flash('danger', 'Both Business Name and Customer / Owner Name are required.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        // Check duplicate System ID if editing a different record
        $dup = $db->fetchOne(
            "SELECT `id`, `company_name` FROM `offline_tenants` WHERE `system_id` = :sid LIMIT 1",
            ['sid' => $systemId]
        );
        if ($tenantId > 0 && $dup && (int)$dup['id'] !== $tenantId) {
            $this->flash('danger', "Local System ID [{$systemId}] is already registered to [{$dup['company_name']}].");
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        try {
            if ($tenantId > 0) {
                $db->execute(
                    "UPDATE `offline_tenants`
                     SET `system_id` = :sid,
                         `company_name` = :bname,
                         `customer_name` = :cname,
                         `mobile` = :mob,
                         `email` = :email,
                         `gstin` = :gstin,
                         `city` = :city,
                         `state` = :state,
                         `address` = :addr,
                         `deployment_mode` = :mode,
                         `max_users` = :musr,
                         `status` = :status,
                         `notes` = :notes
                     WHERE `id` = :id",
                    [
                        'sid' => $systemId,
                        'bname' => $companyName,
                        'cname' => $customerName,
                        'mob' => $mobile !== '' ? $mobile : null,
                        'email' => $email !== '' ? $email : null,
                        'gstin' => $gstin !== '' ? $gstin : null,
                        'city' => $city !== '' ? $city : null,
                        'state' => $state !== '' ? $state : null,
                        'addr' => $address !== '' ? $address : null,
                        'mode' => $mode,
                        'musr' => $maxUsers,
                        'status' => $status,
                        'notes' => $notes !== '' ? $notes : null,
                        'id' => $tenantId,
                    ]
                );
                AuditLog::log('Offline Business Tenant Updated', 'SuperAdmin', $tenantId, ['system_id' => $systemId, 'company_name' => $companyName]);
                $this->flash('success', "Offline Business [{$companyName}] ({$systemId}) updated successfully.");
            } else {
                $savedId = $this->upsertOfflineTenant($db, [
                    'system_id' => $systemId,
                    'company_name' => $companyName,
                    'customer_name' => $customerName,
                    'mobile' => $mobile,
                    'email' => $email,
                    'gstin' => $gstin,
                    'city' => $city,
                    'state' => $state,
                    'address' => $address,
                    'deployment_mode' => $mode,
                    'max_users' => $maxUsers,
                    'status' => $status,
                    'notes' => $notes,
                ]);
                AuditLog::log('Offline Business Tenant Created', 'SuperAdmin', $savedId, ['system_id' => $systemId, 'company_name' => $companyName]);
                $this->flash('success', "Offline Business [{$companyName}] ({$systemId}) saved! Entering this System ID will now auto-recall all details.");
            }
        } catch (\Throwable $e) {
            $this->flash('danger', 'Failed to save Offline Business: ' . $e->getMessage());
        }

        $this->redirect('/sakadmin/offline-licenses');
    }

    /**
     * POST /sakadmin/offline-licenses/tenants/delete/{id}
     */
    public function deleteTenant(int $id): void
    {
        $this->validateCsrf();
        OfflineLicenseMigrationService::ensureTables();
        $db = Database::getInstance();

        $row = $db->fetchOne("SELECT `id`, `company_name`, `system_id` FROM `offline_tenants` WHERE `id` = :id LIMIT 1", ['id' => $id]);
        if (!$row) {
            $this->flash('danger', 'Offline Business not found.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $db->execute("DELETE FROM `offline_tenants` WHERE `id` = :id", ['id' => $id]);
        AuditLog::log('Offline Business Tenant Deleted', 'SuperAdmin', $id, ['system_id' => $row['system_id'], 'company_name' => $row['company_name']]);
        $this->flash('warning', "Offline Business [{$row['company_name']}] removed from directory (issued license history preserved).");
        $this->redirect('/sakadmin/offline-licenses');
    }

    /**
     * Save / Import the ECDSA P-256 Private Signing Key matching MYSLIP Studio's Public Key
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
            $this->flash('danger', 'Signing key validation failed: the private key does not match the official MYSLIP Studio public verification key.');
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
        $this->flash('success', 'Offline License ECDSA Signing Key verified and stored securely! You can now generate signed licenses for MYSLIP Studio.');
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

        $systemId = $this->extractSystemId((string)$this->request->input('system_id', ''));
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
            $this->flash('danger', 'Invalid System ID format. Expected format: MYSLIP-XXXX-XXXX-XXXX-XXXX (copied from MYSLIP Studio).');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }
        if ($customerName === '') {
            $this->flash('danger', 'Customer / Licensee Name is required.');
            $this->redirect('/sakadmin/offline-licenses');
            return;
        }

        $startDate = parseDateToDb($this->request->input('start_date')) ?: date('Y-m-d');

        if ($durationType === 'custom') {
            $expiryDate = parseDateToDb($this->request->input('expiry_date'));
            if ($expiryDate === null || $expiryDate < $startDate) {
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
            // Generate compact 26-character hardware-bound key (MYLIC1-XXXX-XXXX-XXXX-XXXX, exact same length as System ID)
            $signedKey = OfflineLicenseCrypto::generateCompactLicenseKey($payload);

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

            // Auto-register / update this business in `offline_tenants` so future renewals recall it instantly by System ID
            $this->upsertOfflineTenant($db, [
                'system_id' => $systemId,
                'company_name' => $companyName !== '' ? $companyName : $customerName,
                'customer_name' => $customerName,
                'mobile' => $mobile,
                'deployment_mode' => $mode,
                'max_users' => $maxUsers,
                'notes' => $notes,
            ]);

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
