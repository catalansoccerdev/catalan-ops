<?php
declare(strict_types=1);

/*
 * Payment reminder emails (20 Oct 2026). The day before a payment is due, parents get an email:
 *  - card: an unpaid / part-paid invoice with a card payment scheduled (Invoices list → 💳 Schedule card)
 *  - rc:   a recurring card family (RC day tag) whose monthly card day is tomorrow and who still owe money
 *  - cash: a sale logged as "Paying cash in person" with a due date, still owing
 * cron/payment_reminders.php runs hourly and sends at 10am UK time. Each reminder is sent once (payment_reminders log).
 * Reports → Payment reminders shows tomorrow's list, the log, and an on/off switch.
 */

const PAYREM_HOUR = 10;

function payrem_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS payment_reminders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(10) NOT NULL,
        ref_id INT UNSIGNED NOT NULL,
        due_on DATE NOT NULL,
        family_id INT UNSIGNED NULL,
        email VARCHAR(190) NULL,
        amount DECIMAL(10,2) NULL,
        ok TINYINT(1) NOT NULL DEFAULT 0,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_payrem (kind, ref_id, due_on),
        INDEX idx_payrem_sent (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function payrem_on(): bool
{
    return bk_get('payrem_on', '1') !== '0';
}

/** First name of a child in that class for the family (or any child with a live place). */
function payrem_child(int $familyId, ?int $programmeId): string
{
    $sql = "SELECT c.first_name FROM enrolments e JOIN children c ON c.id = e.child_id
            WHERE (e.family_id = ? OR c.family_id = ?) AND e.status = 'active'";
    $args = [$familyId, $familyId];
    if ($programmeId) {
        $n = (string) Db::value($sql . ' AND e.programme_id = ? ORDER BY c.id LIMIT 1', [...$args, $programmeId]);
        if ($n !== '') {
            return $n;
        }
    }
    return (string) Db::value($sql . ' ORDER BY c.id LIMIT 1', $args);
}

/** Everyone with a payment due on $due: list of reminders (not yet filtered by what's been sent). */
function payrem_due(string $due): array
{
    payrem_table();
    card_sched_table();
    $items = [];
    $emailOf = fn(array $f) => filter_var(trim((string) $f['email']), FILTER_VALIDATE_EMAIL) ? trim((string) $f['email'])
        : (filter_var(trim((string) ($f['email2'] ?? '')), FILTER_VALIDATE_EMAIL) ? trim((string) $f['email2']) : '');

    // Card payments scheduled on an invoice
    $cardFamilies = [];
    foreach (Db::all(
        "SELECT s.invoice_id, i.family_id, i.programme_id, (i.total - i.paid_amount) AS owed, f.name, f.email, f.email2, p.name AS class
         FROM invoice_card_schedules s JOIN invoices i ON i.id = s.invoice_id JOIN families f ON f.id = i.family_id
         LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE s.pay_on = ? AND i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0.004",
        [$due]
    ) as $r) {
        $cardFamilies[(int) $r['family_id']] = true;
        $items[] = ['kind' => 'card', 'ref_id' => (int) $r['invoice_id'], 'family_id' => (int) $r['family_id'], 'name' => $r['name'],
            'email' => $emailOf($r), 'amount' => round((float) $r['owed'], 2), 'class' => $r['class'],
            'child' => payrem_child((int) $r['family_id'], $r['programme_id'] ? (int) $r['programme_id'] : null)];
    }

    // Recurring card families whose monthly day falls on $due and who owe money
    if (function_exists('rc_day') && function_exists('rc_date')) {
        foreach (Db::all(
            "SELECT f.id, f.name, f.email, f.email2,
                (SELECT GROUP_CONCAT(t.name ORDER BY tg.source = '6b' SEPARATOR '||') FROM taggings tg JOIN tags t ON t.id = tg.tag_id
                 WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.name LIKE 'RC%') AS rc_tags,
                (SELECT COALESCE(SUM(i.total - i.paid_amount), 0) FROM invoices i WHERE i.family_id = f.id AND i.status IN ('not_paid','part_paid')) AS owed
             FROM families f
             WHERE EXISTS (SELECT 1 FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.name LIKE 'RC%')"
        ) as $r) {
            $day = rc_day($r['rc_tags']);
            if ($day === null || (float) $r['owed'] <= 0.004 || isset($cardFamilies[(int) $r['id']])) {
                continue;
            }
            if (rc_date($day, substr($due, 0, 7)) !== $due) {
                continue;
            }
            $items[] = ['kind' => 'rc', 'ref_id' => (int) $r['id'], 'family_id' => (int) $r['id'], 'name' => $r['name'],
                'email' => $emailOf($r), 'amount' => null, 'class' => null, 'child' => payrem_child((int) $r['id'], null)];
        }
    }

    // Cash in person, from the Sales log
    if (defined('SALE_OWING_SQL')) {
        foreach (Db::all(
            "SELECT s.id, s.family_id, s.programme_id, s.child_name, f.name, f.email, f.email2, p.name AS class, " . SALE_OWING_SQL . " AS owing
             FROM sales s JOIN families f ON f.id = s.family_id LEFT JOIN invoices inv ON inv.id = s.invoice_id
             LEFT JOIN programmes p ON p.id = s.programme_id
             WHERE s.payment = 'cash' AND s.link_due_on = ? AND " . SALE_OWING_SQL . ' > 0.004',
            [$due]
        ) as $r) {
            $child = trim(explode(' ', trim((string) $r['child_name']))[0] ?? '');
            $items[] = ['kind' => 'cash', 'ref_id' => (int) $r['id'], 'family_id' => (int) $r['family_id'], 'name' => $r['name'],
                'email' => $emailOf($r), 'amount' => round((float) $r['owing'], 2), 'class' => $r['class'],
                'child' => $child !== '' ? $child : payrem_child((int) $r['family_id'], $r['programme_id'] ? (int) $r['programme_id'] : null)];
        }
    }

    // Paused while the family has a "Balance query" tag (they replied to an outstanding balance email)
    $hold = [];
    foreach (Db::all("SELECT tg.related_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND t.name = 'Balance query'") as $h) {
        $hold[(int) $h['related_id']] = true;
    }
    $items = array_values(array_filter($items, fn($it) => !isset($hold[(int) $it['family_id']])));

    // What has already gone out
    $sent = [];
    foreach (Db::all('SELECT kind, ref_id, ok, sent_at FROM payment_reminders WHERE due_on = ?', [$due]) as $s) {
        $sent[$s['kind'] . ':' . $s['ref_id']] = $s;
    }
    foreach ($items as $k => $it) {
        $s = $sent[$it['kind'] . ':' . $it['ref_id']] ?? null;
        $items[$k]['sent'] = $s && (int) $s['ok'] === 1 ? $s['sent_at'] : null;
    }
    return $items;
}

/** [subject, body] for one reminder. */
function payrem_email(array $it, string $due): array
{
    $first = ucfirst(explode(' ', trim(preg_replace('/^(mr|mrs|ms|miss|dr)\.?\s+/i', '', (string) $it['name'])))[0] ?: 'there');
    $for = $it['child'] !== '' ? ucfirst($it['child']) . "'s football classes" : 'your football classes';
    $when = 'tomorrow (' . date('l j F', strtotime($due)) . ')';
    $amt = $it['amount'] !== null ? ' of £' . number_format((float) $it['amount'], 2) : '';
    $end = "If anything has changed, or you have any questions, just reply to this email or call us on 07378 342588.\n\nThank you!";
    if ($it['kind'] === 'cash') {
        return ['Reminder: your cash payment is due tomorrow',
            "Hi $first,\n\nJust a friendly reminder that your cash payment$amt for $for with Catalan Soccer is due $when.\n\n"
            . "Please bring it along to your session and hand it to a member of our team, who will give you a receipt.\n\n$end"];
    }
    if ($it['kind'] === 'rc') {
        return ['Reminder: your card payment comes out tomorrow',
            "Hi $first,\n\nJust a friendly reminder that your monthly card payment for $for with Catalan Soccer will be taken $when.\n\n"
            . "Please make sure the funds are available in your account so the payment goes through.\n\n$end"];
    }
    return ['Reminder: your card payment comes out tomorrow',
        "Hi $first,\n\nJust a friendly reminder that your scheduled card payment$amt for $for with Catalan Soccer will be taken $when.\n\n"
        . "Please make sure the funds are available in your account so the payment goes through.\n\n$end"];
}

/** Send the reminders for payments due on $due that haven't gone yet. Returns [sent, no_email, failed]. */
function payrem_send(string $due, ?int $userId = null): array
{
    $sent = $noEmail = $failed = 0;
    foreach (payrem_due($due) as $it) {
        if ($it['sent']) {
            continue;
        }
        $ok = false;
        if ($it['email'] === '') {
            $noEmail++;
        } else {
            [$subject, $body] = payrem_email($it, $due);
            $ok = bk_mail($it['email'], $subject, $body);
            $ok ? $sent++ : $failed++;
        }
        Db::run(
            'INSERT INTO payment_reminders (kind, ref_id, due_on, family_id, email, amount, ok) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE email = VALUES(email), amount = VALUES(amount), ok = VALUES(ok), sent_at = NOW()',
            [$it['kind'], $it['ref_id'], $due, $it['family_id'], $it['email'] ?: null, $it['amount'], $ok ? 1 : 0]
        );
        if ($ok) {
            $what = ['card' => 'card payment', 'rc' => 'monthly card payment', 'cash' => 'cash payment'][$it['kind']];
            try {
                Db::insert('notes', ['related_type' => 'family', 'related_id' => $it['family_id'], 'user_id' => $userId,
                    'author_name' => $userId ? null : 'Ops (automatic)',
                    'body' => 'Payment reminder emailed to ' . $it['email'] . ': ' . $what
                        . ($it['amount'] !== null ? ' of £' . number_format((float) $it['amount'], 2) : '') . ' due ' . fdate($due) . '.']);
            } catch (Throwable $ex) {
                error_log('payment reminder note: ' . $ex->getMessage());
            }
        }
    }
    return [$sent, $noEmail, $failed];
}

/** GET /reports/payment-reminders */
function report_payment_reminders(): void
{
    Auth::require();
    payrem_table();
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $day = (string) input('day', $tomorrow);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        $day = $tomorrow;
    }
    $items = payrem_due($day);
    $preview = [];
    foreach (['card', 'rc', 'cash'] as $k) {
        foreach ($items as $it) {
            if ($it['kind'] === $k) {
                $preview[$k] = payrem_email($it, $day);
                break;
            }
        }
    }
    $log = Db::all(
        'SELECT r.*, f.name FROM payment_reminders r LEFT JOIN families f ON f.id = r.family_id ORDER BY r.sent_at DESC LIMIT 60'
    );
    render('reports/payment_reminders', ['items' => $items, 'day' => $day, 'tomorrow' => $tomorrow, 'preview' => $preview,
        'log' => $log, 'on' => payrem_on(), 'title' => 'Payment reminders']);
}

