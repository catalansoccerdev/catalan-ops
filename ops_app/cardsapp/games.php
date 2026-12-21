<?php
declare(strict_types=1);

/*
 * Catalan Dream Team daily challenges (Matt, 7 Dec 2026). Shared by the cards app (PHP 7.4) and Ops (controllers/dtcards.php),
 * so keep it PHP 7.4-compatible and give it a PDO rather than using either app's database helpers.
 *
 * Four things every child can do once a day (London date), each switched on and priced in Ops > Cards > Coins:
 *   - Daily reward: claim 20 coins every day the app is opened, building a streak of days in a row (dt_daily).
 *   - Penalty shootout: 5 penalties against the keeper. The child picks a corner; the keeper dives. Scoring chances fall kick
 *     by kick (100, 80, 60, 35, 15%), so the keeper "gets better" and 5 out of 5 is rare. 10 coins a goal (dt_pens).
 *     Whether a kick goes in is decided here, on the server, after the child has picked: a save puts the keeper in the
 *     child's corner, a goal sends him the wrong way.
 *   - Daily prediction: two coaches' Dream Teams (picked at random from those with a team, match.php) play at kick-off
 *     (18:00). Children pick the winner before then; the match is played with the match engine from the team sheets as they
 *     were when the fixture was made, a draw goes to penalties, and everyone who picked right gets 50 coins (dt_fixtures,
 *     dt_predictions). The fixture is settled the first time anyone opens the app after kick-off.
 *   - Stat quiz: two Live players of the same rarity (both outfield or both keepers) and one stat; pick who has more.
 *     50 coins for a right answer (dt_quiz). The question is made once per child per day and kept, so reloading can't change it.
 *
 * Coins go in dt_coins (kinds daily, pens, predict, quiz) and count as bonus coins (coins.php). Game coins are paid while
 * that game is switched on, whether or not class and camp earning (dt_coins_on) is on yet: they're earned in the app on the day.
 */

const DTG_DEFAULTS = [
    'daily' => ['on' => false, 'coins' => 20],
    'pens' => ['on' => false, 'coins' => 10, 'odds' => [100, 80, 60, 35, 15]],
    'predict' => ['on' => false, 'coins' => 50, 'kickoff' => '18:00'],
    'quiz' => ['on' => false, 'coins' => 50],
];
const DTG_KICKS = 5;
const DTG_ZONES = ['Top left', 'Top middle', 'Top right', 'Bottom left', 'Bottom middle', 'Bottom right'];
const DTG_QUIZ_RARITIES = ['common', 'rare', 'elite', 'legend'];
const DTG_STAT_NAMES = ['overall' => 'Overall rating', 'pace' => 'Pace', 'shooting' => 'Shooting', 'passing' => 'Passing',
    'dribbling' => 'Dribbling', 'defending' => 'Defending', 'physical' => 'Physical'];
const DTG_STAT_NAMES_GK = ['overall' => 'Overall rating', 'pace' => 'Diving', 'shooting' => 'Handling', 'passing' => 'Kicking',
    'dribbling' => 'Reflexes', 'defending' => 'Speed', 'physical' => 'Positioning'];
