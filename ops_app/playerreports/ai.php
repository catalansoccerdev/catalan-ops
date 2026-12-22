<?php
/*
 * Player reports: AI writing (26 Nov 2026).
 *
 * The builder's standard wording is the draft. The AI rewrites it so it reads naturally and personally, keeping every
 * fact and the meaning of each score band. It writes the introduction, effort and attitude, the feedback parts of each
 * topic and the final message. The coach's own note and the home challenge are never changed.
 *
 * Privacy: the AI never sees the child's name. Their first name and surname are swapped for [NAME] in everything sent,
 * and [NAME] is put back in what comes back. Only age, pronouns, the class and the report details are sent.
 *
 * Uses the Anthropic Messages API. Ops > Player reports > AI settings holds the key (admins) and the model.
 * PHP 7.4 compatible.
 */

require_once __DIR__ . '/model.php';

const RP_AI_URL = 'https://api.anthropic.com/v1/messages';
const RP_AI_DEFAULT_MODEL = 'claude-sonnet-5-5';
/** Parts the AI may rewrite; everything else in a topic (the coach's note, the home challenge) is kept as it is. */
const RP_AI_LABELS = ['Coach feedback', 'Skill feedback', 'Coach observations'];

/** The sections of a model the AI rewrites, as [intro, effort, topics => [topic => [label => text]], final]. */
function rp_ai_drafts(array $m): array
{
    $topics = [];
    foreach ($m['topics'] as $tp) {
        foreach ($tp['sections'] as $s) {
            if (in_array($s['label'], RP_AI_LABELS, true)) {
                $topics[$tp['t']][$s['label']] = $s['text'];
            }
        }
    }
    return ['intro' => $m['intro'], 'effort' => $m['effort']['text'], 'topics' => $topics, 'final' => $m['final']['text']];
}

/**
 * Replaces the child's names with [NAME]: whole words, matching capitals, so a name that is also an everyday word
 * ("Will", "Grace") only goes where it's written as a name.
 */
function rp_ai_hide_names(string $text, array $names): string
{
    $parts = [];
    foreach ($names as $n) {
        foreach (preg_split('/\s+/u', trim((string) $n)) as $part) {
            if (mb_strlen($part) >= 2) {
                $parts[rp_cap_words($part)] = true;
            }
        }
    }
    uksort($parts, function ($a, $b) { return mb_strlen($b) - mb_strlen($a); });
    foreach (array_keys($parts) as $part) {
        $text = (string) preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($part, '/') . '(?![\p{L}\p{N}])/u', '[NAME]', $text);
    }
    // "[NAME] [NAME]" (first name then surname) becomes one
    return (string) preg_replace('/\[NAME\](\s+\[NAME\])+/', '[NAME]', $text);
}

function rp_ai_hide_all($v, array $names)
{
    if (is_array($v)) {
        foreach ($v as $k => $x) {
            $v[$k] = rp_ai_hide_all($x, $names);
        }
        return $v;
    }
    return is_string($v) ? rp_ai_hide_names($v, $names) : $v;
}

