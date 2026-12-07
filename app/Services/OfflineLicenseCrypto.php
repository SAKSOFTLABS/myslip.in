<?php
namespace App\Services;

use RuntimeException;

/**
 * Cryptographic Offline License Engine (ECDSA P-256 + SHA-256 via native PHP OpenSSL)
 *
 * Format: MYSLIP1.<base64url(canonical_json_payload)>.<base64url(ecdsa_p256_signature)>
 *
 * Security model:
 *  - Cloud Super Admin signs licenses with the ECDSA P-256 Private Key (stored in Cloud DB only).
 *  - Offline software embeds ONLY the Public Key and verifies signatures 100% offline.
 */
class OfflineLicenseCrypto
{
    public const PREFIX = 'MYSLIP1';

    /**
     * Official MYSLIP - Electron Offline License Verification Public Key (ECDSA P-256)
     * Public key ONLY — cannot sign or forge licenses.
     */
    public const DEFAULT_PUBLIC_KEY_PEM = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEu4EixS3HpAjKFrdYHRCuQ0R58g/y
RUik2uTVTwlhi0A1wBEWg55zVEs37PIFhPzxHNwNOVt5Vv9v0YTv/qojMA==
-----END PUBLIC KEY-----
PEM;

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
     * Normalize & validate a System ID (format: MYSLIP-XXXX-XXXX-XXXX-XXXX)
     */
    public static function normalizeSystemId(string $raw): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', trim($raw)));
        if (preg_match('/^MYSLIP-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $clean)) {
            return $clean;
        }
        // Accept raw 16 hex/alphanum chars without dashes and format cleanly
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
     * Check whether a given Private Key PEM matches the expected Public Key PEM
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
     * Sign a license payload using the Cloud Super Admin's ECDSA P-256 Private Key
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
     * Verify a signed offline license key (accepts raw MYSLIP1.xxx.yyy key OR .myslip-license JSON file)
     *
     * @return array Verified payload array
     * @throws RuntimeException on invalid format or cryptographic mismatch
     */
    public static function verifyLicenseKey(string $rawInput, ?string $publicKeyPem = null): array
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            throw new RuntimeException('License key cannot be empty.');
        }

        // Also accept .myslip-license JSON wrapper file
        if (str_starts_with($trimmed, '{')) {
            $doc = json_decode($trimmed, true);
            if (is_array($doc) && !empty($doc['license_key'])) {
                $trimmed = trim((string)$doc['license_key']);
            }
        }

        // Strip accidental whitespace/linebreaks inserted by WhatsApp/Email copy-paste
        $compact = preg_replace('/\s+/', '', $trimmed);
        $parts = explode('.', $compact);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            throw new RuntimeException('Invalid license key format. Expected MYSLIP1.<payload>.<signature>.');
        }

        $payloadJson = self::base64UrlDecode($parts[1]);
        $signature = self::base64UrlDecode($parts[2]);
        if ($payloadJson === false || $signature === false) {
            throw new RuntimeException('License key encoding is corrupted.');
        }

        $pubKey = trim($publicKeyPem ?: ((string)env('MYSLIP_LICENSE_PUBLIC_KEY_PEM', '') ?: self::DEFAULT_PUBLIC_KEY_PEM));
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