const DTG_STAT_SHORT = ['overall' => 'OVR', 'pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
const DTG_STAT_SHORT_GK = ['overall' => 'OVR', 'pace' => 'DIV', 'shooting' => 'HAN', 'passing' => 'KIC', 'dribbling' => 'REF', 'defending' => 'SPD', 'physical' => 'POS'];

/* ---------- settings ---------- */

/** Settings for the four games: on/off, coins, the penalty chances and the prediction kick-off time. */
function dtg_settings(PDO $pdo): array
{
    $raw = [];
    foreach (dtd_all($pdo, "SELECT k, v FROM settings WHERE k LIKE 'dt\\_daily\\_%' OR k LIKE 'dt\\_pens\\_%' OR k LIKE 'dt\\_predict\\_%' OR k LIKE 'dt\\_quiz\\_%'") as $r) {
        $raw[(string) $r['k']] = trim((string) $r['v']);
    }
    $s = DTG_DEFAULTS;
    foreach ($s as $g => $d) {
        $s[$g]['on'] = ($raw['dt_' . $g . '_on'] ?? '0') === '1';
        $c = $raw['dt_' . $g . '_coins'] ?? '';
        if (preg_match('/^\d{1,5}$/', $c)) {
            $s[$g]['coins'] = (int) $c;
        }
    }
    $odds = dtg_parse_odds($raw['dt_pens_odds'] ?? '');
    if ($odds !== null) {
        $s['pens']['odds'] = $odds;
    }
    $ko = $raw['dt_predict_kickoff'] ?? '';
    if (dtg_valid_time($ko)) {
        $s['predict']['kickoff'] = $ko;
    }
    return $s;
}

/**
 * Children the games are switched on for while they're off for everyone else (Matt, 7 Dec 2026: "put them on for Ben's account
 * with Ace so we can test"): setting dt_games_testers, child ids separated by commas.
 */
function dtg_testers(PDO $pdo): array
{
    $ids = [];
    foreach (explode(',', dtd_setting($pdo, 'dt_games_testers', '')) as $part) {
        if (preg_match('/^\s*(\d{1,10})\s*$/', $part, $m)) {
            $ids[] = (int) $m[1];
        }
    }
    return array_values(array_unique($ids));
}

/** The settings as one child sees them: every game switched on for a tester. */
function dtg_for_child(array $s, int $childId, array $testers): array
{
    if (in_array($childId, $testers, true)) {
        foreach (array_keys(DTG_DEFAULTS) as $g) {
            $s[$g]['on'] = true;
        }
    }
    return $s;
}

function dtg_is_tester(PDO $pdo, int $childId): bool
{
    return in_array($childId, dtg_testers($pdo), true);
}

/**
 * Test children can play every challenge again as often as they like (Matt, 7 Dec 2026: "give Ace's account an unlimited number
 * of challenges so I can test it and show it to others without using the daily limit up"). Playing again clears today's go at
 * that game (daily, pens or quiz) so it can be played from the start; coins already won are kept, so every go pays like a
 * normal one. Only for test children (the caller checks). Returns whether there was a go to clear.
 */
function dtg_again(PDO $pdo, int $childId, string $game, ?string $day = null): bool
{
    $tables = ['daily' => 'dt_daily', 'pens' => 'dt_pens', 'quiz' => 'dt_quiz'];
    if (!isset($tables[$game])) {
        return false;
    }
    $st = dtd_q($pdo, 'DELETE FROM ' . $tables[$game] . ' WHERE child_id = ? AND day = ?', [$childId, $day ?? dtg_today()]);
    return $st->rowCount() > 0;
}

/** Five scoring chances, one per kick, like '100,80,60,35,15'. Null unless there are five whole numbers from 0 to 100. */
function dtg_parse_odds(string $raw): ?array
{
    $parts = array_map('trim', explode(',', $raw));
    if (count($parts) !== DTG_KICKS) {
        return null;
    }
    $out = [];
    foreach ($parts as $p) {
        if (!preg_match('/^\d{1,3}$/', $p) || (int) $p > 100) {
            return null;
        }
        $out[] = (int) $p;
    }
    return $out;
}

function dtg_valid_time(string $t): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

/** "6pm", "6:30pm", "12pm". */
function dtg_time_label(string $hhmm): string
{
    $t = strtotime('2000-01-01 ' . $hhmm . ':00');
    return $t ? (date('i', $t) === '00' ? date('ga', $t) : date('g:ia', $t)) : $hhmm;
}

function dtg_today(): string
{
    return date('Y-m-d');
}

function dtg_lock_child(PDO $pdo, int $childId): bool
{
    return (bool) dtd_val($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]);
}

function dtg_coin(PDO $pdo, int $childId, int $coins, string $kind, string $note): int
{
    dtd_q($pdo, 'INSERT INTO dt_coins (child_id, coins, kind, note) VALUES (?, ?, ?, ?)', [$childId, $coins, $kind, dtd_cut($note, 160)]);
    return (int) $pdo->lastInsertId();
}

function dtg_rand(?callable $rng = null): float
{
    return $rng ? (float) $rng() : random_int(0, 999999) / 1000000;
}

/* ---------- daily reward and streak ---------- */

/** Days this child claimed a daily reward, newest first (the last 60). */
function dtg_daily_days(PDO $pdo, int $childId): array
{
    return array_map('strval', array_column(dtd_all($pdo, 'SELECT day FROM dt_daily WHERE child_id = ? ORDER BY day DESC LIMIT 60', [$childId]), 'day'));
}

/**
 * The streak: claimed today?, days in a row up to today (or up to yesterday while today is still to claim, so the streak
 * isn't shown as lost before the day is out), what claiming today would make it, and this week's strip (the last 7 days).
 */
function dtg_streak(array $days, ?string $today = null): array
{
    $today = $today ?? dtg_today();
    $set = array_flip($days);
    $claimed = isset($set[$today]);
    $n = 0;
    $d = $claimed ? $today : date('Y-m-d', strtotime($today . ' -1 day'));
    while (isset($set[$d])) {
        $n++;
        $d = date('Y-m-d', strtotime($d . ' -1 day'));
    }
    $week = [];
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime($today . ' -' . $i . ' day'));
        $week[] = ['day' => $day, 'label' => substr(date('D', strtotime($day)), 0, 1), 'done' => isset($set[$day]), 'today' => $i === 0];
    }
    return ['claimed' => $claimed, 'days' => $n, 'next' => $claimed ? $n : $n + 1, 'week' => $week];
}

