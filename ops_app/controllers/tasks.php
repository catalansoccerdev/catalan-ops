<?php
declare(strict_types=1);

/** The 6B task types still in use (19 Oct 2026). Admins can change the list on the Tasks page. */
const TASK_TYPES_DEFAULT = [
    'Lapsed Member', 'Waiting List Deferred', 'DD CHASE SIGN UP', 'Credits', 'DD CXL PAID', 'UNPAID/PART PAID QUERY',
    'Waiting List Availability', 'Swap Management', 'NO ACTIVATION', 'Audit Signup', 'Meeting', 'Errors',
    'PROCESS ACCOUNT', 'CXL DD / UNPAID', 'Admin', 'Whatsapp', 'Retention',
];

/** The task_types table (made on first use and filled with the 6B types). */
function task_types_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS task_types (name VARCHAR(60) NOT NULL PRIMARY KEY, sort INT NOT NULL DEFAULT 0)
             ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!(int) Db::value('SELECT COUNT(*) FROM task_types')) {
        foreach (TASK_TYPES_DEFAULT as $i => $n) {
            Db::run('INSERT IGNORE INTO task_types (name, sort) VALUES (?, ?)', [$n, $i]);
        }
    }
    $ready = true;
}

/** Task types: the saved list, plus any type that still has open tasks (e.g. boards Ops makes itself). */
function task_types(bool $withOpen = true): array
{
    task_types_table();
    $types = array_column(Db::all('SELECT name FROM task_types ORDER BY sort, name'), 'name');
    if ($withOpen) {
        foreach (Db::all('SELECT DISTINCT board FROM tasks WHERE done_at IS NULL ORDER BY board') as $b) {
            if (!in_array($b['board'], $types, true)) {
                $types[] = $b['board'];
            }
        }
    }
    return $types;
}

function tasks_index(): void
{
    Auth::require();
    $board = (string) input('board', '');
    $who = (string) input('who', '');
    $show = (string) input('show', 'open');
    // 23 Nov 2026: the Retention board shows everyone on one page, sorted by priority (retention.php)
    [$offset, $per, $page] = paging($board === 'Retention' && $show !== 'done' ? 500 : 100);

    $where = [$show === 'done' ? 't.done_at IS NOT NULL' : 't.done_at IS NULL'];
    $params = [];
    if ($board !== '') {
        $where[] = 't.board = ?';
        $params[] = $board;
    }
    if ($who === 'me') {
        $where[] = 't.assigned_to = ?';
        $params[] = Auth::id();
    } elseif ($who !== '') {
        $where[] = '(u.name = ? OR t.assignee_name = ?)';
        array_push($params, $who, $who);
    }
    if ($show === 'overdue') {
        $where[] = 't.due_on < CURDATE()';
    }
    $whereSql = implode(' AND ', $where);
    $order = $show === 'done' ? 't.done_at DESC' : 't.board, t.due_on IS NULL, t.due_on, t.id';
    $total = (int) Db::value("SELECT COUNT(*) FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to WHERE $whereSql", $params);
    // The customer each task is about: the family, or the child and their family.
    $rows = Db::all(
        "SELECT t.*, COALESCE(u.name, t.assignee_name) AS assignee,
                COALESCE(fr.id, fc.id) AS cust_family_id, COALESCE(fr.name, fc.name) AS cust_family,
                COALESCE(fr.legacy_id, fc.legacy_id) AS cust_cs,
                ch.id AS cust_child_id, TRIM(CONCAT(ch.first_name, ' ', COALESCE(ch.last_name, ''))) AS cust_child,
                pr.id AS cust_programme_id, pr.name AS cust_programme
         FROM tasks t
         LEFT JOIN users u ON u.id = t.assigned_to
         LEFT JOIN families fr ON t.related_type = 'family' AND fr.id = t.related_id
         LEFT JOIN children ch ON t.related_type = 'child' AND ch.id = t.related_id
         LEFT JOIN families fc ON fc.id = ch.family_id
         LEFT JOIN programmes pr ON t.related_type = 'programme' AND pr.id = t.related_id
         WHERE $whereSql ORDER BY $order LIMIT $per OFFSET $offset",
        $params
    );
    if ($board === 'Retention' && $show !== 'done' && function_exists('ret_sort')) {
        $rows = ret_sort($rows);
    }
    // Breakdown of open tasks by type
    $counts = [];
    foreach (Db::all(
        "SELECT board, COUNT(*) AS n, SUM(due_on < CURDATE()) AS overdue, SUM(due_on = CURDATE()) AS today
         FROM tasks WHERE done_at IS NULL GROUP BY board"
    ) as $c) {
        $counts[$c['board']] = $c;
    }
    $types = task_types();
    $breakdown = [];
    foreach ($types as $tp) {
        $breakdown[] = ['board' => $tp, 'n' => (int) ($counts[$tp]['n'] ?? 0), 'overdue' => (int) ($counts[$tp]['overdue'] ?? 0), 'today' => (int) ($counts[$tp]['today'] ?? 0)];
    }
    usort($breakdown, fn($a, $b) => [$b['n'] > 0, $b['n']] <=> [$a['n'] > 0, $a['n']]);
    $openTotal = array_sum(array_column($breakdown, 'n'));
    $users = Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name');
    $savedTypes = task_types(false);

    render('tasks/index', compact('rows', 'total', 'per', 'page', 'board', 'who', 'show', 'breakdown', 'openTotal', 'types', 'savedTypes', 'users') + ['title' => 'Tasks']);
}

