<?php
declare(strict_types=1);

/*
 * Catalan Dream Team (18 Nov 2026): player versions, the team rating, Player of the Week bonus cards and the reward ladder.
 * Shared by the cards app (PHP 7.4) and Ops (controllers/dtcards.php), so keep it PHP 7.4-compatible and pass a PDO.
 *
 * Player versions (migration 044): a player (dt_players) can have several cards (dt_designs.player_id), e.g. a rare base
 * card, an elite "Best Season" and a legend edition (dt_designs.version holds the title). Each card is collected on its own,
 * but the team rating counts each player once, at their best version.
 *
 * Player of the Week: when a coach ticks a child as Player of the Week on a register (stars), the child earns coins. From
 * 3 Dec 2026 the register gives coins only: the child gets a printed Player of the Week card in class instead (see below).
 * The old digital bonus card (a random Live Player of the Week card to open in the app, stored in dt_collection with
 * star_id so each award gives one card) only comes back if setting dt_potw_cards is '1', once coins are switched on in Ops
 * (setting dt_coins_on), counting from the same date as coins (dt_coins_from).
 *
 * Rewards: milestones in the team rating (setting dt_reward_ladder, defaults below), plus completing a series. Each is
 * unlocked once per child per prestige level (dt_rewards, unique child + milestone + prestige). A milestone with a prize
 * (e.g. a free football collected at a camp) is 'unlocked' until staff mark it collected in Ops; one without a prize is
 * just a badge ('badge'). The second time a child reaches a milestone (after a prestige) they get its "after prestige"
 * prize instead (e.g. a shirt rather than another football).
 *
 * Team, upgrades and Prestige (migration 047): only dt_collection rows with state 'team' are in the child's team.
 *   - Upgrade: a child who has a card plus 3 swaps (setting dt_upgrade_swaps) can trade the swaps for the player's next
 *     version up. The swaps become state 'traded' (trade_id = the new card's row); the card they had stays.
 *   - Prestige: once Prestige opens (setting dt_prestige_from, the end of a term), a child with a full eleven (11 different
 *     players) can archive their whole team: every card becomes state 'archived', they reach the next prestige level
 *     (dt_prestige), get a purple badge and bonus coins (dt_prestige_coins, 300), and start collecting again.
 *
 * Formations (24 Nov 2026, migration 051): each child picks a formation (dt_profiles.formation, default 4-3-3). Every spot
 * takes a player from its line (keeper, defence, midfield, attack): the line's best players fill its spots, arranged so
 * that as many as possible play their own position, or at least their own side. The team rating is the starting eleven's average,
 * with an empty spot counting as 0, shown once the child has the minimum number of different players.
 *
 * Printed Player of the Week cards (3 Dec 2026, migration 056): a printed card with dt_codes.potw = 1 is a guaranteed Prime
 * or Legend: the roll skips the Base version. With 3 versions Prime 80 / Legend 20 (setting dt_scan_odds_potw), with 2
 * versions always Prime. Only players with 2 or more versions are printed as Player of the Week cards.
 *
 * Printed cards and Ballon d'Or (1 Dec 2026, migration 055):
 *   - Printed cards are one design per player (dt_codes.player_id). The version is rolled when the card is claimed, from the
 *     player's Live versions (not Player of the Week or Ballon d'Or), most common first: with 3 versions Base 75 / Prime 20 /
 *     Legend 5, with 2 versions Base 80 / Prime 20 (settings dt_scan_odds_3 and dt_scan_odds_2), with 1 always that one.
 *     The rolled card is stored in dt_codes.design_id, so a card taken back in Ops and added again gives the same version.
 *   - Ballon d'Or cards (rarity 'ballon') only come from the lucky card in Legend packs. They're never printed, never
 *     rolled at scan, never an upgrade, and don't count towards completing a series. They do count in the team rating.
 */