/**
 * Claim today's daily reward (locked, so two taps can't claim twice). Returns ['ok' => true, 'coins' => n, 'streak' => …]
 * or ['ok' => false, 'error' => off|done].
 */
function dtg_daily_claim(PDO $pdo, int $childId, array $s, ?string $day = null): array
{
    if (!$s['daily']['on']) {
        return ['ok' => false, 'error' => 'off'];
    }
    $day = $day ?? dtg_today();
    $pdo->beginTransaction();
    try {
        dtg_lock_child($pdo, $childId);
        if (dtd_val($pdo, 'SELECT id FROM dt_daily WHERE child_id = ? AND day = ?', [$childId, $day])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'done'];
        }
        $coins = (int) $s['daily']['coins'];
        $streak = dtg_streak(array_merge([$day], dtg_daily_days($pdo, $childId)), $day);
        $coinId = $coins > 0 ? dtg_coin($pdo, $childId, $coins, 'daily', 'Daily reward' . ($streak['days'] > 1 ? ' (' . $streak['days'] . ' days in a row)' : '')) : null;
        dtd_q($pdo, 'INSERT INTO dt_daily (child_id, day, coins, coin_id) VALUES (?, ?, ?, ?)', [$childId, $day, $coins, $coinId]);
        $pdo->commit();
        return ['ok' => true, 'coins' => $coins, 'streak' => $streak];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/* ---------- penalty shootout ---------- */

/** Today's shootout for a child: kicks taken (each zone, keeper, scored), goals, coins, done. Null before the first kick. */
function dtg_pens_today(PDO $pdo, int $childId, ?string $day = null): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_pens WHERE child_id = ? AND day = ?', [$childId, $day ?? dtg_today()]);
    return $rows ? dtg_pens_row($rows[0]) : null;
}

function dtg_pens_row(array $r): array
{
    $kicks = json_decode((string) $r['kicks'], true);
    $r['kicks'] = is_array($kicks) ? $kicks : [];
    $r['taken'] = count($r['kicks']);
    $r['goals'] = (int) $r['goals'];
    $r['coins'] = (int) $r['coins'];
    $r['done'] = $r['taken'] >= DTG_KICKS;
    return $r;
}

/**
 * The keeper's dive: the child's corner for a save. For a goal he dives the wrong way, to a corner on the other side
 * (left or right for a shot down the middle), so it's clear he was beaten.
 */
function dtg_keeper_zone(int $zone, bool $scored, ?callable $rng = null): int
{
    if (!$scored) {
        return $zone;
    }
    $col = $zone % 3;
    $others = array_values(array_filter(range(0, count(DTG_ZONES) - 1), function ($z) use ($col) {
        return $z % 3 !== 1 && $z % 3 !== $col;
    }));
    return $others[min(count($others) - 1, (int) floor(dtg_rand($rng) * count($others)))];
}

/**
 * Take kick number $kickNo (1–5) at $zone (0–5) in today's shootout, in a locked transaction. A kick number that isn't the
 * next one (a double tap, an old page) takes nothing and returns the shootout as it is ('stale'). Coins for goals go into one
 * dt_coins row per shootout, kept up to date kick by kick, so leaving half way still keeps the coins for goals scored.
 * Returns ['ok' => true, 'kick' => [...]|null, 'pens' => today's shootout, 'stale' => bool] or ['ok' => false, 'error' => off|done|zone].
 */
