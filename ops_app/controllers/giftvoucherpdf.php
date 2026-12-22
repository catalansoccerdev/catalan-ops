<?php
declare(strict_types=1);

/*
 * Gift voucher PDF and email (12 Nov 2026). On a voucher's page in Ops: "Download PDF" makes the red and yellow
 * voucher with that voucher's code, and "Email to customer" sends it as an attachment and fills in Given to / Given on.
 * The PDF is drawn here directly: the CATALAN wordmark and the headline (Montserrat Black) are stored as vector shapes,
 * other text uses the standard Helvetica fonts, and the QR code opens WhatsApp to book (the parent adds their code).
 */

const GVP_HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
const GVP_HELVB = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
// CATALAN wordmark (1454 x 338 units, traced from the logo file)
const GVP_LOGO = '92 337 m 40 328 6 294 1 245 c -3 209 12 175 39 154 c 76 126 135 123 174 147 c 182 152 201 169 200 171 c 200 171 191 179 181 188 c 171 197 162 205 160 206 c 158 208 158 208 151 201 c 118 168 68 189 68 235 c 68 280 118 301 151 268 c 158 261 158 261 160 263 c 162 264 171 272 181 281 c 191 290 200 298 200 298 c 201 300 182 317 174 322 c 153 335 118 341 92 337 c h 282 330 m 281 327 263 286 242 238 c 221 190 202 147 200 143 c 197 135 l 231 135 l 265 136 l 272 153 l 279 170 l 316 170 l 354 170 l 361 152 l 368 135 l 402 135 l 437 135 l 434 141 l 433 145 413 189 391 241 c 350 334 l 317 334 l 284 334 l 282 330 l h 326 242 m 336 218 l 316 218 l 297 218 l 301 228 l 313 260 316 267 317 267 c 317 266 321 255 326 242 c h 424 308 m 424 282 l 453 282 l 482 282 l 482 209 l 482 135 l 516 135 l 549 135 l 549 209 l 549 282 l 578 282 l 607 282 l 607 308 l 607 334 l 516 334 l 424 334 l 424 308 l h 680 330 m 679 327 661 286 640 238 c 619 190 600 147 598 143 c 595 135 l 629 135 l 663 136 l 670 153 l 677 170 l 714 170 l 752 170 l 759 152 l 766 135 l 800 135 l 835 135 l 832 141 l 831 145 811 189 789 241 c 748 334 l 715 334 l 682 334 l 680 330 l h 724 242 m 734 218 l 714 218 l 695 218 l 699 228 l 711 260 714 267 715 267 c 715 266 719 255 724 242 c h 847 235 m 847 135 l 926 135 l 1004 135 l 1004 161 l 1004 187 l 959 187 l 914 187 l 914 261 l 914 334 l 881 334 l 847 334 l 847 235 l h 1090 330 m 1089 327 1071 286 1050 238 c 1029 190 1010 147 1008 143 c 1005 135 l 1039 135 l 1073 136 l 1080 153 l 1087 170 l 1124 170 l 1162 170 l 1169 152 l 1176 135 l 1210 135 l 1245 135 l 1242 141 l 1241 145 1221 189 1199 241 c 1158 334 l 1125 334 l 1092 334 l 1090 330 l h 1134 242 m 1144 218 l 1124 218 l 1105 218 l 1109 228 l 1121 260 1124 267 1125 267 c 1125 266 1129 255 1134 242 c h 1257 235 m 1257 135 l 1290 135 l 1322 135 l 1322 180 l 1322 204 1322 224 1323 224 c 1323 224 1340 204 1361 180 c 1398 135 l 1426 135 l 1453 135 l 1453 235 l 1453 334 l 1421 334 l 1388 334 l 1388 289 l 1388 244 l 1350 289 l 1313 334 l 1285 334 l 1257 334 l 1257 235 l h 1228 102 m 1201 101 1022 95 584 82 c 487 78 387 75 362 75 c 337 74 292 72 262 72 c 232 71 205 70 202 69 c 196 69 l 208 35 l 219 1 l 223 1 l 228 1 637 30 920 51 c 1015 57 1135 66 1186 70 c 1236 73 1278 76 1279 76 c 1279 77 1279 81 1277 90 c 1274 103 l 1263 103 l 1256 103 1241 102 1228 102 c h';
// Montserrat Black outlines for the headline: [advance width, path] in 1000 units per em
const GVP_GLYPHS = [
    'O' => [848, '425 -16 m 368 -16 315 -7 266 11 c 218 29 176 54 141 88 c 106 120 78 159 58 204 c 39 249 29 297 29 350 c 29 403 39 452 58 496 c 78 541 106 580 141 612 c 176 646 218 671 266 689 c 315 707 367 716 424 716 c 481 716 534 707 582 689 c 630 671 672 646 707 612 c 742 580 770 541 790 496 c 809 452 819 403 819 350 c 819 297 809 249 790 204 c 770 159 742 120 707 88 c 672 54 630 29 582 11 c 534 -7 482 -16 425 -16 c h 424 175 m 446 175 466 179 486 187 c 504 195 521 206 536 222 c 550 236 561 255 569 276 c 577 298 581 323 581 350 c 581 377 577 402 569 424 c 561 445 550 464 536 478 c 521 494 504 505 486 513 c 466 521 446 525 424 525 c 402 525 382 521 362 513 c 344 505 327 494 312 478 c 298 464 287 445 279 424 c 271 402 267 377 267 350 c 267 323 271 298 279 276 c 287 255 298 236 312 222 c 327 206 344 195 362 187 c 382 179 402 175 424 175 c h'],
    'N' => [804, '57 0 m 57 700 l 251 700 l 517 382 l 517 700 l 747 700 l 747 0 l 553 0 l 287 318 l 287 0 l h'],
    'E' => [673, '289 178 m 639 178 l 639 0 l 57 0 l 57 700 l 626 700 l 626 522 l 289 522 l 289 440 l 585 440 l 585 270 l 289 270 l h'],
    'F' => [644, '293 0 m 57 0 l 57 700 l 626 700 l 626 522 l 293 522 l 293 402 l 585 402 l 585 224 l 293 224 l h'],
    'R' => [745, '57 0 m 57 700 l 394 700 l 459 700 516 689 564 668 c 611 647 648 616 674 576 c 700 537 713 490 713 436 c 713 382 700 336 674 297 c 651 262 620 235 581 215 c 728 0 l 476 0 l 357 176 l 293 176 l 293 0 l h 293 354 m 379 354 l 412 354 436 361 452 376 c 467 391 475 411 475 436 c 475 461 467 481 452 496 c 436 511 412 518 379 518 c 293 518 l h'],
    'C' => [744, '419 -16 m 363 -16 311 -7 264 10 c 216 28 174 53 140 86 c 104 119 77 157 58 202 c 39 247 29 296 29 350 c 29 404 39 453 58 498 c 77 543 104 581 140 614 c 174 647 216 672 264 690 c 311 707 363 716 419 716 c 488 716 548 704 602 680 c 654 656 698 621 733 576 c 584 443 l 563 469 540 489 516 504 c 490 518 462 525 431 525 c 406 525 384 521 364 513 c 344 505 327 493 312 478 c 298 463 287 444 279 422 c 271 401 267 377 267 350 c 267 323 271 299 279 278 c 287 256 298 237 312 222 c 327 207 344 195 364 187 c 384 179 406 175 431 175 c 462 175 490 182 516 196 c 540 211 563 231 584 257 c 733 124 l 698 79 654 45 602 20 c 548 -4 488 -16 419 -16 c h'],
    'A' => [806, '-19 0 m 287 700 l 519 700 l 825 0 l 581 0 l 534 122 l 268 122 l 221 0 l h 469 292 m 401 468 l 333 292 l h'],
    'M' => [954, '57 0 m 57 700 l 251 700 l 479 327 l 701 700 l 895 700 l 897 0 l 682 0 l 680 319 l 528 63 l 424 63 l 272 308 l 272 0 l h'],
    'P' => [743, '57 0 m 57 700 l 394 700 l 459 700 516 689 564 668 c 611 647 648 616 674 576 c 700 537 713 490 713 436 c 713 382 700 335 674 296 c 648 257 611 226 564 204 c 516 183 459 172 394 172 c 293 172 l 293 0 l h 293 354 m 379 354 l 412 354 436 361 452 376 c 467 391 475 411 475 436 c 475 461 467 481 452 496 c 436 511 412 518 379 518 c 293 518 l h'],
    'D' => [826, '57 0 m 57 700 l 402 700 l 480 700 549 686 608 658 c 667 629 714 589 747 537 c 780 485 797 423 797 351 c 797 278 780 216 747 164 c 714 111 667 71 608 42 c 549 14 480 0 402 0 c h 293 184 m 392 184 l 425 184 454 190 480 203 c 504 216 524 234 538 260 c 552 284 559 315 559 351 c 559 386 552 416 538 441 c 524 466 504 484 480 497 c 454 510 425 516 392 516 c 293 516 l h'],
    'Y' => [710, '237 0 m 237 257 l -27 700 l 222 700 l 365 458 l 509 700 l 737 700 l 473 254 l 473 0 l h'],
    ' ' => [300, ''],
];
// WhatsApp booking QR code, one hex string per row (53 x 53 modules)
const GVP_QR = '1fc395116a9c7f,104744f8175641,1756a290f8d25d,17587828cfe55d,175f05df610c5d,105ce4d1a9c441,1fd5555555557f,001fcd119a1c00,17c1523f8beb7c,0d8473dbe0bca1,04d949a88f6250,1d1f0098d23e8a,0b6d510ee90d33,0c8eb5db589631,18d30c8aad59f6,0cbee7b21e3803,0a5ac51c41693e,17bb2daf630cab,096e3c58a7c17a,082c31faceb7c0,0e624f7ce9031f,1b8b91a24a9621,185febd5856b62,1ba7d2237abf88,01f87d9f052ffc,1d1392f1580719,0d50c1f58dfb52,01114071c0151b,0bf0943fefeffe,08104ff5f38573,0e6aa10f04401c,00a0df8472f6f9,1fc1bd0e2180e7,1d2428f34b94f1,076e844787ea92,1438a500183bd8,09ce391965086c,161a1d6e688cb1,12d43d93ad5024,15b50a147ab7e0,10dde2810585ae,11bf483c5a2cfb,1bd742d1876096,0c02c600729658,0279009f4101f4,00113df1cb0719,1fc0a65527db52,1058c5d178bb18,1751c05f8fa3fc,1756eeb1e29d03,175e28d52ff2bb,104c110e78441a,1fd968d64d85fc';

