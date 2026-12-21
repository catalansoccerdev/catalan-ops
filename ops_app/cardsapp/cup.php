<?php
declare(strict_types=1);

/*
 * The Catalan Champions Cup (Matt, 17 Dec 2026): "you take your team on a champions league run, win games to win the group
 * stages then play knockout games to get to the final and unlock a trophy. The teams are randomly created from players in the
 * app who are already on cards and each team has a harder overall rating to beat. The teams have names such as FC Ballers,
 * Skiller Squad". His choices: 11 players to enter (a full starting eleven), the top two of the group go through. Taken from
 * my suggestions, all changeable in Ops > Cards > Coins: opponents scaled to the child's team, one cup game a day, 20 coins a
 * win and 300 coins for lifting the cup. Named the Catalan Champions Cup with our own trophy (the Champions League name and
 * its cup are UEFA's).
 *
 * A run: the child enters with a full starting eleven and seven opponents are drawn (dtcup_enter): three in the group, then
 * one for each of the last 16, quarter-final, semi-final and final. Each is a full eleven of real Live cards (one version per
 * player) in a formation, built to a team rating set from the child's own rating at the draw (DTCUP_LADDER: a little below
 * in the group, climbing each round). The group is a round of three games; the other two teams play each other on the same
 * matchday, so the table is real. Group games can be drawn (no penalties); the top two on points (then goal difference, goals
 * scored, the game between them, then a toss decided at the draw) go through. Knockout games go to penalties after a draw,
 * and a defeat ends the run. Winning the final lifts the cup. Every game is played with the match engine (match.php).
 *
 * One cup game a day (London date). Test children (games.php dt_games_testers) can play as many as they like and draw again.
 * Coins go in dt_coins as kind 'cup' (a bonus kind in coins.php), paid while the cup is switched on, like the challenges.
 * PHP 7.4 (shared by the cards app and Ops).
 */

const DTCUP_DEFAULTS = ['on' => false, 'per_day' => 1, 'win_coins' => 20, 'bonus' => 300];
const DTCUP_STAGES = [
    ['key' => 'g1', 'name' => 'Group game 1', 'short' => 'Group 1', 'group' => true],
    ['key' => 'g2', 'name' => 'Group game 2', 'short' => 'Group 2', 'group' => true],
    ['key' => 'g3', 'name' => 'Group game 3', 'short' => 'Group 3', 'group' => true],
    ['key' => 'r16', 'name' => 'Last 16', 'short' => 'Last 16', 'group' => false],
    ['key' => 'qf', 'name' => 'Quarter-final', 'short' => 'Quarter-final', 'group' => false],
    ['key' => 'sf', 'name' => 'Semi-final', 'short' => 'Semi-final', 'group' => false],
    ['key' => 'final', 'name' => 'Final', 'short' => 'Final', 'group' => false],
];
// Each opponent's team rating at the draw, compared with the child's rating then: group teams 1-3, then the last 16 (4),
// quarter-final (5), semi-final (6) and final (7), each a little stronger than the last.
const DTCUP_LADDER = [1 => -7, 2 => -6, 3 => -5, 4 => -4, 5 => -3, 6 => -2, 7 => -1];
// Cup games count rating gaps 5 times as much as the coach matches do. Every real card is rated 84 to 99, so the teams in a
// draw can only be a few points apart; with the matches' own odds (about 2% a point) almost nobody would get through four
// knockout rounds. Tuned by simulating 600 runs a rating (cup_tune.php): a team rated 88 or more lifts the cup in about
// 1 run in 4 (22-27%), usually getting out of the group; a team of Base cards (about 86, the weakest the opponents can be)
// about 1 in 15. The chances shown before kick-off use the same numbers.
const DTCUP_AMP = 5;
const DTCUP_RATING_MIN = 84;   // every Series 1 card is 84 or more, so a full eleven of real cards can't be weaker
const DTCUP_RATING_MAX = 97;
// The group: on matchday 1 the child plays team 1 and teams 2 and 3 play each other, and so on
const DTCUP_GROUP = [[1, 2, 3], [2, 1, 3], [3, 1, 2]];
const DTCUP_FINISH = ['group' => 'Group stage', 'r16' => 'Last 16', 'qf' => 'Quarter-finals', 'sf' => 'Semi-finals', 'final' => 'Runners-up', 'won' => 'Champions'];
const DTCUP_FINISH_RANK = ['quit' => 0, 'group' => 1, 'r16' => 2, 'qf' => 3, 'sf' => 4, 'final' => 5, 'won' => 6];
const DTCUP_KITS = 12;         // colour schemes for the opponents' badges (cards.css .crest.k0 to .k11)
const DTCUP_NAMES = [
    'FC Ballers', 'Skiller Squad', 'Nutmeg United', 'Rabona Rovers', 'Top Bins FC', 'Chip Shot Athletic', 'Step-Over City',
    'Elastico Eagles', 'Tiki-Taka Town', 'Rocket Rangers', 'Bicycle Kick Albion', 'Dribble Dynamos', 'Keepy-Uppy Kings',
    'Volley Vikings', 'Scorpion Kick City', 'Golden Boot Galaxy', 'Hat-Trick Heroes', 'Back Heel Borough', 'Flick-On Falcons',
    'Through-Ball Thunder', 'Banana Kick Bandits', 'Worldie Wanderers', 'Screamer United', 'Clean Sheet Comets',
];

