<?php
declare(strict_types=1);

/*
 * Session catalogue.
 * Staff build coaching sessions under /plans (topics, age groups, stages with pitch diagrams).
 * Coaches read published sessions on their phones under /coach, unlocked with a shared PIN.
 * Tables: session_topics, coaching_sessions, session_stages (migration 033).
 */

const SESSCAT_ITEM_TYPES = ['p', 'ball', 'gate', 'cone', 'box', 'goal', 'mannequin', 'spot', 'pass', 'run', 'dribble', 'text', 'line'];
const SESSCAT_COLOURS = ['red', 'white', 'yellow', 'blue', 'orange'];
const SESSCAT_PIN_COOKIE = 'coach_pass';
const SESSCAT_PIN_DAYS = 365;

/* ---------- Shared helpers ---------- */

/** Age groups for sessions: the same bands as the Classes page. */
function sesscat_ages(): array
{
    return defined('AGE_GROUPS') ? AGE_GROUPS : [
        'nino' => ['label' => 'Nino', 'ages' => '4–6'],
        'super' => ['label' => 'Super', 'ages' => '7–9'],
        'mini' => ['label' => 'Mini', 'ages' => '10–12'],
        'maestros' => ['label' => 'Maestros', 'ages' => '12+'],
    ];
}

function sesscat_age_list(?string $csv): array
{
    $ages = sesscat_ages();
    return array_values(array_filter(array_map('trim', explode(',', (string) $csv)), fn($a) => isset($ages[$a])));
}

function sesscat_age_labels(?string $csv): string
{
    $ages = sesscat_ages();
    return implode(', ', array_map(fn($a) => $ages[$a]['label'], sesscat_age_list($csv)));
}

/** Staff who can edit sessions (anyone logged in except coach logins). */
function sesscat_require_editor(): void
{
    Auth::require();
    if ((Auth::user()['role'] ?? '') === 'coach') {
        redirect('/coach');
    }
}

/** Paris 2027 plans are only for logins with Paris access (7 Nov 2026). */
function sesscat_paris_hidden(): bool
{
    return !(function_exists('paris_can') && paris_can());
}

function sesscat_paris_guard(int $id): void
{
    if (sesscat_paris_hidden() && function_exists('paris_is_plan')) {
        $t = Db::value('SELECT topic_id FROM coaching_sessions WHERE id = ?', [$id]);
        if (paris_is_plan($t ? (int) $t : null)) {
            not_found();
        }
    }
}

/** Extra topics (migration 049): a session can also show in other topics, e.g. 1v1s. */
function sesscat_links_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $ok = (bool) Db::value("SHOW TABLES LIKE 'session_topic_links'");
        } catch (Throwable $e) {
            $ok = false;
        }
    }
    return $ok;
}

function sesscat_also_ids(int $sessionId): array
{
    if (!$sessionId || !sesscat_links_ready()) {
        return [];
    }
    return array_map('intval', array_column(Db::all('SELECT topic_id FROM session_topic_links WHERE session_id = ?', [$sessionId]), 'topic_id'));
}

function sesscat_topics(): array
{
    $rows = Db::all('SELECT t.*, (SELECT COUNT(*) FROM coaching_sessions s WHERE s.topic_id = t.id) AS sessions,
        (SELECT COUNT(*) FROM coaching_sessions s WHERE s.topic_id = t.id AND s.status = \'published\') AS published
        FROM session_topics t ORDER BY t.sort_order, t.name');
    if (sesscat_paris_hidden()) {
        $rows = array_values(array_filter($rows, fn($t) => ($t['kind'] ?? '') !== 'paris'));
    }
    return $rows;
}

function sesscat_topic_id(string $name): ?int
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 80);
    if ($name === '') {
        return null;
    }
    $id = Db::value('SELECT id FROM session_topics WHERE name = ?', [$name]);
    if ($id) {
        return (int) $id;
    }
    $sort = (int) Db::value('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM session_topics');
    return Db::insert('session_topics', ['name' => $name, 'sort_order' => $sort]);
}

function sesscat_str(mixed $v, int $max): string
{
    return mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);
}

