<?php
declare(strict_types=1);

/*
 * Player reports (26 Nov 2026): Matt's Player Report Builder v12, inside Ops, for a whole class at a time.
 *
 * Staff open a class's reports (from the class page or Player reports), score each child with the builder's form
 * (effort and attitude, then each topic's skills, observations, home challenge and a note), and see the report the
 * builder would make. The AI can rewrite the standard wording so it reads naturally (playerreports/ai.php); staff can
 * edit any part. Each report is read and marked checked, then the class's checked reports are released to parents.
 * Released reports are what the parent account will show. Nothing reaches parents until it's released.
 *
 * Names, age and pronouns come from Ops (date of birth; boy/girl gives he/she), so they're never typed twice.
 * Tables are made on first use, like stars.php. Wording, report model and PDF: playerreports/*.php (shared, PHP 7.4).
 */

require_once APP_ROOT . '/playerreports/model.php';
require_once APP_ROOT . '/playerreports/pdf.php';
require_once APP_ROOT . '/playerreports/ai.php';
require_once APP_ROOT . '/portal/pills.php';

function prp_tables(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS player_report_batches (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        programme_id INT UNSIGNED NOT NULL,
        label VARCHAR(120) NOT NULL,
        style VARCHAR(10) NOT NULL DEFAULT 'auto',
        topics VARCHAR(200) NOT NULL,
        report_date DATE NOT NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        released_at DATETIME NULL,
        released_by INT UNSIGNED NULL,
        UNIQUE KEY uq_prb_programme (programme_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS player_reports (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        batch_id INT UNSIGNED NOT NULL,
        child_id INT UNSIGNED NOT NULL,
        data MEDIUMTEXT NOT NULL,
        text MEDIUMTEXT NULL,
        text_source VARCHAR(10) NULL,
        text_hash CHAR(40) NULL,
        ai_model VARCHAR(60) NULL,
        ai_at DATETIME NULL,
        checked_at DATETIME NULL,
        checked_by INT UNSIGNED NULL,
        released_at DATETIME NULL,
        released_by INT UNSIGNED NULL,
        updated_by INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pr_batch_child (batch_id, child_id),
        KEY idx_pr_child (child_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/* ---------- labels and settings ---------- */

/** "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" → "Monday 4:30pm Mini Maestros": what parents see (no coach or pitch). */
function prp_class_label(array $p): string
{
    $name = (string) $p['name'];
    $day = '';
    foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
        if (stripos($name, $d) !== false || strcasecmp(substr((string) ($p['day_of_week'] ?? ''), 0, 3), substr($d, 0, 3)) === 0) {
            $day = $d;
            break;
        }
    }
    $time = '';
    if (preg_match('/\b(\d{1,2})[.:](\d{2})\b/', $name, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
        $h = (int) $m[1];
        $time = $h . ':' . $m[2] . (($h >= 8 && $h <= 11) ? 'am' : 'pm');
    }
    $map = ['NINO' => 'Niños', 'NINOS' => 'Niños', 'SUPER' => 'Super Niños', 'MINI' => 'Mini Maestros', 'MAESTRO' => 'Maestros', 'MAESTROS' => 'Maestros'];
    $groups = [];
    foreach (preg_split('/[^A-Za-z]+/', $name) as $w) {
        $w = strtoupper($w);
        if (isset($map[$w]) && !in_array($map[$w], $groups, true)) {
            $groups[] = $map[$w];
        }
    }
    $label = trim($day . ' ' . $time . ' ' . implode(' / ', $groups));
    return $label !== '' ? $label : trim((string) preg_replace('/\s*\(.*$/', '', $name));
}

/** "Sep–Dec 2026" for a class. */
function prp_term_label(array $p): string
{
    return pills_class_term((string) ($p['starts_on'] ?? ''), (string) $p['name'])[2];
}

function prp_batch(int $id): array
{
    prp_tables();
    $b = Db::one(
        'SELECT b.*, p.name AS class_name, p.day_of_week, p.starts_on, p.ends_on, p.status AS class_status
         FROM player_report_batches b JOIN programmes p ON p.id = b.programme_id WHERE b.id = ?',
        [$id]
    );
    if (!$b) {
        not_found();
    }
    return $b;
}

/** The class settings the report model uses. */
function prp_settings(array $b): array
{
    $topics = json_decode((string) $b['topics'], true);
    return rp_clean_class([
        'cls' => (string) $b['label'],
        'style' => (string) $b['style'],
        'topics' => is_array($topics) ? $topics : RP_TOPICS_DEFAULT,
        'date' => (string) $b['report_date'],
    ]);
}

function prp_age(?string $dob, string $on): int
{
    if (!$dob || str_starts_with($dob, '0000')) {
        return 0;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime($on))->y;
    } catch (Throwable) {
        return 0;
    }
}

/** Everyone the class's reports cover: children in the class now (not trials), plus anyone who already has a report. */
function prp_roster(array $b): array
{
    $rows = Db::all(
        "SELECT c.id, c.first_name, c.last_name, c.date_of_birth, c.gender, c.family_id,
                MAX(e.status = 'active' AND e.trial = 0) AS in_class, r.id AS report_id
         FROM children c
         LEFT JOIN enrolments e ON e.child_id = c.id AND e.programme_id = ?
         LEFT JOIN player_reports r ON r.child_id = c.id AND r.batch_id = ?
         WHERE (e.programme_id = ? AND e.status = 'active' AND e.trial = 0) OR r.id IS NOT NULL
         GROUP BY c.id, c.first_name, c.last_name, c.date_of_birth, c.gender, c.family_id, r.id
         ORDER BY c.first_name, c.last_name, c.id",
        [(int) $b['programme_id'], (int) $b['id'], (int) $b['programme_id']]
    );
    $reports = [];
    foreach (Db::all('SELECT * FROM player_reports WHERE batch_id = ?', [(int) $b['id']]) as $r) {
        $reports[(int) $r['child_id']] = $r;
    }
    foreach ($rows as &$row) {
        $row['report'] = $reports[(int) $row['id']] ?? null;
    }
    unset($row);
    return $rows;
}

/** The builder's player data for a child, with name, age and pronoun from Ops. */
function prp_player(array $child, ?array $report, array $settings): array
{
    $pl = $report ? rp_clean_player((array) json_decode((string) $report['data'], true)) : rp_fresh_player();
    $pl['profile']['fname'] = (string) $child['first_name'];
    $pl['profile']['lname'] = (string) $child['last_name'];
    $age = prp_age($child['date_of_birth'] ?? null, $settings['date']);
    if ($age > 0) {
        $pl['profile']['age'] = (string) $age;
    }
    if (!$report) {
        $pl['profile']['pronoun'] = ($child['gender'] ?? null) === 'M' ? 'he' : (($child['gender'] ?? null) === 'F' ? 'she' : 'they');
    }
    return $pl;
}

/** Changes to the scores or the class settings make AI-written text out of date. */
function prp_hash(array $pl, array $settings): string
{
    return sha1(json_encode([$pl, $settings['cls'], $settings['style'], $settings['topics']], JSON_UNESCAPED_UNICODE));
}

/** The report as parents would get it: the standard wording, with any AI-written or edited text over it. */
function prp_model(array $child, ?array $report, array $settings): array
{
    $pl = prp_player($child, $report, $settings);
    $m = rp_model($pl, $settings);
    $text = $report && $report['text'] ? json_decode((string) $report['text'], true) : null;
    return rp_apply_text($m, is_array($text) ? $text : null);
}

/** Where a report is up to, for the roster and the child's page. */
function prp_status(array $child, ?array $report, array $settings): array
{
    $pl = prp_player($child, $report, $settings);
    $scored = count(rp_scored_topics($pl, $settings));
    $stale = $report && $report['text'] && $report['text_hash'] !== prp_hash($pl, $settings);
    return [
        'scored' => $scored,
        'of' => count($settings['topics']),
        'wording' => !$report || !$report['text'] ? 'standard' : ($stale ? 'stale' : (string) $report['text_source']),
        'checked' => $report && $report['checked_at'],
        'released' => $report && $report['released_at'],
    ];
}

function prp_band_class(array $b): string
{
    return 'rb-' . (['Developing' => 1, 'Working on it' => 2, 'Good' => 3, 'Excellent' => 4][$b['l']] ?? 3);
}

/** Bar width class, rounded to 5% (Ops doesn't allow inline styles). */
function prp_width_class(float $pct): string
{
    return 'rw-' . (int) (round(max(0, min(100, $pct)) / 5) * 5);
}

function prp_ai_key(): string
{
    return trim(setting('prp_ai_key', ''));
}

function prp_ai_model(): string
{
    $m = trim(setting('prp_ai_model', ''));
    return $m !== '' ? $m : RP_AI_DEFAULT_MODEL;
}

function prp_put_setting(string $k, string $v): void
{
    Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

/** The child (must be in this class's reports). */
function prp_child(array $b, int $childId): array
{
    foreach (prp_roster($b) as $c) {
        if ((int) $c['id'] === $childId) {
            return $c;
        }
    }
    not_found();
}

function prp_wants_json(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch' || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

/* ---------- pages ---------- */

/** GET /player-reports : every class's reports, and classes still to start. */
function prp_index(): void
{
    Auth::require();
    prp_tables();
    $batches = Db::all(
        "SELECT b.*, p.name AS class_name, p.day_of_week, p.starts_on, p.status AS class_status,
                (SELECT COUNT(*) FROM player_reports r WHERE r.batch_id = b.id) AS n,
                (SELECT COUNT(*) FROM player_reports r WHERE r.batch_id = b.id AND r.checked_at IS NOT NULL) AS checked,
                (SELECT COUNT(*) FROM player_reports r WHERE r.batch_id = b.id AND r.released_at IS NOT NULL) AS released,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = b.programme_id AND e.status = 'active' AND e.trial = 0) AS in_class
         FROM player_report_batches b JOIN programmes p ON p.id = b.programme_id
         ORDER BY p.starts_on DESC, p.name"
    );
    $have = array_map(fn($b) => (int) $b['programme_id'], $batches);
    $cur = pills_term(date('Y-m-d'));
    $terms = [$cur[0] => true, pills_next_term($cur[0])[0] => true];
    $start = [];
    foreach (Db::all("SELECT p.id, p.name, p.day_of_week, p.starts_on, p.status,
                             (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active' AND e.trial = 0) AS in_class
                      FROM programmes p WHERE p.type = 'class' AND p.archived = 0 AND p.status IN ('live','pending') ORDER BY p.starts_on, p.name") as $p) {
        if (in_array((int) $p['id'], $have, true) || !pills_is_real_class((string) $p['name'])) {
            continue;
        }
        $t = pills_class_term((string) $p['starts_on'], (string) $p['name']);
        if (isset($terms[$t[0]])) {
            $p['term'] = $t[2];
            $p['term_start'] = $t[0];
            $p['label'] = prp_class_label($p);
            $start[] = $p;
        }
    }
    // This term first, then Monday to Sunday, earliest first
    $days = ['Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7];
    $key = function (array $p) use ($days): string {
        $d = 9;
        foreach ($days as $name => $n) {
            if (str_starts_with($p['label'], $name)) {
                $d = $n;
            }
        }
        $mins = preg_match('/(\d{1,2}):(\d{2})(am|pm)/', $p['label'], $m) ? ((int) $m[1] % 12 + ($m[3] === 'pm' ? 12 : 0)) * 60 + (int) $m[2] : 0;
        return $p['term_start'] . sprintf('|%d|%04d|', $d, $mins) . $p['label'];
    };
    usort($start, fn($a, $b) => strcmp($key($a), $key($b)));
    render('preports/index', [
        'title' => 'Player reports',
        'batches' => $batches,
        'start' => $start,
        'hasKey' => prp_ai_key() !== '',
        'model' => prp_ai_model(),
        'canAdmin' => Auth::isAdmin(),
    ]);
}

/** POST /player-reports/ai-settings (admins): the AI key and model. */
function prp_ai_settings_save(): void
{
    Auth::requireAdmin();
    $key = trim((string) input('key', ''));
    if (input('remove') === '1') {
        prp_put_setting('prp_ai_key', '');
        audit('player_reports_ai_key', null, null, ['removed' => true]);
        flash('AI key removed. Reports use the standard wording until a new key is added.');
    } elseif ($key !== '') {
        if (!preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $key)) {
            flash('That doesn\'t look like an AI key. Nothing was changed.', 'bad');
            redirect('/player-reports');
        }
        prp_put_setting('prp_ai_key', $key);
        audit('player_reports_ai_key', null, null, ['set' => true]);
        flash('AI key saved.');
    }
    $model = trim((string) input('model', ''));
    if ($model !== '' && preg_match('/^[a-z0-9.\-]{3,60}$/', $model)) {
        prp_put_setting('prp_ai_model', $model);
    }
    redirect('/player-reports');
}

/** GET /player-reports/class/{id} : the class's reports, or the form to start them. */
function prp_class_open(int $id): void
{
    Auth::require();
    prp_tables();
    $p = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    $bid = Db::value('SELECT id FROM player_report_batches WHERE programme_id = ?', [$id]);
    if ($bid) {
        redirect('/player-reports/' . (int) $bid);
    }
    render('preports/setup', [
        'title' => 'Start player reports',
        'class' => $p,
        'b' => ['label' => prp_class_label($p), 'style' => 'auto', 'topics' => json_encode(RP_TOPICS_DEFAULT), 'report_date' => date('Y-m-d')],
        'term' => prp_term_label($p),
        'inClass' => (int) Db::value("SELECT COUNT(*) FROM enrolments WHERE programme_id = ? AND status = 'active' AND trial = 0", [$id]),
    ]);
}

/** The settings form's values, checked. */
function prp_settings_input(): array
{
    $label = trim((string) input('label', ''));
    $style = (string) input('style', 'auto');
    $topics = array_values(array_intersect(RP_TOPICS, (array) ($_POST['topics'] ?? [])));
    $date = (string) input('report_date', date('Y-m-d'));
    return [
        'label' => mb_substr($label, 0, 120),
        'style' => in_array($style, RP_STYLES, true) ? $style : 'auto',
        'topics' => json_encode($topics ?: RP_TOPICS_DEFAULT),
        'report_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d'),
    ];
}

/** POST /player-reports/class/{id} : start the class's reports. */
function prp_class_create(int $id): void
{
    Auth::require();
    prp_tables();
    $p = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    $bid = Db::value('SELECT id FROM player_report_batches WHERE programme_id = ?', [$id]);
    if (!$bid) {
        $in = prp_settings_input();
        if ($in['label'] === '') {
            $in['label'] = prp_class_label($p);
        }
        $bid = Db::insert('player_report_batches', $in + ['programme_id' => $id, 'created_by' => Auth::id()]);
        audit('player_reports_start', 'programme', $id, ['batch' => $bid]);
    }
    redirect('/player-reports/' . (int) $bid);
}

/** GET /player-reports/{id} : the class: who's done, AI, release. */
function prp_batch_show(int $id): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $rows = [];
    foreach (prp_roster($b) as $c) {
        $c['status'] = prp_status($c, $c['report'], $settings);
        $c['age'] = prp_age($c['date_of_birth'], $settings['date']);
        $rows[] = $c;
    }
    $releasable = count(array_filter($rows, fn($r) => $r['status']['checked'] && !$r['status']['released'] && $r['status']['scored'] > 0));
    render('preports/batch', [
        'title' => 'Player reports · ' . $b['label'],
        'b' => $b,
        'settings' => $settings,
        'rows' => $rows,
        'term' => prp_term_label(['name' => $b['class_name'], 'starts_on' => $b['starts_on']]),
        'hasKey' => prp_ai_key() !== '',
        'releasable' => $releasable,
    ]);
}

/** POST /player-reports/{id}/settings */
function prp_batch_settings(int $id): void
{
    Auth::require();
    $b = prp_batch($id);
    $in = prp_settings_input();
    if ($in['label'] === '') {
        $in['label'] = (string) $b['label'];
    }
    Db::run('UPDATE player_report_batches SET label = ?, style = ?, topics = ?, report_date = ? WHERE id = ?', [$in['label'], $in['style'], $in['topics'], $in['report_date'], $id]);
    audit('player_reports_settings', 'programme', (int) $b['programme_id'], $in);
    flash('Report settings saved.');
    redirect('/player-reports/' . $id);
}

/** The roster around a child: [previous id, next id, position, count]. */
function prp_neighbours(array $b, int $childId): array
{
    $ids = array_map(fn($c) => (int) $c['id'], prp_roster($b));
    $i = array_search($childId, $ids, true);
    return [$i > 0 ? $ids[$i - 1] : null, $i !== false && $i < count($ids) - 1 ? $ids[$i + 1] : null, $i === false ? 0 : $i + 1, count($ids), $ids];
}

/** GET /player-reports/{id}/child/{cid} : the builder's scoring form for one child. */
function prp_report_form(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    $pl = prp_player($c, $c['report'], $settings);
    render('preports/form', [
        'title' => trim($c['first_name'] . ' ' . $c['last_name']) . ' · player report',
        'b' => $b,
        'settings' => $settings,
        'c' => $c,
        'pl' => $pl,
        'status' => prp_status($c, $c['report'], $settings),
        'nav' => prp_neighbours($b, $cid),
        'roster' => prp_roster($b),
        'hasDob' => prp_age($c['date_of_birth'], $settings['date']) > 0,
    ]);
}

/**
 * Reads the scoring form into the builder's player data. With JavaScript the skill boxes already show the result of
 * tapping a topic's level; without it, a changed level moves the skills the way the builder does, then any skill
 * changed by hand wins.
 */
function prp_form_input(array $old, array $settings, bool $hasDob): array
{
    $crit = RP_CRITERIA;
    $obs = RP_OBS;
    $pl = $old;
    $p = &$pl['profile'];
    $pron = (string) input('pronoun', $p['pronoun']);
    $p['pronoun'] = isset(RP_PRON[$pron]) ? $pron : 'they';
    if (!$hasDob) {
        $p['age'] = preg_replace('/\D/', '', mb_substr((string) input('age', ''), 0, 2));
    }
    // The position box is called "position": "pos[...]" is the What went well chips
    foreach (['pos' => ['position', RP_POSITIONS], 'strength' => ['strength', RP_STRENGTHS], 'goal' => ['goal', array_keys(RP_GOALS)]] as $k => [$field, $allowed]) {
        $v = input($field, '');
        $p[$k] = is_string($v) && in_array($v, $allowed, true) ? $v : '';
    }
    $p['personality'] = mb_substr(trim((string) input('personality', '')), 0, 300);
    unset($p);
    foreach (RP_EFFORT as $e) {
        $v = (int) ($_POST['effort'][$e['k']] ?? 0);
        if ($v >= 1 && $v <= 10) {
            $pl['effort'][$e['k']] = $v;
        }
    }
    $js = input('js') === '1';
    foreach ($settings['topics'] as $t) {
        $tp = $pl['topics'][$t];
        if (!empty($_POST['clear'][$t])) {
            $pl['topics'][$t] = rp_fresh_topic($t);
            continue;
        }
        $level = (string) ($_POST['level'][$t] ?? '');
        $posted = [];
        foreach ($crit[$t] as $cr) {
            $v = (int) ($_POST['skill'][$t][$cr['id']] ?? 0);
            if ($v >= 1 && $v <= 10) {
                $posted[$cr['id']] = $v;
            }
        }
        $lv = (int) $level;
        if ($js) {
            foreach ($posted as $k => $v) {
                $tp['scores'][$k] = $v;
            }
        } else {
            $avg = rp_round(rp_skill_avg($pl, $t));
            $before = $tp['scores'];
            if ($lv >= 1 && $lv <= 10 && (!$tp['touched'] || $lv !== $avg)) {
                $vals = array_values($tp['scores']);
                $same = count(array_unique($vals)) === 1;
                foreach ($tp['scores'] as $k => $v) {
                    $tp['scores'][$k] = ($tp['touched'] && !$same) ? max(1, min(10, $v + $lv - $avg)) : $lv;
                }
            }
            foreach ($posted as $k => $v) {
                if ($v !== (int) $before[$k]) {
                    $tp['scores'][$k] = $v;
                }
            }
        }
        $pick = function (string $key, string $src, int $max) use ($t, $obs): array {
            $out = [];
            foreach ((array) ($_POST[$key][$t] ?? []) as $i) {
                if (is_numeric($i) && isset($obs[$t][$src][(int) $i]) && !in_array((int) $i, $out, true)) {
                    $out[] = (int) $i;
                }
            }
            return array_slice($out, 0, $max);
        };
        $tp['pos'] = $pick('pos', 'positive', 3);
        $tp['imp'] = $pick('imp', 'improve', 2);
        $ch = (int) ($_POST['chal'][$t] ?? 3);
        $tp['challenge'] = isset(RP_CHALLENGES[$t][$ch]) ? $ch : 3;
        $tp['note'] = mb_substr(trim((string) ($_POST['note'][$t] ?? '')), 0, 400);
        $tp['touched'] = $tp['touched'] || ($lv >= 1 && $lv <= 10) || $tp['pos'] || $tp['imp'] || $tp['note'] !== '';
        $pl['topics'][$t] = $tp;
    }
    return rp_clean_player($pl);
}

/** POST /player-reports/{id}/child/{cid} : save the scores. */
function prp_report_save(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    $old = prp_player($c, $c['report'], $settings);
    $pl = prp_form_input($old, $settings, prp_age($c['date_of_birth'], $settings['date']) > 0);
    $store = $pl;
    unset($store['profile']['fname'], $store['profile']['lname']);
    $data = json_encode($store, JSON_UNESCAPED_UNICODE);
    if ($c['report']) {
        $oldStore = $old;
        unset($oldStore['profile']['fname'], $oldStore['profile']['lname']);
        $changed = $data !== json_encode($oldStore, JSON_UNESCAPED_UNICODE);
        Db::run('UPDATE player_reports SET data = ?, updated_by = ?' . ($changed ? ', checked_at = NULL, checked_by = NULL' : '') . ' WHERE id = ?', [$data, Auth::id(), (int) $c['report']['id']]);
    } else {
        Db::insert('player_reports', ['batch_id' => $id, 'child_id' => $cid, 'data' => $data, 'updated_by' => Auth::id()]);
    }
    audit('player_report_save', 'child', $cid, ['batch' => $id]);
    $go = (string) input('go', 'stay');
    [$prev, $next] = prp_neighbours($b, $cid);
    if ($go === 'next' && $next) {
        flash(trim((string) $c['first_name']) . ' saved.');
        redirect("/player-reports/$id/child/$next");
    }
    if ($go === 'report' || ($go === 'next' && !$next)) {
        flash(trim((string) $c['first_name']) . ' saved.' . ($go === 'next' ? ' That was the last child in the class.' : ''));
        redirect("/player-reports/$id/child/$cid/report");
    }
    flash(trim((string) $c['first_name']) . ' saved.');
    redirect("/player-reports/$id/child/$cid");
}

/** GET /player-reports/{id}/child/{cid}/report : the report as parents will see it, with AI, edit, check and PDF. */
function prp_report_view(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    render('preports/report', [
        'title' => trim($c['first_name'] . ' ' . $c['last_name']) . ' · player report',
        'b' => $b,
        'c' => $c,
        'm' => prp_model($c, $c['report'], $settings),
        'status' => prp_status($c, $c['report'], $settings),
        'nav' => prp_neighbours($b, $cid),
        'roster' => prp_roster($b),
        'hasKey' => prp_ai_key() !== '',
    ]);
}

/** POST /player-reports/{id}/child/{cid}/ai : the AI rewrites the standard wording. Answers JSON for "Write all". */
function prp_report_ai(int $id, int $cid): void
{
    Auth::require();
    @set_time_limit(150);
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    $pl = prp_player($c, $c['report'], $settings);
    $m = rp_model($pl, $settings);
    $err = null;
    if (!$c['report'] || !$m['topics']) {
        $err = 'Score at least one topic first.';
    } else {
        [$text, $err] = rp_ai_write($pl, $m, prp_ai_key(), prp_ai_model());
    }
    if ($err === null) {
        Db::run(
            "UPDATE player_reports SET text = ?, text_source = 'ai', text_hash = ?, ai_model = ?, ai_at = NOW(), checked_at = NULL, checked_by = NULL, updated_by = ? WHERE id = ?",
            [json_encode($text, JSON_UNESCAPED_UNICODE), prp_hash($pl, $settings), prp_ai_model(), Auth::id(), (int) $c['report']['id']]
        );
        audit('player_report_ai', 'child', $cid, ['batch' => $id, 'model' => prp_ai_model()]);
    } else {
        error_log('player report AI, child ' . $cid . ': ' . $err);
    }
    if (prp_wants_json()) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $err === null, 'error' => $err]);
        exit;
    }
    flash($err === null ? 'Written with AI. Read it through, then mark it as checked.' : $err, $err === null ? 'ok' : 'bad');
    redirect("/player-reports/$id/child/$cid/report");
}

/** GET /player-reports/{id}/child/{cid}/text : edit the wording, part by part. */
function prp_text_form(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    if (!$c['report']) {
        redirect("/player-reports/$id/child/$cid");
    }
    $m = prp_model($c, $c['report'], $settings);
    render('preports/text', [
        'title' => 'Edit wording · ' . trim($c['first_name'] . ' ' . $c['last_name']),
        'b' => $b,
        'c' => $c,
        'm' => $m,
        'parts' => rp_ai_drafts($m),
        'status' => prp_status($c, $c['report'], $settings),
        'nav' => prp_neighbours($b, $cid),
        'roster' => prp_roster($b),
    ]);
}

/** POST /player-reports/{id}/child/{cid}/text : save edits, or go back to the standard wording. */
function prp_text_save(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    if (!$c['report']) {
        redirect("/player-reports/$id/child/$cid");
    }
    if (input('reset') === '1') {
        Db::run('UPDATE player_reports SET text = NULL, text_source = NULL, text_hash = NULL, checked_at = NULL, checked_by = NULL, updated_by = ? WHERE id = ?', [Auth::id(), (int) $c['report']['id']]);
        audit('player_report_text_reset', 'child', $cid, ['batch' => $id]);
        flash('Back to the standard wording.');
        redirect("/player-reports/$id/child/$cid/report");
    }
    $m = prp_model($c, $c['report'], $settings);
    $parts = rp_ai_drafts($m);
    $clip = fn($v) => mb_substr(trim((string) preg_replace("/[ \t]+/u", ' ', str_replace("\r", '', (string) $v))), 0, 2500);
    $text = ['intro' => $clip(input('intro', $parts['intro'])), 'effort' => $clip(input('effort', $parts['effort'])), 'topics' => [], 'final' => $clip(input('final', $parts['final']))];
    foreach ($parts['topics'] as $t => $labels) {
        foreach ($labels as $label => $v) {
            $text['topics'][$t][$label] = $clip($_POST['part'][$t][$label] ?? $v);
        }
    }
    $pl = prp_player($c, $c['report'], $settings);
    Db::run(
        "UPDATE player_reports SET text = ?, text_source = 'edited', text_hash = ?, checked_at = NULL, checked_by = NULL, updated_by = ? WHERE id = ?",
        [json_encode($text, JSON_UNESCAPED_UNICODE), prp_hash($pl, $settings), Auth::id(), (int) $c['report']['id']]
    );
    audit('player_report_text', 'child', $cid, ['batch' => $id]);
    flash('Wording saved. Read it through, then mark it as checked.');
    redirect("/player-reports/$id/child/$cid/report");
}

/** POST /player-reports/{id}/child/{cid}/check : checked (on=1) or not (on=0). */
function prp_report_check(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $c = prp_child($b, $cid);
    if ($c['report']) {
        $on = input('on') === '1';
        Db::run('UPDATE player_reports SET checked_at = ' . ($on ? 'NOW()' : 'NULL') . ', checked_by = ? WHERE id = ?', [$on ? Auth::id() : null, (int) $c['report']['id']]);
        audit($on ? 'player_report_checked' : 'player_report_unchecked', 'child', $cid, ['batch' => $id]);
        flash($on ? trim((string) $c['first_name']) . '\'s report is checked.' : 'Marked as not checked.');
    }
    [$prev, $next] = prp_neighbours($b, $cid);
    if (input('on') === '1' && input('go') === 'next' && $next) {
        redirect("/player-reports/$id/child/$next/report");
    }
    redirect("/player-reports/$id/child/$cid/report");
}

/** POST /player-reports/{id}/child/{cid}/release : one report to parents (on=1) or taken back (on=0). Must be checked. */
function prp_report_release(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $c = prp_child($b, $cid);
    $r = $c['report'];
    if ($r) {
        if (input('on') === '1') {
            if (!$r['checked_at']) {
                flash('Read the report and mark it as checked before it goes to parents.', 'bad');
            } else {
                Db::run('UPDATE player_reports SET released_at = NOW(), released_by = ? WHERE id = ?', [Auth::id(), (int) $r['id']]);
                audit('player_report_released', 'child', $cid, ['batch' => $id]);
                flash(trim((string) $c['first_name']) . '\'s report is released to their parents.');
            }
        } else {
            Db::run('UPDATE player_reports SET released_at = NULL, released_by = NULL WHERE id = ?', [(int) $r['id']]);
            audit('player_report_taken_back', 'child', $cid, ['batch' => $id]);
            flash('Taken back: parents can\'t see this report now.');
        }
    }
    redirect("/player-reports/$id/child/$cid/report");
}

/** POST /player-reports/{id}/release : every checked report in the class that isn't with parents yet. */
function prp_batch_release(int $id): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $n = 0;
    foreach (prp_roster($b) as $c) {
        $st = prp_status($c, $c['report'], $settings);
        if ($c['report'] && $st['checked'] && !$st['released'] && $st['scored'] > 0) {
            Db::run('UPDATE player_reports SET released_at = NOW(), released_by = ? WHERE id = ?', [Auth::id(), (int) $c['report']['id']]);
            $n++;
        }
    }
    if ($n) {
        Db::run('UPDATE player_report_batches SET released_at = COALESCE(released_at, NOW()), released_by = COALESCE(released_by, ?) WHERE id = ?', [Auth::id(), $id]);
        audit('player_reports_released', 'programme', (int) $b['programme_id'], ['batch' => $id, 'reports' => $n]);
    }
    flash($n ? $n . ' report' . ($n === 1 ? '' : 's') . ' released to parents.' : 'No checked reports waiting to be released.', $n ? 'ok' : 'bad');
    redirect('/player-reports/' . $id);
}

function prp_send_pdf(string $pdf, string $name): never
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (input('dl') === '1' ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store, private');
    echo $pdf;
    exit;
}

/** GET /player-reports/{id}/child/{cid}/pdf */
function prp_report_pdf(int $id, int $cid): void
{
    Auth::require();
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $c = prp_child($b, $cid);
    $m = prp_model($c, $c['report'], $settings);
    if (!$m['topics']) {
        flash('Score at least one topic first.', 'bad');
        redirect("/player-reports/$id/child/$cid");
    }
    prp_send_pdf(rp_pdf($m), rp_pdf_name($m, $settings['date']));
}

/** GET /player-reports/{id}/pdf : every scored report in the class in one PDF (?only=checked for checked ones). */
function prp_batch_pdf(int $id): void
{
    Auth::require();
    @set_time_limit(120);
    $b = prp_batch($id);
    $settings = prp_settings($b);
    $models = [];
    foreach (prp_roster($b) as $c) {
        if (input('only') === 'checked' && !($c['report']['checked_at'] ?? null)) {
            continue;
        }
        $m = prp_model($c, $c['report'], $settings);
        if ($m['topics']) {
            $models[] = $m;
        }
    }
    if (!$models) {
        flash('No scored reports to put in the PDF yet.', 'bad');
        redirect('/player-reports/' . $id);
    }
    $base = trim((string) preg_replace('/[^a-z0-9]+/i', '_', (string) $b['label']), '_') ?: 'Class';
    prp_send_pdf(rp_pdf_many($models, $b['label'] . ' player reports'), $base . '_Player_Reports_' . $settings['date'] . '.pdf');
}

/** GET /player-reports/crest.png : the builder's crest for the report previews (Ops only allows its own images). */
function prp_crest(): never
{
    Auth::require();
    header('Content-Type: image/png');
    header('Cache-Control: private, max-age=86400');
    echo rp_crest_png();
    exit;
}

/* ---------- on other Ops pages ---------- */

/** Button on the class page: "Player reports" with how far they've got. */
function prp_class_button(int $classId): string
{
    try {
        prp_tables();
        $b = Db::one(
            'SELECT b.id, (SELECT COUNT(*) FROM player_reports r WHERE r.batch_id = b.id AND r.checked_at IS NOT NULL) AS checked,
                    (SELECT COUNT(*) FROM player_reports r WHERE r.batch_id = b.id AND r.released_at IS NOT NULL) AS released
             FROM player_report_batches b WHERE b.programme_id = ?',
            [$classId]
        );
    } catch (Throwable $ex) {
        error_log('player reports button: ' . $ex->getMessage());
        return '';
    }
    $extra = $b ? ($b['released'] ? ' (' . (int) $b['released'] . ' with parents)' : ($b['checked'] ? ' (' . (int) $b['checked'] . ' checked)' : '')) : '';
    return '<a class="btn" href="/player-reports/class/' . $classId . '" title="Score each child and make their player development report">Player reports' . e($extra) . '</a>';
}

/** Card on the child's page: their reports. */
function prp_child_card(int $childId): string
{
    try {
        prp_tables();
        $rows = Db::all(
            'SELECT r.*, b.id AS bid, b.label, b.report_date, b.style, b.topics, p.name AS class_name, p.starts_on
             FROM player_reports r JOIN player_report_batches b ON b.id = r.batch_id JOIN programmes p ON p.id = b.programme_id
             WHERE r.child_id = ? ORDER BY b.report_date DESC',
            [$childId]
        );
    } catch (Throwable $ex) {
        error_log('player reports card: ' . $ex->getMessage());
        return '';
    }
    if (!$rows) {
        return '';
    }
    $child = Db::one('SELECT id, first_name, last_name, date_of_birth, gender FROM children WHERE id = ?', [$childId]);
    $h = '<section class="card"><h2>Player reports</h2><table class="list"><tbody>';
    foreach ($rows as $r) {
        $st = prp_status($child, $r, prp_settings($r));
        $badge = $st['released'] ? '<span class="badge good">With parents</span>' : ($st['checked'] ? '<span class="badge warn">Checked, not released</span>' : '<span class="badge">Draft</span>');
        $h .= '<tr><td><a href="/player-reports/' . (int) $r['bid'] . '/child/' . $childId . '/report">' . e($r['label']) . '</a> <span class="small muted">' . e(prp_term_label(['name' => $r['class_name'], 'starts_on' => $r['starts_on']])) . '</span></td>'
            . '<td>' . $badge . '</td><td class="num">' . ($st['scored'] ? '<a href="/player-reports/' . (int) $r['bid'] . '/child/' . $childId . '/pdf">PDF</a>' : '') . '</td></tr>';
    }
    return $h . '</tbody></table></section>';
}
