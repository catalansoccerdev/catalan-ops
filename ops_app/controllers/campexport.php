<?php
declare(strict_types=1);

/*
 * Camp day export (21 Dec 2026, Matt): GET /camps/register/export?day=YYYY-MM-DD downloads that day's booked children
 * as a CSV for preparing the register: first name, surname, age on the day, member at classes (Yes/No).
 * Member = same rule as the register (camp member, or an active place in a live or upcoming class). Cancelled days left out.
 */
function camps_register_export(): void
{
    Auth::require();
    $day = (string) input('day', date('Y-m-d'));
    if (!valid_date($day)) {
        $day = date('Y-m-d');
    }
    $rows = Db::all(
        "SELECT c.first_name, c.last_name, c.date_of_birth, c.camp_member,
            EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children cm ON cm.id = e.child_id
                    WHERE (cm.id = c.id OR cm.family_id = c.family_id) AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class')
            OR EXISTS (SELECT 1 FROM children cf WHERE cf.family_id = c.family_id AND cf.camp_member = 1) AS in_class
         FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.day = ? AND b.cancelled = 0
         ORDER BY c.last_name, c.first_name",
        [$day]
    );
    audit('camp_register_exported', 'camp_day', 0, ['day' => $day, 'rows' => count($rows)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="camp-register-' . $day . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents properly
    fputcsv($out, ['First name', 'Surname', 'Age', 'Member at classes']);
    foreach ($rows as $r) {
        $age = function_exists('camp_age') ? camp_age($r['date_of_birth'], $day) : null;
        $member = !empty($r['camp_member']) || !empty($r['in_class']);
        fputcsv($out, [trim((string) $r['first_name']), trim((string) $r['last_name']), $age === null ? '' : (string) $age, $member ? 'Yes' : 'No']);
    }
    fclose($out);
    exit;
}
