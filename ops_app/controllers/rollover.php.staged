<?php
declare(strict_types=1);

/*
 * Term rollover: copy this term's classes into next term, carry the children across
 * (except anyone marked "not renewing"), and raise their invoices. Always previewed first.
 */

/**
 * The term a class belongs to (10 Nov 2026): the term in its name, e.g. "(Sep-Dec 2026)", or else its start date,
 * where a class starting in the last week before a term counts as that term (Monday 31 Aug 2026 is Sep–Dec, not Apr–Jul).
 */
function class_term_range(string $startsOn, string $name = ''): array
{
    if (preg_match('/\(?\s*\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\s*(\d{4}|\d{2})\b/iu', $name, $m)) {
        $y = (int) $m[3];
        if ($y < 100) {
            $y += 2000;
        }
        $mon = ['jan' => '01', 'apr' => '04', 'sep' => '09', 'sept' => '09'][strtolower($m[1])] ?? '09';
        return term_range(sprintf('%04d-%s-15', $y, $mon));
    }
    return term_range(date('Y-m-d', strtotime($startsOn . ' +7 days')));
}

/** Classes that belong to a term: by the term in their name, or else by start date (see class_term_range). */
function rollover_source_classes(string $from, string $to): array
{
    $rows = Db::all(
        "SELECT p.*,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active' AND e.not_renewing = 1) AS not_renewing_n
         FROM programmes p
         WHERE p.archived = 0 AND p.type = 'class' AND p.starts_on BETWEEN ? - INTERVAL 62 DAY AND ? + INTERVAL 31 DAY
         ORDER BY FIELD(p.day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), p.name",
        [$from, $to]
    );
    return array_values(array_filter($rows, fn ($p) => class_term_range((string) $p['starts_on'], (string) $p['name'])[0] === $from));
}

/** "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" → "M1. 4.30 Monday (Jan-Mar 2027) Ollie2 P1 MINI". */
/**
 * Lists that are set up again each term but start empty (10 Nov 2026): Lapsed Members, Paid Lapse, New Members,
 * Failed trial, Holding Credits, Referrals… anything that isn't a real weekly class (those start with a code like "M1." or "Su4.").
 */
function rollover_starts_empty(string $name): bool
{
    return (bool) preg_match('/laps|new\s*member/i', $name) || !preg_match('/^\s*[A-Za-z]{1,3}\d+\s*\./', $name);
}

function rollover_name(string $name, string $newLabel): string
{
    // Also repairs names that are missing a bracket, e.g. "M2. 4.30 Monday (Sep-Dec 2026 Chris P2".
    $re = '/\(?\s*\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\s*(?:\d{4}|\d{2})\b\s*\)?/iu';
    if (preg_match($re, $name)) {
        return trim(preg_replace('/\s+/', ' ', preg_replace($re, ' (' . $newLabel . ') ', $name, 1)));
    }
    // "Lapsed Members - Sep-Dec (HARD LAPSE) 2026" → "Lapsed Members - Jan-Mar (HARD LAPSE) 2027"
    $split = '/\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\b(.*?)\b(20\d{2})\b/iu';
    if (preg_match('/^(\S+)\s+(\d{4})$/', $newLabel, $nl) && preg_match($split, $name)) {
        return trim(preg_replace_callback($split, fn ($m) => $nl[1] . $m[3] . $nl[2], $name, 1));
    }
    return $name . ' (' . $newLabel . ')';
}

/** First $weekday on/after $date, or last on/before when $dir = -1. */
function snap_to_weekday(string $date, ?string $weekday, int $dir): string
{
    if (!$weekday) {
        return $date;
    }
    $t = strtotime($date);
    for ($i = 0; $i < 7 && date('l', $t) !== $weekday; $i++) {
        $t = strtotime(($dir > 0 ? '+1' : '-1') . ' day', $t);
    }
    return date('Y-m-d', $t);
}

