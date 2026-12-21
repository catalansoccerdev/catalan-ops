<?php
declare(strict_types=1);

/*
 * Paris 2027 (6 Nov 2026). A side project inside Ops, open only to logins with Paris access (Matt, Ben, Olly).
 * A client pays us a fee per child (default £55 × 300 children) for coaching in Paris. Children come in school
 * groups, split into teams: U13 Girls, U15 Girls, U13 Boys, U15 Boys.
 *   Overview  income (children × fee) − coach wages − costs = profit
 *   Teams     schools/groups, team, number of children, coach
 *   Coaches   roster: Ops staff or someone else, role, flat fee per coach + extras = wages
 *   Sessions  day-by-day schedule: time, team/group, coach, venue, session plan from the Ops catalogue
 *   Costs     flights, accommodation, travel, food, kit... (paid / to pay)
 * Uses the camp look (camp.css: .cc .cc-page .cc-skin).
 */

const PARIS_TEAMS = ['U13 Girls', 'U15 Girls', 'U13 Boys', 'U15 Boys'];
const PARIS_COST_CATS = ['Flights', 'Accommodation', 'Travel in Paris', 'Food', 'Kit & equipment', 'Insurance', 'Venue / pitches', 'Other'];
const PARIS_ROLES = ['lead' => 'Lead', 'coach' => 'Coach', 'assistant' => 'Assistant'];

