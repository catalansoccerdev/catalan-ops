<?php
declare(strict_types=1);

/*
 * Stripe reconciliation (22 Dec 2026, improvement list item 5, the Stripe half).
 *
 * Every card payment taken through Stripe is matched to what Ops recorded for it:
 *   - online class bookings (booking fee held, then taken when staff confirm: online_bookings, invoice_payments ST:pi_…);
 *   - parent account invoices (pinv-…: portal_invoice_pays) and camp days (pcamp-…: portal_camp_orders);
 *   - Catalan Masterclass payment links (mc_payments);
 *   - Mega Cards orders (mega_card_orders; read with Mega Cards' own key if that's a different Stripe account);
 *   - kit shop orders (shop_orders, written by the shop's own webhook on the same account).
 * Anything Stripe took that Ops has no record of, records that aren't marked paid, amounts that differ, refunds and
 * disputes go on "To sort" until someone marks them sorted with a note. Payouts list what went to the bank.
 *
 * Read only: nothing here creates, changes or refunds anything in Stripe.
 * Page: Reports → Stripe (/reports/stripe, finance logins). Synced when the page is opened (at most hourly), with
 * "Check Stripe now", and by the nightly health check. Tables stripe_txn, stripe_payouts (created on first use).
 */

const STRC_FROM = '2026-10-01'; // the first check goes back to here
const STRC_KINDS = [
    'booking' => 'Online class booking', 'pinv' => 'Parent account: invoice', 'pcamp' => 'Parent account: camp days',
    'masterclass' => 'Masterclass', 'megacards' => 'Mega Cards', 'shop' => 'Kit shop', 'invoice' => 'Invoice (card online)', 'other' => 'Not known',
];
/** States with nothing to sort. */
const STRC_FINE = ['ok', 'held', 'refunded'];
const STRC_PROBLEMS = [
    'unknown' => 'Stripe took this payment, but Ops has no record of it',
    'missing' => 'Ops has the order, but it isn\'t marked as paid',
    'amount' => 'The amount in Ops is different',
    'refund' => 'Refunded in Stripe: check Ops doesn\'t still count it',
    'dispute' => 'The customer has disputed this payment',
    'notlinked' => 'Paid, but not linked to a family in Ops yet',
    'oldhold' => 'Card held for more than 6 days: Stripe lets the hold go after 7',
];

function strc_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $cs = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    Db::run("CREATE TABLE IF NOT EXISTS stripe_txn (
        id VARCHAR(40) PRIMARY KEY,
        account VARCHAR(10) NOT NULL DEFAULT 'ops',
        pi VARCHAR(40) NULL,
        session VARCHAR(80) NULL,
        cref VARCHAR(120) NULL,
        payment_link VARCHAR(40) NULL,
        created_at DATETIME NOT NULL,
        amount DECIMAL(9,2) NOT NULL DEFAULT 0,
        captured_amount DECIMAL(9,2) NOT NULL DEFAULT 0,
        refunded_amount DECIMAL(9,2) NOT NULL DEFAULT 0,
        fee DECIMAL(9,2) NOT NULL DEFAULT 0,
        net DECIMAL(9,2) NOT NULL DEFAULT 0,
        status VARCHAR(16) NOT NULL DEFAULT '',
        captured TINYINT(1) NOT NULL DEFAULT 1,
        disputed TINYINT(1) NOT NULL DEFAULT 0,
        dispute_status VARCHAR(30) NULL,
        dispute_reason VARCHAR(60) NULL,
        dispute_due DATETIME NULL,
        name VARCHAR(190) NULL,
        email VARCHAR(190) NULL,
        description VARCHAR(255) NULL,
        payout_id VARCHAR(40) NULL,
        kind VARCHAR(12) NOT NULL DEFAULT 'other',
        ops_ref VARCHAR(80) NULL,
        ops_amount DECIMAL(9,2) NULL,
        family_id INT UNSIGNED NULL,
        guess_family_id INT UNSIGNED NULL,
        state VARCHAR(12) NOT NULL DEFAULT 'unknown',
        state_note VARCHAR(255) NULL,
        sorted_at DATETIME NULL,
        sorted_by INT UNSIGNED NULL,
        sorted_note VARCHAR(500) NULL,
        sorted_state VARCHAR(12) NULL,
        synced_at DATETIME NULL,
        KEY made (created_at), KEY st (state, sorted_at), KEY pay (payout_id), KEY fam (family_id), KEY pi (pi)
    ) $cs");
    Db::run("CREATE TABLE IF NOT EXISTS stripe_payouts (
        id VARCHAR(40) PRIMARY KEY,
        account VARCHAR(10) NOT NULL DEFAULT 'ops',
        created_at DATETIME NOT NULL,
        arrival_date DATE NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        status VARCHAR(16) NOT NULL DEFAULT '',
        items INT NOT NULL DEFAULT 0,
        gross DECIMAL(10,2) NOT NULL DEFAULT 0,
        fees DECIMAL(10,2) NOT NULL DEFAULT 0,
        refunds DECIMAL(10,2) NOT NULL DEFAULT 0,
        other DECIMAL(10,2) NOT NULL DEFAULT 0,
        itemised_at DATETIME NULL,
        KEY arr (arrival_date)
    ) $cs");
}

