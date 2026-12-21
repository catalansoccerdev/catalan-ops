<?php
declare(strict_types=1);

/*
 * Families and children lists: filters, tick-box bulk actions, tags and CSV export.
 */

const BULK_MAX = 5000;

/* ---------- Families: filters ---------- */

/** Filters on the Families screen, read from the request. */
function family_filters(): array
{
    return [
        'q' => (string) input('q', ''),
        'status' => (string) input('status', ''),
        'kind' => (string) input('kind', 'parent'),
        'aud' => (string) input('aud', ''),
        'tag' => (int) input('tag', 0),
        'pay' => preg_replace('/[^a-z]/', '', (string) input('pay', '')),
        'call' => preg_replace('/[^a-z_ -]/i', '', (string) input('call', '')),
        'sort' => input('sort', 'new') === 'name' ? 'name' : 'new',
    ];
}

/** WHERE clause (on alias f) and params for a set of family filters. */
function family_where(array $f): array
{
    $audiences = family_audiences();
    $where = ['1=1'];
    $params = [];
    if (isset($audiences[$f['aud']])) {
        $where[] = $audiences[$f['aud']][1];
    }
    if ($f['kind'] !== 'all') {
        $where[] = 'f.kind = ?';
        $params[] = $f['kind'];
    }
    if ($f['status'] !== '') {
        $where[] = 'f.membership_status = ?';
        $params[] = $f['status'];
    }
    // Most recent call outcome, only looking at calls in the last 6 months ("never" = no calls in that time).
    // Works from the calls table first so it stays quick on the full families list.
    if (($f['call'] ?? '') === 'never') {
        $where[] = 'f.id NOT IN (SELECT cl.family_id FROM calls cl WHERE cl.family_id IS NOT NULL AND cl.called_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH))';
    } elseif (($f['call'] ?? '') !== '') {
        $where[] = 'f.id IN (SELECT cl.family_id FROM calls cl WHERE cl.called_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) AND cl.outcome = ?
            AND NOT EXISTS (SELECT 1 FROM calls c2 WHERE c2.family_id = cl.family_id AND (c2.called_at > cl.called_at OR (c2.called_at = cl.called_at AND c2.id > cl.id))))';
        $params[] = $f['call'];
    }
    // Has a payment reference of this kind (rc / oo / dd / so)
    if (($f['pay'] ?? '') !== '') {
        $where[] = "EXISTS (SELECT 1 FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.kind = ?)";
        $params[] = $f['pay'];
    }
    if ($f['tag'] > 0) {
        $where[] = "EXISTS (SELECT 1 FROM taggings tg WHERE tg.related_type = 'family' AND tg.related_id = f.id AND tg.tag_id = ?)";
        $params[] = $f['tag'];
    }
    if ($f['q'] !== '') {
        $like = '%' . $f['q'] . '%';
        // A 6B ref number (optionally typed as "CS1234") finds that family directly.
        $refQ = preg_match('/^\s*(?:CS)?\s*#?(\d+)\s*$/i', $f['q'], $rm) ? (int) $rm[1] : -1;
        // 21 Dec 2026: also DD and other payment references (BCS7320, CAT151-…, RC …) and references on recorded
        // payments (Smart Debit, Stripe, Breathe): see payref_search_clause() in datacheck.php
        [$refSql, $refParams] = function_exists('payref_search_clause') ? payref_search_clause($f['q']) : ['', []];
        $where[] = '(f.legacy_id = ? OR f.name LIKE ? OR f.email LIKE ? OR f.phone LIKE ? OR f.postcode LIKE ?
            OR EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id
                AND CONCAT(c.first_name, " ", COALESCE(c.last_name, "")) LIKE ?)' . ($refSql !== '' ? ' OR ' . $refSql : '') . ')';
        array_push($params, $refQ, $like, $like, $like, $like, $like, ...$refParams);
    }
    return [implode(' AND ', $where), $params];
}

