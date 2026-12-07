<?php

namespace App\Support;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG generator (Byte mode, ECC Level L, Versions 1-10).
 * Zero external packages or GD dependencies required.
 */
class QrSvg
{
    /** Total codewords (data + ecc) and data codewords per version (1..10) for ECC-L */
    private const VERSION_INFO = [
        1 => [26, 19, 7, []],
        2 => [44, 34, 10, [6, 18]],
        3 => [70, 55, 15, [6, 22]],
        4 => [100, 80, 20, [6, 26]],
        5 => [134, 108, 26, [6, 30]],
        6 => [172, 136, 18, [6, 34]],
        7 => [196, 156, 20, [6, 22, 38]],
        8 => [242, 194, 24, [6, 24, 42]],
        9 => [292, 232, 30, [6, 26, 46]],
        10 => [346, 274, 18, [6, 28, 50]],
    ];

    /** Number of blocks per version for ECC-L: [group1_blocks, group1_data, group2_blocks, group2_data] */
    private const BLOCK_INFO = [
        1 => [1, 19, 0, 0],
        2 => [1, 34, 0, 0],
        3 => [1, 55, 0, 0],
        4 => [1, 80, 0, 0],
        5 => [1, 108, 0, 0],
        6 => [2, 68, 0, 0],
        7 => [2, 78, 0, 0],
        8 => [2, 97, 0, 0],
        9 => [2, 116, 0, 0],
        10 => [2, 68, 2, 69],
    ];

    public static function render(string $text, int $size = 112): string
    {
        $matrix = self::encode($text);
        $n = count($matrix);
        $quiet = 2;
        $total = $n + ($quiet * 2);

        $rects = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $rects[] = "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\"/>";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<g fill="#000000">' . implode('', $rects) . '</g>'
            . '</svg>';
    }

    /**
     * @return list<list<bool>>
     */
    public static function encode(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = 10;
        foreach (self::VERSION_INFO as $v => [, $cap]) {
            $ccBits = $v <= 9 ? 8 : 16;
            $neededBytes = (int) ceil((4 + $ccBits + ($len * 8)) / 8);
            if ($neededBytes <= $cap) {
                $version = $v;
                break;
            }
        }
        if ($len > 271) {
            $bytes = array_slice($bytes, 0, 271);
            $len = 271;
        }

        [$totalCw, $dataCw, $eccPerBlock, $alignCoords] = self::VERSION_INFO[$version];

        // Build bit stream: Byte mode (0100) + length + payload + terminator + padding
        $bits = '0100';
        $ccBits = $version <= 9 ? 8 : 16;
        $bits .= str_pad(decbin($len), $ccBits, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $maxBits = $dataCw * 8;
        $term = min(4, $maxBits - strlen($bits));
        $bits .= str_repeat('0', $term);
        while ((strlen($bits) % 8) !== 0) {
            $bits .= '0';
        }
        $padBytes = ['11101100', '00010001'];
        $pi = 0;
        while (strlen($bits) < $maxBits) {
            $bits .= $padBytes[$pi % 2];
            $pi++;
        }

        $dataBytes = [];
        for ($i = 0; $i < $dataCw; $i++) {
            $dataBytes[] = (int) bindec(substr($bits, $i * 8, 8));
        }

        // Split into blocks and compute Reed-Solomon ECC
        [$g1b, $g1d, $g2b, $g2d] = self::BLOCK_INFO[$version];
        $blocksData = [];
        $blocksEcc = [];
        $offset = 0;
        for ($i = 0; $i < $g1b; $i++) {
            $slice = array_slice($dataBytes, $offset, $g1d);
            $offset += $g1d;
            $blocksData[] = $slice;
            $blocksEcc[] = self::rsEcc($slice, $eccPerBlock);
        }
        for ($i = 0; $i < $g2b; $i++) {
            $slice = array_slice($dataBytes, $offset, $g2d);
            $offset += $g2d;
            $blocksData[] = $slice;
            $blocksEcc[] = self::rsEcc($slice, $eccPerBlock);
        }

        // Interleave data and ECC codewords
        $codewords = [];
        $maxD = max($g1d, $g2d);
        for ($i = 0; $i < $maxD; $i++) {
            foreach ($blocksData as $b) {
                if (isset($b[$i])) {
                    $codewords[] = $b[$i];
                }
            }
        }
        for ($i = 0; $i < $eccPerBlock; $i++) {
            foreach ($blocksEcc as $e) {
                if (isset($e[$i])) {
                    $codewords[] = $e[$i];
                }
            }
        }

        $stream = '';
        foreach ($codewords as $cw) {
            $stream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        $size = 17 + ($version * 4);
        $grid = array_fill(0, $size, array_fill(0, $size, null));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $isFunc, 0, 0);
        self::placeFinder($grid, $isFunc, 0, $size - 7);
        self::placeFinder($grid, $isFunc, $size - 7, 0);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $val = ($i % 2) === 0;
            $grid[6][$i] = $val;
            $isFunc[6][$i] = true;
            $grid[$i][6] = $val;
            $isFunc[$i][6] = true;
        }

        // Alignment patterns
        foreach ($alignCoords as $ar) {
            foreach ($alignCoords as $ac) {
                if (($ar === 6 && $ac === 6) || ($ar === 6 && $ac === $size - 7) || ($ar === $size - 7 && $ac === 6)) {
                    continue;
                }
                self::placeAlignment($grid, $isFunc, $ar, $ac);
            }
        }

        // Dark module
        $grid[4 * $version + 9][8] = true;
        $isFunc[4 * $version + 9][8] = true;

        // Reserve format info
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $isFunc[8][$i] = true;
            $isFunc[$i][8] = true;
        }

