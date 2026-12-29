<?php
declare(strict_types=1);

/*
 * Reports → Recruitment (29 Dec 2026, Matt: "now that September to December classes are completed … how many new
 * members joined, trialists, failed trials, joined in sep-dec but lapsed, a full overview of recruitment from last term").
 *
 * One row per child who had a place in the term's real classes (or a trial logged on the sales tracker for it):
 *   - new: first ever paid place in a real class (nothing earlier in Ops, nothing older on their 6B class list);
 *   - returning: had a paid place before, but not last term;
 *   - continuing: had a paid place last term (not recruitment, shown for scale);
 *   - trial only: trialled, never got a paid place this term (failed, or no outcome yet).
 * For the joiners (new + returning): when they joined, where they came from and who sold it (their member sale),
 * age group, and how it ended: still in at the end of term and in next term's classes, finished the term but not
 * in next term's classes, or left during the term. Reads only.
 */

const REC_FAILED = '/failed\s*trial|by\s*mistake|trial\s*(not|didn.?t)\s*(convert|continue|join)/i';

/** Real class ids of a term, with their names (any status, so a finished term counts). */
function rec_term_classes(array $term): array
{
    $ids = function_exists('lr_term_class_ids') ? lr_term_class_ids($term) : [];
    if (!$ids) {
        return [];
    }
    $out = [];
    foreach (Db::all('SELECT id, name, starts_on, ends_on FROM programmes WHERE id IN (' . implode(',', $ids) . ')') as $p) {
        $out[(int) $p['id']] = $p;
    }
    return $out;
}

