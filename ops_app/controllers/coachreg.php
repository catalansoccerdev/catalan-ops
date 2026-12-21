<?php
declare(strict_types=1);

/*
 * Coach registers (Oct 2026). Coaches open /coach/registers with the shared coach PIN, see today's classes,
 * mark each child Here or Absent, add trial/guest players and submit. Older registers (last 4 weeks) can be
 * submitted late. A register a coach has submitted is locked for coaches; staff can still change it in Ops
 * (Classes > Take register). Uses the same sessions/attendance tables as the Ops register.
 *
 * Follow-ups: trial players become New Enquiry hot-lead families with a "Trial follow-up" task; children who
 * miss 2 sessions in a row get a "Retention" call task. Missing registers show on the dashboard and at
 * /registers/missing, where staff can mark a date as "didn't run" (half term, weather).
 */

const CREG_DAYS = 28;                       // how far back coaches can submit
const CREG_MISSING_DAYS = 14;               // dashboard tile window
const CREG_TRIAL_BOARD = 'Trial follow-up';
const CREG_ABSENCE_BOARD = 'Retention';
const CREG_ABSENCE_RUN = 2;

/* ---------- Shared helpers ---------- */

function creg_today(): string
{
    return date('Y-m-d');
}

function creg_date_ok(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
        return false;
    }
    return $d <= creg_today() && $d >= date('Y-m-d', strtotime('-' . CREG_DAYS . ' days'));
}

/** First date that counts for "missing" registers (registers weren't taken before coach registers went live). */
function creg_from(): string
{
    $v = (string) (Db::value("SELECT v FROM settings WHERE k = 'coach_registers_from'") ?: '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $v = creg_today();
        Db::run("INSERT IGNORE INTO settings (k, v) VALUES ('coach_registers_from', ?)", [$v]);
    }
    return $v;
}

/** Minutes after midnight from the time in a class name ("4.30", "10.15am"), for sorting. */
function creg_minutes(string $name): int
{
    $t = class_name_parts($name)['time'] ?? '';
    if (!preg_match('/^(\d{1,2})[.:](\d{2})(am|pm)?$/', $t, $m)) {
        return 24 * 60;
    }
    $h = (int) $m[1];
    if (($m[3] ?? '') === 'pm' && $h < 12) {
        $h += 12;
    } elseif (($m[3] ?? '') === '' && $h <= 7) {
        $h += 12; // "4.30", "6.30" are after school
    }
    return $h * 60 + (int) $m[2];
}

/** 'done' (register taken), 'off' (didn't run) or 'todo'. */
function creg_state(array $r): string
{
    if (!empty($r['no_session'])) {
        return 'off';
    }
    return !empty($r['session_id']) && (int) $r['marked'] > 0 ? 'done' : 'todo';
}

/** Classes that run on a date, with their register state and who's on the rota. */
function creg_classes_on(string $date): array
{
    if (function_exists('class_closed') && class_closed($date)) {
        return []; // camp week / closed day: no classes, no registers
    }
    $rows = Db::all(
        "SELECT p.id, p.name, p.age_band, p.starts_on, p.ends_on,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
            s.id AS session_id, s.source, s.coach_name, s.submitted_at, s.no_session, s.no_session_reason, s.taken_by,
            (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id AND a.attended IS NOT NULL) AS marked,
            (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id AND a.attended = 1) AS present
         FROM programmes p
         LEFT JOIN sessions s ON s.programme_id = p.id AND s.session_date = ?
         WHERE p.type = 'class' AND p.archived = 0 AND p.status NOT IN ('pending', 'complete') -- completed/closed classes don't need registers (5 Nov 2026)
           AND LOWER(p.day_of_week) = LOWER(?)
           AND (p.starts_on IS NULL OR p.starts_on <= ?) AND (p.ends_on IS NULL OR p.ends_on >= ?)
           AND p.name NOT LIKE '%holding credit%'",
        [$date, date('l', strtotime($date)), $date, $date]
    );
    $rota = [];
    foreach (Db::all(
        "SELECT r.programme_id, GROUP_CONCAT(DISTINCT st.name SEPARATOR ', ') AS names
         FROM rota_shifts r JOIN staff st ON st.id = r.staff_id
         WHERE r.shift_date = ? AND r.status = 'planned' AND r.programme_id IS NOT NULL GROUP BY r.programme_id",
        [$date]
    ) as $r) {
        $rota[(int) $r['programme_id']] = $r['names'];
    }
    foreach ($rows as &$r) {
        $r['state'] = creg_state($r);
        $r['coaches'] = $rota[(int) $r['id']] ?? (class_name_parts($r['name'])['coach'] ?? '');
        $r['mins'] = creg_minutes($r['name']);
    }
    unset($r);
    usort($rows, fn($a, $b) => [$a['mins'], $a['name']] <=> [$b['mins'], $b['name']]);
    return $rows;
}

