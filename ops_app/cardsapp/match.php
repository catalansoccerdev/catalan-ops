<?php
/**
 * Catalan Dream Team: matches against the coaches' teams (Matt, 5 Dec 2026).
 *
 * "once a kid has built their team above five cards ... battle against the coach's team ... just a simulated game. The odds
 * of winning don't want to be stacked too high ... better teams can lose to worse teams ... a little trophy cabinet ... a
 * match history of your wins and losses". His choices: one match a day ("scarcity ... gives you a reason to go back on the
 * app"), any coach with a team (track which coaches you've beaten, replay a coach until you beat them), a draw goes to a
 * penalty shootout, trophies plus a small coin bonus for a win.
 *
 * How a match is decided: each side's starting eleven (the child's formation, the coach's formation) gives line strengths
 * (Attack, Midfield, Defence, Goalkeeper: the average Overall of the spots in that line, an empty spot counting 0, like the
 * team rating). Expected goals for a side = 1.35 x e^(0.028 x d), where d is half the gap between its attack and the other
 * side's defence plus half the gap in team rating, held between -30 and +30 (so the weaker team always keeps a chance),
 * then between 0.3 and 3.5. Goals are drawn from a Poisson spread; scorers are picked from the eleven (forwards most often,
 * then midfielders, defenders rarely, keepers never), weighted by Shooting. A draw goes to penalties: five each, then sudden
 * death, each kick scored with a chance from the taker's Shooting and the other keeper's Overall.
 *
 * PHP 7.4 (the cards app runs on the main site's PHP 7.4). Shared by the cards app and Ops.
 */

const DTM_PER_DAY = 1;          // matches a child can play each day
const DTM_WIN_COINS = 50;       // coins for a win (only while children are earning coins)
const DTM_BASE_GOALS = 1.35;
const DTM_K = 0.028;
const DTM_GAP_CAP = 30;
const DTM_LINES = ['FWD' => 'Attack', 'MID' => 'Midfield', 'DEF' => 'Defence', 'GK' => 'Goalkeeper'];
const DTM_SCORER_WEIGHT = ['FWD' => 6, 'MID' => 3, 'DEF' => 1, 'GK' => 0];

/** Settings: on (dt_match_on, default on), matches a day (dt_match_per_day), coins for a win (dt_match_win_coins). */
function dtm_settings(PDO $pdo): array
{
    $raw = [];
    foreach (dtd_all($pdo, "SELECT k, v FROM settings WHERE k IN ('dt_match_on', 'dt_match_per_day', 'dt_match_win_coins')") as $r) {
        $raw[(string) $r['k']] = (string) $r['v'];
    }
    $per = $raw['dt_match_per_day'] ?? '';
    $coins = $raw['dt_match_win_coins'] ?? '';
    return [
        'on' => ($raw['dt_match_on'] ?? '1') === '1',
        'per_day' => preg_match('/^\d{1,2}$/', $per) && (int) $per >= 1 ? (int) $per : DTM_PER_DAY,
        'win_coins' => preg_match('/^\d{1,5}$/', $coins) ? (int) $coins : DTM_WIN_COINS,
    ];
}

function dtm_today(): string
{
    return date('Y-m-d');
}

function dtm_first_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return (string) ($parts[0] ?? '');
}

/** A short name for a player on the scoreboard (surname, or the whole name if it's short). */
function dtm_short(string $name): string
{
    $name = trim($name);
    if ((function_exists('mb_strlen') ? mb_strlen($name) : strlen($name)) <= 9) {
        return $name;
    }
    $w = preg_split('/\s+/', $name);
    $last = (string) end($w);
    return in_array(strtolower(rtrim($last, '.')), ['jr', 'jnr', 'sr', 'snr'], true) && count($w) > 1 ? (string) $w[0] : $last;
}

/**
 * One side of a match from a team rating (dtd_rating / dtco_rating): name, rating, formation, the four lines (players and
 * strength) and the players who can score or take penalties.
 */