const DTD_LADDER = [
    ['rating' => 70, 'name' => 'Bronze Squad', 'prize' => '', 'prize2' => ''],
    ['rating' => 80, 'name' => 'Silver Squad', 'prize' => '', 'prize2' => ''],
    ['rating' => 85, 'name' => 'Elite Team', 'prize' => 'A free Catalan football, collected at a camp', 'prize2' => 'A Catalan shirt, collected at a camp'],
];
const DTD_SET = ['on' => true, 'name' => 'Legend status', 'prize' => 'A certificate presented in class'];
const DTD_MIN_SET = 5;          // a series needs at least this many Live cards before completing it counts
const DTD_FULL_TEAM = 11;       // players needed to prestige
const DTD_RANK = ['common' => 1, 'rare' => 2, 'elite' => 3, 'legend' => 4];
const DTD_SCAN_ODDS = [3 => [75, 20, 5], 2 => [80, 20]]; // chances (%) of each version at scan, by how many versions a player has
const DTD_POTW_ODDS = [80, 20]; // a printed Player of the Week card with 3 versions: Prime, Legend (%); with 2 versions always Prime
/* Formations: rows from attack to goal, each a list of spots (positions). */
const DTD_FORMATIONS = [
    '4-3-3' => [['LW', 'ST', 'RW'], ['CM', 'CM', 'CM'], ['LB', 'CB', 'CB', 'RB'], ['GK']],
    '4-4-2' => [['ST', 'ST'], ['LM', 'CM', 'CM', 'RM'], ['LB', 'CB', 'CB', 'RB'], ['GK']],
    '4-2-3-1' => [['ST'], ['CAM', 'CAM', 'CAM'], ['CDM', 'CDM'], ['LB', 'CB', 'CB', 'RB'], ['GK']],
    '3-5-2' => [['ST', 'ST'], ['CAM'], ['LM', 'CDM', 'CDM', 'RM'], ['CB', 'CB', 'CB'], ['GK']],
    '3-4-3' => [['LW', 'ST', 'RW'], ['LM', 'CM', 'CM', 'RM'], ['CB', 'CB', 'CB'], ['GK']],
    '5-3-2' => [['ST', 'ST'], ['CM', 'CM', 'CM'], ['LB', 'CB', 'CB', 'CB', 'RB'], ['GK']],
];
const DTD_FORMATION = '4-3-3';
const DTD_LINES = ['GK' => 'GK', 'LB' => 'DEF', 'CB' => 'DEF', 'RB' => 'DEF', 'LWB' => 'DEF', 'RWB' => 'DEF', 'CDM' => 'MID', 'CM' => 'MID',
    'CAM' => 'MID', 'LM' => 'MID', 'RM' => 'MID', 'LW' => 'FWD', 'RW' => 'FWD', 'ST' => 'FWD', 'CF' => 'FWD'];

function dtd_q(PDO $pdo, string $sql, array $p = []): PDOStatement
{
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st;
}

function dtd_all(PDO $pdo, string $sql, array $p = []): array
{
    return dtd_q($pdo, $sql, $p)->fetchAll(PDO::FETCH_ASSOC);
}

function dtd_val(PDO $pdo, string $sql, array $p = [])
{
    $v = dtd_q($pdo, $sql, $p)->fetchColumn();
    return $v === false ? null : $v;
}

