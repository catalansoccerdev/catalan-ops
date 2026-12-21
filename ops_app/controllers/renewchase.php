<?php
declare(strict_types=1);

/*
 * Renewal chase list (21 Dec 2026, Ops improvement list "Retention and sales"). GET /retention/chase
 * Each term: the families with a child in this term's classes who isn't in a class for next term yet (and hasn't said
 * they're not renewing). One tap sends a pre-written text (Esendex) or email; the result of each contact is logged
 * (renew_chase table, plus a note on the family). Counts the same way as the Retention grid (retgrid.php): real
 * classes only, trials don't count as being in next term.
 * Wording: settings renew_sms_text, renew_email_subject, renew_email_text ({parent}, {child}, {term}).
 */

const RENEW_OUTCOMES = [
    'renewing' => 'Says they\'re renewing',
    'thinking' => 'Thinking about it',
    'not_renewing' => 'Not coming back',
    'no_answer' => 'No answer',
    'wrong_number' => 'Wrong number',
    'other' => 'Other (see note)',
];
const RENEW_SMS_TEXT = "Hi {parent}, it's Catalan Soccer. We'd love {child} back for {term}! To keep their place, call or WhatsApp us on 07378 342588. Thanks";
const RENEW_EMAIL_SUBJECT = 'Keeping {child}\'s place for {term}';
const RENEW_EMAIL_TEXT = "Hi {parent},\n\n"
    . "We'd love to see {child} back at Catalan Soccer for {term}.\n\n"
    . "{child} isn't booked into a class for next term yet. To keep their place, just reply to this email, or call or WhatsApp us on 07378 342588, "
    . "and we'll get it sorted.\n\n"
    . "If anything has changed (a different day or time would suit better, or you're taking a break), let us know too and we'll help.\n\n"
    . "Thanks,\nThe Catalan Soccer team";

