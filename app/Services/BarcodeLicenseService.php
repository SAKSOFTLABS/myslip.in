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
 *     - Offline software generates a deterministic 26-character System+Company Unique Key:
 *       `MYSLPB-XXXX-XXXX-XXXX-XXXX` (`MYSLPB` fixed + 16 uppercase hex chars bound to Hardware System ID + Company ID).
 *     - Cloud Super Admin enters `MYSLPB-XXXX-XXXX-XXXX-XXXX` (or pastes the key + company details snippet)
 *       at `/sakadmin/barcode-licenses`, automatically resolves/displays Company Details, and generates
 *       a matching 26-character HMAC-SHA256 Barcode License Key:
 *       `MYBCL1-XXXX-XXXX-XXXX-XXXX` strictly locked to that exact `MYSLPB-...` key.
 */
class BarcodeLicenseService
{
    public const BARCODE_SYSTEM_KEY_PREFIX = 'MYSLPB';
    public const LICENSE_PREFIX = 'MYBCL1';
    public const SETTING_LICENSE_KEY = 'barcode_offline_license_key';
    public const SETTING_LICENSE_META = 'barcode_offline_license_meta';

    private const EPOCH_DATE = '2025-01-01';
    private const BASE32_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private static bool $superAdminTableChecked = false;
    private static array $entitlementCache = [];

    /* =========================================================================
     * 1. EDITION DETECTION & HARDWARE SYSTEM ID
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
     * 2. CRYPTOGRAPHIC PRIMITIVES & KEY NORMALIZATION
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

    /**
     * Deterministically generate the 26-char System + Company Barcode Key:
     * Format: MYSLPB-XXXX-XXXX-XXXX-XXXX (`MYSLPB` is fixed).
     */
    public static function buildBarcodeSystemKey(string $hardwareSystemId, int $companyId): string
    {
        $normSysId = OfflineLicenseCrypto::normalizeSystemId($hardwareSystemId);
        if (!OfflineLicenseCrypto::isValidSystemId($normSysId)) {
            throw new RuntimeException('Invalid local System ID.');
        }
        if ($companyId <= 0) {
            throw new RuntimeException('Invalid Company ID.');
        }
        $hex16 = strtoupper(substr(hash('sha256', self::BARCODE_SYSTEM_KEY_PREFIX . '|V1|' . $normSysId . '|' . $companyId), 0, 16));
        return self::BARCODE_SYSTEM_KEY_PREFIX . '-' . implode('-', str_split($hex16, 4));
    }

