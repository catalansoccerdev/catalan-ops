<?php
declare(strict_types=1);

/*
 * Shared helpers for tags, family credits and kit stock.
 * Loaded on every request (and by the importers), so keep it free of page code.
 */

/* ---------- Tags ---------- */

/** Tidy a tag name: trimmed, single spaces, max 60 chars. */
function tag_clean(string $name): string
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 60);
}

/** Id of the tag with this name, creating it if needed (names are matched ignoring case). */
function tag_id(string $name): ?int
{
    $name = tag_clean($name);
    if ($name === '') {
        return null;
    }
    $id = Db::value('SELECT id FROM tags WHERE name = ?', [$name]);
    if ($id) {
        return (int) $id;
    }
    Db::run('INSERT IGNORE INTO tags (name) VALUES (?)', [$name]);
    if (function_exists('tag_kinds_ready')) {
        tag_kinds_ready();
        Db::run("UPDATE tags SET kind = ? WHERE name = ? AND kind = 'tag'", [tag_kind_of($name), $name]);
    }
    return (int) Db::value('SELECT id FROM tags WHERE name = ?', [$name]);
}

/** Add a tag to a family or child. Returns true if it was newly added. */
function tag_add(string $type, int $id, string $name, string $source = 'ops'): bool
{
    $tid = tag_id($name);
    if (!$tid || !in_array($type, ['family', 'child'], true)) {
        return false;
    }
    return Db::run(
        'INSERT IGNORE INTO taggings (tag_id, related_type, related_id, source, user_id) VALUES (?, ?, ?, ?, ?)',
        [$tid, $type, $id, $source, Auth::id()]
    )->rowCount() > 0;
}

function tag_remove(string $type, int $id, int $tagId): void
{
    Db::run('DELETE FROM taggings WHERE tag_id = ? AND related_type = ? AND related_id = ?', [$tagId, $type, $id]);
}

/** Tags for a set of records: [record id => [['id'=>, 'name'=>], ...]]. */
function tags_for(string $type, array $ids, ?array $kinds = ['tag']): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    if (function_exists('tag_kinds_ready')) {
        tag_kinds_ready();
    }
    // Only real tags unless asked: payment references (RC, one-off, DD ref, SO) are shown separately
    $kindSql = $kinds ? " AND t.kind IN ('" . implode("','", array_map(fn($k) => preg_replace('/[^a-z]/', '', (string) $k), $kinds)) . "')" : '';
    $out = [];
    $rows = Db::all(
        'SELECT tg.related_id, t.id, t.name, t.kind, tg.source FROM taggings tg JOIN tags t ON t.id = tg.tag_id
         WHERE tg.related_type = ? AND tg.related_id IN (' . implode(',', $ids) . ')' . $kindSql . ' ORDER BY t.name',
        [$type]
    );
    foreach ($rows as $r) {
        $out[(int) $r['related_id']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'source' => $r['source'], 'kind' => $r['kind']];
    }
    return $out;
}

/** All tag names, for the type-ahead lists. */
function tag_names(): array
{
    return array_column((function_exists('tag_kinds_ready') ? tag_kinds_ready() : null) ?? Db::all("SELECT name FROM tags WHERE kind = 'tag' ORDER BY name"), 'name');
}

/** Split a 6B tags field ("NEW, GPS" or "NEW GPS") into names. */
function tags_parse(string $raw): array
{
    $raw = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($raw === '') {
        return [];
    }
    $parts = preg_split(str_contains($raw, ',') || str_contains($raw, ';') || str_contains($raw, '|') ? '/[,;|]+/' : '/\s+/', $raw);
    $out = [];
    foreach ($parts as $p) {
        $p = tag_clean($p);
        if ($p !== '') {
            $out[mb_strtolower($p)] = $p;
        }
    }
    return array_values($out);
}

/**
 * Make a record's 6B tags match the 6B tags field. Tags added in Ops are never touched;
 * tags that came from 6B and are no longer there are taken off.
 */
function tags_sync_6b(string $type, int $id, string $raw): void
{
    $want = [];
    foreach (tags_parse($raw) as $name) {
        $tid = tag_id($name);
        if ($tid) {
            $want[$tid] = true;
            Db::run(
                'INSERT IGNORE INTO taggings (tag_id, related_type, related_id, source) VALUES (?, ?, ?, ?)',
                [$tid, $type, $id, '6b']
            );
        }
    }
    $have = Db::all("SELECT tag_id FROM taggings WHERE related_type = ? AND related_id = ? AND source = '6b'", [$type, $id]);
    foreach ($have as $h) {
        if (!isset($want[(int) $h['tag_id']])) {
            tag_remove($type, $id, (int) $h['tag_id']);
        }
    }
}