/* ---------- settings ---------- */

/** Settings: on (dt_cup_on), games a day (dt_cup_per_day), coins for a win (dt_cup_win_coins), for lifting the cup (dt_cup_bonus), team names (dt_cup_names). */
function dtcup_settings(PDO $pdo): array
{
    $raw = [];
    foreach (dtd_all($pdo, "SELECT k, v FROM settings WHERE k LIKE 'dt\\_cup\\_%'") as $r) {
        $raw[(string) $r['k']] = trim((string) $r['v']);
    }
    $s = DTCUP_DEFAULTS;
    $s['on'] = ($raw['dt_cup_on'] ?? '0') === '1';
    foreach (['per_day' => [1, 10], 'win_coins' => [0, 1000], 'bonus' => [0, 5000]] as $k => [$lo, $hi]) {
        $v = $raw['dt_cup_' . $k] ?? '';
        if (preg_match('/^\d{1,5}$/', $v) && (int) $v >= $lo && (int) $v <= $hi) {
            $s[$k] = (int) $v;
        }
    }
    $s['names'] = dtcup_parse_names($raw['dt_cup_names'] ?? '') ?? DTCUP_NAMES;
    return $s;
}

/** Team names from Ops (one a line, 2 to 30 characters). Null unless there are at least 7, so a draw always has enough. */
function dtcup_parse_names(string $raw): ?array
{
    $names = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $n = trim(preg_replace('/\s+/', ' ', $line));
        $len = function_exists('mb_strlen') ? mb_strlen($n) : strlen($n);
        if ($len >= 2 && $len <= 30 && !in_array($n, $names, true)) {
            $names[] = $n;
        }
    }
    return count($names) >= 7 ? $names : null;
}

/** Is the cup on for this child (switched on, or a test child)? */
function dtcup_on_for(PDO $pdo, array $s, int $childId): bool
{
    return $s['on'] || (function_exists('dtg_is_tester') && dtg_is_tester($pdo, $childId));
}

function dtcup_today(): string
{
    return date('Y-m-d');
}

function dtcup_rand(?callable $rng = null): float
{
    return $rng ? (float) $rng() : random_int(0, 999999) / 1000000;
}

function dtcup_int(int $lo, int $hi, ?callable $rng = null): int
{
    return $lo + (int) floor(dtcup_rand($rng) * ($hi - $lo + 1));
}

function dtcup_shuffle(array $a, ?callable $rng = null): array
{
    for ($i = count($a) - 1; $i > 0; $i--) {
        $j = dtcup_int(0, $i, $rng);
        $t = $a[$i];
        $a[$i] = $a[$j];
        $a[$j] = $t;
    }
    return $a;
}

/* ---------- making the opponents ---------- */

/**
 * The cards opponents are made from: every Live card that isn't Player of the Week or Ballon d'Or, grouped by line and then
 * by player (each player's versions). ['GK' => [player_id => [card, ...]], 'DEF' => …, 'MID' => …, 'FWD' => …].
 */
function dtcup_pool(PDO $pdo): array
{
    $pool = ['GK' => [], 'DEF' => [], 'MID' => [], 'FWD' => []];
    $rows = dtd_all(
        $pdo,
        "SELECT d.*, COALESCE(d.player_id, -d.id) AS pkey FROM dt_designs d
         WHERE d.status = 'live' AND d.rarity IN ('common', 'rare', 'elite', 'legend') ORDER BY d.id"
    );
    foreach ($rows as $r) {
        $pool[dtd_line_of($r)][(string) $r['pkey']][] = $r;
    }
    return $pool;
}