function dtm_side(array $rating, string $name): array
{
    $lineup = $rating['lineup'];
    $lines = [];
    foreach (array_keys(DTM_LINES) as $line) {
        $lines[$line] = ['spots' => 0, 'sum' => 0, 'players' => []];
    }
    $players = [];
    $keeper = null;
    foreach ($lineup['rows'] as $row) {
        foreach ($row as $spot) {
            $line = $spot['line'];
            $lines[$line]['spots']++;
            $p = $spot['p'];
            if ($p !== null) {
                $lines[$line]['sum'] += (int) $p['overall'];
                $one = ['name' => (string) $p['name'], 'short' => dtm_short((string) $p['name']), 'line' => $line, 'pos' => (string) $spot['pos'],
                    'overall' => (int) $p['overall'], 'shooting' => (int) $p['shooting'], 'design' => (int) $p['id']];
                $lines[$line]['players'][] = $one;
                $players[] = $one;
                if ($line === 'GK') {
                    $keeper = $one;
                }
            } else {
                $lines[$line]['players'][] = null;
            }
        }
    }
    foreach ($lines as $line => $l) {
        $lines[$line]['strength'] = $l['spots'] > 0 ? (int) round($l['sum'] / $l['spots']) : 0;
    }
    return [
        'name' => $name,
        'rating' => (int) ($rating['rating'] ?? 0),
        'formation' => (string) $lineup['formation'],
        'filled' => (int) $lineup['filled'],
        'lines' => $lines,
        'players' => $players,
        'keeper' => $keeper,
    ];
}

function dtm_attack(array $side): float
{
    return 0.6 * $side['lines']['FWD']['strength'] + 0.4 * $side['lines']['MID']['strength'];
}

function dtm_defence(array $side): float
{
    return 0.2 * $side['lines']['MID']['strength'] + 0.55 * $side['lines']['DEF']['strength'] + 0.25 * $side['lines']['GK']['strength'];
}

/** Expected goals for each side: ['a' => x, 'b' => y]. */
function dtm_expected(array $a, array $b): array
{
    $gap = function (array $x, array $y): float {
        $d = 0.5 * (dtm_attack($x) - dtm_defence($y)) + 0.5 * ($x['rating'] - $y['rating']);
        $d = max(-DTM_GAP_CAP, min(DTM_GAP_CAP, $d));
        return max(0.3, min(3.5, DTM_BASE_GOALS * exp(DTM_K * $d)));
    };
    return ['a' => $gap($a, $b), 'b' => $gap($b, $a)];
}

/** The chance a taker scores a penalty against a keeper (a missing keeper counts as 50). */
function dtm_pen_chance(array $taker, ?array $keeper): float
{
    $gk = $keeper ? (int) $keeper['overall'] : 50;
    return max(0.55, min(0.9, 0.74 + 0.004 * ($taker['shooting'] - 80) - 0.003 * ($gk - 80)));
}

/** Penalty takers: best shooters first (outfield players before the keeper), five of them, repeated for sudden death. */
function dtm_takers(array $side): array
{
    $p = $side['players'];
    usort($p, function ($x, $y) {
        $kx = $x['line'] === 'GK' ? 1 : 0;
        $ky = $y['line'] === 'GK' ? 1 : 0;
        return $kx !== $ky ? $kx <=> $ky : $y['shooting'] <=> $x['shooting'];
    });
    return $p;
}

/** Average penalty chance for a side's first five takers against the other side's keeper. */
function dtm_pen_avg(array $side, array $other): float
{
    $t = array_slice(dtm_takers($side), 0, 5);
    if (!$t) {
        return 0.6;
    }
    $sum = 0.0;
    foreach ($t as $p) {
        $sum += dtm_pen_chance($p, $other['keeper']);
    }
    return $sum / count($t);
}

function dtm_pmf(float $l, int $k): float
{
    $f = 1.0;
    for ($i = 2; $i <= $k; $i++) {
        $f *= $i;
    }
    return exp(-$l) * pow($l, $k) / $f;
}

/** The chance side A wins a shootout (5 kicks each, then sudden death) with kick chances pa and pb. */
function dtm_shootout_chance(float $pa, float $pb): float
{
    $win = 0.0;
    $tie = 0.0;
    for ($x = 0; $x <= 5; $x++) {
        $px = dtm_binom(5, $x, $pa);
        for ($y = 0; $y <= 5; $y++) {
            $py = dtm_binom(5, $y, $pb);
            if ($x > $y) {
                $win += $px * $py;
            } elseif ($x === $y) {
                $tie += $px * $py;
            }
        }
    }
    $sdA = $pa * (1 - $pb);
    $sdB = $pb * (1 - $pa);
    $sd = $sdA + $sdB > 0 ? $sdA / ($sdA + $sdB) : 0.5;
    return $win + $tie * $sd;
}

