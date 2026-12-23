<?php
declare(strict_types=1);

/*
 * Parent account launch email (23 Dec 2026, Matt): "get parent portal ready to roll out, introduction email to customers".
 * Matt's choices: sent from Ops with each family's own one-tap sign-in button; to class families (a place in a class
 * that's running or next) and camp families (a camp day in 2026, no class place), with a camps version for them.
 *   - Off until switched on (Admin → Parent account launch). Starts at the send time set there (default Mon 4 Jan
 *     2027, 9am), then the autopilot cron sends a batch every 5 minutes (default 40) until everyone has it.
 *   - Each email address on the family gets its own email and sign-in link (7 days; after that, the emailed code).
 *   - Once per address. A test goes to the logged-in staff member and doesn't count.
 * Table plaunch_sent (made on first use).
 */

const PLAUNCH_SUBJECT_CLASS = 'Your new Catalan parent account';
const PLAUNCH_TEXT_CLASS = <<<'TXT'
Hi {parent},

Happy New Year! We've made you your own Catalan parent account, so everything about {children}'s football is in one place.

{button}

Payments
A pill for each payment in your plan: green is paid, grey is still to come. You can also pay for things like 1-1s and kit by card.

Holiday camps
Book camp days for {children} and pay online. {next_camps}

Swaps
Ask to move to a different day or time, and we'll come back to you with a place.

Reports
{children}'s player report from their coach at the end of each term.

Cards and Shop
Open {children}'s Dream Team cards, and order kit and Mega Cards.

The button signs you straight in for the next 7 days. After that, sign in any time at catalansoccer.com/account with your email: we email you a code, no password needed. {both_parents}

Any questions, just reply to this email.

The Catalan Soccer Team
TXT;

const PLAUNCH_SUBJECT_CAMP = 'Book Catalan camps in your new parent account';
const PLAUNCH_TEXT_CAMP = <<<'TXT'
Hi {parent},

Happy New Year! You can now book Catalan holiday camps for {children} online, in your own parent account. Pick the days, add Early Kick-Off or Extra-Time Club, and pay by card.

{next_camps}

{button}

The button signs you straight in for the next 7 days. After that, sign in any time at catalansoccer.com/account with your email: we email you a code, no password needed. {both_parents}

Any questions, just reply to this email.

The Catalan Soccer Team
TXT;