/** Does this class run on this date? */
function creg_class_runs(array $p, string $date): bool
{
    return $p['type'] === 'class' && !$p['archived'] && !in_array($p['status'], ['pending', 'complete'], true)
        && strcasecmp((string) $p['day_of_week'], date('l', strtotime($date))) === 0
        && (!$p['starts_on'] || $p['starts_on'] <= $date) && (!$p['ends_on'] || $p['ends_on'] >= $date);
}

/** Children on a class register for a date: active places (trialists from their trial date) plus anyone already marked. */
function creg_children(int $pid, string $date, int $sessionId): array
{
    return Db::all(
        "SELECT c.id, c.first_name, c.last_name, c.medical_info, e.trial, e.trial_on, e.status AS place_status,
            a.attended, (e.id IS NULL) AS guest
         FROM children c
         LEFT JOIN enrolments e ON e.child_id = c.id AND e.programme_id = ?
         LEFT JOIN attendance a ON a.child_id = c.id AND a.session_id = ?
         WHERE (e.status = 'active' AND (e.joined_on IS NULL OR e.joined_on <= ?) AND (e.trial = 0 OR e.trial_on IS NULL OR e.trial_on <= ?))
            OR a.child_id IS NOT NULL
         ORDER BY guest, c.first_name, c.last_name",
        [$pid, $sessionId, $date, $date]
    );
}

function creg_back(int $pid, string $date): string
{
    return '/coach/registers/' . $pid . '?date=' . $date;
}

/* ---------- Coach pages ---------- */

/** GET /coach/registers — today's classes plus older registers still to submit. */
function coach_registers(): void
{
    sesscat_coach_require();
    $today = creg_today();
    $date = (string) input('date', $today);
    if (!creg_date_ok($date)) {
        $date = $today;
    }
    $classes = creg_classes_on($date);
    $from = max(creg_from(), date('Y-m-d', strtotime('-' . CREG_DAYS . ' days')));
    $outstanding = [];
    for ($d = date('Y-m-d', strtotime('-1 day')); $d >= $from; $d = date('Y-m-d', strtotime($d . ' -1 day'))) {
        $todo = array_values(array_filter(creg_classes_on($d), fn($r) => $r['state'] === 'todo'));
        if ($todo) {
            $outstanding[$d] = $todo;
        }
    }
    render('coachreg/list', compact('date', 'today', 'classes', 'outstanding') + ['title' => 'Registers', 'coachTab' => 'registers'], 'layout/coach');
}

/** GET /coach/registers/{id}?date= — one register. */
function coach_register(int $id): void
{
    sesscat_coach_require();
    $date = (string) input('date', creg_today());
    $class = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    if (!creg_date_ok($date)) {
        flash('Registers can be submitted for today and the last ' . CREG_DAYS . ' days.', 'warn');
        redirect('/coach/registers');
    }
    if (!creg_class_runs($class, $date)) {
        flash('That class doesn\'t run on ' . fdate($date, 'l j M') . '.', 'warn');
        redirect('/coach/registers?date=' . $date);
    }
    $session = Db::one('SELECT * FROM sessions WHERE programme_id = ? AND session_date = ?', [$id, $date]);
    $children = creg_children($id, $date, (int) ($session['id'] ?? 0));
    $marked = count(array_filter($children, fn($c) => $c['attended'] !== null));
    $locked = $session && ($session['no_session'] || $marked > 0);
    $trials = $session ? Db::all('SELECT * FROM register_trials WHERE session_id = ? ORDER BY id', [$session['id']]) : [];
    $coaches = creg_classes_on($date);
    $coachNames = '';
    foreach ($coaches as $c) {
        if ((int) $c['id'] === $id) {
            $coachNames = (string) $c['coaches'];
        }
    }
    $staff = array_column(Db::all('SELECT name FROM staff WHERE active = 1 ORDER BY name'), 'name');
    $medalsNow = medals_for_session($id, $date);
    $starsNow = stars_for_session($id, $date);
    $medalHist = medals_for_class($id);
    $starHist = stars_for_class($id);
    render('coachreg/register', compact('class', 'date', 'session', 'children', 'locked', 'trials', 'coachNames', 'staff', 'medalsNow', 'starsNow', 'medalHist', 'starHist')
        + ['title' => 'Register', 'coachTab' => 'registers', 'time' => class_name_parts($class['name'])['time'] ?? ''], 'layout/coach');
}

