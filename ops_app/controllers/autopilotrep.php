<?php
declare(strict_types=1);

/*
 * Autopilot reports (16 Nov 2026, Matt): the Autopilot control page, families at risk, the monthly money
 * reconciliation, the next-term forecast and the Monday 7:30am email to Ben. Jobs themselves: controllers/autopilot.php.
 */

const AP_WEEKLY_TO = 'ben@catalansoccer.com';
const AP_WEEKLY_BOX = 1; // inbox@

/* ---------- Monday email ---------- */

/** Last week's figures (Monday to Sunday). */
function ap_week_figs(string $mon): array
{
    $sun = date('Y-m-d', strtotime($mon . ' +6 days'));
    $new = Db::one("SELECT COUNT(*) AS n, COUNT(DISTINCT family_id) AS fams, COALESCE(SUM(invoice_total), 0) AS v FROM sales WHERE outcome = 'converted' AND sale_date BETWEEN ? AND ?", [$mon, $sun]) ?? [];
    // 20 Nov 2026: full value of the class invoices raised that week for the new members (this term and next), not just what the sale recorded
    $val = (float) Db::value(
        "SELECT COALESCE(SUM(i.total), 0) FROM invoices i JOIN programmes p ON p.id = i.programme_id
         WHERE i.status <> 'void' AND p.type = 'class' AND DATE(i.created_at) BETWEEN ? AND ?
           AND i.family_id IN (SELECT family_id FROM sales WHERE outcome = 'converted' AND family_id IS NOT NULL AND sale_date BETWEEN ? AND ?)",
        [$mon, $sun, $mon, $sun]
    );
    $cash = [];
    foreach (Db::all("SELECT method, COALESCE(SUM(amount), 0) AS t FROM invoice_payments WHERE paid_on BETWEEN ? AND ? AND method <> 'CREDIT' GROUP BY method ORDER BY t DESC", [$mon, $sun]) as $r) {
        $cash[(string) $r['method']] = round((float) $r['t'], 2);
    }
    return [
        'from' => $mon, 'to' => $sun,
        'new' => (int) ($new['n'] ?? 0), 'new_fams' => (int) ($new['fams'] ?? 0), 'new_value' => round($val, 2),
        'trials' => (int) Db::value("SELECT COUNT(*) FROM sales WHERE outcome = 'trial' AND sale_date BETWEEN ? AND ?", [$mon, $sun]),
        'converted' => (int) Db::value(
            "SELECT COUNT(DISTINCT s.family_id) FROM sales s WHERE s.outcome = 'converted' AND s.sale_date BETWEEN ? AND ?
               AND (s.trial_on IS NOT NULL OR EXISTS (SELECT 1 FROM sales t WHERE t.family_id = s.family_id AND t.outcome = 'trial' AND t.sale_date <= s.sale_date))",
            [$mon, $sun]
        ),
        'lapses' => (int) Db::value('SELECT COUNT(DISTINCT family_id) FROM family_lapses WHERE cancelled_at IS NULL AND DATE(created_at) BETWEEN ? AND ?', [$mon, $sun]),
        'not_renewing' => (int) Db::value('SELECT COUNT(*) FROM enrolments WHERE not_renewing = 1 AND DATE(not_renewing_on) BETWEEN ? AND ?', [$mon, $sun]),
        'cash' => $cash, 'cash_total' => round(array_sum($cash), 2),
    ];
}

/** Unpaid on invoices for classes that have already started (next term's invoices raised early aren't counted). */
function ap_outstanding(): float
{
    return round((float) Db::value(
        "SELECT COALESCE(SUM(i.total - i.paid_amount), 0) FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0.004 AND (p.id IS NULL OR p.starts_on IS NULL OR p.starts_on <= CURDATE())"
    ), 2);
}

/** Money owed and the no-DD figure right now (kept each week so the next email can compare). */
function ap_snap(): array
{
    $owed = ap_outstanding();
    $nodd = function_exists('dd_nodd_summary') ? dd_nodd_summary(true) : ['total' => 0, 'families' => 0];
    return ['at' => ap_now(), 'outstanding' => round($owed, 2), 'nodd' => round((float) $nodd['total'], 2), 'nodd_fams' => (int) $nodd['families'], 'nodd_rule' => 'no-hot-leads'];
}

