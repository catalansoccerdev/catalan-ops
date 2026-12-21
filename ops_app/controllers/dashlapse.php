<?php
declare(strict_types=1);

/**
 * Lapses for next term (17 Dec 2026, Matt): every customer who had a paid place in a real class this term and has no
 * place in any of next term's classes, whatever their status says now (Not Renewing, Lapsed, Cold Enquiry…).
 * Failed trials and "joined by mistake" don't count. Needs next term's classes to exist; returns null otherwise.
 */
function dash_term_lapses(): ?array
{
    static $memo = false;
    if ($memo !== false) {
        return $memo;
    }
    $memo = dash_term_lapses_calc();
    return $memo;
}

function dash_term_lapses_calc(): ?array
{
    if (!function_exists('retg_term_classes')) {
        return null;
    }
    [$from, $to, $label] = term_range(date('Y-m-d'));
    [$nFrom, $nTo, $nLabel] = term_range(date('Y-m-d', strtotime($to . ' +1 day')));
    $ids = array_map(fn ($c) => (int) $c['id'], retg_term_classes($from, $to));
    $nids = array_map(fn ($c) => (int) $c['id'], retg_term_classes($nFrom, $nTo));
    if (!$ids || !$nids) {
        return null;
    }
    $in = implode(',', $ids);
    $nin = implode(',', $nids);
    $back = [];
    foreach (Db::all("SELECT DISTINCT child_id FROM enrolments WHERE status = 'active' AND trial = 0 AND programme_id IN ($nin)") as $r) {
        $back[(int) $r['child_id']] = true;
    }
    $kids = [];
    foreach (Db::all(
        "SELECT e.child_id, e.status, e.not_renewing, e.not_renewing_reason, e.left_on, e.left_reason, p.ends_on, p.name AS programme,
            c.first_name, c.last_name, f.id AS family_id, f.name AS family, f.phone, f.membership_status
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         LEFT JOIN families f ON f.id = c.family_id
         WHERE e.programme_id IN ($in) AND e.trial = 0 AND e.status IN ('active','left')"
    ) as $r) {
        $cid = (int) $r['child_id'];
        if (isset($back[$cid])) {
            continue;
        }
        $kids[$cid][] = $r;
    }
    $fams = [];
    foreach ($kids as $cid => $rows) {
        // Failed trials / joined by mistake aren't lapses
        $real = array_filter($rows, fn ($r) => !preg_match('/failed\s*trial|by mistake/i', (string) $r['left_reason']));
        if (!$real) {
            continue;
        }
        $active = array_filter($real, fn ($r) => $r['status'] === 'active');
        $r = $active ? reset($active) : reset($real);
        foreach ($real as $x) {
            if ($x['status'] !== 'active' && (string) $x['left_on'] > (string) ($r['left_on'] ?? '')) {
                $r = $active ? $r : $x;
            }
        }
        $fid = (int) ($r['family_id'] ?: -$cid);
        $when = $active ? (string) $r['ends_on'] : (string) $r['left_on'];
        $why = trim((string) ($active ? $r['not_renewing_reason'] : preg_replace('/^(Lapsed|Not renewing)\s*—\s*/u', '', (string) $r['left_reason'])));
        $fams[$fid] ??= ['family_id' => $r['family_id'], 'family' => $r['family'] ?: trim($r['first_name'] . ' ' . $r['last_name']), 'phone' => $r['phone'],
            'membership_status' => (string) $r['membership_status'], 'children' => [], 'when' => '', 'why' => '', 'still_in' => false];
        $fams[$fid]['children'][] = ['id' => $cid, 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'programme' => $r['programme']];
        if ($when > $fams[$fid]['when']) {
            $fams[$fid]['when'] = $when;
        }
        if ($why !== '' && $fams[$fid]['why'] === '') {
            $fams[$fid]['why'] = $why;
        }
        if ($active && (string) $r['ends_on'] >= date('Y-m-d')) {
            $fams[$fid]['still_in'] = true;
        }
    }
    $rows = array_values($fams);
    usort($rows, fn ($a, $b) => [$b['when'], $a['family']] <=> [$a['when'], $b['family']]);
    $children = array_sum(array_map(fn ($f) => count($f['children']), $rows));
    $still = count(array_filter($rows, fn ($f) => $f['still_in']));
    return ['families' => count($rows), 'children' => $children, 'still_in' => $still, 'gone' => count($rows) - $still,
        'term' => $label, 'next' => $nLabel, 'rows' => $rows];
}
