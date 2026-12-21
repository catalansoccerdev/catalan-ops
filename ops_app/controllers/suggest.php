<?php
declare(strict_types=1);

/*
 * Class suggestions for new enquiries. Reads the days/times the parent ticked on the website form
 * (or the "Available days:" line in the enquiry note), the child's age, and suggests classes with
 * space that fit. Full classes are never suggested.
 * Uses sib_groups_for_age(), sib_minutes() and sib_time_label() from siblings.php.
 */

const SUGGEST_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

/** Turn "Mon, Wed after school, Saturday morning" into days + time windows. */
function suggest_parse_prefs(string $txt): array
{
    $t = strtolower($txt);
    $days = [];
    $pat = [
        'monday' => 'mon(day)?s?', 'tuesday' => 'tue(s|sday)?s?', 'wednesday' => 'wed(nesday)?s?', 'thursday' => 'thu(r|rs|rsday)?s?',
        'friday' => 'fri(day)?s?', 'saturday' => 'sat(urday)?s?', 'sunday' => 'sun(day)?s?',
    ];
    foreach ($pat as $d => $re) {
        if (preg_match('/\b' . $re . '\b/', $t)) {
            $days[] = $d;
        }
    }
    if (preg_match('/week\s*-?ends?/', $t)) {
        array_push($days, 'saturday', 'sunday');
    }
    if (preg_match('/week\s*-?days?|mon(day)?\s*(-|to)\s*fri(day)?/', $t)) {
        array_push($days, 'monday', 'tuesday', 'wednesday', 'thursday', 'friday');
    }
    if (!$days && preg_match('/\b(any|all|flexible|anytime|any time)\b/', $t)) {
        $days = SUGGEST_DAYS;
    }
    $days = array_values(array_intersect(SUGGEST_DAYS, array_unique($days)));

    $windows = [];
    $words = [];
    if (preg_match('/morning/', $t)) {
        $windows[] = [0, 12 * 60];
        $words[] = 'morning';
    }
    if (preg_match('/afternoon|lunch/', $t)) {
        $windows[] = [12 * 60, 17 * 60 + 30];
        $words[] = 'afternoon';
    }
    if (preg_match('/after\s*-?school/', $t)) {
        $windows[] = [15 * 60 + 15, 19 * 60];
        $words[] = 'after school';
    }
    if (preg_match('/evening|night|after work/', $t)) {
        $windows[] = [17 * 60, 22 * 60];
        $words[] = 'evening';
    }
    // Explicit times, e.g. "4.30", "5:45pm", "10am": anything within half an hour counts.
    if (preg_match_all('/(?<![\d£.])(\d{1,2})(?:[.:](\d{2}))?\s*(am|pm)\b|(?<![\d£.])(\d{1,2})[.:](\d{2})(?!\d)/', $t, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $h = (int) ($x[1] !== '' ? $x[1] : $x[4]);
            $mi = (int) ($x[1] !== '' ? ($x[2] ?? 0) : $x[5]);
            $ap = $x[3] ?? '';
            if ($h > 23 || $mi > 59) {
                continue;
            }
            if ($ap === 'pm' && $h < 12) {
                $h += 12;
            } elseif ($ap === '' && $h >= 1 && $h <= 7) {
                $h += 12;
            }
            $at = $h * 60 + $mi;
            $windows[] = [$at - 30, $at + 30];
            $words[] = sib_time_label($at);
        }
    }
    return ['days' => $days, 'windows' => $windows, 'time_words' => array_values(array_unique($words))];
}

