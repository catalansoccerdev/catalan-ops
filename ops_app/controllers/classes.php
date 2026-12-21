<?php
declare(strict_types=1);

/**
 * Age-group buttons on the Classes page. A class belongs to a group when its name contains
 * one of the group's words (e.g. "SUPER/MINI" is in both Super and Mini). Edit the ages here.
 */
const AGE_GROUPS = [
    'nino' => ['label' => 'Nino', 'ages' => '4–6', 'words' => ['NINO']],
    'super' => ['label' => 'Super', 'ages' => '7–9', 'words' => ['SUPER']],
    'mini' => ['label' => 'Mini', 'ages' => '10–12', 'words' => ['MINI']],
    'maestros' => ['label' => 'Maestros', 'ages' => '12+', 'words' => ['MAESTROS']],
];

function class_in_age_group(string $name, string $group): bool
{
    foreach (AGE_GROUPS[$group]['words'] as $w) {
        if (preg_match('/(?<![A-Z])' . preg_quote($w, '/') . '(?![A-Z])/i', $name)) {
            return true;
        }
    }
    return false;
}

function classes_index(): void
{
    Auth::require();
    $status = (string) input('status', 'live');
    $type = (string) input('type', '');
    $q = (string) input('q', '');
    $showArchived = input('archived') === '1';
    $girlsOnly = input('girls') === '1';
    if (function_exists('gender_fill')) {
        gender_fill();
    }
    $age = (string) input('age', '');
    if (!isset(AGE_GROUPS[$age])) {
        $age = '';
    }
    // One-year bands by the average age of the children in the class (3 Nov 2026): 4 = 4–5 … 13 = 13–14, 14 = 14+
    // Several bands can be ticked at once, e.g. yr=4,5 for 4–5 and 5–6
    $yrs = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) input('yr', ''))), fn($y) => $y >= 4 && $y <= 14)));
    sort($yrs);
    $yr = $yrs ? implode(',', $yrs) : '';
    [$offset, $per, $page] = paging(150);

    $where = [];
    $params = [];
    $where[] = $showArchived ? 'p.archived = 1' : 'p.archived = 0';
    if (in_array($status, ['pending', 'live', 'complete'], true)) {
        $where[] = 'p.status = ?';
        $params[] = $status;
    }
    if (in_array($type, ['class', 'camp', 'team', 'other'], true)) {
        $where[] = 'p.type = ?';
        $params[] = $type;
    }
    if ($q !== '') {
        $where[] = 'p.name LIKE ?';
        $params[] = "%$q%";
    }
    if ($girlsOnly) {
        $where[] = "EXISTS (SELECT 1 FROM enrolments e2 JOIN children c2 ON c2.id = e2.child_id WHERE e2.programme_id = p.id AND e2.status = 'active' AND c2.gender = 'F')";
    }
    $whereSql = implode(' AND ', $where);
    // Classes with spaces first, then ones with no capacity set, then full classes at the bottom.
    $enrolledSql = "(SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active')";
    $order = $status === 'complete' ? 'p.ends_on DESC'
        : "(COALESCE(p.capacity, 0) > 0 AND $enrolledSql >= p.capacity), (p.capacity IS NULL OR p.capacity = 0), p.starts_on DESC, p.name";
    $select = "SELECT p.*,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active' AND e.not_renewing = 1) AS leaving,
                (SELECT COUNT(*) FROM enrolments e JOIN children c ON c.id = e.child_id WHERE e.programme_id = p.id AND e.status = 'active' AND c.gender = 'F') AS girls,
                (SELECT ROUND(AVG(TIMESTAMPDIFF(MONTH, c.date_of_birth, CURDATE())) / 12, 1)
                   FROM enrolments e JOIN children c ON c.id = e.child_id
                  WHERE e.programme_id = p.id AND e.status = 'active' AND c.date_of_birth IS NOT NULL) AS avg_age
         FROM programmes p WHERE $whereSql ORDER BY $order";

    // Age-group counts for the buttons, within the other filters.
    $names = Db::all("SELECT p.name, (SELECT ROUND(AVG(TIMESTAMPDIFF(MONTH, c.date_of_birth, CURDATE())) / 12, 1)
                   FROM enrolments e JOIN children c ON c.id = e.child_id
                  WHERE e.programme_id = p.id AND e.status = 'active' AND c.date_of_birth IS NOT NULL) AS avg_age
         FROM programmes p WHERE $whereSql", $params);
    $inYr = fn($av, int $y): bool => $av !== null && ($y === 14 ? (float) $av >= 14 : (int) floor((float) $av) === $y);
    $inAny = function ($av) use ($yrs, $inYr): bool {
        foreach ($yrs as $y) {
            if ($inYr($av, $y)) {
                return true;
            }
        }
        return false;
    };
    $ageCounts = [];
    foreach (array_keys(AGE_GROUPS) as $g) {
        $ageCounts[$g] = count(array_filter($names, fn($r) => class_in_age_group($r['name'], $g) && (!$yrs || $inAny($r['avg_age']))));
    }
    $yrCounts = [];
    for ($y = 4; $y <= 14; $y++) {
        $yrCounts[$y] = count(array_filter($names, fn($r) => ($age === '' || class_in_age_group($r['name'], $age)) && $inYr($r['avg_age'], $y)));
    }

    if ($age !== '' || $yrs) {
        // Name matching is done here rather than in SQL so it works on any MySQL version.
        $all = array_values(array_filter(Db::all($select, $params), fn($r) => ($age === '' || class_in_age_group($r['name'], $age)) && (!$yrs || $inAny($r['avg_age']))));
        $total = count($all);
        $rows = array_slice($all, $offset, $per);
    } else {
        $total = (int) Db::value("SELECT COUNT(*) FROM programmes p WHERE $whereSql", $params);
        $rows = Db::all("$select LIMIT $per OFFSET $offset", $params);
    }
    $completeCount = (int) Db::value("SELECT COUNT(*) FROM programmes WHERE status = 'complete' AND archived = 0");

    render('classes/index', compact('rows', 'total', 'per', 'page', 'status', 'type', 'q', 'showArchived', 'completeCount', 'age', 'ageCounts', 'girlsOnly', 'yr', 'yrs', 'yrCounts') + ['title' => 'Classes']);
}

