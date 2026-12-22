<?php
declare(strict_types=1);

/*
 * New Direct Debit confirmations (24 Oct 2026). When a parent sets up their DD, Access Payments emails
 * inbox@catalansoccer.com ("Confirmation of new Direct Debit set up" from confirmation@edirectdebit.co.uk).
 * Every 15 minutes cron/dd_mail.php reads those emails straight from the inbox's mail folder (nothing in the
 * inbox is changed) and, for each new one:
 *   - finds the family by the Bank Reference Number (DD reference tag, or the CS number in it)
 *   - switches their Direct Debit button on (DD), saves the reference under Payments & references
 *   - adds a note with the confirmation details, and ticks off open "Direct Debit" tasks for that family
 *   - if no family matches: a task on the "Direct Debits" board so someone can sort it out
 * Admin → DD set-up emails (/admin/dd-emails) shows what was done and has a "Check the inbox now" button.
 */

define('DDMAIL_DIR', function_exists('ops_is_test') && ops_is_test() ? APP_ROOT . '/storage/test-mail/inbox' : '/home/catalans/mail/catalansoccer.com/inbox'); // never the live inbox on the test copy
const DDMAIL_BOARD = 'Direct Debits';

function ddmail_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS dd_mandate_emails (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        msg_key VARCHAR(190) NOT NULL,
        received_at DATETIME NULL,
        ref VARCHAR(60) NULL,
        payer VARCHAR(190) NULL,
        first_collection DATE NULL,
        family_id INT UNSIGNED NULL,
        outcome VARCHAR(30) NOT NULL,
        detail TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ddmail_key (msg_key),
        INDEX idx_ddmail_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Mail files in the inbox (and its folders) changed in the last $days days. */
function ddmail_files(int $days): array
{
    $dirs = [DDMAIL_DIR . '/new', DDMAIL_DIR . '/cur'];
    foreach (glob(DDMAIL_DIR . '/.*', GLOB_ONLYDIR) ?: [] as $d) {
        $b = basename($d);
        if ($b === '.' || $b === '..' || preg_match('/trash|junk|spam/i', $b)) {
            continue;
        }
        $dirs[] = "$d/new";
        $dirs[] = "$d/cur";
    }
    $since = time() - $days * 86400;
    $out = [];
    foreach ($dirs as $d) {
        foreach (glob("$d/*") ?: [] as $f) {
            if (is_file($f) && filemtime($f) >= $since) {
                $out[] = $f;
            }
        }
    }
    return $out;
}

/** Decode one MIME part's body. */
function ddmail_decode(string $body, string $headers): string
{
    if (preg_match('/content-transfer-encoding:\s*base64/i', $headers)) {
        return (string) base64_decode(preg_replace('/\s+/', '', $body));
    }
    if (preg_match('/content-transfer-encoding:\s*quoted-printable/i', $headers)) {
        return quoted_printable_decode($body);
    }
    return $body;
}

/** A confirmation email's fields, or null if the file isn't one. */
function ddmail_parse(string $raw): ?array
{
    if (stripos($raw, 'edirectdebit') === false || stripos($raw, 'Direct Debit') === false) {
        return null;
    }
    $raw = str_replace("\r\n", "\n", $raw);
    [$head, $body] = array_pad(explode("\n\n", $raw, 2), 2, '');
    $head = preg_replace("/\n[ \t]+/", ' ', $head); // unfold
    $h = fn(string $k) => preg_match('/^' . $k . ':\s*(.*)$/mi', $head, $m) ? trim((string) @iconv_mime_decode($m[1], ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')) : '';
    if (stripos($h('From'), 'edirectdebit') === false || stripos($h('Subject'), 'new Direct Debit') === false) {
        return null;
    }
    // Body: the text/plain part if there is one, otherwise the HTML part
    $text = '';
    if (preg_match('/boundary="?([^";\n]+)"?/i', $head, $m)) {
        $parts = explode('--' . $m[1], $body);
        $best = ['plain' => '', 'html' => ''];
        foreach ($parts as $p) {
            [$ph, $pb] = array_pad(explode("\n\n", ltrim($p, "\n"), 2), 2, '');
            if (preg_match('/content-type:\s*text\/(plain|html)/i', $ph, $t)) {
                $best[strtolower($t[1])] = ddmail_decode($pb, $ph);
            } elseif (preg_match('/boundary="?([^";\n]+)"?/i', $ph, $mm)) { // nested multipart/alternative
                foreach (explode('--' . $mm[1], $pb) as $q) {
                    [$qh, $qb] = array_pad(explode("\n\n", ltrim($q, "\n"), 2), 2, '');
                    if (preg_match('/content-type:\s*text\/(plain|html)/i', $qh, $t)) {
                        $best[strtolower($t[1])] = ddmail_decode($qb, $qh);
                    }
                }
            }
        }
        $text = $best['plain'] !== '' ? $best['plain'] : $best['html'];
    } else {
        $text = ddmail_decode($body, $head);
    }
    $text = preg_replace('/<\s*(br|\/p|\/div|\/tr|\/li)[^>]*>/i', "\n", $text);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
    $f = function (string $label) use ($text): string {
        return preg_match('/' . $label . '\s*:\s*([^\n]+)/i', $text, $m) ? trim($m[1]) : '';
    };
    $ref = strtoupper(preg_replace('/\s+/', '', $f('Bank Reference Number') ?: $f('Reference')));
    $first = $f('First collection date');
    $firstIso = null;
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $first, $d) && checkdate((int) $d[2], (int) $d[1], (int) $d[3])) {
        $firstIso = sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
    }
    $date = strtotime($h('Date')) ?: null;
    return [
        'key' => mb_substr($h('Message-ID') ?: md5($raw), 0, 190),
        'received' => $date ? date('Y-m-d H:i:s', $date) : null,
        'name' => $f('Name'), 'amount' => $f('Amount'), 'frequency' => $f('Frequency'),
        'first' => $first, 'first_iso' => $firstIso, 'ref' => $ref, 'site' => preg_match('/set up for site\s+([^\n]+)/i', $text, $m) ? trim($m[1]) : '',
    ];
}

/** Family for a DD reference: a saved DD reference tag first, then the CS number inside it. */
function ddmail_family(string $ref, string $payer = ''): ?array
{
    if ($ref === '') {
        return null;
    }
    $f = Db::one(
        "SELECT f.id, f.name, f.dd_status, f.legacy_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id JOIN families f ON f.id = tg.related_id
         WHERE tg.related_type = 'family' AND UPPER(REPLACE(t.name, ' ', '')) = ? LIMIT 1",
        [$ref]
    );
    if ($f) {
        return $f + ['matched' => 'DD reference'];
    }
    if (preg_match('/^[A-E]?CS[A-E]?(\d{3,6})$/', $ref, $m)) {
        $f = Db::one('SELECT id, name, dd_status, legacy_id FROM families WHERE legacy_id = ?', [(int) $m[1]]);
        if ($f) {
            return $f + ['matched' => 'CS number'];
        }
    }
    // Mistyped reference (3 Nov 2026), e.g. "C30234" for CS30234: use the number only if the payer's surname is in the family name
    if ($payer !== '' && preg_match('/^[A-Z]{0,4}(\d{4,6})$/', $ref, $m)) {
        $f = Db::one('SELECT id, name, dd_status, legacy_id FROM families WHERE legacy_id = ?', [(int) $m[1]]);
        $words = array_filter(preg_split('/[^a-z]+/', strtolower((string) preg_replace('/^(mr|mrs|miss|ms|dr|mx)\.?\s+/i', '', trim($payer)))), fn($w) => strlen($w) > 2);
        $surname = $words ? end($words) : '';
        if ($f && $surname !== '' && str_contains(strtolower((string) $f['name']), $surname)) {
            return $f + ['matched' => 'CS number (reference mistyped)'];
        }
    }
    return null;
}

/**
 * Look through the inbox. $apply = false only reports. The very first run records the emails already there
 * (they were dealt with by hand) without changing anything.
 */
function ddmail_scan(int $days = 14, bool $apply = true): array
{
    ddmail_table();
    $firstRun = !(int) Db::value('SELECT COUNT(*) FROM dd_mandate_emails');
    if ($firstRun && $apply) {
        $days = max($days, 30);
    }
    $seen = array_flip(array_column(Db::all('SELECT msg_key FROM dd_mandate_emails WHERE created_at >= NOW() - INTERVAL 90 DAY'), 'msg_key'));
    $results = [];
    foreach (ddmail_files($days) as $file) {
        $raw = (string) @file_get_contents($file, false, null, 0, 200000);
        $e = $raw !== '' ? ddmail_parse($raw) : null;
        if (!$e || isset($seen[$e['key']])) {
            continue;
        }
        $seen[$e['key']] = true;
        $fam = ddmail_family($e['ref'], (string) ($e['name'] ?? ''));
        $r = $e + ['family_id' => $fam['id'] ?? null, 'family' => $fam['name'] ?? null, 'matched' => $fam['matched'] ?? null];
        if (!$apply) {
            $r['outcome'] = $fam ? 'would update' : 'no match';
            $results[] = $r;
            continue;
        }
        if ($firstRun) {
            $r['outcome'] = 'before automation';
        } else {
            $r['outcome'] = $fam ? ddmail_apply($e, $fam) : ddmail_unmatched($e);
        }
        Db::run(
            'INSERT IGNORE INTO dd_mandate_emails (msg_key, received_at, ref, payer, first_collection, family_id, outcome, detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$e['key'], $e['received'], mb_substr($e['ref'], 0, 60), mb_substr($e['name'], 0, 190), $e['first_iso'], $fam['id'] ?? null, $r['outcome'],
                json_encode(['amount' => $e['amount'], 'frequency' => $e['frequency'], 'first' => $e['first'], 'matched' => $fam['matched'] ?? null], JSON_UNESCAPED_UNICODE)]
        );
        $results[] = $r;
    }
    usort($results, fn($a, $b) => strcmp((string) $b['received'], (string) $a['received']));
    return $results;
}

