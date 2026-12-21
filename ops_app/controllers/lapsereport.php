<?php
declare(strict_types=1);

/*
 * Lapses this term (3 Nov 2026). A lapse booked for a later date (e.g. end of term) only moves the child into the
 * Lapsed Members class on that date, so the classes looked almost empty until the changeover. This shows them early:
 *   GET /reports/lapses        every lapse booked in a period (to happen / done / cancelled), with breakdowns
 *   Lapsed Members class page  "Lapsing into this class" list of children booked to join, with dates
 * Nothing about how or when a lapse happens has changed.
 */

/** Start of the current term: the earliest start of the live classes (not New Members / Lapsed), else 1 Sep. */
function lapse_term_start(): string
{
    $d = Db::value("SELECT MIN(starts_on) FROM programmes WHERE archived = 0 AND status = 'live' AND starts_on IS NOT NULL
                    AND name NOT LIKE '%laps%' AND name NOT LIKE '%new member%' AND (ends_on IS NULL OR ends_on >= CURDATE())");
    if ($d && $d <= date('Y-m-d')) {
        return (string) $d;
    }
    return date('Y') . '-09-01' <= date('Y-m-d') ? date('Y') . '-09-01' : (date('Y') - 1) . '-09-01';
}

/** Lapses booked between two dates, with children, the classes they're leaving and the Lapsed Members class chosen. */
function lapse_report_rows(string $from, string $to, bool $withCancelled = true): array
{
    lapse_table();
    $rows = Db::all(
        "SELECT l.*, f.name AS family_name, f.legacy_id, f.membership_status, u.name AS booked_by
         FROM family_lapses l JOIN families f ON f.id = l.family_id LEFT JOIN users u ON u.id = l.user_id
         WHERE DATE(l.created_at) BETWEEN ? AND ?" . ($withCancelled ? '' : ' AND l.cancelled_at IS NULL') . "
         ORDER BY l.effective_on, f.name",
        [$from, $to]
    );
    $progName = [];
    $pname = function (int $id) use (&$progName): string {
        return $progName[$id] ??= (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$id]);
    };
    foreach ($rows as $i => $l) {
        $state = $l['cancelled_at'] ? 'cancelled' : ($l['done_at'] ? 'done' : 'booked');
        $kids = [];
        foreach ((array) json_decode((string) $l['classes'], true) as $cid => $pid) {
            $kids[(int) $cid] = ['name' => (string) Db::value('SELECT first_name FROM children WHERE id = ?', [(int) $cid]), 'to' => (int) $pid ? $pname((int) $pid) : '', 'from' => []];
        }
        if ($state === 'booked') {
            foreach (lapse_places((int) $l['family_id']) as $p) {
                if ($p['programme_status'] === 'live') {
                    $kids[(int) $p['child_id']] ??= ['name' => $p['first_name'], 'to' => '', 'from' => []];
                    $kids[(int) $p['child_id']]['from'][] = $p['programme'];
                }
            }
        } else {
            foreach (Db::all(
                "SELECT e.child_id, c.first_name, p.name FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
                 WHERE c.family_id = ? AND e.status = 'left' AND (e.left_reason LIKE 'Lapsed%' OR e.left_reason LIKE 'Lapsing%')
                   AND e.left_on BETWEEN DATE_SUB(DATE(?), INTERVAL 1 DAY) AND DATE(COALESCE(?, ?, NOW())) AND p.name NOT LIKE '%laps%'",
                [(int) $l['family_id'], $l['created_at'], $l['done_at'], $l['cancelled_at']]
            ) as $p) {
                $kids[(int) $p['child_id']] ??= ['name' => $p['first_name'], 'to' => '', 'from' => []];
                $kids[(int) $p['child_id']]['from'][] = $p['name'];
            }
        }
        foreach ($kids as $k => $kd) {
            $kids[$k]['from'] = array_values(array_unique($kd['from']));
            $kids[$k]['level'] = preg_match('/\b(soft|medium|hard)\b/i', $kd['to'], $m) ? ucfirst(strtolower($m[1])) : ($kd['to'] !== '' ? 'Other' : 'None chosen');
        }
        $rows[$i]['state'] = $state;
        $rows[$i]['kids'] = $kids;
    }
    return $rows;
}

/** Children booked to join a Lapsed Members class who haven't moved in yet. */
function lapse_incoming(int $programmeId): array
{
    lapse_table();
    $out = [];
    foreach (Db::all(
        "SELECT l.*, f.name AS family_name FROM family_lapses l JOIN families f ON f.id = l.family_id
         WHERE l.done_at IS NULL AND l.cancelled_at IS NULL ORDER BY l.effective_on, f.name"
    ) as $l) {
        foreach ((array) json_decode((string) $l['classes'], true) as $cid => $pid) {
            if ((int) $pid !== $programmeId) {
                continue;
            }
            $from = array_values(array_unique(array_column(array_filter(lapse_places((int) $l['family_id']),
                fn($p) => (int) $p['child_id'] === (int) $cid && $p['programme_status'] === 'live'), 'programme')));
            $out[] = ['child_id' => (int) $cid, 'child' => trim((string) Db::value("SELECT CONCAT(first_name, ' ', COALESCE(last_name, '')) FROM children WHERE id = ?", [(int) $cid])),
                'family_id' => (int) $l['family_id'], 'family' => $l['family_name'], 'effective_on' => $l['effective_on'], 'reason' => $l['reason'],
                'booked_on' => $l['created_at'], 'from' => $from];
        }
    }
    if (function_exists('nr_incoming')) {
        $seen = array_flip(array_column($out, 'child_id'));
        foreach (nr_incoming($programmeId) as $x) {
            if (!isset($seen[$x['child_id']])) {
                $out[] = $x;
            }
        }
        usort($out, fn($a, $b) => strcmp((string) $a['effective_on'], (string) $b['effective_on']));
    }
    return $out;
}

/** GET /reports/lapses */
function report_lapses(): void
{
    Auth::require();
    $from = (string) input('from', '');
    $to = (string) input('to', '');
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : lapse_term_start();
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');
    $rows = lapse_report_rows($from, $to);
    render('reports/lapses', compact('rows', 'from', 'to') + ['title' => 'Lapses this term']);
}