/** Does a 6B class list (children.legacy_classes) show a real class from before this term? */
function rec_legacy_before(?string $list, string $termStart): bool
{
    if (!$list) {
        return false;
    }
    foreach (preg_split('/\s*,\s*(?=[A-Za-z]{1,3}\d+\s*\.)/', html_entity_decode($list, ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $name) {
        if (!retg_is_real($name) || !preg_match('/\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\s*(\d{4}|\d{2})\b/iu', $name)) {
            continue;
        }
        if (class_term_range($termStart, $name)[0] < $termStart) {
            return true;
        }
    }
    return false;
}

function rec_data(array $term): array
{
    $classes = rec_term_classes($term);
    $prev = term_range(date('Y-m-d', strtotime($term[0] . ' -1 day')));
    $next = term_range(date('Y-m-d', strtotime($term[1] . ' +1 day')));
    $prevIds = array_keys(rec_term_classes($prev));
    $nextIds = array_keys(rec_term_classes($next));
    $out = ['term' => $term, 'prev' => $prev, 'next' => $next, 'classes' => count($classes), 'next_exists' => (bool) $nextIds, 'rows' => [], 'sales' => []];
    if (!$classes) {
        return $out;
    }
    $in = implode(',', array_keys($classes));
    $kids = [];
    foreach (Db::all(
        "SELECT e.id, e.child_id, e.programme_id, e.status, e.trial, e.trial_on, e.joined_on, e.left_on, e.left_reason, e.not_renewing, DATE(e.created_at) AS created_on,
                c.first_name, c.last_name, c.date_of_birth, c.legacy_classes, c.family_id, f.name AS family, f.legacy_id AS cs
         FROM enrolments e JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
         WHERE e.programme_id IN ($in)"
    ) as $e) {
        $kids[(int) $e['child_id']][] = $e;
    }
    // Trials and member sales on the sales tracker for this term (sale dates from a month before it starts)
    $saleFrom = date('Y-m-d', strtotime($term[0] . ' -31 days'));
    $sales = Db::all(
        "SELECT s.id, s.sale_date, s.seller, s.source, s.outcome, s.child_id, s.family_id, s.programme_id, s.child_name, s.parent_name
         FROM sales s WHERE s.sale_date BETWEEN ? AND ? ORDER BY s.sale_date, s.id",
        [$saleFrom, $term[1]]
    );
    $out['sales'] = $sales;
    $saleBy = $meta = [];
    foreach ($sales as $s) {
        if ($s['programme_id'] !== null && in_array((int) $s['programme_id'], $nextIds, true)) {
            continue; // already for next term
        }
        if ($s['child_id']) {
            $saleBy[(int) $s['child_id']][] = $s;
        }
    }
    // Children who only appear on the sales tracker as a trial (no place in the term's classes)
    foreach ($saleBy as $cid => $ss) {
        if (!isset($kids[$cid]) && array_filter($ss, fn ($s) => in_array($s['outcome'], ['trial', 'failed_trial'], true))) {
            $c = Db::one('SELECT c.id AS child_id, c.first_name, c.last_name, c.date_of_birth, c.legacy_classes, c.family_id, f.name AS family, f.legacy_id AS cs
                          FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$cid]);
            if ($c) {
                $kids[$cid] = [];
                $meta[$cid] = $c;
            }
        }
    }
    if (!$kids) {
        return $out;
    }
    $cids = implode(',', array_keys($kids));
    // Paid places in real classes of earlier terms
    $before = $inPrev = [];
    foreach (Db::all(
        "SELECT e.child_id, e.programme_id, p.name, p.starts_on FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.child_id IN ($cids) AND e.trial = 0 AND p.type = 'class' AND p.starts_on IS NOT NULL AND p.starts_on < ? AND e.programme_id NOT IN ($in)",
        [$term[1]]
    ) as $r) {
        if (!retg_is_real((string) $r['name'])) {
            continue;
        }
        if (in_array((int) $r['programme_id'], $prevIds, true)) {
            $inPrev[(int) $r['child_id']] = true;
            $before[(int) $r['child_id']] = true;
        } elseif (class_term_range((string) $r['starts_on'], (string) $r['name'])[0] < $term[0]) {
            $before[(int) $r['child_id']] = true;
        }
    }
    $back = [];
    if ($nextIds) {
        foreach (Db::all("SELECT DISTINCT child_id FROM enrolments WHERE status = 'active' AND trial = 0 AND child_id IN ($cids) AND programme_id IN (" . implode(',', $nextIds) . ')') as $r) {
            $back[(int) $r['child_id']] = true;
        }
    }
    foreach ($kids as $cid => $places) {
        $m = $places[0] ?? ($meta[$cid] ?? []);
        $paid = array_values(array_filter($places, fn ($e) => !(int) $e['trial'] && !preg_match(REC_FAILED, (string) $e['left_reason'])));
        $failedPlaces = array_values(array_filter($places, fn ($e) => !(int) $e['trial'] && preg_match(REC_FAILED, (string) $e['left_reason'])));
        $trialPlaces = array_values(array_filter($places, fn ($e) => (int) $e['trial']));
        $ss = $saleBy[$cid] ?? [];
        $trialSales = array_values(array_filter($ss, fn ($s) => $s['outcome'] === 'trial'));
        $failedSales = array_values(array_filter($ss, fn ($s) => $s['outcome'] === 'failed_trial'));
        $memberSales = array_values(array_filter($ss, fn ($s) => $s['outcome'] === 'converted'));
        $trialled = $trialPlaces || $trialSales || $failedSales || $failedPlaces;
        $legacy = rec_legacy_before($m['legacy_classes'] ?? null, $term[0]);
        if ($paid) {
            $kind = isset($inPrev[$cid]) ? 'continuing' : ((isset($before[$cid]) || $legacy) ? 'returning' : 'new');
        } else {
            $kind = 'trial_only';
        }
        $joined = '';
        foreach ($paid as $e) {
            $d = (string) ($e['joined_on'] ?: $e['created_on']);
            if ($d !== '' && ($joined === '' || $d < $joined)) {
                $joined = $d;
            }
        }
        $sale = $memberSales[0] ?? ($trialSales[0] ?? ($failedSales[0] ?? null));
        if ($memberSales && $joined !== '') { // the member sale closest to when they joined
            usort($memberSales, fn ($a, $b) => abs(strtotime($a['sale_date']) - strtotime($joined)) <=> abs(strtotime($b['sale_date']) - strtotime($joined)));
            $sale = $memberSales[0];
        }
        $active = array_filter($paid, fn ($e) => $e['status'] === 'active');
        if (!$paid) {
            $end = '';
        } elseif (isset($back[$cid])) {
            $end = 'renewed';
        } elseif ($active) {
            $end = 'finished_not_back';
        } else {
            $end = 'left_during';
        }
        $leftOn = '';
        $leftWhy = '';
        if ($end === 'left_during') {
            usort($paid, fn ($a, $b) => strcmp((string) $b['left_on'], (string) $a['left_on']));
            $leftOn = (string) $paid[0]['left_on'];
            $leftWhy = (string) $paid[0]['left_reason'];
        }
        $trialOutcome = '';
        if ($trialled) {
            if ($paid) {
                $trialOutcome = 'joined';
            } elseif ($failedSales || $failedPlaces || array_filter($trialPlaces, fn ($e) => $e['status'] === 'left')) {
                $trialOutcome = 'failed';
            } else {
                $trialOutcome = 'open';
            }
        }
        $first = $paid[0] ?? ($trialPlaces[0] ?? ($failedPlaces[0] ?? null));
        $cls = $first ? (string) ($classes[(int) $first['programme_id']]['name'] ?? '') : '';
        $trialOn = '';
        foreach (array_merge($trialPlaces, $failedPlaces) as $e) {
            $d = (string) ($e['trial_on'] ?: $e['joined_on'] ?: $e['created_on']);
            $trialOn = $trialOn === '' || ($d !== '' && $d < $trialOn) ? $d : $trialOn;
        }
        foreach (array_merge($trialSales, $failedSales) as $s) {
            $trialOn = $trialOn === '' || $s['sale_date'] < $trialOn ? (string) $s['sale_date'] : $trialOn;
        }
        $parts = lr_class_parts($cls);
        $out['rows'][$cid] = [
            'child_id' => $cid, 'name' => trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '')), 'family_id' => (int) ($m['family_id'] ?? 0),
            'family' => (string) ($m['family'] ?? ''), 'cs' => $m['cs'] ?? null, 'kind' => $kind, 'class' => $cls,
            'group' => $parts['group'] ?: 'Not known', 'coach' => $parts['coach'], 'day' => $parts['day'],
            'joined' => $joined, 'month' => $joined === '' ? '' : ($joined < $term[0] ? 'Before ' . date('M', strtotime($term[0])) : date('M Y', strtotime($joined))),
            'source' => $sale && trim((string) $sale['source']) !== '' ? rec_source((string) $sale['source']) : 'Not recorded',
            'seller' => $sale && trim((string) $sale['seller']) !== '' ? trim((string) $sale['seller']) : 'Not recorded',
            'end' => $end, 'left_on' => $leftOn, 'left_why' => $leftWhy, 'trialled' => $trialled, 'trial_outcome' => $trialOutcome, 'trial_on' => $trialOn,
            'member_sale' => (bool) $memberSales,
        ];
    }
    return $out;
}