/** POST /reports/payment-reminders — switch on/off, or send the reminders for a day now. */
function report_payment_reminders_post(): void
{
    Auth::requireAdmin();
    payrem_table();
    $action = (string) input('action', '');
    if ($action === 'on' || $action === 'off') {
        bk_set('payrem_on', $action === 'on' ? '1' : '0');
        audit('payment_reminders_' . $action, null, null, []);
        flash($action === 'on' ? 'Payment reminder emails are on.' : 'Payment reminder emails are off. Nothing will be sent automatically.');
        redirect('/reports/payment-reminders');
    }
    if ($action === 'send') {
        $day = (string) input('day', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day < date('Y-m-d')) {
            flash('Pick today or a future date.', 'bad');
            redirect('/reports/payment-reminders');
        }
        [$sent, $noEmail, $failed] = payrem_send($day, Auth::id());
        audit('payment_reminders_sent', null, null, ['day' => $day, 'sent' => $sent, 'no_email' => $noEmail, 'failed' => $failed]);
        $msg = "Sent $sent reminder" . ($sent === 1 ? '' : 's') . ' for ' . fdate($day) . '.'
            . ($noEmail ? " $noEmail had no email address." : '') . ($failed ? " $failed failed to send." : '');
        $failed ? flash($msg, 'bad') : flash($msg);
        redirect('/reports/payment-reminders?day=' . $day);
    }
    redirect('/reports/payment-reminders');
}