/** How many spots each line has in a formation. */
function dtcup_line_counts(string $formation): array
{
    $n = ['GK' => 0, 'DEF' => 0, 'MID' => 0, 'FWD' => 0];
    foreach (DTD_FORMATIONS[$formation] as $row) {
        foreach ($row as $pos) {
            $n[DTD_LINES[$pos]]++;
        }
    }
    return $n;
}

/** A starting eleven from a list of cards, laid out in a formation (dtd_lineup), with its team rating. */
function dtcup_rating_of(array $cards, string $formation): array
{
    usort($cards, function ($a, $b) {
        return (int) $b['overall'] <=> (int) $a['overall'] ?: (int) $a['id'] <=> (int) $b['id'];
    });
    $lineup = dtd_lineup($cards, $formation);
    return ['count' => count($cards), 'rating' => (int) round($lineup['total'] / 11), 'lineup' => $lineup, 'best' => $lineup['xi']];
}

/**
 * Pick a full eleven for a formation whose total Overall is as close as possible to target x 11: start from random players
 * (one version each), then keep trying a different version of one of them, or a different player for the same line, and keep
 * any change that brings the total nearer. Players used in the run's other teams are avoided where the pool allows; players in
 * $ban (the child's own starting eleven) are never picked, so nobody plays against himself. Returns the chosen cards.
 */
function dtcup_pick_eleven(array $pool, string $formation, int $target, array $avoid = [], ?callable $rng = null, array $ban = []): array
{
    $want = dtcup_line_counts($formation);
    $goal = $target * 11;
    foreach ($pool as $line => $players) {
        foreach (array_keys($players) as $k) {
            if (isset($ban[(string) $k]) && count($pool[$line]) > $want[$line]) {
                unset($pool[$line][$k]);
            }
        }
    }
    $chosen = [];           // line => [pkey => card]
    foreach ($want as $line => $n) {
        $keys = array_keys($pool[$line]);
        $fresh = array_values(array_filter($keys, function ($k) use ($avoid) { return !isset($avoid[(string) $k]); }));
        $keys = count($fresh) >= $n ? $fresh : $keys;
        $chosen[$line] = [];
        foreach (array_slice(dtcup_shuffle($keys, $rng), 0, $n) as $k) {
            $versions = $pool[$line][$k];
            $chosen[$line][(string) $k] = $versions[dtcup_int(0, count($versions) - 1, $rng)];
        }
    }
    $total = function () use (&$chosen): int {
        $t = 0;
        foreach ($chosen as $cards) {
            foreach ($cards as $c) {
                $t += (int) $c['overall'];
            }
        }
        return $t;
    };
    $cur = $total();
    $lines = array_keys(array_filter($want));
    for ($i = 0; $i < 600 && abs($cur - $goal) > 2; $i++) {
        $line = $lines[dtcup_int(0, count($lines) - 1, $rng)];
        $keys = array_keys($chosen[$line]);
        $k = (string) $keys[dtcup_int(0, count($keys) - 1, $rng)];
        $old = $chosen[$line][$k];
        if (dtcup_rand($rng) < 0.5 && count($pool[$line][$k]) > 1) {
            $versions = $pool[$line][$k];
            $new = $versions[dtcup_int(0, count($versions) - 1, $rng)];
            $newKey = $k;
        } else {
            $all = array_keys($pool[$line]);
            $newKey = (string) $all[dtcup_int(0, count($all) - 1, $rng)];
            if (isset($chosen[$line][$newKey]) || (isset($avoid[$newKey]) && dtcup_rand($rng) < 0.8)) {
                continue;
            }
            $versions = $pool[$line][$newKey];
            $new = $versions[dtcup_int(0, count($versions) - 1, $rng)];
        }
        $next = $cur - (int) $old['overall'] + (int) $new['overall'];
        if (abs($next - $goal) < abs($cur - $goal)) {
            unset($chosen[$line][$k]);
            $chosen[$line][$newKey] = $new;
            $cur = $next;
        }
    }
    $out = [];
    foreach ($chosen as $cards) {
        foreach ($cards as $c) {
            $out[] = $c;
        }
    }
    return $out;
}

/** The target rating for each of the seven opponents, from the child's rating at the draw. */
function dtcup_targets(int $kidRating): array
{
    $t = [];
    foreach (DTCUP_LADDER as $i => $off) {
        $t[$i] = max(DTCUP_RATING_MIN, min(DTCUP_RATING_MAX, $kidRating + $off));
    }
    return $t;
}

/**
 * Draw the seven opponents for a run: names and badge colours (no two the same), a formation each, and a full eleven built to
 * each target rating, never using the players in $ban (the child's own eleven).
 * [1 => ['name', 'kit', 'formation', 'rating', 'cards' => [design ids]], …, 7 => …].
 */
