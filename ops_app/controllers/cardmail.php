<?php
declare(strict_types=1);

/*
 * Breathe Payments card emails → Ops (16 Nov 2026, Matt). The "Breathe Payments Payment Notification - …" emails that
 * arrive at accounts@ are read from the Ops Mail index (mail_msgs) every 15 minutes (cron/dd_mail.php).
 * Customer matched by the email address on the payment (family email/email2), else by exact name.
 *  - Success: recorded as a CARD payment on an unpaid invoice when it's clear (an invoice owing exactly that amount, or the
 *    oldest unpaid invoice that can take it); otherwise a note plus a task for accounts to record it. CARD DECLINED tag removed.
 *  - Failed (insufficient funds, declined, 3DS, expired/lost card …): CARD DECLINED tag plus one open chase task per family.
 * Each Breathe transaction reference is handled once (table card_emails). Only emails from the switch-on time are acted on.
 */

const CARDMAIL_TAG = 'CARD DECLINED';

function cardmail_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS card_emails (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        txref VARCHAR(60) NOT NULL,
        msg_id INT UNSIGNED NULL,
        paid_at DATETIME NULL,
        response VARCHAR(160) NOT NULL DEFAULT '',
        success TINYINT(1) NOT NULL DEFAULT 0,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        order_ref VARCHAR(120) NULL,
        name VARCHAR(190) NULL,
        email VARCHAR(190) NULL,
        postcode VARCHAR(20) NULL,
        family_id INT UNSIGNED NULL,
        action VARCHAR(40) NOT NULL DEFAULT '',
        invoice_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_card_tx (txref), KEY idx_card_fam (family_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** Pull the fields out of a Breathe notification's text. */
function cardmail_parse(string $subject, string $text): ?array
{
    // 20 Nov 2026: Breathe's emails pad values with non-breaking spaces ("W Tsang&nbsp;&nbsp;"), which \s doesn't catch,
    // so the stored name/email kept them. Turn them into normal spaces first.
    $t = preg_replace('/\s+/', ' ', str_replace(["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\xAF"], ' ', $text));
    $get = function (string $label, string $stop) use ($t): string {
        return preg_match('/' . $label . '\s*:\s*(.*?)\s*(?=' . $stop . ')/i', $t, $m) ? trim($m[1]) : '';
    };
    $tx = $get('Transaction Reference', 'Order Ref|Customer Details|$');
    if ($tx === '') {
        return null;
    }
    $resp = $get('ISO Response', 'Time\s*:');
    if ($resp === '' && preg_match('/Notification\s*-\s*(.+)$/i', $subject, $m)) {
        $resp = trim($m[1]);
    }
    $amt = $get('Amount', 'Transaction Reference');
    $time = preg_match('/Time\s*:\s*(\d{1,2}\/\d{1,2}\/\d{4}\s+\d{1,2}:\d{2}:\d{2})/i', $t, $tm) ? $tm[1] : $get('Time', 'Amount');
    $dt = DateTime::createFromFormat('d/m/Y H:i:s', $time) ?: null;
    return [
        'txref' => mb_substr($tx, 0, 60),
        'response' => mb_substr($resp, 0, 160),
        'success' => (bool) preg_match('/^(success|auth\s*:)/i', $resp),
        'amount' => round((float) preg_replace('/[^\d.]/', '', $amt), 2),
        'paid_at' => $dt ? $dt->format('Y-m-d H:i:s') : null,
        'order_ref' => trim(mb_substr($get('Order Ref', 'Customer Details|$'), 0, 120)),
        'name' => mb_substr($get('Name', 'Address\s*:|Postcode\s*:|Email\s*:|To view|$'), 0, 190),
        'postcode' => mb_substr(strtoupper($get('Postcode', 'Email\s*:|To view|$')), 0, 20),
        'email' => mb_strtolower(mb_substr($get('Email', 'To view|Please note|$'), 0, 190)),
    ];
}

function cardmail_family(array $c): ?int
{
    if ($c['email'] !== '' && str_contains($c['email'], '@')) {
        $ids = array_column(Db::all('SELECT id FROM families WHERE LOWER(email) = ? OR LOWER(email2) = ? LIMIT 3', [$c['email'], $c['email']]), 'id');
        if (count($ids) === 1) {
            return (int) $ids[0];
        }
    }
    if ($c['name'] !== '') {
        $ids = array_column(Db::all('SELECT id FROM families WHERE LOWER(name) = LOWER(?) LIMIT 3', [$c['name']]), 'id');
        if (count($ids) === 1) {
            return (int) $ids[0];
        }
    }
    return null;
}

/** The invoice a card payment clearly belongs to, or null. */
function cardmail_invoice(int $fid, float $amount): ?array
{
    $open = Db::all("SELECT id, total, paid_amount, issued_on, programme_id, description FROM invoices WHERE family_id = ? AND status IN ('not_paid','part_paid') AND total - paid_amount > 0.004 ORDER BY issued_on, id", [$fid]);
    foreach ($open as $i) {
        if (abs(((float) $i['total'] - (float) $i['paid_amount']) - $amount) < 0.005) {
            return $i;
        }
    }
    // 17 Nov 2026: only an exact match is "clear"; anything else goes to accounts as a task (avoids landing on next term's invoice)
    return null;
}

function cardmail_task(int $fid, string $title): void
{
    $board = defined('DD_TASK_BOARD') ? DD_TASK_BOARD : 'Accounts';
    $prefix = mb_substr($title, 0, 30);
    $ex = Db::value("SELECT id FROM tasks WHERE related_type = 'family' AND related_id = ? AND done_at IS NULL AND title LIKE ? LIMIT 1", [$fid, $prefix . '%']);
    if ($ex) {
        Db::run('UPDATE tasks SET title = ? WHERE id = ?', [mb_substr($title, 0, 250), $ex]);
        return;
    }
    Db::insert('tasks', ['title' => mb_substr($title, 0, 250), 'board' => $board, 'due_on' => date('Y-m-d', strtotime('+1 day')),
        'related_type' => 'family', 'related_id' => $fid]);
}

/** What Ops would do (or does, when $apply) with one parsed card email. Returns the action name. */
function cardmail_handle(array $c, ?int $msgId, bool $apply): string
{
    if (Db::value('SELECT id FROM card_emails WHERE txref = ?', [$c['txref']])) {
        return 'already';
    }
    $fid = cardmail_family($c);
    $who = $c['name'] !== '' ? $c['name'] : 'customer';
    $when = $c['paid_at'] ? date('j M', strtotime($c['paid_at'])) : '';
    $action = 'unmatched';
    $invId = null;
    if ($fid) {
        if ($c['success']) {
            $day = substr((string) ($c['paid_at'] ?: date('Y-m-d')), 0, 10);
            // Staff often record a card payment themselves when they take it (Log a sale, Add payment): don't count it twice
            // 17 Nov 2026: staff may record it days later, split it (e.g. 2 x £50) or pick the wrong method, so any payments
            // recorded for this family from 3 days before to 7 days after that add up to the amount count as "already recorded"
            $near = (float) Db::value("SELECT COALESCE(SUM(ip.amount), 0) FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
                WHERE i.family_id = ? AND ip.paid_on BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 7 DAY
                  AND (ip.ext_ref IS NULL OR ip.ext_ref NOT LIKE 'BP:%') AND (ip.source IS NULL OR ip.source NOT IN ('smartdebit'))", [$fid, $day, $day]);
            $dup = $near >= $c['amount'] - 0.004;
            if (Db::value('SELECT id FROM invoice_payments WHERE ext_ref = ?', ['BP:' . $c['txref']])) {
                $action = 'already';
            } elseif ($dup) {
                $action = 'already_by_staff';
            } elseif ($c['amount'] < 1) {
                $action = 'tiny';
            } elseif ($inv = cardmail_invoice($fid, $c['amount'])) {
                $action = 'recorded';
                $invId = (int) $inv['id'];
                if ($apply) {
                    Db::insert('invoice_payments', ['invoice_id' => $invId, 'amount' => $c['amount'], 'paid_on' => substr((string) ($c['paid_at'] ?: date('Y-m-d')), 0, 10),
                        'method' => 'CARD', 'note' => 'Breathe card payment' . ($c['order_ref'] !== '' ? ' (' . $c['order_ref'] . ')' : '') . ', ref ' . $c['txref'],
                        'source' => 'breathe', 'ext_ref' => 'BP:' . $c['txref']]);
                    invoice_apply_payment_change($invId, $c['amount']);
                }
            } else {
                $action = 'task_record';
                if ($apply) {
                    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Ops (automatic)',
                        'body' => 'Card payment received (Breathe' . ($when ? ', ' . $when : '') . '): ' . money($c['amount']) . ($c['order_ref'] !== '' ? ' for "' . $c['order_ref'] . '"' : '')
                            . ', ref ' . $c['txref'] . '. Not recorded automatically: no unpaid invoice matches this amount.']);
                    cardmail_task($fid, 'Card payment ' . money($c['amount']) . ' received from ' . $who . ' (Breathe ' . $when . '): record it on the right invoice. Ref ' . $c['txref']);
                }
            }
            if ($apply) {
                Db::run("UPDATE card_sms SET status = 'cancelled' WHERE family_id = ? AND status = 'pending'", [$fid]);
                $tid = Db::value('SELECT id FROM tags WHERE name = ?', [CARDMAIL_TAG]);
                if ($tid) {
                    Db::run("DELETE FROM taggings WHERE tag_id = ? AND related_type = 'family' AND related_id = ?", [$tid, $fid]);
                }
            }
        } else {
            $action = 'declined';
            if ($apply) {
                if (function_exists('tag_add')) {
                    tag_add('family', $fid, CARDMAIL_TAG);
                }
                cardmail_task($fid, 'Chase failed card payment: ' . $who . ' ' . money($c['amount']) . ' (' . $c['response'] . ', ' . $when . ')');
                cardmail_sms_queue($fid, $c);
            }
        }
    }
    // 17 Nov 2026 (Matt): a payment Ops can't match to a customer becomes a task too, so nobody needs to check Breathe
    if (!$fid && $apply && $c['amount'] >= 1) {
        $board = defined('DD_TASK_BOARD') ? DD_TASK_BOARD : 'Accounts';
        $whoFull = $who . ($c['email'] !== '' ? ' (' . $c['email'] . ')' : '') . ($c['postcode'] !== '' ? ', ' . $c['postcode'] : '');
        $title = $c['success']
            ? 'Breathe card payment ' . money($c['amount']) . ' from ' . $whoFull . ($when ? ' on ' . $when : '') . ($c['order_ref'] !== '' ? ' for "' . $c['order_ref'] . '"' : '') . ': no matching customer in Ops. Find them, add the email to their account and record it. Ref ' . $c['txref']
            : 'Breathe card payment FAILED ' . money($c['amount']) . ' for ' . $whoFull . ' (' . $c['response'] . ($when ? ', ' . $when : '') . '): no matching customer in Ops. Find them and chase. Ref ' . $c['txref'];
        Db::insert('tasks', ['title' => mb_substr($title, 0, 250), 'board' => $board, 'due_on' => date('Y-m-d', strtotime('+1 day'))]);
        $action = $c['success'] ? 'unmatched_task' : 'unmatched_declined_task';
    }
    if ($apply) {
        Db::insert('card_emails', ['txref' => $c['txref'], 'msg_id' => $msgId, 'paid_at' => $c['paid_at'], 'response' => $c['response'], 'success' => $c['success'] ? 1 : 0,
            'amount' => $c['amount'], 'order_ref' => $c['order_ref'] ?: null, 'name' => $c['name'] ?: null, 'email' => $c['email'] ?: null, 'postcode' => $c['postcode'] ?: null,
            'family_id' => $fid, 'action' => $action, 'invoice_id' => $invId]);
    }
    return $action;
}

/** Scan recent Breathe emails. $apply false = dry run (nothing written). */
function cardmail_scan(int $days = 3, bool $apply = true): array
{
    cardmail_table();
    cardmail_sms_table();
    $from = bk_get('cardmail_from', '');
    if ($from === '') {
        $from = date('Y-m-d H:i:s');
        bk_set('cardmail_from', $from);
    }
    $since = max($from, date('Y-m-d H:i:s', strtotime("-$days days")));
    if (!$apply) {
        $since = date('Y-m-d H:i:s', strtotime("-$days days"));
    }
    $res = ['seen' => 0, 'recorded' => 0, 'task_record' => 0, 'declined' => 0, 'unmatched' => 0, 'already' => 0, 'rows' => []];
    $msgs = Db::all("SELECT * FROM mail_msgs WHERE from_addr LIKE '%breathepay%' AND subject LIKE '%Payment Notification - %' AND outgoing = 0 AND msg_date >= ? ORDER BY msg_date", [$since]);
    foreach ($msgs as $m) {
        $l = function_exists('mx_load') ? mx_load($m) : null;
        $text = '';
        if ($l) {
            $text = trim((string) ($l['plain'] ?? $l['text'] ?? ''));
            if ($text === '' && !empty($l['html'])) {
                $text = mx_html_text((string) $l['html']);
            }
        }
        if ($text === '') {
            [$plain, $html] = mx_bodies(mx_parse((string) @file_get_contents((string) mx_msg_path($m))));
            $text = trim((string) $plain) !== '' ? (string) $plain : mx_html_text((string) $html);
        }
        $c = cardmail_parse((string) $m['subject'], $text);
        if (!$c) {
            continue;
        }
        $res['seen']++;
        try {
            $a = cardmail_handle($c, (int) $m['id'], $apply);
        } catch (Throwable $ex) {
            error_log('cardmail: ' . $ex->getMessage());
            $a = 'error';
        }
        $res[$a] = ($res[$a] ?? 0) + 1;
        if (!$apply) {
            $res['rows'][] = [$c['paid_at'], $c['response'], $c['amount'], $c['order_ref'], $a];
        }
    }
    return $res;
}

/* ---------- Text to the parent when a card payment fails (17 Nov 2026, Matt) ----------
 * Every failed attempt queues one text, sent between 9am and 7pm (overnight failures wait until 9am).
 * Cancelled if a successful card payment from the family comes in first. Wording: SMS template "Card payment failed (automatic)".
 */

const CARDMAIL_SMS_TPL = 'Card payment failed (automatic)';
const CARDMAIL_SMS_DEFAULT = "Hi {parent}, your card payment of {amount} to Catalan Soccer didn't go through. Please call or WhatsApp us on 07378 342588 asap so we can sort it. Thanks";

function cardmail_sms_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS card_sms (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        txref VARCHAR(60) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        send_after DATETIME NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        sent_at DATETIME NULL,
        error VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_card_sms_tx (txref), KEY idx_card_sms_due (status, send_after)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** The wording, editable as an SMS template (created the first time with the agreed text). */
function cardmail_sms_text(): string
{
    try {
        if (function_exists('sms_templates_table')) {
            sms_templates_table();
            $b = Db::value('SELECT body FROM sms_templates WHERE name = ?', [CARDMAIL_SMS_TPL]);
            if ($b === null || $b === false) {
                Db::insert('sms_templates', ['name' => CARDMAIL_SMS_TPL, 'body' => CARDMAIL_SMS_DEFAULT]);
                return CARDMAIL_SMS_DEFAULT;
            }
            if (trim((string) $b) !== '') {
                return (string) $b;
            }
        }
    } catch (Throwable $ex) {
        error_log('cardmail sms tpl: ' . $ex->getMessage());
    }
    return CARDMAIL_SMS_DEFAULT;
}

/** Next time a text may go out: now if it's 9am–7pm, otherwise 9am next. */
function cardmail_sms_when(?int $now = null): string
{
    $now = $now ?? time();
    $h = (int) date('G', $now);
    if ($h >= 9 && $h < 19) {
        return date('Y-m-d H:i:s', $now);
    }
    $day = $h >= 19 ? strtotime('tomorrow', $now) : strtotime('today', $now);
    return date('Y-m-d 09:00:00', $day);
}

function cardmail_sms_queue(int $fid, array $c): void
{
    try {
        cardmail_sms_table();
        Db::run('INSERT IGNORE INTO card_sms (family_id, txref, amount, send_after) VALUES (?, ?, ?, ?)', [$fid, $c['txref'], $c['amount'], cardmail_sms_when()]);
    } catch (Throwable $ex) {
        error_log('cardmail sms queue: ' . $ex->getMessage());
    }
}

/** Send the texts that are due (cron). */
function cardmail_sms_run(): array
{
    cardmail_sms_table();
    $res = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
    $h = (int) date('G');
    if ($h < 9 || $h >= 19 || !function_exists('sms_send') || !function_exists('sms_ready') || !sms_ready()) {
        return $res;
    }
    $tpl = cardmail_sms_text();
    foreach (Db::all("SELECT * FROM card_sms WHERE status = 'pending' AND send_after <= NOW() ORDER BY id LIMIT 30") as $q) {
        $f = Db::one('SELECT * FROM families WHERE id = ?', [(int) $q['family_id']]);
        $to = '';
        foreach (['mobile', 'phone', 'phone2', 'mobile2'] as $k) {
            if ($f && !empty($f[$k]) && ($to = sms_mobile((string) $f[$k])) !== '') {
                break;
            }
        }
        if (!$f || $to === '') {
            Db::run("UPDATE card_sms SET status = 'no_mobile' WHERE id = ?", [$q['id']]);
            $res['skipped']++;
            continue;
        }
        $first = trim((string) strtok(trim((string) $f['name']), ' ')) ?: 'there';
        $first = mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
        $body = strtr($tpl, ['{parent}' => $first, '[parent]' => $first, '{amount}' => money((float) $q['amount']), '[amount]' => money((float) $q['amount'])]);
        $r = sms_send([['to' => $to, 'body' => $body]]);
        if (!empty($r['ok'])) {
            Db::run("UPDATE card_sms SET status = 'sent', sent_at = NOW() WHERE id = ?", [$q['id']]);
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $f['id'], 'author_name' => 'Ops (automatic)',
                'body' => 'Text sent (card payment failed) to ' . $to . ': "' . $body . '"']);
            $res['sent']++;
        } else {
            Db::run("UPDATE card_sms SET status = 'failed', error = ? WHERE id = ?", [mb_substr((string) ($r['error'] ?? ''), 0, 250), $q['id']]);
            $res['failed']++;
        }
    }
    return $res;
}