function ap_vs($now, $before, bool $money = false): string
{
    $f = fn ($v) => $money ? money((float) $v) : (string) (int) $v;
    return $f($now) . ($before === null ? '' : ' (' . $f($before) . ')');
}

/** [subject, text, data] for the week starting $mon. */
function ap_weekly_build(string $mon, ?array $snap = null): array
{
    $w = ap_week_figs($mon);
    $p = ap_week_figs(date('Y-m-d', strtotime($mon . ' -7 days')));
    $snap ??= ap_snap();
    $prevRow = Db::one('SELECT data FROM weekly_snaps WHERE wk < ? AND data IS NOT NULL ORDER BY wk DESC LIMIT 1', [$mon]);
    $prev = $prevRow ? (json_decode((string) $prevRow['data'], true)['snap'] ?? null) : null;
    $rate = fn (array $x) => $x['trials'] ? (int) round(100 * $x['converted'] / max(1, $x['trials'])) . '%' : '-';
    $cashLines = [];
    foreach ($w['cash'] as $m => $t) {
        $cashLines[] = '   ' . (function_exists('method_label') ? method_label($m) : $m) . ': ' . money($t);
    }
    $t = "Hi Ben,\n\nHere are last week's numbers (" . date('D j M', strtotime($w['from'])) . ' to ' . date('D j M', strtotime($w['to'])) . "), with the week before in brackets.\n\n"
        . "NEW MEMBERS\n"
        . '- New members signed up: ' . ap_vs($w['new'], $p['new']) . "\n"
        . '- Value of their class invoices (this term and next): ' . ap_vs($w['new_value'], $p['new_value'], true) . "\n"
        . '- Trials booked: ' . ap_vs($w['trials'], $p['trials']) . "\n"
        . '- Trialists who signed up: ' . ap_vs($w['converted'], $p['converted']) . ' (trial conversion ' . $rate($w) . ' / ' . $rate($p) . ")\n\n"
        . "LOSSES\n"
        . '- Families booked to lapse: ' . ap_vs($w['lapses'], $p['lapses']) . "\n"
        . '- Places marked not renewing: ' . ap_vs($w['not_renewing'], $p['not_renewing']) . "\n\n"
        . "MONEY\n"
        . '- Cash collected: ' . ap_vs($w['cash_total'], $p['cash_total'], true) . "\n"
        . ($cashLines ? implode("\n", $cashLines) . "\n" : '')
        . '- Outstanding (unpaid, classes already started): ' . money($snap['outstanding']) . ($prev ? ' (' . money((float) $prev['outstanding']) . ' a week ago)' : '') . "\n"
        . "- Can't be billed by Direct Debit (no DD reference): " . money($snap['nodd']) . ' across ' . $snap['nodd_fams'] . ' families'
        . ($prev && isset($prev['nodd_rule']) ? ' (' . money((float) $prev['nodd']) . ' a week ago)' : ($prev ? ' (first week leaving out hot leads, who aren\'t signed-up members yet, so no comparison this time)' : '')) . "\n\n"
        . "Full detail is in Ops: https://ops.catalansoccer.com/overview\n\nOps (automatic weekly email)";
    $subject = 'Catalan weekly numbers: week of ' . date('j M', strtotime($w['from']));
    return [$subject, $t, ['week' => $w, 'prev' => $p, 'snap' => $snap]];
}

/** Mondays from 7:30am: send last week's email to Ben once. */
function ap_weekly_maybe(bool $force = false): array
{
    if (!$force && (!ap_on('weekly') || (int) date('N') !== 1 || date('H:i') < '07:30')) {
        return [];
    }
    $wk = date('Y-m-d', strtotime('monday this week -7 days'));
    $row = Db::one('SELECT * FROM weekly_snaps WHERE wk = ?', [$wk]);
    if ($row && ($row['sent_at'] || (int) $row['tries'] >= 3)) {
        return [];
    }
    [$subject, $text, $data] = ap_weekly_build($wk);
    $box = Db::one('SELECT * FROM mail_boxes WHERE id = ?', [AP_WEEKLY_BOX]);
    $ok = false;
    $err = 'No inbox mailbox';
    if ($box) {
        $box['signature'] = '';
        [$ok, $err] = mx_send($box, [[AP_WEEKLY_TO, 'Ben']], [], [], $subject, $text);
    }
    Db::run(
        'INSERT INTO weekly_snaps (wk, data, sent_at, sent_to, tries) VALUES (?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE data = VALUES(data), sent_at = VALUES(sent_at), sent_to = VALUES(sent_to), tries = tries + 1',
        [$wk, json_encode($data), $ok ? ap_now() : null, AP_WEEKLY_TO]
    );
    if (!$ok) {
        bk_set('ap_last_error', date('Y-m-d H:i') . ' weekly email: ' . (string) $err);
    }
    return ['sent' => $ok, 'week' => $wk];
}