function rec_source(string $s): string
{
    $s = trim($s);
    $map = ['META' => 'Meta ad', 'FACEBOOK' => 'Meta ad', 'INSTAGRAM' => 'Meta ad', 'WEBSITE' => 'Website form', 'WEB' => 'Website form'];
    return $map[strtoupper($s)] ?? ucfirst($s);
}

/** Counts of a field over rows: [value => n], biggest first ("Not recorded" / "Not known" last). */
function rec_count(array $rows, string $field): array
{
    $c = [];
    foreach ($rows as $r) {
        $k = (string) $r[$field];
        $c[$k] = ($c[$k] ?? 0) + 1;
    }
    uksort($c, function ($a, $b) use ($c) {
        $la = in_array($a, ['Not recorded', 'Not known', ''], true);
        $lb = in_array($b, ['Not recorded', 'Not known', ''], true);
        return [$la, -$c[$a], $a] <=> [$lb, -$c[$b], $b];
    });
    return $c;
}

/** [label => [joined, renewed, finished_not_back, left_during]] for the joiners, grouped by a field. */
function rec_group(array $joiners, string $field, bool $keepOrder = false): array
{
    $g = [];
    foreach ($joiners as $r) {
        $k = (string) $r[$field] ?: 'Not known';
        $g[$k] ??= ['n' => 0, 'renewed' => 0, 'finished_not_back' => 0, 'left_during' => 0];
        $g[$k]['n']++;
        $g[$k][$r['end']]++;
    }
    if (!$keepOrder) {
        uksort($g, fn ($a, $b) => [in_array($a, ['Not recorded', 'Not known'], true), -$g[$a]['n'], $a] <=> [in_array($b, ['Not recorded', 'Not known'], true), -$g[$b]['n'], $b]);
    }
    return $g;
}

