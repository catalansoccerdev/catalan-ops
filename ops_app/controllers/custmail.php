<?php
declare(strict_types=1);

/*
 * Customer emails (24 Oct 2026). Every 15 minutes (cron/dd_mail.php) Ops reads new emails in inbox@catalansoccer.com
 * (inbox + the team's folders; nothing in the mailbox is changed) and, for each email from a customer:
 *   - matches it to the family (email address → sender's name → a child's full name in the subject/start of the email)
 *   - puts it on the family's Comms record (bank/card numbers are masked)
 *   - sorts it: Leaving / Balance reply / Class change / Payment / Refund / Camp / Absence / Other
 *   - only these make a task (one open task per family per board, so replies don't pile up):
 *       Leaving       → "Retention" board, and tags the family "Renewal risk"
 *       Balance reply → "UNPAID/PART PAID QUERY" board, and tags "Balance query" (payment reminder emails pause
 *                       while that tag is on; take the tag off when it's sorted)
 *       Class change  → "Swap Management";  Payment → "UNPAID/PART PAID QUERY";  Refund → "Credits"
 *   Camp, Absence and Other emails go on the timeline only (no task).
 * Admin → Customer emails (/admin/customer-emails) shows what came in and what Ops did.
 */

const CUSTMAIL_TASKS = [
    'leaving' => 'Retention',
    'balance' => 'UNPAID/PART PAID QUERY',
    'class_change' => 'Swap Management',
    'payment' => 'UNPAID/PART PAID QUERY',
    'refund' => 'Credits',
];
const CUSTMAIL_LABELS = [
    'leaving' => 'Leaving', 'balance' => 'Balance reply', 'class_change' => 'Class change', 'payment' => 'Payment',
    'refund' => 'Refund', 'camp' => 'Camp', 'absence' => 'Absence', 'other' => 'Other',
];

