<?php
declare(strict_types=1);

/*
 * Ops Mail: core (13 Nov 2026). An email client built into Ops that works straight on the server's mailboxes.
 *
 * Ops and the mailboxes live on the same cPanel account, so Ops reads the Maildir folders directly
 * (/home/catalans/mail/catalansoccer.com/<name>/) — no mailbox passwords are stored. Everything stays in step
 * with Outlook / phones: read/unread, moving to Archive/Trash and sent mail all happen in the real mailbox.
 *   - Sync (cron/mail_sync.php every 2 minutes): indexes the last 12 months of every folder into mail_msgs
 *     (headers + a short preview); older mail is pulled in on demand by "Search older mail".
 *   - Sending: PHP mail() from the mailbox's own address (signed by the server like normal mail); a copy is
 *     written into the mailbox's Sent folder.
 *   - Nothing is ever deleted: "Delete" moves to Trash.
 * Mailboxes (shared or personal), owners, from-names and signatures: /mail/settings (admins).
 * UI: controllers/mail.php. Views: views/mail/*.
 */

// The test copy (config env=test) never reads or changes the live mailboxes: it gets an empty folder of its own
define('MX_ROOT', function_exists('ops_is_test') && ops_is_test() ? APP_ROOT . '/storage/test-mail' : '/home/catalans/mail/catalansoccer.com');
const MX_DOMAIN = 'catalansoccer.com';
const MX_DAYS = 365;            // how far back the sync indexes
const MX_HEAD_BYTES = 98304;    // bytes read per email when indexing (enough for headers + a preview)

/** Mailboxes set up on 13 Nov 2026 (Matt): shared team boxes and personal ones (owner set on /mail/settings). */
const MX_SEED = [
    ['inbox', 'Team inbox', 1, ''],
    ['camps', 'Camps', 1, ''],
    ['accounts', 'Accounts', 1, ''],
    ['maki', 'Maki', 0, 'maki'],
    ['ben', 'Ben', 0, 'ben'],
    ['ollie', 'Ollie', 0, 'ollie'],
    ['oliver', 'Olly', 0, 'olly'],
];

function mx_tables(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    Db::run("CREATE TABLE IF NOT EXISTS mail_boxes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        local VARCHAR(64) NOT NULL,
        label VARCHAR(80) NOT NULL,
        shared TINYINT(1) NOT NULL DEFAULT 1,
        owner_user_id INT UNSIGNED NULL,
        from_name VARCHAR(120) NULL,
        signature TEXT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_mailbox_local (local)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mail_folders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        box_id INT UNSIGNED NOT NULL,
        rel VARCHAR(255) NOT NULL,
        name VARCHAR(255) NOT NULL,
        kind VARCHAR(10) NOT NULL DEFAULT 'other',
        mt_new INT NOT NULL DEFAULT 0,
        mt_cur INT NOT NULL DEFAULT 0,
        complete TINYINT(1) NOT NULL DEFAULT 0,
        total INT NOT NULL DEFAULT 0,
        unread INT NOT NULL DEFAULT 0,
        scanned_at DATETIME NULL,
        UNIQUE KEY uq_mailfolder (box_id, rel(190))
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mail_msgs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        box_id INT UNSIGNED NOT NULL,
        folder_id INT UNSIGNED NOT NULL,
        base VARCHAR(190) NOT NULL,
        sub VARCHAR(3) NOT NULL DEFAULT 'cur',
        fname VARCHAR(255) NOT NULL,
        seen TINYINT(1) NOT NULL DEFAULT 0,
        answered TINYINT(1) NOT NULL DEFAULT 0,
        flagged TINYINT(1) NOT NULL DEFAULT 0,
        msg_date DATETIME NULL,
        from_addr VARCHAR(190) NULL,
        from_name VARCHAR(190) NULL,
        to_addrs TEXT NULL,
        cc_addrs TEXT NULL,
        reply_to VARCHAR(190) NULL,
        subject VARCHAR(255) NULL,
        message_id VARCHAR(255) NULL,
        thread_key CHAR(32) NOT NULL,
        subj_key CHAR(32) NULL,
        snippet VARCHAR(300) NULL,
        size INT UNSIGNED NOT NULL DEFAULT 0,
        has_att TINYINT(1) NOT NULL DEFAULT 0,
        outgoing TINYINT(1) NOT NULL DEFAULT 0,
        family_id INT UNSIGNED NULL,
        older TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_mailmsg (folder_id, base),
        INDEX idx_mail_list (folder_id, msg_date),
        INDEX idx_mail_box (box_id, msg_date),
        INDEX idx_mail_thread (box_id, thread_key),
        INDEX idx_mail_family (family_id, msg_date),
        INDEX idx_mail_msgid (message_id(100)),
        INDEX idx_mail_subj (box_id, subj_key)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mail_threads (
        box_id INT UNSIGNED NOT NULL,
        thread_key CHAR(32) NOT NULL,
        assigned_to INT UNSIGNED NULL,
        status VARCHAR(8) NOT NULL DEFAULT 'open',
        done_by INT UNSIGNED NULL,
        done_at DATETIME NULL,
        task_id INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (box_id, thread_key),
        INDEX idx_mailthread_who (assigned_to, status)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mail_templates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        subject VARCHAR(255) NULL,
        body TEXT NOT NULL,
        sort INT NOT NULL DEFAULT 0,
        updated_by INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS mail_sent_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        box_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        to_addrs TEXT NULL,
        subject VARCHAR(255) NULL,
        family_id INT UNSIGNED NULL,
        message_id VARCHAR(255) NULL,
        reply_to_msg INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mailsent_time (created_at)
    ) $cs");
    $ready = true;
    mx_seed();
}

function mx_seed(): void
{
    if ((int) Db::value('SELECT COUNT(*) FROM mail_boxes') > 0) {
        return;
    }
    foreach (MX_SEED as $i => [$local, $label, $shared, $who]) {
        $owner = null;
        if (!$shared && $who !== '') {
            $owner = Db::value("SELECT id FROM users WHERE active = 1 AND (LOWER(email) = ? OR LOWER(name) = ? OR LOWER(name) LIKE ?) ORDER BY id LIMIT 1",
                [$local . '@' . MX_DOMAIN, $who, $who . ' %']);
        }
        Db::insert('mail_boxes', [
            'local' => $local, 'label' => $label, 'shared' => $shared, 'owner_user_id' => $owner ?: null,
            'from_name' => $shared ? 'Catalan Soccer' : $label . ' - Catalan Soccer',
            'signature' => "Thanks,\n" . ($shared ? 'The Catalan Soccer team' : $label) . "\n\nCatalan Soccer\nRedcote Lane, Kirkstall, Leeds LS4 2AW\n07378 342588 · $local@" . MX_DOMAIN,
            'sort' => $i,
        ]);
    }
    if ((int) Db::value('SELECT COUNT(*) FROM mail_templates') === 0) {
        $contact = defined('CONTACT_EMAIL_TEXT') ? (string) constant('CONTACT_EMAIL_TEXT') : "Hi {parent},\n\nWe've been trying to get in touch with you about football classes for {child}.";
        $contact = (string) preg_replace("/\n\nThanks,\nThe Catalan Soccer team$/", '', $contact);
        $subject = defined('CONTACT_EMAIL_SUBJECT') ? (string) constant('CONTACT_EMAIL_SUBJECT') : 'Football classes for {child}: can you get back in touch?';
        Db::insert('mail_templates', ['name' => "Trying to contact you", 'subject' => $subject, 'body' => $contact, 'sort' => 1]);
        Db::insert('mail_templates', ['name' => 'Class swap options', 'subject' => '', 'sort' => 2, 'body' =>
            "Hi {parent},\n\nThanks for your email about moving {child} to a different class. We currently have space in these classes:\n\n"
            . "- [day and time]\n- [day and time]\n\nJust reply to let us know which one suits you best and we'll move {child} across. "
            . "Your invoice moves with them, so there's nothing else you need to do."]);
    }
}

/* ---------------------------------------------------------------- mailboxes & access */

function mx_box_dir(array $box): string
{
    return MX_ROOT . '/' . preg_replace('/[^a-z0-9._-]/', '', strtolower((string) $box['local']));
}

function mx_box_address(array $box): string
{
    return strtolower((string) $box['local']) . '@' . MX_DOMAIN;
}

/** Mailboxes the signed-in person can open: every shared box, plus personal boxes they own. */
function mx_my_boxes(): array
{
    mx_tables();
    return Db::all('SELECT * FROM mail_boxes WHERE active = 1 AND (shared = 1 OR owner_user_id = ?) ORDER BY shared DESC, sort, label', [(int) Auth::id()]);
}

function mx_box_allowed(int $boxId): ?array
{
    foreach (mx_my_boxes() as $b) {
        if ((int) $b['id'] === $boxId) {
            return $b;
        }
    }
    return null;
}

/** A message the signed-in person may see, with its box and folder, or a 404. */
function mx_msg_or_404(int $id): array
{
    mx_tables();
    $m = Db::one('SELECT * FROM mail_msgs WHERE id = ?', [$id]);
    if (!$m || !($box = mx_box_allowed((int) $m['box_id']))) {
        not_found();
    }
    $m['box'] = $box;
    $m['folder'] = Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $m['folder_id']]);
    return $m;
}