function plaunch_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS plaunch_sent (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        email VARCHAR(190) NOT NULL,
        audience VARCHAR(8) NOT NULL,
        ok TINYINT(1) NOT NULL DEFAULT 0,
        error VARCHAR(190) NULL,
        test TINYINT(1) NOT NULL DEFAULT 0,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_fam_email (family_id, email, test), KEY k_sent (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function plaunch_cfg(): array
{
    $at = (string) bk_get('plaunch_at', '');
    return [
        'on' => bk_get('plaunch_on', '0') === '1',
        'at' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $at) ? $at : '2027-01-04 09:00',
        'batch' => max(5, min(200, (int) (bk_get('plaunch_batch', '') ?: 40))),
        'days' => 7,
        'class' => ['subject' => bk_get('plaunch_subject_class', '') ?: PLAUNCH_SUBJECT_CLASS, 'text' => bk_get('plaunch_text_class', '') ?: PLAUNCH_TEXT_CLASS],
        'camp' => ['subject' => bk_get('plaunch_subject_camp', '') ?: PLAUNCH_SUBJECT_CAMP, 'text' => bk_get('plaunch_text_camp', '') ?: PLAUNCH_TEXT_CAMP],
    ];
}

/** Families with a place in a class that's running or next (ends today or later). */
function plaunch_class_sql(): string
{
    return "SELECT DISTINCT c.family_id FROM children c JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
            JOIN programmes p ON p.id = e.programme_id AND p.type = 'class' AND p.status IN ('live', 'pending') AND p.archived = 0
                 AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name NOT LIKE 'Lapsed%' AND p.name NOT LIKE '%Paid Lapse%' AND p.name NOT LIKE 'New Members%'";
}

/**
 * Everyone to write to: one row per email address, with the family, audience (class|camp) and children's first names.
 * Camp families: a camp day since 1 Jan 2026 and no class place.
 */
function plaunch_recipients(): array
{
    plaunch_tables();
    $classSql = plaunch_class_sql();
    $out = [];
    $kids = [];
    foreach (Db::all("SELECT c.family_id, c.first_name FROM children c JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
                      JOIN programmes p ON p.id = e.programme_id AND p.type = 'class' AND p.status IN ('live', 'pending') AND p.archived = 0
                           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name NOT LIKE 'Lapsed%' AND p.name NOT LIKE '%Paid Lapse%' AND p.name NOT LIKE 'New Members%'
                      GROUP BY c.id, c.family_id, c.first_name ORDER BY c.date_of_birth DESC") as $k) {
        $kids['class'][(int) $k['family_id']][] = trim((string) $k['first_name']);
    }
    foreach (Db::all("SELECT b.family_id, c.first_name FROM camp_bookings b JOIN children c ON c.id = b.child_id
                      WHERE b.cancelled = 0 AND b.day >= '2026-01-01' AND b.family_id IS NOT NULL GROUP BY c.id, b.family_id, c.first_name") as $k) {
        $kids['camp'][(int) $k['family_id']][] = trim((string) $k['first_name']);
    }
    $fams = [
        'class' => Db::all("SELECT f.id, f.name, f.email, f.email2, f.legacy_id FROM families f WHERE f.id IN ($classSql) ORDER BY f.id"),
        'camp' => Db::all("SELECT f.id, f.name, f.email, f.email2, f.legacy_id FROM families f WHERE f.id IN (SELECT family_id FROM camp_bookings WHERE cancelled = 0 AND day >= '2026-01-01' AND family_id IS NOT NULL)
                           AND f.id NOT IN ($classSql) ORDER BY f.id"),
    ];
    foreach ($fams as $aud => $rows) {
        foreach ($rows as $f) {
            $names = array_values(array_unique(array_filter($kids[$aud][(int) $f['id']] ?? [])));
            $seen = [];
            foreach (['email', 'email2'] as $k) {
                $e = strtolower(trim((string) ($f[$k] ?? '')));
                if ($e === '' || isset($seen[$e]) || !filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $seen[$e] = true;
                $out[] = ['family_id' => (int) $f['id'], 'family' => (string) $f['name'], 'legacy_id' => $f['legacy_id'], 'email' => $e, 'audience' => $aud,
                    'children' => $names, 'second' => count($seen) > 1 || ($k === 'email' && trim((string) $f['email2']) !== '')];
            }
        }
    }
    return $out;
}

/** Recipients not sent yet (real sends only). */
function plaunch_todo(?array $all = null): array
{
    $sent = [];
    foreach (Db::all('SELECT family_id, email FROM plaunch_sent WHERE test = 0 AND ok = 1') as $s) {
        $sent[$s['family_id'] . '|' . $s['email']] = true;
    }
    return array_values(array_filter($all ?? plaunch_recipients(), fn ($r) => !isset($sent[$r['family_id'] . '|' . $r['email']])));
}

/** "February Half Term Camp: Mon 15 to Fri 19 February" for the camps coming up (up to two). */
function plaunch_next_camps(): string
{
    $parts = [];
    try {
        foreach (Db::all("SELECT c.title, MIN(w.week_start) a, MAX(w.week_start) b FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
                          GROUP BY c.id, c.title HAVING MAX(w.week_start) >= CURDATE() ORDER BY a LIMIT 2") as $c) {
            $from = strtotime($c['a']);
            $to = strtotime($c['b'] . ' +4 days');
            $title = trim(preg_replace('/\s*20\d\d\s*$/', '', (string) $c['title'])) ?: 'Holiday camp';
            $parts[] = $title . ' (' . date('D j', $from) . (date('m', $from) === date('m', $to) ? '' : ' ' . date('F', $from)) . ' to ' . date('D j F', $to) . ')';
        }
    } catch (Throwable $e) {
        return '';
    }
    if (!$parts) {
        return '';
    }
    return 'Coming up: ' . implode(' and ', $parts) . '.';
}

function plaunch_names(array $names): string
{
    if (!$names) {
        return 'your child';
    }
    $last = array_pop($names);
    return $names ? implode(', ', $names) . ' and ' . $last : $last;
}

/** Subject, plain text and HTML for one recipient. */
function plaunch_compose(array $r, array $cfg, string $link): array
{
    $aud = $r['audience'] === 'camp' ? 'camp' : 'class';
    $children = plaunch_names($r['children']);
    $vars = [
        '{parent}' => (function_exists('portal_first_name') ? portal_first_name((string) $r['family']) : '') ?: 'there',
        '{children}' => $children, '{next_camps}' => plaunch_next_camps(),
        '{both_parents}' => $r['second'] ? 'Both parents can sign in, each with their own email.' : 'If another parent or carer wants to sign in too, reply with their email and we\'ll add it.',
    ];
    // "Leo's" works; for "Leo and Mia's" too. A name ending in s gets just an apostrophe.
    $vars["{children}'s"] = preg_match('/s$/i', $children) ? $children . "'" : $children . "'s";
    $subject = strtr($cfg[$aud]['subject'], $vars);
    $tpl = strtr($cfg[$aud]['text'], $vars);
    $label = $aud === 'camp' ? 'Book camp days' : 'Open my account';
    $text = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace('{button}', "$label: $link", $tpl))) . "\n";
    $esc = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $button = '<p style="text-align:center;margin:22px 0"><a href="' . $esc($link) . '" style="background:#c8102e;color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 28px;border-radius:999px;display:inline-block;font-size:16px">' . $esc($label) . '</a></p>';
    $html = '';
    foreach (preg_split("/\n\s*\n/", trim($tpl)) as $para) {
        $para = trim($para);
        if ($para === '{button}') {
            $html .= $button;
            continue;
        }
        if ($para === '') {
            continue;
        }
        $lines = explode("\n", $para);
        if (count($lines) > 1 && mb_strlen($lines[0]) < 40 && !preg_match('/[.!?:,]$/', $lines[0])) {
            $html .= '<h2 style="font-size:16px;margin:18px 0 2px;color:#111">' . $esc(array_shift($lines)) . '</h2>';
        }
        $body = $esc(implode("\n", $lines));
        if (str_contains($body, '{button}')) {
            $body = str_replace('{button}', '', $body);
            $html .= '<p style="margin:0 0 12px;line-height:1.5">' . nl2br($body, false) . '</p>' . $button;
            continue;
        }
        $html .= '<p style="margin:0 0 12px;line-height:1.5">' . nl2br($body, false) . '</p>';
    }
    $html = '<!doctype html><html><body style="margin:0;background:#f4f4f6;font-family:Arial,Helvetica,sans-serif;color:#222">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:16px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden">'
        . '<tr><td style="background:#111;color:#fff;padding:14px 20px;font-weight:bold;letter-spacing:.5px">CATALAN SOCCER <span style="color:#f7c600">·</span> <span style="font-weight:normal">Your parent account</span></td></tr>'
        . '<tr><td style="padding:20px 22px 8px;font-size:15px">' . $html . '</td></tr>'
        . '<tr><td style="padding:12px 22px 18px;font-size:12px;color:#888;border-top:1px solid #eee">Catalan Soccer · Redcote Lane, Kirkstall, Leeds LS4 2AW · 07378 342588 · inbox@catalansoccer.com</td></tr>'
        . '</table></td></tr></table></body></html>';
    return [$subject, $text, $html];
}

/** Sends to one recipient and records it. $testTo sends the same email to a staff member instead. */
function plaunch_send(array $r, array $cfg, ?string $testTo = null): bool
{
    plaunch_tables();
    $to = $testTo ?? $r['email'];
    $page = $r['audience'] === 'camp' ? '?to=camps' : '';
    $link = $testTo ? PORTAL_SITE . '/account/' . ($page ? 'camps' : '') : portal_link((int) $r['family_id'], $r['email'], 24 * $cfg['days']) . $page;
    [$subject, $text, $html] = plaunch_compose($r, $cfg, $link);
    if ($testTo) {
        $subject = '[Test] ' . $subject;
    }
    $ok = bday_mail($to, $subject, $text, $html);
    try {
        Db::run('INSERT INTO plaunch_sent (family_id, email, audience, ok, error, test) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE ok = VALUES(ok), error = VALUES(error), sent_at = NOW()',
            [(int) $r['family_id'], $testTo ? $testTo : $r['email'], $r['audience'], $ok ? 1 : 0, $ok ? null : 'mail() refused it', $testTo ? 1 : 0]);
    } catch (Throwable $e) {
        error_log('parent account launch log: ' . $e->getMessage());
    }
    if ($ok && !$testTo) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $r['family_id'], 'user_id' => null, 'author_name' => 'Ops',
            'body' => mb_substr("Email sent to $to: $subject\n\n" . str_replace($link, '[their sign-in link]', $text), 0, 4000)]);
    }
    return $ok;
}

/** Autopilot job: from the send time, a batch every run until everyone has it. */
function plaunch_cycle(): ?array
{
    plaunch_tables();
    $cfg = plaunch_cfg();
    if (!$cfg['on'] || date('Y-m-d H:i') < $cfg['at'] || bk_get('plaunch_done_at', '') !== '') {
        return null;
    }
    $todo = plaunch_todo();
    $held = 0;
    if (plaunch_next_camps() === '') {
        // No camp coming up in Ops yet: the camps version would open an empty Camps tab, so camp families wait
        $held = count(array_filter($todo, fn ($r) => $r['audience'] === 'camp'));
        $todo = array_values(array_filter($todo, fn ($r) => $r['audience'] !== 'camp'));
    }
    if (!$todo) {
        if (!$held) {
            bk_set('plaunch_done_at', date('Y-m-d H:i'));
        }
        return null;
    }
    $sent = $failed = 0;
    foreach (array_slice($todo, 0, $cfg['batch']) as $r) {
        try {
            plaunch_send($r, $cfg) ? $sent++ : $failed++;
        } catch (Throwable $e) {
            error_log('parent account launch: ' . $e->getMessage());
            $failed++;
        }
    }
    bk_set('plaunch_last_run', date('Y-m-d H:i') . " sent $sent" . ($failed ? ", $failed failed" : ''));
    return ['sent' => $sent, 'failed' => $failed];
}

/** Families signed in to the parent account (or cards) since a time: a used sign-in code or link. */
function plaunch_signed_in_since(string $since): array
{
    return array_flip(array_map('intval', array_column(Db::all('SELECT DISTINCT family_id FROM dt_login_codes WHERE used_at >= ?', [$since]), 'family_id')));
}

/* ---------------------------------------------------------------- pages */

/** GET /admin/parent-launch */
function plaunch_admin(): void
{
    Auth::requireAdmin();
    plaunch_tables();
    $cfg = plaunch_cfg();
    $all = plaunch_recipients();
    $todo = plaunch_todo($all);
    $by = fn (array $rows, string $aud) => count(array_filter($rows, fn ($r) => $r['audience'] === $aud));
    $famCount = fn (array $rows, string $aud) => count(array_unique(array_column(array_filter($rows, fn ($r) => $r['audience'] === $aud), 'family_id')));
    $sentRows = Db::all('SELECT audience, ok, COUNT(*) n, MIN(sent_at) first FROM plaunch_sent WHERE test = 0 GROUP BY audience, ok');
    $firstSent = min(array_merge(['9999'], array_column($sentRows, 'first')));
    $samples = [];
    foreach (['class', 'camp'] as $aud) {
        foreach ($all as $r) {
            if ($r['audience'] === $aud && count($r['children']) > 0) {
                $samples[$aud] = $r;
                break;
            }
        }
    }
    $previews = [];
    foreach ($samples as $aud => $r) {
        $previews[$aud] = plaunch_compose($r, $cfg, PORTAL_SITE . '/account/' . ($aud === 'camp' ? 'camps' : ''));
    }
    $uptake = null;
    if ($firstSent !== '9999') {
        $in = plaunch_signed_in_since($firstSent);
        $fams = array_unique(array_column(Db::all('SELECT DISTINCT family_id FROM plaunch_sent WHERE test = 0 AND ok = 1'), 'family_id'));
        $uptake = ['sent' => count($fams), 'in' => count(array_filter($fams, fn ($f) => isset($in[(int) $f])))];
    }
    render('admin/parent_launch', ['title' => 'Parent account launch', 'cfg' => $cfg, 'samples' => $samples, 'previews' => $previews, 'nextCamps' => plaunch_next_camps(),
        'counts' => ['class' => [$famCount($all, 'class'), $by($all, 'class'), $by($todo, 'class')], 'camp' => [$famCount($all, 'camp'), $by($all, 'camp'), $by($todo, 'camp')]],
        'sentRows' => $sentRows, 'uptake' => $uptake, 'lastRun' => bk_get('plaunch_last_run', ''), 'doneAt' => bk_get('plaunch_done_at', ''),
        'testSent' => Db::all('SELECT email, audience, ok, sent_at FROM plaunch_sent WHERE test = 1 ORDER BY sent_at DESC LIMIT 5')]);
}

/** POST /admin/parent-launch: switch, send time, batch size and wording. */
function plaunch_admin_save(): void
{
    Auth::requireAdmin();
    if (!Auth::isFull()) {
        flash('Only Ben, Matt or Shelley can change the launch email.', 'bad');
        redirect('/admin/parent-launch');
    }
    $was = plaunch_cfg()['on'];
    $at = trim(str_replace('T', ' ', (string) input('at', '')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $at)) {
        flash('Give the send time as a date and time.', 'bad');
        redirect('/admin/parent-launch');
    }
    bk_set('plaunch_at', $at);
    bk_set('plaunch_on', input('on') ? '1' : '0');
    bk_set('plaunch_batch', (string) max(5, min(200, (int) input('batch', 40))));
    foreach (['class', 'camp'] as $aud) {
        $sub = trim((string) input('subject_' . $aud, ''));
        $txt = trim(str_replace("\r", '', (string) ($_POST['text_' . $aud] ?? '')));
        $defS = $aud === 'class' ? PLAUNCH_SUBJECT_CLASS : PLAUNCH_SUBJECT_CAMP;
        $defT = $aud === 'class' ? PLAUNCH_TEXT_CLASS : PLAUNCH_TEXT_CAMP;
        bk_set('plaunch_subject_' . $aud, $sub === $defS ? '' : mb_substr($sub, 0, 150));
        bk_set('plaunch_text_' . $aud, $txt === trim($defT) ? '' : mb_substr($txt, 0, 6000));
    }
    $on = input('on') ? true : false;
    audit('plaunch_settings', null, null, ['on' => $on, 'at' => $at]);
    flash($on && !$was ? 'Switched on: the launch email starts at ' . date('D j M, g.ia', strtotime($at)) . ', ' . (int) input('batch', 40) . ' every 5 minutes.' : ($was && !$on ? 'Switched off: nothing more will be sent.' : 'Saved.'));
    redirect('/admin/parent-launch');
}

/** POST /admin/parent-launch/test: both versions to the logged-in staff member. */
function plaunch_admin_test(): void
{
    Auth::requireAdmin();
    $me = strtolower(trim((string) (Auth::user()['email'] ?? '')));
    if (!filter_var($me, FILTER_VALIDATE_EMAIL)) {
        flash('Your Ops login has no email address to send the test to.', 'bad');
        redirect('/admin/parent-launch');
    }
    $cfg = plaunch_cfg();
    $done = [];
    foreach (['class', 'camp'] as $aud) {
        foreach (plaunch_recipients() as $r) {
            if ($r['audience'] === $aud && $r['children']) {
                if (plaunch_send($r, $cfg, $me)) {
                    $done[] = $aud === 'class' ? 'class families' : 'camp families';
                }
                break;
            }
        }
    }
    flash($done ? 'Sent to ' . $me . ': the ' . implode(' and ', $done) . ' version' . (count($done) > 1 ? 's' : '') . '.' : 'The test didn\'t send.', $done ? 'ok' : 'bad');
    redirect('/admin/parent-launch');
}

/** GET /admin/parent-launch/not-signed-in.csv: families sent the email who haven't signed in yet (for the reminder text). */
function plaunch_admin_csv(): void
{
    Auth::requireAdmin();
    plaunch_tables();
    $first = (string) Db::value('SELECT MIN(sent_at) FROM plaunch_sent WHERE test = 0 AND ok = 1');
    $in = $first !== '' ? plaunch_signed_in_since($first) : [];
    $rows = Db::all("SELECT f.id, f.legacy_id, f.name, f.phone, f.phone2, MIN(s.audience) audience FROM plaunch_sent s JOIN families f ON f.id = s.family_id
                     WHERE s.test = 0 AND s.ok = 1 GROUP BY f.id, f.legacy_id, f.name, f.phone, f.phone2 ORDER BY f.name");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="parent-account-not-signed-in-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['CS', 'Name', 'Mobile', 'Other phone', 'Email went to']);
    foreach ($rows as $r) {
        if (!isset($in[(int) $r['id']])) {
            fputcsv($out, [$r['legacy_id'] ? 'CS' . $r['legacy_id'] : '', csv_safe($r['name']), csv_safe((string) $r['phone']), csv_safe((string) $r['phone2']), $r['audience'] === 'camp' ? 'Camp families' : 'Class families']);
        }
    }
    fclose($out);
    exit;
}

/** For the nightly check: counts only. */
function plaunch_health(): string
{
    plaunch_tables();
    $cfg = plaunch_cfg();
    $all = plaunch_recipients();
    $todo = plaunch_todo($all);
    $sent = (int) Db::value('SELECT COUNT(*) FROM plaunch_sent WHERE test = 0 AND ok = 1');
    $bad = (int) Db::value('SELECT COUNT(*) FROM plaunch_sent WHERE test = 0 AND ok = 0');
    $first = (string) Db::value('SELECT MIN(sent_at) FROM plaunch_sent WHERE test = 0 AND ok = 1');
    $in = $first !== '' ? count(array_intersect_key(plaunch_signed_in_since($first), array_flip(array_map('intval', array_column(Db::all('SELECT DISTINCT family_id FROM plaunch_sent WHERE test = 0 AND ok = 1'), 'family_id'))))) : 0;
    return '  ' . ($cfg['on'] ? 'On from ' . $cfg['at'] : 'Off') . '. Addresses: ' . count($all) . ' (class ' . count(array_filter($all, fn ($r) => $r['audience'] === 'class')) . ', camp ' . count(array_filter($all, fn ($r) => $r['audience'] === 'camp')) . ')'
        . ', sent ' . $sent . ($bad ? ", $bad didn't send" : '') . ', still to go ' . count($todo) . '. Families signed in since the first one went: ' . $in . '.';
}
