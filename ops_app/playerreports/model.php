<?php
/*
 * Player reports: the report model from Matt's Player Report Builder v12, in PHP (26 Nov 2026).
 *
 * rp_model() builds exactly the report the builder previews and puts in its PDF: the introduction, effort and attitude,
 * a part for each scored topic and the final message, with the same totals out of 100 and the same bands.
 * test/reports_parity.php checks it against the builder's own JavaScript on hundreds of random players.
 *
 * A report's data is the builder's player object:
 *   profile: fname, lname, age, pronoun (they/he/she), pos, strength, goal, personality
 *   effort:  effort, attitude, resilience (1-10)
 *   topics:  per topic: scores (criterion id => 1-10), pos (up to 3 'went well' indexes), imp (up to 2 'to develop'),
 *            challenge (1-3), note, touched (scored)
 * The class settings: cls (e.g. "Saturday 9:15am"), style (auto/narrative/scored), topics (which topics this term).
 * PHP 7.4 compatible: the parent account uses it too.
 */

require_once __DIR__ . '/content.php';
require_once __DIR__ . '/content_young.php';

const RP_PRON = [
    'they' => ['s' => 'they', 'o' => 'them', 'p' => 'their', 'r' => 'themselves'],
    'he' => ['s' => 'he', 'o' => 'him', 'p' => 'his', 'r' => 'himself'],
    'she' => ['s' => 'she', 'o' => 'her', 'p' => 'her', 'r' => 'herself'],
];
const RP_STYLES = ['auto', 'narrative', 'scored'];

/* ---------- bands and levels ---------- */

/** Developing (1-3), Working on it (4-5), Good (6-7), Excellent (8-10). */
function rp_band(int $v): array
{
    $bands = RP_BANDS;
    foreach ($bands as $b) {
        if ($v <= $b['max']) {
            return $b;
        }
    }
    return $bands[3];
}

/** Band for a total out of 100. */
function rp_tband(int $v): array
{
    return rp_band($v <= 39 ? 3 : ($v <= 59 ? 5 : ($v <= 79 ? 7 : 10)));
}

function rp_level(int $v): string
{
    return $v >= 8 ? 'hi' : ($v >= 5 ? 'mid' : 'lo');
}

/* ---------- a blank report, and cleaning what comes in from a form ---------- */

function rp_fresh_topic(string $t): array
{
    $crit = RP_CRITERIA;
    $scores = [];
    foreach ($crit[$t] as $c) {
        $scores[$c['id']] = 5;
    }
    return ['scores' => $scores, 'pos' => [], 'imp' => [], 'challenge' => 3, 'note' => '', 'touched' => false];
}

function rp_fresh_player(array $p = []): array
{
    $topics = [];
    foreach (RP_TOPICS as $t) {
        $topics[$t] = rp_fresh_topic($t);
    }
    return [
        'profile' => [
            'fname' => isset($p['fname']) ? (string) $p['fname'] : '',
            'lname' => isset($p['lname']) ? (string) $p['lname'] : '',
            'age' => isset($p['age']) ? (string) $p['age'] : '',
            'pronoun' => isset($p['pronoun']) && isset(RP_PRON[$p['pronoun']]) ? (string) $p['pronoun'] : 'they',
            'pos' => '', 'strength' => '', 'goal' => '', 'personality' => '',
        ],
        'effort' => ['effort' => 5, 'attitude' => 5, 'resilience' => 5],
        'topics' => $topics,
    ];
}

