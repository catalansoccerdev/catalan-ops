<?php
declare(strict_types=1);

/*
 * Autopilot (16 Nov 2026, Matt). Jobs Ops runs by itself every 5 minutes (cron/autopilot.php):
 *  - Speed to lead: a text to every new Meta / website class enquiry within 15 minutes (8am-8pm; night ones at 8am).
 *  - Direct Debit chase: once a child has been to their first paid class and the family still has no DD reference
 *    (and owes money on a class), a text a week, up to 3, with their Smart Debit sign-up link. Then a task.
 *  - Status updates (once a day): paid place -> Active Member, trial booked -> TRIALIST, no classes left -> Lapsed Remarket.
 *  - Monday 7:30am email to Ben with last week's numbers (controllers/autopilotrep.php).
 * Each one is switched on/off on Reports -> Autopilot. Text wording lives in SMS templates (the "(automatic)" ones).
 */

const AP_LEAD_TPL = 'New enquiry reply (automatic)';
const AP_LEAD_DEFAULT = "Hi {parent}, thanks for your enquiry about Catalan Soccer classes for {child}! We'll call you shortly. Any questions, WhatsApp 07378 342588";
const AP_DD_TPL = 'Direct Debit chase (automatic)';
const AP_DD_DEFAULT = 'Hi {parent}, great to have {child} at Catalan Soccer! Please set up your Direct Debit here: {link} Questions? 07378 342588';
// 16 Nov 2026: short link (public_html/dd/index.php redirects to Smart Debit with altRef) so the text fits one SMS credit
const AP_DD_LINK = 'https://www.catalansoccer.com/dd/?';
const AP_DD_SHORT = 'Hi {parent}, please set up your Catalan Soccer Direct Debit here: {link} Questions? 07378 342588';
const AP_DD_BOARD = 'DD CHASE SIGN UP';
const AP_DD_MAX = 3;
const AP_REAL_CLASS = '^[A-Za-z]{1,3}[0-9]+[.]';
const AP_STATUS_MAX = 150; // a daily run wanting more changes than this stops and asks for a check
const AP_SWITCHES = [
    'lead' => ['ap_lead_on', '1', 'Speed-to-lead texts'],
    'dd' => ['ap_ddchase_on', '0', 'Direct Debit chase texts'],
    'status' => ['ap_status_on', '0', 'Automatic status updates'],
    'weekly' => ['ap_weekly_on', '1', 'Monday email to Ben'],
];

function ap_on(string $k): bool
{
    $s = AP_SWITCHES[$k] ?? null;
    return $s !== null && bk_get($s[0], $s[1]) === '1';
}

function ap_now(): string
{
    return date('Y-m-d H:i:s');
}

function ap_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    Db::run("CREATE TABLE IF NOT EXISTS lead_sms (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, enquiry_id INT UNSIGNED NOT NULL, family_id INT UNSIGNED NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending', send_after DATETIME NOT NULL, sent_at DATETIME NULL,
        phone VARCHAR(30) NULL, body TEXT NULL, note VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_enquiry (enquiry_id), KEY k_family (family_id), KEY k_status (status, send_after)) $o");
    Db::run("CREATE TABLE IF NOT EXISTS dd_chase (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, family_id INT UNSIGNED NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active',
        texts TINYINT UNSIGNED NOT NULL DEFAULT 0, first_seen DATETIME NULL, last_sent_at DATETIME NULL, next_after DATETIME NULL,
        owed DECIMAL(10,2) NULL, task_id INT UNSIGNED NULL, note VARCHAR(255) NULL, updated_at DATETIME NULL,
        UNIQUE KEY uq_family (family_id), KEY k_status (status)) $o");
    Db::run("CREATE TABLE IF NOT EXISTS status_auto_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, family_id INT UNSIGNED NOT NULL, from_status VARCHAR(100) NULL, to_status VARCHAR(100) NOT NULL,
        rule VARCHAR(20) NOT NULL, why VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, undone_at DATETIME NULL,
        KEY k_family (family_id), KEY k_created (created_at)) $o");
    Db::run("CREATE TABLE IF NOT EXISTS sd_runs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, batch_id INT UNSIGNED NULL, due DATE NULL, rows_n INT NOT NULL DEFAULT 0,
        paid_n INT NOT NULL DEFAULT 0, paid_total DECIMAL(10,2) NOT NULL DEFAULT 0, unpaid_n INT NOT NULL DEFAULT 0, unpaid_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY k_batch (batch_id)) $o");
    Db::run("CREATE TABLE IF NOT EXISTS weekly_snaps (
        wk DATE NOT NULL PRIMARY KEY, data MEDIUMTEXT NULL, sent_at DATETIME NULL, sent_to VARCHAR(190) NULL, tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) $o");
}