/** Terms that currently have classes, for the "roll over from" list. */
function rollover_terms(): array
{
    $terms = [];
    foreach (Db::all("SELECT starts_on, name FROM programmes WHERE archived = 0 AND type = 'class' AND status IN ('live','pending') AND starts_on IS NOT NULL") as $r) {
        [$f, $t, $label] = class_term_range((string) $r['starts_on'], (string) $r['name']);
        $terms[$f] = $terms[$f] ?? ['from' => $f, 'to' => $t, 'label' => $label, 'n' => 0];
        $terms[$f]['n']++;
    }
    ksort($terms);
    return array_values($terms);
}

function rollover_settings(): array
{
    $terms = rollover_terms();
    $src = (string) input('source', '');
    $source = null;
    foreach ($terms as $t) {
        if ($t['from'] === $src) {
            $source = $t;
        }
    }
    if (!$source) {
        [$cf] = term_range(date('Y-m-d'));
        foreach ($terms as $t) {
            if ($t['from'] === $cf) {
                $source = $t;
            }
        }
        $source = $source ?? ($terms ? end($terms) : null);
    }
    $nextFrom = $source ? date('Y-m-d', strtotime($source['to'] . ' +1 day')) : date('Y-m-d');
    [$nf, $nt] = term_range($nextFrom);
    $start = (string) input('start', '');
    $end = (string) input('end', '');
    return [
        'terms' => $terms,
        'source' => $source,
        'start' => valid_date($start) ? $start : $nf,
        'end' => valid_date($end) ? $end : $nt,
        'issue' => valid_date((string) input('issue', '')) ? (string) input('issue') : date('Y-m-d'),
        'invoices' => input('invoices', $_SERVER['REQUEST_METHOD'] === 'POST' ? '' : '1') === '1',
    ];
}

/** Work out, class by class, what the rollover will do. */
function rollover_plan(array $s): array
{
    if (!$s['source']) {
        return [];
    }
    $label = class_term_label($s['start']);
    $plan = [];
    foreach (rollover_source_classes($s['source']['from'], $s['source']['to']) as $c) {
        $name = rollover_name($c['name'], $label);
        $existing = Db::one('SELECT * FROM programmes WHERE name = ? AND archived = 0', [$name]);
        $carry = Db::all(
            "SELECT e.id, e.child_id, e.family_id, c.first_name, c.last_name, f.dd_status,
                    (SELECT COUNT(*) FROM enrolments x WHERE x.programme_id = ? AND x.child_id = e.child_id AND x.status = 'active') AS already
             FROM enrolments e JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = COALESCE(e.family_id, c.family_id)
             WHERE e.programme_id = ? AND e.status = 'active' AND e.not_renewing = 0 AND e.trial = 0",
            [$existing['id'] ?? 0, $c['id']]
        );
        $plan[] = [
            'source' => $c,
            'name' => $name,
            'existing' => $existing,
            'starts_on' => snap_to_weekday($s['start'], $c['day_of_week'], 1),
            'ends_on' => snap_to_weekday($s['end'], $c['day_of_week'], -1),
            'carry' => $carry,
            'carry_n' => count(array_filter($carry, fn($k) => !$k['already'])),
            'default_on' => (int) $c['enrolled'] > 0 || (bool) preg_match('/\bP\d/', $c['name']),
            'start_empty' => rollover_starts_empty((string) $c['name']),
        ];
    }
    return $plan;
}

function rollover_page(): void
{
    Auth::requireAdmin();
    $s = rollover_settings();
    $plan = input('preview') === '1' ? rollover_plan($s) : null;
    render('classes/rollover', compact('s', 'plan') + ['title' => 'Roll over to next term', 'done' => null]);
}