function dtd_setting(PDO $pdo, string $k, string $default = ''): string
{
    $v = dtd_val($pdo, 'SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null || $v === '' ? $default : (string) $v;
}

/** Cut text to $n characters without breaking a letter in two. */
function dtd_cut(string $s, int $n): string
{
    return function_exists('mb_substr') ? (string) mb_substr($s, 0, $n) : substr($s, 0, $n);
}

/* ---------- collection and team rating ---------- */

/**
 * Every card (version) in a child's team, with how many copies. pkey identifies the player (cards made before versions
 * existed, or without a player, count as their own player). Traded and archived cards aren't in the team.
 */
function dtd_owned(PDO $pdo, int $childId): array
{
    return dtd_all(
        $pdo,
        "SELECT d.*, COALESCE(d.player_id, -d.id) AS pkey, x.copies, x.first_at
         FROM (SELECT design_id, COUNT(*) AS copies, MIN(created_at) AS first_at FROM dt_collection WHERE child_id = ? AND state = 'team' GROUP BY design_id) x
         JOIN dt_designs d ON d.id = x.design_id
         ORDER BY d.overall DESC, d.series, d.card_no",
        [$childId]
    );
}

/** Each player once, at their best version (highest Overall), best first. */
function dtd_best_versions(array $owned): array
{
    $best = [];
    foreach ($owned as $o) {
        $k = (string) $o['pkey'];
        if (!isset($best[$k]) || (int) $o['overall'] > (int) $best[$k]['overall']) {
            $best[$k] = $o;
        }
    }
    $best = array_values($best);
    usort($best, function ($a, $b) {
        if ((int) $a['overall'] !== (int) $b['overall']) {
            return (int) $b['overall'] <=> (int) $a['overall'];
        }
        return [(string) $a['series'], (int) $a['card_no']] <=> [(string) $b['series'], (int) $b['card_no']];
    });
    return $best;
}

function dtd_min_cards(PDO $pdo): int
{
    return max(1, (int) dtd_setting($pdo, 'dt_min_cards', '5'));
}

/** A card's line (GK, DEF, MID or FWD): its own line, or worked out from its position. */
function dtd_line_of(array $d): string
{
    $l = strtoupper((string) ($d['line'] ?? ''));
    if (in_array($l, ['GK', 'DEF', 'MID', 'FWD'], true)) {
        return $l;
    }
    return DTD_LINES[strtoupper((string) ($d['position'] ?? ''))] ?? 'MID';
}

/** L, R or C: the side of the pitch a position plays on. */
function dtd_side(string $pos): string
{
    $c = substr(strtoupper($pos), 0, 1);
    return $c === 'L' || $c === 'R' ? $c : 'C';
}

/** The child's formation (dt_profiles.formation), or 4-3-3. */
function dtd_formation(PDO $pdo, int $childId): string
{
    try {
        $f = (string) dtd_val($pdo, 'SELECT formation FROM dt_profiles WHERE child_id = ?', [$childId]);
    } catch (PDOException $e) {
        $f = '';                  // migration 051 not applied yet
    }
    return isset(DTD_FORMATIONS[$f]) ? $f : DTD_FORMATION;
}

function dtd_set_formation(PDO $pdo, int $childId, string $formation): bool
{
    if (!isset(DTD_FORMATIONS[$formation])) {
        return false;
    }
    dtd_q($pdo, 'INSERT INTO dt_profiles (child_id, formation) VALUES (?, ?) ON DUPLICATE KEY UPDATE formation = VALUES(formation)', [$childId, $formation]);
    return true;
}

/**
 * The starting eleven in a formation, from each player's best version (best first, as dtd_best_versions gives them).
 * For each line, its best players fill its spots, arranged so that as many as possible play their own position, then
 * their own side of the pitch (ties going to the better players). Returns rows of spots (pos, p = the card or null), the eleven, the subs
 * (everyone else, best first), how many spots are filled and the total Overall.
 */
function dtd_lineup(array $players, string $formation): array
{
    if (!isset(DTD_FORMATIONS[$formation])) {
        $formation = DTD_FORMATION;
    }
    $rows = [];
    foreach (DTD_FORMATIONS[$formation] as $r => $row) {
        foreach ($row as $c => $pos) {
            $rows[$r][$c] = ['pos' => $pos, 'line' => DTD_LINES[$pos], 'p' => null];
        }
    }
    $inXi = [];
    foreach (['GK', 'DEF', 'MID', 'FWD'] as $line) {
        $spots = [];
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $s) {
                if ($s['line'] === $line) {
                    $spots[] = [$r, $c];
                }
            }
        }
        $cands = [];
        foreach ($players as $p) {
            if (count($cands) < count($spots) && dtd_line_of($p) === $line) {
                $cands[] = $p;
            }
        }
        // Arrange them so as many as possible play their own position (or side); ties go to the better players
        $fit = [];
        foreach ($cands as $i => $p) {
            $pos = strtoupper((string) $p['position']);
            foreach ($spots as $j => [$r, $c]) {
                $fit[$i][$j] = ($pos === $rows[$r][$c]['pos'] ? 4 : 0) + (dtd_side($pos) === dtd_side($rows[$r][$c]['pos']) ? 2 : 0);
            }
        }
        $best = dtd_best_arrangement($cands, $fit, count($spots));
        foreach ($best as $i => $j) {
            [$r, $c] = $spots[$j];
            $rows[$r][$c]['p'] = $cands[$i];
            $inXi[(string) $cands[$i]['pkey']] = true;
        }
    }
    $xi = [];
    $total = 0;
    foreach ($rows as $row) {
        foreach ($row as $s) {
            if ($s['p'] !== null) {
                $xi[] = $s['p'];
                $total += (int) $s['p']['overall'];
            }
        }
    }
    usort($xi, function ($a, $b) {
        return (int) $b['overall'] <=> (int) $a['overall'];
    });
    $subs = [];
    foreach ($players as $p) {
        if (!isset($inXi[(string) $p['pkey']])) {
            $subs[] = $p;
        }
    }
    return ['formation' => $formation, 'rows' => $rows, 'xi' => $xi, 'subs' => $subs, 'filled' => count($xi), 'total' => $total];
}

/**
 * Which spot each candidate takes (candidate index => spot index), trying every arrangement (a line has at most 5 spots):
 * the most fit points (own position 4, own side 2), then the most fit points for the better players.
 */
function dtd_best_arrangement(array $cands, array $fit, int $nSpots): array
{
    $best = [];
    $bestKey = [-1, -1];
    $walk = function (int $i, array $used, array $map, int $pts, int $weighted) use (&$walk, &$best, &$bestKey, $cands, $fit, $nSpots) {
        if ($i === count($cands)) {
            if ($pts > $bestKey[0] || ($pts === $bestKey[0] && $weighted > $bestKey[1])) {
                $bestKey = [$pts, $weighted];
                $best = $map;
            }
            return;
        }
        for ($j = 0; $j < $nSpots; $j++) {
            if (isset($used[$j])) {
                continue;
            }
            $f = $fit[$i][$j];
            $walk($i + 1, $used + [$j => true], $map + [$i => $j], $pts + $f, $weighted + $f * (int) $cands[$i]['overall']);
        }
    };
    $walk(0, [], [], 0, 0);
    return $best;
}

/**
 * Team rating: the average Overall of the starting eleven in the child's formation (each player at their best version, an
 * empty spot counting as 0), shown once the child has at least the minimum number of different players (dt_min_cards, 5).
 * count = different players, cards = different collectable cards (not Player of the Week ones), best = the starting eleven,
 * lineup = the formation with every spot (dtd_lineup).
 */
