<?php
declare(strict_types=1);

/*
 * Print artwork for Dream Team cards (14 Nov 2026): card fronts drawn with GD in the same style as the cards app, and the
 * drawing operators that put the QR code and typed code onto the card rear. Everything is at the printer's size:
 * 815 x 1110 px at 300 dpi = 69 x 94 mm, i.e. a 63 x 88 mm card with 3 mm bleed. Text and the frame stay 3 mm inside
 * the trim (71 px from the page edge) so nothing important is cut off.
 */

const DTP_RENDER_VERSION = 4; // bump to redraw every cached front (3: goalkeeper stat labels, 24 Nov 2026; 4: accents kept in capitals, 1 Dec 2026)
const DTP_SAFE = 71;          // px from the page edge: 3 mm bleed + 3 mm safety margin
const DTP_RARITY_LOOK = [
    // [ink, accent, edge light, edge mid, edge dark, darken bottom (0-127 alpha of black at the bottom)]
    'common' => ['#19212b', '#3a4757', '#ffffff', '#aab3be', '#7d8894', 112],
    'rare' => ['#2a1800', '#6a4300', '#fff6c2', '#f2c230', '#a87300', 112],
    'elite' => ['#ffffff', '#ffd400', '#fff1a0', '#e5ae1a', '#8a5a00', 82],
    'legend' => ['#f6dc88', '#ffd400', '#fff4c4', '#d9a92a', '#6e4a00', 82],
    'potw' => ['#ffffff', '#fff2a8', '#ffe2f4', '#ff7ad1', '#8f5bff', 72],
    'ballon' => ['#241500', '#6b4200', '#ffffff', '#e8b923', '#9a7208', 118],
];
const DTP_STAT_LABELS = ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
const DTP_STAT_LABELS_GK = ['pace' => 'DIV', 'shooting' => 'HAN', 'passing' => 'KIC', 'dribbling' => 'REF', 'defending' => 'SPD', 'physical' => 'POS'];
const DTP_ERA_LABELS = ['icon' => 'ICON', 'legend' => 'LEGEND'];

function dtp_fx(string $file): string
{
    return dirname(APP_ROOT) . '/public_html/cards/assets/fx/' . $file;
}

function dtp_font(string $weight): string
{
    $f = APP_ROOT . '/storage/fonts/BarlowCondensed-' . $weight . '.ttf';
    if (!is_file($f)) {
        throw new RuntimeException('The card font is missing from Ops (storage/fonts).');
    }
    return $f;
}

function dtp_color($im, string $hex, int $alpha = 0): int
{
    $hex = ltrim($hex, '#');
    return imagecolorallocatealpha($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
}

function dtp_load($path)
{
    if (!is_file($path)) {
        return null;
    }
    $im = @imagecreatefromstring((string) file_get_contents($path));
    if ($im && !imageistruecolor($im)) {
        imagepalettetotruecolor($im);
    }
    return $im ?: null;
}

/** Draw $src over the box, cropped to fill it (like CSS object-fit: cover). $anchorTop keeps the top of the picture. */
function dtp_cover($dst, $src, int $x, int $y, int $w, int $h, bool $anchorTop = false): void
{
    $sw = imagesx($src);
    $sh = imagesy($src);
    $scale = max($w / $sw, $h / $sh);
    $cw = (int) round($w / $scale);
    $ch = (int) round($h / $scale);
    $cx = (int) round(($sw - $cw) / 2);
    $cy = $anchorTop ? 0 : (int) round(($sh - $ch) / 2);
    imagecopyresampled($dst, $src, $x, $y, $cx, $cy, $w, $h, $cw, $ch);
}

/** Text centred on x, with its baseline at y. Optional soft shadow for light text on dark finishes. */
function dtp_text($im, string $s, string $font, float $size, int $cx, int $y, int $color, bool $shadow = false, string $align = 'C'): int
{
    $box = imagettfbbox($size, 0, $font, $s);
    $w = (int) abs($box[2] - $box[0]);
    $x = $align === 'C' ? (int) round($cx - $w / 2) : ($align === 'R' ? $cx - $w : $cx);
    if ($shadow) {
        imagettftext($im, $size, 0, $x + 3, $y + 4, imagecolorallocatealpha($im, 0, 0, 0, 70), $font, $s);
    }
    imagettftext($im, $size, 0, $x, $y, $color, $font, $s);
    return $w;
}

/** The largest size (up to $max) at which $s fits in $width. */
function dtp_fit(string $s, string $font, float $max, int $width): float
{
    $size = $max;
    while ($size > 20) {
        $box = imagettfbbox($size, 0, $font, $s);
        if (abs($box[2] - $box[0]) <= $width) {
            break;
        }
        $size -= 2;
    }
    return $size;
}

function dtp_round_rect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
{
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
    foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
        imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
    }
}