/** An SMS template's text (created with the default the first time). */
function ap_tpl(string $name, string $default): string
{
    try {
        if (function_exists('sms_templates_table')) {
            sms_templates_table();
            $b = Db::value('SELECT body FROM sms_templates WHERE name = ?', [$name]);
            if ($b === null || $b === false) {
                Db::insert('sms_templates', ['name' => $name, 'body' => $default]);
                return $default;
            }
            if (trim((string) $b) !== '') {
                return (string) $b;
            }
        }
    } catch (Throwable $ex) {
        error_log('autopilot tpl: ' . $ex->getMessage());
    }
    return $default;
}

function ap_first(?string $name, string $fallback = 'there'): string
{
    $n = trim((string) $name);
    if ($n === '' || str_contains($n, '@') || preg_match('/\d{4}/', $n)) {
        return $fallback;
    }
    $f = (string) strtok($n, ' ');
    // Plain letters only, so a name like Zoë doesn't switch the text to the 70-character unicode format
    $a = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $f);
    if (is_string($a) && trim($a) !== '') {
        $f = $a;
    }
    return mb_convert_case(mb_strtolower($f), MB_CASE_TITLE);
}

/** Fill a template so it fits one SMS (160 characters): drops the parent's name, then the child's, then uses $short. */
function ap_fit(string $tpl, array $vars, ?string $short = null): string
{
    $tries = [$vars, ['parent' => 'there'] + $vars, ['parent' => 'there', 'child' => 'your child'] + $vars];
    foreach ($tries as $v) {
        $b = ap_fill($tpl, $v);
        if (mb_strlen($b) <= 160) {
            return $b;
        }
    }
    return ap_fill($short ?? $tpl, $tries[1]);
}

function ap_fill(string $tpl, array $vars): string
{
    $map = [];
    foreach ($vars as $k => $v) {
        $map['{' . $k . '}'] = $v;
        $map['[' . $k . ']'] = $v;
    }
    return strtr($tpl, $map);
}

function ap_mobile(array $f): string
{
    foreach (['phone', 'phone2'] as $k) {
        if (!empty($f[$k]) && ($m = sms_mobile((string) $f[$k])) !== '') {
            return $m;
        }
    }
    return '';
}

function ap_note(int $fid, string $body): void
{
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Ops (automatic)', 'body' => $body]);
}

function ap_mins(?float $m): string
{
    if ($m === null) {
        return '-';
    }
    $m = (int) round($m);
    if ($m < 60) {
        return $m . ' min';
    }
    if ($m < 1440) {
        return intdiv($m, 60) . 'h ' . ($m % 60) . 'm';
    }
    $d = round($m / 1440, 1);
    return ($d == (int) $d ? (int) $d : $d) . ' days';
}

/* ---------- Speed to lead ---------- */

/** When a lead text may go: straight away 8am-8pm, otherwise 8am next. */
function ap_lead_when(int $ts): int
{
    $h = (int) date('G', $ts);
    if ($h >= 8 && $h < 20) {
        return $ts;
    }
    $day = $h < 8 ? date('Y-m-d', $ts) : date('Y-m-d', strtotime('+1 day', $ts));
    return (int) strtotime($day . ' 08:00:00');
}

function ap_is_camp(array $w): bool
{
    return (bool) preg_match('/camp/i', (string) ($w['form_type'] ?? '') . ' ' . (string) ($w['lead_type'] ?? ''));
}

