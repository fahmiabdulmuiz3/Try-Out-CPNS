<?php
/**
 * Generator QR Code Murni PHP (ISO/IEC 18004 - Byte Mode, ECC Level L, Versi 2-5)
 * Tanpa library eksternal & bekerja offline di XAMPP.
 */

class SimpleQr
{
    private const SPECS = [
        2 => ['size' => 25, 'data' => 34,  'ec' => 10, 'align' => [6, 18]],
        3 => ['size' => 29, 'data' => 55,  'ec' => 15, 'align' => [6, 22]],
        4 => ['size' => 33, 'data' => 80,  'ec' => 20, 'align' => [6, 26]],
        5 => ['size' => 37, 'data' => 108, 'ec' => 26, 'align' => [6, 30]],
    ];

    public static function matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = 5;
        foreach (self::SPECS as $v => $spec) {
            if ($len + 2 <= $spec['data']) {
                $version = $v;
                break;
            }
        }
        $spec = self::SPECS[$version];
        if ($len + 2 > $spec['data']) {
            $bytes = array_slice($bytes, 0, $spec['data'] - 2);
            $len = count($bytes);
        }

        // Bangun bitstream Byte Mode (0100) + 8-bit length + data + terminator
        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $maxBits = $spec['data'] * 8;
        $bits .= str_repeat('0', min(4, $maxBits - strlen($bits)));
        while (strlen($bits) % 8 !== 0) {
            $bits .= '0';
        }
        $padBytes = ['11101100', '00010001'];
        $pIdx = 0;
        while (strlen($bits) < $maxBits) {
            $bits .= $padBytes[$pIdx % 2];
            $pIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }

        $ecCodewords = self::rsCompute($dataCodewords, $spec['ec']);
        $allCodewords = array_merge($dataCodewords, $ecCodewords);

        $bitStream = '';
        foreach ($allCodewords as $cw) {
            $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        $size = $spec['size'];
        $grid = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $reserved, 0, 0, $size);
        self::placeFinder($grid, $reserved, $size - 7, 0, $size);
        self::placeFinder($grid, $reserved, 0, $size - 7, $size);

        // Alignment pattern (1 di pojok kanan bawah untuk V2-V5)
        $aPos = $spec['align'][1];
        self::placeAlignment($grid, $reserved, $aPos, $aPos);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $val = ($i % 2 === 0) ? 1 : 0;
            $grid[6][$i] = $val;
            $reserved[6][$i] = true;
            $grid[$i][6] = $val;
            $reserved[$i][6] = true;
        }

        // Dark module
        $grid[$size - 8][8] = 1;
        $reserved[$size - 8][8] = true;

        // Reserve format info cells
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Place data bits (zigzag upward/downward)
        $bitIdx = 0;
        $bitLen = strlen($bitStream);
        $up = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($rowStep = 0; $rowStep < $size; $rowStep++) {
                $row = $up ? ($size - 1 - $rowStep) : $rowStep;
                for ($cOffset = 0; $cOffset < 2; $cOffset++) {
                    $c = $col - $cOffset;
                    if (!$reserved[$row][$c]) {
                        $b = ($bitIdx < $bitLen) ? (int)$bitStream[$bitIdx] : 0;
                        $bitIdx++;
                        // Mask pattern 0: (row + col) % 2 == 0
                        if ((($row + $c) % 2) === 0) {
                            $b ^= 1;
                        }
                        $grid[$row][$c] = $b;
                    }
                }
            }
            $up = !$up;
        }

        // Format info untuk ECC L (01) + Mask 0 (000) -> BCH = 111011111000100
        $fmtBits = '111011111000100';
        for ($i = 0; $i <= 5; $i++) {
            $grid[8][$i] = (int)$fmtBits[$i];
        }
        $grid[8][7] = (int)$fmtBits[6];
        $grid[8][8] = (int)$fmtBits[7];
        $grid[7][8] = (int)$fmtBits[8];
        for ($i = 9; $i < 15; $i++) {
            $grid[14 - $i][8] = (int)$fmtBits[$i];
        }
        for ($i = 0; $i < 8; $i++) {
            $grid[8][$size - 1 - $i] = (int)$fmtBits[14 - $i];
        }
        for ($i = 0; $i < 7; $i++) {
            $grid[$size - 1 - $i][8] = (int)$fmtBits[$i];
        }

        return $grid;
    }

    public static function svg(string $text, int $pxSize = 120): string
    {
        $matrix = self::matrix($text);
        $n = count($matrix);
        $quiet = 2;
        $total = $n + $quiet * 2;
        $paths = '';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!empty($matrix[$r][$c])) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $paths .= "M{$x},{$y}h1v1h-1z";
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pxSize . '" height="' . $pxSize . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges"><rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/><path d="' . $paths . '" fill="#142B4A"/></svg>';
    }

    private static function placeFinder(array &$grid, array &$reserved, int $r0, int $c0, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $r0 + $dr;
                $c = $c0 + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $inOuter = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                $isDark = false;
                if ($inOuter) {
                    $isDark = ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4));
                }
                $grid[$r][$c] = $isDark ? 1 : 0;
                $reserved[$r][$c] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$reserved, int $cr, int $cc): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $cr + $dr;
                $c = $cc + $dc;
                $isDark = (abs($dr) === 2 || abs($dc) === 2 || ($dr === 0 && $dc === 0));
                $grid[$r][$c] = $isDark ? 1 : 0;
                $reserved[$r][$c] = true;
            }
        }
    }

    private static function rsCompute(array $data, int $ecCount): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11d;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        // Generator polynomial
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = $exp[$i];
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                if ($coef !== 0) {
                    $next[$j + 1] ^= $exp[$log[$coef] + $log[$factor]];
                }
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    if ($gen[$j] !== 0) {
                        $res[$i + $j] ^= $exp[$log[$coef] + $log[$gen[$j]]];
                    }
                }
            }
        }
        return array_slice($res, $dataLen);
    }
}
