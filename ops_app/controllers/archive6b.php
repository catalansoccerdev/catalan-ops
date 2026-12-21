<?php
declare(strict_types=1);

/*
 * Final copy of everything readable from 6B (23 Nov 2026), before 6B Digital takes the 6B site offline.
 * The 6B pages are read in Matt's logged-in 6B tab and sent here in batches with the copy key from
 * Admin → 6B call history (the same key as the 19 Oct call copy).
 *
 * - Every 6B contact page is kept whole, as JSON, in legacy6b_contacts (plus that contact's row from the
 *   6B contacts list: Card, DD, OO/HT/AN, Schedule etc.). Children → legacy6b_children, classes →
 *   legacy6b_classes, anything else (templates, costs, items, tasks) → legacy6b_misc, uploaded files →
 *   storage/6b_files + legacy6b_files.
 * - 6B notes (comms records and 6B tasks) are copied into Ops notes with notes.legacy_id = the 6B note id,
 *   so they show on the family's Comms feed with "(6B)" after the staff name. 6B call records go to calls
 *   (source_ref '6b-note-<id>'), the same way as the 19 Oct copy in calls6b.php.
 * - Contacts with no CS match are matched to an Ops family by email or phone (only when exactly one family
 *   matches); the family itself is not changed.
 * - Never adds anything twice. Safe to re-run.
 *
 * Pages: /admin/6b-archive (counts and checks), /families/{id}/6b (the family's full 6B record).
 */

const ARCHIVE6B_SWITCH = '2026-10-16 00:00:00'; // Ops took over from 6B
const ARCHIVE6B_NO_DATE = '2017-01-01 00:00:00'; // 6B note with no readable date (6B started in 2017)

/** [date text, staff name] for a 6B note; "Sent email" and some task lines only have "by X on dd/mm/yyyy hh:mm" in the text. */
function archive6b_note_when(array $n): array
{
    $at = trim((string)($n['at'] ?? ''));
    $by = trim((string)($n['by'] ?? ''));
    if ($at === '' || $by === '') {
        $src = ' ' . (string)($n['raw'] ?? '') . ' ' . (string)($n['text'] ?? '');
        if ($at === '' && preg_match_all('/ on (\d{2}\/\d{2}\/\d{4}(?: \d{2}:\d{2})?)/', $src, $mm)) {
            $at = (string)end($mm[1]);
        }
        if ($by === '' && preg_match_all('/ by (.{2,60}?) on \d{2}\/\d{2}\/\d{4}/', $src, $mb)) {
            $by = trim((string)end($mb[1]));
        }
    }
    return [$at, $by];
}

function archive6b_when(string $s): ?string
{
    $s = trim($s);
    if ($s === '' || $s === '[No Date]') {
        return null;
    }
    $dt = DateTime::createFromFormat('!d/m/Y H:i', $s) ?: DateTime::createFromFormat('!d/m/Y', $s);
    return $dt ? $dt->format('Y-m-d H:i:s') : null;
}

function archive6b_input(): array
{
    header('Access-Control-Allow-Origin: ' . CALLS6B_ORIGIN);
    header('Vary: Origin');
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) {
        api_json(['ok' => false, 'error' => 'bad request'], 400);
    }
    $token = (string)($in['token'] ?? '');
    $saved = (string)bk_get('calls6b_token');
    if ($saved === '' || (int)bk_get('calls6b_token_until', '0') < time() || !hash_equals($saved, $token)) {
        api_json(['ok' => false, 'error' => 'bad or expired token'], 403);
    }
    return $in;
}

