<?php
namespace App\Services;

/**
 * Pure-PHP ISO/IEC 18004 QR Code Generator (Byte Mode, Error Correction Level M, Versions 1–14)
 *
 * Generates crisp, standards-compliant SVG QR codes locally on the server with zero external API calls.
 * Supports up to 458 bytes of payload (plenty for all UPI payment URIs).
 */
class QrCodeService
{
    /**
     * EC Level M specifications for Versions 1..14:
     * version => [totalCodewords, ecPerBlock, g1Blocks, g1DataCw, g2Blocks, g2DataCw, remainderBits]
     */
    private const VERSION_SPECS_M = [
        1  => [26,   10, 1, 16, 0,  0, 0],
        2  => [44,   16, 1, 28, 0,  0, 7],
        3  => [70,   26, 1, 44, 0,  0, 7],
        4  => [100,  18, 2, 32, 0,  0, 7],
        5  => [134,  24, 2, 43, 0,  0, 7],
        6  => [172,  16, 4, 27, 0,  0, 7],
        7  => [196,  18, 4, 31, 0,  0, 0],
        8  => [242,  22, 2, 38, 2, 39, 0],
        9  => [292,  22, 3, 36, 2, 37, 0],
        10 => [346,  26, 4, 43, 1, 44, 0],
        11 => [404,  30, 1, 50, 4, 51, 0],
        12 => [466,  22, 6, 36, 2, 37, 0],
        13 => [532,  22, 8, 37, 1, 38, 0],
        14 => [581,  24, 4, 40, 5, 41, 3],
    ];

    /** Alignment pattern center coordinates for Versions 2..14 */
    private const ALIGNMENT_COORDS = [
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
    ];

