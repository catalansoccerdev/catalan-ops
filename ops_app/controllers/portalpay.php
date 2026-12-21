<?php
declare(strict_types=1);

/*
 * Parent account payments, Ops side (21 Dec 2026, Matt). See portal/pay.php for the rules.
 *  - Admin → Parent account payments (/admin/parent-account): the switch (off / test families / on) and a preview of
 *    every family that would see something to pay, so it can be checked before parents see it.
 *  - Emails with a one-tap link into the parent account (valid PORTAL_LINK_HOURS, single use; after that they log in
 *    with their email as usual):
 *      welcome: "your membership is live", ticked by default on Process sale → Finalise;
 *      1-1 booked: ticked by default on Book a 1-1. Says "pay in your parent account" only when payments are on for them.
 *    Both go from bookings@ (replies to inbox@), and each leaves a note on the family and an audit entry.
 */

require_once dirname(__DIR__) . '/portal/pay.php';

const PORTAL_LINK_HOURS = 72;
const PORTAL_SITE = 'https://www.catalansoccer.com';

/** The family's email to write to ('' if none). */
function portal_family_email(array $f): string
{
    foreach (['email', 'email2'] as $k) {
        $e = strtolower(trim((string) ($f[$k] ?? '')));
        if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
            return $e;
        }
    }
    return '';
}

/** A one-tap login link for the parent account (asks for a tap first, like the emailed login links). */
function portal_link(int $familyId, string $email, int $hours = PORTAL_LINK_HOURS): string
{
    $link = bin2hex(random_bytes(24));
    Db::insert('dt_login_codes', ['family_id' => $familyId, 'email' => $email, 'code_hash' => hash('sha256', bin2hex(random_bytes(16)) . '|' . $email),
        'link_hash' => hash('sha256', $link), 'expires_at' => date('Y-m-d H:i:s', time() + $hours * 3600), 'ip' => 'ops']);
    return PORTAL_SITE . '/account/l/' . $link;
}

function portal_first_name(string $name): string
{
    $first = trim((string) strtok(trim($name), ' '));
    return $first !== '' && !preg_match('/^(mr|mrs|ms|miss|dr)\.?$/i', $first) ? $first : '';
}

/** "Monday 4:30pm class, starting Mon 4 Jan" from an Ops class. */
function portal_class_words(array $p): string
{
    $day = preg_match('/\b(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\b/i', (string) $p['name'], $m) ? ucfirst(strtolower($m[1])) : '';
    $slot = function_exists('class_slot') ? class_slot($p) : null;
    $time = $slot && $slot['time'] ? strtolower(date((int) date('i', strtotime('2000-01-01 ' . $slot['time'])) ? 'g:ia' : 'ga', strtotime('2000-01-01 ' . $slot['time']))) : '';
    $start = !empty($p['starts_on']) && $p['starts_on'] >= date('Y-m-d') ? ', starting ' . date('D j M', strtotime((string) $p['starts_on'])) : '';
    $words = trim($day . ' ' . $time);
    return ($words !== '' ? $words . ' class' : 'class') . $start;
}

/** Send and log one email to the family. */
function portal_send(array $f, string $subject, string $body, string $kind): array
{
    $to = portal_family_email($f);
    if ($to === '') {
        return [false, 'no email on the account'];
    }
    $ok = contact_email_send($to, $subject, $body);
    if ($ok) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $f['id'], 'user_id' => Auth::id(),
            'body' => mb_substr("Email sent to $to: $subject\n\n$body", 0, 4000)]);
    }
    audit('portal_email_' . $kind, 'family', (int) $f['id'], ['to' => $to, 'ok' => $ok, 'subject' => $subject]);
    return [$ok, $ok ? "emailed to $to" : 'the email didn\'t send'];
}

const PORTAL_WELCOME_SUBJECT = 'Welcome to Catalan Soccer: {children}\'s membership is live';
const PORTAL_WELCOME_TEXT = "Hi {parent},\n\nWelcome to Catalan Soccer! {children}'s membership is now live:\n{classes}\n\n"
    . "Your parent account is where you'll find {children}'s class, payments, Dream Team cards and player reports. {pay}\n\n"
    . "Tap here to open it (the link works for 3 days):\n{link}\n\nAfter that, log in any time at catalansoccer.com/account with this email address.\n\n"
    . "If anything isn't right, just reply to this email or call or WhatsApp us on 07378 342588.\n\nSee you on the pitch!";