function rollover_run(): void
{
    Auth::requireAdmin();
    if (!Auth::canSeeFinance() && input('invoices') === '1') {
        // Raising a whole term of invoices is a finance job.
        flash('Only people with full finance access can raise the term\'s invoices.', 'bad');
        redirect('/classes/rollover');
    }
    $s = rollover_settings();
    if (!$s['source'] || $s['end'] <= $s['start']) {
        flash('Check the term dates.', 'bad');
        redirect('/classes/rollover');
    }
    $picked = array_map('intval', (array) ($_POST['include'] ?? []));
    $prices = (array) ($_POST['price'] ?? []);
    // Classes that start next term empty: their children aren't moved (the box in Moving ticked = moved)
    $carryForm = (string) input('carry_form', '') === '1';
    $carryPicked = array_map('intval', (array) ($_POST['carry'] ?? []));
    $plan = rollover_plan($s);
    $done = ['classes_new' => 0, 'classes_existing' => 0, 'children' => 0, 'invoices' => 0, 'invoice_total' => 0.0, 'skipped' => 0, 'empty' => 0];

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        foreach ($plan as $p) {
            $src = $p['source'];
            if (!in_array((int) $src['id'], $picked, true)) {
                continue;
            }
            $price = array_key_exists($src['id'], $prices) ? parse_money($prices[$src['id']]) : ($src['price'] === null ? null : (float) $src['price']);
            if ($p['existing']) {
                $targetId = (int) $p['existing']['id'];
                $price = $p['existing']['price'] === null ? $price : (float) $p['existing']['price'];
                $done['classes_existing']++;
            } else {
                // New Members is only for tracking (12 Nov 2026): never a class customers see, book or pay for
                $isNm = (bool) preg_match('/^\s*new\s*member/i', (string) $p['name']);
                $targetId = Db::insert('programmes', [
                    'name' => $p['name'], 'type' => 'class', 'status' => $isNm ? 'complete' : 'pending', 'day_of_week' => $src['day_of_week'],
                    'age_band' => $src['age_band'], 'starts_on' => $p['starts_on'], 'ends_on' => $p['ends_on'],
                    'capacity' => $src['capacity'], 'price' => $isNm ? null : $price, 'updated_at' => date('Y-m-d H:i:s'),
                ]);
                audit('class_created', 'programme', $targetId, ['name' => $p['name'], 'rolled_from' => (int) $src['id']]);
                $done['classes_new']++;
            }
            if ($carryForm ? !in_array((int) $src['id'], $carryPicked, true) : !empty($p['start_empty'])) {
                $done['empty']++;
                continue;
            }
            foreach ($p['carry'] as $k) {
                $prev = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$targetId, $k['child_id']]);
                if ($prev && $prev['status'] === 'active') {
                    $done['skipped']++;
                    continue;
                }
                if ($prev) {
                    Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, joined_on = ? WHERE id = ?", [$p['starts_on'], $prev['id']]);
                    $enrolmentId = (int) $prev['id'];
                } else {
                    $enrolmentId = Db::insert('enrolments', ['programme_id' => $targetId, 'child_id' => $k['child_id'],
                        'family_id' => $k['family_id'], 'status' => 'active', 'joined_on' => $p['starts_on']]);
                }
                $done['children']++;
                $hasInvoice = Db::value("SELECT COUNT(*) FROM invoices WHERE enrolment_id = ? AND status <> 'void'", [$enrolmentId]);
                if ($s['invoices'] && $price !== null && $price > 0 && $k['family_id'] && !$hasInvoice) {
                    invoice_create(['family_id' => $k['family_id'], 'programme_id' => $targetId, 'enrolment_id' => $enrolmentId,
                        'description' => null, 'total' => $price, 'method' => $k['dd_status'] === 'DD' ? 'DIRECT_DEBIT' : null,
                        'issued_on' => $s['issue'], 'notes' => null]);
                    $done['invoices']++;
                    $done['invoice_total'] += $price;
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('term_rollover', null, null, ['from' => $s['source']['label'], 'start' => $s['start'], 'end' => $s['end']] + $done);
    render('classes/rollover', ['s' => $s, 'plan' => null, 'done' => $done, 'title' => 'Roll over to next term']);
}
