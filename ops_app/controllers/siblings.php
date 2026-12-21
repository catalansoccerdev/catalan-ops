<?php
declare(strict_types=1);

/*
 * Sibling class finder. A parent rings with two or more children (e.g. a 6 and an 11 year old):
 * enter their ages and see, day by day, the classes with space for each child, with the days
 * where every child can be placed (and same-time or back-to-back classes) at the top.
 */

/** Which age-group word(s) suit an age. Borderline ages (6, 9, 12) can go either side when $wide. */
function sib_groups_for_age(int $age, bool $wide): array
{
    $bands = [
        // Catalan age groups, by school-year age (age on 31 August): Ninos 4-5, Super Ninos 6-7, Mini Maestros 8-9, Maestros 10+
        'TOTS' => [0, 3],
        'NINO' => [4, 5],
        'SUPER' => [6, 7],
        'MINI' => [8, 9],
        'MAESTRO' => [10, 18],
    ];
    $out = [];
    foreach ($bands as $word => [$lo, $hi]) {
        if ($wide) {
            $lo--;
            $hi++;
        }
        if ($age >= $lo && $age <= $hi) {
            $out[] = $word;
        }
    }
    return $out;
}

/** Start time of a class in minutes after midnight, from its name ("4.30", "9.00am"). */
function sib_minutes(string $name): ?int
{
    $rest = preg_replace('/^\s*[A-Za-z]{1,3}\d+\.*\s*/', '', $name);
    if (!preg_match('/(?<!\d)(\d{1,2})[.:](\d{2})\s*(am|pm)?/i', (string) $rest, $m)) {
        return null;
    }
    $h = (int) $m[1];
    $ap = strtolower($m[3] ?? '');
    if ($ap === 'pm' && $h < 12) {
        $h += 12;
    } elseif ($ap === '' && $h >= 1 && $h <= 7) {
        $h += 12; // "4.30" means after school
    }
    return $h * 60 + (int) $m[2];
}

function sib_time_label(?int $min): string
{
    if ($min === null) {
        return '';
    }
    $h = intdiv($min, 60);
    return ($h > 12 ? $h - 12 : $h) . '.' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) . ($h >= 12 ? 'pm' : 'am');
}

