<?php
declare(strict_types=1);

/*
 * Catalan Dream Team coins (Matt, 14 Nov 2026). Shared by the cards app (PHP 7.4) and Ops (controllers/dtcards.php),
 * so keep it PHP 7.4-compatible and give it a PDO rather than using either app's database helpers.
 *
 * Every child has their own coins. They're only ever earned, never bought:
 *   - a class ticked present on the register (attendance.attended = 1, any programme that isn't a camp)
 *   - Player of the Week (stars)
 *   - a camp day the child arrived at (camp_bookings.arrived_at), plus a top-up for a full camp week so the week
 *     totals the "full week" amount (the camp must have run at least 4 days that week, the child came to all of them,
 *     and the week's Friday has passed)
 * Earnings are worked out from those tables every time, from setting dt_coins_from, so unticking a register takes
 * them off again. dt_coins (migration 043) holds coins spent in the shop, coins staff give or take, and Prestige bonuses.
 *
 * Earning is off until Matt switches it on in Ops (setting dt_coins_on, 18 Nov 2026); switching it on sets dt_coins_from.
 * Every child also starts with starter coins (setting dt_coins_starter, 2,000), worked out live so new children get them too.
 *
 * The shop sells 3-card packs. Each pack has two set cards and one lucky card whose rarity is rolled from its odds
 * (changed in Ops). If the rolled rarity has no Live cards yet, the lucky card drops to the next rarity down that has some.
 * Ballon d'Or cards (1 Dec 2026) can only come from the lucky card in a Legend pack (1 in 100 to start with).
 */

const DTCOIN_WEEK_MIN_DAYS = 4;
const DTCOIN_RARITIES = ['common', 'rare', 'elite', 'legend', 'ballon']; // lowest first: a lucky card with no Live cards drops down this list
const DTCOIN_PACKS = [
    'common' => ['name' => 'Common pack', 'fixed' => ['common', 'common'], 'price' => 300, 'odds' => ['common' => 70, 'rare' => 20, 'elite' => 5, 'legend' => 5]],
    'rare' => ['name' => 'Rare pack', 'fixed' => ['common', 'rare'], 'price' => 500, 'odds' => ['rare' => 75, 'elite' => 17, 'legend' => 8]],
    'elite' => ['name' => 'Elite pack', 'fixed' => ['rare', 'elite'], 'price' => 800, 'odds' => ['elite' => 85, 'legend' => 15]],
    'legend' => ['name' => 'Legend pack', 'fixed' => ['elite', 'legend'], 'price' => 1200, 'odds' => ['elite' => 69, 'legend' => 30, 'ballon' => 1]],
];
const DTCOIN_DEFAULTS = ['class' => 100, 'potw' => 200, 'camp_day' => 200, 'camp_week' => 1200];
const DTCOIN_STARTER = 2000;
// dt_coins kinds that are bonuses (not shop spending or staff changes): Prestige, match wins, and the daily challenges (7 Dec 2026)
const DTCOIN_BONUS_KINDS = ['prestige', 'match', 'daily', 'pens', 'predict', 'quiz', 'cup']; // cup: the Champions Cup (17 Dec 2026)

/** Only digits (ctype may be missing on the main site's PHP). */
function dtcoin_digits(string $v): bool
{
    return (bool) preg_match('/^\d{1,9}$/', $v);
}