function dtd_rating(array $owned, int $min, string $formation = DTD_FORMATION): array
{
    $players = dtd_best_versions($owned);
    $n = count($players);
    $lineup = dtd_lineup($players, $formation);
    $cards = 0;
    foreach ($owned as $o) {
        if ((string) $o['rarity'] !== 'potw') {
            $cards++;
        }
    }
    return [
        'count' => $n,
        'cards' => $cards,
        'min' => $min,
        'need' => max(0, $min - $n),
        'rating' => $n >= $min && $lineup['filled'] > 0 ? (int) round($lineup['total'] / 11) : null,
        'best' => $lineup['xi'],
        'lineup' => $lineup,
    ];
}

/** Collectable cards (Live or Retired, not Player of the Week or Ballon d'Or): what "x of y collected" counts. */
function dtd_collectable(PDO $pdo): int
{
    return (int) dtd_val($pdo, "SELECT COUNT(*) FROM dt_designs WHERE status IN ('live', 'retired') AND rarity NOT IN ('potw', 'ballon')");
}

/**
 * How a newly added card (dt_collection row $collId) compares with what the child had before it:
 * 'new' (a player they didn't have), 'again' (the same card again), 'upgrade' (a better version of a player they had)
 * or 'version' (another version of a player they had, not better).
 */