/* ---------------------------------------------------------------- Maildir helpers */

function mx_folder_kind(string $rel): string
{
    if ($rel === '') {
        return 'inbox';
    }
    $n = strtolower(ltrim($rel, '.'));
    return match (true) {
        in_array($n, ['sent', 'sent items', 'sent messages'], true) => 'sent',
        in_array($n, ['archive', 'archives'], true) => 'archive',
        in_array($n, ['trash', 'deleted items', 'deleted messages'], true) => 'trash',
        in_array($n, ['junk', 'spam', 'junk e-mail', 'junk email'], true) => 'junk',
        in_array($n, ['drafts', 'draft'], true) => 'drafts',
        default => 'other',
    };
}

/** Maildir++ folder ".A.B" → "A / B" (folder names are stored in IMAP's modified UTF-7). */
function mx_folder_name(string $rel): string
{
    if ($rel === '') {
        return 'Inbox';
    }
    $parts = explode('.', ltrim($rel, '.'));
    foreach ($parts as &$p) {
        if (str_contains($p, '&')) {
            try {
                $d = @mb_convert_encoding($p, 'UTF-8', 'UTF7-IMAP');
                $p = is_string($d) && $d !== '' ? $d : $p;
            } catch (Throwable) {
            }
        }
        $p = trim($p);
    }
    return implode(' / ', array_filter($parts, fn($x) => $x !== ''));
}

function mx_folder_dir(array $box, array $folder): string
{
    return mx_box_dir($box) . ($folder['rel'] === '' ? '' : '/' . $folder['rel']);
}

/** "base:2,FLAGS" → [base, flags] */
function mx_split_fname(string $fname): array
{
    $p = strpos($fname, ':2,');
    if ($p === false) {
        $p = strpos($fname, '!2,'); // some systems use ! instead of :
    }
    return $p === false ? [$fname, ''] : [substr($fname, 0, $p), substr($fname, $p + 3)];
}

/** The real path of a message (its filename changes when flags change, so look it up again if needed). */
function mx_msg_path(array $m): ?string
{
    $box = $m['box'] ?? Db::one('SELECT * FROM mail_boxes WHERE id = ?', [(int) $m['box_id']]);
    $folder = $m['folder'] ?? Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $m['folder_id']]);
    if (!$box || !$folder) {
        return null;
    }
    $dir = mx_folder_dir($box, $folder);
    $p = $dir . '/' . $m['sub'] . '/' . $m['fname'];
    if (is_file($p)) {
        return $p;
    }
    foreach (['cur', 'new'] as $sub) {
        foreach (glob($dir . '/' . $sub . '/' . str_replace(['*', '?', '['], ['\*', '\?', '\['], (string) $m['base']) . '*') ?: [] as $f) {
            $fname = basename($f);
            if (mx_split_fname($fname)[0] === $m['base']) {
                [, $flags] = mx_split_fname($fname);
                Db::run('UPDATE mail_msgs SET sub = ?, fname = ?, seen = ? WHERE id = ?', [$sub, $fname, str_contains($flags, 'S') ? 1 : 0, (int) $m['id']]);
                return $f;
            }
        }
    }
    return null;
}

/** Add/remove Maildir flags (S seen, R replied, F flagged) by renaming the file, like any mail program does. */
function mx_set_flags(array $m, string $add = '', string $remove = '', bool $recount = true): bool
{
    $path = mx_msg_path($m);
    if (!$path) {
        return false;
    }
    $fname = basename($path);
    [$base, $flags] = mx_split_fname($fname);
    $set = array_unique(array_merge(str_split($flags === '' ? '' : $flags), $add === '' ? [] : str_split($add)));
    $set = array_values(array_filter($set, fn($f) => $f !== '' && !str_contains($remove, $f)));
    sort($set);
    $newName = $base . ':2,' . implode('', $set);
    $newPath = dirname($path, 2) . '/cur/' . $newName;
    if ($newPath !== $path && !@rename($path, $newPath)) {
        return false;
    }
    Db::run('UPDATE mail_msgs SET sub = ?, fname = ?, seen = ?, answered = ?, flagged = ? WHERE id = ?',
        ['cur', $newName, in_array('S', $set, true) ? 1 : 0, in_array('R', $set, true) ? 1 : 0, in_array('F', $set, true) ? 1 : 0, (int) $m['id']]);
    if ($recount) {
        mx_folder_counts((int) $m['folder_id']);
    }
    return true;
}