/** Width of a string in points, in Helvetica or Helvetica-Bold. */
function gvp_w(string $s, bool $bold, float $size, float $tc = 0.0): float
{
    $t = $bold ? GVP_HELVB : GVP_HELV;
    $w = 0;
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
        $c = ord($s[$i]);
        $w += ($c >= 32 && $c <= 126) ? $t[$c - 32] : 556;
    }
    return $w * $size / 1000 + ($n > 1 ? $tc * ($n - 1) : 0);
}

/** Plain text for a PDF string: ASCII only, brackets and backslashes escaped. */
function gvp_esc(string $s): string
{
    $s = strtr($s, ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '£' => 'GBP ']);
    $s = (string) preg_replace('/[^\x20-\x7E]/', '', $s);
    return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
}

function gvp_rgb(array $c, bool $fill = true): string
{
    return sprintf('%.3F %.3F %.3F %s', $c[0], $c[1], $c[2], $fill ? 'rg' : 'RG');
}

/** One line of text. $align: L, C (x is the centre) or R (x is the right edge). */
function gvp_text(float $x, float $y, string $s, float $size, bool $bold, array $color, string $align = 'L', float $tc = 0.0): string
{
    $w = gvp_w($s, $bold, $size, $tc);
    if ($align === 'C') {
        $x -= $w / 2;
    } elseif ($align === 'R') {
        $x -= $w;
    }
    return sprintf("BT /%s %.2F Tf %.2F Tc %s %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $tc, gvp_rgb($color), $x, $y, gvp_esc($s));
}

/** Word-wrap text to a width. */
function gvp_wrap(string $s, bool $bold, float $size, float $width): array
{
    $lines = [];
    $line = '';
    foreach (preg_split('/\s+/', trim($s)) as $word) {
        $try = $line === '' ? $word : $line . ' ' . $word;
        if ($line !== '' && gvp_w($try, $bold, $size) > $width) {
            $lines[] = $line;
            $line = $word;
        } else {
            $line = $try;
        }
    }
    if ($line !== '') {
        $lines[] = $line;
    }
    return $lines;
}

/** Path for a rounded rectangle, or a circle when w = h = 2r. */
function gvp_round_rect(float $x, float $y, float $w, float $h, float $r): string
{
    $k = 0.5523 * $r;
    return sprintf(
        "%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c h\n",
        $x + $r, $y,
        $x + $w - $r, $y, $x + $w - $r + $k, $y, $x + $w, $y + $r - $k, $x + $w, $y + $r,
        $x + $w, $y + $h - $r, $x + $w, $y + $h - $r + $k, $x + $w - $r + $k, $y + $h, $x + $w - $r, $y + $h,
        $x + $r, $y + $h, $x + $r - $k, $y + $h, $x, $y + $h - $r + $k, $x, $y + $h - $r,
        $x, $y + $r, $x, $y + $r - $k, $x + $r - $k, $y, $x + $r, $y
    );
}

/** Headline text in Montserrat Black outlines; returns [ops, width]. */
function gvp_headline(string $s, float $x, float $y, float $size, array $color): array
{
    $ops = 'q ' . gvp_rgb($color) . "\n";
    $adv = 0.0;
    foreach (str_split($s) as $ch) {
        $g = GVP_GLYPHS[$ch] ?? GVP_GLYPHS[' '];
        if ($g[1] !== '') {
            $ops .= sprintf("q %.4F 0 0 %.4F %.2F %.2F cm %s f Q\n", $size / 1000, $size / 1000, $x + $adv, $y, $g[1]);
        }
        $adv += $g[0] * $size / 1000;
    }
    return [$ops . "Q\n", $adv];
}

/** The voucher as a one-page A5 landscape PDF. $of is how many vouchers are in its batch. */
function gift_voucher_pdf(array $v, int $of = 0): string
{
    $W = 595.28;
    $H = 419.53;
    $stub = 418.0;
    $m = 34.0;
    $red = [0.784, 0.078, 0.122];
    $flagRed = [0.855, 0.071, 0.102];
    $yellow = [0.988, 0.867, 0.035];
    $white = [1, 1, 1];
    $white90 = [0.978, 0.908, 0.912];
    $white80 = [0.957, 0.816, 0.824];
    $ink = [0.137, 0.122, 0.125];
    $muted = [0.42, 0.392, 0.4];
    $rule = [0.851, 0.824, 0.827];
    $expires = $v['expires_on'] ? strtotime((string) $v['expires_on']) : null;

    $c = gvp_rgb($red) . sprintf(" 0 0 %.2F %.2F re f\n", $stub, $H);
    // Senyera stripes across the top of the stub
    for ($k = 0; $k < 9; $k++) {
        $c .= gvp_rgb($k % 2 === 0 ? $yellow : $flagRed) . sprintf(" %.2F %.2F %.2F %.2F re f\n", $stub, $H - 45 + $k * 5, $W - $stub, 5.2);
    }
    // ticket notches and tear line
    $c .= gvp_rgb($white) . ' ' . gvp_round_rect($stub - 10, -10, 20, 20, 10) . 'f ' . gvp_round_rect($stub - 10, $H - 10, 20, 20, 10) . "f\n";
    $c .= 'q ' . gvp_rgb($rule, false) . sprintf(" 1 w [3 4] 0 d %.2F 16 m %.2F %.2F l S Q\n", $stub + 4, $stub + 4, $H - 16);

    // logo, document type
    $ls = 150 / 1454;
    $c .= sprintf("q %.5F 0 0 %.5F %.2F %.2F cm %s %s f Q\n", $ls, $ls, $m, $H - $m - 338 * $ls, gvp_rgb($white), GVP_LOGO);
    $c .= gvp_text($stub - $m, $H - $m - 12, 'GIFT VOUCHER', 8.5, true, $yellow, 'R', 1.6);
    $c .= gvp_text($stub - $m, $H - $m - 25, 'Holiday Camps', 8.5, false, $white80, 'R', 0.3);

    // headline and the yellow swoosh under it
    [$ops] = gvp_headline('ONE FREE', $m - 2, 258, 46, $white);
    $c .= $ops;
    [$ops, $headW] = gvp_headline('CAMP DAY', $m - 2, 212, 46, $white);
    $c .= $ops;
    $x0 = $m + 4;
    $x1 = $m + $headW - 6;
    $c .= gvp_rgb($yellow) . sprintf(" %.2F 186 m %.2F 201 l %.2F 210 l %.2F 201 l h f\n", $x0 + 7, $x0, $x1, $x1 + 2);

    // what it is, and how to book
    $y = 158.0;
    foreach (gvp_wrap('A full day of football, fun and friendships for one child aged 4+ at a Catalan Soccer holiday camp, at Goals Leeds in Kirkstall.', false, 10, $stub - 2 * $m - 10) as $line) {
        $c .= gvp_text($m, $y, $line, 10, false, $white90);
        $y -= 14.5;
    }
    $y -= 8;
    $x = $m;
    foreach ([['To book, ', false, $white90], ['WhatsApp 07378 342588', true, $white], [' or email', false, $white90]] as [$t, $b, $col]) {
        $c .= gvp_text($x, $y, $t, 9.5, $b, $col);
        $x += gvp_w($t, $b, 9.5);
    }
    $y -= 14;
    $x = $m;
    foreach ([['inbox@catalansoccer.com', true, $white], [' and quote your voucher code.', false, $white90]] as [$t, $b, $col]) {
        $c .= gvp_text($x, $y, $t, 9.5, $b, $col);
        $x += gvp_w($t, $b, 9.5);
    }

    // small print
    $small = 'One child, one camp day. Each code can only be used once. Book in advance, subject to availability. '
        . 'Covers a standard camp day; Early Kick-Off and Extra-Time Club are not included. No cash alternative.'
        . ($expires ? ' Valid until ' . date('j F Y', $expires) . '.' : '');
    $y = 50.0;
    foreach (gvp_wrap($small, false, 6.6, $stub - 2 * $m) as $line) {
        $c .= gvp_text($m, $y, $line, 6.6, false, $white80);
        $y -= 9;
    }
    $c .= gvp_text($m, $y - 3, 'Catalan Soccer LLP, Redcote Lane, Kirkstall, Leeds LS4 2AW. Ofsted registered, URN 2679623.', 6.6, false, $white80);

    // the stub: code, number, expiry, QR, office use
    $sx = $stub + 22;
    $sw = $W - $sx - 20;
    $cx = $sx + $sw / 2;
    $c .= gvp_text($cx, $H - 64, 'VOUCHER CODE', 7, true, $muted, 'C', 1.4);
    $boxY = $H - 110;
    $c .= 'q ' . gvp_rgb($white) . ' ' . gvp_rgb($flagRed, false) . ' 1.6 w ' . gvp_round_rect($sx, $boxY, $sw, 36, 6) . "B Q\n";
    $code = (string) $v['code'];
    $fs = 15.5;
    while ($fs > 8 && gvp_w($code, true, $fs, 0.8) > $sw - 14) {
        $fs -= 0.5;
    }
    $c .= gvp_text($cx, $boxY + 18 - $fs * 0.36, $code, $fs, true, $ink, 'C', 0.8);
    if ($v['number'] !== null && $v['number'] !== '') {
        $c .= gvp_text($cx, $boxY - 16, 'No. ' . sprintf('%03d', (int) $v['number']) . ($of > 0 ? ' of ' . sprintf('%03d', $of) : ''), 8, true, $ink, 'C');
    }
    if ($expires) {
        $c .= gvp_text($cx, $boxY - 28, 'Valid until ' . date('j M Y', $expires), 7.5, false, $muted, 'C');
    }
    $qs = 78.0;
    $qy = $boxY - 44 - $qs;
    $rows = explode(',', GVP_QR);
    $n = count($rows);
    $mod = $qs / $n;
    $c .= gvp_rgb([0, 0, 0]) . "\n";
    foreach ($rows as $r => $hex) {
        $bits = '';
        foreach (str_split($hex) as $h) {
            $bits .= sprintf('%04b', hexdec($h));
        }
        $bits = substr($bits, -$n);
        $col = 0;
        while ($col < $n) {
            if ($bits[$col] === '1') {
                $start = $col;
                while ($col < $n && $bits[$col] === '1') {
                    $col++;
                }
                $c .= sprintf("%.3F %.3F %.3F %.3F re ", $cx - $qs / 2 + $start * $mod, $qy + $qs - ($r + 1) * $mod, ($col - $start) * $mod + 0.02, $mod + 0.02);
            } else {
                $col++;
            }
        }
    }
    $c .= "f\n";
    $c .= gvp_text($cx, $qy - 9, 'Scan to book on WhatsApp', 7, true, $ink, 'C');
    $oy = $qy - 34;
    $c .= 'q ' . gvp_rgb($rule, false) . sprintf(" 0.8 w %.2F %.2F m %.2F %.2F l S Q\n", $sx, $oy + 10, $sx + $sw, $oy + 10);
    $c .= gvp_text($sx, $oy - 4, 'OFFICE USE ONLY', 6.5, true, $muted, 'L', 1.2);
    $ly = $oy - 24;
    foreach (['Redeemed on', 'Child', 'Camp date', 'Staff'] as $label) {
        $c .= gvp_text($sx, $ly, $label, 7, false, $muted);
        $c .= 'q ' . gvp_rgb($rule, false) . sprintf(" 0.8 w %.2F %.2F m %.2F %.2F l S Q\n", $sx + gvp_w($label, false, 7) + 5, $ly - 1.5, $sx + $sw, $ly - 1.5);
        $ly -= 22;
    }

    // assemble the file
    $stream = function_exists('gzcompress') ? gzcompress($c, 9) : $c;
    $filter = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
    $objs = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>', $W, $H),
        '<< /Length ' . strlen($stream) . $filter . " >>\nstream\n" . $stream . "\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        '<< /Title (Catalan Soccer gift voucher ' . gvp_esc($code) . ') /Author (Catalan Soccer) /Producer (Catalan Ops) >>',
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objs as $i => $o) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }
    $pdf .= 'trailer' . "\n<< /Size " . (count($objs) + 1) . ' /Root 1 0 R /Info ' . count($objs) . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    return $pdf;
}

