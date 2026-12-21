<?php
declare(strict_types=1);

/*
 * Holiday requests from coaches (5 Nov 2026).
 * Coaches ask for time off from the coach area (their personal PIN). Requests are NOT automatic: the office
 * approves or declines them on Staffing > Holidays & sickness. Requests should come at least a month before the
 * shift; later ones are allowed but flagged "short notice". Approving books the time off (staff_leave) and can
 * mark their rota sessions absent. The coach sees the answer on the page (and gets a push if reminders are on).
 *   GET  /coach/holiday                     form + their requests
 *   POST /coach/holiday                     send a request
 *   POST /coach/holiday/{id}/withdraw       withdraw a pending request
 *   POST /staff/leave/requests/{id}/approve office
 *   POST /staff/leave/requests/{id}/decline office
 */

const HOLIDAY_NOTICE = '+1 month';

function leave_requests_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS leave_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        starts_on DATE NOT NULL,
        ends_on DATE NOT NULL,
        reason VARCHAR(500) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        short_notice TINYINT(1) NOT NULL DEFAULT 0,
        shifts_affected INT NOT NULL DEFAULT 0,
        decision_note VARCHAR(255) NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        leave_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lr_status (status, starts_on),
        INDEX idx_lr_staff (staff_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** The date a request must start on or after to count as a month's notice. */
function holiday_notice_date(): string
{
    return date('Y-m-d', strtotime(HOLIDAY_NOTICE));
}

/** Class sessions and camp days this coach is on between two dates. */
function holiday_shifts(int $staffId, string $from, string $to): array
{
    if (function_exists('coach_day_shifts_between')) {
        return coach_day_shifts_between($staffId, $from, $to);
    }
    return Db::all("SELECT * FROM rota_shifts WHERE staff_id = ? AND status = 'planned' AND shift_date BETWEEN ? AND ?", [$staffId, $from, $to]);
}

function holiday_dates_label(array $r): string
{
    return $r['starts_on'] === $r['ends_on'] ? fdate($r['starts_on'], 'D j M Y') : fdate($r['starts_on'], 'D j M') . ' – ' . fdate($r['ends_on'], 'D j M Y');
}

/** Pending requests waiting for the office (for the Staffing tab badge). */
function leave_requests_pending_count(): int
{
    leave_requests_table();
    return (int) Db::value("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'");
}

/** GET /coach/holiday */
function coach_holiday_page(): void
{
    sesscat_coach_require();
    leave_requests_table();
    $me = coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    $requests = Db::all('SELECT * FROM leave_requests WHERE staff_id = ? ORDER BY starts_on >= CURDATE() DESC, starts_on DESC LIMIT 30', [(int) $me['id']]);
    render('sessioncat/coach_holiday', [
        'me' => $me, 'requests' => $requests, 'noticeDate' => holiday_notice_date(),
        'title' => 'Request time off', 'coachTab' => 'me',
    ], 'layout/coach');
}

/** POST /coach/holiday */
function coach_holiday_submit(): void
{
    sesscat_coach_require();
    leave_requests_table();
    $me = coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    $start = (string) input('starts_on', '');
    $end = (string) input('ends_on', '') ?: $start;
    $reason = mb_substr(trim(preg_replace('/\s+/', ' ', (string) input('reason', ''))), 0, 500);
    if (!valid_date($start) || !valid_date($end)) {
        flash('Pick the day you want off.', 'bad');
        redirect('/coach/holiday');
    }
    if ($end < $start) {
        [$start, $end] = [$end, $start];
    }
    if ($start < date('Y-m-d')) {
        flash("You can't request time off for a day that's already gone. Tell the office directly.", 'bad');
        redirect('/coach/holiday');
    }
    if (leave_days($start, $end) > 62) {
        flash('That is more than two months. Please speak to the office about long breaks.', 'bad');
        redirect('/coach/holiday');
    }
    if (mb_strlen($reason) < 3) {
        flash('Add a reason for the request.', 'bad');
        redirect('/coach/holiday');
    }
    $dupe = Db::value("SELECT id FROM leave_requests WHERE staff_id = ? AND status IN ('pending','approved') AND starts_on <= ? AND ends_on >= ?", [(int) $me['id'], $end, $start]);
    if ($dupe) {
        flash('You already have a request covering some of those dates. Withdraw it first if you need to change it.', 'bad');
        redirect('/coach/holiday');
    }
    $short = $start < holiday_notice_date() ? 1 : 0;
    $shifts = count(holiday_shifts((int) $me['id'], $start, $end));
    $id = Db::insert('leave_requests', [
        'staff_id' => (int) $me['id'], 'starts_on' => $start, 'ends_on' => $end, 'reason' => $reason,
        'short_notice' => $short, 'shifts_affected' => $shifts,
    ]);
    audit('leave_requested', 'staff', (int) $me['id'], ['request_id' => $id, 'from' => $start, 'to' => $end, 'short_notice' => $short, 'shifts' => $shifts]);
    flash('Request sent for ' . holiday_dates_label(['starts_on' => $start, 'ends_on' => $end]) . '. It is NOT approved yet: you are still on the rota until the office accepts it.'
        . ($short ? ' This is less than a month before the date, so it may not be possible to cover.' : ''), $short ? 'warn' : 'ok');
    redirect('/coach/holiday');
}

/** POST /coach/holiday/{id}/withdraw */
function coach_holiday_withdraw(int $id): void
{
    sesscat_coach_require();
    leave_requests_table();
    $me = coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    $n = Db::run("UPDATE leave_requests SET status = 'withdrawn', decided_at = NOW() WHERE id = ? AND staff_id = ? AND status = 'pending'", [$id, (int) $me['id']])->rowCount();
    if ($n) {
        audit('leave_request_withdrawn', 'staff', (int) $me['id'], ['request_id' => $id]);
    }
    flash($n ? 'Request withdrawn.' : 'That request has already been answered. Speak to the office to change it.', $n ? 'ok' : 'bad');
    redirect('/coach/holiday');
}

/** Requests for the office page: pending first, then the last few answered. */
function leave_requests_for_office(): array
{
    leave_requests_table();
    $pending = Db::all(
        "SELECT r.*, s.name AS staff_name FROM leave_requests r JOIN staff s ON s.id = r.staff_id
         WHERE r.status = 'pending' ORDER BY r.starts_on, r.created_at"
    );
    foreach ($pending as &$r) {
        $r['shifts'] = holiday_shifts((int) $r['staff_id'], $r['starts_on'], $r['ends_on']);
    }
    unset($r);
    $recent = Db::all(
        "SELECT r.*, s.name AS staff_name, u.name AS decided_by_name FROM leave_requests r JOIN staff s ON s.id = r.staff_id
         LEFT JOIN users u ON u.id = r.decided_by
         WHERE r.status <> 'pending' AND r.decided_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY r.decided_at DESC LIMIT 15"
    );
    return [$pending, $recent];
}

function leave_request_notify(array $r, string $title, string $body): void
{
    if (function_exists('coach_push_send_staff')) {
        try {
            coach_push_send_staff((int) $r['staff_id'], ['title' => $title, 'body' => $body, 'url' => '/coach/holiday', 'tag' => 'holiday-' . $r['id']], 7 * 86400);
        } catch (Throwable $ex) {
            error_log('holiday push: ' . $ex->getMessage());
        }
    }
}

/** POST /staff/leave/requests/{id}/approve */
function staff_leave_request_approve(int $id): void
{
    Auth::requireAdmin();
    leave_requests_table();
    $r = Db::one("SELECT r.*, s.name AS staff_name FROM leave_requests r JOIN staff s ON s.id = r.staff_id WHERE r.id = ?", [$id]) ?? not_found();
    if ($r['status'] !== 'pending') {
        flash('That request has already been answered.', 'bad');
        redirect('/staff/leave');
    }
    $note = mb_substr(trim((string) input('decision_note', '')), 0, 255) ?: null;
    $leaveId = Db::insert('staff_leave', [
        'staff_id' => (int) $r['staff_id'], 'starts_on' => $r['starts_on'], 'ends_on' => $r['ends_on'], 'kind' => 'holiday',
        'note' => mb_substr('Requested by coach: ' . $r['reason'], 0, 255), 'created_by' => Auth::id(),
    ]);
    $marked = 0;
    if (input('mark_absent') === '1') {
        $marked = Db::run("UPDATE rota_shifts SET status = 'absent', note = TRIM(CONCAT(COALESCE(note, ''), ' Holiday (approved)')) WHERE staff_id = ? AND status = 'planned' AND shift_date BETWEEN ? AND ?",
            [(int) $r['staff_id'], $r['starts_on'], $r['ends_on']])->rowCount();
    }
    Db::run("UPDATE leave_requests SET status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ?, leave_id = ? WHERE id = ?", [Auth::id(), $note, $leaveId, $id]);
    audit('leave_request_approved', 'staff', (int) $r['staff_id'], ['request_id' => $id, 'leave_id' => $leaveId, 'marked_absent' => $marked]);
    leave_request_notify($r, 'Time off approved', 'Your request for ' . holiday_dates_label($r) . ' has been approved.' . ($note ? ' ' . $note : ''));
    $camp = count(array_filter(holiday_shifts((int) $r['staff_id'], $r['starts_on'], $r['ends_on']), fn($s) => ($s['src'] ?? '') === 'camp'));
    flash($r['staff_name'] . "'s time off approved for " . holiday_dates_label($r) . '.'
        . ($marked ? " $marked rota " . ($marked === 1 ? 'session' : 'sessions') . ' marked absent: find cover on the rota.' : '')
        . ($camp ? " They're also on $camp camp " . ($camp === 1 ? 'day' : 'days') . ': change the camp staffing grid.' : ''), $marked || $camp ? 'warn' : 'ok');
    redirect('/staff/leave');
}

/** POST /staff/leave/requests/{id}/decline */
function staff_leave_request_decline(int $id): void
{
    Auth::requireAdmin();
    leave_requests_table();
    $r = Db::one("SELECT r.*, s.name AS staff_name FROM leave_requests r JOIN staff s ON s.id = r.staff_id WHERE r.id = ?", [$id]) ?? not_found();
    if ($r['status'] !== 'pending') {
        flash('That request has already been answered.', 'bad');
        redirect('/staff/leave');
    }
    $note = mb_substr(trim((string) input('decision_note', '')), 0, 255) ?: null;
    Db::run("UPDATE leave_requests SET status = 'declined', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?", [Auth::id(), $note, $id]);
    audit('leave_request_declined', 'staff', (int) $r['staff_id'], ['request_id' => $id]);
    leave_request_notify($r, 'Time off not approved', 'Your request for ' . holiday_dates_label($r) . " hasn't been approved, so you're still on the rota." . ($note ? ' ' . $note : ''));
    flash($r['staff_name'] . "'s request for " . holiday_dates_label($r) . ' declined. They stay on the rota.');
    redirect('/staff/leave');
}
