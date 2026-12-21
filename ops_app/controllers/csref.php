<?php
declare(strict_types=1);

/*
 * CS numbers (the family "CS Ref", stored in families.legacy_id) once Ops takes over from 6B.
 * Setting cs_mode: 'all' = every new family is numbered when added (like 6B); 'class' = when switched on, a family gets the next number
 * (highest in use + 1) the moment one of its children is given a class place.
 * Camp-only customers and enquiries stay without one. 6B imports are locked at the switchover.
 */

function cs_auto_on(): bool
{
    return bk_get('cs_auto', '0') === '1';
}

/** Ops numbers start well above 6B's, so the two never clash while 6B runs as a backup. */
function cs_start(): int
{
    return max(1, (int) bk_get('cs_start', '30000'));
}

function cs_import_locked(): bool
{
    return bk_get('import_6b_locked', '0') === '1';
}

/** "all": every new parent family gets a CS number when it's added (like 6B). "class": only when a child joins a class. */
function cs_mode(): string
{
    return bk_get('cs_mode', 'class') === 'all' ? 'all' : 'class';
}

/** Called by Db::insert after a family is added. */
function cs_after_family_insert(int $familyId, array $data): void
{
    if ($familyId <= 0 || !cs_auto_on() || cs_mode() !== 'all' || ($data['kind'] ?? 'parent') !== 'parent') {
        return;
    }
    try {
        cs_assign($familyId);
    } catch (Throwable $ex) {
        error_log('CS ref assign (family): ' . $ex);
    }
}

/** Parent families without a CS number added in the last $days days, newest first. */
function cs_recent_without(int $days): array
{
    return Db::all("SELECT f.id, f.name, f.email, f.phone, f.membership_status, f.created_at,
            (SELECT GROUP_CONCAT(c.first_name ORDER BY c.date_of_birth SEPARATOR ', ') FROM children c WHERE c.family_id = f.id) AS kids
        FROM families f WHERE f.legacy_id IS NULL AND f.kind = 'parent' AND f.created_at >= NOW() - INTERVAL ? DAY
        ORDER BY f.created_at DESC LIMIT 500", [$days]);
}

/** Looks like a test or spam record, so it starts unticked in the list. */
function cs_looks_junk(array $f): bool
{
    $name = trim((string) $f['name']);
    $email = strtolower((string) $f['email']);
    return (bool) preg_match('/test|dummy/i', $name . ' ' . $email)
        || str_ends_with($email, '@meta.com')
        || (bool) preg_match('/^[a-z]+\d+[a-z]*$/i', $name)
        || ($email === '' && (string) $f['phone'] === '');
}

/** Give one family the next CS number (if it has none). Returns the number, or null. */
function cs_assign(int $familyId): ?int
{
    $got = (int) Db::value("SELECT GET_LOCK('ops_cs_ref', 10)");
    try {
        $f = Db::one("SELECT id, legacy_id, kind FROM families WHERE id = ?", [$familyId]);
        if (!$f || $f['legacy_id'] || $f['kind'] !== 'parent') {
            return $f && $f['legacy_id'] ? (int) $f['legacy_id'] : null;
        }
        $next = max(cs_start(), (int) Db::value('SELECT COALESCE(MAX(legacy_id), 0) FROM families') + 1);
        Db::run('UPDATE families SET legacy_id = ?, updated_at = NOW() WHERE id = ? AND legacy_id IS NULL', [$next, $familyId]);
        audit('cs_ref_assigned', 'family', $familyId, ['legacy_id' => $next]);
        return $next;
    } finally {
        if ($got) {
            Db::value("SELECT RELEASE_LOCK('ops_cs_ref')");
        }
    }
}

/** Called by Db::insert after a class place (enrolment) is added. */
function cs_after_enrolment_insert(array $data): void
{
    if (!cs_auto_on()) {
        return;
    }
    try {
        $fid = (int) ($data['family_id'] ?? 0);
        if (!$fid && !empty($data['child_id'])) {
            $fid = (int) Db::value('SELECT family_id FROM children WHERE id = ?', [(int) $data['child_id']]);
        }
        $isClass = !empty($data['programme_id']) && Db::value("SELECT type FROM programmes WHERE id = ?", [(int) $data['programme_id']]) === 'class';
        if ($fid && $isClass && empty($data['trial'])) {
            cs_assign($fid);
        }
    } catch (Throwable $ex) {
        error_log('CS ref assign: ' . $ex);
    }
}

/** Families with a child in a class (active place) but no CS number. */
function cs_missing_sql(): string
{
    return "f.legacy_id IS NULL AND f.kind = 'parent' AND EXISTS (SELECT 1 FROM enrolments e JOIN children c ON c.id = e.child_id
        JOIN programmes p ON p.id = e.programme_id WHERE c.family_id = f.id AND e.status = 'active' AND e.trial = 0 AND p.type = 'class')";
}