function ap_child_first(array $w): string
{
    if (!empty($w['child_id'])) {
        $n = Db::value('SELECT first_name FROM children WHERE id = ?', [(int) $w['child_id']]);
        if ($n) {
            return ap_first((string) $n, '');
        }
    }
    $p = json_decode((string) ($w['payload'] ?? ''), true) ?: [];
    foreach (['child_first_name', 'child_name'] as $k) {
        if (!empty($p[$k]) && is_string($p[$k])) {
            return ap_first($p[$k], '');
        }
    }
    foreach ((array) ($p['lead']['field_data'] ?? []) as $fd) {
        $nm = (string) ($fd['name'] ?? '');
        if (preg_match('/child/i', $nm) && preg_match('/name/i', $nm) && !empty($fd['values'][0])) {
            return ap_first((string) $fd['values'][0], '');
        }
    }
    return '';
}

/** Queue a text for each new enquiry since speed-to-lead was switched on. */
function ap_lead_queue(): int
{
    $from = bk_get('ap_lead_from');
    if ($from === '') {
        bk_set('ap_lead_from', ap_now());
        return 0;
    }
    $n = 0;
    foreach (Db::all(
        "SELECT w.* FROM web_enquiries w LEFT JOIN lead_sms l ON l.enquiry_id = w.id
         WHERE l.id IS NULL AND w.received_at >= ? AND w.family_id IS NOT NULL AND w.outcome IN ('new_family','existing_family')
         ORDER BY w.id LIMIT 50",
        [$from]
    ) as $w) {
        $ts = strtotime((string) $w['received_at']) ?: time();
        $status = 'pending';
        $note = null;
        if (ap_is_camp($w)) {
            [$status, $note] = ['skipped', 'Camp enquiry'];
        } elseif ($ts < time() - 86400) {
            [$status, $note] = ['skipped', 'Older than a day'];
        }
        Db::insert('lead_sms', ['enquiry_id' => (int) $w['id'], 'family_id' => (int) $w['family_id'], 'status' => $status,
            'send_after' => date('Y-m-d H:i:s', ap_lead_when($ts)), 'note' => $note]);
        $n++;
    }
    return $n;
}

/** Send the queued lead texts that are due (8am-8pm only). */
function ap_lead_send(): array
{
    $res = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
    $h = (int) date('G');
    if ($h < 8 || $h >= 20 || !sms_ready()) {
        return $res;
    }
    $tpl = ap_tpl(AP_LEAD_TPL, AP_LEAD_DEFAULT);
    foreach (Db::all(
        "SELECT l.*, w.received_at, w.child_id, w.payload, w.parent_name FROM lead_sms l JOIN web_enquiries w ON w.id = l.enquiry_id
         WHERE l.status = 'pending' AND l.send_after <= ? ORDER BY l.id LIMIT 20",
        [ap_now()]
    ) as $q) {
        $f = Db::one('SELECT * FROM families WHERE id = ?', [(int) $q['family_id']]);
        $skip = null;
        if (!$f) {
            $skip = 'Family not found';
        } elseif (Db::value('SELECT 1 FROM calls WHERE family_id = ? AND called_at >= ? LIMIT 1', [(int) $f['id'], $q['received_at']])) {
            $skip = 'Already called';
        } elseif (Db::value("SELECT 1 FROM lead_sms WHERE family_id = ? AND status = 'sent' AND sent_at > ? LIMIT 1", [(int) $f['id'], date('Y-m-d H:i:s', strtotime('-7 days'))])) {
            $skip = 'Already texted this week';
        }
        $to = $f ? ap_mobile($f) : '';
        if ($skip === null && $to === '') {
            $skip = 'No mobile number';
        }
        if ($skip !== null) {
            Db::run("UPDATE lead_sms SET status = 'skipped', note = ? WHERE id = ?", [$skip, $q['id']]);
            $res['skipped']++;
            continue;
        }
        $body = ap_fit($tpl, ['parent' => ap_first($q['parent_name'] ?: $f['name']), 'child' => ap_child_first($q) ?: 'your child']);
        $r = sms_send([['to' => $to, 'body' => $body]]);
        if (!empty($r['ok'])) {
            Db::run("UPDATE lead_sms SET status = 'sent', sent_at = ?, phone = ?, body = ? WHERE id = ?", [ap_now(), $to, $body, $q['id']]);
            ap_note((int) $f['id'], 'Text sent (new enquiry reply) to ' . $to . ': "' . $body . '"');
            $res['sent']++;
        } else {
            Db::run("UPDATE lead_sms SET status = 'failed', note = ? WHERE id = ?", [mb_substr((string) ($r['error'] ?? 'send failed'), 0, 250), $q['id']]);
            $res['failed']++;
        }
    }
    return $res;
}

