<?php
declare(strict_types=1);

/*
 * Coach 1-1 requests (18 Dec 2026, Matt): coaches add a 1-1 from their coach area (personal PIN), e.g. one a parent
 * booked with them directly, or one they've done that never got onto the grid. It is NOT a 1-1 yet: it shows on the
 * 1-1 schedule as a coach request until the office approves it. Approve opens the normal booking form filled in (the
 * office sets cost and coach pay); booking it raises the invoice and coach pay as usual and marks the request approved.
 * Decline needs a reason. The coach sees the answer on their page (and a push if reminders are on).
 *   GET  /coach/one2one                  form + their requests (?q= finds the customer)
 *   POST /coach/one2one                  send a request
 *   POST /coach/one2one/{id}/withdraw    withdraw a pending request
 *   GET  /one2one/requests/{id}/approve  office: booking form (or find the customer first)
 *   POST /one2one/requests/{id}/decline  office
 */

function o2oreq_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS one2one_requests (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        family_id INT UNSIGNED NULL,
        child_id INT UNSIGNED NULL,
        child_name VARCHAR(120) NULL,
        parent_name VARCHAR(120) NULL,
        parent_phone VARCHAR(40) NULL,
        session_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NULL,
        note VARCHAR(500) NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        session_id INT UNSIGNED NULL,
        decision_note VARCHAR(255) NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_o2or_status (status, session_date),
        INDEX idx_o2or_staff (staff_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function o2oreq_who(array $r): string
{
    $c = trim((string) ($r['c_first'] ?? '') . ' ' . (string) ($r['c_last'] ?? ''));
    return $c !== '' ? $c : (trim((string) ($r['child_name'] ?? '')) ?: 'Child not named');
}

function o2oreq_coach(): array
{
    sesscat_coach_require();
    o2oreq_table();
    if (function_exists('o2o_ready')) {
        o2o_ready();
    }
    $me = coach_me();
    if (!$me) {
        redirect('/coach/me');
    }
    return $me;
}

/** Children matching a name (child or parent), for the coach to pick. Kept short on purpose. */
function o2oreq_search(string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 3) {
        return [];
    }
    $like = '%' . $q . '%';
    return Db::all(
        "SELECT c.id AS child_id, c.first_name, c.last_name, f.id AS family_id, f.name AS family
         FROM children c JOIN families f ON f.id = c.family_id
         WHERE CONCAT(c.first_name, ' ', c.last_name) LIKE ? OR f.name LIKE ?
         ORDER BY c.first_name, c.last_name LIMIT 10",
        [$like, $like]
    );
}

function o2oreq_notify(array $r, string $title, string $body): void
{
    if (function_exists('coach_push_send_staff')) {
        try {
            coach_push_send_staff((int) $r['staff_id'], ['title' => $title, 'body' => $body, 'url' => '/coach/one2one', 'tag' => 'o2oreq-' . $r['id']], 7 * 86400);
        } catch (Throwable $e) {
        }
    }
}

/** GET /coach/one2one */
function coach_o2o_page(): void
{
    $me = o2oreq_coach();
    $q = mb_substr(trim((string) input('q', '')), 0, 80);
    $requests = Db::all(
        "SELECT r.*, c.first_name AS c_first, c.last_name AS c_last, f.name AS family FROM one2one_requests r
         LEFT JOIN children c ON c.id = r.child_id LEFT JOIN families f ON f.id = r.family_id
         WHERE r.staff_id = ? ORDER BY r.created_at DESC LIMIT 30",
        [(int) $me['id']]
    );
    render('sessioncat/coach_one2one', [
        'me' => $me, 'q' => $q, 'matches' => o2oreq_search($q), 'requests' => $requests,
        'title' => 'Add a 1-1', 'coachTab' => 'me',
    ], 'layout/coach');
}

/** POST /coach/one2one */
function coach_o2o_submit(): void
{
    $me = o2oreq_coach();
    $back = '/coach/one2one';
    $txt = fn (string $k, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) input($k, ''))), 0, $max);
    $date = (string) input('session_date', '');
    $start = o2o_time((string) input('start_time', ''));
    $end = o2o_time((string) input('end_time', ''));
    $childName = $txt('child_name', 120);
    $parentName = $txt('parent_name', 120);
    $phone = $txt('parent_phone', 40);
    $note = $txt('note', 500);
    $familyId = null;
    $childId = null;
    if (preg_match('/^(\d+):(\d+)$/', (string) input('child', ''), $m)
        && Db::one('SELECT id FROM children WHERE id = ? AND family_id = ?', [(int) $m[2], (int) $m[1]])) {
        $familyId = (int) $m[1];
        $childId = (int) $m[2];
    }
    if (!o2o_date_ok($date)) {
        flash('Pick the date of the 1-1.', 'bad');
        redirect($back);
    }
    if ($date < date('Y-m-d', strtotime('-90 days')) || $date > date('Y-m-d', strtotime('+90 days'))) {
        flash('That date is too far away. Speak to the office about it.', 'bad');
        redirect($back);
    }
    if (!$start) {
        flash('Enter the start time.', 'bad');
        redirect($back);
    }
    if ($end && $end <= $start) {
        flash('The end time must be after the start time.', 'bad');
        redirect($back);
    }
    if (!$end) {
        $end = date('H:i:s', strtotime("2000-01-01 $start +1 hour"));
    }
    if (!$childId && (mb_strlen($childName) < 2 || ($parentName === '' && $phone === ''))) {
        flash('Pick the child from the search, or type the child\'s name and the parent\'s name or phone.', 'bad');
        redirect($back);
    }
    $staffId = (int) $me['id'];
    if (Db::value("SELECT id FROM one2one_sessions WHERE staff_id = ? AND session_date = ? AND start_time = ? AND status = 'booked'", [$staffId, $date, $start])) {
        flash('There\'s already a 1-1 on the grid for you at that time on ' . fdate($date, 'D j M') . ', so there\'s nothing to add. If it\'s for a different child, speak to the office.', 'warn');
        redirect($back);
    }
    if (Db::value("SELECT id FROM one2one_requests WHERE staff_id = ? AND session_date = ? AND start_time = ? AND status IN ('pending','approved')", [$staffId, $date, $start])) {
        flash('You\'ve already sent this one. Withdraw it first if you need to change it.', 'bad');
        redirect($back);
    }
    $id = Db::insert('one2one_requests', [
        'staff_id' => $staffId, 'family_id' => $familyId, 'child_id' => $childId,
        'child_name' => $childId ? null : $childName, 'parent_name' => $childId ? null : ($parentName ?: null), 'parent_phone' => $childId ? null : ($phone ?: null),
        'session_date' => $date, 'start_time' => $start, 'end_time' => $end, 'note' => $note ?: null,
    ]);
    audit('one2one_requested', 'staff', $staffId, ['request_id' => $id, 'date' => $date, 'family_id' => $familyId]);
    flash('Sent to the office for ' . fdate($date, 'D j M') . '. It is NOT approved yet: it goes on your shifts and pay once the office has checked it.', 'ok');
    redirect($back);
}

