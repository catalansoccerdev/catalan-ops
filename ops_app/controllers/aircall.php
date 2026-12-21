<?php
declare(strict_types=1);

/*
 * Aircall → Ops. Aircall's webhook posts every call event to /api/aircall. Each call is kept in
 * aircall_calls; when the number matches a family, it is also written to `calls` so it shows on the
 * family page and counts on staff dashboards. Aircall doesn't sign requests: each body carries the
 * webhook's token, which must match the one saved on /admin/aircall.
 */

const AIRCALL_EVENTS = ['call.created', 'call.answered', 'call.hungup', 'call.ended', 'call.tagged', 'call.untagged',
    'call.commented', 'call.voicemail_left', 'call.transferred', 'call.assigned'];

function aircall_setting_save(string $k, string $v): void
{
    Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

function aircall_log(?string $event, ?int $callId, bool $ok, string $note = ''): void
{
    Db::insert('aircall_events', ['received_at' => date('Y-m-d H:i:s'), 'event' => $event ? mb_substr($event, 0, 60) : null, 'aircall_id' => $callId, 'ok' => $ok ? 1 : 0,
        'note' => $note !== '' ? mb_substr($note, 0, 255) : null]);
    if (random_int(1, 50) === 1) {
        Db::run('DELETE FROM aircall_events WHERE received_at < NOW() - INTERVAL 30 DAY');
    }
}

/** Ops user for an Aircall login: a link saved on /admin/aircall wins, otherwise the same email. */
function aircall_user_for(string $email): ?int
{
    $linked = (int) setting('aircall_user:' . strtolower($email), '0');
    if ($linked && Db::value('SELECT 1 FROM users WHERE id = ?', [$linked])) {
        return $linked;
    }
    $id = Db::value('SELECT id FROM users WHERE LOWER(email) = ?', [strtolower($email)]);
    return $id ? (int) $id : null;
}

function aircall_ts($v): ?string
{
    return is_numeric($v) && (int) $v > 0 ? date('Y-m-d H:i:s', (int) $v) : null;
}

function aircall_phone10(?string $raw): ?string
{
    $d = clean_phone((string) $raw);
    return strlen($d) >= 10 ? substr($d, -10) : null;
}

function aircall_family_for(?string $phone10): ?int
{
    if (!$phone10) {
        return null;
    }
    $id = Db::value('SELECT id FROM families WHERE ' . sql_phone10('phone') . ' = ? OR ' . sql_phone10('phone2') . ' = ? ORDER BY id LIMIT 1', [$phone10, $phone10]);
    return $id ? (int) $id : null;
}

/** The outcome shown in Ops: an Aircall tag that matches an Ops outcome wins, otherwise from what happened. */
function aircall_outcome(array $c): string
{
    foreach (array_filter(array_map('trim', explode(',', (string) $c['tags']))) as $t) {
        foreach (CALL_OUTCOMES as $o) {
            if (strcasecmp($t, $o) === 0) {
                return $o;
            }
        }
    }
    if ($c['answered_at']) {
        return 'Connected';
    }
    if ($c['direction'] === 'inbound') {
        return $c['voicemail'] ? 'Voicemail' : 'Missed call';
    }
    return 'Failed';
}

function aircall_talk_label(?int $s): string
{
    if (!$s) {
        return '';
    }
    return $s >= 60 ? intdiv($s, 60) . 'm ' . ($s % 60) . 's' : $s . 's';
}

/** Write (or update) the family call log row for an Aircall call. */
function aircall_sync_call(int $acId): void
{
    $c = Db::one('SELECT * FROM aircall_calls WHERE id = ?', [$acId]);
    if (!$c || !$c['family_id'] || !$c['ended_at']) {
        return;
    }
    $outcome = aircall_outcome($c);
    $bits = array_filter([
        'Aircall',
        $c['direction'] === 'inbound' ? 'incoming' : 'outgoing',
        $c['talk_seconds'] ? aircall_talk_label((int) $c['talk_seconds']) : null,
        $c['missed_reason'] ? str_replace('_', ' ', $c['missed_reason']) : null,
    ]);
    $notes = implode(' · ', $bits) . (trim((string) $c['comments']) !== '' ? "\n" . trim((string) $c['comments']) : '')
        . (trim((string) ($c['ai_summary'] ?? '')) !== '' ? "\n\nSummary: " . trim((string) $c['ai_summary']) : '')
        . (trim((string) ($c['ai_actions'] ?? '')) !== '' ? "\nTo do: " . str_replace("\n", '; ', trim((string) $c['ai_actions'])) : '');
    $row = ['family_id' => (int) $c['family_id'], 'outcome' => $outcome, 'notes' => $notes, 'user_id' => $c['user_id'],
        'called_at' => $c['started_at'] ?? $c['ended_at'], 'direction' => $c['direction'], 'talk_seconds' => $c['talk_seconds']];
    $existing = Db::value('SELECT id FROM calls WHERE aircall_id = ?', [(int) $c['aircall_id']]);
    if ($existing) {
        Db::run('UPDATE calls SET family_id = ?, outcome = ?, notes = ?, user_id = ?, called_at = ?, direction = ?, talk_seconds = ? WHERE id = ?',
            [...array_values($row), (int) $existing]);
        $callId = (int) $existing;
    } else {
        $callId = (int) Db::insert('calls', $row + ['aircall_id' => (int) $c['aircall_id']]);
    }
    Db::run('UPDATE aircall_calls SET call_id = ? WHERE id = ?', [$callId, $acId]);
    if ($outcome === 'Hot Lead' || $outcome === 'Converted') {
        Db::run('UPDATE families SET hot_lead = ? WHERE id = ?', [$outcome === 'Hot Lead' ? 1 : 0, (int) $c['family_id']]);
    }
}

/** Store an AI Assist result on the call (creating a placeholder row if the call events haven't arrived yet). */
function aircall_ai_event(string $event, array $data): void
{
    $aid = (int) $data['call_id'];
    $row = Db::one('SELECT id, ai_actions FROM aircall_calls WHERE aircall_id = ?', [$aid]);
    $acId = $row ? (int) $row['id'] : (int) Db::insert('aircall_calls', ['aircall_id' => $aid]);
    $content = $data['content'] ?? null;
    $note = 'stored';
    if (str_starts_with($event, 'summary.') && is_string($content) && trim($content) !== '') {
        Db::run('UPDATE aircall_calls SET ai_summary = ?, updated_at = NOW() WHERE id = ?', [mb_substr(trim($content), 0, 5000), $acId]);
    } elseif (str_starts_with($event, 'topic') && is_array($content)) {
        Db::run('UPDATE aircall_calls SET ai_topics = ?, updated_at = NOW() WHERE id = ?', [mb_substr(implode(', ', array_map('strval', $content)), 0, 500), $acId]);
    } elseif (str_starts_with($event, 'sentiment')) {
        $found = [];
        array_walk_recursive($data, function ($v) use (&$found) {
            if (is_string($v) && in_array(strtoupper($v), ['POSITIVE', 'NEUTRAL', 'NEGATIVE'], true)) {
                $found[] = ucfirst(strtolower($v));
            }
        });
        if ($found) {
            Db::run('UPDATE aircall_calls SET ai_sentiment = ?, updated_at = NOW() WHERE id = ?', [implode(', ', array_unique($found)), $acId]);
        }
    } elseif (str_starts_with($event, 'action_item') && is_string($content) && trim($content) !== '') {
        $items = array_filter(explode("\n", (string) ($row['ai_actions'] ?? '')));
        if (!in_array(trim($content), $items, true)) {
            $items[] = trim($content);
        }
        Db::run('UPDATE aircall_calls SET ai_actions = ?, updated_at = NOW() WHERE id = ?', [mb_substr(implode("\n", $items), 0, 5000), $acId]);
    } else {
        $note = 'not used; fields: ' . implode(',', array_keys($data));
    }
    aircall_sync_call($acId);
    aircall_log($event, $aid, true, $note);
}

/** POST /api/aircall — Aircall webhook. Always answers quickly; Aircall retries on errors. */
function api_aircall(): void
{
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body)) {
        aircall_log(null, null, false, 'Not JSON');
        api_json(['ok' => false], 400);
    }
    $event = (string) ($body['event'] ?? '');
    $data = is_array($body['data'] ?? null) ? $body['data'] : [];
    $sent = (string) ($body['token'] ?? '');
    $token = setting('aircall_token');
    // Pairing: an admin can let the next event's token be saved (for 30 minutes), instead of copying it by hand.
    if ($token === '' && $sent !== '' && (int) setting('aircall_pair_until', '0') > time()) {
        aircall_setting_save('aircall_token', $sent);
        aircall_setting_save('aircall_pair_until', '0');
        $token = $sent;
    }
    if ($token === '' || $sent === '' || !hash_equals($token, $sent)) {
        aircall_log($event, isset($data['id']) ? (int) $data['id'] : null, false, 'Wrong or missing token');
        api_json(['ok' => false], 401);
    }
    // AI Assist (summary, topics, sentiment, action items) arrives separately, keyed by call_id.
    if (($body['resource'] ?? '') !== 'call' && !empty($data['call_id'])) {
        aircall_ai_event($event, $data);
        api_json(['ok' => true]);
    }
    if (($body['resource'] ?? '') !== 'call' || empty($data['id'])) {
        aircall_log($event, null, true, 'Ignored (not a call)');
        api_json(['ok' => true]);
    }

    $aid = (int) $data['id'];
    $user = is_array($data['user'] ?? null) ? $data['user'] : null;
    $email = $user ? strtolower(trim((string) ($user['email'] ?? ''))) : '';
    $userId = $email !== '' ? aircall_user_for($email) : null;
    $tags = array_filter(array_map(fn($t) => is_array($t) ? (string) ($t['name'] ?? '') : (string) $t, (array) ($data['tags'] ?? [])));
    $comments = array_filter(array_map(fn($c) => is_array($c) ? trim((string) ($c['content'] ?? '')) : trim((string) $c), (array) ($data['comments'] ?? [])));
    $number = (string) ($data['raw_digits'] ?? '');
    $phone10 = aircall_phone10($number);
    $answered = aircall_ts($data['answered_at'] ?? null);
    $ended = aircall_ts($data['ended_at'] ?? null);
    $talk = $answered && $ended ? max(0, (int) $data['ended_at'] - (int) $data['answered_at']) : null;

    $fields = [
        'direction' => in_array($data['direction'] ?? '', ['inbound', 'outbound'], true) ? $data['direction'] : null,
        'status' => mb_substr((string) ($data['status'] ?? ''), 0, 20) ?: null,
        'missed_reason' => mb_substr((string) ($data['missed_call_reason'] ?? ''), 0, 40) ?: null,
        'number' => $number !== '' ? mb_substr($number, 0, 40) : null,
        'phone10' => $phone10,
        'line_name' => is_array($data['number'] ?? null) ? (mb_substr((string) ($data['number']['name'] ?? ''), 0, 120) ?: null) : null,
        'started_at' => aircall_ts($data['started_at'] ?? null),
        'answered_at' => $answered,
        'ended_at' => $ended,
        'talk_seconds' => $talk,
        'agent_name' => $user ? (mb_substr((string) ($user['name'] ?? ''), 0, 120) ?: null) : null,
        'agent_email' => $email !== '' ? mb_substr($email, 0, 190) : null,
        'user_id' => $userId ? (int) $userId : null,
        'tags' => $tags ? mb_substr(implode(', ', $tags), 0, 255) : null,
        'comments' => $comments ? mb_substr(implode("\n", $comments), 0, 5000) : null,
        'voicemail' => !empty($data['voicemail']) || $event === 'call.voicemail_left' ? 1 : 0,
        'recorded' => !empty($data['recording']) ? 1 : 0,
        'asset_url' => mb_substr((string) ($data['asset'] ?? $data['direct_link'] ?? ''), 0, 500) ?: null,
    ];
    $existing = Db::one('SELECT id, family_id, user_id, voicemail, recorded, asset_url, started_at FROM aircall_calls WHERE aircall_id = ?', [$aid]);
    if ($existing) {
        // Events arrive in any order: never blank out something an earlier event already told us.
        $set = [];
        $vals = [];
        foreach ($fields as $k => $v) {
            if ($v === null || ($k === 'voicemail' || $k === 'recorded') && !$v) {
                continue;
            }
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$existing['family_id'] && $phone10) {
            $fam = aircall_family_for($phone10);
            if ($fam) {
                $set[] = 'family_id = ?';
                $vals[] = $fam;
            }
        }
        $set[] = 'updated_at = NOW()';
        Db::run('UPDATE aircall_calls SET ' . implode(', ', $set) . ' WHERE id = ?', [...$vals, (int) $existing['id']]);
        $acId = (int) $existing['id'];
    } else {
        $acId = (int) Db::insert('aircall_calls', ['aircall_id' => $aid, 'family_id' => aircall_family_for($phone10)] + $fields);
    }
    aircall_sync_call($acId);
    aircall_log($event, $aid, true);
    api_json(['ok' => true]);
}

