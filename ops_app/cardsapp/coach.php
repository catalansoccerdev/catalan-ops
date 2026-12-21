<?php
declare(strict_types=1);

/*
 * Coaches' Dream Teams (Matt, 4 Dec 2026): "coaches on their login can have their own team to show off to the kids, every
 * day the coaches get 2 packs worth of coins to open on the pitches with the kids".
 * His answers: two Elite packs' worth a day (1,600 coins, setting dt_coach_daily), every day, and coins not spent are
 * gone at midnight (there's no stored balance: today's coins = the daily amount minus packs bought today).
 * Saturdays (Matt, 5 Dec 2026): "add 1000 extra coins to the coaches accounts on saturdays, we have more classes on a
 * saturday" (setting dt_coach_saturday, extra coins on top of the daily amount; 0 = no extra).
 *
 * A coach opens their Dream Team from the Dream Team tab in the coach area in Ops (personal PIN). Ops makes a one-time link (dt_coach_logins,
 * 2 minutes) to the cards app at /cards/coach/l/<token>, which signs that phone in as the coach (dt_coach_devices).
 * Coaches use the same shop packs, prices and odds as children (cardsapp/coins.php) and the same pack opening, but their
 * cards live in their own tables (dt_coach_*), so nothing a coach opens touches a child's collection, rewards or coins.
 *
 * Shared by the cards app (PHP 7.4) and Ops, so keep it PHP 7.4-compatible and give it a PDO.
 */

const DTCO_DAILY = 1600;            // two Elite packs
const DTCO_SATURDAY = 1000;         // extra on Saturdays, when there are more classes
const DTCO_LINK_MINUTES = 2;        // one-time link from Ops to the app
const DTCO_DEVICE_DAYS = 30;        // a coach's phone stays signed in this long
// Ops staff table (checked against live Ops, 4 Dec 2026): staff.name, and coaches are active staff with a personal PIN, as coach_me() in rotaplus.php
const DTCO_STAFF_NAME_SQL = 's.name';
const DTCO_STAFF_ACTIVE_SQL = ' AND s.active = 1 AND s.coach_pin_hash IS NOT NULL';

function dtco_settings(PDO $pdo): array
{
    $raw = [];
    foreach (dtcoin_all($pdo, "SELECT k, v FROM settings WHERE k IN ('dt_coach_on', 'dt_coach_daily', 'dt_coach_saturday')") as $r) {
        $raw[(string) $r['k']] = (string) $r['v'];
    }
    $daily = $raw['dt_coach_daily'] ?? '';
    $saturday = $raw['dt_coach_saturday'] ?? '';
    return [
        'on' => ($raw['dt_coach_on'] ?? '1') === '1',
        'daily' => dtcoin_digits($daily) ? (int) $daily : DTCO_DAILY,
        'saturday' => dtcoin_digits($saturday) ? (int) $saturday : DTCO_SATURDAY,
    ];
}

/** Whether a day (Y-m-d) is a Saturday. */
function dtco_is_saturday(string $day): bool
{
    $t = strtotime($day . ' 12:00:00');
    return $t !== false && date('N', $t) === '6';
}

/** A coach's coins for a day before spending: the daily amount, plus the Saturday extra on Saturdays. */
function dtco_allowance(array $s, ?string $day = null): int
{
    $day = $day ?? dtco_today();
    return (int) $s['daily'] + (dtco_is_saturday($day) ? (int) ($s['saturday'] ?? 0) : 0);
}

/** The day after a day (Y-m-d). */
function dtco_next_day(?string $day = null): string
{
    return date('Y-m-d', strtotime(($day ?? dtco_today()) . ' 12:00:00 +1 day'));
}

/** Today's date, the day coins belong to (the apps run on UK time). */
function dtco_today(): string
{
    return date('Y-m-d');
}

/** Coins spent on packs on a day. */
function dtco_spent(PDO $pdo, int $staffId, string $day): int
{
    $rows = dtcoin_all($pdo, 'SELECT COALESCE(SUM(coins), 0) AS spent FROM dt_coach_packs WHERE staff_id = ? AND day = ?', [$staffId, $day]);
    return (int) ($rows[0]['spent'] ?? 0);
}

/** A coach's coins for today: the day's allowance (daily, plus the Saturday extra) minus what they've spent today (never below 0). */
function dtco_balance(PDO $pdo, int $staffId, array $s, ?string $day = null): int
{
    if (!$s['on']) {
        return 0;
    }
    $day = $day ?? dtco_today();
    return max(0, dtco_allowance($s, $day) - dtco_spent($pdo, $staffId, $day));
}

/** Packs opened today, newest first. */
function dtco_packs_today(PDO $pdo, int $staffId, ?string $day = null): array
{
    return dtcoin_all($pdo, 'SELECT * FROM dt_coach_packs WHERE staff_id = ? AND day = ? ORDER BY id DESC', [$staffId, $day ?? dtco_today()]);
}