function ap_lead_cycle(): array
{
    if (!ap_on('lead')) {
        return [];
    }
    $q = ap_lead_queue();
    $s = ap_lead_send();
    return ($q || $s['sent'] || $s['failed']) ? ['queued' => $q] + $s : [];
}

/** Each enquiry in the last $days with how long it waited for its first call (counted from 8am for night ones). */
function ap_lead_speed(int $days = 30): array
{
    $rows = Db::all(
        "SELECT w.id, w.received_at, w.family_id, w.form_type, w.lead_type, f.name, f.phone, f.membership_status,
            (SELECT MIN(c.called_at) FROM calls c WHERE c.family_id = w.family_id AND c.called_at >= w.received_at) AS first_call,
            (SELECT l.sent_at FROM lead_sms l WHERE l.enquiry_id = w.id) AS texted_at
         FROM web_enquiries w JOIN families f ON f.id = w.family_id
         WHERE w.received_at >= ? AND w.outcome IN ('new_family','existing_family')
         ORDER BY w.received_at, w.id",
        [date('Y-m-d 00:00:00', strtotime('-' . $days . ' days'))]
    );
    $seen = [];
    $list = [];
    foreach ($rows as $r) {
        $key = $r['family_id'] . '|' . substr((string) $r['received_at'], 0, 10);
        if (isset($seen[$key])) {
            continue; // same family again that day: the first enquiry counts
        }
        $seen[$key] = true;
        $start = ap_lead_when((int) strtotime((string) $r['received_at']));
        $r['camp'] = ap_is_camp($r);
        $r['wait'] = $r['first_call'] ? max(0, (strtotime((string) $r['first_call']) - $start) / 60) : null;
        $r['waiting'] = !$r['first_call'] && $start < time() ? (time() - $start) / 60 : null;
        $list[] = $r;
    }
    $called = array_values(array_filter(array_column($list, 'wait'), fn ($w) => $w !== null));
    sort($called);
    $n = count($list);
    $median = $called ? $called[intdiv(count($called), 2)] : null;
    $within = fn (int $mins) => $n ? (int) round(100 * count(array_filter($called, fn ($w) => $w <= $mins)) / $n) : 0;
    $waiting = array_values(array_filter(array_reverse($list), fn ($r) => $r['waiting'] !== null
        && strtotime((string) $r['received_at']) > strtotime('-7 days')
        && stripos((string) $r['membership_status'], 'active member') !== 0 && strcasecmp((string) $r['membership_status'], 'TRIALIST') !== 0));
    return [
        'rows' => array_reverse($list),
        'stats' => ['n' => $n, 'called' => count($called), 'median' => $median, 'avg' => $called ? array_sum($called) / count($called) : null,
            'in15' => $within(15), 'in60' => $within(60), 'in24h' => $within(1440)],
        'waiting' => $waiting,
        'total' => count($waiting),
    ];
}

/* ---------- Direct Debit chase ---------- */