/** Ops family for a 6B contact: CS number first, then a single email/phone match. */
function archive6b_family(int $ref, array $emails, array $phones): ?int
{
    $fid = (int)Db::value('SELECT id FROM families WHERE legacy_id = ? ORDER BY id LIMIT 1', [$ref]);
    if ($fid) {
        return $fid;
    }
    $emails = array_values(array_unique(array_filter(array_map(fn($e) => mb_strtolower(trim((string)$e)), $emails))));
    if ($emails) {
        $in = implode(',', array_fill(0, count($emails), '?'));
        $ids = array_column(Db::all("SELECT DISTINCT id FROM families WHERE LOWER(email) IN ($in) OR LOWER(email2) IN ($in) LIMIT 3",
            array_merge($emails, $emails)), 'id');
        if (count($ids) === 1) {
            return (int)$ids[0];
        }
        if (count($ids) > 1) {
            return null;
        }
    }
    $p10 = [];
    foreach ($phones as $p) {
        $d = preg_replace('/\D+/', '', (string)$p);
        if (strlen($d) >= 10) {
            $p10[] = substr($d, -10);
        }
    }
    $p10 = array_values(array_unique($p10));
    if ($p10) {
        $in = implode(',', array_fill(0, count($p10), '?'));
        $ids = array_column(Db::all('SELECT DISTINCT id FROM families WHERE ' . sql_phone10('phone') . " IN ($in) OR " . sql_phone10('phone2') . " IN ($in) LIMIT 3",
            array_merge($p10, $p10)), 'id');
        if (count($ids) === 1) {
            return (int)$ids[0];
        }
    }
    return null;
}

/** Copy 6B notes (not calls) into Ops notes. Returns [added, already]. */
function archive6b_notes(string $type, int $relatedId, array $notes): array
{
    $added = 0;
    $already = 0;
    foreach ($notes as $n) {
        $id = (int)($n['id'] ?? 0);
        $kind = (string)($n['type'] ?? 'note');
        if (!$id || $kind === 'call') {
            continue;
        }
        $text = trim((string)($n['text'] ?? ''));
        if ($text === '') {
            continue;
        }
        [$atRaw, $by] = archive6b_note_when($n);
        if ($kind === 'task') {
            $text = (!empty($n['done']) ? '6B task (done): ' : '6B task: ') . $text;
        }
        $text = preg_replace('/^SENT_DOC\s+/', '', $text);
        $author = mb_substr(($by !== '' ? $by : '6B') . ' (6B)', 0, 120);
        $at = archive6b_when($atRaw) ?? ARCHIVE6B_NO_DATE;
        $done = Db::run('INSERT IGNORE INTO notes (legacy_id, related_type, related_id, body, author_name, created_at) VALUES (?,?,?,?,?,?)',
            [$id, $type, $relatedId, mb_substr($text, 0, 10000), $author, $at])->rowCount();
        $done ? $added++ : $already++;
    }
    return [$added, $already];
}

/** Copy 6B "New Recent Call Record" notes into calls, the same way as the 19 Oct copy (api_calls6b). */
function archive6b_calls(int $fid, array $notes): array
{
    $added = 0;
    $already = 0;
    foreach ($notes as $n) {
        $id = (int)($n['id'] ?? 0);
        if (!$id || ($n['type'] ?? '') !== 'call') {
            continue;
        }
        $t = (string)($n['text'] ?? '');
        $when = preg_match('/Date and Time\s*-\s*(\d{2}\/\d{2}\/\d{4}(?: \d{2}:\d{2})?)/', $t, $m) ? $m[1] : (string)($n['at'] ?? '');
        $at = archive6b_when($when) ?? archive6b_when((string)($n['at'] ?? ''));
        if (!$at) {
            continue;
        }
        $outcome = preg_match('/Outcome\s*-\s*([^\n]*)/', $t, $m) ? trim($m[1]) : '';
        $notesTxt = preg_match('/Notes\s*-\s*(.*)$/s', $t, $m) ? trim($m[1]) : '';
        $done = Db::run('INSERT IGNORE INTO calls (family_id, outcome, notes, whatsapp, called_at, caller_name, source_ref) VALUES (?,?,?,?,?,?,?)',
            [$fid, mb_substr($outcome !== '' ? $outcome : 'Unknown', 0, 40), $notesTxt !== '' ? mb_substr($notesTxt, 0, 5000) : null,
                !empty($n['wa']) ? 1 : 0, $at, mb_substr(trim((string)($n['by'] ?? '')), 0, 80) ?: null, '6b-note-' . $id])->rowCount();
        $done ? $added++ : $already++;
    }
    return [$added, $already];
}