/** What the family told us about days/times: latest website enquiry first, then the enquiry note. */
function enquiry_preferences(int $familyId): array
{
    $raw = null;
    $when = null;
    $source = '';
    foreach (Db::all('SELECT received_at, payload FROM web_enquiries WHERE family_id = ? ORDER BY id DESC LIMIT 5', [$familyId]) as $w) {
        $p = json_decode((string) $w['payload'], true) ?: [];
        $bits = [];
        foreach ($p as $k => $v) {
            $k = (string) $k;
            if (preg_match('/day|time|avail|prefer|session/i', $k) && !preg_match('/dob|birth|camp|stamp|submit|key/i', $k)) {
                $bits[] = is_array($v) ? implode(', ', array_map('strval', $v)) : (string) $v;
            }
        }
        $txt = trim(implode(' · ', array_filter(array_map('trim', $bits))));
        if ($txt !== '') {
            $raw = $txt;
            $when = $w['received_at'];
            $source = 'website form';
            break;
        }
    }
    if ($raw === null) {
        $n = Db::one(
            "SELECT body, created_at FROM notes WHERE related_type = 'family' AND related_id = ? AND body LIKE '%Available days:%' ORDER BY id DESC LIMIT 1",
            [$familyId]
        );
        if ($n && preg_match('/Available days:\s*(.+)/i', (string) $n['body'], $m)) {
            $raw = trim($m[1]);
            $when = $n['created_at'];
            $source = 'enquiry note';
        }
    }
    return suggest_parse_prefs((string) $raw) + ['raw' => $raw, 'when' => $when, 'source' => $source];
}

/** Live and next-term classes with their day, start time and spaces (cached per request). */
function suggest_class_pool(): array
{
    static $pool = null;
    if ($pool !== null) {
        return $pool;
    }
    $pool = [];
    $rows = Db::all(
        "SELECT p.id, p.name, p.day_of_week, p.status, p.capacity, p.price,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
            (SELECT ROUND(AVG(TIMESTAMPDIFF(MONTH, c.date_of_birth, CURDATE())) / 12, 1)
               FROM enrolments e JOIN children c ON c.id = e.child_id
              WHERE e.programme_id = p.id AND e.status = 'active' AND c.date_of_birth IS NOT NULL) AS avg_age
         FROM programmes p
         WHERE p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending') AND p.name NOT LIKE '%holding credit%'"
    );
    foreach ($rows as $c) {
        $day = strtolower(trim((string) $c['day_of_week']));
        if (!in_array($day, SUGGEST_DAYS, true)) {
            $day = '';
            foreach (SUGGEST_DAYS as $d) {
                if (stripos($c['name'], $d) !== false) {
                    $day = $d;
                    break;
                }
            }
        }
        if ($day === '') {
            continue;
        }
        $c['day'] = $day;
        $c['spaces'] = $c['capacity'] ? (int) $c['capacity'] - (int) $c['enrolled'] : null;
        if ($c['spaces'] !== null && $c['spaces'] <= 0) {
            continue; // never suggest a full class
        }
        $c['min'] = sib_minutes($c['name']);
        $c['time'] = sib_time_label($c['min']);
        $pool[] = $c;
    }
    return $pool;
}

/**
 * Best classes for one child. Days limit the list (none = any day); times and how close the class's
 * average age is to the child's rank it. Falls back to the age group either side if nothing fits.
 */