/** How each family pays, from their payment references/tags. */
function ap_payinfo(array $fids): array
{
    $fids = array_values(array_unique(array_filter(array_map('intval', $fids))));
    $out = [];
    foreach (array_chunk($fids, 500) as $chunk) {
        foreach (Db::all(
            "SELECT tg.related_id AS fid, t.name, t.kind FROM taggings tg JOIN tags t ON t.id = tg.tag_id
             WHERE tg.related_type = 'family' AND tg.related_id IN (" . implode(',', $chunk) . ')'
        ) as $t) {
            $fid = (int) $t['fid'];
            $name = trim((string) $t['name']);
            $kind = (string) ($t['kind'] ?? 'tag');
            $out[$fid] ??= ['ref' => false, 'rc' => false, 'cash' => false, 'ccv' => false, 'nobill' => false, 'declined' => false];
            if ($kind === 'dd' || ($kind !== 'tag' && preg_match('/^[A-H]?CS\s?C?\d{4,6}$/i', $name))) {
                $out[$fid]['ref'] = true;
            }
            if ($kind === 'rc') {
                $out[$fid]['rc'] = true;
            }
            if ($kind !== 'tag' && preg_match('/\bCASH\b/i', $name)) {
                $out[$fid]['cash'] = true;
            }
            if (stripos($name, 'CCV') !== false) {
                $out[$fid]['ccv'] = true;
            }
            if (stripos($name, 'DO NOT BILL') !== false) {
                $out[$fid]['nobill'] = true;
            }
            if (strcasecmp($name, 'CARD DECLINED') === 0) {
                $out[$fid]['declined'] = true;
            }
        }
    }
    return $out;
}

/** What each family owes on class invoices that Direct Debit would collect (not HSM). */
function ap_owed(array $fids): array
{
    $fids = array_values(array_unique(array_filter(array_map('intval', $fids))));
    $out = [];
    foreach (array_chunk($fids, 500) as $chunk) {
        foreach (Db::all(
            "SELECT i.family_id, SUM(i.total - i.paid_amount) AS owed FROM invoices i JOIN programmes p ON p.id = i.programme_id
             WHERE i.family_id IN (" . implode(',', $chunk) . ") AND i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0.004
               AND p.type = 'class' AND p.archived = 0 AND p.status IN ('live','pending') AND p.name REGEXP ? AND p.name NOT LIKE '%HSM%' AND p.name NOT LIKE '%HFSM%'
             GROUP BY i.family_id",
            [AP_REAL_CLASS]
        ) as $r) {
            $out[(int) $r['family_id']] = round((float) $r['owed'], 2);
        }
    }
    return $out;
}

/** Does this family pay some way other than Direct Debit, or already have a DD set up? */
function ap_not_dd(array $f, array $pay): bool
{
    return !empty($pay['ref']) || !empty($pay['rc']) || !empty($pay['cash']) || !empty($pay['ccv']) || !empty($pay['nobill'])
        || !empty($f['pays_card']) || stripos((string) $f['membership_status'], 'recurring card') !== false
        || strcasecmp((string) $f['dd_status'], 'DD') === 0;
}

/** Families to chase: a child has been to a paid class (after any trial), no DD reference, and money owed on a class. */
function ap_dd_candidates(): array
{
    $rows = Db::all(
        "SELECT f.id, f.name, f.legacy_id, f.phone, f.phone2, f.dd_status, f.pays_card, f.membership_status,
                MIN(s.session_date) AS first_class, GROUP_CONCAT(DISTINCT c.first_name ORDER BY c.first_name SEPARATOR '|') AS kids
         FROM families f
         JOIN children c ON c.family_id = f.id
         JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
         JOIN programmes p ON p.id = e.programme_id AND p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending')
              AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name REGEXP ?
         JOIN sessions s ON s.programme_id = e.programme_id AND s.session_date <= CURDATE()
              AND s.session_date >= COALESCE(e.joined_on, '2000-01-01') AND (e.trial_on IS NULL OR s.session_date > e.trial_on)
         JOIN attendance a ON a.session_id = s.id AND a.child_id = c.id AND a.attended = 1
         WHERE (f.dd_status IS NULL OR f.dd_status <> 'DD') AND f.legacy_id IS NOT NULL AND f.legacy_id > 0
         GROUP BY f.id, f.name, f.legacy_id, f.phone, f.phone2, f.dd_status, f.pays_card, f.membership_status",
        [AP_REAL_CLASS]
    );
    $fids = array_map('intval', array_column($rows, 'id'));
    $pay = ap_payinfo($fids);
    $owed = ap_owed($fids);
    $out = [];
    foreach ($rows as $r) {
        $fid = (int) $r['id'];
        if (ap_not_dd($r, $pay[$fid] ?? []) || ($owed[$fid] ?? 0) <= 0) {
            continue;
        }
        $kids = array_map(fn ($k) => ap_first($k, ''), array_filter(explode('|', (string) $r['kids'])));
        $r['kids'] = implode(' & ', array_filter($kids));
        $r['owed'] = $owed[$fid];
        $out[$fid] = $r;
    }
    return $out;
}

/** One pass of the chase: sends due texts (Mon-Sat 10am-6pm), hands over to a task after the third. */
function ap_dd_cycle(bool $force = false): array
{
    if (!ap_on('dd') && !$force) {
        return [];
    }
    $last = bk_get('ap_dd_last');
    if (!$force && $last !== '' && strtotime($last) > time() - 1800) {
        return [];
    }
    bk_set('ap_dd_last', ap_now());
    $res = ['new' => 0, 'sent' => 0, 'tasks' => 0, 'done' => 0, 'failed' => 0];
    $cands = ap_dd_candidates();
    $chase = [];
    foreach (Db::all('SELECT * FROM dd_chase') as $r) {
        $chase[(int) $r['family_id']] = $r;
    }
    foreach ($chase as $fid => $r) {
        if (!isset($cands[$fid]) && in_array($r['status'], ['active', 'task', 'no_mobile'], true)) {
            $f = Db::one('SELECT * FROM families WHERE id = ?', [$fid]);
            $why = $f && ap_not_dd($f, ap_payinfo([$fid])[$fid] ?? []) ? 'Direct Debit set up (or pays another way)' : 'Nothing left to collect / no longer in a class';
            Db::run("UPDATE dd_chase SET status = 'done', note = ?, updated_at = ? WHERE id = ?", [$why, ap_now(), $r['id']]);
            if ((int) $r['texts'] > 0 && $f) {
                ap_note($fid, 'Direct Debit chase texts stopped: ' . lcfirst($why) . '.');
            }
            $res['done']++;
        }
    }
    $window = (int) date('G') >= 10 && (int) date('G') < 18 && (int) date('N') <= 6 && sms_ready();
    $tpl = ap_tpl(AP_DD_TPL, AP_DD_DEFAULT);
    $sentNow = 0;
    foreach ($cands as $fid => $c) {
        $r = $chase[$fid] ?? null;
        if (!$r) {
            Db::insert('dd_chase', ['family_id' => $fid, 'status' => 'active', 'texts' => 0, 'first_seen' => ap_now(), 'next_after' => ap_now(),
                'owed' => $c['owed'], 'updated_at' => ap_now()]);
            $r = Db::one('SELECT * FROM dd_chase WHERE family_id = ?', [$fid]);
            $res['new']++;
        } elseif ($r['status'] === 'done') {
            Db::run("UPDATE dd_chase SET status = 'active', next_after = ?, note = NULL, updated_at = ? WHERE id = ?", [ap_now(), ap_now(), $r['id']]);
            $r['status'] = 'active';
            $r['next_after'] = ap_now();
        } else {
            Db::run('UPDATE dd_chase SET owed = ? WHERE id = ?', [$c['owed'], $r['id']]);
        }
        if ($r['status'] !== 'active' || !$window || $sentNow >= 40) {
            continue;
        }
        if ($r['next_after'] && strtotime((string) $r['next_after']) > time()) {
            continue;
        }
        $cs = 'CS' . (int) $c['legacy_id'];
        if ((int) $r['texts'] >= AP_DD_MAX) {
            $tid = Db::insert('tasks', ['title' => mb_substr('No Direct Debit after ' . AP_DD_MAX . ' texts: please call ' . $c['name'] . ' (' . $cs . ', ' . money($c['owed']) . ' to collect)', 0, 250),
                'board' => AP_DD_BOARD, 'due_on' => date('Y-m-d'), 'related_type' => 'family', 'related_id' => $fid]);
            Db::run("UPDATE dd_chase SET status = 'task', task_id = ?, updated_at = ? WHERE id = ?", [$tid, ap_now(), $r['id']]);
            ap_note($fid, 'No Direct Debit set up after ' . AP_DD_MAX . ' texts: task added for the team (' . AP_DD_BOARD . ').');
            $res['tasks']++;
            continue;
        }
        $to = ap_mobile($c);
        if ($to === '') {
            $tid = Db::insert('tasks', ['title' => mb_substr('No Direct Debit and no mobile to text: please call ' . $c['name'] . ' (' . $cs . ', ' . money($c['owed']) . ' to collect)', 0, 250),
                'board' => AP_DD_BOARD, 'due_on' => date('Y-m-d'), 'related_type' => 'family', 'related_id' => $fid]);
            Db::run("UPDATE dd_chase SET status = 'no_mobile', task_id = ?, updated_at = ? WHERE id = ?", [$tid, ap_now(), $r['id']]);
            $res['tasks']++;
            continue;
        }
        $body = ap_fit($tpl, ['parent' => ap_first($c['name']), 'child' => $c['kids'] ?: 'your child', 'link' => AP_DD_LINK . $cs, 'ref' => $cs], AP_DD_SHORT);
        $s = sms_send([['to' => $to, 'body' => $body]]);
        if (!empty($s['ok'])) {
            $n = (int) $r['texts'] + 1;
            Db::run('UPDATE dd_chase SET texts = ?, last_sent_at = ?, next_after = ?, note = NULL, updated_at = ? WHERE id = ?',
                [$n, ap_now(), date('Y-m-d H:i:s', strtotime('+7 days')), ap_now(), $r['id']]);
            ap_note($fid, 'Direct Debit chase text ' . $n . ' of ' . AP_DD_MAX . ' sent to ' . $to . ': "' . $body . '"');
            $res['sent']++;
            $sentNow++;
        } else {
            Db::run('UPDATE dd_chase SET next_after = ?, note = ?, updated_at = ? WHERE id = ?',
                [date('Y-m-d H:i:s', strtotime('+1 day')), mb_substr('Text failed: ' . (string) ($s['error'] ?? ''), 0, 250), ap_now(), $r['id']]);
            $res['failed']++;
        }
    }
    return ($res['new'] || $res['sent'] || $res['tasks'] || $res['done'] || $res['failed']) ? $res : [];
}

/* ---------- Status updates ---------- */

function ap_active_status(array $f, array $pay, array $statuses): string
{
    $suf = membership_suffix((string) $f['membership_status']);
    if (!empty($f['pays_card']) || !empty($pay['rc'])) {
        return 'Active Member / Recurring Card';
    }
    if (strcasecmp((string) $f['dd_status'], 'DD') === 0 || !empty($pay['ref'])) {
        return 'Active Member / Live DD';
    }
    if (stripos($suf, 'tots') !== false) {
        return 'Active Member / Tots';
    }
    if ($suf !== '' && in_array('Active Member / ' . $suf, $statuses, true)) {
        return 'Active Member / ' . $suf;
    }
    return 'Active Member / Non DD';
}

/** The status changes the three rules would make right now. */
function ap_status_changes(): array
{
    $statuses = customer_statuses();
    $ids = fn (string $sql, array $p = []) => array_flip(array_map('intval', array_column(Db::all($sql, $p), 'family_id')));
    $placeBase = "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
                  WHERE e.status = 'active' AND e.trial = 0 AND p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending')
                    AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name REGEXP ?";
    $paidPlace = $ids($placeBase . ' AND e.not_renewing = 0', [AP_REAL_CLASS]);
    $anyPlace = $ids($placeBase, [AP_REAL_CLASS]);
    $trial = $ids(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
         WHERE e.trial = 1 AND e.status = 'active' AND p.archived = 0 AND p.status IN ('live','pending')
           AND COALESCE(e.trial_on, DATE(e.created_at)) >= CURDATE() - INTERVAL 14 DAY
         UNION SELECT family_id FROM register_trials WHERE family_id IS NOT NULL AND session_date >= CURDATE() - INTERVAL 14 DAY
         UNION SELECT family_id FROM sales WHERE outcome = 'trial' AND family_id IS NOT NULL AND sale_date >= CURDATE() - INTERVAL 14 DAY"
    );
    $hadClass = $ids(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
         WHERE e.trial = 0 AND p.type = 'class' AND p.name REGEXP ? AND ((p.ends_on IS NOT NULL AND p.ends_on < CURDATE()) OR e.status = 'left')",
        [AP_REAL_CLASS]
    );
    $lapsing = $ids('SELECT DISTINCT family_id FROM family_lapses WHERE done_at IS NULL AND cancelled_at IS NULL');
    $paidLapse = $ids(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND p.archived = 0 AND p.status IN ('live','pending') AND p.name LIKE 'Paid Lapse%'"
    );
    $recentSale = $ids("SELECT DISTINCT family_id FROM sales WHERE outcome = 'converted' AND family_id IS NOT NULL AND sale_date >= CURDATE() - INTERVAL 21 DAY");
    $fams = Db::all(
        "SELECT id, name, membership_status, dd_status, pays_card FROM families
         WHERE membership_status IN ('New Enquiry','TRIALIST','Cold Enquiry') OR membership_status LIKE 'Lapsed%' OR membership_status LIKE 'Active Member%'"
    );
    $wantA = [];
    foreach ($fams as $f) {
        $st = (string) $f['membership_status'];
        if (isset($paidPlace[(int) $f['id']]) && (in_array($st, ['New Enquiry', 'TRIALIST'], true) || stripos($st, 'lapsed') === 0)) {
            $wantA[] = (int) $f['id'];
        }
    }
    $pay = ap_payinfo($wantA);
    $wantA = array_flip($wantA);
    $out = [];
    foreach ($fams as $f) {
        $fid = (int) $f['id'];
        $st = (string) $f['membership_status'];
        $to = null;
        if (isset($wantA[$fid])) {
            [$rule, $why, $to] = ['active', 'in a paid class place', ap_active_status($f, $pay[$fid] ?? [], $statuses)];
        } elseif (in_array($st, ['New Enquiry', 'Cold Enquiry'], true) && isset($trial[$fid])) {
            [$rule, $why, $to] = ['trialist', 'trial booked', 'TRIALIST'];
        } elseif (stripos($st, 'active member') === 0 && !isset($anyPlace[$fid]) && isset($hadClass[$fid]) && !isset($lapsing[$fid]) && !isset($paidLapse[$fid]) && !isset($recentSale[$fid])) {
            $suf = membership_suffix($st);
            $to = in_array('Lapsed Remarket / ' . $suf, $statuses, true) ? 'Lapsed Remarket / ' . $suf
                : (strcasecmp((string) $f['dd_status'], 'DD') === 0 ? 'Lapsed Remarket / Live DD' : 'Lapsed Remarket / Non DD');
            [$rule, $why] = ['lapsed', 'no classes left this term or next'];
        }
        if ($to !== null && strcasecmp($to, $st) !== 0) {
            $out[] = ['id' => $fid, 'name' => $f['name'], 'from' => $st, 'to' => $to, 'rule' => $rule, 'why' => $why];
        }
    }
    return $out;
}

function ap_status_apply(array $changes): int
{
    $n = 0;
    foreach ($changes as $c) {
        $now = (string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$c['id']]);
        if ($now !== $c['from']) {
            continue;
        }
        membership_set((int) $c['id'], $c['from'], $c['to'], $c['why']);
        Db::insert('status_auto_log', ['family_id' => $c['id'], 'from_status' => $c['from'], 'to_status' => $c['to'], 'rule' => $c['rule'], 'why' => $c['why']]);
        $n++;
    }
    return $n;
}