/** The builder's cleanPlayer(): keeps only known keys and values in range. */
function rp_clean_player(array $src): array
{
    $pl = rp_fresh_player();
    $crit = RP_CRITERIA;
    $obs = RP_OBS;
    $chal = RP_CHALLENGES;
    if (isset($src['profile']) && is_array($src['profile'])) {
        foreach (array_keys($pl['profile']) as $k) {
            if (isset($src['profile'][$k]) && is_string($src['profile'][$k])) {
                $pl['profile'][$k] = $src['profile'][$k];
            }
        }
    }
    if (!isset(RP_PRON[$pl['profile']['pronoun']])) {
        $pl['profile']['pronoun'] = 'they';
    }
    foreach (RP_EFFORT as $e) {
        $v = isset($src['effort'][$e['k']]) ? $src['effort'][$e['k']] : null;
        if (is_numeric($v) && (int) $v >= 1 && (int) $v <= 10) {
            $pl['effort'][$e['k']] = (int) $v;
        }
    }
    foreach (RP_TOPICS as $t) {
        if (!isset($src['topics'][$t]) || !is_array($src['topics'][$t])) {
            continue;
        }
        $s = $src['topics'][$t];
        $d = &$pl['topics'][$t];
        foreach ($crit[$t] as $c) {
            $v = isset($s['scores'][$c['id']]) ? $s['scores'][$c['id']] : null;
            if (is_numeric($v) && (int) $v >= 1 && (int) $v <= 10) {
                $d['scores'][$c['id']] = (int) $v;
            }
        }
        foreach (['pos' => ['positive', 3], 'imp' => ['improve', 2]] as $k => $rule) {
            $keep = [];
            foreach ((isset($s[$k]) && is_array($s[$k]) ? $s[$k] : []) as $i) {
                if (is_numeric($i) && isset($obs[$t][$rule[0]][(int) $i]) && !in_array((int) $i, $keep, true)) {
                    $keep[] = (int) $i;
                }
            }
            $d[$k] = array_slice($keep, 0, $rule[1]);
        }
        if (isset($s['challenge']) && is_numeric($s['challenge']) && isset($chal[$t][(int) $s['challenge']])) {
            $d['challenge'] = (int) $s['challenge'];
        }
        $d['note'] = isset($s['note']) && is_string($s['note']) ? $s['note'] : '';
        $d['touched'] = !empty($s['touched']);
        unset($d);
    }
    return $pl;
}

