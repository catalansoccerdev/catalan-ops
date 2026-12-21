<?php
declare(strict_types=1);

/*
 * Rota part 3 (29 Oct 2026):
 *  - build several weeks ahead, publish several weeks
 *  - minimum staffing: every session needs a lead and an assistant; "OK as one coach" tick-offs (that date, or every week for a class)
 *  - coach cover offers: coaches see the gaps on published weeks and offer to cover; the office accepts or declines
 */

function rota3_tables(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS rota_one_ok (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        shift_date DATE NULL,
        start_time TIME NULL,
        pitch VARCHAR(10) NOT NULL DEFAULT '',
        programme_id INT UNSIGNED NULL,
        every_week TINYINT(1) NOT NULL DEFAULT 0,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_one_ok_date (shift_date),
        INDEX idx_one_ok_prog (programme_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS rota_offers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        shift_date DATE NOT NULL,
        start_time TIME NOT NULL,
        pitch VARCHAR(10) NOT NULL DEFAULT '',
        programme_id INT UNSIGNED NULL,
        role VARCHAR(10) NOT NULL,
        staff_id INT UNSIGNED NOT NULL,
        note VARCHAR(255) NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'offered',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        decided_at DATETIME NULL,
        decided_by INT UNSIGNED NULL,
        INDEX idx_offers_slot (shift_date, start_time, pitch),
        INDEX idx_offers_staff (staff_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/* ---------- Building and publishing several weeks ---------- */

/** Status of the next weeks: [week_start => ['status' => draft|published|null, 'shifts' => n]] */
function rota_weeks_ahead(string $from, int $n = 6): array
{
    rotaplus_tables();
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $w = date('Y-m-d', strtotime("$from +" . (7 * $i) . ' days'));
        $out[$w] = ['status' => rota_week_status($w), 'shifts' => (int) Db::value('SELECT COUNT(*) FROM rota_shifts WHERE week_start = ?', [$w])];
    }
    return $out;
}

/** POST /rota/build-ahead — build N weeks from w (fills in missing classes, keeps what's there). */
function rota_build_ahead(): void
{
    Auth::requireAdmin();
    rotaplus_tables();
    $from = week_monday((string) input('w', date('Y-m-d')));
    $n = max(1, min(8, (int) input('n', 5)));
    $lines = [];
    $totalAdded = 0;
    for ($i = 0; $i < $n; $i++) {
        $w = date('Y-m-d', strtotime("$from +" . (7 * $i) . ' days'));
        if (rota_week_status($w) === 'published') { // never touch a week coaches can already see
            $lines[] = fdate($w, 'j M') . ': skipped (already published)';
            continue;
        }
        [$added, $cover, $noLead] = rota_build_core($w);
        $totalAdded += $added;
        $lines[] = fdate($w, 'j M') . ": $added added" . ($cover ? ", $cover need cover" : '') . ($noLead ? ', ' . count($noLead) . ' no lead' : '');
    }
    audit('rota.build_ahead', null, null, ['from' => $from, 'weeks' => $n, 'added' => $totalAdded]);
    flash("Built $n weeks (drafts until you publish). " . implode(' · ', $lines));
    redirect('/rota?w=' . $from);
}

/** POST /rota/publish-ahead — publish N weeks from w (only weeks that have been built). */
function rota_publish_ahead(): void
{
    Auth::requireAdmin();
    rotaplus_tables();
    $from = week_monday((string) input('w', date('Y-m-d')));
    $n = max(1, min(8, (int) input('n', 5)));
    $done = [];
    for ($i = 0; $i < $n; $i++) {
        $w = date('Y-m-d', strtotime("$from +" . (7 * $i) . ' days'));
        if (!(int) Db::value('SELECT COUNT(*) FROM rota_shifts WHERE week_start = ?', [$w])) {
            continue;
        }
        Db::run("INSERT INTO rota_weeks (week_start, status, published_at, published_by) VALUES (?, 'published', NOW(), ?)
                 ON DUPLICATE KEY UPDATE status = 'published', published_at = NOW(), published_by = VALUES(published_by)", [$w, Auth::id()]);
        $done[] = fdate($w, 'j M');
    }
    audit('rota.publish_ahead', null, null, ['from' => $from, 'weeks' => $done]);
    flash($done ? 'Published to coaches: w/c ' . implode(', ', $done) . '.' : 'Nothing to publish: build the weeks first.', $done ? 'ok' : 'bad');
    redirect('/rota?w=' . $from);
}

/* ---------- Minimum staffing: a lead and an assistant on every session ---------- */

/** OK-as-one-coach tick-offs that apply to a week: ['date' => ["Y-m-d|H:i|pitch" => id], 'class' => [programme_id => id]] */
function rota_one_ok_map(string $week): array
{
    rota3_tables();
    $end = date('Y-m-d', strtotime("$week +6 days"));
    $out = ['date' => [], 'class' => []];
    foreach (Db::all('SELECT * FROM rota_one_ok WHERE (every_week = 0 AND shift_date BETWEEN ? AND ?) OR every_week = 1', [$week, $end]) as $r) {
        if ((int) $r['every_week'] === 1 && $r['programme_id']) {
            $out['class'][(int) $r['programme_id']] = (int) $r['id'];
        } elseif ($r['shift_date']) {
            $out['date'][$r['shift_date'] . '|' . substr((string) $r['start_time'], 0, 5) . '|' . $r['pitch']] = (int) $r['id'];
        }
    }
    return $out;
}

/**
 * What a session is short of: 'lead' (no lead), 'assistant' (lead but no assistant and not ticked off), or null.
 * $lead / $assistant are the planned people (absent ones don't count).
 */
function rota_short_of(int $leads, int $assistants, string $date, string $time, string $pitch, ?int $programmeId, array $okMap): ?string
{
    if ($leads === 0) {
        return 'lead';
    }
    if ($assistants > 0) {
        return null;
    }
    if (isset($okMap['date'][$date . '|' . substr($time, 0, 5) . '|' . $pitch]) || ($programmeId && isset($okMap['class'][$programmeId]))) {
        return null;
    }
    return 'assistant';
}

/** The tick-off that covers this session, if any: ['id' => .., 'every_week' => bool] */
function rota_one_ok_for(string $date, string $time, string $pitch, ?int $programmeId, array $okMap): ?array
{
    $k = $date . '|' . substr($time, 0, 5) . '|' . $pitch;
    if (isset($okMap['date'][$k])) {
        return ['id' => $okMap['date'][$k], 'every_week' => false];
    }
    if ($programmeId && isset($okMap['class'][$programmeId])) {
        return ['id' => $okMap['class'][$programmeId], 'every_week' => true];
    }
    return null;
}

/** POST /rota/one-ok — act = date | class | undo */
function rota_one_ok(): void
{
    Auth::requireAdmin();
    rota3_tables();
    $act = (string) input('act', '');
    $date = (string) input('date', '');
    $time = (string) input('time', '');
    $pitch = mb_substr(preg_replace('/[^0-9A-Za-z]/', '', (string) input('pitch', '')), 0, 10);
    $pid = (int) input('programme_id', 0) ?: null;
    $back = '/rota?w=' . (valid_date($date) ? week_monday($date) : week_monday(date('Y-m-d'))) . (valid_date($date) ? '#d-' . $date : '');
    if ($act === 'undo') {
        Db::run('DELETE FROM rota_one_ok WHERE id = ?', [(int) input('id', 0)]);
        audit('rota.one_ok_undo', null, null, ['id' => (int) input('id', 0)]);
        flash('Back to needing an assistant.');
        redirect($back);
    }
    if (!valid_date($date) || !preg_match('/^\d{2}:\d{2}/', $time)) {
        flash('Pick a session.', 'bad');
        redirect($back);
    }
    if ($act === 'class' && $pid) {
        Db::run('DELETE FROM rota_one_ok WHERE every_week = 1 AND programme_id = ?', [$pid]);
        Db::insert('rota_one_ok', ['programme_id' => $pid, 'every_week' => 1, 'pitch' => $pitch, 'created_by' => Auth::id()]);
        $name = (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$pid]);
        audit('rota.one_ok', null, null, ['class' => $pid, 'every_week' => 1]);
        flash('OK as one coach every week: ' . $name . '. Untick it on the grid any time.');
    } else {
        Db::insert('rota_one_ok', ['shift_date' => $date, 'start_time' => substr($time, 0, 5) . ':00', 'pitch' => $pitch, 'programme_id' => $pid, 'every_week' => 0, 'created_by' => Auth::id()]);
        audit('rota.one_ok', null, null, ['date' => $date, 'time' => $time, 'pitch' => $pitch]);
        flash('OK as one coach on ' . fdate($date, 'D j M') . ' ' . time_label($time) . '.');
    }
    redirect($back);
}

/* ---------- Gaps and cover offers ---------- */

/**
 * Sessions short of a lead or an assistant, on published weeks, from $from to $to.
 * [['date','time','pitch','programme_id','class','short' => lead|assistant, 'people' => [...]]]
 */
function rota_gaps(string $from, string $to): array
{
    rotaplus_tables();
    rota3_tables();
    $rows = Db::all(
        "SELECT r.*, s.name AS staff_name, p.name AS class_name FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
         LEFT JOIN programmes p ON p.id = r.programme_id LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.shift_date BETWEEN ? AND ? AND (w.status IS NULL OR w.status <> 'draft')
         ORDER BY r.shift_date, r.start_time, r.pitch + 0, r.pitch",
        [$from, $to]
    );
    $slots = [];
    foreach ($rows as $r) {
        $k = $r['shift_date'] . '|' . $r['start_time'] . '|' . $r['pitch'];
        $slots[$k] = $slots[$k] ?? ['date' => $r['shift_date'], 'time' => $r['start_time'], 'pitch' => (string) $r['pitch'], 'programme_id' => null, 'class' => null,
            'leads' => 0, 'assistants' => 0, 'people' => []];
        if ($r['programme_id'] && !$slots[$k]['programme_id']) {
            $slots[$k]['programme_id'] = (int) $r['programme_id'];
            $slots[$k]['class'] = $r['class_name'];
        }
        if ($r['status'] === 'planned') {
            $slots[$k][$r['role'] === 'lead' ? 'leads' : 'assistants']++;
        }
        $slots[$k]['people'][] = $r;
    }
    $okByWeek = [];
    $out = [];
    foreach ($slots as $s) {
        $wk = week_monday($s['date']);
        $okByWeek[$wk] = $okByWeek[$wk] ?? rota_one_ok_map($wk);
        $short = rota_short_of($s['leads'], $s['assistants'], $s['date'], $s['time'], $s['pitch'], $s['programme_id'], $okByWeek[$wk]);
        if ($short) {
            $out[] = $s + ['short' => $short];
        }
    }
    return $out;
}

/** Offers still waiting for a gap: [date|time|pitch => [offer rows with staff_name]] */
function rota_offers_waiting(string $from, string $to): array
{
    rota3_tables();
    $out = [];
    foreach (Db::all("SELECT o.*, s.name AS staff_name FROM rota_offers o JOIN staff s ON s.id = o.staff_id
                      WHERE o.status = 'offered' AND o.shift_date BETWEEN ? AND ? ORDER BY o.created_at", [$from, $to]) as $o) {
        $out[$o['shift_date'] . '|' . $o['start_time'] . '|' . $o['pitch']][] = $o;
    }
    return $out;
}

/** Close offers whose gap has been filled some other way. */
function rota_offers_tidy(): void
{
    rota3_tables();
    $from = date('Y-m-d');
    $open = Db::all("SELECT * FROM rota_offers WHERE status = 'offered'");
    if (!$open) {
        return;
    }
    $gapKeys = [];
    foreach (rota_gaps($from, date('Y-m-d', strtotime('+70 days'))) as $g) {
        $gapKeys[$g['date'] . '|' . $g['time'] . '|' . $g['pitch'] . '|' . $g['short']] = true;
    }
    foreach ($open as $o) {
        if ($o['shift_date'] < $from || !isset($gapKeys[$o['shift_date'] . '|' . $o['start_time'] . '|' . $o['pitch'] . '|' . $o['role']])) {
            Db::run("UPDATE rota_offers SET status = 'closed', decided_at = NOW() WHERE id = ?", [$o['id']]);
        }
    }
}

/** GET /coach/gaps — gaps coaches can offer to cover (published weeks, next 6 weeks). */
function coach_gaps(): void
{
    sesscat_coach_require();
    rota3_tables();
    rota_offers_tidy();
    $me = coach_me();
    $from = date('Y-m-d');
    $to = date('Y-m-d', strtotime('+42 days'));
    $gaps = rota_gaps($from, $to);
    $mine = [];
    if ($me) {
        foreach (Db::all("SELECT * FROM rota_offers WHERE staff_id = ? AND shift_date >= ? ORDER BY shift_date, start_time", [(int) $me['id'], date('Y-m-d', strtotime('-7 days'))]) as $o) {
            $mine[$o['shift_date'] . '|' . $o['start_time'] . '|' . $o['pitch'] . '|' . $o['role']] = $o;
        }
    }
    render('sessioncat/coach_gaps', ['gaps' => $gaps, 'me' => $me, 'mine' => $mine, 'title' => 'Gaps', 'coachTab' => 'rota'], 'layout/coach');
}

/** POST /coach/offer — a signed-in coach offers to cover a gap. */
function coach_offer(): void
{
    sesscat_coach_require();
    rota3_tables();
    $me = coach_me();
    if (!$me) {
        flash('Sign in to My shifts first, then offer.', 'bad');
        redirect('/coach/me');
    }
    $date = (string) input('date', '');
    $time = (string) input('time', '');
    $pitch = mb_substr(preg_replace('/[^0-9A-Za-z]/', '', (string) input('pitch', '')), 0, 10);
    $role = input('role') === 'lead' ? 'lead' : 'assistant';
    $note = mb_substr(trim((string) input('note', '')), 0, 255);
    if (!valid_date($date) || $date < date('Y-m-d') || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
        flash('That session has gone.', 'bad');
        redirect('/coach/gaps');
    }
    $time = strlen($time) === 5 ? "$time:00" : $time;
    $gap = null;
    foreach (rota_gaps($date, $date) as $g) {
        if ($g['time'] === $time && $g['pitch'] === $pitch) {
            $gap = $g;
        }
    }
    if (!$gap) {
        flash('That session is already covered. Thanks anyway!', 'bad');
        redirect('/coach/gaps');
    }
    if (rota_busy((int) $me['id'], $date, $time)) {
        flash("You're already on another session at that time.", 'bad');
        redirect('/coach/gaps');
    }
    if (function_exists('leave_between') && function_exists('leave_covering') && leave_covering(leave_between($date, $date), (int) $me['id'], $date)) {
        flash("You're booked off that day.", 'bad');
        redirect('/coach/gaps');
    }
    $ex = Db::one("SELECT id FROM rota_offers WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ? AND status = 'offered'", [$date, $time, $pitch, (int) $me['id']]);
    if ($ex) {
        Db::run('UPDATE rota_offers SET role = ?, note = ? WHERE id = ?', [$role, $note ?: null, $ex['id']]);
    } else {
        Db::insert('rota_offers', ['shift_date' => $date, 'start_time' => $time, 'pitch' => $pitch, 'programme_id' => $gap['programme_id'], 'role' => $role,
            'staff_id' => (int) $me['id'], 'note' => $note ?: null]);
    }
    flash('Thanks! Your offer for ' . fdate($date, 'D j M') . ' ' . time_label($time) . ' has gone to the office. You\'ll see here once it\'s agreed.');
    redirect('/coach/gaps');
}

/** POST /coach/offer/{id}/withdraw */
function coach_offer_withdraw(int $id): void
{
    sesscat_coach_require();
    rota3_tables();
    $me = coach_me();
    if ($me) {
        Db::run("UPDATE rota_offers SET status = 'withdrawn', decided_at = NOW() WHERE id = ? AND staff_id = ? AND status = 'offered'", [$id, (int) $me['id']]);
        flash('Offer withdrawn.');
    }
    redirect('/coach/gaps');
}

/** POST /rota/offers/{id} — act = accept | decline */
function rota_offer_decide(int $id): void
{
    Auth::requireAdmin();
    rota3_tables();
    $o = Db::one("SELECT o.*, s.name AS staff_name FROM rota_offers o JOIN staff s ON s.id = o.staff_id WHERE o.id = ?", [$id]) ?? not_found();
    $back = '/rota?w=' . week_monday($o['shift_date']) . '#d-' . $o['shift_date'];
    if ($o['status'] !== 'offered') {
        flash('That offer has already been dealt with.', 'bad');
        redirect($back);
    }
    if (input('act') === 'decline') {
        Db::run("UPDATE rota_offers SET status = 'declined', decided_at = NOW(), decided_by = ? WHERE id = ?", [Auth::id(), $id]);
        audit('rota.offer_declined', null, null, ['offer' => $id, 'who' => $o['staff_name']]);
        flash('Declined ' . $o['staff_name'] . "'s offer.");
        redirect($back);
    }
    $s = Db::one('SELECT * FROM staff WHERE id = ? AND active = 1', [(int) $o['staff_id']]);
    if (!$s) {
        flash($o['staff_name'] . ' is no longer on the team.', 'bad');
        redirect($back);
    }
    if (rota_busy((int) $s['id'], $o['shift_date'], $o['start_time'])) {
        flash($s['name'] . ' is already working at that time.', 'bad');
        redirect($back);
    }
    $role = $o['role'] === 'lead' && !rota_slot_has_lead($o['shift_date'], $o['start_time'], (string) $o['pitch']) ? 'lead' : 'assistant';
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $ex = Db::one('SELECT id FROM rota_shifts WHERE shift_date = ? AND start_time = ? AND pitch = ? AND staff_id = ?', [$o['shift_date'], $o['start_time'], $o['pitch'], $s['id']]);
        if ($ex) {
            Db::run("UPDATE rota_shifts SET status = 'planned', role = ?, rate = ?, note = ? WHERE id = ?", [$role, staff_rate($s, $role), 'Offered to cover', $ex['id']]);
        } else {
            Db::insert('rota_shifts', ['week_start' => week_monday($o['shift_date']), 'shift_date' => $o['shift_date'], 'start_time' => $o['start_time'], 'pitch' => $o['pitch'],
                'programme_id' => $o['programme_id'], 'staff_id' => (int) $s['id'], 'role' => $role, 'rate' => staff_rate($s, $role),
                'note' => 'Offered to cover', 'source' => 'manual', 'created_by' => Auth::id()]);
        }
        Db::run("UPDATE rota_offers SET status = 'accepted', role = ?, decided_at = NOW(), decided_by = ? WHERE id = ?", [$role, Auth::id(), $id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Could not accept: ' . $ex->getMessage(), 'bad');
        redirect($back);
    }
    rota_offers_tidy(); // other offers for a gap that's now filled close themselves
    audit('rota.offer_accepted', null, null, ['offer' => $id, 'who' => $s['name'], 'role' => $role]);
    flash($s['name'] . ' is on ' . fdate($o['shift_date'], 'D j M') . ' ' . time_label($o['start_time']) . ' as ' . ($role === 'lead' ? 'lead coach.' : 'assistant.'));
    redirect($back);
}

/** Count of cover offers waiting (for the rota page and dashboards). */
function rota_offers_waiting_count(): int
{
    rota3_tables();
    return (int) Db::value("SELECT COUNT(*) FROM rota_offers WHERE status = 'offered' AND shift_date >= ?", [date('Y-m-d')]);
}

/* ---------- Weekly wage budget worked out from the classes (29 Oct 2026) ---------- */

/**
 * What a week should cost: every class running that week (closed days skipped) gets a lead and an assistant,
 * at the coaches' rates. Salaried staff cost nothing; classes ticked "OK as one coach" get no assistant.
 * Lead: the person leading on the rota (or the coach named in the class if the week isn't built), at their lead rate.
 * Assistant: the average freelance assistant rate, unless a salaried person is assisting on the rota.
 */
function rota_week_budget(string $week): array
{
    rotaplus_tables();
    static $staff = null, $avg = null, $idx = null;
    if ($staff === null) {
        $staff = [];
        foreach (Db::all('SELECT id, name, pay_type, lead_rate, assistant_rate FROM staff') as $s) {
            $staff[(int) $s['id']] = $s;
        }
        $fl = array_filter($staff, fn($s) => $s['pay_type'] === 'freelance');
        $lr = array_filter(array_map(fn($s) => $s['lead_rate'], $fl), fn($v) => $v !== null && (float) $v > 0);
        $ar = array_filter(array_map(fn($s) => $s['assistant_rate'], $fl), fn($v) => $v !== null && (float) $v > 0);
        $avg = ['lead' => $lr ? array_sum($lr) / count($lr) : 0.0, 'assistant' => $ar ? array_sum($ar) / count($ar) : 0.0];
        $idx = RotaImport::staffIndex();
    }
    $okMap = function_exists('rota_one_ok_map') ? rota_one_ok_map($week) : ['date' => [], 'class' => []];
    $onRota = [];
    foreach (Db::all("SELECT shift_date, start_time, pitch, programme_id, staff_id, role FROM rota_shifts WHERE week_start = ? AND status = 'planned'", [$week]) as $r) {
        if ($r['programme_id']) {
            $onRota['p' . $r['programme_id'] . '|' . $r['shift_date']][] = $r;
        }
    }
    $out = ['amount' => 0.0, 'classes' => 0, 'leads' => 0, 'assistants' => 0, 'one_coach' => 0, 'salaried' => 0,
        'avg_lead' => round($avg['lead'], 2), 'avg_assistant' => round($avg['assistant'], 2)];
    foreach (rota_week_classes($week) as $date => $classes) {
        foreach ($classes as $p) {
            $slot = class_slot($p);
            $out['classes']++;
            $rows = $onRota['p' . $p['id'] . '|' . $date] ?? [];
            // Lead
            $leadRows = array_values(array_filter($rows, fn($r) => $r['role'] === 'lead'));
            $leadId = $leadRows ? (int) $leadRows[0]['staff_id'] : (int) rota_class_coach((string) $p['name'], $idx);
            $lead = $staff[$leadId] ?? null;
            if ($lead && $lead['pay_type'] !== 'freelance') {
                $out['salaried']++;
            } else {
                $out['amount'] += $lead && $lead['lead_rate'] !== null ? (float) $lead['lead_rate'] : $avg['lead'];
                $out['leads']++;
            }
            // Assistant
            $ok = $slot && function_exists('rota_one_ok_for') ? rota_one_ok_for($date, (string) $slot['time'], (string) $slot['pitch'], (int) $p['id'], $okMap) : null;
            if ($ok) {
                $out['one_coach']++;
                continue;
            }
            $asstRows = array_filter($rows, fn($r) => $r['role'] === 'assistant');
            $salariedAsst = array_filter($asstRows, fn($r) => ($staff[(int) $r['staff_id']]['pay_type'] ?? 'freelance') !== 'freelance');
            if ($salariedAsst) {
                $out['salaried']++;
                continue;
            }
            $out['amount'] += $avg['assistant'];
            $out['assistants']++;
        }
    }
    $out['amount'] = round($out['amount'], 2);
    return $out;
}

/** "84 classes: 80 leads + 70 assistants paid, 6 one-coach, 4 by salaried staff (avg ...)" */
function rota_budget_label(array $b): string
{
    return $b['classes'] . ' classes: ' . $b['leads'] . ' leads + ' . $b['assistants'] . ' assistants paid'
        . ($b['one_coach'] ? ', ' . $b['one_coach'] . ' one-coach' : '') . ($b['salaried'] ? ', ' . $b['salaried'] . ' by salaried staff' : '')
        . ' (avg ' . money($b['avg_lead']) . ' lead, ' . money($b['avg_assistant']) . ' assistant)';
}