/** POST /coach/one2one/{id}/withdraw */
function coach_o2o_withdraw(int $id): void
{
    $me = o2oreq_coach();
    $n = Db::run("UPDATE one2one_requests SET status = 'withdrawn', decided_at = NOW() WHERE id = ? AND staff_id = ? AND status = 'pending'", [$id, (int) $me['id']])->rowCount();
    flash($n ? 'Request withdrawn.' : 'That request has already been answered. Speak to the office to change it.', $n ? 'ok' : 'bad');
    redirect('/coach/one2one');
}

/** Pending requests for the 1-1 schedule, with any 1-1 already on the grid for that coach and day. */
function o2oreq_pending(): array
{
    o2oreq_table();
    $rows = Db::all(
        "SELECT r.*, s.name AS staff_name, c.first_name AS c_first, c.last_name AS c_last, f.name AS family
         FROM one2one_requests r JOIN staff s ON s.id = r.staff_id LEFT JOIN children c ON c.id = r.child_id
         LEFT JOIN families f ON f.id = r.family_id
         WHERE r.status = 'pending' ORDER BY r.session_date, r.start_time"
    );
    foreach ($rows as &$r) {
        $r['who'] = o2oreq_who($r);
        $r['clash'] = Db::one(
            "SELECT o.id, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child
             FROM one2one_sessions o LEFT JOIN children c ON c.id = o.child_id
             WHERE o.staff_id = ? AND o.session_date = ? AND o.status = 'booked' AND (o.start_time = ? OR (o.child_id IS NOT NULL AND o.child_id = ?)) LIMIT 1",
            [(int) $r['staff_id'], $r['session_date'], $r['start_time'], (int) ($r['child_id'] ?? 0)]
        );
    }
    unset($r);
    return $rows;
}

function o2oreq_pending_count(): int
{
    o2oreq_table();
    return (int) Db::value("SELECT COUNT(*) FROM one2one_requests WHERE status = 'pending'");
}

