<?php
declare(strict_types=1);

/*
 * Parent requests (18 Dec 2026): what parents send from their account at catalansoccer.com/account.
 *
 *  - Leaving: they picked a reason, saw a "before you go" offer, and still want to leave.
 *  - Offer:   they picked a reason and asked for the offer instead (Pay in 3, a pause, a chat, a different day…).
 *  - Swap:    a swap request from the Swaps tab (still emailed to inbox@ as well).
 *
 * The parent account saves each one in parent_requests (and emails inbox@ and both parents). Nothing changes in Ops
 * until a staff member deals with it here: they do the change the usual way (e.g. Lapse on the family page), then mark
 * the request done with what happened, optionally emailing both parents so nobody is caught out (Matt, 25 Nov 2026).
 * Reasons are kept, so Ops can show why families leave and which offers keep them.
 */

const PREQ_REASONS = [
    'cost' => 'It costs too much', 'time' => 'The day or time doesn’t suit', 'break' => 'We need a break for a while',
    'enjoy' => 'They’re not enjoying it', 'club' => 'They’ve joined a club team', 'challenge' => 'They want more of a challenge',
    'friends' => 'Their friends have left', 'injury' => 'Injury or illness', 'moving' => 'We’re moving away', 'other' => 'Something else',
];
const PREQ_CHOICES = [
    'pay3' => 'Switch to Pay in 3', 'monthly' => 'Switch to Monthly', 'chat' => 'A call to talk it through', 'coach' => 'A chat with the coach',
    'pause1' => 'Pause the 1st half of term', 'pause2' => 'Pause the 2nd half of term', 'swap' => 'A different day',
    'moveup' => 'Move up a group', 'friends' => 'Move to their friends’ group', 'medical' => 'A medical pause',
];
const PREQ_OUTCOMES = [
    'left' => 'Leaving confirmed', 'stayed' => 'Stayed (offer sorted)', 'swapped' => 'Moved to another class',
    'kept' => 'Changed their mind, staying as they are', 'other' => 'Something else',
];