function dtcup_make_teams(PDO $pdo, array $s, int $kidRating, ?callable $rng = null, array $ban = []): array
{
    $pool = dtcup_pool($pdo);
    $names = dtcup_shuffle($s['names'], $rng);
    $kits = dtcup_shuffle(range(0, DTCUP_KITS - 1), $rng);
    $forms = array_keys(DTD_FORMATIONS);
    $used = [];
    $teams = [];
    foreach (dtcup_targets($kidRating) as $i => $target) {
        $formation = $forms[dtcup_int(0, count($forms) - 1, $rng)];
        $cards = dtcup_pick_eleven($pool, $formation, $target, $used, $rng, $ban);
        foreach ($cards as $c) {
            $used[(string) $c['pkey']] = true;
        }
        $r = dtcup_rating_of($cards, $formation);
        $teams[$i] = ['name' => (string) $names[($i - 1) % count($names)], 'kit' => (int) $kits[($i - 1) % DTCUP_KITS], 'formation' => $formation,
            'rating' => (int) $r['rating'], 'cards' => array_map(function ($c) { return (int) $c['id']; }, $cards)];
    }
    return $teams;
}

/** An opponent's eleven as a team rating (for dtm_side), from the cards saved at the draw. A card since deleted leaves its spot empty. */
function dtcup_team_rating(PDO $pdo, array $team): array
{
    $ids = array_map('intval', (array) ($team['cards'] ?? []));
    $cards = $ids ? dtd_all($pdo, 'SELECT d.*, COALESCE(d.player_id, -d.id) AS pkey FROM dt_designs d WHERE d.id IN (' . implode(',', $ids) . ')') : [];
    return dtcup_rating_of($cards, (string) $team['formation']);
}

/** Initials for an opponent's badge, first and last word: FC Ballers -> FB, Top Bins FC -> TB, Flick-On Falcons -> FF. */
function dtcup_initials(string $name): string
{
    $all = array_values(array_filter(preg_split('/\s+/', trim($name)), 'strlen'));
    $w = array_values(array_filter($all, function ($x) {
        return !in_array(strtoupper($x), ['FC', 'AFC', 'CF'], true);
    }));
    if (count($w) < 2) {
        $w = $all;
    }
    if (!$w) {
        return '?';
    }
    $first = function (string $x): string { return function_exists('mb_substr') ? mb_strtoupper(mb_substr($x, 0, 1)) : strtoupper(substr($x, 0, 1)); };
    return $first($w[0]) . (count($w) > 1 ? $first($w[count($w) - 1]) : '');
}

/* ---------- runs ---------- */

/** The child's current run (still in the group or the knockouts), or null. */
function dtcup_active(PDO $pdo, int $childId): ?array
{
    $r = dtd_all($pdo, "SELECT * FROM dt_cup_runs WHERE child_id = ? AND status IN ('group', 'knockout') ORDER BY id DESC LIMIT 1", [$childId]);
    return $r ? dtcup_row($r[0]) : null;
}

function dtcup_run(PDO $pdo, int $runId, int $childId): ?array
{
    $r = dtd_all($pdo, 'SELECT * FROM dt_cup_runs WHERE id = ? AND child_id = ?', [$runId, $childId]);
    return $r ? dtcup_row($r[0]) : null;
}

function dtcup_row(array $r): array
{
    $r['teams'] = json_decode((string) $r['teams'], true) ?: [];
    $teams = [];
    foreach ($r['teams'] as $k => $t) {
        $teams[(int) $k] = $t;
    }
    $r['teams'] = $teams;
    $r['stage'] = (int) $r['stage'];
    return $r;
}

/** The games of a run in order, with their detail decoded. */
function dtcup_games(PDO $pdo, int $runId): array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_cup_games WHERE run_id = ? ORDER BY stage', [$runId]);
    foreach ($rows as &$g) {
        $g['detail'] = json_decode((string) $g['detail'], true) ?: [];
        $g['stage'] = (int) $g['stage'];
    }
    return $rows;
}

function dtcup_game(PDO $pdo, int $gameId, int $childId): ?array
{
    $rows = dtd_all($pdo, 'SELECT * FROM dt_cup_games WHERE id = ? AND child_id = ?', [$gameId, $childId]);
    if (!$rows) {
        return null;
    }
    $g = $rows[0];
    $g['detail'] = json_decode((string) $g['detail'], true) ?: [];
    $g['stage'] = (int) $g['stage'];
    return $g;
}

