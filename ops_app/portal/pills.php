<?php
declare(strict_types=1);

/*
 * Payment pills (25 Nov 2026, parent portal stage 1).
 *
 * One pill per payment in a child's plan for the term, on each class invoice: green once that payment is covered,
 * grey while it's still to come, red when a payment has failed and we're chasing it. Parents never see amounts.
 *
 *   Full term = 1 pill, Split payment = 2 (the half-term amount, then the rest), Pay in 3 = 3 (£65, £65, the rest),
 *   Monthly = 4 (the rest first, then £45 a month). Annual and cash payers: 1 pill.
 *
 * A pill turns green from the invoice's paid amount against the plan's instalments (not by counting payments),
 * so lump sums, part payments and the £10 online booking fee all count. A part-term invoice (a child who joined
 * mid-term) is split across the pills in proportion to the class's full price.
 *
 * The plan comes from the family's payment references (Ops tags with a kind): "Full term payer" (kind full),
 * "3-way split" (kind split, Option 3), an RC day tag / card toggle / Recurring Card status (monthly by card),
 * ANNUAL or CASH; everyone else is on the Split plan (the DD run takes the half-term amount first).
 * Due dates come from each term's payment dates (setting pay_dates, edited on Ops > Admin > Payment dates);
 * Monthly uses the family's own RC day.
 *
 * Shared by Ops (PHP 8.3, controllers/pills.php) and the parent portal on the main site (PHP 7.4, portal/app.php),
 * so this file must stay PHP 7.4-compatible: no match, no nullsafe ?->, no str_starts_with, no mixed types.
 */

const PILLS_PLANS = [
    'full' => 'Full term',
    'split' => 'Split payment',
    'pay3' => 'Pay in 3',
    'monthly' => 'Monthly',
    'annual' => 'Annual',
    'cash' => 'Cash',
];
const PILLS_ORDINALS = ['1st', '2nd', '3rd', '4th', '5th', '6th'];

/*
 * Payment dates from the 26/27 calendar (catalansoccer.com/documents/catalan-calendar-2027.pdf), used until
 * staff save their own on Ops > Admin > Payment dates. Keyed by the first day of the term.
 *   renewal = 1st payment (full term, split and Pay in 3 all start here); split2 = Split 2nd payment;
 *   pay3_2 / pay3_3 = Pay in 3 2nd and 3rd payments (the end of the two months after renewal).
 */
const PILLS_DEFAULT_DATES = [
    '2026-09-01' => ['renewal' => '', 'split2' => '2026-09-30', 'pay3_2' => '', 'pay3_3' => ''],
    '2027-01-01' => ['renewal' => '2026-12-18', 'split2' => '2027-01-29', 'pay3_2' => '2027-01-31', 'pay3_3' => '2027-02-28'],
    '2027-04-01' => ['renewal' => '2027-03-26', 'split2' => '2027-05-28', 'pay3_2' => '2027-04-30', 'pay3_3' => '2027-05-31'],
    '2027-09-01' => ['renewal' => '2027-07-23', 'split2' => '', 'pay3_2' => '', 'pay3_3' => ''],
];

function pills_q(PDO $db, string $sql, array $p = []): PDOStatement
{
    $st = $db->prepare($sql);
    $st->execute($p);
    return $st;
}

function pills_setting(PDO $db, string $k, string $default = ''): string
{
    $v = pills_q($db, 'SELECT v FROM settings WHERE k = ?', [$k])->fetchColumn();
    return $v === false || $v === null || $v === '' ? $default : (string) $v;
}

/** The term a date falls in, as Ops counts terms: [first day, last day, label]. Same as term_range() in Ops. */
function pills_term(string $date): array
{
    $y = (int) substr($date, 0, 4);
    $m = (int) substr($date, 5, 2);
    if ($m <= 3) {
        return ["$y-01-01", "$y-03-31", "Jan–Mar $y"];
    }
    if ($m <= 8) {
        return ["$y-04-01", "$y-08-31", "Apr–Jul $y"];
    }
    return ["$y-09-01", "$y-12-31", "Sep–Dec $y"];
}

function pills_next_term(string $termStart): array
{
    return pills_term(date('Y-m-d', strtotime(pills_term($termStart)[1] . ' +1 day')));
}