/* ---------- Re-check unmatched payments (20 Nov 2026, Matt) ----------
 * A Breathe payment that arrives before the customer's email (or name) is on their account can't be matched, so it
 * becomes a "no matching customer" task. Every 15 minutes, for 7 days, those payments are checked again: as soon as
 * someone adds the email to the account, the payment is handled as normal (recorded on the matching invoice, or a
 * "record it" task on the family), the old task is ticked off and a note goes on the account.
 */

/** The plain text of a stored email. */
function cardmail_msg_text(array $m): string
{
    $l = function_exists('mx_load') ? mx_load($m) : null;
    $text = '';
    if ($l) {
        $text = trim((string) ($l['plain'] ?? $l['text'] ?? ''));
        if ($text === '' && !empty($l['html'])) {
            $text = mx_html_text((string) $l['html']);
        }
    }
    if ($text === '') {
        [$plain, $html] = mx_bodies(mx_parse((string) @file_get_contents((string) mx_msg_path($m))));
        $text = trim((string) $plain) !== '' ? (string) $plain : mx_html_text((string) $html);
    }
    return $text;
}

function cardmail_recheck(int $days = 7): array
{
    cardmail_table();
    $res = ['matched' => 0, 'rows' => []];
    foreach (Db::all(
        "SELECT * FROM card_emails WHERE family_id IS NULL AND action LIKE 'unmatched%' AND msg_id IS NOT NULL AND created_at >= ? ORDER BY id",
        [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))]
    ) as $r) {
        $fid = cardmail_family(['email' => mb_strtolower(trim((string) $r['email'])), 'name' => trim((string) $r['name'])]);
        if (!$fid) {
            continue;
        }
        $m = Db::one('SELECT * FROM mail_msgs WHERE id = ?', [(int) $r['msg_id']]);
        $p = $m ? cardmail_parse((string) $m['subject'], cardmail_msg_text($m)) : null;
        if (!$p || $p['txref'] === '') {
            continue;
        }
        Db::run('DELETE FROM card_emails WHERE id = ?', [$r['id']]);
        $a = cardmail_handle($p, (int) $m['id'], true);
        Db::run("UPDATE tasks SET done_at = NOW() WHERE done_at IS NULL AND related_id IS NULL AND title LIKE ?", ['%' . $p['txref'] . '%']);
        $what = ['recorded' => 'recorded on the matching invoice', 'already' => 'already recorded', 'already_by_staff' => 'already recorded by staff',
            'task_record' => 'no unpaid invoice matches the amount, so there is a task to record it', 'declined' => 'it was a failed payment: chase task added', 'tiny' => 'under £1, not recorded'][$a] ?? $a;
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Ops (automatic)',
            'body' => 'Breathe card payment of ' . money((float) $p['amount']) . ($p['paid_at'] ? ' (' . date('j M g:ia', strtotime((string) $p['paid_at'])) . ')' : '')
                . ' matched to this account later, once their email/name was on it: ' . $what . '. Ref ' . $p['txref'] . '.']);
        $res['matched']++;
        $res['rows'][] = [$fid, $p['amount'], $a];
    }
    return $res;
}