/** Query-string values to keep the current filters on links and forms. */
function family_filter_query(array $f): array
{
    return array_filter([
        'q' => $f['q'], 'status' => $f['status'], 'kind' => $f['kind'] === 'parent' ? '' : $f['kind'],
        'aud' => $f['aud'], 'tag' => $f['tag'] ?: '', 'pay' => $f['pay'] ?? '', 'call' => $f['call'] ?? '', 'sort' => $f['sort'] === 'name' ? 'name' : '',
    ], fn($v) => $v !== '' && $v !== null);
}

function families_index(): void
{
    Auth::require();
    membership_daily_check();
    $f = family_filters();
    $audiences = family_audiences();
    if (!isset($audiences[$f['aud']])) {
        $f['aud'] = '';
    }
    [$offset, $per, $page] = paging(50);
    [$whereSql, $params] = family_where($f);

    $total = (int) Db::value("SELECT COUNT(*) FROM families f WHERE $whereSql", $params);
    $rows = Db::all(
        "SELECT f.*, (SELECT GROUP_CONCAT(c.first_name ORDER BY c.first_name SEPARATOR ', ')
                FROM children c WHERE c.family_id = f.id) AS child_names,
            (SELECT CONCAT(cl.outcome, '|', cl.called_at) FROM calls cl WHERE cl.family_id = f.id ORDER BY cl.called_at DESC LIMIT 1) AS last_call
         FROM families f WHERE $whereSql ORDER BY " . ($f['sort'] === 'name' ? 'f.name' : 'f.created_at DESC, f.id DESC') . " LIMIT $per OFFSET $offset",
        $params
    );
    $tags = tags_for('family', array_column($rows, 'id'));
    $refHits = $f['q'] !== '' && function_exists('payref_hits') ? payref_hits(array_column($rows, 'id'), $f['q']) : [];
    $statuses = Db::all("SELECT membership_status AS s, COUNT(*) AS n FROM families
        WHERE membership_status IS NOT NULL AND membership_status <> ''
        GROUP BY membership_status ORDER BY membership_status");
    $allTags = Db::all("SELECT t.id, t.name, COUNT(tg.related_id) AS n FROM tags t
        LEFT JOIN taggings tg ON tg.tag_id = t.id AND tg.related_type = 'family' WHERE t.kind = 'tag' GROUP BY t.id, t.name ORDER BY t.name");
    $audCounts = [];
    foreach ($audiences as $k => [, $cond]) {
        $audCounts[$k] = (int) Db::value("SELECT COUNT(*) FROM families f WHERE f.kind = 'parent' AND $cond");
    }
    render('families/index', [
        'rows' => $rows, 'total' => $total, 'per' => $per, 'page' => $page, 'f' => $f, 'tags' => $tags, 'refHits' => $refHits,
        'statuses' => $statuses, 'allTags' => $allTags, 'audiences' => $audiences, 'audCounts' => $audCounts,
        // Kept so older parts of the view keep working
        'q' => $f['q'], 'status' => $f['status'], 'kind' => $f['kind'], 'aud' => $f['aud'], 'sort' => $f['sort'],
        'title' => 'Families',
        'callOutcomes' => array_column(Db::all("SELECT DISTINCT outcome FROM calls WHERE called_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) AND outcome IS NOT NULL AND outcome <> '' ORDER BY outcome"), 'outcome'),
    ]);
}

/** Ids picked for a bulk action: the ticked rows, or everything matching the filters. */
function bulk_ids(string $table, callable $whereFor, array $filters): array
{
    if (input('all_matching') === '1') {
        [$whereSql, $params] = $whereFor($filters);
        $alias = $table === 'families' ? 'f' : 'c';
        return array_map('intval', array_column(Db::all("SELECT $alias.id FROM $table $alias WHERE $whereSql LIMIT " . (BULK_MAX + 1), $params), 'id'));
    }
    $ids = input('ids', []);
    return is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
}

/** POST /families/bulk — add a note, set status, add or remove a tag, or export the chosen families. */
function families_bulk(): void
{
    Auth::require();
    $f = family_filters();
    $back = '/families' . (($qs = http_build_query(family_filter_query($f))) ? '?' . $qs : '');
    $ids = bulk_ids('families', 'family_where', $f);
    if (!$ids) {
        flash('Tick at least one family first.', 'bad');
        redirect($back);
    }
    if (count($ids) > BULK_MAX) {
        flash('That\'s more than ' . number_format(BULK_MAX) . ' families. Narrow the filters first.', 'bad');
        redirect($back);
    }
    $action = (string) input('action', '');
    $n = count($ids);
    if ($action === 'sms') {
        sms_compose($ids, $back);
    }
    if ($action === 'sms_tried') {
        sms_tried_confirm($ids, $back);
    }
    $in = implode(',', $ids);

    if ($action === 'export') {
        families_csv($ids, input('mailchimp') === '1');
    }

    if ($action === 'delete') {

        families_bulk_delete($ids, $back);

    }

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        switch ($action) {
            case 'note':
                $body = mb_substr((string) input('note', ''), 0, 5000);
                if ($body === '') {
                    throw new InvalidArgumentException('Type the note to add.');
                }
                foreach ($ids as $id) {
                    Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'body' => $body, 'user_id' => Auth::id()]);
                }
                $msg = "Note added to $n " . ($n === 1 ? 'family' : 'families') . '.';
                break;
            case 'status':
                $status = mb_substr(trim((string) input('new_status', '')), 0, 80);
                if ($status === '') {
                    throw new InvalidArgumentException('Pick the new status.');
                }
                $changed = (int) Db::value("SELECT COUNT(*) FROM families WHERE id IN ($in) AND (membership_status IS NULL OR membership_status <> ?)", [$status]);
                Db::run("UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id IN ($in)", [$status]);
                $msg = "Status set to “{$status}” on $changed " . ($changed === 1 ? 'family' : 'families') . ($changed < $n ? ' (' . ($n - $changed) . ' already had it)' : '') . '.';
                break;
            case 'tag_add':
                $name = tag_clean((string) input('tag_name', ''));
                if ($name === '') {
                    throw new InvalidArgumentException('Type or pick a tag.');
                }
                $added = 0;
                foreach ($ids as $id) {
                    $added += tag_add('family', $id, $name) ? 1 : 0;
                }
                $msg = "Tag “{$name}” added to $added " . ($added === 1 ? 'family' : 'families') . ($added < $n ? ' (' . ($n - $added) . ' already had it)' : '') . '.';
                break;
            case 'tag_remove':
                $tid = (int) Db::value('SELECT id FROM tags WHERE name = ?', [tag_clean((string) input('tag_name', ''))]);
                if (!$tid) {
                    throw new InvalidArgumentException('No tag with that name.');
                }
                $removed = Db::run("DELETE FROM taggings WHERE tag_id = ? AND related_type = 'family' AND related_id IN ($in)", [$tid])->rowCount();
                $msg = "Tag removed from $removed " . ($removed === 1 ? 'family' : 'families') . '.';
                break;
            default:
                throw new InvalidArgumentException('Pick what to do with the ticked families.');
        }
        $pdo->commit();
    } catch (InvalidArgumentException $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'bad');
        redirect($back);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('bulk_' . $action, 'family', null, ['count' => $n, 'ids' => array_slice($ids, 0, 200)]);
    flash($msg);
    redirect($back);
}