function renew_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS renew_chase (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        term_from DATE NOT NULL,
        kind VARCHAR(12) NOT NULL,
        outcome VARCHAR(20) NULL,
        note VARCHAR(500) NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_rc_family (family_id, term_from),
        INDEX idx_rc_term (term_from, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** The term being renewed from and the one being renewed into: [from, to, label, nextFrom, nextTo, nextLabel]. */
function renew_terms(?string $date = null): array
{
    [$from, $to, $label] = term_range($date ?? date('Y-m-d'));
    [$nFrom, $nTo, $nLabel] = term_range(date('Y-m-d', strtotime($to . ' +1 day')));
    return [$from, $to, $label, $nFrom, $nTo, $nLabel];
}

/**
 * Families to chase: [family_id => ['family' => row, 'kids' => [[child, class], …], 'last' => last chase row|null, 'chases' => n]],
 * plus how many children are marked not renewing (left off the list) and whether next term's classes exist yet.
 */
function renew_data(): array
{
    renew_table();
    [$from, $to, $label, $nFrom, $nTo, $nLabel] = renew_terms();
    $classes = retg_term_classes($from, $to);
    $next = retg_term_classes($nFrom, $nTo);
    $byId = [];
    foreach ($classes as $c) {
        $byId[(int) $c['id']] = $c;
    }
    $inNext = [];
    foreach (retg_enrolments(array_map(fn($n) => (int) $n['id'], $next)) as $kids) {
        foreach ($kids as $cid => $k) {
            if (!$k['trial']) {
                $inNext[$cid] = true;
            }
        }
    }
    $chase = [];
    $notRenewing = 0;
    foreach (retg_enrolments(array_keys($byId)) as $pid => $kids) {
        foreach ($kids as $cid => $k) {
            if ($k['trial'] || isset($inNext[$cid])) {
                continue;
            }
            if ($k['nr']) {
                $notRenewing++;
                continue;
            }
            $chase[$cid][] = $pid;
        }
    }
    $out = [];
    if ($chase && $next) {
        $in = implode(',', array_map('intval', array_keys($chase)));
        $kidRows = Db::all("SELECT c.id, c.first_name, c.last_name, c.family_id, f.name AS family, f.phone, f.phone2, f.email, f.email2, f.legacy_id, f.membership_status
            FROM children c JOIN families f ON f.id = c.family_id WHERE c.id IN ($in) ORDER BY f.name, c.first_name");
        foreach ($kidRows as $k) {
            $fid = (int) $k['family_id'];
            $out[$fid] ??= ['family' => ['id' => $fid, 'name' => $k['family'], 'phone' => $k['phone'], 'phone2' => $k['phone2'], 'email' => $k['email'],
                'email2' => $k['email2'], 'legacy_id' => $k['legacy_id'], 'membership_status' => $k['membership_status']], 'kids' => [], 'last' => null, 'chases' => 0];
            foreach ($chase[(int) $k['id']] as $pid) {
                $out[$fid]['kids'][] = ['id' => (int) $k['id'], 'name' => trim($k['first_name'] . ' ' . $k['last_name']), 'first' => (string) $k['first_name'],
                    'class_id' => $pid, 'class' => (string) $byId[$pid]['name']];
            }
        }
        if ($out) {
            $fin = implode(',', array_keys($out));
            foreach (Db::all("SELECT r.*, u.name AS who FROM renew_chase r LEFT JOIN users u ON u.id = r.user_id
                WHERE r.term_from = ? AND r.family_id IN ($fin) ORDER BY r.created_at, r.id", [$from]) as $r) {
                $out[(int) $r['family_id']]['last'] = $r;
                $out[(int) $r['family_id']]['chases']++;
                if ($r['outcome']) {
                    $out[(int) $r['family_id']]['outcome'] = $r;
                }
            }
        }
    }
    return ['families' => $out, 'not_renewing' => $notRenewing, 'next_ready' => (bool) $next, 'from' => $from, 'label' => $label, 'next_label' => $nLabel];
}

/** Parent's first name and the children's first names for the wording. */
function renew_words(array $row, string $term): array
{
    $words = preg_split('/\s+/', trim((string) $row['family']['name'])) ?: [];
    while ($words && preg_match('/^(mr|mrs|ms|miss|dr|mx)\.?$/i', $words[0])) {
        array_shift($words);
    }
    $first = ucfirst(mb_strtolower((string) ($words[0] ?? '')));
    if ($first === '' || str_contains($first, '@') || preg_match('/\d/', $first)) {
        $first = 'there';
    }
    $kids = array_values(array_unique(array_filter(array_map(fn($k) => ucfirst(trim($k['first'])), $row['kids']))));
    $child = count($kids) > 1 ? implode(', ', array_slice($kids, 0, -1)) . ' and ' . end($kids) : ($kids[0] ?? 'your child');
    return ['{parent}' => $first, '{child}' => $child, '{term}' => str_replace('–', '-', $term)];
}

/** GET /retention/chase */
function renew_chase_page(): void
{
    Auth::require();
    $d = renew_data();
    $show = (string) input('show', 'all') === 'new' ? 'new' : 'all';
    $rows = $d['families'];
    if ($show === 'new') {
        $rows = array_filter($rows, fn($r) => !$r['chases']);
    }
    render('classes/renew_chase', $d + ['rows' => $rows, 'show' => $show, 'smsReady' => function_exists('sms_ready') && sms_ready(),
        'smsText' => bk_get('renew_sms_text', RENEW_SMS_TEXT) ?: RENEW_SMS_TEXT, 'title' => 'Renewal chase list']);
}

/** One family on the list for this term, or a redirect back with a message. */
function renew_row_or_back(int $fid): array
{
    $d = renew_data();
    if (!isset($d['families'][$fid])) {
        flash('That family isn\'t on the chase list any more (their child may already be in a class for next term).', 'warn');
        redirect('/retention/chase');
    }
    return [$d, $d['families'][$fid]];
}

function renew_log(int $fid, string $from, string $kind, ?string $outcome, string $note): void
{
    renew_table();
    Db::insert('renew_chase', ['family_id' => $fid, 'term_from' => $from, 'kind' => $kind, 'outcome' => $outcome, 'note' => $note !== '' ? mb_substr($note, 0, 500) : null, 'user_id' => Auth::id()]);
}

/** Sent the same way to this family in the last 10 minutes (a double tap)? */
function renew_recent(int $fid, string $kind): bool
{
    renew_table();
    return (bool) Db::value("SELECT 1 FROM renew_chase WHERE family_id = ? AND kind = ? AND created_at > NOW() - INTERVAL 10 MINUTE LIMIT 1", [$fid, $kind]);
}

/** POST /retention/chase/{id}/text */
function renew_chase_text(int $fid): void
{
    Auth::require();
    [$d, $row] = renew_row_or_back($fid);
    $to = sms_mobile($row['family']['phone']) ?: sms_mobile($row['family']['phone2']);
    if ($to === '') {
        flash($row['family']['name'] . ' has no mobile number. Try the email instead, or add a number on their page.', 'bad');
        redirect('/retention/chase#f' . $fid);
    }
    if (renew_recent($fid, 'text')) {
        flash('A text already went to ' . $row['family']['name'] . ' in the last few minutes.', 'warn');
        redirect('/retention/chase#f' . $fid);
    }
    $body = strtr(bk_get('renew_sms_text', RENEW_SMS_TEXT) ?: RENEW_SMS_TEXT, renew_words($row, $d['next_label']));
    $r = sms_send([['to' => $to, 'body' => $body]]);
    if (!$r['ok']) {
        flash('The text wasn\'t sent. ' . $r['error'], 'bad');
        redirect('/retention/chase#f' . $fid);
    }
    renew_log($fid, $d['from'], 'text', null, $body);
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(), 'body' => 'Renewal text sent to ' . $to . ': "' . $body . '"']);
    audit('renew_text', 'family', $fid, ['to' => $to]);
    flash('Text sent to ' . $row['family']['name'] . '.');
    redirect('/retention/chase#f' . $fid);
}

/** POST /retention/chase/{id}/email */
function renew_chase_email(int $fid): void
{
    Auth::require();
    [$d, $row] = renew_row_or_back($fid);
    $to = '';
    foreach ([$row['family']['email'], $row['family']['email2']] as $e) {
        if (filter_var(trim((string) $e), FILTER_VALIDATE_EMAIL)) {
            $to = trim((string) $e);
            break;
        }
    }
    if ($to === '') {
        flash($row['family']['name'] . ' has no email address. Try a text, or add an email on their page.', 'bad');
        redirect('/retention/chase#f' . $fid);
    }
    if (renew_recent($fid, 'email')) {
        flash('An email already went to ' . $row['family']['name'] . ' in the last few minutes.', 'warn');
        redirect('/retention/chase#f' . $fid);
    }
    $map = renew_words($row, $d['next_label']);
    $subject = strtr(bk_get('renew_email_subject', RENEW_EMAIL_SUBJECT) ?: RENEW_EMAIL_SUBJECT, $map);
    $body = strtr(bk_get('renew_email_text', RENEW_EMAIL_TEXT) ?: RENEW_EMAIL_TEXT, $map);
    if (!contact_email_send($to, $subject, $body)) {
        flash('The email couldn\'t be sent.', 'bad');
        redirect('/retention/chase#f' . $fid);
    }
    renew_log($fid, $d['from'], 'email', null, $subject);
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(), 'body' => 'Renewal email sent to ' . $to . ': "' . $subject . '"']);
    audit('renew_email', 'family', $fid, ['to' => $to]);
    flash('Email sent to ' . $row['family']['name'] . ' (' . $to . ').');
    redirect('/retention/chase#f' . $fid);
}

/** POST /retention/chase/{id}/result — log how a contact went. */
function renew_chase_result(int $fid): void
{
    Auth::require();
    [$d, $row] = renew_row_or_back($fid);
    $outcome = (string) input('outcome', '');
    $note = trim((string) input('note', ''));
    if (!isset(RENEW_OUTCOMES[$outcome])) {
        flash('Pick how it went.', 'bad');
        redirect('/retention/chase#f' . $fid);
    }
    renew_log($fid, $d['from'], 'result', $outcome, $note);
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
        'body' => 'Renewal chase for ' . $d['next_label'] . ': ' . RENEW_OUTCOMES[$outcome] . ($note !== '' ? '. ' . $note : '')]);
    audit('renew_result', 'family', $fid, ['outcome' => $outcome]);
    flash('Logged for ' . $row['family']['name'] . ': ' . RENEW_OUTCOMES[$outcome] . '.'
        . ($outcome === 'not_renewing' ? ' To take them off next term, mark the child not renewing on their class.' : ''));
    redirect('/retention/chase#f' . $fid);
}
