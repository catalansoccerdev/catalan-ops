<?php
declare(strict_types=1);

/*
 * Catalan Masterclass (8 Dec 2026). A side project inside Ops, open only to logins with Masterclass access
 * (Matt, Maki, Olly and Ben to start with). An invitation-only full day for hand-picked 8–10 year olds.
 *
 * Self-contained on purpose: players, payments and emails live in the mc_* tables only. Nothing here creates
 * enrolments, invoices, sales, tags or credits, so the Masterclass never counts towards classes, renewals,
 * retention, Direct Debits, payment reminders, autopilot chases or the sales tracker.
 *
 *   Players    children picked from Ops families (by class or by name). Status, group, who picked them.
 *   Payments   price per child; paid amount, method and date. Stripe payments tick themselves off:
 *              api_stripe (controllers/booking.php) hands non-booking checkouts to mc_stripe_paid().
 *              Each family's emails carry a personal Stripe link (client_reference_id=mc-{id}-{ref}), so the
 *              payment lands on the right child. Payments through the plain link are matched by email or the
 *              child's name, and anything unclear waits in "Payments to match".
 *   Emails     editable HTML templates in timeline order (invitation, reminder, last call, reserve offer,
 *              booked, joining instructions, thank you). Sent one at a time or in bulk after a preview,
 *              from inbox@ (a copy goes in Sent and a note on the family's record).
 * Tables are created in code (mc_ready), like Paris 2027. Template wording is seeded from storage/mc_templates.json.
 *
 * More than one Masterclass (9 Dec 2026, Matt): each Masterclass is a row in mc_events with its own details
 * (date, times, price, coaches, links, costs... as JSON in mc_events.settings), its own players, emails and payments.
 * "New masterclass" can bring the details, the emails (planned dates moved to fit the new date) and the players
 * (everyone, those who paid, or those who came) across from an earlier one. The page shows one Masterclass at a time
 * (?ev=, remembered in the session). mc_setting() reads the current Masterclass for the per-Masterclass keys
 * (MC_EVENT_KEYS); the mailbox and badge are shared by all.
 *
 * Hot leads, held places and not interested (9 Dec 2026, Olly): "Place held" is a parent who has promised to pay
 * later (e.g. cash on Monday): it takes a place, shows on the confirmed list and the register, and the "not paid yet"
 * chasers skip it. promise_on / promise_how say when and how (red once the date has passed). "Hot lead" is a parent
 * checking dates (promise_on = when to follow up); they still get the chasers. "Declined" is shown as "Not interested".
 * Lists put hot leads at the top and not interested at the bottom (MC_ORDER), each with its own colour and tab.
 */

const MC_STATUSES = ['picked' => 'Picked', 'invited' => 'Invited', 'hot' => 'Hot lead', 'held' => 'Place held', 'booked' => 'Booked',
    'reserve' => 'Reserve list', 'declined' => 'Not interested', 'cancelled' => 'Cancelled'];
/** List order: hot leads at the top, not interested at the very bottom. */
const MC_ORDER = ['hot', 'held', 'booked', 'invited', 'picked', 'reserve', 'cancelled', 'declined'];
const MC_METHODS = ['stripe' => 'Stripe', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'card' => 'Card machine', 'other' => 'Other'];
const MC_AUDIENCES = ['unpaid' => 'Not paid yet', 'reserve' => 'Reserve list', 'paid' => 'Paid', 'all' => 'Anyone'];
const MC_VARS = ['parent', 'child', 'child_full', 'coach', 'coaches', 'date', 'time', 'price', 'deadline', 'link', 'voucher', 'badge', 'invoice_no'];
/** Details that belong to each Masterclass (the rest of mc_settings is shared). */
const MC_EVENT_KEYS = ['title', 'event_date', 'times', 'price', 'deadline', 'places', 'age_min', 'age_max', 'pick_age_min', 'pick_age_max',
    'coaches', 'stripe_link', 'stripe_link_id', 'voucher_link', 'cost_venue', 'cost_assistant', 'cost_per_child', 'notes'];
/** Details that are never copied to a new Masterclass (each needs its own). */
const MC_NO_COPY = ['title', 'event_date', 'deadline', 'stripe_link', 'stripe_link_id', 'voucher_link', 'notes'];
/** The date the original email wording was planned around (the first Masterclass). */
const MC_SEED_DATE = '2026-12-28';
const MC_DEFAULTS = [
    'title' => 'Catalan Masterclass',
    'event_date' => '',
    'times' => '10am to 3pm',
    'price' => '50.00',
    'deadline' => '',
    'coaches' => '',
    'places' => '20',
    'age_min' => '8',
    'age_max' => '10',
    'pick_age_min' => '7',
    'pick_age_max' => '11',
    'stripe_link' => '',
    'stripe_link_id' => '',
    'voucher_link' => '',
    'badge_url' => 'https://ops.catalansoccer.com/assets/masterclass-badge.png',
    'from_box' => 'inbox',
    'cost_venue' => '100.00',
    'cost_assistant' => '50.00',
    'cost_per_child' => '2.00',
    'notes' => '',
];

function mc_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    Db::run("CREATE TABLE IF NOT EXISTS mc_settings (k VARCHAR(40) PRIMARY KEY, v TEXT NULL) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_access (user_id INT UNSIGNED PRIMARY KEY, added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_events (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        settings MEDIUMTEXT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'open',
        copied_from INT UNSIGNED NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_entries (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_id INT UNSIGNED NOT NULL DEFAULT 0,
        ref CHAR(8) NOT NULL,
        family_id INT UNSIGNED NULL,
        child_id INT UNSIGNED NULL,
        child_name VARCHAR(160) NOT NULL,
        parent_name VARCHAR(190) NULL,
        email VARCHAR(190) NULL,
        phone VARCHAR(40) NULL,
        class_name VARCHAR(255) NULL,
        picked_by VARCHAR(80) NULL,
        grp TINYINT UNSIGNED NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'picked',
        price DECIMAL(8,2) NOT NULL DEFAULT 0,
        paid_amount DECIMAL(8,2) NOT NULL DEFAULT 0,
        paid_at DATETIME NULL,
        pay_method VARCHAR(12) NULL,
        stripe_session VARCHAR(255) NULL,
        promise_on DATE NULL,
        promise_how VARCHAR(12) NULL,
        attended TINYINT(1) NOT NULL DEFAULT 0,
        notes TEXT NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_mc_ref (ref),
        UNIQUE KEY uq_mc_ev_child (event_id, child_id),
        KEY idx_mc_family (family_id),
        KEY idx_mc_email (email)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_templates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_id INT UNSIGNED NOT NULL DEFAULT 0,
        tkey VARCHAR(30) NOT NULL,
        name VARCHAR(80) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        html MEDIUMTEXT NOT NULL,
        audience VARCHAR(10) NOT NULL DEFAULT 'all',
        planned_on DATE NULL,
        sort INT NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1,
        updated_by INT UNSIGNED NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_mc_ev_tkey (event_id, tkey)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_sends (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        entry_id INT UNSIGNED NOT NULL,
        template_id INT UNSIGNED NULL,
        tkey VARCHAR(30) NULL,
        subject VARCHAR(255) NOT NULL,
        to_email VARCHAR(190) NOT NULL,
        ok TINYINT(1) NOT NULL DEFAULT 1,
        error VARCHAR(255) NULL,
        mail_msg_id INT UNSIGNED NULL,
        sent_by INT UNSIGNED NULL,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_mcs_entry (entry_id, tkey)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mc_payments (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_id INT UNSIGNED NULL,
        stripe_session VARCHAR(255) NOT NULL,
        amount DECIMAL(8,2) NOT NULL DEFAULT 0,
        email VARCHAR(190) NULL,
        name VARCHAR(190) NULL,
        phone VARCHAR(40) NULL,
        fields TEXT NULL,
        client_ref VARCHAR(200) NULL,
        entry_ids VARCHAR(255) NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'unmatched',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resolved_by INT UNSIGNED NULL,
        resolved_at DATETIME NULL,
        UNIQUE KEY uq_mcp_session (stripe_session)
    ) $cs");
    $ready = true;
    mc_migrate();
    mc_migrate3();
    mc_seed();
    mc_migrate4();
}

/* Latest class (17 Dec 2026, Matt): "only show the latest class a child has attended and not all their classes".
   Class names carry their term, e.g. "M5. 4.30 Monday (Sep-Dec 2026) Maki P4 SUPER" (also "(Sep-Dec 2026 Chris" with a broken bracket). */

/** First day of the term in a class name ("(Sep-Dec 2026" gives 2026-09-01), or null when the name has no term. */
function mc_term_start(string $name): ?string
{
    $mon = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    if (!preg_match('/\(\s*(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s*[-\x{2013}]\s*(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s*(\d{4})/iu', $name, $m)) {
        return null;
    }
    return sprintf('%04d-%02d-01', (int) $m[2], $mon[strtolower($m[1])]);
}

/**
 * Each child's latest weekly class: their places that are still active (else, for children who have left, every place),
 * then the newest term that has already started (so next term's class, not attended yet, is skipped unless it's all they have).
 * If that still leaves two or more classes in the same term, the one they were last marked as attending on a register wins
 * (17 Dec 2026); with no registers for any of them, they all show. Returns child id => class name ('' when no weekly class).
 */
function mc_latest_classes(array $childIds, ?string $today = null): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $childIds))));
    if (!$ids) {
        return [];
    }
    $today ??= date('Y-m-d');
    $by = [];
    foreach (array_chunk($ids, 500) as $chunk) {
        $rows = Db::all('SELECT en.child_id, en.status, p.id AS pid, p.name FROM enrolments en JOIN programmes p ON p.id = en.programme_id
            WHERE en.child_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ") AND p.type = 'class' AND p.day_of_week <> ''", $chunk);
        foreach ($rows as $r) {
            $by[(int) $r['child_id']][] = $r;
        }
    }
    $out = array_fill_keys($ids, '');
    $ties = []; // child id => [class name => [programme ids]]
    foreach ($by as $cid => $rows) {
        $active = array_values(array_filter($rows, fn($r) => $r['status'] === 'active'));
        $pool = $active ?: $rows;
        $started = [];
        $future = [];
        $undated = [];
        foreach ($pool as $r) {
            $name = trim((string) $r['name']);
            $start = mc_term_start($name);
            if ($start === null) {
                $undated[$name][] = (int) $r['pid'];
            } elseif ($start <= $today) {
                $started[$start][$name][] = (int) $r['pid'];
            } else {
                $future[$start][$name][] = (int) $r['pid'];
            }
        }
        if ($started) {
            krsort($started);
            $pick = reset($started);
        } elseif ($future) {
            ksort($future);
            $pick = reset($future);
        } else {
            $pick = $undated;
        }
        if (count($pick) > 1) {
            $ties[$cid] = $pick;
        }
        $names = array_keys($pick);
        sort($names);
        $out[$cid] = implode(' · ', $names);
    }
    // Same-term ties: the class they last attended (registers taken in Ops: attendance.attended = 1)
    if ($ties) {
        $pids = [];
        foreach ($ties as $pick) {
            foreach ($pick as $list) {
                $pids = array_merge($pids, $list);
            }
        }
        $pids = array_values(array_unique($pids));
        $last = [];
        try {
            foreach (array_chunk(array_keys($ties), 500) as $chunk) {
                $rows = Db::all('SELECT a.child_id, s.programme_id, MAX(s.session_date) AS last FROM attendance a JOIN sessions s ON s.id = a.session_id
                    WHERE a.attended = 1 AND a.child_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')
                    AND s.programme_id IN (' . implode(',', array_fill(0, count($pids), '?')) . ') AND s.session_date <= ?
                    GROUP BY a.child_id, s.programme_id', array_merge($chunk, $pids, [$today]));
                foreach ($rows as $r) {
                    $last[(int) $r['child_id']][(int) $r['programme_id']] = (string) $r['last'];
                }
            }
        } catch (Throwable) {
            $last = []; // no registers to go on: show them all
        }
        foreach ($ties as $cid => $pick) {
            $best = '';
            $names = [];
            foreach ($pick as $name => $list) {
                $d = '';
                foreach ($list as $pid) {
                    $d = max($d, $last[$cid][$pid] ?? '');
                }
                if ($d === '') {
                    continue;
                }
                if ($d > $best) {
                    $best = $d;
                    $names = [$name];
                } elseif ($d === $best) {
                    $names[] = $name;
                }
            }
            if ($names) {
                sort($names);
                $out[$cid] = implode(' · ', $names);
            }
        }
    }
    return $out;
}

function mc_latest_class(int $childId): string
{
    return mc_latest_classes([$childId])[$childId] ?? '';
}