function suggest_classes(int $age, array $prefs, int $limit = 5, ?float $exact = null): array
{
    $exact ??= $age + 0.5;
    $days = $prefs['days'] ?? [];
    $windows = $prefs['windows'] ?? [];
    $pick = function (bool $wide) use ($age, $days, $windows, $exact) {
        $groups = sib_groups_for_age($age, $wide);
        $out = [];
        foreach (suggest_class_pool() as $c) {
            if ($days && !in_array($c['day'], $days, true)) {
                continue;
            }
            if ($c['avg_age'] !== null) {
                // Go on the ages of the children actually in the class: within 18 months (2 years when widening)
                if (abs((float) $c['avg_age'] - $exact) > ($wide ? 2.0 : (defined('CLASS_AGE_MAX_GAP') ? CLASS_AGE_MAX_GAP : 1.5))) {
                    continue;
                }
            } else {
                // No ages known for the class: fall back to the age-group code in its name
                $name = strtoupper($c['name']);
                $ok = false;
                foreach ($groups as $w) {
                    if (preg_match('/(?<![A-Z])' . $w . '/', $name)) {
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    continue;
                }
            }
            $c['time_ok'] = null;
            if ($windows && $c['min'] !== null) {
                $c['time_ok'] = false;
                foreach ($windows as [$a, $b]) {
                    if ($c['min'] >= $a && $c['min'] <= $b) {
                        $c['time_ok'] = true;
                        break;
                    }
                }
            }
            $c['near'] = $wide;
            $c['age_gap'] = $c['avg_age'] !== null ? abs((float) $c['avg_age'] - $exact) : 3.0;
            $out[] = $c;
        }
        return $out;
    };
    $list = $pick(false);
    if (!$list) {
        $list = $pick(true);
    }
    usort($list, fn($a, $b) => [
        $a['time_ok'] === false ? 1 : 0, $a['status'] === 'live' ? 0 : 1, round($a['age_gap']), -((int) ($a['spaces'] ?? 0)), array_search($a['day'], SUGGEST_DAYS, true), $a['min'] ?? 9999,
    ] <=> [
        $b['time_ok'] === false ? 1 : 0, $b['status'] === 'live' ? 0 : 1, round($b['age_gap']), -((int) ($b['spaces'] ?? 0)), array_search($b['day'], SUGGEST_DAYS, true), $b['min'] ?? 9999,
    ]);
    return array_slice($list, 0, $limit);
}

/** Suggestions for a family's children who aren't in a class yet (used on the family page and the matches list). */
function family_class_suggestions(int $familyId, int $limit = 5): ?array
{
    $kids = Db::all(
        "SELECT c.id, c.first_name, c.date_of_birth FROM children c
         WHERE c.family_id = ? AND c.date_of_birth IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                           WHERE e.child_id = c.id AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class')
         ORDER BY c.date_of_birth",
        [$familyId]
    );
    if (!$kids) {
        return null;
    }
    $prefs = enquiry_preferences($familyId);
    foreach ($kids as $i => $k) {
        // Group by school-year age (age on 31 August), compare with classmates by exact age
        $kids[$i]['age'] = function_exists('bk_school_age') ? bk_school_age((string) $k['date_of_birth']) : (int) (new DateTime($k['date_of_birth']))->diff(new DateTime('today'))->y;
        $kids[$i]['age_exact'] = function_exists('bk_age_exact') ? bk_age_exact((string) $k['date_of_birth']) : $kids[$i]['age'] + 0.5;
        if ($kids[$i]['age'] < 2 || $kids[$i]['age'] > 17) {
            unset($kids[$i]);
            continue;
        }
        $kids[$i]['groups'] = sib_groups_for_age($kids[$i]['age'], false);
        $kids[$i]['classes'] = suggest_classes($kids[$i]['age'], $prefs, $limit, $kids[$i]['age_exact']);
    }
    if (!$kids) {
        return null;
    }
    $q = 'family=' . $familyId . '&term=both';
    foreach ($prefs['days'] as $d) {
        $q .= '&days%5B%5D=' . $d;
    }
    return ['kids' => array_values($kids), 'prefs' => $prefs, 'finder_url' => '/classes/siblings?' . $q];
}

/** GET /enquiries/matches — every new enquiry with the classes that suit them. */
function enquiries_matches(): void
{
    Auth::require();
    $only = input('only') === 'days';
    $families = Db::all(
        "SELECT f.id, f.name, f.phone, f.email, f.membership_status, f.created_at, f.hot_lead
         FROM families f
         WHERE f.kind = 'parent' AND (f.membership_status LIKE 'New Enquiry%' OR f.hot_lead = 1)
         ORDER BY f.created_at DESC, f.id DESC LIMIT 200"
    );
    $rows = [];
    foreach ($families as $f) {
        $s = family_class_suggestions((int) $f['id'], 3);
        if (!$s || ($only && !$s['prefs']['days'])) {
            continue;
        }
        $rows[] = $f + ['s' => $s];
    }
    render('enquiries/matches', compact('rows', 'only') + ['title' => 'Classes for new enquiries']);
}