/** POST /coach/registers/{id} — submit (or mark "didn't run"). */
function coach_register_submit(int $id): void
{
    sesscat_coach_require();
    $date = (string) input('date', '');
    $class = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    if (!creg_date_ok($date) || !creg_class_runs($class, $date)) {
        flash('That register can\'t be submitted.', 'bad');
        redirect('/coach/registers');
    }
    $session = Db::one('SELECT * FROM sessions WHERE programme_id = ? AND session_date = ?', [$id, $date]);
    $children = creg_children($id, $date, (int) ($session['id'] ?? 0));
    if ($session && ($session['no_session'] || count(array_filter($children, fn($c) => $c['attended'] !== null)))) {
        flash('This register has already been submitted. Ask the office if something needs changing.', 'warn');
        redirect(creg_back($id, $date));
    }
    $coach = mb_substr(trim(preg_replace('/\s+/', ' ', (string) input('coach_name', ''))), 0, 80);
    if (mb_strlen($coach) < 2) {
        flash('Type your name before submitting.', 'bad');
        redirect(creg_back($id, $date));
    }

    // Didn't run (weather, half term, pitch closed)
    if (input('no_session') === '1') {
        $reason = mb_substr(trim((string) input('reason', '')), 0, 120) ?: 'Didn\'t run';
        Db::run(
            "INSERT INTO sessions (programme_id, session_date, source, coach_name, submitted_at, no_session, no_session_reason, updated_at)
             VALUES (?, ?, 'coach', ?, NOW(), 1, ?, NOW())
             ON DUPLICATE KEY UPDATE source = 'coach', coach_name = VALUES(coach_name), submitted_at = NOW(), no_session = 1,
                no_session_reason = VALUES(no_session_reason), updated_at = NOW()",
            [$id, $date, $coach, $reason]
        );
        audit('register_no_session', 'programme', $id, ['date' => $date, 'coach' => $coach, 'reason' => $reason]);
        flash($class['name'] . ': marked as didn\'t run on ' . fdate($date, 'D j M') . '.');
        redirect('/coach/registers?date=' . $date);
    }

    $marks = (array) ($_POST['attended'] ?? []);
    $missing = [];
    foreach ($children as $c) {
        $v = $marks[$c['id']] ?? '';
        if ($v !== '1' && $v !== '0') {
            $missing[] = $c['first_name'];
        }
    }
    if ($missing) {
        flash('Mark every child Here or Absent before submitting (' . implode(', ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? '…' : '') . ').', 'bad');
        redirect(creg_back($id, $date));
    }

    $trials = [];
    foreach ((array) ($_POST['trial'] ?? []) as $t) {
        if (!is_array($t)) {
            continue;
        }
        $t = array_map(fn($v) => is_string($v) ? trim($v) : '', $t + ['first' => '', 'last' => '', 'age' => '', 'parent' => '', 'phone' => '', 'email' => '']);
        if ($t['first'] === '') {
            continue;
        }
        $email = strtolower($t['email']);
        $t['email'] = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        $t['phone'] = clean_phone($t['phone']);
        if (strlen($t['phone']) < 10 && $t['email'] === '') {
            flash('Add a parent phone number (or email) for trial player ' . $t['first'] . '.', 'bad');
            redirect(creg_back($id, $date));
        }
        $trials[] = $t;
    }

    // Medals and Player of the Week: only for children marked Here
    $hereIds = array_map(fn($c) => (int) $c['id'], array_filter($children, fn($c) => ($marks[$c['id']] ?? '') === '1'));
    $medalIds = array_values(array_intersect(array_map('intval', array_keys(array_filter((array) ($_POST['medal'] ?? [])))), $hereIds));
    $starIds = array_values(array_intersect(array_map('intval', array_keys(array_filter((array) ($_POST['star'] ?? [])))), $hereIds));
    medals_table();
    stars_table(); // CREATE TABLE commits, so before the transaction

    if ($trials) {
        task_types_table(); // CREATE TABLE commits, so before the transaction
        Db::run('INSERT IGNORE INTO task_types (name, sort) VALUES (?, 99)', [CREG_TRIAL_BOARD]);
    }
    // class_closed() (via the medal week check) creates its table on first use, and CREATE TABLE commits,
    // which broke the transaction below ("There is no active transaction"). Load it before we start. 5 Nov 2026
    closures_table();
    medal_term_weeks($class);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run(
            "INSERT INTO sessions (programme_id, session_date, source, coach_name, submitted_at, no_session, updated_at)
             VALUES (?, ?, 'coach', ?, NOW(), 0, NOW())
             ON DUPLICATE KEY UPDATE source = 'coach', coach_name = VALUES(coach_name), submitted_at = NOW(), no_session = 0, updated_at = NOW()",
            [$id, $date, $coach]
        );
        $sessionId = (int) Db::value('SELECT id FROM sessions WHERE programme_id = ? AND session_date = ?', [$id, $date]);
        $here = 0;
        foreach ($children as $c) {
            $v = (int) $marks[$c['id']];
            $here += $v;
            Db::run(
                'INSERT INTO attendance (session_id, child_id, attended) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE attended = VALUES(attended)',
                [$sessionId, $c['id'], $v]
            );
        }
        foreach ($trials as $t) {
            creg_add_trial($sessionId, $class, $date, $t, $coach);
        }
        $newMedals = medals_save($id, $date, $medalIds);
        $newStars = stars_save($id, $date, $starIds);
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    $alerts = register_followups($id, $date);
    audit('register_coach', 'programme', $id, ['date' => $date, 'coach' => $coach, 'here' => $here, 'trials' => count($trials), 'medals' => $newMedals, 'stars' => $newStars]);
    $absent = count($children) - $here;
    flash('Register submitted for ' . fdate($date, 'D j M') . ': ' . ($here + count($trials)) . ' here, ' . $absent . ' absent'
        . ($trials ? ', ' . count($trials) . ' trial player' . (count($trials) === 1 ? '' : 's') . ' sent to the office' : '') . '.'
        . ($newMedals ? ' ' . $newMedals . ' 🏅 medal' . ($newMedals === 1 ? '' : 's') . '.' : '')
        . ($newStars ? ' ⭐ Player of the Week: ' . $newStars . ($newStars === 1 ? ' child.' : ' children.') : '')
        . ' Thank you!');
    redirect('/coach/registers?date=' . $date);
}

/** A trial or guest player added on a register: family (hot lead) + child + present mark + note + follow-up task. */
function creg_add_trial(int $sessionId, array $class, string $date, array $t, string $coach): void
{
    $family = find_family($t['email'], $t['phone']);
    $new = false;
    $childName = trim($t['first'] . ' ' . $t['last']);
    if ($family) {
        $familyId = (int) $family['id'];
        Db::run("UPDATE families SET hot_lead = 1 WHERE id = ? AND (membership_status IS NULL OR membership_status NOT LIKE 'Active%')", [$familyId]);
    } else {
        $familyId = Db::insert('families', [
            'kind' => 'parent',
            'name' => mb_substr($t['parent'] ?: $childName . ' (parent)', 0, 190),
            'email' => $t['email'] ?: null,
            'phone' => $t['phone'] ?: null,
            'membership_status' => 'New Enquiry',
            'hot_lead' => 1,
        ]);
        $new = true;
    }
    $childId = (int) (Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) ORDER BY id LIMIT 1', [$familyId, $t['first']]) ?: 0);
    if (!$childId) {
        $childId = Db::insert('children', ['family_id' => $familyId, 'first_name' => mb_substr($t['first'], 0, 120), 'last_name' => mb_substr($t['last'], 0, 120) ?: null]);
    }
    Db::run('INSERT INTO attendance (session_id, child_id, attended, note) VALUES (?, ?, 1, ?) ON DUPLICATE KEY UPDATE attended = 1, note = VALUES(note)',
        [$sessionId, $childId, 'Trial / guest']);
    $lines = [
        'Trial at ' . $class['name'] . ' on ' . fdate($date, 'l j M Y') . ', added to the register by coach ' . $coach . '.',
        'Child: ' . $childName . ($t['age'] !== '' ? ', age ' . $t['age'] : ''),
        'Parent: ' . ($t['parent'] ?: '—') . ($t['phone'] ? ' · ' . $t['phone'] : '') . ($t['email'] ? ' · ' . $t['email'] : ''),
    ];
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'body' => implode("\n", $lines), 'author_name' => 'Coach register']);
    $taskId = Db::insert('tasks', [
        'title' => 'Trial follow-up: ' . $childName . ' tried ' . $class['name'] . ' on ' . fdate($date, 'D j M') . ' (added by ' . $coach . '). Call to book them in.',
        'board' => CREG_TRIAL_BOARD,
        'due_on' => date('Y-m-d', strtotime('+1 day')),
        'related_type' => 'family',
        'related_id' => $familyId,
    ]);
    Db::insert('register_trials', [
        'session_id' => $sessionId, 'programme_id' => $class['id'], 'session_date' => $date,
        'child_first' => mb_substr($t['first'], 0, 120), 'child_last' => mb_substr($t['last'], 0, 120) ?: null,
        'child_age' => mb_substr($t['age'], 0, 20) ?: null, 'parent_name' => mb_substr($t['parent'], 0, 190) ?: null,
        'phone' => $t['phone'] ?: null, 'email' => $t['email'] ?: null, 'family_id' => $familyId, 'child_id' => $childId,
        'task_id' => $taskId, 'new_family' => $new ? 1 : 0, 'coach_name' => $coach,
    ]);
}