/** One-off tidy-up (17 Dec 2026): players added before this showed every class they've ever been in; keep only the latest.
    Schema 4 did it by term; schema 5 (same day) re-runs it with the register tie-break for children in two classes this term. */
function mc_migrate4(): void
{
    if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 5) {
        return;
    }
    Db::value("SELECT GET_LOCK('ops_mc_migrate', 20)");
    try {
        if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 5) {
            return;
        }
        $rows = Db::all('SELECT id, child_id, class_name FROM mc_entries WHERE child_id IS NOT NULL');
        $latest = mc_latest_classes(array_column($rows, 'child_id'));
        foreach ($rows as $r) {
            $new = mb_substr($latest[(int) $r['child_id']] ?? '', 0, 255);
            if ($new !== '' && $new !== (string) $r['class_name']) {
                Db::run('UPDATE mc_entries SET class_name = ? WHERE id = ?', [$new, (int) $r['id']]);
            }
        }
        Db::run("INSERT INTO mc_settings (k, v) VALUES ('schema_v', '5') ON DUPLICATE KEY UPDATE v = '5'");
    } finally {
        Db::value("SELECT RELEASE_LOCK('ops_mc_migrate')");
    }
}

/** One-off upgrade (9 Dec 2026, held places and hot leads): when they said they'd pay, or when to follow up, and how. */
function mc_migrate3(): void
{
    if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 3) {
        return;
    }
    Db::value("SELECT GET_LOCK('ops_mc_migrate', 20)");
    try {
        if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 3) {
            return;
        }
        if (!Db::one("SHOW COLUMNS FROM mc_entries LIKE 'promise_on'")) {
            Db::run('ALTER TABLE mc_entries ADD COLUMN promise_on DATE NULL AFTER stripe_session');
        }
        if (!Db::one("SHOW COLUMNS FROM mc_entries LIKE 'promise_how'")) {
            Db::run('ALTER TABLE mc_entries ADD COLUMN promise_how VARCHAR(12) NULL AFTER promise_on');
        }
        Db::run("INSERT INTO mc_settings (k, v) VALUES ('schema_v', '3') ON DUPLICATE KEY UPDATE v = '3'");
    } finally {
        Db::value("SELECT RELEASE_LOCK('ops_mc_migrate')");
    }
}

/**
 * One-off upgrade (9 Dec 2026) of the first, single-Masterclass tables: add event_id, make "one child once" and
 * "one email key" per Masterclass, and turn the old settings into Masterclass no. 1 (everything moves onto it).
 */
function mc_migrate(): void
{
    if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 2) {
        return;
    }
    Db::value("SELECT GET_LOCK('ops_mc_migrate', 20)");
    try {
        if ((int) Db::value("SELECT v FROM mc_settings WHERE k = 'schema_v'") >= 2) {
            return;
        }
        $col = fn(string $t, string $c) => (bool) Db::one("SHOW COLUMNS FROM $t LIKE '$c'");
        $idx = fn(string $t, string $i) => (bool) Db::one("SHOW INDEX FROM $t WHERE Key_name = '$i'");
        if (!$col('mc_entries', 'event_id')) {
            Db::run('ALTER TABLE mc_entries ADD COLUMN event_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER id');
        }
        if ($idx('mc_entries', 'uq_mc_child')) {
            Db::run('ALTER TABLE mc_entries DROP INDEX uq_mc_child');
        }
        if (!$idx('mc_entries', 'uq_mc_ev_child')) {
            Db::run('ALTER TABLE mc_entries ADD UNIQUE KEY uq_mc_ev_child (event_id, child_id)');
        }
        if (!$col('mc_templates', 'event_id')) {
            Db::run('ALTER TABLE mc_templates ADD COLUMN event_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER id');
        }
        if ($idx('mc_templates', 'uq_mc_tkey')) {
            Db::run('ALTER TABLE mc_templates DROP INDEX uq_mc_tkey');
        }
        if (!$idx('mc_templates', 'uq_mc_ev_tkey')) {
            Db::run('ALTER TABLE mc_templates ADD UNIQUE KEY uq_mc_ev_tkey (event_id, tkey)');
        }
        if (!$col('mc_payments', 'event_id')) {
            Db::run('ALTER TABLE mc_payments ADD COLUMN event_id INT UNSIGNED NULL AFTER id');
        }
        if ((int) Db::value('SELECT COUNT(*) FROM mc_events') === 0) {
            $old = [];
            foreach (Db::all('SELECT k, v FROM mc_settings') as $r) {
                $old[$r['k']] = (string) $r['v'];
            }
            // What the first Masterclass used before it had its own row (Matt, 8 Dec 2026)
            $legacy = ['event_date' => MC_SEED_DATE, 'deadline' => 'Sunday 20 December', 'coaches' => 'Maki and Olly'];
            $set = [];
            foreach (MC_EVENT_KEYS as $k) {
                $set[$k] = ($old[$k] ?? '') !== '' ? $old[$k] : (string) ($legacy[$k] ?? (MC_DEFAULTS[$k] ?? ''));
            }
            $first = Db::insert('mc_events', ['settings' => json_encode($set, JSON_UNESCAPED_UNICODE), 'status' => 'open']);
        } else {
            $first = (int) Db::value('SELECT MIN(id) FROM mc_events');
        }
        Db::run('UPDATE mc_entries SET event_id = ? WHERE event_id = 0', [$first]);
        Db::run('UPDATE mc_templates SET event_id = ? WHERE event_id = 0', [$first]);
        Db::run('UPDATE mc_payments SET event_id = ? WHERE event_id IS NULL', [$first]);
        Db::run("INSERT INTO mc_settings (k, v) VALUES ('schema_v', '2') ON DUPLICATE KEY UPDATE v = '2'");
        mc_setting('__reset');
    } finally {
        Db::value("SELECT RELEASE_LOCK('ops_mc_migrate')");
    }
}

/** First run: who can open it (the Paris 2027 logins, i.e. Matt, Ben and Olly, plus Maki) and the email wording. */
function mc_seed(): void
{
    if ((int) Db::value('SELECT COUNT(*) FROM mc_access') === 0) {
        $ids = [];
        try {
            $ids = array_map('intval', array_column(Db::all('SELECT id FROM users WHERE active = 1 AND paris_access = 1'), 'id'));
        } catch (Throwable) {
        }
        $ids = array_merge($ids, array_map('intval', array_column(Db::all("SELECT id FROM users WHERE active = 1 AND name LIKE 'Maki%'"), 'id')));
        if (!$ids) {
            $ids = array_map('intval', array_column(Db::all("SELECT id FROM users WHERE active = 1 AND role = 'admin'"), 'id'));
        }
        foreach (array_unique($ids) as $uid) {
            Db::run('INSERT IGNORE INTO mc_access (user_id) VALUES (?)', [$uid]);
        }
    }
    // Any Masterclass without emails gets the original wording, planned around its date
    foreach (mc_events() as $id => $ev) {
        if (!Db::value('SELECT id FROM mc_templates WHERE event_id = ? LIMIT 1', [$id])) {
            mc_copy_templates($id, null, (string) ($ev['s']['event_date'] ?? ''));
        }
    }
}

/** Days from one date to another (Y-m-d). */
function mc_days(string $from, string $to): int
{
    return (int) round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400);
}

function mc_shift(?string $d, ?int $days): ?string
{
    return $d && $days !== null ? date('Y-m-d', (int) strtotime($d . ' 12:00 ' . ($days >= 0 ? '+' : '') . $days . ' days')) : null;
}

/**
 * Give a Masterclass its emails: copied from another Masterclass ($fromEvent) or the original wording ($fromEvent null).
 * Planned dates move by the gap between the two Masterclass dates; with no new date they're left blank.
 */
function mc_copy_templates(int $eventId, ?int $fromEvent, string $newDate): int
{
    if ($fromEvent) {
        $src = Db::all('SELECT * FROM mc_templates WHERE event_id = ? ORDER BY sort, id', [$fromEvent]);
        $srcDate = (string) (mc_events()[$fromEvent]['s']['event_date'] ?? '');
    } else {
        $src = array_values(mc_template_defaults());
        $srcDate = MC_SEED_DATE;
    }
    $shift = $newDate !== '' && $srcDate !== '' ? mc_days($srcDate, $newDate) : null;
    $n = 0;
    foreach ($src as $t) {
        Db::insert('mc_templates', ['event_id' => $eventId, 'tkey' => $t['tkey'], 'name' => $t['name'], 'subject' => $t['subject'], 'html' => $t['html'],
            'audience' => $t['audience'], 'planned_on' => mc_shift($t['planned_on'] ?? null, $shift), 'sort' => (int) $t['sort'],
            'active' => (int) ($t['active'] ?? 1), 'updated_by' => Auth::id(), 'updated_at' => date('Y-m-d H:i:s')]);
        $n++;
    }
    return $n;
}

/* ---------------------------------------------------------------- which Masterclass */