/** Once a day (after 6am): apply the rules. Stops if a run would change an unusual number of families. */
function ap_status_daily(): array
{
    if (!ap_on('status') || (int) date('G') < 6 || bk_get('ap_status_day') === date('Y-m-d')) {
        return [];
    }
    bk_set('ap_status_day', date('Y-m-d'));
    $ch = ap_status_changes();
    if (count($ch) > AP_STATUS_MAX) {
        bk_set('ap_last_error', date('Y-m-d H:i') . ' status: ' . count($ch) . ' changes wanted, more than ' . AP_STATUS_MAX . '. Nothing changed: check Reports > Autopilot.');
        return ['held' => count($ch)];
    }
    $n = ap_status_apply($ch);
    return $n ? ['changed' => $n] : [];
}

/** Everything, called by cron/autopilot.php every 5 minutes. */
function ap_cron(): array
{
    ap_tables();
    $out = [];
    $jobs = ['lead' => 'ap_lead_cycle', 'dd' => 'ap_dd_cycle', 'status' => 'ap_status_daily', 'weekly' => 'ap_weekly_maybe',
        'birthday' => 'bday_cycle', 'launch' => 'plaunch_cycle']; // launch: parent account launch email (controllers/portallaunch.php); birthday present email, once each morning from 9am when switched on (controllers/birthdaymail.php)
    foreach ($jobs as $k => $fn) {
        if (!function_exists($fn)) {
            continue;
        }
        try {
            $r = $fn();
            if ($r) {
                $out[$k] = $r;
            }
        } catch (Throwable $ex) {
            error_log("autopilot $k: " . $ex->getMessage());
            bk_set('ap_last_error', date('Y-m-d H:i') . " $k: " . mb_substr($ex->getMessage(), 0, 300));
        }
    }
    bk_set('ap_last_run', ap_now());
    return $out;
}
