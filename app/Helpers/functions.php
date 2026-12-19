<?php
/**
 * MYSLIP.IN — Global Helper Functions
 */

use App\Core\Security;
use App\Core\Session;

/**
 * Get an environment variable with robust fallbacks
 */
function env(string $key, mixed $default = null): mixed
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        $val = $_ENV[$key];
    } elseif (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        $val = $_SERVER[$key];
    } else {
        $val = function_exists('getenv') ? getenv($key) : false;
        if ($val === false || $val === '') {
            return $default;
        }
    }

    $lower = is_string($val) ? strtolower($val) : '';
    if ($lower === 'true' || $lower === '(true)') {
        return true;
    }
    if ($lower === 'false' || $lower === '(false)') {
        return false;
    }
    if ($lower === 'empty' || $lower === '(empty)' || $lower === 'null') {
        return '';
    }

    return $val;
}

/**
 * Retrieve old input value from previous form submission
 */
function old(string $key, mixed $default = ''): mixed
{
    $old = \App\Core\Session::get('_old_input', []);
    return $old[$key] ?? $default;
}

/**
 * Sanitize string for HTML display
 */
function e(?string $str): string
{
    return Security::e($str);
}

/**
 * Format currency in Indian numbering system (e.g. 1,23,456.78)
 */
function formatCurrency(float|int|string|null $amount, bool $withSymbol = true): string
{
    $amount = (float)($amount ?? 0);
    $isNegative = $amount < 0;
    $amount = abs($amount);

    $decimalPart = sprintf("%01.2f", $amount);
    $parts = explode('.', $decimalPart);
    $intPart = $parts[0];
    $decPart = $parts[1];

    if (strlen($intPart) > 3) {
        $lastThree = substr($intPart, -3);
        $remaining = substr($intPart, 0, -3);
        $remaining = preg_replace("/\B(?=(\d{2})+(?!\d))/", ",", $remaining);
        $formatted = $remaining . ',' . $lastThree;
    } else {
        $formatted = $intPart;
    }

    $formatted = $formatted . '.' . $decPart;
    if ($isNegative) {
        $formatted = '-' . $formatted;
    }

    $curr = Session::get('currency_symbol');
    if (empty($curr) || str_contains($curr, 'Ô') || str_contains($curr, 'â') || str_contains($curr, 'Ã')) {
        $curr = '₹';
    }
    $symbol = $withSymbol ? ($curr . ' ') : '';
    return $symbol . $formatted;
}

/**
 * Format currency alias (calls formatCurrency)
 */
if (!function_exists('currency')) {
    function currency(float|int|string|null $amount, bool $withSymbol = true): string
    {
        return formatCurrency($amount, $withSymbol);
    }
}

/**
 * Format quantity with custom decimal places
 */
function formatQty(float|int|string|null $qty, int $decimals = 2): string
{
    $qty = (float)($qty ?? 0);
    // Remove trailing zero decimals if integer
    if (floor($qty) == $qty) {
        return (string)(int)$qty;
    }
    return number_format($qty, $decimals);
}

/**
 * Format date in Indian standard format (d-m-Y)
 */
function formatDate(?string $date, string $format = 'd-m-Y'): string
{
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '-';
    }
    $ymd = parseDateToDb($date);
    if ($ymd !== null) {
        $dt = \DateTime::createFromFormat('!Y-m-d', $ymd);
        if ($dt) {
            return $dt->format($format);
        }
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '-';
}

/**
 * Format datetime in Indian Standard Time (IST) format (d-m-Y h:i A IST)
 */
function formatDateTime(?string $dateTime, string $format = 'd-m-Y h:i A'): string
{
    if (!$dateTime || $dateTime === '0000-00-00 00:00:00' || $dateTime === '0000-00-00') {
        return '-';
    }
    try {
        $ist = new \DateTimeZone('Asia/Kolkata');
        $dt = new \DateTime($dateTime, $ist);
        $dt->setTimezone($ist);
        return $dt->format($format);
    } catch (\Throwable $e) {
        $ts = strtotime($dateTime);
        return $ts ? date($format, $ts) : '-';
    }
}

/**
 * Current IST timestamp string (Y-m-d H:i:s)
 */
function nowIst(): string
{
    return (new \DateTime('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
}

/**
 * Validate whether a date string is a real calendar date in DD-MM-YYYY (or YYYY-MM-DD) format.
 */
function isValidDateString(?string $dateStr): bool
{
    return parseDateToDb($dateStr) !== null;
}

/**
 * Strictly parse DD-MM-YYYY (with -, /, or . separator) or YYYY-MM-DD into MySQL format (Y-m-d).
 * - Always interprets DD-MM-YYYY as Day-Month-Year (never US MM-DD-YYYY).
 * - Validates real calendar dates via checkdate() so invalid dates (29-02-2025, 32-01-2026, 13-13-2026) return null.
 * - Never silently converts invalid dates into another date.
 */
function parseDateToDb(?string $dateStr): ?string
{
    if ($dateStr === null) {
        return null;
    }
    $dateStr = trim($dateStr);
    if ($dateStr === '' || $dateStr === '0000-00-00' || $dateStr === '0000-00-00 00:00:00') {
        return null;
    }

    // 1. DD-MM-YYYY or DD/MM/YYYY or DD.MM.YYYY (explicit Day-Month-Year)
    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $dateStr, $m)) {
        $day = (int)$m[1];
        $month = (int)$m[2];
        $year = (int)$m[3];
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    // 2. YYYY-MM-DD (with optional ISO/SQL time component)
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[T\s]\d{2}:\d{2}(?::\d{2})?)?$/', $dateStr, $m)) {
        $year = (int)$m[1];
        $month = (int)$m[2];
        $day = (int)$m[3];
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    // Do not fall back to ambiguous US strtotime() parsing on numeric dates
    return null;
}