function dtg_pens_kick(PDO $pdo, int $childId, array $s, int $kickNo, int $zone, ?string $day = null, ?callable $rng = null): array
{
    if (!$s['pens']['on']) {
        return ['ok' => false, 'error' => 'off'];
    }
    if ($zone < 0 || $zone >= count(DTG_ZONES)) {
        return ['ok' => false, 'error' => 'zone'];
    }
    $day = $day ?? dtg_today();
    $pdo->beginTransaction();
    try {
        dtg_lock_child($pdo, $childId);
        $rows = dtd_all($pdo, 'SELECT * FROM dt_pens WHERE child_id = ? AND day = ? FOR UPDATE', [$childId, $day]);
        if (!$rows) {
            dtd_q($pdo, "INSERT INTO dt_pens (child_id, day, kicks, goals, coins) VALUES (?, ?, '[]', 0, 0)", [$childId, $day]);
            $rows = dtd_all($pdo, 'SELECT * FROM dt_pens WHERE child_id = ? AND day = ? FOR UPDATE', [$childId, $day]);
        }
        $p = dtg_pens_row($rows[0]);
        if ($p['done']) {
            $pdo->commit();
            return ['ok' => false, 'error' => 'done', 'pens' => $p];
        }
        if ($kickNo !== $p['taken'] + 1) {
            $pdo->commit();
            return ['ok' => true, 'kick' => null, 'pens' => $p, 'stale' => true];
        }
        $chance = (int) ($s['pens']['odds'][$p['taken']] ?? 0);
        $scored = dtg_rand($rng) * 100 < $chance;
        $keeper = dtg_keeper_zone($zone, $scored, $rng);
        $kick = ['z' => $zone, 'k' => $keeper, 'g' => $scored ? 1 : 0];
        $p['kicks'][] = $kick;
        $goals = $p['goals'] + ($scored ? 1 : 0);
        $coins = $goals * (int) $s['pens']['coins'];
        $coinId = $p['coin_id'] !== null ? (int) $p['coin_id'] : null;
        if ($scored && $coins > 0) {
            $note = 'Penalty shootout: ' . $goals . ' goal' . ($goals === 1 ? '' : 's');
            if ($coinId === null) {
                $coinId = dtg_coin($pdo, $childId, $coins, 'pens', $note);
            } else {
                dtd_q($pdo, 'UPDATE dt_coins SET coins = ?, note = ? WHERE id = ? AND child_id = ?', [$coins, $note, $coinId, $childId]);
            }
        }
        dtd_q($pdo, 'UPDATE dt_pens SET kicks = ?, goals = ?, coins = ?, coin_id = ?, updated_at = NOW() WHERE id = ?',
            [json_encode($p['kicks']), $goals, $coinId !== null ? $coins : 0, $coinId, (int) $p['id']]);
        $pdo->commit();
        $p = dtg_pens_row(array_merge($rows[0], ['kicks' => json_encode($p['kicks']), 'goals' => $goals, 'coins' => $coinId !== null ? $coins : 0, 'coin_id' => $coinId]));
        return ['ok' => true, 'kick' => $kick + ['n' => $kickNo, 'chance' => $chance], 'pens' => $p, 'stale' => false];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** Who steps up for each kick: the child's best shooters from their starting eleven, or null with no players yet. */
function dtg_pens_takers(array $rating): array
{
    if (empty($rating['lineup'])) {
        return [];
    }
    $side = dtm_side($rating, '');
    return array_map(function ($p) {
        return (string) $p['short'];
    }, array_slice(dtm_takers($side), 0, DTG_KICKS));
}

/* ---------- stat quiz ---------- */

/** Stat names for a card (keepers' six stats are goalkeeping ones). */
function dtg_stat_names(string $line): array
{
    return $line === 'GK' ? DTG_STAT_NAMES_GK : DTG_STAT_NAMES;
}

/**
 * Make a question: a rarity with two or more players, two different players of that rarity (both keepers or both outfield),
 * and a stat where they differ. Null if there aren't enough Live cards.
 */
function dtg_quiz_make(PDO $pdo, ?callable $rng = null): ?array
{
    $cards = dtd_all($pdo, "SELECT id, player_id, rarity, line, overall, pace, shooting, passing, dribbling, defending, physical
        FROM dt_designs WHERE status = 'live' AND rarity IN ('" . implode("','", DTG_QUIZ_RARITIES) . "') ORDER BY id");
    $groups = [];
    foreach ($cards as $c) {
        $kind = $c['line'] === 'GK' ? 'gk' : 'out';
        $pk = $c['player_id'] !== null ? (int) $c['player_id'] : -(int) $c['id'];
        $groups[$c['rarity'] . ':' . $kind][$pk][] = $c;
    }
    // Outfield questions most of the time; a keepers' one only when that rarity has two keepers
    $keys = array_keys(array_filter($groups, function ($g) {
        return count($g) >= 2;
    }));
    if (!$keys) {
        return null;
    }
    $out = array_values(array_filter($keys, function ($k) {
        return substr($k, -4) === ':out';
    }));
    $gk = array_values(array_diff($keys, $out));
    $pool = $out && (!$gk || dtg_rand($rng) < 0.85) ? $out : $gk;
    for ($try = 0; $try < 40; $try++) {
        $key = $pool[min(count($pool) - 1, (int) floor(dtg_rand($rng) * count($pool)))];
        $players = array_values($groups[$key]);
        $i = (int) floor(dtg_rand($rng) * count($players));
        $j = (int) floor(dtg_rand($rng) * (count($players) - 1));
        if ($j >= $i) {
            $j++;
        }
        $i = min($i, count($players) - 1);
        $j = min($j, count($players) - 1);
        if ($i === $j) {
            continue;
        }
        $a = $players[$i][(int) floor(dtg_rand($rng) * count($players[$i])) % count($players[$i])];
        $b = $players[$j][(int) floor(dtg_rand($rng) * count($players[$j])) % count($players[$j])];
        $stats = array_values(array_filter(array_keys(DTG_STAT_NAMES), function ($st) use ($a, $b) {
            return (int) $a[$st] !== (int) $b[$st];
        }));
        if (!$stats) {
            continue;
        }
        $stat = $stats[min(count($stats) - 1, (int) floor(dtg_rand($rng) * count($stats)))];
        return ['a' => (int) $a['id'], 'b' => (int) $b['id'], 'stat' => $stat];
    }
    return null;
}

/** Today's question for a child (made the first time it's asked for, then kept), with both cards. Null if none can be made. */
function dtg_quiz_today(PDO $pdo, int $childId, ?string $day = null, ?callable $rng = null): ?array
{
    $day = $day ?? dtg_today();
    $q = dtg_quiz_row($pdo, $childId, $day);
    if ($q === null) {
        $made = dtg_quiz_make($pdo, $rng);
        if ($made === null) {
            return null;
        }
        dtd_q($pdo, 'INSERT IGNORE INTO dt_quiz (child_id, day, a_design, b_design, stat) VALUES (?, ?, ?, ?, ?)', [$childId, $day, $made['a'], $made['b'], $made['stat']]);
        $q = dtg_quiz_row($pdo, $childId, $day);
    }
    return $q;
}

function dtg_quiz_row(PDO $pdo, int $childId, string $day): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_quiz WHERE child_id = ? AND day = ?', [$childId, $day]);
    if (!$rows) {
        return null;
    }
    $q = $rows[0];
    $cards = [];
    foreach (dtd_all($pdo, 'SELECT * FROM dt_designs WHERE id IN (?, ?)', [(int) $q['a_design'], (int) $q['b_design']]) as $d) {
        $cards[(int) $d['id']] = $d;
    }
    if (!isset($cards[(int) $q['a_design']], $cards[(int) $q['b_design']])) {
        return null;           // a card was deleted in Ops
    }
    $q['a'] = $cards[(int) $q['a_design']];
    $q['b'] = $cards[(int) $q['b_design']];
    $q['stat'] = (string) $q['stat'];
    $names = dtg_stat_names((string) $q['a']['line']);
    $q['stat_name'] = $names[$q['stat']] ?? $q['stat'];
    $q['stat_short'] = ((string) $q['a']['line'] === 'GK' ? DTG_STAT_SHORT_GK : DTG_STAT_SHORT)[$q['stat']] ?? '';
    $q['right'] = (int) $q['a'][$q['stat']] > (int) $q['b'][$q['stat']] ? 'a' : 'b';
    $q['answered'] = $q['answer'] !== null;
    return $q;
}

/**
 * Answer today's question ('a' or 'b'), once (locked). Returns ['ok' => true, 'correct' => bool, 'coins' => n, 'quiz' => …]
 * or ['ok' => false, 'error' => off|none|done|pick].
 */
function dtg_quiz_answer(PDO $pdo, int $childId, array $s, string $pick, ?string $day = null): array
{
    if (!$s['quiz']['on']) {
        return ['ok' => false, 'error' => 'off'];
    }
    if ($pick !== 'a' && $pick !== 'b') {
        return ['ok' => false, 'error' => 'pick'];
    }
    $day = $day ?? dtg_today();
    $pdo->beginTransaction();
    try {
        dtg_lock_child($pdo, $childId);
        $q = dtg_quiz_row($pdo, $childId, $day);
        if ($q === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'none'];
        }
        if ($q['answered']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'done', 'quiz' => $q];
        }
        $correct = $pick === $q['right'];
        $coins = $correct ? (int) $s['quiz']['coins'] : 0;
        $coinId = $coins > 0 ? dtg_coin($pdo, $childId, $coins, 'quiz', 'Quiz: ' . $q[$q['right']]['name'] . ' has the higher ' . strtolower($q['stat_name'])) : null;
        dtd_q($pdo, 'UPDATE dt_quiz SET answer = ?, correct = ?, coins = ?, coin_id = ?, answered_at = NOW() WHERE id = ?', [$pick, $correct ? 1 : 0, $coins, $coinId, (int) $q['id']]);
        $pdo->commit();
        return ['ok' => true, 'correct' => $correct, 'coins' => $coins, 'quiz' => dtg_quiz_row($pdo, $childId, $day)];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/* ---------- daily prediction ---------- */

/** Coaches whose Dream Team has a team rating (the same coaches children can play, match.php). */
function dtg_coaches(PDO $pdo): array
{
    return dtm_opponents($pdo, 0);
}

/**
 * Today's fixture: made the first time it's asked for (two coaches at random, not yesterday's pair when there's a choice),
 * with both team sheets kept as they were, so coaches opening packs later in the day doesn't change it.
 * Null when fewer than two coaches have a team.
 */
function dtg_fixture_today(PDO $pdo, array $s, ?string $day = null, ?callable $rng = null): ?array
{
    $day = $day ?? dtg_today();
    $f = dtg_fixture_by_day($pdo, $day);
    if ($f !== null) {
        return $f;
    }
    $coaches = dtg_coaches($pdo);
    if (count($coaches) < 2) {
        return null;
    }
    $prev = dtg_fixture_by_day($pdo, date('Y-m-d', strtotime($day . ' -1 day')));
    $pairs = [];
    for ($i = 0; $i < count($coaches); $i++) {
        for ($j = $i + 1; $j < count($coaches); $j++) {
            $pair = [$coaches[$i]['id'], $coaches[$j]['id']];
            if ($prev && in_array((int) $prev['home_staff'], $pair, true) && in_array((int) $prev['away_staff'], $pair, true) && count($coaches) > 2) {
                continue;
            }
            $pairs[] = [$i, $j];
        }
    }
    $pick = $pairs[min(count($pairs) - 1, (int) floor(dtg_rand($rng) * count($pairs)))];
    if (dtg_rand($rng) < 0.5) {
        $pick = [$pick[1], $pick[0]];
    }
    $h = $coaches[$pick[0]];
    $a = $coaches[$pick[1]];
    $hs = dtm_side($h['ratingRow'], $h['team']);
    $as = dtm_side($a['ratingRow'], $a['team']);
    $detail = ['a' => $hs, 'b' => $as, 'names' => ['a' => $h['first_name'], 'b' => $a['first_name']]];
    dtd_q(
        $pdo,
        'INSERT IGNORE INTO dt_fixtures (day, home_staff, away_staff, home_rating, away_rating, chance, kickoff, detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$day, $h['id'], $a['id'], $hs['rating'], $as['rating'], dtm_win_chance($hs, $as), $day . ' ' . $s['predict']['kickoff'] . ':00', json_encode($detail, JSON_UNESCAPED_UNICODE)]
    );
    return dtg_fixture_by_day($pdo, $day);
}

function dtg_fixture_by_day(PDO $pdo, string $day): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_fixtures WHERE day = ?', [$day]);
    return $rows ? dtg_fixture_row($rows[0]) : null;
}

function dtg_fixture(PDO $pdo, int $id): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_fixtures WHERE id = ?', [$id]);
    return $rows ? dtg_fixture_row($rows[0]) : null;
}