function dtd_card_news(PDO $pdo, int $collId): string
{
    $row = dtd_all(
        $pdo,
        'SELECT k.id, k.child_id, k.design_id, d.overall, COALESCE(d.player_id, -d.id) AS pkey
         FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id WHERE k.id = ?',
        [$collId]
    );
    if (!$row) {
        return 'new';
    }
    $r = $row[0];
    $before = dtd_all(
        $pdo,
        "SELECT k.design_id, d.overall FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id
         WHERE k.child_id = ? AND k.id < ? AND k.state <> 'archived' AND COALESCE(d.player_id, -d.id) = ?",
        [(int) $r['child_id'], (int) $r['id'], (int) $r['pkey']]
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

/** The other versions of a card's player, lowest first (for Ops and the card page). */
function dtd_versions(PDO $pdo, array $design): array
{
    if (empty($design['player_id'])) {
        return [$design];
    }
    return dtd_all($pdo, 'SELECT * FROM dt_designs WHERE player_id = ? ORDER BY overall, id', [(int) $design['player_id']]);
}

/* ---------- Player of the Week bonus cards ---------- */

/** When Player of the Week cards count from: the coins start date, or null while coins are switched off in Ops. */
function dtd_potw_from(PDO $pdo): ?string
{
    // Coins only from the register since 3 Dec 2026 (printed Player of the Week cards instead), unless dt_potw_cards is '1'
    if (dtd_setting($pdo, 'dt_coins_on', '0') !== '1' || dtd_setting($pdo, 'dt_potw_cards', '0') !== '1') {
        return null;
    }
    $v = dtd_setting($pdo, 'dt_coins_from', '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : date('Y-m-d');
}

/** Player of the Week awards (stars) since the start date whose bonus card hasn't been opened yet, oldest first. */
function dtd_potw_pending(PDO $pdo, int $childId): array
{
    if (dtd_potw_from($pdo) === null) {
        return [];
    }
    return dtd_all(
        $pdo,
        'SELECT s.id, s.session_date, s.programme_id FROM stars s
         WHERE s.child_id = ? AND s.session_date >= ? AND NOT EXISTS (SELECT 1 FROM dt_collection k WHERE k.star_id = s.id)
         ORDER BY s.session_date, s.id',
        [$childId, dtd_potw_from($pdo)]
    );
}

/** How many Live Player of the Week cards there are to give out. */
function dtd_potw_live(PDO $pdo): int
{
    return (int) dtd_val($pdo, "SELECT COUNT(*) FROM dt_designs WHERE status = 'live' AND rarity = 'potw'");
}

/** A random Live Player of the Week card for this child, preferring ones they haven't got; null if there are none. */
function dtd_potw_pick(PDO $pdo, int $childId): ?int
{
    $id = dtd_val(
        $pdo,
        "SELECT d.id FROM dt_designs d WHERE d.status = 'live' AND d.rarity = 'potw'
         ORDER BY (SELECT COUNT(*) FROM dt_collection k WHERE k.child_id = ? AND k.design_id = d.id AND k.state = 'team') > 0, RAND() LIMIT 1",
        [$childId]
    );
    return $id === null ? null : (int) $id;
}

/**
 * Give the bonus card for one award: adds it to the child's collection in a locked transaction (an award gives one card).
 * Returns the new dt_collection id, or null if the award is already used, isn't this child's, or there's no card to give.
 */
function dtd_potw_open(PDO $pdo, int $childId, int $starId): ?int
{
    $from = dtd_potw_from($pdo);
    if ($from === null) {
        return null;
    }
    $pdo->beginTransaction();
    try {
        $star = dtd_all($pdo, 'SELECT id FROM stars WHERE id = ? AND child_id = ? AND session_date >= ? FOR UPDATE', [$starId, $childId, $from]);
        $used = dtd_val($pdo, 'SELECT id FROM dt_collection WHERE star_id = ?', [$starId]);
        $design = $star && $used === null ? dtd_potw_pick($pdo, $childId) : null;
        if ($design === null) {
            $pdo->rollBack();
            return null;
        }
        dtd_q($pdo, "INSERT INTO dt_collection (child_id, design_id, star_id, source) VALUES (?, ?, ?, 'potw')", [$childId, $design, $starId]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex instanceof PDOException && (string) $ex->getCode() === '23000') {
            return null; // opened twice at the same moment: the unique star_id kept it to one card
        }
        throw $ex;
    }
}

/* ---------- rewards ---------- */

/** The ladder: rating milestones (lowest first) and the full-series reward. From setting dt_reward_ladder, or the defaults. */
function dtd_ladder(PDO $pdo): array
{
    $steps = DTD_LADDER;
    $set = DTD_SET;
    $raw = dtd_setting($pdo, 'dt_reward_ladder', '');
    if ($raw !== '') {
        $j = json_decode($raw, true);
        if (is_array($j) && isset($j['steps']) && is_array($j['steps'])) {
            $clean = [];
            foreach ($j['steps'] as $s) {
                $r = (int) ($s['rating'] ?? 0);
                $name = trim((string) ($s['name'] ?? ''));
                if ($r >= 1 && $r <= 99 && $name !== '') {
                    $clean[$r] = ['rating' => $r, 'name' => dtd_cut($name, 40), 'prize' => dtd_cut(trim((string) ($s['prize'] ?? '')), 160),
                        'prize2' => dtd_cut(trim((string) ($s['prize2'] ?? '')), 160)];
                }
            }
            ksort($clean);
            $steps = array_values($clean);
            if (isset($j['set']) && is_array($j['set'])) {
                $set = [
                    'on' => !empty($j['set']['on']),
                    'name' => dtd_cut(trim((string) ($j['set']['name'] ?? '')), 30) ?: DTD_SET['name'],
                    'prize' => dtd_cut(trim((string) ($j['set']['prize'] ?? '')), 160),
                ];
            }
        }
    }
    return ['steps' => $steps, 'set' => $set];
}

/** Series this child has collected every Live card of (not Player of the Week or Ballon d'Or cards; at least DTD_MIN_SET cards). */
function dtd_complete_series(PDO $pdo, int $childId): array
{
    $rows = dtd_all(
        $pdo,
        "SELECT d.series, COUNT(*) AS total,
            SUM(EXISTS (SELECT 1 FROM dt_collection k WHERE k.child_id = ? AND k.design_id = d.id AND k.state = 'team')) AS have
         FROM dt_designs d WHERE d.status = 'live' AND d.rarity NOT IN ('potw', 'ballon') GROUP BY d.series",
        [$childId]
    );
    $out = [];
    foreach ($rows as $r) {
        if ((int) $r['total'] >= DTD_MIN_SET && (int) $r['have'] === (int) $r['total']) {
            $out[] = (string) $r['series'];
        }
    }
    return $out;
}

/** Series progress for the app: [series => [have, total]] for series with enough cards to count. */
function dtd_series_progress(PDO $pdo, int $childId): array
{
    $rows = dtd_all(
        $pdo,
        "SELECT d.series, COUNT(*) AS total,
            SUM(EXISTS (SELECT 1 FROM dt_collection k WHERE k.child_id = ? AND k.design_id = d.id AND k.state = 'team')) AS have
         FROM dt_designs d WHERE d.status = 'live' AND d.rarity NOT IN ('potw', 'ballon') GROUP BY d.series ORDER BY MIN(d.id)",
        [$childId]
    );
    $out = [];
    foreach ($rows as $r) {
        if ((int) $r['total'] >= DTD_MIN_SET) {
            $out[(string) $r['series']] = [(int) $r['have'], (int) $r['total']];
        }
    }
    return $out;
}

/** The milestone key for completing a series (dt_rewards.milestone is 40 characters). */
function dtd_set_key(string $series): string
{
    return 'set:' . substr(sha1($series), 0, 12);
}

/** The prize for a rating milestone: its usual prize the first time, its "after prestige" prize once the child has had it. */
function dtd_step_prize(array $step, bool $hadBefore): string
{
    return $hadBefore ? (string) ($step['prize2'] ?? '') : (string) $step['prize'];
}

/** Milestones the child unlocked at an earlier prestige level: [milestone => true]. */
function dtd_rewards_before(PDO $pdo, int $childId, int $level): array
{
    if ($level <= 0) {
        return [];
    }
    return array_flip(array_map('strval', array_column(dtd_all($pdo, 'SELECT DISTINCT milestone FROM dt_rewards WHERE child_id = ? AND prestige < ?', [$childId, $level]), 'milestone')));
}

/**
 * Unlock any rewards the child has reached at their current prestige level that they haven't had yet. Returns the ones
 * just unlocked (each ['milestone', 'reward', 'description', 'status']), so the app can celebrate them.
 */
function dtd_check_rewards(PDO $pdo, int $childId, ?array $rating = null): array
{
    $ladder = dtd_ladder($pdo);
    if ($rating === null) {
        $rating = dtd_rating(dtd_owned($pdo, $childId), dtd_min_cards($pdo), dtd_formation($pdo, $childId));
    }
    $level = dtd_prestige_level($pdo, $childId);
    $before = dtd_rewards_before($pdo, $childId, $level);
    $want = [];
    if ($rating['rating'] !== null) {
        foreach ($ladder['steps'] as $s) {
            if ($rating['rating'] >= $s['rating']) {
                $key = 'r' . $s['rating'];
                $want[$key] = ['name' => $s['name'], 'prize' => dtd_step_prize($s, isset($before[$key]))];
            }
        }
    }
    if ($ladder['set']['on']) {
        foreach (dtd_complete_series($pdo, $childId) as $series) {
            $want[dtd_set_key($series)] = ['name' => dtd_cut($ladder['set']['name'] . ': ' . $series, 40), 'prize' => $ladder['set']['prize']];
        }
    }
    if (!$want) {
        return [];
    }
    $have = array_flip(array_map('strval', array_column(dtd_all($pdo, 'SELECT milestone FROM dt_rewards WHERE child_id = ? AND prestige = ?', [$childId, $level]), 'milestone')));
    $new = [];
    foreach ($want as $key => $w) {
        if (isset($have[$key])) {
            continue;
        }
        $status = $w['prize'] !== '' ? 'unlocked' : 'badge';
        $st = dtd_q(
            $pdo,
            'INSERT IGNORE INTO dt_rewards (child_id, milestone, prestige, reward, description, status) VALUES (?, ?, ?, ?, ?, ?)',
            [$childId, $key, $level, $w['name'], $w['prize'] !== '' ? $w['prize'] : null, $status]
        );
        if ($st->rowCount() > 0) {
            $new[] = ['milestone' => $key, 'reward' => $w['name'], 'description' => $w['prize'], 'status' => $status];
        }
    }
    return $new;
}

/** A child's rewards (every prestige level), oldest first. */
function dtd_rewards(PDO $pdo, int $childId): array
{
    return dtd_all($pdo, "SELECT * FROM dt_rewards WHERE child_id = ? AND status <> 'void' ORDER BY unlocked_at, id", [$childId]);
}

/* ---------- upgrades: trade swaps for the next version up ---------- */

/** How many swaps (spare copies, on top of the one in the team) an upgrade takes. */
function dtd_upgrade_swaps(PDO $pdo): int
{
    $n = (int) dtd_setting($pdo, 'dt_upgrade_swaps', '3');
    return $n >= 1 && $n <= 20 ? $n : 3;
}

/**
 * The next version up of a card's player: the lowest Live version (not Player of the Week or Ballon d'Or) that's a higher
 * rarity, or the same rarity with a higher Overall. Null if there isn't one (or the card has no player, or is a Player of the
 * Week or Ballon d'Or card).
 */
function dtd_next_version(PDO $pdo, array $design): ?array
{
    $rank = DTD_RANK[(string) $design['rarity']] ?? 0;
    if (empty($design['player_id']) || $rank === 0) {
        return null;
    }
    $best = null;
    foreach (dtd_all($pdo, "SELECT * FROM dt_designs WHERE player_id = ? AND id <> ? AND status = 'live' AND rarity NOT IN ('potw', 'ballon')", [(int) $design['player_id'], (int) $design['id']]) as $v) {
        $r = DTD_RANK[(string) $v['rarity']] ?? 0;
        $above = $r > $rank || ($r === $rank && (int) $v['overall'] > (int) $design['overall']);
        if (!$above) {
            continue;
        }
        $key = [$r, (int) $v['overall'], (int) $v['id']];
        if ($best === null || $key < $best[0]) {
            $best = [$key, $v];
        }
    }
    return $best === null ? null : $best[1];
}

/** Upgrades a child can make now: [['card' => owned row, 'to' => next version, 'swaps' => spare copies], ...]. */
function dtd_upgrades_ready(PDO $pdo, array $owned): array
{
    $need = dtd_upgrade_swaps($pdo);
    $out = [];
    foreach ($owned as $o) {
        if ((int) $o['copies'] - 1 < $need) {
            continue;
        }
        $to = dtd_next_version($pdo, $o);
        if ($to !== null) {
            $out[] = ['card' => $o, 'to' => $to, 'swaps' => (int) $o['copies'] - 1];
        }
    }
    return $out;
}

/**
 * Trade the swaps of one card for its player's next version up, in a locked transaction. The child keeps their first copy;
 * the newest swaps are traded. Returns the new dt_collection id, or null if they don't have enough swaps or there's no
 * version to upgrade to.
 */
function dtd_upgrade(PDO $pdo, int $childId, int $designId): ?int
{
    $need = dtd_upgrade_swaps($pdo);
    $pdo->beginTransaction();
    try {
        dtd_q($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]); // one upgrade or prestige at a time for this child
        $rows = array_map('intval', array_column(dtd_all(
            $pdo,
            "SELECT id FROM dt_collection WHERE child_id = ? AND design_id = ? AND state = 'team' ORDER BY id FOR UPDATE",
            [$childId, $designId]
        ), 'id'));
        $design = dtd_all($pdo, 'SELECT * FROM dt_designs WHERE id = ?', [$designId]);
        $to = $design && count($rows) - 1 >= $need ? dtd_next_version($pdo, $design[0]) : null;
        if ($to === null) {
            $pdo->rollBack();
            return null;
        }
        dtd_q($pdo, "INSERT INTO dt_collection (child_id, design_id, source) VALUES (?, ?, 'upgrade')", [$childId, (int) $to['id']]);
        $id = (int) $pdo->lastInsertId();
        $swaps = array_slice(array_reverse($rows), 0, $need);
        dtd_q(
            $pdo,
            "UPDATE dt_collection SET state = 'traded', state_at = NOW(), trade_id = ? WHERE id IN (" . implode(',', $swaps) . ") AND state = 'team'",
            [$id]
        );
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/* ---------- printed cards: the version rolled at scan (1 Dec 2026) ---------- */

/**
 * The versions a printed card of this player can give, most common first: the player's cards that aren't Player of the
 * Week or Ballon d'Or. Live ones only, unless $printable (Draft and Live: what can go in a print run).
 */
function dtd_scan_versions(PDO $pdo, int $playerId, bool $printable = false): array
{
    return dtd_all(
        $pdo,
        "SELECT * FROM dt_designs WHERE player_id = ? AND status " . ($printable ? "IN ('draft', 'live')" : "= 'live'") . " AND rarity NOT IN ('potw', 'ballon')
         ORDER BY FIELD(rarity, 'common', 'rare', 'elite', 'legend'), overall, card_no",
        [$playerId]
    );
}

/** Odds from a setting like '75,20,5': $n whole numbers adding up to 100, or null. */
function dtd_parse_scan_odds(string $raw, int $n): ?array
{
    if (!preg_match('/^\d{1,3}(,\d{1,3})*$/', trim($raw))) {
        return null;
    }
    $v = array_map('intval', explode(',', trim($raw)));
    return count($v) === $n && array_sum($v) === 100 ? $v : null;
}

/** Scan odds by how many versions a player has: [3 => [Base, Prime, Legend], 2 => [Base, Prime]] in %. */
function dtd_scan_odds(PDO $pdo): array
{
    $out = [];
    foreach (DTD_SCAN_ODDS as $n => $default) {
        $out[$n] = dtd_parse_scan_odds(dtd_setting($pdo, 'dt_scan_odds_' . $n, ''), $n) ?? $default;
    }
    return $out;
}

/** The chance (%) of each of $count versions, most common first. A player with 1 version always gives it; a 4th version is never given. */
function dtd_scan_chances(array $odds, int $count): array
{
    if ($count <= 0) {
        return [];
    }
    if ($count === 1) {
        return [100];
    }
    return array_pad(array_slice($odds[min($count, 3)], 0, $count), $count, 0);
}

/** The chance (%) a printed card of this card's player gives this card, or null if this card isn't given at scan. */
function dtd_scan_chance(PDO $pdo, array $design): ?int
{
    if (empty($design['player_id'])) {
        return null;
    }
    $versions = dtd_scan_versions($pdo, (int) $design['player_id']);
    $chances = dtd_scan_chances(dtd_scan_odds($pdo), count($versions));
    foreach ($versions as $i => $v) {
        if ((int) $v['id'] === (int) $design['id']) {
            return $chances[$i];
        }
    }
    return null;
}

/** A printed Player of the Week card's odds for a player with 3 versions: [Prime, Legend] in % (setting dt_scan_odds_potw). */
function dtd_potw_odds(PDO $pdo): array
{
    return dtd_parse_scan_odds(dtd_setting($pdo, 'dt_scan_odds_potw', ''), 2) ?? DTD_POTW_ODDS;
}

/**
 * The versions a printed card of this player can give, with their chances: [versions, chances (%)], most common first.
 * A Player of the Week card ($potw) never gives the Base version: with 3 versions Prime / Legend at dtd_potw_odds, with 2
 * always Prime. (A player who is down to 1 Live version gives that one, so the card still works.)
 */
function dtd_scan_table(PDO $pdo, int $playerId, bool $potw = false): array
{
    $versions = dtd_scan_versions($pdo, $playerId);
    if (!$potw || count($versions) < 2) {
        return [$versions, dtd_scan_chances(dtd_scan_odds($pdo), count($versions))];
    }
    $versions = array_slice($versions, 1);
    $chances = count($versions) === 1 ? [100] : array_pad(dtd_potw_odds($pdo), count($versions), 0);
    return [$versions, $chances];
}

/**
 * Roll which version a printed card gives ($potw: a Player of the Week card, never Base). $roll (1–100) is for tests;
 * normally random. Null if the player has no Live card yet.
 */
function dtd_scan_roll(PDO $pdo, int $playerId, ?int $roll = null, bool $potw = false): ?array
{
    [$versions, $chances] = dtd_scan_table($pdo, $playerId, $potw);
    if (!$versions) {
        return null;
    }
    $roll = $roll ?? random_int(1, 100);
    $upTo = 0;
    foreach ($versions as $i => $v) {
        $upTo += $chances[$i];
        if ($chances[$i] > 0 && $roll <= $upTo) {
            return $v;
        }
    }
    return $versions[0];
}

/* ---------- Prestige ---------- */

/** The child's prestige level (0 until they first prestige). */
function dtd_prestige_level(PDO $pdo, int $childId): int
{
    return (int) dtd_val($pdo, 'SELECT COALESCE(MAX(level), 0) FROM dt_prestige WHERE child_id = ?', [$childId]);
}

/** Prestige settings: open (from a date, e.g. the last day of term), the season's name, and the bonus coins. */
function dtd_prestige_settings(PDO $pdo): array
{
    $from = dtd_setting($pdo, 'dt_prestige_from', '');
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : null;
    $coins = dtd_setting($pdo, 'dt_prestige_coins', '300');
    return [
        'from' => $from,
        'open' => $from !== null && date('Y-m-d') >= $from,
        'name' => dtd_cut(dtd_setting($pdo, 'dt_prestige_name', ''), 60),
        'coins' => preg_match('/^\d{1,6}$/', $coins) ? (int) $coins : 300,
    ];
}

/**
 * Where a child stands with Prestige: level, whether it's open, whether they've already prestiged this season, how many more
 * players they need for a full eleven, and whether they can prestige now.
 */
function dtd_prestige_status(PDO $pdo, int $childId, array $rating): array
{
    $s = dtd_prestige_settings($pdo);
    $level = dtd_prestige_level($pdo, $childId);
    $done = $s['open'] && dtd_val($pdo, 'SELECT 1 FROM dt_prestige WHERE child_id = ? AND season = ?', [$childId, $s['from']]) !== null;
    $need = max(0, DTD_FULL_TEAM - (int) $rating['count']);
    return $s + ['level' => $level, 'done' => $done, 'need' => $need, 'can' => $s['open'] && !$done && $need === 0];
}

/**
 * Prestige: archive the child's whole team, move them up a level and add the bonus coins, in a locked transaction.
 * Returns the new level, or null if Prestige isn't open, they've already done it this season, or they don't have 11 players.
 */
function dtd_prestige(PDO $pdo, int $childId): ?int
{
    $pdo->beginTransaction();
    try {
        dtd_q($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]);
        $owned = dtd_owned($pdo, $childId);
        $rating = dtd_rating($owned, dtd_min_cards($pdo), dtd_formation($pdo, $childId));
        $st = dtd_prestige_status($pdo, $childId, $rating);
        if (!$st['can']) {
            $pdo->rollBack();
            return null;
        }
        $level = $st['level'] + 1;
        dtd_q(
            $pdo,
            'INSERT INTO dt_prestige (child_id, level, season, season_name, rating, players, cards, coins) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$childId, $level, $st['from'], $st['name'] !== '' ? $st['name'] : null, $rating['rating'], $rating['count'], array_sum(array_column($owned, 'copies')), $st['coins']]
        );
        dtd_q($pdo, "UPDATE dt_collection SET state = 'archived', state_at = NOW(), archived_level = ? WHERE child_id = ? AND state = 'team'", [$level, $childId]);
        if ($st['coins'] > 0) {
            dtd_q($pdo, "INSERT INTO dt_coins (child_id, coins, kind, note) VALUES (?, ?, 'prestige', ?)", [$childId, $st['coins'], 'Prestige ' . $level . ' bonus']);
        }
        $pdo->commit();
        return $level;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex instanceof PDOException && (string) $ex->getCode() === '23000') {
            return null; // pressed twice at the same moment: the unique level kept it to one
        }
        throw $ex;
    }
}

/** A child's past teams, newest first: each prestige level with its season, rating and the best eleven it archived. */
function dtd_past_teams(PDO $pdo, int $childId): array
{
    $out = [];
    foreach (dtd_all($pdo, 'SELECT * FROM dt_prestige WHERE child_id = ? ORDER BY level DESC', [$childId]) as $p) {
        $owned = dtd_all(
            $pdo,
            "SELECT d.*, COALESCE(d.player_id, -d.id) AS pkey, x.copies, x.first_at
             FROM (SELECT design_id, COUNT(*) AS copies, MIN(created_at) AS first_at FROM dt_collection
                   WHERE child_id = ? AND state = 'archived' AND archived_level = ? GROUP BY design_id) x
             JOIN dt_designs d ON d.id = x.design_id",
            [$childId, (int) $p['level']]
        );
        $p['best'] = array_slice(dtd_best_versions($owned), 0, DTD_FULL_TEAM);
        $out[] = $p;
    }
    return $out;
}
