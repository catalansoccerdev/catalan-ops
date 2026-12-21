<?php
declare(strict_types=1);

/*
 * Coaches' lapse tally on the Retention tab (8 Dec 2026, Matt).
 *  - Whose class: the coach who was LEAD on the rota most often for that class this term (rota_shifts, planned, role lead).
 *  - Lapse: a child in the class this term (not a trial) with no place in ANY next-term class (the grid's "Not" number).
 *    Children who moved to another class next term are not lapses.
 * Only meaningful once next term's classes exist.
 */
function retg_coach_tally(array $blocks, string $from, string $to): array
{
    $ids = array_values(array_unique(array_map(fn ($b) => (int) $b['id'], array_filter($blocks, fn ($b) => empty($b['new_class'])))));
    $lead = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (Db::all("SELECT r.programme_id, r.staff_id, s.name, COUNT(*) n FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
            WHERE r.programme_id IN ($in) AND r.role = 'lead' AND r.status = 'planned' AND r.shift_date BETWEEN ? AND ?
            GROUP BY r.programme_id, r.staff_id, s.name ORDER BY n DESC", array_merge($ids, [$from, $to])) as $r) {
            $pid = (int) $r['programme_id'];
            if (!isset($lead[$pid])) {
                $lead[$pid] = ['id' => (int) $r['staff_id'], 'name' => $r['name']];
            }
        }
    }
    $rows = [];
    foreach ($blocks as $b) {
        if (!empty($b['new_class'])) {
            continue;
        }
        $c = $lead[(int) $b['id']] ?? ['id' => 0, 'name' => 'No lead on the rota'];
        $k = $c['id'] ?: 'none';
        $rows[$k] ??= ['coach' => $c['name'], 'staff_id' => $c['id'], 'classes' => 0, 'now' => 0, 'gone' => 0, 'nr' => 0, 'list' => []];
        $rows[$k]['classes']++;
        $rows[$k]['now'] += (int) $b['now'];
        $rows[$k]['gone'] += (int) $b['gone'];
        $rows[$k]['nr'] += (int) $b['nr'];
        $rows[$k]['list'][] = ['id' => (int) $b['id'], 'code' => $b['code'] ?: $b['name'], 'gone' => (int) $b['gone'], 'now' => (int) $b['now']];
    }
    foreach ($rows as &$r) {
        $r['pct'] = $r['now'] ? (int) round(100 * $r['gone'] / $r['now']) : 0;
        usort($r['list'], fn ($a, $b) => $b['gone'] <=> $a['gone']);
    }
    unset($r);
    $rows = array_values($rows);
    usort($rows, fn ($a, $b) => [$b['gone'], $b['pct']] <=> [$a['gone'], $a['pct']]);
    return $rows;
}


/** Lead coach per class on the grid (17 Dec 2026, Matt): the most frequent planned lead on the rota for that class,
 *  else the coach's name from the class name ("(Sep-Dec 2026) Ben Kelly P4 …"). [programme id => name] */
function retg_leads(array $blocks): array
{
    $ids = array_values(array_unique(array_map(fn ($b) => (int) ($b['new_class'] ? $b['next_id'] : $b['id']), $blocks)));
    $out = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (Db::all("SELECT r.programme_id, s.name, COUNT(*) n FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
            WHERE r.programme_id IN ($in) AND r.role = 'lead' AND r.status = 'planned'
            GROUP BY r.programme_id, s.name ORDER BY n DESC", $ids) as $r) {
            $out[(int) $r['programme_id']] ??= (string) $r['name'];
        }
    }
    foreach ($blocks as $b) {
        $id = (int) ($b['new_class'] ? $b['next_id'] : $b['id']);
        if (!isset($out[$id]) && preg_match('/\)\s*([A-Za-z][A-Za-z0-9 \'-]*?)\s+P\d/', (string) $b['name'], $m)) {
            $out[$id] = trim($m[1]);
        }
    }
    return $out;
}
