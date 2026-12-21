<?php
declare(strict_types=1);

/*
 * Class swap requests. A parent emails asking to move their child to a different day/time;
 * Ollie logs it on the child's class place, picks classes with space to offer, emails the options,
 * and when the parent accepts, the move (with the invoice) is made from the request.
 */

const SWAP_STATUSES = ['new' => 'New', 'offered' => 'Options sent', 'done' => 'Swapped', 'cancelled' => 'Cancelled'];
const SWAP_AGE_WORDS = ['TOTS', 'MINI', 'NINO', 'SUPER', 'MAESTRO'];

function swap_or_404(int $id): array
{
    return Db::one(
        "SELECT s.*, c.first_name, c.last_name, c.date_of_birth, f.name AS family, f.email, f.phone,
            p.name AS from_class, p.day_of_week, p.price AS from_price, t.name AS to_class,
            e.status AS enrolment_status
         FROM swap_requests s JOIN children c ON c.id = s.child_id LEFT JOIN families f ON f.id = s.family_id
         LEFT JOIN programmes p ON p.id = s.from_programme_id LEFT JOIN programmes t ON t.id = s.to_programme_id
         LEFT JOIN enrolments e ON e.id = s.enrolment_id
         WHERE s.id = ?",
        [$id]
    ) ?? not_found();
}

/** The age-group words in a class name, e.g. "SUPER/MINI" → [SUPER, MINI]. */
function swap_age_words(?string $name): array
{
    $name = strtoupper((string) $name);
    return array_values(array_filter(SWAP_AGE_WORDS, fn($w) => str_contains($name, $w)));
}

/** POST /enrolments/{id}/swap-request — log a request from the child's class place. */
function swaps_create(int $enrolmentId): void
{
    Auth::require();
    $e = Db::one(
        'SELECT e.*, c.family_id AS child_family FROM enrolments e JOIN children c ON c.id = e.child_id WHERE e.id = ?',
        [$enrolmentId]
    ) ?? not_found();
    $open = Db::value("SELECT id FROM swap_requests WHERE enrolment_id = ? AND status IN ('new','offered')", [$enrolmentId]);
    if ($open) {
        flash('There\'s already an open swap request for this class place.', 'bad');
        redirect('/swaps/' . (int) $open);
    }
    $received = (string) input('received_on', date('Y-m-d'));
    $id = Db::insert('swap_requests', [
        'enrolment_id' => $enrolmentId,
        'child_id' => $e['child_id'],
        'family_id' => $e['family_id'] ?: $e['child_family'],
        'from_programme_id' => $e['programme_id'],
        'wanted' => mb_substr(trim((string) input('wanted', '')), 0, 255) ?: null,
        'received_on' => valid_date($received) ? $received : date('Y-m-d'),
        'note' => mb_substr(trim((string) input('note', '')), 0, 2000) ?: null,
        'created_by' => Auth::id(),
    ]);
    // A task for whoever handles swaps (the person on the Accounts dashboard), ticked off automatically when the swap is made.
    $child = Db::one('SELECT first_name, last_name FROM children WHERE id = ?', [$e['child_id']]);
    $fromName = (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$e['programme_id']]);
    $wanted = trim((string) input('wanted', ''));
    $owner = (int) Db::value("SELECT id FROM users WHERE active = 1 AND dash_preset = 'accounts' ORDER BY id LIMIT 1") ?: Auth::id();
    $taskId = Db::insert('tasks', [
        'title' => mb_substr('Swap request: ' . trim($child['first_name'] . ' ' . $child['last_name']) . ' from ' . $fromName
            . ($wanted !== '' ? ' (wants ' . $wanted . ')' : '') . '. Offer options, then make the swap.', 0, 2000),
        'board' => 'Swap requests',
        'assigned_to' => $owner,
        'due_on' => date('Y-m-d', strtotime((string) Db::value('SELECT received_on FROM swap_requests WHERE id = ?', [$id]) . ' +2 days')),
        'related_type' => 'child',
        'related_id' => $e['child_id'],
        'created_by' => Auth::id(),
    ]);
    Db::run('UPDATE swap_requests SET task_id = ? WHERE id = ?', [$taskId, $id]);
    enrolment_note((int) $e['child_id'], 'Swap request logged' . (input('wanted') ? ': wants ' . mb_substr(trim((string) input('wanted')), 0, 255) : '') . '.');
    audit('swap_requested', 'child', (int) $e['child_id'], ['swap_id' => $id]);
    flash('Swap request logged. Pick the classes to offer.');
    redirect("/swaps/$id");
}

