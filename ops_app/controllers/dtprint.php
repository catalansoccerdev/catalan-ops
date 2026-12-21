<?php
declare(strict_types=1);

/*
 * Dream Team print files (14 Nov 2026): the PDF Matt sends to the card printer.
 * Every page is one side of one card at the printer's size, 69 x 94 mm (63 x 88 mm card plus 3 mm bleed), matching the
 * Photoshop files used for the September 2026 batch. A batch's print PDF has each card's front then its back, in the same
 * order as the CSV (print no. 1, 2, 3...). The back is the rear artwork uploaded on Cards > Printing with that card's own
 * QR code and typed code drawn on top. Fronts are drawn by Ops from the card's details and picture, unless a finished
 * front has been uploaded for that card. Drawing code lives in ops_app/dtprint.
 * Printed cards by player (1 Dec 2026): every printed card of a player has the same front, the finished front uploaded on the
 * player's base card (dtc_front_design). Without one, Ops draws a plain front with no Overall or stats, because the version
 * is only picked when the card is scanned.
 */

require_once APP_ROOT . '/dtprint/qr.php';
require_once APP_ROOT . '/dtprint/pdf.php';
require_once APP_ROOT . '/dtprint/art.php';
require_once APP_ROOT . '/dtprint/render.php';

const DTP_PART = 2500;                  // cards per print file; bigger batches come in parts
const DTP_SAMPLE_CODE = 'SAM-PLE'; // uses S and L, which real codes never do, so it can't open anything
const DTP_MAX_UPLOAD = 20 * 1024 * 1024;

function dtp_layout(): string
{
    $v = setting('dt_print_layout', 'A');
    return isset(DTP_BACK_LAYOUTS[$v]) ? $v : 'A';
}

function dtp_light(): bool
{
    return setting('dt_print_qr', 'light') !== 'dark';
}

function dtp_cache_dir(): string
{
    $d = dtp_dir() . '/cache';
    if (!is_dir($d)) {
        @mkdir($d, 0750, true);
    }
    return $d;
}

function dtp_has_rear(): bool
{
    return is_file(dtp_dir() . '/rear.jpg') && is_file(dtp_dir() . '/rear.json');
}

function dtp_fonts_ok(): bool
{
    foreach (['ExtraBold', 'SemiBold'] as $w) {
        if (!is_file(APP_ROOT . '/storage/fonts/BarlowCondensed-' . $w . '.ttf')) {
            return false;
        }
    }
    return true;
}

/** Details of a finished front uploaded for a card, or null. */
function dtp_custom_front(int $designId): ?array
{
    $f = dtp_dir() . '/front-' . $designId . '.json';
    return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: null) : null;
}

function dtp_fx_stamp(array $files): int
{
    $t = 0;
    foreach ($files as $f) {
        $p = dtp_fx($f);
        $t += is_file($p) ? (int) filemtime($p) : 0;
    }
    return $t;
}

/**
 * Print artwork for a card's front: the uploaded finished front, or one Ops draws (kept in a cache until the card changes).
 * With $d['_plain'] (a printed player card), the drawn front has no Overall or stats: see dtp_front_image.
 */
function dtp_front_art(array $d): array
{
    $id = (int) $d['id'];
    $custom = dtp_art_load('front-' . $id);
    if ($custom) {
        return $custom;
    }
    $plain = !empty($d['_plain']);
    $pic = !empty($d['image']) ? dtc_img_dir() . '/' . basename((string) $d['image']) : null;
    if ($pic !== null && !is_file($pic)) {
        $pic = null;
    }
    $rarity = (string) ($d['rarity'] ?? 'common');
    $sig = [DTP_RENDER_VERSION, $d['series'], $d['card_no'], $d['name'], $d['position'], $d['era'], $rarity, $d['overall'],
        $d['pace'], $d['shooting'], $d['passing'], $d['dribbling'], $d['defending'], $d['physical'],
        $pic ? basename($pic) . filemtime($pic) : '', dtp_fx_stamp(['tex-' . $rarity . '.webp', 'catalan-badge.webp']),
        $plain ? [(int) ($d['_front_no'] ?? 0), (string) ($d['_versions'] ?? '')] : ''];
    $prefix = ($plain ? 'pfront-' : 'front-') . $id . '-';
    $file = dtp_cache_dir() . '/' . $prefix . substr(md5(json_encode($sig)), 0, 12) . '.jpg';
    if (!is_file($file)) {
        foreach (glob(dtp_cache_dir() . '/' . $prefix . '*.jpg') ?: [] as $old) {
            @unlink($old);
        }
        $im = dtp_front_image($d, $pic, $plain);
        file_put_contents($file, dtp_jpeg($im));
        imagedestroy($im);
    }
    return ['jpeg' => (string) file_get_contents($file), 'w' => DTP_ART_W, 'h' => DTP_ART_H, 'cs' => 'DeviceRGB', 'icc' => null];
}