function dtm_binom(int $n, int $k, float $p): float
{
    $c = 1.0;
    for ($i = 1; $i <= $k; $i++) {
        $c = $c * ($n - $k + $i) / $i;
    }
    return $c * pow($p, $k) * pow(1 - $p, $n - $k);
}

/** Side A's chance of winning (in normal time or on penalties), as a whole percentage between 1 and 99. */
function dtm_win_chance(array $a, array $b): int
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
    $p = $win + $draw * dtm_shootout_chance(dtm_pen_avg($a, $b), dtm_pen_avg($b, $a));
    return max(1, min(99, (int) round($p * 100)));
}

/** A random number between 0 and 1 (the tests pass their own so a match can be replayed). */
function dtm_rand(?callable $rng = null): float
{
    return $rng ? (float) $rng() : mt_rand() / (mt_getrandmax() + 1);
}

function dtm_poisson(float $l, ?callable $rng = null): int
{
    $limit = exp(-$l);
    $k = 0;
    $p = 1.0;
    do {
        $k++;
        $p *= dtm_rand($rng);
    } while ($p > $limit && $k < 20);
    return $k - 1;
}

/** Pick from weighted items: [[item, weight], ...]. */
function dtm_pick(array $weighted, ?callable $rng = null)
{
    $total = 0.0;
    foreach ($weighted as $w) {
        $total += $w[1];
    }
    if ($total <= 0) {
        return $weighted ? $weighted[0][0] : null;
    }
    $r = dtm_rand($rng) * $total;
    foreach ($weighted as $w) {
        $r -= $w[1];
        if ($r < 0) {
            return $w[0];
        }
    }
    return $weighted[count($weighted) - 1][0];
}

function dtm_scorer(array $side, ?callable $rng = null): ?array
{
    $w = [];
    foreach ($side['players'] as $p) {
        $w[] = [$p, DTM_SCORER_WEIGHT[$p['line']] * pow(max(20, $p['shooting']) / 80, 2)];
    }
    $pick = dtm_pick($w, $rng);
    return $pick ?: ($side['players'][0] ?? null);
}

/**
 * Play a match: side A (the child) against side B (the coach). Returns goals, the events in minute order (goals, plus a
 * few near misses and saves), the shootout if it was a draw, and the winner ('a' or 'b').
 */
function dtm_simulate(array $a, array $b, ?callable $rng = null): array
{
    $e = dtm_expected($a, $b);
    $goals = ['a' => dtm_poisson($e['a'], $rng), 'b' => dtm_poisson($e['b'], $rng)];
    $events = [];
    $used = [];
    $minute = function () use (&$used, $rng): int {
        for ($i = 0; $i < 20; $i++) {
            $m = 1 + (int) floor(dtm_rand($rng) * 90);
            if (!isset($used[$m])) {
                $used[$m] = true;
                return $m;
            }
        }
        return 1 + (int) floor(dtm_rand($rng) * 90);
    };
    $sides = ['a' => $a, 'b' => $b];
    foreach (['a', 'b'] as $s) {
        for ($i = 0; $i < $goals[$s]; $i++) {
            $p = dtm_scorer($sides[$s], $rng);
            $events[] = ['min' => $minute(), 'type' => 'goal', 'side' => $s, 'who' => $p ? $p['short'] : '', 'full' => $p ? $p['name'] : ''];
        }
    }
    // A few moments that didn't go in, so the match has some drama
    $near = 2 + (int) floor(dtm_rand($rng) * 3);
    for ($i = 0; $i < $near; $i++) {
        $s = dtm_rand($rng) < $e['a'] / ($e['a'] + $e['b']) ? 'a' : 'b';
        $o = $s === 'a' ? 'b' : 'a';
        $p = dtm_scorer($sides[$s], $rng);
        $kind = dtm_rand($rng);
        if ($kind < 0.45 && $sides[$o]['keeper']) {
            $events[] = ['min' => $minute(), 'type' => 'save', 'side' => $s, 'who' => $p ? $p['short'] : '', 'keeper' => $sides[$o]['keeper']['short']];
        } elseif ($kind < 0.7) {
            $events[] = ['min' => $minute(), 'type' => 'post', 'side' => $s, 'who' => $p ? $p['short'] : ''];
        } else {
            $events[] = ['min' => $minute(), 'type' => 'wide', 'side' => $s, 'who' => $p ? $p['short'] : ''];
        }
    }
    usort($events, function ($x, $y) {
        return $x['min'] <=> $y['min'];
    });
    $pens = null;
    if ($goals['a'] === $goals['b']) {
        $pens = dtm_shootout($a, $b, $rng);
        $winner = $pens['a'] > $pens['b'] ? 'a' : 'b';
    } else {
        $winner = $goals['a'] > $goals['b'] ? 'a' : 'b';
    }
    return ['a' => $goals['a'], 'b' => $goals['b'], 'events' => $events, 'pens' => $pens, 'winner' => $winner, 'xg' => $e];
}

