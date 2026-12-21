<?php
declare(strict_types=1);

/*
 * Minimal QR code encoder for the printed Dream Team card backs (14 Nov 2026).
 * Byte mode, versions 1-10, error correction L/M/Q/H, automatic mask choice. No external libraries
 * (the server has none). dtqr_matrix('https://...') returns rows of booleans (true = dark module), no quiet zone.
 * Checked against the Python qrcode library module for module, and by decoding with OpenCV.
 */

// Per version (1-10) and level: [EC codewords per block, blocks in group 1, data codewords per block g1, blocks g2, data per block g2]
const DTQR_BLOCKS = [
    1 => ['L' => [7, 1, 19, 0, 0], 'M' => [10, 1, 16, 0, 0], 'Q' => [13, 1, 13, 0, 0], 'H' => [17, 1, 9, 0, 0]],
    2 => ['L' => [10, 1, 34, 0, 0], 'M' => [16, 1, 28, 0, 0], 'Q' => [22, 1, 22, 0, 0], 'H' => [28, 1, 16, 0, 0]],
    3 => ['L' => [15, 1, 55, 0, 0], 'M' => [26, 1, 44, 0, 0], 'Q' => [18, 2, 17, 0, 0], 'H' => [22, 2, 13, 0, 0]],
    4 => ['L' => [20, 1, 80, 0, 0], 'M' => [18, 2, 32, 0, 0], 'Q' => [26, 2, 24, 0, 0], 'H' => [16, 4, 9, 0, 0]],
    5 => ['L' => [26, 1, 108, 0, 0], 'M' => [24, 2, 43, 0, 0], 'Q' => [18, 2, 15, 2, 16], 'H' => [22, 2, 11, 2, 12]],
    6 => ['L' => [18, 2, 68, 0, 0], 'M' => [16, 4, 27, 0, 0], 'Q' => [24, 4, 19, 0, 0], 'H' => [28, 4, 15, 0, 0]],
    7 => ['L' => [20, 2, 78, 0, 0], 'M' => [18, 4, 31, 0, 0], 'Q' => [18, 2, 14, 4, 15], 'H' => [26, 4, 13, 1, 14]],
    8 => ['L' => [24, 2, 97, 0, 0], 'M' => [22, 2, 38, 2, 39], 'Q' => [22, 4, 18, 2, 19], 'H' => [26, 4, 14, 2, 15]],
    9 => ['L' => [30, 2, 116, 0, 0], 'M' => [22, 3, 36, 2, 37], 'Q' => [20, 4, 16, 4, 17], 'H' => [24, 4, 12, 4, 13]],
    10 => ['L' => [18, 2, 68, 2, 69], 'M' => [26, 4, 43, 1, 44], 'Q' => [24, 6, 19, 2, 20], 'H' => [28, 6, 15, 2, 16]],
];
const DTQR_ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];
const DTQR_LEVEL_BITS = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

/** GF(256) exp/log tables (polynomial 0x11d). */
function dtqr_gf(): array
{
    static $t = null;
    if ($t === null) {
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
        $t = [$exp, $log];
    }
    return $t;
}

/** Reed-Solomon error correction codewords for one block. */
function dtqr_rs(array $data, int $ecLen): array
{
    [$exp, $log] = dtqr_gf();
    // generator polynomial, highest degree first
    $gen = [1];
    for ($i = 0; $i < $ecLen; $i++) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $g) {
            $next[$j] ^= $g;
            if ($g !== 0) {
                $next[$j + 1] ^= $exp[$log[$g] + $i];
            }
        }
        $gen = $next;
    }
    $rem = array_fill(0, $ecLen, 0);
    foreach ($data as $byte) {
        $factor = $byte ^ $rem[0];
        array_shift($rem);
        $rem[] = 0;
        if ($factor !== 0) {
            for ($j = 0; $j < $ecLen; $j++) {
                if ($gen[$j + 1] !== 0) {
                    $rem[$j] ^= $exp[$log[$gen[$j + 1]] + $log[$factor]];
                }
            }
        }
    }
    return $rem;
}

/** BCH remainder used for format and version information. */
function dtqr_bch(int $value, int $poly, int $polyDegree): int
{
    $v = $value << $polyDegree;
    for ($i = 31; $i >= $polyDegree; $i--) {
        if (($v >> $i) & 1) {
            $v ^= $poly << ($i - $polyDegree);
        }
    }
    return $v;
}

