<?php
declare(strict_types=1);

/*
 * Coach requests waiting for the office (21 Dec 2026, Ops improvement list: "pending-item badges"). Coaches ask for
 * 1-1s and holidays and offer to cover gaps from the coach area; until now these only showed on their own pages.
 *  - a count on the 1-1s tab (1-1 requests) and the Staffing tab (holiday requests + cover offers) in the menu
 *  - a "Coach requests waiting" panel for staff dashboards and a tile on the full dashboard
 * Read straight from the tables (one2one_requests, leave_requests, rota_offers); a table that doesn't exist yet counts 0.
 */

/** ['o2o' => n, 'leave' => n, 'cover' => n]: 1-1 requests and holiday requests not decided yet, cover offers for shifts still to come. */
function coach_pending(): array
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $q = function (string $sql): int {
        try {
            return (int) Db::value($sql);
        } catch (Throwable $e) {
            return 0;
        }
    };
    return $c = [
        'o2o' => $q("SELECT COUNT(*) FROM one2one_requests WHERE status = 'pending'"),
        'leave' => $q("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'"),
        'cover' => $q("SELECT COUNT(*) FROM rota_offers WHERE status = 'offered' AND shift_date >= CURDATE()"),
    ];
}

/** The little red count for a menu tab ('' when nothing is waiting). */
function coach_nav_count(int $n, string $what): string
{
    return $n > 0 ? ' <span class="mx-navcount" title="' . e($n . ' ' . $what . ' waiting') . '">' . $n . '</span>' : '';
}

/** Where to go for the oldest kind of request waiting. */
function coach_pending_link(array $c): string
{
    return $c['o2o'] ? '/one2one' : ($c['leave'] ? '/staff/leave' : '/rota');
}

/** In words: "2 1-1 requests · 1 holiday request · 3 cover offers". */
function coach_pending_words(array $c): string
{
    $p = [];
    foreach (['o2o' => ['1-1 request', '1-1 requests'], 'leave' => ['holiday request', 'holiday requests'], 'cover' => ['cover offer', 'cover offers']] as $k => [$one, $many]) {
        if ($c[$k]) {
            $p[] = $c[$k] . ' ' . ($c[$k] === 1 ? $one : $many);
        }
    }
    return implode(' · ', $p);
}

/** Dashboard panel: every request waiting, oldest first within each kind. */
function dash_panel_coach_requests(): array
{
    $rows = [];
    $all = function (string $sql): array {
        try {
            return Db::all($sql);
        } catch (Throwable $e) {
            return [];
        }
    };
    foreach ($all("SELECT r.id, r.session_date, r.start_time, r.child_name, r.created_at, s.name AS coach FROM one2one_requests r
        LEFT JOIN staff s ON s.id = r.staff_id WHERE r.status = 'pending' ORDER BY r.created_at LIMIT 30") as $r) {
        $rows[] = ['kind' => '1-1', 'coach' => $r['coach'], 'href' => '/one2one', 'asked' => $r['created_at'],
            'what' => '1-1' . ($r['child_name'] ? ' with ' . $r['child_name'] : '') . ', ' . fdate($r['session_date'], 'D j M') . ' ' . time_label($r['start_time'])];
    }
    foreach ($all("SELECT r.id, r.starts_on, r.ends_on, r.short_notice, r.shifts_affected, r.created_at, s.name AS coach FROM leave_requests r
        LEFT JOIN staff s ON s.id = r.staff_id WHERE r.status = 'pending' ORDER BY r.created_at LIMIT 30") as $r) {
        $dates = $r['starts_on'] === $r['ends_on'] ? fdate($r['starts_on'], 'D j M') : fdate($r['starts_on'], 'j M') . '–' . fdate($r['ends_on'], 'j M');
        $rows[] = ['kind' => 'Holiday', 'coach' => $r['coach'], 'href' => '/staff/leave', 'asked' => $r['created_at'],
            'what' => 'Off ' . $dates . ((int) $r['shifts_affected'] ? ', ' . (int) $r['shifts_affected'] . ' shift' . ((int) $r['shifts_affected'] === 1 ? '' : 's') : '') . ($r['short_notice'] ? ' (short notice)' : '')];
    }
    foreach ($all("SELECT o.id, o.shift_date, o.start_time, o.pitch, o.role, o.created_at, s.name AS coach, p.name AS class FROM rota_offers o
        LEFT JOIN staff s ON s.id = o.staff_id LEFT JOIN programmes p ON p.id = o.programme_id
        WHERE o.status = 'offered' AND o.shift_date >= CURDATE() ORDER BY o.shift_date, o.start_time LIMIT 30") as $r) {
        $mon = date('Y-m-d', strtotime($r['shift_date'] . (date('N', strtotime($r['shift_date'])) == 1 ? '' : ' last monday')));
        $rows[] = ['kind' => 'Cover', 'coach' => $r['coach'], 'href' => '/rota?w=' . $mon, 'asked' => $r['created_at'],
            'what' => 'Can cover ' . fdate($r['shift_date'], 'D j M') . ' ' . time_label($r['start_time']) . ($r['pitch'] !== '' ? ' P' . $r['pitch'] : '') . ' as ' . ($r['role'] === 'lead' ? 'lead' : 'assistant')];
    }
    return ['rows' => $rows, 'total' => count($rows), 'counts' => coach_pending()];
}
