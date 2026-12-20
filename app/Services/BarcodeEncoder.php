<?php
namespace App\Services;

/**
 * Pure PHP Deterministic 1D Barcode Encoder & SVG Renderer (Zero External Dependencies)
 * Works identically in Cloud, Offline Standalone, and Offline LAN editions.
 *
 * Supported Symbologies:
 *   - CODE128 (Code 128B — default, supports full printable ASCII 32..126)
 *   - CODE39  (0-9, A-Z, - . $ / + % SPACE)
 *   - EAN13   (12 or 13 numeric digits with strict GS1 check-digit validation)
 *   - EAN8    (7 or 8 numeric digits with strict GS1 check-digit validation)
 *   - UPCA    (11 or 12 numeric digits with strict GS1 check-digit validation)
 */
class BarcodeEncoder
{
    public const SUPPORTED_FORMATS = ['CODE128', 'CODE39', 'EAN13', 'EAN8', 'UPCA'];

    /** Code 128 bit patterns (index 0..106) */
    private const CODE128_PATTERNS = [
        '11011001100','11001101100','11001100110','10010011000','10010001100','10001001100','10011001000','10011000100',
        '10001100100','11001001000','11001000100','11000100100','10110011100','10011011100','10011001110','10111001100',
        '10011101100','10011100110','11001110010','11001011100','11001001110','11011100100','11001110100','11101101110',
        '11101001100','11100101100','11100100110','11101100100','11100110100','11100110010','11011011000','11011000110',
        '11000110110','10100011000','10001011000','10001000110','10110001000','10001101000','10001100010','11010001000',
        '11000101000','11000100010','10110111000','10110001110','10001101110','10111011000','10111000110','10001110110',
        '11101110110','11010001110','11000101110','11011101000','11011100010','11011101110','11101011000','11101000110',
        '11100010110','11101101000','11101100010','11100011010','11101111010','11001000010','11110001010','10100110000',
        '10100001100','10010110000','10010000110','10000101100','10000100110','10110010000','10110000100','10011010000',
        '10011000010','10000110100','10000110010','11000010010','11001010000','11110111010','11000010100','10001111010',
        '10100111100','10010111100','10010011110','10111100100','10011110100','10011110010','11110100100','11110010100',
        '11110010010','11011011110','11011110110','11110110110','10101111000','10100011110','10001011110','10111101000',
        '10111100010','11110101000','11110100010','10111011110','10111101110','11101011110','11110101110','11010000100',
        '11010010000','11010011100','1100011101011'
    ];