/** Move a message to another folder of the same mailbox (the file keeps its name). */
function mx_move(array $m, array $toFolder): bool
{
    if ((int) $toFolder['box_id'] !== (int) $m['box_id'] || (int) $toFolder['id'] === (int) $m['folder_id']) {
        return false;
    }
    $path = mx_msg_path($m);
    if (!$path) {
        return false;
    }
    $box = $m['box'] ?? Db::one('SELECT * FROM mail_boxes WHERE id = ?', [(int) $m['box_id']]);
    $dest = mx_folder_dir($box, $toFolder);
    if (!is_dir($dest . '/cur')) {
        return false;
    }
    $fname = basename($path);
    if (!str_contains($fname, ':2,')) {
        $fname .= ':2,';
    }
    if (!@rename($path, $dest . '/cur/' . $fname)) {
        return false;
    }
    Db::run('DELETE FROM mail_msgs WHERE folder_id = ? AND base = ? AND id <> ?', [(int) $toFolder['id'], $m['base'], (int) $m['id']]);
    Db::run('UPDATE mail_msgs SET folder_id = ?, sub = ?, fname = ? WHERE id = ?', [(int) $toFolder['id'], 'cur', $fname, (int) $m['id']]);
    mx_folder_counts((int) $m['folder_id']);
    mx_folder_counts((int) $toFolder['id']);
    return true;
}

/** The mailbox's special folder (sent/archive/trash/inbox), created on the server if missing. */
function mx_special_folder(array $box, string $kind): ?array
{
    $f = Db::one('SELECT * FROM mail_folders WHERE box_id = ? AND kind = ? ORDER BY CHAR_LENGTH(rel) LIMIT 1', [(int) $box['id'], $kind]);
    if ($f || $kind === 'inbox') {
        return $f;
    }
    $rel = '.' . ucfirst($kind);
    $dir = mx_box_dir($box) . '/' . $rel;
    foreach (['', '/cur', '/new', '/tmp'] as $s) {
        if (!is_dir($dir . $s) && !@mkdir($dir . $s, 0700, true)) {
            return null;
        }
    }
    @touch($dir . '/maildirfolder');
    $subs = mx_box_dir($box) . '/subscriptions';
    $name = ucfirst($kind);
    if (is_file($subs) && !preg_match('/^' . preg_quote($name, '/') . '$/m', (string) @file_get_contents($subs))) {
        @file_put_contents($subs, $name . "\n", FILE_APPEND);
    }
    Db::run('INSERT IGNORE INTO mail_folders (box_id, rel, name, kind) VALUES (?, ?, ?, ?)', [(int) $box['id'], $rel, $name, $kind]);
    return Db::one('SELECT * FROM mail_folders WHERE box_id = ? AND rel = ?', [(int) $box['id'], $rel]);
}

function mx_folder_counts(int $folderId): void
{
    Db::run('UPDATE mail_folders f SET total = (SELECT COUNT(*) FROM mail_msgs WHERE folder_id = f.id),
        unread = (SELECT COUNT(*) FROM mail_msgs WHERE folder_id = f.id AND seen = 0) WHERE f.id = ?', [$folderId]);
}

/* ---------------------------------------------------------------- MIME parsing */

function mx_utf8(string $s): string
{
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = (string) @mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    return mb_scrub($s, 'UTF-8');
}

function mx_dec(string $s): string
{
    if (str_contains($s, '=?')) {
        $d = @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        if (!is_string($d) || $d === '') {
            $d = (string) @mb_decode_mimeheader($s);
        }
        $s = $d;
    }
    return trim(mx_utf8($s));
}

function mx_split(string $raw): array
{
    if ($raw !== '' && $raw[0] === "\n") {
        return ['', substr($raw, 1)];
    }
    $p = strpos($raw, "\n\n");
    return $p === false ? [$raw, ''] : [substr($raw, 0, $p), substr($raw, $p + 2)];
}

function mx_headers(string $h): array
{
    $out = [];
    $h = (string) preg_replace("/\n[ \t]+/", ' ', $h);
    foreach (explode("\n", $h) as $line) {
        if (preg_match('/^([!-9;-~]+):[ \t]*(.*)$/', $line, $m)) {
            $out[strtolower($m[1])][] = rtrim($m[2]);
        }
    }
    return $out;
}

function mx_h(array $hdr, string $k): string
{
    return (string) ($hdr[$k][0] ?? '');
}

/** A parameter of a Content-Type / Content-Disposition header (handles quoted values and RFC 2231). */
function mx_param(string $v, string $name): string
{
    $name = strtolower($name);
    preg_match_all('/;\s*([A-Za-z0-9_\-\*]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]*))/', $v, $mm, PREG_SET_ORDER);
    $p = [];
    foreach ($mm as $m) {
        $p[strtolower($m[1])] = isset($m[3]) && $m[3] !== '' ? $m[3] : stripslashes($m[2]);
    }
    if (isset($p[$name]) && $p[$name] !== '') {
        return mx_dec($p[$name]);
    }
    $rfc = fn(string $s) => preg_match("/^([^']*)'[^']*'(.*)$/", $s, $x) ? [$x[1], $x[2]] : ['', $s];
    if (isset($p[$name . '*'])) {
        [$cs, $val] = $rfc($p[$name . '*']);
        return mx_charset(rawurldecode($val), $cs);
    }
    $out = '';
    $cs = '';
    for ($i = 0; $i < 50; $i++) {
        if (isset($p["$name*$i*"])) {
            $val = $p["$name*$i*"];
            if ($i === 0) {
                [$cs, $val] = $rfc($val);
            }
            $out .= rawurldecode($val);
        } elseif (isset($p["$name*$i"])) {
            $out .= $p["$name*$i"];
        } else {
            break;
        }
    }
    return $out === '' ? '' : mx_charset($out, $cs);
}

function mx_charset(string $s, string $charset): string
{
    $cs = strtolower(trim($charset, " \"'"));
    if ($cs === '' || $cs === 'utf-8' || $cs === 'utf8' || $cs === 'us-ascii') {
        return mx_utf8($s);
    }
    if (in_array($cs, ['iso-8859-1', 'latin1', 'latin-1'], true)) {
        $cs = 'windows-1252';
    }
    try {
        $d = @mb_convert_encoding($s, 'UTF-8', $cs);
    } catch (Throwable) {
        $d = @iconv($cs, 'UTF-8//IGNORE', $s);
    }
    return mx_utf8(is_string($d) ? $d : $s);
}

/** Parse a whole email: headers and a flat list of its parts. */
function mx_parse(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    [$h, $b] = mx_split($raw);
    $hdr = mx_headers($h);
    $parts = [];
    mx_walk($hdr, $b, $parts, 0);
    return ['h' => $hdr, 'parts' => $parts];
}

function mx_walk(array $hdr, string $body, array &$parts, int $depth): void
{
    $ct = mx_h($hdr, 'content-type');
    $type = strtolower(trim(explode(';', $ct)[0])) ?: 'text/plain';
    if (str_starts_with($type, 'multipart/') && $depth < 10) {
        $bd = mx_param($ct, 'boundary');
        if ($bd !== '') {
            $chunks = explode("\n--" . $bd, "\n" . $body);
            array_shift($chunks); // preamble
            foreach ($chunks as $c) {
                if (str_starts_with($c, '--')) {
                    break; // closing boundary
                }
                $nl = strpos($c, "\n");
                $c = $nl === false ? '' : substr($c, $nl + 1);
                [$ph, $pb] = mx_split($c);
                mx_walk(mx_headers($ph), $pb, $parts, $depth + 1);
            }
            return;
        }
    }
    $disp = mx_h($hdr, 'content-disposition');
    $fn = mx_param($disp, 'filename');
    if ($fn === '') {
        $fn = mx_param($ct, 'name');
    }
    $isText = in_array($type, ['text/plain', 'text/html'], true);
    $att = stripos($disp, 'attachment') === 0 || ($fn !== '' && !$isText) || $type === 'message/rfc822'
        || ($fn !== '' && $isText && stripos($disp, 'inline') !== 0);
    if ($type === 'message/rfc822' && $fn === '') {
        $fn = 'attached-email.eml';
    }
    if ($att && $fn === '') {
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'text/calendar' => 'ics'][$type] ?? 'bin';
        $fn = 'attachment-' . (count($parts) + 1) . '.' . $ext;
    }
    $parts[] = [
        'type' => $type,
        'charset' => mx_param($ct, 'charset'),
        'enc' => strtolower(trim(mx_h($hdr, 'content-transfer-encoding'))),
        'fn' => $fn,
        'cid' => trim(mx_h($hdr, 'content-id'), " <>\t"),
        'att' => $att,
        'body' => $body,
    ];
}

