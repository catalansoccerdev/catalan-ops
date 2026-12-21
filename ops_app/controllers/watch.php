<?php
declare(strict_types=1);

/*
 * Dashboard lists carried over from 6B: upcoming birthdays, kit waiting to be collected,
 * and children who have missed their last few sessions in a row.
 */

const BIRTHDAY_DAYS = 14;
const ABSENCE_RUN = 2;

/** Children in a live class with a birthday in the next two weeks. */
function upcoming_birthdays(int $days = BIRTHDAY_DAYS): array
{
    $rows = Db::all(
        "SELECT c.id, c.first_name, c.last_name, c.date_of_birth, c.family_id,
            MIN(p.name) AS class_name
         FROM children c
         JOIN enrolments e ON e.child_id = c.id AND e.status = 'active'
         JOIN programmes p ON p.id = e.programme_id AND p.status = 'live' AND p.archived = 0
         WHERE c.date_of_birth IS NOT NULL
         GROUP BY c.id, c.first_name, c.last_name, c.date_of_birth, c.family_id"
    );
    $today = new DateTime('today');
    $out = [];
    foreach ($rows as $r) {
        $dob = new DateTime($r['date_of_birth']);
        $next = DateTime::createFromFormat('!Y-m-d', $today->format('Y') . '-' . $dob->format('m-d'))
            ?: DateTime::createFromFormat('!Y-m-d', $today->format('Y') . '-03-01'); // 29 Feb in a non-leap year
        if ($next < $today) {
            $next->modify('+1 year');
        }
        $in = (int) $today->diff($next)->days;
        if ($in <= $days) {
            $r['next'] = $next->format('Y-m-d');
            $r['in_days'] = $in;
            $r['turning'] = (int) $next->format('Y') - (int) $dob->format('Y');
            $out[] = $r;
        }
    }
    usort($out, fn($a, $b) => [$a['in_days'], $a['first_name']] <=> [$b['in_days'], $b['first_name']]);
    return $out;
}

/** Kit marked ready that hasn't been collected yet. */
function kit_to_collect(int $limit = 12): array
{
    return Db::all(
        "SELECT o.id, o.family_id, o.size, o.quantity, o.ready_at, o.paid, p.name AS product, f.name AS family, c.first_name
         FROM kit_orders o JOIN products p ON p.id = o.product_id
         LEFT JOIN families f ON f.id = o.family_id LEFT JOIN children c ON c.id = o.child_id
         WHERE o.status = 'ready' ORDER BY o.ready_at LIMIT $limit"
    );
}

/**
 * Children in a live class whose most recent marked sessions in that class were all absences.
 * Each row has 'missed' (how many in a row) and 'last_here' (last date they came).
 */
function repeat_absences(int $run = ABSENCE_RUN): array
{
    $rows = Db::all(
        "SELECT c.id AS child_id, c.first_name, c.last_name, c.family_id, f.name AS family, f.phone,
            p.id AS programme_id, p.name AS class_name,
            (SELECT GROUP_CONCAT(a.attended ORDER BY s.session_date DESC SEPARATOR '')
               FROM attendance a JOIN sessions s ON s.id = a.session_id
               WHERE s.programme_id = p.id AND a.child_id = c.id AND a.attended IS NOT NULL) AS seq,
            (SELECT MAX(s.session_date) FROM attendance a JOIN sessions s ON s.id = a.session_id
               WHERE s.programme_id = p.id AND a.child_id = c.id AND a.attended = 1) AS last_here
         FROM enrolments e
         JOIN programmes p ON p.id = e.programme_id AND p.status = 'live' AND p.archived = 0
         JOIN children c ON c.id = e.child_id
         LEFT JOIN families f ON f.id = c.family_id
         WHERE e.status = 'active'"
    );
    $out = [];
    foreach ($rows as $r) {
        $seq = (string) $r['seq'];
        $missed = strlen($seq) - strlen(ltrim($seq, '0'));
        if ($missed >= $run) {
            $r['missed'] = $missed;
            $out[] = $r;
        }
    }
    usort($out, fn($a, $b) => $b['missed'] <=> $a['missed'] ?: strcmp($a['first_name'], $b['first_name']));
    return $out;
}
