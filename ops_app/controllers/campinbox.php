<?php
declare(strict_types=1);

/*
 * Camp booking emails (25 Oct 2026). Every 15 minutes (cron/dd_mail.php) Ops reads new camp emails and website camp forms
 * in inbox@ and books them into the OLD Camp CRM (not Ops — Ops camps aren't live yet):
 *   - clear-cut requests are booked automatically: parent found in the Camp CRM, the child named (or their only child),
 *     camp days clear (Monday / 26th / 27th-29th / full week), one set of hours (10-3, 9am drop-off, 5pm pick-up)
 *   - anything else goes on Admin → Camp emails as "to check" with a one-click Book button: cancellations, changes,
 *     different hours on different days, "and/or", a child not in the CRM, an unknown parent, today's date, etc.
 *   - website forms the CRM already booked are just checked (missing days are booked)
 * Bookings go in like the CRM's own: unpaid, cash. Every automatic booking can be undone from the page.
 */

function campmail_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS camp_email_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        msg_key VARCHAR(190) NOT NULL,
        received_at DATETIME NULL,
        from_addr VARCHAR(190) NULL,
        from_name VARCHAR(190) NULL,
        subject VARCHAR(255) NULL,
        body TEXT NULL,
        crm_customer INT UNSIGNED NULL,
        crm_name VARCHAR(190) NULL,
        proposal TEXT NULL,
        status VARCHAR(20) NOT NULL,
        reason VARCHAR(255) NULL,
        booked TEXT NULL,
        handled_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_campmail_key (msg_key),
        INDEX idx_campmail_status (status, received_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Days camp runs (from the Camp CRM's bookings), today onwards. */
function campmail_camp_days(): array
{
    static $days = null;
    if ($days === null) {
        $db = camp_db();
        $from = strtotime(date('Y-m-d') . ' 00:00:00 UTC');
        $st = $db->prepare('SELECT bdate FROM camps_bookings WHERE bdate >= ? AND bdate < ? AND flag <> 1');
        $st->execute([$from, $from + 150 * 86400]);
        $n = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $d = gmdate('Y-m-d', (int) $t);
            $n[$d] = ($n[$d] ?? 0) + 1;
        }
        // Closed days (full or not running) are never auto-booked (30 Nov 2026, see campclose.php).
        $cl = $db->prepare('SELECT closeddate FROM camps_closed_dates WHERE closeddate >= ? AND closeddate < ?');
        $cl->execute([$from, $from + 150 * 86400]);
        $shut = [];
        foreach ($cl->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $shut[gmdate('Y-m-d', (int) $t)] = true;
        }
        $days = array_values(array_filter(array_keys(array_filter($n, fn($c) => $c >= 3)), fn($d) => !isset($shut[$d])));
        sort($days);
    }
    return $days;
}

/** The camp week the email is about: camp days within 10 days of it. */
function campmail_window(string $received): array
{
    $base = substr($received, 0, 10);
    $end = date('Y-m-d', strtotime("$base +10 days"));
    return array_values(array_filter(campmail_camp_days(), fn($d) => $d >= $base && $d <= $end));
}

/** Camp CRM customer for an email address / phone / Ops family. */
function campmail_customer(string $email, string $phone = '', string $name = ''): ?array
{
    $db = camp_db();
    if ($email !== '') {
        $st = $db->prepare('SELECT idx, name FROM customers WHERE LOWER(TRIM(email)) = ? OR LOWER(TRIM(email2)) = ? ORDER BY idx DESC LIMIT 1');
        $st->execute([strtolower(trim($email)), strtolower(trim($email))]);
        if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
            return $c;
        }
        $fid = (int) Db::value('SELECT id FROM families WHERE LOWER(TRIM(email)) = ? OR LOWER(TRIM(email2)) = ? LIMIT 1', [strtolower(trim($email)), strtolower(trim($email))]);
        if ($fid) {
            $legacy = (int) Db::value('SELECT legacy_id FROM camp_customer_map WHERE family_id = ? ORDER BY legacy_id DESC LIMIT 1', [$fid]);
            if ($legacy) {
                $st = $db->prepare('SELECT idx, name FROM customers WHERE idx = ?');
                $st->execute([$legacy]);
                if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
                    return $c;
                }
            }
        }
    }
    $p = substr(preg_replace('/\D/', '', $phone), -10);
    if (strlen($p) === 10) {
        $st = $db->prepare("SELECT idx, name FROM customers WHERE RIGHT(REPLACE(REPLACE(mobile, ' ', ''), '+44', '0'), 10) = ? OR RIGHT(REPLACE(telephone, ' ', ''), 10) = ? ORDER BY idx DESC LIMIT 1");
        $st->execute([$p, $p]);
        if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
            return $c;
        }
    }
    $name = trim(preg_replace('/\(from database\)|\s+/i', ' ', $name));
    if (mb_strlen($name) > 4 && str_contains($name, ' ')) {
        $st = $db->prepare('SELECT idx, name FROM customers WHERE TRIM(name) = ?');
        $st->execute([$name]);
        $all = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($all) === 1) {
            return $all[0];
        }
    }
    return null;
}