/** "Base, Prime or Legend" for a player's versions ('' for a player with one version). */
function dtp_versions_words(array $versions): string
{
    if (count($versions) < 2) {
        return '';
    }
    $names = array_map(fn ($v) => (string) ($v['version'] ?? '') !== '' ? (string) $v['version'] : (DTC_RARITIES[$v['rarity']] ?? ''), $versions);
    $last = array_pop($names);
    return implode(', ', $names) . ' or ' . $last;
}

/** Print artwork for a printed player card ($pl from dtc_print_players): the finished front on the player's base card, or a plain drawn one. */
function dtp_player_art(array $pl): array
{
    return dtp_front_art($pl['base'] + ['_plain' => true, '_front_no' => (int) $pl['no'], '_versions' => dtp_versions_words($pl['versions'])]);
}

/**
 * Print artwork for a printed Player of the Week card (3 Dec 2026): the player's front (dtp_player_art) with the Player of
 * the Week band along the bottom (dtp_potw_band), kept in a cache until the front changes.
 */
function dtp_potw_art(array $pl): array
{
    // a drawn front (no finished front uploaded) lists the versions it can give: never Base
    $art = dtp_player_art(['versions' => count($pl['versions']) > 1 ? array_slice($pl['versions'], 1) : $pl['versions']] + $pl);
    $prefix = 'potw-' . (int) $pl['base']['id'] . '-';
    $file = dtp_cache_dir() . '/' . $prefix . substr(md5(DTP_POTW_VERSION . '|' . md5($art['jpeg'])), 0, 12) . '.jpg';
    if (!is_file($file)) {
        foreach (glob(dtp_cache_dir() . '/' . $prefix . '*.jpg') ?: [] as $old) {
            @unlink($old);
        }
        $im = @imagecreatefromstring($art['jpeg']);
        if (!$im) {
            throw new RuntimeException('The front for ' . $pl['name'] . ' couldn’t be read to add the Player of the Week band.');
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        dtp_potw_band($im);
        file_put_contents($file, dtp_jpeg($im, 95));
        imagedestroy($im);
    }
    $bytes = (string) file_get_contents($file);
    $info = getimagesizefromstring($bytes) ?: [DTP_ART_W, DTP_ART_H];
    return ['jpeg' => $bytes, 'w' => (int) $info[0], 'h' => (int) $info[1], 'cs' => 'DeviceRGB', 'icc' => null];
}

/**
 * The front printed for a card (for its page in Ops): [artwork, the card whose finished front it uses, the player's print row
 * or null]. A player's versions all show the player's printed front; Player of the Week and Ballon d'Or cards their own.
 */
function dtp_card_front(array $d): array
{
    $pl = !empty($d['player_id']) && !in_array((string) $d['rarity'], DTC_SPECIAL, true) ? dtc_print_player((int) $d['player_id'], (string) $d['series']) : null;
    if ($pl) {
        return [dtp_player_art($pl), $pl['base'], $pl];
    }
    return [dtp_front_art($d), $d, null];
}

/** Print artwork for the front of a prize-pack code (one per pack mix, e.g. common,rare,legend). */
function dtp_pack_art(string $pack): array
{
    $list = dtc_pack_list($pack);
    $sig = [DTP_RENDER_VERSION, $list, dtp_fx_stamp(['bg-stadium.webp', 'pack-common.webp', 'pack-rare.webp', 'pack-elite.webp', 'pack-legend.webp'])];
    $file = dtp_cache_dir() . '/pack-' . substr(md5(json_encode($sig)), 0, 12) . '.jpg';
    if (!is_file($file)) {
        $im = dtp_pack_front_image($list);
        file_put_contents($file, dtp_jpeg($im));
        imagedestroy($im);
    }
    return ['jpeg' => (string) file_get_contents($file), 'w' => DTP_ART_W, 'h' => DTP_ART_H, 'cs' => 'DeviceRGB', 'icc' => null];
}

/** Send a finished PDF file as a download (or to show in the page), then delete it. */
function dtp_send_pdf(string $path, string $filename, bool $inline = false): never
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
    if ($inline) {
        // shown inside an Ops page, so allow Ops (only) to frame it
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'");
    }
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store, private');
    readfile($path);
    @unlink($path);
    exit;
}

