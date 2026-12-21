<?php
declare(strict_types=1);

/*
 * Programmes: named, ordered multi-week plans built from catalogue sessions (7 Nov 2026).
 * Staff build them under /plans/programmes. Coaches see them under /coach/programmes,
 * and each session shows a "Week 3 of 6" banner with previous/next links.
 * Tables: session_programmes, session_programme_items (migration 038).
 * The item position is the week order and is always saved as 1, 2, 3 ... with no gaps.
 */

/** False until migration 038 has run, so nothing breaks before the database update. */
function prog_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            Db::value('SELECT COUNT(*) FROM session_programmes');
            Db::value('SELECT COUNT(*) FROM session_programme_items');
            $ok = true;
        } catch (Throwable $e) {
            $ok = false;
        }
    }
    return $ok;
}

function prog_kinds(): array
{
    return ['programme' => 'Weekly programme (Week 1, 2, 3 ...)', 'series' => 'Guide series (Part 1, 2, 3 ...)'];
}

function prog_step_word(array $p): string
{
    return ($p['kind'] ?? 'programme') === 'series' ? 'Part' : 'Week';
}

/** Sessions in a programme, in week order. */
function prog_items(int $id): array
{
    return Db::all(
        'SELECT i.position, i.note, s.id, s.title, s.subtitle, s.age_groups, s.ages_label, s.minutes, s.status
         FROM session_programme_items i JOIN coaching_sessions s ON s.id = i.session_id
         WHERE i.programme_id = ? ORDER BY i.position',
        [$id]
    );
}

/** Age bands covered by a programme's sessions, in band order. */
function prog_age_list(array $items): array
{
    $have = [];
    foreach ($items as $it) {
        foreach (sesscat_age_list($it['age_groups']) as $g) {
            $have[$g] = true;
        }
    }
    return array_values(array_filter(array_keys(sesscat_ages()), fn($g) => isset($have[$g])));
}

/**
 * Programmes a session belongs to, with its week number and the previous/next sessions.
 * Coaches only see published programmes and published sessions; staff see drafts too.
 */
function prog_for_session(int $sessionId, int $onlyProgramme = 0): array
{
    if (!prog_ready()) {
        return [];
    }
    $staff = (bool) Auth::user();
    $progs = Db::all(
        'SELECT DISTINCT p.* FROM session_programmes p JOIN session_programme_items i ON i.programme_id = p.id
         WHERE i.session_id = ?' . ($staff ? '' : " AND p.status = 'published'")
        . ($onlyProgramme ? ' AND p.id = ' . $onlyProgramme : '') . ' ORDER BY p.sort_order, p.name',
        [$sessionId]
    );
    $out = [];
    foreach ($progs as $p) {
        $items = prog_items((int) $p['id']);
        $n = count($items);
        foreach ($items as $k => $it) {
            if ((int) $it['id'] !== $sessionId) {
                continue;
            }
            $find = function (int $j, int $step) use ($items, $n, $staff): ?array {
                for (; $j >= 0 && $j < $n; $j += $step) {
                    if ($staff || $items[$j]['status'] === 'published') {
                        return $items[$j];
                    }
                }
                return null;
            };
            $out[] = ['p' => $p, 'pos' => (int) $it['position'], 'total' => $n, 'note' => (string) ($it['note'] ?? ''),
                'prev' => $find($k - 1, -1), 'next' => $find($k + 1, 1)];
            break;
        }
    }
    return $out;
}

/* ---------- Staff: /plans/programmes ---------- */

function prog_require_ready(): void
{
    if (!prog_ready()) {
        flash('Programmes need the latest database update. Go to Admin > Database updates and run it.', 'bad');
        redirect('/plans');
    }
}

function programmes_index(): void
{
    sesscat_require_editor();
    prog_require_ready();
    $rows = Db::all(
        'SELECT p.*, (SELECT COUNT(*) FROM session_programme_items i WHERE i.programme_id = p.id) AS n
         FROM session_programmes p ORDER BY p.sort_order, p.name'
    );
    render('sessioncat/programmes', ['rows' => $rows, 'title' => 'Programmes']);
}

function programmes_create(): void
{
    sesscat_require_editor();
    prog_require_ready();
    $name = mb_substr(trim((string) input('name', '')), 0, 100);
    $kind = isset(prog_kinds()[(string) input('kind', '')]) ? (string) input('kind') : 'programme';
    if ($name === '' || Db::value('SELECT id FROM session_programmes WHERE name = ?', [$name])) {
        flash('That name is empty or already used.', 'bad');
        redirect('/plans/programmes');
    }
    $order = (int) Db::value('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM session_programmes');
    $id = Db::insert('session_programmes', ['name' => $name, 'kind' => $kind, 'sort_order' => $order, 'status' => 'draft']);
    flash('Programme added. Now add its sessions in week order.');
    redirect('/plans/programmes/' . $id);
}

