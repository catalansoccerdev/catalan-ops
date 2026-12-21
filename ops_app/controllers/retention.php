<?php
declare(strict_types=1);

/*
 * Retention tasks at a glance (23 Nov 2026, Matt). The "Missed sessions: X has missed N in a row at CLASS" tasks on the
 * Retention board now show live facts as chips: missed in a row, attendance this term, not renewing, Direct Debit, phone,
 * and a priority (High / Medium / Low) so it's clear who to call first. The Retention list is sorted by priority.
 */

/** Live facts for a "Missed sessions" task, or null for any other task. */
function ret_info(array $t): ?array
{
    static $cache = [];
    $title = (string) ($t['title'] ?? '');
    if (stripos($title, 'Missed sessions:') !== 0 || ($t['related_type'] ?? '') !== 'family' || empty($t['related_id'])) {
        return null;
    }
    $key = (int) $t['id'];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    if (!preg_match('/^Missed sessions:\s*(.+?) has missed (\d+) in a row at (.+?) \(latest/i', $title, $m)) {
        return $cache[$key] = null;
    }
    $fid = (int) $t['related_id'];
    [$childName, $class] = [trim($m[1]), trim($m[3])];
    $child = Db::one(
        "SELECT id, first_name, last_name FROM children WHERE family_id = ? AND LOWER(TRIM(CONCAT(first_name, ' ', COALESCE(last_name, '')))) = LOWER(?) LIMIT 1",
        [$fid, $childName]
    ) ?? Db::one('SELECT id, first_name, last_name FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) LIMIT 1', [$fid, (string) strtok($childName, ' ')]);
    $prog = Db::one('SELECT id, name, starts_on, ends_on FROM programmes WHERE name = ? ORDER BY id DESC LIMIT 1', [$class]);
    $f = Db::one('SELECT id, name, phone, dd_status, pays_card, membership_status FROM families WHERE id = ?', [$fid]);
    $i = ['child' => $child ? trim($child['first_name'] . ' ' . (string) $child['last_name']) : $childName, 'class' => $class,
        'class_id' => $prog['id'] ?? null, 'phone' => $f['phone'] ?? '', 'streak' => (int) $m[2], 'att' => null, 'regs' => 0, 'missed' => 0,
        'nr' => false, 'in_class' => null, 'dd' => 'No DD', 'dd_ok' => false];
    if ($child && $prog) {
        $e = Db::one('SELECT status, not_renewing, trial FROM enrolments WHERE child_id = ? AND programme_id = ? ORDER BY id DESC LIMIT 1', [$child['id'], $prog['id']]);
        $i['in_class'] = $e ? $e['status'] === 'active' : false;
        $i['nr'] = $e && (int) $e['not_renewing'] === 1;
        $rows = Db::all(
            'SELECT a.attended FROM attendance a JOIN sessions s ON s.id = a.session_id
             WHERE a.child_id = ? AND s.programme_id = ? AND s.session_date <= CURDATE() AND a.attended IS NOT NULL ORDER BY s.session_date DESC, s.id DESC',
            [$child['id'], $prog['id']]
        );
        $att = array_map(fn ($r) => (int) $r['attended'], $rows);
        $i['regs'] = count($att);
        $i['missed'] = count(array_filter($att, fn ($a) => $a === 0));
        $i['att'] = $att ? (int) round(100 * ($i['regs'] - $i['missed']) / $i['regs']) : null;
        $streak = 0;
        foreach ($att as $a) {
            if ($a !== 0) {
                break;
            }
            $streak++;
        }
        $i['streak'] = $streak;
    }
    // Direct Debit
    $pay = function_exists('ap_payinfo') ? (ap_payinfo([$fid])[$fid] ?? []) : [];
    $dd = strtoupper((string) ($f['dd_status'] ?? ''));
    if (!empty($f['pays_card']) || !empty($pay['rc']) || stripos((string) ($f['membership_status'] ?? ''), 'recurring card') !== false) {
        [$i['dd'], $i['dd_ok']] = ['Recurring card', true];
    } elseif ($dd === 'DD') {
        [$i['dd'], $i['dd_ok']] = ['Live DD', true];
    } elseif (in_array($dd, ['CXL', 'CX'], true)) {
        $i['dd'] = 'DD cancelled';
    } elseif (!empty($pay['cash'])) {
        [$i['dd'], $i['dd_ok']] = ['Cash payer', true];
    } elseif (!empty($pay['ccv'])) {
        [$i['dd'], $i['dd_ok']] = ['Childcare vouchers', true];
    } elseif (!empty($pay['ref'])) {
        $i['dd'] = 'DD ref saved, not live';
    }
    // Priority (23 Nov 2026, Matt: call the families we can still keep first)
    //  High   = still renewing, paying properly (live DD / card / cash / vouchers) and has started missing (2+ in a row or under 75%)
    //  Medium = still renewing and missing, but no working payment method (no DD / DD cancelled)
    //  Low    = already marked not renewing, no longer in the class, or not really missing any more
    $missing = $i['streak'] >= 2 || ($i['att'] !== null && $i['att'] < 75);
    if ($i['in_class'] === false || $i['nr'] || !$missing) {
        $band = 0;
        $i['priority'] = 'Low';
    } elseif ($i['dd_ok']) {
        $band = 2;
        $i['priority'] = 'High';
    } else {
        $band = 1;
        $i['priority'] = 'Medium';
    }
    // within a band: more missed in a row, then lower attendance, first
    $i['score'] = $band * 1000 + min(9, $i['streak']) * 100 + (100 - (int) ($i['att'] ?? 100));
    if ($i['in_class'] === false) {
        $i['score'] = -1;
    }
    return $cache[$key] = $i;
}

/** Retention list: highest priority first (other tasks keep their order, after). */
function ret_sort(array $rows): array
{
    $idx = 0;
    $keyed = array_map(function ($t) use (&$idx) {
        $i = ret_info($t);
        return [$t, $i ? (int) $i['score'] : -2, $idx++];
    }, $rows);
    usort($keyed, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
    return array_column($keyed, 0);
}