/** Small coloured chips for a list of tags. */
function tag_chips(array $tags, ?string $removeBase = null): string
{
    $h = '';
    foreach ($tags as $t) {
        $h .= '<span class="tag">' . e($t['name']);
        if ($removeBase) {
            $h .= '<form method="post" action="' . e($removeBase . '/' . (int) $t['id'] . '/remove') . '">' . csrf_field()
                . '<button class="tag-x" title="Remove tag ' . e($t['name']) . '" aria-label="Remove tag ' . e($t['name']) . '">×</button></form>';
        }
        $h .= '</span> ';
    }
    return $h;
}

/* ---------- Family credits ---------- */

/** Credit a family has available (sum of the ledger). */
function credit_balance(int $familyId): float
{
    return round((float) Db::value('SELECT COALESCE(SUM(amount), 0) FROM family_credits WHERE family_id = ?', [$familyId]), 2);
}

function credit_add(int $familyId, float $amount, string $reason, ?int $invoiceId = null, ?int $paymentId = null): int
{
    return Db::insert('family_credits', [
        'family_id' => $familyId,
        'amount' => round($amount, 2),
        'reason' => mb_substr($reason, 0, 255),
        'invoice_id' => $invoiceId,
        'payment_id' => $paymentId,
        'user_id' => Auth::id(),
    ]);
}

/* ---------- Kit stock ---------- */

/** Order statuses that mean the item has been taken out of stock. */
const KIT_TAKES_STOCK = ['ready', 'collected'];
const KIT_STATUSES = ['ordered' => 'Ordered', 'ready' => 'Ready to collect', 'collected' => 'Collected', 'cancelled' => 'Cancelled'];

/** Move a kit order to a new status, taking it out of / putting it back into stock as needed. */
function kit_set_status(array $order, string $to): void
{
    if (!isset(KIT_STATUSES[$to])) {
        return;
    }
    $needs = in_array($to, KIT_TAKES_STOCK, true);
    $taken = (int) $order['stock_taken'] === 1;
    $qty = (int) $order['quantity'];
    if ($needs && !$taken) {
        Db::run(
            'INSERT INTO product_stock (product_id, size, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity - ?',
            [$order['product_id'], $order['size'], -$qty, $qty]
        );
    } elseif (!$needs && $taken) {
        Db::run(
            'INSERT INTO product_stock (product_id, size, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?',
            [$order['product_id'], $order['size'], $qty, $qty]
        );
    }
    Db::run(
        'UPDATE kit_orders SET status = ?, stock_taken = ?,
         ready_at = CASE WHEN ? = \'ready\' THEN NOW() ELSE ready_at END,
         collected_at = CASE WHEN ? = \'collected\' THEN NOW() ELSE collected_at END
         WHERE id = ?',
        [$to, $needs ? 1 : 0, $to, $to, $order['id']]
    );
}

/* ---------- Membership status from class places ---------- */
// "Active Member / Live DD" → "Not Renewing / Live DD" when every one of the family's current class
// places is marked not renewing, then → "Lapsed Member / Live DD" once those classes have finished.

/** The part after the slash, e.g. "Live DD" from "Active Member / Live DD". */
function membership_suffix(?string $status): string
{
    $parts = explode('/', (string) $status, 2);
    return isset($parts[1]) ? trim($parts[1]) : '';
}

function membership_with(string $prefix, ?string $status): string
{
    $suffix = membership_suffix($status);
    return $suffix !== '' ? "$prefix / $suffix" : $prefix;
}

function membership_set(int $familyId, string $from, string $to, string $why): void
{
    Db::run('UPDATE families SET membership_status = ?, updated_at = NOW() WHERE id = ?', [$to, $familyId]);
    Db::insert('notes', [
        'related_type' => 'family', 'related_id' => $familyId, 'author_name' => 'Ops',
        'body' => "Membership status changed automatically: $from → $to ($why).",
    ]);
    audit('membership_auto', 'family', $familyId, ['from' => $from, 'to' => $to, 'why' => $why]);
}

/** [places, not renewing] across a family's children in classes that haven't finished. */
function family_places(int $familyId): array
{
    $r = Db::one(
        "SELECT COUNT(*) AS places, COALESCE(SUM(e.not_renewing = 1), 0) AS leaving
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE c.family_id = ? AND e.status = 'active' AND e.trial = 0 AND p.archived = 0 AND p.status IN ('live','pending')
           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE()) AND p.name NOT LIKE '%holding credit%'",
        [$familyId]
    );
    return [(int) $r['places'], (int) $r['leaving']];
}