function programmes_edit(int $id): void
{
    sesscat_require_editor();
    prog_require_ready();
    $p = Db::one('SELECT * FROM session_programmes WHERE id = ?', [$id]) ?? not_found();
    $items = prog_items($id);
    $sessions = Db::all(
        'SELECT s.id, s.title, s.subtitle, s.status, t.name AS topic_name FROM coaching_sessions s
         LEFT JOIN session_topics t ON t.id = s.topic_id ORDER BY t.sort_order, t.name, s.title'
    );
    render('sessioncat/programme_edit', ['p' => $p, 'items' => $items, 'sessions' => $sessions, 'title' => $p['name']]);
}

function programmes_update(int $id): void
{
    sesscat_require_editor();
    prog_require_ready();
    $p = Db::one('SELECT * FROM session_programmes WHERE id = ?', [$id]) ?? not_found();
    $name = mb_substr(trim((string) input('name', '')), 0, 100);
    if ($name === '' || Db::value('SELECT id FROM session_programmes WHERE name = ? AND id <> ?', [$name, $id])) {
        flash('That name is empty or already used.', 'bad');
        redirect('/plans/programmes/' . $id);
    }
    $kind = isset(prog_kinds()[(string) input('kind', '')]) ? (string) input('kind') : 'programme';
    $status = input('status', '') === 'published' ? 'published' : 'draft';
    $summary = trim((string) input('summary', ''));

    // Rows are ordered by their week number; rows with the same number keep their order on the page.
    // Decimals work for slotting one in, e.g. 2.5 goes between week 2 and week 3.
    $sess = (array) ($_POST['session'] ?? []);
    $pos = (array) ($_POST['pos'] ?? []);
    $note = (array) ($_POST['note'] ?? []);
    $valid = array_flip(array_map('intval', array_column(Db::all('SELECT id FROM coaching_sessions'), 'id')));
    $rows = [];
    foreach (array_values($sess) as $i => $sid) {
        $sid = (int) $sid;
        if ($sid <= 0 || !isset($valid[$sid])) {
            continue;
        }
        $w = trim((string) (array_values($pos)[$i] ?? ''));
        $rows[] = [
            'sid' => $sid,
            'w' => is_numeric($w) ? (float) $w : 100000 + $i,
            'i' => $i,
            'note' => mb_substr(trim((string) (array_values($note)[$i] ?? '')), 0, 150),
        ];
    }
    usort($rows, fn($a, $b) => [$a['w'], $a['i']] <=> [$b['w'], $b['i']]);

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run(
            'UPDATE session_programmes SET name = ?, kind = ?, summary = ?, status = ?, sort_order = ? WHERE id = ?',
            [$name, $kind, $summary !== '' ? $summary : null, $status, (int) input('sort_order', $p['sort_order']), $id]
        );
        Db::run('DELETE FROM session_programme_items WHERE programme_id = ?', [$id]);
        foreach ($rows as $k => $r) {
            Db::run(
                'INSERT INTO session_programme_items (programme_id, position, session_id, note) VALUES (?, ?, ?, ?)',
                [$id, $k + 1, $r['sid'], $r['note'] !== '' ? $r['note'] : null]
            );
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('Could not save the programme: ' . $e->getMessage(), 'bad');
        redirect('/plans/programmes/' . $id);
    }
    flash('Programme saved with ' . count($rows) . ' session' . (count($rows) === 1 ? '' : 's') . ' in order.');
    redirect(input('then', '') === 'view' ? '/coach/programmes/' . $id : '/plans/programmes/' . $id);
}

function programmes_delete(int $id): void
{
    sesscat_require_editor();
    prog_require_ready();
    Db::run('DELETE FROM session_programmes WHERE id = ?', [$id]);
    flash('Programme deleted. Its sessions are still in the catalogue.');
    redirect('/plans/programmes');
}

/* ---------- Coaches: /coach/programmes ---------- */

function coach_programmes(): void
{
    sesscat_coach_require();
    $rows = [];
    if (prog_ready()) {
        $staff = (bool) Auth::user();
        foreach (Db::all('SELECT * FROM session_programmes' . ($staff ? '' : " WHERE status = 'published'") . ' ORDER BY sort_order, name') as $p) {
            $items = array_values(array_filter(prog_items((int) $p['id']), fn($it) => $staff || $it['status'] === 'published'));
            if ($items) {
                $rows[] = $p + ['n' => count($items), 'bands' => prog_age_list($items)];
            }
        }
    }
    render('sessioncat/coach_programmes', ['rows' => $rows, 'title' => 'Programmes', 'coachTab' => 'programmes'], 'layout/coach');
}

function coach_programme(int $id): void
{
    sesscat_coach_require();
    if (!prog_ready()) {
        not_found();
    }
    $staff = (bool) Auth::user();
    $p = Db::one('SELECT * FROM session_programmes WHERE id = ?', [$id]);
    if (!$p || ($p['status'] !== 'published' && !$staff)) {
        not_found();
    }
    $items = prog_items($id);
    render('sessioncat/coach_programme', ['p' => $p, 'items' => $items, 'staff' => $staff, 'title' => $p['name'], 'coachTab' => 'programmes'], 'layout/coach');
}