/** The "Live DD" version of an active member status, or null when the status isn't one we change automatically. */
function ddmail_live_status(string $cur): ?string
{
    $cur = trim($cur);
    if (!preg_match('~^Active Member(\s*/\s*(Non|Canx)\s*DD)?$~i', $cur)) {
        return null;
    }
    foreach (Db::all('SELECT name FROM customer_statuses') as $r) {
        if (strcasecmp(trim((string) $r['name']), 'Active Member / Live DD') === 0) {
            return (string) $r['name'];
        }
    }
    return 'Active Member / Live DD';
}

function ddmail_apply(array $e, array $fam): string
{
    $fid = (int) $fam['id'];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $was = (string) $fam['dd_status'];
        if (strcasecmp($was, 'DD') !== 0) {
            Db::run("UPDATE families SET dd_status = 'DD', updated_at = NOW() WHERE id = ?", [$fid]);
        }
        // Status follows the DD (27 Oct 2026): Active Member / Non DD (or Canx DD, or plain Active Member) -> Active Member / Live DD
        $oldStatus = trim((string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$fid]));
        $newStatus = ddmail_live_status($oldStatus);
        if ($newStatus !== null && $newStatus !== $oldStatus) {
            Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$newStatus, $fid]);
        }
        if ($e['ref'] !== '') {
            tag_add('family', $fid, $e['ref']);
        }
        $closed = Db::run(
            "UPDATE tasks SET done_at = NOW() WHERE related_type = 'family' AND related_id = ? AND done_at IS NULL
             AND (title LIKE '%direct debit%' OR title LIKE '%DD proof%' OR title LIKE '% DD %')",
            [$fid]
        )->rowCount();
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Ops (DD confirmation)',
            'body' => "Direct Debit set up (Access Payments confirmation" . ($e['received'] ? ', ' . date('j M Y H:i', strtotime($e['received'])) : '') . ")\n"
                . 'Name: ' . $e['name'] . "\nAmount: " . $e['amount'] . "\nFrequency: " . $e['frequency']
                . "\nFirst collection date: " . $e['first'] . "\nBank Reference Number: " . $e['ref']
                . "\n\nDD switched " . (strcasecmp($was, 'DD') === 0 ? 'on (it was already on)' : 'on (was ' . ($was ?: 'not set') . ')')
                . ', reference saved' . ($closed ? ", $closed Direct Debit task" . ($closed === 1 ? '' : 's') . ' ticked off' : '')
                . ($newStatus !== null && $newStatus !== $oldStatus ? ', status changed from ' . ($oldStatus ?: 'none') . ' to ' . $newStatus
                    : ($newStatus === null && stripos($oldStatus, 'Live DD') === false ? '. Status left as ' . ($oldStatus ?: 'none') . ' (check it)' : '')) . '.']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        error_log('ddmail apply ' . $e['ref'] . ': ' . $ex->getMessage());
        return 'error';
    }
    audit('dd_mandate_auto', 'family', $fid, ['ref' => $e['ref'], 'was' => $fam['dd_status']]);
    return 'updated';
}