/** Keep only the diagram data the pitch drawing understands. */
function sesscat_clean_diagram(mixed $d): array
{
    $out = ['pitch' => 'full', 'label' => '', 'items' => []];
    if (!is_array($d)) {
        return $out;
    }
    $out['pitch'] = in_array($d['pitch'] ?? 'full', ['full', 'area', 'none'], true) ? $d['pitch'] : 'full';
    if (is_array($d['rect'] ?? null) && count($d['rect']) === 4) {
        $out['rect'] = array_map(fn($v) => round(max(-10, min(130, (float) (is_numeric($v) ? $v : 0))), 2), array_values($d['rect']));
    }
    $out['label'] = sesscat_str($d['label'] ?? '', 60);
    $n = fn($v, float $min, float $max): float => round(max($min, min($max, (float) (is_numeric($v) ? $v : 0))), 2);
    foreach (array_slice(is_array($d['items'] ?? null) ? $d['items'] : [], 0, 250) as $it) {
        $t = is_array($it) ? ($it['t'] ?? '') : '';
        if (!in_array($t, SESSCAT_ITEM_TYPES, true)) {
            continue;
        }
        $c = ['t' => $t];
        if (in_array($t, ['pass', 'run', 'dribble', 'line'], true)) {
            $pts = [];
            foreach (array_slice(is_array($it['pts'] ?? null) ? $it['pts'] : [], 0, 30) as $p) {
                if (is_array($p) && count($p) >= 2) {
                    $pts[] = [$n($p[0], -10, 130), $n($p[1], -10, 90)];
                }
            }
            if (count($pts) < 2) {
                continue;
            }
            $c['pts'] = $pts;
        } else {
            $c['x'] = $n($it['x'] ?? 0, -10, 130);
            $c['y'] = $n($it['y'] ?? 0, -10, 90);
        }
        if ($t === 'p') {
            $c['team'] = in_array($it['team'] ?? '', ['a', 'd', 'n'], true) ? $it['team'] : 'a';
            $c['label'] = sesscat_str($it['label'] ?? '', 4);
        }
        if ($t === 'text') {
            $c['label'] = sesscat_str($it['label'] ?? '', 40);
        }
        if ($t === 'line') {
            $c['dash'] = !empty($it['dash']);
        }
        if (in_array($t, ['gate', 'cone', 'box', 'text', 'line', 'mannequin', 'spot'], true)) {
            $def = ['gate' => 'white', 'cone' => 'orange', 'box' => 'blue', 'text' => 'white', 'line' => 'white', 'mannequin' => 'yellow', 'spot' => 'white'][$t];
            $c['c'] = in_array($it['c'] ?? '', SESSCAT_COLOURS, true) ? $it['c'] : $def;
        }
        if (in_array($t, ['gate', 'goal'], true) || ($t === 'box' && !empty($it['r']))) {
            $c['r'] = ((int) ($it['r'] ?? 0)) % 360;
        }
        if ($t === 'box' && in_array($it['shape'] ?? '', ['circle', 'semi'], true)) {
            $c['shape'] = $it['shape'];
        }
        if ($t === 'box') {
            $c['w'] = $n($it['w'] ?? 10, 1, 130);
            $c['h'] = $n($it['h'] ?? 10, 1, 90);
            $c['label'] = sesscat_str($it['label'] ?? '', 30);
        }
        $out['items'][] = $c;
    }
    return $out;
}

function sesscat_clean_stage(mixed $s): ?array
{
    if (!is_array($s)) {
        return null;
    }
    $q = $s['questions'] ?? [];
    if (is_string($q)) {
        $q = preg_split('/\R/u', $q);
    }
    $questions = array_values(array_filter(array_map(fn($x) => sesscat_str(trim((string) (is_scalar($x) ? $x : ''), " \t\"“”"), 200), array_slice(is_array($q) ? $q : [], 0, 8))));
    if (is_array($s['diagram'] ?? null) && isset($s['diagram']['tcm'])) {
        $s['diagram'] = sesscat_tcm_diagram((int) $s['diagram']['tcm']) ?? ['pitch' => 'none', 'items' => []];
    }
    $stage = [
        'title' => sesscat_str($s['title'] ?? '', 120),
        'word' => sesscat_str($s['word'] ?? '', 40),
        'minutes' => is_numeric($s['minutes'] ?? null) ? max(0, min(240, (int) $s['minutes'])) : null,
        'description' => sesscat_str($s['description'] ?? '', 3000),
        'cue' => sesscat_str($s['cue'] ?? '', 1500),
        'questions' => $questions,
        'diagram' => sesscat_clean_diagram($s['diagram'] ?? null),
    ];
    return $stage['title'] === '' && $stage['description'] === '' && !$stage['diagram']['items'] ? null : $stage;
}

function sesscat_stages(int $sessionId): array
{
    $rows = Db::all('SELECT * FROM session_stages WHERE session_id = ? ORDER BY position, id', [$sessionId]);
    return array_map(fn($r) => [
        'title' => $r['title'],
        'word' => (string) $r['word'],
        'minutes' => $r['minutes'] !== null ? (int) $r['minutes'] : null,
        'description' => (string) $r['description'],
        'cue' => (string) $r['cue'],
        'questions' => array_values(array_filter(explode("\n", (string) $r['questions']))),
        'diagram' => json_decode((string) $r['diagram'], true) ?: ['pitch' => 'full', 'label' => '', 'items' => []],
    ], $rows);
}

function sesscat_save_stages(int $sessionId, array $stages): void
{
    Db::run('DELETE FROM session_stages WHERE session_id = ?', [$sessionId]);
    foreach (array_values($stages) as $i => $s) {
        Db::insert('session_stages', [
            'session_id' => $sessionId,
            'position' => $i + 1,
            'title' => $s['title'] !== '' ? $s['title'] : 'Stage ' . ($i + 1),
            'word' => $s['word'] ?: null,
            'minutes' => $s['minutes'],
            'description' => $s['description'] ?: null,
            'cue' => $s['cue'] ?: null,
            'questions' => $s['questions'] ? implode("\n", $s['questions']) : null,
            'diagram' => json_encode($s['diagram'], JSON_UNESCAPED_UNICODE),
        ]);
    }
}

