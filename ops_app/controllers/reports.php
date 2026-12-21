<?php
declare(strict_types=1);

/**
 * Unpaid invoices, split so real arrears stand out:
 *  - not_paid:   nothing paid yet
 *  - no_dd:      part paid, but the family has no live Direct Debit to collect the rest
 *  - instalment: part paid with a live Direct Debit — the next instalment is expected
 */
const UNPAID_GROUPS = [
    'chase' => 'Needs chasing',
    'not_paid' => 'Not paid',
    'no_dd' => 'Part paid, no live Direct Debit',
    'instalment' => 'Awaiting next instalment (Direct Debit)',
];

function unpaid_group_sql(): string
{
    // A new Direct Debit invoice waiting for its first collection isn't arrears yet.
    return "CASE WHEN i.status = 'not_paid' AND i.method = 'DIRECT_DEBIT' AND COALESCE(f.dd_status, '') = 'DD'
                      AND i.issued_on >= CURDATE() - INTERVAL 35 DAY THEN 'instalment'
                 WHEN i.status = 'not_paid' THEN 'not_paid'
                 WHEN COALESCE(f.dd_status, '') = 'DD' THEN 'instalment'
                 ELSE 'no_dd' END";
}

function unpaid_summary(): array
{
    $g = unpaid_group_sql();
    $out = ['not_paid' => ['n' => 0, 'owed' => 0.0], 'no_dd' => ['n' => 0, 'owed' => 0.0], 'instalment' => ['n' => 0, 'owed' => 0.0]];
    foreach (Db::all(
        "SELECT $g AS grp, COUNT(*) AS n, COALESCE(SUM(i.total - i.paid_amount), 0) AS owed
         FROM invoices i LEFT JOIN families f ON f.id = i.family_id
         WHERE i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0
         GROUP BY grp"
    ) as $r) {
        $out[$r['grp']] = ['n' => (int) $r['n'], 'owed' => (float) $r['owed']];
    }
    $out['chase'] = [
        'n' => $out['not_paid']['n'] + $out['no_dd']['n'],
        'owed' => $out['not_paid']['owed'] + $out['no_dd']['owed'],
    ];
    return $out;
}

function report_unpaid(): void
{
    Auth::require();
    $group = (string) input('group', 'chase');
    if (!isset(UNPAID_GROUPS[$group]) || ($group === 'instalment' && !Auth::canSeeFinance())) {
        $group = 'chase';
    }
    $q = (string) input('q', '');
    $g = unpaid_group_sql();
    $where = ["i.status IN ('not_paid','part_paid')", 'i.total - i.paid_amount > 0'];
    $params = [];
    $where[] = $group === 'chase' ? "$g IN ('not_paid','no_dd')" : "$g = ?";
    if ($group !== 'chase') {
        $params[] = $group;
    }
    if ($q !== '') {
        $where[] = '(f.name LIKE ? OR p.name LIKE ? OR i.notes LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
    }
    $order = $group === 'instalment' ? 'p.name, f.name' : '(i.total - i.paid_amount) DESC, i.issued_on';
    $rows = Db::all(
        "SELECT i.*, $g AS grp, f.name AS family, f.phone, f.dd_status, COALESCE(p.name, i.notes) AS programme,
                DATEDIFF(CURDATE(), i.issued_on) AS age_days
         FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE " . implode(' AND ', $where) . " ORDER BY $order LIMIT 1000",
        $params
    );
    $summary = unpaid_summary();
    render('reports/unpaid', compact('rows', 'group', 'q', 'summary') + ['groups' => UNPAID_GROUPS, 'title' => 'Unpaid invoices']);
}

/** Children in live classes who missed their last N marked sessions. */
function report_attendance(): void
{
    Auth::require();
    $n = min(6, max(1, (int) input('missed', 2)));
    $rows = Db::all(
        "SELECT p.id AS programme_id, p.name AS programme, c.id AS child_id, c.first_name, c.last_name,
                f.id AS family_id, f.name AS family, f.phone,
                GROUP_CONCAT(a.attended ORDER BY s.session_date DESC SEPARATOR '') AS recent,
                MAX(CASE WHEN a.attended = 1 THEN s.session_date END) AS last_present
         FROM programmes p
         JOIN enrolments e ON e.programme_id = p.id AND e.status = 'active'
         JOIN children c ON c.id = e.child_id
         LEFT JOIN families f ON f.id = c.family_id
         JOIN sessions s ON s.programme_id = p.id
         LEFT JOIN attendance a ON a.session_id = s.id AND a.child_id = c.id
         WHERE p.status = 'live' AND p.archived = 0
         GROUP BY p.id, c.id
         ORDER BY p.name, c.first_name"
    );
    $flagged = array_values(array_filter($rows, function ($r) use ($n) {
        $recent = (string) $r['recent'];
        return strlen($recent) >= $n && substr($recent, 0, $n) === str_repeat('0', $n);
    }));
    render('reports/attendance', ['rows' => $flagged, 'n' => $n, 'title' => 'Attendance alerts']);
}

function report_lapsed(): void
{
    Auth::require();
    $since = (string) input('since', date('Y-m-d', strtotime('-6 months')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
        $since = date('Y-m-d', strtotime('-6 months'));
    }
    $rows = Db::all(
        "SELECT f.id, f.name, f.email, f.phone, f.membership_status,
                MAX(p.ends_on) AS last_class_end,
                (SELECT p2.name FROM enrolments e2 JOIN programmes p2 ON p2.id = e2.programme_id
                  WHERE e2.family_id = f.id ORDER BY p2.ends_on DESC LIMIT 1) AS last_class,
                (SELECT MAX(called_at) FROM calls cl WHERE cl.family_id = f.id) AS last_call
         FROM families f
         LEFT JOIN enrolments e ON e.family_id = f.id
         LEFT JOIN programmes p ON p.id = e.programme_id
         WHERE f.membership_status LIKE 'Lapsed%'
         GROUP BY f.id
         HAVING last_class_end IS NULL OR last_class_end >= ?
         ORDER BY last_class_end DESC LIMIT 500",
        [$since]
    );
    render('reports/lapsed', compact('rows', 'since') + ['title' => 'Lapsed members']);
}