/* ---------- CSV export ---------- */

function csv_start(string $name): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store, private');
    echo "\xEF\xBB\xBF"; // so Excel reads £ and accents properly
}

/** Stop spreadsheet formulas being run from data (e.g. a name starting with "="). */
function csv_safe(mixed $v): string
{
    $v = (string) $v;
    return $v !== '' && str_contains('=+-@', $v[0]) && !preg_match('/^[+-]?\d[\d\s()\-]*$/', $v) ? "'" . $v : $v;
}

/** Families as CSV. Mailchimp layout: Email Address / First Name / Last Name / … and only families with an email. */
function families_csv(array $ids, bool $mailchimp): never
{
    $rows = [];
    foreach (array_chunk($ids, 1000) as $chunk) {
        $rows = array_merge($rows, Db::all(
            'SELECT f.*, (SELECT GROUP_CONCAT(CONCAT(c.first_name, IF(c.date_of_birth IS NULL, "", CONCAT(" (", TIMESTAMPDIFF(YEAR, c.date_of_birth, CURDATE()), ")"))) ORDER BY c.first_name SEPARATOR ", ")
                FROM children c WHERE c.family_id = f.id) AS child_names
             FROM families f WHERE f.id IN (' . implode(',', $chunk) . ') ORDER BY f.name'
        ));
    }
    $tags = tags_for('family', $ids);
    if ($mailchimp) {
        $rows = array_values(array_filter($rows, fn($r) => $r['email'] && filter_var($r['email'], FILTER_VALIDATE_EMAIL)));
    }
    audit('csv_export', 'family', null, ['count' => count($rows), 'mailchimp' => $mailchimp]);
    csv_start($mailchimp ? 'ops-mailchimp' : 'ops-families');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Email Address', 'First Name', 'Last Name', 'Phone Number', 'Address', 'Postcode', 'Status', 'Tags', 'Children', 'CS Ref', 'Direct Debit', 'Added'], ',', '"', '');
    foreach ($rows as $r) {
        $name = trim(preg_replace('/[^\p{L}\p{N}\s\'\-.]/u', ' ', (string) $r['name']));
        $parts = preg_split('/\s+/', $name, 2);
        fputcsv($out, array_map('csv_safe', [
            $r['email'],
            $parts[0] ?? '',
            $parts[1] ?? '',
            $r['phone'],
            implode(', ', array_filter([$r['address1'], $r['address2'], $r['city']])),
            $r['postcode'],
            $r['membership_status'],
            implode(', ', array_column($tags[(int) $r['id']] ?? [], 'name')),
            $r['child_names'],
            $r['legacy_id'],
            $r['dd_status'],
            $r['created_at'] ? substr($r['created_at'], 0, 10) : '',
        ]), ',', '"', '');
    }
    fclose($out);
    exit;
}