/** Every Masterclass, keyed by id, with its details decoded into ['s']. */
function mc_events(): array
{
    $out = [];
    foreach (Db::all('SELECT * FROM mc_events ORDER BY id') as $r) {
        $r['s'] = json_decode((string) $r['settings'], true) ?: [];
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

/** "Catalan Masterclass · Mon 28 Dec 2026" */
function mc_event_label(array $ev): string
{
    $d = (string) ($ev['s']['event_date'] ?? '');
    return trim((string) ($ev['s']['title'] ?? '') ?: 'Catalan Masterclass') . ($d !== '' ? ' · ' . date('D j M Y', (int) strtotime($d)) : ' · date not set');
}

/** Switch the details mc_setting() reads to this Masterclass. */
function mc_use_event(int $id): void
{
    if ($id <= 0 || (int) ($GLOBALS['mc_ev']['id'] ?? 0) === $id) {
        return;
    }
    $r = Db::one('SELECT * FROM mc_events WHERE id = ?', [$id]);
    if ($r) {
        $r['s'] = json_decode((string) $r['settings'], true) ?: [];
        $GLOBALS['mc_ev'] = $r;
    }
}

/** The Masterclass shown when none is chosen: the open one with the latest date, else the newest. */
function mc_default_event_id(): int
{
    $evs = mc_events();
    uasort($evs, fn($a, $b) => [$a['status'] === 'open' ? 0 : 1, (string) ($b['s']['event_date'] ?? ''), (int) $b['id']]
        <=> [$b['status'] === 'open' ? 0 : 1, (string) ($a['s']['event_date'] ?? ''), (int) $a['id']]);
    return (int) (array_key_first($evs) ?? 0);
}

function mc_event(): array
{
    if (empty($GLOBALS['mc_ev'])) {
        mc_use_event(mc_default_event_id());
    }
    return $GLOBALS['mc_ev'] ?? ['id' => 0, 's' => [], 'status' => 'open'];
}

function mc_event_id(): int
{
    return (int) mc_event()['id'];
}

/** Pick the Masterclass for this page: ?ev= (or a form's ev), else the one used last in this session, else the default. */
function mc_pick_event(): void
{
    $evs = mc_events();
    $id = (int) input('ev', 0);
    if (!isset($evs[$id])) {
        $id = (int) ($_SESSION['mc_ev'] ?? 0);
    }
    if (!isset($evs[$id])) {
        $id = mc_default_event_id();
    }
    mc_use_event($id);
    $_SESSION['mc_ev'] = $id;
}

/** Remember a Masterclass for the next page (e.g. after opening one of its players). */
function mc_remember_event(int $id): void
{
    mc_use_event($id);
    $_SESSION['mc_ev'] = $id;
}

/** /masterclass?ev=…&tab=… */
function mc_url(string $tab = 'overview', array $extra = []): string
{
    return url('/masterclass', ['ev' => mc_event_id() ?: null, 'tab' => $tab !== 'overview' ? $tab : null] + $extra);
}

/** The original wording, from storage/mc_templates.json. Keyed by tkey. */
function mc_template_defaults(): array
{
    $file = APP_ROOT . '/storage/mc_templates.json';
    $list = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $out = [];
    foreach ($list as $t) {
        if (!isset($t['html'])) {
            $t['html'] = (string) base64_decode((string) ($t['html_b64'] ?? ''), true);
        }
        unset($t['html_b64']);
        $out[(string) $t['tkey']] = $t;
    }
    return $out;
}

/** Can the signed-in user open the Masterclass? (Used by the menu on every page, so no table set-up here.) */
function mc_can(): bool
{
    static $can = null;
    if ($can === null) {
        $id = Auth::id();
        try {
            $can = $id !== null && (bool) Db::value('SELECT 1 FROM mc_access WHERE user_id = ?', [$id]);
        } catch (Throwable) {
            $can = false;
        }
    }
    return $can;
}

function mc_require(): void
{
    Auth::require();
    mc_ready();
    if (!mc_can()) {
        http_response_code(403);
        render('staff/masterclass_denied', ['title' => 'Masterclass']);
        exit;
    }
}

/** A detail of the current Masterclass (MC_EVENT_KEYS) or a shared setting, with the default when blank. */
function mc_setting(string $k): string
{
    static $cache = null;
    if ($cache === null || $k === '__reset') {
        $cache = [];
        foreach (Db::all('SELECT k, v FROM mc_settings') as $r) {
            $cache[$r['k']] = (string) $r['v'];
        }
        if ($k === '__reset') {
            return '';
        }
    }
    $v = in_array($k, MC_EVENT_KEYS, true) ? (string) (mc_event()['s'][$k] ?? '') : ($cache[$k] ?? '');
    return $v !== '' ? $v : (string) (MC_DEFAULTS[$k] ?? '');
}

function mc_put(string $k, string $v): void
{
    if (in_array($k, MC_EVENT_KEYS, true)) {
        $ev = mc_event();
        if (!(int) $ev['id']) {
            return;
        }
        $ev['s'][$k] = $v;
        Db::run('UPDATE mc_events SET settings = ? WHERE id = ?', [json_encode($ev['s'], JSON_UNESCAPED_UNICODE), (int) $ev['id']]);
        $GLOBALS['mc_ev']['s'][$k] = $v;
        return;
    }
    Db::run('INSERT INTO mc_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
    mc_setting('__reset');
}

function mc_money_in(string $key, float $default = 0.0): float
{
    $v = str_replace(['£', ',', ' '], '', (string) input($key, ''));
    return is_numeric($v) ? max(0, min(100000, round((float) $v, 2))) : $default;
}

function mc_str(string $key, int $max = 255): string
{
    return mb_substr(trim(str_replace(["\r", "\0"], '', (string) input($key, ''))), 0, $max);
}

/** £50 or £50.50 */
function mc_price_text(float $v): string
{
    return '£' . (abs($v - round($v)) < 0.005 ? number_format($v, 0) : number_format($v, 2));
}

function mc_invoice_no(array $e): string
{
    return 'MC-' . str_pad((string) $e['id'], 4, '0', STR_PAD_LEFT);
}

function mc_paid(array $e): bool
{
    return $e['paid_at'] !== null && (float) $e['paid_amount'] + 0.005 >= (float) $e['price'];
}

function mc_out(array $e): bool
{
    return in_array($e['status'], ['declined', 'cancelled'], true);
}

/** Place held: promised to pay later, not paid yet. */
function mc_held(array $e): bool
{
    return $e['status'] === 'held' && !mc_paid($e);
}

/** Hot lead: checking dates, not paid yet. */
function mc_hot(array $e): bool
{
    return $e['status'] === 'hot' && !mc_paid($e);
}

/** What they promised ("Cash on Mon 14 Dec") or when to follow up a hot lead ("follow up Fri 11 Dec"). */
function mc_promise_text(array $e): string
{
    $on = !empty($e['promise_on']) ? fdate((string) $e['promise_on'], 'D j M') : '';
    if ($e['status'] === 'held') {
        $how = !empty($e['promise_how']) ? (MC_METHODS[$e['promise_how']] ?? (string) $e['promise_how']) : '';
        return trim($how . ($on !== '' ? ($how !== '' ? ' on ' : 'on ') . $on : ''));
    }
    return $e['status'] === 'hot' && $on !== '' ? 'follow up ' . $on : '';
}

/** A held place whose payment date has gone by, or a hot lead due a call back today or earlier. */
function mc_promise_due(array $e): bool
{
    if (empty($e['promise_on']) || mc_paid($e)) {
        return false;
    }
    return ($e['status'] === 'held' && $e['promise_on'] < date('Y-m-d')) || ($e['status'] === 'hot' && $e['promise_on'] <= date('Y-m-d'));
}

/** Row colour on the lists. */
function mc_row_class(array $e): string
{
    if (mc_paid($e) && !mc_out($e)) {
        return 'mc-row-paid';
    }
    return match ($e['status']) {
        'hot' => 'mc-row-hot',
        'held' => 'mc-row-held' . (mc_promise_due($e) ? ' mc-row-late' : ''),
        'declined' => 'mc-row-no',
        'cancelled' => 'mc-out',
        default => '',
    };
}

/** Optional date field (Y-m-d) or null. */
function mc_date_in(string $key): ?string
{
    $d = (string) input($key, '');
    $dt = $d !== '' ? DateTime::createFromFormat('Y-m-d', $d) : false;
    return $dt && $dt->format('Y-m-d') === $d ? $d : null;
}

function mc_first(?string $name, string $fallback = 'there'): string
{
    $n = trim((string) $name);
    if ($n === '' || str_contains($n, '@')) {
        return $fallback;
    }
    if (str_contains($n, ',')) { // "Smith, Jane"
        $n = trim(substr($n, strpos($n, ',') + 1)) ?: $n;
    }
    $f = (string) strtok($n, ' ');
    return mb_convert_case(mb_strtolower($f), MB_CASE_TITLE);
}

function mc_age_on(?string $dob, string $on): ?int
{
    if (!$dob || str_starts_with($dob, '0000')) {
        return null;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime($on))->y;
    } catch (Throwable) {
        return null;
    }
}

/** A player (and switch to their Masterclass). */
function mc_entry_or_404(int $id): array
{
    $e = Db::one('SELECT * FROM mc_entries WHERE id = ?', [$id]) ?? not_found();
    mc_remember_event((int) $e['event_id']);
    return $e;
}

/** An email (and switch to its Masterclass). */
function mc_template_or_404(int $id): array
{
    $t = Db::one('SELECT * FROM mc_templates WHERE id = ?', [$id]) ?? not_found();
    mc_remember_event((int) $t['event_id']);
    return $t;
}

/** The emails of a Masterclass (default: the current one), in timeline order. */
function mc_templates(bool $activeOnly = false, ?int $eventId = null): array
{
    return Db::all('SELECT * FROM mc_templates WHERE event_id = ?' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY sort, id', [$eventId ?? mc_event_id()]);
}

/** entry_id => [template_id => last good send row] */
function mc_sent_map(?array $entryIds = null): array
{
    $sql = 'SELECT * FROM mc_sends WHERE ok = 1';
    $params = [];
    if ($entryIds !== null) {
        if (!$entryIds) {
            return [];
        }
        $sql .= ' AND entry_id IN (' . implode(',', array_fill(0, count($entryIds), '?')) . ')';
        $params = array_values(array_map('intval', $entryIds));
    }
    $map = [];
    foreach (Db::all($sql . ' ORDER BY sent_at, id', $params) as $s) {
        $map[(int) $s['entry_id']][(int) $s['template_id']] = $s;
    }
    return $map;
}

/** Does this template's audience fit the player right now? */
function mc_fits(array $t, array $e): bool
{
    if (mc_out($e)) {
        return false;
    }
    $paid = mc_paid($e);
    return match ($t['audience']) {
        // A held place has promised to pay, so the "not paid yet" chasers skip them (they can still be sent one by hand)
        'unpaid' => !$paid && !in_array($e['status'], ['reserve', 'held'], true),
        'reserve' => !$paid && $e['status'] === 'reserve',
        'paid' => $paid,
        default => true,
    };
}

/**
 * Where the player is on the email timeline: the next email (the first one that fits them, hasn't been sent and comes
 * after the last one they had), whether it's due (planned for today or earlier, or no planned date), and the last one sent.
 */
function mc_timeline(array $e, array $templates, array $sent): array
{
    $last = null;
    $lastSort = PHP_INT_MIN;
    foreach ($templates as $t) {
        if (isset($sent[(int) $t['id']])) {
            $s = $sent[(int) $t['id']];
            if ($last === null || $s['sent_at'] >= $last['sent_at']) {
                $last = $s + ['name' => $t['name']];
            }
            $lastSort = max($lastSort, (int) $t['sort']);
        }
    }
    $next = null;
    if (!mc_out($e)) {
        foreach ($templates as $t) {
            if ((int) $t['active'] === 1 && !isset($sent[(int) $t['id']]) && (int) $t['sort'] > $lastSort && mc_fits($t, $e)) {
                $next = $t;
                break;
            }
        }
    }
    $due = $next !== null && (!$next['planned_on'] || $next['planned_on'] <= date('Y-m-d'));
    return ['next' => $next, 'due' => $due, 'last' => $last];
}

/** A short "where they are" label and chip class. */
function mc_stage(array $e, array $tl, array $sent, array $byKey): array
{
    if (mc_out($e)) {
        return [MC_STATUSES[$e['status']], $e['status'] === 'declined' ? 'mc-c-no' : 'owes'];
    }
    $has = fn(string $k) => isset($byKey[$k]) && isset($sent[(int) $byKey[$k]['id']]);
    $promise = mc_promise_text($e);
    if (mc_paid($e)) {
        if ($has('thanks')) {
            return ['All done', 'paid'];
        }
        if ($has('joining')) {
            return ['Joining sent', 'paid'];
        }
        if ($has('booked')) {
            return ['Booked & confirmed', 'paid'];
        }
        return ['Paid: send confirmation', 'first'];
    }
    if ($e['status'] === 'held') {
        $late = mc_promise_due($e);
        return [($late ? 'Held · payment overdue' : 'Place held') . ($promise !== '' ? ' · ' . $promise : ''), $late ? 'mc-c-late' : 'mc-c-held'];
    }
    if ($e['status'] === 'hot') {
        return ['Hot lead' . ($promise !== '' ? ' · ' . $promise : ''), mc_promise_due($e) ? 'mc-c-late' : 'mc-c-hot'];
    }
    if ($e['status'] === 'reserve') {
        return [$has('reserve') ? 'Reserve: offer sent' : 'Reserve list', 'late'];
    }
    if ($tl['last']) {
        return ['Waiting to pay · ' . $tl['last']['name'] . ' sent', 'member'];
    }
    return ['Not invited yet', 'early'];
}

/* ---------------------------------------------------------------- personal links and email wording */

function mc_pay_link(array $e): string
{
    mc_use_event((int) ($e['event_id'] ?? 0));
    $base = trim(mc_setting('stripe_link'));
    if ($base === '') {
        return '';
    }
    $q = 'client_reference_id=mc-' . (int) $e['id'] . '-' . $e['ref'];
    if (!empty($e['email'])) {
        $q .= '&prefilled_email=' . rawurlencode((string) $e['email']);
    }
    return $base . (str_contains($base, '?') ? '&' : '?') . $q;
}

function mc_vars(array $e): array
{
    mc_use_event((int) ($e['event_id'] ?? 0));
    $child = trim((string) $e['child_name']);
    $date = mc_setting('event_date');
    return [
        'parent' => mc_first($e['parent_name'] ?? '', 'there'),
        'child' => (string) strtok($child !== '' ? $child : 'your child', ' '),
        'child_full' => $child,
        'coach' => trim((string) ($e['picked_by'] ?? '')) ?: 'Your coach',
        'coaches' => mc_setting('coaches') ?: 'the Catalan coaches',
        'date' => $date ? date('l j F', (int) strtotime($date)) : '',
        'time' => mc_setting('times'),
        'price' => mc_price_text((float) $e['price']),
        'deadline' => mc_setting('deadline'),
        'link' => mc_pay_link($e),
        'voucher' => trim(mc_setting('voucher_link')),
        'badge' => trim(mc_setting('badge_url')),
        'invoice_no' => isset($e['id']) && $e['id'] ? mc_invoice_no($e) : 'MC-0000',
    ];
}

/** Fill {placeholders}. <!--if:name-->…<!--/if:name--> blocks are dropped when {name} is empty. */
function mc_fill(string $s, array $vars, bool $html): string
{
    $s = (string) preg_replace_callback('/<!--if:(\w+)-->(.*?)<!--\/if:\1-->/s',
        fn($m) => trim((string) ($vars[$m[1]] ?? '')) !== '' ? $m[2] : '', $s);
    $map = [];
    foreach ($vars as $k => $v) {
        $map['{' . $k . '}'] = $html ? htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') : (string) $v;
    }
    return strtr($s, $map);
}

/** [subject, html] ready to send */
function mc_render(array $t, array $e): array
{
    $vars = mc_vars($e);
    return [trim(str_replace(["\r", "\n"], ' ', mc_fill((string) $t['subject'], $vars, false))), mc_fill((string) $t['html'], $vars, true)];
}

/** Anything that would make this email go out wrong (blank = fine). */
function mc_send_problem(array $t, array $e): string
{
    if (!filter_var((string) $e['email'], FILTER_VALIDATE_EMAIL)) {
        return 'No email address';
    }
    if (mc_out($e)) {
        return MC_STATUSES[$e['status']];
    }
    if (isset($e['event_id'], $t['event_id']) && (int) $e['event_id'] !== (int) $t['event_id']) {
        return 'On a different Masterclass';
    }
    mc_use_event((int) $t['event_id']);
    $uses = (string) $t['html'] . ' ' . (string) $t['subject'];
    if (str_contains($uses, '{link}') && trim(mc_setting('stripe_link')) === '') {
        return 'Add the Stripe link in Settings first';
    }
    return '';
}

/** A made-up player for previews when there's no one yet. */
function mc_sample_entry(): array
{
    return ['id' => 0, 'event_id' => mc_event_id(), 'ref' => 'SAMPLE00', 'family_id' => null, 'child_id' => null, 'child_name' => 'Sam Example', 'parent_name' => 'Jane Example',
        'email' => 'jane@example.com', 'phone' => '', 'class_name' => 'Friday 5:45pm', 'picked_by' => 'Coach Maki', 'grp' => null, 'status' => 'invited',
        'price' => mc_setting('price'), 'paid_amount' => 0, 'paid_at' => null, 'pay_method' => null, 'stripe_session' => null, 'attended' => 0, 'notes' => ''];
}

/* ---------------------------------------------------------------- sending */

function mc_box(): ?array
{
    if (!function_exists('mx_tables')) {
        return null;
    }
    mx_tables();
    return Db::one('SELECT * FROM mail_boxes WHERE local = ? AND active = 1', [mc_setting('from_box')]);
}

/** Build and hand one HTML email to the mail server, like mx_send() but with our own HTML. Returns [ok, error, raw]. */
function mc_mail(array $box, string $toEmail, string $toName, string $subject, string $html): array
{
    $addr = mx_box_address($box);
    $fromName = trim((string) ($box['from_name'] ?? '')) ?: 'Catalan Soccer';
    $msgid = bin2hex(random_bytes(10)) . '.' . time() . '@' . MX_DOMAIN;
    // Plain-text copy: keep the web addresses of buttons and links so they still work there
    $text = mx_html_text((string) preg_replace('/<a\s[^>]*href="(https?:[^"]+)"[^>]*>(.*?)<\/a>/is', '$2 ($1)', $html));
    $alt = 'alt_' . bin2hex(random_bytes(8));
    $body = "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
        . "--$alt--\r\n";
    $toLine = mx_addr_encode($toEmail, $toName);
    $headers = ['From: ' . mx_addr_encode($addr, $fromName), 'Date: ' . date('r'), 'Message-ID: <' . $msgid . '>',
        'MIME-Version: 1.0', "Content-Type: multipart/alternative; boundary=\"$alt\"", 'X-Mailer: Catalan Ops'];
    $encSubject = mx_hdr_encode($subject);
    $ok = ops_mail($toLine, $encSubject, $body, implode("\r\n", $headers), '-f' . $addr);
    if (!$ok) {
        error_log("ops masterclass: send from $addr to $toEmail failed");
        return [false, 'The server would not send the email.', null];
    }
    return [true, null, 'To: ' . $toLine . "\r\nSubject: " . $encSubject . "\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body];
}

/** Send one template to one player. Returns '' when sent, or what went wrong. */
function mc_send_one(array $t, array $e, ?array $box = null): string
{
    $problem = mc_send_problem($t, $e);
    if ($problem !== '') {
        return $problem;
    }
    $box = $box ?? mc_box();
    if (!$box) {
        return 'The ' . mc_setting('from_box') . '@ mailbox is not set up in Ops Mail';
    }
    [$subject, $html] = mc_render($t, $e);
    $toName = trim((string) ($e['parent_name'] ?? ''));
    if (str_contains($toName, ',')) {
        $toName = trim(substr($toName, strpos($toName, ',') + 1) . ' ' . substr($toName, 0, strpos($toName, ',')));
    }
    [$ok, $err, $raw] = mc_mail($box, (string) $e['email'], $toName, $subject, $html);
    $sentId = null;
    if ($ok) {
        try {
            $sentId = mx_store_sent($box, (string) $raw);
            if ($sentId && $e['family_id']) {
                Db::run('UPDATE mail_msgs SET family_id = ? WHERE id = ? AND family_id IS NULL', [(int) $e['family_id'], $sentId]);
            }
        } catch (Throwable $ex) {
            error_log('ops masterclass: sent copy not stored: ' . $ex->getMessage());
        }
    }
    Db::insert('mc_sends', ['entry_id' => (int) $e['id'], 'template_id' => (int) $t['id'], 'tkey' => $t['tkey'], 'subject' => mb_substr($subject, 0, 255),
        'to_email' => (string) $e['email'], 'ok' => $ok ? 1 : 0, 'error' => $ok ? null : mb_substr((string) $err, 0, 255),
        'mail_msg_id' => $sentId, 'sent_by' => Auth::id()]);
    if (!$ok) {
        return (string) $err;
    }
    if ($e['family_id']) {
        $note = 'Email sent from ' . mx_box_address($box) . ' to ' . ($toName !== '' ? $toName . ' <' . $e['email'] . '>' : $e['email'])
            . ': "' . $subject . '"' . "\nCatalan Masterclass: " . $t['name'] . ' (' . $e['child_name'] . ')'
            . ($sentId ? "\nOpen in Ops: https://ops.catalansoccer.com/mail/m/" . $sentId : '');
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $e['family_id'], 'user_id' => Auth::id(), 'author_name' => 'Email', 'body' => $note]);
    }
    // The invitation moves a picked player on to invited; the reserve offer turns a reserve into an invitation.
    if (($t['tkey'] === 'invite' && $e['status'] === 'picked') || ($t['tkey'] === 'reserve' && $e['status'] === 'reserve')) {
        Db::run("UPDATE mc_entries SET status = 'invited', updated_at = NOW() WHERE id = ?", [(int) $e['id']]);
    }
    return '';
}

/* ---------------------------------------------------------------- payments */

/** Tick a player off as paid. */
function mc_mark_paid(array $e, float $amount, string $method, ?string $session = null, ?string $when = null, string $by = ''): void
{
    $when = $when ?: date('Y-m-d H:i:s');
    $full = $amount + 0.005 >= (float) $e['price'];
    Db::run("UPDATE mc_entries SET paid_amount = ?, paid_at = ?, pay_method = ?, stripe_session = COALESCE(?, stripe_session),
        status = IF(? = 1 AND status IN ('picked', 'invited', 'reserve', 'hot', 'held'), 'booked', status), updated_at = NOW() WHERE id = ?",
        [round($amount, 2), $when, $method, $session, $full ? 1 : 0, (int) $e['id']]);
    if ($e['family_id']) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $e['family_id'], 'user_id' => Auth::id(),
            'author_name' => $by !== '' ? $by : 'Masterclass',
            'body' => 'Catalan Masterclass: ' . money($amount) . ' paid for ' . $e['child_name'] . ' (' . (MC_METHODS[$method] ?? $method) . ', '
                . mc_invoice_no($e) . ').' . ($full ? ' Place booked. Send the booking confirmation from Masterclass in Ops.' : ' Part paid.')]);
    }
    audit('masterclass.paid', 'mc_entry', (int) $e['id'], ['amount' => round($amount, 2), 'method' => $method]);
}

