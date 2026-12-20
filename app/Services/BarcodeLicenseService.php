<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use RuntimeException;

/**
 * MYSLIP.IN — Premium Barcode Feature Entitlement & Offline Key Licensing Engine
 *
 * Dual-Edition Policy:
 *  1. Cloud Edition:
 *     - Barcode feature is EXCLUSIVELY available to companies on an active, non-expired
 *       `Premium Enterprise` plan (slug `premium`).
 *     - Not available on Trial, Starter, Standard, or any other Cloud plan.
 *
 *  2. Offline Edition (Standalone / LAN Server / LAN Client):
 *     - Barcode is a paid add-on activated via a System-ID + Company-ID bound license key.
 *     - Offline software generates a self-describing, integrity-checked Unique Request Key
 *       (`MSBC1-<base64url>.<checksum>`) embedding the hardware System ID AND company details
 *       (Company ID, Name, Mobile, GSTIN, City, State) so Cloud Super Admin immediately sees
 *       full company details when the key is entered — with ZERO internet required on Offline.
 *     - Super Admin issues a compact 26-character HMAC-SHA256 Barcode License Key:
 *       `MYBCL1-XXXX-XXXX-XXXX-XXXX` (exact same 26-char length as `MYSLIP-...` & `MYLIC1-...`)
 *       cryptographically bound to (System ID + Company ID + Expiry/Lifetime).
 */
class BarcodeLicenseService
{
    public const REQUEST_PREFIX = 'MSBC1';
    public const LICENSE_PREFIX = 'MYBCL1';
    public const SETTING_LICENSE_KEY = 'barcode_offline_license_key';
    public const SETTING_LICENSE_META = 'barcode_offline_license_meta';

    private const EPOCH_DATE = '2025-01-01';
    private const BASE32_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private static bool $superAdminTableChecked = false;
    private static array $entitlementCache = [];

    /* =========================================================================
     * 1. EDITION DETECTION & SYSTEM ID
     * ========================================================================= */

    public static function isOfflineEdition(): bool
    {
        if (class_exists('\App\Core\DeploymentContainer')) {
            try {
                return \App\Core\DeploymentContainer::runtime()->isOfflineMode();
            } catch (\Throwable $e) {
                // fallback below
            }
        }
        if (function_exists('app_mode')) {
            return in_array(strtolower((string)app_mode()), ['standalone', 'lan_server', 'lan_client'], true);
        }
        $envMode = strtolower(trim((string)(function_exists('env') ? env('APP_MODE', 'cloud') : 'cloud')));
        return in_array($envMode, ['standalone', 'lan_server', 'lan_client'], true);
    }