/* ---------------------------------------------------------------- talking to Stripe (read only) */

/** The Stripe accounts to check: Ops' own key, plus Mega Cards' key if it's a different account. */
function strc_accounts(): array
{
    $acc = [];
    $ops = trim(bk_get('stripe_secret'));
    if ($ops !== '') {
        $acc['ops'] = $ops;
    }
    $mc = strc_megacards_key();
    if ($mc !== '' && $mc !== $ops) {
        $acc['cards'] = $mc;
    }
    return $acc;
}

function strc_megacards_key(): string
{
    // Mega Cards keeps its key in a file named in its config. The config isn't run here (it's Mega Cards' own
    // bootstrap); the file is found from the path written in it, or the usual place next to it.
    try {
        $env = getenv('MC_STRIPE_SECRET');
        if (is_string($env) && trim($env) !== '') {
            return trim($env);
        }
        $dir = APP_ROOT . '/megacards';
        $files = [];
        foreach (['config.local.php', 'config.php'] as $cf) {
            $src = is_file($dir . '/' . $cf) ? (string) @file_get_contents($dir . '/' . $cf) : '';
            if (preg_match("~'stripe_secret_file'\s*=>\s*'([^']+)'~", $src, $m)) {
                $files[] = $m[1];
            }
            if (preg_match("~'stripe_secret_file'\s*=>\s*(?:MC_ROOT|__DIR__)\s*\.\s*'([^']+)'~", $src, $m)) {
                $files[] = $dir . $m[1];
            }
        }
        $files[] = $dir . '/stripe_secret.txt';
        foreach ($files as $f) {
            if (is_file($f) && is_readable($f)) {
                $k = trim((string) file_get_contents($f));
                if (preg_match('/^(sk|rk)_(live|test)_/', $k)) {
                    return $k;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('stripe check: Mega Cards key: ' . $e->getMessage());
    }
    return '';
}

/** GET from Stripe. The local tests set $GLOBALS['strc_test_get'] to answer instead. */
function strc_get(string $key, string $path, array $params = []): array
{
    if (isset($GLOBALS['strc_test_get'])) {
        return ($GLOBALS['strc_test_get'])($path, $params, $key);
    }
    if (ops_is_test()) {
        throw new RuntimeException('Stripe isn\'t checked from the test copy.');
    }
    $ch = curl_init('https://api.stripe.com/v1/' . ltrim($path, '/') . ($params ? '?' . http_build_query($params) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERPWD => $key . ':', CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20']]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('Couldn\'t reach Stripe: ' . $err);
    }
    $j = json_decode((string) $body, true) ?: [];
    if ($code >= 400) {
        throw new RuntimeException('Stripe said: ' . ($j['error']['message'] ?? 'error ' . $code));
    }
    return $j;
}

/** Every item of a Stripe list, page by page (up to $max). */
function strc_list(string $key, string $path, array $params, int $max = 3000): array
{
    $out = [];
    $params['limit'] = 100;
    for ($page = 0; $page < 60; $page++) {
        $r = strc_get($key, $path, $params);
        foreach ((array) ($r['data'] ?? []) as $item) {
            $out[] = $item;
        }
        if (empty($r['has_more']) || !$out || count($out) >= $max) {
            break;
        }
        $params['starting_after'] = (string) end($out)['id'];
    }
    return $out;
}

function strc_pounds($pence): float
{
    return round(((int) $pence) / 100, 2);
}

function strc_dt($ts): string
{
    return date('Y-m-d H:i:s', (int) $ts);
}

/* ---------------------------------------------------------------- sync */

/** Brings Ops' copy of Stripe up to date, then matches every payment to Ops. Returns a summary. */
function strc_sync(bool $full = false): array
{
    strc_tables();
    $accounts = strc_accounts();
    if (!$accounts) {
        return ['ok' => false, 'error' => 'Stripe isn\'t set up in Ops yet (Admin → Online booking).'];
    }
    @set_time_limit(240);
    $last = (string) bk_get('stripe_check_at', '');
    $fromTs = ($full || $last === '') ? strtotime(STRC_FROM) : max(strtotime(STRC_FROM), strtotime($last) - 10 * 86400);
    $sum = ['ok' => true, 'charges' => 0, 'payouts' => 0, 'refunds' => 0, 'disputes' => 0, 'errors' => []];
    foreach ($accounts as $acct => $key) {
        try {
            strc_sync_account($acct, $key, $fromTs, $sum);
        } catch (Throwable $e) {
            $sum['errors'][] = ($acct === 'ops' ? '' : 'Mega Cards account: ') . $e->getMessage();
        }
    }
    strc_match_all();
    if (!$sum['errors']) {
        bk_set('stripe_check_at', date('Y-m-d H:i:s'));
    } else {
        $sum['ok'] = count($sum['errors']) < count($accounts);
        $sum['error'] = implode(' ', $sum['errors']);
    }
    bk_set('stripe_check_try', date('Y-m-d H:i:s'));
    return $sum;
}

function strc_sync_account(string $acct, string $key, int $fromTs, array &$sum): void
{
    $since = ['created' => ['gte' => $fromTs]];
    // Checkout sessions tell us what each payment was for (the reference Ops gave it)
    $sessions = [];
    foreach (strc_list($key, 'checkout/sessions', ['status' => 'complete', 'created' => ['gte' => $fromTs - 3 * 86400]]) as $s) {
        $pi = is_array($s['payment_intent'] ?? null) ? (string) $s['payment_intent']['id'] : (string) ($s['payment_intent'] ?? '');
        if ($pi !== '') {
            $sessions[$pi] = $s;
        }
    }
    foreach (strc_list($key, 'charges', $since + ['expand' => ['data.balance_transaction']]) as $c) {
        strc_save_charge($acct, $c, $sessions[(string) ($c['payment_intent'] ?? '')] ?? null);
        $sum['charges']++;
    }
    // Refunds and disputes can come long after the payment: refresh those charges too
    $recheck = [];
    foreach (strc_list($key, 'refunds', $since) as $r) {
        $recheck[(string) ($r['charge'] ?? '')] = true;
        $sum['refunds']++;
    }
    $disputes = strc_list($key, 'disputes', $since);
    foreach ($disputes as $d) {
        $recheck[(string) ($d['charge'] ?? '')] = true;
        $sum['disputes']++;
    }
    foreach (array_keys($recheck) as $cid) {
        if ($cid !== '' && !Db::value('SELECT 1 FROM stripe_txn WHERE id = ? AND synced_at >= NOW() - INTERVAL 5 MINUTE', [$cid])) {
            $c = strc_get($key, 'charges/' . $cid, ['expand' => ['balance_transaction']]);
            $sess = null;
            if (!empty($c['payment_intent'])) {
                $ss = strc_get($key, 'checkout/sessions', ['payment_intent' => (string) $c['payment_intent'], 'limit' => 1]);
                $sess = $ss['data'][0] ?? null;
            }
            strc_save_charge($acct, $c, $sess);
        }
    }
    foreach ($disputes as $d) {
        if (!empty($d['charge'])) {
            Db::run('UPDATE stripe_txn SET disputed = 1, dispute_status = ?, dispute_reason = ?, dispute_due = ? WHERE id = ?', [
                (string) ($d['status'] ?? ''), (string) ($d['reason'] ?? ''),
                !empty($d['evidence_details']['due_by']) ? strc_dt($d['evidence_details']['due_by']) : null, (string) $d['charge']]);
        }
    }
    // Payouts: what went to the bank, and which payments were in each
    foreach (strc_list($key, 'payouts', ['created' => ['gte' => $fromTs - 7 * 86400]], 500) as $p) {
        $id = (string) $p['id'];
        $had = Db::one('SELECT status, itemised_at FROM stripe_payouts WHERE id = ?', [$id]);
        Db::run('INSERT INTO stripe_payouts (id, account, created_at, arrival_date, amount, status) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE arrival_date = VALUES(arrival_date), amount = VALUES(amount), status = VALUES(status)',
            [$id, $acct, strc_dt($p['created']), date('Y-m-d', (int) ($p['arrival_date'] ?? $p['created'])), strc_pounds($p['amount'] ?? 0), (string) ($p['status'] ?? '')]);
        $sum['payouts']++;
        if ($had && $had['itemised_at'] && $had['status'] === ($p['status'] ?? '')) {
            continue;
        }
        $t = ['items' => 0, 'gross' => 0.0, 'fees' => 0.0, 'refunds' => 0.0, 'other' => 0.0];
        foreach (strc_list($key, 'balance_transactions', ['payout' => $id], 2000) as $bt) {
            $type = (string) ($bt['type'] ?? '');
            if ($type === 'payout') {
                continue;
            }
            $t['items']++;
            $t['fees'] += strc_pounds($bt['fee'] ?? 0);
            if (in_array($type, ['charge', 'payment'], true)) {
                $t['gross'] += strc_pounds($bt['amount'] ?? 0);
                $src = is_array($bt['source'] ?? null) ? (string) $bt['source']['id'] : (string) ($bt['source'] ?? '');
                if ($src !== '') {
                    Db::run('UPDATE stripe_txn SET payout_id = ? WHERE id = ?', [$id, $src]);
                }
            } elseif (in_array($type, ['refund', 'payment_refund', 'payment_failure_refund'], true)) {
                $t['refunds'] += strc_pounds($bt['amount'] ?? 0);
            } else {
                $t['other'] += strc_pounds($bt['amount'] ?? 0);
            }
        }
        Db::run('UPDATE stripe_payouts SET items = ?, gross = ?, fees = ?, refunds = ?, other = ?, itemised_at = NOW() WHERE id = ?',
            [$t['items'], round($t['gross'], 2), round($t['fees'], 2), round($t['refunds'], 2), round($t['other'], 2), $id]);
    }
}

function strc_save_charge(string $acct, array $c, ?array $s): void
{
    $bt = is_array($c['balance_transaction'] ?? null) ? $c['balance_transaction'] : [];
    $bd = (array) ($c['billing_details'] ?? []);
    $cd = (array) ($s['customer_details'] ?? []);
    $name = trim((string) ($cd['name'] ?? $bd['name'] ?? ''));
    $email = strtolower(trim((string) ($cd['email'] ?? $bd['email'] ?? $c['receipt_email'] ?? '')));
    $meta = (array) ($c['metadata'] ?? []);
    $cref = (string) ($s['client_reference_id'] ?? $meta['booking'] ?? '');
    if ($cref === '' && !empty($meta['kind']) && !empty($meta['ref'])) {
        $cref = ($meta['kind'] === 'camp' ? 'pcamp-' : ($meta['kind'] === 'invoice' ? 'pinv-' : '')) . $meta['ref'];
    }
    $row = [
        'account' => $acct,
        'pi' => (string) ($c['payment_intent'] ?? '') ?: null,
        'session' => $s ? (string) $s['id'] : null,
        'cref' => $cref !== '' ? mb_substr($cref, 0, 120) : null,
        'payment_link' => $s && !empty($s['payment_link']) ? (string) $s['payment_link'] : null,
        'created_at' => strc_dt($c['created'] ?? time()),
        'amount' => strc_pounds($c['amount'] ?? 0),
        'captured_amount' => strc_pounds($c['amount_captured'] ?? (!empty($c['captured']) ? ($c['amount'] ?? 0) : 0)),
        'refunded_amount' => strc_pounds($c['amount_refunded'] ?? 0),
        'fee' => $bt ? strc_pounds($bt['fee'] ?? 0) : 0,
        'net' => $bt ? strc_pounds($bt['net'] ?? 0) : 0,
        'status' => (string) ($c['status'] ?? ''),
        'captured' => !empty($c['captured']) ? 1 : 0,
        'disputed' => !empty($c['disputed']) ? 1 : 0,
        'name' => $name !== '' ? mb_substr($name, 0, 190) : null,
        'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
        'description' => mb_substr((string) ($c['description'] ?? $c['statement_descriptor'] ?? ''), 0, 255) ?: null,
        'synced_at' => date('Y-m-d H:i:s'),
    ];
    $cols = array_keys($row);
    Db::run('INSERT INTO stripe_txn (id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')
             ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn ($k) => "$k = VALUES($k)", array_filter($cols, fn ($k) => !in_array($k, ['session', 'cref', 'payment_link'], true))))
             . ', session = COALESCE(VALUES(session), session), cref = COALESCE(VALUES(cref), cref), payment_link = COALESCE(VALUES(payment_link), payment_link)',
        array_merge([(string) $c['id']], array_values($row)));
}