/**
 * Called by api_stripe for every completed checkout that isn't an online class booking. Returns true when the
 * payment is a Masterclass one (matched or waiting to be matched), false when it's nothing to do with us.
 */
function mc_stripe_paid(array $s): bool
{
    mc_ready();
    $ref = (string) ($s['client_reference_id'] ?? '');
    $plink = (string) ($s['payment_link'] ?? '');
    $mine = (bool) preg_match('/^mc-(\d+)-[A-Za-z0-9]{8}$/', $ref, $rm);
    $eventId = null;
    if ($mine) {
        // A personal link: the player tells us which Masterclass (a removed player leaves it for a person to sort)
        $owner = Db::one('SELECT event_id FROM mc_entries WHERE id = ?', [(int) $rm[1]]);
        $eventId = $owner ? (int) $owner['event_id'] : null;
        if ($eventId && $plink !== '') {
            mc_use_event($eventId);
            if (mc_setting('stripe_link_id') === '') {
                mc_put('stripe_link_id', $plink); // learn the link from the first personal-link payment
            }
        }
    } else {
        // The plain link: whichever Masterclass has this payment link (the newest, if more than one does)
        if ($plink === '') {
            return false;
        }
        foreach (array_reverse(mc_events(), true) as $id => $ev) {
            if ((string) ($ev['s']['stripe_link_id'] ?? '') === $plink) {
                $eventId = $id;
                break;
            }
        }
        if (!$eventId) {
            return false;
        }
    }
    $sid = (string) ($s['id'] ?? '');
    if ($sid === '' || ($s['payment_status'] ?? 'paid') !== 'paid') {
        return true;
    }
    if (Db::value('SELECT id FROM mc_payments WHERE stripe_session = ?', [$sid])) {
        return true; // Stripe sends events more than once
    }
    $amount = round((int) ($s['amount_total'] ?? 0) / 100, 2);
    $cd = (array) ($s['customer_details'] ?? []);
    $email = strtolower(trim((string) ($cd['email'] ?? ($s['customer_email'] ?? ''))));
    $fields = [];
    foreach ((array) ($s['custom_fields'] ?? []) as $f) {
        $label = (string) ($f['label']['custom'] ?? ($f['key'] ?? 'field'));
        $val = trim((string) ($f['text']['value'] ?? ($f['dropdown']['value'] ?? ($f['numeric']['value'] ?? ''))));
        if ($val !== '') {
            $fields[$label] = $val;
        }
    }
    $matches = mc_match_payment($ref, $email, $fields, $amount, $eventId);
    Db::insert('mc_payments', ['event_id' => $eventId, 'stripe_session' => $sid, 'amount' => $amount, 'email' => $email ?: null, 'name' => mb_substr((string) ($cd['name'] ?? ''), 0, 190) ?: null,
        'phone' => mb_substr((string) ($cd['phone'] ?? ''), 0, 40) ?: null, 'fields' => $fields ? json_encode($fields, JSON_UNESCAPED_UNICODE) : null,
        'client_ref' => $ref ?: null, 'entry_ids' => $matches ? implode(',', array_keys($matches)) : null, 'status' => $matches ? 'matched' : 'unmatched']);
    foreach ($matches as $m) {
        mc_mark_paid($m['entry'], $m['amount'], 'stripe', $sid, null, 'Stripe');
    }
    return true;
}

/**
 * Which players a Stripe payment is for: [entry_id => ['entry' => row, 'amount' => £]], or [] when it isn't clear.
 * 1. Personal link: the player in client_reference_id (plus unpaid brothers/sisters if the amount covers them too).
 * 2. Plain link: unpaid players with the payer's email (or the family's), narrowed by a child's name typed into the form.
 * 3. Plain link, unknown email: a typed child's name that matches exactly one unpaid player.
 */