/**
 * A metallic frame: dark outer line, bright band, light highlight, then dark inner line. Drawn on its own layer as
 * nested rounded rectangles with the middle cut out, so the corners have no gaps. Drawn at 2x and scaled down for
 * smooth edges.
 */
function dtp_frame($im, array $look, int $inset, int $radius, int $width = 16): void
{
    $w = imagesx($im);
    $h = imagesy($im);
    $k = 2;
    $layer = imagecreatetruecolor($w * $k, $h * $k);
    imagealphablending($layer, false);
    imagesavealpha($layer, true);
    $clear = imagecolorallocatealpha($layer, 0, 0, 0, 127);
    imagefill($layer, 0, 0, $clear);
    $bands = [[0, $look[4]], [0.18, $look[3]], [0.42, $look[2]], [0.62, $look[3]], [0.84, $look[4]], [1, null]];
    foreach ($bands as [$f, $col]) {
        $t = (int) round($f * $width * $k);
        $c = $col === null ? $clear : dtp_color($layer, $col);
        dtp_round_rect($layer, $inset * $k + $t, $inset * $k + $t, ($w - $inset) * $k - 1 - $t, ($h - $inset) * $k - 1 - $t, max(2, $radius * $k - $t), $c);
    }
    $small = imagecreatetruecolor($w, $h);
    imagealphablending($small, false);
    imagesavealpha($small, true);
    imagecopyresampled($small, $layer, 0, 0, 0, 0, $w, $h, $w * $k, $h * $k);
    imagealphablending($im, true);
    imagecopy($im, $small, 0, 0, 0, 0, $w, $h);
}

/** A vertical fade to black over the lower part of the card (alpha 127 = clear). */
function dtp_shade($im, int $fromY, int $maxAlpha): void
{
    $w = imagesx($im);
    $h = imagesy($im);
    for ($y = $fromY; $y < $h; $y++) {
        $f = ($y - $fromY) / max(1, $h - $fromY);
        $a = (int) round(127 - (127 - $maxAlpha) * $f);
        imageline($im, 0, $y, $w, $y, imagecolorallocatealpha($im, 0, 0, 0, $a));
    }
}

/** The player picture (or a silhouette), faded out at the bottom like the app. */
function dtp_player($im, ?string $picture, array $look, int $x, int $y, int $w, int $h): void
{
    $layer = imagecreatetruecolor($w, $h);
    imagealphablending($layer, false);
    imagesavealpha($layer, true);
    imagefill($layer, 0, 0, imagecolorallocatealpha($layer, 0, 0, 0, 127));
    $src = $picture ? dtp_load($picture) : null;
    if ($src) {
        imagealphablending($layer, true);
        dtp_cover($layer, $src, 0, 0, $w, $h, true);
        imagealphablending($layer, false);
    } else {
        $sil = dtp_color($layer, $look[0], 88);
        imagealphablending($layer, true);
        imagefilledellipse($layer, (int) ($w / 2), (int) ($h * 0.36), (int) ($w * 0.36), (int) ($w * 0.36), $sil);
        imagefilledellipse($layer, (int) ($w / 2), (int) ($h * 1.02), (int) ($w * 0.86), (int) ($h * 0.82), $sil);
        imagealphablending($layer, false);
    }
    // fade the bottom 28% to clear
    $fade = (int) ($h * 0.28);
    for ($yy = $h - $fade; $yy < $h; $yy++) {
        $f = ($yy - ($h - $fade)) / $fade;
        for ($xx = 0; $xx < $w; $xx++) {
            $c = imagecolorat($layer, $xx, $yy);
            $a = ($c >> 24) & 0x7F;
            $na = (int) min(127, round(127 - (127 - $a) * (1 - $f)));
            imagesetpixel($layer, $xx, $yy, ($na << 24) | ($c & 0xFFFFFF));
        }
    }
    imagealphablending($im, true);
    imagecopy($im, $layer, $x, $y, 0, 0, $w, $h);
}