/** The system and user messages for one report. $pl is the cleaned player data, $m its model. */
function rp_ai_prompt(array $pl, array $m): array
{
    $crit = RP_CRITERIA;
    $obs = RP_OBS;
    $info = $m['info'];
    $p = RP_PRON[$info['pronoun']];
    $pron = $p['s'] . '/' . $p['o'] . '/' . $p['p'];
    $names = [$pl['profile']['fname'], $pl['profile']['lname'], $info['first']];
    $band = function ($v) {
        $b = rp_band((int) $v);
        return $v . '/10 (' . $b['l'] . ')';
    };
    $facts = [
        'child' => array_filter([
            'name' => '[NAME]',
            'pronouns' => !empty($m['young']) ? 'talk to the child as "you"' : $pron,
            'age' => $info['age'] ?: null,
            'position' => $info['pos'] ?: null,
            'key strength' => $info['strength'] ?: null,
            'development goal' => $info['goal'] ? 'to ' . $info['goal'] : null,
            'personality notes from the coach' => $info['personality'] ?: null,
        ], function ($v) { return $v !== null && $v !== ''; }),
        'class' => $info['cls'] !== '' ? $info['cls'] : 'Catalan Soccer',
        'report style' => !empty($m['young']) ? 'read-aloud (age ' . RP_YOUNG_AGE . ' or under: written to the child as "you", for a parent to read to them; no numbers or scores)'
            : ($m['narrative'] ? 'narrative (age 9 or under: no numbers or scores in the text)' : 'scored'),
        'effort and attitude' => [],
        'topics' => [],
    ];
    foreach ($m['effort']['items'] as $e) {
        $facts['effort and attitude'][$e['l']] = $band($e['v']);
    }
    foreach ($m['topics'] as $tp) {
        $t = $tp['t'];
        $d = $pl['topics'][$t];
        $row = ['skills' => []];
        foreach ($tp['skills'] as $sk) {
            $row['skills'][$sk['l']] = $band($sk['v']);
        }
        if (!$m['narrative']) {
            $row['topic score'] = $tp['tot'] . '/100 (' . $tp['b']['l'] . ')';
        }
        $row['went well'] = array_map(function ($i) use ($obs, $t) { return $obs[$t]['positive'][$i]['label']; }, $d['pos']);
        $row['to develop'] = array_map(function ($i) use ($obs, $t) { return $obs[$t]['improve'][$i]['label']; }, $d['imp']);
        if (trim($d['note']) !== '') {
            $row["coach's note (kept as written)"] = trim($d['note']);
        }
        foreach ($tp['sections'] as $sec) {
            if ($sec['label'] === 'Home challenge') {
                $row['home challenge (kept as written)'] = $sec['text'];
            }
        }
        $facts['topics'][$t] = $row;
    }
    if (!$m['narrative']) {
        $facts['overall score'] = $m['overall'] . '/100 (' . $m['overallBand']['l'] . ')';
    }
    $drafts = rp_ai_drafts($m);
    $shape = ['intro' => '...', 'effort' => '...', 'topics' => [], 'final' => '...'];
    foreach ($drafts['topics'] as $t => $parts) {
        foreach ($parts as $label => $x) {
            $shape['topics'][$t][$label] = '...';
        }
    }
    $facts = rp_ai_hide_all($facts, $names);
    $drafts = rp_ai_hide_all($drafts, $names);

    $young = !empty($m['young']);
    $system = "You write player development reports for Catalan Soccer, a children's football coaching business in Leeds. "
        . ($young
            ? "This report is for a young child: a parent will read it aloud to them, so write it to the child, warmly and simply, in British English, like a kind youth coach who knows them well.\n\n"
            : "Parents read them, so write warmly, clearly and honestly in British English, like an experienced youth coach who knows the child well.\n\n")
        . "Rules:\n"
        . "- Use only the facts given. Never invent matches, goals, moments, skills, family details or anything else that isn't in the facts.\n"
        . "- Keep the meaning of every score band: Excellent (8-10) is a real strength; Good (6-7) is solid and improving; Working on it (4-5) is developing; Developing (1-3) is an early area we keep encouraging.\n"
        . "- Frame areas to develop positively and constructively, never as criticism.\n"
        . "- The report covers a whole term of weekly sessions, with lots of practice of each skill. Describe what the child has done regularly and how they have progressed over the term, never as if it happened once (say \"week after week, your passes have reached your friends\", not \"you passed to your friend\").\n"
        . ($young
            ? "- This child is " . RP_YOUNG_AGE . " or under and a parent will read the report aloud to them. Talk to the child directly as \"you\" (for example \"You kicked the ball with the side of your foot, just like we practised!\"), never \"he\", \"she\" or \"they\". Write [NAME] only to greet or cheer them on (for example \"Well done, [NAME]!\").\n"
                . "- Each sentence is shown on its own line, so write one short, natural sentence per idea, the way a kind coach would talk. Don't tag every sentence with \"Brilliant!\" or \"Well done!\".\n"
                . "- Use everyday words a 5 or 6 year old understands, and be specific about what they did. No football jargon: say \"your passes went right to your friend's feet\", not \"accuracy\", \"weight of pass\" or \"composure\". Keep it playful and encouraging, and do not mention any numbers, scores or band names.\n"
            : "- Write [NAME] wherever the child's first name goes, and use the pronouns given ($pron). Vary how sentences start; don't begin every sentence with [NAME].\n"
                . ($m['narrative']
                    ? "- This child is 9 or under: keep the language simple, encouraging and easy for a parent to read aloud, using words an 8 year old would understand, and do not mention any numbers, scores or band names.\n"
                    : "- This player is 10 or over, so you can use proper football language where it fits (for example precision, weight of pass, composure, first touch, decision-making).\n"
                        . "- You may use the band names (Excellent, Good, Working on it, Developing). Don't add any numbers except those in the facts. The final part must mention the overall score.\n"))
        . "- Keep each part about the same length as its draft. No headings, lists or emojis inside the text.\n"
        . "- Reply with JSON only, in exactly the shape asked for, with no other text.";
    $user = "Facts about the player:\n" . json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n\nDrafts in our standard wording:\n" . json_encode($drafts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n\nRewrite every draft so it reads naturally and personally, keeping all of its facts. Reply as JSON in exactly this shape:\n"
        . json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ['system' => $system, 'user' => $user];
}