function mc_match_payment(string $ref, string $email, array $fields, float $amount, ?int $eventId = null): array
{
    $unpaid = array_values(array_filter(Db::all("SELECT e.*, f.email AS f_email, f.email2 AS f_email2 FROM mc_entries e
        LEFT JOIN families f ON f.id = e.family_id WHERE e.status NOT IN ('declined', 'cancelled') AND e.event_id = ? ORDER BY e.id", [(int) $eventId]),
        fn($e) => !mc_paid($e)));
    $typed = strtolower(implode(' ', $fields));
    $named = fn(array $e) => $typed !== '' && str_contains($typed, strtolower((string) strtok(trim((string) $e['child_name']), ' ')));
    $cands = [];
    if (preg_match('/^mc-(\d+)-([A-Za-z0-9]{8})$/', $ref, $m)) {
        $first = Db::one('SELECT * FROM mc_entries WHERE id = ? AND ref = ?', [(int) $m[1], $m[2]]);
        if (!$first) {
            return [];
        }
        // Already paid for (a second payment through the same link): only brothers/sisters can take it, else a person decides
        $cands = mc_paid($first) || mc_out($first) ? [] : [$first];
        foreach ($unpaid as $u) {
            if ((int) $u['id'] !== (int) $first['id'] && $first['family_id'] && (int) $u['family_id'] === (int) $first['family_id']) {
                $cands[] = $u;
            }
        }
        if (!$cands) {
            return [];
        }
    } else {
        if ($email !== '') {
            $cands = array_values(array_filter($unpaid, fn($e) => in_array($email, array_map(fn($x) => strtolower(trim((string) $x)), [$e['email'], $e['f_email'], $e['f_email2']]), true)));
            $byName = array_values(array_filter($cands, $named));
            if ($byName) {
                $cands = $byName;
            }
        }
        if (!$cands && $typed !== '') {
            $cands = array_values(array_filter($unpaid, $named));
            if (count($cands) !== 1) {
                return [];
            }
        }
        if (!$cands) {
            return [];
        }
    }
    // Share the money out: the first player always gets it; others only while it covers their full price.
    $out = [];
    $left = $amount;
    foreach ($cands as $i => $e) {
        $price = (float) $e['price'];
        if ($i > 0 && $left + 0.005 < $price) {
            break;
        }
        $take = $i === 0 ? min($left, max($price, 0)) : $price;
        $out[(int) $e['id']] = ['entry' => $e, 'amount' => $take];
        $left = round($left - $take, 2);
    }
    if ($left > 0.004 && $out) { // paid more than expected: put the rest on the last one
        $k = array_key_last($out);
        $out[$k]['amount'] = round($out[$k]['amount'] + $left, 2);
    }
    if (!$ref && count($out) < count($cands) && count($cands) > 1 && !array_filter($cands, $named)) {
        return []; // several children, not enough money for all, nothing typed: let a person decide
    }
    return $out;
}

/* ---------------------------------------------------------------- pages */

function mc_all_entries(?int $eventId = null): array
{
    return Db::all("SELECT e.*, c.date_of_birth, c.medical_info, f.name AS family_name FROM mc_entries e
        LEFT JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = e.family_id WHERE e.event_id = ?
        ORDER BY FIELD(e.status, '" . implode("', '", MC_ORDER) . "'), e.child_name", [$eventId ?? mc_event_id()]);
}

/** Money for Maki and Olly's bonus pot. */
function mc_money_summary(array $entries): array
{
    $paid = 0.0;
    $stripeFees = 0.0;
    $outstanding = 0.0;
    $booked = 0;
    $held = 0;
    $sessions = [];
    foreach ($entries as $e) {
        if (mc_out($e)) {
            continue;
        }
        if (mc_held($e)) {
            $held++;
        }
        if ((float) $e['paid_amount'] > 0 && $e['paid_at']) {
            $paid += (float) $e['paid_amount'];
            if ($e['pay_method'] === 'stripe') {
                $key = $e['stripe_session'] ?: 'e' . $e['id'];
                if (!isset($sessions[$key])) {
                    $sessions[$key] = 0.0;
                }
                $sessions[$key] += (float) $e['paid_amount'];
            }
        }
        if (mc_paid($e)) {
            $booked++;
        } elseif ($e['status'] !== 'reserve') {
            $outstanding += max(0, (float) $e['price'] - (float) $e['paid_amount']);
        }
    }
    foreach ($sessions as $amt) {
        $stripeFees += round($amt * 0.015 + 0.20, 2);
    }
    $costs = (float) mc_setting('cost_venue') + (float) mc_setting('cost_assistant') + (float) mc_setting('cost_per_child') * $booked + $stripeFees;
    return ['paid' => round($paid, 2), 'outstanding' => round($outstanding, 2), 'booked' => $booked, 'held' => $held,
        'left' => max(0, (int) mc_setting('places') - $booked - $held), 'places' => (int) mc_setting('places'),
        'fees' => round($stripeFees, 2), 'costs' => round($costs, 2), 'pot' => round($paid - $costs, 2)];
}

/** GET /masterclass?tab=overview|players|add|emails|settings */
function mc_index(): void
{
    mc_require();
    mc_pick_event();
    $tab = (string) input('tab', 'overview');
    $tab = in_array($tab, ['overview', 'players', 'add', 'emails', 'settings'], true) ? $tab : 'overview';
    $templates = mc_templates();
    $byKey = array_column($templates, null, 'tkey');
    $entries = mc_all_entries();
    $sent = mc_sent_map();
    $rows = [];
    foreach ($entries as $e) {
        $s = $sent[(int) $e['id']] ?? [];
        $tl = mc_timeline($e, $templates, $s);
        $rows[] = ['e' => $e, 'tl' => $tl, 'stage' => mc_stage($e, $tl, $s, $byKey), 'sent' => $s];
    }
    // How many are ready for each email right now
    $ready = [];
    foreach ($rows as $r) {
        if ($r['tl']['next']) {
            $ready[(int) $r['tl']['next']['id']][] = (int) $r['e']['id'];
        }
    }
    $filter = (string) input('f', 'all');
    $data = ['title' => 'Masterclass', 'tab' => $tab, 'templates' => $templates, 'rows' => $rows, 'ready' => $ready, 'filter' => $filter,
        'money' => mc_money_summary($entries), 'events' => mc_events(), 'ev' => mc_event(),
        'unmatched' => Db::all("SELECT * FROM mc_payments WHERE status = 'unmatched' AND (event_id = ? OR event_id IS NULL) ORDER BY created_at DESC", [mc_event_id()])];
    if ($tab === 'add') {
        $data += mc_add_data();
    }
    if ($tab === 'settings') {
        $data['users'] = Db::all("SELECT u.id, u.name, u.role, (a.user_id IS NOT NULL) AS on_mc FROM users u LEFT JOIN mc_access a ON a.user_id = u.id
            WHERE u.active = 1 ORDER BY u.name");
        $data['box'] = mc_box();
    }
    render('staff/masterclass', $data);
}

/** Classes to pick from (with the lead coach from the rota) and the children in the chosen class or search. */
function mc_add_data(): array
{
    // Weekly classes with the children's ages on the day (average, youngest, oldest)
    $on = mc_setting('event_date') ?: date('Y-m-d');
    $all = Db::all("SELECT p.id, p.name, p.day_of_week, p.age_band, (p.day_of_week IS NOT NULL AND p.day_of_week <> '') AS has_day,
            (SELECT s.name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id WHERE r.programme_id = p.id AND r.role = 'lead'
              AND r.shift_date >= CURDATE() - INTERVAL 70 DAY GROUP BY s.id, s.name ORDER BY COUNT(*) DESC LIMIT 1) AS lead_coach,
            (SELECT COUNT(*) FROM enrolments en WHERE en.programme_id = p.id AND en.status = 'active') AS kids,
            ag.avg_age, ag.min_age, ag.max_age
        FROM programmes p
        LEFT JOIN (SELECT en2.programme_id, AVG(TIMESTAMPDIFF(YEAR, ch.date_of_birth, ?)) AS avg_age,
                MIN(TIMESTAMPDIFF(YEAR, ch.date_of_birth, ?)) AS min_age, MAX(TIMESTAMPDIFF(YEAR, ch.date_of_birth, ?)) AS max_age
            FROM enrolments en2 JOIN children ch ON ch.id = en2.child_id
            WHERE en2.status = 'active' AND ch.date_of_birth IS NOT NULL GROUP BY en2.programme_id) ag ON ag.programme_id = p.id
        WHERE p.type = 'class' AND p.archived = 0 AND p.status IN ('live', 'pending')
        ORDER BY FIELD(p.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), p.name", [$on, $on, $on]);
    // The class list only shows weekly classes whose children are, on average, 7 to 11 on the day (Matt, 8 Dec; ages in Settings)
    $lo = (int) mc_setting('pick_age_min');
    $hi = (int) mc_setting('pick_age_max');
    $classes = array_values(array_filter($all, fn($c) => (int) $c['has_day'] === 1 && $c['avg_age'] !== null
        && (float) $c['avg_age'] >= $lo && (float) $c['avg_age'] <= $hi));
    $classId = (int) input('class', 0);
    $q = trim((string) input('q', ''));
    $kids = [];
    $sel = "SELECT c.id, c.first_name, c.last_name, c.date_of_birth, c.family_id, f.name AS family_name, f.email, f.phone,
        COALESCE((SELECT GROUP_CONCAT(p2.name ORDER BY p2.name SEPARATOR ' · ') FROM enrolments e2 JOIN programmes p2 ON p2.id = e2.programme_id
          WHERE e2.child_id = c.id AND e2.status = 'active' AND p2.type = 'class' AND p2.archived = 0 AND p2.day_of_week <> ''),
          (SELECT GROUP_CONCAT(p3.name ORDER BY p3.name SEPARATOR ' · ') FROM enrolments e3 JOIN programmes p3 ON p3.id = e3.programme_id
          WHERE e3.child_id = c.id AND e3.status = 'active' AND p3.type = 'class' AND p3.archived = 0)) AS classes,
        m.id AS mc_id, m.status AS mc_status
        FROM children c LEFT JOIN families f ON f.id = c.family_id LEFT JOIN mc_entries m ON m.child_id = c.id AND m.event_id = ?";
    if ($classId) {
        $kids = Db::all($sel . " JOIN enrolments en ON en.child_id = c.id AND en.programme_id = ? AND en.status = 'active' ORDER BY c.first_name, c.last_name", [mc_event_id(), $classId]);
    } elseif (mb_strlen($q) >= 2) {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $kids = Db::all($sel . " WHERE CONCAT_WS(' ', c.first_name, c.last_name) LIKE ? OR f.name LIKE ? OR f.email LIKE ? ORDER BY c.first_name, c.last_name LIMIT 40", [mc_event_id(), $like, $like, $like]);
    }
    $on = mc_setting('event_date');
    $latest = mc_latest_classes(array_column($kids, 'id'));
    foreach ($kids as &$k) {
        $k['age'] = mc_age_on($k['date_of_birth'], $on);
        $k['classes'] = ($latest[(int) $k['id']] ?? '') !== '' ? $latest[(int) $k['id']] : $k['classes'];
    }
    unset($k);
    $chosen = null;
    foreach ($all as $c) {
        if ((int) $c['id'] === $classId) {
            $chosen = $c;
        }
    }
    return ['classes' => $classes, 'classId' => $classId, 'chosenClass' => $chosen, 'q' => $q, 'kids' => $kids, 'pickLo' => $lo, 'pickHi' => $hi];
}

function mc_new_ref(): string
{
    do {
        $r = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 8);
    } while (strlen($r) < 8 || Db::value('SELECT id FROM mc_entries WHERE ref = ?', [$r]));
    return $r;
}

/** POST /masterclass/add — add ticked children. */
function mc_add(): void
{
    mc_require();
    mc_pick_event();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('child_ids', [])))));
    $pickedBy = mc_str('picked_by', 80);
    $price = mc_money_in('price', (float) mc_setting('price'));
    $status = (string) input('status', 'picked');
    $status = in_array($status, ['picked', 'reserve', 'hot', 'held'], true) ? $status : 'picked';
    // Held: when they said they'd pay and how. Hot lead: when to follow up.
    $promiseOn = in_array($status, ['hot', 'held'], true) ? mc_date_in('promise_on') : null;
    $promiseHow = $status === 'held' && isset(MC_METHODS[(string) input('promise_how', '')]) ? (string) input('promise_how') : null;
    $statusText = ['picked' => 'picked', 'reserve' => 'reserve list', 'hot' => 'hot lead', 'held' => 'place held'][$status];
    $classId = (int) input('class', 0);
    $className = $classId ? (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$classId]) : '';
    $added = 0;
    $skipped = 0;
    foreach ($ids as $cid) {
        $c = Db::one('SELECT c.*, f.name AS family_name, f.email, f.phone FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$cid]);
        if (!$c || Db::value('SELECT id FROM mc_entries WHERE child_id = ? AND event_id = ?', [$cid, mc_event_id()])) {
            $skipped++;
            continue;
        }
        // Their latest weekly class (programmes with a day, not the membership lists); the picked class if there's none
        $cls = mc_latest_class((int) $cid);
        $cls = $cls !== '' ? $cls : $className;
        $id = Db::insert('mc_entries', [
            'event_id' => mc_event_id(), 'ref' => mc_new_ref(), 'family_id' => $c['family_id'], 'child_id' => $cid,
            'child_name' => trim($c['first_name'] . ' ' . ($c['last_name'] ?? '')), 'parent_name' => $c['family_name'],
            'email' => $c['email'] ? strtolower(trim((string) $c['email'])) : null, 'phone' => $c['phone'], 'class_name' => mb_substr($cls, 0, 255) ?: null,
            'picked_by' => $pickedBy !== '' ? $pickedBy : null, 'status' => $status, 'price' => $price, 'promise_on' => $promiseOn, 'promise_how' => $promiseHow,
            'created_by' => Auth::id(), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($c['family_id']) {
            $promise = mc_promise_text(['status' => $status, 'promise_on' => $promiseOn, 'promise_how' => $promiseHow]);
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $c['family_id'], 'user_id' => Auth::id(), 'author_name' => 'Masterclass',
                'body' => trim($c['first_name']) . ' added to the ' . mc_event_label(mc_event()) . ' (' . $statusText . ($promise !== '' ? ': ' . $promise : '')
                    . ($pickedBy !== '' ? ', picked by ' . $pickedBy : '') . ').']);
        }
        audit('masterclass.add', 'mc_entry', $id, ['child_id' => $cid]);
        $added++;
    }
    flash($added ? "$added added to the Masterclass." . ($skipped ? " $skipped already on it." : '') : 'Nobody added: tick at least one child who isn\'t on it yet.', $added ? 'ok' : 'warn');
    redirect($added ? mc_url('players') : mc_url('add', ['class' => $classId ?: null]));
}