function dtp_slug(string $s, string $fallback): string
{
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
    return $slug !== '' ? $slug : $fallback;
}

/**
 * Add one card to a print PDF: its front page, then its back page, or just one side ($sides = both, fronts or backs).
 * $frontKey shares one copy of each front picture between all the pages that use it.
 */
function dtp_add_card(DtPrintPdf $pdf, string $sides, string $frontKey, callable $front, ?array $rear, string $code, string $layout, bool $light): void
{
    if ($sides !== 'backs') {
        $name = $pdf->image($frontKey, $front());
        $pdf->page(DtPrintPdf::fullPage($name), [$name]);
    }
    if ($sides !== 'fronts' && $rear) {
        $name = $pdf->image('rear', $rear);
        $pdf->page(DtPrintPdf::fullPage($name) . dtp_back_ops(dtc_qr_url($code), $code, $layout, $light), [$name]);
    }
}

/** A file from an upload field checked for size and errors. Returns [path or null, problem or null]. */
function dtp_upload(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, 'Choose a file to upload.'];
    }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $f['size'] > DTP_MAX_UPLOAD) {
        return [null, 'That file is too big to upload here (the limit is ' . ini_get('upload_max_filesize') . '). Save it as a smaller PDF or JPEG.'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return [null, 'The file didn’t upload. Please try again.'];
    }
    return [$f['tmp_name'], null];
}

/** GET /cards/print — admin: the printer's size, the card rear, how the code goes on the back, and a sample. */
function dreamteam_print(): void
{
    dtc_require_admin();
    $rear = dtp_art_load('rear');
    $layout = dtp_layout();
    $light = dtp_light();
    $previewUrl = $rear ? '/cards/print/preview?v=' . substr(md5(($rear['saved'] ?? '') . $layout . ($light ? 'l' : 'd')), 0, 8) : '';
    $preview = dtp_back_svg(dtc_qr_url(DTP_SAMPLE_CODE), DTP_SAMPLE_CODE, $layout, $light, '', true);
    $previews = [];
    foreach (array_keys(DTP_BACK_LAYOUTS) as $l) {
        // a code-only layout has no QR, so no QR colour to choose
        foreach (in_array($l, DTP_CODE_ONLY, true) ? ['dark'] : array_keys(DTP_QR_STYLES) as $q) {
            $previews[$l . '-' . $q] = dtp_back_svg(dtc_qr_url(DTP_SAMPLE_CODE), DTP_SAMPLE_CODE, $l, $q === 'light', '');
        }
    }
    $customFronts = (int) count(glob(dtp_dir() . '/front-*.json') ?: []);
    render('cards/print', [
        'title' => 'Printing',
        'rear' => $rear ? ['w' => $rear['w'], 'h' => $rear['h'], 'cs' => $rear['cs'], 'icc' => (bool) $rear['icc'], 'saved' => $rear['saved'] ?? null] : null,
        'backLayout' => $layout, // not 'layout': Ops's render() has its own $layout (the page template), which wins
        'light' => $light,
        'preview' => $preview,
        'previewUrl' => $previewUrl,
        'previews' => $previews,
        'fontsOk' => dtp_fonts_ok(),
        'customFronts' => $customFronts,
        'appUrl' => dtc_app_url(),
    ]);
}