/** Which opponent the child plays at a stage (the group teams 1-3 in DTCUP_GROUP order, then 4 to 7). */
function dtcup_opponent_index(int $stage): int
{
    return $stage < 3 ? DTCUP_GROUP[$stage][0] : $stage + 1;
}

/** Cup games the child has played today. */
function dtcup_played_today(PDO $pdo, int $childId, ?string $day = null): int
{
    return (int) dtd_val($pdo, 'SELECT COUNT(*) FROM dt_cup_games WHERE child_id = ? AND day = ?', [$childId, $day ?? dtcup_today()]);
}

/** Can the child play a cup game today? Test children always can. */
function dtcup_can_play_today(PDO $pdo, int $childId, array $s, ?string $day = null): bool
{
    if (function_exists('dtg_is_tester') && dtg_is_tester($pdo, $childId)) {
        return true;
    }
    return dtcup_played_today($pdo, $childId, $day) < $s['per_day'];
}

/** Is the child's starting eleven full (all 11 spots filled in their formation)? */
function dtcup_full_team(array $kidRating): bool
{
    return (int) ($kidRating['lineup']['filled'] ?? 0) >= 11;
}

/** The empty spots in a child's starting eleven ("GK", "RB"…), to say what's missing. */
function dtcup_missing(array $kidRating): array
{
    $out = [];
    foreach ((array) ($kidRating['lineup']['rows'] ?? []) as $row) {
        foreach ($row as $spot) {
            if ($spot['p'] === null) {
                $out[] = (string) $spot['pos'];
            }
        }
    }
    return $out;
}

/**
 * Enter the cup: draw seven opponents from the child's rating now. Needs the cup on (or a test child), a full starting
 * eleven and no run in progress (a test child's run in progress is set aside first: they can draw again whenever they like).
 * Returns ['ok' => true, 'id' => run id] or ['ok' => false, 'error' => off|team|running].
 */
function dtcup_enter(PDO $pdo, int $childId, array $kidRating, ?callable $rng = null, ?string $day = null): array
{
    $s = dtcup_settings($pdo);
    if (!dtcup_on_for($pdo, $s, $childId)) {
        return ['ok' => false, 'error' => 'off'];
    }
    if (!dtcup_full_team($kidRating)) {
        return ['ok' => false, 'error' => 'team'];
    }
    $tester = function_exists('dtg_is_tester') && dtg_is_tester($pdo, $childId);
    $pdo->beginTransaction();
    try {
        dtd_q($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]);
        $active = dtcup_active($pdo, $childId);
        if ($active !== null) {
            if (!$tester) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'running'];
            }
            dtd_q($pdo, "UPDATE dt_cup_runs SET status = 'out', finish = 'quit', ended_at = NOW() WHERE id = ?", [(int) $active['id']]);
        }
        $ban = [];
        foreach ((array) ($kidRating['best'] ?? []) as $p) {
            $ban[(string) $p['pkey']] = true;
        }
        $teams = dtcup_make_teams($pdo, $s, (int) $kidRating['rating'], $rng, $ban);
        $runNo = 1 + (int) dtd_val($pdo, 'SELECT COUNT(*) FROM dt_cup_runs WHERE child_id = ?', [$childId]);
        dtd_q(
            $pdo,
            "INSERT INTO dt_cup_runs (child_id, run_no, started_on, kid_rating, status, stage, teams, toss) VALUES (?, ?, ?, ?, 'group', 0, ?, ?)",
            [$childId, $runNo, $day ?? dtcup_today(), (int) $kidRating['rating'], json_encode($teams, JSON_UNESCAPED_UNICODE), dtcup_int(1, 999999, $rng)]
        );
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return ['ok' => true, 'id' => $id];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/** A side as the cup's odds see it: the team rating and line strengths stretched DTCUP_AMP times around 80 (see DTCUP_AMP). */
function dtcup_amp(array $side): array
{
    $side['rating'] = 80 + ($side['rating'] - 80) * DTCUP_AMP;
    foreach ($side['lines'] as $k => $l) {
        $side['lines'][$k]['strength'] = 80 + ($l['strength'] - 80) * DTCUP_AMP;
    }
    return $side;
}

/** Win, draw and lose chances for a group game (no penalties), whole percentages adding to 100. Give it amplified sides. */
function dtcup_group_chances(array $a, array $b): array
{
    $e = dtm_expected($a, $b);
    $win = 0.0;
    $draw = 0.0;
    for ($x = 0; $x <= 15; $x++) {
        $px = dtm_pmf($e['a'], $x);
        for ($y = 0; $y <= 15; $y++) {
            $py = dtm_pmf($e['b'], $y);
            if ($x > $y) {
                $win += $px * $py;
            } elseif ($x === $y) {
                $draw += $px * $py;
            }
        }
    }
    $w = (int) round($win * 100);
    $d = (int) round($draw * 100);
    return ['win' => $w, 'draw' => $d, 'lose' => max(0, 100 - $w - $d)];
}

