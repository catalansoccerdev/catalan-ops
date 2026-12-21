<?php
declare(strict_types=1);

/*
 * Print artwork files for Dream Team cards (14 Nov 2026): the card rear and any finished fronts a designer supplies.
 * Accepts the single-picture PDFs Photoshop makes (like the printer files Matt already uses), or a JPEG, PNG or WebP.
 * The picture inside a Photoshop PDF is kept exactly as it is (CMYK JPEG and its colour profile), so the printed
 * colours match what the designer made. Stored in storage/dtprint as <name>.jpg plus <name>.json (and <name>.icc).
 */

const DTP_ART_W = 815;  // 69 mm at 300 dpi
const DTP_ART_H = 1110; // 94 mm at 300 dpi

function dtp_dir(): string
{
    $d = APP_ROOT . '/storage/dtprint';
    if (!is_dir($d)) {
        @mkdir($d, 0750, true);
    }
    return $d;
}

/** Pull the main JPEG (and its colour profile) out of a Photoshop-style PDF. */
function dtp_art_from_pdf(string $pdf): array
{
    $objects = [];
    if (preg_match_all('/(\d+)\s+0\s+obj\b/', $pdf, $m, PREG_OFFSET_CAPTURE)) {
        foreach ($m[1] as $i => $hit) {
            $objects[(int) $hit[0]] = $m[0][$i][1] + strlen($m[0][$i][0]);
        }
    }
    $streamOf = function (int $id) use ($pdf, $objects): ?array {
        if (!isset($objects[$id])) {
            return null;
        }
        $start = $objects[$id];
        $end = strpos($pdf, 'endobj', $start);
        $s = strpos($pdf, 'stream', $start);
        if ($s === false || ($end !== false && $s > $end)) {
            return ['dict' => substr($pdf, $start, ($end === false ? strlen($pdf) : $end) - $start), 'data' => null];
        }
        $dict = substr($pdf, $start, $s - $start);
        $dataStart = $s + 6;
        if (substr($pdf, $dataStart, 2) === "\r\n") {
            $dataStart += 2;
        } elseif ($pdf[$dataStart] === "\n" || $pdf[$dataStart] === "\r") {
            $dataStart += 1;
        }
        $len = null;
        if (preg_match('/\/Length\s+(\d+)\s+0\s+R/', $dict, $lm) && isset($objects[(int) $lm[1]])) {
            if (preg_match('/^\s*(\d+)/', substr($pdf, $objects[(int) $lm[1]], 40), $ln)) {
                $len = (int) $ln[1];
            }
        } elseif (preg_match('/\/Length\s+(\d+)/', $dict, $lm)) {
            $len = (int) $lm[1];
        }
        if ($len === null) {
            $e = strpos($pdf, 'endstream', $dataStart);
            $len = $e === false ? 0 : $e - $dataStart;
            $len = rtrim(substr($pdf, $dataStart, $len), "\r\n") === '' ? 0 : strlen(rtrim(substr($pdf, $dataStart, $len), "\r\n"));
        }
        return ['dict' => $dict, 'data' => substr($pdf, $dataStart, $len)];
    };
    $best = null;
    foreach (array_keys($objects) as $id) {
        $o = $streamOf($id);
        if (!$o || $o['data'] === null || !preg_match('/\/Subtype\s*\/Image/', $o['dict']) || !preg_match('/\/DCTDecode/', $o['dict'])) {
            continue;
        }
        preg_match('/\/Width\s+(\d+)/', $o['dict'], $wm);
        preg_match('/\/Height\s+(\d+)/', $o['dict'], $hm);
        $w = (int) ($wm[1] ?? 0);
        $h = (int) ($hm[1] ?? 0);
        if ($best === null || $w * $h > $best['w'] * $best['h']) {
            $best = ['id' => $id, 'w' => $w, 'h' => $h, 'dict' => $o['dict'], 'jpeg' => $o['data']];
        }
    }
    if ($best === null) {
        throw new RuntimeException('That PDF has no picture in it that Ops can use. Export it from Photoshop as a flattened image (like the printer files).');
    }
    $cs = 'DeviceRGB';
    if (preg_match('/\/ColorSpace\s*\/(DeviceCMYK|DeviceRGB|DeviceGray)/', $best['dict'], $cm)) {
        $cs = $cm[1];
    } else {
        $info = @getimagesizefromstring($best['jpeg']);
        $cs = ($info['channels'] ?? 3) === 4 ? 'DeviceCMYK' : (($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB');
    }
    // The colour profile: an ICCBased colour space on the picture, or the page's default for its colours
    $icc = null;
    $iccRef = null;
    if (preg_match('/\/ColorSpace\s*\[\s*\/ICCBased\s+(\d+)\s+0\s+R/', $best['dict'], $im)) {
        $iccRef = (int) $im[1];
    } elseif (preg_match('/\/ColorSpace\s+(\d+)\s+0\s+R/', $best['dict'], $im) || preg_match('/\/Default' . ($cs === 'DeviceCMYK' ? 'CMYK' : 'RGB') . '\s+(\d+)\s+0\s+R/', $pdf, $im)) {
        $arr = $streamOf((int) $im[1]);
        if ($arr && preg_match('/\/ICCBased\s+(\d+)\s+0\s+R/', $arr['dict'], $am)) {
            $iccRef = (int) $am[1];
        }
    }
    if ($iccRef !== null) {
        $p = $streamOf($iccRef);
        if ($p && $p['data'] !== null && $p['data'] !== '') {
            preg_match('/\/N\s+(\d)/', $p['dict'], $nm);
            preg_match('/\/Filter\s*\/(\w+)/', $p['dict'], $fm);
            $icc = ['data' => $p['data'], 'filter' => isset($fm[1]) ? '/' . $fm[1] : '', 'n' => (int) ($nm[1] ?? ($cs === 'DeviceCMYK' ? 4 : 3))];
            if ($icc['n'] !== ($cs === 'DeviceCMYK' ? 4 : ($cs === 'DeviceGray' ? 1 : 3))) {
                $icc = null; // profile doesn't match the picture's colours
            }
        }
    }
    return ['jpeg' => $best['jpeg'], 'w' => $best['w'], 'h' => $best['h'], 'cs' => $cs, 'icc' => $icc];
}

/** Read an uploaded file (PDF, JPEG, PNG or WebP) into print artwork, checking it's the printer's size. */
function dtp_art_from_file(string $path): array
{
    $bytes = (string) @file_get_contents($path);
    if ($bytes === '') {
        throw new RuntimeException('The file was empty. Please try again.');
    }
    if (strncmp($bytes, '%PDF', 4) === 0) {
        $art = dtp_art_from_pdf($bytes);
    } else {
        $info = @getimagesizefromstring($bytes);
        if (!$info) {
            throw new RuntimeException('Upload a PDF, JPEG, PNG or WebP file.');
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $ch = (int) ($info['channels'] ?? 3);
            $art = ['jpeg' => $bytes, 'w' => $info[0], 'h' => $info[1], 'cs' => $ch === 4 ? 'DeviceCMYK' : ($ch === 1 ? 'DeviceGray' : 'DeviceRGB'), 'icc' => null];
        } else {
            $im = @imagecreatefromstring($bytes);
            if (!$im) {
                throw new RuntimeException('That picture could not be read. Try saving it as a JPEG.');
            }
            $flat = imagecreatetruecolor(imagesx($im), imagesy($im));
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
            ob_start();
            imagejpeg($flat, null, 95);
            $art = ['jpeg' => (string) ob_get_clean(), 'w' => imagesx($im), 'h' => imagesy($im), 'cs' => 'DeviceRGB', 'icc' => null];
        }
    }
    $ratio = $art['w'] / max(1, $art['h']);
    if (abs($ratio - DTP_ART_W / DTP_ART_H) > 0.012 || $art['w'] < 700) {
        throw new RuntimeException(sprintf(
            'That artwork is %d × %d pixels. It needs to be the printer’s size: 69 × 94 mm (a 63 × 88 mm card with 3 mm bleed), which is %d × %d pixels at 300 dpi.',
            $art['w'], $art['h'], DTP_ART_W, DTP_ART_H
        ));
    }
    return $art;
}

function dtp_art_save(string $name, array $art): void
{
    $d = dtp_dir();
    file_put_contents($d . '/' . $name . '.jpg', $art['jpeg']);
    if ($art['icc']) {
        file_put_contents($d . '/' . $name . '.icc', $art['icc']['data']);
    } elseif (is_file($d . '/' . $name . '.icc')) {
        @unlink($d . '/' . $name . '.icc');
    }
    file_put_contents($d . '/' . $name . '.json', json_encode([
        'w' => $art['w'], 'h' => $art['h'], 'cs' => $art['cs'],
        'icc' => $art['icc'] ? ['filter' => $art['icc']['filter'], 'n' => $art['icc']['n']] : null,
        'saved' => date('Y-m-d H:i:s'),
    ]));
}

function dtp_art_load(string $name): ?array
{
    $d = dtp_dir();
    if (!is_file($d . '/' . $name . '.jpg') || !is_file($d . '/' . $name . '.json')) {
        return null;
    }
    $meta = json_decode((string) file_get_contents($d . '/' . $name . '.json'), true) ?: [];
    $icc = null;
    if (!empty($meta['icc']) && is_file($d . '/' . $name . '.icc')) {
        $icc = ['data' => (string) file_get_contents($d . '/' . $name . '.icc'), 'filter' => (string) $meta['icc']['filter'], 'n' => (int) $meta['icc']['n']];
    }
    return ['jpeg' => (string) file_get_contents($d . '/' . $name . '.jpg'), 'w' => (int) $meta['w'], 'h' => (int) $meta['h'],
        'cs' => (string) $meta['cs'], 'icc' => $icc, 'saved' => $meta['saved'] ?? null];
}

function dtp_art_delete(string $name): void
{
    foreach (['jpg', 'json', 'icc'] as $ext) {
        $f = dtp_dir() . '/' . $name . '.' . $ext;
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