    /** Code 39 character table */
    private const CODE39_MAP = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];

    private const EAN_L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
    private const EAN_G = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
    private const EAN_R = ['1110010','1100110','1101100','1000010','1011100','1001110','1010000','1000100','1001000','1110100'];
    private const EAN13_PARITY = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'];

    public static function normalizeFormat(string $format): string
    {
        $f = strtoupper(preg_replace('/[^A-Z0-9]/', '', $format));
        if ($f === 'CODE128B' || $f === 'C128') return 'CODE128';
        if ($f === 'C39') return 'CODE39';
        return in_array($f, self::SUPPORTED_FORMATS, true) ? $f : 'CODE128';
    }

    /**
     * Validate whether a barcode value can be strictly represented by `$format` without silent truncation.
     *
     * @return array{valid:bool, normalized:string, error:?string}
     */
    public static function validate(string $value, string $format = 'CODE128'): array
    {
        $fmt = self::normalizeFormat($format);
        $val = trim($value);
        if ($val === '') {
            return ['valid' => false, 'normalized' => '', 'error' => 'Barcode value cannot be empty.'];
        }

        if ($fmt === 'CODE128') {
            if (strlen($val) > 80) {
                return ['valid' => false, 'normalized' => '', 'error' => 'Code 128 barcode cannot exceed 80 characters.'];
            }
            for ($i = 0, $n = strlen($val); $i < $n; $i++) {
                $ord = ord($val[$i]);
                if ($ord < 32 || $ord > 126) {
                    return ['valid' => false, 'normalized' => '', 'error' => 'Code 128 supports printable ASCII characters only.'];
                }
            }
            return ['valid' => true, 'normalized' => $val, 'error' => null];
        }

        if ($fmt === 'CODE39') {
            $upper = strtoupper($val);
            if (strlen($upper) > 48) {
                return ['valid' => false, 'normalized' => '', 'error' => 'Code 39 barcode cannot exceed 48 characters.'];
            }
            for ($i = 0, $n = strlen($upper); $i < $n; $i++) {
                $ch = $upper[$i];
                if ($ch === '*' || !isset(self::CODE39_MAP[$ch])) {
                    return ['valid' => false, 'normalized' => '', 'error' => "Code 39 cannot encode character '{$ch}'. Allowed: 0-9, A-Z, space, - . $ / + %."];
                }
            }
            return ['valid' => true, 'normalized' => $upper, 'error' => null];
        }

        if ($fmt === 'EAN13') {
            if (!preg_match('/^\d{12,13}$/', $val)) {
                return ['valid' => false, 'normalized' => '', 'error' => 'EAN-13 requires exactly 12 or 13 numeric digits (no letters or prefixes).'];
            }
            $base = substr($val, 0, 12);
            $check = self::gs1CheckDigit($base);
            if (strlen($val) === 13 && (int)$val[12] !== $check) {
                return ['valid' => false, 'normalized' => '', 'error' => "Invalid EAN-13 check digit. Expected last digit {$check}."];
            }
            return ['valid' => true, 'normalized' => $base . $check, 'error' => null];
        }

        if ($fmt === 'EAN8') {
            if (!preg_match('/^\d{7,8}$/', $val)) {
                return ['valid' => false, 'normalized' => '', 'error' => 'EAN-8 requires exactly 7 or 8 numeric digits (no letters or prefixes).'];
            }
            $base = substr($val, 0, 7);
            $check = self::gs1CheckDigit($base);
            if (strlen($val) === 8 && (int)$val[7] !== $check) {
                return ['valid' => false, 'normalized' => '', 'error' => "Invalid EAN-8 check digit. Expected last digit {$check}."];
            }
            return ['valid' => true, 'normalized' => $base . $check, 'error' => null];
        }

        if ($fmt === 'UPCA') {
            if (!preg_match('/^\d{11,12}$/', $val)) {
                return ['valid' => false, 'normalized' => '', 'error' => 'UPC-A requires exactly 11 or 12 numeric digits (no letters or prefixes).'];
            }
            $base = substr($val, 0, 11);
            $check = self::gs1CheckDigit($base);
            if (strlen($val) === 12 && (int)$val[11] !== $check) {
                return ['valid' => false, 'normalized' => '', 'error' => "Invalid UPC-A check digit. Expected last digit {$check}."];
            }
            return ['valid' => true, 'normalized' => $base . $check, 'error' => null];
        }

        return ['valid' => false, 'normalized' => '', 'error' => "Unsupported barcode symbology: {$format}."];
    }

    /**
     * Encode `$value` into a binary module string ('1' = bar, '0' = space).
     */
    public static function encodeBits(string $value, string $format = 'CODE128'): array
    {
        $check = self::validate($value, $format);
        if (!$check['valid']) {
            return ['ok' => false, 'bits' => '', 'normalized' => '', 'error' => $check['error']];
        }
        $fmt = self::normalizeFormat($format);
        $val = $check['normalized'];

        if ($fmt === 'CODE128') {
            $codes = [104]; // Start Code B
            $checksum = 104;
            for ($i = 0, $n = strlen($val); $i < $n; $i++) {
                $code = ord($val[$i]) - 32;
                $codes[] = $code;
                $checksum += $code * ($i + 1);
            }
            $codes[] = $checksum % 103;
            $codes[] = 106; // Stop
            $bits = '';
            foreach ($codes as $c) {
                $bits .= self::CODE128_PATTERNS[$c];
            }
            return ['ok' => true, 'bits' => $bits, 'normalized' => $val, 'error' => null];
        }

        if ($fmt === 'CODE39') {
            $full = '*' . $val . '*';
            $bits = '';
            for ($i = 0, $n = strlen($full); $i < $n; $i++) {
                $pat = self::CODE39_MAP[$full[$i]];
                for ($j = 0; $j < 9; $j++) {
                    $isBar = ($j % 2 === 0);
                    $width = ($pat[$j] === 'w') ? 3 : 1;
                    $bits .= str_repeat($isBar ? '1' : '0', $width);
                }
                if ($i < $n - 1) {
                    $bits .= '0'; // inter-character narrow gap
                }
            }
            return ['ok' => true, 'bits' => $bits, 'normalized' => $val, 'error' => null];
        }

        if ($fmt === 'EAN13') {
            $first = (int)$val[0];
            $parity = self::EAN13_PARITY[$first];
            $bits = '101';
            for ($i = 1; $i <= 6; $i++) {
                $d = (int)$val[$i];
                $bits .= ($parity[$i - 1] === 'G') ? self::EAN_G[$d] : self::EAN_L[$d];
            }
            $bits .= '01010';
            for ($i = 7; $i <= 12; $i++) {
                $bits .= self::EAN_R[(int)$val[$i]];
            }
            $bits .= '101';
            return ['ok' => true, 'bits' => $bits, 'normalized' => $val, 'error' => null];
        }

        if ($fmt === 'EAN8') {
            $bits = '101';
            for ($i = 0; $i < 4; $i++) {
                $bits .= self::EAN_L[(int)$val[$i]];
            }
            $bits .= '01010';
            for ($i = 4; $i < 8; $i++) {
                $bits .= self::EAN_R[(int)$val[$i]];
            }
            $bits .= '101';
            return ['ok' => true, 'bits' => $bits, 'normalized' => $val, 'error' => null];
        }

        if ($fmt === 'UPCA') {
            $bits = '101';
            for ($i = 0; $i < 6; $i++) {
                $bits .= self::EAN_L[(int)$val[$i]];
            }
            $bits .= '01010';
            for ($i = 6; $i < 12; $i++) {
                $bits .= self::EAN_R[(int)$val[$i]];
            }
            $bits .= '101';
            return ['ok' => true, 'bits' => $bits, 'normalized' => $val, 'error' => null];
        }

        return ['ok' => false, 'bits' => '', 'normalized' => '', 'error' => 'Unsupported format.'];
    }

    /**
     * Render a crisp vector SVG barcode suitable for thermal and laser printing at exact physical mm size.
     */
    public static function renderSvg(string $value, string $format = 'CODE128', array $opts = []): string
    {
        $enc = self::encodeBits($value, $format);
        if (!$enc['ok']) {
            $msg = htmlspecialchars((string)$enc['error'], ENT_QUOTES, 'UTF-8');
            return '<div style="font-size:7pt;color:#b91c1c;border:1px dashed #ef4444;padding:1mm;text-align:center;">' . $msg . '</div>';
        }

        $bits = $enc['bits'];
        $quiet = 8; // quiet zone modules
        $totalModules = strlen($bits) + ($quiet * 2);
        $barColor = self::sanitizeColor((string)($opts['bar_color'] ?? '#000000'), '#000000');
        $bgColor = self::sanitizeColor((string)($opts['bg_color'] ?? 'transparent'), 'transparent');
        $barHeight = 100;

        $rects = '';
        $i = 0;
        $len = strlen($bits);
        while ($i < $len) {
            if ($bits[$i] === '1') {
                $start = $i;
                while ($i < $len && $bits[$i] === '1') {
                    $i++;
                }
                $w = $i - $start;
                $x = $start + $quiet;
                $rects .= "<rect x=\"{$x}\" y=\"0\" width=\"{$w}\" height=\"{$barHeight}\" fill=\"{$barColor}\"/>";
            } else {
                $i++;
            }
        }

        $bgRect = ($bgColor !== 'transparent')
            ? "<rect x=\"0\" y=\"0\" width=\"{$totalModules}\" height=\"{$barHeight}\" fill=\"{$bgColor}\"/>"
            : '';

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalModules . ' ' . $barHeight . '" preserveAspectRatio="none" style="width:100%;height:100%;display:block;shape-rendering:crispEdges;">'
            . $bgRect . $rects . '</svg>';
    }

    private static function gs1CheckDigit(string $digits): int
    {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $d = (int)$digits[$len - 1 - $i];
            $sum += ($i % 2 === 0) ? ($d * 3) : $d;
        }
        return (10 - ($sum % 10)) % 10;
    }

    private static function sanitizeColor(string $color, string $fallback): string
    {
        $c = trim($color);
        if (strtolower($c) === 'transparent') return 'transparent';
        if (preg_match('/^#[0-9a-fA-F]{3,6}$/', $c)) return $c;
        return $fallback;
    }
}