function dtg_fixture_row(array $f): array
{
    $f['detail'] = json_decode((string) $f['detail'], true) ?: [];
    $f['result'] = $f['result'] !== null ? (json_decode((string) $f['result'], true) ?: []) : null;
    $f['names'] = $f['detail']['names'] ?? ['a' => '', 'b' => ''];
    $f['teams'] = ['a' => (string) ($f['detail']['a']['name'] ?? ''), 'b' => (string) ($f['detail']['b']['name'] ?? '')];
    $f['settled'] = $f['settled_at'] !== null;
    return $f;
}

/** Is it kick-off yet for this fixture? */
function dtg_kicked_off(array $f, ?int $now = null): bool
{
    return ($now ?? time()) >= strtotime((string) $f['kickoff']);
}

/**
 * Play any fixture whose kick-off has passed and pay everyone who picked the winner, each in one locked transaction.
 * Cheap when there's nothing to do; called whenever a child's pages load.
 */
function dtg_settle_due(PDO $pdo, array $s, ?int $now = null, ?callable $rng = null): int
{
    $n = 0;
    $now = $now ?? time();
    foreach (dtd_all($pdo, 'SELECT id, kickoff FROM dt_fixtures WHERE settled_at IS NULL ORDER BY day LIMIT 5') as $r) {
        if ($now >= strtotime((string) $r['kickoff']) && dtg_settle($pdo, (int) $r['id'], $s, $rng)) {
            $n++;
        }
    }
    return $n;
}