/** GET /families/export — everything matching the current filters. */
function families_export(): void
{
    Auth::require();
    [$whereSql, $params] = family_where(family_filters());
    $ids = array_map('intval', array_column(Db::all("SELECT f.id FROM families f WHERE $whereSql LIMIT 50000", $params), 'id'));
    if (!$ids) {
        flash('No families match those filters.', 'bad');
        redirect('/families');
    }
    families_csv($ids, input('mailchimp') === '1');
}

/* ---------- Children list ---------- */

function child_filters(): array
{
    return [
        'q' => (string) input('q', ''),
        'status' => (string) input('status', ''),
        'class' => (int) input('class', 0),
        'tag' => (int) input('tag', 0),
        'in_class' => (string) input('in_class', ''),
    ];
}

function child_where(array $f): array
{
    $where = ['1=1'];
    $params = [];
    if ($f['status'] !== '') {
        $where[] = 'c.status = ?';
        $params[] = $f['status'];
    }
    if ($f['class'] > 0) {
        $where[] = "EXISTS (SELECT 1 FROM enrolments e WHERE e.child_id = c.id AND e.programme_id = ? AND e.status = 'active')";
        $params[] = $f['class'];
    } elseif ($f['in_class'] === '1') {
        $where[] = "EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id
            WHERE e.child_id = c.id AND e.status = 'active' AND p.status = 'live' AND p.archived = 0
                AND p.type = 'class' AND p.name NOT LIKE '%holding credit%')";
    }
    if ($f['tag'] > 0) {
        $where[] = "EXISTS (SELECT 1 FROM taggings tg WHERE tg.related_type = 'child' AND tg.related_id = c.id AND tg.tag_id = ?)";
        $params[] = $f['tag'];
    }
    if ($f['q'] !== '') {
        $like = '%' . $f['q'] . '%';
        $where[] = '(CONCAT(c.first_name, " ", COALESCE(c.last_name, "")) LIKE ? OR fam.name LIKE ? OR fam.email LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    return [implode(' AND ', $where), $params];
}