/* ---------------------------------------------------------------- matching to Ops */

function strc_one(string $sql, array $p): ?array
{
    try {
        return Db::one($sql, $p);
    } catch (Throwable $e) {
        return null; // a table that isn't there yet (nothing of that kind has been sold)
    }
}

/** What Ops has for one Stripe payment: [kind, ops ref, ops amount, family id, state, note]. */
function strc_match(array $t): array
{
    $sess = (string) ($t['session'] ?? '');
    $pi = (string) ($t['pi'] ?? '');
    $cref = (string) ($t['cref'] ?? '');
    $amt = (float) ($t['captured'] ? $t['captured_amount'] : $t['amount']);
    $same = fn ($a) => $a === null || abs((float) $a - $amt) < 0.01;

    // Online class booking: the fee is held on the card, then taken when staff confirm the booking
    $b = ($sess !== '' ? strc_one('SELECT * FROM online_bookings WHERE stripe_session = ?', [$sess]) : null)
        ?? ($pi !== '' ? strc_one('SELECT * FROM online_bookings WHERE stripe_pi = ?', [$pi]) : null)
        ?? (preg_match('/^[a-f0-9]{20}$/', $cref) ? strc_one('SELECT * FROM online_bookings WHERE ref = ?', [$cref]) : null);
    if ($b) {
        $fid = $b['family_id'] ? (int) $b['family_id'] : null;
        $ref = 'booking ' . $b['ref'];
        if (!$t['captured']) {
            if ($b['status'] === 'held' && strtotime((string) $t['created_at']) < time() - 6 * 86400 && $t['refunded_amount'] < $t['amount']) {
                return ['booking', $ref, null, $fid, 'oldhold', 'Booking still waiting to be confirmed on /bookings'];
            }
            return ['booking', $ref, null, $fid, 'held', $b['status'] === 'cancelled' ? 'Booking cancelled: the hold was let go' : 'Card held, taken when the booking is confirmed'];
        }
        $rec = $pi !== '' ? (float) (Db::value("SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE ext_ref = ?", ['ST:' . $pi]) ?: 0) : 0.0;
        if ($b['status'] !== 'confirmed') {
            return ['booking', $ref, $rec ?: null, $fid, 'missing', 'Fee taken, but the booking is "' . $b['status'] . '" in Ops'];
        }
        if ($rec > 0 && !$same($rec)) {
            return ['booking', $ref, $rec, $fid, 'amount', 'Ops recorded ' . money($rec) . ' on the term invoice'];
        }
        return ['booking', $ref, $rec ?: $amt, $fid, 'ok', $rec > 0 ? 'Fee recorded on the term invoice' : 'Fee taken when confirmed (no term invoice yet: kept as credit)'];
    }

    // Parent account: one-off invoice
    $o = ($sess !== '' ? strc_one('SELECT * FROM portal_invoice_pays WHERE stripe_session = ?', [$sess]) : null)
        ?? (str_starts_with($cref, 'pinv-') ? strc_one('SELECT * FROM portal_invoice_pays WHERE ref = ?', [substr($cref, 5)]) : null);
    if ($o) {
        $fid = (int) $o['family_id'] ?: null;
        if ($o['status'] !== 'paid') {
            return ['pinv', 'invoice ' . (int) $o['invoice_id'], (float) $o['amount'], $fid, 'missing', 'Not recorded on invoice ' . (int) $o['invoice_id']];
        }
        return ['pinv', 'invoice ' . (int) $o['invoice_id'], (float) $o['amount'], $fid, $same($o['amount']) ? 'ok' : 'amount', 'Recorded on invoice ' . (int) $o['invoice_id']];
    }

    // Parent account: camp days
    $o = ($sess !== '' ? strc_one('SELECT * FROM portal_camp_orders WHERE stripe_session = ?', [$sess]) : null)
        ?? (str_starts_with($cref, 'pcamp-') ? strc_one('SELECT * FROM portal_camp_orders WHERE ref = ?', [substr($cref, 6)]) : null);
    if ($o) {
        $fid = (int) $o['family_id'] ?: null;
        if ($o['status'] !== 'booked') {
            return ['pcamp', 'camp order ' . $o['ref'], (float) $o['card_total'], $fid, 'missing', 'Camp order is "' . $o['status'] . '" in Ops: the days may not be booked'];
        }
        return ['pcamp', 'camp order ' . $o['ref'], (float) $o['card_total'], $fid, $same($o['card_total']) ? 'ok' : 'amount', 'Camp days booked'];
    }

    // Catalan Masterclass payment link
    $o = $sess !== '' ? strc_one('SELECT * FROM mc_payments WHERE stripe_session = ?', [$sess]) : null;
    if ($o) {
        $e = (string) $o['entry_ids'] !== '' ? strc_one('SELECT family_id FROM mc_entries WHERE id = ?', [(int) explode(',', (string) $o['entry_ids'])[0]]) : null;
        $fid = $e && $e['family_id'] ? (int) $e['family_id'] : null;
        if ($o['status'] === 'unmatched') {
            return ['masterclass', 'masterclass payment ' . (int) $o['id'], (float) $o['amount'], $fid, 'notlinked', 'Not matched to a player yet (Masterclass → payments)'];
        }
        return ['masterclass', 'masterclass payment ' . (int) $o['id'], (float) $o['amount'], $fid, $same($o['amount']) ? 'ok' : 'amount', 'Recorded on the Masterclass'];
    }

    // Mega Cards
    $o = ($sess !== '' ? strc_one('SELECT * FROM mega_card_orders WHERE stripe_session_id = ?', [$sess]) : null)
        ?? ($pi !== '' ? strc_one('SELECT * FROM mega_card_orders WHERE stripe_payment_intent = ?', [$pi]) : null)
        ?? ($cref !== '' ? strc_one('SELECT * FROM mega_card_orders WHERE ref = ?', [$cref]) : null);
    if ($o) {
        $total = round(((int) $o['total_pence']) / 100, 2);
        $fid = null;
        if (!empty($o['email'])) {
            $fid = (int) (Db::value('SELECT id FROM families WHERE LOWER(email) = ? OR LOWER(email2) = ? LIMIT 1', [strtolower((string) $o['email']), strtolower((string) $o['email'])]) ?: 0) ?: null;
        }
        if (!in_array($o['status'], ['paid', 'printed', 'collected'], true)) {
            return ['megacards', 'Mega Cards order ' . $o['ref'], $total, $fid, 'missing', 'Order is "' . $o['status'] . '" in Mega Cards'];
        }
        return ['megacards', 'Mega Cards order ' . $o['ref'], $total, $fid, $same($total) ? 'ok' : 'amount', 'Order ' . $o['status']];
    }

    // Kit shop (its own webhook writes shop_orders)
    $o = ($sess !== '' ? strc_one('SELECT * FROM shop_orders WHERE stripe_session = ?', [$sess]) : null)
        ?? (preg_match('/^\d{1,8}$/', $cref) ? strc_one('SELECT * FROM shop_orders WHERE shop_order_id = ?', [$cref]) : null);
    if ($o) {
        $fid = $o['family_id'] ? (int) $o['family_id'] : null;
        if ($o['status'] === 'unmatched' || !$fid) {
            return ['shop', 'shop order ' . $o['shop_order_id'], (float) $o['total'], $fid, 'notlinked', 'Not matched to a family yet (Kit → Shop orders)'];
        }
        return ['shop', 'shop order ' . $o['shop_order_id'], (float) $o['total'], $fid, $same($o['total']) ? 'ok' : 'amount', 'On the family with invoice ' . (int) $o['invoice_id']];
    }

    // Any other card payment Ops recorded against this payment
    if ($pi !== '') {
        $r = strc_one("SELECT ip.invoice_id, SUM(ip.amount) AS amt, i.family_id FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
                       WHERE ip.ext_ref = ? GROUP BY ip.invoice_id, i.family_id LIMIT 1", ['ST:' . $pi]);
        if ($r && $r['invoice_id']) {
            return ['invoice', 'invoice ' . (int) $r['invoice_id'], (float) $r['amt'], (int) $r['family_id'] ?: null, $same($r['amt']) ? 'ok' : 'amount', 'Recorded on invoice ' . (int) $r['invoice_id']];
        }
    }
    $kind = str_starts_with($cref, 'pinv-') ? 'pinv' : (str_starts_with($cref, 'pcamp-') ? 'pcamp' : (str_starts_with($cref, 'mc-') ? 'masterclass'
        : (preg_match('/^[a-f0-9]{20}$/', $cref) ? 'booking' : (stripos((string) $t['description'], 'mega card') !== false || $t['account'] === 'cards' ? 'megacards' : 'other'))));
    return [$kind, null, null, null, $t['captured'] ? 'unknown' : 'held', $t['captured'] ? '' : 'Card held, not taken'];
}

/** Matches every payment again (cheap: it's all in Ops' database). */
function strc_match_all(): void
{
    strc_tables();
    foreach (Db::all("SELECT * FROM stripe_txn WHERE status = 'succeeded'") as $t) {
        [$kind, $ref, $opsAmt, $fid, $state, $note] = strc_match($t);
        if ($state === 'ok' || $state === 'notlinked' || $state === 'amount') {
            // A refund or dispute outranks "recorded": Ops may still be counting money that went back
            if ((int) $t['disputed'] === 1) {
                $state = 'dispute';
                $note = 'Dispute: ' . str_replace('_', ' ', (string) $t['dispute_reason']) . ' (' . str_replace('_', ' ', (string) $t['dispute_status']) . ')'
                    . ($t['dispute_due'] ? ', reply to Stripe by ' . fdate((string) $t['dispute_due'], 'j M') : '');
            } elseif ((float) $t['refunded_amount'] > 0 && $t['captured']) {
                $state = 'refund';
                $note = money($t['refunded_amount']) . ' of ' . money($t['captured_amount']) . ' refunded. ' . $note;
            }
        } elseif (in_array($state, ['unknown', 'missing'], true) && (int) $t['disputed'] === 1) {
            $state = 'dispute';
        } elseif (in_array($state, ['unknown', 'missing'], true) && $t['captured'] && (float) $t['refunded_amount'] + 0.005 >= (float) $t['captured_amount']) {
            $state = 'refunded'; // all of it went back, so there's nothing for Ops to record
            $note = 'Refunded in full in Stripe';
        }
        $guess = null;
        if (!$fid && $t['email']) {
            $guess = (int) (Db::value('SELECT id FROM families WHERE LOWER(email) = ? OR LOWER(email2) = ? ORDER BY id DESC LIMIT 1', [$t['email'], $t['email']]) ?: 0) ?: null;
        }
        Db::run('UPDATE stripe_txn SET kind = ?, ops_ref = ?, ops_amount = ?, family_id = ?, guess_family_id = ?, state = ?, state_note = ? WHERE id = ?',
            [$kind, $ref, $opsAmt, $fid, $guess, $state, mb_substr((string) $note, 0, 255) ?: null, $t['id']]);
        // A sorted item comes back if its problem changes (say, a refund after it was sorted)
        if ($t['sorted_at'] && $t['sorted_state'] && $t['sorted_state'] !== $state && !in_array($state, STRC_FINE, true)) {
            Db::run('UPDATE stripe_txn SET sorted_at = NULL, sorted_by = NULL WHERE id = ?', [$t['id']]);
        }
    }
}

/* ---------------------------------------------------------------- pages */

function strc_to_sort(): array
{
    return Db::all(
        "SELECT t.*, f.name AS family, f.legacy_id, g.name AS guess, g.legacy_id AS guess_cs FROM stripe_txn t
         LEFT JOIN families f ON f.id = t.family_id LEFT JOIN families g ON g.id = t.guess_family_id
         WHERE t.status = 'succeeded' AND t.state NOT IN ('ok', 'held', 'refunded') AND t.sorted_at IS NULL
         ORDER BY FIELD(t.state, 'dispute', 'unknown', 'missing', 'refund', 'amount', 'oldhold', 'notlinked'), t.created_at DESC"
    );
}

/** GET /reports/stripe */
function report_stripe(): void
{
    require_finance();
    strc_tables();
    $month = (string) input('month', '');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $sync = null;
    $at = (string) bk_get('stripe_check_at', '');
    $tried = (string) bk_get('stripe_check_try', '');
    if (strc_accounts() && !ops_is_test() && ($at === '' || strtotime($at) < time() - 3600) && ($tried === '' || strtotime($tried) < time() - 600)) {
        $sync = strc_sync();
        $at = (string) bk_get('stripe_check_at', '');
    }
    $from = $month . '-01 00:00:00';
    $to = date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59';
    $rows = Db::all(
        "SELECT t.*, f.name AS family, f.legacy_id, g.name AS guess FROM stripe_txn t LEFT JOIN families f ON f.id = t.family_id
         LEFT JOIN families g ON g.id = t.guess_family_id WHERE t.status = 'succeeded' AND t.created_at BETWEEN ? AND ? ORDER BY t.created_at DESC",
        [$from, $to]
    );
    $taken = array_filter($rows, fn ($r) => (int) $r['captured'] === 1);
    $byKind = [];
    foreach ($taken as $r) {
        $k = $r['kind'];
        $byKind[$k] ??= ['n' => 0, 'gross' => 0.0, 'fee' => 0.0, 'refunded' => 0.0, 'net' => 0.0];
        $byKind[$k]['n']++;
        $byKind[$k]['gross'] += (float) $r['captured_amount'];
        $byKind[$k]['fee'] += (float) $r['fee'];
        $byKind[$k]['refunded'] += (float) $r['refunded_amount'];
        $byKind[$k]['net'] += (float) $r['net'];
    }
    uasort($byKind, fn ($a, $b) => $b['gross'] <=> $a['gross']);
    $payouts = Db::all('SELECT * FROM stripe_payouts WHERE arrival_date BETWEEN ? AND ? ORDER BY arrival_date DESC', [substr($from, 0, 10), substr($to, 0, 10)]);
    foreach ($payouts as &$p) {
        $p['lines'] = Db::all('SELECT t.*, f.name AS family FROM stripe_txn t LEFT JOIN families f ON f.id = t.family_id WHERE t.payout_id = ? ORDER BY t.created_at', [$p['id']]);
    }
    unset($p);
    $held = Db::all("SELECT t.*, f.name AS family FROM stripe_txn t LEFT JOIN families f ON f.id = t.family_id
                     WHERE t.status = 'succeeded' AND t.captured = 0 AND t.refunded_amount < t.amount AND t.created_at >= NOW() - INTERVAL 8 DAY ORDER BY t.created_at");
    render('reports/stripe', [
        'title' => 'Stripe payments', 'month' => $month, 'rows' => $rows, 'byKind' => $byKind, 'payouts' => $payouts, 'held' => $held,
        'toSort' => strc_to_sort(), 'checkedAt' => $at, 'sync' => $sync, 'accounts' => array_keys(strc_accounts()),
        'opsStripe' => (float) Db::value("SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE source = 'stripe' AND paid_on BETWEEN ? AND ?", [substr($from, 0, 10), substr($to, 0, 10)]),
        'sorted' => Db::all("SELECT t.*, u.name AS who, f.name AS family FROM stripe_txn t LEFT JOIN users u ON u.id = t.sorted_by LEFT JOIN families f ON f.id = t.family_id
                             WHERE t.sorted_at IS NOT NULL ORDER BY t.sorted_at DESC LIMIT 15"),
    ]);
}

/** POST /reports/stripe/sync: check Stripe now. */
function report_stripe_sync(): void
{
    require_finance();
    $full = input('full') === '1';
    $r = strc_sync($full);
    audit('stripe_check', null, null, ['charges' => $r['charges'] ?? 0, 'full' => $full]);
    if (!$r['ok']) {
        flash('Couldn\'t check Stripe: ' . ($r['error'] ?? 'unknown problem'), 'bad');
    } else {
        flash('Checked with Stripe: ' . (int) $r['charges'] . ' payment' . ((int) $r['charges'] === 1 ? '' : 's') . ' and ' . (int) $r['payouts'] . ' payout'
            . ((int) $r['payouts'] === 1 ? '' : 's') . ' looked at.' . (!empty($r['error']) ? ' ' . $r['error'] : ''), !empty($r['error']) ? 'warn' : 'ok');
    }
    redirect('/reports/stripe' . (input('month') ? '?month=' . urlencode((string) input('month')) : ''));
}

/** POST /reports/stripe/sort: mark a "to sort" item sorted (or open it again). */
function report_stripe_sort(): void
{
    require_finance();
    strc_tables();
    $id = (string) input('id', '');
    $t = Db::one('SELECT * FROM stripe_txn WHERE id = ?', [$id]) ?? not_found();
    if (input('undo') === '1') {
        Db::run('UPDATE stripe_txn SET sorted_at = NULL, sorted_by = NULL, sorted_note = NULL, sorted_state = NULL WHERE id = ?', [$id]);
        flash('Back on the list to sort.');
        redirect('/reports/stripe#to-sort');
    }
    $note = mb_substr(trim((string) input('note', '')), 0, 500);
    if ($note === '') {
        flash('Add a short note saying how it was sorted (e.g. "recorded on invoice 1234", "refunded, Ops payment removed").', 'bad');
        redirect('/reports/stripe#to-sort');
    }
    Db::run('UPDATE stripe_txn SET sorted_at = NOW(), sorted_by = ?, sorted_note = ?, sorted_state = state WHERE id = ?', [Auth::id(), $note, $id]);
    $fid = (int) ($t['family_id'] ?: $t['guess_family_id'] ?: 0);
    $cs = trim((string) input('cs', ''));
    if ($cs !== '' && preg_match('/(\d{3,})/', $cs, $m)) {
        $fid = (int) (Db::value('SELECT id FROM families WHERE legacy_id = ?', [(int) $m[1]]) ?: 0) ?: $fid;
    }
    if ($fid && ($cs !== '' || $t['family_id'])) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
            'body' => 'Stripe payment ' . money($t['captured_amount'] ?: $t['amount']) . ' on ' . fdate((string) $t['created_at'], 'j M Y') . ' (' . (STRC_KINDS[$t['kind']] ?? $t['kind']) . '): sorted. ' . $note]);
    }
    audit('stripe_sorted', $fid ? 'family' : null, $fid ?: null, ['charge' => $id, 'state' => $t['state']]);
    flash('Marked as sorted.');
    redirect('/reports/stripe#to-sort');
}