/* ---------- Families at risk ---------- */

function ap_at_risk(): array
{
    $members = Db::all(
        "SELECT DISTINCT f.id, f.name, f.phone, f.legacy_id, f.membership_status, f.dd_status, f.pays_card
         FROM families f JOIN children c ON c.family_id = f.id
         JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
         JOIN programmes p ON p.id = e.programme_id AND p.archived = 0 AND p.type = 'class' AND p.status = 'live'
              AND p.starts_on <= CURDATE() AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() - INTERVAL 21 DAY) AND p.name REGEXP ?",
        [AP_REAL_CLASS]
    );
    if (!$members) {
        return ['rows' => [], 'total' => 0, 'high' => 0, 'members' => 0];
    }
    $fids = array_map('intval', array_column($members, 'id'));
    $in = implode(',', $fids);
    // The last 4 registers each child has had in the classes they're in
    $kids = [];
    foreach (Db::all(
        "SELECT c.family_id, a.child_id, c.first_name, a.attended FROM attendance a JOIN sessions s ON s.id = a.session_id
         JOIN children c ON c.id = a.child_id
         JOIN enrolments e ON e.child_id = a.child_id AND e.programme_id = s.programme_id AND e.status = 'active' AND e.trial = 0
         WHERE c.family_id IN ($in) AND s.session_date BETWEEN CURDATE() - INTERVAL 42 DAY AND CURDATE() AND a.attended IS NOT NULL
         ORDER BY s.session_date DESC, s.id DESC"
    ) as $a) {
        $k = (int) $a['child_id'];
        $kids[$k] ??= ['fid' => (int) $a['family_id'], 'name' => ap_first($a['first_name'], 'Child'), 'list' => []];
        if (count($kids[$k]['list']) < 4) {
            $kids[$k]['list'][] = (int) $a['attended'];
        }
    }
    $missed = [];
    foreach ($kids as $k) {
        $m = count(array_filter($k['list'], fn ($x) => $x === 0));
        if (!$m) {
            continue;
        }
        $streak = 0;
        foreach ($k['list'] as $x) {
            if ($x !== 0) {
                break;
            }
            $streak++;
        }
        $pts = min(32, $m * 8) + ($streak >= 2 ? 12 : 0);
        if ($pts > ($missed[$k['fid']][0] ?? 0)) {
            $missed[$k['fid']] = [$pts, $k['name'] . ' missed ' . $m . ' of the last ' . count($k['list']) . ($streak >= 2 ? ' (last ' . $streak . ' in a row)' : '')];
        }
    }
    $failed = [];
    foreach (Db::all("SELECT family_id, SUM(owed) AS owed FROM dd_failures WHERE resolved_at IS NULL AND family_id IN ($in) GROUP BY family_id") as $r) {
        $failed[(int) $r['family_id']] = (float) $r['owed'];
    }
    $nr = array_flip(array_map('intval', array_column(Db::all(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id WHERE e.status = 'active' AND e.not_renewing = 1 AND c.family_id IN ($in)"
    ), 'family_id')));
    $overdue = [];
    foreach (Db::all(
        "SELECT family_id, SUM(total - paid_amount) AS owed FROM invoices WHERE family_id IN ($in) AND status IN ('not_paid','part_paid')
           AND total - paid_amount > 0.004 AND issued_on < CURDATE() - INTERVAL 21 DAY GROUP BY family_id"
    ) as $r) {
        $overdue[(int) $r['family_id']] = (float) $r['owed'];
    }
    $pay = ap_payinfo($fids);
    $owed = ap_owed($fids);
    $rows = [];
    foreach ($members as $f) {
        $fid = (int) $f['id'];
        $score = 0;
        $why = [];
        if (isset($nr[$fid])) {
            $score += 40;
            $why[] = 'Marked not renewing';
        }
        if (isset($missed[$fid])) {
            $score += $missed[$fid][0];
            $why[] = $missed[$fid][1];
        }
        if (isset($failed[$fid])) {
            $score += 30;
            $why[] = 'Failed Direct Debit (' . money($failed[$fid]) . ')';
        }
        if (!empty($pay[$fid]['declined'])) {
            $score += 20;
            $why[] = 'Card payment declined';
        }
        if (!ap_not_dd($f, $pay[$fid] ?? []) && ($owed[$fid] ?? 0) > 0) {
            $score += 15;
            $why[] = 'No Direct Debit set up (' . money($owed[$fid]) . ' to bill)';
        }
        if (($overdue[$fid] ?? 0) > 0) {
            $score += 10;
            $why[] = money($overdue[$fid]) . ' unpaid for over 3 weeks';
        }
        if ($score >= 20) {
            $rows[] = $f + ['score' => $score, 'why' => $why, 'level' => $score >= 50 ? 'High' : ($score >= 30 ? 'Medium' : 'Low')];
        }
    }
    usort($rows, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp((string) $a['name'], (string) $b['name']));
    return ['rows' => $rows, 'total' => count($rows), 'high' => count(array_filter($rows, fn ($r) => $r['level'] === 'High')), 'members' => count($members)];
}