/** Smallest version that fits $len bytes at this level. */
function dtqr_version(int $len, string $level): int
{
    for ($v = 1; $v <= 10; $v++) {
        [, $b1, $d1, $b2, $d2] = DTQR_BLOCKS[$v][$level];
        $capacityBits = ($b1 * $d1 + $b2 * $d2) * 8;
        $need = 4 + ($v < 10 ? 8 : 16) + $len * 8;
        if ($need <= $capacityBits) {
            return $v;
        }
    }
    throw new InvalidArgumentException('Too much data for a QR code');
}

/** All codewords (data and error correction, interleaved) for the text. */
function dtqr_codewords(string $text, int $version, string $level): array
{
    [$ec, $b1, $d1, $b2, $d2] = DTQR_BLOCKS[$version][$level];
    $total = $b1 * $d1 + $b2 * $d2;
    $bits = '0100' . str_pad(decbin(strlen($text)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    for ($i = 0, $n = strlen($text); $i < $n; $i++) {
        $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, $total * 8 - strlen($bits)));
    if (strlen($bits) % 8) {
        $bits .= str_repeat('0', 8 - strlen($bits) % 8);
    }
    $data = array_map('bindec', str_split($bits, 8));
    for ($pad = 0; count($data) < $total; $pad++) {
        $data[] = $pad % 2 ? 0x11 : 0xEC;
    }
    $blocks = [];
    $pos = 0;
    for ($i = 0; $i < $b1 + $b2; $i++) {
        $len = $i < $b1 ? $d1 : $d2;
        $blocks[] = array_slice($data, $pos, $len);
        $pos += $len;
    }
    $ecBlocks = array_map(function ($b) use ($ec) {
        return dtqr_rs($b, $ec);
    }, $blocks);
    $out = [];
    for ($i = 0, $max = max($d1, $d2); $i < $max; $i++) {
        foreach ($blocks as $b) {
            if (isset($b[$i])) {
                $out[] = $b[$i];
            }
        }
    }
    for ($i = 0; $i < $ec; $i++) {
        foreach ($ecBlocks as $b) {
            $out[] = $b[$i];
        }
    }
    return $out;
}

/** Mask condition for module (row r, column c). */
function dtqr_mask(int $m, int $r, int $c): bool
{
    switch ($m) {
        case 0: return ($r + $c) % 2 === 0;
        case 1: return $r % 2 === 0;
        case 2: return $c % 3 === 0;
        case 3: return ($r + $c) % 3 === 0;
        case 4: return (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0;
        case 5: return ($r * $c) % 2 + ($r * $c) % 3 === 0;
        case 6: return (($r * $c) % 2 + ($r * $c) % 3) % 2 === 0;
        default: return (($r + $c) % 2 + ($r * $c) % 3) % 2 === 0;
    }
}

/** Penalty score of a finished matrix (the four rules of the QR specification). */
function dtqr_penalty(array $m): int
{
    $n = count($m);
    $score = 0;
    $lines = [];
    for ($i = 0; $i < $n; $i++) {
        $lines[] = $m[$i];
        $col = [];
        for ($j = 0; $j < $n; $j++) {
            $col[] = $m[$j][$i];
        }
        $lines[] = $col;
    }
    foreach ($lines as $line) {
        // rule 1: runs of 5 or more
        $run = 1;
        for ($j = 1; $j < $n; $j++) {
            if ($line[$j] === $line[$j - 1]) {
                $run++;
            } else {
                if ($run >= 5) {
                    $score += $run - 2;
                }
                $run = 1;
            }
        }
        if ($run >= 5) {
            $score += $run - 2;
        }
        // rule 3: finder-like patterns 1011101 with 4 light modules on one side
        $s = '';
        foreach ($line as $v) {
            $s .= $v ? '1' : '0';
        }
        $score += 40 * (substr_count('0000' . $s, '00001011101') + substr_count($s . '0000', '10111010000'));
    }
    // rule 2: 2x2 blocks
    for ($r = 0; $r < $n - 1; $r++) {
        for ($c = 0; $c < $n - 1; $c++) {
            $v = $m[$r][$c];
            if ($m[$r][$c + 1] === $v && $m[$r + 1][$c] === $v && $m[$r + 1][$c + 1] === $v) {
                $score += 3;
            }
        }
    }
    // rule 4: dark proportion
    $dark = 0;
    foreach ($m as $row) {
        $dark += count(array_filter($row));
    }
    $score += intdiv(abs(intdiv($dark * 100, $n * $n) - 50), 5) * 10;
    return $score;
}

/**
 * The QR matrix for $text: rows of booleans, true = dark. $mask null picks the best mask (or force 0-7 for tests).
 */
function dtqr_matrix(string $text, string $level = 'M', ?int $mask = null, ?int $version = null): array
{
    $version = $version ?? dtqr_version(strlen($text), $level);
    $n = 17 + 4 * $version;
    $grid = array_fill(0, $n, array_fill(0, $n, false));
    $fixed = array_fill(0, $n, array_fill(0, $n, false));
    $set = function (int $r, int $c, bool $dark) use (&$grid, &$fixed) {
        $grid[$r][$c] = $dark;
        $fixed[$r][$c] = true;
    };
    // finder patterns with separators
    foreach ([[0, 0], [0, $n - 7], [$n - 7, 0]] as [$fr, $fc]) {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $fr + $r;
                $cc = $fc + $c;
                if ($rr < 0 || $cc < 0 || $rr >= $n || $cc >= $n) {
                    continue;
                }
                $dark = $r >= 0 && $r <= 6 && $c >= 0 && $c <= 6
                    && ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4));
                $set($rr, $cc, $dark);
            }
        }
    }
    // timing patterns
    for ($i = 8; $i < $n - 8; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    // alignment patterns
    $al = DTQR_ALIGN[$version];
    $last = count($al) - 1;
    foreach ($al as $ai => $ar) {
        foreach ($al as $aj => $ac) {
            if (($ai === 0 && $aj === 0) || ($ai === 0 && $aj === $last) || ($ai === $last && $aj === 0)) {
                continue; // would sit on a finder pattern
            }
            for ($r = -2; $r <= 2; $r++) {
                for ($c = -2; $c <= 2; $c++) {
                    $set($ar + $r, $ac + $c, max(abs($r), abs($c)) !== 1);
                }
            }
        }
    }
    // dark module and reserved format areas
    $set($n - 8, 8, true);
    for ($i = 0; $i < 9; $i++) {
        if (!$fixed[8][$i]) {
            $set(8, $i, false);
        }
        if (!$fixed[$i][8]) {
            $set($i, 8, false);
        }
    }
    for ($i = 0; $i < 8; $i++) {
        $set(8, $n - 1 - $i, false);
        if (!$fixed[$n - 1 - $i][8]) {
            $set($n - 1 - $i, 8, false);
        }
    }
    // version information (version 7 and up)
    if ($version >= 7) {
        $vi = ($version << 12) | dtqr_bch($version, 0x1F25, 12);
        for ($i = 0; $i < 18; $i++) {
            $bit = (($vi >> $i) & 1) === 1;
            $set(intdiv($i, 3), $n - 11 + $i % 3, $bit);
            $set($n - 11 + $i % 3, intdiv($i, 3), $bit);
        }
    }
    // data, in the zig-zag order from the bottom right
    $bits = [];
    foreach (dtqr_codewords($text, $version, $level) as $cw) {
        for ($b = 7; $b >= 0; $b--) {
            $bits[] = (($cw >> $b) & 1) === 1;
        }
    }
    $k = 0;
    $upward = true;
    for ($col = $n - 1; $col > 0; $col -= 2) {
        if ($col === 6) {
            $col--;
        }
        for ($i = 0; $i < $n; $i++) {
            $r = $upward ? $n - 1 - $i : $i;
            for ($d = 0; $d < 2; $d++) {
                $c = $col - $d;
                if (!$fixed[$r][$c]) {
                    $grid[$r][$c] = $bits[$k] ?? false;
                    $k++;
                }
            }
        }
        $upward = !$upward;
    }
    // mask and format information
    $best = null;
    foreach ($mask === null ? range(0, 7) : [$mask] as $m) {
        $g = $grid;
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!$fixed[$r][$c] && dtqr_mask($m, $r, $c)) {
                    $g[$r][$c] = !$g[$r][$c];
                }
            }
        }
        $fmt = (DTQR_LEVEL_BITS[$level] << 3) | $m;
        $fi = (($fmt << 10) | dtqr_bch($fmt, 0x537, 10)) ^ 0x5412;
        for ($i = 0; $i < 15; $i++) {
            $bit = (($fi >> $i) & 1) === 1;
            // first copy, around the top-left finder
            if ($i < 6) {
                $g[$i][8] = $bit;
            } elseif ($i === 6) {
                $g[7][8] = $bit;
            } elseif ($i === 7) {
                $g[8][8] = $bit;
            } elseif ($i === 8) {
                $g[8][7] = $bit;
            } else {
                $g[8][14 - $i] = $bit;
            }
            // second copy, split between the top-right and bottom-left finders
            if ($i < 8) {
                $g[8][$n - 1 - $i] = $bit;
            } else {
                $g[$n - 15 + $i][8] = $bit;
            }
        }
        $g[$n - 8][8] = true;
        $p = $mask === null ? dtqr_penalty($g) : 0;
        if ($best === null || $p < $best[0]) {
            $best = [$p, $g];
        }
    }
    return $best[1];
}