/** Class settings with safe defaults. */
function rp_clean_class(array $c): array
{
    $topics = [];
    foreach (RP_TOPICS as $t) {
        if (isset($c['topics']) && is_array($c['topics']) && in_array($t, $c['topics'], true)) {
            $topics[] = $t;
        }
    }
    return [
        'cls' => isset($c['cls']) ? (string) $c['cls'] : '',
        'style' => isset($c['style']) && in_array($c['style'], RP_STYLES, true) ? (string) $c['style'] : 'auto',
        'topics' => $topics ?: RP_TOPICS_DEFAULT,
        'date' => isset($c['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $c['date']) ? (string) $c['date'] : date('Y-m-d'),
    ];
}

/* ---------- text helpers (same rules as the builder) ---------- */

function rp_cap_first(string $s): string
{
    return $s === '' ? $s : mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

function rp_cap_words(string $s): string
{
    return (string) preg_replace_callback("/(^|[\\s\\-'])(\\p{Ll})/u", function ($m) {
        return $m[1] . mb_strtoupper($m[2]);
    }, $s);
}

function rp_sentence_case(string $s): string
{
    return (string) preg_replace_callback('/(^\s*|[.!?]\s+)(\p{Ll})/u', function ($m) {
        return $m[1] . mb_strtoupper($m[2]);
    }, $s);
}

function rp_article(string $w): string
{
    return preg_match('/^[aeiou]/i', $w) ? 'an' : 'a';
}

/** Switches the builder's 'they' wording to he or she. */
function rp_pron(string $text, string $key): string
{
    if ($key === 'they' || !isset(RP_PRON[$key])) {
        return $text;
    }
    $p = RP_PRON[$key];
    $pairs = [
        '/\bthey are\b/' => $p['s'] . ' is',
        '/\bthey do not\b/' => $p['s'] . ' does not',
        '/\bthey experiment\b/' => $p['s'] . ' experiments',
        '/\bthey already know\b/' => $p['s'] . ' already knows',
        '/\bthemselves\b/' => $p['r'],
        '/\btheir\b/' => $p['p'],
        '/\bthem\b/' => $p['o'],
        '/\bthey\b/' => $p['s'],
        '/\bThey\b/' => rp_cap_first($p['s']),
        '/\bTheir\b/' => rp_cap_first($p['p']),
    ];
    foreach ($pairs as $re => $to) {
        $text = (string) preg_replace($re, $to, $text);
    }
    return $text;
}

/** The builder's say(): {n} becomes the child's name, then pronouns, then capital letters at the start of sentences. */
function rp_say(string $tpl, array $info): string
{
    $t = rp_pron(str_replace('{n}', "\x01", $tpl), $info['pronoun']);
    return rp_sentence_case(str_replace("\x01", $info['name'], $t));
}

function rp_profile_info(array $pl, array $class): array
{
    $p = $pl['profile'];
    $goals = RP_GOALS;
    $first = rp_cap_words(trim((string) $p['fname']));
    $last = rp_cap_words(trim((string) $p['lname']));
    $age = preg_match('/^\s*[+-]?(\d+)/', (string) $p['age'], $m) ? (int) $m[1] : 0;
    $full = trim($first . ($first !== '' && $last !== '' ? ' ' : '') . $last);
    return [
        'first' => $first,
        'name' => $first !== '' ? $first : 'the player',
        'fullName' => $full !== '' ? $full : 'Player name',
        'short' => $first !== '' ? $first . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : '') : 'Unnamed',
        'age' => $age,
        'pronoun' => $p['pronoun'],
        'cls' => trim((string) $class['cls']),
        'pos' => ($p['pos'] !== '' && $p['pos'] !== 'No preference yet') ? (string) $p['pos'] : '',
        'strength' => (string) $p['strength'],
        'goal' => isset($goals[$p['goal']]) ? $goals[$p['goal']] : '',
        'personality' => trim((string) $p['personality']),
    ];
}

/** Auto: the written report only for 9 and under, scored for 10 and over (and when no age is known). */
function rp_is_narrative(array $info, string $style): bool
{
    return $style === 'narrative' || ($style === 'auto' && $info['age'] > 0 && $info['age'] <= 9);
}

/** Staff's "is…" notes as a sentence, e.g. "shy at first" → "Harry is shy at first." */
function rp_personality_line(array $info): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', $info['personality']));
    if ($t === '') {
        return '';
    }
    if (!preg_match('/[.!?…]$/u', $t)) {
        $t .= '.';
    }
    $lowerFirst = function ($x) {
        return preg_match('/^\p{Lu}\p{Ll}/u', $x) ? mb_strtolower(mb_substr($x, 0, 1)) . mb_substr($x, 1) : $x;
    };
    $words = preg_split('/\s/u', $t);
    $w0 = (string) preg_replace("/[^\\p{L}'-]/u", '', (string) $words[0]);
    $fn = mb_strtolower($info['first']);
    if (preg_match("/^(he|she|they|he's|she's|they're)$/i", $w0)
        || ($fn !== '' && mb_strlen($w0) >= 2 && preg_match('/^\p{Lu}/u', $w0) && strpos($fn, mb_strtolower($w0)) === 0)) {
        return rp_cap_first($t);
    }
    if (preg_match('/^(is|was|has|loves|likes)\b/i', $t)) {
        return $info['name'] . ' ' . $lowerFirst($t);
    }
    // "always tries hard" keeps its verb, but "always first to arrive" needs "is" (26 Nov 2026; the builder left it out)
    if (preg_match('/^(always|never|really)\s+(\S+)/iu', $t, $mm) && rp_looks_like_verb($mm[2])) {
        return $info['name'] . ' ' . $lowerFirst($t);
    }
    return $info['name'] . ' is ' . $lowerFirst($t);
}

/** Whether a word after "always/never/really" is a verb ("tries", "gives", "has"), not an adjective ("first", "kind", "nervous"). */
function rp_looks_like_verb(string $w): bool
{
    $w = mb_strtolower((string) preg_replace("/[^\\p{L}']/u", '', $w));
    if (in_array($w, ['has', 'is', 'was', 'does', 'goes', 'did', 'had', 'puts', 'gets', 'lets', 'sets'], true)) {
        return true;
    }
    return mb_strlen($w) > 3 && substr($w, -1) === 's' && !preg_match('/(ss|us|ous|ious)$/', $w);
}

/** JavaScript's Math.round (halves go up). */
function rp_round(float $v): int
{
    return (int) floor($v + 0.5);
}

function rp_skill_avg(array $pl, string $t): float
{
    $crit = RP_CRITERIA;
    $sum = 0;
    foreach ($crit[$t] as $c) {
        $sum += !empty($pl['topics'][$t]['scores'][$c['id']]) ? $pl['topics'][$t]['scores'][$c['id']] : 5;
    }
    return $sum / count($crit[$t]);
}

/** A topic's score out of 100: the average of its four skills and the three effort scores. */
function rp_calc_total(array $pl, string $t): int
{
    $crit = RP_CRITERIA;
    $sum = 0;
    $n = 0;
    foreach ($crit[$t] as $c) {
        $sum += !empty($pl['topics'][$t]['scores'][$c['id']]) ? $pl['topics'][$t]['scores'][$c['id']] : 5;
        $n++;
    }
    foreach (RP_EFFORT as $e) {
        $sum += !empty($pl['effort'][$e['k']]) ? $pl['effort'][$e['k']] : 5;
        $n++;
    }
    return rp_round($sum / $n * 10);
}

/** Topics scored for this player, in the class's order. */
function rp_scored_topics(array $pl, array $class): array
{
    $out = [];
    foreach ($class['topics'] as $t) {
        if (!empty($pl['topics'][$t]['touched'])) {
            $out[] = $t;
        }
    }
    return $out;
}

/* ---------- the report ---------- */

/** The builder's buildModel(): everything the report shows. */
/** Read-aloud reports put each sentence on its own line, so a parent can read them one line at a time (Matt, 26 Nov 2026). */
function rp_lines(string $text): string
{
    $t = trim((string) preg_replace('/[ \t]+/u', ' ', $text));
    $t = (string) preg_replace('/([.!?])[ ]+(?=[\p{Lu}0-9"“‘(])/u', "$1\n", $t);
    return (string) preg_replace('/\s*\n\s*/u', "\n", $t);
}
/** Young children (6 and under) on a written report get the read-aloud wording that talks to them as "you". */
function rp_is_young(array $info, bool $narrative): bool
{
    return $narrative && $info['age'] > 0 && $info['age'] <= RP_YOUNG_AGE;
}
/** The coach's personality note (written about the child) turned to talk to the child: "always smiling" -> "Your coaches say you are always smiling." */
function rp_you_personality(array $info): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', $info['personality']));
    $t = rtrim($t, " .!?…");
    if ($t === '') {
        return '';
    }
    $words = explode(' ', $t);
    $w0 = mb_strtolower((string) preg_replace("/[^\\p{L}'’-]/u", '', $words[0]));
    $fn = mb_strtolower($info['first']);
    if (in_array($w0, ['he', 'she', 'they'], true) || ($fn !== '' && $w0 === $fn)) {
        $t = trim(mb_substr($t, mb_strlen($words[0])));
    } elseif (in_array($w0, ["he's", "she's", "they're", "he’s", "she’s", "they’re"], true) || ($fn !== '' && ($w0 === $fn . "'s" || $w0 === $fn . '’s'))) {
        $t = 'is ' . trim(mb_substr($t, mb_strlen($words[0])));
    }
    if ($t === '') {
        return '';
    }
    $verbs = ['is' => 'are', 'was' => 'were', 'has' => 'have', 'loves' => 'love', 'likes' => 'like', 'enjoys' => 'enjoy', 'always' => 'are always', 'really' => 'are really', 'never' => 'never'];
    $first = explode(' ', $t, 2);
    $k = mb_strtolower($first[0]);
    $rest = isset($first[1]) ? $first[1] : '';
    if (isset($verbs[$k])) {
        if ($k === 'never' && preg_match('/^(\p{L}+?)s\b(.*)$/u', $rest, $mm)) {
            $rest = $mm[1] . $mm[2]; // "never gives up" -> "never give up"
        }
        $t = $verbs[$k] . ($rest !== '' ? ' ' . $rest : '');
    } else {
        $t = 'are ' . (preg_match('/^\p{Lu}\p{Ll}/u', $t) ? mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1) : $t);
    }
    $swap = ['/\b(his|her|their)\b/iu' => 'your', '/\b(himself|herself|themselves)\b/iu' => 'yourself', '/\b(him|them)\b/iu' => 'you', '/\b(he|she|they)\b/iu' => 'you',
        '/\b(and|but|or)\s+is\b/u' => '$1 are', '/\b(and|but|or)\s+was\b/u' => '$1 were', '/\b(and|but|or)\s+has\b/u' => '$1 have',
    ];
    foreach ($swap as $re => $to) {
        $t = (string) preg_replace($re, $to, $t);
    }
    $plain = ['loves' => 'love', 'likes' => 'like', 'enjoys' => 'enjoy', 'tries' => 'try', 'gives' => 'give', 'works' => 'work', 'listens' => 'listen', 'helps' => 'help', 'plays' => 'play', 'wants' => 'want', 'makes' => 'make', 'brings' => 'bring', 'goes' => 'go'];
    $t = (string) preg_replace_callback('/\b(and|but|or)\s+(\p{L}+)\b/u', function ($mm) use ($plain) {
        $w = mb_strtolower($mm[2]);
        return isset($plain[$w]) ? $mm[1] . ' ' . $plain[$w] : $mm[0];
    }, $t);
    return 'Your coaches say you ' . $t . '.';
}
function rp_model(array $pl, array $class): array
{
    $class = rp_clean_class($class);
    $pl = rp_clean_player($pl);
    $crit = RP_CRITERIA;
    $sfb = RP_SCORE_FEEDBACK;
    $efb = RP_EFFORT_FEEDBACK;
    $obsAll = RP_OBS;
    $chal = RP_CHALLENGES;
    $info = rp_profile_info($pl, $class);
    $narrative = rp_is_narrative($info, $class['style']);
    $n = $info['name'];
    $T = function (string $tpl) use ($info) {
        return rp_say($tpl, $info);
    };
    $scored = rp_scored_topics($pl, $class);
    $totals = [];
    foreach ($scored as $t) {
        $totals[] = rp_calc_total($pl, $t);
    }
    $overall = $totals ? rp_round(array_sum($totals) / count($totals)) : 0;
    $overallBand = rp_tband($overall);
    $styleLabel = $narrative ? 'Narrative Report' : 'Scored Report';
    $young = rp_is_young($info, $narrative);
    $Y = function (string $tpl) use ($n) {
        return rp_sentence_case(str_replace('{n}', $n, $tpl));
    };
    $yStrength = $info['strength'] !== '' ? (isset(RP_YOUNG_STRENGTHS[$info['strength']]) ? RP_YOUNG_STRENGTHS[$info['strength']] : mb_strtolower($info['strength'])) : '';
    $yGoal = isset(RP_YOUNG_GOALS[$pl['profile']['goal']]) ? RP_YOUNG_GOALS[$pl['profile']['goal']] : '';
    $badges = array_values(array_filter([$info['cls'], $info['age'] ? 'Age ' . $info['age'] : '', $info['pos'], $styleLabel], 'strlen'));

    $intro = $young ? implode("\n", array_values(array_filter([
        "Hello {$n}!",
        'This is your Catalan Soccer report for this term.',
        "We've loved watching you play " . ($info['cls'] !== '' ? 'in your ' . $info['cls'] . ' class ' : '') . 'every week.',
        $info['pos'] !== '' ? "You've been playing as " . rp_article($info['pos']) . ' ' . mb_strtolower($info['pos']) . '.' : '',
        rp_you_personality($info),
        $yStrength !== '' ? "You're brilliant at " . $yStrength . '!' : '',
        $yGoal !== '' ? "We're helping you to " . $yGoal . '.' : '',
    ], 'strlen'))) : implode(' ', array_values(array_filter([
        "Dear parents and guardians, here is {$n}'s player development report from our " . ($info['cls'] !== '' ? $info['cls'] : 'Catalan Soccer') . ' programme.',
        $info['pos'] !== '' ? "{$n} has been playing as " . rp_article($info['pos']) . ' ' . mb_strtolower($info['pos']) . '.' : '',
        rp_personality_line($info),
        $info['strength'] !== '' ? $T("A real strength of {n}'s is their " . mb_strtolower($info['strength']) . ', which shines through in every session.') : '',
        $info['goal'] !== '' ? $T('We are helping {n} work towards their personal goal: to ' . $info['goal'] . '.') : '',
    ], 'strlen')));

    $effortItems = [];
    $effortText = [];
    foreach (RP_EFFORT as $e) {
        $v = !empty($pl['effort'][$e['k']]) ? (int) $pl['effort'][$e['k']] : 5;
        $effortItems[] = ['k' => $e['k'], 'l' => $e['l'], 'v' => $v, 'b' => rp_band($v)];
        $effortText[] = $young ? $Y(RP_YOUNG_EFFORT[$e['k']][rp_level($v)]) : $T($efb[$e['k']][rp_level($v)]);
    }

    $topics = [];
    foreach ($scored as $ix => $t) {
        $tp = $pl['topics'][$t];
        $tot = $totals[$ix];
        $skills = [];
        $para = [];
        foreach ($crit[$t] as $c) {
            $v = !empty($tp['scores'][$c['id']]) ? (int) $tp['scores'][$c['id']] : 5;
            $skills[] = ['id' => $c['id'], 'l' => $c['l'], 'v' => $v, 'b' => rp_band($v)];
            if ($young && isset(RP_YOUNG_SCORE_FEEDBACK[$t][$c['id']])) {
                $para[] = $Y(RP_YOUNG_SCORE_FEEDBACK[$t][$c['id']][rp_level($v)]);
            } elseif (isset($sfb[$t][$c['id']])) {
                $para[] = $T($sfb[$t][$c['id']][rp_level($v)]);
            }
        }
        $scorePara = implode(' ', array_values(array_filter($para, 'strlen')));
        $obs = [];
        foreach ($tp['pos'] as $i) {
            $obs[] = $young && isset(RP_YOUNG_OBS[$t]['positive'][$i]) ? $Y(RP_YOUNG_OBS[$t]['positive'][$i]) : $T($obsAll[$t]['positive'][$i]['text']);
        }
        foreach ($tp['imp'] as $i) {
            $obs[] = $young && isset(RP_YOUNG_OBS[$t]['improve'][$i]) ? $Y(RP_YOUNG_OBS[$t]['improve'][$i]) : $T($obsAll[$t]['improve'][$i]['text']);
        }
        $obs = array_values(array_unique($obs));
        if ($young) {
            $secs = [['Coach feedback', implode("\n", array_values(array_filter(array_merge($para, $obs), 'strlen')))]];
        } elseif ($narrative) {
            $secs = [['Coach feedback', implode(' ', array_values(array_filter(array_merge([$scorePara], $obs), 'strlen')))]];
        } else {
            $secs = [['Skill feedback', $scorePara], ['Coach observations', implode(' ', $obs)]];
        }
        if (trim($tp['note']) !== '') {
            $secs[] = ['From the coach', trim($tp['note'])];
        }
        if ($young && isset(RP_YOUNG_CHALLENGES[$t])) {
            $secs[] = ['Home challenge', $Y(isset(RP_YOUNG_CHALLENGES[$t][$tp['challenge']]) ? RP_YOUNG_CHALLENGES[$t][$tp['challenge']] : RP_YOUNG_CHALLENGES[$t][3])];
        } else {
            $secs[] = ['Home challenge', $T(isset($chal[$t][$tp['challenge']]) ? $chal[$t][$tp['challenge']] : $chal[$t][3])];
        }
        $sections = [];
        foreach ($secs as $s) {
            if ($s[1] !== '') {
                $sections[] = ['label' => $s[0], 'text' => $young ? rp_lines($s[1]) : $s[1]];
            }
        }
        $topics[] = ['t' => $t, 'tot' => $tot, 'b' => rp_tband($tot), 'skills' => $skills, 'sections' => $sections];
    }

    $standout = $info['strength'] !== ''
        ? $T("One quality that has stood out throughout is {n}'s " . mb_strtolower($info['strength']) . '.')
        : $T('{n} has brought real commitment and a great attitude to every session.');
    $goalLine = $info['goal'] !== '' ? ' ' . $T('We will keep supporting {n} with their goal to ' . $info['goal'] . '.') : '';
    if ($young) {
        $final = ['label' => 'Final message', 'text' => implode("\n", array_values(array_filter([
            $Y('Well done, {n}!'),
            "You've had a brilliant term at Catalan Soccer, and your coaches are so proud of you.",
            $yStrength !== '' ? 'Keep ' . $yStrength . '!' : "You always try your best, and that's the most important thing.",
            $yGoal !== '' ? "Next term, we'll keep helping you " . $yGoal . '.' : '',
            'See you at football soon, and keep having fun!',
        ], 'strlen')))];
    } elseif ($narrative) {
        $final = ['label' => 'Final message', 'text' => $T('{n} has had a brilliant time at Catalan Soccer and we have absolutely loved coaching them.') . ' ' . $standout . $goalLine . ' '
            . $T('Keep up the amazing work — we are so proud of everything {n} has achieved and we cannot wait to continue this journey together!')];
    } else {
        $verdict = $overall >= 80 ? 'has had an outstanding block of sessions and shown fantastic development'
            : ($overall >= 60 ? 'has shown fantastic development and growth'
            : ($overall >= 40 ? 'is making steady progress and building strong foundations'
            : 'is at an exciting early stage of their development, with plenty of progress to come'));
        $final = ['label' => 'Final summary', 'text' => $T("With an overall score of {$overall}/100 ({$overallBand['l']}), {n} {$verdict}.") . ' ' . $standout . $goalLine . ' '
            . $T('We are incredibly proud of {n} and look forward to continuing their journey with us at Catalan Soccer.')];
    }
    return [
        'info' => $info,
        'name' => $n,
        'fullName' => $info['fullName'],
        'narrative' => $narrative,
        'young' => $young,
        'styleLabel' => $styleLabel,
        'badges' => $badges,
        'overall' => $overall,
        'overallBand' => $overallBand,
        'intro' => $intro,
        'effort' => ['items' => $effortItems, 'text' => implode($young ? "\n" : ' ', $effortText)],
        'topics' => $topics,
        'final' => $final,
        'dateStr' => date('j F Y', strtotime($class['date'])),
    ];
}