function tasks_create(): void
{
    Auth::require();
    $title = (string) input('title', '');
    $back = (string) input('back', '/tasks') ?: '/tasks';
    if (!str_starts_with($back, '/')) {
        $back = '/tasks';
    }
    if ($title === '') {
        flash('Write what the task is.', 'bad');
        redirect($back);
    }
    $due = (string) input('due_on', '');
    $relatedType = (string) input('related_type', '');
    $relatedId = (int) input('related_id', 0);
    // A customer can be picked by CS number (or #Ops number) on the Tasks page.
    $cs = trim((string) input('customer', ''));
    if ($cs !== '') {
        $fid = preg_match('/^#\s*(\d+)$/', $cs, $m)
            ? (int) Db::value('SELECT id FROM families WHERE id = ?', [(int) $m[1]])
            : (int) Db::value('SELECT id FROM families WHERE legacy_id = ?', [(int) preg_replace('/\D/', '', $cs)]);
        if (!$fid) {
            flash('No customer found for "' . $cs . '". Use their CS number, e.g. CS22545.', 'bad');
            redirect($back);
        }
        $relatedType = 'family';
        $relatedId = $fid;
    }
    $assignee = (int) input('assigned_to', 0);
    $id = Db::insert('tasks', [
        'title' => mb_substr($title, 0, 2000),
        'board' => mb_substr((string) input('board', 'General') ?: 'General', 0, 60),
        'assigned_to' => $assignee ?: null,
        'due_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null,
        'related_type' => in_array($relatedType, ['family', 'child', 'programme'], true) ? $relatedType : null,
        'related_id' => $relatedId ?: null,
        'created_by' => Auth::id(),
    ]);
    audit('task_created', 'task', $id);
    flash('Task added.');
    redirect($back);
}

/** POST /tasks/types — admins edit the list of task types (one per line). */
function tasks_types_save(): void
{
    Auth::requireAdmin();
    $lines = array_values(array_unique(array_filter(array_map(
        fn($l) => mb_substr(trim($l), 0, 60),
        preg_split('/\R/', (string) input('types', ''))
    ))));
    if (!$lines) {
        flash('Keep at least one task type.', 'bad');
        redirect('/tasks');
    }
    task_types_table();
    Db::run('DELETE FROM task_types');
    foreach ($lines as $i => $n) {
        Db::run('INSERT IGNORE INTO task_types (name, sort) VALUES (?, ?)', [$n, $i]);
    }
    flash('Task types saved.');
    redirect('/tasks');
}

function tasks_done(int $id): void
{
    Auth::require();
    $doneNow = Db::run('UPDATE tasks SET done_at = NOW(), done_by = ? WHERE id = ? AND done_at IS NULL', [Auth::id(), $id])->rowCount();
    audit('task_done', 'task', $id);
    // Leave a note on the customer's account (the family, or the child's family) saying the task is done.
    if ($doneNow) {
        $t = Db::one('SELECT title, board, related_type, related_id FROM tasks WHERE id = ?', [$id]);
        $famId = null;
        if ($t && $t['related_type'] === 'family') {
            $famId = (int) $t['related_id'];
        } elseif ($t && $t['related_type'] === 'child') {
            $famId = (int) Db::value('SELECT family_id FROM children WHERE id = ?', [$t['related_id']]) ?: null;
        }
        if ($famId) {
            $isWa = stripos((string) $t['board'], 'whatsapp') !== false;
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $famId, 'user_id' => Auth::id(),
                'body' => 'Task done (' . $t['board'] . '): ' . mb_substr((string) $t['title'], 0, 1000), 'whatsapp' => $isWa ? 1 : 0]);
        }
    }
    $back = (string) input('back', '/tasks');
    redirect(str_starts_with($back, '/') ? $back : '/tasks');
}