/** GET /masterclass/p/{id} */
function mc_entry(int $id): void
{
    mc_require();
    $e = Db::one("SELECT e.*, c.date_of_birth, c.medical_info, f.name AS family_name FROM mc_entries e LEFT JOIN children c ON c.id = e.child_id
        LEFT JOIN families f ON f.id = e.family_id WHERE e.id = ?", [$id]) ?? not_found();
    mc_remember_event((int) $e['event_id']);
    $templates = mc_templates();
    $sent = mc_sent_map([$id])[$id] ?? [];
    $tl = mc_timeline($e, $templates, $sent);
    $sends = Db::all('SELECT s.*, u.name AS by_name FROM mc_sends s LEFT JOIN users u ON u.id = s.sent_by WHERE s.entry_id = ? ORDER BY s.sent_at DESC, s.id DESC', [$id]);
    $payments = Db::all('SELECT * FROM mc_payments WHERE FIND_IN_SET(?, entry_ids) ORDER BY created_at DESC', [(string) $id]);
    render('staff/masterclass_entry', ['title' => $e['child_name'] . ' · Masterclass', 'e' => $e, 'templates' => $templates, 'sent' => $sent, 'tl' => $tl,
        'stage' => mc_stage($e, $tl, $sent, array_column($templates, null, 'tkey')), 'sends' => $sends, 'payments' => $payments,
        'link' => mc_pay_link($e), 'age' => mc_age_on($e['date_of_birth'] ?? null, mc_setting('event_date'))]);
}

/** POST /masterclass/p/{id} — details */
function mc_entry_save(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    $status = (string) input('status', $e['status']);
    $status = isset(MC_STATUSES[$status]) ? $status : $e['status'];
    $email = strtolower(mc_str('email', 190));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('That email address doesn\'t look right.', 'bad');
        redirect('/masterclass/p/' . $id);
    }
    $grp = (int) input('grp', 0);
    Db::run('UPDATE mc_entries SET status = ?, grp = ?, picked_by = ?, price = ?, parent_name = ?, email = ?, phone = ?, notes = ?, attended = ?, updated_at = NOW() WHERE id = ?', [
        $status, $grp >= 1 && $grp <= 9 ? $grp : null, mc_str('picked_by', 80) ?: null, mc_money_in('price', (float) $e['price']),
        mc_str('parent_name', 190) ?: null, $email ?: null, mc_str('phone', 40) ?: null, mc_str('notes', 2000) ?: null, input('attended') ? 1 : 0, $id]);
    audit('masterclass.update', 'mc_entry', $id, ['status' => $status]);
    flash('Saved.');
    redirect('/masterclass/p/' . $id);
}

/**
 * Move a player to a held place, a hot lead, not interested, or back to waiting (9 Dec 2026). Used by the player page
 * and by "Mark ticked as" on the Players list. Returns [ok, message].
 */
function mc_mark(array $e, string $to, ?string $on, string $how): array
{
    $labels = ['held' => 'place held', 'hot' => 'hot lead', 'declined' => 'not interested', 'back' => 'back to waiting'];
    if (!isset($labels[$to])) {
        return [false, 'Choose what to mark them as.'];
    }
    if (mc_paid($e)) {
        return [false, $e['child_name'] . ' has already paid.'];
    }
    $how = $to === 'held' && isset(MC_METHODS[$how]) ? $how : null;
    if ($to === 'back') {
        // Back to where they'd be without it: invited if they've had an email, else picked
        $status = Db::value('SELECT 1 FROM mc_sends WHERE entry_id = ? AND ok = 1 LIMIT 1', [(int) $e['id']]) ? 'invited' : 'picked';
        $on = null;
    } else {
        $status = $to;
        $on = $to === 'declined' ? null : $on;
    }
    Db::run('UPDATE mc_entries SET status = ?, promise_on = ?, promise_how = ?, updated_at = NOW() WHERE id = ?', [$status, $on, $how, (int) $e['id']]);
    $promise = mc_promise_text(['status' => $status, 'promise_on' => $on, 'promise_how' => $how]);
    if ($e['family_id']) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $e['family_id'], 'user_id' => Auth::id(),
            'author_name' => (string) (Auth::user()['name'] ?? 'Masterclass'),
            'body' => 'Catalan Masterclass: ' . $e['child_name'] . ' marked as ' . $labels[$to] . ($promise !== '' ? ' (' . $promise . ')' : '') . '.']);
    }
    audit('masterclass.mark', 'mc_entry', (int) $e['id'], ['from' => $e['status'], 'to' => $status, 'on' => $on, 'how' => $how]);
    return [true, $e['child_name'] . ': ' . $labels[$to] . ($promise !== '' ? ' (' . $promise . ')' : '') . '.'];
}

/** Places taken (paid or held) on a Masterclass, and its number of places. */
function mc_places_taken(int $eventId): array
{
    $taken = 0;
    foreach (mc_all_entries($eventId) as $x) {
        if (!mc_out($x) && (mc_paid($x) || $x['status'] === 'held')) {
            $taken++;
        }
    }
    mc_use_event($eventId);
    return [$taken, (int) mc_setting('places')];
}

/** POST /masterclass/p/{id}/mark — hold the place, hot lead, not interested, or back to waiting */
function mc_entry_mark(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    $to = (string) input('to', '');
    [$ok, $msg] = mc_mark($e, $to, mc_date_in('promise_on'), (string) input('promise_how', ''));
    if ($ok && $to === 'held') {
        [$taken, $places] = mc_places_taken((int) $e['event_id']);
        $msg .= $taken > $places ? " That's $taken of $places places taken: more than there are." : " $taken of $places places taken.";
    }
    flash($msg, $ok ? ($to === 'declined' ? 'warn' : 'ok') : 'bad');
    redirect('/masterclass/p/' . $id);
}

/** POST /masterclass/mark — "Mark ticked as" on the Players list */
function mc_mark_bulk(): void
{
    mc_require();
    mc_pick_event();
    $to = (string) input('mark', '');
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('entry_ids', [])))));
    $done = 0;
    $skipped = [];
    foreach ($ids as $id) {
        $e = Db::one('SELECT * FROM mc_entries WHERE id = ? AND event_id = ?', [$id, mc_event_id()]);
        if (!$e) {
            continue;
        }
        // Keep a held place's date and how (fill them in on the player's page)
        [$ok] = mc_mark($e, $to, $e['promise_on'] ?? null, (string) ($e['promise_how'] ?? ''));
        if ($ok) {
            $done++;
        } else {
            $skipped[] = $e['child_name'];
        }
    }
    $f = (string) input('f', '');
    $labels = ['held' => 'place held', 'hot' => 'hot leads', 'declined' => 'not interested', 'back' => 'back to waiting'];
    if (!isset($labels[$to])) {
        flash('Choose what to mark them as.', 'bad');
    } elseif (!$done) {
        flash('Nobody changed: tick at least one player who hasn\'t paid.' . ($skipped ? ' Already paid: ' . implode(', ', $skipped) . '.' : ''), 'warn');
    } else {
        flash($done . ' marked as ' . $labels[$to] . '.' . ($skipped ? ' Not changed (already paid): ' . implode(', ', $skipped) . '.' : '')
            . ($to === 'held' ? ' Add the date and how they\'ll pay on each player\'s page.' : ''));
    }
    redirect(mc_url('players', ['f' => preg_match('/^[a-z]{2,10}$/', $f) ? $f : null]));
}

/** POST /masterclass/p/{id}/pay — tick off a payment by hand */
function mc_entry_pay(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    $amount = mc_money_in('amount', (float) $e['price']);
    $method = (string) input('method', 'bank');
    $method = isset(MC_METHODS[$method]) ? $method : 'other';
    $d = (string) input('paid_on', date('Y-m-d'));
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    $when = $dt && $dt->format('Y-m-d') === $d ? $d . ' ' . date('H:i:s') : date('Y-m-d H:i:s');
    if ($amount <= 0) {
        flash('Put in how much they paid.', 'bad');
        redirect('/masterclass/p/' . $id);
    }
    mc_mark_paid($e, $amount, $method, null, $when, (string) (Auth::user()['name'] ?? ''));
    flash(money($amount) . ' ticked off for ' . $e['child_name'] . '. Next: send the booking confirmation.');
    redirect('/masterclass/p/' . $id);
}

/** POST /masterclass/p/{id}/unpay — undo a payment tick */
function mc_entry_unpay(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    Db::run("UPDATE mc_entries SET paid_amount = 0, paid_at = NULL, pay_method = NULL, stripe_session = NULL,
        status = IF(status = 'booked', 'invited', status), updated_at = NOW() WHERE id = ?", [$id]);
    if ($e['family_id'] && $e['paid_at']) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $e['family_id'], 'user_id' => Auth::id(), 'author_name' => (string) (Auth::user()['name'] ?? 'Masterclass'),
            'body' => 'Catalan Masterclass: payment tick removed for ' . $e['child_name'] . ' (was ' . money($e['paid_amount']) . ').']);
    }
    audit('masterclass.unpaid', 'mc_entry', $id, ['was' => $e['paid_amount']]);
    flash('Payment tick removed.', 'warn');
    redirect('/masterclass/p/' . $id);
}

/** POST /masterclass/p/{id}/delete — take a player off (not once they've paid) */
function mc_entry_delete(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    if ((float) $e['paid_amount'] > 0) {
        flash('They have paid: remove the payment tick first, or mark them Cancelled instead.', 'bad');
        redirect('/masterclass/p/' . $id);
    }
    if (!input('sure')) {
        flash('Tick "Yes, take them off" to remove ' . $e['child_name'] . '.', 'warn');
        redirect('/masterclass/p/' . $id);
    }
    Db::run('DELETE FROM mc_entries WHERE id = ?', [$id]);
    audit('masterclass.remove', 'mc_entry', $id, ['child' => $e['child_name']]);
    flash($e['child_name'] . ' taken off the Masterclass.');
    redirect(mc_url('players'));
}

/** GET /masterclass/p/{id}/invoice — printable invoice / receipt */
function mc_entry_invoice(int $id): void
{
    mc_require();
    $e = mc_entry_or_404($id);
    $fam = $e['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [(int) $e['family_id']]) : null;
    render('staff/masterclass_invoice', ['title' => mc_invoice_no($e), 'e' => $e, 'fam' => $fam, 'link' => mc_pay_link($e),
        'biz' => function_exists('business_details') ? business_details() : ['name' => 'Catalan Soccer', 'legal_name' => 'Catalan Soccer LLP',
            'address' => 'Redcote Lane, Kirkstall, Leeds LS4 2AW', 'email' => 'inbox@catalansoccer.com', 'phone' => '07378 342588', 'website' => 'catalansoccer.com', 'ofsted_urn' => '2679623']],
        'staff/masterclass_print');
}

/** GET /masterclass/register — printable register for the day (groups, contacts, medical notes) */
function mc_register(): void
{
    mc_require();
    mc_pick_event();
    // Booked, plus held places (still to pay: shown on the sheet)
    $rows = array_values(array_filter(mc_all_entries(), fn($e) => !mc_out($e) && (in_array($e['status'], ['booked', 'held'], true) || mc_paid($e))));
    usort($rows, fn($a, $b) => [(int) ($a['grp'] ?? 99), $a['child_name']] <=> [(int) ($b['grp'] ?? 99), $b['child_name']]);
    render('staff/masterclass_register', ['title' => 'Masterclass register', 'rows' => $rows], 'staff/masterclass_print');
}

/** GET /masterclass/export — CSV of everyone on it */
function mc_export(): void
{
    mc_require();
    mc_pick_event();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="masterclass-' . (mc_setting('event_date') ?: date('Y-m-d')) . '.csv"');
    header('Cache-Control: no-store, private');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Invoice', 'Child', 'Age on the day', 'Parent', 'Email', 'Phone', 'Class', 'Picked by', 'Group', 'Status', 'Price', 'Paid', 'Paid on', 'Method',
        'Promised / follow up on', 'Promised how', 'Notes']);
    foreach (mc_all_entries() as $e) {
        fputcsv($out, [mc_invoice_no($e), $e['child_name'], mc_age_on($e['date_of_birth'], mc_setting('event_date')), $e['parent_name'], $e['email'], $e['phone'],
            $e['class_name'], $e['picked_by'], $e['grp'], MC_STATUSES[$e['status']] ?? $e['status'], $e['price'], $e['paid_amount'],
            $e['paid_at'] ? substr((string) $e['paid_at'], 0, 10) : '', MC_METHODS[$e['pay_method'] ?? ''] ?? '',
            in_array($e['status'], ['held', 'hot'], true) ? (string) ($e['promise_on'] ?? '') : '', $e['status'] === 'held' ? (MC_METHODS[$e['promise_how'] ?? ''] ?? '') : '', $e['notes']]);
    }
    fclose($out);
    exit;
}