    public static function getLocalSystemId(): string
    {
        if (class_exists('\App\Adapters\License\OfflineLicenseAdapter')) {
            return \App\Adapters\License\OfflineLicenseAdapter::getSystemId();
        }
        // Fallback deterministic fingerprint (matches OfflineLicenseAdapter::getSystemId exactly)
        $parts = [
            'MYSLIP-SYS-V1',
            php_uname('m'),
            strtolower((string)($_SERVER['COMPUTERNAME'] ?? gethostname())),
        ];
        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            $regOut = @shell_exec('reg query "HKLM\SOFTWARE\Microsoft\Cryptography" /v MachineGuid 2>nul');
            if (is_string($regOut) && preg_match('/MachineGuid\s+REG_SZ\s+([^\r\n]+)/i', $regOut, $m)) {
                $parts[] = strtolower(trim($m[1]));
            }
            $csUuid = @shell_exec('wmic csproduct get uuid 2>nul');
            if (is_string($csUuid) && preg_match('/([0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12})/i', $csUuid, $um)) {
                $parts[] = strtolower(trim($um[1]));
            }
        }
        $hex16 = strtoupper(substr(hash('sha256', implode('|', $parts)), 0, 16));
        return 'MYSLIP-' . implode('-', str_split($hex16, 4));
    }

    /* =========================================================================
     * 2. CRYPTOGRAPHIC PRIMITIVES (SHARED BETWEEN CLOUD SUPER ADMIN & OFFLINE)
     * ========================================================================= */

    private static function getBarcodeHmacSecret(): string
    {
        $override = trim((string)(function_exists('env') ? env('MYSLIP_BARCODE_LICENSE_SECRET', '') : ''));
        if ($override !== '') {
            return hash('sha256', 'MYSLIP-BC-OVERRIDE|' . $override, true);
        }
        $parts = [
            'SAKSOFTLABS',
            'MYSLIP-BARCODE-ADDON-V1',
            'b73e91c4a0d52f88',
            '4e29d61c7b8a30f5',
            hash('sha256', OfflineLicenseCrypto::DEFAULT_PUBLIC_KEY_PEM),
        ];
        return hash('sha256', implode('#', $parts), true);
    }

    private static function computeRequestChecksum(string $b64Payload): string
    {
        return strtoupper(substr(hash_hmac('sha256', self::REQUEST_PREFIX . '|REQ|' . $b64Payload, self::getBarcodeHmacSecret()), 0, 8));
    }

    private static function base32Encode10(string $bytes10): string
    {
        if (strlen($bytes10) !== 10) {
            throw new RuntimeException('Barcode license payload must be exactly 10 bytes.');
        }
        $bits = '';
        for ($i = 0; $i < 10; $i++) {
            $bits .= str_pad(decbin(ord($bytes10[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        for ($i = 0; $i < 80; $i += 5) {
            $out .= self::BASE32_ALPHABET[bindec(substr($bits, $i, 5))];
        }
        return $out;
    }

    private static function base32Decode16(string $code16): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code16));
        $clean = strtr($clean, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($clean) !== 16) {
            throw new RuntimeException('Barcode License Key must be 26 characters (format: MYBCL1-XXXX-XXXX-XXXX-XXXX).');
        }
        $bits = '';
        for ($i = 0; $i < 16; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                throw new RuntimeException('Barcode License Key contains an invalid character: ' . $clean[$i]);
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        for ($i = 0; $i < 80; $i += 8) {
            $bytes .= chr(bindec(substr($bits, $i, 8)));
        }
        return $bytes;
    }

    public static function normalizeBarcodeLicenseKey(string $raw): string
    {
        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($raw)));
        if (str_starts_with($alnum, self::LICENSE_PREFIX)) {
            $body = substr($alnum, strlen(self::LICENSE_PREFIX));
        } else {
            $body = $alnum;
        }
        $body = strtr($body, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($body) === 16) {
            return self::LICENSE_PREFIX . '-' . implode('-', str_split($body, 4));
        }
        return strtoupper(trim($raw));
    }

    /* =========================================================================
     * 3. UNIQUE SYSTEM + COMPANY REQUEST KEY (GENERATED OFFLINE, DECODED IN CLOUD)
     * ========================================================================= */

    /**
     * Build a self-describing, integrity-checked Unique Barcode Request Key for an Offline company.
     * Format: MSBC1-<base64url(deflated_json)>.<8-char-checksum>
     */
    public static function buildCompanyRequestKey(int $companyId, ?string $systemIdOverride = null): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required to generate Barcode Request Key.');
        }

        $db = Database::getInstance();
        $company = $db->fetchOne(
            "SELECT `id`, `company_name`, `business_name`, `mobile`, `email`, `gstin`, `city`, `state`
             FROM `companies` WHERE `id` = :id LIMIT 1",
            ['id' => $companyId]
        );
        if (!$company) {
            throw new RuntimeException('Company profile not found.');
        }

        $systemId = OfflineLicenseCrypto::normalizeSystemId($systemIdOverride ?: self::getLocalSystemId());
        if (!OfflineLicenseCrypto::isValidSystemId($systemId)) {
            throw new RuntimeException('Unable to read a valid Local System ID.');
        }

        $companyName = trim((string)($company['company_name'] ?: ($company['business_name'] ?: 'Company #' . $companyId)));
        $payload = [
            'v'   => 1,
            's'   => $systemId,
            'cid' => (int)$company['id'],
            'cn'  => mb_substr($companyName, 0, 80),
            'mob' => mb_substr(preg_replace('/[^0-9+]/', '', (string)($company['mobile'] ?? '')), 0, 16),
            'gst' => mb_substr(strtoupper(trim((string)($company['gstin'] ?? ''))), 0, 18),
            'ct'  => mb_substr(trim((string)($company['city'] ?? '')), 0, 40),
            'st'  => mb_substr(trim((string)($company['state'] ?? '')), 0, 40),
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $rawBytes = function_exists('gzdeflate') ? gzdeflate((string)$json, 9) : (string)$json;
        $b64 = OfflineLicenseCrypto::base64UrlEncode((string)$rawBytes);
        $chk = self::computeRequestChecksum($b64);
        $requestKey = self::REQUEST_PREFIX . '-' . $b64 . '.' . $chk;

        return [
            'request_key' => $requestKey,
            'system_id' => $systemId,
            'company_id' => (int)$company['id'],
            'company_name' => $payload['cn'],
            'mobile' => $payload['mob'],
            'gstin' => $payload['gst'],
            'city' => $payload['ct'],
            'state' => $payload['st'],
        ];
    }

    /**
     * Decode and verify a customer's Unique Barcode Request Key (`MSBC1-...`) in Super Admin Panel.
     * Works 100% offline/statelessly without querying the customer's local database.
     */
    public static function decodeCompanyRequestKey(string $rawCode): array
    {
        $clean = preg_replace('/\s+/', '', trim($rawCode));
        if (!preg_match('/^MSBC1-([A-Za-z0-9_-]+)\.([A-Fa-f0-9]{8})$/', $clean, $m)) {
            throw new RuntimeException('Invalid Barcode Unique Key format. Please paste the complete key starting with MSBC1- copied from Myslip - Electron.');
        }

        $b64 = $m[1];
        $givenChk = strtoupper($m[2]);
        $expectedChk = self::computeRequestChecksum($b64);
        if (!hash_equals($expectedChk, $givenChk)) {
            throw new RuntimeException('Barcode Unique Key checksum mismatch. Please ask the customer to re-copy the full key without missing characters.');
        }

        $rawBytes = OfflineLicenseCrypto::base64UrlDecode($b64);
        if ($rawBytes === false || $rawBytes === '') {
            throw new RuntimeException('Unable to decode Barcode Unique Key payload.');
        }

        $json = function_exists('gzinflate') ? @gzinflate($rawBytes) : false;
        if ($json === false) {
            $json = $rawBytes;
        }

        $data = json_decode((string)$json, true);
        if (!is_array($data) || empty($data['s']) || empty($data['cid'])) {
            throw new RuntimeException('Decoded Barcode Unique Key is incomplete or corrupted.');
        }

        $systemId = OfflineLicenseCrypto::normalizeSystemId((string)$data['s']);
        if (!OfflineLicenseCrypto::isValidSystemId($systemId)) {
            throw new RuntimeException('Decoded System ID inside the Unique Key is invalid.');
        }

        $companyId = (int)$data['cid'];
        if ($companyId <= 0) {
            throw new RuntimeException('Decoded Company ID inside the Unique Key is invalid.');
        }

        return [
            'request_key' => $clean,
            'system_id' => $systemId,
            'company_id' => $companyId,
            'company_name' => trim((string)($data['cn'] ?? ('Company #' . $companyId))),
            'mobile' => trim((string)($data['mob'] ?? '')),
            'gstin' => strtoupper(trim((string)($data['gst'] ?? ''))),
            'city' => trim((string)($data['ct'] ?? '')),
            'state' => trim((string)($data['st'] ?? '')),
        ];
    }

    /* =========================================================================
     * 4. GENERATE & VERIFY 26-CHAR BARCODE LICENSE KEY (MYBCL1-XXXX-XXXX-XXXX-XXXX)
     * ========================================================================= */

    /**
     * Generate a compact 26-character Hardware + Company bound Offline Barcode License Key.
     * `$expiryDate = null` generates a Perpetual / Lifetime Barcode License.
     */
    public static function generateBarcodeLicenseKey(string $systemId, int $companyId, ?string $expiryDate = null): string
    {
        $normSysId = OfflineLicenseCrypto::normalizeSystemId($systemId);
        if (!OfflineLicenseCrypto::isValidSystemId($normSysId)) {
            throw new RuntimeException('Invalid System ID.');
        }
        if ($companyId <= 0) {
            throw new RuntimeException('Invalid Company ID.');
        }

        $expiryDays = 0; // 0 = Lifetime / Perpetual
        if ($expiryDate !== null && trim($expiryDate) !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($expiryDate))) {
                throw new RuntimeException('Invalid expiry date format (expected YYYY-MM-DD).');
            }
            $epochTs = strtotime(self::EPOCH_DATE . ' 00:00:00 UTC');
            $expTs = strtotime(trim($expiryDate) . ' 00:00:00 UTC');
            $expiryDays = (int)round(($expTs - $epochTs) / 86400);
            if ($expiryDays < 1 || $expiryDays > 16383) {
                throw new RuntimeException('Expiry date must be between 2025-01-02 and 2069-11-09.');
            }
        }

        $compSlot = $companyId & 0x3FF; // 10 bits
        $hdr = (($expiryDays & 0x3FFF) << 10) | $compSlot;
        $header3Bytes = chr(($hdr >> 16) & 0xFF)
            . chr(($hdr >> 8) & 0xFF)
            . chr($hdr & 0xFF);

        // 56-bit (7-byte) HMAC-SHA256 tag strictly bound to (System ID + exact Company ID + Header)
        $tag7Bytes = substr(
            hash_hmac('sha256', self::LICENSE_PREFIX . '|' . $normSysId . '|' . $companyId . '|' . $header3Bytes, self::getBarcodeHmacSecret(), true),
            0,
            7
        );

        $code16 = self::base32Encode10($header3Bytes . $tag7Bytes);
        return self::LICENSE_PREFIX . '-' . implode('-', str_split($code16, 4));
    }

    /**
     * Verify a 26-char Barcode License Key (`MYBCL1-...`) against a specific local System ID & Company ID.
     */
    public static function verifyBarcodeLicenseKey(string $rawKey, string $expectedSystemId, int $expectedCompanyId): array
    {
        $normSysId = OfflineLicenseCrypto::normalizeSystemId($expectedSystemId);
        if (!OfflineLicenseCrypto::isValidSystemId($normSysId)) {
            throw new RuntimeException('Local System ID is unavailable for Barcode license verification.');
        }
        if ($expectedCompanyId <= 0) {
            throw new RuntimeException('Active Company ID is required for Barcode license verification.');
        }

        $normalized = self::normalizeBarcodeLicenseKey($rawKey);
        if (!preg_match('/^MYBCL1-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $normalized)) {
            throw new RuntimeException('Invalid Barcode License Key format. Expected: MYBCL1-XXXX-XXXX-XXXX-XXXX.');
        }

        $body16 = str_replace('-', '', substr($normalized, strlen(self::LICENSE_PREFIX) + 1));
        $bytes10 = self::base32Decode16($body16);
        $header3Bytes = substr($bytes10, 0, 3);
        $givenTag = substr($bytes10, 3, 7);

        $expectedTag = substr(
            hash_hmac('sha256', self::LICENSE_PREFIX . '|' . $normSysId . '|' . $expectedCompanyId . '|' . $header3Bytes, self::getBarcodeHmacSecret(), true),
            0,
            7
        );

        if (!hash_equals($expectedTag, $givenTag)) {
            throw new RuntimeException('Barcode License Key verification failed! This key is invalid or belongs to a different computer or company.');
        }

        $hdr = (ord($header3Bytes[0]) << 16) | (ord($header3Bytes[1]) << 8) | ord($header3Bytes[2]);
        $expiryDays = ($hdr >> 10) & 0x3FFF;
        $isLifetime = ($expiryDays === 0);
        $expiryDate = null;

        if (!$isLifetime) {
            $epochTs = strtotime(self::EPOCH_DATE . ' 00:00:00 UTC');
            $expiryDate = gmdate('Y-m-d', $epochTs + ($expiryDays * 86400));
            if (date('Y-m-d') > $expiryDate) {
                throw new RuntimeException("This Barcode License Key expired on {$expiryDate}. Please renew with Super Admin.");
            }
        }

        return [
            'valid' => true,
            'license_key' => $normalized,
            'system_id' => $normSysId,
            'company_id' => $expectedCompanyId,
            'is_lifetime' => $isLifetime,
            'expiry_date' => $expiryDate,
        ];
    }

    /* =========================================================================
     * 5. UNIFIED ENTITLEMENT CHECK (CLOUD PLAN vs OFFLINE LICENSE)
     * ========================================================================= */

    /**
     * Authoritative Cloud plan eligibility check:
     * Barcode is ONLY available in `Premium Enterprise` (slug `premium`) active paid subscriptions.
     */
    public static function getCloudPlanStatus(int $companyId): array
    {
        if ($companyId <= 0) {
            return ['eligible' => false, 'plan_name' => 'None', 'plan_slug' => '', 'status' => 'none', 'reason' => 'No active company selected.'];
        }

        $sub = SubscriptionEngine::getCompanySubscription($companyId);
        if (!$sub) {
            return [
                'eligible' => false,
                'plan_name' => 'No Active Plan',
                'plan_slug' => '',
                'status' => 'none',
                'reason' => 'Barcode is only available in the Premium Enterprise Cloud plan.',
            ];
        }

        $slug = strtolower(trim((string)($sub['plan_slug'] ?? '')));
        $name = trim((string)($sub['plan_name'] ?? ''));
        $status = strtolower(trim((string)($sub['status'] ?? '')));
        $expiry = (string)($sub['expiry_date'] ?? '');

        $isPremiumEnterprise = ($slug === 'premium' || stripos($name, 'premium enterprise') !== false);
        $isActivePaid = ($status === 'active') && ($expiry === '' || $expiry >= date('Y-m-d'));

        if ($isPremiumEnterprise && $isActivePaid) {
            return [
                'eligible' => true,
                'plan_name' => $name ?: 'Premium Enterprise',
                'plan_slug' => $slug,
                'status' => $status,
                'expiry_date' => $expiry,
                'reason' => 'Included in your active Premium Enterprise plan.',
            ];
        }

        return [
            'eligible' => false,
            'plan_name' => $name ?: 'Current Plan',
            'plan_slug' => $slug,
            'status' => $status,
            'expiry_date' => $expiry,
            'reason' => 'Barcode is exclusively available in the Premium Enterprise Cloud plan (not included in ' . ($name ?: 'your current plan') . ').',
        ];
    }

    /**
     * Authoritative Offline Barcode license check for a specific company on this machine.
     */
    public static function getOfflineLicenseStatus(int $companyId): array
    {
        if ($companyId <= 0) {
            return ['licensed' => false, 'reason' => 'No active company selected.'];
        }

        GlobalSettingsService::ensureTable();
        $db = Database::getInstance();
        $storedKey = (string)($db->fetchValue(
            "SELECT `setting_value` FROM `company_settings` WHERE `company_id` = :cid AND `setting_key` = :sk LIMIT 1",
            ['cid' => $companyId, 'sk' => self::SETTING_LICENSE_KEY]
        ) ?: '');

        if (trim($storedKey) === '') {
            return [
                'licensed' => false,
                'license_key' => null,
                'is_lifetime' => false,
                'expiry_date' => null,
                'reason' => 'Barcode add-on license is required to enable Barcode in Myslip Offline.',
            ];
        }

        try {
            $verified = self::verifyBarcodeLicenseKey($storedKey, self::getLocalSystemId(), $companyId);
            return [
                'licensed' => true,
                'license_key' => $verified['license_key'],
                'is_lifetime' => $verified['is_lifetime'],
                'expiry_date' => $verified['expiry_date'],
                'reason' => $verified['is_lifetime']
                    ? 'Activated (Lifetime Offline Barcode License)'
                    : 'Activated (Valid until ' . $verified['expiry_date'] . ')',
            ];
        } catch (\Throwable $e) {
            return [
                'licensed' => false,
                'license_key' => $storedKey,
                'is_lifetime' => false,
                'expiry_date' => null,
                'reason' => $e->getMessage(),
            ];
        }
    }

    /**
     * Single source of truth checked across GlobalSettingsService, BarcodeController, and views.
     */
    public static function getEntitlement(?int $companyId = null, bool $fresh = false): array
    {
        $cid = $companyId ?? (int)(Session::getCompanyId() ?? 0);
        if (!$fresh && isset(self::$entitlementCache[$cid])) {
            return self::$entitlementCache[$cid];
        }

        $isOffline = self::isOfflineEdition();
        if ($isOffline) {
            $st = self::getOfflineLicenseStatus($cid);
            $res = [
                'mode' => 'offline',
                'is_offline' => true,
                'entitled' => !empty($st['licensed']),
                'requires_offline_license' => true,
                'license_key' => $st['license_key'] ?? null,
                'is_lifetime' => !empty($st['is_lifetime']),
                'expiry_date' => $st['expiry_date'] ?? null,
                'plan_name' => null,
                'reason' => (string)($st['reason'] ?? ''),
            ];
        } else {
            $st = self::getCloudPlanStatus($cid);
            $res = [
                'mode' => 'cloud',
                'is_offline' => false,
                'entitled' => !empty($st['eligible']),
                'requires_offline_license' => false,
                'license_key' => null,
                'is_lifetime' => false,
                'expiry_date' => $st['expiry_date'] ?? null,
                'plan_name' => $st['plan_name'] ?? 'Current Plan',
                'reason' => (string)($st['reason'] ?? ''),
            ];
        }

        self::$entitlementCache[$cid] = $res;
        return $res;
    }

    public static function hasValidEntitlement(?int $companyId = null, bool $fresh = false): bool
    {
        $ent = self::getEntitlement($companyId, $fresh);
        return !empty($ent['entitled']);
    }

    /**
     * Verify and persist an Offline Barcode License Key for `$companyId`, and immediately enable Barcode.
     */
    public static function activateOfflineBarcodeLicense(int $companyId, string $rawKey, int $userId = 0): array
    {
        if (!self::isOfflineEdition()) {
            throw new RuntimeException('Offline Barcode license activation is only available in Myslip Offline Edition.');
        }

        $verified = self::verifyBarcodeLicenseKey($rawKey, self::getLocalSystemId(), $companyId);

        GlobalSettingsService::ensureTable();
        $db = Database::getInstance();
        $metaJson = json_encode([
            'license_key' => $verified['license_key'],
            'system_id' => $verified['system_id'],
            'company_id' => $companyId,
            'is_lifetime' => $verified['is_lifetime'],
            'expiry_date' => $verified['expiry_date'],
            'activated_by' => $userId ?: null,
            'activated_at' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_SLASHES);

        $db->transaction(function (Database $db) use ($companyId, $verified, $metaJson) {
            foreach ([
                self::SETTING_LICENSE_KEY => $verified['license_key'],
                self::SETTING_LICENSE_META => (string)$metaJson,
                GlobalSettingsService::KEY_ENABLE_BARCODE => '1',
            ] as $sKey => $sVal) {
                $db->execute(
                    "INSERT INTO `company_settings` (`company_id`, `setting_key`, `setting_value`, `created_at`, `updated_at`)
                     VALUES (:cid, :sk, :sv, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()",
                    ['cid' => $companyId, 'sk' => $sKey, 'sv' => $sVal]
                );
            }
        });

        self::clearCache($companyId);
        GlobalSettingsService::clearCache($companyId);
        BarcodeService::ensureSchemaAndPermissions();

        return $verified;
    }

    public static function clearCache(?int $companyId = null): void
    {
        if ($companyId === null) {
            self::$entitlementCache = [];
        } else {
            unset(self::$entitlementCache[$companyId]);
        }
    }

    /* =========================================================================
     * 6. SUPER ADMIN LEDGER TABLE MIGRATION
     * ========================================================================= */

    public static function ensureSuperAdminTable(): void
    {
        if (self::$superAdminTableChecked) {
            return;
        }
        try {
            $db = Database::getInstance();
            if ($db->getConnection()->inTransaction()) {
                return;
            }
            $sqlFile = dirname(__DIR__, 2) . '/database/migrations/2026_12_20_create_offline_barcode_licenses.sql';
            if (file_exists($sqlFile)) {
                $sql = (string)preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($sqlFile));
                foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                    if ($stmt !== '') {
                        $db->execute($stmt);
                    }
                }
            }
            self::$superAdminTableChecked = true;
        } catch (\Throwable $e) {
            error_log('BarcodeLicenseService::ensureSuperAdminTable warning: ' . $e->getMessage());
        }
    }
}