/** GET /calls — every Aircall call, with per-person counts. */
function calls_index(): void
{
    Auth::require();
    // Numbers added to families since the call came in get matched now.
    foreach (Db::all('SELECT id, phone10 FROM aircall_calls WHERE family_id IS NULL AND phone10 IS NOT NULL ORDER BY id DESC LIMIT 300') as $u) {
        $fam = aircall_family_for($u['phone10']);
        if ($fam) {
            Db::run('UPDATE aircall_calls SET family_id = ? WHERE id = ?', [$fam, $u['id']]);
            aircall_sync_call((int) $u['id']);
        }
    }
    $from = (string) input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) input('to', date('Y-m-d'));
    if (!valid_date($from)) {
        $from = date('Y-m-d', strtotime('-6 days'));
    }
    if (!valid_date($to)) {
        $to = date('Y-m-d');
    }
    $who = (int) input('user', 0);
    $show = (string) input('show', 'all');
    $where = ['a.started_at >= ?', 'a.started_at < ? + INTERVAL 1 DAY'];
    $args = [$from, $to];
    if ($who) {
        $where[] = 'a.user_id = ?';
        $args[] = $who;
    }
    if ($show === 'unknown') {
        $where[] = 'a.family_id IS NULL';
    } elseif ($show === 'missed') {
        $where[] = "a.direction = 'inbound' AND a.answered_at IS NULL";
    }
    $calls = Db::all(
        'SELECT a.*, f.name AS family, u.name AS staff, c.outcome FROM aircall_calls a
           LEFT JOIN families f ON f.id = a.family_id LEFT JOIN users u ON u.id = a.user_id LEFT JOIN calls c ON c.id = a.call_id
         WHERE ' . implode(' AND ', $where) . ' ORDER BY a.started_at DESC LIMIT 500',
        $args
    );
    $people = Db::all(
        "SELECT COALESCE(u.name, a.agent_name, 'Not answered') AS who, a.user_id,
            SUM(a.started_at >= CURDATE()) AS today,
            SUM(a.started_at >= CURDATE() - INTERVAL (WEEKDAY(CURDATE())) DAY) AS week,
            SUM(a.direction = 'outbound' AND a.started_at >= CURDATE() - INTERVAL (WEEKDAY(CURDATE())) DAY) AS out_week,
            SUM(a.answered_at IS NOT NULL AND a.started_at >= CURDATE() - INTERVAL (WEEKDAY(CURDATE())) DAY) AS talked_week,
            SUM(CASE WHEN a.started_at >= CURDATE() - INTERVAL (WEEKDAY(CURDATE())) DAY THEN COALESCE(a.talk_seconds, 0) ELSE 0 END) AS talk_week
         FROM aircall_calls a LEFT JOIN users u ON u.id = a.user_id
         WHERE a.started_at >= CURDATE() - INTERVAL 7 DAY
         GROUP BY who, a.user_id ORDER BY week DESC"
    );
    $missedToday = (int) Db::value("SELECT COUNT(*) FROM aircall_calls WHERE direction = 'inbound' AND answered_at IS NULL AND started_at >= CURDATE()");
    $users = Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name');
    $connected = setting('aircall_token') !== '';
    render('calls/index', compact('calls', 'people', 'users', 'from', 'to', 'who', 'show', 'missedToday', 'connected') + ['title' => 'Calls']);
}