/* ---------- Monthly money reconciliation ---------- */

function ap_sd_run_log(?int $batchId, array $rows, string $due): void
{
    ap_tables();
    $paid = array_filter($rows, fn ($r) => !empty($r['paid']));
    $unpaid = array_filter($rows, fn ($r) => empty($r['paid']));
    Db::insert('sd_runs', ['batch_id' => $batchId, 'due' => $due !== '' ? $due : null, 'rows_n' => count($rows),
        'paid_n' => count($paid), 'paid_total' => round(array_sum(array_column($paid, 'amount')), 2),
        'unpaid_n' => count($unpaid), 'unpaid_total' => round(array_sum(array_column($unpaid, 'amount')), 2), 'user_id' => Auth::id()]);
}

function ap_recon(string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $ops = Db::all(
        "SELECT method, COALESCE(source, '') AS source, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS t FROM invoice_payments
         WHERE paid_on BETWEEN ? AND ? GROUP BY method, source ORDER BY t DESC",
        [$from, $to]
    );
    $sum = fn (callable $keep) => round(array_sum(array_map(fn ($r) => $keep($r) ? (float) $r['t'] : 0, $ops)), 2);
    $breathe = Db::all(
        "SELECT action, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS t FROM card_emails WHERE success = 1 AND paid_at BETWEEN ? AND ? GROUP BY action ORDER BY t DESC",
        [$from, $to . ' 23:59:59']
    );
    $open = [];
    foreach (Db::all(
        "SELECT ce.*, f.name AS family FROM card_emails ce LEFT JOIN families f ON f.id = ce.family_id
         WHERE ce.success = 1 AND ce.paid_at BETWEEN ? AND ? AND ce.action NOT IN ('recorded','already','tiny') ORDER BY ce.paid_at",
        [$from, $to . ' 23:59:59']
    ) as $c) {
        $c['now_in_ops'] = $c['family_id'] ? (float) Db::value(
            'SELECT COALESCE(SUM(ip.amount), 0) FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
             WHERE i.family_id = ? AND ip.paid_on BETWEEN ? - INTERVAL 3 DAY AND ? + INTERVAL 7 DAY',
            [$c['family_id'], substr((string) $c['paid_at'], 0, 10), substr((string) $c['paid_at'], 0, 10)]
        ) >= (float) $c['amount'] - 0.004 : false;
        $open[] = $c;
    }
    $sd = Db::all(
        "SELECT b.id, b.paid_on, b.total, b.invoice_count, b.note, b.undone_at, r.rows_n, r.paid_n, r.paid_total, r.unpaid_n, r.unpaid_total
         FROM payment_batches b LEFT JOIN sd_runs r ON r.batch_id = b.id
         WHERE b.rule = 'Smart Debit import' AND b.paid_on BETWEEN ? AND ? ORDER BY b.paid_on",
        [$from, $to]
    );
    $fails = Db::one('SELECT COUNT(*) AS n, COALESCE(SUM(owed), 0) AS t FROM dd_failures WHERE failed_on BETWEEN ? AND ?', [$from, $to]) ?? ['n' => 0, 't' => 0];
    $stmt = json_decode(bk_get('recon_' . $month, '{}'), true) ?: [];
    return [
        'month' => $month, 'from' => $from, 'to' => $to, 'ops' => $ops,
        'ops_total' => $sum(fn ($r) => $r['method'] !== 'CREDIT'),
        'ops_card' => $sum(fn ($r) => $r['method'] === 'CARD' && $r['source'] !== 'stripe'),
        'ops_stripe' => $sum(fn ($r) => $r['source'] === 'stripe'),
        'ops_dd' => $sum(fn ($r) => $r['method'] === 'DIRECT_DEBIT'),
        'breathe' => $breathe, 'breathe_total' => round(array_sum(array_column($breathe, 't')), 2), 'breathe_open' => $open,
        'sd' => $sd, 'sd_file_paid' => round(array_sum(array_map(fn ($r) => (float) ($r['paid_total'] ?? 0), $sd)), 2),
        'sd_recorded' => round(array_sum(array_map(fn ($r) => $r['undone_at'] ? 0 : (float) $r['total'], $sd)), 2),
        'fails' => $fails, 'stmt' => $stmt,
    ];
}

