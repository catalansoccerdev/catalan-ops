<?php
// WhatsApp group check (17 Dec 2026). Parents missing from their class WhatsApp group, as a checklist
// by class day that staff tick off as each parent is added.
// Office: /whatsapp (any signed-in login). Coach area: /coach/whatsapp for coaches on the list (personal PIN).
// A "check" (wa_runs) is loaded from a WhatsApp Web cross-reference: wa_groups (group names) and wa_items
// (one row per family that was not in its class group, with why). Classes, children and phones are read
// live from Ops, so a child who moves class shows under the new class.

const WA_STATUSES = [
    'none'      => ['Not in any class group', 'red'],
    'community' => ['Only in the community', 'orange'],
    'other'     => ["In another class's group", 'amber'],
    'slot'      => ['Same time, other pitch', 'blue'],
    'hsm'       => ['Not in the HSM group', 'red'],
    'nophone'   => ['No phone number in Ops', 'grey'],
];
const WA_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

function wa_sqlite(): bool
{
    return Db::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function wa_ready(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (wa_sqlite()) { // local tests only
        $id = 'id INTEGER PRIMARY KEY AUTOINCREMENT';
        $tail = '';
    } else {
        $id = 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    }
    Db::run("CREATE TABLE IF NOT EXISTS wa_runs ($id, checked_at DATETIME NOT NULL, label VARCHAR(190) NOT NULL,
        families_checked INT NOT NULL DEFAULT 0, families_ok INT NOT NULL DEFAULT 0, groups_checked INT NOT NULL DEFAULT 0,
        note TEXT NULL, created_by VARCHAR(120) NULL, created_at DATETIME NOT NULL)$tail");
    Db::run("CREATE TABLE IF NOT EXISTS wa_groups ($id, run_id INT NOT NULL, name VARCHAR(190) NOT NULL,
        members INT NOT NULL DEFAULT 0)$tail");
    Db::run("CREATE TABLE IF NOT EXISTS wa_items ($id, run_id INT NOT NULL, family_id INT NOT NULL,
        status VARCHAR(20) NOT NULL, groups_in VARCHAR(1000) NULL, UNIQUE (run_id, family_id))$tail");
    Db::run("CREATE TABLE IF NOT EXISTS wa_ticks ($id, run_id INT NOT NULL, family_id INT NOT NULL,
        programme_id INT NOT NULL, done_at DATETIME NOT NULL, done_by VARCHAR(120) NULL, note_id INT NULL,
        UNIQUE (run_id, family_id, programme_id))$tail");
    Db::run("CREATE TABLE IF NOT EXISTS wa_settings (k VARCHAR(60) NOT NULL PRIMARY KEY, v TEXT NULL)$tail");
}

function wa_setting(string $k, string $default = ''): string
{
    wa_ready();
    $v = Db::value('SELECT v FROM wa_settings WHERE k = ?', [$k]);
    return $v === null || $v === false ? $default : (string) $v;
}

function wa_put(string $k, string $v): void
{
    wa_ready();
    Db::run('DELETE FROM wa_settings WHERE k = ?', [$k]);
    Db::run('INSERT INTO wa_settings (k, v) VALUES (?, ?)', [$k, $v]);
}

function wa_secret(): string
{
    $s = wa_setting('secret');
    if ($s === '') {
        $s = bin2hex(random_bytes(24));
        wa_put('secret', $s);
    }
    return $s;
}

/** Menu: any signed-in office login. */
function wa_can(): bool
{
    return Auth::id() !== null;
}

/** Staff ids of coaches who can open /coach/whatsapp. */
function wa_coach_ids(): array
{
    $ids = array_filter(array_map('intval', explode(',', wa_setting('coaches'))));
    return array_values(array_unique($ids));
}

function wa_run(?int $id = null): ?array
{
    wa_ready();
    if ($id) {
        return Db::one('SELECT * FROM wa_runs WHERE id = ?', [$id]);
    }
    return Db::one('SELECT * FROM wa_runs ORDER BY id DESC LIMIT 1');
}

/** Hours and minutes from a class or group name, as minutes after midnight; afternoon when no am/pm and before 8. */
function wa_minutes(string $text): ?int
{
    if (!preg_match('/(\d{1,2})[:.]?(\d{2})\s*(am|pm)?/i', $text, $m)) {
        return null;
    }
    $h = (int) $m[1];
    $mm = (int) $m[2];
    $ap = strtolower($m[3] ?? '');
    if ($h > 23 || $mm > 59) {
        return null;
    }
    if ($ap === 'pm' && $h < 12) {
        $h += 12;
    } elseif ($ap === '' && $h <= 7) {
        $h += 12;
    }
    return $h * 60 + $mm;
}

function wa_clock(int $min): string
{
    $h = intdiv($min, 60);
    $m = $min % 60;
    $h12 = $h > 12 ? $h - 12 : $h;
    return $h12 . '.' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . ($h >= 12 ? 'pm' : 'am');
}

function wa_day(string $text): ?string
{
    if (!preg_match('/\b(mon|tue|wed|thu|fri|sat|sun)[a-z]*/i', $text, $m)) {
        return null;
    }
    $map = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday',
        'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];
    return $map[strtolower($m[1])];
}

function wa_pitch(string $text): ?string
{
    return preg_match('/\b(?:P|Pitch\s*)(\d{1,2})\b/i', $text, $m) ? 'P' . (int) $m[1] : null;
}

/** A class name such as "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" broken into its parts. */
function wa_class_parts(string $name, ?string $dayOfWeek): array
{
    $code = preg_match('/^\s*([A-Za-z]+\d+)\.+/', $name, $m) ? strtoupper($m[1]) : '';
    $rest = preg_replace('/^\s*[A-Za-z]+\d+\.+\s*/', '', $name);
    $rest = preg_replace('/\((?:[^)]*\d{4})\)?|\b(?:Sept?|Jan|Apr)-\w+ \d{4}\)?/i', ' ', $rest);
    $day = $dayOfWeek ? (wa_day($dayOfWeek) ?? wa_day($rest)) : wa_day($rest);
    $min = wa_minutes($rest);
    $pitch = wa_pitch($rest);
    $after = preg_replace('/^\s*(SP\s+)?\d{1,2}[.:]\d{2}\s*(am|pm)?\s*/i', '', $rest);
    $after = preg_replace('/\b(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\b/i', ' ', $after);
    $words = preg_split('/[\s\/]+/', trim($after));
    $coach = [];
    foreach ($words as $w) {
        if ($w === '' || preg_match('/^(P\d+|SP|SUPER|MINI|NINO|NINOS|MAESTROS|HSM|Pitch|Super|Mini|Ninos|Niños)$/i', $w)) {
            continue;
        }
        $coach[] = $w;
    }
    return [
        'code' => $code,
        'day' => $day,
        'min' => $min,
        'pitch' => $pitch,
        'coach' => $coach,
        'hsm' => (bool) preg_match('/\bHSM\b/i', $name),
    ];
}

function wa_class_label(array $p, string $name): string
{
    $bits = [];
    if ($p['code'] !== '') {
        $bits[] = $p['code'];
    }
    if ($p['day']) {
        $bits[] = substr($p['day'], 0, 3) . ($p['min'] !== null ? ' ' . wa_clock($p['min']) : '');
    }
    if ($p['coach']) {
        $bits[] = implode(' ', $p['coach']);
    }
    if ($p['pitch']) {
        $bits[] = $p['pitch'];
    }
    return $bits ? implode(' · ', $bits) : $name;
}

/** The run's WhatsApp groups, parsed once. */
function wa_groups(int $runId): array
{
    $out = [];
    foreach (Db::all('SELECT name, members FROM wa_groups WHERE run_id = ? ORDER BY members DESC, name', [$runId]) as $g) {
        $out[] = [
            'name' => $g['name'],
            'members' => (int) $g['members'],
            'day' => wa_day($g['name']),
            'min' => wa_minutes($g['name']),
            'pitch' => wa_pitch($g['name']),
            'hsm' => (bool) preg_match('/\bHSM\b/i', $g['name']),
        ];
    }
    return $out;
}

/** The WhatsApp group(s) a class's parents should be in: same day, time and pitch, else same day and time with the coach's name. */
function wa_groups_for(array $p, array $groups): array
{
    $pick = function (callable $ok) use ($groups): array {
        $hit = [];
        foreach ($groups as $g) {
            if ($g['members'] >= 3 && $ok($g)) {
                $hit[] = $g;
            }
        }
        return array_slice($hit, 0, 2);
    };
    if ($p['hsm']) {
        return array_map(fn ($g) => $g + ['how' => 'exact'], $pick(fn ($g) => $g['hsm']));
    }
    if (!$p['day'] || $p['min'] === null) {
        return [];
    }
    $same = fn ($g) => $g['day'] === $p['day'] && $g['min'] === $p['min'];
    // The coach's name: every word of it, or a first name and initial ("Ben K").
    $coach = array_values(array_filter($p['coach'], fn ($w) => preg_match('/[a-z]/i', $w)));
    $full = $coach ? '/\b' . implode('\s+', array_map(fn ($w) => preg_quote($w, '/'), $coach)) . '\b/i' : null;
    $short = count($coach) > 1 ? '/\b' . preg_quote($coach[0], '/') . '\s+' . preg_quote(substr($coach[1], 0, 1), '/') . '\b/i' : null;
    $byCoach = fn ($g) => ($full && preg_match($full, $g['name'])) || ($short && preg_match($short, $g['name']));
    $byPitch = fn ($g) => $p['pitch'] && $g['pitch'] === $p['pitch'];
    // Same day and time, then: pitch and coach, else the coach's group (classes move pitch), else the pitch's group.
    foreach (['exact' => fn ($g) => $byPitch($g) && $byCoach($g), 'coach' => $byCoach, 'pitch' => $byPitch] as $how => $rule) {
        $hit = $pick(fn ($g) => $same($g) && $rule($g));
        if ($hit) {
            return array_map(fn ($g) => $g + ['how' => $how], $hit);
        }
    }
    return [];
}

function wa_phone_digits(?string $raw): string
{
    return preg_replace('/\D+/', '', (string) $raw);
}

/** wa.me number (44…) for a UK or international number, or '' if it can't be worked out. */
function wa_me(?string $raw): string
{
    $d = wa_phone_digits($raw);
    if (str_starts_with($d, '0044')) {
        $d = substr($d, 2);
    }
    if (strlen($d) === 11 && str_starts_with($d, '0')) {
        return '44' . substr($d, 1);
    }
    if (strlen($d) === 10 && str_starts_with($d, '7')) {
        return '44' . $d;
    }
    if (strlen($d) >= 11 && !str_starts_with($d, '0')) {
        return $d;
    }
    return '';
}

/** Phones on a family: phone and phone2, each split if two were typed in one box. */
function wa_phones(array $f): array
{
    $out = [];
    foreach ([$f['phone'] ?? '', $f['phone2'] ?? ''] as $raw) {
        foreach (preg_split('/\s*(?:[\/,;&]|\band\b|\bor\b)\s*/i', (string) $raw) as $part) {
            $part = trim($part);
            if (strlen(wa_phone_digits($part)) >= 9) {
                $out[wa_phone_digits($part)] = $part;
            }
        }
    }
    return array_values($out);
}

/**
 * The checklist for a run: days → classes → rows (one per family and class), with counts.
 * $opt: status ('' for all), leaving (bool: include children who aren't in a January class), hide_done (bool).
 */
function wa_board(array $run, array $opt = []): array
{
    $runId = (int) $run['id'];
    $status = (string) ($opt['status'] ?? '');
    $withLeaving = !empty($opt['leaving']);
    $hideDone = !empty($opt['hide_done']);

    $items = Db::all('SELECT i.family_id, i.status, i.groups_in, f.name, f.phone, f.phone2, f.membership_status
        FROM wa_items i JOIN families f ON f.id = i.family_id WHERE i.run_id = ? ORDER BY f.name', [$runId]);
    $fams = [];
    foreach ($items as $it) {
        $fams[(int) $it['family_id']] = $it;
    }
    $ticks = [];
    foreach (Db::all('SELECT family_id, programme_id, done_at, done_by FROM wa_ticks WHERE run_id = ?', [$runId]) as $t) {
        $ticks[(int) $t['family_id'] . ':' . (int) $t['programme_id']] = $t;
    }

    // Children of those families in weekly classes this term (live) or next (pending).
    $byChild = [];
    if ($fams) {
        $in = implode(',', array_map('intval', array_keys($fams)));
        $rows = Db::all("SELECT c.family_id, c.id AS child_id, c.first_name, c.last_name, e.programme_id,
                e.not_renewing, e.trial, p.name AS pname, p.status AS pstatus, p.day_of_week
            FROM enrolments e
            JOIN children c ON c.id = e.child_id
            JOIN programmes p ON p.id = e.programme_id
            WHERE c.family_id IN ($in) AND e.status = 'active' AND p.type = 'class'
              AND p.status IN ('live', 'pending') AND p.archived = 0
              AND p.day_of_week IS NOT NULL AND p.day_of_week <> ''");
        foreach ($rows as $r) {
            $byChild[(int) $r['child_id']][] = $r;
        }
    }

    $groups = wa_groups($runId);
    $classes = []; // programme_id => class info + rows keyed by family
    $famRows = []; // family_id => count of rows in view
    foreach ($byChild as $childId => $list) {
        $pending = array_values(array_filter($list, fn ($r) => $r['pstatus'] === 'pending'));
        $live = array_values(array_filter($list, fn ($r) => $r['pstatus'] === 'live'));
        $leaving = !$pending;
        $new = $pending && !$live;
        if ($leaving && !$withLeaving) {
            continue;
        }
        foreach (($leaving ? $live : $pending) as $r) {
            $fid = (int) $r['family_id'];
            $pid = (int) $r['programme_id'];
            if (!isset($classes[$pid])) {
                $p = wa_class_parts($r['pname'], $r['day_of_week']);
                $classes[$pid] = [
                    'id' => $pid,
                    'name' => $r['pname'],
                    'label' => wa_class_label($p, $r['pname']),
                    'parts' => $p,
                    'term' => $r['pstatus'] === 'pending' ? 'next' : 'now',
                    'groups' => wa_groups_for($p, $groups),
                    'rows' => [],
                ];
            }
            if (!isset($classes[$pid]['rows'][$fid])) {
                $f = $fams[$fid];
                $classes[$pid]['rows'][$fid] = [
                    'family_id' => $fid,
                    'name' => $f['name'],
                    'phones' => wa_phones($f),
                    'status' => $f['status'],
                    'groups_in' => (string) $f['groups_in'],
                    'children' => [],
                    'flags' => [],
                    'tick' => $ticks[$fid . ':' . $pid] ?? null,
                ];
            }
            $row = &$classes[$pid]['rows'][$fid];
            $row['children'][] = trim($r['first_name'] . ' ' . $r['last_name']);
            if ($leaving) {
                $row['flags']['leaving'] = 'Not in a January class';
            }
            if ($new) {
                $row['flags']['new'] = 'Starts in January';
            }
            if (!empty($r['trial'])) {
                $row['flags']['trial'] = 'Trial';
            }
            if (!empty($r['not_renewing']) && !$leaving) {
                $row['flags']['notrenew'] = 'Not renewing';
            }
            unset($row);
        }
    }

    // Counts by status (families) before the status filter, so the chips always show every number.
    $counts = [];
    foreach (WA_STATUSES as $k => $_) {
        $counts[$k] = ['families' => 0, 'done' => 0];
    }
    $famDone = [];
    foreach ($classes as $c) {
        foreach ($c['rows'] as $fid => $row) {
            $famDone[$fid] = ($famDone[$fid] ?? true) && $row['tick'] !== null;
        }
    }
    foreach ($famDone as $fid => $done) {
        $st = $fams[$fid]['status'];
        if (!isset($counts[$st])) {
            continue;
        }
        $counts[$st]['families']++;
        if ($done) {
            $counts[$st]['done']++;
        }
    }

    // Families with no weekly class now (left since the check, or only in a camp/list).
    $noClass = [];
    $seen = [];
    foreach ($byChild as $list) {
        foreach ($list as $r) {
            $seen[(int) $r['family_id']] = true;
        }
    }
    foreach ($fams as $fid => $f) {
        if (!isset($seen[$fid])) {
            $noClass[] = ['family_id' => $fid, 'name' => $f['name'], 'status' => $f['status'], 'phones' => wa_phones($f)];
        }
    }

    // Filter, then lay out by day and time.
    $days = [];
    foreach (WA_DAYS as $d) {
        $days[$d] = ['classes' => [], 'rows' => 0, 'done' => 0];
    }
    $other = ['classes' => [], 'rows' => 0, 'done' => 0];
    $total = 0;
    $totalDone = 0;
    foreach ($classes as $c) {
        // Already in this class's group (the class or the groups changed since the check)?
        $names = array_column($c['groups'], 'name');
        foreach ($c['rows'] as &$cr) {
            if ($names && $cr['groups_in'] !== '' && array_intersect($names, array_map('trim', explode(' / ', $cr['groups_in'])))) {
                $cr['flags']['already'] = 'Looks already in this group';
            }
        }
        unset($cr);
        $rows = [];
        foreach ($c['rows'] as $row) {
            if ($status !== '' && $row['status'] !== $status) {
                continue;
            }
            $total++;
            if ($row['tick']) {
                $totalDone++;
            }
            if ($hideDone && $row['tick']) {
                continue;
            }
            $rows[] = $row;
        }
        $c['all'] = count($c['rows']);
        $c['done'] = count(array_filter($c['rows'], fn ($r) => $r['tick'] !== null));
        if (!$rows) {
            continue;
        }
        usort($rows, fn ($a, $b) => [$a['tick'] ? 1 : 0, $a['name']] <=> [$b['tick'] ? 1 : 0, $b['name']]);
        $c['rows'] = $rows;
        $day = $c['parts']['day'];
        $bucket = &$other;
        if ($day && isset($days[$day])) {
            $bucket = &$days[$day];
        }
        $bucket['classes'][] = $c;
        $bucket['rows'] += count($rows);
        $bucket['done'] += count(array_filter($rows, fn ($r) => $r['tick'] !== null));
        unset($bucket);
    }
    $sorter = fn ($a, $b) => [$a['parts']['min'] ?? 9999, $a['parts']['pitch'] ? (int) substr($a['parts']['pitch'], 1) : 99, $a['label']]
        <=> [$b['parts']['min'] ?? 9999, $b['parts']['pitch'] ? (int) substr($b['parts']['pitch'], 1) : 99, $b['label']];
    foreach ($days as &$d) {
        usort($d['classes'], $sorter);
    }
    unset($d);
    usort($other['classes'], $sorter);
    if ($other['classes']) {
        $days['Other'] = $other;
    }

    return [
        'days' => array_filter($days, fn ($d) => $d['classes']),
        'counts' => $counts,
        'total' => $total,
        'total_done' => $totalDone,
        'no_class' => $noClass,
    ];
}

function wa_options(): array
{
    $s = (string) input('s', '');
    return [
        'status' => isset(WA_STATUSES[$s]) ? $s : '',
        'leaving' => (string) input('leaving', '') === '1',
        'hide_done' => (string) input('hide', '') === '1',
    ];
}

/** Set or clear one tick. Adds a family note on tick, and takes it away again on untick. */
function wa_tick_set(int $runId, int $familyId, int $programmeId, bool $done, string $who, ?int $userId): array
{
    wa_ready();
    $item = Db::one('SELECT i.*, f.name FROM wa_items i JOIN families f ON f.id = i.family_id WHERE i.run_id = ? AND i.family_id = ?', [$runId, $familyId]);
    $prog = Db::one('SELECT id, name, day_of_week FROM programmes WHERE id = ?', [$programmeId]);
    if (!$item || !$prog) {
        return ['ok' => false, 'error' => 'Not found'];
    }
    $old = Db::one('SELECT * FROM wa_ticks WHERE run_id = ? AND family_id = ? AND programme_id = ?', [$runId, $familyId, $programmeId]);
    if ($done && !$old) {
        $now = date('Y-m-d H:i:s');
        $label = wa_class_label(wa_class_parts($prog['name'], $prog['day_of_week']), $prog['name']);
        $noteId = null;
        try {
            $noteId = Db::insert('notes', [
                'related_type' => 'family',
                'related_id' => $familyId,
                'body' => 'WhatsApp: added to the class group for ' . $label . ' (ticked off by ' . $who . ' on the WhatsApp check).',
                'user_id' => $userId,
                'author_name' => $who,
                'created_at' => $now,
            ]);
        } catch (Throwable $e) {
            error_log('wa note: ' . $e->getMessage());
        }
        Db::run('INSERT INTO wa_ticks (run_id, family_id, programme_id, done_at, done_by, note_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$runId, $familyId, $programmeId, $now, $who, $noteId ?: null]);
        return ['ok' => true, 'done' => true, 'by' => $who, 'at' => $now, 'when' => wa_when($now)];
    }
    if (!$done && $old) {
        Db::run('DELETE FROM wa_ticks WHERE id = ?', [$old['id']]);
        if (!empty($old['note_id'])) {
            try {
                Db::run("DELETE FROM notes WHERE id = ? AND related_type = 'family' AND related_id = ? AND body LIKE 'WhatsApp: added%'", [$old['note_id'], $familyId]);
            } catch (Throwable $e) {
                error_log('wa note: ' . $e->getMessage());
            }
        }
        return ['ok' => true, 'done' => false];
    }
    return $old ? ['ok' => true, 'done' => true, 'by' => $old['done_by'], 'at' => $old['done_at'], 'when' => wa_when($old['done_at'])]
        : ['ok' => true, 'done' => false];
}

function wa_when(string $dt): string
{
    $t = strtotime($dt);
    return date('Y-m-d', $t) === date('Y-m-d') ? 'today ' . date('g.ia', $t) : date('j M, g.ia', $t);
}

function wa_json(array $out, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($out);
    exit;
}

function wa_wants_json(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
}

/* ---------------- Office ---------------- */

function wa_index(): void
{
    Auth::require();
    wa_ready();
    $run = wa_run();
    $opt = wa_options();
    $board = $run ? wa_board($run, $opt) : null;
    $staff = Db::all('SELECT id, name FROM staff WHERE active = 1 ORDER BY name');
    render('whatsapp/index', [
        'title' => 'WhatsApp groups',
        'run' => $run,
        'board' => $board,
        'opt' => $opt,
        'staff' => $staff,
        'coachIds' => wa_coach_ids(),
        'isAdmin' => Auth::isAdmin(),
    ]);
}

function wa_tick(): void
{
    Auth::require();
    verify_csrf();
    $u = Auth::user();
    $res = wa_tick_set((int) input('run'), (int) input('family'), (int) input('programme'),
        (string) input('done', '') === '1', (string) ($u['name'] ?? 'Ops'), Auth::id());
    if (wa_wants_json()) {
        wa_json($res, $res['ok'] ? 200 : 404);
    }
    redirect('/whatsapp' . wa_back_query());
}

function wa_back_query(): string
{
    $q = array_filter([
        's' => (string) input('s', ''),
        'leaving' => (string) input('leaving', ''),
        'hide' => (string) input('hide', ''),
    ], fn ($v) => $v !== '');
    return $q ? '?' . http_build_query($q) : '';
}

function wa_access_save(): void
{
    Auth::require();
    verify_csrf();
    if (!Auth::isAdmin()) {
        flash('Only admins can change who opens the WhatsApp check.', 'error');
        redirect('/whatsapp');
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('coaches', [])))));
    wa_put('coaches', implode(',', $ids));
    flash('Saved: ' . count($ids) . ' coach' . (count($ids) === 1 ? '' : 'es') . ' can open the WhatsApp check.');
    redirect('/whatsapp#access');
}

/**
 * Load a new check. Groups: one per line "name|members". Families: one per line "family id|status|groups they're in".
 */
function wa_import(): void
{
    Auth::require();
    verify_csrf();
    if (!Auth::isAdmin()) {
        flash('Only admins can load a check.', 'error');
        redirect('/whatsapp');
    }
    wa_ready();
    $groups = [];
    foreach (preg_split('/\R/', (string) input('groups', '')) as $line) {
        $p = explode('|', $line);
        $name = trim($p[0] ?? '');
        if ($name !== '') {
            $groups[] = [mb_substr($name, 0, 190), (int) ($p[1] ?? 0)];
        }
    }
    $items = [];
    $bad = 0;
    foreach (preg_split('/\R/', (string) input('items', '')) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $p = explode('|', $line);
        $fid = (int) ($p[0] ?? 0);
        $st = trim($p[1] ?? '');
        if ($fid <= 0 || !isset(WA_STATUSES[$st]) || !Db::value('SELECT id FROM families WHERE id = ?', [$fid])) {
            $bad++;
            continue;
        }
        $items[$fid] = [$st, mb_substr(trim($p[2] ?? ''), 0, 1000)];
    }
    if (!$items) {
        flash('Nothing loaded: no families found in what was pasted.', 'error');
        redirect('/whatsapp#load');
    }
    $u = Auth::user();
    $now = date('Y-m-d H:i:s');
    $checked = (string) input('checked_at', '');
    $runId = Db::insert('wa_runs', [
        'checked_at' => preg_match('/^\d{4}-\d{2}-\d{2}/', $checked) ? substr($checked, 0, 19) : $now,
        'label' => mb_substr(trim((string) input('label', '')) ?: 'WhatsApp check', 0, 190),
        'families_checked' => (int) input('families_checked', 0),
        'families_ok' => (int) input('families_ok', 0),
        'groups_checked' => count($groups),
        'note' => trim((string) input('note', '')) ?: null,
        'created_by' => (string) ($u['name'] ?? 'Ops'),
        'created_at' => $now,
    ]);
    foreach ($groups as [$name, $members]) {
        Db::run('INSERT INTO wa_groups (run_id, name, members) VALUES (?, ?, ?)', [$runId, $name, $members]);
    }
    foreach ($items as $fid => [$st, $in]) {
        Db::run('INSERT INTO wa_items (run_id, family_id, status, groups_in) VALUES (?, ?, ?, ?)', [$runId, $fid, $st, $in !== '' ? $in : null]);
    }
    if (function_exists('audit')) {
        audit('whatsapp_check_loaded', 'wa_runs', (int) $runId, ['families' => count($items), 'groups' => count($groups), 'skipped' => $bad]);
    }
    flash('Loaded: ' . count($items) . ' families and ' . count($groups) . ' WhatsApp groups' . ($bad ? " ($bad lines skipped)" : '') . '.');
    redirect('/whatsapp');
}

/* ---------------- Coach area ---------------- */

function wa_coach_me(): ?array
{
    if (function_exists('sesscat_coach_require')) {
        sesscat_coach_require(true);
    }
    $me = function_exists('coach_me') ? coach_me() : null;
    if (!is_array($me)) {
        return null;
    }
    $id = (int) ($me['id'] ?? $me['staff_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $me['id'] = $id;
    if (empty($me['name'])) {
        $me['name'] = (string) (Db::value('SELECT name FROM staff WHERE id = ?', [$id]) ?: 'Coach');
    }
    return $me;
}

function wa_coach_token(int $staffId): string
{
    return hash_hmac('sha256', 'wa-coach-' . $staffId, wa_secret());
}

function wa_coach_page(): void
{
    wa_ready();
    $me = wa_coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    $allowed = in_array((int) $me['id'], wa_coach_ids(), true);
    $run = $allowed ? wa_run() : null;
    $opt = wa_options();
    $board = $run ? wa_board($run, $opt) : null;
    $title = 'WhatsApp groups';
    $mode = 'coach';
    $token = wa_coach_token((int) $me['id']);
    header('Cache-Control: no-store');
    require APP_ROOT . '/views/whatsapp/coach.php';
}

function wa_coach_tick(): void
{
    wa_ready();
    $me = wa_coach_me();
    if (!$me || !in_array((int) $me['id'], wa_coach_ids(), true)) {
        wa_wants_json() ? wa_json(['ok' => false, 'error' => 'Not open to you'], 403) : redirect('/coach/me');
    }
    if (!hash_equals(wa_coach_token((int) $me['id']), (string) input('_wa', ''))) {
        wa_wants_json() ? wa_json(['ok' => false, 'error' => 'Please reload the page'], 400) : redirect('/coach/whatsapp');
    }
    $res = wa_tick_set((int) input('run'), (int) input('family'), (int) input('programme'),
        (string) input('done', '') === '1', (string) ($me['name'] ?? 'Coach'), null);
    if (wa_wants_json()) {
        wa_json($res, $res['ok'] ? 200 : 404);
    }
    redirect('/coach/whatsapp' . wa_back_query());
}