function child_filter_query(array $f): array
{
    return array_filter(['q' => $f['q'], 'status' => $f['status'], 'class' => $f['class'] ?: '', 'tag' => $f['tag'] ?: '', 'in_class' => $f['in_class']], fn($v) => $v !== '');
}

/** Live and upcoming classes for the class filter. */
function class_filter_options(): array
{
    return Db::all("SELECT id, name, status FROM programmes WHERE archived = 0 AND status IN ('live','pending') ORDER BY status = 'live' DESC, name");
}

function children_index(): void
{
    Auth::require();
    $f = child_filters();
    [$offset, $per, $page] = paging(50);
    [$whereSql, $params] = child_where($f);
    $from = 'FROM children c LEFT JOIN families fam ON fam.id = c.family_id';
    $total = (int) Db::value("SELECT COUNT(*) $from WHERE $whereSql", $params);
    $rows = Db::all(
        "SELECT c.*, fam.name AS family_name,
            (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ' · ') FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                WHERE e.child_id = c.id AND e.status = 'active' AND p.status IN ('live','pending') AND p.archived = 0) AS classes
         $from WHERE $whereSql ORDER BY c.created_at DESC, c.id DESC LIMIT $per OFFSET $offset",
        $params
    );
    render('children/index', [
        'rows' => $rows, 'total' => $total, 'per' => $per, 'page' => $page, 'f' => $f,
        'tags' => tags_for('child', array_column($rows, 'id')),
        'allTags' => Db::all("SELECT t.id, t.name, COUNT(tg.related_id) AS n FROM tags t
            LEFT JOIN taggings tg ON tg.tag_id = t.id AND tg.related_type = 'child' WHERE t.kind = 'tag' GROUP BY t.id, t.name ORDER BY t.name"),
        'classes' => class_filter_options(),
        'title' => 'Children',
    ]);
}

function children_bulk(): void
{
    Auth::require();
    $f = child_filters();
    $back = '/children' . (($qs = http_build_query(child_filter_query($f))) ? '?' . $qs : '');
    if (input('all_matching') === '1') {
        [$whereSql, $params] = child_where($f);
        $ids = array_map('intval', array_column(Db::all("SELECT c.id FROM children c LEFT JOIN families fam ON fam.id = c.family_id WHERE $whereSql LIMIT " . (BULK_MAX + 1), $params), 'id'));
    } else {
        $ids = input('ids', []);
        $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
    }
    if (!$ids) {
        flash('Tick at least one child first.', 'bad');
        redirect($back);
    }
    if (count($ids) > BULK_MAX) {
        flash('That\'s more than ' . number_format(BULK_MAX) . ' children. Narrow the filters first.', 'bad');
        redirect($back);
    }
    $action = (string) input('action', '');
    $n = count($ids);
    $in = implode(',', $ids);
    if ($action === 'export') {
        children_csv($ids);
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        switch ($action) {
            case 'note':
                $body = mb_substr((string) input('note', ''), 0, 5000);
                if ($body === '') {
                    throw new InvalidArgumentException('Type the note to add.');
                }
                foreach ($ids as $id) {
                    Db::insert('notes', ['related_type' => 'child', 'related_id' => $id, 'body' => $body, 'user_id' => Auth::id()]);
                }
                $msg = "Note added to $n " . ($n === 1 ? 'child' : 'children') . '.';
                break;
            case 'status':
                $status = (string) input('new_status', '');
                if (!in_array($status, CHILD_STATUSES, true)) {
                    throw new InvalidArgumentException('Pick the new status.');
                }
                Db::run("UPDATE children SET status = ?, updated_at = NOW() WHERE id IN ($in)", [$status]);
                $msg = "Status set to “{$status}” on $n " . ($n === 1 ? 'child' : 'children') . '.';
                break;
            case 'tag_add':
                $name = tag_clean((string) input('tag_name', ''));
                if ($name === '') {
                    throw new InvalidArgumentException('Type or pick a tag.');
                }
                $added = 0;
                foreach ($ids as $id) {
                    $added += tag_add('child', $id, $name) ? 1 : 0;
                }
                $msg = "Tag “{$name}” added to $added " . ($added === 1 ? 'child' : 'children') . '.';
                break;
            case 'tag_remove':
                $tid = (int) Db::value('SELECT id FROM tags WHERE name = ?', [tag_clean((string) input('tag_name', ''))]);
                if (!$tid) {
                    throw new InvalidArgumentException('No tag with that name.');
                }
                $removed = Db::run("DELETE FROM taggings WHERE tag_id = ? AND related_type = 'child' AND related_id IN ($in)", [$tid])->rowCount();
                $msg = "Tag removed from $removed " . ($removed === 1 ? 'child' : 'children') . '.';
                break;
            default:
                throw new InvalidArgumentException('Pick what to do with the ticked children.');
        }
        $pdo->commit();
    } catch (InvalidArgumentException $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'bad');
        redirect($back);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('bulk_' . $action, 'child', null, ['count' => $n, 'ids' => array_slice($ids, 0, 200)]);
    flash($msg);
    redirect($back);
}