    public static function normalizeBarcodeSystemKey(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        if (preg_match('/MYSLPB[-\s]?([A-F0-9]{4})[-\s]?([A-F0-9]{4})[-\s]?([A-F0-9]{4})[-\s]?([A-F0-9]{4})/i', $clean, $m)) {
            return self::BARCODE_SYSTEM_KEY_PREFIX . '-' . strtoupper($m[1] . '-' . $m[2] . '-' . $m[3] . '-' . $m[4]);
        }
        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $clean));
        if (str_starts_with($alnum, self::BARCODE_SYSTEM_KEY_PREFIX)) {
            $body = substr($alnum, strlen(self::BARCODE_SYSTEM_KEY_PREFIX));
            if (preg_match('/^[A-F0-9]{16}$/', $body)) {
                return self::BARCODE_SYSTEM_KEY_PREFIX . '-' . implode('-', str_split($body, 4));
            }
        }
        return $clean;
    }

    public static function isValidBarcodeSystemKey(string $key): bool
    {
        return (bool)preg_match('/^MYSLPB-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}$/', self::normalizeBarcodeSystemKey($key));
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
     * 3. OFFLINE COMPANY BARCODE KEY + SUPER ADMIN LOOKUP / SMART PARSING
     * ========================================================================= */

    /**
     * Build the active company's fixed-prefix `MYSLPB-XXXX-XXXX-XXXX-XXXX` Barcode System Key
     * along with company metadata and a ready-to-share WhatsApp snippet.
     */
    public static function buildCompanyRequestKey(int $companyId, ?string $systemIdOverride = null): array
    {
        if ($companyId <= 0) {
            throw new RuntimeException('Active company is required to generate Barcode System Key.');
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

        $hardwareSysId = OfflineLicenseCrypto::normalizeSystemId($systemIdOverride ?: self::getLocalSystemId());
        if (!OfflineLicenseCrypto::isValidSystemId($hardwareSysId)) {
            throw new RuntimeException('Unable to read a valid Local System ID.');
        }

        $barcodeSystemKey = self::buildBarcodeSystemKey($hardwareSysId, (int)$company['id']);
        $companyName = trim((string)($company['company_name'] ?: ($company['business_name'] ?: 'Company #' . $companyId)));
        $mobile = preg_replace('/[^0-9+]/', '', (string)($company['mobile'] ?? ''));
        $gstin = strtoupper(trim((string)($company['gstin'] ?? '')));
        $city = trim((string)($company['city'] ?? ''));
        $state = trim((string)($company['state'] ?? ''));
        $location = implode(', ', array_filter([$city, $state], fn($v) => $v !== ''));

        $shareLines = [
            "Barcode Key: {$barcodeSystemKey}",
            "Company: {$companyName} (#{$company['id']})",
        ];
        if ($mobile !== '') $shareLines[] = "Mobile: {$mobile}";
        if ($gstin !== '') $shareLines[] = "GSTIN: {$gstin}";
        if ($location !== '') $shareLines[] = "Location: {$location}";

        return [
            'barcode_system_key' => $barcodeSystemKey,
            'request_key' => $barcodeSystemKey,
            'share_text' => implode("\n", $shareLines),
            'system_id' => $hardwareSysId,
            'company_id' => (int)$company['id'],
            'company_name' => $companyName,
            'mobile' => $mobile,
            'gstin' => $gstin,
            'city' => $city,
            'state' => $state,
        ];
    }

    /**
     * Parse either a bare `MYSLPB-XXXX-XXXX-XXXX-XXXX` key OR a full WhatsApp/text block containing
     * the key and company details, AND cross-lookup existing Super Admin records (`offline_barcode_licenses`
     * + `offline_issued_licenses`) so Super Admin sees full company details automatically!
     */
    public static function resolveKeyForSuperAdmin(string $rawInput): array
    {
        $text = trim($rawInput);
        $barcodeKey = self::normalizeBarcodeSystemKey($text);
        if (!self::isValidBarcodeSystemKey($barcodeKey)) {
            throw new RuntimeException('Invalid Barcode System Key. Expected format: MYSLPB-XXXX-XXXX-XXXX-XXXX (26 characters, starting with MYSLPB).');
        }

        // Extract optional company details if pasted from "Copy Key + Company Details"
        $parsed = [
            'company_id' => 1,
            'company_name' => '',
            'mobile' => '',
            'gstin' => '',
            'city' => '',
            'state' => '',
        ];
        if (preg_match('/^Company\s*:\s*(.+)$/mi', $text, $m)) {
            $cn = trim($m[1]);
            if (preg_match('/^(.*?)\s*\(#(\d+)\)\s*$/', $cn, $cm)) {
                $parsed['company_name'] = trim($cm[1]);
                $parsed['company_id'] = max(1, (int)$cm[2]);
            } else {
                $parsed['company_name'] = $cn;
            }
        }
        if (preg_match('/^Mobile\s*:\s*([0-9+\-\s]+)$/mi', $text, $m)) {
            $parsed['mobile'] = preg_replace('/[^0-9+]/', '', trim($m[1]));
        }
        if (preg_match('/^GSTIN\s*:\s*([A-Z0-9]+)$/mi', $text, $m)) {
            $parsed['gstin'] = strtoupper(trim($m[1]));
        }
        if (preg_match('/^Location\s*:\s*(.+)$/mi', $text, $m)) {
            $parts = array_map('trim', explode(',', trim($m[1]), 2));
            if (count($parts) === 2) {
                $parsed['city'] = $parts[0];
                $parsed['state'] = $parts[1];
            } elseif (count($parts) === 1) {
                $parsed['state'] = $parts[0];
            }
        }

        // Lookup in Super Admin ledgers (1. offline_barcode_licenses, 2. offline_issued_licenses)
        self::ensureSuperAdminTable();
        $db = Database::getInstance();

        $matchedSource = 'manual';
        $hardwareSysId = '';
        $existingLicenses = $db->fetchAll(
            "SELECT `id`, `license_id`, `system_id`, `company_local_id`, `company_name`, `mobile`, `gstin`, `city`, `state`, `validity_type`, `expiry_date`, `license_key`, `status`, `created_at`
             FROM `offline_barcode_licenses`
             WHERE `request_code` = :bk OR `system_id` = :bk2
             ORDER BY `id` DESC LIMIT 10",
            ['bk' => $barcodeKey, 'bk2' => $barcodeKey]
        );

        if (!empty($existingLicenses)) {
            $latest = $existingLicenses[0];
            $matchedSource = 'barcode_ledger';
            $hardwareSysId = (string)($latest['system_id'] ?? '');
            if ($parsed['company_name'] === '' && !empty($latest['company_name'])) {
                $parsed['company_name'] = (string)$latest['company_name'];
            }
            if ((int)$parsed['company_id'] <= 1 && !empty($latest['company_local_id'])) {
                $parsed['company_id'] = (int)$latest['company_local_id'];
            }
            if ($parsed['mobile'] === '' && !empty($latest['mobile'])) {
                $parsed['mobile'] = (string)$latest['mobile'];
            }
            if ($parsed['gstin'] === '' && !empty($latest['gstin'])) {
                $parsed['gstin'] = (string)$latest['gstin'];
            }
            if ($parsed['city'] === '' && !empty($latest['city'])) {
                $parsed['city'] = (string)$latest['city'];
            }
            if ($parsed['state'] === '' && !empty($latest['state'])) {
                $parsed['state'] = (string)$latest['state'];
            }
        }

        // Cross-match against offline_issued_licenses (scans distinct hardware System IDs for company slots 1..15)
        if ($matchedSource === 'manual' || $hardwareSysId === '' || $hardwareSysId === $barcodeKey) {
            try {
                $hasOffTbl = !empty($db->fetchAll("SHOW TABLES LIKE 'offline_issued_licenses'"));
                if ($hasOffTbl) {
                    $offRows = $db->fetchAll(
                        "SELECT `system_id`, `customer_name`, `company_name`, `mobile`, `deployment_mode`
                         FROM `offline_issued_licenses`
                         ORDER BY `id` DESC LIMIT 500"
                    );
                    $seenSys = [];
                    foreach ($offRows as $orow) {
                        $candSys = OfflineLicenseCrypto::normalizeSystemId((string)($orow['system_id'] ?? ''));
                        if ($candSys === '' || isset($seenSys[$candSys]) || !OfflineLicenseCrypto::isValidSystemId($candSys)) {
                            continue;
                        }
                        $seenSys[$candSys] = true;
                        for ($slot = 1; $slot <= 15; $slot++) {
                            if (self::buildBarcodeSystemKey($candSys, $slot) === $barcodeKey) {
                                $hardwareSysId = $candSys;
                                $parsed['company_id'] = $slot;
                                if ($parsed['company_name'] === '') {
                                    $parsed['company_name'] = trim((string)($orow['company_name'] ?: ($orow['customer_name'] ?? '')));
                                }
                                if ($parsed['mobile'] === '' && !empty($orow['mobile'])) {
                                    $parsed['mobile'] = (string)$orow['mobile'];
                                }
                                $matchedSource = 'offline_license_ledger';
                                break 2;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Non-fatal
            }
        }

        if ($matchedSource === 'manual' && $parsed['company_name'] !== '') {
            $matchedSource = 'pasted_details';
        }

        return [
            'barcode_system_key' => $barcodeKey,
            'hardware_system_id' => $hardwareSysId,
            'company_id' => (int)$parsed['company_id'],
            'company_name' => $parsed['company_name'],
            'mobile' => $parsed['mobile'],
            'gstin' => $parsed['gstin'],
            'city' => $parsed['city'],
            'state' => $parsed['state'],
            'matched_source' => $matchedSource,
            'existing_licenses' => $existingLicenses,
        ];
    }

    /* =========================================================================
     * 4. GENERATE & VERIFY 26-CHAR BARCODE LICENSE KEY (MYBCL1-XXXX-XXXX-XXXX-XXXX)
     * ========================================================================= */

    /**
     * Generate a compact 26-character Barcode License Key strictly bound to `MYSLPB-XXXX-XXXX-XXXX-XXXX`.
     * `$expiryDate = null` generates a Perpetual / Lifetime Barcode License.
     */
    public static function generateBarcodeLicenseKey(string $barcodeSystemKey, ?string $expiryDate = null): string
    {
        $normKey = self::normalizeBarcodeSystemKey($barcodeSystemKey);
        if (!self::isValidBarcodeSystemKey($normKey)) {
            throw new RuntimeException('Invalid Barcode System Key. Expected format: MYSLPB-XXXX-XXXX-XXXX-XXXX.');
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

        // 24-bit header: [expiryDays:14][version:4=1][flags:6=0]
        $hdr = (($expiryDays & 0x3FFF) << 10) | (1 << 6);
        $header3Bytes = chr(($hdr >> 16) & 0xFF)
            . chr(($hdr >> 8) & 0xFF)
            . chr($hdr & 0xFF);

        // 56-bit (7-byte) HMAC-SHA256 tag strictly bound to `MYSLPB-XXXX-XXXX-XXXX-XXXX` + Header
        $tag7Bytes = substr(
            hash_hmac('sha256', self::LICENSE_PREFIX . '|' . $normKey . '|' . $header3Bytes, self::getBarcodeHmacSecret(), true),
            0,
            7
        );

        $code16 = self::base32Encode10($header3Bytes . $tag7Bytes);
        return self::LICENSE_PREFIX . '-' . implode('-', str_split($code16, 4));
    }

    /**
     * Verify a 26-char Barcode License Key (`MYBCL1-...`) against the local company's `MYSLPB-...` key.
     */
    public static function verifyBarcodeLicenseKey(string $rawKey, string $expectedBarcodeSystemKey): array
    {
        $normTarget = self::normalizeBarcodeSystemKey($expectedBarcodeSystemKey);
        if (!self::isValidBarcodeSystemKey($normTarget)) {
            throw new RuntimeException('Local Barcode System Key is unavailable for verification.');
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
            hash_hmac('sha256', self::LICENSE_PREFIX . '|' . $normTarget . '|' . $header3Bytes, self::getBarcodeHmacSecret(), true),
            0,
            7
        );

        if (!hash_equals($expectedTag, $givenTag)) {
            throw new RuntimeException("Barcode License Key verification failed! This license does not match [{$normTarget}] (wrong computer or different company).");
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
            'barcode_system_key' => $normTarget,
            'is_lifetime' => $isLifetime,
            'expiry_date' => $expiryDate,
        ];
    }

    /* =========================================================================
     * 5. UNIFIED ENTITLEMENT CHECK (CLOUD PLAN vs OFFLINE LICENSE)
     * ========================================================================= */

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
            $expectedBcKey = self::buildBarcodeSystemKey(self::getLocalSystemId(), $companyId);
            $verified = self::verifyBarcodeLicenseKey($storedKey, $expectedBcKey);
            return [
                'licensed' => true,
                'license_key' => $verified['license_key'],
                'barcode_system_key' => $expectedBcKey,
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

    public static function activateOfflineBarcodeLicense(int $companyId, string $rawKey, int $userId = 0): array
    {
        if (!self::isOfflineEdition()) {
            throw new RuntimeException('Offline Barcode license activation is only available in Myslip Offline Edition.');
        }

        $expectedBcKey = self::buildBarcodeSystemKey(self::getLocalSystemId(), $companyId);
        $verified = self::verifyBarcodeLicenseKey($rawKey, $expectedBcKey);

        GlobalSettingsService::ensureTable();
        $db = Database::getInstance();
        $metaJson = json_encode([
            'license_key' => $verified['license_key'],
            'barcode_system_key' => $expectedBcKey,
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
