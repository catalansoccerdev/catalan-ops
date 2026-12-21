<?php
declare(strict_types=1);

/*
 * Dream Team cards: bulk upload (18 Nov 2026). Add or update a whole series at once from a spreadsheet (CSV), with the
 * players' pictures and the finished print fronts, instead of one card at a time.
 *
 * Step 1 (/cards/import): upload a CSV (one row per card: series, card no., player, version, position, era, rarity,
 * stats...) and/or pictures and finished fronts. Files are matched to cards by the picture/front column, or by the card
 * number at the start of the file name (07.png, 7-leo-marquez.pdf). With no CSV, files go to existing cards in the chosen series:
 * pictures by card number, finished fronts by front number (1 Dec 2026: printed cards are one front per player, numbered in
 * the print list order, 01-kylian-mbappe.png), saved on the player's base card. A front in the CSV goes to its player too.
 * Step 2: a preview of every row (new card, new version of a player, or update) with anything wrong, before anything is saved.
 * Step 3: save. Rows with the same player name become versions of one player (and join an existing player of that name).
 * Uploads wait in ops_app/storage/dtimport/<token> between the steps and are removed after saving (or after a day).
 */

const DTI_MAX_ROWS = 500;
const DTI_COLUMNS = ['series', 'card_no', 'player', 'version', 'position', 'era', 'rarity', 'overall', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical', 'tagline', 'status', 'picture', 'front'];
const DTI_ALIASES = [
    'card_number' => 'card_no', 'number' => 'card_no', 'no' => 'card_no', 'card' => 'card_no', 'cardno' => 'card_no',
    'name' => 'player', 'player_name' => 'player', 'version_title' => 'version', 'edition' => 'version', 'pos' => 'position',
    'ovr' => 'overall', 'rating' => 'overall', 'pac' => 'pace', 'sho' => 'shooting', 'pas' => 'passing', 'dri' => 'dribbling',
    'def' => 'defending', 'phy' => 'physical', 'image' => 'picture', 'photo' => 'picture', 'finished_front' => 'front', 'print_front' => 'front',
];

function dti_dir(string $token = ''): string
{
    $d = APP_ROOT . '/storage/dtimport' . ($token !== '' ? '/' . $token : '');
    if (!is_dir($d)) {
        @mkdir($d, 0750, true);
    }
    return $d;
}

/** Remove an upload folder. */
function dti_remove(string $dir): void
{
    foreach (glob($dir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
}

/** Remove uploads left over from more than a day ago. */
function dti_tidy(): void
{
    foreach (glob(dti_dir() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (filemtime($d) < time() - 86400) {
            dti_remove($d);
        }
    }
}

/** The card number a file name starts with (07.png, 7-leo.pdf), or 0. */
function dti_file_no(string $name): int
{
    return preg_match('/^0*(\d{1,3})(?!\d)/', pathinfo($name, PATHINFO_FILENAME), $m) ? (int) $m[1] : 0;
}

function dti_key(string $name): string
{
    return mb_strtolower(trim(basename($name)));
}

function dti_player_key(string $name): string
{
    return mb_strtolower((string) preg_replace('/\s+/', ' ', trim($name)));
}

/** GET /cards/import */
function dreamteam_import(): void
{
    dtc_require_admin();
    dti_tidy();
    render('cards/import', ['title' => 'Upload cards', 'allSeries' => dtc_series(), 'maxFiles' => (int) ini_get('max_file_uploads'),
        'maxPost' => (string) ini_get('post_max_size')]);
}

/** GET /cards/import/template — a CSV to fill in, with the columns and two example rows. */
function dreamteam_import_template(): void
{
    dtc_require_admin();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dream-team-cards-template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, DTI_COLUMNS);
    fputcsv($out, ['Series 1', 7, 'Leo Marquez', '', 'ST', 'current', 'rare', '', 84, 80, 71, 79, 38, 70, 'The Powerhouse Striker', 'draft', '07.png', '07.pdf']);
    fputcsv($out, ['Series 1', 8, 'Leo Marquez', 'Best Season', 'ST', 'current', 'elite', '', 89, 86, 75, 84, 40, 74, '', 'draft', '08.png', '08.pdf']);
    fclose($out);
    exit;
}

/** Uploaded files from a multiple file field, saved into $dir. Returns [[original name, saved path], ...] and problems. */
function dti_take_files(string $field, string $dir, string $prefix): array
{
    $files = [];
    $problems = [];
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'] ?? null)) {
        return [$files, $problems];
    }
    foreach ($f['name'] as $i => $name) {
        $err = (int) ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE || (string) $name === '') {
            continue;
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'][$i])) {
            $problems[] = basename((string) $name) . ': didn’t upload' . (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? ' (too big)' : '') . '.';
            continue;
        }
        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        $saved = $dir . '/' . $prefix . '-' . count($files) . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
        if (!move_uploaded_file((string) $f['tmp_name'][$i], $saved)) {
            $problems[] = basename((string) $name) . ': couldn’t be saved.';
            continue;
        }
        $files[] = [basename((string) $name), $saved];
    }
    return [$files, $problems];
}

/** Check one card row from the spreadsheet. Returns [values ready for dt_designs, player name, errors]. */
function dti_row_values(array $r): array
{
    $errors = [];
    $series = mb_substr(trim((string) ($r['series'] ?? '')), 0, 60);
    $no = trim((string) ($r['card_no'] ?? ''));
    $player = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) ($r['player'] ?? ''))), 0, 80);
    $pos = strtoupper(trim((string) ($r['position'] ?? '')));
    $era = strtolower(trim((string) ($r['era'] ?? '')));
    $rarity = strtolower(trim((string) ($r['rarity'] ?? '')));
    $rarity = ['player of the week' => 'potw', 'pow' => 'potw', 'legendary' => 'legend', 'ballon d\'or' => 'ballon', 'ballon d’or' => 'ballon', 'ballondor' => 'ballon'][$rarity] ?? $rarity;
    $status = strtolower(trim((string) ($r['status'] ?? '')));
    if ($series === '') {
        $errors[] = 'No series.';
    }
    if (!ctype_digit($no) || (int) $no < 1 || (int) $no > 999) {
        $errors[] = 'Card no. must be 1 to 999.';
    }
    if ($player === '') {
        $errors[] = 'No player name.';
    }
    if (!isset(DTC_POSITIONS[$pos])) {
        $errors[] = 'Position “' . $pos . '” isn’t one of ' . implode(', ', array_keys(DTC_POSITIONS)) . '.';
        $pos = 'ST';
    }
    if ($era === '') {
        $era = 'current';
    } elseif (!isset(DTC_ERAS[$era])) {
        $errors[] = 'Era must be current, icon or legend.';
        $era = 'current';
    }
    if (!isset(DTC_RARITIES[$rarity])) {
        $errors[] = 'Rarity must be common, rare, elite, legend, potw or ballon.';
        $rarity = 'common';
    }
    if ($status === '') {
        $status = 'draft';
    } elseif (!isset(DTC_STATUSES[$status])) {
        $errors[] = 'Status must be draft, live or retired.';
        $status = 'draft';
    }
    $v = [
        'series' => $series, 'card_no' => (int) $no, 'name' => $player,
        'tagline' => ($t = mb_substr(trim((string) ($r['tagline'] ?? '')), 0, 120)) !== '' ? $t : null,
        'version' => ($ver = mb_substr(trim((string) ($r['version'] ?? '')), 0, 40)) !== '' ? $ver : null,
        'position' => $pos, 'line' => DTC_POSITIONS[$pos], 'era' => $era, 'rarity' => $rarity, 'status' => $status,
    ];
    $sum = 0;
    $bad = [];
    foreach (DTC_STATS as $k => $label) {
        $raw = trim((string) ($r[$k] ?? ''));
        if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 99) {
            $bad[] = $label;
            $v[$k] = 0;
            continue;
        }
        $v[$k] = (int) $raw;
        $sum += (int) $raw;
    }
    if ($bad) {
        $errors[] = implode(', ', $bad) . ' must be 1 to 99.';
    }
    $ovr = trim((string) ($r['overall'] ?? ''));
    if ($ovr === '') {
        $v['overall'] = $bad ? 0 : (int) round($sum / count(DTC_STATS));
    } elseif (!ctype_digit($ovr) || (int) $ovr < 1 || (int) $ovr > 99) {
        $errors[] = 'Overall must be 1 to 99, or blank for the average.';
        $v['overall'] = 0;
    } else {
        $v['overall'] = (int) $ovr;
    }
    return [$v, $player, $errors];
}