/** GET /classes/siblings */
function classes_siblings(): void
{
    Auth::require();
    $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    $agesIn = trim((string) input('ages', ''));
    $familyId = (int) input('family', 0);
    $term = (string) input('term', 'live');
    if (!in_array($term, ['live', 'pending', 'both'], true)) {
        $term = 'live';
    }
    $wide = input('wide') === '1';
    $showFull = input('full') === '1';
    $pickDays = array_values(array_intersect($days, array_map('strtolower', (array) ($_GET['days'] ?? []))));

    // The children: typed ages, or a family's children (ages worked out from date of birth).
    $kids = [];
    $family = null;
    if ($familyId) {
        $family = Db::one('SELECT id, name FROM families WHERE id = ?', [$familyId]);
        if ($family && $agesIn === '') {
            foreach (Db::all("SELECT first_name, date_of_birth FROM children WHERE family_id = ? AND date_of_birth IS NOT NULL ORDER BY date_of_birth", [$familyId]) as $c) {
                $kids[] = ['label' => $c['first_name'], 'age' => (int) (new DateTime($c['date_of_birth']))->diff(new DateTime('today'))->y];
            }
            $agesIn = implode(', ', array_column($kids, 'age'));
        }
    }
    if (!$kids && $agesIn !== '') {
        preg_match_all('/\d{1,2}/', $agesIn, $m);
        foreach (array_slice($m[0], 0, 6) as $i => $a) {
            $kids[] = ['label' => 'Child ' . ($i + 1), 'age' => (int) $a];
        }
    }
    foreach ($kids as $i => $k) {
        $kids[$i]['groups'] = sib_groups_for_age($k['age'], $wide);
    }

    $byDay = [];
    $summary = [];
    if ($kids) {
        $statusSql = $term === 'both' ? "p.status IN ('live','pending')" : 'p.status = ' . Db::pdo()->quote($term);
        $classes = Db::all(
            "SELECT p.id, p.name, p.day_of_week, p.status, p.capacity, p.price, p.starts_on, p.ends_on,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
                (SELECT ROUND(AVG(TIMESTAMPDIFF(MONTH, c.date_of_birth, CURDATE())) / 12, 1)
                   FROM enrolments e JOIN children c ON c.id = e.child_id
                  WHERE e.programme_id = p.id AND e.status = 'active' AND c.date_of_birth IS NOT NULL) AS avg_age
             FROM programmes p
             WHERE p.archived = 0 AND p.type = 'class' AND $statusSql AND p.name NOT LIKE '%holding credit%'"
        );
        foreach ($classes as $c) {
            $day = strtolower(trim((string) $c['day_of_week']));
            if ($day === '') {
                foreach ($days as $d) {
                    if (stripos($c['name'], $d) !== false) {
                        $day = $d;
                        break;
                    }
                }
            }
            if (!in_array($day, $days, true) || ($pickDays && !in_array($day, $pickDays, true))) {
                continue;
            }
            $c['spaces'] = $c['capacity'] ? (int) $c['capacity'] - (int) $c['enrolled'] : null;
            $c['full'] = $c['spaces'] !== null && $c['spaces'] <= 0;
            if ($c['full'] && !$showFull) {
                continue;
            }
            $c['min'] = sib_minutes($c['name']);
            $c['time'] = sib_time_label($c['min']);
            $name = strtoupper($c['name']);
            foreach ($kids as $i => $k) {
                foreach ($k['groups'] as $w) {
                    if (preg_match('/(?<![A-Z])' . $w . '/', $name)) {
                        $byDay[$day][$i][] = $c;
                        break;
                    }
                }
            }
        }
        foreach ($byDay as $day => &$perKid) {
            foreach ($perKid as &$list) {
                usort($list, fn($a, $b) => [$a['full'], $a['min'] ?? 9999, $a['name']] <=> [$b['full'], $b['min'] ?? 9999, $b['name']]);
            }
            unset($list);
            $open = fn($list) => array_values(array_filter($list, fn($c) => !$c['full']));
            $all = count(array_filter(array_keys($kids), fn($i) => !empty($open($perKid[$i] ?? []))));
            // Best fit: the smallest gap between start times, picking one open class per child.
            $gap = null;
            if (count($kids) > 1 && $all === count($kids)) {
                $times = array_map(fn($i) => array_values(array_filter(array_column($open($perKid[$i]), 'min'), fn($m) => $m !== null)), array_keys($kids));
                $gap = sib_best_gap($times);
            }
            $summary[$day] = ['all' => $all === count($kids), 'covered' => $all, 'gap' => $gap];
        }
        unset($perKid);
        uksort($byDay, function ($a, $b) use ($summary, $days) {
            $ka = [$summary[$a]['all'] ? 0 : 1, $summary[$a]['gap'] ?? 9999, array_search($a, $days, true)];
            $kb = [$summary[$b]['all'] ? 0 : 1, $summary[$b]['gap'] ?? 9999, array_search($b, $days, true)];
            return $ka <=> $kb;
        });
    }

    render('classes/siblings', compact('kids', 'agesIn', 'family', 'term', 'wide', 'showFull', 'pickDays', 'days', 'byDay', 'summary')
        + ['title' => 'Find classes for siblings']);
}

/** Smallest spread (latest start minus earliest start) choosing one time from each child's list. */
function sib_best_gap(array $times): ?int
{
    foreach ($times as $t) {
        if (!$t) {
            return null;
        }
    }
    $best = null;
    $walk = function (int $i, array $picked) use (&$walk, &$best, $times) {
        if ($i === count($times)) {
            $spread = max($picked) - min($picked);
            $best = $best === null ? $spread : min($best, $spread);
            return;
        }
        foreach (array_slice(array_unique($times[$i]), 0, 12) as $m) {
            $walk($i + 1, array_merge($picked, [$m]));
        }
    };
    $walk(0, []);
    return $best;
}
