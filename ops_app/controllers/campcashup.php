<?php
declare(strict_types=1);

/*
 * End-of-day camp cash-up (21 Dec 2026, Ops improvement list "Money"). GET/POST /camps/cashup?day=YYYY-MM-DD
 * Olly does it at the end of a camp day. What Ops expects is the money actually TAKEN that day (the receipts,
 * camp_ledger), whatever days it was for: a Monday payment for the whole week is Monday's money.
 *   Cash expected  = cash receipts that day + change left on a family's camp account (it stays in the till)
 *                    - cash handed back from a camp account (refunds)
 *   Card expected  = card receipts that day, not counting online payments in the parent account (they never touch the machine)
 *   Shown only     = childcare vouchers, online card payments, payments from the account balance
 * He counts each till and enters what he started with (the float: about £50 across the two tills, mostly £5 notes for
 * change), and the card machine's number of receipts and total. Ops shows what matches and what doesn't; a difference
 * needs a note to sign off. The week shows each day's cash-up and the cash to bank (counted minus float).
 * Table camp_cashups (one row per day, created on first use); every save is in the audit log.
 */

/** Who can do the cash-up: office logins (admin or staff) and finance logins; not coach logins. */
function cashup_allowed(): bool
{
    return Auth::canSeeFinance() || in_array((string) (Auth::user()['role'] ?? ''), ['admin', 'staff'], true);
}