function custmail_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS customer_emails (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        msg_key VARCHAR(190) NOT NULL,
        received_at DATETIME NULL,
        family_id INT UNSIGNED NULL,
        matched_by VARCHAR(20) NULL,
        from_addr VARCHAR(190) NULL,
        from_name VARCHAR(190) NULL,
        subject VARCHAR(255) NULL,
        category VARCHAR(20) NOT NULL DEFAULT 'other',
        body TEXT NULL,
        folder VARCHAR(80) NULL,
        task_id INT UNSIGNED NULL,
        outcome VARCHAR(30) NOT NULL DEFAULT 'timeline',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_custmail_key (msg_key),
        INDEX idx_custmail_family (family_id, received_at),
        INDEX idx_custmail_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Mail files (with their folder) changed in the last $days days: inbox and the team's folders, not Sent/Trash/spam. */
function custmail_files(int $days): array
{
    $dirs = ['Inbox' => DDMAIL_DIR];
    foreach (glob(DDMAIL_DIR . '/.*', GLOB_ONLYDIR) ?: [] as $d) {
        $b = basename($d);
        if ($b === '.' || $b === '..' || preg_match('/sent|trash|junk|spam|draft/i', $b)) {
            continue;
        }
        $dirs[trim(ltrim($b, '.'), '*_ ')] = $d;
    }
    $since = time() - $days * 86400;
    $out = [];
    foreach ($dirs as $name => $d) {
        foreach (array_merge(glob("$d/new/*") ?: [], glob("$d/cur/*") ?: []) as $f) {
            if (is_file($f) && filemtime($f) >= $since) {
                $out[] = [$f, $name];
            }
        }
    }
    return $out;
}

/** Headers + the new text of an email (quoted replies, signatures-from-phone cut off). */
function custmail_parse(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    [$head, $body] = array_pad(explode("\n\n", $raw, 2), 2, '');
    $head = preg_replace("/\n[ \t]+/", ' ', $head);
    $h = fn(string $k) => preg_match('/^' . $k . ':\s*(.*)$/mi', $head, $m) ? trim(mb_scrub((string) @iconv_mime_decode($m[1], ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'), 'UTF-8')) : '';
    $text = '';
    if (preg_match('/boundary="?([^";\n]+)"?/i', $head, $m)) {
        $best = ['plain' => '', 'html' => ''];
        $walk = function (string $b, string $bd) use (&$walk, &$best) {
            foreach (explode('--' . $bd, $b) as $p) {
                [$ph, $pb] = array_pad(explode("\n\n", ltrim($p, "\n"), 2), 2, '');
                if (preg_match('/content-type:\s*text\/(plain|html)/i', $ph, $t) && $best[strtolower($t[1])] === '') {
                    $best[strtolower($t[1])] = ddmail_decode($pb, $ph);
                } elseif (preg_match('/boundary="?([^";\n]+)"?/i', $ph, $mm)) {
                    $walk($pb, $mm[1]);
                }
            }
        };
        $walk($body, $m[1]);
        $text = $best['plain'] !== '' ? $best['plain'] : $best['html'];
        $isHtml = $best['plain'] === '';
    } else {
        $text = ddmail_decode($body, $head);
        $isHtml = (bool) preg_match('/content-type:\s*text\/html/i', $head);
    }
    if (preg_match('/charset="?(iso-8859-1|windows-1252|us-ascii)/i', $head . "\n" . substr($body, 0, 2000))) {
        $text = (string) @mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    $text = mb_scrub((string) $text, 'UTF-8');
    if ($isHtml) {
        $text = preg_replace('/<(style|script|head)[^>]*>.*?<\/\1>/is', ' ', $text);
        $text = preg_replace('/<blockquote.*$/is', '', $text);
        $text = preg_replace('/<\s*(br|\/p|\/div|\/tr|\/li)[^>]*>/i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    // cut the quoted email underneath
    $cut = preg_split('/\n\s*(On .{5,120}wrote:|-{3,}\s*Original Message|_{5,}|From:\s.{3,}|Sent from my |Sent from Outlook|Sent from Yahoo|Get Outlook for|Begin forwarded message)/i', "\n" . $text);
    $text = (string) ($cut[0] ?? $text);
    $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
    $text = trim((string) preg_replace("/\n\s*\n+/", "\n", $text));
    $from = $h('From');
    $addr = strtolower(trim(preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from));
    $name = trim(preg_replace('/<[^>]*>/', '', $from), " \"'");
    if (str_contains($name, '@')) {
        $name = '';
    }
    $date = strtotime($h('Date')) ?: null;
    return ['key' => mb_substr($h('Message-ID') ?: md5($raw), 0, 190), 'from_addr' => $addr, 'from_name' => $name, 'subject' => $h('Subject'),
        'received' => $date ? date('Y-m-d H:i:s', $date) : null, 'text' => $text];
}

/** Hide bank and card numbers before anything is saved. */
function custmail_mask(string $t): string
{
    $t = preg_replace('/\b\d{2}[- ]\d{2}[- ]\d{2}\b/', '[sort code hidden]', $t);
    $t = preg_replace('/\b\d{8}\b/', '[account number hidden]', $t);
    return (string) preg_replace('/\b(?:\d[ -]?){13,19}\b/', '[card number hidden]', $t);
}

/** Emails Ops shouldn't treat as a customer writing in (its own alerts, website forms, spam, providers). */
function custmail_skip(array $e): bool
{
    if ($e['from_addr'] === '' || preg_match('/catalansoccer\.com|edirectdebit|no-?reply|mailer-daemon|notification|amazon\.|tradeprint|dcbltd|aircall|dhl|evri|stripe|morrisons|reebok|paypal|^return@|^collections|^orders?@|^invoices?@|^accounts?@|^sales@|^support@/i', $e['from_addr'])) {
        return true;
    }
    return (bool) preg_match('/^(\*+SPAM\*+|New Website enquiry|New Meta lead|Meta lead|Sales Closedown|New online booking|We.ve received your booking|Automatic reply|Undeliverable|Delivery Status)/i', $e['subject']);
}

/** What the email is about. */
function custmail_category(string $subject, string $text): string
{
    $s = $subject . "\n" . mb_substr($text, 0, 1500);
    if (preg_match('/outstanding balance/i', $subject)) {
        return 'balance';
    }
    $c = preg_replace('/\b(after|before|since|until|over|from) (the )?(october |february |may )?half[ -]?term/i', ' ', $s);
    $camp = (bool) preg_match('/\bcamps?\b|half[ -]?term|holiday (club|camp)|extended hours|early kick ?off|extra time/i', $c);
    $member = (bool) preg_match('/membership|renew|register|\bclass(es)?\b|next term|from january|after december|direct debit/i', $s);
    if (preg_match("/\\b(do not|don'?t|won'?t|will not|not) (want to |be )?renew|giving (you )?notice|give (you )?notice|notice (for|to|that)|finish(ing)? (training|football|at catalan)|(?<!want to )(?<!wants to )stop (attending|coming|football|classes)|no longer (be )?(able to )?(attend|com)|cancel(l?ation of)? (his|her|their|my|our|the)? ?(membership|classes|sessions|place|direct debit|dd)\\b|cancel (my|our) (child|son|daughter|kids?)|cancel \\w+ from (his|her|their)|cancel (now|please)|cancellation of membership|freeze|moving away|remove \\w+( \\w+)? from the register|leave catalan|how to cancel|heavy heart/i", $s)
        && (!$camp || $member)) {
        return 'leaving';
    }
    if (preg_match('/\b(cancel|cancell?ation|leaving|ending|opt out|unsubscribe from (classes|membership))\b/i', $subject) && !preg_match('/\bcamps?\b|half[ -]?term|holiday/i', $subject)) {
        return 'leaving';
    }
    if (preg_match('/\brefund/i', $s)) {
        return 'refund';
    }
    if (preg_match("/transferred|bank transfer|payment details|bank details|how much (do )?i owe|if i owe|owe anything|payment (was )?taken|been charged|charged twice|paid for|invoice|receipt/i", $s)) {
        return 'payment';
    }
    if (!$camp && preg_match('/\b(move|switch|swap|change|transfer)\b.{0,50}\b(class|session|day|time|group|schedule)|from \d days? to \d|once a week|extra sessions?|another (class|time|day)|different (class|time|day)/i', $s)) {
        return 'class_change';
    }
    if (!$camp && preg_match("/(won'?t|wont|will not|can'?t|cannot|not) (be )?(at|attend|attending|make)\\b.{0,40}(today|tomorrow|session|class|lesson|training|week|saturday|sunday|monday|tuesday|wednesday|thursday|friday)|missing .{0,30}(session|class|lesson)|absen(ce|t)\\b/i", $s)) {
        return 'absence';
    }
    return $camp ? 'camp' : 'other';
}

/** Family for an email: address, then sender's name, then a child's full name. [family_id, how] */
function custmail_match(array $e): array
{
    static $byEmail = null, $byName = null, $byChild = null;
    if ($byEmail === null) {
        $byEmail = $byName = $byChild = [];
        foreach (Db::all("SELECT id, LOWER(TRIM(email)) AS e, LOWER(TRIM(COALESCE(email2, ''))) AS e2, LOWER(TRIM(name)) AS n FROM families") as $f) {
            foreach ([$f['e'], $f['e2']] as $x) {
                if ($x !== '' && !isset($byEmail[$x])) {
                    $byEmail[$x] = (int) $f['id'];
                }
            }
            if (mb_strlen((string) $f['n']) > 5 && str_contains((string) $f['n'], ' ')) {
                $byName[$f['n']][(int) $f['id']] = true;
            }
        }
        foreach (Db::all("SELECT family_id, LOWER(TRIM(CONCAT(first_name, ' ', last_name))) AS n FROM children
                          WHERE family_id IS NOT NULL AND first_name <> '' AND last_name <> ''") as $c) {
            if (mb_strlen((string) $c['n']) > 5) {
                $byChild[$c['n']][(int) $c['family_id']] = true;
            }
        }
    }
    if (isset($byEmail[$e['from_addr']])) {
        return [$byEmail[$e['from_addr']], 'email'];
    }
    $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', $e['from_name'])));
    if ($n !== '' && isset($byName[$n]) && count($byName[$n]) === 1) {
        return [(int) array_key_first($byName[$n]), 'name'];
    }
    $hay = ' ' . mb_strtolower(preg_replace('/[^\p{L}\s\'-]+/u', ' ', $e['subject'] . ' ' . mb_substr($e['text'], 0, 400))) . ' ';
    $hay = preg_replace('/\s+/', ' ', $hay);
    $found = [];
    foreach ($byChild as $name => $fams) {
        if (str_contains($hay, ' ' . $name . ' ')) {
            $found += $fams;
        }
    }
    return count($found) === 1 ? [(int) array_key_first($found), 'child name'] : [null, null];
}

/** Read the mailbox. The very first run puts the last 30 days on the timelines without making tasks. */
function custmail_scan(int $days = 3): array
{
    custmail_table();
    $first = !(int) Db::value('SELECT COUNT(*) FROM customer_emails');
    if ($first) {
        $days = 30;
    }
    $seen = array_flip(array_column(Db::all('SELECT msg_key FROM customer_emails WHERE created_at >= NOW() - INTERVAL 120 DAY'), 'msg_key'));
    $done = ['timeline' => 0, 'task' => 0, 'backfill' => 0, 'no customer' => 0];
    foreach (custmail_files($days) as [$file, $folder]) {
        $raw = (string) @file_get_contents($file, false, null, 0, 400000);
        if ($raw === '' || stripos($raw, 'edirectdebit') !== false) {
            continue;
        }
        $e = custmail_parse($raw);
        if (isset($seen[$e['key']]) || custmail_skip($e)) {
            continue;
        }
        $seen[$e['key']] = true;
        $cat = custmail_category($e['subject'], $e['text']);
        [$fid, $how] = custmail_match($e);
        if (!$fid && !in_array($cat, ['leaving', 'balance', 'class_change'], true)) {
            continue; // not a customer, and nothing that needs chasing up
        }
        $outcome = $first ? 'backfill' : 'timeline';
        $taskId = null;
        if (!$first && isset(CUSTMAIL_TASKS[$cat])) {
            [$taskId, $outcome] = custmail_act($e, $cat, $fid);
        } elseif (!$fid) {
            $outcome = 'no customer';
        }
        Db::run(
            'INSERT IGNORE INTO customer_emails (msg_key, received_at, family_id, matched_by, from_addr, from_name, subject, category, body, folder, task_id, outcome)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$e['key'], $e['received'], $fid, $how, mb_substr($e['from_addr'], 0, 190), mb_substr($e['from_name'], 0, 190), mb_substr($e['subject'], 0, 255),
                $cat, custmail_mask(mb_substr($e['text'], 0, 3000)), mb_substr($folder, 0, 80), $taskId, $outcome]
        );
        $done[$outcome] = ($done[$outcome] ?? 0) + 1;
    }
    return $done;
}

/** Task (one open per family per board) and tags for an email that needs action. [task_id, outcome] */
function custmail_act(array $e, string $cat, ?int $fid): array
{
    $board = CUSTMAIL_TASKS[$cat];
    $who = $e['from_name'] ?: $e['from_addr'];
    if ($fid) {
        if ($cat === 'leaving') {
            tag_add('family', $fid, 'Renewal risk');
        } elseif ($cat === 'balance') {
            tag_add('family', $fid, 'Balance query');
        }
        $open = (int) Db::value("SELECT id FROM tasks WHERE related_type = 'family' AND related_id = ? AND board = ? AND done_at IS NULL LIMIT 1", [$fid, $board]);
        if ($open) {
            return [$open, 'timeline'];
        }
    }
    $what = [
        'leaving' => 'Leaving email', 'balance' => 'Reply to outstanding balance email', 'class_change' => 'Class change request',
        'payment' => 'Payment email', 'refund' => 'Refund request',
    ][$cat];
    $snip = mb_strimwidth(preg_replace('/\s+/', ' ', custmail_mask($e['text'])), 0, 220, '…');
    $id = Db::insert('tasks', [
        'title' => mb_substr("$what from $who" . ($fid ? '' : ' (' . $e['from_addr'] . ', not matched to a customer)') . ': "' . $e['subject'] . '" ' . $snip
            . ($cat === 'leaving' ? ' Check with them, then use Lapse this account if they are going.' : ''), 0, 2000),
        'board' => $board,
        'due_on' => date('Y-m-d'),
    ] + ($fid ? ['related_type' => 'family', 'related_id' => $fid] : []));
    return [(int) $id, $fid ? 'task' : 'no customer'];
}

/** Emails for a family's Comms record. */
function custmail_for_family(int $fid): array
{
    try {
        custmail_table();
        return Db::all('SELECT * FROM customer_emails WHERE family_id = ? ORDER BY received_at DESC LIMIT 60', [$fid]);
    } catch (Throwable $ex) {
        return [];
    }
}

function custmail_badge(string $cat): string
{
    if ($cat === 'other' || !isset(CUSTMAIL_LABELS[$cat])) {
        return '';
    }
    $cls = in_array($cat, ['leaving', 'balance'], true) ? 'badge warn' : 'badge';
    return '<span class="' . $cls . '">' . e(CUSTMAIL_LABELS[$cat]) . '</span>';
}

/** GET /admin/customer-emails */
function admin_customer_emails(): void
{
    Auth::requireAdmin();
    custmail_table();
    $cat = (string) input('cat', '');
    $where = isset(CUSTMAIL_LABELS[$cat]) ? 'WHERE m.category = ' . Db::pdo()->quote($cat) : '';
    $rows = Db::all("SELECT m.id, m.received_at, m.family_id, m.matched_by, m.from_addr, m.from_name, m.subject, m.category, m.outcome, m.task_id, f.name AS family
                     FROM customer_emails m LEFT JOIN families f ON f.id = m.family_id $where ORDER BY m.received_at DESC, m.id DESC LIMIT 300");
    $counts = [];
    foreach (Db::all("SELECT category, COUNT(*) AS n FROM customer_emails WHERE received_at >= NOW() - INTERVAL 30 DAY GROUP BY category") as $c) {
        $counts[$c['category']] = (int) $c['n'];
    }
    render('admin/customer_emails', ['rows' => $rows, 'counts' => $counts, 'cat' => $cat, 'title' => 'Customer emails']);
}

/** POST /admin/customer-emails — check now. */
function admin_customer_emails_run(): void
{
    Auth::requireAdmin();
    @set_time_limit(170);
    if (input('resort')) { // re-sort saved emails after the sorting rules change (no tasks made)
        custmail_table();
        $n = 0;
        foreach (Db::all('SELECT id, from_addr, subject, body, family_id FROM customer_emails') as $m) {
            if (custmail_skip(['from_addr' => (string) $m['from_addr'], 'subject' => (string) $m['subject']])) {
                Db::run("DELETE FROM customer_emails WHERE id = ? AND task_id IS NULL", [(int) $m['id']]);
                continue;
            }
            $n += Db::run('UPDATE customer_emails SET category = ? WHERE id = ?', [custmail_category((string) $m['subject'], (string) $m['body']), (int) $m['id']])->rowCount();
        }
        flash("$n emails re-sorted.");
        redirect('/admin/customer-emails');
    }
    $r = custmail_scan(3);
    flash('Checked: ' . ($r['timeline'] + $r['backfill']) . ' on timelines, ' . $r['task'] . ' tasks made, ' . $r['no customer'] . ' not matched.');
    redirect('/admin/customer-emails');
}