/** Read the CSV into rows keyed by column name. Returns [rows, problems]. */
function dti_read_csv(string $path): array
{
    $fh = fopen($path, 'r');
    if (!$fh) {
        return [[], ['The spreadsheet couldn’t be read.']];
    }
    $head = fgetcsv($fh);
    if (!$head) {
        fclose($fh);
        return [[], ['The spreadsheet is empty.']];
    }
    $cols = [];
    foreach ($head as $i => $h) {
        $h = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h); // Excel's byte-order mark
        $k = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($h))), '_');
        $k = DTI_ALIASES[$k] ?? $k;
        if (in_array($k, DTI_COLUMNS, true)) {
            $cols[$i] = $k;
        }
    }
    $missing = array_diff(['series', 'card_no', 'player', 'position', 'rarity', 'pace', 'shooting', 'passing', 'dribbling', 'defending', 'physical'], $cols);
    if ($missing) {
        fclose($fh);
        return [[], ['The spreadsheet needs these columns: ' . implode(', ', $missing) . '. Download the template to see them all.']];
    }
    $rows = [];
    $line = 1;
    while (($data = fgetcsv($fh)) !== false) {
        $line++;
        if (count(array_filter($data, fn ($x) => trim((string) $x) !== '')) === 0) {
            continue;
        }
        $row = ['_line' => $line];
        foreach ($cols as $i => $k) {
            $row[$k] = (string) ($data[$i] ?? '');
        }
        $rows[] = $row;
        if (count($rows) > DTI_MAX_ROWS) {
            fclose($fh);
            return [[], ['That’s more than ' . DTI_MAX_ROWS . ' cards. Split the spreadsheet into smaller ones.']];
        }
    }
    fclose($fh);
    return [$rows, $rows ? [] : ['The spreadsheet has no cards in it.']];
}