/**
 * After a register is saved (coach or Ops): a "Retention" call task for each child now absent CREG_ABSENCE_RUN+
 * sessions in a row in this class, unless one is already open. Returns how many tasks were made.
 */
function register_followups(int $pid, string $date): int
{
    $class = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$pid]);
    if (!$class) {
        return 0;
    }
    $absent = Db::all(
        "SELECT a.child_id, c.first_name, c.last_name, c.family_id
         FROM attendance a JOIN sessions s ON s.id = a.session_id JOIN children c ON c.id = a.child_id
         JOIN enrolments e ON e.programme_id = s.programme_id AND e.child_id = a.child_id AND e.status = 'active'
         WHERE s.programme_id = ? AND s.session_date = ? AND a.attended = 0",
        [$pid, $date]
    );
    $made = 0;
    foreach ($absent as $c) {
        $seq = (string) Db::value(
            "SELECT GROUP_CONCAT(a.attended ORDER BY s.session_date DESC SEPARATOR '')
             FROM attendance a JOIN sessions s ON s.id = a.session_id
             WHERE s.programme_id = ? AND a.child_id = ? AND a.attended IS NOT NULL AND s.no_session = 0 AND s.session_date <= ?",
            [$pid, $c['child_id'], $date]
        );
        $run = strlen($seq) - strlen(ltrim($seq, '0'));
        if ($run < CREG_ABSENCE_RUN) {
            continue;
        }
        $name = trim($c['first_name'] . ' ' . $c['last_name']);
        $relType = $c['family_id'] ? 'family' : 'child';
        $relId = (int) ($c['family_id'] ?: $c['child_id']);
        $open = Db::value(
            'SELECT id FROM tasks WHERE done_at IS NULL AND board = ? AND related_type = ? AND related_id = ? AND title LIKE ? LIMIT 1',
            [CREG_ABSENCE_BOARD, $relType, $relId, 'Missed sessions: ' . $name . '%']
        );
        if ($open) {
            continue;
        }
        Db::insert('tasks', [
            'title' => 'Missed sessions: ' . $name . ' has missed ' . $run . ' in a row at ' . $class['name'] . ' (latest ' . fdate($date, 'D j M') . '). Give the family a call.',
            'board' => CREG_ABSENCE_BOARD,
            'due_on' => date('Y-m-d', strtotime('+1 day')),
            'related_type' => $relType,
            'related_id' => $relId,
        ]);
        $made++;
    }
    return $made;
}

