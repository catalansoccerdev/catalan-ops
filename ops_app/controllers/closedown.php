<?php
declare(strict_types=1);

/*
 * Daily sales closedown (20 Oct 2026). Emailed to inbox@catalansoccer.com at 4pm (UK time) every day
 * by cron/sales_closedown.php, which runs hourly and only sends at 16:xx, once a day.
 * Preview and "send now": /reports/sales-closedown (admins).
 * Figures come from the Sales log (sales table): conversions = outcome 'converted',
 * Collected = paid_now, Invoice total = invoice_total.
 */

function closedown_setting(string $k, string $default = ''): string
{
    $v = Db::value('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null || $v === false ? $default : (string) $v;
}

function closedown_setting_set(string $k, string $v): void
{
    Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

/** Age group on 31 August of the current school year (Ninos 4–5, Super 6–7, Mini 8–9, Maestros 10+). */
function closedown_age_group(?string $dob, string $day): string
{
    if (!$dob) {
        return 'unknown';
    }
    $y = (int) date('Y', strtotime($day));
    $cut = (int) date('n', strtotime($day)) >= 9 ? "$y-08-31" : ($y - 1) . '-08-31';
    $age = (new DateTime($dob))->diff(new DateTime($cut))->y;
    return match (true) {
        $age <= 5 => '4-5',
        $age <= 7 => '6-7',
        $age <= 9 => '8-9',
        default => '10+',
    };
}

/** All the numbers for one day's closedown. */
function closedown_data(string $day): array
{
    $monday = date('Y-m-d', strtotime('monday this week', strtotime($day)));
    $sum = fn(string $from, string $to) => Db::one(
        "SELECT COUNT(*) AS n, COALESCE(SUM(paid_now), 0) AS collected, COALESCE(SUM(invoice_total), 0) AS invoiced
         FROM sales WHERE outcome = 'converted' AND sale_date BETWEEN ? AND ?",
        [$from, $to]
    );
    $ages = ['4-5' => 0, '6-7' => 0, '8-9' => 0, '10+' => 0, 'unknown' => 0];
    foreach (Db::all(
        "SELECT c.date_of_birth FROM sales s LEFT JOIN children c ON c.id = s.child_id
         WHERE s.outcome = 'converted' AND s.sale_date = ?",
        [$day]
    ) as $r) {
        $ages[closedown_age_group($r['date_of_birth'], $day)]++;
    }
    $classes = Db::one(
        "SELECT COUNT(*) AS classes, COALESCE(SUM(p.capacity), 0) AS spaces,
                COALESCE(SUM(x.kids), 0) AS kids,
                COALESCE(SUM(CASE WHEN p.capacity IS NULL THEN 0 ELSE GREATEST(CAST(p.capacity AS SIGNED) - CAST(x.kids AS SIGNED), 0) END), 0) AS free
         FROM programmes p
         JOIN (SELECT p2.id, (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p2.id AND e.status = 'active' AND e.trial = 0) AS kids
               FROM programmes p2) x ON x.id = p.id
         WHERE " . real_class_sql('p') // 29 Dec 2026: real classes only, not the Paid Lapse or other lists
    );
    // Trialists (23 Oct 2026): trials booked on the Sales log today / this week, and trial places due in today's classes
    $trials = $trialsDue = [];
    $trialsWeek = 0;
    try {
        $trials = Db::all(
            "SELECT s.child_name, s.parent_name, s.seller, COALESCE(p.name, s.class_label) AS cls,
                    (SELECT e.trial_on FROM enrolments e WHERE e.child_id = s.child_id AND e.programme_id = s.programme_id AND e.trial = 1 ORDER BY e.id DESC LIMIT 1) AS trial_on
             FROM sales s LEFT JOIN programmes p ON p.id = s.programme_id
             WHERE s.outcome = 'trial' AND s.sale_date = ? ORDER BY s.id",
            [$day]
        );
        $trialsWeek = (int) Db::value("SELECT COUNT(*) FROM sales WHERE outcome = 'trial' AND sale_date BETWEEN ? AND ?", [$monday, $day]);
        $trialsDue = Db::all(
            "SELECT c.first_name, c.last_name, f.name AS parent, p.name AS cls
             FROM enrolments e JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id JOIN programmes p ON p.id = e.programme_id
             WHERE e.trial = 1 AND e.status = 'active' AND e.trial_on = ? ORDER BY p.name, c.first_name",
            [$day]
        );
    } catch (Throwable $ex) {
        error_log('closedown trialists: ' . $ex->getMessage());
    }
    return [
        'trials' => $trials,
        'trials_week' => $trialsWeek,
        'trials_due' => $trialsDue,
        'day' => $day,
        'monday' => $monday,
        'today' => $sum($day, $day),
        'week' => $sum($monday, $day),
        'ages' => $ages,
        'classes' => $classes,
    ];
}

function closedown_text(array $d): string
{
    $m = fn($v) => '£' . number_format((float) $v, 2);
    $t = $d['today'];
    $w = $d['week'];
    $a = $d['ages'];
    $c = $d['classes'];
    $out = "SALES CLOSEDOWN - " . date('l j F Y', strtotime($d['day'])) . "\n\n"
        . "+ Today's Conversions: " . (int) $t['n'] . "\n"
        . "+ Collected: " . $m($t['collected']) . "\n"
        . "+ Invoice Total: " . $m($t['invoiced']) . "\n\n"
        . "Ages of today's new conversions\n"
        . "4-5s - " . $a['4-5'] . "\n"
        . "6-7s - " . $a['6-7'] . "\n"
        . "8-9s - " . $a['8-9'] . "\n"
        . "10+ - " . $a['10+'] . "\n"
        . ($a['unknown'] ? "No date of birth - " . $a['unknown'] . "\n" : '')
        . "\n+ Trialists booked today: " . count($d['trials'] ?? []) . "\n"
        . implode('', array_map(fn($r) => '  - ' . trim((string) $r['child_name']) . ($r['parent_name'] ? ' (' . trim((string) $r['parent_name']) . ')' : '')
            . ($r['cls'] ? ' - ' . $r['cls'] : '') . ($r['trial_on'] ? ' - trial ' . date('D j M', strtotime($r['trial_on'])) : '')
            . ($r['seller'] ? ' - booked by ' . $r['seller'] : '') . "\n", $d['trials'] ?? []))
        . "\nTrialists in today's classes: " . count($d['trials_due'] ?? []) . "\n"
        . implode('', array_map(fn($r) => '  - ' . trim($r['first_name'] . ' ' . $r['last_name']) . ($r['parent'] ? ' (' . $r['parent'] . ')' : '') . ' - ' . $r['cls'] . "\n", $d['trials_due'] ?? []))
        . "\nWeek Stats (" . date('D j M', strtotime($d['monday'])) . " to " . date('D j M', strtotime($d['day'])) . ")\n"
        . "Number Converted: " . (int) $w['n'] . "\n"
        . "Trialists booked: " . (int) ($d['trials_week'] ?? 0) . "\n"
        . "+ Collected: " . $m($w['collected']) . "\n"
        . "+ Invoice Total: " . $m($w['invoiced']) . "\n\n"
        . "Total kids in classes: " . (int) $c['kids'] . "\n"
        . "Total number of spaces in classes: " . (int) $c['spaces'] . " (" . (int) $c['free'] . " free) across " . (int) $c['classes'] . " live classes\n";
    return $out;
}

/** Send the closedown. Returns true when the mail was accepted. */
function closedown_send(string $day, bool $auto = false): bool
{
    $to = closedown_setting('closedown_to', 'inbox@catalansoccer.com');
    $from = closedown_setting('booking_from', 'bookings@catalansoccer.com');
    $subject = 'Sales Closedown - ' . date('D j M Y', strtotime($day));
    $headers = "From: Catalan Ops <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', closedown_text(closedown_data($day)), $headers, '-f' . $from);
    if ($ok) {
        closedown_setting_set('closedown_last_sent', $day);
        if ($auto) {
            closedown_setting_set('closedown_auto_sent', $day);
        }
    } else {
        error_log("sales closedown: mail to $to failed for $day");
    }
    return $ok;
}

/** GET /reports/sales-closedown — preview (any day) and send now. */
function report_sales_closedown(): void
{
    Auth::requireAdmin();
    $day = (string) input('day', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        $day = date('Y-m-d');
    }
    try {
        $text = closedown_text(closedown_data($day));
    } catch (Throwable $ex) {
        $text = 'ERROR: ' . $ex->getMessage() . ' @' . basename($ex->getFile()) . ':' . $ex->getLine();
    }
    render('reports/sales_closedown', [
        'day' => $day,
        'text' => $text,
        'to' => closedown_setting('closedown_to', 'inbox@catalansoccer.com'),
        'last' => closedown_setting('closedown_last_sent', ''),
        'title' => 'Sales closedown',
    ]);
}

/** POST /reports/sales-closedown — send it now. */
function report_sales_closedown_send(): void
{
    Auth::requireAdmin();
    $day = (string) input('day', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        $day = date('Y-m-d');
    }
    $to = trim((string) input('to', ''));
    if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        closedown_setting_set('closedown_to', $to);
    }
    if (closedown_send($day)) {
        flash('Sales closedown sent to ' . closedown_setting('closedown_to', 'inbox@catalansoccer.com') . '.');
    } else {
        flash('The email could not be sent.', 'bad');
    }
    redirect('/reports/sales-closedown?day=' . $day);
}