function cashup_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS camp_cashups (
        day DATE NOT NULL PRIMARY KEY,
        tills TEXT NULL,
        float_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        counted_total DECIMAL(10,2) NOT NULL DEFAULT 0,
        cash_expected DECIMAL(10,2) NOT NULL DEFAULT 0,
        card_expected DECIMAL(10,2) NOT NULL DEFAULT 0,
        card_expected_n INT NOT NULL DEFAULT 0,
        card_receipts_n INT NULL,
        card_receipts_total DECIMAL(10,2) NULL,
        note VARCHAR(1000) NULL,
        signed_by INT UNSIGNED NULL,
        signed_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** The first £ amount after $label in a receipt's text (money() writes £1,234.56). */
function cashup_amount_after(string $text, string $label): ?float
{
    return preg_match('/' . preg_quote($label, '/') . '\s*£\s?([\d,]+(?:\.\d{1,2})?)/u', $text, $m) ? (float) str_replace(',', '', $m[1]) : null;
}

/** Every money line taken on $day, sorted into what goes in the tills, on the card machine, and the rest. */
function cashup_expected(string $day): array
{
    $groups = [];
    foreach (['cash', 'refund', 'card', 'online', 'ccv', 'account'] as $g) {
        $groups[$g] = ['n' => 0, 'total' => 0.0, 'rows' => []];
    }
    $rows = Db::all("SELECT l.*, f.name AS family, u.name AS who FROM camp_ledger l
        LEFT JOIN families f ON f.id = l.family_id LEFT JOIN users u ON u.id = l.user_id
        WHERE l.at >= ? AND l.at < ? + INTERVAL 1 DAY ORDER BY l.at, l.id", [$day, $day]);
    $add = function (string $g, array $r, float $amount, string $what) use (&$groups) {
        $groups[$g]['n']++;
        $groups[$g]['total'] = round($groups[$g]['total'] + $amount, 2);
        $groups[$g]['rows'][] = ['at' => $r['at'], 'family_id' => $r['family_id'], 'family' => $r['family'], 'who' => $r['who'] ?: ($r['legacy_id'] ? 'Camp CRM' : 'Parent account'),
            'amount' => $amount, 'what' => $what, 'legacy' => !empty($r['legacy_id'])];
    };
    foreach ($rows as $r) {
        $items = (string) $r['items'];
        $first = mb_strimwidth(trim((string) strtok($items, "\n")), 0, 90, '…');
        $value = round((float) $r['value'], 2);
        $method = (string) $r['method'];
        if ($method === 'cash' && $value > 0.004) {
            // Change the parent left on their camp account stays in the till
            $kept = preg_match('/change £\s?([\d,]+\.\d{2}) \(added to account/u', $items, $m) ? (float) str_replace(',', '', $m[1]) : 0.0;
            $add('cash', $r, round($value + $kept, 2), $first . ($kept > 0 ? ' (+' . money($kept) . ' change kept on their account)' : ''));
        } elseif ($method === 'cash' && str_starts_with($items, 'Taken from account:')) {
            $out = cashup_amount_after($items, 'Taken from account:');
            if ($out) {
                $add('refund', $r, $out, $first);
            }
        } elseif ($method === 'card' && $value > 0.004) {
            $add(str_contains($items, 'online in the parent account') ? 'online' : 'card', $r, $value, $first);
        } elseif (in_array($method, ['ccv', 'account'], true) && $value > 0.004) {
            $add($method, $r, $value, $first);
        }
    }
    return ['groups' => $groups, 'cash' => round($groups['cash']['total'] - $groups['refund']['total'], 2),
        'card' => $groups['card']['total'], 'card_n' => $groups['card']['n']];
}

/** The saved cash-up for a day, with its tills decoded. */
function cashup_saved(string $day): ?array
{
    cashup_table();
    $c = Db::one('SELECT c.*, u.name AS signed_name FROM camp_cashups c LEFT JOIN users u ON u.id = c.signed_by WHERE c.day = ?', [$day]);
    if ($c) {
        $c['tills'] = json_decode((string) $c['tills'], true) ?: [];
    }
    return $c;
}

/** Mon–Fri of the day's week: each day's money and cash-up, and the totals to bank. */
function cashup_week(string $day): array
{
    $mon = date('Y-m-d', strtotime($day . (date('N', strtotime($day)) == 1 ? '' : ' last monday')));
    $days = [];
    $bank = ['cash' => 0.0, 'card' => 0.0, 'signed' => 0, 'with_money' => 0];
    for ($i = 0; $i < 5; $i++) {
        $d = date('Y-m-d', strtotime("$mon +$i days"));
        $e = cashup_expected($d);
        $s = cashup_saved($d);
        $has = $e['groups']['cash']['n'] + $e['groups']['card']['n'] + $e['groups']['refund']['n'] > 0;
        $days[$d] = ['expected' => $e, 'saved' => $s, 'has_money' => $has];
        $bank['with_money'] += $has ? 1 : 0;
        if ($s && $s['signed_at']) {
            $bank['signed']++;
            $bank['cash'] += (float) $s['counted_total'] - (float) $s['float_total'];
            $bank['card'] += (float) ($s['card_receipts_total'] ?? 0);
        }
    }
    return ['mon' => $mon, 'days' => $days, 'bank' => $bank];
}

/** GET /camps/cashup */
function camps_cashup(): void
{
    Auth::require();
    if (!cashup_allowed()) {
        flash('The cash-up is for office logins.', 'bad');
        redirect('/camps/register');
    }
    cashup_table();
    $day = (string) input('day', date('Y-m-d'));
    if (!valid_date($day)) {
        $day = date('Y-m-d');
    }
    $saved = cashup_saved($day);
    // The float usually carries over: start from the last cash-up's
    $last = $saved ?: Db::one('SELECT tills FROM camp_cashups WHERE day < ? ORDER BY day DESC LIMIT 1', [$day]);
    $lastTills = $saved ? $saved['tills'] : (json_decode((string) ($last['tills'] ?? ''), true) ?: []);
    $draft = $_SESSION['cashup_draft'] ?? null;
    unset($_SESSION['cashup_draft']);
    if (!is_array($draft) || ($draft['day'] ?? '') !== $day) {
        $draft = null;
    }
    render('camps/cashup', ['day' => $day, 'draft' => $draft, 'exp' => cashup_expected($day), 'saved' => $saved, 'week' => cashup_week($day), 'lastTills' => $lastTills,
        'camp' => function_exists('camp_for_day') ? camp_for_day($day) : null, 'title' => 'Camp cash-up · ' . fdate($day, 'D j M')]);
}

/** POST /camps/cashup — save and sign off a day's cash-up. */
function camps_cashup_save(): void
{
    Auth::require();
    if (!cashup_allowed()) {
        flash('The cash-up is for office logins.', 'bad');
        redirect('/camps/register');
    }
    cashup_table();
    $day = (string) input('day', '');
    if (!valid_date($day)) {
        flash('Pick the camp day first.', 'bad');
        redirect('/camps/cashup');
    }
    $back = '/camps/cashup?day=' . $day;
    $tills = [];
    foreach ([1, 2] as $t) {
        $counted = parse_money((string) input("till{$t}_counted", ''));
        $float = parse_money((string) input("till{$t}_float", '')) ?? 0.0;
        if ($counted === null && $float <= 0) {
            continue;
        }
        $tills[] = ['till' => $t, 'counted' => round((float) $counted, 2), 'float' => round($float, 2)];
    }
    if (!$tills) {
        flash('Enter what\'s in the till (and the float you started with).', 'bad');
        redirect($back);
    }
    $counted = round(array_sum(array_column($tills, 'counted')), 2);
    $float = round(array_sum(array_column($tills, 'float')), 2);
    $exp = cashup_expected($day);
    $rn = input('card_receipts_n', '');
    $rn = $rn === '' || $rn === null ? null : max(0, (int) $rn);
    $rt = parse_money((string) input('card_receipts_total', ''));
    $note = mb_substr(trim((string) input('note', '')), 0, 1000);
    $cashDiff = round(($counted - $float) - $exp['cash'], 2);
    $cardDiff = $rt === null ? 0.0 : round($rt - $exp['card'], 2);
    $off = [];
    if (abs($cashDiff) >= 0.01) {
        $off[] = 'cash is ' . ($cashDiff > 0 ? money($cashDiff) . ' over' : money(-$cashDiff) . ' short');
    }
    if (abs($cardDiff) >= 0.01) {
        $off[] = 'card is ' . ($cardDiff > 0 ? money($cardDiff) . ' over' : money(-$cardDiff) . ' short');
    }
    if ($rn !== null && $rn !== $exp['card_n']) {
        $off[] = $rn . ' card receipt' . ($rn === 1 ? '' : 's') . ' but Ops has ' . $exp['card_n'];
    }
    if ($off && $note === '') {
        flash('It doesn\'t match: ' . implode(', ', $off) . '. Add a note saying why, then sign off.', 'bad');
        $_SESSION['cashup_draft'] = $_POST;
        redirect($back);
    }
    $before = cashup_saved($day);
    Db::run('INSERT INTO camp_cashups (day, tills, float_total, counted_total, cash_expected, card_expected, card_expected_n, card_receipts_n, card_receipts_total, note, signed_by, signed_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE tills = VALUES(tills), float_total = VALUES(float_total), counted_total = VALUES(counted_total), cash_expected = VALUES(cash_expected),
            card_expected = VALUES(card_expected), card_expected_n = VALUES(card_expected_n), card_receipts_n = VALUES(card_receipts_n),
            card_receipts_total = VALUES(card_receipts_total), note = VALUES(note), signed_by = VALUES(signed_by), signed_at = NOW()',
        [$day, json_encode($tills), $float, $counted, $exp['cash'], $exp['card'], $exp['card_n'], $rn, $rt, $note !== '' ? $note : null, Auth::id()]);
    unset($_SESSION['cashup_draft']);
    audit($before ? 'camp_cashup_changed' : 'camp_cashup', null, null, ['day' => $day, 'tills' => $tills, 'cash_expected' => $exp['cash'], 'cash_diff' => $cashDiff,
        'card_expected' => $exp['card'], 'card_total' => $rt, 'card_receipts' => $rn, 'before' => $before ? ['counted' => $before['counted_total'], 'float' => $before['float_total'],
        'card_total' => $before['card_receipts_total'], 'signed_by' => $before['signed_by'], 'signed_at' => $before['signed_at']] : null]);
    flash('Cash-up for ' . fdate($day, 'D j M') . ' signed off: ' . money($counted - $float) . ' cash taken'
        . (abs($cashDiff) >= 0.01 ? ' (' . ($cashDiff > 0 ? money($cashDiff) . ' over' : money(-$cashDiff) . ' short') . ')' : ', matches')
        . ($rt !== null ? '; card ' . money($rt) . (abs($cardDiff) >= 0.01 ? ' (' . ($cardDiff > 0 ? money($cardDiff) . ' over' : money(-$cardDiff) . ' short') . ')' : ', matches') : '') . '.');
    redirect($back);
}

/** For the nightly health check: camp days with money taken but no signed-off cash-up, and cash-ups that didn't match. */
function cashup_health(string $day): array
{
    cashup_table();
    $e = cashup_expected($day);
    $s = cashup_saved($day);
    $has = $e['groups']['cash']['n'] + $e['groups']['card']['n'] + $e['groups']['refund']['n'] > 0;
    if (!$has && !$s) {
        return [];
    }
    if (!$s || !$s['signed_at']) {
        return ['Camp cash-up for ' . fdate($day, 'D j M') . ' not signed off (' . money($e['cash']) . ' cash, ' . money($e['card']) . ' card taken)'];
    }
    $out = [];
    $cashDiff = round(((float) $s['counted_total'] - (float) $s['float_total']) - (float) $s['cash_expected'], 2);
    if (abs($cashDiff) >= 0.01) {
        $out[] = 'Camp cash ' . fdate($day, 'D j M') . ' ' . ($cashDiff > 0 ? money($cashDiff) . ' over' : money(-$cashDiff) . ' short') . ($s['note'] ? ': ' . $s['note'] : '');
    }
    if ($s['card_receipts_total'] !== null && abs((float) $s['card_receipts_total'] - (float) $s['card_expected']) >= 0.01) {
        $d = round((float) $s['card_receipts_total'] - (float) $s['card_expected'], 2);
        $out[] = 'Camp card ' . fdate($day, 'D j M') . ' ' . ($d > 0 ? money($d) . ' over' : money(-$d) . ' short') . ($s['note'] ? ': ' . $s['note'] : '');
    }
    if (abs($e['cash'] - (float) $s['cash_expected']) >= 0.01 || abs($e['card'] - (float) $s['card_expected']) >= 0.01) {
        $out[] = 'Camp payments for ' . fdate($day, 'D j M') . ' changed after the cash-up was signed off';
    }
    return $out;
}
