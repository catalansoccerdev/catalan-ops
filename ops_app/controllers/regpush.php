<?php
declare(strict_types=1);

/*
 * Missing-register push (6 Nov 2026). From 9:30am, any class from yesterday that still has no register
 * gets one push to its lead coach on the rota (or, with no lead, everyone on that class). Once per class
 * per date (push_log kind 'reg<class id>'). Runs from cron/coach_push.php via coach_push_run().
 */

const REGPUSH_FROM = '09:30';
const REGPUSH_UNTIL = '20:00';

/** Short class name for a phone: "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI" -> "M1. 4.30 Monday". */
function regpush_short_name(string $name): string
{
    $s = trim(preg_replace('/\s*\(.*$/', '', $name));
    return $s !== '' ? $s : $name;
}

/** Missing registers from yesterday with who to tell. Returns [date, class_id, class_name, staff => [[id, name]]]. */
function regpush_due(?int $now = null): array
{
    $now = $now ?? time();
    $hm = date('H:i', $now);
    if ($hm < REGPUSH_FROM || $hm >= REGPUSH_UNTIL) {
        return [];
    }
    $date = date('Y-m-d', strtotime('-1 day', $now));
    $due = [];
    foreach (creg_classes_on($date) as $c) {
        if ($c['state'] !== 'todo' || (int) $c['enrolled'] === 0) {
            continue;
        }
        $rows = Db::all(
            "SELECT r.staff_id, r.role, s.name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
             LEFT JOIN rota_weeks w ON w.week_start = r.week_start
             WHERE r.programme_id = ? AND r.shift_date = ? AND r.status = 'planned'
               AND (w.status IS NULL OR w.status <> 'draft')
             ORDER BY (r.role = 'lead') DESC, r.id",
            [(int) $c['id'], $date]
        );
        $leads = array_values(array_filter($rows, fn($r) => $r['role'] === 'lead'));
        $who = $leads ?: $rows;
        $staff = [];
        foreach ($who as $r) {
            $staff[(int) $r['staff_id']] = ['id' => (int) $r['staff_id'], 'name' => (string) $r['name']];
        }
        if ($staff) {
            $due[] = ['date' => $date, 'class_id' => (int) $c['id'], 'class_name' => (string) $c['name'], 'staff' => array_values($staff)];
        }
    }
    return $due;
}

function regpush_message(array $d, array $st): array
{
    $first = explode(' ', trim($st['name']))[0];
    $cls = regpush_short_name($d['class_name']);
    return [
        'title' => 'Register missing',
        'body' => "Morning $first, yesterday's register for $cls hasn't been done. Tap to fill it in now.",
        'url' => '/coach/registers/' . $d['class_id'] . '?date=' . $d['date'],
        'tag' => 'reg-' . $d['class_id'] . '-' . $d['date'],
    ];
}

/** Send any due missing-register pushes. Returns log lines. */
function regpush_run(?int $now = null): array
{
    coach_push_ready();
    $sent = [];
    foreach (regpush_due($now) as $d) {
        $kind = 'reg' . $d['class_id'];
        foreach ($d['staff'] as $st) {
            if (Db::one('SELECT id FROM push_log WHERE staff_id = ? AND shift_date = ? AND kind = ?', [$st['id'], $d['date'], $kind])) {
                continue;
            }
            if (coach_push_count($st['id']) === 0) {
                continue;
            }
            $n = coach_push_send_staff($st['id'], regpush_message($d, $st), 10 * 3600);
            Db::run('INSERT IGNORE INTO push_log (staff_id, shift_date, kind, sent_at, devices) VALUES (?,?,?,NOW(),?)',
                [$st['id'], $d['date'], $kind, $n]);
            $sent[] = $st['name'] . ' ' . $d['date'] . ' register ' . regpush_short_name($d['class_name']) . " ($n)";
        }
    }
    return $sent;
}