const PORTAL_O2O_SUBJECT = '1-1 booked: {sessions_short}';
const PORTAL_O2O_TEXT = "Hi {parent},\n\nYour 1-1 is booked:\n{sessions}\n\n{pay}\n\nTo change a date, just reply to this email or call or WhatsApp us on 07378 342588.\n\nThanks!";

/** POST hook from Process sale: the "membership is live" email. */
function portal_welcome_send(int $familyId): array
{
    $f = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]);
    if (!$f) {
        return [false, 'family not found'];
    }
    $rows = Db::all("SELECT c.first_name, p.name, p.starts_on FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
        WHERE c.family_id = ? AND e.status = 'active' AND p.type = 'class' AND p.status IN ('live', 'pending') AND p.archived = 0
          AND p.name NOT LIKE 'Lapsed%' ORDER BY p.starts_on DESC, c.first_name", [$familyId]);
    $kids = [];
    $lines = [];
    foreach ($rows as $r) {
        $kids[$r['first_name']] = true;
        $lines[] = '- ' . $r['first_name'] . ': ' . portal_class_words($r);
    }
    if (!$kids) {
        foreach (Db::all('SELECT first_name FROM children WHERE family_id = ? ORDER BY first_name', [$familyId]) as $c) {
            $kids[$c['first_name']] = true;
        }
    }
    $names = array_keys($kids);
    $childWords = count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' and ' . end($names) : ($names[0] ?? 'your child');
    $email = portal_family_email($f);
    if ($email === '') {
        return [false, 'no email on the account'];
    }
    $pay = ppay_enabled(Db::pdo(), $familyId) && ppay_items(Db::pdo(), $familyId)
        ? 'There\'s a payment waiting for you there, which you can pay by card whenever suits.'
        : 'Term fees are collected as you arranged with us.';
    $vars = ['{parent}' => portal_first_name((string) $f['name']) ?: 'there', '{children}' => $childWords,
        '{classes}' => $lines ? implode("\n", $lines) : '- ' . $childWords, '{pay}' => $pay, '{link}' => portal_link($familyId, $email)];
    $subject = strtr(bk_get('portal_welcome_subject', '') ?: PORTAL_WELCOME_SUBJECT, $vars);
    $body = strtr(bk_get('portal_welcome_text', '') ?: PORTAL_WELCOME_TEXT, $vars);
    return portal_send($f, $subject, $body, 'welcome');
}

/** After booking 1-1s: one email listing them. */
function portal_o2o_send(int $familyId, array $sessionIds): array
{
    $f = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]);
    if (!$f || !$sessionIds) {
        return [false, 'nothing to send'];
    }
    $email = portal_family_email($f);
    if ($email === '') {
        return [false, 'no email on the account'];
    }
    $lines = [];
    $short = [];
    $total = 0.0;
    foreach ($sessionIds as $sid) {
        $o = o2o_session_full((int) $sid);
        if (!$o || $o['status'] !== 'booked') {
            continue;
        }
        $coach = portal_first_name((string) $o['staff_name']);
        $who = trim((string) strtok(trim((string) $o['child_name']), ' '));
        $when = date('D j M', strtotime($o['session_date'])) . ' at ' . ppay_time((string) $o['start_time']);
        $lines[] = '- ' . ($who !== '' ? $who . ', ' : '') . $when . ($coach !== '' ? ' with ' . $coach : '') . ' (' . money($o['price']) . ')';
        $short[] = date('D j M', strtotime($o['session_date']));
        $total += (float) $o['price'];
    }
    if (!$lines) {
        return [false, 'nothing to send'];
    }
    $payOn = ppay_enabled(Db::pdo(), $familyId);
    $pay = $payOn
        ? 'You can pay ' . (count($lines) > 1 ? 'for each one' : 'for it') . ' in your parent account whenever suits. Tap here to open it (the link works for 3 days):' . "\n"
            . portal_link($familyId, $email) . "\n\nAfter that, log in any time at catalansoccer.com/account with this email address."
        : 'Total: ' . money($total) . '.';
    $vars = ['{parent}' => portal_first_name((string) $f['name']) ?: 'there', '{sessions}' => implode("\n", $lines),
        '{sessions_short}' => implode(', ', array_slice($short, 0, 3)) . (count($short) > 3 ? ' and ' . (count($short) - 3) . ' more' : ''), '{pay}' => $pay];
    $subject = strtr(bk_get('portal_o2o_subject', '') ?: PORTAL_O2O_SUBJECT, $vars);
    $body = strtr(bk_get('portal_o2o_text', '') ?: PORTAL_O2O_TEXT, $vars);
    return portal_send($f, $subject, $body, 'o2o');
}