/** Hide finished classes that ended before a date. Nothing is deleted; invoices and registers stay. */
function classes_archive(): void
{
    Auth::requireAdmin();
    $before = (string) input('before', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $before)) {
        flash('Pick a date.', 'bad');
        redirect('/classes?status=complete');
    }
    $n = Db::run(
        "UPDATE programmes SET archived = 1, updated_at = NOW()
         WHERE status = 'complete' AND archived = 0 AND ends_on IS NOT NULL AND ends_on < ?",
        [$before]
    )->rowCount();
    audit('archive_classes', 'programme', null, ['ended_before' => $before, 'count' => $n]);
    flash("Archived $n completed classes that ended before " . fdate($before) . '. You can bring them back from the Archived view.');
    redirect('/classes?status=complete');
}

function classes_unarchive(): void
{
    Auth::requireAdmin();
    $id = (int) input('id', 0);
    Db::run('UPDATE programmes SET archived = 0, updated_at = NOW() WHERE id = ?', [$id]);
    audit('unarchive_class', 'programme', $id);
    flash('Class restored.');
    redirect("/classes/$id");
}

function classes_show(int $id): void
{
    Auth::require();
    $class = Db::one('SELECT p.* FROM programmes p WHERE p.id = ?', [$id]) ?? not_found();
    $roster = Db::all(
        "SELECT e.*, c.first_name, c.last_name, c.date_of_birth, c.gender, c.id AS child_id, f.name AS family_name, f.id AS family_id_link,
                f.membership_status,
                (SELECT COUNT(*) FROM attendance a JOIN sessions s ON s.id = a.session_id
                  WHERE s.programme_id = e.programme_id AND a.child_id = e.child_id AND a.attended IS NOT NULL) AS marked,
                (SELECT COUNT(*) FROM attendance a JOIN sessions s ON s.id = a.session_id
                  WHERE s.programme_id = e.programme_id AND a.child_id = e.child_id AND a.attended = 1) AS present
         FROM enrolments e JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
         WHERE e.programme_id = ? ORDER BY e.status, c.first_name, c.last_name",
        [$id]
    );
    $sessions = Db::all(
        'SELECT s.*, SUM(a.attended = 1) AS present, COUNT(a.child_id) AS marked
         FROM sessions s LEFT JOIN attendance a ON a.session_id = s.id
         WHERE s.programme_id = ? GROUP BY s.id ORDER BY s.session_date DESC',
        [$id]
    );
    $notes = Db::all(
        "SELECT n.*, COALESCE(u.name, n.author_name) AS author FROM notes n LEFT JOIN users u ON u.id = n.user_id
         WHERE n.related_type = 'programme' AND n.related_id = ? ORDER BY n.created_at DESC LIMIT 20",
        [$id]
    );
    $invoiceSummary = Db::one(
        "SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS total, COALESCE(SUM(paid_amount),0) AS paid,
                SUM(status IN ('not_paid','part_paid')) AS unpaid
         FROM invoices WHERE programme_id = ? AND status <> 'void'",
        [$id]
    );
    // Each family's invoice position for this class, so the roster shows who still owes.
    $invByFam = [];
    $rank = ['paid' => 1, 'part_paid' => 2, 'not_paid' => 3];
    foreach (Db::all("SELECT family_id, status, total, paid_amount FROM invoices WHERE programme_id = ? AND status IN ('not_paid','part_paid','paid')", [$id]) as $iv) {
        $fid = (int) $iv['family_id'];
        $cur = $invByFam[$fid] ?? ['status' => 'paid', 'owed' => 0.0, 'n' => 0];
        if ($cur['n'] === 0 || $rank[$iv['status']] > $rank[$cur['status']]) {
            $cur['status'] = $iv['status'];
        }
        if ($iv['status'] !== 'paid') {
            $cur['owed'] += max(0, (float) $iv['total'] - (float) $iv['paid_amount']);
        }
        $cur['n']++;
        $invByFam[$fid] = $cur;
    }
    // Every invoice for this class with its payments, for the Invoices card (30 Oct 2026).
    $classInvoices = Db::all(
        "SELECT i.id, i.family_id, i.total, i.paid_amount, i.status, i.method, i.issued_on, i.paid_on, f.name AS family_name, f.legacy_id AS cs
         FROM invoices i LEFT JOIN families f ON f.id = i.family_id WHERE i.programme_id = ? ORDER BY f.name, i.id",
        [$id]
    );
    $invPays = [];
    if ($classInvoices) {
        $ids = implode(',', array_map(fn($r) => (int) $r['id'], $classInvoices));
        foreach (Db::all("SELECT invoice_id, amount, paid_on, method FROM invoice_payments WHERE invoice_id IN ($ids)
                          UNION ALL SELECT invoice_id, amount, paid_on, method FROM invoice_6b_payments WHERE invoice_id IN ($ids)
                          ORDER BY paid_on") as $p) {
            $invPays[(int) $p['invoice_id']][] = $p;
        }
    }
    render('classes/show', compact('class', 'roster', 'sessions', 'notes', 'invoiceSummary', 'invByFam', 'classInvoices', 'invPays') + ['title' => $class['name']]);
}

function classes_add_note(int $id): void
{
    add_note('programme', $id, "/classes/$id");
}

/** The class's most recent session day on or before today (skipping closed days); today if the class has no day set. */
function register_default_date(array $class): string
{
    $day = trim((string) ($class['day_of_week'] ?? ''));
    $d = strtotime(date('Y-m-d'));
    if ($day === '') {
        return date('Y-m-d', $d);
    }
    for ($i = 0; $i < 70; $i++, $d = strtotime('-1 day', $d)) {
        $ds = date('Y-m-d', $d);
        if (strcasecmp(date('l', $d), $day) === 0 && !(function_exists('class_closed') && class_closed($ds))) {
            return $ds;
        }
    }
    return date('Y-m-d');
}

function register_form(int $id): void
{
    Auth::require();
    $class = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    // Default to the class's most recent session day, not today (5 Nov 2026: Tuesday/Wednesday registers were
    // being saved under Thursday's date because the page opened on today).
    $date = (string) input('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = register_default_date($class);
    }
    $session = Db::one('SELECT * FROM sessions WHERE programme_id = ? AND session_date = ?', [$id, $date]);
    $children = Db::all(
        "SELECT c.id, c.first_name, c.last_name, c.medical_info <> '' AS has_medical, e.trial, e.trial_on, e.status = 'active' AND e.not_renewing = 1 AS not_renewing, e.not_renewing_reason,
                a.attended, a.note
         FROM enrolments e JOIN children c ON c.id = e.child_id
         LEFT JOIN attendance a ON a.child_id = c.id AND a.session_id = ?
         WHERE e.programme_id = ? AND (e.status = 'active' OR a.child_id IS NOT NULL)
         ORDER BY c.first_name, c.last_name",
        [$session['id'] ?? 0, $id]
    );
    render('registers/form', compact('class', 'date', 'session', 'children') + ['title' => 'Register — ' . $class['name']]);
}

function register_save(int $id): void
{
    Auth::require();
    Db::one('SELECT id FROM programmes WHERE id = ?', [$id]) ?? not_found();
    $date = (string) input('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        flash('Pick a valid date.', 'bad');
        redirect("/classes/$id/register");
    }
    $marks = $_POST['attended'] ?? [];
    $notes = $_POST['note'] ?? [];
    if (!is_array($marks)) {
        $marks = [];
    }
    $enrolled = array_map(fn($r) => (int) $r['child_id'], Db::all('SELECT child_id FROM enrolments WHERE programme_id = ?', [$id]));

    $pdo = Db::pdo();
    stars_table();
    medals_table(); // CREATE TABLE commits, so before the transaction
    closures_table();
    medal_term_weeks(Db::one('SELECT * FROM programmes WHERE id = ?', [$id])); // before the transaction: CREATE TABLE commits (5 Nov 2026)
    $pdo->beginTransaction();
    try {
        Db::run(
            'INSERT INTO sessions (programme_id, session_date, taken_by, updated_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE taken_by = VALUES(taken_by), updated_at = NOW(), no_session = 0, no_session_reason = NULL',
            [$id, $date, Auth::id()]
        );
        $sessionId = (int) Db::value('SELECT id FROM sessions WHERE programme_id = ? AND session_date = ?', [$id, $date]);
        $present = 0;
        foreach ($enrolled as $childId) {
            $raw = $marks[$childId] ?? '';
            $attended = $raw === '1' ? 1 : ($raw === '0' ? 0 : null);
            $present += (int) ($attended === 1);
            $note = isset($notes[$childId]) && is_string($notes[$childId]) ? mb_substr(trim($notes[$childId]), 0, 255) : null;
            Db::run(
                'INSERT INTO attendance (session_id, child_id, attended, note) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE attended = VALUES(attended), note = VALUES(note)',
                [$sessionId, $childId, $attended, $note ?: null]
            );
        }
        $newMedals = medals_save($id, $date, array_intersect(array_map('intval', array_keys(array_filter((array) ($_POST['medal'] ?? [])))), $enrolled));
        $newStars = stars_save($id, $date, array_intersect(array_map('intval', array_keys(array_filter((array) ($_POST['star'] ?? [])))), $enrolled));
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    audit('register_saved', 'programme', $id, ['date' => $date, 'present' => $present]);
    $classDay = trim((string) Db::value('SELECT day_of_week FROM programmes WHERE id = ?', [$id]));
    $dayNote = $classDay !== '' && strcasecmp(date('l', strtotime($date)), $classDay) !== 0
        ? ' Check the date: ' . fdate($date, 'l j M') . ' isn\'t a ' . $classDay . ', the day this class runs.' : '';
    register_followups($id, $date);
    flash("Register saved for " . fdate($date) . ": $present present." . ($newMedals ? " $newMedals new " . ($newMedals === 1 ? 'medal' : 'medals') . ' 🏅 noted on the families.' : '') . ($newStars ? ' ⭐ Player of the Week noted for ' . $newStars . ($newStars === 1 ? ' child.' : ' children.') : '') . $dayNote, $dayNote ? 'warn' : 'ok');
    redirect("/classes/$id");
}

/* ---------- Create, edit and copy classes ---------- */

const CLASS_DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const CLASS_TYPES = ['class' => 'Class', 'camp' => 'Camp', 'team' => 'Team', 'other' => 'Other'];
const CLASS_STATUSES = ['pending' => 'Pending (not started)', 'live' => 'Live', 'complete' => 'Complete'];

/** Best-effort split of a name like "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" into its parts. */
function class_name_parts(string $name): array
{
    $parts = ['code' => '', 'time' => '', 'term' => '', 'coach' => '', 'pitch' => '', 'ages' => []];
    if (preg_match('/^\s*([A-Za-z]{1,3}\d+)\.*/', $name, $m)) {
        $parts['code'] = strtoupper($m[1]);
    }
    $rest = preg_replace('/^\s*[A-Za-z]{1,3}\d+\.*\s*/', '', $name);
    if (preg_match('/(?<!\d)(\d{1,2}[.:]\d{2}\s*(?:am|pm)?)/i', $rest, $m)) {
        $parts['time'] = strtolower(str_replace(' ', '', $m[1]));
    }
    if (preg_match('/\(([^)]*\d{4})\)?/', $name, $m)) {
        $parts['term'] = trim($m[1]);
    }
    if (preg_match('/\bP(\d{1,3})\b/', $name, $m)) {
        $parts['pitch'] = $m[1];
    }
    // Coach = the words between the term bracket (or the day) and the pitch
    if (preg_match('/\)\s*(.*?)\s*\bP\d{1,3}\b/', $name, $m) || preg_match('/(?:' . implode('|', CLASS_DAYS) . ')\s*(.*?)\s*\bP\d{1,3}\b/i', $name, $m)) {
        $parts['coach'] = trim(preg_replace('/\(.*$/', '', $m[1]));
    }
    foreach (AGE_GROUPS as $k => $g) {
        if (class_in_age_group($name, $k)) {
            $parts['ages'][] = $k;
        }
    }
    return $parts;
}

function class_form_defaults(): array
{
    // Default dates: the term after the current one
    [, $currentEnd] = term_range(date('Y-m-d'));
    [$from, $to] = term_range(date('Y-m-d', strtotime($currentEnd . ' +1 day')));
    return ['id' => null, 'name' => '', 'type' => 'class', 'status' => 'pending', 'day_of_week' => '', 'age_band' => '',
        'starts_on' => $from, 'ends_on' => $to, 'capacity' => '', 'price' => ''];
}

function class_form_input(): array
{
    $type = (string) input('type', 'class');
    $status = (string) input('status', 'pending');
    $day = (string) input('day_of_week', '');
    $cap = (string) input('capacity', '');
    return [
        'name' => mb_substr(preg_replace('/\s+/', ' ', (string) input('name', '')), 0, 255),
        'type' => isset(CLASS_TYPES[$type]) ? $type : 'class',
        'status' => isset(CLASS_STATUSES[$status]) ? $status : 'pending',
        'day_of_week' => in_array($day, CLASS_DAYS, true) ? $day : null,
        'age_band' => mb_substr((string) input('age_band', ''), 0, 60) ?: null,
        'starts_on' => (string) input('starts_on', '') ?: null,
        'ends_on' => (string) input('ends_on', '') ?: null,
        'capacity' => $cap === '' ? null : (ctype_digit($cap) ? (int) $cap : -1),
        'price' => parse_money(input('price', '')),
    ];
}

function class_form_errors(array $c, ?int $id): array
{
    $errors = [];
    if ($c['name'] === '') {
        $errors['name'] = 'Give the class a name.';
    }
    foreach (['starts_on', 'ends_on'] as $k) {
        if ($c[$k] !== null && !valid_date($c[$k])) {
            $errors[$k] = 'Enter a real date.';
        }
    }
    if (!isset($errors['starts_on']) && !isset($errors['ends_on']) && $c['starts_on'] && $c['ends_on'] && $c['ends_on'] < $c['starts_on']) {
        $errors['ends_on'] = 'The last session is before the first.';
    }
    if ($c['starts_on'] && !isset($errors['starts_on']) && $c['day_of_week'] && date('l', strtotime($c['starts_on'])) !== $c['day_of_week']) {
        $errors['starts_on'] = 'That date is a ' . date('l', strtotime($c['starts_on'])) . ', but the class is on ' . $c['day_of_week'] . 's.';
    }
    if ($c['capacity'] === -1) {
        $errors['capacity'] = 'Enter a whole number, or leave it blank.';
    }
    if ((string) input('price', '') !== '' && $c['price'] === null) {
        $errors['price'] = 'Enter an amount like 180.00.';
    }
    if (!$errors && Db::value('SELECT id FROM programmes WHERE name = ? AND archived = 0 AND id <> ?', [$c['name'], $id ?? 0])) {
        $errors['name'] = 'There is already a class with exactly this name.';
    }
    return $errors;
}

/** Other live/pending classes on the same day, time and pitch with overlapping dates. */
function class_clashes(array $c, ?int $id): array
{
    $slot = class_slot($c);
    if (!$slot || $slot['pitch'] === '' || !$c['day_of_week']) {
        return [];
    }
    $out = [];
    foreach (Db::all(
        "SELECT id, name, starts_on, ends_on FROM programmes
         WHERE archived = 0 AND status IN ('pending','live') AND day_of_week = ? AND id <> ?
           AND (? IS NULL OR ends_on IS NULL OR ends_on >= ?) AND (? IS NULL OR starts_on IS NULL OR starts_on <= ?)",
        [$c['day_of_week'], $id ?? 0, $c['starts_on'], $c['starts_on'], $c['ends_on'], $c['ends_on']]
    ) as $o) {
        $os = class_slot($o);
        if ($os && $os['time'] === $slot['time'] && $os['pitch'] === $slot['pitch']) {
            $out[] = $o;
        }
    }
    return $out;
}

function class_form_render(array $class, string $mode, array $errors, ?array $copiedFrom = null): void
{
    $parts = class_name_parts((string) $class['name']);
    if ($mode === 'new' && $class['name'] === '' && $class['starts_on']) {
        $parts['term'] = class_term_label((string) $class['starts_on']);
    }
    $coaches = array_column(Db::all("SELECT name FROM staff WHERE active = 1 ORDER BY name"), 'name');
    $title = $mode === 'new' ? 'New class' : 'Edit ' . $class['name'];
    render('classes/form', compact('class', 'mode', 'errors', 'parts', 'coaches', 'copiedFrom') + ['title' => $title]);
}

/** "Sep-Dec 2026" style label used in class names. */
function class_term_label(string $date): string
{
    // A class starting in the last week before a term belongs to that term (Monday 31 Aug 2026 is Sep-Dec)
    $date = date('Y-m-d', strtotime($date . ' +7 days'));
    $y = substr($date, 0, 4);
    $m = (int) substr($date, 5, 2);
    return ($m <= 3 ? 'Jan-Mar' : ($m <= 8 ? 'Apr-Jul' : 'Sep-Dec')) . ' ' . $y;
}

function classes_new(): void
{
    Auth::requireAdmin();
    $class = class_form_defaults();
    $from = null;
    if ($fromId = (int) input('from', 0)) {
        $from = Db::one('SELECT * FROM programmes WHERE id = ?', [$fromId]) ?? not_found();
        $class = array_intersect_key($from, $class) + $class;
        $class['id'] = null;
        $class['status'] = 'pending';
        $class['name'] = $from['name'] . ' (copy)';
    }
    class_form_render($class, 'new', [], $from);
}

function classes_create(): void
{
    Auth::requireAdmin();
    $c = class_form_input();
    $errors = class_form_errors($c, null);
    if ($errors) {
        class_form_render($c + ['id' => null], 'new', $errors);
        return;
    }
    $id = Db::insert('programmes', $c + ['updated_at' => date('Y-m-d H:i:s')]);
    audit('class_created', 'programme', $id, ['name' => $c['name'], 'copied_from' => (int) input('copied_from', 0) ?: null]);
    $clash = class_clashes($c, $id);
    flash($c['name'] . ' created.' . ($clash ? ' Note: ' . $clash[0]['name'] . ' is on the same pitch at the same time.' : ''), $clash ? 'bad' : 'ok');
    redirect("/classes/$id");
}

function classes_edit(int $id): void
{
    Auth::requireAdmin();
    $class = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    class_form_render($class, 'edit', []);
}

function classes_update(int $id): void
{
    Auth::requireAdmin();
    $old = Db::one('SELECT * FROM programmes WHERE id = ?', [$id]) ?? not_found();
    $c = class_form_input();
    $errors = class_form_errors($c, $id);
    if ($errors) {
        class_form_render($c + ['id' => $id, 'archived' => $old['archived']], 'edit', $errors);
        return;
    }
    $changed = [];
    foreach ($c as $k => $v) {
        $was = $old[$k];
        $same = in_array($k, ['price'], true) ? ($was === null ? $v === null : $v !== null && abs((float) $was - $v) < 0.005)
            : (string) $was === (string) $v;
        if (!$same) {
            $changed[$k] = [$was, $v];
        }
    }
    if (!$changed) {
        flash('Nothing changed.');
        redirect("/classes/$id");
    }
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($c)));
    Db::run("UPDATE programmes SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($c), $id]);
    audit('class_updated', 'programme', $id, $changed);
    $msg = 'Saved.';
    if (isset($changed['price'])) {
        $msg .= ' The new price is used for invoices raised from now on; existing invoices are unchanged.';
    }
    $clash = class_clashes($c, $id);
    if ($clash) {
        $msg .= ' Note: ' . $clash[0]['name'] . ' is on the same pitch at the same time.';
    }
    flash($msg, $clash ? 'bad' : 'ok');
    redirect("/classes/$id");
}