function children_csv(array $ids): never
{
    $rows = [];
    foreach (array_chunk($ids, 1000) as $chunk) {
        $rows = array_merge($rows, Db::all(
            "SELECT c.*, fam.name AS family_name, fam.email, fam.phone, fam.legacy_id AS family_ref,
                (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ' · ') FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                    WHERE e.child_id = c.id AND e.status = 'active' AND p.status IN ('live','pending') AND p.archived = 0) AS classes
             FROM children c LEFT JOIN families fam ON fam.id = c.family_id WHERE c.id IN (" . implode(',', $chunk) . ') ORDER BY c.last_name, c.first_name'
        ));
    }
    $tags = tags_for('child', $ids);
    audit('csv_export', 'child', null, ['count' => count($rows)]);
    csv_start('ops-children');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['First Name', 'Last Name', 'Date of Birth', 'Age', 'Status', 'Ability', 'Kit', 'Classes', 'Tags', 'Parent', 'Parent Email', 'Parent Phone', 'CS Ref'], ',', '"', '');
    foreach ($rows as $r) {
        $age = $r['date_of_birth'] ? (new DateTime($r['date_of_birth']))->diff(new DateTime('today'))->y : '';
        fputcsv($out, array_map('csv_safe', [
            $r['first_name'], $r['last_name'], $r['date_of_birth'], $age, $r['status'], $r['ability'], $r['kit'], $r['classes'],
            implode(', ', array_column($tags[(int) $r['id']] ?? [], 'name')), $r['family_name'], $r['email'], $r['phone'], $r['family_ref'],
        ]), ',', '"', '');
    }
    fclose($out);
    exit;
}

function children_export(): void
{
    Auth::require();
    [$whereSql, $params] = child_where(child_filters());
    $ids = array_map('intval', array_column(Db::all("SELECT c.id FROM children c LEFT JOIN families fam ON fam.id = c.family_id WHERE $whereSql LIMIT 50000", $params), 'id'));
    if (!$ids) {
        flash('No children match those filters.', 'bad');
        redirect('/children');
    }
    children_csv($ids);
}

/* ---------- Tags on a single family / child, and the tags page ---------- */

function tag_add_one(string $type, int $id, string $back): void
{
    Auth::require();
    $name = tag_clean((string) input('tag_name', ''));
    if ($name === '') {
        flash('Type a tag first.', 'bad');
    } elseif (tag_add($type, $id, $name)) {
        audit('tag_added', $type, $id, ['tag' => $name]);
        flash("Tagged “{$name}”.");
    } else {
        flash("Already tagged “{$name}”.");
    }
    redirect($back);
}

function families_tag_add(int $id): void
{
    Db::one('SELECT id FROM families WHERE id = ?', [$id]) ?? not_found();
    tag_add_one('family', $id, "/families/$id");
}

function children_tag_add(int $id): void
{
    Db::one('SELECT id FROM children WHERE id = ?', [$id]) ?? not_found();
    tag_add_one('child', $id, "/children/$id");
}