function mx_part_data(array $p): string
{
    return match ($p['enc']) {
        'base64' => (string) base64_decode((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $p['body'])),
        'quoted-printable' => quoted_printable_decode($p['body']),
        default => $p['body'],
    };
}

function mx_part_text(array $p): string
{
    return mx_charset(mx_part_data($p), (string) $p['charset']);
}

/** [plain, html, attachments, inline images by cid] */
function mx_bodies(array $parsed): array
{
    $plain = null;
    $html = null;
    $atts = [];
    $cids = [];
    foreach ($parsed['parts'] as $i => $p) {
        if ($p['cid'] !== '' && str_starts_with($p['type'], 'image/')) {
            $cids[$p['cid']] = $i;
        }
        if ($p['att']) {
            if ($p['cid'] === '' || !str_starts_with($p['type'], 'image/')) {
                $atts[$i] = $p;
            }
            continue;
        }
        if ($p['type'] === 'text/plain' && $plain === null) {
            $plain = mx_part_text($p);
        } elseif ($p['type'] === 'text/html' && $html === null) {
            $html = mx_part_text($p);
        } elseif (!in_array($p['type'], ['text/plain', 'text/html', 'multipart/alternative'], true) && $p['type'] !== 'text/calendar' && $p['fn'] !== '') {
            $atts[$i] = $p;
        }
    }
    return [$plain, $html, $atts, $cids];
}

function mx_html_text(string $html): string
{
    $t = (string) preg_replace('/<(style|script|head|title)[^>]*>.*?<\/\1\s*>/is', ' ', $html);
    $t = (string) preg_replace('/<\s*(br|\/p|\/div|\/tr|\/li|\/h\d)[^>]*>/i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = (string) preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
    return trim((string) preg_replace("/\n\s*\n+/", "\n\n", $t));
}

/** One-line preview: the new text only (quoted replies cut off). */
function mx_snippet(?string $plain, ?string $html): string
{
    $t = $plain !== null && trim($plain) !== '' ? $plain : ($html !== null ? mx_html_text($html) : '');
    $cut = preg_split('/\n\s*(On .{5,160}wrote:|-{3,}\s*Original Message|From:\s.{3,}|Sent from my )/i', "\n" . $t);
    $t = (string) ($cut[0] ?? $t);
    $t = implode(' ', array_filter(array_map('trim', explode("\n", $t)), fn($l) => $l !== '' && $l[0] !== '>'));
    $t = trim((string) preg_replace('/\s+/u', ' ', $t));
    return mb_substr($t, 0, 280);
}

/** "Name <a@b>, c@d" → [[email, name], ...] */
function mx_addrs(string $v): array
{
    $v = mx_dec($v);
    $out = [];
    if (preg_match_all('/(?:"?((?:[^"<,]|\\\\")*?)"?\s*)?<([^<>@\s]+@[^<>\s]+)>|([^\s,;<>"]+@[^\s,;<>"]+)/u', $v, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $m) {
            $email = strtolower(trim($m[2] !== '' ? $m[2] : ($m[3] ?? ''), " .\t'"));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[] = [$email, trim(str_replace('\\"', '"', (string) $m[1]), " \t\"'")];
        }
    }
    return $out;
}

function mx_addr_line(array $addrs): string
{
    return implode(', ', array_map(fn($a) => $a[1] !== '' ? $a[1] . ' <' . $a[0] . '>' : $a[0], $addrs));
}

/** Message-ids in a References / In-Reply-To header. */
function mx_msgids(string $v): array
{
    preg_match_all('/<([^<>\s]+)>/', $v, $m);
    return array_map('strtolower', $m[1]);
}

function mx_subject_key(string $subject): ?string
{
    $s = mb_strtolower(trim($subject));
    $s = trim((string) preg_replace('/^((re|fw|fwd|aw|sv)(\[\d+\])?\s*:\s*)+/iu', '', $s));
    return $s === '' ? null : md5($s);
}

/* ---------------------------------------------------------------- sync */

/** Every family email address → family id (for matching), built once per request. */
function mx_family_emails(): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (Db::all("SELECT id, LOWER(TRIM(email)) e1, LOWER(TRIM(email2)) e2 FROM families") as $f) {
            foreach ([$f['e1'], $f['e2']] as $e) {
                if ($e && !isset($map[$e])) {
                    $map[$e] = (int) $f['id'];
                }
            }
        }
    }
    return $map;
}