/* ---------- Next-term forecast ---------- */

function ap_forecast(): array
{
    $cur = class_term_range(date('Y-m-d'))[0];
    $pend = Db::all(
        "SELECT id, name, starts_on, price FROM programmes WHERE status = 'pending' AND archived = 0 AND type = 'class' AND name REGEXP ? ORDER BY starts_on",
        [AP_REAL_CLASS]
    );
    $byTerm = [];
    foreach ($pend as $p) {
        $k = class_term_range((string) $p['starts_on'], (string) $p['name'])[0];
        if ($k > $cur) {
            $byTerm[$k][] = $p;
        }
    }
    ksort($byTerm);
    if (!$byTerm) {
        return ['key' => null];
    }
    $key = (string) array_key_first($byTerm);
    $progs = $byTerm[$key];
    $label = term_range($key)[2] ?? $key;
    $price = array_column($progs, 'price', 'id');
    $in = implode(',', array_map('intval', array_column($progs, 'id')));
    $places = Db::all(
        "SELECT e.id, e.child_id, e.programme_id, e.not_renewing, c.family_id,
            (SELECT COALESCE(SUM(i.total), 0) FROM invoices i WHERE i.enrolment_id = e.id AND i.status <> 'void') AS inv_total,
            (SELECT COALESCE(SUM(i.paid_amount), 0) FROM invoices i WHERE i.enrolment_id = e.id AND i.status <> 'void') AS inv_paid,
            (SELECT COUNT(*) FROM invoices i WHERE i.enrolment_id = e.id AND i.status <> 'void') AS inv_n
         FROM enrolments e JOIN children c ON c.id = e.child_id
         WHERE e.programme_id IN ($in) AND e.status = 'active' AND e.trial = 0"
    );
    // Children leaving: every place they have this term is marked not renewing
    $nrKids = [];
    foreach (Db::all(
        "SELECT e.child_id, COUNT(*) AS n, SUM(e.not_renewing = 1) AS nr FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND e.trial = 0 AND p.status = 'live' AND p.archived = 0 AND p.type = 'class' AND p.name REGEXP ?
           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() - INTERVAL 21 DAY) GROUP BY e.child_id",
        [AP_REAL_CLASS]
    ) as $r) {
        if ((int) $r['nr'] > 0 && (int) $r['nr'] === (int) $r['n']) {
            $nrKids[(int) $r['child_id']] = true;
        }
    }
    $g = ['places' => 0, 'kids' => [], 'fams' => [], 'gross' => 0.0, 'paid' => 0.0, 'estimated' => 0.0, 'nr' => 0.0, 'nr_places' => 0];
    foreach ($places as $pl) {
        $value = (int) $pl['inv_n'] > 0 ? (float) $pl['inv_total'] : (float) ($price[$pl['programme_id']] ?? 0);
        if ((int) $pl['inv_n'] === 0) {
            $g['estimated'] += $value;
        }
        $g['places']++;
        $g['kids'][(int) $pl['child_id']] = true;
        $g['fams'][(int) $pl['family_id']] = true;
        $g['gross'] += $value;
        $g['paid'] += (float) $pl['inv_paid'];
        if ((int) $pl['not_renewing'] === 1 || isset($nrKids[(int) $pl['child_id']])) {
            $g['nr'] += $value;
            $g['nr_places']++;
        }
    }
    // This term's members with no place next term yet
    $next = array_flip(array_map('intval', array_column($places, 'child_id')));
    $unplaced = ['kids' => 0, 'value' => 0.0];
    $seen = [];
    foreach (Db::all(
        "SELECT e.child_id, p.price FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND e.trial = 0 AND e.not_renewing = 0 AND p.status = 'live' AND p.archived = 0 AND p.type = 'class'
           AND p.name REGEXP ? AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() - INTERVAL 21 DAY)",
        [AP_REAL_CLASS]
    ) as $r) {
        $cid = (int) $r['child_id'];
        if (isset($next[$cid]) || isset($seen[$cid])) {
            continue;
        }
        $seen[$cid] = true;
        $unplaced['kids']++;
        $unplaced['value'] += (float) ($r['price'] ?? 0);
    }
    // Not renewing: places marked not renewing this term. They're already taken out of next term's classes,
    // so they're added back to show what renewals would be if everyone stayed, then taken off again.
    foreach (Db::all(
        "SELECT e.child_id, p.price FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND e.trial = 0 AND e.not_renewing = 1 AND p.status = 'live' AND p.archived = 0 AND p.type = 'class' AND p.name REGEXP ?
           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() - INTERVAL 21 DAY)",
        [AP_REAL_CLASS]
    ) as $r) {
        if (isset($next[(int) $r['child_id']])) {
            continue;
        }
        $g['gross'] += (float) ($r['price'] ?? 0);
        $g['nr'] += (float) ($r['price'] ?? 0);
        $g['nr_places']++;
        $g['places']++;
    }
    $target = (float) bk_get('forecast_target_' . $key, '0');
    $net = $g['gross'] - $g['nr'];
    return [
        'key' => $key, 'label' => $label, 'classes' => count($progs), 'places' => $g['places'], 'kids' => count($g['kids']), 'fams' => count($g['fams']),
        'gross' => round($g['gross'], 2), 'estimated' => round($g['estimated'], 2), 'paid' => round($g['paid'], 2),
        'nr' => round($g['nr'], 2), 'nr_places' => $g['nr_places'], 'net' => round($net, 2),
        'unplaced' => $unplaced, 'target' => $target, 'gap' => $target > 0 ? round($target - $net, 2) : null,
    ];
}