function families_tag_remove(int $id, int $tid): void
{
    Auth::require();
    tag_remove('family', $id, $tid);
    audit('tag_removed', 'family', $id, ['tag_id' => $tid]);
    flash('Tag removed.');
    redirect("/families/$id");
}

function children_tag_remove(int $id, int $tid): void
{
    Auth::require();
    tag_remove('child', $id, $tid);
    audit('tag_removed', 'child', $id, ['tag_id' => $tid]);
    flash('Tag removed.');
    redirect("/children/$id");
}

/** GET /tags — every tag with how many families and children have it. */
function tags_index(): void
{
    Auth::require();
    tag_kinds_ready();
    $kind = (string) input('kind', 'tag');
    $kind = isset(TAG_KINDS[$kind]) ? $kind : 'tag';
    $kindCounts = array_column(Db::all('SELECT kind, COUNT(*) AS n FROM tags GROUP BY kind'), 'n', 'kind');
    $rows = Db::all(
        "SELECT t.*, SUM(tg.related_type = 'family') AS families, SUM(tg.related_type = 'child') AS children,
            SUM(tg.source = '6b') AS from_6b
         FROM tags t LEFT JOIN taggings tg ON tg.tag_id = t.id WHERE t.kind = ? GROUP BY t.id ORDER BY t.name",
        [$kind]
    );
    // Sense check: how many of each tag's families are currently lapsed members
    $lapsedOnly = input('lapsed') === '1';
    $lapsed = array_column(Db::all("SELECT tg.tag_id, COUNT(*) AS n FROM taggings tg JOIN families f ON f.id = tg.related_id
        WHERE tg.related_type = 'family' AND f.membership_status LIKE 'Lapsed%' GROUP BY tg.tag_id"), 'n', 'tag_id');
    if ($lapsedOnly) {
        $rows = array_values(array_filter($rows, fn($r) => !empty($lapsed[$r['id']])));
        usort($rows, fn($a, $b) => ((int) $lapsed[$b['id']] <=> (int) $lapsed[$a['id']]) ?: strcasecmp($a['name'], $b['name']));
    }
    render('tags/index', ['rows' => $rows, 'lapsed' => $lapsed, 'lapsedOnly' => $lapsedOnly, 'kind' => $kind, 'kindCounts' => $kindCounts, 'title' => 'Tags']);
}

/** POST /tags/{id} — rename a tag, or merge it into another with the same name. */
function tags_rename(int $id): void
{
    Auth::require();
    $tag = Db::one('SELECT * FROM tags WHERE id = ?', [$id]) ?? not_found();
    $name = tag_clean((string) input('name', ''));
    if ($name === '') {
        flash('Type the new name.', 'bad');
        redirect('/tags');
    }
    $other = (int) Db::value('SELECT id FROM tags WHERE name = ? AND id <> ?', [$name, $id]);
    if ($other) {
        Db::run('INSERT IGNORE INTO taggings (tag_id, related_type, related_id, source, user_id, created_at)
                 SELECT ?, related_type, related_id, source, user_id, created_at FROM taggings WHERE tag_id = ?', [$other, $id]);
        Db::run('DELETE FROM tags WHERE id = ?', [$id]);
        audit('tag_merged', null, null, ['from' => $tag['name'], 'into' => $name]);
        flash("“{$tag['name']}” merged into “{$name}”.");
    } else {
        Db::run('UPDATE tags SET name = ? WHERE id = ?', [$name, $id]);
        audit('tag_renamed', null, null, ['from' => $tag['name'], 'to' => $name]);
        flash("Renamed to “{$name}”.");
    }
    redirect('/tags');
}

function tags_delete(int $id): void
{
    Auth::require();
    $tag = Db::one('SELECT * FROM tags WHERE id = ?', [$id]) ?? not_found();
    Db::run('DELETE FROM tags WHERE id = ?', [$id]);
    audit('tag_deleted', null, null, ['name' => $tag['name']]);
    flash("Tag “{$tag['name']}” deleted.");
    redirect('/tags');
}