/** Every family that would see something to pay, for the admin preview: [family row + items]. */
function portal_pay_preview(): array
{
    $pdo = Db::pdo();
    ppay_ready($pdo);
    $fids = array_map('intval', array_column(Db::all("SELECT DISTINCT i.family_id FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
        WHERE i.legacy_id IS NULL AND i.legacy_key IS NULL AND i.status IN ('not_paid','part_paid') AND i.total > i.paid_amount + 0.009
          AND COALESCE(i.method, '') <> 'DIRECT_DEBIT' AND (p.type IS NULL OR p.type <> 'class' OR i.method = 'CARD')"), 'family_id'));
    $out = [];
    foreach ($fids as $fid) {
        $items = ppay_items($pdo, $fid);
        if ($items) {
            $f = Db::one('SELECT id, name, legacy_id, email, email2 FROM families WHERE id = ?', [$fid]);
            if ($f) {
                $out[] = $f + ['items' => $items, 'total' => round(array_sum(array_column($items, 'owed')), 2), 'live' => ppay_enabled($pdo, $fid)];
            }
        }
    }
    usort($out, fn ($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']));
    return $out;
}

/** GET /admin/parent-account */
function admin_parent_account(): void
{
    Auth::require();
    $mode = strtolower(bk_get('portal_pay', '') ?: 'test');
    $testIds = array_filter(array_map('intval', preg_split('/[^0-9]+/', bk_get('portal_pay_families', '')) ?: []));
    $test = $testIds ? Db::all('SELECT id, name, legacy_id FROM families WHERE id IN (' . implode(',', $testIds) . ')') : [];
    $paid = [];
    try {
        ppay_ready(Db::pdo());
        $paid = Db::all("SELECT pp.*, f.name AS family FROM portal_invoice_pays pp LEFT JOIN families f ON f.id = pp.family_id WHERE pp.status = 'paid' ORDER BY pp.paid_at DESC LIMIT 20");
    } catch (Throwable $e) {
        $paid = [];
    }
    render('admin/parent_account', ['title' => 'Parent account payments', 'mode' => $mode, 'test' => $test, 'preview' => portal_pay_preview(), 'paid' => $paid,
        'canEdit' => Auth::isAdmin() || Auth::canSeeFinance()]);
}

/** POST /admin/parent-account */
function admin_parent_account_save(): void
{
    Auth::require();
    if (!Auth::isAdmin() && !Auth::canSeeFinance()) {
        flash('Only admins and finance logins can change this.', 'bad');
        redirect('/admin/parent-account');
    }
    $mode = (string) input('mode', 'test');
    $mode = in_array($mode, ['off', 'test', 'on'], true) ? $mode : 'test';
    $ids = [];
    foreach (preg_split('/[\s,]+/', (string) input('test_cs', '')) ?: [] as $cs) {
        if (preg_match('/^(?:[A-H]?CS[A-Z]?)?0*(\d{3,})$/i', trim($cs), $m) && ($fid = Db::value('SELECT id FROM families WHERE legacy_id = ?', [(int) $m[1]]))) {
            $ids[] = (int) $fid;
        }
    }
    $before = bk_get('portal_pay', '') ?: 'test';
    bk_set('portal_pay', $mode);
    bk_set('portal_pay_families', implode(',', array_unique($ids)));
    audit('portal_pay_switch', null, null, ['from' => $before, 'to' => $mode, 'test_families' => $ids]);
    flash('Saved: payments in the parent account are ' . ['off' => 'off', 'test' => 'on for the test families only (' . count($ids) . ')', 'on' => 'on for everyone'][$mode] . '.');
    redirect('/admin/parent-account');
}
