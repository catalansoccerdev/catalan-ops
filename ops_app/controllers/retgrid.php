<?php
declare(strict_types=1);

/*
 * Retention grid (30 Nov 2026, Matt): every class this term laid out like the staffing grid (a card per day,
 * times down the side, pitches across), coloured by how healthy the class looks for next term.
 *
 *  - Now           = children in the class this term (active, not trials). Children marked not renewing still count
 *                    here until they lapse (Ops rule, Nov 2026).
 *  - Not renewing  = of those, marked not renewing.
 *  - In a next-term class / not in one = of this term's children, who has a place in ANY real class next term.
 *  - Health number = children in next term's version of this class (found by its rolled-over name, or else by its
 *                    class code, e.g. "M1."), including anyone new who has joined it. If next term's classes haven't
 *                    been set up yet, it's an estimate: now minus not renewing.
 *  - Green = 12 or more, amber = 10–11, red = under 10 (settings retention_green / retention_amber; 14 is the most a
 *    class ever holds).
 */

/** Real weekly classes start with a code like "M1." or "Su3." — lists (Lapsed Members, Paid Lapse, New Members…) don't. */
function retg_is_real(string $name): bool
{
    return (bool) preg_match('/^\s*[A-Za-z]{1,3}\d+\s*\./', $name) && !preg_match('/laps|new\s*member|holding\s*credit/i', $name);
}

/** "M1. 4.30 Monday …" → "M1"; "Su3. …" → "SU3". */
function retg_code(string $name): string
{
    return preg_match('/^\s*([A-Za-z]{1,3}\d+)\s*\./', $name, $m) ? strtoupper($m[1]) : '';
}

/** Age group from the class name: "SUPER/MINI", "NINO", "Super Ninos" → "SUPER NINOS", "HSM"… */
function retg_age(string $name): string
{
    if (preg_match('/\b(super\s*ninos?|ninos?|super|mini|maestros?|hsm|hfsm|tots)\b(?:\s*\/\s*(ninos?|super|mini|maestros?))?/i', $name, $m)) {
        return strtoupper(preg_replace('/\s+/', ' ', $m[1]) . (isset($m[2]) && $m[2] !== '' ? '/' . $m[2] : ''));
    }
    return '';
}

/** Weekday a class runs on, from day_of_week or else its name. */
function retg_day(array $p): string
{
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $d = ucfirst(strtolower(trim((string) ($p['day_of_week'] ?? ''))));
    if (in_array($d, $days, true)) {
        return $d;
    }
    foreach ($days as $day) {
        if (stripos((string) $p['name'], $day) !== false) {
            return $day;
        }
    }
    return '';
}

/** Time and pitch from the class name (same reading as the staffing grid). */
function retg_slot(array $p): array
{
    $s = function_exists('class_slot') ? class_slot($p) : null;
    if ($s) {
        return ['time' => (string) $s['time'], 'pitch' => (string) $s['pitch']];
    }
    return ['time' => '', 'pitch' => preg_match('/\bP(\d{1,3})\b/', (string) $p['name'], $m) ? $m[1] : ''];
}

/** Real classes (live or pending) that belong to the term starting $from. */
function retg_term_classes(string $from, string $to): array
{
    $rows = Db::all(
        "SELECT p.id, p.name, p.day_of_week, p.starts_on, p.ends_on, p.status
         FROM programmes p
         WHERE p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending') AND p.starts_on IS NOT NULL
           AND p.starts_on BETWEEN ? - INTERVAL 62 DAY AND ? + INTERVAL 31 DAY",
        [$from, $to]
    );
    return array_values(array_filter($rows, function ($p) use ($from) {
        if (!retg_is_real((string) $p['name'])) {
            return false;
        }
        $range = function_exists('class_term_range') ? class_term_range((string) $p['starts_on'], (string) $p['name']) : term_range((string) $p['starts_on']);
        return $range[0] === $from;
    }));
}