/** GET /admin/aircall — connection settings and recent webhook activity. */
function admin_aircall(): void
{
    Auth::requireAdmin();
    $events = Db::all('SELECT * FROM aircall_events ORDER BY id DESC LIMIT 25');
    $stats = Db::one('SELECT COUNT(*) AS n, MAX(started_at) AS last FROM aircall_calls');
    $unmatchedUsers = Db::all(
        'SELECT agent_name, agent_email, COUNT(*) AS n FROM aircall_calls WHERE user_id IS NULL AND agent_email IS NOT NULL GROUP BY agent_name, agent_email ORDER BY n DESC LIMIT 20'
    );
    render('admin/aircall', [
        'title' => 'Aircall',
        'hasToken' => setting('aircall_token') !== '',
        'pairing' => (int) setting('aircall_pair_until', '0') > time(),
        'url' => 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ops.catalansoccer.com') . '/api/aircall',
        'events' => $events,
        'stats' => $stats,
        'unmatchedUsers' => $unmatchedUsers,
        'opsUsers' => Db::all('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name'),
    ]);
}

/** POST /admin/aircall — save the token, start pairing, or disconnect. */
function admin_aircall_save(): void
{
    Auth::requireAdmin();
    $action = (string) input('action', '');
    if ($action === 'token') {
        $t = trim((string) input('token', ''));
        if (strlen($t) < 8) {
            flash('Paste the token shown on the Aircall webhook page.', 'bad');
            redirect('/admin/aircall');
        }
        aircall_setting_save('aircall_token', $t);
        aircall_setting_save('aircall_pair_until', '0');
        flash('Aircall token saved.');
    } elseif ($action === 'pair') {
        aircall_setting_save('aircall_token', '');
        aircall_setting_save('aircall_pair_until', (string) (time() + 1800));
        flash('Pairing is on for 30 minutes: make or receive one call in Aircall and Ops will connect itself.');
    } elseif ($action === 'link') {
        // Credit an Aircall login to an Ops user (for when the emails differ), including its past calls.
        $email = strtolower(trim((string) input('agent_email', '')));
        $uid = (int) input('user_id', 0);
        if ($email === '' || !Db::value('SELECT 1 FROM users WHERE id = ?', [$uid])) {
            flash('Pick the Ops user to link.', 'bad');
            redirect('/admin/aircall');
        }
        aircall_setting_save('aircall_user:' . $email, (string) $uid);
        Db::run('UPDATE aircall_calls SET user_id = ? WHERE LOWER(agent_email) = ?', [$uid, $email]);
        Db::run('UPDATE calls c JOIN aircall_calls a ON a.call_id = c.id SET c.user_id = ? WHERE LOWER(a.agent_email) = ?', [$uid, $email]);
        flash('Aircall calls from ' . $email . ' are now credited to ' . Db::value('SELECT name FROM users WHERE id = ?', [$uid]) . ', including past calls.');
    } elseif ($action === 'disconnect') {
        aircall_setting_save('aircall_token', '');
        aircall_setting_save('aircall_pair_until', '0');
        flash('Aircall disconnected. Ops will ignore calls until a token is saved again.');
    }
    audit('aircall.settings', null, null, ['action' => $action]);
    redirect('/admin/aircall');
}
