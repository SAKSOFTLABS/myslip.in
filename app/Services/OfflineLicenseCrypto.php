<?php
namespace App\Services;

use RuntimeException;

/**
 * Cryptographic Offline License Engine for Myslip - Electron
 *
 * Primary Format (Exact same 26-char length as System ID `MYSLIP-XXXX-XXXX-XXXX-XXXX`):
 *   MYLIC1-XXXX-XXXX-XXXX-XXXX
 *   - 16 Crockford Base32 chars = 80 bits (10 bytes):
 *       * 24-bit Header: 14-bit exact expiry date (days since 2025-01-01, valid to 2069),
 *         1-bit mode (Standalone/LAN), 5-bit max users, 2-bit duration type, 2-bit grace days
 *       * 56-bit Hardware-Bound HMAC-SHA256 Tag tied to (Local System ID + Header)
 *   - 100% offline verification, tamper-proof, hardware-locked to one PC, easy to type/share.
 *
 * Legacy Format (still supported for backward compatibility):
 *   MYSLIP1.<base64url(canonical_json_payload)>.<base64url(ecdsa_p256_signature)>
 */
class OfflineLicenseCrypto
{
    public const PREFIX = 'MYSLIP1';
    public const SHORT_PREFIX = 'MYLIC1';
    private const EPOCH_DATE = '2025-01-01';
    private const BASE32_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const USER_TIERS = [
        1, 2, 3, 4, 5, 6, 7, 8, 9, 10,
        11, 12, 13, 14, 15, 16, 17, 18, 19, 20,
        25, 30, 40, 50, 75, 100, 150, 200, 250, 300, 400, 500,
    ];

    private const GRACE_TIERS = [0, 3, 7, 15];

    /**
     * Official MYSLIP - Electron Offline License Verification Public Key (ECDSA P-256)
     * Kept for backward compatibility with legacy MYSLIP1.* keys.
     */
    public const DEFAULT_PUBLIC_KEY_PEM = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEu4EixS3HpAjKFrdYHRCuQ0R58g/y
RUik2uTVTwlhi0A1wBEWg55zVEs37PIFhPzxHNwNOVt5Vv9v0YTv/qojMA==
-----END PUBLIC KEY-----
PEM;