function archive6b_json($v): string
{
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

// POST /api/6b-archive — text/plain JSON {token, kind, rows} from the 6B tab
function api_archive6b(): void
{
    $in = archive6b_input();
    $kind = (string)($in['kind'] ?? '');
    $rows = array_slice((array)($in['rows'] ?? []), 0, 600);
    $now = date('Y-m-d H:i:s');
    $n = ['kind' => $kind, 'rows' => 0, 'matched' => 0, 'no_family' => 0, 'notes_added' => 0, 'notes_already' => 0, 'calls_added' => 0, 'calls_already' => 0, 'errors' => 0];

    if ($kind === 'contacts') {
        foreach ($rows as $r) {
            $ref = (int)($r['id'] ?? 0);
            if (!$ref || !empty($r['error'])) {
                $n['errors']++;
                continue;
            }
            $n['rows']++;
            $fid = archive6b_family($ref, (array)($r['emails'] ?? []), (array)($r['phones'] ?? []));
            $fid ? $n['matched']++ : $n['no_family']++;
            Db::run('INSERT INTO legacy6b_contacts (contact_id, family_id, name, status, page_data, page_at) VALUES (?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), name = VALUES(name), status = VALUES(status), page_data = VALUES(page_data), page_at = VALUES(page_at)',
                [$ref, $fid, mb_substr((string)($r['name'] ?? ''), 0, 190), mb_substr((string)($r['status'] ?? ''), 0, 120), archive6b_json($r), $now]);
            if ($fid) {
                [$a, $b] = archive6b_notes('family', $fid, (array)($r['notes'] ?? []));
                $n['notes_added'] += $a;
                $n['notes_already'] += $b;
                [$a, $b] = archive6b_calls($fid, (array)($r['notes'] ?? []));
                $n['calls_added'] += $a;
                $n['calls_already'] += $b;
            }
        }
    } elseif ($kind === 'list') {
        foreach ($rows as $r) {
            $ref = (int)($r['ref'] ?? 0);
            if (!$ref) {
                $n['errors']++;
                continue;
            }
            $n['rows']++;
            Db::run('INSERT INTO legacy6b_contacts (contact_id, name, status, list_data, list_at) VALUES (?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE list_data = VALUES(list_data), list_at = VALUES(list_at), name = COALESCE(name, VALUES(name)), status = COALESCE(status, VALUES(status))',
                [$ref, mb_substr((string)($r['name'] ?? ''), 0, 190), mb_substr((string)($r['status'] ?? ''), 0, 120), archive6b_json($r), $now]);
        }
    } elseif ($kind === 'children') {
        foreach ($rows as $r) {
            $cid = (int)($r['id'] ?? 0);
            if (!$cid || !empty($r['error'])) {
                $n['errors']++;
                continue;
            }
            $n['rows']++;
            $ops = (int)Db::value('SELECT id FROM children WHERE legacy_id = ? LIMIT 1', [$cid]) ?: null;
            $ops ? $n['matched']++ : $n['no_family']++;
            Db::run('INSERT INTO legacy6b_children (child_id, contact_id, ops_child_id, name, page_data, page_at) VALUES (?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE contact_id = VALUES(contact_id), ops_child_id = VALUES(ops_child_id), name = VALUES(name), page_data = VALUES(page_data), page_at = VALUES(page_at)',
                [$cid, (int)($r['contact_id'] ?? 0) ?: null, $ops, mb_substr((string)($r['name'] ?? ''), 0, 190), archive6b_json($r), $now]);
            if ($ops) {
                [$a, $b] = archive6b_notes('child', $ops, (array)($r['notes'] ?? []));
                $n['notes_added'] += $a;
                $n['notes_already'] += $b;
            }
        }
    } elseif ($kind === 'classes' || $kind === 'class_pages') {
        foreach ($rows as $r) {
            $pid = (int)($r['id'] ?? 0);
            if (!$pid) {
                $n['errors']++;
                continue;
            }
            $n['rows']++;
            $prog = (int)Db::value('SELECT id FROM programmes WHERE legacy_id = ? LIMIT 1', [$pid]) ?: null;
            $prog ? $n['matched']++ : $n['no_family']++;
            $col = $kind === 'classes' ? 'list' : 'page';
            Db::run("INSERT INTO legacy6b_classes (project_id, programme_id, name, status, {$col}_data, {$col}_at) VALUES (?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE programme_id = VALUES(programme_id), name = COALESCE(VALUES(name), name), status = COALESCE(VALUES(status), status), {$col}_data = VALUES({$col}_data), {$col}_at = VALUES({$col}_at)",
                [$pid, $prog, isset($r['name']) ? mb_substr((string)$r['name'], 0, 255) : null, isset($r['status']) ? mb_substr((string)$r['status'], 0, 20) : null, archive6b_json($r), $now]);
        }
    } elseif ($kind === 'misc') {
        foreach ($rows as $r) {
            $k = mb_substr(trim((string)($r['key'] ?? '')), 0, 120);
            if ($k === '') {
                $n['errors']++;
                continue;
            }
            $n['rows']++;
            Db::run('INSERT INTO legacy6b_misc (k, data, saved_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE data = VALUES(data), saved_at = VALUES(saved_at)',
                [$k, archive6b_json($r['data'] ?? null), $now]);
        }
    } elseif ($kind === 'file') {
        $dir = dirname(__DIR__) . '/storage/6b_files';
        foreach (array_slice($rows, 0, 5) as $r) {
            $src = mb_substr((string)($r['src'] ?? ''), 0, 500);
            $bin = base64_decode((string)($r['b64'] ?? ''), true);
            if ($src === '' || $bin === false || strlen($bin) > 20 * 1024 * 1024) {
                $n['errors']++;
                continue;
            }
            $contact = (int)($r['contact_id'] ?? 0);
            $sub = $dir . '/' . ($contact ?: 'other');
            if (!is_dir($sub) && !mkdir($sub, 0750, true) && !is_dir($sub)) {
                $n['errors']++;
                continue;
            }
            $base = preg_replace('/[^A-Za-z0-9._ -]+/', '_', basename(rawurldecode(parse_url($src, PHP_URL_PATH) ?: 'file')));
            $name = substr(sha1($src), 0, 8) . '-' . ($base !== '' ? $base : 'file');
            file_put_contents($sub . '/' . $name, $bin);
            Db::run('INSERT INTO legacy6b_files (contact_id, child_id, src, name, stored, bytes, saved_at) VALUES (?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE stored = VALUES(stored), bytes = VALUES(bytes), saved_at = VALUES(saved_at)',
                [$contact ?: null, (int)($r['child_id'] ?? 0) ?: null, $src, mb_substr((string)($r['name'] ?? $base), 0, 255), ($contact ?: 'other') . '/' . $name, strlen($bin), $now]);
            $n['rows']++;
        }
    } elseif ($kind === 'fix_dates') {
        // one-off repair (23 Nov): 6B notes copied without a readable date were stamped with the copy time
        $fix = ['checked' => 0, 'fixed' => 0, 'no_date' => 0, 'not_found' => 0];
        $rows = Db::all("SELECT id, legacy_id, related_type, related_id, author_name FROM notes
                         WHERE author_name LIKE '%(6B)' AND legacy_id IS NOT NULL AND created_at >= '2026-11-23 10:00:00' LIMIT 3000");
        $pages = [];
        foreach ($rows as $r) {
            $fix['checked']++;
            $key = $r['related_type'] . ':' . $r['related_id'];
            if (!isset($pages[$key])) {
                $pages[$key] = [];
                $src = $r['related_type'] === 'child'
                    ? Db::all('SELECT page_data FROM legacy6b_children WHERE ops_child_id = ?', [(int)$r['related_id']])
                    : Db::all('SELECT page_data FROM legacy6b_contacts WHERE family_id = ?', [(int)$r['related_id']]);
                foreach ($src as $p) {
                    foreach ((array)((json_decode((string)$p['page_data'], true) ?: [])['notes'] ?? []) as $pn) {
                        $pages[$key][(int)($pn['id'] ?? 0)] = $pn;
                    }
                }
            }
            $pn = $pages[$key][(int)$r['legacy_id']] ?? null;
            if (!$pn) {
                $fix['not_found']++;
                continue;
            }
            if (trim((string)($pn['at'] ?? '')) !== '') {
                continue; // a real date from 6B (e.g. a note added in 6B today)
            }
            [$atRaw, $by] = archive6b_note_when($pn);
            $at = archive6b_when($atRaw);
            $at ? $fix['fixed']++ : $fix['no_date']++;
            Db::run('UPDATE notes SET created_at = ?, author_name = ? WHERE id = ?',
                [$at ?? ARCHIVE6B_NO_DATE, mb_substr(($by !== '' ? $by : '6B') . ' (6B)', 0, 120), (int)$r['id']]);
        }
        api_json(['ok' => true, 'kind' => $kind] + $fix);
    } elseif ($kind === 'files_list') {
        // hrefs on copied pages other than 6B's "Create pdf document" button, for saving uploaded files
        $found = [];
        $rows = Db::all("SELECT contact_id, page_data FROM legacy6b_contacts WHERE page_data IS NOT NULL
                         AND (LENGTH(page_data) - LENGTH(REPLACE(page_data, '\"href\":', ''))) / 7
                           > (LENGTH(page_data) - LENGTH(REPLACE(page_data, '\"href\":\"/change_document', ''))) / 24");
        foreach ($rows as $r) {
            $d = json_decode((string)$r['page_data'], true) ?: [];
            $all = (array)($d['files'] ?? []);
            foreach ((array)($d['notes'] ?? []) as $nt) {
                $all = array_merge($all, (array)($nt['files'] ?? []));
            }
            foreach ($all as $f) {
                $h = (string)($f['href'] ?? '');
                if ($h !== '' && !str_starts_with($h, '/change_document')) {
                    $found[] = ['contact_id' => (int)$r['contact_id'], 'href' => $h, 'name' => (string)($f['name'] ?? '')];
                }
            }
        }
        api_json(['ok' => true, 'kind' => $kind, 'files' => array_slice($found, 0, 5000), 'count' => count($found)]);
    } else {
        api_json(['ok' => false, 'error' => 'unknown kind'], 400);
    }
    bk_set('archive6b_last', $now);
    api_json(['ok' => true] + $n);
}

/** 6B payments dated after the switch-over, from the copied contact pages. */
function archive6b_late_payments(): array
{
    $out = [];
    $rows = Db::all("SELECT contact_id, family_id, name, page_data FROM legacy6b_contacts
                     WHERE page_data LIKE '%/10/2026%' OR page_data LIKE '%/11/2026%' OR page_data LIKE '%/12/2026%'");
    $switch = substr(ARCHIVE6B_SWITCH, 0, 10);
    foreach ($rows as $r) {
        $d = json_decode((string)$r['page_data'], true);
        foreach ((array)($d['invoices'] ?? []) as $inv) {
            $p = (array)($inv['p'] ?? []);
            foreach ([[0, 1, 2], [3, 4, 5]] as $i => [$a, $dt, $m]) {
                $when = archive6b_when((string)($p[$dt] ?? ''));
                if ($when && substr($when, 0, 10) >= $switch && (float)($p[$a] ?? 0) > 0) {
                    $out[] = ['contact_id' => (int)$r['contact_id'], 'family_id' => $r['family_id'], 'name' => $r['name'],
                        'invoice' => $inv['num'] ?? '', 'class' => $inv['cls'] ?? '', 'payment' => $i + 1,
                        'amount' => (float)$p[$a], 'date' => $when, 'method' => (string)($p[$m] ?? ''), 'status' => $inv['status'] ?? ''];
                }
            }
        }
    }
    usort($out, fn($x, $y) => strcmp($y['date'], $x['date']));
    return $out;
}

// GET /admin/6b-archive
function admin_archive6b(): void
{
    Auth::requireAdmin();
    $c = Db::one('SELECT COUNT(*) AS n, SUM(page_at IS NOT NULL) AS pages, SUM(list_at IS NOT NULL) AS lists, SUM(page_at IS NOT NULL AND family_id IS NOT NULL) AS matched,
                         SUM(page_at IS NOT NULL AND family_id IS NULL) AS unmatched FROM legacy6b_contacts') ?: [];
    $stats = [
        'contacts' => $c,
        'children' => Db::one('SELECT COUNT(*) AS n, SUM(ops_child_id IS NOT NULL) AS matched FROM legacy6b_children') ?: [],
        'classes' => Db::one('SELECT COUNT(*) AS n, SUM(programme_id IS NOT NULL) AS matched, SUM(page_at IS NOT NULL) AS pages FROM legacy6b_classes') ?: [],
        'notes' => (int)Db::value("SELECT COUNT(*) FROM notes WHERE author_name LIKE '%(6B)'"),
        'calls' => (int)Db::value("SELECT COUNT(*) FROM calls WHERE source_ref LIKE '6b-note-%'"),
        'files' => Db::one('SELECT COUNT(*) AS n, COALESCE(SUM(bytes),0) AS bytes FROM legacy6b_files') ?: [],
        'misc' => array_column(Db::all('SELECT k FROM legacy6b_misc ORDER BY k'), 'k'),
        'legacy_notes' => Db::one('SELECT COUNT(*) AS n, MIN(created_at) AS first, MAX(created_at) AS last FROM notes WHERE legacy_id IS NOT NULL') ?: [],
    ];
    $unmatched = Db::all('SELECT contact_id, name, status FROM legacy6b_contacts WHERE page_at IS NOT NULL AND family_id IS NULL ORDER BY contact_id DESC LIMIT 500');
    $missingClasses = Db::all("SELECT project_id, name, status FROM legacy6b_classes WHERE programme_id IS NULL
                               ORDER BY FIELD(status,'Live','Pending','Complete'), project_id DESC LIMIT 500");
    $since = Db::all("SELECT n.related_id AS family_id, f.name AS family, n.body, n.author_name, n.created_at
                      FROM notes n JOIN families f ON f.id = n.related_id
                      WHERE n.related_type = 'family' AND n.author_name LIKE '%(6B)' AND n.created_at >= ?
                      ORDER BY n.created_at DESC LIMIT 500", [ARCHIVE6B_SWITCH]);
    $sinceCalls = Db::all("SELECT c.family_id, f.name AS family, c.outcome, c.notes, c.caller_name, c.called_at
                           FROM calls c JOIN families f ON f.id = c.family_id
                           WHERE c.source_ref LIKE '6b-note-%' AND c.called_at >= ? ORDER BY c.called_at DESC LIMIT 300", [ARCHIVE6B_SWITCH]);
    render('admin/archive6b', [
        'title' => '6B archive',
        'stats' => $stats,
        'unmatched' => $unmatched,
        'missingClasses' => $missingClasses,
        'since' => $since,
        'sinceCalls' => $sinceCalls,
        'payments' => archive6b_late_payments(),
        'token' => calls6b_token(),
        'until' => date('H:i', (int)bk_get('calls6b_token_until', '0')),
        'last' => bk_get('archive6b_last'),
    ]);
}

// GET /families/{id}/6b — the family's full 6B record as it was on the last copy
function family_archive6b(int $id): void
{
    Auth::require();
    $fid = (int)$id;
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$fid]);
    if (!$family) {
        not_found();
    }
    $rows = Db::all('SELECT * FROM legacy6b_contacts WHERE family_id = ? OR (contact_id = ? AND ? > 0) ORDER BY contact_id',
        [$fid, (int)($family['legacy_id'] ?? 0), (int)($family['legacy_id'] ?? 0)]);
    $records = [];
    foreach ($rows as $r) {
        $page = json_decode((string)$r['page_data'], true) ?: [];
        $list = json_decode((string)$r['list_data'], true) ?: [];
        $kids = [];
        foreach ((array)($page['children'] ?? []) as $ch) {
            $cid = (int)($ch['id'] ?? 0);
            $cr = Db::one('SELECT * FROM legacy6b_children WHERE child_id = ?', [$cid]);
            $kids[] = ['row' => $ch, 'page' => $cr ? (json_decode((string)$cr['page_data'], true) ?: []) : [], 'attendance' => archive6b_attendance($cid)];
        }
        $files = Db::all('SELECT * FROM legacy6b_files WHERE contact_id = ? ORDER BY id', [(int)$r['contact_id']]);
        $records[] = ['contact_id' => (int)$r['contact_id'], 'page' => $page, 'list' => $list, 'kids' => $kids, 'files' => $files,
            'page_at' => $r['page_at'], 'list_at' => $r['list_at']];
    }
    render('families/archive6b', ['title' => '6B record · ' . $family['name'], 'family' => $family, 'records' => $records]);
}

// GET /families/{id}/6b-file/{fileId}
function family_archive6b_file(int $id, int $fileId): void
{
    Auth::require();
    $f = Db::one('SELECT f.* FROM legacy6b_files f JOIN legacy6b_contacts c ON c.contact_id = f.contact_id WHERE f.id = ? AND c.family_id = ?', [(int)$fileId, (int)$id]);
    $path = $f ? dirname(__DIR__) . '/storage/6b_files/' . $f['stored'] : '';
    if (!$f || !is_file($path) || str_contains((string)$f['stored'], '..')) {
        not_found();
    }
    $mime = function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . str_replace('"', '', (string)($f['name'] ?: basename($path))) . '"');
    readfile($path);
    exit;
}

/** A 6B child's attendance on every copied 6B class page, newest class first. */
function archive6b_attendance(int $childId): array
{
    if ($childId <= 0) {
        return [];
    }
    $out = [];
    $rows = Db::all('SELECT project_id, name, page_data FROM legacy6b_classes WHERE page_data LIKE ? ORDER BY project_id DESC',
        ['%"child_id":' . $childId . ',%']);
    foreach ($rows as $r) {
        $d = json_decode((string)$r['page_data'], true) ?: [];
        foreach ((array)($d['attendance'] ?? []) as $a) {
            if ((int)($a['child_id'] ?? 0) === $childId) {
                $out[] = ['project_id' => (int)$r['project_id'], 'class' => (string)($r['name'] ?: ($d['name'] ?? '')),
                    'dates' => (array)($d['reg_dates'] ?? []), 'marks' => (string)($a['marks'] ?? ''),
                    'attended' => (string)($a['attended'] ?? ''), 'missed' => (string)($a['missed'] ?? '')];
            }
        }
    }
    return $out;
}

/** Used by views/families/show.php for the "6B record" button. */
function archive6b_has_record(array $family): bool
{
    if (!empty($family['legacy_id']) && (int)$family['legacy_id'] < 30000) {
        return true;
    }
    try {
        return (bool)Db::value('SELECT 1 FROM legacy6b_contacts WHERE family_id = ? LIMIT 1', [(int)$family['id']]);
    } catch (Throwable $e) {
        return false;
    }
}