/** Every card a coach has, one row per design with copies (same shape as dtd_owned, so dtd_rating works on it). */
function dtco_owned(PDO $pdo, int $staffId): array
{
    return dtd_all(
        $pdo,
        "SELECT d.*, COALESCE(d.player_id, -d.id) AS pkey, x.copies, x.first_at
         FROM (SELECT design_id, COUNT(*) AS copies, MIN(created_at) AS first_at FROM dt_coach_collection WHERE staff_id = ? GROUP BY design_id) x
         JOIN dt_designs d ON d.id = x.design_id
         ORDER BY d.overall DESC, d.series, d.card_no",
        [$staffId]
    );
}

function dtco_formation(PDO $pdo, int $staffId): string
{
    $f = (string) dtd_val($pdo, 'SELECT formation FROM dt_coach_profiles WHERE staff_id = ?', [$staffId]);
    return isset(DTD_FORMATIONS[$f]) ? $f : DTD_FORMATION;
}

function dtco_set_formation(PDO $pdo, int $staffId, string $formation): bool
{
    if (!isset(DTD_FORMATIONS[$formation])) {
        return false;
    }
    dtd_q(
        $pdo,
        'INSERT INTO dt_coach_profiles (staff_id, formation) VALUES (?, ?) ON DUPLICATE KEY UPDATE formation = VALUES(formation)',
        [$staffId, $formation]
    );
    return true;
}

/** Team rating for a coach: same rules as a child's (starting eleven / 11, shown from the minimum number of players). */
function dtco_rating(PDO $pdo, int $staffId, ?array $owned = null): array
{
    return dtd_rating($owned ?? dtco_owned($pdo, $staffId), dtd_min_cards($pdo), dtco_formation($pdo, $staffId));
}

/**
 * Cards for a coach's pack: one Live card per rarity, any series, preferring players the coach hasn't got and not
 * repeating a card within the pack unless it has to. Null if a rarity has no Live cards.
 */
function dtco_pick(PDO $pdo, int $staffId, array $slots): ?array
{
    $picked = [];
    foreach ($slots as $r) {
        $not = $picked ? ' AND d.id NOT IN (' . implode(',', array_map('intval', $picked)) . ')' : '';
        $order = ' ORDER BY (SELECT COUNT(*) FROM dt_coach_collection k WHERE k.staff_id = ? AND k.design_id = d.id) > 0, RAND() LIMIT 1';
        $id = dtd_val($pdo, "SELECT d.id FROM dt_designs d WHERE d.status = 'live' AND d.rarity = ?" . $not . $order, [$r, $staffId]);
        if (!$id && $not !== '') {
            $id = dtd_val($pdo, "SELECT d.id FROM dt_designs d WHERE d.status = 'live' AND d.rarity = ?" . $order, [$r, $staffId]);
        }
        if (!$id) {
            return null;
        }
        $picked[] = (int) $id;
    }
    return $picked;
}

/**
 * Buy and open a pack for a coach with today's coins, in one locked transaction.
 * Returns ['ok' => true, 'pack_id' => n] or ['ok' => false, 'error' => closed|unknown|coins|notready].
 * $lucky (1-100) is for tests.
 */