function dtcoin_all(PDO $pdo, string $sql, array $p = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Odds from a setting like 'rare:75,elite:17,legend:8'. Only rarities the pack allows, in the pack's order; any the setting
 * leaves out are 0. Null if they don't add up to 100.
 */
function dtcoin_parse_odds(string $raw, array $allowed): ?array
{
    $got = [];
    foreach (explode(',', $raw) as $part) {
        $bits = explode(':', trim($part));
        if (count($bits) === 2 && in_array($bits[0], $allowed, true) && dtcoin_digits(trim($bits[1]))) {
            $got[$bits[0]] = (int) trim($bits[1]);
        }
    }
    if (!$got || array_sum($got) !== 100) {
        return null;
    }
    $out = [];
    foreach ($allowed as $r) {
        $out[$r] = $got[$r] ?? 0;
    }
    return $out;
}

function dtcoin_odds_string(array $odds): string
{
    $parts = [];
    foreach ($odds as $r => $n) {
        $parts[] = $r . ':' . (int) $n;
    }
    return implode(',', $parts);
}

/** All coin and shop settings, with defaults for anything missing. */
function dtcoin_settings(PDO $pdo): array
{
    $raw = [];
    foreach (dtcoin_all($pdo, "SELECT k, v FROM settings WHERE k LIKE 'dt\\_coins\\_%' OR k LIKE 'dt\\_shop\\_%'") as $r) {
        $raw[(string) $r['k']] = (string) $r['v'];
    }
    $s = [];
    foreach (DTCOIN_DEFAULTS as $k => $default) {
        $v = $raw['dt_coins_' . $k] ?? '';
        $s[$k] = dtcoin_digits($v) ? (int) $v : $default;
    }
    $from = $raw['dt_coins_from'] ?? '';
    $s['from'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-d');
    $s['on'] = ($raw['dt_coins_on'] ?? '0') === '1';
    $starter = $raw['dt_coins_starter'] ?? '';
    $s['starter'] = dtcoin_digits($starter) ? (int) $starter : DTCOIN_STARTER;
    $s['open'] = ($raw['dt_shop_open'] ?? '1') === '1';
    $s['batch'] = (int) ($raw['dt_shop_batch'] ?? 0);
    $s['packs'] = [];
    foreach (DTCOIN_PACKS as $type => $p) {
        $price = $raw['dt_shop_' . $type . '_price'] ?? '';
        $p['price'] = dtcoin_digits($price) && (int) $price > 0 ? (int) $price : $p['price'];
        $p['odds'] = dtcoin_parse_odds($raw['dt_shop_' . $type . '_odds'] ?? '', array_keys($p['odds'])) ?? $p['odds'];
        $s['packs'][$type] = $p;
    }
    return $s;
}

/**
 * What a child has earned, newest first: [['date' => Y-m-d, 'kind' => class|potw|camp|week, 'coins' => n], ...].
 * Only once earning is switched on, from the start date, and nothing dated after today.
 */
function dtcoin_earnings(PDO $pdo, int $childId, array $s, ?string $today = null): array
{
    $today = $today ?? date('Y-m-d');
    $from = $s['from'];
    $out = [];
    if (empty($s['on'])) {
        return $out;
    }
    if ($s['class'] > 0) {
        foreach (dtcoin_all(
            $pdo,
            "SELECT s.session_date AS d FROM attendance a JOIN sessions s ON s.id = a.session_id JOIN programmes p ON p.id = s.programme_id
             WHERE a.child_id = ? AND a.attended = 1 AND p.type <> 'camp' AND s.session_date BETWEEN ? AND ?",
            [$childId, $from, $today]
        ) as $r) {
            $out[] = ['date' => (string) $r['d'], 'kind' => 'class', 'coins' => $s['class']];
        }
    }
    if ($s['potw'] > 0) {
        foreach (dtcoin_all($pdo, 'SELECT session_date AS d FROM stars WHERE child_id = ? AND session_date BETWEEN ? AND ?', [$childId, $from, $today]) as $r) {
            $out[] = ['date' => (string) $r['d'], 'kind' => 'potw', 'coins' => $s['potw']];
        }
    }
    if ($s['camp_day'] > 0 || $s['camp_week'] > 0) {
        $days = array_column(dtcoin_all(
            $pdo,
            'SELECT DISTINCT day FROM camp_bookings WHERE child_id = ? AND cancelled = 0 AND arrived_at IS NOT NULL AND day BETWEEN ? AND ? ORDER BY day',
            [$childId, $from, $today]
        ), 'day');
        $weeks = [];
        foreach ($days as $d) {
            if ($s['camp_day'] > 0) {
                $out[] = ['date' => (string) $d, 'kind' => 'camp', 'coins' => $s['camp_day']];
            }
            $monday = date('Y-m-d', strtotime($d . ' -' . ((int) date('N', strtotime($d)) - 1) . ' days'));
            $weeks[$monday][] = (string) $d;
        }
        foreach ($weeks as $monday => $mine) {
            $friday = date('Y-m-d', strtotime($monday . ' +4 days'));
            if ($s['camp_week'] <= 0 || $today <= $friday || $monday < $from) {
                continue;
            }
            $ran = (int) dtcoin_all(
                $pdo,
                'SELECT COUNT(DISTINCT day) AS n FROM camp_bookings WHERE cancelled = 0 AND arrived_at IS NOT NULL AND day BETWEEN ? AND ?',
                [$monday, date('Y-m-d', strtotime($monday . ' +6 days'))]
            )[0]['n'];
            $topUp = $s['camp_week'] - count($mine) * $s['camp_day'];
            if ($ran >= DTCOIN_WEEK_MIN_DAYS && count($mine) >= $ran && $topUp > 0) {
                $out[] = ['date' => end($mine), 'kind' => 'week', 'coins' => $topUp];
            }
        }
    }
    usort($out, function ($a, $b) {
        return strcmp($b['date'], $a['date']);
    });
    return $out;
}

/** Coins spent in the shop, given or taken by staff, and Prestige bonuses, newest first. */
function dtcoin_ledger(PDO $pdo, int $childId): array
{
    return dtcoin_all(
        $pdo,
        'SELECT k.id, k.coins, k.kind, k.pack, k.code_id, k.note, k.created_at, c.code
         FROM dt_coins k LEFT JOIN dt_codes c ON c.id = k.code_id WHERE k.child_id = ? ORDER BY k.created_at DESC, k.id DESC',
        [$childId]
    );
}

/**
 * A child's coins: balance, totals and every entry newest first (starter coins, earnings and ledger merged).
 * The starter coins have no date, so they come last.
 */
function dtcoin_account(PDO $pdo, int $childId, array $s, ?string $today = null): array
{
    $earned = dtcoin_earnings($pdo, $childId, $s, $today);
    $ledger = dtcoin_ledger($pdo, $childId);
    $entries = $earned;
    $starter = (int) ($s['starter'] ?? 0);
    if ($starter > 0) {
        $entries[] = ['date' => '', 'kind' => 'starter', 'coins' => $starter];
    }
    $spent = 0;
    $staff = 0;
    $bonus = 0;
    foreach ($ledger as $l) {
        if ($l['kind'] === 'shop') {
            $spent -= (int) $l['coins'];
        } elseif (in_array($l['kind'], DTCOIN_BONUS_KINDS, true)) {   // match: beating a coach (match.php); daily challenges (games.php)
            $bonus += (int) $l['coins'];
        } else {
            $staff += (int) $l['coins'];
        }
        $entries[] = ['date' => substr((string) $l['created_at'], 0, 10), 'at' => (string) $l['created_at'], 'kind' => (string) $l['kind'],
            'coins' => (int) $l['coins'], 'pack' => $l['pack'], 'note' => $l['note'], 'code_id' => $l['code_id'], 'code' => $l['code'], 'id' => (int) $l['id']];
    }
    usort($entries, function ($a, $b) {
        $c = strcmp($b['date'], $a['date']);
        return $c !== 0 ? $c : strcmp($b['at'] ?? '', $a['at'] ?? '');
    });
    $sum = array_sum(array_column($earned, 'coins'));
    $counts = ['class' => 0, 'potw' => 0, 'camp' => 0, 'week' => 0];
    foreach ($earned as $e) {
        $counts[$e['kind']]++;
    }
    return ['balance' => $starter + $sum - $spent + $staff + $bonus, 'starter' => $starter, 'earned' => $sum, 'spent' => $spent, 'staff' => $staff,
        'bonus' => $bonus, 'counts' => $counts, 'entries' => $entries];
}

/** Just the balance (for lists). */
function dtcoin_balance(PDO $pdo, int $childId, array $s): int
{
    return dtcoin_account($pdo, $childId, $s)['balance'];
}

/** Rarities that have at least one Live card, in any series. */
function dtcoin_live_rarities(PDO $pdo): array
{
    return array_column(dtcoin_all($pdo, "SELECT DISTINCT rarity FROM dt_designs WHERE status = 'live'"), 'rarity');
}

/** Can this pack be sold now? Its set cards need Live cards of their rarity. */
function dtcoin_pack_ready(array $pack, array $live): bool
{
    foreach ($pack['fixed'] as $r) {
        if (!in_array($r, $live, true)) {
            return false;
        }
    }
    return true;
}

/**
 * The rarities in a bought pack: the two set cards, then the lucky card rolled from the odds.
 * $roll (1–100) is for tests; normally random. A rolled rarity with no Live cards drops to the next one down that has some.
 * Null if the pack can't be sold yet.
 */
function dtcoin_roll(array $pack, array $live, ?int $roll = null): ?array
{
    if (!dtcoin_pack_ready($pack, $live)) {
        return null;
    }
    $roll = $roll ?? random_int(1, 100);
    $lucky = null;
    $upTo = 0;
    foreach ($pack['odds'] as $r => $pct) {
        $upTo += (int) $pct;
        if ($lucky === null && (int) $pct > 0 && $roll <= $upTo) {
            $lucky = $r;
        }
    }
    $lucky = $lucky ?? (string) array_key_first($pack['odds']);
    $rank = array_flip(DTCOIN_RARITIES);
    while (!in_array($lucky, $live, true) && $rank[$lucky] > 0) {
        $lucky = DTCOIN_RARITIES[$rank[$lucky] - 1];
    }
    if (!in_array($lucky, $live, true)) {
        $lucky = $pack['fixed'][count($pack['fixed']) - 1];
    }
    return array_merge($pack['fixed'], [$lucky]);
}

/**
 * The lucky-card chances as families should see them: a rarity with no Live cards yet adds its chance to the next rarity
 * down that has some (as dtcoin_roll does), and 0% chances are left out.
 */
function dtcoin_shown_odds(array $pack, array $live): array
{
    $rank = array_flip(DTCOIN_RARITIES);
    $out = [];
    foreach ($pack['odds'] as $r => $pct) {
        $to = (string) $r;
        while (!in_array($to, $live, true) && ($rank[$to] ?? 0) > 0) {
            $to = DTCOIN_RARITIES[$rank[$to] - 1];
        }
        if (!in_array($to, $live, true)) {
            $to = $pack['fixed'][count($pack['fixed']) - 1];
        }
        $out[$to] = ($out[$to] ?? 0) + (int) $pct;
    }
    $shown = [];
    foreach (DTCOIN_RARITIES as $r) {
        if (!empty($out[$r])) {
            $shown[$r] = $out[$r];
        }
    }
    return $shown;
}

/** How a coin entry reads to a family (and in Ops). */
function dtcoin_entry_label(array $e): string
{
    $labels = ['class' => 'Class', 'potw' => 'Player of the Week', 'camp' => 'Camp day', 'week' => 'Full camp week bonus', 'starter' => 'Starter coins'];
    if (isset($labels[$e['kind']])) {
        return $labels[$e['kind']];
    }
    if ($e['kind'] === 'shop') {
        return DTCOIN_PACKS[(string) $e['pack']]['name'] ?? 'Pack';
    }
    return (string) ($e['note'] ?? '') !== '' ? (string) $e['note'] : 'From Catalan Soccer';
}