function rec_pick_term(): array
{
    $terms = lr_terms();
    $pick = (string) input('term', '');
    if (!isset($terms[$pick])) {
        // Default: the latest term that has finished (or finishes this month)
        $pick = '';
        foreach ($terms as $start => $t) {
            if ($t[1] <= date('Y-m-t')) {
                $pick = $start;
                break;
            }
        }
        $pick = $pick ?: (string) array_key_first($terms);
    }
    return [$terms, $terms[$pick] ?? term_range(date('Y-m-d'))];
}

/** GET /reports/recruitment */
function report_recruitment(): void
{
    Auth::require();
    [$terms, $term] = rec_pick_term();
    $d = rec_data($term);
    $rows = $d['rows'];
    $joiners = array_filter($rows, fn ($r) => in_array($r['kind'], ['new', 'returning'], true));
    $trials = array_filter($rows, fn ($r) => $r['trialled']);
    $months = [];
    foreach ($joiners as $r) {
        $months[$r['month'] ?: 'Not known'] = true;
    }
    uksort($months, fn ($a, $b) => (str_starts_with($a, 'Before') ? '0' : ($a === 'Not known' ? '9' : date('Ym', strtotime('1 ' . $a)))) <=> (str_starts_with($b, 'Before') ? '0' : ($b === 'Not known' ? '9' : date('Ym', strtotime('1 ' . $b)))));
    $byMonth = rec_group($joiners, 'month', true);
    $byMonth = array_replace(array_intersect_key(array_fill_keys(array_keys($months), null), $byMonth), $byMonth);
    $saleCounts = ['converted' => 0, 'trial' => 0, 'failed_trial' => 0, 'lost' => 0];
    foreach ($d['sales'] as $s) {
        if ($s['sale_date'] >= $term[0]) {
            $saleCounts[$s['outcome']] = ($saleCounts[$s['outcome']] ?? 0) + 1;
        }
    }
    render('reports/recruitment', [
        'title' => 'Recruitment', 'terms' => $terms, 'term' => $term, 'd' => $d, 'rows' => $rows, 'joiners' => $joiners, 'trials' => $trials,
        'kinds' => rec_count($rows, 'kind'), 'byMonth' => $byMonth, 'bySource' => rec_group($joiners, 'source'), 'bySeller' => rec_group($joiners, 'seller'),
        'byGroup' => rec_group($joiners, 'group'), 'byDay' => rec_group($joiners, 'day'), 'trialOut' => rec_count($trials, 'trial_outcome'), 'saleCounts' => $saleCounts,
        'families' => count(array_unique(array_map(fn ($r) => $r['family_id'], $joiners))),
    ]);
}

/** GET /reports/recruitment.csv */
function report_recruitment_csv(): void
{
    Auth::require();
    [, $term] = rec_pick_term();
    $d = rec_data($term);
    $kind = ['new' => 'New member', 'returning' => 'Returning member', 'continuing' => 'Continuing from last term', 'trial_only' => 'Trial only'];
    $end = ['renewed' => 'In next term\'s classes', 'finished_not_back' => 'Finished the term, not in next term\'s classes', 'left_during' => 'Left during the term', '' => ''];
    $trial = ['joined' => 'Joined', 'failed' => 'Failed trial', 'open' => 'No outcome yet', '' => ''];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="recruitment-' . $term[0] . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Child', 'Family', 'CS number', 'Type', 'Class', 'Age group', 'Coach', 'Joined', 'Came from', 'Sold by', 'Trial', 'Trial date', 'How it ended', 'Left on', 'Left reason']);
    foreach ($d['rows'] as $r) {
        fputcsv($out, [$r['name'], $r['family'], $r['cs'] ? 'CS' . (int) $r['cs'] : '', $kind[$r['kind']], $r['class'], $r['group'], $r['coach'], $r['joined'],
            $r['source'], $r['seller'], $trial[$r['trial_outcome']], $r['trial_on'], $end[$r['end']], $r['left_on'], $r['left_why']]);
    }
    fclose($out);
    exit;
}
