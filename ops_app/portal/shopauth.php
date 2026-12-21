<?php
/*
 * Parent account sign-in for the kit shop (/shop) and Mega Cards (/megacards) (18 Dec 2026).
 *
 * A parent signed in at catalansoccer.com/account has the cs_cards_dev cookie for the whole site, so both shops
 * can tell who they are: no members' code for Mega Cards, their details filled in, a pick of their children,
 * and the order goes straight onto their family in Ops (never on the "To match" list).
 *
 * The shops only read the Ops database here, plus one row per order in shop_order_families (source kit|mega, the
 * shop's order number or Mega Cards ref, family, child), which the kit shop's database login can also write.
 * Ops Kit reads it to put a paid shop order on the family; the parent account reads it for "Your orders".
 * PHP 7.4 (the main site), and every name starts psa_ so it can't clash with either shop's functions.
 */

if (!function_exists('psa_parent')) {

    /** Every cs_cards_dev token the browser sent (an older /cards-only one can arrive too). */
    function psa_tokens(): array
    {
        $out = [];
        foreach (explode(';', (string) ($_SERVER['HTTP_COOKIE'] ?? '')) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2 && $kv[0] === 'cs_cards_dev' && preg_match('/^[a-f0-9]{64}$/', $kv[1])) {
                $out[] = $kv[1];
            }
        }
        if (!$out && isset($_COOKIE['cs_cards_dev']) && is_string($_COOKIE['cs_cards_dev']) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE['cs_cards_dev'])) {
            $out[] = $_COOKIE['cs_cards_dev'];
        }
        return array_values(array_unique($out));
    }

    /**
     * The signed-in parent's family, or null. Same rules as the parent account: a device that hasn't been
     * revoked (logged out) and is less than 180 days old.
     * Returns id, name, first_name, email, phone and kids [id, first_name, last_name, name, class].
     */
    function psa_parent(PDO $db): ?array
    {
        static $cache = [];
        $key = implode(',', psa_tokens());
        if ($key === '') {
            return null;
        }
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $fam = null;
        $st = $db->prepare(
            "SELECT f.id, f.name, f.email, f.email2, f.phone
             FROM dt_devices d JOIN families f ON f.id = d.family_id
             WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.created_at > NOW() - INTERVAL 180 DAY"
        );
        foreach (psa_tokens() as $tok) {
            $st->execute([hash('sha256', $tok)]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $fam = $row;
                break;
            }
        }
        if ($fam) {
            $fam['id'] = (int) $fam['id'];
            $parts = preg_split('/\s+/', trim((string) $fam['name']));
            $fam['first_name'] = $parts && $parts[0] !== '' ? (string) $parts[0] : '';
            $fam['email'] = trim((string) $fam['email']) !== '' ? trim((string) $fam['email']) : trim((string) $fam['email2']);
            $fam['phone'] = trim((string) $fam['phone']);
            $fam['kids'] = psa_kids($db, $fam['id']);
        }
        $cache[$key] = $fam;
        return $fam;
    }

    /** The family's children, each with their newest class as "Saturday 9:15am" ('' if none). */
    function psa_kids(PDO $db, int $familyId): array
    {
        $st = $db->prepare('SELECT id, first_name, last_name FROM children WHERE family_id = ? ORDER BY first_name, id');
        $st->execute([$familyId]);
        $kids = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $k) {
            $first = trim((string) $k['first_name']);
            $last = trim((string) $k['last_name']);
            $kids[] = ['id' => (int) $k['id'], 'first_name' => $first, 'last_name' => $last, 'name' => trim($first . ' ' . $last), 'class' => ''];
        }
        if (!$kids) {
            return [];
        }
        try {
            $ids = array_column($kids, 'id');
            $cl = $db->prepare(
                "SELECT e.child_id, p.name, p.day_of_week
                 FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                 WHERE e.child_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") AND e.status = 'active' AND e.trial = 0
                   AND p.type = 'class' AND p.archived = 0 AND p.status IN ('live','pending')
                   AND p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]'
                 ORDER BY p.starts_on DESC, p.id DESC"
            );
            $cl->execute($ids);
            $class = [];
            foreach ($cl->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cid = (int) $r['child_id'];
                if (!isset($class[$cid])) {
                    $class[$cid] = psa_class_label((string) $r['name'], (string) $r['day_of_week']);
                }
            }
            foreach ($kids as &$k) {
                $k['class'] = isset($class[$k['id']]) ? $class[$k['id']] : '';
            }
            unset($k);
        } catch (Throwable $ex) {
            error_log('shop parent sign-in: classes: ' . $ex->getMessage());
        }
        return $kids;
    }

    /** "S3. 9.15 Saturday (Jan-Mar 2027) Chris P3 NINO" → "Saturday 9:15am" (same rules as the parent account). */
    function psa_class_label(string $name, string $dayOfWeek): string
    {
        $day = '';
        foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
            if (stripos($name, $d) !== false || stripos($dayOfWeek, $d) !== false || ($dayOfWeek !== '' && strcasecmp(substr($dayOfWeek, 0, 3), substr($d, 0, 3)) === 0)) {
                $day = $d;
                break;
            }
        }
        $time = '';
        if (preg_match('/\b(\d{1,2})[.:](\d{2})\s*(am|pm)?(?![0-9])/i', $name, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $h = (int) $m[1];
            $time = $h . ':' . $m[2] . (!empty($m[3]) ? strtolower($m[3]) : (($h >= 8 && $h <= 11) ? 'am' : 'pm'));
        }
        return trim($day . ' ' . $time);
    }

    /** psa_parent() for the shops: never stops the shop working. $connect returns the Ops database connection. */
    function psa_parent_or_null(callable $connect): ?array
    {
        if (!psa_tokens()) {
            return null;
        }
        try {
            return psa_parent($connect());
        } catch (Throwable $ex) {
            error_log('shop parent sign-in: ' . $ex->getMessage());
            return null;
        }
    }

    /** Notes which family (and child) a shop order belongs to. Best effort: the order goes ahead either way. */
    function psa_link(PDO $db, string $source, string $ref, int $familyId, ?int $childId): bool
    {
        try {
            $db->prepare(
                'INSERT INTO shop_order_families (source, ref, family_id, child_id) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), child_id = VALUES(child_id)'
            )->execute([$source, $ref, $familyId, $childId]);
            return true;
        } catch (Throwable $ex) {
            error_log('shop parent sign-in: linking ' . $source . ' order ' . $ref . ' to family ' . $familyId . ': ' . $ex->getMessage());
            return false;
        }
    }

    /** The shop_order_families table (made on deploy by the Ops login; the kit shop's login can't create tables). */
    function psa_table_sql(): string
    {
        return "CREATE TABLE IF NOT EXISTS shop_order_families (
            source VARCHAR(10) NOT NULL,
            ref VARCHAR(20) NOT NULL,
            family_id INT UNSIGNED NOT NULL,
            child_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (source, ref),
            KEY idx_sof_family (family_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    /** One of the parent's children by id, or null. */
    function psa_kid(array $parent, int $childId): ?array
    {
        foreach ($parent['kids'] as $k) {
            if ($k['id'] === $childId) {
                return $k;
            }
        }
        return null;
    }

    /** One of the parent's children by the name typed or picked ("Leo", "Leo Smith"), or null if it isn't clear. */
    function psa_kid_by_name(array $parent, string $name): ?array
    {
        $want = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
        if ($want === '') {
            return null;
        }
        $full = [];
        $first = [];
        foreach ($parent['kids'] as $k) {
            if (mb_strtolower($k['name']) === $want) {
                $full[] = $k;
            }
            if (mb_strtolower($k['first_name']) === $want || mb_strtolower($k['first_name']) === strtok($want, ' ')) {
                $first[] = $k;
            }
        }
        if (count($full) === 1) {
            return $full[0];
        }
        return count($first) === 1 ? $first[0] : null;
    }
}