/** JSON safe to print inside <script type="application/json">. */
function sesscat_json(mixed $v): string
{
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

/** A session (row + stages) in the same shape the import uses. */
function sesscat_export_data(array $s): array
{
    return [
        'topic' => (string) Db::value('SELECT name FROM session_topics WHERE id = ?', [$s['topic_id']]),
        'age_groups' => sesscat_age_list($s['age_groups']),
        'title' => $s['title'],
        'subtitle' => (string) $s['subtitle'],
        'ages' => (string) $s['ages_label'],
        'minutes' => $s['minutes'] !== null ? (int) $s['minutes'] : null,
        'players' => (string) $s['players'],
        'area' => (string) $s['area'],
        'equipment' => (string) $s['equipment'],
        'summary' => (string) $s['summary'],
        'video_url' => (string) ($s['video_url'] ?? ''),
        'status' => $s['status'],
        'stages' => sesscat_stages((int) $s['id']),
    ];
}

/** Clean one session from a form or an import. Returns [fields, stages, errors]. */
function sesscat_clean_session(array $d): array
{
    $errors = [];
    $ages = $d['age_groups'] ?? [];
    if (is_string($ages)) {
        $ages = preg_split('/[\s,]+/', strtolower($ages));
    }
    $ages = array_values(array_intersect(array_keys(sesscat_ages()), array_map(fn($a) => strtolower(trim((string) $a)), is_array($ages) ? $ages : [])));
    $fields = [
        'title' => sesscat_str($d['title'] ?? '', 150),
        'subtitle' => sesscat_str($d['subtitle'] ?? '', 150) ?: null,
        'age_groups' => implode(',', $ages),
        'ages_label' => sesscat_str($d['ages'] ?? '', 40) ?: null,
        'minutes' => is_numeric($d['minutes'] ?? null) ? max(0, min(600, (int) $d['minutes'])) : null,
        'players' => sesscat_str($d['players'] ?? '', 40) ?: null,
        'area' => sesscat_str($d['area'] ?? '', 60) ?: null,
        'equipment' => sesscat_str($d['equipment'] ?? '', 255) ?: null,
        'summary' => sesscat_str($d['summary'] ?? '', 3000) ?: null,
        'video_url' => tg_clean_video($d['video_url'] ?? null),
        'status' => ($d['status'] ?? '') === 'published' ? 'published' : 'draft',
    ];
    $stages = [];
    foreach (array_slice(is_array($d['stages'] ?? null) ? $d['stages'] : [], 0, 20) as $s) {
        if ($c = sesscat_clean_stage($s)) {
            $stages[] = $c;
        }
    }
    if ($fields['title'] === '') {
        $errors[] = 'Give the session a title.';
    }
    if (!$ages) {
        $errors[] = 'Pick at least one age group.';
    }
    if ($fields['status'] === 'published' && !$stages) {
        $errors[] = 'Add at least one stage before publishing.';
    }
    if ($fields['minutes'] === null && $stages) {
        $sum = array_sum(array_map(fn($s) => (int) $s['minutes'], $stages));
        $fields['minutes'] = $sum ?: null;
    }
    return [$fields, $stages, $errors];
}

/* ---------- Staff: catalogue ---------- */

function sessions_index(): void
{
    sesscat_require_editor();
    $topic = (int) input('topic', 0);
    $age = (string) input('age', '');
    $q = (string) input('q', '');
    $where = [];
    $params = [];
    if (sesscat_paris_hidden()) {
        $where[] = "(t.kind IS NULL OR t.kind <> 'paris')";
    }
    if ($topic) {
        $where[] = 's.topic_id = ?';
        $params[] = $topic;
    }
    if (isset(sesscat_ages()[$age])) {
        $where[] = 'FIND_IN_SET(?, s.age_groups)';
        $params[] = $age;
    } else {
        $age = '';
    }
    if ($q !== '') {
        $where[] = '(s.title LIKE ? OR s.subtitle LIKE ? OR s.summary LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
    }
    $rows = Db::all(
        'SELECT s.*, t.name AS topic_name, u.name AS updated_name,
            (SELECT COUNT(*) FROM session_stages st WHERE st.session_id = s.id) AS stage_count
         FROM coaching_sessions s LEFT JOIN session_topics t ON t.id = s.topic_id LEFT JOIN users u ON u.id = s.updated_by'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY t.sort_order, t.name, s.title',
        $params
    );
    $ageCounts = [];
    foreach (array_keys(sesscat_ages()) as $g) {
        $ageCounts[$g] = (int) Db::value('SELECT COUNT(*) FROM coaching_sessions WHERE FIND_IN_SET(?, age_groups)' . ($topic ? ' AND topic_id = ' . $topic : ''), [$g]);
    }
    $topics = sesscat_topics();
    $pinSet = (bool) Db::value("SELECT v FROM settings WHERE k = 'coach_pin_hash'");
    render('sessioncat/index', compact('rows', 'topics', 'topic', 'age', 'q', 'ageCounts', 'pinSet') + ['title' => 'Sessions']);
}

function sessions_new(): void
{
    sesscat_require_editor();
    $session = ['id' => null, 'topic_id' => (int) input('topic', 0) ?: null, 'title' => '', 'subtitle' => '', 'age_groups' => (string) input('age', ''),
        'ages_label' => '', 'minutes' => null, 'players' => '', 'area' => '', 'equipment' => '', 'summary' => '', 'status' => 'draft'];
    $stages = [['title' => 'Introduction', 'word' => '', 'minutes' => null, 'description' => '', 'cue' => '', 'questions' => [],
        'diagram' => ['pitch' => 'full', 'label' => '', 'items' => []]]];
    render('sessioncat/edit', ['session' => $session, 'stages' => $stages, 'topics' => sesscat_topics(), 'errors' => [], 'title' => 'New session']);
}

function sessions_edit(int $id): void
{
    sesscat_require_editor();
    sesscat_paris_guard($id);
    $session = Db::one('SELECT * FROM coaching_sessions WHERE id = ?', [$id]) ?? not_found();
    render('sessioncat/edit', ['session' => $session, 'stages' => sesscat_stages($id), 'topics' => sesscat_topics(), 'errors' => [], 'title' => 'Edit ' . $session['title']]);
}

function sessions_create(): void
{
    sesscat_save_form(null);
}

function sessions_update(int $id): void
{
    sesscat_save_form($id);
}

function sesscat_save_form(?int $id): void
{
    sesscat_require_editor();
    if ($id && !Db::value('SELECT id FROM coaching_sessions WHERE id = ?', [$id])) {
        not_found();
    }
    if ($id) {
        sesscat_paris_guard($id);
    }
    $stagesIn = json_decode((string) ($_POST['stages_json'] ?? ''), true);
    $data = [
        'title' => input('title'), 'subtitle' => input('subtitle'), 'age_groups' => $_POST['age_groups'] ?? [],
        'ages' => input('ages_label'), 'minutes' => input('minutes'), 'players' => input('players'), 'area' => input('area'),
        'equipment' => input('equipment'), 'summary' => input('summary'), 'video_url' => input('video_url'), 'status' => input('status'),
        'stages' => is_array($stagesIn) ? $stagesIn : [],
    ];
    [$fields, $stages, $errors] = sesscat_clean_session($data);
    $topicId = (int) input('topic_id', 0);
    $newTopic = (string) input('new_topic', '');
    if ($newTopic !== '') {
        $topicId = (int) sesscat_topic_id($newTopic);
    }
    $fields['topic_id'] = $topicId && Db::value('SELECT id FROM session_topics WHERE id = ?', [$topicId]) ? $topicId : null;
    if (!$fields['topic_id']) {
        $errors[] = 'Pick a topic (or type a new one).';
    }
    if ($errors) {
        $session = $fields + ['id' => $id];
        render('sessioncat/edit', ['session' => $session, 'stages' => $stages ?: (is_array($stagesIn) ? $stagesIn : []), 'topics' => sesscat_topics(), 'errors' => $errors, 'title' => $id ? 'Edit session' : 'New session']);
        return;
    }
    $fields['updated_by'] = Auth::id();
    if ($id) {
        $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fields)));
        Db::run("UPDATE coaching_sessions SET $sets WHERE id = ?", [...array_values($fields), $id]);
        audit('session_updated', null, $id, ['title' => $fields['title']]);
    } else {
        $fields['created_by'] = Auth::id();
        $id = Db::insert('coaching_sessions', $fields);
        audit('session_created', null, $id, ['title' => $fields['title']]);
    }
    sesscat_save_stages($id, $stages);
    if (sesscat_links_ready() && input('also_topics_present') === '1') {
        $also = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['also_topics'] ?? [])))));
        Db::run('DELETE FROM session_topic_links WHERE session_id = ?', [$id]);
        foreach ($also as $t) {
            if ($t !== (int) $fields['topic_id'] && Db::value('SELECT id FROM session_topics WHERE id = ?', [$t])) {
                Db::run('INSERT IGNORE INTO session_topic_links (session_id, topic_id) VALUES (?, ?)', [$id, $t]);
            }
        }
    }
    flash('Saved “' . $fields['title'] . '”' . ($fields['status'] === 'published' ? ' — coaches can see it.' : ' as a draft (coaches can\'t see it yet).'));
    redirect(input('then') === 'view' ? '/coach/sessions/' . $id : '/plans/' . $id . '/edit');
}