function gvp_batch_size(array $v): int
{
    return (int) Db::value('SELECT COUNT(*) FROM gift_vouchers WHERE batch = ?', [$v['batch']]);
}

function gvp_filename(array $v): string
{
    return 'Catalan-gift-voucher-' . preg_replace('/[^A-Z0-9-]/', '', strtoupper((string) $v['code'])) . '.pdf';
}

/** GET /camps/vouchers/{id}/pdf — the voucher as a PDF (?dl=1 downloads it rather than opening it). */
function gift_voucher_pdf_download(int $id): void
{
    Auth::require();
    gv_table();
    $v = gv_or_404($id);
    $pdf = gift_voucher_pdf($v, gvp_batch_size($v));
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (input('dl') === '1' ? 'attachment' : 'inline') . '; filename="' . gvp_filename($v) . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/** Send the voucher to a customer: a short message with the PDF attached. */
function gvp_send(string $to, string $name, array $v, string $pdf, string $message): bool
{
    // Same sender as Ops' other customer emails (contactmail.php): From the bookings address, replies to the inbox
    $from = function_exists('bk_get') ? (string) (bk_get('booking_from', 'bookings@catalansoccer.com') ?: 'bookings@catalansoccer.com') : 'bookings@catalansoccer.com';
    $reply = 'inbox@catalansoccer.com';
    $file = gvp_filename($v);
    $boundary = 'gv_' . bin2hex(random_bytes(8));
    $expires = $v['expires_on'] ? date('j F Y', strtotime((string) $v['expires_on'])) : '';
    $body = ($name !== '' ? 'Hi ' . $name . ',' : 'Hi,') . "\r\n\r\n"
        . ($message !== '' ? str_replace(["\r\n", "\n"], "\r\n", $message) . "\r\n\r\n" : '')
        . "Here's your Catalan Soccer gift voucher for one free day at a Catalan Soccer holiday camp. It's attached as a PDF.\r\n\r\n"
        . 'Your voucher code: ' . $v['code'] . "\r\n"
        . ($expires !== '' ? 'Valid until: ' . $expires . "\r\n" : '')
        . "\r\nTo book, WhatsApp us on 07378 342588 or reply to this email, and quote your voucher code.\r\n\r\n"
        . "See you at camp!\r\n\r\n--\r\nCatalan Soccer\r\nRedcote Lane, Kirkstall, Leeds LS4 2AW\r\n07378 342588 · inbox@catalansoccer.com\r\n";
    $headers = 'From: Catalan Soccer <' . $from . ">\r\n"
        . 'Reply-To: Catalan Soccer <' . $reply . ">\r\n"
        . "MIME-Version: 1.0\r\n"
        . 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
    $msg = '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body))
        . '--' . $boundary . "\r\nContent-Type: application/pdf; name=\"" . $file . "\"\r\nContent-Transfer-Encoding: base64\r\n"
        . 'Content-Disposition: attachment; filename="' . $file . "\"\r\n\r\n"
        . chunk_split(base64_encode($pdf)) . '--' . $boundary . "--\r\n";
    $subject = 'Your Catalan Soccer gift voucher: one free camp day';
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers, '-f' . $from);
    if (!$ok) {
        error_log("gift voucher email: mail to $to failed");
    }
    return $ok;
}