/**
 * The child's side and the opponent's side for the next game of a run, with the chance shown before kick-off
 * (group: win/draw/lose; knockout: win, penalties included). Null when the run is over.
 */
function dtcup_next(PDO $pdo, array $run, array $kidRating, string $childName): ?array
{
    if (!in_array($run['status'], ['group', 'knockout'], true) || $run['stage'] > 6) {
        return null;
    }
    $stage = $run['stage'];
    $oi = dtcup_opponent_index($stage);
    $team = $run['teams'][$oi];
    $a = dtm_side($kidRating, $childName . '’s team');
    $b = dtm_side(dtcup_team_rating($pdo, $team), (string) $team['name']);
    $group = DTCUP_STAGES[$stage]['group'];
    $xa = dtcup_amp($a);
    $xb = dtcup_amp($b);
    $chances = $group ? dtcup_group_chances($xa, $xb) : null;
    return ['stage' => $stage, 'opp' => $oi, 'team' => $team, 'a' => $a, 'b' => $b, 'group' => $group, 'chances' => $chances,
        'chance' => $group ? $chances['win'] : dtm_win_chance($xa, $xb)];
}

/** What's kept of a match: goals, events and penalties (knockouts only). A drawn group game has no penalties. */
function dtcup_result(array $m, bool $group): array
{
    if ($group) {
        $m['pens'] = null;
        $m['winner'] = $m['a'] === $m['b'] ? 'draw' : $m['winner'];
    }
    return $m;
}

/**
 * Play the next game of the child's run, in a locked transaction (so two taps can't play twice). In the group, the other
 * two teams play each other on the same matchday. Updates the run: through to the knockouts (top two), out, or champions.
 * Returns ['ok' => true, 'id' => game id] or ['ok' => false, 'error' => off|limit|team|none].
 */