/* ---------- Pages ---------- */

function report_autopilot(): void
{
    Auth::require();
    ap_tables();
    $on = [];
    foreach (AP_SWITCHES as $k => $s) {
        $on[$k] = ap_on($k);
    }
    $speed = ap_lead_speed(30);
    $leads = Db::all(
        "SELECT l.*, f.name AS family, w.received_at FROM lead_sms l LEFT JOIN families f ON f.id = l.family_id LEFT JOIN web_enquiries w ON w.id = l.enquiry_id
         ORDER BY l.id DESC LIMIT 15"
    );
    $cands = ap_dd_candidates();
    $chase = [];
    foreach (Db::all('SELECT * FROM dd_chase') as $r) {
        $chase[(int) $r['family_id']] = $r;
    }
    $ddTasks = Db::all(
        "SELECT d.*, f.name AS family, f.legacy_id FROM dd_chase d JOIN families f ON f.id = d.family_id WHERE d.status IN ('task','no_mobile') ORDER BY d.updated_at DESC LIMIT 30"
    );
    $statusPreview = ap_status_changes();
    $statusLog = Db::all(
        'SELECT s.*, f.name AS family FROM status_auto_log s LEFT JOIN families f ON f.id = s.family_id ORDER BY s.id DESC LIMIT 40'
    );
    $weekly = null;
    if (Auth::canSeeFinance()) {
        $nd = dd_nodd_summary();
        $weekly = ap_weekly_build(date('Y-m-d', strtotime('monday this week -7 days')), ['at' => ap_now(),
            'outstanding' => ap_outstanding(),
            'nodd' => (float) ($nd['total'] ?? 0), 'nodd_fams' => (int) ($nd['families'] ?? 0)]);
    }
    $sent = Db::all('SELECT wk, sent_at, sent_to, tries FROM weekly_snaps ORDER BY wk DESC LIMIT 6');
    render('reports/autopilot', [
        'title' => 'Autopilot', 'on' => $on, 'isAdmin' => Auth::isAdmin(), 'speed' => $speed, 'leads' => $leads,
        'leadTpl' => ap_tpl(AP_LEAD_TPL, AP_LEAD_DEFAULT), 'ddTpl' => ap_tpl(AP_DD_TPL, AP_DD_DEFAULT),
        'cands' => $cands, 'chase' => $chase, 'ddTasks' => $ddTasks, 'statusPreview' => $statusPreview, 'statusLog' => $statusLog,
        'weekly' => $weekly, 'sent' => $sent, 'lastRun' => bk_get('ap_last_run'), 'lastErr' => bk_get('ap_last_error'),
    ]);
}

