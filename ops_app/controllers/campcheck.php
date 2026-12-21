<?php
declare(strict_types=1);

/*
 * Camp cross-check (22 Oct 2026): compare camp day bookings in the old Camp CRM (_team) with Ops for a date range,
 * while both systems run side by side. Read-only.
 * GET /admin/camp-check?from=YYYY-MM-DD&to=YYYY-MM-DD (admin). Add &format=json for the raw data.
 */

/** Work out the differences. Returns per-day counts and the problem lists. */
function camp_check_data(string $from, string $to): array
{
    $db = camp_db();
    $tsFrom = strtotime($from . ' 00:00:00');
    $tsTo = strtotime($to . ' 23:59:59');
    $crm = $db->query(
        "SELECT b.idx, b.bdate, b.player, b.flag, b.paid, b.paymethod, b.addon_am, b.addon_pm,
                p.firstname, p.lastname, p.guardian, c.name AS parent
         FROM camps_bookings b LEFT JOIN players p ON p.idx = b.player LEFT JOIN customers c ON c.idx = p.guardian
         WHERE b.bdate BETWEEN $tsFrom AND $tsTo ORDER BY b.bdate, p.firstname"
    )->fetchAll();

    $pmap = array_column(Db::all('SELECT legacy_id, child_id FROM camp_player_map'), 'child_id', 'legacy_id');
    $ops = Db::all(
        "SELECT b.*, ch.first_name, ch.last_name, f.name AS parent
         FROM camp_bookings b LEFT JOIN children ch ON ch.id = b.child_id LEFT JOIN families f ON f.id = b.family_id
         WHERE b.day BETWEEN ? AND ? ORDER BY b.day, ch.first_name",
        [$from, $to]
    );
    $opsByLegacy = [];
    $opsByChildDay = [];
    foreach ($ops as $o) {
        if ($o['legacy_id']) {
            $opsByLegacy[(int) $o['legacy_id']] = $o;
        }
        if ($o['child_id']) {
            $opsByChildDay[(int) $o['child_id'] . '|' . $o['day']][] = $o;
        }
    }
    // Family of each mapped child, for links
    $cids = array_values(array_unique(array_filter(array_map(fn($b) => (int) ($pmap[(int) $b['player']] ?? 0), $crm))));
    $childFam = $cids ? array_column(Db::all('SELECT id, family_id FROM children WHERE id IN (' . implode(',', $cids) . ')'), 'family_id', 'id') : [];

    $nm = fn($a, $b) => trim(preg_replace('/\s+/', ' ', trim((string) $a) . ' ' . trim((string) $b)));
    $out = ['per_day' => [], 'matched' => 0, 'missing_in_ops' => [], 'new_children' => [], 'gone_from_crm' => [], 'only_in_ops' => [], 'diffs' => []];
    $day = function (string $d) use (&$out) {
        $out['per_day'][$d] ??= ['crm' => 0, 'ops' => 0];
    };
    $seenOps = [];
    $crmNames = [];
    foreach ($crm as $b) {
        $d = (string) camp_ts_date($b['bdate']);
        $cancel = (int) $b['flag'] === 1;
        $day($d);
        if (!$cancel) {
            $out['per_day'][$d]['crm']++;
        }
        $cid = isset($pmap[(int) $b['player']]) ? (int) $pmap[(int) $b['player']] : null;
        $row = ['day' => $d, 'child' => $nm($b['firstname'], $b['lastname']), 'parent' => trim((string) $b['parent']), 'crm' => (int) $b['idx'],
            'ops' => null, 'family_id' => $cid ? (int) ($childFam[$cid] ?? 0) : 0, 'paid' => (float) $b['paid'], 'method' => (string) $b['paymethod'],
            'addons' => ((int) $b['addon_am'] ? 'Early KO ' : '') . ((int) $b['addon_pm'] ? 'Extra time' : ''), 'note' => ''];
        if (!$cancel) {
            $crmNames[mb_strtolower($row['child']) . '|' . $d] = $row;
        }
        $o = $opsByLegacy[(int) $b['idx']] ?? null;
        if (!$o && $cid && isset($opsByChildDay[$cid . '|' . $d])) {
            $o = $opsByChildDay[$cid . '|' . $d][0];
        }
        if (!$o) {
            if (!$cancel) {
                $out[$cid ? 'missing_in_ops' : 'new_children'][] = $row;
            }
            continue;
        }
        $seenOps[(int) $o['id']] = true;
        $row['ops'] = (int) $o['id'];
        $row['family_id'] = (int) ($o['family_id'] ?: $row['family_id']);
        $diff = [];
        if ($o['day'] !== $d) {
            $diff[] = 'Day: CRM ' . fdate($d) . ', Ops ' . fdate($o['day']);
        }
        if ((int) $o['cancelled'] !== ($cancel ? 1 : 0)) {
            $diff[] = $cancel ? 'Cancelled in the CRM, still booked in Ops' : 'Booked in the CRM, cancelled in Ops';
        }
        if (abs((float) $o['paid'] - (float) $b['paid']) > 0.004) {
            $diff[] = 'Paid: CRM ' . money((float) $b['paid']) . ', Ops ' . money((float) $o['paid']);
        }
        $ca = ((int) $b['addon_am'] ? 1 : 0) . ((int) $b['addon_pm'] ? 1 : 0);
        $oa = ((int) $o['addon_am'] ? 1 : 0) . ((int) $o['addon_pm'] ? 1 : 0);
        if ($ca !== $oa) {
            $lbl = fn($s) => trim(($s[0] === '1' ? 'Early KO ' : '') . ($s[1] === '1' ? 'Extra time' : '')) ?: 'none';
            $diff[] = 'Add-ons: CRM ' . $lbl($ca) . ', Ops ' . $lbl($oa);
        }
        if ($diff) {
            $row['note'] = implode('; ', $diff);
            $out['diffs'][] = $row;
        } elseif (!$cancel) {
            $out['matched']++;
        }
    }
    foreach ($ops as $o) {
        $day($o['day']);
        if ((int) $o['cancelled']) {
            continue;
        }
        $out['per_day'][$o['day']]['ops']++;
        if (isset($seenOps[(int) $o['id']])) {
            continue;
        }
        $row = ['day' => $o['day'], 'child' => $nm($o['first_name'], $o['last_name']), 'parent' => trim((string) $o['parent']), 'crm' => $o['legacy_id'] ? (int) $o['legacy_id'] : null,
            'ops' => (int) $o['id'], 'family_id' => (int) $o['family_id'], 'paid' => (float) $o['paid'], 'method' => (string) $o['pay_method'],
            'addons' => ((int) $o['addon_am'] ? 'Early KO ' : '') . ((int) $o['addon_pm'] ? 'Extra time' : ''), 'note' => ''];
        if ($o['legacy_id']) {
            $out['gone_from_crm'][] = $row;
        } else {
            $same = $crmNames[mb_strtolower($row['child']) . '|' . $o['day']] ?? null;
            if ($same) {
                $row['note'] = 'Same name is booked in the CRM this day (CRM #' . $same['crm'] . '): probably a duplicate child record, not a missing booking.';
            }
            $out['only_in_ops'][] = $row;
        }
    }
    ksort($out['per_day']);
    return $out;
}

/** GET /admin/camp-check */
function admin_camp_check(): void
{
    Auth::requireAdmin();
    @set_time_limit(120);
    $from = (string) input('from', date('Y-m-d', strtotime('-7 days')));
    $to = (string) input('to', date('Y-m-d', strtotime('+60 days')));
    if (!valid_date($from) || !valid_date($to) || $to < $from) {
        flash('Pick a valid date range.', 'bad');
        $from = date('Y-m-d', strtotime('-7 days'));
        $to = date('Y-m-d', strtotime('+60 days'));
    }
    $error = null;
    $data = null;
    try {
        $data = camp_check_data($from, $to);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
    if (input('format') === 'json') {
        api_json(['from' => $from, 'to' => $to, 'error' => $error] + ($data ?? []));
    }
    render('admin/camp_check', compact('from', 'to', 'error') + ['check' => $data, 'title' => 'Camp cross-check']);
}