function dtcup_play(PDO $pdo, int $childId, string $childName, array $kidRating, ?callable $rng = null, ?string $day = null): array
{
    $s = dtcup_settings($pdo);
    if (!dtcup_on_for($pdo, $s, $childId)) {
        return ['ok' => false, 'error' => 'off'];
    }
    if (!dtcup_full_team($kidRating)) {
        return ['ok' => false, 'error' => 'team'];
    }
    $day = $day ?? dtcup_today();
    $pdo->beginTransaction();
    try {
        dtd_q($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]);
        $run = dtcup_active($pdo, $childId);
        if ($run === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'none'];
        }
        if (!dtcup_can_play_today($pdo, $childId, $s, $day)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'limit'];
        }
        $next = dtcup_next($pdo, $run, $kidRating, $childName);
        $stage = $next['stage'];
        $group = $next['group'];
        $m = dtcup_result(dtm_simulate(dtcup_amp($next['a']), dtcup_amp($next['b']), $rng), $group);
        $result = $m['winner'] === 'a' ? 'win' : ($m['winner'] === 'draw' ? 'draw' : 'loss');
        $detail = ['a' => dtm_side_summary($next['a']), 'b' => dtm_side_summary($next['b']), 'events' => $m['events'], 'pens' => $m['pens'],
            'opp' => $next['opp'], 'kit' => (int) $next['team']['kit'], 'chances' => $next['chances']];
        if ($group) {
            // The other game on this matchday
            [, $x, $y] = DTCUP_GROUP[$stage];
            $sx = dtm_side(dtcup_team_rating($pdo, $run['teams'][$x]), (string) $run['teams'][$x]['name']);
            $sy = dtm_side(dtcup_team_rating($pdo, $run['teams'][$y]), (string) $run['teams'][$y]['name']);
            $o = dtcup_result(dtm_simulate(dtcup_amp($sx), dtcup_amp($sy), $rng), true);
            $detail['other'] = ['x' => $x, 'y' => $y, 'gx' => $o['a'], 'gy' => $o['b']];
        }
        // Where the run goes next
        $status = $run['status'];
        $finish = null;
        $nextStage = $stage + 1;
        $games = dtcup_games($pdo, (int) $run['id']);
        $games[] = ['stage' => $stage, 'kid_goals' => $m['a'], 'opp_goals' => $m['b'], 'detail' => $detail];
        if ($group && $stage === 2) {
            $table = dtcup_table($run, $games);
            $pos = 0;
            foreach ($table as $i => $row) {
                if ($row['team'] === 0) {
                    $pos = $i + 1;
                }
            }
            $detail['position'] = $pos;
            if ($pos <= 2) {
                $status = 'knockout';
            } else {
                $status = 'out';
                $finish = 'group';
            }
        } elseif (!$group) {
            if ($result !== 'win') {
                $status = 'out';
                $finish = DTCUP_STAGES[$stage]['key'];
            } elseif ($stage === 6) {
                $status = 'won';
                $finish = 'won';
            }
        }
        $coins = 0;
        if ($result === 'win' && $s['win_coins'] > 0) {
            $coins += $s['win_coins'];
        }
        $bonus = $finish === 'won' ? $s['bonus'] : 0;
        dtd_q(
            $pdo,
            'INSERT INTO dt_cup_games (run_id, child_id, stage, day, opp, kid_rating, opp_rating, kid_goals, opp_goals, kid_pens, opp_pens, result, chance, coins, detail)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $run['id'], $childId, $stage, $day, $next['opp'], $next['a']['rating'], $next['b']['rating'], $m['a'], $m['b'],
                $m['pens'] ? $m['pens']['a'] : null, $m['pens'] ? $m['pens']['b'] : null, $result, $next['chance'], $coins + $bonus,
                json_encode($detail, JSON_UNESCAPED_UNICODE)]
        );
        $id = (int) $pdo->lastInsertId();
        dtd_q(
            $pdo,
            'UPDATE dt_cup_runs SET stage = ?, status = ?, finish = ?, coins = coins + ?, ended_at = ' . ($finish !== null ? 'NOW()' : 'NULL') . ' WHERE id = ?',
            [$nextStage, $status, $finish, $coins + $bonus, (int) $run['id']]
        );
        $vs = (string) $next['team']['name'];
        $score = $m['a'] . '–' . $m['b'] . ($m['pens'] ? ' (' . $m['pens']['a'] . '–' . $m['pens']['b'] . ' on penalties)' : '');
        if ($coins > 0) {
            dtd_q($pdo, "INSERT INTO dt_coins (child_id, coins, kind, note) VALUES (?, ?, 'cup', ?)",
                [$childId, $coins, dtd_cut('Champions Cup: ' . DTCUP_STAGES[$stage]['name'] . ', beat ' . $vs . ' ' . $score, 160)]);
        }
        if ($bonus > 0) {
            dtd_q($pdo, "INSERT INTO dt_coins (child_id, coins, kind, note) VALUES (?, ?, 'cup', ?)", [$childId, $bonus, 'Won the Catalan Champions Cup!']);
        }
        $pdo->commit();
        return ['ok' => true, 'id' => $id];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/**
 * The group table from the games played so far: 0 is the child, 1-3 the group teams. Rows in order, each with
 * team, name, kit, played, won, drawn, lost, for, against, gd, pts. Ties: points, goal difference, goals scored, the game
 * between them, then the toss made at the draw.
 */