function dtg_settle(PDO $pdo, int $fixtureId, array $s, ?callable $rng = null): bool
{
    $pdo->beginTransaction();
    try {
        $rows = dtd_all($pdo, 'SELECT * FROM dt_fixtures WHERE id = ? AND settled_at IS NULL FOR UPDATE', [$fixtureId]);
        if (!$rows) {
            $pdo->rollBack();
            return false;
        }
        $f = dtg_fixture_row($rows[0]);
        $m = dtm_simulate($f['detail']['a'], $f['detail']['b'], $rng);
        $result = ['events' => $m['events'], 'pens' => $m['pens']];
        dtd_q(
            $pdo,
            'UPDATE dt_fixtures SET home_goals = ?, away_goals = ?, home_pens = ?, away_pens = ?, winner = ?, result = ?, settled_at = NOW() WHERE id = ?',
            [$m['a'], $m['b'], $m['pens'] ? $m['pens']['a'] : null, $m['pens'] ? $m['pens']['b'] : null, $m['winner'], json_encode($result, JSON_UNESCAPED_UNICODE), $fixtureId]
        );
        $coins = (int) $s['predict']['coins'];
        $winnerName = $f['teams'][$m['winner']];
        foreach (dtd_all($pdo, 'SELECT id, child_id, pick FROM dt_predictions WHERE fixture_id = ?', [$fixtureId]) as $p) {
            $right = (string) $p['pick'] === $m['winner'];
            $coinId = $right && $coins > 0 ? dtg_coin($pdo, (int) $p['child_id'], $coins, 'predict', 'Prediction: ' . $winnerName . ' won') : null;
            dtd_q($pdo, 'UPDATE dt_predictions SET correct = ?, coins = ?, coin_id = ? WHERE id = ?', [$right ? 1 : 0, $right ? $coins : 0, $coinId, (int) $p['id']]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/**
 * A practice run of a fixture for test children: the same two team sheets played now with the match engine, not saved and
 * paying nothing, so the real match at kick-off (and everyone's picks) is untouched. Returns the fixture as if settled.
 */
function dtg_practice_fixture(array $f, ?callable $rng = null): array
{
    $m = dtm_simulate($f['detail']['a'], $f['detail']['b'], $rng);
    $f['home_goals'] = $m['a'];
    $f['away_goals'] = $m['b'];
    $f['home_pens'] = $m['pens'] ? $m['pens']['a'] : null;
    $f['away_pens'] = $m['pens'] ? $m['pens']['b'] : null;
    $f['winner'] = $m['winner'];
    $f['result'] = ['events' => $m['events'], 'pens' => $m['pens']];
    $f['practice'] = true;
    return $f;
}

/** A child's pick for a fixture ('a', 'b') with whether it was right and the coins, or null. */
function dtg_prediction(PDO $pdo, int $fixtureId, int $childId): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_predictions WHERE fixture_id = ? AND child_id = ?', [$fixtureId, $childId]);
    return $rows ? $rows[0] : null;
}

/**
 * Pick (or change) the winner of today's fixture before kick-off. Returns ['ok' => true] or
 * ['ok' => false, 'error' => off|none|late|pick].
 */
function dtg_predict(PDO $pdo, int $childId, array $s, string $pick, ?int $now = null, ?string $day = null): array
{
    if (!$s['predict']['on']) {
        return ['ok' => false, 'error' => 'off'];
    }
    if ($pick !== 'a' && $pick !== 'b') {
        return ['ok' => false, 'error' => 'pick'];
    }
    $f = dtg_fixture_by_day($pdo, $day ?? dtg_today());
    if ($f === null) {
        return ['ok' => false, 'error' => 'none'];
    }
    if ($f['settled'] || dtg_kicked_off($f, $now)) {
        return ['ok' => false, 'error' => 'late'];
    }
    dtd_q(
        $pdo,
        'INSERT INTO dt_predictions (fixture_id, child_id, pick) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE pick = IF(correct IS NULL, VALUES(pick), pick), updated_at = NOW()',
        [(int) $f['id'], $childId, $pick]
    );
    return ['ok' => true, 'fixture' => $f];
}

/** The most recent settled fixture this child picked, other than $exceptId (for "Yesterday's result"). */
function dtg_last_result(PDO $pdo, int $childId, int $exceptId = 0): ?array
{
    $rows = dtd_all(
        $pdo,
        'SELECT f.id FROM dt_predictions p JOIN dt_fixtures f ON f.id = p.fixture_id
         WHERE p.child_id = ? AND f.settled_at IS NOT NULL AND f.id <> ? ORDER BY f.day DESC LIMIT 1',
        [$childId, $exceptId]
    );
    return $rows ? dtg_fixture($pdo, (int) $rows[0]['id']) : null;
}

/** "2–1", "1–1 (4–3 pens)" with the home side first. */
function dtg_score(array $f): string
{
    $s = (int) $f['home_goals'] . '–' . (int) $f['away_goals'];
    return $f['home_pens'] !== null ? $s . ' (' . (int) $f['home_pens'] . '–' . (int) $f['away_pens'] . ' pens)' : $s;
}

/* ---------- the Challenges tab ---------- */

/**
 * What a child can still do today, for the Challenges tab and its badge: each game that's switched on, whether it's done.
 * ['daily' => …, 'pens' => …, 'predict' => …, 'quiz' => …, 'todo' => how many are left]. Games that are off are null.
 */
function dtg_today_status(PDO $pdo, int $childId, array $s, ?string $day = null, ?int $now = null): array
{
    $day = $day ?? dtg_today();
    $out = ['daily' => null, 'pens' => null, 'predict' => null, 'quiz' => null, 'todo' => 0];
    if ($s['daily']['on']) {
        $done = (bool) dtd_val($pdo, 'SELECT id FROM dt_daily WHERE child_id = ? AND day = ?', [$childId, $day]);
        $out['daily'] = ['done' => $done];
    }
    if ($s['pens']['on']) {
        $p = dtg_pens_today($pdo, $childId, $day);
        $out['pens'] = ['done' => $p !== null && $p['done'], 'taken' => $p ? $p['taken'] : 0, 'goals' => $p ? $p['goals'] : 0, 'coins' => $p ? $p['coins'] : 0];
    }
    if ($s['predict']['on']) {
        $f = dtg_fixture_today($pdo, $s, $day);
        $pick = $f ? dtg_prediction($pdo, (int) $f['id'], $childId) : null;
        $open = $f !== null && !$f['settled'] && !dtg_kicked_off($f, $now);
        // Done once picked, or once kick-off has passed, or when there's no match today (fewer than two coaches with a team)
        $out['predict'] = ['done' => $pick !== null || !$open, 'fixture' => $f, 'pick' => $pick, 'open' => $open];
    }
    if ($s['quiz']['on']) {
        $q = dtd_all($pdo, 'SELECT answer, correct, coins FROM dt_quiz WHERE child_id = ? AND day = ?', [$childId, $day]);
        $out['quiz'] = ['done' => $q && $q[0]['answer'] !== null, 'correct' => $q && (int) $q[0]['correct'] === 1, 'coins' => $q ? (int) $q[0]['coins'] : 0];
    }
    foreach (['daily', 'pens', 'predict', 'quiz'] as $g) {
        if ($out[$g] !== null && !$out[$g]['done']) {
            $out['todo']++;
        }
    }
    return $out;
}

/* ---------- Ops ---------- */

/** Ops: today and all-time numbers for each game. */
function dtg_overview(PDO $pdo, ?string $day = null): array
{
    $day = $day ?? dtg_today();
    $one = function (string $sql, array $p = []) use ($pdo): array {
        $r = dtd_all($pdo, $sql, $p);
        return $r ? array_map('intval', $r[0]) : [];
    };
    $daily = $one('SELECT COUNT(*) AS claims, COUNT(DISTINCT child_id) AS children, COALESCE(SUM(day = ?), 0) AS today, COALESCE(SUM(coins), 0) AS coins FROM dt_daily', [$day]);
    $pens = $one('SELECT COUNT(*) AS played, COUNT(DISTINCT child_id) AS children, COALESCE(SUM(day = ?), 0) AS today, COALESCE(SUM(goals), 0) AS goals,
        COALESCE(SUM(JSON_LENGTH(kicks)), 0) AS kicks, COALESCE(SUM(goals = 5), 0) AS perfect, COALESCE(SUM(coins), 0) AS coins FROM dt_pens', [$day]);
    $quiz = $one('SELECT COUNT(answer) AS answered, COUNT(DISTINCT child_id) AS children, COALESCE(SUM(day = ? AND answer IS NOT NULL), 0) AS today,
        COALESCE(SUM(correct), 0) AS correct, COALESCE(SUM(coins), 0) AS coins FROM dt_quiz', [$day]);
    $pred = $one('SELECT COUNT(*) AS picks, COUNT(DISTINCT p.child_id) AS children, COALESCE(SUM(f.day = ?), 0) AS today, COALESCE(SUM(p.correct), 0) AS correct,
        COALESCE(SUM(p.coins), 0) AS coins FROM dt_predictions p JOIN dt_fixtures f ON f.id = p.fixture_id', [$day]);
    $fixtures = dtd_all(
        $pdo,
        'SELECT f.*, (SELECT COUNT(*) FROM dt_predictions p WHERE p.fixture_id = f.id) AS picks,
            (SELECT COALESCE(SUM(p.pick = \'a\'), 0) FROM dt_predictions p WHERE p.fixture_id = f.id) AS picks_a
         FROM dt_fixtures f ORDER BY f.day DESC LIMIT 7'
    );
    return ['daily' => $daily, 'pens' => $pens, 'quiz' => $quiz, 'predict' => $pred, 'fixtures' => array_map('dtg_fixture_row', $fixtures)];
}