    /** Precomputed 15-bit BCH(15,5) format strings XOR 0x5412 for EC Level M (00) and Masks 0..7 */
    private const FORMAT_BITS_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /** Precomputed 18-bit BCH(18,6) version info strings for Versions 7..14 */
    private const VERSION_BITS = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
        11 => 0x0BBF6,
        12 => 0x0C762,
        13 => 0x0D847,
        14 => 0x0E60D,
    ];

    private static array $gfExp = [];
    private static array $gfLog = [];

    /**
     * Render a crisp inline SVG QR code for any string payload
     */
    public static function generateSvg(string $data, int $pixelSize = 240, int $quietZone = 4): string
    {
        $matrix = self::encodeMatrix($data);
        $dim = count($matrix);
        $fullDim = $dim + ($quietZone * 2);

        $paths = [];
        for ($y = 0; $y < $dim; $y++) {
            $row = $matrix[$y];
            $runStart = -1;
            for ($x = 0; $x <= $dim; $x++) {
                $dark = ($x < $dim) ? ($row[$x] === 1) : false;
                if ($dark && $runStart === -1) {
                    $runStart = $x;
                } elseif (!$dark && $runStart !== -1) {
                    $w = $x - $runStart;
                    $px = $runStart + $quietZone;
                    $py = $y + $quietZone;
                    $paths[] = "M{$px},{$py}h{$w}v1h-{$w}z";
                    $runStart = -1;
                }
            }
        }

        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $fullDim . ' ' . $fullDim . '" '
             . 'width="' . $pixelSize . '" height="' . $pixelSize . '" shape-rendering="crispEdges" role="img" aria-label="UPI Payment QR Code">'
             . '<rect width="100%" height="100%" fill="#ffffff"/>'
             . '<path d="' . $d . '" fill="#000000"/>'
             . '</svg>';
    }

    /**
     * Render QR code as a base64 SVG data URI suitable for <img src="...">
     */
    public static function generateDataUri(string $data, int $pixelSize = 240, int $quietZone = 4): string
    {
        $svg = self::generateSvg($data, $pixelSize, $quietZone);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Encode string payload into a 2D QR module matrix (0 = light, 1 = dark)
     */
    public static function encodeMatrix(string $data): array
    {
        self::initGaloisTables();

        $bytes = array_values(unpack('C*', $data));
        $dataLen = count($bytes);

        // 1. Select smallest QR Version (1..14) that fits byte payload at EC Level M
        $version = null;
        foreach (self::VERSION_SPECS_M as $v => $spec) {
            $totalDataCw = ($spec[2] * $spec[3]) + ($spec[4] * $spec[5]);
            $countBits = ($v <= 9) ? 8 : 16;
            $requiredBits = 4 + $countBits + ($dataLen * 8);
            if ($requiredBits <= $totalDataCw * 8) {
                $version = $v;
                break;
            }
        }

        if ($version === null) {
            throw new \InvalidArgumentException('QR payload exceeds maximum supported length (458 bytes).');
        }

        $spec = self::VERSION_SPECS_M[$version];
        [$totalCw, $ecPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw, $remainderBits] = $spec;
        $totalDataCw = ($g1Blocks * $g1DataCw) + ($g2Blocks * $g2DataCw);

        // 2. Build bit stream: Byte Mode (0100) + Character Count + Payload + Terminator + Padding
        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, $dataLen, ($version <= 9) ? 8 : 16);
        foreach ($bytes as $b) {
            self::appendBits($bits, $b, 8);
        }

        $maxDataBits = $totalDataCw * 8;
        $terminatorLen = min(4, $maxDataBits - count($bits));
        self::appendBits($bits, 0, $terminatorLen);

        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxDataBits) {
            self::appendBits($bits, $padBytes[$padIdx % 2], 8);
            $padIdx++;
        }

        // Convert bitstream to data codewords
        $dataCodewords = [];
        for ($i = 0; $i < $maxDataBits; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $val;
        }

        // 3. Split into RS blocks & compute Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $rsGen = self::rsGeneratorPoly($ecPerBlock);

        for ($b = 0; $b < $g1Blocks; $b++) {
            $blk = array_slice($dataCodewords, $offset, $g1DataCw);
            $offset += $g1DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsComputeRemainder($blk, $rsGen);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $blk = array_slice($dataCodewords, $offset, $g2DataCw);
            $offset += $g2DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsComputeRemainder($blk, $rsGen);
        }

        // 4. Interleave data & EC blocks into final codeword stream
        $finalCodewords = [];
        $maxBlockDataLen = max($g1DataCw, $g2DataCw);
        for ($i = 0; $i < $maxBlockDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if ($i < count($blk)) {
                    $finalCodewords[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ecBlk) {
                $finalCodewords[] = $ecBlk[$i];
            }
        }

        $finalBits = [];
        foreach ($finalCodewords as $cw) {
            self::appendBits($finalBits, $cw, 8);
        }
        for ($i = 0; $i < $remainderBits; $i++) {
            $finalBits[] = 0;
        }

        // 5. Build base matrix with function patterns
        $size = 17 + (4 * $version);
        $matrix = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        self::drawFinderPattern($matrix, $isFunc, 0, 0, $size);
        self::drawFinderPattern($matrix, $isFunc, $size - 7, 0, $size);
        self::drawFinderPattern($matrix, $isFunc, 0, $size - 7, $size);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $val = (($i % 2) === 0) ? 1 : 0;
            if (!$isFunc[6][$i]) {
                $matrix[6][$i] = $val;
                $isFunc[6][$i] = true;
            }
            if (!$isFunc[$i][6]) {
                $matrix[$i][6] = $val;
                $isFunc[$i][6] = true;
            }
        }

        // Alignment patterns (V2..V14)
        if (isset(self::ALIGNMENT_COORDS[$version])) {
            $coords = self::ALIGNMENT_COORDS[$version];
            $n = count($coords);
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    // Skip corners overlapping finder patterns
                    if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                        continue;
                    }
                    self::drawAlignmentPattern($matrix, $isFunc, $coords[$i], $coords[$j]);
                }
            }
        }

        // Dark module
        $matrix[(4 * $version) + 9][8] = 1;
        $isFunc[(4 * $version) + 9][8] = true;

        // Reserve Format Info areas
        self::drawFormatBits($matrix, $isFunc, 0, $size);

        // Version Info areas (V7..V14)
        if ($version >= 7) {
            self::drawVersionBits($matrix, $isFunc, $version, $size);
        }

        // 6. Place data bits in upward/downward 2-column zigzag
        $bitIdx = 0;
        $totalBits = count($finalBits);
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // Skip vertical timing column
            }
            $upward = ((($right + 1) & 2) === 0);
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($dx = 0; $dx < 2; $dx++) {
                    $x = $right - $dx;
                    if (!$isFunc[$y][$x]) {
                        $matrix[$y][$x] = ($bitIdx < $totalBits) ? $finalBits[$bitIdx++] : 0;
                    }
                }
            }
        }

        // 7. Evaluate all 8 mask patterns and select the lowest ISO penalty score
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $matrix;
            self::applyMask($candidate, $isFunc, $mask, $size);
            self::drawFormatBits($candidate, $isFunc, $mask, $size);
            $score = self::computePenalty($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    private static function drawFinderPattern(array &$m, array &$f, int $ox, int $oy, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $isDark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 ||
                    ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $m[$y][$x] = $isDark ? 1 : 0;
                $f[$y][$x] = true;
            }
        }
    }

    private static function drawAlignmentPattern(array &$m, array &$f, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $m[$cy + $dy][$cx + $dx] = ($dist !== 1) ? 1 : 0;
                $f[$cy + $dy][$cx + $dx] = true;
            }
        }
    }

    private static function drawFormatBits(array &$m, array &$f, int $mask, int $size): void
    {
        // ISO/IEC 18004 Figure 25: bit 14 is MSB, bit 0 is LSB
        $bits = self::FORMAT_BITS_M[$mask];

        // Copy 1: Around top-left finder pattern
        // Horizontal: (8, 0..5) = bits 14..9, (8, 7) = bit 8, (8, 8) = bit 7
        for ($i = 0; $i <= 5; $i++) {
            $m[8][$i] = ($bits >> (14 - $i)) & 1;
            $f[8][$i] = true;
        }
        $m[8][7] = ($bits >> 8) & 1;  $f[8][7] = true;
        $m[8][8] = ($bits >> 7) & 1;  $f[8][8] = true;

        // Vertical: (7, 8) = bit 6, (5..0, 8) = bits 5..0
        $m[7][8] = ($bits >> 6) & 1;  $f[7][8] = true;
        for ($i = 0; $i <= 5; $i++) {
            $m[5 - $i][8] = ($bits >> (5 - $i)) & 1;
            $f[5 - $i][8] = true;
        }

        // Copy 2: Bottom-left vertical (7 bits: size-1..size-7, col 8 = bits 14..8)
        for ($i = 0; $i < 7; $i++) {
            $m[$size - 1 - $i][8] = ($bits >> (14 - $i)) & 1;
            $f[$size - 1 - $i][8] = true;
        }

        // Copy 2: Top-right horizontal (8 bits: row 8, size-8..size-1 = bits 7..0)
        for ($i = 0; $i < 8; $i++) {
            $m[8][$size - 8 + $i] = ($bits >> (7 - $i)) & 1;
            $f[8][$size - 8 + $i] = true;
        }
    }

    private static function drawVersionBits(array &$m, array &$f, int $version, int $size): void
    {
        $bits = self::VERSION_BITS[$version];
        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $a = intdiv($i, 3);
            $b = $size - 11 + ($i % 3);
            $m[$a][$b] = $bit;
            $f[$a][$b] = true;
            $m[$b][$a] = $bit;
            $f[$b][$a] = true;
        }
    }

    private static function applyMask(array &$m, array &$f, int $mask, int $size): void
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($f[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($y + $x) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($y + $x) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => ((($y * $x) % 2) + (($y * $x) % 3)) === 0,
                    6 => (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    7 => (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $m[$y][$x] ^= 1;
                }
            }
        }
    }

    private static function computePenalty(array &$m, int $size): int
    {
        $penalty = 0;

        // N1: Adjacent modules in row/col with same color
        for ($y = 0; $y < $size; $y++) {
            $runColor = $m[$y][0];
            $runLen = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) $penalty += (3 + $runLen - 5);
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) $penalty += (3 + $runLen - 5);
        }

        for ($x = 0; $x < $size; $x++) {
            $runColor = $m[0][$x];
            $runLen = 1;
            for ($y = 1; $y < $size; $y++) {
                if ($m[$y][$x] === $runColor) {
                    $runLen++;
                } else {
                    if ($runLen >= 5) $penalty += (3 + $runLen - 5);
                    $runColor = $m[$y][$x];
                    $runLen = 1;
                }
            }
            if ($runLen >= 5) $penalty += (3 + $runLen - 5);
        }

        // N2: 2x2 blocks of same color
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // N3: Finder-like 1:1:3:1:1 patterns
        $pat1 = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $pat2 = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x <= $size - 11; $x++) {
                $slice = array_slice($m[$y], $x, 11);
                if ($slice === $pat1 || $slice === $pat2) {
                    $penalty += 40;
                }
            }
        }
        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y <= $size - 11; $y++) {
                $slice = [];
                for ($k = 0; $k < 11; $k++) {
                    $slice[] = $m[$y + $k][$x];
                }
                if ($slice === $pat1 || $slice === $pat2) {
                    $penalty += 40;
                }
            }
        }

        // N4: Balance of dark vs light modules
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            $dark += array_sum($m[$y]);
        }
        $total = $size * $size;
        $pct = ($dark * 100) / $total;
        $penalty += (int)(abs($pct - 50) / 5) * 10;

        return $penalty;
    }

    private static function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private static function initGaloisTables(): void
    {
        if (!empty(self::$gfExp)) {
            return;
        }
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if ($x >= 256) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
        self::$gfLog[0] = 0;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    private static function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = self::$gfExp[$i];
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $factor);
            }
            $poly = $next;
        }
        return $poly;
    }

    private static function rsComputeRemainder(array $data, array $gen): array
    {
        $ecLen = count($gen) - 1;
        $rem = array_fill(0, $ecLen, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecLen; $i++) {
                    $rem[$i] ^= self::gfMul($gen[$i + 1], $factor);
                }
            }
        }

        return $rem;
    }
}