function dtcup_table(array $run, array $games): array
{
    $rows = [];
    foreach ([0, 1, 2, 3] as $t) {
        $rows[$t] = ['team' => $t, 'name' => $t === 0 ? '' : (string) $run['teams'][$t]['name'], 'kit' => $t === 0 ? -1 : (int) $run['teams'][$t]['kit'],
            'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'for' => 0, 'against' => 0, 'gd' => 0, 'pts' => 0];
    }
    $h2h = [];
    $add = function (int $x, int $y, int $gx, int $gy) use (&$rows, &$h2h) {
        foreach ([[$x, $gx, $gy], [$y, $gy, $gx]] as [$t, $f, $a]) {
            $rows[$t]['played']++;
            $rows[$t]['for'] += $f;
            $rows[$t]['against'] += $a;
            if ($f > $a) {
                $rows[$t]['won']++;
                $rows[$t]['pts'] += 3;
            } elseif ($f === $a) {
                $rows[$t]['drawn']++;
                $rows[$t]['pts'] += 1;
            } else {
                $rows[$t]['lost']++;
            }
        }
        $h2h[$x . '-' . $y] = $gx <=> $gy;
        $h2h[$y . '-' . $x] = $gy <=> $gx;
    };
    foreach ($games as $g) {
        if ((int) $g['stage'] > 2) {
            continue;
        }
        $add(0, DTCUP_GROUP[(int) $g['stage']][0], (int) $g['kid_goals'], (int) $g['opp_goals']);
        if (!empty($g['detail']['other'])) {
            $o = $g['detail']['other'];
            $add((int) $o['x'], (int) $o['y'], (int) $o['gx'], (int) $o['gy']);
        }
    }
    foreach ($rows as &$r) {
        $r['gd'] = $r['for'] - $r['against'];
    }
    unset($r);
    $toss = (int) ($run['toss'] ?? 1);
    $rows = array_values($rows);
    usort($rows, function ($p, $q) use ($h2h, $toss) {
        foreach (['pts', 'gd', 'for'] as $k) {
            if ($p[$k] !== $q[$k]) {
                return $q[$k] <=> $p[$k];
            }
        }
        $h = $h2h[$p['team'] . '-' . $q['team']] ?? 0;
        if ($h !== 0) {
            return -$h;
        }
        return (($p['team'] * 7919 + $toss) % 101) <=> (($q['team'] * 7919 + $toss) % 101);
    });
    return $rows;
}

/** A child's runs, newest first (not counting runs a test child set aside). */
function dtcup_history(PDO $pdo, int $childId, int $limit = 0): array
{
    return dtd_all(
        $pdo,
        "SELECT * FROM dt_cup_runs WHERE child_id = ? AND COALESCE(finish, '') <> 'quit' ORDER BY id DESC" . ($limit > 0 ? ' LIMIT ' . (int) $limit : ''),
        [$childId]
    );
}

/** Cups won, runs finished, the best finish, and how many times each finish happened. */
function dtcup_record(array $history): array
{
    $won = 0;
    $best = null;
    $done = 0;
    foreach ($history as $r) {
        $f = (string) ($r['finish'] ?? '');
        if ($f === '') {
            continue;
        }
        $done++;
        if ($f === 'won') {
            $won++;
        }
        if ($best === null || (DTCUP_FINISH_RANK[$f] ?? 0) > (DTCUP_FINISH_RANK[$best] ?? 0)) {
            $best = $f;
        }
    }
    return ['won' => $won, 'runs' => $done, 'best' => $best];
}

/**
 * What the Challenges card and the tab badge need: on?, a run in progress, a game to play today, whether the team is full.
 * ['on', 'full', 'missing', 'run', 'ready' (a game can be played now), 'stageName', 'opp', 'record'].
 */
function dtcup_status(PDO $pdo, int $childId, array $kidRating): array
{
    $s = dtcup_settings($pdo);
    $on = dtcup_on_for($pdo, $s, $childId);
    $out = ['on' => $on, 'full' => dtcup_full_team($kidRating), 'missing' => dtcup_missing($kidRating), 'run' => null, 'ready' => false,
        'today' => true, 'stageName' => '', 'opp' => null, 'record' => ['won' => 0, 'runs' => 0, 'best' => null], 'settings' => $s];
    if (!$on) {
        return $out;
    }
    $out['record'] = dtcup_record(dtcup_history($pdo, $childId));
    $run = dtcup_active($pdo, $childId);
    $out['today'] = dtcup_can_play_today($pdo, $childId, $s);
    if ($run !== null) {
        $out['run'] = $run;
        $out['stageName'] = DTCUP_STAGES[$run['stage']]['name'];
        $out['opp'] = $run['teams'][dtcup_opponent_index($run['stage'])] ?? null;
        $out['ready'] = $out['full'] && $out['today'];
    }
    return $out;
}

/* ---------- Ops ---------- */

/** Ops: runs, games, cups won and how far children got. */
function dtcup_overview(PDO $pdo, ?string $day = null): array
{
    $day = $day ?? dtcup_today();
    $r = dtd_all($pdo, "SELECT COUNT(*) AS runs, COUNT(DISTINCT child_id) AS children, COALESCE(SUM(status IN ('group', 'knockout')), 0) AS active,
        COALESCE(SUM(finish = 'won'), 0) AS cups, COALESCE(SUM(coins), 0) AS coins FROM dt_cup_runs WHERE COALESCE(finish, '') <> 'quit'");
    $g = dtd_all($pdo, "SELECT COUNT(*) AS games, COALESCE(SUM(day = ?), 0) AS today, COALESCE(SUM(result = 'win'), 0) AS won,
        COALESCE(SUM(result = 'draw'), 0) AS drawn FROM dt_cup_games", [$day]);
    $finishes = [];
    foreach (dtd_all($pdo, "SELECT finish, COUNT(*) AS n FROM dt_cup_runs WHERE finish IS NOT NULL AND finish <> 'quit' GROUP BY finish") as $f) {
        $finishes[(string) $f['finish']] = (int) $f['n'];
    }
    return ['runs' => array_map('intval', $r[0] ?? []), 'games' => array_map('intval', $g[0] ?? []), 'finishes' => $finishes];
}