/** Find the uploaded file for a card: by the name in its column, or by the card number its name starts with. */
function dti_match(array $files, string $named, int $no, bool $byNumber): ?array
{
    if ($named !== '') {
        foreach ($files as $f) {
            if (dti_key($f[0]) === dti_key($named)) {
                return $f;
            }
        }
        return null;
    }
    if (!$byNumber || $no < 1) {
        return null;
    }
    foreach ($files as $f) {
        if (dti_file_no($f[0]) === $no) {
            return $f;
        }
    }
    return null;
}

/** POST /cards/import — check everything and show the preview. Nothing is saved to the cards yet. */
function dreamteam_import_check(): void
{
    dtc_require_admin();
    @set_time_limit(120);
    $token = bin2hex(random_bytes(8));
    $dir = dti_dir($token);
    [$pictures, $picProblems] = dti_take_files('pictures', $dir, 'pic');
    [$fronts, $frontProblems] = dti_take_files('fronts', $dir, 'front');
    $problems = array_merge($picProblems, $frontProblems);
    // Pictures must be JPEG, PNG or WebP under 5 MB; fronts must be the printer's size
    foreach ($pictures as $i => $p) {
        $info = @getimagesize($p[1]);
        if (!is_array($info) || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || filesize($p[1]) > 5_000_000) {
            $problems[] = $p[0] . ': pictures must be a JPEG, PNG or WebP under 5 MB.';
            unset($pictures[$i]);
        }
    }
    foreach ($fronts as $i => $f) {
        try {
            dtp_art_from_file($f[1]);
        } catch (RuntimeException $e) {
            $problems[] = $f[0] . ': ' . $e->getMessage();
            unset($fronts[$i]);
        }
    }
    $pictures = array_values($pictures);
    $fronts = array_values($fronts);

    $csv = $_FILES['csv'] ?? null;
    $hasCsv = $csv && ($csv['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $series = mb_substr(trim((string) input('series', '')), 0, 60);
    $items = [];
    if ($hasCsv) {
        if (($csv['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $csv['tmp_name'])) {
            $problems[] = 'The spreadsheet didn’t upload. Save it as CSV and try again.';
            $rows = [];
        } else {
            [$rows, $csvProblems] = dti_read_csv((string) $csv['tmp_name']);
            $problems = array_merge($problems, $csvProblems);
        }
        // A file can be matched by card number only when that number appears once in the spreadsheet
        $numbers = array_count_values(array_map(fn ($r) => (int) trim((string) ($r['card_no'] ?? '0')), $rows));
        $seen = [];
        $players = [];
        foreach ($rows as $r) {
            [$v, $player, $errors] = dti_row_values($r);
            $key = $v['series'] . '#' . $v['card_no'];
            if (isset($seen[$key])) {
                $errors[] = 'Card ' . $v['card_no'] . ' in ' . $v['series'] . ' is in the spreadsheet twice (line ' . $seen[$key] . ').';
            }
            $seen[$key] = $r['_line'];
            $existing = $v['series'] !== '' && $v['card_no'] > 0 ? Db::one('SELECT * FROM dt_designs WHERE series = ? AND card_no = ?', [$v['series'], $v['card_no']]) : null;
            $pk = dti_player_key($player);
            $item = ['line' => $r['_line'], 'v' => $v, 'player' => $player, 'errors' => $errors, 'design_id' => $existing ? (int) $existing['id'] : 0, 'player_id' => 0, 'note' => ''];
            if ($existing) {
                $item['action'] = 'update';
                $item['player_id'] = (int) $existing['player_id'];
                if ($v['rarity'] === 'potw' && $existing['rarity'] !== 'potw' && (int) Db::value('SELECT COUNT(*) FROM dt_codes WHERE design_id = ?', [$existing['id']]) > 0) {
                    $item['errors'][] = 'This card has printed codes, so it can’t become a Player of the Week card.';
                }
            } elseif (isset($players[$pk])) {
                $item['action'] = 'version';
                $item['note'] = 'Another version of ' . $player . ' (line ' . $players[$pk] . ')';
            } else {
                $other = $pk !== '' ? Db::one('SELECT player_id, series, card_no FROM dt_designs WHERE LOWER(name) = ? AND player_id IS NOT NULL ORDER BY id LIMIT 1', [$pk]) : null;
                $item['action'] = $other ? 'version' : 'new';
                if ($other) {
                    $item['player_id'] = (int) $other['player_id'];
                    $item['note'] = 'A new version of ' . $player . ' (already ' . $other['series'] . ' #' . (int) $other['card_no'] . ')';
                }
            }
            if ($pk !== '' && !isset($players[$pk])) {
                $players[$pk] = $r['_line'];
            }
            $byNumber = ($numbers[$v['card_no']] ?? 0) === 1;
            $pic = dti_match($pictures, trim((string) ($r['picture'] ?? '')), $v['card_no'], $byNumber);
            $front = dti_match($fronts, trim((string) ($r['front'] ?? '')), $v['card_no'], $byNumber);
            if (trim((string) ($r['picture'] ?? '')) !== '' && !$pic) {
                $item['errors'][] = 'Picture “' . trim((string) $r['picture']) . '” wasn’t uploaded (or had a problem).';
            }
            if (trim((string) ($r['front'] ?? '')) !== '' && !$front) {
                $item['errors'][] = 'Finished front “' . trim((string) $r['front']) . '” wasn’t uploaded (or had a problem).';
            }
            $item['picture'] = $pic;
            $item['front'] = $front;
            $items[] = $item;
        }
    } else {
        // Files only: each goes to the card in the chosen series with the number its name starts with
        if ($series === '') {
            $problems[] = 'Choose the series the files are for, or upload a spreadsheet.';
        } elseif (!$pictures && !$fronts) {
            $problems[] = 'Choose a spreadsheet, or some pictures or finished fronts to upload.';
        } else {
            $byCard = [];
            $byFront = [];
            foreach (dtc_print_players($series) as $pl) {
                $byFront[(int) $pl['no']] = $pl['base'];
            }
            foreach ([['picture', $pictures], ['front', $fronts]] as [$kind, $files]) {
                foreach ($files as $f) {
                    $no = dti_file_no($f[0]);
                    if ($kind === 'front') {
                        // Finished fronts: by front number (the print list), saved on the player's base card
                        $d = $byFront[$no] ?? null;
                        if (!$d) {
                            $problems[] = $f[0] . ': ' . ($no > 0 ? 'there’s no front ' . sprintf('%02d', $no) . ' in ' . $series . '’s print list.' : 'name it with the front number first, e.g. 01-kylian-mbappe.png.');
                            continue;
                        }
                    } else {
                        $d = $no > 0 ? Db::one('SELECT * FROM dt_designs WHERE series = ? AND card_no = ?', [$series, $no]) : null;
                    }
                    if (!$d) {
                        $problems[] = $f[0] . ': ' . ($no > 0 ? 'there’s no card ' . $no . ' in ' . $series . '.' : 'name it with the card number first, e.g. 07.png.');
                        continue;
                    }
                    $byCard[(int) $d['id']] = ($byCard[(int) $d['id']] ?? ['line' => 0, 'action' => 'files', 'v' => $d, 'player' => $d['name'], 'errors' => [], 'design_id' => (int) $d['id'], 'player_id' => (int) $d['player_id'], 'note' => '', 'picture' => null, 'front' => null]);
                    $byCard[(int) $d['id']][$kind] = $f;
                }
            }
            ksort($byCard);
            $items = array_values($byCard);
        }
    }
    $plan = ['user' => (int) Auth::id(), 'created' => time(), 'series' => $series, 'items' => $items, 'problems' => $problems];
    file_put_contents($dir . '/plan.json', json_encode($plan));
    render('cards/import_preview', compact('token', 'items', 'problems', 'hasCsv', 'series') + ['title' => 'Check the upload']);
}

/** POST /cards/import/save — save the checked rows (rows with problems are skipped). */
function dreamteam_import_save(): void
{
    dtc_require_admin();
    @set_time_limit(300);
    $token = (string) input('token', '');
    if (!preg_match('/^[a-f0-9]{16}$/', $token) || !is_file(dti_dir() . '/' . $token . '/plan.json')) {
        flash('That upload has expired. Please upload the files again.', 'bad');
        redirect('/cards/import');
    }
    $dir = dti_dir($token);
    $plan = json_decode((string) file_get_contents($dir . '/plan.json'), true) ?: [];
    if ((int) ($plan['user'] ?? 0) !== (int) Auth::id()) {
        not_found();
    }
    $made = $updated = $pics = $fronts = $skipped = $drafts = 0;
    $playerIds = [];
    $seriesShown = '';
    foreach ($plan['items'] ?? [] as $it) {
        if (!empty($it['errors'])) {
            $skipped++;
            continue;
        }
        $id = (int) $it['design_id'];
        if ($it['action'] !== 'files') {
            $v = $it['v'];
            $pk = dti_player_key((string) $it['player']);
            if ($it['action'] === 'update') {
                // still the same card? (someone may have changed it since the preview)
                $cur = Db::one('SELECT * FROM dt_designs WHERE id = ?', [$id]);
                if (!$cur) {
                    $skipped++;
                    continue;
                }
                $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($v)));
                Db::run("UPDATE dt_designs SET $sets WHERE id = ?", array_merge(array_values($v), [$id]));
                if (!empty($cur['player_id'])) {
                    Db::run('UPDATE dt_players SET name = ? WHERE id = ?', [$v['name'], $cur['player_id']]);
                    Db::run('UPDATE dt_designs SET name = ? WHERE player_id = ?', [$v['name'], $cur['player_id']]);
                    $playerIds[$pk] = (int) $cur['player_id'];
                }
                $updated++;
            } else {
                if (Db::value('SELECT id FROM dt_designs WHERE series = ? AND card_no = ?', [$v['series'], $v['card_no']])) {
                    $skipped++; // the number was taken since the preview
                    continue;
                }
                $pid = $playerIds[$pk] ?? ((int) $it['player_id'] > 0 && Db::value('SELECT id FROM dt_players WHERE id = ?', [(int) $it['player_id']]) ? (int) $it['player_id'] : 0);
                if ($pid === 0) {
                    $pid = Db::insert('dt_players', ['name' => $v['name']]);
                } else {
                    Db::run('UPDATE dt_designs SET name = ? WHERE player_id = ?', [$v['name'], $pid]);
                }
                $playerIds[$pk] = $pid;
                $id = Db::insert('dt_designs', $v + ['player_id' => $pid]);
                $made++;
                $drafts += $v['status'] === 'draft' ? 1 : 0;
            }
            $seriesShown = (string) $v['series'];
        } else {
            $seriesShown = (string) ($plan['series'] ?? '');
        }
        if (!empty($it['picture']) && is_file((string) $it['picture'][1])) {
            $path = (string) $it['picture'][1];
            $info = @getimagesize($path);
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if ($ext) {
                $name = 'design-' . $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (@copy($path, dtc_img_dir() . '/' . $name)) {
                    $old = Db::value('SELECT image FROM dt_designs WHERE id = ?', [$id]);
                    Db::run('UPDATE dt_designs SET image = ? WHERE id = ?', [$name, $id]);
                    if ($old) {
                        @unlink(dtc_img_dir() . '/' . basename((string) $old));
                    }
                    $pics++;
                }
            }
        }
        if (!empty($it['front']) && is_file((string) $it['front'][1])) {
            try {
                // one printed front per player: kept on the player's base card (1 Dec 2026)
                $fd = Db::one('SELECT * FROM dt_designs WHERE id = ?', [$id]);
                dtp_art_save('front-' . ($fd ? (int) dtc_front_design($fd)['id'] : $id), dtp_art_from_file((string) $it['front'][1]));
                $fronts++;
            } catch (RuntimeException $e) {
                // checked at the preview, so this only happens if the file changed since
            }
        }
    }
    dti_remove($dir);
    audit('dt_cards_imported', null, null, ['made' => $made, 'updated' => $updated, 'pictures' => $pics, 'fronts' => $fronts, 'skipped' => $skipped]);
    $bits = [];
    if ($made) {
        $bits[] = $made . ' new card' . ($made === 1 ? '' : 's');
    }
    if ($updated) {
        $bits[] = $updated . ' updated';
    }
    if ($pics) {
        $bits[] = $pics . ' picture' . ($pics === 1 ? '' : 's');
    }
    if ($fronts) {
        $bits[] = $fronts . ' finished front' . ($fronts === 1 ? '' : 's');
    }
    flash(($bits ? 'Saved: ' . implode(', ', $bits) . '.' : 'Nothing was saved.') . ($skipped ? ' ' . $skipped . ' row' . ($skipped === 1 ? ' was' : 's were') . ' skipped because of problems.' : '')
        . ($drafts ? ' ' . $drafts . ' new card' . ($drafts === 1 ? ' is' : 's are') . ' Draft until you make ' . ($drafts === 1 ? 'it' : 'them') . ' Live.' : ''), $bits ? 'ok' : 'bad');
    redirect(url('/cards', $seriesShown !== '' ? ['series' => $seriesShown] : []));
}