function tasks_reopen(int $id): void
{
    Auth::require();
    Db::run('UPDATE tasks SET done_at = NULL, done_by = NULL WHERE id = ?', [$id]);
    audit('task_reopened', 'task', $id);
    flash('Task reopened.');
    redirect('/tasks?show=done');
}


/** Each task type gets its own colour (CSS classes tt-0 … tt-18). Known types are fixed so no two clash. */
function task_type_class(string $type): string
{
    static $fixed = [
        'web enquiries' => 0, 'credits' => 1, 'swap management' => 2, 'dd chase sign up' => 3,
        'waiting list availability' => 4, 'errors' => 5, 'failed payments' => 6, 'dd cxl paid' => 7,
        'audit signup' => 8, 'admin' => 9, 'waiting list deferred' => 10, 'no activation' => 11,
        'meeting' => 12, 'lapsed member' => 13, 'cxl dd / unpaid' => 14, 'process account' => 15,
        'unpaid/part paid query' => 16, 'whatsapp' => 17, 'retention' => 18,
    ];
    $k = mb_strtolower(trim($type));
    return 'tt-' . ($fixed[$k] ?? (crc32($k) % 19));
}


/** Active staff for the task forms (cached for the page). */
function task_users(): array
{
    static $users = null;
    return $users ??= Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name');
}

/** POST /tasks/{id} — change a task's wording, type, who it's for or when it's due. */
function tasks_update(int $id): void
{
    Auth::require();
    $t = Db::one('SELECT * FROM tasks WHERE id = ?', [$id]) ?? not_found();
    $back = (string) input('back', '/tasks');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
        $back = '/tasks';
    }
    $title = trim((string) input('title', ''));
    if ($title === '') {
        flash('The task needs some wording.', 'bad');
        redirect($back);
    }
    $due = (string) input('due_on', '');
    $assignee = (int) input('assigned_to', 0);
    $new = [
        'title' => mb_substr($title, 0, 2000),
        'board' => mb_substr(trim((string) input('board', '')) ?: (string) $t['board'], 0, 60),
        'assigned_to' => $assignee ?: null,
        'assignee_name' => $assignee ? null : $t['assignee_name'],
        'due_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null,
    ];
    $changed = [];
    foreach ($new as $k => $v) {
        if ((string) $v !== (string) ($t[$k] ?? '')) {
            $changed[$k] = ['from' => $t[$k], 'to' => $v];
        }
    }
    if ($changed) {
        $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($new)));
        Db::run("UPDATE tasks SET $sets WHERE id = ?", [...array_values($new), $id]);
        audit('task_updated', 'task', $id, $changed);
        flash('Task updated.');
    } else {
        flash('Nothing changed.');
    }
    redirect($back);
}


/** Who a task is about, for showing on task lists: ['label', 'url', 'cs', 'family_id'] or null. */
function task_customer(array $t): ?array
{
    $type = (string) ($t['related_type'] ?? '');
    $id = (int) ($t['related_id'] ?? 0);
    if (!$id || $type === '') {
        return null;
    }
    static $cache = [];
    $key = $type . ':' . $id;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $out = null;
    if ($type === 'family') {
        $f = Db::one('SELECT id, name, legacy_id FROM families WHERE id = ?', [$id]);
        $out = $f ? ['label' => $f['name'], 'url' => '/families/' . (int) $f['id'], 'cs' => $f['legacy_id'], 'family_id' => (int) $f['id']] : null;
    } elseif ($type === 'child') {
        $c = Db::one('SELECT c.id, c.first_name, c.last_name, f.id AS fid, f.name AS family, f.legacy_id FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$id]);
        $out = $c ? ['label' => trim($c['first_name'] . ' ' . $c['last_name']) . ($c['family'] ? ' (' . $c['family'] . ')' : ''),
            'url' => $c['fid'] ? '/families/' . (int) $c['fid'] : '/children/' . (int) $c['id'], 'cs' => $c['legacy_id'], 'family_id' => (int) $c['fid']] : null;
    } elseif ($type === 'programme') {
        $p = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$id]);
        $out = $p ? ['label' => $p['name'], 'url' => '/classes/' . (int) $p['id'], 'cs' => null, 'family_id' => 0] : null;
    }
    return $cache[$key] = $out;
}