/**
 * Checks the AI's reply and turns it into the text stored with the report:
 * ['intro' => ..., 'effort' => ..., 'topics' => [topic => [label => text]], 'final' => ...] with the name put back.
 * Returns [text, null] or [null, problem].
 */
function rp_ai_parse(string $reply, array $m): array
{
    $raw = trim($reply);
    if (preg_match('/\{.*\}/s', $raw, $mm)) {
        $raw = $mm[0];
    }
    $j = json_decode($raw, true);
    if (!is_array($j)) {
        return [null, 'The AI reply wasn\'t in the expected format.'];
    }
    $drafts = rp_ai_drafts($m);
    $name = $m['info']['first'] !== '' ? $m['info']['first'] : 'your child';
    $clean = function ($v) use ($name) {
        if (!is_string($v)) {
            return null;
        }
        $v = trim((string) preg_replace('/\s+/u', ' ', $v));
        if ($v === '' || mb_strlen($v) > 2500) {
            return null;
        }
        return rp_sentence_case(str_replace('[NAME]', $name, $v));
    };
    $out = ['intro' => $clean(isset($j['intro']) ? $j['intro'] : null), 'effort' => $clean(isset($j['effort']) ? $j['effort'] : null), 'topics' => [], 'final' => $clean(isset($j['final']) ? $j['final'] : null)];
    foreach (['intro', 'effort', 'final'] as $k) {
        if ($out[$k] === null) {
            return [null, 'The AI reply was missing the ' . $k . ' part.'];
        }
    }
    foreach ($drafts['topics'] as $t => $parts) {
        foreach ($parts as $label => $x) {
            $v = isset($j['topics'][$t][$label]) ? $clean($j['topics'][$t][$label]) : null;
            if ($v === null) {
                return [null, 'The AI reply was missing ' . $t . ': ' . $label . '.'];
            }
            $out['topics'][$t][$label] = $v;
        }
    }
    return [$out, null];
}