/** The term a class belongs to: the term in its name, e.g. "(Jan-Mar 2027)", or else its start date plus a week (as Ops). */
function pills_class_term(string $startsOn, string $name): array
{
    if (preg_match('/\(?\s*\b(Jan|Apr|Sept?)\s*[-–]\s*(Mar|Jul|Dec)\s*(\d{4}|\d{2})\b/iu', $name, $m)) {
        $y = (int) $m[3];
        if ($y < 100) {
            $y += 2000;
        }
        $mons = ['jan' => '01', 'apr' => '04', 'sep' => '09', 'sept' => '09'];
        $mon = isset($mons[strtolower($m[1])]) ? $mons[strtolower($m[1])] : '09';
        return pills_term(sprintf('%04d-%s-15', $y, $mon));
    }
    return pills_term(date('Y-m-d', strtotime(($startsOn !== '' ? $startsOn : date('Y-m-d')) . ' +7 days')));
}

/** A real weekly class ("M1. 4.30 Monday …"), not a list like Lapsed Members, Paid Lapse or New Members. */
function pills_is_real_class(string $name): bool
{
    return (bool) preg_match('/^\s*[A-Za-z]{1,3}\d+\s*\./', $name) && !preg_match('/laps|new\s*member/i', $name);
}

/** Instalment amounts (settings, editable on Ops > Admin > Payment dates). */
function pills_amounts(PDO $db): array
{
    return [
        'half' => (float) pills_setting($db, 'pills_half', '95'),
        'pay3' => (float) pills_setting($db, 'pills_pay3', '65'),
        'monthly' => (float) pills_setting($db, 'pills_monthly', '45'),
    ];
}

/** Each term's payment dates: saved ones over the calendar defaults. */
function pills_dates(PDO $db): array
{
    $dates = PILLS_DEFAULT_DATES;
    $saved = json_decode(pills_setting($db, 'pay_dates', '{}'), true);
    if (is_array($saved)) {
        foreach ($saved as $term => $d) {
            if (is_array($d) && preg_match('/^\d{4}-\d{2}-01$/', (string) $term)) {
                $dates[$term] = array_merge(['renewal' => '', 'split2' => '', 'pay3_2' => '', 'pay3_3' => ''], array_intersect_key($d, ['renewal' => 1, 'split2' => 1, 'pay3_2' => 1, 'pay3_3' => 1]));
            }
        }
    }
    ksort($dates);
    return $dates;
}