/** POST /cards/print — admin: upload or remove the card rear, or change how the code is drawn on it. */
function dreamteam_print_save(): void
{
    dtc_require_admin();
    $do = (string) input('do', '');
    if ($do === 'style') {
        [$layout, $qr] = array_pad(explode('-', (string) input('style', 'A-light'), 2), 2, 'light');
        dtc_set('dt_print_layout', isset(DTP_BACK_LAYOUTS[$layout]) ? $layout : 'A');
        dtc_set('dt_print_qr', isset(DTP_QR_STYLES[$qr]) ? $qr : 'light');
        audit('dt_print_style', null, null, ['layout' => $layout, 'qr' => $qr]);
        flash('Saved how the code goes on the back.');
        redirect('/cards/print');
    }
    if ($do === 'remove_rear') {
        if ((string) input('confirm', '') !== '1') {
            flash('Tick the box to confirm you want to remove the card rear.', 'bad');
            redirect('/cards/print');
        }
        dtp_art_delete('rear');
        audit('dt_print_rear_removed');
        flash('Card rear removed. Upload a new one before downloading print files.');
        redirect('/cards/print');
    }
    [$tmp, $problem] = dtp_upload('rear');
    $art = null;
    if ($problem === null) {
        try {
            $art = dtp_art_from_file($tmp);
        } catch (RuntimeException $e) {
            $problem = $e->getMessage();
        }
    }
    if ($art !== null) {
        dtp_art_save('rear', $art);
        audit('dt_print_rear_uploaded', null, null, ['cs' => $art['cs'], 'w' => $art['w'], 'h' => $art['h']]);
        flash('Card rear saved' . ($art['cs'] === 'DeviceCMYK' ? ' exactly as it was made (CMYK' . ($art['icc'] ? ' with its colour profile' : '') . ')' : '') . '. Check the preview, then download a sample.');
        redirect('/cards/print');
    }
    flash('The card rear wasn’t saved. ' . $problem, 'bad');
    redirect('/cards/print');
}

/** Dashed cut line (3 mm in) and safe line (6 mm in), for previews only, never in print files. */
function dtp_guides_ops(): string
{
    $b = DtPrintPdf::BLEED;
    return sprintf(
        "q 0.6 w 1 0.18 0.33 RG [3 2] 0 d %.3F %.3F %.3F %.3F re S 0.25 0.65 0.84 RG [1.2 2] 0 d %.3F %.3F %.3F %.3F re S Q\n",
        $b, $b, DtPrintPdf::W - 2 * $b, DtPrintPdf::H - 2 * $b,
        2 * $b, 2 * $b, DtPrintPdf::W - 4 * $b, DtPrintPdf::H - 4 * $b
    );
}

/**
 * GET /cards/print/preview — admin: the card rear with a sample code, as a one-page PDF shown in the Printing page.
 * A PDF because the browser then shows Photoshop's CMYK colours properly (GD can't convert them) and the code exactly as printed.
 */
function dreamteam_print_preview(): void
{
    dtc_require_admin();
    $rear = dtp_art_load('rear');
    if (!$rear) {
        not_found();
    }
    $pdf = new DtPrintPdf(dtp_cache_dir());
    $name = $pdf->image('rear', $rear);
    $pdf->page(DtPrintPdf::fullPage($name) . dtp_back_ops(dtc_qr_url(DTP_SAMPLE_CODE), DTP_SAMPLE_CODE, dtp_layout(), dtp_light()) . dtp_guides_ops(), [$name]);
    dtp_send_pdf($pdf->finish('Card rear preview'), 'card-rear-preview.pdf', true);
}

/** GET /cards/print/sample — admin: a short PDF to check with the printer: a few cards, front and back, with a code that opens nothing. */
function dreamteam_print_sample(): void
{
    dtc_require_admin();
    if (!dtp_fonts_ok()) {
        flash('The card font is missing from Ops, so fronts can’t be drawn yet.', 'bad');
        redirect('/cards/print');
    }
    @set_time_limit(120);
    $rear = dtp_art_load('rear');
    $designs = Db::all(
        "SELECT * FROM dt_designs WHERE status <> 'retired' AND rarity <> 'potw'
         ORDER BY FIELD(rarity, 'legend', 'elite', 'rare', 'common'), card_no LIMIT 4"
    );
    $pdf = new DtPrintPdf(dtp_cache_dir());
    $layout = dtp_layout();
    $light = dtp_light();
    foreach ($designs as $d) {
        dtp_add_card($pdf, 'both', 'design-' . (int) $d['id'], fn () => dtp_front_art($d), $rear, DTP_SAMPLE_CODE, $layout, $light);
    }
    dtp_add_card($pdf, 'both', 'pack', fn () => dtp_pack_art('common,rare,legend'), $rear, DTP_SAMPLE_CODE, $layout, $light);
    audit('dt_print_sample');
    dtp_send_pdf($pdf->finish('Dream Team print sample'), 'dream-team-print-sample.pdf');
}