/** Puts stored text (AI-written or edited) over the standard wording, part by part. Parts it doesn't have stay standard. */
/** Every piece of wording put one sentence per line (read-aloud reports). */
function rp_ai_lines_all($v)
{
    if (is_array($v)) {
        foreach ($v as $k => $x) {
            $v[$k] = rp_ai_lines_all($x);
        }
        return $v;
    }
    return is_string($v) ? rp_lines($v) : $v;
}
function rp_apply_text(array $m, ?array $text): array
{
    if (!$text) {
        return $m;
    }
    if (!empty($m['young'])) { // read-aloud reports: one sentence per line, whoever wrote the wording
        $text = rp_ai_lines_all($text);
    }
    foreach (['intro'] as $k) {
        if (isset($text[$k]) && is_string($text[$k]) && trim($text[$k]) !== '') {
            $m[$k] = $text[$k];
        }
    }
    if (isset($text['effort']) && is_string($text['effort']) && trim($text['effort']) !== '') {
        $m['effort']['text'] = $text['effort'];
    }
    if (isset($text['final']) && is_string($text['final']) && trim($text['final']) !== '') {
        $m['final']['text'] = $text['final'];
    }
    foreach ($m['topics'] as $i => $tp) {
        foreach ($tp['sections'] as $j => $s) {
            $v = isset($text['topics'][$tp['t']][$s['label']]) ? $text['topics'][$tp['t']][$s['label']] : null;
            if (is_string($v) && trim($v) !== '') {
                $m['topics'][$i]['sections'][$j]['text'] = $v;
            }
        }
    }
    return $m;
}

/**
 * Calls the API. $send can replace the HTTP call (tests): function (string $url, array $headers, string $body): [int status, string body].
 * Returns [reply text, null] or [null, problem].
 */
function rp_ai_call(string $key, string $model, array $prompt, ?callable $send = null): array
{
    if (trim($key) === '') {
        return [null, 'No AI key has been added yet (Player reports > AI settings).'];
    }
    if (function_exists('ops_is_test') && ops_is_test() && !$send) {
        return [null, 'AI drafting is switched off on the test copy.'];
    }
    $body = json_encode([
        'model' => $model !== '' ? $model : RP_AI_DEFAULT_MODEL,
        'max_tokens' => 4000,
        'system' => $prompt['system'],
        'messages' => [['role' => 'user', 'content' => $prompt['user']]],
    ], JSON_UNESCAPED_UNICODE);
    $headers = ['Content-Type: application/json', 'x-api-key' . ': ' . trim($key), 'anthropic-version: 2023-06-01'];
    $url = defined('RP_AI_TEST_URL') ? RP_AI_TEST_URL : RP_AI_URL; // the local tests point this at a pretend AI
    if ($send) {
        list($code, $res) = $send($url, $headers, $body);
    } else {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $res = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code === 0) {
            return [null, 'Couldn\'t reach the AI service' . ($err !== '' ? ' (' . $err . ')' : '') . '.'];
        }
    }
    $j = json_decode((string) $res, true);
    if ($code < 200 || $code >= 300) {
        $msg = is_array($j) && isset($j['error']['message']) ? (string) $j['error']['message'] : 'HTTP ' . $code;
        if ($code === 401) {
            $msg = 'The AI key wasn\'t accepted. Check it in AI settings.';
        }
        return [null, 'The AI service said: ' . $msg];
    }
    $text = '';
    foreach ((is_array($j) && isset($j['content']) && is_array($j['content']) ? $j['content'] : []) as $c) {
        if (isset($c['type'], $c['text']) && $c['type'] === 'text') {
            $text .= $c['text'];
        }
    }
    if (trim($text) === '') {
        return [null, 'The AI service sent back an empty reply.'];
    }
    return [$text, null];
}

/** Writes one report with AI: [text, null] or [null, problem]. */
function rp_ai_write(array $pl, array $m, string $key, string $model, ?callable $send = null): array
{
    list($reply, $err) = rp_ai_call($key, $model, rp_ai_prompt($pl, $m), $send);
    if ($err !== null) {
        return [null, $err];
    }
    return rp_ai_parse($reply, $m);
}