function ddmail_unmatched(array $e): string
{
    Db::insert('tasks', [
        'title' => 'DD set up but no customer found for ' . ($e['ref'] ?: 'no reference') . ' (' . $e['name'] . '): find them, switch DD on and add the reference',
        'board' => DDMAIL_BOARD,
        'due_on' => date('Y-m-d'),
    ]);
    return 'no match';
}

/** GET /admin/dd-emails */
function admin_dd_emails(): void
{
    Auth::requireAdmin();
    ddmail_table();
    $preview = ddmail_scan(14, false);
    $log = Db::all(
        "SELECT d.*, f.name AS family, f.dd_status,
            (SELECT COUNT(*) FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = d.family_id
                AND UPPER(REPLACE(t.name, ' ', '')) = d.ref) AS ref_saved,
            (SELECT COUNT(*) FROM notes n WHERE n.related_type = 'family' AND n.related_id = d.family_id AND d.ref <> ''
                AND REPLACE(UPPER(n.body), ' ', '') LIKE CONCAT('%', d.ref, '%')) AS ref_notes,
            (SELECT COUNT(*) FROM tasks k WHERE k.related_type = 'family' AND k.related_id = d.family_id AND k.done_at IS NULL
                AND (k.title LIKE '%direct debit%' OR k.title LIKE '%DD proof%' OR k.title LIKE '% DD %')) AS dd_tasks
         FROM dd_mandate_emails d LEFT JOIN families f ON f.id = d.family_id ORDER BY d.received_at DESC, d.id DESC LIMIT 200"
    );
    render('admin/dd_emails', ['preview' => $preview, 'log' => $log, 'title' => 'DD set-up emails']);
}