function dtco_buy(PDO $pdo, int $staffId, string $type, ?string $day = null, ?int $lucky = null): array
{
    $day = $day ?? dtco_today();
    $cs = dtco_settings($pdo);
    $shop = dtcoin_settings($pdo);
    if (!$cs['on']) {
        return ['ok' => false, 'error' => 'closed'];
    }
    if (!isset($shop['packs'][$type])) {
        return ['ok' => false, 'error' => 'unknown'];
    }
    $pack = $shop['packs'][$type];
    $pdo->beginTransaction();
    try {
        // One purchase at a time for this coach: lock (or make) their profile row
        dtd_q($pdo, 'INSERT IGNORE INTO dt_coach_profiles (staff_id) VALUES (?)', [$staffId]);
        dtd_q($pdo, 'SELECT staff_id FROM dt_coach_profiles WHERE staff_id = ? FOR UPDATE', [$staffId]);
        if (dtco_balance($pdo, $staffId, $cs, $day) < (int) $pack['price']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'coins'];
        }
        $slots = dtcoin_roll($pack, dtcoin_live_rarities($pdo), $lucky);
        $picks = $slots !== null ? dtco_pick($pdo, $staffId, $slots) : null;
        if ($picks === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'notready'];
        }
        dtd_q($pdo, 'INSERT INTO dt_coach_packs (staff_id, pack, coins, day) VALUES (?, ?, ?, ?)', [$staffId, $type, (int) $pack['price'], $day]);
        $packId = (int) $pdo->lastInsertId();
        foreach ($picks as $i => $designId) {
            dtd_q($pdo, 'INSERT INTO dt_coach_collection (staff_id, design_id, pack_id, pack_slot) VALUES (?, ?, ?, ?)', [$staffId, $designId, $packId, $i + 1]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    return ['ok' => true, 'pack_id' => $packId];
}

/** What a card in a coach's pack means for their team: new | again | upgrade | version (like dtd_card_news). */
function dtco_card_news(PDO $pdo, int $collId): string
{
    $row = dtd_all(
        $pdo,
        'SELECT k.id, k.staff_id, k.design_id, d.overall, COALESCE(d.player_id, -d.id) AS pkey
         FROM dt_coach_collection k JOIN dt_designs d ON d.id = k.design_id WHERE k.id = ?',
        [$collId]
    );
    if (!$row) {
        return 'new';
    }
    $r = $row[0];
    $before = dtd_all(
        $pdo,
        'SELECT k.design_id, d.overall FROM dt_coach_collection k JOIN dt_designs d ON d.id = k.design_id
         WHERE k.staff_id = ? AND k.id < ? AND COALESCE(d.player_id, -d.id) = ?',
        [(int) $r['staff_id'], (int) $r['id'], (int) $r['pkey']]
    );
    if (!$before) {
        return 'new';
    }
    $top = 0;
    foreach ($before as $b) {
        if ((int) $b['design_id'] === (int) $r['design_id']) {
            return 'again';
        }
        $top = max($top, (int) $b['overall']);
    }
    return (int) $r['overall'] > $top ? 'upgrade' : 'version';
}

/** The cards in one of a coach's packs, in pack order, with nth copy and news. Empty if it isn't theirs. */
function dtco_pack_cards(PDO $pdo, int $staffId, int $packId): array
{
    $cards = dtd_all(
        $pdo,
        'SELECT d.*, k.pack_slot, k.id AS coll_id,
            (SELECT COUNT(*) FROM dt_coach_collection k2 WHERE k2.staff_id = k.staff_id AND k2.design_id = k.design_id AND k2.id <= k.id) AS nth
         FROM dt_coach_collection k JOIN dt_designs d ON d.id = k.design_id
         WHERE k.pack_id = ? AND k.staff_id = ? ORDER BY k.pack_slot',
        [$packId, $staffId]
    );
    foreach ($cards as &$c) {
        $c['news'] = dtco_card_news($pdo, (int) $c['coll_id']);
    }
    unset($c);
    return $cards;
}

/** One card in a coach's collection, with copies and first_at (null if they haven't got it). */
function dtco_card(PDO $pdo, int $staffId, int $designId): ?array
{
    $rows = dtd_all(
        $pdo,
        'SELECT d.*, x.copies, x.first_at FROM dt_designs d
         JOIN (SELECT design_id, COUNT(*) AS copies, MIN(created_at) AS first_at FROM dt_coach_collection WHERE staff_id = ? AND design_id = ? GROUP BY design_id) x ON x.design_id = d.id',
        [$staffId, $designId]
    );
    return $rows[0] ?? null;
}

/* ---------- signing in from Ops ---------- */

/** Make a one-time link token for a coach (Ops calls this from the coach area). */
function dtco_make_link(PDO $pdo, int $staffId): string
{
    $tok = bin2hex(random_bytes(32));
    dtd_q(
        $pdo,
        'INSERT INTO dt_coach_logins (staff_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . DTCO_LINK_MINUTES . ' MINUTE)',
        [$staffId, hash('sha256', $tok)]
    );
    return $tok;
}

/** Use a link token once: the coach's staff id, or null if it's unknown, used or out of date. */
function dtco_use_link(PDO $pdo, string $tok): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) {
        return null;
    }
    $st = dtd_q(
        $pdo,
        'UPDATE dt_coach_logins SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
        [hash('sha256', $tok)]
    );
    if ($st->rowCount() !== 1) {
        return null;
    }
    return (int) dtd_val($pdo, 'SELECT staff_id FROM dt_coach_logins WHERE token_hash = ?', [hash('sha256', $tok)]);
}

/* ---------- Ops: the coaches' list on Cards > Coins ---------- */

/** Every coach who has opened a pack: name, cards, different players, packs today and in all, last pack. */
function dtco_overview(PDO $pdo, ?string $day = null): array
{
    return dtd_all(
        $pdo,
        'SELECT s.id, ' . DTCO_STAFF_NAME_SQL . ' AS name,
            (SELECT COUNT(*) FROM dt_coach_collection k WHERE k.staff_id = s.id) AS cards,
            (SELECT COUNT(DISTINCT COALESCE(d.player_id, -d.id)) FROM dt_coach_collection k JOIN dt_designs d ON d.id = k.design_id WHERE k.staff_id = s.id) AS players,
            (SELECT COUNT(*) FROM dt_coach_packs p WHERE p.staff_id = s.id AND p.day = ?) AS today,
            (SELECT COUNT(*) FROM dt_coach_packs p WHERE p.staff_id = s.id) AS packs,
            (SELECT MAX(p.created_at) FROM dt_coach_packs p WHERE p.staff_id = s.id) AS last_at
         FROM staff s WHERE s.id IN (SELECT staff_id FROM dt_coach_packs)
         ORDER BY last_at DESC',
        [$day ?? dtco_today()]
    );
}
