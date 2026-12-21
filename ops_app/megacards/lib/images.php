<?php
declare(strict_types=1);

const MC_IMG_MAX_W = 900;
const MC_IMG_MAX_H = 1260;
const MC_THUMB_W = 400;
const MC_IMG_MAX_BYTES = 20 * 1024 * 1024;

function mc_cards_dir(): string
{
    return rtrim((string)mc_cfg('shop_dir'), '/') . '/cards';
}

function mc_card_image_url(?string $name): string
{
    return mc_shop_base() . 'cards/' . rawurlencode((string)$name);
}

/** Card photo file names this module writes: lower-case letters, digits and dashes, .jpg. */
function mc_valid_image_name(?string $name): bool
{
    return is_string($name) && (bool)preg_match('/^[a-z0-9][a-z0-9\-]{2,120}\.jpg$/', $name);
}

/** The small preview for a card photo (falls back to the full photo for older uploads). */
function mc_thumb(?string $name): string
{
    if (!mc_valid_image_name($name)) {
        return (string)$name;
    }
    $t = preg_replace('/\.jpg$/', '-t.jpg', (string)$name);
    return is_file(mc_cards_dir() . '/' . $t) ? $t : (string)$name;
}

/** Normalises the PHP upload array for a multi-file input into a list of single files. */
function mc_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !isset($f['name'])) {
        return [];
    }
    if (!is_array($f['name'])) {
        return ($f['error'] === UPLOAD_ERR_NO_FILE) ? [] : [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $n) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/**
 * Checks an uploaded photo, resizes it to a web-friendly card size and saves it as a JPEG in the
 * shop's cards folder. Returns the saved file name. Throws with a plain-English message on failure.
 */
function mc_save_card_image(array $file, int $cardId): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The photo did not upload. Please try again.');
    }
    if ((int)$file['size'] > MC_IMG_MAX_BYTES) {
        throw new RuntimeException('That photo is over 20MB. Please use a smaller file.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('Photos need to be JPG, PNG or WebP.');
    }
    @ini_set('memory_limit', '512M');
    $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
    if (!$src) {
        throw new RuntimeException('That photo could not be read. Please try a different file.');
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, MC_IMG_MAX_W / $w, MC_IMG_MAX_H / $h);
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dir = mc_cards_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException('The photo folder is missing on the server.');
    }
    $name = 'card-' . $cardId . '-' . bin2hex(random_bytes(4)) . '.jpg';
    if (!imagejpeg($dst, $dir . '/' . $name, 84)) {
        throw new RuntimeException('The photo could not be saved on the server.');
    }
    // small preview for the shop grid, so the page stays quick on phones
    $tw = min(MC_THUMB_W, $nw);
    $th = max(1, (int)round($nh * $tw / $nw));
    $thumb = imagecreatetruecolor($tw, $th);
    imagecopyresampled($thumb, $dst, 0, 0, 0, 0, $tw, $th, $nw, $nh);
    imagejpeg($thumb, $dir . '/' . preg_replace('/\.jpg$/', '-t.jpg', $name), 76);
    imagedestroy($thumb);
    imagedestroy($src);
    imagedestroy($dst);
    return $name;
}

function mc_delete_card_image(?string $name): void
{
    if (mc_valid_image_name($name)) {
        @unlink(mc_cards_dir() . '/' . $name);
        @unlink(mc_cards_dir() . '/' . preg_replace('/\.jpg$/', '-t.jpg', (string)$name));
    }
}

/** Card name from a file name: "Bukayo_Saka-2.png" becomes "Bukayo Saka 2". */
function mc_name_from_filename(string $filename): string
{
    $n = pathinfo($filename, PATHINFO_FILENAME);
    $n = str_replace(['_', '-'], ' ', $n);
    return mc_clip($n, 120);
}