function sessions_copy(int $id): void
{
    sesscat_require_editor();
    sesscat_paris_guard($id);
    $s = Db::one('SELECT * FROM coaching_sessions WHERE id = ?', [$id]) ?? not_found();
    $stages = sesscat_stages($id);
    unset($s['id'], $s['created_at'], $s['updated_at']);
    $s['title'] = mb_substr('Copy of ' . $s['title'], 0, 150);
    $s['status'] = 'draft';
    $s['created_by'] = $s['updated_by'] = Auth::id();
    $new = Db::insert('coaching_sessions', $s);
    sesscat_save_stages($new, $stages);
    audit('session_copied', null, $new, ['from' => $id]);
    flash('Copied. Change the title and age groups, then save.');
    redirect('/plans/' . $new . '/edit');
}

function sessions_delete(int $id): void
{
    sesscat_require_editor();
    sesscat_paris_guard($id);
    $title = Db::value('SELECT title FROM coaching_sessions WHERE id = ?', [$id]) ?? not_found();
    Db::run('DELETE FROM coaching_sessions WHERE id = ?', [$id]);
    audit('session_deleted', null, $id, ['title' => $title]);
    flash("Deleted “{$title}”.");
    redirect('/plans');
}

/** Ticked sessions on the list: publish, unpublish, move topic, add/remove an age group, delete. */
function sessions_bulk(): void
{
    sesscat_require_editor();
    $back = (string) input('back', '');
    $back = '/plans' . (preg_match('/^[A-Za-z0-9_=&%+.\-]*$/', $back) && $back !== '' ? '?' . $back : '');
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    if (sesscat_paris_hidden() && function_exists('paris_is_plan')) {
        $ids = array_values(array_filter($ids, function ($i) {
            $t = Db::value('SELECT topic_id FROM coaching_sessions WHERE id = ?', [$i]);
            return !paris_is_plan($t ? (int) $t : null);
        }));
    }
    $action = (string) input('action', '');
    if (!$ids) {
        flash('Tick at least one session first.', 'bad');
        redirect($back);
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = Db::all("SELECT s.id, s.title, s.status, s.age_groups,
            (SELECT COUNT(*) FROM session_stages st WHERE st.session_id = s.id) AS stage_count
        FROM coaching_sessions s WHERE s.id IN ($in)", $ids);
    $uid = Auth::id();
    $done = 0;
    $skipped = [];
    switch ($action) {
        case 'publish':
        case 'draft':
            foreach ($rows as $r) {
                if ($action === 'publish' && !(int) $r['stage_count']) { $skipped[] = $r['title']; continue; }
                if ($r['status'] === ($action === 'publish' ? 'published' : 'draft')) continue;
                Db::run('UPDATE coaching_sessions SET status = ?, updated_by = ? WHERE id = ?', [$action === 'publish' ? 'published' : 'draft', $uid, $r['id']]);
                audit($action === 'publish' ? 'session_published' : 'session_unpublished', null, (int) $r['id'], ['title' => $r['title']]);
                $done++;
            }
            $msg = ($action === 'publish' ? 'Published ' : 'Moved to draft: ') . $done . ' session' . ($done === 1 ? '' : 's') . '.';
            if ($skipped) $msg .= ' Not published (no stages yet): ' . implode(', ', $skipped) . '.';
            flash($msg);
            break;
        case 'topic':
            $topicId = (int) input('topic_id', 0);
            $name = trim((string) input('new_topic', ''));
            if ($name !== '') $topicId = (int) sesscat_topic_id($name);
            $topicName = $topicId ? Db::value('SELECT name FROM session_topics WHERE id = ?', [$topicId]) : null;
            if (!$topicName) { flash('Choose a topic to move them to.', 'bad'); redirect($back); }
            foreach ($rows as $r) {
                Db::run('UPDATE coaching_sessions SET topic_id = ?, updated_by = ? WHERE id = ?', [$topicId, $uid, $r['id']]);
                audit('session_topic', null, (int) $r['id'], ['title' => $r['title'], 'topic' => $topicName]);
                $done++;
            }
            flash("Moved {$done} session" . ($done === 1 ? '' : 's') . " to {$topicName}.");
            break;
        case 'age_add':
        case 'age_remove':
            $g = (string) input('age_group', '');
            $ages = sesscat_ages();
            if (!isset($ages[$g])) { flash('Choose an age group.', 'bad'); redirect($back); }
            foreach ($rows as $r) {
                $list = sesscat_age_list($r['age_groups']);
                $new = $action === 'age_add' ? array_values(array_unique(array_merge($list, [$g]))) : array_values(array_diff($list, [$g]));
                $new = array_values(array_filter(array_keys($ages), fn($k) => in_array($k, $new, true)));
                if ($new === $list) continue;
                Db::run('UPDATE coaching_sessions SET age_groups = ?, updated_by = ? WHERE id = ?', [implode(',', $new), $uid, $r['id']]);
                audit('session_ages', null, (int) $r['id'], ['title' => $r['title'], 'ages' => implode(',', $new)]);
                $done++;
            }
            flash(($action === 'age_add' ? 'Added ' : 'Removed ') . $ages[$g]['label'] . ($action === 'age_add' ? ' to ' : ' from ') . $done . ' session' . ($done === 1 ? '' : 's') . '.');
            break;
        case 'delete':
            if (input('confirm_delete', '') !== 'DELETE') { flash('Type DELETE to confirm.', 'bad'); redirect($back); }
            foreach ($rows as $r) {
                Db::run('DELETE FROM coaching_sessions WHERE id = ?', [$r['id']]);
                audit('session_deleted', null, (int) $r['id'], ['title' => $r['title']]);
                $done++;
            }
            flash("Deleted {$done} session" . ($done === 1 ? '' : 's') . '.');
            break;
        default:
            flash('Choose what to do with the ticked sessions.', 'bad');
    }
    redirect($back);
}

function sessions_export(int $id): void
{
    sesscat_require_editor();
    sesscat_paris_guard($id);
    $s = Db::one('SELECT * FROM coaching_sessions WHERE id = ?', [$id]) ?? not_found();
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s['title'])), '-') ?: 'session';
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $slug . '.json"');
    echo json_encode([sesscat_export_data($s)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ---------- Staff: topics and coach PIN ---------- */

function sessions_topic_add(): void
{
    sesscat_require_editor();
    $id = sesscat_topic_id((string) input('name', ''));
    flash($id ? 'Topic added.' : 'Type a topic name.', $id ? 'ok' : 'bad');
    redirect('/plans');
}

function sessions_topic_update(int $id): void
{
    sesscat_require_editor();
    if (sesscat_paris_hidden() && Db::value("SELECT kind FROM session_topics WHERE id = ?", [$id]) === 'paris') {
        not_found();
    }
    $name = mb_substr(trim((string) input('name', '')), 0, 80);
    if ($name === '' || Db::value('SELECT id FROM session_topics WHERE name = ? AND id <> ?', [$name, $id])) {
        flash('That name is empty or already used.', 'bad');
        redirect('/plans');
    }
    Db::run('UPDATE session_topics SET name = ?, sort_order = ? WHERE id = ?', [$name, (int) input('sort_order', 0), $id]);
    flash('Topic saved.');
    redirect('/plans');
}

function sessions_topic_delete(int $id): void
{
    sesscat_require_editor();
    if (sesscat_paris_hidden() && Db::value("SELECT kind FROM session_topics WHERE id = ?", [$id]) === 'paris') {
        not_found();
    }
    if ((int) Db::value('SELECT COUNT(*) FROM coaching_sessions WHERE topic_id = ?', [$id]) > 0) {
        flash('Move or delete the sessions in this topic first.', 'bad');
        redirect('/plans');
    }
    Db::run('DELETE FROM session_topics WHERE id = ?', [$id]);
    flash('Topic deleted.');
    redirect('/plans');
}

function sessions_pin_save(): void
{
    sesscat_require_editor();
    $pin = preg_replace('/\D+/', '', (string) input('pin', ''));
    if (strlen($pin) < 4 || strlen($pin) > 8) {
        flash('The coach PIN must be 4 to 8 digits.', 'bad');
        redirect('/plans');
    }
    Db::run("INSERT INTO settings (k, v) VALUES ('coach_pin_hash', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [password_hash($pin, PASSWORD_DEFAULT)]);
    audit('coach_pin_changed');
    flash('Coach PIN saved. Coaches using the old PIN will be asked for the new one.');
    redirect('/plans');
}

/* ---------- Staff: bulk import (JSON) ---------- */

function sessions_import_page(): void
{
    sesscat_require_editor();
    render('sessioncat/import', ['title' => 'Import sessions', 'json' => '', 'preview' => null, 'errors' => []]);
}

function sessions_import_run(): void
{
    sesscat_require_editor();
    $json = (string) ($_POST['json'] ?? '');
    if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $json = (string) file_get_contents($_FILES['file']['tmp_name']);
    }
    $data = json_decode($json, true);
    if (is_array($data) && isset($data['sessions']) && is_array($data['sessions'])) {
        $data = $data['sessions'];
    } elseif (is_array($data) && isset($data['title'])) {
        $data = [$data];
    }
    if (!is_array($data) || !$data) {
        render('sessioncat/import', ['title' => 'Import sessions', 'json' => $json, 'preview' => null, 'errors' => ['That isn\'t valid session JSON: ' . json_last_error_msg()]]);
        return;
    }
    $preview = [];
    foreach (array_values($data) as $i => $d) {
        [$fields, $stages, $errors] = sesscat_clean_session(is_array($d) ? $d : []);
        $topic = sesscat_str(is_array($d) ? ($d['topic'] ?? '') : '', 80);
        if ($topic === '') {
            $errors[] = 'No topic.';
        }
        $preview[] = ['n' => $i + 1, 'fields' => $fields, 'stages' => $stages, 'topic' => $topic, 'errors' => $errors,
            'topic_kind' => is_array($d) && ($d['topic_kind'] ?? '') === 'technique' ? 'technique' : ''];
    }
    if (input('go') !== '1') {
        render('sessioncat/import', ['title' => 'Import sessions', 'json' => $json, 'preview' => $preview, 'errors' => []]);
        return;
    }
    $made = 0;
    foreach ($preview as $p) {
        if ($p['errors']) {
            continue;
        }
        $topicName = $p['topic'];
        if (($p['topic_kind'] ?? '') === 'technique' && Db::value("SELECT kind FROM session_topics WHERE name = ?", [$topicName]) === 'session') {
            $topicName = mb_substr($topicName, 0, 69) . ' Technique'; // keep guides out of an existing session topic
        }
        $f = $p['fields'] + ['topic_id' => sesscat_topic_id($topicName), 'created_by' => Auth::id(), 'updated_by' => Auth::id()];
        if (($p['topic_kind'] ?? '') === 'technique' && $f['topic_id'] && !Db::value("SELECT COUNT(*) FROM coaching_sessions WHERE topic_id = ? AND video_url IS NULL", [$f['topic_id']])) {
            Db::run("UPDATE session_topics SET kind = 'technique' WHERE id = ?", [$f['topic_id']]);
        }
        $id = Db::insert('coaching_sessions', $f);
        sesscat_save_stages($id, $p['stages']);
        $made++;
    }
    audit('sessions_imported', null, null, ['count' => $made]);
    flash("Imported $made session" . ($made === 1 ? '' : 's') . '.');
    redirect('/plans');
}

/* ---------- Bridge from The Coaching Manual (diagrams sent straight from the browser) ---------- */

function sesscat_tcm_diagram(int $id): ?array
{
    $raw = Db::value('SELECT data FROM tcm_diagrams WHERE tcm_id = ?', [$id]);
    return $raw ? json_decode((string) $raw, true) : null;
}

/** Staff page: returns the one-off key the diagram bridge uses (made on first use). */
function sessions_tcm_key(): void
{
    sesscat_require_editor();
    $key = (string) Db::value("SELECT v FROM settings WHERE k = 'tcm_bridge_key'");
    $set = preg_replace('/[^a-f0-9]/', '', (string) input('set', ''));
    if (strlen($set) >= 32) {
        $key = '';
        Db::run("DELETE FROM settings WHERE k = 'tcm_bridge_key'");
    }
    if ($key === '') {
        $key = strlen($set) >= 32 ? $set : bin2hex(random_bytes(24));
        Db::run("INSERT INTO settings (k, v) VALUES ('tcm_bridge_key', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$key]);
    }
    header('Content-Type: application/json');
    echo json_encode(['key' => $key, 'stored' => (int) Db::value('SELECT COUNT(*) FROM tcm_diagrams')]);
}

/** POST from app.thecoachingmanual.com: {"key": "...", "diagrams": {"210651": {pitch, rect, items}, ...}} */
function api_tcm_diagrams(): void
{
    header('Access-Control-Allow-Origin: https://app.thecoachingmanual.com');
    header('Content-Type: application/json');
    $in = json_decode((string) file_get_contents('php://input'), true);
    $key = (string) Db::value("SELECT v FROM settings WHERE k = 'tcm_bridge_key'");
    if ($key === '' || !is_array($in) || !hash_equals($key, (string) ($in['key'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['error' => 'bad key']);
        return;
    }
    $n = 0;
    foreach (array_slice(is_array($in['diagrams'] ?? null) ? $in['diagrams'] : [], 0, 400, true) as $id => $d) {
        $clean = sesscat_clean_diagram($d);
        Db::run('REPLACE INTO tcm_diagrams (tcm_id, data) VALUES (?, ?)', [(int) $id, json_encode($clean, JSON_UNESCAPED_UNICODE)]);
        $n++;
    }
    echo json_encode(['saved' => $n]);
}

/* ---------- Coaches: PIN-protected phone pages ---------- */

function sesscat_pin_hash(): ?string
{
    return Db::value("SELECT v FROM settings WHERE k = 'coach_pin_hash'") ?: null;
}

function sesscat_pass_value(string $hash, int $expires): string
{
    return $expires . '.' . hash_hmac('sha256', 'coach|' . $expires, $hash);
}

/** Staff logged in to Ops, or a coach with a valid PIN cookie. */
function sesscat_coach_ok(): bool
{
    if (Auth::user()) {
        return true;
    }
    $hash = sesscat_pin_hash();
    $c = (string) ($_COOKIE[SESSCAT_PIN_COOKIE] ?? '');
    if (!$hash || !str_contains($c, '.')) {
        return false;
    }
    $exp = (int) explode('.', $c, 2)[0];
    return $exp > time() && hash_equals(sesscat_pass_value($hash, $exp), $c);
}

function sesscat_coach_require(bool $personal = true): void
{
    if (!sesscat_coach_ok()) {
        redirect('/coach');
    }
    header('X-Robots-Tag: noindex');
    // 3 Nov 2026: coaches use their own PIN (My shifts sign-in) for the whole coach area, so their activity is recorded.
    // Office staff signed in to Ops can still look around without it.
    if ($personal && !Auth::user() && function_exists('coach_me')) {
        $me = coach_me();
        if (!$me) {
            redirect('/coach/me');
        }
        if (function_exists('coach_activity_log')) {
            coach_activity_log($me);
        }
        if (function_exists('onb_gate')) {
            onb_gate($me);
        }
    }
}

function sesscat_cookie(string $value, int $expires): void
{
    $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(SESSCAT_PIN_COOKIE, $value, ['expires' => $expires, 'path' => '/coach', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
}

function coach_home(): void
{
    if (!sesscat_coach_ok()) {
        render('sessioncat/coach_pin', ['title' => 'Coaching Lab', 'error' => null, 'noPin' => !sesscat_pin_hash()], 'layout/coach');
        return;
    }
    sesscat_coach_require();
    $age = (string) input('age', '');
    if (!isset(sesscat_ages()[$age])) {
        $age = '';
    }
    $topics = Db::all(
        "SELECT t.id, t.name, COUNT(s.id) AS n FROM session_topics t
         JOIN coaching_sessions s ON (s.topic_id = t.id" . (sesscat_links_ready() ? ' OR s.id IN (SELECT l.session_id FROM session_topic_links l WHERE l.topic_id = t.id)' : '') . ") AND s.status = 'published'" . ($age ? ' AND FIND_IN_SET(?, s.age_groups)' : '') . '
         WHERE t.kind = \'session\'
         GROUP BY t.id, t.name, t.sort_order ORDER BY t.sort_order, t.name',
        $age ? [$age] : []
    );
    $q = (string) input('q', '');
    $found = [];
    if ($q !== '') {
        $found = Db::all(
            "SELECT s.*, t.name AS topic_name, (SELECT COUNT(*) FROM session_stages st WHERE st.session_id = s.id) AS stage_count
             FROM coaching_sessions s LEFT JOIN session_topics t ON t.id = s.topic_id
             WHERE s.status = 'published' AND (t.kind IS NULL OR t.kind <> 'paris') AND (s.title LIKE ? OR s.subtitle LIKE ? OR s.summary LIKE ? OR t.name LIKE ?)
             ORDER BY s.title LIMIT 50",
            ["%$q%", "%$q%", "%$q%", "%$q%"]
        );
    }
    render('sessioncat/coach_home', compact('topics', 'age', 'q', 'found') + ['title' => 'Coaching Lab', 'coachTab' => 'sessions'], 'layout/coach');
}

function coach_unlock(): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $recent = (int) Db::value("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email = 'coach-pin' AND attempted_at > NOW() - INTERVAL 15 MINUTE", [$ip]);
    $hash = sesscat_pin_hash();
    $pin = preg_replace('/\D+/', '', (string) input('pin', ''));
    $error = null;
    if (!$hash) {
        $error = 'The coach PIN hasn\'t been set up yet. Ask the office.';
    } elseif ($recent >= 8) {
        $error = 'Too many tries. Wait 15 minutes and try again.';
    } elseif (!password_verify($pin, $hash)) {
        Db::insert('login_attempts', ['ip' => $ip, 'email' => 'coach-pin']);
        $error = 'That PIN isn\'t right.';
    }
    if ($error) {
        render('sessioncat/coach_pin', ['title' => 'Coaching Lab', 'error' => $error, 'noPin' => !$hash], 'layout/coach');
        return;
    }
    $exp = time() + SESSCAT_PIN_DAYS * 86400;
    sesscat_cookie(sesscat_pass_value($hash, $exp), $exp);
    redirect('/coach');
}

function coach_lock(): void
{
    sesscat_cookie('', time() - 3600);
    redirect('/coach');
}

function coach_topic(int $id): void
{
    sesscat_coach_require();
    $topic = Db::one('SELECT * FROM session_topics WHERE id = ?', [$id]) ?? not_found();
    if (($topic['kind'] ?? '') === 'paris') { // Paris 2027 plans live on the Paris tab, for the Paris roster only
        if (function_exists('paris_coach_allowed') && paris_coach_allowed()) {
            redirect('/coach/paris#plans');
        }
        not_found();
    }
    $age = (string) input('age', '');
    if (!isset(sesscat_ages()[$age])) {
        $age = '';
    }
    $rows = Db::all(
        "SELECT s.*, (SELECT COUNT(*) FROM session_stages st WHERE st.session_id = s.id) AS stage_count
         FROM coaching_sessions s WHERE (s.topic_id = ?" . (sesscat_links_ready() ? ' OR s.id IN (SELECT session_id FROM session_topic_links WHERE topic_id = ?)' : '') . ") AND s.status = 'published' ORDER BY s.title",
        sesscat_links_ready() ? [$id, $id] : [$id]
    );
    $byAge = [];
    foreach (sesscat_ages() as $k => $g) {
        if ($age && $age !== $k) {
            continue;
        }
        $list = array_values(array_filter($rows, fn($r) => in_array($k, sesscat_age_list($r['age_groups']), true)));
        if ($list) {
            $byAge[$k] = $list;
        }
    }
    render('sessioncat/coach_topic', compact('topic', 'age', 'byAge', 'rows') + ['title' => $topic['name'], 'coachTab' => ($topic['kind'] ?? '') === 'technique' ? 'technique' : 'sessions'], 'layout/coach');
}

function coach_session(int $id): void
{
    sesscat_coach_require();
    $s = Db::one('SELECT s.*, t.name AS topic_name FROM coaching_sessions s LEFT JOIN session_topics t ON t.id = s.topic_id WHERE s.id = ?', [$id]);
    if (!$s || ($s['status'] !== 'published' && !Auth::user())) {
        not_found();
    }
    if (function_exists('paris_is_plan') && paris_is_plan($s['topic_id'] !== null ? (int) $s['topic_id'] : null) && !paris_coach_allowed()) {
        not_found(); // Paris 2027 plans: Paris roster only
    }
    $stages = sesscat_stages($id);
    if (tg_is_technique_topic($s['topic_id'] !== null ? (int) $s['topic_id'] : null)) {
        render('techguide/guide', ['s' => $s, 'stages' => $stages, 'title' => $s['title'], 'age' => (string) input('age', ''), 'coachTab' => 'technique', 'videoId' => tg_video_id($s['video_url'] ?? '')], 'layout/coach');
        return;
    }
    render('sessioncat/coach_session', ['s' => $s, 'stages' => $stages, 'title' => $s['title'], 'age' => (string) input('age', ''), 'coachTab' => 'sessions'], 'layout/coach');
}

/* ---------- Printable session plan / PDF (21 Dec 2026) ---------- */

function sesscat_print_desc(string $text): string
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), fn($l) => $l !== ''));
    if (count($lines) < 2) {
        return '<p>' . e($text) . '</p>';
    }
    $out = '';
    $list = '';
    $close = function () use (&$out, &$list) {
        if ($list !== '') {
            $out .= '</' . $list . '>';
            $list = '';
        }
    };
    foreach ($lines as $line) {
        if (preg_match('/^(Set-up|Setup|How it works|Rules and scoring|Scoring|Make it easier|Make it harder|Coaching points|Watch for|Progression|Progressions|Rotation|Safety)\s*:\s*(.*)$/iu', $line, $m)) {
            $close();
            $out .= '<h4>' . e($m[1]) . '</h4>';
            if ($m[2] !== '') {
                $out .= '<p>' . e($m[2]) . '</p>';
            }
        } elseif (preg_match('/^(\d+)[.)]\s+(.*)$/u', $line, $m) || preg_match('/^[-•]\s+(.*)$/u', $line, $m)) {
            $want = count($m) === 3 ? 'ol' : 'ul';
            if ($list !== $want) {
                $close();
                $out .= '<' . $want . '>';
                $list = $want;
            }
            $out .= '<li>' . e(end($m)) . '</li>';
        } else {
            $close();
            $out .= '<p>' . e($line) . '</p>';
        }
    }
    $close();
    return $out;
}

function coach_session_print(int $id): void
{
    sesscat_coach_require();
    $s = Db::one('SELECT s.*, t.name AS topic_name FROM coaching_sessions s LEFT JOIN session_topics t ON t.id = s.topic_id WHERE s.id = ?', [$id]);
    if (!$s || ($s['status'] !== 'published' && !Auth::user())) {
        not_found();
    }
    if (function_exists('paris_is_plan') && paris_is_plan($s['topic_id'] !== null ? (int) $s['topic_id'] : null) && !paris_coach_allowed()) {
        not_found();
    }
    $stages = sesscat_stages($id);
    render('sessioncat/session_print', ['s' => $s, 'stages' => $stages, 'title' => $s['title']], 'layout/print');
}