/** Active enrolments for a set of classes: [programme_id => [child_id => ['trial' => 0|1, 'nr' => 0|1]]]. */
function retg_enrolments(array $ids): array
{
    $out = [];
    if (!$ids) {
        return $out;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (Db::all("SELECT programme_id, child_id, trial, not_renewing FROM enrolments WHERE status = 'active' AND programme_id IN ($in)", array_values($ids)) as $r) {
        $out[(int) $r['programme_id']][(int) $r['child_id']] = ['trial' => (int) $r['trial'], 'nr' => (int) $r['not_renewing']];
    }
    return $out;
}

/** Health band for a next-term number. */
function retg_band(int $n): string
{
    $green = (int) (function_exists('setting') ? setting('retention_green', '12') : 12);
    $amber = (int) (function_exists('setting') ? setting('retention_amber', '10') : 10);
    return $n >= $green ? 'green' : ($n >= $amber ? 'amber' : 'red');
}

/** Everything the grid needs for the term containing $date. */
function retg_data(string $date): array
{
    [$from, $to, $label] = term_range($date);
    [$nFrom, $nTo, $nLabel] = term_range(date('Y-m-d', strtotime($to . ' +1 day')));
    $nameLabel = function_exists('class_term_label') ? class_term_label($nFrom) : str_replace('–', '-', $nLabel);
    $thisLabelPlain = str_replace('–', '-', $label);

    $classes = retg_term_classes($from, $to);
    $next = retg_term_classes($nFrom, $nTo);
    $nextByName = [];
    $nextByCode = [];
    foreach ($next as $n) {
        $nextByName[mb_strtolower(trim((string) $n['name']))] = $n;
        $code = retg_code((string) $n['name']);
        if ($code !== '') {
            $nextByCode[$code][] = $n;
        }
    }

    $enrol = retg_enrolments(array_map(fn ($c) => (int) $c['id'], $classes));
    $nextEnrol = retg_enrolments(array_map(fn ($n) => (int) $n['id'], $next));
    $inNextAny = [];
    foreach ($nextEnrol as $kids) {
        foreach ($kids as $cid => $k) {
            if (!$k['trial']) {
                $inNextAny[$cid] = true;
            }
        }
    }

    $blocks = [];
    $usedNext = [];
    foreach ($classes as $c) {
        $name = (string) $c['name'];
        // Next term's version: the rolled-over name first, then the same class code
        $guess = function_exists('rollover_name') ? rollover_name($name, $nameLabel) : str_ireplace($thisLabelPlain, $nameLabel, $name);
        $match = $nextByName[mb_strtolower(trim($guess))] ?? $nextByName[mb_strtolower(trim(str_ireplace($thisLabelPlain, $nameLabel, $name)))] ?? null;
        $code = retg_code($name);
        if (!$match && $code !== '' && count($nextByCode[$code] ?? []) === 1) {
            $match = $nextByCode[$code][0];
        }
        $kids = $enrol[(int) $c['id']] ?? [];
        $members = array_filter($kids, fn ($k) => !$k['trial']);
        $now = count($members);
        $nr = count(array_filter($members, fn ($k) => $k['nr']));
        $stay = count(array_filter(array_keys($members), fn ($cid) => isset($inNextAny[$cid])));
        $b = [
            'id' => (int) $c['id'], 'name' => $name, 'code' => $code, 'age' => retg_age($name), 'day' => retg_day($c),
            'now' => $now, 'trials' => count($kids) - $now, 'nr' => $nr, 'stay' => $stay, 'gone' => $now - $stay,
            'next_id' => null, 'next' => null, 'new' => 0, 'moved' => 0, 'new_class' => false,
        ] + retg_slot($c);
        if ($match) {
            $usedNext[(int) $match['id']] = true;
            $nk = array_filter($nextEnrol[(int) $match['id']] ?? [], fn ($k) => !$k['trial']);
            $b['next_id'] = (int) $match['id'];
            $b['next'] = count($nk);
            $b['new'] = count(array_diff_key($nk, $members));
            $b['moved'] = $stay - count(array_intersect_key($members, $nk));
        }
        $b['score'] = $b['next'] ?? max(0, $now - $nr);
        $b['estimate'] = $b['next'] === null;
        $b['band'] = retg_band((int) $b['score']);
        $blocks[] = $b;
    }
    // Classes that only exist next term (new for next term): show them too, with nobody "now"
    foreach ($next as $n) {
        if (isset($usedNext[(int) $n['id']])) {
            continue;
        }
        $nk = array_filter($nextEnrol[(int) $n['id']] ?? [], fn ($k) => !$k['trial']);
        $b = [
            'id' => (int) $n['id'], 'name' => (string) $n['name'], 'code' => retg_code((string) $n['name']), 'age' => retg_age((string) $n['name']),
            'day' => retg_day($n), 'now' => 0, 'trials' => 0, 'nr' => 0, 'stay' => 0, 'gone' => 0,
            'next_id' => (int) $n['id'], 'next' => count($nk), 'new' => count($nk), 'moved' => 0, 'new_class' => true,
        ] + retg_slot($n);
        $b['score'] = $b['next'];
        $b['estimate'] = false;
        $b['band'] = retg_band((int) $b['score']);
        $blocks[] = $b;
    }

    // Day → time → pitch → blocks
    $order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', ''];
    $grid = [];
    foreach ($blocks as $b) {
        $grid[$b['day']][$b['time']][$b['pitch']][] = $b;
    }
    uksort($grid, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
    foreach ($grid as &$times) {
        uksort($times, fn ($a, $b) => [$a === '', $a] <=> [$b === '', $b]);
        foreach ($times as &$pitches) {
            uksort($pitches, fn ($a, $b) => strnatcmp((string) $a, (string) $b));
        }
        unset($pitches);
    }
    unset($times);

    $tot = ['classes' => count($blocks), 'green' => 0, 'amber' => 0, 'red' => 0, 'now' => 0, 'nr' => 0, 'stay' => 0, 'gone' => 0, 'next' => 0];
    foreach ($blocks as $b) {
        $tot[$b['band']]++;
        foreach (['now', 'nr', 'stay', 'gone'] as $k) {
            $tot[$k] += $b[$k];
        }
        $tot['next'] += (int) $b['score'];
    }
    $red = array_values(array_filter($blocks, fn ($b) => $b['band'] === 'red'));
    usort($red, fn ($a, $b) => [$a['score'], $b['nr']] <=> [$b['score'], $a['nr']]);

    return [
        'term' => ['from' => $from, 'to' => $to, 'label' => $label],
        'nextTerm' => ['from' => $nFrom, 'to' => $nTo, 'label' => $nLabel, 'short' => (string) strtok($nLabel, '–- '), 'ready' => (bool) $next],
        'grid' => $grid, 'blocks' => $blocks, 'tot' => $tot, 'red' => $red,
        'green' => (int) (function_exists('setting') ? setting('retention_green', '12') : 12),
        'amber' => (int) (function_exists('setting') ? setting('retention_amber', '10') : 10),
        'max' => (int) (function_exists('setting') ? setting('booking_max', '14') : 14),
    ];
}

function retg_page(): void
{
    Auth::require();
    $date = (string) input('term', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        $date = date('Y-m-d');
    }
    $only = (string) input('only', '');
    if (!in_array($only, ['green', 'amber', 'red'], true)) {
        $only = '';
    }
    $d = retg_data($date);
    render('classes/retention', $d + ['only' => $only, 'title' => 'Retention ' . $d['term']['label']]);
}