function report_autopilot_post(): void
{
    Auth::requireAdmin();
    ap_tables();
    $action = (string) input('action', '');
    $key = (string) input('key', '');
    if (($action === 'on' || $action === 'off') && isset(AP_SWITCHES[$key])) {
        bk_set(AP_SWITCHES[$key][0], $action === 'on' ? '1' : '0');
        if ($key === 'lead' && $action === 'on') {
            bk_set('ap_lead_from', ap_now());
        }
        audit('autopilot_' . $key . '_' . $action, null, null, []);
        flash(AP_SWITCHES[$key][2] . ($action === 'on' ? ' switched on.' : ' switched off.'));
    } elseif ($action === 'status_run') {
        $n = ap_status_apply(ap_status_changes());
        bk_set('ap_status_day', date('Y-m-d'));
        audit('autopilot_status_run', null, null, ['changed' => $n]);
        flash($n . ' statuses updated.');
    } elseif ($action === 'status_undo') {
        $l = Db::one('SELECT * FROM status_auto_log WHERE id = ? AND undone_at IS NULL', [(int) input('id', 0)]);
        if ($l && (string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$l['family_id']]) === $l['to_status']) {
            membership_set((int) $l['family_id'], (string) $l['to_status'], (string) $l['from_status'], 'automatic change undone');
            Db::run('UPDATE status_auto_log SET undone_at = ? WHERE id = ?', [ap_now(), $l['id']]);
            flash('Status put back to ' . $l['from_status'] . '.');
        } else {
            flash('That change can\'t be undone (the status has changed since).', 'bad');
        }
    } elseif ($action === 'clear_error') {
        bk_set('ap_last_error', '');
    }
    redirect('/reports/autopilot');
}

function report_at_risk(): void
{
    Auth::require();
    render('reports/at_risk', ['title' => 'Families at risk', 'risk' => ap_at_risk()]);
}

function report_reconcile(): void
{
    require_finance();
    ap_tables();
    $month = (string) input('month', '');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    render('reports/reconcile', ['title' => 'Money reconciliation', 'r' => ap_recon($month)]);
}

function report_reconcile_save(): void
{
    require_finance();
    $month = (string) input('month', '');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        redirect('/reports/reconcile');
    }
    $v = [];
    foreach (['breathe', 'smartdebit', 'stripe'] as $k) {
        $m = parse_money((string) input($k, ''));
        if ($m !== null) {
            $v[$k] = $m;
        }
    }
    $v['note'] = mb_substr(trim((string) input('note', '')), 0, 500);
    $v['by'] = (string) (Auth::user()['name'] ?? '');
    $v['at'] = ap_now();
    bk_set('recon_' . $month, json_encode($v));
    flash('Statement totals saved for ' . date('F Y', strtotime($month . '-01')) . '.');
    redirect('/reports/reconcile?month=' . $month);
}

function report_forecast(): void
{
    require_finance();
    render('reports/forecast', ['title' => 'Next term forecast', 'f' => ap_forecast()]);
}

function report_forecast_save(): void
{
    require_finance();
    $key = (string) input('key', '');
    $m = parse_money((string) input('target', ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $key) && $m !== null) {
        bk_set('forecast_target_' . $key, (string) $m);
        flash('Target saved.');
    }
    redirect('/reports/forecast');
}

/* ---------- Dashboard panels ---------- */

function dash_panel_at_risk(): array
{
    $r = ap_at_risk();
    return ['rows' => array_slice($r['rows'], 0, 12), 'total' => $r['total'], 'high' => $r['high'], 'members' => $r['members']];
}

function dash_panel_lead_speed(): array
{
    $s = ap_lead_speed(30);
    return ['stats' => $s['stats'], 'waiting' => array_slice($s['waiting'], 0, 10), 'total' => $s['total']];
}

function dash_panel_forecast(): array
{
    return ['f' => ap_forecast()];
}