/** A shootout: kicks in order (A first), five each (stopping once one side can't catch up), then sudden death. */
function dtm_shootout(array $a, array $b, ?callable $rng = null): array
{
    $takers = ['a' => dtm_takers($a), 'b' => dtm_takers($b)];
    $keeper = ['a' => $b['keeper'], 'b' => $a['keeper']];      // the keeper each side shoots at
    $score = ['a' => 0, 'b' => 0];
    $taken = ['a' => 0, 'b' => 0];
    $kicks = [];
    for ($round = 0; $round < 30; $round++) {
        foreach (['a', 'b'] as $s) {
            $list = $takers[$s];
            $taker = $list ? $list[$round % count($list)] : ['short' => '', 'shooting' => 60];
            $in = dtm_rand($rng) < dtm_pen_chance($taker, $keeper[$s]);
            $score[$s] += $in ? 1 : 0;
            $taken[$s]++;
            $kicks[] = ['side' => $s, 'who' => $taker['short'], 'in' => $in];
            if ($round < 5) {
                $leftA = 5 - $taken['a'];
                $leftB = 5 - $taken['b'];
                if ($score['a'] + $leftA < $score['b'] || $score['b'] + $leftB < $score['a']) {
                    return ['a' => $score['a'], 'b' => $score['b'], 'kicks' => $kicks];
                }
            }
        }
        if ($round >= 4 && $score['a'] !== $score['b']) {
            return ['a' => $score['a'], 'b' => $score['b'], 'kicks' => $kicks];
        }
    }
    // Practically never: still level after 30 rounds, so A's next kick settles it
    $score['a']++;
    $kicks[] = ['side' => 'a', 'who' => $takers['a'] ? $takers['a'][0]['short'] : '', 'in' => true];
    return ['a' => $score['a'], 'b' => $score['b'], 'kicks' => $kicks];
}

/* ---------- who can play whom ---------- */

/** How many matches a child has played today. */
function dtm_played_today(PDO $pdo, int $childId, ?string $day = null): int
{
    return (int) dtd_val($pdo, 'SELECT COUNT(*) FROM dt_matches WHERE child_id = ? AND day = ?', [$childId, $day ?? dtm_today()]);
}

/** Matches left today for a child. Test children (games.php dt_games_testers) can always play another (7 Dec 2026). */
function dtm_left_today(PDO $pdo, int $childId, array $s, ?string $day = null): int
{
    $left = max(0, $s['per_day'] - dtm_played_today($pdo, $childId, $day));
    if ($left === 0 && function_exists('dtg_is_tester') && dtg_is_tester($pdo, $childId)) {
        return 1;
    }
    return $left;
}

/**
 * Coaches a child can play: active coaches with a personal PIN whose Dream Team has enough players for a team rating,
 * with their side, rating and this child's record against them (played, won, lost, last result).
 * Not yet beaten first, then the highest rated.
 */