    /**
     * Derive the compact license HMAC secret (shared between Cloud generator and Offline verifier).
     * Can be overridden consistently via env('MYSLIP_COMPACT_LICENSE_SECRET') if ever rotated.
     */
    private static function getCompactHmacSecret(): string
    {
        $override = trim((string)(function_exists('env') ? env('MYSLIP_COMPACT_LICENSE_SECRET', '') : ''));
        if ($override !== '') {
            return hash('sha256', 'MYSLIP-OVERRIDE|' . $override, true);
        }
        $parts = [
            'SAKSOFTLABS',
            'MYSLIP-ELECTRON-V1',
            '8f4c2a91e7b305d6',
            'c9a17e4f283b6d04',
            hash('sha256', self::DEFAULT_PUBLIC_KEY_PEM),
        ];
        return hash('sha256', implode('#', $parts), true);
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string|false
    {
        $clean = strtr(trim($data), '-_', '+/');
        $pad = strlen($clean) % 4;
        if ($pad > 0) {
            $clean .= str_repeat('=', 4 - $pad);
        }
        return base64_decode($clean, true);
    }

    /**
     * Encode exactly 10 bytes (80 bits) into exactly 16 Crockford Base32 characters.
     */
    private static function base32Encode10(string $bytes10): string
    {
        if (strlen($bytes10) !== 10) {
            throw new RuntimeException('Compact license payload must be exactly 10 bytes.');
        }
        $bits = '';
        for ($i = 0; $i < 10; $i++) {
            $bits .= str_pad(decbin(ord($bytes10[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        for ($i = 0; $i < 80; $i += 5) {
            $idx = bindec(substr($bits, $i, 5));
            $out .= self::BASE32_ALPHABET[$idx];
        }
        return $out;
    }

    /**
     * Decode exactly 16 Crockford Base32 characters into 10 bytes (80 bits).
     */
    private static function base32Decode16(string $code16): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code16));
        $clean = strtr($clean, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($clean) !== 16) {
            throw new RuntimeException('License key must be 26 characters (format: MYLIC1-XXXX-XXXX-XXXX-XXXX).');
        }
        $bits = '';
        for ($i = 0; $i < 16; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                throw new RuntimeException('License key contains an invalid character: ' . $clean[$i]);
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
     * Normalize & validate a System ID (format: MYSLIP-XXXX-XXXX-XXXX-XXXX, length 26)
     */
    public static function normalizeSystemId(string $raw): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', trim($raw)));
        if (preg_match('/^MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $clean)) {
            return $clean;
        }
        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $clean));
        if (str_starts_with($alnum, 'MYSLIP')) {
            $alnum = substr($alnum, 6);
        }
        if (strlen($alnum) === 16) {
            return 'MYSLIP-' . implode('-', str_split($alnum, 4));
        }
        return $clean;
    }

    public static function isValidSystemId(string $systemId): bool
    {
        return (bool)preg_match('/^MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', self::normalizeSystemId($systemId));
    }

    /**
     * Normalize compact short key into MYLIC1-XXXX-XXXX-XXXX-XXXX (26 chars)
     */
    public static function normalizeShortKey(string $raw): string
    {
        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($raw)));
        if (str_starts_with($alnum, self::SHORT_PREFIX)) {
            $body = substr($alnum, strlen(self::SHORT_PREFIX));
        } else {
            $body = $alnum;
        }
        $body = strtr($body, ['O' => '0', 'I' => '1', 'L' => '1']);
        if (strlen($body) === 16) {
            return self::SHORT_PREFIX . '-' . implode('-', str_split($body, 4));
        }
        return strtoupper(trim($raw));
    }

    public static function isCompactLicenseKey(string $raw): bool
    {
        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($raw)));
        if (str_starts_with($alnum, self::SHORT_PREFIX) && strlen($alnum) === 22) {
            return true;
        }
        return false;
    }

    /**
     * Generate a compact 26-character Hardware-Bound Offline License Key
     * Format: MYLIC1-XXXX-XXXX-XXXX-XXXX (EXACT same 26-char length as MYSLIP-XXXX-XXXX-XXXX-XXXX)
     */
    public static function generateCompactLicenseKey(array $payload): string
    {
        $systemId = self::normalizeSystemId((string)($payload['system_id'] ?? ''));
        if (!self::isValidSystemId($systemId)) {
            throw new RuntimeException('Invalid System ID. Expected format: MYSLIP-XXXX-XXXX-XXXX-XXXX.');
        }

        $expiryDate = trim((string)($payload['expiry_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)) {
            throw new RuntimeException('Invalid expiry date for compact license key.');
        }

        $epochTs = strtotime(self::EPOCH_DATE . ' 00:00:00 UTC');
        $expTs = strtotime($expiryDate . ' 00:00:00 UTC');
        $expiryDays = (int)round(($expTs - $epochTs) / 86400);
        if ($expiryDays < 0 || $expiryDays > 16383) {
            throw new RuntimeException('Expiry date must be between 2025-01-01 and 2069-11-09.');
        }

        $modeBit = (strtolower((string)($payload['allowed_mode'] ?? 'standalone')) === 'lan_server') ? 1 : 0;

        $reqUsers = max(1, (int)($payload['max_users'] ?? ($modeBit === 1 ? 5 : 1)));
        $userCode = count(self::USER_TIERS) - 1;
        foreach (self::USER_TIERS as $idx => $tier) {
            if ($reqUsers <= $tier) {
                $userCode = $idx;
                break;
            }
        }

        $durCode = match ((string)($payload['duration_type'] ?? '1_year')) {
            '1_month' => 0,
            '6_months' => 1,
            '1_year' => 2,
            default => 3,
        };

        $reqGrace = max(0, (int)($payload['grace_days'] ?? 7));
        $graceCode = 2; // default 7 days
        if ($reqGrace <= 0) {
            $graceCode = 0;
        } elseif ($reqGrace <= 3) {
            $graceCode = 1;
        } elseif ($reqGrace <= 7) {
            $graceCode = 2;
        } else {
            $graceCode = 3;
        }

        // Pack 24-bit header: [expiryDays:14][modeBit:1][userCode:5][durCode:2][graceCode:2]
        $hdr = ($expiryDays << 10)
            | ($modeBit << 9)
            | (($userCode & 0x1F) << 4)
            | (($durCode & 0x03) << 2)
            | ($graceCode & 0x03);

        $header3Bytes = chr(($hdr >> 16) & 0xFF)
            . chr(($hdr >> 8) & 0xFF)
            . chr($hdr & 0xFF);

        // 56-bit (7-byte) hardware-bound HMAC-SHA256 authentication tag
        $tag7Bytes = substr(
            hash_hmac('sha256', self::SHORT_PREFIX . '|' . $systemId . '|' . $header3Bytes, self::getCompactHmacSecret(), true),
            0,
            7
        );

        $code16 = self::base32Encode10($header3Bytes . $tag7Bytes);
        return self::SHORT_PREFIX . '-' . implode('-', str_split($code16, 4));
    }

    /**
     * Verify a compact 26-char license key (MYLIC1-XXXX-XXXX-XXXX-XXXX) against a specific local System ID
     */
    public static function verifyCompactLicenseKey(string $rawKey, string $expectedSystemId): array
    {
        $systemId = self::normalizeSystemId($expectedSystemId);
        if (!self::isValidSystemId($systemId)) {
            throw new RuntimeException('Local System ID is unavailable for license verification.');
        }

        $alnum = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($rawKey)));
        if (!str_starts_with($alnum, self::SHORT_PREFIX) || strlen($alnum) !== 22) {
            throw new RuntimeException('Invalid license key format. Expected 26-character key: MYLIC1-XXXX-XXXX-XXXX-XXXX.');
        }

        $body16 = substr($alnum, strlen(self::SHORT_PREFIX));
        $bytes10 = self::base32Decode16($body16);
        $header3Bytes = substr($bytes10, 0, 3);
        $actualTag = substr($bytes10, 3, 7);

        $expectedTag = substr(
            hash_hmac('sha256', self::SHORT_PREFIX . '|' . $systemId . '|' . $header3Bytes, self::getCompactHmacSecret(), true),
            0,
            7
        );

        if (!hash_equals($expectedTag, $actualTag)) {
            throw new RuntimeException(
                "Invalid license key or System ID mismatch. Make sure this key was generated for [{$systemId}] and typed correctly."
            );
        }

        $hdr = (ord($header3Bytes[0]) << 16) | (ord($header3Bytes[1]) << 8) | ord($header3Bytes[2]);
        $expiryDays = ($hdr >> 10) & 0x3FFF;
        $modeBit = ($hdr >> 9) & 0x01;
        $userCode = ($hdr >> 4) & 0x1F;
        $durCode = ($hdr >> 2) & 0x03;
        $graceCode = $hdr & 0x03;

        $epochTs = strtotime(self::EPOCH_DATE . ' 00:00:00 UTC');
        $expiryDate = gmdate('Y-m-d', $epochTs + ($expiryDays * 86400));

        $mode = $modeBit === 1 ? 'lan_server' : 'standalone';
        $maxUsers = self::USER_TIERS[$userCode] ?? ($modeBit === 1 ? 5 : 1);
        $durationType = match ($durCode) {
            0 => '1_month',
            1 => '6_months',
            2 => '1_year',
            default => 'custom',
        };
        $graceDays = self::GRACE_TIERS[$graceCode] ?? 7;

        // Derive sensible display start date (never in the future)
        $today = date('Y-m-d');
        $startDate = $today;
        try {
            $dt = new \DateTime($expiryDate, new \DateTimeZone('Asia/Kolkata'));
            if ($durationType === '1_month') {
                $dt->modify('-1 month');
                $candidate = $dt->format('Y-m-d');
                if ($candidate <= $today) $startDate = $candidate;
            } elseif ($durationType === '6_months') {
                $dt->modify('-6 months');
                $candidate = $dt->format('Y-m-d');
                if ($candidate <= $today) $startDate = $candidate;
            } elseif ($durationType === '1_year') {
                $dt->modify('-1 year');
                $candidate = $dt->format('Y-m-d');
                if ($candidate <= $today) $startDate = $candidate;
            }
        } catch (\Throwable $e) {
            $startDate = $today;
        }

        $normalizedKey = self::normalizeShortKey($rawKey);
        $planName = self::durationLabel($durationType) . ($mode === 'lan_server' ? " (LAN {$maxUsers} Users)" : ' (Standalone)');

        return [
            'v' => 2,
            'format' => 'COMPACT_26',
            'license_id' => substr($normalizedKey, 7, 9),
            'system_id' => $systemId,
            'allowed_mode' => $mode,
            'max_users' => $maxUsers,
            'duration_type' => $durationType,
            'plan_name' => $planName,
            'start_date' => $startDate,
            'expiry_date' => $expiryDate,
            'grace_days' => $graceDays,
        ];
    }

    /**
     * Check whether a given Private Key PEM matches the expected Public Key PEM (legacy ECDSA helper)
     */
    public static function validateKeypairMatch(string $privateKeyPem, ?string $expectedPublicKeyPem = null): bool
    {
        $pubPem = trim($expectedPublicKeyPem ?: self::DEFAULT_PUBLIC_KEY_PEM);
        $pkey = @openssl_pkey_get_private(trim($privateKeyPem));
        if (!$pkey) {
            return false;
        }
        $probe = 'MYSLIP-KEYPAIR-CHECK-' . bin2hex(random_bytes(8));
        $sig = '';
        if (!@openssl_sign($probe, $sig, $pkey, OPENSSL_ALGO_SHA256)) {
            return false;
        }
        return @openssl_verify($probe, $sig, $pubPem, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Decode either raw PEM or Base64-encoded PEM private key input
     */
    public static function decodePrivateKeyInput(string $input): string
    {
        $trimmed = trim($input);
        if (str_contains($trimmed, 'BEGIN') && str_contains($trimmed, 'PRIVATE KEY')) {
            return $trimmed;
        }
        $decoded = base64_decode(preg_replace('/\s+/', '', $trimmed), true);
        if (is_string($decoded) && str_contains($decoded, 'PRIVATE KEY')) {
            return trim($decoded);
        }
        return $trimmed;
    }

    /**
     * Legacy ECDSA P-256 long-key signer (kept for backward compatibility)
     */
    public static function signLicensePayload(array $payload, string $privateKeyPem): string
    {
        if (!function_exists('openssl_sign')) {
            throw new RuntimeException('PHP OpenSSL extension is required to sign offline licenses.');
        }

        ksort($payload);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Failed to encode license payload.');
        }

        $pkey = @openssl_pkey_get_private(trim($privateKeyPem));
        if (!$pkey) {
            throw new RuntimeException('Invalid ECDSA private signing key.');
        }

        $sig = '';
        if (!@openssl_sign($json, $sig, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('ECDSA license signing failed: ' . openssl_error_string());
        }

        return self::PREFIX . '.' . self::base64UrlEncode($json) . '.' . self::base64UrlEncode($sig);
    }

    /**
     * Verify EITHER:
     *   1. Compact 26-char key: MYLIC1-XXXX-XXXX-XXXX-XXXX (same length as System ID)
     *   2. Legacy ECDSA key:    MYSLIP1.<payload>.<signature>
     *   3. .myslip-license JSON file wrapping either format
     *
     * @return array Verified payload array
     * @throws RuntimeException on invalid format or cryptographic mismatch
     */
    public static function verifyLicenseKey(string $rawInput, ?string $publicKeyPem = null, ?string $expectedSystemId = null): array
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            throw new RuntimeException('License key cannot be empty.');
        }

        $metaDoc = null;
        if (str_starts_with($trimmed, '{')) {
            $doc = json_decode($trimmed, true);
            if (is_array($doc) && !empty($doc['license_key'])) {
                $metaDoc = $doc;
                $trimmed = trim((string)$doc['license_key']);
            }
        }

        // Format 1: Compact 26-char key (MYLIC1-XXXX-XXXX-XXXX-XXXX)
        if (self::isCompactLicenseKey($trimmed)) {
            $sysId = $expectedSystemId ?: (is_array($metaDoc) ? (string)($metaDoc['system_id'] ?? '') : '');
            $payload = self::verifyCompactLicenseKey($trimmed, $sysId);
            if (is_array($metaDoc)) {
                if (!empty($metaDoc['customer_name'])) $payload['customer_name'] = (string)$metaDoc['customer_name'];
                if (!empty($metaDoc['license_id'])) $payload['license_id'] = (string)$metaDoc['license_id'];
            }
            return $payload;
        }

        // Format 2: Legacy long ECDSA key (MYSLIP1.<payload>.<signature>)
        $compact = preg_replace('/\s+/', '', $trimmed);
        $parts = explode('.', $compact);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            throw new RuntimeException('Invalid license key format. Expected MYLIC1-XXXX-XXXX-XXXX-XXXX (same length as System ID).');
        }

        $payloadJson = self::base64UrlDecode($parts[1]);
        $signature = self::base64UrlDecode($parts[2]);
        if ($payloadJson === false || $signature === false) {
            throw new RuntimeException('License key encoding is corrupted.');
        }

        $pubKey = trim($publicKeyPem ?: ((string)(function_exists('env') ? env('MYSLIP_LICENSE_PUBLIC_KEY_PEM', '') : '') ?: self::DEFAULT_PUBLIC_KEY_PEM));
        $verified = @openssl_verify($payloadJson, $signature, $pubKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new RuntimeException('License cryptographic signature is invalid or tampered.');
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload) || empty($payload['system_id']) || empty($payload['expiry_date'])) {
            throw new RuntimeException('Verified license payload is missing required fields.');
        }

        return $payload;
    }

    /**
     * Compute human-readable plan label from duration_type
     */
    public static function durationLabel(string $durationType): string
    {
        return match ($durationType) {
            '1_month' => '1 Month License',
            '6_months' => '6 Months License',
            '1_year' => '1 Year License',
            'custom' => 'Custom Period License',
            default => 'Offline License',
        };
    }
}