        // Reserve version info for v >= 7
        if ($version >= 7) {
            $vBits = self::versionBch($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) === 1;
                $r = intdiv($i, 3);
                $c = $size - 11 + ($i % 3);
                $grid[$r][$c] = $bit;
                $isFunc[$r][$c] = true;
                $grid[$c][$r] = $bit;
                $isFunc[$c][$r] = true;
            }
        }

        // Place data bits in zig-zag
        $idx = 0;
        $slen = strlen($stream);
        $up = true;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                $r = $up ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (! $isFunc[$r][$c]) {
                        $grid[$r][$c] = ($idx < $slen && $stream[$idx] === '1');
                        $idx++;
                    }
                }
            }
            $up = ! $up;
        }

        // Evaluate masks 0..7 and pick lowest penalty
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $grid;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (! $isFunc[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $cand[$r][$c] = ! $cand[$r][$c];
                    }
                }
            }
            self::applyFormat($cand, $mask);
            $score = self::penalty($cand);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $cand;
            }
        }

        return $bestGrid;
    }

    private static function placeFinder(array &$grid, array &$isFunc, int $r0, int $c0): void
    {
        $size = count($grid);
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $r0 + $dr;
                $c = $c0 + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dark = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6)
                    && ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4));
                $grid[$r][$c] = $dark;
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$isFunc, int $cr, int $cc): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $cr + $dr;
                $c = $cc + $dc;
                $dark = (abs($dr) === 2 || abs($dc) === 2 || ($dr === 0 && $dc === 0));
                $grid[$r][$c] = $dark;
                $isFunc[$r][$c] = true;
            }
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
        };
    }

    private static function applyFormat(array &$grid, int $mask): void
    {
        // ECC L = 01
        $data = (1 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        $size = count($grid);
        for ($i = 0; $i < 15; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            if ($i < 6) {
                $grid[$i][8] = $dark;
            } elseif ($i < 8) {
                $grid[$i + 1][8] = $dark;
            } else {
                $grid[$size - 15 + $i][8] = $dark;
            }

            if ($i < 8) {
                $grid[8][$size - 1 - $i] = $dark;
            } elseif ($i < 9) {
                $grid[8][7] = $dark;
            } else {
                $grid[8][14 - $i] = $dark;
            }
        }
    }

    private static function versionBch(int $version): int
    {
        $rem = $version << 12;
        for ($i = 5; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 12))) !== 0) {
                $rem ^= (0x1F25 << $i);
            }
        }

        return ($version << 12) | $rem;
    }

    private static function penalty(array $grid): int
    {
        $n = count($grid);
        $score = 0;
        for ($r = 0; $r < $n; $r++) {
            $run = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $n; $c++) {
            $run = 1;
            for ($r = 1; $r < $n; $r++) {
                if ($grid[$r][$c] === $grid[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }

        return $score;
    }

    /**
     * Reed-Solomon ECC bytes over GF(256) with primitive polynomial 0x11D.
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    private static function rsEcc(array $data, int $degree): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $exp[$i + 255] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }

        $gen = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = $exp[$i];
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                if ($coef !== 0 && $factor !== 0) {
                    $next[$j + 1] ^= $exp[$log[$coef] + $log[$factor]];
                }
            }
            $gen = $next;
        }

        $res = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($res);
            $res[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $degree; $i++) {
                    if ($gen[$i + 1] !== 0) {
                        $res[$i] ^= $exp[$log[$factor] + $log[$gen[$i + 1]]];
                    }
                }
            }
        }

        return $res;
    }
}