function dtm_opponents(PDO $pdo, int $childId): array
{
    $min = dtd_min_cards($pdo);
    $rows = dtd_all(
        $pdo,
        'SELECT s.id, ' . DTCO_STAFF_NAME_SQL . ' AS name
         FROM staff s
         WHERE s.id IN (SELECT k.staff_id FROM dt_coach_collection k JOIN dt_designs d ON d.id = k.design_id
                        GROUP BY k.staff_id HAVING COUNT(DISTINCT COALESCE(d.player_id, -d.id)) >= ?)' . DTCO_STAFF_ACTIVE_SQL,
        [$min]
    );
    $rec = [];
    foreach (dtd_all($pdo, 'SELECT staff_id, COUNT(*) AS played, SUM(won) AS won, MAX(id) AS last_id FROM dt_matches WHERE child_id = ? GROUP BY staff_id', [$childId]) as $r) {
        $rec[(int) $r['staff_id']] = $r;
    }
    $out = [];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        $rating = dtco_rating($pdo, $id);
        if ($rating['rating'] === null) {
            continue;
        }
        $first = dtm_first_name((string) $r['name']);
        $played = (int) ($rec[$id]['played'] ?? 0);
        $won = (int) ($rec[$id]['won'] ?? 0);
        $out[] = ['id' => $id, 'name' => (string) $r['name'], 'first_name' => $first, 'team' => 'Coach ' . $first . '’s team', 'rating' => (int) $rating['rating'],
            'ratingRow' => $rating, 'played' => $played, 'won' => $won, 'lost' => $played - $won, 'beaten' => $won > 0];
    }
    usort($out, function ($x, $y) {
        if ($x['beaten'] !== $y['beaten']) {
            return $x['beaten'] ? 1 : -1;
        }
        return $y['rating'] <=> $x['rating'] ?: strcmp($x['name'], $y['name']);
    });
    return $out;
}

/** One opponent by staff id, or null if they can't be played. */
function dtm_opponent(PDO $pdo, int $childId, int $staffId): ?array
{
    foreach (dtm_opponents($pdo, $childId) as $o) {
        if ($o['id'] === $staffId) {
            return $o;
        }
    }
    return null;
}

/**
 * Play a match for a child against a coach, in a locked transaction (so two taps can't play twice). Coins for a win are
 * only given while children are earning coins (Ops > Cards > Coins). Returns ['ok' => true, 'id' => match id] or
 * ['ok' => false, 'error' => off|limit|coach|team].
 */