/* ---------------------------------------------------------------- emails: preview and send */

function mc_frame_csp(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-src 'self'; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'");
}

/** Who a send is going to: rows with the player, what's wrong (if anything), already sent? and ticked by default? */
function mc_recipients(array $t, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return [];
    }
    $entries = Db::all('SELECT * FROM mc_entries WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY child_name', $ids);
    $sent = mc_sent_map($ids);
    $out = [];
    foreach ($entries as $e) {
        $problem = mc_send_problem($t, $e);
        $already = $sent[(int) $e['id']][(int) $t['id']] ?? null;
        $fits = mc_fits($t, $e);
        $out[] = ['e' => $e, 'problem' => $problem, 'already' => $already, 'fits' => $fits, 'tick' => $problem === '' && !$already && $fits];
    }
    return $out;
}

function mc_preview_page(array $t, array $recipients, string $back): void
{
    mc_frame_csp();
    render('staff/masterclass_send', ['title' => 'Send: ' . $t['name'], 't' => $t, 'recipients' => $recipients, 'back' => $back,
        'templates' => mc_templates(true), 'box' => mc_box()]);
}

/** GET /masterclass/send?e={entry}&t={template} — one player */
function mc_send_preview(): void
{
    mc_require();
    $t = mc_template_or_404((int) input('t', 0));
    $eid = (int) input('e', 0);
    mc_preview_page($t, mc_recipients($t, [$eid]), $eid ? '/masterclass/p/' . $eid : mc_url('players'));
}

/** POST /masterclass/send/preview — ticked players (or everyone ready for this email) */
function mc_send_preview_post(): void
{
    mc_require();
    $t = mc_template_or_404((int) input('template_id', 0));
    $ids = (array) input('entry_ids', []);
    if (!$ids) {
        flash('Tick at least one player first.', 'warn');
        redirect(mc_url('players'));
    }
    mc_preview_page($t, mc_recipients($t, $ids), mc_url('players'));
}

/** POST /masterclass/send — the actual send, after the preview */
function mc_send_post(): void
{
    mc_require();
    $t = mc_template_or_404((int) input('template_id', 0));
    $rows = mc_recipients($t, (array) input('entry_ids', []));
    if (!$rows) {
        flash('Nobody was ticked, so nothing was sent.', 'warn');
        redirect(mc_url('players'));
    }
    if (count($rows) > 80) {
        flash('Send to 80 or fewer at a time.', 'bad');
        redirect(mc_url('players'));
    }
    // A double click shouldn't send twice: skip anyone who got this email in the last 10 minutes
    $recent = array_map('intval', array_column(Db::all('SELECT entry_id FROM mc_sends WHERE template_id = ? AND ok = 1 AND sent_at > NOW() - INTERVAL 10 MINUTE', [(int) $t['id']]), 'entry_id'));
    @set_time_limit(180);
    $box = mc_box();
    $sentN = 0;
    $fails = [];
    foreach ($rows as $r) {
        $e = $r['e'];
        if (in_array((int) $e['id'], $recent, true)) {
            continue;
        }
        $err = mc_send_one($t, $e, $box);
        if ($err === '') {
            $sentN++;
        } else {
            $fails[] = $e['child_name'] . ': ' . $err;
        }
    }
    audit('masterclass.send', 'mc_template', (int) $t['id'], ['sent' => $sentN, 'failed' => count($fails)]);
    if ($fails) {
        flash("$sentN sent. Not sent: " . implode('; ', array_slice($fails, 0, 8)) . (count($fails) > 8 ? '…' : ''), $sentN ? 'warn' : 'bad');
    } else {
        flash($sentN === 1 ? '"' . $t['name'] . '" sent.' : "\"{$t['name']}\" sent to $sentN families.");
    }
    $back = (string) input('back', '');
    redirect($back !== '' && str_starts_with($back, '/masterclass') ? $back : mc_url('players'));
}

/** GET /masterclass/render?e={entry}&t={template} — the filled email on its own, for the preview frame */
function mc_render_frame(): void
{
    mc_require();
    $t = mc_template_or_404((int) input('t', 0));
    $eid = (int) input('e', 0);
    $e = $eid ? mc_entry_or_404($eid) : mc_sample_entry();
    [$subject, $html] = mc_render($t, $e);
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; font-src https: data:; frame-ancestors 'self'; form-action 'none'; base-uri 'none'");
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo $html;
}

/* ---------------------------------------------------------------- templates */

/** GET /masterclass/t/{id} */
function mc_template_edit(int $id): void
{
    mc_require();
    $t = mc_template_or_404($id);
    $first = Db::one("SELECT id FROM mc_entries WHERE event_id = ? AND email IS NOT NULL AND status NOT IN ('declined', 'cancelled') ORDER BY id LIMIT 1", [(int) $t['event_id']]);
    mc_frame_csp();
    render('staff/masterclass_template', ['title' => $t['name'] . ' · Masterclass email', 't' => $t, 'sampleId' => $first ? (int) $first['id'] : 0,
        'hasDefault' => isset(mc_template_defaults()[$t['tkey']])]);
}

/** POST /masterclass/t/{id} */
function mc_template_save(int $id): void
{
    mc_require();
    $t = mc_template_or_404($id);
    $html = str_replace("\r\n", "\n", (string) ($_POST['html'] ?? ''));
    $name = mc_str('name', 80);
    $subject = mc_str('subject', 255);
    if ($name === '' || $subject === '' || trim($html) === '') {
        flash('The name, subject and email can\'t be empty.', 'bad');
        redirect('/masterclass/t/' . $id);
    }
    $aud = (string) input('audience', 'all');
    $d = (string) input('planned_on', '');
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    Db::run('UPDATE mc_templates SET name = ?, subject = ?, html = ?, audience = ?, planned_on = ?, sort = ?, active = ?, updated_by = ?, updated_at = NOW() WHERE id = ?', [
        $name, $subject, $html, isset(MC_AUDIENCES[$aud]) ? $aud : 'all', $dt && $dt->format('Y-m-d') === $d ? $d : null,
        max(0, min(999, (int) input('sort', $t['sort']))), input('active') ? 1 : 0, Auth::id(), $id]);
    audit('masterclass.template', 'mc_template', $id, []);
    flash('Email saved.');
    redirect('/masterclass/t/' . $id);
}

/** POST /masterclass/t/{id}/reset — back to the original wording */
function mc_template_reset(int $id): void
{
    mc_require();
    $t = mc_template_or_404($id);
    $d = mc_template_defaults()[$t['tkey']] ?? null;
    if (!$d) {
        flash('This email has no original wording to go back to.', 'bad');
        redirect('/masterclass/t/' . $id);
    }
    Db::run('UPDATE mc_templates SET name = ?, subject = ?, html = ?, audience = ?, planned_on = ?, sort = ?, updated_by = ?, updated_at = NOW() WHERE id = ?',
        [$d['name'], $d['subject'], $d['html'], $d['audience'], $d['planned_on'], $d['sort'], Auth::id(), $id]);
    audit('masterclass.template_reset', 'mc_template', $id, []);
    flash('Back to the original wording.');
    redirect('/masterclass/t/' . $id);
}

/** POST /masterclass/t/new — a new email, copied from an existing one */
function mc_template_create(): void
{
    mc_require();
    mc_pick_event();
    $from = Db::one('SELECT * FROM mc_templates WHERE id = ? AND event_id = ?', [(int) input('copy', 0), mc_event_id()]) ?? (mc_templates()[0] ?? null);
    $name = mc_str('name', 80) ?: 'New email';
    $key = 'c' . substr(bin2hex(random_bytes(6)), 0, 10);
    $id = Db::insert('mc_templates', ['event_id' => mc_event_id(), 'tkey' => $key, 'name' => $name, 'subject' => $from['subject'] ?? $name, 'html' => $from['html'] ?? '<p>Hi {parent},</p>',
        'audience' => $from['audience'] ?? 'all', 'planned_on' => null, 'sort' => (int) Db::value('SELECT COALESCE(MAX(sort), 0) + 1 FROM mc_templates WHERE event_id = ?', [mc_event_id()]),
        'active' => 1, 'updated_by' => Auth::id(), 'updated_at' => date('Y-m-d H:i:s')]);
    flash('New email added. Change the wording, then save.');
    redirect('/masterclass/t/' . $id);
}

/* ---------------------------------------------------------------- settings, access, Stripe payments to match */

/** POST /masterclass/settings */
function mc_settings_save(): void
{
    mc_require();
    mc_pick_event();
    // Check the links first, so a bad one changes nothing
    foreach (['stripe_link', 'voucher_link', 'badge_url'] as $k) {
        $u = mc_str($k, 500);
        if ($u !== '' && !preg_match('#^https://[^\s"<>]+$#', $u)) {
            flash(ucfirst(str_replace('_', ' ', $k)) . ' must be a full https:// link. Nothing was saved.', 'bad');
            redirect(mc_url('settings'));
        }
    }
    foreach (['title' => 80, 'times' => 80, 'deadline' => 80, 'coaches' => 120, 'notes' => 2000, 'from_box' => 64] as $k => $max) {
        mc_put($k, mc_str($k, $max));
    }
    $d = (string) input('event_date', '');
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    mc_put('event_date', $dt && $dt->format('Y-m-d') === $d ? $d : '');
    foreach (['price', 'cost_venue', 'cost_assistant', 'cost_per_child'] as $k) {
        mc_put($k, number_format(mc_money_in($k, (float) mc_setting($k)), 2, '.', ''));
    }
    foreach (['places' => [1, 500], 'age_min' => [3, 18], 'age_max' => [3, 18], 'pick_age_min' => [3, 18], 'pick_age_max' => [3, 18]] as $k => [$lo, $hi]) {
        mc_put($k, (string) max($lo, min($hi, (int) input($k, mc_setting($k)))));
    }
    foreach (['stripe_link', 'voucher_link', 'badge_url'] as $k) {
        mc_put($k, mc_str($k, 500));
    }
    $plink = mc_str('stripe_link_id', 80);
    mc_put('stripe_link_id', preg_match('/^plink_[A-Za-z0-9]+$/', $plink) ? $plink : '');
    if (input('apply_price') && ($p = (float) mc_setting('price')) > 0) {
        Db::run('UPDATE mc_entries SET price = ? WHERE paid_at IS NULL AND event_id = ?', [$p, mc_event_id()]);
    }
    $status = input('ev_status') === 'finished' ? 'finished' : 'open';
    Db::run('UPDATE mc_events SET status = ? WHERE id = ?', [$status, mc_event_id()]);
    if (mc_setting('stripe_link') !== '' && mc_setting('stripe_link_id') === '') {
        mc_find_plink();
    }
    audit('masterclass.settings', 'mc_event', mc_event_id(), []);
    flash('Masterclass details saved.' . (mc_setting('stripe_link') !== '' && mc_setting('stripe_link_id') === ''
        ? ' Stripe link ID not found yet: it fills itself in after the first payment through a personal link.' : ''));
    redirect(mc_url('settings'));
}

/** Look the payment link's ID (plink_…) up in Stripe from its URL, so plain-link payments are recognised too. */
function mc_find_plink(): void
{
    if (!function_exists('stripe_api')) {
        return;
    }
    $url = rtrim(strtok(mc_setting('stripe_link'), '?'), '/');
    try {
        $after = null;
        for ($page = 0; $page < 5; $page++) {
            $res = stripe_api('GET', 'payment_links', array_filter(['limit' => 100, 'starting_after' => $after]));
            foreach ((array) ($res['data'] ?? []) as $pl) {
                if (rtrim((string) ($pl['url'] ?? ''), '/') === $url) {
                    mc_put('stripe_link_id', (string) $pl['id']);
                    return;
                }
                $after = (string) $pl['id'];
            }
            if (empty($res['has_more'])) {
                return;
            }
        }
    } catch (Throwable $ex) {
        error_log('ops masterclass: payment link lookup: ' . $ex->getMessage());
    }
}