/** Number every class family that has none, oldest first. */
function cs_assign_missing(): int
{
    $n = 0;
    foreach (Db::all('SELECT f.id FROM families f WHERE ' . cs_missing_sql() . ' ORDER BY f.id') as $f) {
        if (cs_assign((int) $f['id'])) {
            $n++;
        }
    }
    return $n;
}

/** GET /admin/cs-numbers */
function admin_cs_numbers(): void
{
    Auth::requireAdmin();
    if (cs_auto_on()) {
        cs_assign_missing(); // catches a child put back into a class (no new place created)
    }
    $days = max(1, min(365, (int) ($_GET['days'] ?? 7)));
    $stats = Db::one("SELECT MAX(legacy_id) AS top, SUM(legacy_id IS NOT NULL) AS numbered,
        SUM(legacy_id IS NULL AND kind = 'parent') AS no_cs FROM families");
    $missing = Db::all("SELECT f.id, f.name, f.email, f.phone, f.membership_status, f.created_at,
            (SELECT GROUP_CONCAT(c.first_name ORDER BY c.date_of_birth SEPARATOR ', ') FROM children c WHERE c.family_id = f.id) AS kids
        FROM families f WHERE " . cs_missing_sql() . " ORDER BY f.created_at DESC LIMIT 300");
    render('admin/cs_numbers', [
        'title' => 'CS numbers', 'stats' => $stats, 'missing' => $missing, 'auto' => cs_auto_on(), 'locked' => cs_import_locked(),
        'start' => cs_start(), 'mode' => cs_mode(), 'days' => $days, 'recent' => cs_recent_without($days),
    ]);
}

/** POST /admin/cs-numbers */
function admin_cs_numbers_save(): void
{
    Auth::requireAdmin();
    $a = (string) input('action', '');
    $to = '/admin/cs-numbers';
    if ($a === 'go_live') {
        bk_set('cs_auto', '1');
        bk_set('import_6b_locked', '1');
        $before = (int) Db::value('SELECT COALESCE(MAX(legacy_id), 0) FROM families');
        $n = cs_assign_missing();
        audit('cs_numbers_go_live', null, null, ['assigned' => $n, 'from' => $before + 1]);
        flash('Ops now creates CS numbers: the next family to join a class gets CS' . max(cs_start() + $n, $before + $n + 1) . '.'
            . ($n ? ' ' . $n . ' class ' . ($n === 1 ? 'family' : 'families') . ' without one were numbered.' : '') . ' 6B imports are locked.');
    } elseif ($a === 'mode') {
        $m = input('mode', 'class') === 'all' ? 'all' : 'class';
        bk_set('cs_mode', $m);
        audit('cs_mode_changed', null, null, ['mode' => $m]);
        flash($m === 'all' ? 'Every new family now gets a CS number as soon as it\'s added to Ops.' : 'New families now get a CS number only when a child joins a class.');
    } elseif ($a === 'number_recent') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        sort($ids); // oldest family first, so numbers follow the order they joined
        $first = null;
        $last = null;
        $n = 0;
        foreach ($ids as $id) {
            $had = Db::value('SELECT legacy_id FROM families WHERE id = ?', [$id]);
            $num = $had ? null : cs_assign($id);
            if ($num) {
                $first ??= $num;
                $last = $num;
                $n++;
            }
        }
        audit('cs_numbers_backfill', null, null, ['assigned' => $n, 'from' => $first, 'to' => $last]);
        flash($n ? "$n " . ($n === 1 ? 'family' : 'families') . " given a CS number (CS$first" . ($last !== $first ? "–CS$last" : '') . ').' : 'Nobody was ticked.');
        $to .= '?days=' . max(1, (int) input('days', 7));
    } elseif ($a === 'auto_off') {
        bk_set('cs_auto', '0');
        audit('cs_numbers_auto_off');
        flash('Ops has stopped creating CS numbers.');
    } elseif ($a === 'unlock') {
        bk_set('import_6b_locked', '0');
        audit('import_6b_unlocked');
        flash('6B imports unlocked. Lock them again when you\'ve finished, so an old export can\'t overwrite newer Ops data.', 'bad');
    } elseif ($a === 'lock') {
        bk_set('import_6b_locked', '1');
        audit('import_6b_locked');
        flash('6B imports locked.');
    }
    redirect($to);
}