/**
 * Convert numbers to Indian Rupees in words
 */
function numberToWords(float $number): string
{
    $no = floor($number);
    $point = round($number - $no, 2) * 100;
    $hundred = null;
    $digits_1 = strlen($no);
    $i = 0;
    $str = array();
    $words = array(
        0 => '', 1 => 'One', 2 => 'Two',
        3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six',
        7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve',
        13 => 'Thirteen', 14 => 'Fourteen',
        15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
        18 => 'Eighteen', 19 => 'Nineteen', 20 => 'Twenty',
        30 => 'Thirty', 40 => 'Forty', 50 => 'Fifty',
        60 => 'Sixty', 70 => 'Seventy',
        80 => 'Eighty', 90 => 'Ninety'
    );
    $digits = array('', 'Hundred', 'Thousand', 'Lakh', 'Crore');
    while ($i < $digits_1) {
        $divider = ($i == 2) ? 10 : 100;
        $number = floor($no % $divider);
        $no = floor($no / $divider);
        $i += ($divider == 10) ? 1 : 2;
        if ($number) {
            $plural = (($counter = count($str)) && $number > 9) ? 's' : null;
            $hundred = ($counter == 1 && $str[0]) ? ' and ' : null;
            $str [] = ($number < 21) ? $words[$number] .
                " " . $digits[$counter] . $plural . " " . $hundred
                :
                $words[floor($number / 10) * 10]
                . " " . $words[$number % 10] . " "
                . $digits[$counter] . $plural . " " . $hundred;
        } else $str[] = null;
    }
    $str = array_reverse($str);
    $result = implode('', $str);
    $points = ($point) ? " and " . $words[floor($point / 10) * 10] . " " . $words[$point = $point % 10] . " Paise" : '';
    
    $out = trim($result) ? trim($result) . " Rupees" : "Zero Rupees";
    if ($points) {
        $out .= $points;
    }
    return $out . " Only";
}

/**
 * Generate application URL
 */
function url(string $path = ''): string
{
    $config = require __DIR__ . '/../Config/app.php';
    $basePath = rtrim($config['base_path'] ?? '', '/');
    
    // Auto-detect base path if configured base path doesn't match current request URI
    $requestUri = $_SERVER['REQUEST_URI'] ?? '/';
    if (!empty($basePath) && !str_starts_with($requestUri, $basePath)) {
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptDir = rtrim($scriptDir, '/');
        if (!empty($scriptDir) && $scriptDir !== '/' && str_starts_with($requestUri, $scriptDir)) {
            $basePath = $scriptDir;
        } else {
            $basePath = '';
        }
    }

    $path = '/' . ltrim($path, '/');
    return $path === '/' ? ($basePath ?: '/') : ($basePath . $path);
}

/**
 * Generate absolute URL including protocol and domain
 */
function full_url(string $path = ''): string
{
    $config = require __DIR__ . '/../Config/app.php';
    $appUrl = rtrim($config['url'] ?? '', '/');

    if (!empty($_SERVER['HTTP_HOST'])) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? 80) == 443
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on');

        $scheme = $isHttps ? 'https://' : 'http://';
        if (str_starts_with($appUrl, 'https://')) {
            $scheme = 'https://';
        }
        $appUrl = $scheme . $_SERVER['HTTP_HOST'];
    }

    if (empty($appUrl) || $appUrl === 'http://' || $appUrl === 'https://') {
        $appUrl = 'https://myslip.in';
    }

    $urlPath = url($path);
    return rtrim($appUrl, '/') . '/' . ltrim($urlPath, '/');
}

/**
 * Generate asset URL
 */
function asset(string $path): string
{
    $clean = ltrim($path, '/');
    if (str_starts_with($clean, 'assets/') || str_starts_with($clean, 'uploads/')) {
        $relPath = $clean;
    } else {
        $relPath = 'assets/' . $clean;
    }

    $resolvedUrl = url('/' . $relPath);
    if (!str_contains($relPath, '?') && preg_match('/\.(js|css)$/i', $relPath)) {
        $fullPath = dirname(__DIR__, 2) . '/public/' . $relPath;
        if (is_file($fullPath)) {
            $resolvedUrl .= '?v=' . filemtime($fullPath);
        }
    }

    return $resolvedUrl;
}

/**
 * Generate CSRF token input
 */
function csrf_field(): string
{
    return Security::csrfField();
}

/**
 * Check if a permission is granted for the currently logged in user.
 * Supports both canonical key `can('sales.create')` and legacy 2-arg `can('sales', 'create')`.
 */
function can(string $moduleOrKey, ?string $action = null): bool
{
    $key = ($action !== null && $action !== '')
        ? strtolower(trim($moduleOrKey)) . '.' . strtolower(trim($action))
        : strtolower(trim($moduleOrKey));

    return \App\Services\PermissionService::can(null, $key);
}

/**
 * Check if the current user has ANY of the listed permissions
 */
function can_any(array $permissions): bool
{
    return \App\Services\PermissionService::canAny(null, $permissions);
}

/**
 * Check if the current user holds a specific role (by ID, slug, or name)
 */
function has_role(int|string $role): bool
{
    return \App\Services\PermissionService::hasRole(null, $role);
}

/**
 * Get current user's Phase 8 access restrictions
 */
function user_restrictions(): array
{
    return \App\Services\PermissionService::getRestrictions(null);
}