/** POST /masterclass/access — who can open the Masterclass (always keeps yourself on) */
function mc_access_save(): void
{
    mc_require();
    $on = array_map('intval', (array) input('users', []));
    $on[] = (int) Auth::id();
    Db::run('DELETE FROM mc_access');
    foreach (array_unique($on) as $uid) {
        Db::run('INSERT IGNORE INTO mc_access (user_id) SELECT id FROM users WHERE id = ? AND active = 1', [$uid]);
    }
    audit('masterclass.access', null, null, ['users' => array_values(array_unique($on))]);
    flash('Masterclass access updated.');
    redirect(mc_url('settings'));
}

/** POST /masterclass/payments/{id} — put a Stripe payment on a player, or set it aside */
function mc_payment_resolve(int $id): void
{
    mc_require();
    $p = Db::one('SELECT * FROM mc_payments WHERE id = ?', [$id]) ?? not_found();
    if ($p['event_id']) {
        mc_remember_event((int) $p['event_id']);
    }
    if ($p['status'] !== 'unmatched') {
        flash('That payment has already been sorted.', 'warn');
        redirect(mc_url());
    }
    if (input('ignore')) {
        Db::run("UPDATE mc_payments SET status = 'ignored', resolved_by = ?, resolved_at = NOW() WHERE id = ?", [Auth::id(), $id]);
        flash('Payment set aside (not for the Masterclass).');
        redirect(mc_url());
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('entry_ids', [])))));
    $entries = [];
    foreach ($ids as $eid) {
        $e = Db::one('SELECT * FROM mc_entries WHERE id = ?', [$eid]);
        if ($e && !mc_paid($e)) {
            $entries[] = $e;
        }
    }
    if (!$entries) {
        flash('Choose who the payment was for.', 'bad');
        redirect(mc_url());
    }
    $left = (float) $p['amount'];
    foreach ($entries as $i => $e) {
        $take = $i === count($entries) - 1 ? $left : min($left, (float) $e['price']);
        mc_mark_paid($e, $take, 'stripe', (string) $p['stripe_session'], (string) $p['created_at'], (string) (Auth::user()['name'] ?? ''));
        $left = round($left - $take, 2);
    }
    Db::run("UPDATE mc_payments SET status = 'matched', entry_ids = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?",
        [implode(',', array_map(fn($e) => (int) $e['id'], $entries)), Auth::id(), $id]);
    flash('Payment ticked off for ' . implode(' and ', array_map(fn($e) => $e['child_name'], $entries)) . '.');
    redirect(mc_url());
}

/* ---------------------------------------------------------------- a new Masterclass */

/** Who would come across from a Masterclass, by choice: everyone (not declined/cancelled), those who paid, those who came. */
function mc_copy_groups(int $eventId): array
{
    $all = array_values(array_filter(Db::all('SELECT * FROM mc_entries WHERE event_id = ? ORDER BY child_name', [$eventId]), fn($e) => !mc_out($e)));
    return [
        'all' => $all,
        'paid' => array_values(array_filter($all, fn($e) => mc_paid($e))),
        'came' => array_values(array_filter($all, fn($e) => (int) $e['attended'] === 1)),
    ];
}

/** GET /masterclass/new */
function mc_new_form(): void
{
    mc_require();
    mc_pick_event();
    $events = mc_events();
    $counts = [];
    foreach ($events as $id => $ev) {
        $counts[$id] = array_map('count', mc_copy_groups($id));
    }
    render('staff/masterclass_new', ['title' => 'New Masterclass', 'events' => $events, 'counts' => $counts, 'from' => mc_event_id()]);
}

/** POST /masterclass/new — make the Masterclass, bringing across what was ticked from an earlier one */
function mc_new_save(): void
{
    mc_require();
    $events = mc_events();
    $fromId = (int) input('copy_from', 0);
    $src = $events[$fromId] ?? null;
    $d = (string) input('event_date', '');
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    $date = $dt && $dt->format('Y-m-d') === $d ? $d : '';
    $title = mc_str('title', 80) ?: (string) ($src['s']['title'] ?? 'Catalan Masterclass');
    $set = [];
    foreach (MC_EVENT_KEYS as $k) {
        $set[$k] = $src && input('copy_details') && !in_array($k, MC_NO_COPY, true) ? (string) ($src['s'][$k] ?? '') : (string) (MC_DEFAULTS[$k] ?? '');
    }
    $set['title'] = $title;
    $set['event_date'] = $date;
    $set['deadline'] = mc_str('deadline', 80);
    if (($c = mc_str('coaches', 120)) !== '') {
        $set['coaches'] = $c;
    }
    $id = Db::insert('mc_events', ['settings' => json_encode($set, JSON_UNESCAPED_UNICODE), 'status' => 'open',
        'copied_from' => $src ? $fromId : null, 'created_by' => Auth::id()]);
    mc_remember_event($id);

    // Emails: copied (planned dates moved to fit the new date) or the original wording
    $emails = mc_copy_templates($id, $src && input('copy_emails') ? $fromId : null, $date);

    // Players: everyone / those who paid / those who came, as fresh "Picked" entries at the new price
    $who = (string) input('players', 'none');
    $copied = 0;
    if ($src && in_array($who, ['all', 'paid', 'came'], true)) {
        $price = (float) ($set['price'] !== '' ? $set['price'] : MC_DEFAULTS['price']);
        foreach (mc_copy_groups($fromId)[$who] as $e) {
            $fam = $e['family_id'] ? Db::one('SELECT name, email, phone FROM families WHERE id = ?', [(int) $e['family_id']]) : null;
            $email = trim((string) ($fam['email'] ?? '')) !== '' ? strtolower(trim((string) $fam['email'])) : $e['email'];
            try {
                Db::insert('mc_entries', ['event_id' => $id, 'ref' => mc_new_ref(), 'family_id' => $e['family_id'], 'child_id' => $e['child_id'],
                    'child_name' => $e['child_name'], 'parent_name' => $fam['name'] ?? $e['parent_name'], 'email' => $email ?: null,
                    'phone' => trim((string) ($fam['phone'] ?? '')) !== '' ? $fam['phone'] : $e['phone'],
                    'class_name' => ($e['child_id'] && ($lc = mb_substr(mc_latest_class((int) $e['child_id']), 0, 255)) !== '') ? $lc : $e['class_name'],
                    'picked_by' => $e['picked_by'], 'grp' => $e['grp'], 'status' => 'picked', 'price' => $price, 'notes' => $e['notes'],
                    'created_by' => Auth::id(), 'updated_at' => date('Y-m-d H:i:s')]);
            } catch (Throwable) {
                continue; // the same child twice
            }
            if ($e['family_id']) {
                Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $e['family_id'], 'user_id' => Auth::id(), 'author_name' => 'Masterclass',
                    'body' => trim((string) strtok((string) $e['child_name'], ' ')) . ' added to the ' . mc_event_label(mc_event()) . ' (brought across from the ' . mc_event_label($src) . ').']);
            }
            $copied++;
        }
    }
    audit('masterclass.new', 'mc_event', $id, ['from' => $src ? $fromId : null, 'emails' => $emails, 'players' => $copied]);
    flash(mc_event_label(mc_event()) . ' made: ' . $emails . ' emails' . ($copied ? ", $copied players" : '') . ($src && input('copy_details') ? ', details copied' : '')
        . '. Add its own Stripe link in Settings before sending the invitation.');
    redirect(mc_url($copied ? 'players' : 'settings'));
}

/* Dashboard (10 Dec 2026): every open Masterclass on one page, for Ben. Places, money, held places to chase, latest payments. Read only. */

/** GET /masterclass/dashboard (?show=all adds finished ones) */
function mc_dashboard(): void
{
    mc_require();
    $showAll = (string) input('show', '') === 'all';
    $events = array_filter(mc_events(), fn($x) => $showAll || $x['status'] === 'open');
    // Soonest first; no date at the end
    uasort($events, fn($a, $b) => [(string) ($a['s']['event_date'] ?? '') === '' ? 1 : 0, (string) ($a['s']['event_date'] ?? ''), (int) $a['id']]
        <=> [(string) ($b['s']['event_date'] ?? '') === '' ? 1 : 0, (string) ($b['s']['event_date'] ?? ''), (int) $b['id']]);
    $keys = ['places', 'booked', 'held', 'left', 'hot', 'hot_due', 'waiting', 'reserve', 'no', 'late', 'paid', 'held_due', 'outstanding',
        'venue', 'assistant', 'extras', 'fees', 'costs', 'pot', 'full'];
    $total = array_fill_keys($keys, 0);
    $rows = [];
    $methods = [];
    $chase = [];
    $recent = [];
    foreach ($events as $id => $ev) {
        $id = (int) $id;
        mc_use_event($id);
        $entries = mc_all_entries($id);
        $m = mc_money_summary($entries);
        $price = (float) mc_setting('price');
        $r = ['ev' => $ev, 'id' => $id, 'date' => mc_setting('event_date'), 'times' => mc_setting('times'), 'coaches' => mc_setting('coaches'), 'price' => $price,
            'places' => $m['places'], 'booked' => $m['booked'], 'held' => $m['held'], 'left' => $m['left'], 'paid' => $m['paid'], 'outstanding' => $m['outstanding'],
            'fees' => $m['fees'], 'costs' => $m['costs'], 'pot' => $m['pot'],
            'venue' => (float) mc_setting('cost_venue'), 'assistant' => (float) mc_setting('cost_assistant'),
            'extras' => round((float) mc_setting('cost_per_child') * $m['booked'], 2), 'full' => round($price * $m['places'], 2),
            'hot' => 0, 'hot_due' => 0, 'waiting' => 0, 'reserve' => 0, 'no' => 0, 'late' => 0, 'held_due' => 0.0];
        foreach ($entries as $e) {
            if ($e['status'] === 'declined') {
                $r['no']++;
            }
            if (mc_out($e)) {
                continue;
            }
            if ((float) $e['paid_amount'] > 0 && $e['paid_at']) {
                $k = isset(MC_METHODS[$e['pay_method'] ?? '']) ? (string) $e['pay_method'] : 'other';
                $methods[$k] ??= ['n' => 0, 'amount' => 0.0];
                $methods[$k]['n']++;
                $methods[$k]['amount'] += (float) $e['paid_amount'];
                $recent[] = ['e' => $e, 'id' => $id, 'date' => $r['date']];
            }
            if (mc_paid($e)) {
                continue;
            }
            if (mc_held($e)) {
                $due = max(0.0, (float) $e['price'] - (float) $e['paid_amount']);
                $r['held_due'] += $due;
                $late = mc_promise_due($e);
                $r['late'] += $late ? 1 : 0;
                $chase[] = ['e' => $e, 'id' => $id, 'date' => $r['date'], 'due' => $due, 'late' => $late];
            } elseif (mc_hot($e)) {
                $r['hot']++;
                $r['hot_due'] += mc_promise_due($e) ? 1 : 0;
            } elseif ($e['status'] === 'reserve') {
                $r['reserve']++;
            } else {
                $r['waiting']++;
            }
        }
        $r['held_due'] = round($r['held_due'], 2);
        foreach ($keys as $k) {
            $total[$k] += $r[$k];
        }
        $rows[] = $r;
    }
    foreach (['paid', 'held_due', 'outstanding', 'venue', 'assistant', 'extras', 'fees', 'costs', 'pot', 'full'] as $k) {
        $total[$k] = round((float) $total[$k], 2);
    }
    // Held places: overdue first, then by the day they said they'd pay
    usort($chase, fn($a, $b) => [$a['late'] ? 0 : 1, $a['e']['promise_on'] ?: '9999-12-31', $a['date'], $a['e']['child_name']]
        <=> [$b['late'] ? 0 : 1, $b['e']['promise_on'] ?: '9999-12-31', $b['date'], $b['e']['child_name']]);
    usort($recent, fn($a, $b) => [(string) $b['e']['paid_at'], (int) $b['e']['id']] <=> [(string) $a['e']['paid_at'], (int) $a['e']['id']]);
    $order = array_keys(MC_METHODS);
    uksort($methods, fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
    $unmatched = [];
    foreach (Db::all("SELECT event_id, COUNT(*) AS n FROM mc_payments WHERE status = 'unmatched' GROUP BY event_id") as $u) {
        $unmatched[(int) $u['event_id']] = (int) $u['n'];
    }
    render('staff/masterclass_dashboard', ['title' => 'Masterclass dashboard', 'rows' => $rows, 'total' => $total, 'methods' => $methods,
        'chase' => $chase, 'recent' => array_slice($recent, 0, 10), 'unmatched' => $unmatched, 'showAll' => $showAll,
        'finished' => count(array_filter(mc_events(), fn($x) => $x['status'] !== 'open'))]);
}