/** POST /admin/dd-emails — check the inbox now. */
function admin_dd_emails_run(): void
{
    Auth::requireAdmin();
    $r = ddmail_scan(14, true);
    $n = count(array_filter($r, fn($x) => $x['outcome'] === 'updated'));
    flash(count($r) ? count($r) . ' new confirmation email' . (count($r) === 1 ? '' : 's') . " found, $n customer" . ($n === 1 ? '' : 's') . ' updated.' : 'No new DD confirmation emails.');
    redirect('/admin/dd-emails');
}

/** POST /admin/dd-emails/apply — do the update now for an email that arrived before the automation started. */
function admin_dd_emails_apply(): void
{
    Auth::requireAdmin();
    ddmail_table();
    $ids = array_filter(array_map('intval', (array) ($_POST['ids'] ?? [$_POST['id'] ?? 0])));
    $n = 0;
    foreach ($ids as $id) {
        $row = Db::one("SELECT * FROM dd_mandate_emails WHERE id = ? AND outcome = 'before automation' AND family_id IS NOT NULL", [$id]);
        $fam = $row ? Db::one('SELECT id, name, dd_status, legacy_id FROM families WHERE id = ?', [(int) $row['family_id']]) : null;
        if (!$fam) {
            continue;
        }
        $d = json_decode((string) $row['detail'], true) ?: [];
        $e = ['key' => $row['msg_key'], 'received' => $row['received_at'], 'name' => (string) $row['payer'], 'amount' => (string) ($d['amount'] ?? ''),
            'frequency' => (string) ($d['frequency'] ?? ''), 'first' => (string) ($d['first'] ?? ''), 'first_iso' => $row['first_collection'], 'ref' => (string) $row['ref']];
        $out = ddmail_apply($e, $fam);
        Db::run('UPDATE dd_mandate_emails SET outcome = ? WHERE id = ?', [$out, $id]);
        if ($out === 'updated') {
            $n++;
        }
    }
    flash($n ? "$n customer" . ($n === 1 ? '' : 's') . ' updated.' : 'Nothing updated.');
    redirect('/admin/dd-emails');
}