/** GET /swaps — open requests first. */
function swaps_index(): void
{
    Auth::require();
    $show = (string) input('show', 'open');
    $where = $show === 'all' ? '1=1' : ($show === 'done' ? "s.status IN ('done','cancelled')" : "s.status IN ('new','offered')");
    $rows = Db::all(
        "SELECT s.*, c.first_name, c.last_name, f.name AS family, p.name AS from_class, t.name AS to_class, u.name AS logged_by
         FROM swap_requests s JOIN children c ON c.id = s.child_id LEFT JOIN families f ON f.id = s.family_id
         LEFT JOIN programmes p ON p.id = s.from_programme_id LEFT JOIN programmes t ON t.id = s.to_programme_id
         LEFT JOIN users u ON u.id = s.created_by
         WHERE $where ORDER BY FIELD(s.status, 'new', 'offered', 'done', 'cancelled'), s.received_on, s.id LIMIT 300"
    );
    $counts = [];
    foreach (Db::all('SELECT status, COUNT(*) AS n FROM swap_requests GROUP BY status') as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    render('swaps/index', compact('rows', 'show', 'counts') + ['title' => 'Swap requests']);
}

/** GET /swaps/{id} — the request, classes with space to offer, and the email text. */
function swaps_show(int $id): void
{
    Auth::require();
    $swap = swap_or_404($id);
    $all = input('all') === '1';
    $words = swap_age_words($swap['from_class']);
    $classes = Db::all(
        "SELECT p.id, p.name, p.day_of_week, p.starts_on, p.ends_on, p.capacity, p.price, p.status,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled
         FROM programmes p
         WHERE p.archived = 0 AND p.status IN ('live','pending') AND p.type = 'class' AND p.name NOT LIKE '%holding credit%'
           AND p.id <> ?
         ORDER BY p.status = 'live' DESC,
            FIELD(LOWER(p.day_of_week), 'monday','tuesday','wednesday','thursday','friday','saturday','sunday'), p.name",
        [(int) $swap['from_programme_id']]
    );
    $offered = array_map('intval', json_decode((string) ($swap['offered'] ?? '[]'), true) ?: []);
    $options = [];
    foreach ($classes as $c) {
        $c['spaces'] = $c['capacity'] ? (int) $c['capacity'] - (int) $c['enrolled'] : null;
        $c['match'] = !$words || array_intersect($words, swap_age_words($c['name']));
        $c['offered'] = in_array((int) $c['id'], $offered, true);
        if ($all || $c['offered'] || ($c['match'] && ($c['spaces'] === null || $c['spaces'] > 0))) {
            $options[] = $c;
        }
    }
    $offeredClasses = array_values(array_filter($classes, fn($c) => in_array((int) $c['id'], $offered, true)));
    $age = $swap['date_of_birth'] ? (int) (new DateTime($swap['date_of_birth']))->diff(new DateTime('today'))->y : null;
    render('swaps/show', compact('swap', 'options', 'offeredClasses', 'all', 'words', 'age') + ['title' => 'Swap request · ' . $swap['first_name']]);
}

/** POST /swaps/{id} — save the classes offered, wanted/notes, or cancel/re-open. */
function swaps_update(int $id): void
{
    Auth::require();
    $swap = swap_or_404($id);
    $action = (string) input('action', 'offer');
    if ($action === 'cancel' || $action === 'reopen') {
        Db::run(
            'UPDATE swap_requests SET status = ?, note = CONCAT_WS(CHAR(10 USING utf8mb4), note, ?), updated_at = NOW(), done_at = ?, done_by = ? WHERE id = ?',
            [$action === 'cancel' ? 'cancelled' : 'new', $action === 'cancel' ? (trim((string) input('reason', '')) ?: null) : null,
                $action === 'cancel' ? date('Y-m-d H:i:s') : null, $action === 'cancel' ? Auth::id() : null, $id]
        );
        swap_task_set($id, $action === 'cancel');
        flash($action === 'cancel' ? 'Swap request cancelled.' : 'Swap request re-opened.');
        redirect($action === 'cancel' ? '/swaps' : "/swaps/$id");
    }
    $chosen = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['offer'] ?? [])))));
    $fields = [
        'wanted' => mb_substr(trim((string) input('wanted', '')), 0, 255) ?: null,
        'note' => mb_substr(trim((string) input('note', '')), 0, 2000) ?: null,
        'offered' => $chosen ? json_encode($chosen) : null,
    ];
    $status = $swap['status'];
    if ($action === 'offer' && $chosen && $status === 'new') {
        $status = 'offered';
    }
    Db::run('UPDATE swap_requests SET wanted = ?, note = ?, offered = ?, status = ?, offered_at = IF(? = 1, NOW(), offered_at), updated_at = NOW() WHERE id = ?',
        [$fields['wanted'], $fields['note'], $fields['offered'], $status, $status === 'offered' && $swap['status'] === 'new' ? 1 : 0, $id]);
    audit('swap_updated', 'child', (int) $swap['child_id'], ['swap_id' => $id, 'offered' => $chosen]);
    flash($chosen ? count($chosen) . ' class' . (count($chosen) === 1 ? '' : 'es') . ' saved as the options. Copy the email below to send them.' : 'Saved.');
    redirect("/swaps/$id#email");
}

/** Called after a move: close the swap request it came from. */
function swaps_mark_done(int $swapId, int $enrolmentId, int $toProgrammeId): void
{
    Db::run(
        "UPDATE swap_requests SET status = 'done', to_programme_id = ?, done_at = NOW(), done_by = ?, updated_at = NOW()
         WHERE id = ? AND enrolment_id = ? AND status IN ('new','offered')",
        [$toProgrammeId, Auth::id(), $swapId, $enrolmentId]
    );
    if (Db::value('SELECT status FROM swap_requests WHERE id = ? AND enrolment_id = ?', [$swapId, $enrolmentId]) === 'done') {
        swap_task_set($swapId, true);
    }
}

/** Tick off (or re-open) the task that goes with a swap request. */
function swap_task_set(int $swapId, bool $done): void
{
    $taskId = (int) Db::value('SELECT task_id FROM swap_requests WHERE id = ?', [$swapId]);
    if (!$taskId) {
        return;
    }
    if ($done) {
        Db::run('UPDATE tasks SET done_at = NOW(), done_by = ? WHERE id = ? AND done_at IS NULL', [Auth::id(), $taskId]);
    } else {
        Db::run('UPDATE tasks SET done_at = NULL, done_by = NULL WHERE id = ?', [$taskId]);
    }
}