/* ---------- Ops (staff) side ---------- */

/** Registers not submitted for classes that ran in the last $days days (not today). */
function registers_missing(int $days = CREG_MISSING_DAYS): array
{
    $from = max(creg_from(), date('Y-m-d', strtotime("-$days days")));
    $out = [];
    for ($d = date('Y-m-d', strtotime('-1 day')); $d >= $from; $d = date('Y-m-d', strtotime($d . ' -1 day'))) {
        foreach (creg_classes_on($d) as $r) {
            if ($r['state'] === 'todo') {
                $r['date'] = $d;
                $out[] = $r;
            }
        }
    }
    return $out;
}

/** GET /registers/missing */
function registers_missing_page(): void
{
    Auth::require();
    $rows = registers_missing(CREG_DAYS);
    $byDate = [];
    foreach ($rows as $r) {
        $byDate[$r['date']][] = $r;
    }
    $recentTrials = Db::all(
        'SELECT t.*, p.name AS class_name FROM register_trials t JOIN programmes p ON p.id = t.programme_id ORDER BY t.created_at DESC LIMIT 20'
    );
    render('registers/missing', compact('byDate', 'recentTrials') + ['title' => 'Registers to chase', 'from' => creg_from()]);
}

/** POST /registers/no-session — mark one class (or every outstanding class on a date) as "didn't run". */
function registers_no_session(): void
{
    Auth::require();
    $date = (string) input('date', '');
    $pid = (int) input('programme_id', 0);
    $reason = mb_substr(trim((string) input('reason', '')), 0, 120) ?: 'Didn\'t run';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        flash('Pick a valid date.', 'bad');
        redirect('/registers/missing');
    }
    $ids = $pid ? [$pid] : array_map(fn($r) => (int) $r['id'], array_filter(creg_classes_on($date), fn($r) => $r['state'] === 'todo'));
    $n = 0;
    foreach ($ids as $id) {
        $marked = (int) Db::value(
            'SELECT COUNT(*) FROM attendance a JOIN sessions s ON s.id = a.session_id WHERE s.programme_id = ? AND s.session_date = ? AND a.attended IS NOT NULL',
            [$id, $date]
        );
        if ($marked) {
            continue;
        }
        Db::run(
            "INSERT INTO sessions (programme_id, session_date, taken_by, no_session, no_session_reason, updated_at) VALUES (?, ?, ?, 1, ?, NOW())
             ON DUPLICATE KEY UPDATE no_session = 1, no_session_reason = VALUES(no_session_reason), taken_by = VALUES(taken_by), updated_at = NOW()",
            [$id, $date, Auth::id(), $reason]
        );
        $n++;
    }
    audit('register_no_session', 'programme', $pid ?: null, ['date' => $date, 'count' => $n, 'reason' => $reason]);
    flash($n . ' class' . ($n === 1 ? '' : 'es') . ' marked as didn\'t run on ' . fdate($date, 'D j M') . '.');
    redirect(input('back') === '/' ? '/' : '/registers/missing');
}