/** Catalan senyera flag. */
function dtp_flag($im, int $x, int $y, int $w, int $h): void
{
    $yellow = dtp_color($im, '#ffd400');
    $red = dtp_color($im, '#c8102e');
    imagefilledrectangle($im, $x, $y, $x + $w, $y + $h, $yellow);
    for ($i = 0; $i < 4; $i++) {
        $sy = $y + (int) round(($i * 2 + 1) * $h / 9);
        imagefilledrectangle($im, $x, $sy, $x + $w, $sy + (int) round($h / 9) - 1, $red);
    }
    imagerectangle($im, $x, $y, $x + $w, $y + $h, imagecolorallocatealpha($im, 0, 0, 0, 80));
}

/** Capitals that keep accents (Mbappé: MBAPPÉ; strtoupper would leave the é). */
function dtp_upper(string $s): string
{
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

/**
 * A card front as a 815 x 1110 GD image. $d is a dt_designs row; $picture the file of its picture (or null).
 * $plain (1 Dec 2026): a printed player card whose version is picked when it's scanned, so no Overall or stats; instead
 * "Scan to reveal" with the versions it could be ($d['_versions'], e.g. 'Base, Prime or Legend'), and the front number.
 */
function dtp_front_image(array $d, ?string $picture, bool $plain = false)
{
    $W = DTP_ART_W;
    $H = DTP_ART_H;
    $rarity = isset(DTP_RARITY_LOOK[$d['rarity'] ?? '']) ? (string) $d['rarity'] : 'common';
    $look = DTP_RARITY_LOOK[$rarity];
    $dark = in_array($rarity, ['elite', 'legend', 'potw'], true);
    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    // finish: the app's texture for this rarity, filling the bleed
    $tex = dtp_load(dtp_fx('tex-' . $rarity . '.webp'));
    if ($tex) {
        dtp_cover($im, $tex, 0, 0, $W, $H);
    } else {
        imagefill($im, 0, 0, dtp_color($im, $look[3]));
    }
    dtp_shade($im, (int) ($H * 0.40), $look[5]);
    $ink = dtp_color($im, $look[0]);
    $accent = dtp_color($im, $look[1]);
    $xb = dtp_font('ExtraBold');
    $sb = dtp_font('SemiBold');
    $S = DTP_SAFE;

    // player picture on the right, under the frame
    dtp_player($im, $picture, $look, 270, $S + 16, $W - $S - 270 - 16, 470);

    // left column: overall, position, flag, badge (a plain front has no Overall, so the position is bigger)
    $colX = 182;
    if ($plain) {
        dtp_text($im, strtoupper((string) ($d['position'] ?? '')), $xb, 84, $colX, 290, $ink, $dark);
    } else {
        dtp_text($im, (string) (int) ($d['overall'] ?? 0), $xb, 120, $colX, 236, $ink, $dark);
        dtp_text($im, strtoupper((string) ($d['position'] ?? '')), $xb, 54, $colX, 312, $accent, $dark);
    }
    dtp_flag($im, $colX - 45, 336, 90, 60);
    $badge = dtp_load(dtp_fx('catalan-badge.webp'));
    if ($badge) {
        $bw = 92;
        $bh = (int) round($bw * imagesy($badge) / imagesx($badge));
        imagecopyresampled($im, $badge, $colX - (int) ($bw / 2), 416, 0, 0, $bw, $bh, imagesx($badge), imagesy($badge));
    }

    // name between two fine lines
    $lineLight = imagecolorallocatealpha($im, 255, 255, 255, 72);
    $lineDark = imagecolorallocatealpha($im, 0, 0, 0, 90);
    imagefilledrectangle($im, $S + 30, 574, $W - $S - 30, 576, $lineLight);
    imagefilledrectangle($im, $S + 30, 670, $W - $S - 30, 672, $lineDark);
    $name = dtp_upper((string) ($d['name'] ?? ''));
    $ns = dtp_fit($name, $xb, 76, $W - 2 * $S - 80);
    dtp_text($im, $name, $xb, $ns, (int) ($W / 2), 650, $ink, $dark);

    // era chip for icons and legends
    $era = (string) ($d['era'] ?? 'current');
    $statsTop = 760;
    if (isset(DTP_ERA_LABELS[$era])) {
        $label = DTP_ERA_LABELS[$era];
        $box = imagettfbbox(28, 0, $xb, $label);
        $lw = abs($box[2] - $box[0]) + 44;
        dtp_round_rect($im, (int) ($W / 2 - $lw / 2), 686, (int) ($W / 2 + $lw / 2), 728, 21, imagecolorallocatealpha($im, 0, 0, 0, 90));
        dtp_text($im, $label, $xb, 28, (int) ($W / 2), 719, $accent);
        $statsTop = 792;
    }

    if ($plain) {
        // the version is picked when the card is scanned
        $versions = trim((string) ($d['_versions'] ?? ''));
        dtp_text($im, $versions !== '' ? 'SCAN TO REVEAL' : 'SCAN TO ADD', $xb, 58, (int) ($W / 2), $statsTop + 40, $ink, $dark);
        dtp_text($im, $versions !== '' ? dtp_upper($versions) : 'TO YOUR TEAM', $sb, 34, (int) ($W / 2), $statsTop + 100, $accent, $dark);
        dtp_text($im, 'CATALAN DREAM TEAM', $sb, 22, $S + 40, 978, $accent, $dark, 'L');
        dtp_text($im, '#' . sprintf('%02d', (int) ($d['_front_no'] ?? 0)), $sb, 22, $W - $S - 40, 978, $accent, $dark, 'R');
        dtp_frame($im, $look, $S, 40);
        return $im;
    }

    // stats: two columns, PAC/SHO/PAS then DRI/DEF/PHY
    $keys = array_keys(DTP_STAT_LABELS);
    $labels = (string) ($d['position'] ?? '') === 'GK' ? DTP_STAT_LABELS_GK : DTP_STAT_LABELS;
    $rowH = 60;
    imagefilledrectangle($im, (int) ($W / 2) - 1, $statsTop - 46, (int) ($W / 2) + 1, $statsTop + 2 * $rowH + 8, $dark ? imagecolorallocatealpha($im, 255, 255, 255, 96) : imagecolorallocatealpha($im, 0, 0, 0, 100));
    foreach ([0, 1] as $col) {
        $cx = $col === 0 ? 268 : 548;
        for ($r = 0; $r < 3; $r++) {
            $k = $keys[$col * 3 + $r];
            $y = $statsTop + $r * $rowH;
            $val = (string) (int) ($d[$k] ?? 0);
            $vbox = imagettfbbox(54, 0, $xb, '00');
            $lbox = imagettfbbox(36, 0, $sb, $labels[$k]);
            $total = abs($vbox[2] - $vbox[0]) + 14 + abs($lbox[2] - $lbox[0]);
            $x0 = (int) round($cx - $total / 2);
            dtp_text($im, $val, $xb, 54, $x0 + abs($vbox[2] - $vbox[0]), $y, $ink, $dark, 'R');
            dtp_text($im, $labels[$k], $sb, 36, $x0 + abs($vbox[2] - $vbox[0]) + 14, $y, $accent, $dark, 'L');
        }
    }

    // footer: set name and number
    $series = strtoupper(trim((string) ($d['series'] ?? '')));
    dtp_text($im, 'CATALAN DREAM TEAM', $sb, 22, $S + 40, 978, $accent, $dark, 'L');
    dtp_text($im, ($series !== '' ? $series . '  ' : '') . '#' . (int) ($d['card_no'] ?? 0), $sb, 22, $W - $S - 40, 978, $accent, $dark, 'R');

    dtp_frame($im, $look, $S, 40);
    return $im;
}

/** Front for a prize-pack code: the foil pack for its contents on the stadium backdrop. */
function dtp_pack_front_image(array $rarities)
{
    $W = DTP_ART_W;
    $H = DTP_ART_H;
    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    $bg = dtp_load(dtp_fx('bg-stadium.webp'));
    if ($bg) {
        dtp_cover($im, $bg, 0, 0, $W, $H);
    } else {
        imagefill($im, 0, 0, dtp_color($im, '#0b1118'));
    }
    dtp_shade($im, 0, 50);
    $best = 'common';
    foreach (['legend', 'elite', 'rare'] as $r) {
        if (in_array($r, $rarities, true)) {
            $best = $r;
            break;
        }
    }
    $pack = dtp_load(dtp_fx('pack-' . $best . '.webp')) ?: dtp_load(dtp_fx('pack.webp'));
    if ($pack) {
        $ph = 640;
        $pw = (int) round($ph * imagesx($pack) / imagesy($pack));
        imagecopyresampled($im, $pack, (int) (($W - $pw) / 2), 238, 0, 0, $pw, $ph, imagesx($pack), imagesy($pack));
    }
    $xb = dtp_font('ExtraBold');
    $sb = dtp_font('SemiBold');
    $gold = dtp_color($im, '#ffd400');
    $white = dtp_color($im, '#ffffff');
    dtp_text($im, 'PRIZE PACK', $xb, 80, (int) ($W / 2), 212, $gold, true);
    $names = array_map(function ($r) {
        return strtoupper($r);
    }, $rarities);
    $line = implode(' + ', $names);
    dtp_text($im, $line, $xb, dtp_fit($line, $xb, 52, $W - 2 * DTP_SAFE - 60), (int) ($W / 2), 936, $white, true);
    dtp_text($im, 'SCAN THE BACK TO OPEN IT', $sb, 30, (int) ($W / 2), 986, $gold, true);
    dtp_frame($im, DTP_RARITY_LOOK['legend'], DTP_SAFE, 40);
    return $im;
}

/* ---------- printed Player of the Week cards (3 Dec 2026) ---------- */

const DTP_POTW_VERSION = 1; // bump to redraw every cached Player of the Week front
const DTP_POTW_RED = '#da121a';
const DTP_POTW_YELLOW = '#fcdd09';

/** Text with extra space between the letters, centred on $cx with its baseline at $y. Returns its width. */
function dtp_tracked($im, string $s, string $font, float $size, float $track, int $cx, int $y, int $color, bool $draw = true): int
{
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $widths = [];
    foreach ($chars as $c) {
        $box = imagettfbbox($size, 0, $font, $c);
        $widths[] = $c === ' ' ? $size * 0.45 : abs($box[2] - $box[0]);
    }
    $w = (int) round(array_sum($widths) + $track * max(0, count($chars) - 1));
    if ($draw) {
        $x = $cx - $w / 2;
        foreach ($chars as $i => $c) {
            if ($c !== ' ') {
                imagettftext($im, $size, 0, (int) round($x), $y, $color, $font, $c);
            }
            $x += $widths[$i] + $track;
        }
    }
    return $w;
}

/** A five-pointed star centred on ($cx, $cy) with outer radius $r. */
function dtp_star($im, float $cx, float $cy, float $r, int $color): void
{
    $pts = [];
    for ($i = 0; $i < 10; $i++) {
        $a = -M_PI / 2 + $i * M_PI / 5;
        $rr = $i % 2 === 0 ? $r : $r * 0.42;
        $pts[] = (int) round($cx + cos($a) * $rr);
        $pts[] = (int) round($cy + sin($a) * $rr);
    }
    imagefilledpolygon($im, $pts, $color);
}

/**
 * The Player of the Week band, drawn over a finished front (any size with the card's shape): a Catalan red strip along the
 * bottom, below the player's name, with a yellow rule and "PLAYER OF THE WEEK" in yellow between two stars. It runs off the
 * bottom edge into the bleed; the words sit 2.5 mm above the trim.
 */
function dtp_potw_band($im): void
{
    $W = imagesx($im);
    $H = imagesy($im);
    $k = $W / DTP_ART_W; // 1 at 300 dpi, 2 at 600 dpi
    imagealphablending($im, true);
    $top = (int) round(994 * $k);
    // a soft shadow above the band, so it sits on any picture
    $fade = (int) round(26 * $k);
    for ($i = 0; $i < $fade; $i++) {
        $alpha = (int) round(127 - 70 * ($i / $fade));
        imagefilledrectangle($im, 0, $top - $fade + $i, $W, $top - $fade + $i, imagecolorallocatealpha($im, 0, 0, 0, $alpha));
    }
    imagefilledrectangle($im, 0, $top, $W, $H, dtp_color($im, DTP_POTW_RED));
    imagefilledrectangle($im, 0, $top, $W, $top + (int) round(7 * $k), dtp_color($im, DTP_POTW_YELLOW));
    // the words: baseline 2.5 mm above the trim (centred in the strip that shows), as big as fits between the stars
    $font = dtp_font('ExtraBold');
    $yellow = dtp_color($im, DTP_POTW_YELLOW);
    $base = (int) round((DTP_ART_H - 64) * $k);
    $size = 31.0 * $k;
    $track = 4.5 * $k;
    $maxW = $W - 2 * (DTP_SAFE + 46) * $k;
    while ($size > 10 * $k && dtp_tracked($im, 'PLAYER OF THE WEEK', $font, $size, $track, 0, 0, 0, false) > $maxW) {
        $size -= $k;
    }
    $w = dtp_tracked($im, 'PLAYER OF THE WEEK', $font, $size, $track, (int) round($W / 2), $base, $yellow);
    $capH = abs(imagettfbbox($size, 0, $font, 'H')[7]);
    $starY = $base - $capH / 2;
    $gap = 24 * $k;
    dtp_star($im, $W / 2 - $w / 2 - $gap, $starY, 15 * $k, $yellow);
    dtp_star($im, $W / 2 + $w / 2 + $gap, $starY, 15 * $k, $yellow);
}

function dtp_jpeg($im, int $quality = 92): string
{
    imageresolution($im, 300, 300);
    ob_start();
    imagejpeg($im, null, $quality);
    return (string) ob_get_clean();
}

/* ---------- the card rear: QR code and typed code ---------- */

const DTP_BACK_LAYOUTS = ['A' => 'QR code and typed code either side of the crest', 'B' => 'QR code and typed code together in the middle',
    'C' => 'Typed code in the white box (the Catalan badge rear, 3 Dec 2026)'];
const DTP_CODE_ONLY = ['C']; // layouts with no QR code: the rear artwork has its own white box, and the code is printed in black inside it
const DTP_QR_STYLES = ['light' => 'White QR on black', 'dark' => 'Black QR on white'];

/**
 * Where everything on the rear goes, in pixels of the 815 x 1110 artwork (y from the top). Shared by the print PDF
 * and the preview in Ops, so they always match. Layout A was laid out on the September 2026 rear: two plaques either
 * side of the crest's point, in the grass, clear of the frame.
 */
function dtp_back_geometry(string $layout): array
{
    if ($layout === 'C') {
        // The Catalan badge rear (3 Dec 2026): a red and yellow frame from (112, 724) to (703, 974) with a white box
        // inside from (132, 744) to (683, 954). The code goes in the middle of the white box, in black, on one line,
        // big (short codes like K7P-4QM; a longer old code is shrunk to fit).
        return [
            'plaques' => [],
            'qr' => null,
            'box' => [112, 724, 703, 974, 20],
            'dark' => true,
            'texts' => [['code', DTP_ART_W / 2, 880, 100, 'mono', 470]],
        ];
    }
    if ($layout === 'B') {
        $w = 250;
        $h = 300;
        $x = (DTP_ART_W - $w) / 2;
        $y = 760;
        $qs = 206;
        return [
            'plaques' => [[$x, $y, $w, $h]],
            'qr' => [$x + ($w - $qs) / 2, $y + 20, $qs],
            'texts' => [
                ['code', DTP_ART_W / 2, $y + $h - 44, 31, 'mono', $w - 30],
                ['site', DTP_ART_W / 2, $y + $h - 16, 17.5, 'sans', $w - 30],
            ],
        ];
    }
    $s = 190;
    $y = 795;
    $xl = 122;
    $xr = DTP_ART_W - 122 - $s;
    $qs = $s - 34;
    $cx = $xr + $s / 2;
    $inner = $s - 26;
    return [
        'plaques' => [[$xl, $y, $s, $s], [$xr, $y, $s, $s]],
        'qr' => [$xl + ($s - $qs) / 2, $y + ($s - $qs) / 2, $qs],
        'texts' => [
            ['label', $cx, $y + 38, 18.3, 'sans', $inner],
            ['code1', $cx, $y + 92, 40, 'mono', $inner],
            ['code2', $cx, $y + 136, 40, 'mono', $inner],
            ['site', $cx, $y + $s - 22, 17.5, 'sans', $inner],
        ],
    ];
}

/** The words for each text slot. */
function dtp_back_words(string $code): array
{
    $parts = explode('-', $code);
    return [
        'label' => 'SCAN OR TYPE',
        'code' => $code,
        'code1' => count($parts) === 3 ? $parts[0] . '-' . $parts[1] : $code,
        'code2' => count($parts) === 3 ? $parts[2] : '',
        'site' => 'catalansoccer.com/cards',
    ];
}

/**
 * PDF drawing operators for the plaques on the rear. $light = white QR on black plaques (Matt's choice, 14 Nov 2026),
 * otherwise black on white. Colours are CMYK: rich black plaques, gold edges and labels, white = no ink.
 */
function dtp_back_ops(string $url, string $code, string $layout = 'A', bool $light = true): string
{
    $P = DtPrintPdf::PX;
    $g = dtp_back_geometry($layout);
    $words = dtp_back_words($code);
    $gold = '0.12 0.28 0.85 0.02';
    $plaqueFill = $light ? '0.6 0.5 0.4 1' : '0 0 0 0';
    $ink = $light ? '0 0 0 0' : '0 0 0 1';
    $labelInk = $light ? $gold : '0.15 0.35 0.9 0.35';
    if (!empty($g['dark'])) {
        $ink = '0 0 0 1'; // black code in the rear's own white box
    }
    $out = '';
    foreach ($g['plaques'] as [$x, $y, $w, $h]) {
        $out .= 'q ' . $plaqueFill . ' k ' . $gold . ' K ' . sprintf('%.2F', 5 * $P) . " w\n"
            . DtPrintPdf::roundRect($x * $P, $y * $P, $w * $P, $h * $P, 18 * $P) . "B Q\n";
    }
    if ($g['qr'] !== null) {
        [$qx, $qy, $qs] = $g['qr'];
        $out .= 'q ' . $ink . " k\n" . DtPrintPdf::qrPath(dtqr_matrix($url, 'M'), $qx * $P, $qy * $P, $qs * $P) . "Q\n";
    }
    foreach ($g['texts'] as [$slot, $cx, $y, $px, $font, $max]) {
        $s = $words[$slot] ?? '';
        if ($s === '') {
            continue;
        }
        $f = $font === 'mono' ? 'F2' : 'F1';
        $size = min($px * $P, $max * $P / DtPrintPdf::width($s, 1, $f));
        $out .= 'q ' . ($font === 'mono' ? $ink : $labelInk) . " k\n" . DtPrintPdf::text($s, $cx * $P, $y * $P, $size, $f, 'C') . "Q\n";
    }
    return $out;
}

/**
 * The same rear as an SVG for the preview in Ops: the rear artwork with the plaques drawn on top, in artwork pixels.
 * $rearHref is the URL of the rear picture, or '' for a plain dark card.
 */
function dtp_back_svg(string $url, string $code, string $layout, bool $light, string $rearHref, bool $guides = false): string
{
    $g = dtp_back_geometry($layout);
    $words = dtp_back_words($code);
    $plaque = $light ? '#111' : '#fff';
    $ink = $light ? '#fff' : '#000';
    $label = $light ? '#e1b52f' : '#8a6a10';
    $esc = function (string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    };
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . DTP_ART_W . ' ' . DTP_ART_H . '" role="img" aria-label="Card rear preview">';
    $svg .= $rearHref !== ''
        ? '<image href="' . $esc($rearHref) . '" x="0" y="0" width="' . DTP_ART_W . '" height="' . DTP_ART_H . '" preserveAspectRatio="none"/>'
        : '<rect width="' . DTP_ART_W . '" height="' . DTP_ART_H . '" fill="#14213d"/>';
    if (!empty($g['dark'])) {
        $ink = '#000';
        if ($rearHref === '' && !empty($g['box'])) {
            // no rear uploaded: draw the box the rear artwork has, so the preview makes sense
            [$x1, $y1, $x2, $y2, $fr] = $g['box'];
            $svg .= sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="28" fill="#da121a"/>', $x1, $y1, $x2 - $x1, $y2 - $y1)
                . sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="20" fill="#ffcd00"/>', $x1 + 11, $y1 + 11, $x2 - $x1 - 22, $y2 - $y1 - 22)
                . sprintf('<rect x="%d" y="%d" width="%d" height="%d" rx="16" fill="#fff"/>', $x1 + $fr, $y1 + $fr, $x2 - $x1 - 2 * $fr, $y2 - $y1 - 2 * $fr);
        }
    }
    foreach ($g['plaques'] as [$x, $y, $w, $h]) {
        $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="18" fill="%s" stroke="#e1b52f" stroke-width="5"/>', $x, $y, $w, $h, $plaque);
    }
    if ($g['qr'] !== null) {
        [$qx, $qy, $qs] = $g['qr'];
        $m = dtqr_matrix($url, 'M');
        $n = count($m);
        $d = '';
        foreach ($m as $r => $row) {
            foreach ($row as $c => $on) {
                if ($on) {
                    $d .= 'M' . $c . ' ' . $r . 'h1v1h-1z';
                }
            }
        }
        $svg .= sprintf('<path transform="translate(%.2f %.2f) scale(%.4f)" fill="%s" shape-rendering="crispEdges" d="%s"/>', $qx, $qy, $qs / $n, $ink, $d);
    }
    foreach ($g['texts'] as [$slot, $cx, $y, $px, $font, $max]) {
        $s = $words[$slot] ?? '';
        if ($s === '') {
            continue;
        }
        $f = $font === 'mono' ? 'F2' : 'F1';
        $size = min($px, $max / DtPrintPdf::width($s, 1, $f));
        $family = $font === 'mono' ? "'Courier New',Courier,monospace" : 'Helvetica,Arial,sans-serif';
        $svg .= sprintf(
            '<text x="%.1f" y="%.1f" font-family="%s" font-weight="700" font-size="%.1f" text-anchor="middle" fill="%s">%s</text>',
            $cx, $y, $family, $size, $font === 'mono' ? $ink : $label, $esc($s)
        );
    }
    if ($guides) {
        // the cut line (3 mm in) and the safe line (6 mm in)
        $cut = DtPrintPdf::BLEED / DtPrintPdf::PX;
        foreach ([[$cut, '#ff2d55', '10 7'], [$cut * 2, '#7cd4ff', '4 7']] as [$in, $col, $dash]) {
            $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="none" stroke="%s" stroke-width="2.5" stroke-dasharray="%s"/>',
                $in, $in, DTP_ART_W - 2 * $in, DTP_ART_H - 2 * $in, $col, $dash);
        }
    }
    return $svg . '</svg>';
}