/** POST /camps/vouchers/{id}/email — email the voucher to a customer, and note who has it. */
function gift_voucher_email(int $id): void
{
    Auth::require();
    gv_table();
    $v = gv_or_404($id);
    $back = '/camps/vouchers/' . $id;
    $state = gv_state($v);
    if ($state !== 'unused') {
        flash('Only a voucher that hasn’t been used can be sent. This one is ' . strtolower(GV_STATES[$state]) . '.', 'bad');
        redirect($back);
    }
    $to = trim((string) input('email', ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        flash('Enter the customer’s email address.', 'bad');
        redirect($back);
    }
    $name = mb_substr(trim((string) input('name', '')), 0, 80);
    $message = mb_substr(trim((string) input('message', '')), 0, 1000);
    if (!gvp_send($to, $name, $v, gift_voucher_pdf($v, gvp_batch_size($v)), $message)) {
        flash('The email couldn’t be sent. Try again, or download the PDF and send it yourself.', 'bad');
        redirect($back);
    }
    $who = (string) (Auth::user()['name'] ?? '');
    Db::run(
        "UPDATE gift_vouchers SET given_to = COALESCE(NULLIF(given_to, ''), ?), given_on = COALESCE(given_on, CURDATE()),
            notes = LEFT(CONCAT_WS('; ', NULLIF(notes, ''), ?), 500) WHERE id = ?",
        [mb_substr(($name !== '' ? $name . ' ' : '') . '(' . $to . ')', 0, 160), 'Emailed to ' . $to . ' on ' . date('j M Y') . ($who !== '' ? ' by ' . $who : ''), $id]
    );
    audit('gift_voucher_emailed', null, null, ['voucher' => $v['code'], 'to' => $to]);
    flash('Voucher ' . $v['code'] . ' emailed to ' . $to . '.');
    redirect($back);
}