function dtm_play(PDO $pdo, int $childId, string $childName, int $staffId, array $kidRating, ?callable $rng = null, ?string $day = null): array
{
    $s = dtm_settings($pdo);
    if (!$s['on']) {
        return ['ok' => false, 'error' => 'off'];
    }
    if ($kidRating['rating'] === null) {
        return ['ok' => false, 'error' => 'team'];
    }
    $day = $day ?? dtm_today();
    $pdo->beginTransaction();
    try {
        dtd_q($pdo, 'SELECT id FROM children WHERE id = ? FOR UPDATE', [$childId]);
        if (dtm_left_today($pdo, $childId, $s, $day) <= 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'limit'];
        }
        $opp = dtm_opponent($pdo, $childId, $staffId);
        if ($opp === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'coach'];
        }
        $a = dtm_side($kidRating, $childName . '’s team');
        $b = dtm_side($opp['ratingRow'], $opp['team']);
        $chance = dtm_win_chance($a, $b);
        $m = dtm_simulate($a, $b, $rng);
        $won = $m['winner'] === 'a';
        $coins = 0;
        if ($won && $s['win_coins'] > 0) {
            $earning = dtd_setting($pdo, 'dt_coins_on', '0') === '1';
            if ($earning) {
                $coins = $s['win_coins'];
            }
        }
        $detail = [
            'a' => dtm_side_summary($a), 'b' => dtm_side_summary($b), 'events' => $m['events'], 'pens' => $m['pens'],
            'coach' => ['id' => $staffId, 'first_name' => $opp['first_name']],
        ];
        dtd_q(
            $pdo,
            'INSERT INTO dt_matches (child_id, staff_id, day, kid_rating, coach_rating, kid_goals, coach_goals, kid_pens, coach_pens, won, chance, coins, detail)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$childId, $staffId, $day, $a['rating'], $b['rating'], $m['a'], $m['b'], $m['pens'] ? $m['pens']['a'] : null, $m['pens'] ? $m['pens']['b'] : null,
                $won ? 1 : 0, $chance, $coins, json_encode($detail, JSON_UNESCAPED_UNICODE)]
        );
        $id = (int) $pdo->lastInsertId();
        if ($coins > 0) {
            $score = $m['a'] . '–' . $m['b'] . ($m['pens'] ? ' (' . $m['pens']['a'] . '–' . $m['pens']['b'] . ' on penalties)' : '');
            dtd_q($pdo, "INSERT INTO dt_coins (child_id, coins, kind, note) VALUES (?, ?, 'match', ?)", [$childId, $coins, dtd_cut('Beat Coach ' . $opp['first_name'] . ' ' . $score, 160)]);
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

/** What's kept of a side for the replay and the team sheet: name, rating, formation and each line's players and strength. */
function dtm_side_summary(array $side): array
{
    $lines = [];
    foreach ($side['lines'] as $line => $l) {
        $lines[$line] = ['strength' => $l['strength'], 'players' => array_map(function ($p) {
            return $p ? $p['short'] : null;
        }, $l['players'])];
    }
    return ['name' => $side['name'], 'rating' => $side['rating'], 'formation' => $side['formation'], 'lines' => $lines];
}

/** One match with its detail decoded, for the child it belongs to. */
function dtm_match(PDO $pdo, int $matchId, int $childId): ?array
{
    $row = dtd_all($pdo, 'SELECT * FROM dt_matches WHERE id = ? AND child_id = ?', [$matchId, $childId]);
    if (!$row) {
        return null;
    }
    $m = $row[0];
    $m['detail'] = json_decode((string) $m['detail'], true) ?: [];
    return $m;
}

/** A child's matches, newest first, with each coach's first name. */
function dtm_history(PDO $pdo, int $childId, int $limit = 0): array
{
    $rows = dtd_all(
        $pdo,
        'SELECT m.*, ' . DTCO_STAFF_NAME_SQL . ' AS coach_name FROM dt_matches m JOIN staff s ON s.id = m.staff_id
         WHERE m.child_id = ? ORDER BY m.id DESC' . ($limit > 0 ? ' LIMIT ' . (int) $limit : ''),
        [$childId]
    );
    foreach ($rows as &$r) {
        $r['coach_first'] = dtm_first_name((string) $r['coach_name']);
    }
    return $rows;
}

/** Totals: played, won, lost, current winning run, coaches beaten. */
function dtm_record(array $history): array
{
    $won = 0;
    $run = 0;
    $runOpen = true;
    $beaten = [];
    foreach ($history as $m) {           // newest first
        if ((int) $m['won'] === 1) {
            $won++;
            $beaten[(int) $m['staff_id']] = true;
            if ($runOpen) {
                $run++;
            }
        } else {
            $runOpen = false;
        }
    }
    return ['played' => count($history), 'won' => $won, 'lost' => count($history) - $won, 'run' => $run, 'beaten' => count($beaten)];
}

/** "3–1", "2–2 (4–3 pens)". */
function dtm_score(array $m, bool $kidFirst = true): string
{
    $a = (int) $m['kid_goals'];
    $b = (int) $m['coach_goals'];
    $s = $kidFirst ? $a . '–' . $b : $b . '–' . $a;
    if ($m['kid_pens'] !== null) {
        $pa = (int) $m['kid_pens'];
        $pb = (int) $m['coach_pens'];
        $s .= ' (' . ($kidFirst ? $pa . '–' . $pb : $pb . '–' . $pa) . ' pens)';
    }
    return $s;
}

/* ---------- trophies ---------- */

const DTM_TROPHIES = [
    'first' => ['First win', 'Win a match.'],
    'clean' => ['Clean sheet', 'Win without letting a goal in.'],
    'hattrick' => ['Hat-trick', 'One of your players scores three in a match.'],
    'pens' => ['Penalty hero', 'Win a penalty shootout.'],
    'giant' => ['Giant killer', 'Beat a coach whose team is rated 5 or more higher than yours.'],
    'streak' => ['On a roll', 'Win 3 matches in a row.'],
    'three' => ['Coach crusher', 'Beat 3 different coaches.'],
    'all' => ['Beat them all', 'Beat every coach who has a team.'],
    'ten' => ['10 wins', 'Win 10 matches.'],
    'legend' => ['Club legend', 'Win 25 matches.'],
];

/**
 * The trophy cabinet, worked out from the match history: each trophy with earned (and the date and match that won it)
 * or progress. $coaches is the number of coaches who have a team now (for "Beat them all").
 */
function dtm_trophies(array $history, int $coaches): array
{
    $got = [];
    $wins = 0;
    $run = 0;
    $beaten = [];
    $hit = function (string $key, array $m) use (&$got) {
        if (!isset($got[$key])) {
            $got[$key] = ['day' => (string) $m['day'], 'match' => (int) $m['id']];
        }
    };
    foreach (array_reverse($history) as $m) {       // oldest first
        $won = (int) $m['won'] === 1;
        $detail = is_array($m['detail'] ?? null) ? $m['detail'] : (json_decode((string) ($m['detail'] ?? ''), true) ?: []);
        if ($won) {
            $wins++;
            $run++;
            $beaten[(int) $m['staff_id']] = true;
            $hit('first', $m);
            if ((int) $m['coach_goals'] === 0) {
                $hit('clean', $m);
            }
            if ($m['kid_pens'] !== null) {
                $hit('pens', $m);
            }
            if ((int) $m['coach_rating'] - (int) $m['kid_rating'] >= 5) {
                $hit('giant', $m);
            }
            if ($run >= 3) {
                $hit('streak', $m);
            }
            if (count($beaten) >= 3) {
                $hit('three', $m);
            }
            if ($coaches > 0 && count($beaten) >= $coaches) {
                $hit('all', $m);
            }
            if ($wins >= 10) {
                $hit('ten', $m);
            }
            if ($wins >= 25) {
                $hit('legend', $m);
            }
        } else {
            $run = 0;
        }
        $byScorer = [];
        foreach ((array) ($detail['events'] ?? []) as $ev) {
            if (($ev['type'] ?? '') === 'goal' && ($ev['side'] ?? '') === 'a') {
                $k = (string) ($ev['full'] ?? $ev['who'] ?? '');
                $byScorer[$k] = ($byScorer[$k] ?? 0) + 1;
                if ($byScorer[$k] >= 3) {
                    $hit('hattrick', $m);
                }
            }
        }
    }
    $progress = [
        'three' => min(3, count($beaten)) . ' of 3 coaches beaten',
        'all' => count($beaten) . ' of ' . max($coaches, count($beaten)) . ' coaches beaten',
        'ten' => min(10, $wins) . ' of 10 wins',
        'legend' => min(25, $wins) . ' of 25 wins',
        'streak' => min(3, $run) . ' in a row so far',
    ];
    $out = [];
    foreach (DTM_TROPHIES as $key => [$name, $how]) {
        $out[] = ['key' => $key, 'name' => $name, 'how' => $how, 'earned' => isset($got[$key]), 'day' => $got[$key]['day'] ?? null,
            'match' => $got[$key]['match'] ?? null, 'progress' => isset($got[$key]) ? '' : ($progress[$key] ?? '')];
    }
    return $out;
}

/** Trophies a match won (first earned in that match). */
function dtm_new_trophies(array $trophies, int $matchId): array
{
    return array_values(array_filter($trophies, function ($t) use ($matchId) {
        return $t['earned'] && (int) $t['match'] === $matchId;
    }));
}

/** A coach's record against the children: played, the coach's wins, the children's wins. */
function dtm_coach_record(PDO $pdo, int $staffId): array
{
    $r = dtd_all($pdo, 'SELECT COUNT(*) AS played, COALESCE(SUM(won), 0) AS kids FROM dt_matches WHERE staff_id = ?', [$staffId]);
    $played = (int) ($r[0]['played'] ?? 0);
    $kids = (int) ($r[0]['kids'] ?? 0);
    return ['played' => $played, 'coach' => $played - $kids, 'kids' => $kids];
}

/** Ops: matches today and in all, and each coach's record against the kids (busiest first). */
function dtm_overview(PDO $pdo, ?string $day = null): array
{
    $t = dtd_all(
        $pdo,
        'SELECT COUNT(*) AS played, COALESCE(SUM(won), 0) AS kids, COUNT(DISTINCT child_id) AS children,
            COALESCE(SUM(day = ?), 0) AS today, COALESCE(SUM(kid_pens IS NOT NULL), 0) AS pens, COALESCE(SUM(coins), 0) AS coins
         FROM dt_matches',
        [$day ?? dtm_today()]
    );
    $coaches = dtd_all(
        $pdo,
        'SELECT m.staff_id, ' . DTCO_STAFF_NAME_SQL . ' AS name, COUNT(*) AS played, COALESCE(SUM(m.won), 0) AS kids,
            COUNT(DISTINCT m.child_id) AS children, MAX(m.created_at) AS last_at
         FROM dt_matches m JOIN staff s ON s.id = m.staff_id
         GROUP BY m.staff_id ORDER BY played DESC, name'
    );
    $row = $t[0] ?? [];
    return [
        'played' => (int) ($row['played'] ?? 0), 'kids' => (int) ($row['kids'] ?? 0), 'children' => (int) ($row['children'] ?? 0),
        'today' => (int) ($row['today'] ?? 0), 'pens' => (int) ($row['pens'] ?? 0), 'coins' => (int) ($row['coins'] ?? 0),
        'coaches' => $coaches,
    ];
}
