<?php
declare(strict_types=1);

/*
 * Breathe check (2 Jan 2027, Matt: "are all stripe and breathe payments ticked off on ops as of now?" ... "yes please").
 *
 * Every successful Breathe card payment email (card_emails, read from 16 Nov 2026 by controllers/cardmail.php) is checked
 * against everything in Ops that can hold the money, not only invoices:
 *   1. recorded by Ops itself (invoice_payments ext_ref BP:<txref>);
 *   2. a card payment staff recorded on the family's invoices, same amount, 3 days before to 14 days after;
 *   3. a Masterclass place paid on the family (any way but a real Stripe checkout), same total, 3 days before to 14 days after;
 *   4. a camp payment by card on the family's camp account, same amount, 3 days before to 7 days after;
 *   5. card payments on the family's invoices in that window that add up to it (a split payment);
 *   6. any other payment on the family's invoices of exactly that amount (e.g. recorded as cash by mistake), flagged
 *      "check the method";
 *   7. several non-card payments staff recorded on one day that add up to it (one card payment for three children put on
 *      as 3 x Direct Debit), also flagged "check the method".
 * No customer match: the same checks on the one family whose surname and payment fit, or the Masterclass entry with the
 * payer's email. Each Ops payment covers one Breathe payment only.
 *
 * An open "record it" / "no matching customer" task for a payment that's in Ops is ticked off, with a note on the family
 * saying where the money is. A payment whose task staff ticked off, but with nothing found in Ops, counts as handled
 * ("ticked off by staff") and is listed separately. The rest is "to sort" on Reports → Breathe until it's in Ops or
 * someone marks it sorted with a note. Runs every 15 minutes (cron/dd_mail.php), when the page opens, and nightly.
 */

const BRC_FROM = '2026-11-16';
const BRC_STATES = ['ok' => 'In Ops', 'staff' => 'Ticked off by staff', 'sort' => 'To sort', 'sorted' => 'Sorted'];

function brc_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS breathe_check (
        txref VARCHAR(60) NOT NULL PRIMARY KEY,
        state VARCHAR(10) NOT NULL DEFAULT 'sort',
        how VARCHAR(255) NULL,
        kind VARCHAR(20) NULL,
        family_id INT UNSIGNED NULL,
        checked_at DATETIME NULL,
        task_closed_at DATETIME NULL,
        sorted_at DATETIME NULL,
        sorted_by INT UNSIGNED NULL,
        sorted_note VARCHAR(500) NULL,
        KEY brc_state (state), KEY brc_fam (family_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function brc_tables_ok(): bool
{
    try {
        if (function_exists('cardmail_table')) {
            cardmail_table();
        }
        brc_table();
        return true;
    } catch (Throwable $e) {
        error_log('breathe check tables: ' . $e->getMessage());
        return false;
    }
}

/** The families whose surname is the payer's last word and that have a CARD/other payment or Masterclass of this amount nearby. */
function brc_surname_families(string $name): array
{
    $words = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\s\'-]+/u', ' ', $name) ?? '')) ?: [];
    $last = mb_strtolower((string) end($words));
    if (mb_strlen($last) < 3) {
        return [];
    }
    return array_map('intval', array_column(Db::all(
        "SELECT id FROM families WHERE LOWER(name) LIKE ? OR LOWER(name) LIKE ? LIMIT 40",
        ['% ' . $last, '% ' . $last . ' %']
    ), 'id'));
}

/**
 * What covers one Breathe payment in Ops, given the Ops payments already used by others.
 * Returns [kind, how, family_id, used-key list] or null.
 */