function campmail_players(int $customer): array
{
    $st = camp_db()->prepare('SELECT idx, firstname, lastname FROM players WHERE guardian = ? ORDER BY idx');
    $st->execute([$customer]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Booked days for a player: [Y-m-d => row] (not cancelled). */
function campmail_booked(int $player, array $days): array
{
    if (!$days) {
        return [];
    }
    $st = camp_db()->prepare('SELECT idx, bdate, addon_am, addon_pm FROM camps_bookings WHERE player = ? AND flag <> 1 AND bdate BETWEEN ? AND ?');
    $st->execute([$player, strtotime(min($days) . ' 00:00:00 UTC'), strtotime(max($days) . ' 23:59:59 UTC')]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[gmdate('Y-m-d', (int) $r['bdate'])] = $r;
    }
    return $out;
}

/** Hours asked for: ['am' => 0/1, 'pm' => 0/1, 'given' => bool] or null when different hours are mixed in. */
function campmail_hours(string $t): ?array
{
    $t = strtolower(str_replace(['–', '—'], '-', $t));
    $n = '(?::00|\\.00)?\\s*(?:am|pm)?';
    $sep = '\\s*(?:-|to|till|until|til)\\s*';
    $specs = [];
    foreach (['ap' => "9{$n}{$sep}5{$n}", 'p' => "10{$n}{$sep}5{$n}", 'a' => "9{$n}{$sep}3{$n}", 's' => "10{$n}{$sep}3{$n}"] as $k => $re) {
        if (preg_match('/\\b' . $re . '(?![\\d:])/', $t)) {
            $specs[$k] = true;
        }
    }
    if (preg_match('/standard (hours|times|day)|normal (hours|times)/', $t)) {
        $specs['s'] = true;
    }
    if (!$specs) {
        $early = (bool) preg_match('/early (kick|drop|start|and late|& late)|drop(ping)? (him |her |them )?off at 9|\\b9 ?am\\b|from 9\\b/', $t);
        $late = (bool) preg_match('/extra time|late pick|pick(ing)? (him |her |them )?up at 5|\\b5 ?pm\\b|till 5|until 5|full days?\\b/', $t);
        if ($early || $late) {
            $specs[($early ? 'a' : '') . ($late ? 'p' : '')] = true;
        }
    }
    if (count($specs) > 1) {
        return null; // e.g. "Mon 10-5 and Fri 10-3"
    }
    $k = (string) (array_key_first($specs) ?? '');
    return ['am' => str_contains($k, 'a') ? 1 : 0, 'pm' => str_contains($k, 'p') ? 1 : 0, 'given' => $k !== ''];
}

/** Camp days asked for, from weekday names, dates and "full week". [days, problem] */
function campmail_days(string $t, array $window): array
{
    $t = strtolower(str_replace(['–', '—'], '-', $t));
    if (!$window) {
        return [[], 'no camp running in the next 10 days'];
    }
    if (preg_match('/(book|booking|for|attend)[^.]{0,40}(full week|whole week|all week|every day|all (five|5) days)/', $t)) {
        return [$window, null];
    }
    if (preg_match('/mon(day)?\s*(-|to|till)\s*fri(day)?|full week|whole week|all week/', $t)) {
        return [[], 'says Monday to Friday / full week, check what they mean'];
    }
    $days = [];
    $map = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5];
    if (preg_match_all('/\b(mon|tue|wed|thu|fri)(day|s|sday|nesday|rsday|rs)?\b/', $t, $m)) {
        foreach ($m[1] as $w) {
            $hits = array_values(array_filter($window, fn($d) => (int) date('N', strtotime($d)) === $map[$w]));
            if (count($hits) > 1) {
                return [[], 'more than one ' . ucfirst($w) . ' in the camp'];
            }
            if ($hits) {
                $days[$hits[0]] = true;
            }
        }
    }
    $byDom = [];
    foreach ($window as $d) {
        $byDom[(int) substr($d, 8, 2)] = $d;
    }
    if (preg_match_all('/\b(\d{1,2})(?:st|nd|rd|th)?\s*(?:-|to|till)\s*(\d{1,2})(?:st|nd|rd|th)\b/', $t, $m, PREG_SET_ORDER)) {
        foreach ($m as $r) {
            for ($i = (int) $r[1]; $i <= (int) $r[2] && $i - (int) $r[1] < 7; $i++) {
                if (isset($byDom[$i])) {
                    $days[$byDom[$i]] = true;
                }
            }
        }
    }
    if (preg_match_all('/\b(\d{1,2})(?:st|nd|rd|th|[\/.]1[0-2](?:[\/.]\d{2,4})?)\b/', $t, $m)) {
        foreach ($m[1] as $dom) {
            if (isset($byDom[(int) $dom])) {
                $days[$byDom[(int) $dom]] = true;
            }
        }
    }
    $days = array_keys($days);
    sort($days);
    return [$days, $days ? null : 'no days found'];
}

/** A website camp form: [email, phone, players[], [day => [am,pm]], auto-processed] or null. */
function campmail_form(string $text): ?array
{
    if (!preg_match('/CAMP BOOKING|Interest:\s*Camps/i', $text)) {
        return null;
    }
    $email = preg_match('/^\s*(?:Customer )?Email:\s*([^\s<]+@[^\s>]+)/mi', $text, $m) ? strtolower(trim($m[1], '.')) : '';
    $phone = preg_match('/^\s*(?:Customer )?Telephone:\s*([+\d ][\d ]{9,})/mi', $text, $m) ? $m[1] : '';
    $players = [];
    if (preg_match_all('/Player #\d+\s*\n\s*([^\n]+)/i', $text, $m) || preg_match_all('/^\s*#\d+\s*([^\n#]+)/m', $text, $m)) {
        $players = array_values(array_unique(array_map(fn($x) => trim(preg_replace('/\s+/', ' ', $x)), $m[1])));
    }
    $name = preg_match('/^\s*(?:Customer )?Name:\s*([^\n]+)/mi', $text, $mm) ? trim($mm[1]) : '';
    $dates = [];
    if (preg_match_all('#\b(?:Mon|Tue|Wed|Thu|Fri)\w*\s+(\d{2})/(\d{2})/(\d{4})\s*\|?\s*([^\n]*)#i', $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $r) {
            $d = "$r[3]-$r[2]-$r[1]";
            $dates[$d] = [preg_match('/\b9\s*am/i', $r[4]) ? 1 : 0, preg_match('/\b5\s*pm/i', $r[4]) ? 1 : 0];
        }
    }
    return ['email' => $email, 'phone' => $phone, 'name' => $name, 'players' => $players, 'dates' => $dates, 'auto' => (bool) preg_match('/auto-processed/i', $text)];
}

/**
 * Work out what an email is asking for. Returns ['status' => book|check|ignore|already, 'reason', 'customer', 'items' => [[player, name, day, am, pm]]].
 */
function campmail_understand(array $e): array
{
    $text = $e['text'];
    $s = $e['subject'] . "\n" . $text;
    $res = ['status' => 'ignore', 'reason' => '', 'customer' => null, 'items' => []];
    $window = campmail_window($e['received'] ?: date('Y-m-d H:i:s'));
    $form = campmail_form($text);
    if ($form) {
        $cust = campmail_customer($form['email'] ?: $e['from_addr'], $form['phone'], $form['name']);
        $res['customer'] = $cust;
        if (!$form['dates']) {
            return ['status' => 'check', 'reason' => 'website form with no dates'] + $res;
        }
        if (!$cust) {
            return ['status' => 'check', 'reason' => 'parent not in the Camp CRM'] + $res;
        }
        $players = campmail_players((int) $cust['idx']);
        $items = [];
        foreach ($form['players'] ?: [''] as $pn) {
            $hit = array_values(array_filter($players, fn($p) => strcasecmp(trim($p['firstname'] . ' ' . $p['lastname']), $pn) === 0
                || ($pn !== '' && stripos($pn, trim((string) $p['firstname'])) === 0 && stripos($pn, trim((string) $p['lastname'])) !== false)));
            if (!$hit && $pn !== '' && !str_contains($pn, ' ')) {
                $hit = array_values(array_filter($players, fn($p) => strcasecmp(trim((string) $p['firstname']), $pn) === 0));
            }
            if (count($hit) !== 1) {
                return ['status' => 'check', 'reason' => 'child "' . $pn . '" not found on the CRM account'] + $res;
            }
            foreach ($form['dates'] as $d => [$am, $pm]) {
                $items[] = ['player' => (int) $hit[0]['idx'], 'name' => trim($hit[0]['firstname'] . ' ' . $hit[0]['lastname']), 'day' => $d, 'am' => $am, 'pm' => $pm];
            }
        }
        return campmail_finish($res, $items, $form['auto'] ? 'website form (already booked by the CRM)' : 'website form');
    }
    // A plain email: drop the quoted email underneath ("On Thu, 22 Oct ... wrote:")
    $text = (string) preg_split('/\n\s*(On (Mon|Tue|Wed|Thu|Fri|Sat|Sun|\d)[^\n]{0,140}(\n[^\n]{0,140})?wrote:|-{2,}\s*Original Message|From: [^\n]*\n)/i', "\n" . $text)[0];
    $s = $e['subject'] . "\n" . $text;
    $lower = strtolower($s);
    $wantsBook = (bool) preg_match('/\bbook|booking|sign (him|her|them|up)|space|place|availab|attend|come (to|on)|join|register|put (him|her|them)|add (him|her|them)/', $lower);
    if (!$wantsBook && !preg_match('/\bcamp|half[ -]?term|holiday club/', $lower)) {
        return $res;
    }
    [$days, $dayProblem] = campmail_days($s, $window);
    $change = (bool) preg_match("/cancel|remove|take (him|her|them) off|swap|change|move|instead|no longer|don'?t need|can'?t make|not (be )?attend|amend/", $lower);
    if ($change) {
        return $days ? ['status' => 'check', 'reason' => 'change or cancellation'] + $res : $res;
    }
    if (!$days) {
        return $wantsBook && preg_match('/\bcamp|half[ -]?term|holiday/', $lower) && $dayProblem !== 'no days found'
            ? ['status' => 'check', 'reason' => (string) $dayProblem] + $res
            : $res; // a question, not a booking
    }
    if (!$wantsBook) {
        return ['status' => 'check', 'reason' => 'days mentioned, not clearly a booking'] + $res;
    }
    $cust = campmail_customer($e['from_addr'], '', $e['from_name']);
    $res['customer'] = $cust;
    if (!$cust) {
        return ['status' => 'check', 'reason' => 'parent not in the Camp CRM'] + $res;
    }
    if (preg_match('/and\s*\/\s*or|\bor\b[^.]{0,20}(mon|tue|wed|thu|fri)|not sure|maybe|might|possibly|if (there|you) (is|are|have)/', $lower)) {
        return ['status' => 'check', 'reason' => 'not definite (and/or, maybe)'] + $res;
    }
    $hours = campmail_hours($s);
    if ($hours === null) {
        return ['status' => 'check', 'reason' => 'different hours on different days'] + $res;
    }
    $players = campmail_players((int) $cust['idx']);
    $named = array_values(array_filter($players, fn($p) => trim((string) $p['firstname']) !== ''
        && preg_match('/\b' . preg_quote(strtolower(trim((string) $p['firstname'])), '/') . '\b/', $lower)));
    $plural = (bool) preg_match('/\b(both (of them|boys|girls|kids|children)|the boys|the girls|two (kids|children|boys|girls)|2 (kids|children|boys|girls)|twins|my kids|my children|the kids)\b/', $lower);
    if (!$named) {
        if (count($players) === 1 && !$plural) {
            $named = $players;
        } else {
            return ['status' => 'check', 'reason' => $players ? 'not clear which child' : 'no children on the CRM account'] + $res;
        }
    } elseif ($plural && count($named) < 2) {
        return ['status' => 'check', 'reason' => 'more than one child mentioned'] + $res;
    }
    $items = [];
    foreach ($named as $p) {
        foreach ($days as $d) {
            $items[] = ['player' => (int) $p['idx'], 'name' => trim($p['firstname'] . ' ' . $p['lastname']), 'day' => $d, 'am' => $hours['am'], 'pm' => $hours['pm']];
        }
    }
    return campmail_finish($res, $items, $hours['given'] ? 'email' : 'email (no hours given: 10-3)');
}

/** The same child entered more than once on one CRM account (same surname and date of birth). */
function campmail_same_child(int $player): array
{
    $st = camp_db()->prepare('SELECT p2.idx FROM players p1 JOIN players p2 ON p2.guardian = p1.guardian AND TRIM(p2.lastname) = TRIM(p1.lastname) AND p2.dob = p1.dob WHERE p1.idx = ?');
    $st->execute([$player]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    return $ids ?: [$player];
}

/** Drop days already booked; anything awkward → check. */
function campmail_finish(array $res, array $items, string $how): array
{
    $todo = [];
    $already = 0;
    foreach ($items as $it) {
        $same = campmail_same_child((int) $it['player']);
        $b = null;
        foreach ($same as $pid) {
            $b = $b ?: (campmail_booked($pid, [$it['day']])[$it['day']] ?? null);
        }
        if (!$b && count($same) > 1) {
            return ['status' => 'check', 'reason' => $it['name'] . ' is on the CRM account more than once', 'items' => $items] + $res;
        }
        if ($b) {
            if ((int) $b['addon_am'] !== $it['am'] || (int) $b['addon_pm'] !== $it['pm']) {
                return ['status' => 'check', 'reason' => $it['name'] . ' is already booked on ' . date('D j', strtotime($it['day'])) . ' with different hours', 'items' => $items] + $res;
            }
            $already++;
            continue;
        }
        if ($it['day'] <= date('Y-m-d')) {
            return ['status' => 'check', 'reason' => 'asks for today or a past day', 'items' => $items] + $res;
        }
        $todo[] = $it;
    }
    if (!$todo) {
        return ['status' => 'already', 'reason' => 'already booked', 'items' => $items] + $res;
    }
    return ['status' => 'book', 'reason' => $how, 'items' => $todo] + $res;
}

/** Put bookings into the Camp CRM. Returns the new booking ids. */
function campmail_book(array $items): array
{
    $db = camp_db();
    $ins = $db->prepare("INSERT INTO camps_bookings (bdate, player, flag, addon_am, addon_pm, paid, paymethod, paidwhen, arrived, freegift, hadlunch) VALUES (?, ?, 0, ?, ?, 0, 'cash', 'today', 0, 0, 0)");
    $ids = [];
    foreach ($items as $it) {
        if (campmail_booked((int) $it['player'], [$it['day']])) {
            continue;
        }
        $ins->execute([strtotime($it['day'] . ' 08:30:00 UTC'), (int) $it['player'], (int) $it['am'], (int) $it['pm']]);
        $ids[] = (int) $db->lastInsertId();
    }
    return $ids;
}

function campmail_describe(array $items): string
{
    $by = [];
    foreach ($items as $it) {
        $h = $it['am'] && $it['pm'] ? '9-5' : ($it['am'] ? '9-3' : ($it['pm'] ? '10-5' : '10-3'));
        $by[$it['name']][] = date('D j', strtotime($it['day'])) . " $h";
    }
    return implode('; ', array_map(fn($n, $d) => "$n: " . implode(', ', $d), array_keys($by), $by));
}

/** Read the mailbox. First run records what's already there without booking. */
function campmail_scan(int $days = 3): array
{
    campmail_table();
    $first = !(int) Db::value('SELECT COUNT(*) FROM camp_email_requests');
    $seen = array_flip(array_column(Db::all('SELECT msg_key FROM camp_email_requests WHERE created_at >= NOW() - INTERVAL 120 DAY'), 'msg_key'));
    $n = ['book' => 0, 'check' => 0, 'already' => 0, 'before' => 0];
    foreach (custmail_files($days) as [$file, $folder]) {
        $raw = (string) @file_get_contents($file, false, null, 0, 400000);
        if ($raw === '' || stripos($raw, 'edirectdebit') !== false) {
            continue;
        }
        $e = custmail_parse($raw);
        if (isset($seen[$e['key']])) {
            continue;
        }
        $isForm = (bool) preg_match('/^New Website enquiry: Camps/i', $e['subject']);
        if (!$isForm && (custmail_skip($e) || !preg_match('/\bcamp|half[ -]?term|holiday|\b(mon|tues?|wed(nes)?|thu(rs)?|fri)(day)?\b|\b(2[0-9]|3[01]|[1-9])(st|nd|rd|th)\b/i', $e['subject'] . ' ' . $e['text']))) {
            continue;
        }
        $seen[$e['key']] = true;
        try {
            $u = campmail_understand($e);
        } catch (Throwable $ex) {
            $u = ['status' => 'check', 'reason' => 'could not read it: ' . mb_substr($ex->getMessage(), 0, 120), 'customer' => null, 'items' => []];
        }
        if ($u['status'] === 'ignore') {
            continue;
        }
        $status = $u['status'];
        $booked = [];
        if ($first) {
            $status = 'before';
        } elseif ($status === 'book') {
            $booked = campmail_book($u['items']);
            $status = $booked ? 'booked' : 'already';
        }
        Db::run(
            'INSERT IGNORE INTO camp_email_requests (msg_key, received_at, from_addr, from_name, subject, body, crm_customer, crm_name, proposal, status, reason, booked)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$e['key'], $e['received'], mb_substr($e['from_addr'], 0, 190), mb_substr($e['from_name'], 0, 190), mb_substr($e['subject'], 0, 255),
                custmail_mask(mb_substr($e['text'], 0, 3000)), $u['customer']['idx'] ?? null, mb_substr((string) ($u['customer']['name'] ?? ''), 0, 190),
                json_encode($u['items'], JSON_UNESCAPED_UNICODE), $status, mb_substr((string) $u['reason'], 0, 255), $booked ? implode(',', $booked) : null]
        );
        $k = $status === 'booked' ? 'book' : $status;
        $n[$k] = ($n[$k] ?? 0) + 1;
    }
    return $n;
}

/** GET /admin/camp-emails */
function admin_camp_emails(): void
{
    Auth::requireAdmin();
    campmail_table();
    if (input('preview')) { // dry run over past emails: what would it do (nothing is booked or saved)
        @set_time_limit(170);
        $since = strtotime((string) input('preview'));
        $out = [];
        foreach (custmail_files(max(2, (int) ceil((time() - $since) / 86400) + 1)) as [$file, $folder]) {
            $e = custmail_parse((string) @file_get_contents($file, false, null, 0, 400000));
            if (!$e['received'] || strtotime($e['received']) < $since) {
                continue;
            }
            $isForm = (bool) preg_match('/^New Website enquiry: Camps/i', $e['subject']);
            if (!$isForm && (custmail_skip($e) || !preg_match('/\\bcamp|half[ -]?term|holiday|\\b(mon|tues?|wed(nes)?|thu(rs)?|fri)(day)?\\b|\\b(2[0-9]|3[01]|[1-9])(st|nd|rd|th)\\b/i', $e['subject'] . ' ' . $e['text']))) {
                continue;
            }
            try {
                $u = campmail_understand($e);
            } catch (Throwable $ex) {
                $u = ['status' => 'error', 'reason' => $ex->getMessage(), 'items' => [], 'customer' => null];
            }
            if ($u['status'] !== 'ignore') {
                $out[] = substr((string) $e['received'], 5, 11) . ' | ' . ($e['from_name'] ?: $e['from_addr']) . ' | ' . mb_substr($e['subject'], 0, 50) . ' => ' . strtoupper($u['status'])
                    . ' (' . $u['reason'] . ') ' . ($u['customer']['name'] ?? '') . ' ' . campmail_describe($u['items']);
            }
        }
        sort($out);
        api_json($out);
    }
    $check = Db::all("SELECT * FROM camp_email_requests WHERE status = 'check' ORDER BY received_at");
    $done = Db::all("SELECT r.*, u.name AS handler FROM camp_email_requests r LEFT JOIN users u ON u.id = r.handled_by
                     WHERE r.status <> 'check' AND r.status <> 'before' ORDER BY r.received_at DESC LIMIT 100");
    foreach ($check as &$c) {
        $c['players'] = $c['crm_customer'] ? campmail_players((int) $c['crm_customer']) : [];
        $c['window'] = campmail_window((string) $c['received_at']);
        $c['items'] = json_decode((string) $c['proposal'], true) ?: [];
    }
    unset($c);
    render('admin/camp_emails', ['check' => $check, 'done' => $done, 'title' => 'Camp emails']);
}

/** POST /admin/camp-emails — book / mark done / not a booking / undo / check now. */
function admin_camp_emails_post(): void
{
    Auth::requireAdmin();
    campmail_table();
    $do = (string) input('do', '');
    $id = (int) input('id', 0);
    $r = $id ? Db::one('SELECT * FROM camp_email_requests WHERE id = ?', [$id]) : null;
    if ($do === 'scan') {
        $n = campmail_scan(3);
        flash('Checked: ' . $n['book'] . ' booked automatically, ' . $n['check'] . ' to check.');
    } elseif ($r && $do === 'book') {
        $items = [];
        $names = [];
        foreach (campmail_players((int) $r['crm_customer']) as $p) {
            $names[(int) $p['idx']] = trim($p['firstname'] . ' ' . $p['lastname']);
        }
        foreach ((array) input('players', []) as $pid) {
            foreach ((array) input('days', []) as $d) {
                if (isset($names[(int) $pid]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d)) {
                    $items[] = ['player' => (int) $pid, 'name' => $names[(int) $pid], 'day' => (string) $d, 'am' => input('am') ? 1 : 0, 'pm' => input('pm') ? 1 : 0];
                }
            }
        }
        if (!$items) {
            flash('Tick at least one child and one day.', 'bad');
            redirect('/admin/camp-emails');
        }
        $ids = campmail_book($items);
        Db::run("UPDATE camp_email_requests SET status = 'booked', proposal = ?, booked = ?, handled_by = ?, reason = CONCAT(COALESCE(reason, ''), ' — booked by hand') WHERE id = ?",
            [json_encode($items, JSON_UNESCAPED_UNICODE), implode(',', $ids), Auth::id(), $id]);
        flash('Booked in the Camp CRM: ' . campmail_describe($items) . (count($ids) < count($items) ? ' (some days were already booked)' : '') . '.');
    } elseif ($r && in_array($do, ['done', 'notbooking'], true)) {
        Db::run('UPDATE camp_email_requests SET status = ?, handled_by = ? WHERE id = ?', [$do === 'done' ? 'done' : 'not booking', Auth::id(), $id]);
        flash('Marked ' . ($do === 'done' ? 'as sorted.' : 'as not a booking.'));
    } elseif ($r && $do === 'undo' && $r['booked']) {
        $ids = array_filter(array_map('intval', explode(',', (string) $r['booked'])));
        if ($ids) {
            camp_db()->exec('DELETE FROM camps_bookings WHERE paid = 0 AND idx IN (' . implode(',', $ids) . ')');
        }
        Db::run("UPDATE camp_email_requests SET status = 'check', booked = NULL, reason = 'undone', handled_by = ? WHERE id = ?", [Auth::id(), $id]);
        flash('Undone: those bookings were taken out of the Camp CRM. It is back on the to-check list.');
    }
    redirect('/admin/camp-emails');
}
