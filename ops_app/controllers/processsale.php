<?php
declare(strict_types=1);

/*
 * Process Sale (20 Oct 2026). From a family's page the salesperson presses "Process sale" and works through:
 * status, tag, Direct Debit proof, payment (record what's been paid, or a scheduled card payment) with proof,
 * the WhatsApp activation message (built from their class place, ready to copy), and the WhatsApp ticks.
 * "Finalise sale" writes everything to the account notes, makes a 48-hour task (for the salesperson) for every
 * required step that wasn't done, and an Audit Signup task for the accounts team.
 */

const PS_REQUIRED = [
    'status' => 'Update the customer status',
    'tag' => 'Add the tag to the account',
    'dd_proof' => 'Add the Direct Debit proof',
    'pay_proof' => 'Add the payment proof',
    'wa_group' => 'Add them to the WhatsApp group(s)',
    'activation' => 'Send the WhatsApp activation message',
    'msg_billing' => 'Send the billing & compliance message',
    'msg_referral' => 'Send the referral code & flyer',
    'msg_curriculum' => 'Send the curriculum',
    'msg_extra' => 'Send the extra information message',
];
const PS_RENEW_AMOUNT = '£170 approx. (£95/90 Splits)';
const PS_TICKS = [
    'wa_group' => 'Added to the WhatsApp group(s) (both classes if a double)',
    'activation' => 'Activation message sent on WhatsApp',
    'msg_billing' => 'Billing & compliance message sent',
    'msg_referral' => 'Referral code & flyer sent',
    'msg_curriculum' => 'Curriculum sent',
    'msg_extra' => '"Extra information" message sent',
];