/** Index one email file. Returns the new mail_msgs id (or null if it couldn't be read). */
function mx_index_file(array $box, array $folder, string $path, bool $older = false): ?int
{
    $fname = basename($path);
    $sub = basename(dirname($path));
    [$base, $flags] = mx_split_fname($fname);
    $size = (int) @filesize($path);
    $raw = (string) @file_get_contents($path, false, null, 0, MX_HEAD_BYTES);
    if ($raw === '') {
        return null;
    }
    $p = mx_parse($raw);
    $hdr = $p['h'];
    [$plain, $html, $atts] = mx_bodies($p);
    $from = mx_addrs(mx_h($hdr, 'from'))[0] ?? ['', ''];
    $to = mx_addrs(implode(', ', $hdr['to'] ?? []));
    $cc = mx_addrs(implode(', ', $hdr['cc'] ?? []));
    $replyTo = mx_addrs(mx_h($hdr, 'reply-to'))[0][0] ?? null;
    $subject = mb_substr(mx_dec(mx_h($hdr, 'subject')), 0, 250);
    $msgid = mx_msgids(mx_h($hdr, 'message-id'))[0] ?? null;
    $refs = mx_msgids(implode(' ', $hdr['references'] ?? []));
    $irt = mx_msgids(mx_h($hdr, 'in-reply-to'))[0] ?? null;
    $t = strtotime(mx_h($hdr, 'date'));
    if (!$t || $t > time() + 86400 * 2 || $t < 946684800) {
        $t = (int) @filemtime($path) ?: time();
    }
    $addr = mx_box_address($box);
    // Sent by this mailbox (not a notice it sent to itself, like Ops' Meta lead emails)
    $outgoing = $folder['kind'] === 'sent' || ($from[0] === $addr && !in_array($addr, array_column(array_merge($to, $cc), 0), true));
    $subjKey = mx_subject_key($subject);

    // Conversation: the first message-id in References, else the message replied to, else a reply with the
    // same subject to/from the same person in the last 90 days, else this message on its own.
    $thread = null;
    if ($irt && !$refs) {
        $thread = Db::value('SELECT thread_key FROM mail_msgs WHERE box_id = ? AND message_id = ? LIMIT 1', [(int) $box['id'], $irt]);
    }
    if (!$thread && ($refs || $irt)) {
        $thread = md5($refs[0] ?? $irt);
    }
    $counter = $outgoing ? ($to[0][0] ?? '') : $from[0];
    if (!$thread && $subjKey && preg_match('/^\s*(re|fw|fwd)\s*:/i', $subject) && $counter !== '') {
        $thread = Db::value('SELECT thread_key FROM mail_msgs WHERE box_id = ? AND subj_key = ? AND msg_date > ? - INTERVAL 90 DAY
            AND (from_addr = ? OR to_addrs LIKE ?) ORDER BY msg_date DESC LIMIT 1',
            [(int) $box['id'], $subjKey, date('Y-m-d H:i:s', $t), $counter, '%' . $counter . '%']);
    }
    if (!$thread) {
        $thread = md5($msgid ?? ($box['id'] . '/' . $base));
    }

    // Family: by the customer's address (sender for incoming, recipients for outgoing)
    $fam = null;
    $map = mx_family_emails();
    $cands = $outgoing ? array_merge($to, $cc) : [$from];
    if (!$outgoing && $replyTo) {
        $cands[] = [$replyTo, ''];
    }
    foreach ($cands as $a) {
        if ($a[0] !== '' && !str_ends_with($a[0], '@' . MX_DOMAIN) && isset($map[$a[0]])) {
            $fam = $map[$a[0]];
            break;
        }
    }
    $hasAtt = $atts ? 1 : (preg_match('/^multipart\/mixed/i', mx_h($hdr, 'content-type')) ? 1 : 0);

    Db::run('INSERT IGNORE INTO mail_msgs (box_id, folder_id, base, sub, fname, seen, answered, flagged, msg_date, from_addr, from_name,
        to_addrs, cc_addrs, reply_to, subject, message_id, thread_key, subj_key, snippet, size, has_att, outgoing, family_id, older)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        (int) $box['id'], (int) $folder['id'], mb_substr($base, 0, 190), $sub === 'new' ? 'new' : 'cur', $fname,
        str_contains($flags, 'S') || $outgoing ? 1 : 0, str_contains($flags, 'R') ? 1 : 0, str_contains($flags, 'F') ? 1 : 0,
        date('Y-m-d H:i:s', $t), mb_substr($from[0], 0, 190), mb_substr($from[1], 0, 190),
        mx_addr_line($to) ?: null, mx_addr_line($cc) ?: null, $replyTo ? mb_substr($replyTo, 0, 190) : null,
        $subject, $msgid ? mb_substr($msgid, 0, 255) : null, $thread, $subjKey, mx_snippet($plain, $html) ?: null,
        $size, $hasAtt, $outgoing ? 1 : 0, $fam, $older ? 1 : 0,
    ]);
    $id = (int) Db::pdo()->lastInsertId();
    if ($id && $fam && !$older) {
        try {
            mx_family_note($box, $id, $fam, $outgoing, $from, array_merge($to, $cc), $subject, mx_snippet($plain, $html), $t,
                $msgid ?? ($box['id'] . '/' . $base), mx_h($hdr, 'x-mailer'));
        } catch (Throwable $ex) {
            error_log('mail family note: ' . $ex->getMessage());
        }
    }
    // A new message from the customer re-opens a conversation that was marked handled
    if ($id && !$outgoing && $folder['kind'] === 'inbox' && $t > time() - 86400 * 3) {
        Db::run("UPDATE mail_threads SET status = 'open', done_at = NULL, done_by = NULL WHERE box_id = ? AND thread_key = ? AND status = 'done' AND (done_at IS NULL OR done_at < ?)",
            [(int) $box['id'], $thread, date('Y-m-d H:i:s', $t)]);
    }
    return $id ?: null;
}

/** Folders of a mailbox on the server, kept in step with mail_folders. */
function mx_sync_folders(array $box): array
{
    $root = mx_box_dir($box);
    if (!is_dir($root . '/cur')) {
        return [];
    }
    $found = ['' => true];
    foreach (scandir($root) ?: [] as $d) {
        if ($d !== '.' && $d !== '..' && $d[0] === '.' && is_dir("$root/$d/cur")) {
            $found[$d] = true;
        }
    }
    $have = [];
    foreach (Db::all('SELECT * FROM mail_folders WHERE box_id = ?', [(int) $box['id']]) as $f) {
        if (!isset($found[$f['rel']])) {
            Db::run('DELETE FROM mail_msgs WHERE folder_id = ?', [(int) $f['id']]);
            Db::run('DELETE FROM mail_folders WHERE id = ?', [(int) $f['id']]);
            continue;
        }
        $have[$f['rel']] = $f;
    }
    foreach (array_keys($found) as $rel) {
        $rel = (string) $rel;
        if (!isset($have[$rel])) {
            Db::run('INSERT IGNORE INTO mail_folders (box_id, rel, name, kind) VALUES (?, ?, ?, ?)',
                [(int) $box['id'], $rel, mb_substr(mx_folder_name($rel), 0, 250), mx_folder_kind($rel)]);
            $have[$rel] = Db::one('SELECT * FROM mail_folders WHERE box_id = ? AND rel = ?', [(int) $box['id'], $rel]);
        }
    }
    return array_values(array_filter($have));
}