function paris_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS paris_settings (k VARCHAR(40) PRIMARY KEY, v TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS paris_groups (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school VARCHAR(120) NOT NULL,
        team VARCHAR(20) NOT NULL,
        children INT NOT NULL DEFAULT 0,
        contact VARCHAR(160) NULL,
        coach_id INT UNSIGNED NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS paris_coaches (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NULL,
        name VARCHAR(120) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'coach',
        fee DECIMAL(10,2) NOT NULL DEFAULT 0,
        day_rate DECIMAL(8,2) NOT NULL DEFAULT 0,
        days DECIMAL(5,1) NOT NULL DEFAULT 0,
        extras DECIMAL(8,2) NOT NULL DEFAULT 0,
        phone VARCHAR(40) NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS paris_costs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        spent_on DATE NULL,
        category VARCHAR(30) NOT NULL DEFAULT 'Other',
        description VARCHAR(255) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        paid TINYINT(1) NOT NULL DEFAULT 0,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS paris_sessions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        day DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NULL,
        team VARCHAR(20) NULL,
        group_id INT UNSIGNED NULL,
        coach_id INT UNSIGNED NULL,
        venue VARCHAR(120) NULL,
        plan_id INT UNSIGNED NULL,
        notes VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_paris_day (day, start_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS paris_session_coaches (session_id INT UNSIGNED NOT NULL, coach_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (session_id, coach_id), KEY idx_psc_coach (coach_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Can the signed-in user open Paris 2027? (users.paris_access) */
function paris_can(): bool
{
    static $can = null;
    if ($can === null) {
        $id = Auth::id();
        try {
            $can = $id !== null && (int) Db::value('SELECT paris_access FROM users WHERE id = ?', [$id]) === 1;
        } catch (Throwable) {
            $can = false;
        }
    }
    return $can;
}

function paris_require(): void
{
    Auth::require();
    if (!paris_can()) {
        http_response_code(403);
        render('staff/paris_denied', ['title' => 'Paris 2027']);
        exit;
    }
    paris_ready();
}

function paris_setting(string $k, string $default = ''): string
{
    $v = Db::value('SELECT v FROM paris_settings WHERE k = ?', [$k]);
    return $v === null || $v === false || $v === '' ? $default : (string) $v;
}

function paris_put(string $k, string $v): void
{
    Db::run('INSERT INTO paris_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

function paris_money(string $key): float
{
    $v = str_replace(['£', ','], '', (string) input($key, ''));
    return is_numeric($v) ? max(0, min(1000000, round((float) $v, 2))) : 0.0;
}

function paris_date(string $key): ?string
{
    $d = (string) input($key, '');
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d ? $d : null;
}

function paris_time(string $key): ?string
{
    return preg_match('/^(\d{1,2}):(\d{2})$/', (string) input($key, ''), $m) && (int) $m[1] < 24 && (int) $m[2] < 60
        ? sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]) : null;
}

function paris_str(string $key, int $max = 255): ?string
{
    $s = mb_substr(trim((string) input($key, '')), 0, $max);
    return $s === '' ? null : $s;
}

function paris_t(?string $t): string
{
    if (!$t) {
        return '';
    }
    $ts = strtotime('2000-01-01 ' . $t);
    return date('i', $ts) === '00' ? date('ga', $ts) : date('g:ia', $ts);
}

function paris_wage(array $c): float
{
    // Each coach has their own flat fee for the trip (6 Nov 2026), plus any extras
    return round((float) ($c['fee'] ?? 0) + (float) $c['extras'], 2);
}

/** Everything the page needs, plus the money summary. */
function paris_data(): array
{
    $groups = Db::all('SELECT g.*, c.name AS coach_name FROM paris_groups g LEFT JOIN paris_coaches c ON c.id = g.coach_id ORDER BY FIELD(g.team, ' . implode(',', array_map(fn($t) => Db::pdo()->quote($t), PARIS_TEAMS)) . '), g.school');
    $coaches = Db::all("SELECT c.*, (SELECT COUNT(*) FROM paris_session_coaches x WHERE x.coach_id = c.id) AS sessions,
        (SELECT COUNT(DISTINCT s.day) FROM paris_session_coaches x JOIN paris_sessions s ON s.id = x.session_id WHERE x.coach_id = c.id) AS session_days
        FROM paris_coaches c ORDER BY FIELD(c.role, 'lead', 'coach', 'assistant'), c.name");
    $costs = Db::all('SELECT * FROM paris_costs ORDER BY spent_on IS NULL, spent_on, id');
    $sessions = Db::all('SELECT s.*, g.school, c.name AS coach_name, p.title AS plan_title FROM paris_sessions s
        LEFT JOIN paris_groups g ON g.id = s.group_id LEFT JOIN paris_coaches c ON c.id = s.coach_id
        LEFT JOIN coaching_sessions p ON p.id = s.plan_id ORDER BY s.day, s.start_time, s.team');
    // Several coaches per session (6 Nov 2026)
    $cmap = paris_session_coach_map();
    foreach ($sessions as &$ss) {
        $ss['coach_ids'] = $cmap[(int) $ss['id']]['ids'] ?? [];
        $ss['coach_names'] = $cmap[(int) $ss['id']]['names'] ?? '';
    }
    unset($ss);

    $fee = (float) paris_setting('fee_per_child', '55');
    $expected = (int) paris_setting('expected_children', '300');
    $allocated = array_sum(array_map(fn($g) => (int) $g['children'], $groups));
    $billed = $allocated > 0 && paris_setting('bill_on', 'expected') === 'allocated' ? $allocated : $expected;
    $income = round($fee * $billed, 2);
    $wages = array_sum(array_map('paris_wage', $coaches));
    // Coach uniform: a set amount per coach on the roster (Matt, 6 Nov 2026: £35 each), added automatically
    $uniformEach = (float) paris_setting('uniform_per_coach', '35');
    $uniform = round($uniformEach * count($coaches), 2);
    $costTotal = array_sum(array_map(fn($c) => (float) $c['amount'], $costs)) + $uniform;
    $costPaid = array_sum(array_map(fn($c) => $c['paid'] ? (float) $c['amount'] : 0.0, $costs));
    $byTeam = array_fill_keys(PARIS_TEAMS, ['children' => 0, 'groups' => 0]);
    foreach ($groups as $g) {
        if (isset($byTeam[$g['team']])) {
            $byTeam[$g['team']]['children'] += (int) $g['children'];
            $byTeam[$g['team']]['groups']++;
        }
    }
    $byCat = [];
    foreach ($costs as $c) {
        $byCat[$c['category']] = ($byCat[$c['category']] ?? 0) + (float) $c['amount'];
    }
    if ($uniform > 0) {
        $byCat['Coach uniform'] = ($byCat['Coach uniform'] ?? 0) + $uniform;
    }
    arsort($byCat);
    return [
        'groups' => $groups, 'coaches' => $coaches, 'costs' => $costs, 'sessions' => $sessions,
        'money' => ['fee' => $fee, 'expected' => $expected, 'allocated' => $allocated, 'billed' => $billed, 'income' => $income,
            'wages' => $wages, 'costs' => $costTotal, 'costs_paid' => $costPaid, 'uniform' => $uniform, 'uniform_each' => $uniformEach, 'profit' => round($income - $wages - $costTotal, 2)],
        'byTeam' => $byTeam, 'byCat' => $byCat,
        'settings' => ['client' => paris_setting('client', ''), 'start' => paris_setting('start_date', ''), 'end' => paris_setting('end_date', ''),
            'bill_on' => paris_setting('bill_on', 'expected'), 'notes' => paris_setting('notes', '')],
    ];
}

/** GET /paris?tab=overview|teams|coaches|sessions|costs */
function paris_index(): void
{
    paris_require();
    $tab = (string) input('tab', 'overview');
    $tab = in_array($tab, ['overview', 'teams', 'coaches', 'sessions', 'costs'], true) ? $tab : 'overview';
    $data = paris_data();
    $staff = Db::all('SELECT id, name FROM staff WHERE active = 1 ORDER BY name');
    $plans = [];
    try {
        $plans = Db::all("SELECT s.id, s.title, s.status, (t.kind = 'paris') AS paris FROM coaching_sessions s LEFT JOIN session_topics t ON t.id = s.topic_id
            WHERE s.status = 'published' OR t.kind = 'paris' ORDER BY (t.kind = 'paris') DESC, s.title");
    } catch (Throwable) {
    }
    $users = Auth::isAdmin() || paris_can() ? Db::all('SELECT id, name, paris_access FROM users WHERE active = 1 ORDER BY name') : [];
    render('staff/paris', $data + ['title' => 'Paris 2027', 'tab' => $tab, 'staff' => $staff, 'plans' => $plans, 'users' => $users]);
}

function paris_back(string $tab): never
{
    redirect('/paris?tab=' . $tab);
    exit;
}

/** POST /paris/settings */
function paris_settings_save(): void
{
    paris_require();
    paris_put('client', (string) paris_str('client', 120));
    paris_put('fee_per_child', number_format(paris_money('fee_per_child'), 2, '.', ''));
    paris_put('expected_children', (string) max(0, (int) input('expected_children', 0)));
    paris_put('uniform_per_coach', number_format(paris_money('uniform_per_coach'), 2, '.', ''));
    paris_put('start_date', (string) paris_date('start_date'));
    paris_put('end_date', (string) paris_date('end_date'));
    paris_put('bill_on', input('bill_on') === 'allocated' ? 'allocated' : 'expected');
    paris_put('notes', (string) paris_str('notes', 2000));
    audit('paris.settings', null, null, []);
    flash('Paris 2027 details saved.');
    paris_back('overview');
}

/** POST /paris/access — who can open Paris 2027 (always keeps yourself on). */
function paris_access_save(): void
{
    paris_require();
    $on = array_map('intval', (array) input('users', []));
    $on[] = (int) Auth::id();
    Db::run('UPDATE users SET paris_access = 0');
    foreach (array_unique($on) as $uid) {
        Db::run('UPDATE users SET paris_access = 1 WHERE id = ?', [$uid]);
    }
    audit('paris.access', null, null, ['users' => array_values(array_unique($on))]);
    flash('Paris 2027 access updated.');
    paris_back('overview');
}

/** POST /paris/groups — add or update a school group. */
function paris_group_save(): void
{
    paris_require();
    $id = (int) input('id', 0);
    $team = (string) input('team', '');
    $school = paris_str('school', 120);
    if (!$school || !in_array($team, PARIS_TEAMS, true)) {
        flash('Enter the school and choose the team.', 'bad');
        paris_back('teams');
    }
    $row = ['school' => $school, 'team' => $team, 'children' => max(0, min(1000, (int) input('children', 0))),
        'contact' => paris_str('contact', 160), 'coach_id' => ((int) input('coach_id', 0)) ?: null, 'notes' => paris_str('notes')];
    if ($id) {
        Db::run('UPDATE paris_groups SET school = ?, team = ?, children = ?, contact = ?, coach_id = ?, notes = ? WHERE id = ?', [...array_values($row), $id]);
    } else {
        Db::insert('paris_groups', $row);
    }
    flash(($id ? 'Updated ' : 'Added ') . $school . ' (' . $team . ').');
    paris_back('teams');
}

/** POST /paris/coaches — add or update someone on the roster. */
function paris_coach_save(): void
{
    paris_require();
    $id = (int) input('id', 0);
    $staffId = (int) input('staff_id', 0) ?: null;
    $name = paris_str('name', 120);
    if ($staffId && !$name) {
        $name = (string) Db::value('SELECT name FROM staff WHERE id = ?', [$staffId]);
    }
    if (!$name) {
        flash('Choose a coach from Ops or type their name.', 'bad');
        paris_back('coaches');
    }
    $role = (string) input('role', 'coach');
    $row = ['staff_id' => $staffId, 'name' => $name, 'role' => isset(PARIS_ROLES[$role]) ? $role : 'coach', 'fee' => paris_money('fee'),
        'extras' => paris_money('extras'), 'phone' => paris_str('phone', 40), 'notes' => paris_str('notes')];
    if ($id) {
        Db::run('UPDATE paris_coaches SET staff_id = ?, name = ?, role = ?, fee = ?, extras = ?, phone = ?, notes = ? WHERE id = ?', [...array_values($row), $id]);
    } else {
        Db::insert('paris_coaches', $row);
    }
    flash(($id ? 'Updated ' : 'Added ') . $name . ': wages ' . money(paris_wage($row)) . '.');
    paris_back('coaches');
}

/** POST /paris/sessions — add or update a session on the schedule. */
function paris_session_save(): void
{
    paris_require();
    $id = (int) input('id', 0);
    $isNew = !$id;
    $coachIds = array_values(array_unique(array_filter(array_map('intval', (array) input('coach_ids', [])))));
    $day = paris_date('day');
    $start = paris_time('start_time');
    if (!$day || !$start) {
        flash('Enter the day and start time.', 'bad');
        paris_back('sessions');
    }
    $team = (string) input('team', '');
    $row = ['day' => $day, 'start_time' => $start, 'end_time' => paris_time('end_time'), 'team' => in_array($team, PARIS_TEAMS, true) ? $team : null,
        'group_id' => ((int) input('group_id', 0)) ?: null, 'coach_id' => $coachIds[0] ?? null, 'venue' => paris_str('venue', 120),
        'plan_id' => ((int) input('plan_id', 0)) ?: null, 'notes' => paris_str('notes')];
    if ($row['group_id'] && !$row['team']) {
        $row['team'] = Db::value('SELECT team FROM paris_groups WHERE id = ?', [$row['group_id']]) ?: null;
    }
    if ($id) {
        Db::run('UPDATE paris_sessions SET day = ?, start_time = ?, end_time = ?, team = ?, group_id = ?, coach_id = ?, venue = ?, plan_id = ?, notes = ? WHERE id = ?', [...array_values($row), $id]);
    } else {
        $id = Db::insert('paris_sessions', $row);
    }
    Db::run('DELETE FROM paris_session_coaches WHERE session_id = ?', [$id]);
    foreach ($coachIds as $cid) {
        Db::run('INSERT IGNORE INTO paris_session_coaches (session_id, coach_id) SELECT ?, id FROM paris_coaches WHERE id = ?', [$id, $cid]);
    }
    flash('Session ' . ($isNew ? 'added' : 'updated') . ': ' . fdate($day, 'D j M') . ' ' . paris_t($start) . '.');
    paris_back('sessions');
}

/** POST /paris/costs — add or update a cost. */
function paris_cost_save(): void
{
    paris_require();
    $id = (int) input('id', 0);
    $desc = paris_str('description');
    $cat = (string) input('category', 'Other');
    if (!$desc) {
        flash('Say what the cost is for.', 'bad');
        paris_back('costs');
    }
    $row = ['spent_on' => paris_date('spent_on'), 'category' => in_array($cat, PARIS_COST_CATS, true) ? $cat : 'Other', 'description' => $desc,
        'amount' => paris_money('amount'), 'paid' => input('paid') ? 1 : 0];
    if ($id) {
        Db::run('UPDATE paris_costs SET spent_on = ?, category = ?, description = ?, amount = ?, paid = ? WHERE id = ?', [...array_values($row), $id]);
    } else {
        Db::insert('paris_costs', $row + ['created_by' => Auth::id()]);
    }
    flash(($id ? 'Updated' : 'Added') . ' cost: ' . $desc . ' ' . money($row['amount']) . '.');
    paris_back('costs');
}

/** POST /paris/{kind}/{id}/delete */
function paris_delete(string $table, string $tab, int $id): void
{
    paris_require();
    $row = Db::one("SELECT * FROM $table WHERE id = ?", [$id]);
    if ($row) {
        Db::run("DELETE FROM $table WHERE id = ?", [$id]);
        if ($table === 'paris_coaches') {
            Db::run('UPDATE paris_groups SET coach_id = NULL WHERE coach_id = ?', [$id]);
            Db::run('UPDATE paris_sessions SET coach_id = NULL WHERE coach_id = ?', [$id]);
            Db::run('DELETE FROM paris_session_coaches WHERE coach_id = ?', [$id]);
        } elseif ($table === 'paris_sessions') {
            Db::run('DELETE FROM paris_session_coaches WHERE session_id = ?', [$id]);
        } elseif ($table === 'paris_groups') {
            Db::run('UPDATE paris_sessions SET group_id = NULL WHERE group_id = ?', [$id]);
        }
        audit('paris.deleted', null, null, ['table' => $table, 'row' => $row]);
        flash('Removed.');
    }
    paris_back($tab);
}
function paris_group_delete(int $id): void { paris_delete('paris_groups', 'teams', $id); }
function paris_coach_delete(int $id): void { paris_delete('paris_coaches', 'coaches', $id); }
function paris_session_delete(int $id): void { paris_delete('paris_sessions', 'sessions', $id); }
function paris_cost_delete(int $id): void { paris_delete('paris_costs', 'costs', $id); }

/* ---------- Paris 2027 in the coach area (6 Nov 2026) ----------
 * Olly builds the plans in the Coaching Lab editor (Sessions) with the topic "Paris 2027" (session_topics.kind = 'paris').
 * Those plans are hidden from the normal coach catalogue. Coaches on the Paris roster (signed in with their own PIN)
 * get a "Paris 2027" tab: their own sessions (day, time, team, school, venue, who they're with, the plan) and all Paris plans.
 */

/** Paris roster rows for the coach signed in to the coach area (by their Ops staff record). */
function paris_roster_me(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }
    $rows = [];
    if (!function_exists('coach_me')) {
        return $rows;
    }
    try {
        $me = coach_me();
        if ($me && Db::one("SHOW TABLES LIKE 'paris_coaches'")) {
            $rows = Db::all('SELECT * FROM paris_coaches WHERE staff_id = ?', [(int) $me['id']]);
        }
    } catch (Throwable) {
        $rows = [];
    }
    return $rows;
}

/** Can the person in the coach area see Paris 2027? Coaches on the roster, or office staff with Paris access. */
function paris_coach_allowed(): bool
{
    if (paris_roster_me()) {
        return true;
    }
    return Auth::user() !== null && function_exists('paris_can') && paris_can();
}

function paris_topic_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        try {
            $ids = array_map('intval', array_column(Db::all("SELECT id FROM session_topics WHERE kind = 'paris'"), 'id'));
        } catch (Throwable) {
            $ids = [];
        }
    }
    return $ids;
}

function paris_is_plan(?int $topicId): bool
{
    return $topicId !== null && in_array($topicId, paris_topic_ids(), true);
}

/** Coach names per Paris session: [session_id => ['ids' => [...], 'names' => 'A, B']] */
function paris_session_coach_map(): array
{
    $map = [];
    foreach (Db::all('SELECT x.session_id, c.id, c.name FROM paris_session_coaches x JOIN paris_coaches c ON c.id = x.coach_id
        ORDER BY FIELD(c.role, \'lead\', \'coach\', \'assistant\'), c.name') as $r) {
        $map[(int) $r['session_id']]['ids'][] = (int) $r['id'];
        $map[(int) $r['session_id']]['list'][] = $r['name'];
    }
    foreach ($map as &$m) {
        $m['names'] = implode(', ', $m['list']);
    }
    unset($m);
    return $map;
}

/** GET /coach/paris */
function paris_coach_page(): void
{
    sesscat_coach_require();
    if (!paris_coach_allowed()) {
        flash('Paris 2027 is only for coaches on the Paris roster.', 'warn');
        redirect('/coach');
    }
    paris_ready();
    $mine = array_map(fn($r) => (int) $r['id'], paris_roster_me());
    $map = paris_session_coach_map();
    $all = Db::all('SELECT s.*, g.school, g.children, p.title AS plan_title, p.subtitle AS plan_subtitle, p.status AS plan_status
        FROM paris_sessions s LEFT JOIN paris_groups g ON g.id = s.group_id LEFT JOIN coaching_sessions p ON p.id = s.plan_id
        ORDER BY s.day, s.start_time, s.team');
    foreach ($all as &$s) {
        $s['coach_names'] = $map[(int) $s['id']]['names'] ?? '';
        $s['mine'] = (bool) array_intersect($mine, $map[(int) $s['id']]['ids'] ?? []);
    }
    unset($s);
    $show = (string) input('show', $mine ? 'mine' : 'all');
    $sessions = $show === 'all' ? $all : array_values(array_filter($all, fn($s) => $s['mine']));
    $plans = [];
    if (paris_topic_ids()) {
        $plans = Db::all('SELECT s.id, s.title, s.subtitle, s.summary, s.minutes, (SELECT COUNT(*) FROM session_stages st WHERE st.session_id = s.id) AS stage_count
            FROM coaching_sessions s WHERE s.status = \'published\' AND s.topic_id IN (' . implode(',', paris_topic_ids()) . ') ORDER BY s.title');
    }
    $roster = paris_roster_me();
    render('sessioncat/coach_paris', [
        'title' => 'Paris 2027', 'coachTab' => 'paris', 'sessions' => $sessions, 'plans' => $plans, 'show' => $show,
        'mineCount' => count(array_filter($all, fn($s) => $s['mine'])), 'allCount' => count($all),
        'role' => $roster ? (PARIS_ROLES[$roster[0]['role']] ?? 'Coach') : '',
        'start' => paris_setting('start_date', ''), 'end' => paris_setting('end_date', ''),
    ], 'layout/coach');
}