/** The builder's reportText(): the report as plain text (Copy text). */
function rp_report_text(array $m): string
{
    $l = ['CATALAN SOCCER — PLAYER DEVELOPMENT REPORT', $m['fullName'] . ($m['badges'] ? ' · ' . implode(' · ', $m['badges']) : ''), $m['dateStr']];
    if (!$m['narrative']) {
        $l[] = 'Overall score: ' . $m['overall'] . '/100 (' . $m['overallBand']['l'] . ')';
    }
    array_push($l, '', 'INTRODUCTION', $m['intro'], '', 'EFFORT & ATTITUDE');
    if (!$m['narrative']) {
        $l[] = implode(' · ', array_map(function ($s) {
            return $s['l'] . ' ' . $s['v'] . '/10';
        }, $m['effort']['items']));
    }
    $l[] = $m['effort']['text'];
    foreach ($m['topics'] as $tp) {
        array_push($l, '', mb_strtoupper($tp['t']) . ($m['narrative'] ? '' : ' — ' . $tp['tot'] . '/100 (' . $tp['b']['l'] . ')'));
        if (!$m['narrative']) {
            $l[] = implode(' · ', array_map(function ($s) {
                return $s['l'] . ' ' . $s['v'] . '/10';
            }, $tp['skills']));
        }
        foreach ($tp['sections'] as $s) {
            array_push($l, '', $s['label'] . ':', $s['text']);
        }
    }
    array_push($l, '', mb_strtoupper($m['final']['label']), $m['final']['text']);
    return implode("\n", $l);
}