/** Attendance grid for a class page: the last $n register dates by child. */
function class_attendance_grid(int $pid, int $n = 12): array
{
    $sessions = array_reverse(Db::all(
        'SELECT id, session_date, no_session, source, coach_name FROM sessions WHERE programme_id = ? ORDER BY session_date DESC LIMIT ' . (int) $n,
        [$pid]
    ));
    if (!$sessions) {
        return ['sessions' => [], 'children' => [], 'marks' => []];
    }
    $ids = array_map(fn($s) => (int) $s['id'], $sessions);
    $in = implode(',', $ids);
    $marks = [];
    foreach (Db::all("SELECT session_id, child_id, attended FROM attendance WHERE session_id IN ($in)") as $a) {
        $marks[(int) $a['child_id']][(int) $a['session_id']] = $a['attended'];
    }
    $children = Db::all(
        "SELECT c.id, c.first_name, c.last_name, (e.id IS NULL OR e.status <> 'active') AS guest
         FROM children c LEFT JOIN enrolments e ON e.child_id = c.id AND e.programme_id = ?
         WHERE e.status = 'active' OR c.id IN (SELECT child_id FROM attendance WHERE session_id IN ($in))
         ORDER BY guest, c.first_name, c.last_name",
        [$pid]
    );
    return compact('sessions', 'children', 'marks');
}