/** GET /reports/stripe/csv?month=YYYY-MM: every Stripe payment in the month, for the accounts. */
function report_stripe_csv(): void
{
    require_finance();
    strc_tables();
    $month = (string) input('month', date('Y-m'));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $rows = Db::all(
        "SELECT t.*, f.name AS family, f.legacy_id, p.arrival_date FROM stripe_txn t LEFT JOIN families f ON f.id = t.family_id
         LEFT JOIN stripe_payouts p ON p.id = t.payout_id WHERE t.status = 'succeeded' AND t.captured = 1 AND t.created_at BETWEEN ? AND ? ORDER BY t.created_at",
        [$month . '-01 00:00:00', date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59']
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stripe-payments-' . $month . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'What', 'Family', 'CS number', 'Name in Stripe', 'Email in Stripe', 'In Ops', 'Amount', 'Refunded', 'Stripe fee', 'Net', 'Paid to bank', 'Check', 'Stripe payment']);
    foreach ($rows as $r) {
        fputcsv($out, [substr((string) $r['created_at'], 0, 16), STRC_KINDS[$r['kind']] ?? $r['kind'], (string) $r['family'], $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '',
            (string) $r['name'], (string) $r['email'], (string) $r['ops_ref'], number_format((float) $r['captured_amount'], 2, '.', ''), number_format((float) $r['refunded_amount'], 2, '.', ''),
            number_format((float) $r['fee'], 2, '.', ''), number_format((float) $r['net'], 2, '.', ''), (string) $r['arrival_date'],
            in_array($r['state'], STRC_FINE, true) ? ($r['state'] === 'refunded' ? 'refunded in full' : 'ok') : (($r['sorted_at'] ? 'sorted: ' : '') . (STRC_PROBLEMS[$r['state']] ?? $r['state'])), (string) ($r['pi'] ?: $r['id'])]);
    }
    fclose($out);
    exit;
}

/** For Reports → Reconciliation and the nightly check. */
function strc_month_summary(string $month): array
{
    strc_tables();
    $r = Db::one("SELECT COUNT(*) n, COALESCE(SUM(captured_amount), 0) gross, COALESCE(SUM(fee), 0) fee, COALESCE(SUM(refunded_amount), 0) refunded, COALESCE(SUM(net), 0) net
                  FROM stripe_txn WHERE status = 'succeeded' AND captured = 1 AND created_at BETWEEN ? AND ?",
        [$month . '-01 00:00:00', date('Y-m-t', strtotime($month . '-01')) . ' 23:59:59']) ?? [];
    $r['to_sort'] = (int) Db::value("SELECT COUNT(*) FROM stripe_txn WHERE status = 'succeeded' AND state NOT IN ('ok', 'held', 'refunded') AND sorted_at IS NULL");
    $r['checked_at'] = (string) bk_get('stripe_check_at', '');
    $r['paid_out'] = (float) Db::value('SELECT COALESCE(SUM(amount), 0) FROM stripe_payouts WHERE arrival_date BETWEEN ? AND ? AND status = ?', [$month . '-01', date('Y-m-t', strtotime($month . '-01')), 'paid']);
    return $r;
}

/** The Stripe dashboard page for one payment. */
function strc_dash_url(array $t): string
{
    return 'https://dashboard.stripe.com/payments/' . rawurlencode((string) ($t['pi'] ?: $t['id']));
}