/**
 * Bring one folder up to date. Returns the number of emails parsed. Stops early when $deadline passes or
 * $budget runs out (the folder is then left "incomplete" and the next run carries on).
 */
function mx_sync_folder(array $box, array $folder, int $deadline, int &$budget): int
{
    $dir = mx_folder_dir($box, $folder);
    clearstatcache();
    $mtN = (int) @filemtime("$dir/new");
    $mtC = (int) @filemtime("$dir/cur");
    if ($folder['complete'] && $mtN === (int) $folder['mt_new'] && $mtC === (int) $folder['mt_cur']) {
        return 0;
    }
    $cutoff = time() - MX_DAYS * 86400;
    $files = [];
    foreach (['new', 'cur'] as $sub) {
        foreach (scandir("$dir/$sub") ?: [] as $fn) {
            if ($fn[0] === '.') {
                continue;
            }
            [$base, $flags] = mx_split_fname($fn);
            $files[$base] = [$sub, $fn, $flags];
        }
    }
    $rows = [];
    foreach (Db::all('SELECT id, base, sub, fname, seen FROM mail_msgs WHERE folder_id = ?', [(int) $folder['id']]) as $r) {
        $rows[$r['base']] = $r;
    }
    // gone from the server (moved or deleted in another mail program)
    $gone = array_diff_key($rows, $files);
    foreach (array_chunk(array_column($gone, 'id'), 500) as $ids) {
        Db::run('DELETE FROM mail_msgs WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
    }
    // flags changed (read in Outlook etc.)
    foreach ($rows as $base => $r) {
        if (isset($files[$base]) && ($files[$base][1] !== $r['fname'] || $files[$base][0] !== $r['sub'])) {
            [$sub, $fn, $flags] = $files[$base];
            Db::run('UPDATE mail_msgs SET sub = ?, fname = ?, seen = IF(outgoing = 1, 1, ?), answered = ?, flagged = ? WHERE id = ?',
                [$sub, $fn, str_contains($flags, 'S') ? 1 : 0, str_contains($flags, 'R') ? 1 : 0, str_contains($flags, 'F') ? 1 : 0, (int) $r['id']]);
        }
    }
    // new ones from the last 12 months, newest first
    $todo = [];
    foreach ($files as $base => [$sub, $fn]) {
        if (isset($rows[$base])) {
            continue;
        }
        $mt = (int) @filemtime("$dir/$sub/$fn");
        if ($mt >= $cutoff) {
            $todo[] = [$mt, "$dir/$sub/$fn"];
        }
    }
    rsort($todo);
    $n = 0;
    $finished = true;
    foreach ($todo as [, $path]) {
        if ($budget <= 0 || time() >= $deadline) {
            $finished = false;
            break;
        }
        try {
            mx_index_file($box, $folder, $path);
        } catch (Throwable $ex) {
            error_log('mail index ' . $path . ': ' . $ex->getMessage());
        }
        $budget--;
        $n++;
    }
    Db::run('UPDATE mail_folders SET mt_new = ?, mt_cur = ?, complete = ?, scanned_at = NOW() WHERE id = ?',
        [$mtN, $mtC, $finished ? 1 : 0, (int) $folder['id']]);
    mx_folder_counts((int) $folder['id']);
    return $n;
}

/** Sync every active mailbox (or one). Safe to run often: a lock stops two runs overlapping. */
function mx_sync(int $seconds = 100, int $budget = 4000, ?int $onlyBox = null): array
{
    mx_tables();
    @set_time_limit($seconds + 60);
    $lock = fopen(APP_ROOT . '/storage/mail_sync.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return ['busy' => true];
    }
    $deadline = time() + $seconds;
    $stats = ['parsed' => 0, 'folders' => 0, 'pending' => 0];
    if (!is_file(APP_ROOT . '/storage/mail_fix1.done')) {
        // 13 Nov 2026: notices a mailbox sent to itself were first indexed as "sent"
        Db::run("UPDATE mail_msgs m JOIN mail_folders f ON f.id = m.folder_id JOIN mail_boxes b ON b.id = m.box_id SET m.outgoing = 0
            WHERE m.outgoing = 1 AND f.kind <> 'sent' AND m.to_addrs LIKE CONCAT('%', b.local, '@', ?, '%')", [MX_DOMAIN]);
        @touch(APP_ROOT . '/storage/mail_fix1.done');
    }
    try {
        $boxes = Db::all('SELECT * FROM mail_boxes WHERE active = 1' . ($onlyBox ? ' AND id = ' . (int) $onlyBox : '') . ' ORDER BY sort');
        // Inbox and Sent first in every mailbox, so the folders people use most fill in first
        $order = ['inbox' => 0, 'sent' => 1, 'archive' => 2, 'other' => 3, 'trash' => 4, 'junk' => 5, 'drafts' => 6];
        foreach ($boxes as $box) {
            $folders = mx_sync_folders($box);
            usort($folders, fn($a, $b) => ($order[$a['kind']] ?? 9) <=> ($order[$b['kind']] ?? 9));
            foreach ($folders as $f) {
                if (time() >= $deadline) {
                    break 2;
                }
                $stats['parsed'] += mx_sync_folder($box, $f, $deadline, $budget);
                $stats['folders']++;
            }
        }
        $stats['pending'] = (int) Db::value('SELECT COUNT(*) FROM mail_folders WHERE complete = 0');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $stats;
}

/**
 * "Search older mail": look through a folder's emails older than 12 months (headers only) for the words and
 * index the matches so they show in the search. Stops after $seconds.
 */
function mx_search_older(array $box, array $folder, string $q, int $seconds = 20): int
{
    $q = mb_strtolower(trim($q));
    if (mb_strlen($q) < 3) {
        return 0;
    }
    $dir = mx_folder_dir($box, $folder);
    $have = array_flip(array_column(Db::all('SELECT base FROM mail_msgs WHERE folder_id = ?', [(int) $folder['id']]), 'base'));
    $deadline = time() + $seconds;
    $found = 0;
    foreach (['cur', 'new'] as $sub) {
        foreach (scandir("$dir/$sub") ?: [] as $fn) {
            if ($fn[0] === '.' || isset($have[mx_split_fname($fn)[0]])) {
                continue;
            }
            if (time() >= $deadline || $found >= 200) {
                return $found;
            }
            $head = (string) @file_get_contents("$dir/$sub/$fn", false, null, 0, 16384);
            [$h] = mx_split(str_replace("\r\n", "\n", $head));
            $hd = mx_headers($h);
            $hay = mb_strtolower(mx_dec(mx_h($hd, 'subject')) . ' ' . mx_dec(mx_h($hd, 'from')) . ' ' . mx_dec(implode(' ', $hd['to'] ?? [])));
            if (str_contains($hay, $q) && mx_index_file($box, $folder, "$dir/$sub/$fn", true)) {
                $found++;
            }
        }
    }
    mx_folder_counts((int) $folder['id']);
    return $found;
}

/* ---------------------------------------------------------------- reading a message */

/** The full parsed email for a message row (reads the whole file). */
function mx_load(array $m): ?array
{
    $path = mx_msg_path($m);
    if (!$path) {
        return null;
    }
    $raw = (string) @file_get_contents($path, false, null, 0, 40 * 1024 * 1024);
    $p = mx_parse($raw);
    [$plain, $html, $atts, $cids] = mx_bodies($p);
    return ['h' => $p['h'], 'parts' => $p['parts'], 'plain' => $plain, 'html' => $html, 'atts' => $atts, 'cids' => $cids];
}

/** Email HTML made safe to show inside the sandboxed frame. */
function mx_clean_html(string $html, array $loaded): string
{
    $h = (string) preg_replace('/<(script|iframe|object|embed|applet|noscript)\b[^>]*>.*?<\/\1\s*>/is', '', $html);
    $h = (string) preg_replace('/<\/?(script|iframe|object|embed|applet|form|input|button|textarea|select|link|meta|base|frame|frameset)\b[^>]*>/i', '', $h);
    $h = (string) preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $h);
    $h = (string) preg_replace('/(href|src|action|background)\s*=\s*(["\']?)\s*(javascript|vbscript|data:text\/html)[^"\'>\s]*/i', '$1=$2#', $h);
    // inline images (cid:) → data: URIs
    $h = (string) preg_replace_callback('/(["\'(])cid:([^"\')\s>]+)/i', function ($m) use ($loaded) {
        $cid = rawurldecode($m[2]);
        $i = $loaded['cids'][$cid] ?? null;
        if ($i === null) {
            return $m[1] . '#';
        }
        $p = $loaded['parts'][$i];
        $data = mx_part_data($p);
        return strlen($data) > 3_000_000 ? $m[1] . '#' : $m[1] . 'data:' . $p['type'] . ';base64,' . base64_encode($data);
    }, $h);
    $head = '<' . 'meta charset="utf-8"><' . 'meta name="referrer" content="no-referrer"><base target="_blank">'
        . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;font-size:15px;margin:12px;word-wrap:break-word;color:#1c2330;background:#fff}img{max-width:100%;height:auto}</style>';
    if (preg_match('/<(?:h)ead(\s[^>]*)?>/i', $h)) {
        return (string) preg_replace('/<(?:h)ead(\s[^>]*)?>/i', '<' . 'head$1>' . $head, $h, 1);
    }
    if (preg_match('/<html(\s[^>]*)?>/i', $h)) {
        return (string) preg_replace('/(<html(\s[^>]*)?>)/i', '$1<' . 'head>' . $head . '</' . 'head>', $h, 1);
    }
    return '<!doctype html><html><' . 'head>' . $head . '</' . 'head><body>' . $h . '</body></html>';
}

/** Whether the HTML loads pictures from the internet (blocked until someone clicks "Show pictures"). */
function mx_has_remote_images(string $html): bool
{
    return (bool) preg_match('/(<img[^>]+src\s*=\s*["\']?\s*https?:|url\(\s*["\']?https?:|background\s*=\s*["\']?https?:)/i', $html);
}

/** Plain text of a message for quoting in a reply. */
function mx_quote_text(array $loaded): string
{
    $t = $loaded['plain'] !== null && trim($loaded['plain']) !== '' ? $loaded['plain'] : ($loaded['html'] !== null ? mx_html_text($loaded['html']) : '');
    $t = str_replace("\r", '', $t);
    return mb_substr($t, 0, 20000);
}

/* ---------------------------------------------------------------- sending */

function mx_hdr_encode(string $s): string
{
    return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

function mx_addr_encode(string $email, string $name = ''): string
{
    if ($name === '') {
        return $email;
    }
    $n = preg_match('/[^\x20-\x7E]/', $name) ? mx_hdr_encode($name) : '"' . addcslashes($name, '"\\') . '"';
    return $n . ' <' . $email . '>';
}

/** Text → simple HTML (quoted "> " lines shown as a grey block). */
function mx_text_html(string $text): string
{
    $out = '';
    $inQuote = false;
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $q = str_starts_with($line, '>');
        if ($q && !$inQuote) {
            $out .= '<blockquote style="margin:0 0 0 .6em;padding-left:.8em;border-left:3px solid #ccc;color:#555">';
            $inQuote = true;
        } elseif (!$q && $inQuote) {
            $out .= '</blockquote>';
            $inQuote = false;
        }
        $l = $q ? ltrim(substr($line, 1)) : $line;
        $out .= ($l === '' ? '' : htmlspecialchars($l, ENT_QUOTES, 'UTF-8')) . "<br>\n";
    }
    if ($inQuote) {
        $out .= '</blockquote>';
    }
    $out = (string) preg_replace('~(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~', '<a href="$1">$1</a>', $out);
    return '<!doctype html><html><' . 'head><' . 'meta charset="utf-8"></' . 'head><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#1c2330">' . $out . '</body></html>';
}

/**
 * Send an email from a mailbox. $att = [[filename, mime type, bytes], ...]. $reply = the mail_msgs row being
 * answered (for threading headers). Returns [ok, error, message-id, raw email].
 */
function mx_send(array $box, array $to, array $cc, array $bcc, string $subject, string $text, array $att = [], ?array $reply = null, array $extraRefs = []): array
{
    $addr = mx_box_address($box);
    $fromName = trim((string) ($box['from_name'] ?? '')) ?: 'Catalan Soccer';
    $host = MX_DOMAIN;
    $msgid = bin2hex(random_bytes(10)) . '.' . time() . '@' . $host;
    $date = date('r');
    $text = str_replace("\r", '', $text);
    $alt = 'alt_' . bin2hex(random_bytes(8));
    $altBody = "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text)) . "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode(mx_text_html($text))) . "--$alt--\r\n";
    if ($att) {
        $mix = 'mix_' . bin2hex(random_bytes(8));
        $ctype = "multipart/mixed; boundary=\"$mix\"";
        $body = "--$mix\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n" . $altBody;
        foreach ($att as [$fn, $type, $data]) {
            $fn = trim((string) preg_replace('/[\r\n"\\\\]+/', '', (string) $fn)) ?: 'attachment';
            $enc = preg_match('/[^\x20-\x7E]/', $fn) ? "filename*=UTF-8''" . rawurlencode($fn) : 'filename="' . $fn . '"';
            $type = preg_match('/^[\w.+-]+\/[\w.+-]+$/', (string) $type) ? $type : 'application/octet-stream';
            $body .= "--$mix\r\nContent-Type: $type; " . str_replace('filename', 'name', $enc) . "\r\nContent-Disposition: attachment; $enc\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) $data));
        }
        $body .= "--$mix--\r\n";
    } else {
        $ctype = "multipart/alternative; boundary=\"$alt\"";
        $body = $altBody;
    }
    $toLine = implode(', ', array_map(fn($a) => mx_addr_encode($a[0], $a[1] ?? ''), $to));
    $ccLine = implode(', ', array_map(fn($a) => mx_addr_encode($a[0], $a[1] ?? ''), $cc));
    $bccLine = implode(', ', array_map(fn($a) => $a[0], $bcc));
    $headers = ['From: ' . mx_addr_encode($addr, $fromName), 'Date: ' . $date, 'Message-ID: <' . $msgid . '>'];
    if ($ccLine !== '') {
        $headers[] = 'Cc: ' . $ccLine;
    }
    if ($bccLine !== '') {
        $headers[] = 'Bcc: ' . $bccLine;
    }
    if ($reply && $reply['message_id']) {
        $refs = array_unique(array_merge($extraRefs, [$reply['message_id']]));
        $headers[] = 'In-Reply-To: <' . $reply['message_id'] . '>';
        $headers[] = 'References: ' . implode(' ', array_map(fn($r) => "<$r>", array_slice($refs, -20)));
    }
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: ' . $ctype;
    $headers[] = 'X-Mailer: Catalan Ops';
    $encSubject = mx_hdr_encode($subject);
    $ok = ops_mail($toLine !== '' ? $toLine : 'undisclosed-recipients:;', $encSubject, $body, implode("\r\n", $headers), '-f' . $addr);
    if (!$ok) {
        error_log("ops mail: send from $addr to $toLine failed");
        return [false, 'The server would not send the email.', null, null];
    }
    $raw = 'To: ' . $toLine . "\r\nSubject: " . $encSubject . "\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body;
    return [true, null, $msgid, $raw];
}

/** Put a sent email into the mailbox's Sent folder (so Outlook and phones see it too) and index it. */
function mx_store_sent(array $box, string $raw): ?int
{
    $sent = mx_special_folder($box, 'sent');
    if (!$sent) {
        return null;
    }
    $dir = mx_folder_dir($box, $sent);
    $mt = explode(' ', microtime());
    $base = $mt[1] . '.M' . (int) ($mt[0] * 1000000) . 'P' . getmypid() . 'R' . bin2hex(random_bytes(4)) . '.' . (gethostname() ?: 'ops') . ',S=' . strlen($raw);
    $tmp = "$dir/tmp/$base";
    if (@file_put_contents($tmp, $raw) === false) {
        return null;
    }
    $final = "$dir/cur/$base:2,S";
    if (!@rename($tmp, $final)) {
        @unlink($tmp);
        return null;
    }
    $id = mx_index_file($box, $sent, $final);
    clearstatcache();
    mx_folder_counts((int) $sent['id']);
    return $id;
}

/* ---------------------------------------------------------------- customer notes */

/** Emails from this moment on are added to the customer's notes automatically (13 Nov 2026, Matt). */
const MX_NOTES_FROM = '2026-11-13 11:45:00';

/** Hide card numbers and bank details before an email preview goes on a customer's notes. */
function mx_mask_numbers(string $s): string
{
    $s = (string) preg_replace('/\b(?:\d[ -]?){12,19}\b/', '[number hidden]', $s);
    $s = (string) preg_replace('/(sort\s*code[:.\s]*)\d{2}[ -]?\d{2}[ -]?\d{2}\b/i', '$1[hidden]', $s);
    return (string) preg_replace('/\b(account|acc|a\/c)(\s*(no|number)?[:.\s]*)\d{6,10}\b/i', '$1$2[hidden]', $s);
}

/**
 * When a new email is matched to a customer, add it to their notes (once per email per customer).
 * Not added: emails from before MX_NOTES_FROM or more than 3 days old (the 12-month copy-in), emails sent from Ops
 * (Ops adds its own note when sending), and customer emails to inbox@ (they already show on the Comms record
 * through the customer-email scanner, controllers/custmail.php).
 */
function mx_family_note(array $box, int $msgId, int $familyId, bool $outgoing, array $from, array $to, string $subject,
    string $preview, int $when, string $key, string $mailer): void
{
    if ($when < (int) strtotime(MX_NOTES_FROM) || $when < time() - 3 * 86400) {
        return;
    }
    if (stripos($mailer, 'Catalan Ops') !== false) {
        return;
    }
    if (!$outgoing && strtolower((string) $box['local']) === 'inbox' && function_exists('custmail_for_family')) {
        return;
    }
    Db::run('CREATE TABLE IF NOT EXISTS mail_family_notes (
        family_id INT UNSIGNED NOT NULL, mkey CHAR(32) NOT NULL, msg_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (family_id, mkey)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    if (Db::run('INSERT IGNORE INTO mail_family_notes (family_id, mkey, msg_id) VALUES (?, ?, ?)', [$familyId, md5(strtolower($key)), $msgId])->rowCount() !== 1) {
        return;
    }
    $addr = mx_box_address($box);
    $who = fn(array $a) => $a[1] !== '' ? $a[1] . ' <' . $a[0] . '>' : $a[0];
    $head = $outgoing
        ? 'Email sent from ' . $addr . ' to ' . implode(', ', array_map($who, array_slice($to, 0, 3)))
        : 'Email received at ' . $addr . ' from ' . $who($from);
    $body = $head . ': "' . ($subject !== '' ? $subject : '(no subject)') . '"';
    $preview = trim(mx_mask_numbers($preview));
    if ($preview !== '') {
        $body .= "\n" . mb_strimwidth($preview, 0, 400, '…');
    }
    $body .= "\nOpen in Ops: https://ops.catalansoccer.com/mail/m/" . $msgId;
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'author_name' => 'Email', 'body' => mb_substr($body, 0, 5000)]);
}