/** "RC 1/m" → 1, "RC 28/m" → 28 (same as rc_day() in Ops). */
function pills_rc_day(string $tag): ?int
{
    if (preg_match('#^\s*RC(?![a-z]).*?(\d{1,2})\s*/\s*m#i', $tag, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 31) {
        return (int) $m[1];
    }
    return null;
}

/**
 * A family's payment plan from its payment references: ['key' => plan, 'rc_day' => day|null, 'declined' => bool].
 * Precedence: full term, Pay in 3, annual, monthly card, cash, then the default Split plan.
 */
function pills_plan(PDO $db, int $familyId): array
{
    $f = pills_q($db, 'SELECT pays_card, membership_status FROM families WHERE id = ?', [$familyId])->fetch(PDO::FETCH_ASSOC);
    $tags = pills_q(
        $db,
        "SELECT t.name, t.kind FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = ?",
        [$familyId]
    )->fetchAll(PDO::FETCH_ASSOC);
    $has = ['full' => false, 'pay3' => false, 'annual' => false, 'monthly' => false, 'cash' => false];
    $rcDay = null;
    $declined = false;
    foreach ($tags as $t) {
        $name = trim((string) $t['name']);
        $kind = (string) $t['kind'];
        if (preg_match('/^CARD\s+DECLINED$/i', $name)) {
            $declined = true;
        }
        if ($kind === 'full' || preg_match('/^(FULL\s*TERM(\s*PAYER)?|FTP)$/i', $name) || preg_match('/^TERMLY\s+R[CT]\b/i', $name)) {
            $has['full'] = true;
        } elseif ($kind === 'split' || preg_match('/^(OPT\w*\s*3|3-way split)$/i', $name)) {
            $has['pay3'] = true;
        } elseif (preg_match('/\bANNUAL\b/i', $name)) {
            $has['annual'] = true;
        } elseif ($kind === 'rc' || preg_match('/^RC\b/i', $name)) {
            $has['monthly'] = true;
            $d = pills_rc_day($name);
            if ($d !== null && $rcDay === null) {
                $rcDay = $d;
            }
        } elseif (preg_match('/\bCASH\b/i', $name)) {
            $has['cash'] = true;
        }
    }
    if ($f && (!empty($f['pays_card']) || stripos((string) $f['membership_status'], 'recurring card') !== false)) {
        $has['monthly'] = true;
    }
    $key = 'split';
    foreach (['full', 'pay3', 'annual', 'monthly', 'cash'] as $k) {
        if ($has[$k]) {
            $key = $k;
            break;
        }
    }
    return ['key' => $key, 'rc_day' => $rcDay, 'declined' => $declined];
}

/** The payments a plan splits an invoice into. A part-term invoice is split in proportion to the class's full price. */
function pills_instalments(string $plan, float $total, ?float $price, array $a): array
{
    $total = round(max(0.0, $total), 2);
    $base = ($price !== null && $price > 0 && $total < $price - 0.5) ? (float) $price : $total;
    $even = function (float $sum, int $n): array {
        $each = floor($sum / $n * 100) / 100;
        $out = array_fill(0, $n, $each);
        $out[$n - 1] = round($sum - $each * ($n - 1), 2);
        return $out;
    };
    switch ($plan) {
        case 'split':
            $parts = $base > $a['half'] + 0.004 ? [$a['half'], $base - $a['half']] : [$base];
            break;
        case 'pay3':
            // 1st payment set (65), then the rest split evenly: 65 / 60 / 60 on a £185 term (Matt's renewal email, Dec 2026)
            $parts = $base > $a['pay3'] + 0.004 ? array_merge([$a['pay3']], $even($base - $a['pay3'], 2)) : $even($base, 3);
            break;
        case 'monthly':
            $parts = $base > 3 * $a['monthly'] + 0.004 ? [$base - 3 * $a['monthly'], $a['monthly'], $a['monthly'], $a['monthly']] : $even($base, 4);
            break;
        default:
            $parts = [$base];
    }
    if ($total <= 0.004) {
        return [0.0];
    }
    if (abs($base - $total) > 0.004) {
        $scaled = [];
        foreach ($parts as $p) {
            $scaled[] = round($p * $total / $base, 2);
        }
        $parts = $scaled;
    }
    $n = count($parts);
    $parts[$n - 1] = round($total - array_sum(array_slice($parts, 0, $n - 1)), 2);
    return array_map(function ($p) {
        return round((float) $p, 2);
    }, $parts);
}

/** That day in a month (Y-m), pulled back to the month's last day if it's short. */
function pills_day_in(int $day, string $month): string
{
    $last = (int) date('t', strtotime("$month-01"));
    return sprintf('%s-%02d', $month, min(max(1, $day), $last));
}

/** Due date for each pill: from the term's payment dates; Monthly uses the family's card day. */
function pills_due_dates(string $plan, string $termStart, array $dates, ?int $rcDay, int $n): array
{
    $d = isset($dates[$termStart]) ? $dates[$termStart] : ['renewal' => '', 'split2' => '', 'pay3_2' => '', 'pay3_3' => ''];
    $v = function ($k) use ($d) {
        return !empty($d[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d[$k]) ? (string) $d[$k] : null;
    };
    $out = array_fill(0, $n, null);
    if ($plan === 'split') {
        $list = [$v('renewal'), $v('split2')];
    } elseif ($plan === 'pay3') {
        $list = [$v('renewal'), $v('pay3_2'), $v('pay3_3')];
    } elseif ($plan === 'monthly') {
        // First payment in the renewal month, then each of the next three months, on the family's card day (1st if not set)
        $first = $v('renewal') ?: date('Y-m-d', strtotime($termStart . ' -1 month'));
        $list = [];
        for ($i = 0; $i < 4; $i++) {
            $list[] = pills_day_in($rcDay ?: 1, date('Y-m', strtotime(substr($first, 0, 7) . "-01 +$i month")));
        }
    } else {
        $list = [$v('renewal')];
    }
    foreach ($list as $i => $date) {
        if ($i < $n) {
            $out[$i] = $date;
        }
    }
    return $out;
}

/** Turn an invoice into its pills: [['label', 'amount', 'state' => paid|todo|failed, 'due']]. */
function pills_make(string $plan, float $total, float $paid, ?float $price, string $status, bool $failed, array $amounts, array $due): array
{
    $parts = pills_instalments($plan, $total, $price, $amounts);
    $ordinals = PILLS_ORDINALS;
    $pills = [];
    $cum = 0.0;
    $flagged = false;
    foreach ($parts as $i => $amt) {
        $cum = round($cum + $amt, 2);
        $isPaid = $status === 'paid' || $paid + 0.009 >= $cum;
        $state = $isPaid ? 'paid' : 'todo';
        if (!$isPaid && $failed && !$flagged) {
            $state = 'failed';
            $flagged = true;
        }
        $label = count($parts) === 1
            ? ($plan === 'annual' ? 'Annual' : ($isPaid ? 'Paid in full' : 'Full term'))
            : (isset($ordinals[$i]) ? $ordinals[$i] : ($i + 1) . 'th');
        $pills[] = ['label' => $label, 'amount' => $amt, 'state' => $state, 'due' => isset($due[$i]) ? $due[$i] : null];
    }
    return $pills;
}

/**
 * Every class invoice for this term and next term, with its pills, grouped by term then child.
 * Returns ['plan' => plan info, 'terms' => [term start => ['label', 'rows' => [...]]]].
 * Each row: child_id, child, class (programme name), programme_id, invoice_id, total, paid, status, plan, pills, next_due.
 */
function pills_for_family(PDO $db, int $familyId, ?string $today = null): array
{
    $today = $today ?: date('Y-m-d');
    $plan = pills_plan($db, $familyId);
    $amounts = pills_amounts($db);
    $dates = pills_dates($db);
    $cur = pills_term($today);
    $next = pills_next_term($cur[0]);
    $want = [$cur[0] => $cur, $next[0] => $next];

    $rows = pills_q(
        $db,
        "SELECT i.id, i.total, i.paid_amount, i.status, i.programme_id, p.name AS programme, p.starts_on, p.price,
                c.id AS child_id, c.first_name
         FROM invoices i
         JOIN programmes p ON p.id = i.programme_id
         LEFT JOIN enrolments e ON e.id = i.enrolment_id
         LEFT JOIN children c ON c.id = COALESCE(e.child_id,
              (SELECT e2.child_id FROM enrolments e2 JOIN children c2 ON c2.id = e2.child_id
               WHERE e2.programme_id = i.programme_id AND c2.family_id = i.family_id
               ORDER BY e2.status = 'active' DESC, e2.id LIMIT 1))
         WHERE i.family_id = ? AND i.status <> 'void' AND p.type = 'class'
           AND p.starts_on BETWEEN ? - INTERVAL 62 DAY AND ? + INTERVAL 31 DAY
         ORDER BY p.starts_on, c.first_name, i.id",
        [$familyId, $cur[0], $next[1]]
    )->fetchAll(PDO::FETCH_ASSOC);

    $failedInv = [];
    if ($rows) {
        $ids = implode(',', array_map('intval', array_column($rows, 'id')));
        foreach (pills_q($db, "SELECT DISTINCT invoice_id FROM dd_failures WHERE resolved_at IS NULL AND invoice_id IN ($ids)")->fetchAll(PDO::FETCH_COLUMN) as $iid) {
            $failedInv[(int) $iid] = true;
        }
    }

    $terms = [];
    foreach ($rows as $r) {
        if (!pills_is_real_class((string) $r['programme'])) {
            continue;
        }
        $t = pills_class_term((string) $r['starts_on'], (string) $r['programme']);
        if (!isset($want[$t[0]])) {
            continue;
        }
        $total = (float) $r['total'];
        $paid = (float) $r['paid_amount'];
        $owing = $r['status'] !== 'paid' && $paid + 0.009 < $total;
        // A failed Direct Debit on this invoice, or a declined card on the account while it's still owing
        $failed = $owing && (isset($failedInv[(int) $r['id']]) || $plan['declined']);
        $n = count(pills_instalments($plan['key'], $total, $r['price'] !== null ? (float) $r['price'] : null, $amounts));
        $due = pills_due_dates($plan['key'], $t[0], $dates, $plan['rc_day'], $n);
        $pills = pills_make($plan['key'], $total, $paid, $r['price'] !== null ? (float) $r['price'] : null, (string) $r['status'], $failed, $amounts, $due);
        $nextDue = null;
        foreach ($pills as $p) {
            if ($p['state'] !== 'paid') {
                $nextDue = $p['due'];
                break;
            }
        }
        if (!isset($terms[$t[0]])) {
            $terms[$t[0]] = ['label' => $t[2], 'start' => $t[0], 'end' => $t[1], 'rows' => []];
        }
        $terms[$t[0]]['rows'][] = [
            'child_id' => $r['child_id'] !== null ? (int) $r['child_id'] : null,
            'child' => $r['first_name'] !== null ? (string) $r['first_name'] : '',
            'class' => (string) $r['programme'],
            'programme_id' => (int) $r['programme_id'],
            'invoice_id' => (int) $r['id'],
            'total' => $total,
            'paid' => $paid,
            'status' => (string) $r['status'],
            'plan' => $plan['key'],
            'pills' => $pills,
            'next_due' => $nextDue,
        ];
    }
    ksort($terms);
    return ['plan' => $plan, 'terms' => $terms];
}

/** "Fri 29 Jan" */
function pills_short_date(?string $d): string
{
    return $d ? date('D j M', strtotime($d)) : '';
}