/** GET /cards/batches/{id}/print — admin: the batch's print PDF (?sides=fronts or backs for one side only, ?part=2 for big batches). */
function dreamteam_print_batch(int $id): void
{
    dtc_require_admin();
    $b = dtc_batch_or_404($id);
    if ($id === dtc_shop_batch()) {
        not_found();
    }
    $sides = (string) input('sides', 'both');
    $sides = in_array($sides, ['fronts', 'backs'], true) ? $sides : 'both';
    $rear = dtp_art_load('rear');
    if (!$rear && $sides !== 'fronts') {
        flash('Upload the card rear on the Printing page first, so the backs can be made.', 'bad');
        redirect('/cards/batches/' . $id);
    }
    if ($sides !== 'backs' && !dtp_fonts_ok()) {
        flash('The card font is missing from Ops, so fronts can’t be drawn yet.', 'bad');
        redirect('/cards/batches/' . $id);
    }
    // same order as the CSV: front number (printed player cards) or card number, then code
    $rows = dtc_batch_print_rows($b);
    if (!$rows) {
        flash('This batch has no codes to print.', 'bad');
        redirect('/cards/batches/' . $id);
    }
    $parts = (int) ceil(count($rows) / DTP_PART);
    $part = min($parts, max(1, (int) input('part', '1')));
    $rows = array_slice($rows, ($part - 1) * DTP_PART, DTP_PART);
    $ids = array_values(array_unique(array_filter(array_map(fn ($r) => $r['player_id'] === null ? (int) $r['design_id'] : 0, $rows))));
    $designs = [];
    if ($ids) {
        foreach (Db::all('SELECT * FROM dt_designs WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $d) {
            $designs[(int) $d['id']] = $d;
        }
    }
    @set_time_limit(300);
    $pdf = new DtPrintPdf(dtp_cache_dir());
    $layout = dtp_layout();
    $light = dtp_light();
    foreach ($rows as $r) {
        if ($r['pack'] !== null) {
            $pack = (string) $r['pack'];
            dtp_add_card($pdf, $sides, 'pack-' . $pack, fn () => dtp_pack_art($pack), $rear, (string) $r['code'], $layout, $light);
            continue;
        }
        if ($r['player_id'] !== null) {
            $pl = $r['pp'] ?? null;
            if (!$pl) {
                continue;
            }
            if ((int) ($r['potw'] ?? 0) === 1) {
                // a printed Player of the Week card: the player's front with the Player of the Week band
                dtp_add_card($pdf, $sides, 'potw-' . (int) $pl['player_id'], fn () => dtp_potw_art($pl), $rear, (string) $r['code'], $layout, $light);
                continue;
            }
            dtp_add_card($pdf, $sides, 'player-' . (int) $pl['player_id'], fn () => dtp_player_art($pl), $rear, (string) $r['code'], $layout, $light);
            continue;
        }
        $d = $designs[(int) $r['design_id']] ?? null;
        if (!$d) {
            continue;
        }
        dtp_add_card($pdf, $sides, 'design-' . (int) $d['id'], fn () => dtp_front_art($d), $rear, (string) $r['code'], $layout, $light);
    }
    if (!$b['exported_at']) {
        Db::run('UPDATE dt_batches SET exported_at = NOW() WHERE id = ?', [$id]);
    }
    audit('dt_batch_print', null, null, ['batch' => $id, 'part' => $part, 'sides' => $sides, 'cards' => count($rows)]);
    $name = 'dream-team-' . dtp_slug((string) $b['name'], 'batch-' . $id)
        . ($parts > 1 ? '-part-' . $part . '-of-' . $parts : '')
        . ($sides !== 'both' ? '-' . $sides : '') . '.pdf';
    dtp_send_pdf($pdf->finish($b['name'] . ($parts > 1 ? ' (part ' . $part . ' of ' . $parts . ')' : '')), $name);
}

/** GET /cards/{id}/front — the card's print front as a picture (for the card page); ?potw=1: the Player of the Week version. */
function dreamteam_print_front(int $id): void
{
    dtc_require();
    $d = dtc_design_or_404($id);
    $fid = (int) dtc_front_design($d)['id'];
    if (!dtp_custom_front($fid) && !dtp_fonts_ok()) {
        not_found();
    }
    $custom = dtp_custom_front($fid);
    [$art, , $pl] = dtp_card_front($d);
    if (input('potw', '') === '1') {
        if (!$pl || $pl['tier'] < 2 || !dtp_fonts_ok()) {
            not_found();
        }
        $art = dtp_potw_art($pl);
    }
    if ($custom && $art['cs'] !== 'DeviceRGB') {
        // a CMYK front from Photoshop: shown as a one-page PDF so the colours come out right
        $pdf = new DtPrintPdf(dtp_cache_dir());
        $name = $pdf->image('front', $art);
        $pdf->page(DtPrintPdf::fullPage($name) . dtp_guides_ops(), [$name]);
        dtp_send_pdf($pdf->finish($d['name']), 'front-preview.pdf', true);
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($art['jpeg']));
    header('Cache-Control: private, max-age=300');
    echo $art['jpeg'];
    exit;
}

/** GET /cards/{id}/print — admin: this card's front and a sample back, as a print PDF. */
function dreamteam_print_card(int $id): void
{
    dtc_require_admin();
    $d = dtc_design_or_404($id);
    if (!dtp_custom_front((int) dtc_front_design($d)['id']) && !dtp_fonts_ok()) {
        flash('The card font is missing from Ops, so this front can’t be drawn yet.', 'bad');
        redirect('/cards/' . $id . '#print');
    }
    [$art] = dtp_card_front($d);
    $pdf = new DtPrintPdf(dtp_cache_dir());
    dtp_add_card($pdf, 'both', 'design-' . $id, fn () => $art, dtp_art_load('rear'), DTP_SAMPLE_CODE, dtp_layout(), dtp_light());
    dtp_send_pdf($pdf->finish($d['name']), 'dream-team-' . (int) $d['card_no'] . '-' . dtp_slug((string) $d['name'], 'card') . '.pdf');
}

/**
 * POST /cards/{id}/front — admin: upload a finished front (used instead of the one Ops draws), or remove it. For a player's
 * card it's the player's printed front, kept on their base card, so every printed card of the player gets it.
 */
function dreamteam_print_front_save(int $id): void
{
    dtc_require_admin();
    $d = dtc_design_or_404($id);
    $fid = (int) dtc_front_design($d)['id'];
    $who = !empty($d['player_id']) && !in_array((string) $d['rarity'], DTC_SPECIAL, true) ? 'every printed ' . $d['name'] . ' card' : $d['name'];
    if ((string) input('remove', '') === '1') {
        dtp_art_delete('front-' . $fid);
        audit('dt_print_front_removed', null, null, ['card' => $fid]);
        flash('Uploaded front removed. Ops draws the front for ' . $who . ' again.');
        redirect('/cards/' . $id . '#print');
    }
    [$tmp, $problem] = dtp_upload('front');
    $art = null;
    if ($problem === null) {
        try {
            $art = dtp_art_from_file($tmp);
        } catch (RuntimeException $e) {
            $problem = $e->getMessage();
        }
    }
    if ($art !== null) {
        dtp_art_save('front-' . $fid, $art);
        audit('dt_print_front_uploaded', null, null, ['card' => $fid, 'cs' => $art['cs']]);
        flash('Finished front saved for ' . $who . '. Print files use it from now on.');
        redirect('/cards/' . $id . '#print');
    }
    flash('The front wasn’t saved. ' . $problem, 'bad');
    redirect('/cards/' . $id . '#print');
}