function preq_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS parent_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        child_id INT UNSIGNED NULL,
        kind VARCHAR(10) NOT NULL,
        reason VARCHAR(20) NOT NULL DEFAULT '',
        choice VARCHAR(20) NOT NULL DEFAULT '',
        days VARCHAR(120) NOT NULL DEFAULT '',
        note VARCHAR(500) NOT NULL DEFAULT '',
        class_text VARCHAR(255) NOT NULL DEFAULT '',
        told TEXT NULL,
        last_term VARCHAR(40) NOT NULL DEFAULT '',
        last_class DATE NULL,
        sent_to VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(10) NOT NULL DEFAULT 'new',
        outcome VARCHAR(20) NOT NULL DEFAULT '',
        staff_note VARCHAR(500) NOT NULL DEFAULT '',
        handled_by INT UNSIGNED NULL,
        handled_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_preq_status (status, created_at),
        KEY idx_preq_family (family_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Open requests, for the menu. 0 until the first request makes the table. */
function preq_open_count(): int
{
    static $n = null;
    if ($n === null) {
        try {
            $n = (int) Db::value("SELECT COUNT(*) FROM parent_requests WHERE status = 'new'");
        } catch (Throwable $ex) {
            $n = 0;
        }
    }
    return $n;
}

function preq_kind_label(array $r): string
{
    return ['leave' => 'Leaving', 'offer' => 'Before you go', 'swap' => 'Swap'][$r['kind']] ?? $r['kind'];
}

function preq_kind_badge(array $r): string
{
    $cls = ['leave' => 'bad', 'offer' => 'warn', 'swap' => 'blue'][$r['kind']] ?? '';
    return '<span class="badge ' . $cls . '">' . e(preq_kind_label($r)) . '</span>';
}

/** What they asked for, in a few words. */
function preq_what(array $r): string
{
    if ($r['kind'] === 'leave') {
        return 'Still leaving';
    }
    if ($r['kind'] === 'swap') {
        return 'Days: ' . ($r['days'] !== '' ? $r['days'] : 'none ticked');
    }
    return (PREQ_CHOICES[$r['choice']] ?? $r['choice']) . ($r['days'] !== '' ? ' (' . $r['days'] . ')' : '');
}

function preq_rows(string $where, array $p = [], int $limit = 200): array
{
    return Db::all("SELECT r.*, f.name AS family_name, c.first_name, c.last_name
        FROM parent_requests r JOIN families f ON f.id = r.family_id LEFT JOIN children c ON c.id = r.child_id
        WHERE $where ORDER BY r.created_at DESC, r.id DESC LIMIT $limit", $p);
}

/** GET /parent-requests : open requests first, then the reasons behind them. */
function preq_index(): void
{
    Auth::require();
    preq_table();
    $show = (string) input('show', 'open');
    if (!in_array($show, ['open', 'done'], true)) {
        $show = 'open';
    }
    $rows = $show === 'open' ? preq_rows("r.status = 'new'") : preq_rows("r.status = 'done'", [], 100);
    // Why families leave, and which offers keep them: the last 90 days of leaving requests and offers taken
    $why = Db::all("SELECT reason, SUM(kind = 'leave') AS leaving, SUM(kind = 'offer') AS offers,
            SUM(kind = 'offer' AND outcome = 'stayed') AS kept
        FROM parent_requests WHERE kind IN ('leave', 'offer') AND created_at > NOW() - INTERVAL 90 DAY GROUP BY reason ORDER BY COUNT(*) DESC, reason");
    render('parentreq/index', [
        'title' => 'Parent requests',
        'show' => $show,
        'rows' => $rows,
        'open' => (int) Db::value("SELECT COUNT(*) FROM parent_requests WHERE status = 'new'"),
        'why' => $why,
    ]);
}

function preq_find(int $id): array
{
    preq_table();
    $r = preq_rows('r.id = ?', [$id], 1)[0] ?? null;
    if (!$r) {
        not_found();
    }
    return $r;
}

/** The child's classes now, from Ops (to check against what the parent saw). */
function preq_child_classes(?int $childId): array
{
    if (!$childId) {
        return [];
    }
    return Db::all("SELECT p.id, p.name, p.starts_on, p.ends_on, e.not_renewing
        FROM enrolments e JOIN programmes p ON p.id = e.programme_id
        WHERE e.child_id = ? AND e.status = 'active' AND p.type = 'class' AND p.archived = 0 AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() - INTERVAL 14 DAY)
        ORDER BY p.starts_on", [$childId]);
}

/** A suggested email to both parents, which staff can change before it goes. */
function preq_email_draft(array $r): array
{
    $n = trim((string) $r['first_name']) !== '' ? trim((string) $r['first_name']) : 'your child';
    $sign = "\n\nBest wishes,\nThe Catalan Soccer Team\n07378 342588";
    if ($r['kind'] === 'leave') {
        $when = $r['last_class'] ? date('l j F', strtotime((string) $r['last_class'])) : '';
        $term = trim(preg_replace('/\s+\d{4}$/', '', (string) $r['last_term']));
        return [
            'subject' => $n . '’s last class at Catalan Soccer',
            'body' => "Hi,\n\nThanks for letting us know. We’ve confirmed that " . $n . " is leaving Catalan Soccer.\n\n"
                . ($when !== '' ? $n . '’s last class will be on ' . $when . ($term !== '' ? ', at the end of the ' . $term . ' term' : '') . ".\n" : '')
                . ($term !== '' ? 'The ' . $term . " term’s payments go ahead as booked, and there’s nothing to pay after that.\n" : '')
                . "\nThe door’s always open if " . $n . " would like to come back, and our holiday camps are open to everyone." . $sign,
        ];
    }
    return [
        'subject' => 'About ' . $n . ' at Catalan Soccer',
        'body' => "Hi,\n\nThanks for getting in touch about " . $n . ".\n\n" . $sign,
    ];
}

/** GET /parent-requests/{id} */
function preq_show(int $id): void
{
    Auth::require();
    $r = preq_find($id);
    $f = Db::one('SELECT id, name, email, email2, phone FROM families WHERE id = ?', [(int) $r['family_id']]);
    render('parentreq/show', [
        'title' => 'Parent request #' . $id,
        'r' => $r,
        'f' => $f,
        'classes' => preq_child_classes($r['child_id'] !== null ? (int) $r['child_id'] : null),
        'draft' => preq_email_draft($r),
        'others' => preq_rows('r.family_id = ? AND r.id <> ?', [(int) $r['family_id'], $id], 10),
        'handler' => $r['handled_by'] ? (string) Db::value('SELECT name FROM users WHERE id = ?', [(int) $r['handled_by']]) : '',
    ]);
}

/** Both parents' emails on the family, valid and different. */
function preq_parent_emails(?array $f): array
{
    $out = [];
    foreach ([(string) ($f['email'] ?? ''), (string) ($f['email2'] ?? '')] as $e) {
        $e = strtolower(trim($e));
        if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) {
            $out[] = $e;
        }
    }
    return $out;
}

function preq_mail(string $to, string $subject, string $body): bool
{
    $from = setting('dt_mail_from', 'inbox@catalansoccer.com');
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
    if (!$ok) {
        error_log("parent requests: mail to $to failed ($subject)");
    }
    return $ok;
}

/** POST /parent-requests/{id} : mark done with what happened; optionally email both parents. */
function preq_save(int $id): void
{
    Auth::require();
    $r = preq_find($id);
    if ($r['status'] === 'done') {
        flash('That request was already dealt with.', 'bad');
        redirect('/parent-requests/' . $id);
    }
    $outcome = (string) input('outcome', '');
    if (!isset(PREQ_OUTCOMES[$outcome])) {
        flash('Pick what happened first.', 'bad');
        redirect('/parent-requests/' . $id);
    }
    $note = mb_substr(trim((string) input('staff_note', '')), 0, 500);
    $sent = [];
    if (input('send') === '1') {
        $subject = mb_substr(trim((string) input('subject', '')), 0, 150);
        $body = trim(str_replace("\r\n", "\n", (string) input('body', '')));
        if ($subject === '' || $body === '') {
            flash('The email needs a subject and a message, or untick "Email both parents".', 'bad');
            redirect('/parent-requests/' . $id);
        }
        $f = Db::one('SELECT email, email2 FROM families WHERE id = ?', [(int) $r['family_id']]);
        foreach (preq_parent_emails($f) as $to) {
            if (preq_mail($to, $subject, $body . "\n")) {
                $sent[] = $to;
            }
        }
        if (!$sent) {
            flash('The email didn’t send (no email address on the family, or the mail server refused it). Nothing was marked done.', 'bad');
            redirect('/parent-requests/' . $id);
        }
    }
    Db::run("UPDATE parent_requests SET status = 'done', outcome = ?, staff_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ? AND status = 'new'",
        [$outcome, $note, Auth::id(), $id]);
    $who = (string) (Auth::user()['name'] ?? '');
    Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $r['family_id'], 'user_id' => Auth::id(), 'author_name' => $who,
        'body' => 'Parent request #' . $id . ' (' . preq_kind_label($r) . ($r['first_name'] ? ', ' . $r['first_name'] : '') . '): ' . PREQ_OUTCOMES[$outcome] . '.'
            . ($note !== '' ? ' ' . $note : '') . ($sent ? ' Emailed ' . implode(' and ', $sent) . '.' : '')]);
    audit('parent_request_done', 'family', (int) $r['family_id'], ['request' => $id, 'outcome' => $outcome, 'emailed' => $sent]);
    flash('Request #' . $id . ' done' . ($sent ? ', and both parents emailed' : '') . '.');
    redirect('/parent-requests');
}