/**
 * Bring a family's status in line with its class places. Returns the new status if it changed.
 * $allowBack lets a "Not Renewing" family go back to "Active Member" when a place is renewing again.
 */
function membership_sync_family(int $familyId, bool $allowBack = true): ?string
{
    $status = (string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$familyId]);
    [$places, $leaving] = family_places($familyId);
    if (stripos($status, 'active member') === 0 && $places > 0 && $leaving === $places) {
        $to = membership_with('Not Renewing', $status);
        membership_set($familyId, $status, $to, 'every class place is marked not renewing');
        return $to;
    }
    if ($allowBack && stripos($status, 'not renewing') === 0 && $places > $leaving) {
        $to = membership_with('Active Member', $status);
        membership_set($familyId, $status, $to, 'a class place is renewing again');
        return $to;
    }
    return null;
}

function membership_sync_child(int $childId): ?string
{
    $familyId = (int) Db::value('SELECT family_id FROM children WHERE id = ?', [$childId]);
    return $familyId ? membership_sync_family($familyId) : null;
}

/** Once a day (run from the dashboard and families list): catch up statuses, and lapse families whose classes have ended. */
function membership_daily_check(bool $force = false): void
{
    $today = date('Y-m-d');
    if (!$force && Db::value("SELECT v FROM settings WHERE k = 'membership_checked_on'") === $today) {
        return;
    }
    Db::run("INSERT INTO settings (k, v) VALUES ('membership_checked_on', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [$today]);
    $ids = Db::all(
        "SELECT DISTINCT c.family_id FROM enrolments e JOIN children c ON c.id = e.child_id
         JOIN families f ON f.id = c.family_id
         WHERE e.status = 'active' AND e.not_renewing = 1 AND f.membership_status LIKE 'Active Member%'"
    );
    foreach ($ids as $r) {
        membership_sync_family((int) $r['family_id'], false);
    }
    foreach (Db::all("SELECT id, membership_status FROM families WHERE membership_status LIKE 'Not Renewing%'") as $f) {
        [$places] = family_places((int) $f['id']);
        if ($places === 0) {
            membership_set((int) $f['id'], $f['membership_status'], membership_with('Lapsed Member', $f['membership_status']), 'their classes have finished');
        }
    }
}

/* ---------- Class prices when joining part-way through a term ---------- */

/** [sessions left from a date, sessions in the whole term] for a weekly class, or null if its dates or day aren't set. */
function class_sessions_left(array $p, ?string $from = null): ?array
{
    $days = ['Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7];
    $dow = $days[$p['day_of_week'] ?? ''] ?? null;
    if (!$dow || empty($p['starts_on']) || empty($p['ends_on'])) {
        return null;
    }
    $count = function (string $a, string $b) use ($dow): int {
        $d = new DateTime($a);
        $end = new DateTime($b);
        while ((int) $d->format('N') !== $dow) {
            $d->modify('+1 day');
        }
        $n = 0;
        while ($d <= $end) {
            $n++;
            $d->modify('+7 days');
        }
        return $n;
    };
    $from = max($from ?? date('Y-m-d'), $p['starts_on']);
    return [$from > $p['ends_on'] ? 0 : $count($from, $p['ends_on']), $count($p['starts_on'], $p['ends_on'])];
}

/** data-* attributes for a class option, so the form can suggest a part-term price. */
function class_price_attrs(array $c): string
{
    $s = class_sessions_left($c);
    return ' data-price="' . ($c['price'] !== null ? e(number_format((float) $c['price'], 2, '.', '')) : '') . '"'
        . ' data-left="' . ($s ? $s[0] : '') . '" data-total="' . ($s ? $s[1] : '') . '"';
}

/** The amount typed in the "Invoice amount" box, or the class price if it was left blank. */
function enrol_invoice_amount(array $programme): ?float
{
    $typed = parse_money(input('invoice_amount', ''));
    return $typed !== null ? $typed : ($programme['price'] !== null ? (float) $programme['price'] : null);
}

/** Invoice note when the amount differs from the class price. */
function enrol_invoice_note(array $programme, float $amount): ?string
{
    $why = mb_substr(trim((string) input('invoice_note', '')), 0, 200);
    if ($programme['price'] !== null && abs($amount - (float) $programme['price']) < 0.005) {
        return $why !== '' ? $why : null;
    }
    return 'Class price ' . money($programme['price'] ?? 0) . ', charged ' . money($amount) . ($why !== '' ? ': ' . $why : '');
}