function brc_cover(array $c, ?int $fid, array &$used): ?array
{
    $amt = round((float) $c['amount'], 2);
    $day = substr((string) $c['paid_at'], 0, 10);
    $fmt = fn (string $d): string => date('j M', strtotime($d));

    // 1. Ops recorded it itself
    $own = Db::one("SELECT ip.id, ip.invoice_id FROM invoice_payments ip WHERE ip.ext_ref = ?", ['BP:' . $c['txref']]);
    if ($own) {
        $used['ip' . $own['id']] = true;
        return ['auto', 'Recorded automatically on invoice #' . (int) $own['invoice_id'], $fid, []];
    }
    if (!$fid) {
        return null;
    }
    $ipRows = Db::all(
        "SELECT ip.id, ip.amount, ip.paid_on, ip.invoice_id, ip.method FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
         WHERE i.family_id = ? AND ip.paid_on BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 14 DAY
           AND (ip.ext_ref IS NULL OR (ip.ext_ref NOT LIKE 'BP:%' AND ip.ext_ref NOT LIKE 'ST:%'))
           AND COALESCE(ip.source, '') NOT IN ('smartdebit', 'stripe', 'breathe') AND COALESCE(ip.method, '') <> 'CREDIT' AND ip.amount > 0
         ORDER BY ABS(DATEDIFF(ip.paid_on, ?)), ip.id",
        [$fid, $day, $day, $day]
    );
    // 2. a card payment staff recorded, same amount
    foreach ($ipRows as $p) {
        if ($p['method'] === 'CARD' && abs((float) $p['amount'] - $amt) < 0.005 && empty($used['ip' . $p['id']])) {
            $used['ip' . $p['id']] = true;
            return ['staff_card', 'Card payment recorded by staff on invoice #' . (int) $p['invoice_id'] . ' (' . $fmt((string) $p['paid_on']) . ')', $fid, []];
        }
    }
    // 3. Masterclass place(s) paid, not through Stripe
    if (function_exists('mc_ready')) {
        try {
            mc_ready();
        } catch (Throwable $e) {
        }
    }
    try {
        // Ticked off by hand as "Stripe" (no Stripe checkout on it) counts too: staff sometimes pick Stripe for a Breathe link payment.
        $mc = Db::all(
            "SELECT e.id, e.child_name, e.paid_amount, e.paid_at, e.pay_method FROM mc_entries e
             WHERE e.family_id = ? AND e.paid_at BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 15 DAY AND e.paid_amount > 0
               AND (COALESCE(e.pay_method, '') <> 'stripe' OR COALESCE(e.stripe_session, '') = '') ORDER BY ABS(DATEDIFF(e.paid_at, ?)), e.id",
            [$fid, $day, $day, $day]
        );
        // ...unless Stripe really did take a Masterclass payment from this family then (checked on Reports → Stripe)
        $realStripe = 0;
        try {
            $realStripe = (int) Db::value("SELECT COUNT(*) FROM stripe_txn WHERE family_id = ? AND kind = 'masterclass' AND status = 'succeeded'
                AND created_at BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 15 DAY", [$fid, $day, $day]);
        } catch (Throwable $e) {
        }
        if ($realStripe) {
            $mc = array_values(array_filter($mc, fn ($e) => $e['pay_method'] !== 'stripe'));
        }
    } catch (Throwable $e) {
        $mc = [];
    }
    $mcFree = array_values(array_filter($mc, fn ($e) => empty($used['mc' . $e['id']])));
    foreach ($mcFree as $e) {
        if (abs((float) $e['paid_amount'] - $amt) < 0.005) {
            $used['mc' . $e['id']] = true;
            if ($e['pay_method'] === 'stripe') {
                return ['masterclass', 'Masterclass place paid for ' . $e['child_name'] . ' (' . $fmt((string) $e['paid_at']) . '), ticked off as Stripe but the money came through Breathe: change it to Card machine', $fid, []];
            }
            return ['masterclass', 'Masterclass place paid for ' . $e['child_name'] . ' (' . ((defined('MC_METHODS') ? (MC_METHODS[$e['pay_method'] ?? ''] ?? null) : null) ?? 'recorded') . ', ' . $fmt((string) $e['paid_at']) . ')', $fid, []];
        }
    }
    if (count($mcFree) > 1 && abs(array_sum(array_map(fn ($e) => (float) $e['paid_amount'], $mcFree)) - $amt) < 0.005) {
        foreach ($mcFree as $e) {
            $used['mc' . $e['id']] = true;
        }
        return ['masterclass', 'Masterclass places paid for ' . implode(' and ', array_column($mcFree, 'child_name')), $fid, []];
    }
    // 4. camp payment by card
    try {
        $camp = Db::all(
            "SELECT id, value, at FROM camp_ledger WHERE family_id = ? AND method = 'card' AND value > 0
               AND at BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 8 DAY ORDER BY ABS(DATEDIFF(at, ?)), id",
            [$fid, $day, $day, $day]
        );
    } catch (Throwable $e) {
        $camp = [];
    }
    foreach ($camp as $l) {
        if (abs((float) $l['value'] - $amt) < 0.005 && empty($used['cl' . $l['id']])) {
            $used['cl' . $l['id']] = true;
            return ['camp', 'Camp payment by card on the camp account (' . $fmt((string) $l['at']) . ')', $fid, []];
        }
    }
    // 5. a split card payment
    $cards = array_values(array_filter($ipRows, fn ($p) => $p['method'] === 'CARD' && empty($used['ip' . $p['id']])));
    if (count($cards) > 1) {
        $sum = 0.0;
        $take = [];
        foreach ($cards as $p) {
            $sum += (float) $p['amount'];
            $take[] = $p;
            if (abs($sum - $amt) < 0.005) {
                foreach ($take as $t) {
                    $used['ip' . $t['id']] = true;
                }
                return ['staff_card', 'Card payments recorded by staff adding up to it (invoice' . (count(array_unique(array_column($take, 'invoice_id'))) > 1 ? 's' : '')
                    . ' #' . implode(', #', array_unique(array_column($take, 'invoice_id'))) . ')', $fid, []];
            }
            if ($sum > $amt) {
                break;
            }
        }
    }
    // 6. the same amount recorded another way
    foreach ($ipRows as $p) {
        if ($p['method'] !== 'CARD' && abs((float) $p['amount'] - $amt) < 0.005 && empty($used['ip' . $p['id']])) {
            $used['ip' . $p['id']] = true;
            $m = ['CASH' => 'cash', 'BANK_TRANSFER' => 'bank transfer', 'DIRECT_DEBIT' => 'Direct Debit', 'CHEQUE' => 'cheque'][$p['method']] ?? strtolower((string) $p['method']);
            return ['other_method', 'Recorded as ' . $m . ' on invoice #' . (int) $p['invoice_id'] . ' (' . $fmt((string) $p['paid_on']) . '): it was a card payment, so check the method', $fid, []];
        }
    }
    // 7. several payments staff recorded another way on one day, adding up to it (say one card payment for three children put on as 3 × Direct Debit)
    $byDay = [];
    foreach ($ipRows as $p) {
        if ($p['method'] !== 'CARD' && empty($used['ip' . $p['id']])) {
            $byDay[substr((string) $p['paid_on'], 0, 10)][] = $p;
        }
    }
    foreach ($byDay as $d => $rows) {
        if (count($rows) > 1 && abs(array_sum(array_map(fn ($p) => (float) $p['amount'], $rows)) - $amt) < 0.005) {
            foreach ($rows as $p) {
                $used['ip' . $p['id']] = true;
            }
            $ms = array_unique(array_map(fn ($p) => ['CASH' => 'cash', 'BANK_TRANSFER' => 'bank transfer', 'DIRECT_DEBIT' => 'Direct Debit', 'CHEQUE' => 'cheque'][$p['method']] ?? strtolower((string) $p['method']), $rows));
            return ['other_method', count($rows) . ' payments recorded as ' . implode(' and ', $ms) . ' on invoices #' . implode(', #', array_unique(array_column($rows, 'invoice_id')))
                . ' (' . $fmt($d) . ') add up to it: it was one card payment, so check the method', $fid, []];
        }
    }
    return null;
}

/** Run the check over every successful Breathe payment. $apply: also tick off tasks that are covered. */
function brc_run(bool $apply = true): array
{
    if (!brc_tables_ok()) {
        return ['ok' => false, 'error' => 'tables'];
    }
    $rows = Db::all("SELECT * FROM card_emails WHERE success = 1 AND amount >= 1 AND paid_at >= ? ORDER BY paid_at, id", [BRC_FROM]);
    $prev = [];
    foreach (Db::all('SELECT * FROM breathe_check') as $b) {
        $prev[$b['txref']] = $b;
    }
    $used = [];
    $out = ['ok' => true, 'n' => 0, 'ok_n' => 0, 'staff' => 0, 'sort' => 0, 'sorted' => 0, 'closed' => 0];
    foreach ($rows as $c) {
        $out['n']++;
        $fid = $c['family_id'] ? (int) $c['family_id'] : null;
        if (!$fid && function_exists('cardmail_family')) {
            $fid = cardmail_family(['email' => mb_strtolower(trim((string) $c['email'])), 'name' => trim((string) $c['name'])]);
        }
        if (!$fid && trim((string) $c['email']) !== '') {
            try {
                $mf = array_values(array_unique(array_map('intval', array_column(Db::all(
                    'SELECT DISTINCT family_id FROM mc_entries WHERE LOWER(email) = ? AND family_id IS NOT NULL', [mb_strtolower(trim((string) $c['email']))]
                ), 'family_id'))));
                if (count($mf) === 1) {
                    $fid = $mf[0];
                }
            } catch (Throwable $e) {
            }
        }
        $cover = brc_cover($c, $fid, $used);
        if (!$cover && !$fid && trim((string) $c['name']) !== '') {
            // No customer match: try the one family whose surname fits and that has this amount in the window
            $hits = [];
            foreach (brc_surname_families((string) $c['name']) as $sf) {
                $try = $used;
                $cv = brc_cover($c, $sf, $try);
                if ($cv && $cv[0] !== 'other_method') {
                    $hits[] = [$sf, $cv, $try];
                }
            }
            if (count($hits) === 1) {
                [$fid, $cover, $used] = $hits[0];
                $cover[1] .= ' (matched on the payer\'s surname and the amount)';
            }
        }
        $p = $prev[$c['txref']] ?? null;
        $task = Db::one('SELECT id, done_at, done_by, related_id FROM tasks WHERE title LIKE ? ORDER BY done_at IS NULL DESC, id DESC LIMIT 1', ['%' . $c['txref'] . '%']);
        if ($cover) {
            $state = 'ok';
            $kind = $cover[0];
            $how = $cover[1];
        } elseif ($p && $p['sorted_at']) {
            $state = 'sorted';
            $kind = 'sorted';
            $how = (string) $p['sorted_note'];
        } elseif ($task && $task['done_at']) {
            $state = 'staff';
            $kind = 'task_done';
            $who = $task['done_by'] ? (string) (Db::value('SELECT name FROM users WHERE id = ?', [(int) $task['done_by']]) ?: 'staff') : 'staff';
            $how = 'Task ticked off by ' . $who . ' on ' . date('j M', strtotime((string) $task['done_at'])) . ', but no matching payment was found in Ops';
        } else {
            $state = 'sort';
            $kind = $fid ? 'no_payment' : 'no_customer';
            $how = $fid ? 'Nothing in Ops for this amount near this date (invoices, Masterclass, camps)' : 'No customer in Ops with this email or name';
        }
        $out[$state === 'ok' ? 'ok_n' : $state]++;
        $closed = $p['task_closed_at'] ?? null;
        if ($apply && $state === 'ok' && $task && !$task['done_at']) {
            Db::run('UPDATE tasks SET done_at = NOW() WHERE id = ? AND done_at IS NULL', [(int) $task['id']]);
            $noteFam = $fid ?: ($task['related_id'] ? (int) $task['related_id'] : null);
            if ($noteFam) {
                Db::insert('notes', ['related_type' => 'family', 'related_id' => $noteFam, 'author_name' => 'Ops (automatic)',
                    'body' => 'Breathe card payment ' . money((float) $c['amount']) . ' (' . date('j M', strtotime((string) $c['paid_at'])) . ', ref ' . $c['txref'] . ') is in Ops: '
                        . $how . '. Its "record it" task was ticked off automatically.']);
            }
            $closed = date('Y-m-d H:i:s');
            $out['closed']++;
        }
        if ($apply) {
            Db::run(
                'INSERT INTO breathe_check (txref, state, how, kind, family_id, checked_at, task_closed_at) VALUES (?, ?, ?, ?, ?, NOW(), ?)
                 ON DUPLICATE KEY UPDATE state = VALUES(state), how = VALUES(how), kind = VALUES(kind), family_id = VALUES(family_id),
                   checked_at = VALUES(checked_at), task_closed_at = VALUES(task_closed_at)',
                [$c['txref'], $state, mb_substr($how, 0, 255), $kind, $fid, $closed]
            );
        }
    }
    if ($apply) {
        bk_set('brc_checked_at', date('Y-m-d H:i:s'));
    }
    return $out;
}

/** The payments with their check, newest first. $where: extra SQL on b/ce. */
function brc_rows(string $where = '1', array $params = []): array
{
    brc_table();
    return Db::all(
        "SELECT ce.*, b.state, b.how, b.kind, b.family_id AS match_family, b.sorted_at, b.sorted_note, b.sorted_by, b.task_closed_at,
                f.name AS family, f.legacy_id, u.name AS sorted_name
         FROM card_emails ce JOIN breathe_check b ON b.txref = ce.txref
         LEFT JOIN families f ON f.id = b.family_id LEFT JOIN users u ON u.id = b.sorted_by
         WHERE ce.success = 1 AND ce.amount >= 1 AND $where ORDER BY ce.paid_at DESC, ce.id DESC",
        $params
    );
}

function brc_to_sort(): array
{
    return brc_rows("b.state = 'sort'");
}

/** Families a no-match payment might belong to (surname), for the hint on the page. */
function brc_guess(array $c): array
{
    $ids = brc_surname_families((string) $c['name']);
    if (!$ids || count($ids) > 6) {
        return [];
    }
    return Db::all('SELECT id, name, legacy_id FROM families WHERE id IN (' . implode(',', $ids) . ') ORDER BY name');
}

/** GET /reports/breathe */
function report_breathe(): void
{
    require_finance();
    $run = null;
    $at = bk_get('brc_checked_at', '');
    if ($at === '' || strtotime($at) < time() - 600) {
        $run = brc_run(true);
        $at = bk_get('brc_checked_at', '');
    }
    $month = (string) input('month', date('Y-m'));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $from = $month . '-01 00:00:00';
    $to = date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59';
    $monthRows = brc_rows('ce.paid_at BETWEEN ? AND ?', [$from, $to]);
    $toSort = brc_to_sort();
    foreach ($toSort as &$t) {
        $t['guess'] = !$t['match_family'] ? brc_guess($t) : [];
    }
    unset($t);
    render('reports/breathe', [
        'title' => 'Breathe payments', 'month' => $month, 'checkedAt' => $at, 'run' => $run,
        'monthRows' => $monthRows, 'toSort' => $toSort,
        'staff' => brc_rows("b.state = 'staff'"),
        'sorted' => brc_rows("b.state = 'sorted' AND b.sorted_at >= NOW() - INTERVAL 60 DAY"),
        'failed' => Db::one('SELECT COUNT(*) n, COALESCE(SUM(amount), 0) t FROM card_emails WHERE success = 0 AND paid_at BETWEEN ? AND ?', [$from, $to]) ?? ['n' => 0, 't' => 0],
    ]);
}

/** POST /reports/breathe/check */
function report_breathe_check(): void
{
    require_finance();
    $r = brc_run(true);
    flash($r['ok'] ? 'Checked ' . (int) $r['n'] . ' Breathe payments: ' . (int) $r['sort'] . ' to sort' . ($r['closed'] ? ', ' . (int) $r['closed'] . ' task' . ($r['closed'] === 1 ? '' : 's') . ' ticked off' : '') . '.' : 'The check couldn\'t run.');
    redirect('/reports/breathe?month=' . rawurlencode((string) input('month', date('Y-m'))));
}

/** POST /reports/breathe/sort: mark one sorted (with a note), or put it back. */
function report_breathe_sort(): void
{
    require_finance();
    brc_table();
    $tx = (string) input('txref', '');
    $c = Db::one('SELECT ce.*, b.family_id AS match_family FROM card_emails ce JOIN breathe_check b ON b.txref = ce.txref WHERE ce.txref = ?', [$tx]) ?? not_found();
    $back = '/reports/breathe#to-sort';
    if (input('undo') === '1') {
        // Re-open the task that marking it sorted ticked off, so it isn't counted as "ticked off by staff"
        $at = Db::value('SELECT sorted_at FROM breathe_check WHERE txref = ?', [$tx]);
        if ($at) {
            Db::run('UPDATE tasks SET done_at = NULL, done_by = NULL WHERE title LIKE ? AND done_at >= ? - INTERVAL 1 MINUTE', ['%' . $tx . '%', $at]);
        }
        Db::run("UPDATE breathe_check SET sorted_at = NULL, sorted_by = NULL, sorted_note = NULL, state = 'sort' WHERE txref = ?", [$tx]);
        brc_run(true);
        flash('Back on the list to sort.');
        redirect($back);
    }
    $note = mb_substr(trim((string) input('note', '')), 0, 500);
    if ($note === '') {
        flash('Add a short note saying how it was sorted (e.g. "recorded on invoice 1234", "Masterclass place for Sam").', 'bad');
        redirect($back);
    }
    $fid = (int) ($c['match_family'] ?: 0);
    $cs = trim((string) input('cs', ''));
    if ($cs !== '' && preg_match('/(\d{3,})/', $cs, $m)) {
        $fid = (int) (Db::value('SELECT id FROM families WHERE legacy_id = ?', [(int) $m[1]]) ?: 0) ?: $fid;
        if ($fid && !$c['match_family']) {
            Db::run('UPDATE breathe_check SET family_id = ? WHERE txref = ?', [$fid, $tx]);
        }
    }
    Db::run("UPDATE breathe_check SET sorted_at = NOW(), sorted_by = ?, sorted_note = ?, state = 'sorted' WHERE txref = ?", [Auth::id(), $note, $tx]);
    Db::run('UPDATE tasks SET done_at = NOW(), done_by = ? WHERE done_at IS NULL AND title LIKE ?', [Auth::id(), '%' . $tx . '%']);
    if ($fid) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
            'body' => 'Breathe card payment ' . money((float) $c['amount']) . ' on ' . date('j M Y', strtotime((string) $c['paid_at'])) . ' (ref ' . $tx . '): sorted. ' . $note]);
    }
    audit('breathe_sorted', $fid ? 'family' : null, $fid ?: null, ['txref' => $tx]);
    flash('Marked as sorted.');
    redirect($back);
}