function ps_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS sale_processing (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        missing INT UNSIGNED NOT NULL DEFAULT 0,
        data MEDIUMTEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ps_family (family_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function ps_dmy(?string $iso): string
{
    return $iso ? date('d/m/Y', strtotime($iso)) : '';
}

/** "4.30" → "4.30pm" (class times without am/pm are afternoon unless 9-11). */
function ps_time(string $t): string
{
    if ($t === '' || preg_match('/am|pm/i', $t)) {
        return $t;
    }
    $h = (int) $t;
    return $t . ($h >= 9 && $h <= 11 ? 'am' : 'pm');
}

/** The family's class places in live and upcoming classes, with what the activation message needs. */
function ps_places(int $fid): array
{
    $rows = Db::all(
        "SELECT e.id, e.joined_on, c.first_name, c.last_name, p.id AS programme_id, p.name, p.status, p.day_of_week, p.starts_on, p.ends_on, p.price
         FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
         WHERE (e.family_id = ? OR c.family_id = ?) AND e.status = 'active' AND p.archived = 0 AND p.status IN ('live','pending') AND p.name NOT LIKE 'New Member%'
         ORDER BY p.status = 'live' DESC, c.first_name, p.starts_on",
        [$fid, $fid]
    );
    foreach ($rows as &$r) {
        $parts = function_exists('class_name_parts') ? class_name_parts($r['name']) : ['time' => '', 'coach' => '', 'pitch' => '', 'term' => ''];
        $from = max((string) ($r['joined_on'] ?: $r['starts_on']), (string) $r['starts_on']);
        $r['when'] = trim(($r['day_of_week'] ?: '') . ' ' . ps_time($parts['time']));
        $r['cls'] = trim(($parts['pitch'] !== '' ? 'Pitch ' . $parts['pitch'] . ' ' : '') . ($parts['coach'] !== '' ? 'Catalan ' . $parts['coach'] : ''));
        $r['dates'] = ps_dmy($from) . '-' . ps_dmy($r['ends_on']);
        $r['term'] = $parts['term'];
        $r['child'] = trim($r['first_name'] . ' ' . $r['last_name']);
    }
    return $rows;
}

/** GET /families/{id}/process-sale */
function families_process_sale(int $id): void
{
    Auth::require();
    ps_table();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $places = ps_places($id);
    $live = array_values(array_filter($places, fn($p) => $p['status'] === 'live'));
    $next = array_values(array_filter($places, fn($p) => $p['status'] === 'pending'));
    $invoices = Db::all(
        "SELECT i.id, i.total, i.paid_amount, i.status, i.issued_on, i.programme_id, COALESCE(p.name, i.description, 'Invoice') AS what, p.status AS prog_status
         FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.family_id = ? AND i.status <> 'void' AND (i.status IN ('not_paid','part_paid') OR i.issued_on >= DATE_SUB(CURDATE(), INTERVAL 90 DAY))
         ORDER BY i.status IN ('not_paid','part_paid') DESC, COALESCE(p.status, '') = 'pending', i.issued_on DESC, i.id DESC LIMIT 20",
        [$id]
    );
    // 12 Nov 2026: this term's unpaid invoices come first (and are picked by default), next term's are marked, so a payment
    // for this term can't land on next term's invoice when both were raised on the same day.
    // Renewal defaults: payment 2 days before the live class ends, opt-out a week before that; amount from next term's class.
    // 18 Dec 2026: a sign-up that only starts next term (no live place) renews at the end of that first term instead.
    $end = ($live[0]['ends_on'] ?? null) ?: ($next[0]['ends_on'] ?? null);
    $renewOn = $end ? date('Y-m-d', strtotime($end . ' -2 days')) : '';
    $nextPrice = $next[0]['price'] ?? null;
    $after = (!$live && $end && function_exists('term_range')) ? (string) (term_range(date('Y-m-d', strtotime($end . ' +1 day')))[2] ?? '') : '';
    $defaults = [
        'renew_on' => $renewOn,
        'optout_on' => $renewOn ? date('Y-m-d', strtotime($renewOn . ' -7 days')) : '',
        'renew_amount' => PS_RENEW_AMOUNT,
        'renew_dates' => $live ? (($next[0]['term'] ?? '') !== '' ? $next[0]['term'] : bk_get('ps_renew_dates', '')) : ($after !== '' ? $after : bk_get('ps_renew_dates', '')),
    ];
    render('families/process_sale', [
        'family' => $family, 'live' => $live, 'next' => $next, 'invoices' => $invoices, 'defaults' => $defaults,
        'statuses' => customer_statuses($family['membership_status']),
        'tagNames' => tag_names(),
        'users' => Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name'),
        'auditUser' => (int) bk_get('ps_audit_user', '0'),
        'previous' => Db::all('SELECT s.created_at, s.missing, u.name FROM sale_processing s LEFT JOIN users u ON u.id = s.user_id WHERE s.family_id = ? ORDER BY s.id DESC LIMIT 5', [$id]),
        'title' => 'Process sale · ' . $family['name'],
    ]);
}

/** POST /families/{id}/process-sale — Finalise sale. */
function families_process_sale_save(int $id): void
{
    Auth::require();
    ps_table();
    card_sched_table();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    $txt = fn(string $k, int $max = 5000) => mb_substr(trim((string) input($k, '')), 0, $max);
    $done = [];
    $lines = [];

    // 1. Status
    $status = $txt('status', 80);
    if ($status !== '') {
        $done['status'] = true;
        if ($status !== (string) $family['membership_status']) {
            Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$status, $id]);
            $lines[] = 'Status: ' . ($family['membership_status'] ?: '—') . ' → ' . $status;
        } else {
            $lines[] = 'Status: ' . $status . ' (unchanged)';
        }
    }

    // 2. Tag
    $tag = function_exists('tag_clean') ? tag_clean($txt('tag', 60)) : $txt('tag', 60);
    if ($tag !== '') {
        tag_add('family', $id, $tag);
        $done['tag'] = true;
        $lines[] = 'Tag added: ' . $tag;
    }

    // 3. Direct Debit
    $ddProof = $txt('dd_proof');
    $noDd = input('no_dd') === '1';
    if ($ddProof !== '' || $noDd) {
        $done['dd_proof'] = true;
    }
    if ($noDd) {
        $lines[] = 'Direct Debit: none for this customer';
    }
    if (input('dd_on') === '1' && !$noDd && ($family['dd_status'] ?? '') !== 'DD') {
        Db::run("UPDATE families SET dd_status = 'DD', updated_at = NOW() WHERE id = ?", [$id]);
        $lines[] = 'Direct Debit switched on (DD)';
    }
    if ($ddProof !== '') {
        $lines[] = "Direct Debit proof:\n" . $ddProof;
    }

    // 4. Payment
    $action = (string) input('pay_action', 'none');
    $invId = (int) input('invoice_id', 0);
    $inv = $invId ? Db::one('SELECT * FROM invoices WHERE id = ? AND family_id = ?', [$invId, $id]) : null;
    $payProof = $txt('pay_proof');
    if ($action === 'paid' && $inv) {
        $amount = round(max(0.0, (float) (parse_money((string) input('pay_amount', '')) ?? 0)), 2);
        $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
        $amount = min($amount, max(0.0, $owed));
        $method = in_array(input('pay_method'), ['CARD', 'CASH', 'BACS'], true) ? (string) input('pay_method') : 'CARD';
        // 23 Nov 2026: the same money was being recorded twice (once on the sale, again here on next term's invoice).
        // If this family already has that amount recorded in the last 30 days (one payment, or several adding up to it),
        // only record it when "This is a new, separate payment" is ticked.
        $psDupe = false;
        if ($amount > 0 && input('confirm_new') !== '1') {
            $recentAmts = array_map('floatval', array_column(Db::all("SELECT ip.amount FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id WHERE i.family_id = ? AND ip.created_at >= NOW() - INTERVAL 30 DAY", [$id]), 'amount'));
            $psDupe = $recentAmts && (in_array(round($amount, 2), array_map(fn ($a) => round($a, 2), $recentAmts), true) || abs(array_sum($recentAmts) - $amount) < 0.005);
        }
        if ($psDupe) {
            $lines[] = 'Payment NOT recorded: ' . money($amount) . ' matches a payment already recorded for this family in the last 30 days. If it really is a new payment, process the sale again and tick "This is a new, separate payment".';
            $amount = 0.0;
        }
        if ($amount > 0) {
            Db::insert('invoice_payments', ['invoice_id' => $invId, 'amount' => $amount, 'paid_on' => date('Y-m-d'), 'method' => $method,
                'note' => 'Taken on sale processing by ' . $me, 'user_id' => Auth::id()]);
            invoice_apply_payment_change($invId, $amount);
            $lines[] = 'Payment recorded: ' . money($amount) . ' by ' . method_label($method) . " on invoice #$invId";
        } else {
            $lines[] = "Payment: nothing recorded (invoice #$invId already paid or no amount entered)";
        }
    } elseif ($action === 'scheduled' && $inv) {
        $on = (string) input('sched_on', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $on)) {
            Db::run('INSERT INTO invoice_card_schedules (invoice_id, pay_on, set_by) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE pay_on = VALUES(pay_on), set_by = VALUES(set_by)', [$invId, $on, Auth::id()]);
            $lines[] = 'Card payment scheduled for ' . fdate($on) . " on invoice #$invId";
        }
    } else {
        $lines[] = 'Payment: none taken at sale processing';
    }
    if ($payProof !== '' || $action === 'none') {
        $done['pay_proof'] = true;
    }
    if ($payProof !== '') {
        $lines[] = "Payment proof:\n" . $payProof;
    }

    // 5. WhatsApp ticks and messages
    foreach (array_keys(PS_TICKS) as $k) {
        if (input($k) === '1') {
            $done[$k] = true;
        }
    }
    $ticked = array_values(array_map(fn($k) => PS_TICKS[$k], array_keys(array_intersect_key(PS_TICKS, $done))));
    if ($ticked) {
        $lines[] = "Done:\n- " . implode("\n- ", $ticked);
    }
    $activation = $txt('activation_text', 8000);
    if ($activation !== '') {
        $lines[] = "WhatsApp activation:\n" . $activation;
    }

    // Remember the renewal fields for the next sale
    foreach (['renew_dates'] as $k) {
        if ($txt($k, 200) !== '') {
            bk_set('ps_' . $k, $txt($k, 200));
        }
    }

    // 6. Missing steps → 48-hour tasks for the salesperson; audit task for accounts
    $missing = array_diff_key(PS_REQUIRED, $done);
    $due = date('Y-m-d', strtotime('+2 days'));
    foreach ($missing as $label) {
        Db::insert('tasks', ['title' => 'Sale processing: ' . $label, 'board' => 'PROCESS ACCOUNT', 'assigned_to' => Auth::id(),
            'due_on' => $due, 'related_type' => 'family', 'related_id' => $id, 'created_by' => Auth::id()]);
    }
    $auditUser = (int) input('audit_user', 0);
    if ($auditUser) {
        bk_set('ps_audit_user', (string) $auditUser);
    }
    Db::insert('tasks', ['title' => 'Audit sale processed by ' . $me . ' on ' . date('d/m/Y') . ($missing ? ' (' . count($missing) . ' step' . (count($missing) === 1 ? '' : 's') . ' still to do)' : ''),
        'board' => 'Audit Signup', 'assigned_to' => $auditUser ?: null, 'due_on' => $due, 'related_type' => 'family', 'related_id' => $id,
        'created_by' => Auth::id()]);
    if ($missing) {
        $lines[] = "Still to do (tasks set for $me, due " . fdate($due) . "):\n- " . implode("\n- ", $missing);
    }

    // 21 Dec 2026: the "membership is live" email with a link to the parent account (controllers/portalpay.php)
    $welcome = '';
    if (input('welcome_email') === '1' && function_exists('portal_welcome_send')) {
        try {
            [$sent, $how] = portal_welcome_send($id);
            $welcome = $sent ? 'Welcome email with the parent account link ' . $how . '.' : 'The welcome email wasn\'t sent (' . $how . ').';
        } catch (Throwable $ex) {
            error_log('welcome email: ' . $ex->getMessage());
            $welcome = 'The welcome email wasn\'t sent.';
        }
        $lines[] = $welcome;
    }
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
        'body' => 'SALE PROCESSED by ' . $me . "\n\n" . implode("\n\n", $lines)]);
    Db::insert('sale_processing', ['family_id' => $id, 'user_id' => Auth::id(), 'missing' => count($missing),
        'data' => json_encode(['done' => array_keys($done), 'missing' => array_keys($missing), 'invoice' => $invId, 'pay_action' => $action], JSON_UNESCAPED_UNICODE)]);
    audit('sale_processed', 'family', $id, ['missing' => array_keys($missing)]);
    flash('Sale processed. Everything is on the account notes'
        . ($missing ? '. ' . count($missing) . ' step' . (count($missing) === 1 ? '' : 's') . ' still to do: a task each is on your list, due ' . fdate($due) : '')
        . '. An audit task has been raised for accounts.' . ($welcome !== '' ? ' ' . $welcome : ''));
    redirect("/families/$id");
}