/** GET /one2one/requests/{id}/approve */
function o2oreq_approve(int $id): void
{
    Auth::require();
    o2oreq_table();
    $r = Db::one('SELECT * FROM one2one_requests WHERE id = ?', [$id]) ?? not_found();
    if ($r['status'] !== 'pending') {
        flash('That request has already been answered.', 'warn');
        redirect('/one2one');
    }
    if ($r['family_id']) {
        redirect('/families/' . (int) $r['family_id'] . '/one2one/new?' . http_build_query(['req' => $id]));
    }
    redirect('/one2one/book?' . http_build_query(['req' => $id, 'date' => $r['session_date'], 'q' => (string) ($r['parent_name'] ?: $r['child_name'])]));
}

/** Booking form defaults from a request (office approving it). */
function o2oreq_prefill(array $o, int $reqId): array
{
    if ($reqId <= 0) {
        return $o;
    }
    o2oreq_table();
    $r = Db::one("SELECT r.*, s.name AS staff_name FROM one2one_requests r JOIN staff s ON s.id = r.staff_id WHERE r.id = ? AND r.status = 'pending'", [$reqId]);
    if (!$r) {
        return $o;
    }
    $o['staff_id'] = $r['staff_id'];
    $o['session_date'] = $r['session_date'];
    $o['start_time'] = $r['start_time'];
    $o['end_time'] = $r['end_time'];
    if ($r['child_id']) {
        $o['child_id'] = $r['child_id'];
    }
    $slot = o2o_slot_for((int) $r['staff_id'], (string) $r['session_date'], (string) $r['start_time']);
    $last = Db::one("SELECT price, coach_pay FROM one2one_sessions WHERE staff_id = ? AND status = 'booked' ORDER BY session_date DESC, id DESC LIMIT 1", [(int) $r['staff_id']]);
    if ($slot) {
        $o['price'] = $slot['price'];
        $o['coach_pay'] = $slot['coach_pay'] ?? ($last['coach_pay'] ?? $o['coach_pay']);
    } elseif ($last) {
        $o['coach_pay'] = $last['coach_pay'];
    }
    $o['note'] = mb_substr('Added by ' . $r['staff_name'] . ' (coach request)' . ($r['note'] ? ': ' . $r['note'] : ''), 0, 255);
    return $o;
}

/** After the office books it: mark the request approved and tell the coach. */
function o2oreq_mark_booked(int $reqId, int $sessionId): void
{
    if ($reqId <= 0 || $sessionId <= 0) {
        return;
    }
    o2oreq_table();
    $r = Db::one("SELECT * FROM one2one_requests WHERE id = ? AND status = 'pending'", [$reqId]);
    $s = Db::one('SELECT family_id, child_id, session_date, start_time FROM one2one_sessions WHERE id = ?', [$sessionId]);
    if (!$r || !$s) {
        return;
    }
    Db::run("UPDATE one2one_requests SET status = 'approved', session_id = ?, family_id = ?, child_id = COALESCE(?, child_id), decided_by = ?, decided_at = NOW() WHERE id = ?",
        [$sessionId, (int) $s['family_id'], $s['child_id'], Auth::id(), $reqId]);
    audit('one2one_request_approved', 'staff', (int) $r['staff_id'], ['request_id' => $reqId, 'session_id' => $sessionId]);
    o2oreq_notify($r, '1-1 approved', 'Your 1-1 on ' . fdate((string) $s['session_date'], 'D j M') . ' is on the grid and on your pay.');
}

/** POST /one2one/requests/{id}/decline */
function o2oreq_decline(int $id): void
{
    Auth::require();
    o2oreq_table();
    $note = mb_substr(trim((string) input('decision_note', '')), 0, 255);
    if (mb_strlen($note) < 3) {
        flash('Add a reason so the coach knows why.', 'bad');
        redirect('/one2one#coach-requests');
    }
    $r = Db::one('SELECT * FROM one2one_requests WHERE id = ?', [$id]) ?? not_found();
    $n = Db::run("UPDATE one2one_requests SET status = 'declined', decision_note = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'",
        [$note, Auth::id(), $id])->rowCount();
    if ($n) {
        audit('one2one_request_declined', 'staff', (int) $r['staff_id'], ['request_id' => $id, 'note' => $note]);
        o2oreq_notify($r, '1-1 not approved', 'Your 1-1 on ' . fdate((string) $r['session_date'], 'D j M') . ': ' . $note);
    }
    flash($n ? 'Request declined. The coach will see your reason.' : 'That request has already been answered.', $n ? 'ok' : 'warn');
    redirect('/one2one#coach-requests');
}
