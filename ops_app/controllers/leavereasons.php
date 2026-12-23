<?php
declare(strict_types=1);

/*
 * Why families leave (23 Dec 2026, Matt: improvement list item 6, "lapse reasons over time").
 *
 * One list of reasons for every way a leaver is recorded, so they can be counted together:
 *   - the parent account's Leaving (portal/leave.php: the parent picks a reason; staff handle it on Parent requests,
 *     and "Lapse this account" from the request fills in the lapse form with that reason, told through the parent account);
 *   - staff after an email (Ops Mail "Record leaving" on an email linked to a family: the lapse form, told by email),
 *     a call, a chat at pick-up, the coach, WhatsApp or a text: the lapse form, "Not renewing" on a child, "Remove from class";
 *   - a reason added later on Reports → Leavers, for anyone not coming back without one.
 * Each is saved in leave_reasons (one row per child leaving, or per family when no child is known) with the reason,
 * how they told us and links to the lapse, class place, parent request or email. The old reason text columns
 * (family_lapses.reason, enrolments.not_renewing_reason / left_reason) are still filled in as before.
 *
 * Reports → Leavers works out who isn't coming back after a term (like the dashboard's "Not coming back next term"),
 * and takes each child's reason from leave_reasons, else their parent account request, else the text on their class
 * place (including "Not renewing (marked in 6B)"), so the history before this counts too.
 */

/** Every reason (key => what staff see). The parent account's ten reasons use the same keys. */
const LR_REASONS = [
    'cost' => 'Cost',
    'time' => "Day or time doesn't suit",
    'break' => 'Needs a break',
    'enjoy' => 'Not enjoying it',
    'club' => 'Joined a club team',
    'activity' => 'Doing another activity',
    'challenge' => 'Wants more of a challenge',
    'friends' => 'Friends have left',
    'injury' => 'Injury or illness',
    'moving' => 'Moving away',
    'unknown' => "Didn't say",
    'other' => 'Other',
    'mistake' => 'Joined by mistake',
    'trial' => 'Failed trial',
];
/** Not real leavers: left out of the counts unless asked for. */
const LR_NOT_COUNTED = ['mistake', 'trial'];
/** How they told us (key => label). The last three are only ever set by Ops. */
const LR_TOLD = [
    'portal' => 'Parent account', 'email' => 'Email', 'phone' => 'Phone call', 'person' => 'In person', 'coach' => 'Told the coach',
    'whatsapp' => 'WhatsApp', 'text' => 'Text message', '6b' => 'Marked in 6B', 'none' => 'No reason recorded', 'unknown' => 'Not recorded',
];
const LR_TOLD_PICK = ['email', 'phone', 'person', 'coach', 'whatsapp', 'text', 'portal'];

function lr_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS leave_reasons (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        child_id INT UNSIGNED NULL,
        enrolment_id INT UNSIGNED NULL,
        programme_id INT UNSIGNED NULL,
        reason_key VARCHAR(12) NOT NULL DEFAULT 'unknown',
        reason_text VARCHAR(255) NULL,
        told VARCHAR(10) NOT NULL DEFAULT 'unknown',
        source VARCHAR(14) NOT NULL DEFAULT 'manual',
        source_id INT UNSIGNED NULL,
        request_id INT UNSIGNED NULL,
        email_msg_id INT UNSIGNED NULL,
        effective_on DATE NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        cancelled_at DATETIME NULL,
        cancelled_why VARCHAR(120) NULL,
        KEY lr_child (child_id, cancelled_at), KEY lr_family (family_id, cancelled_at), KEY lr_src (source, source_id), KEY lr_made (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** The reason key for a piece of reason text (a staff label, a parent account key or old free text). */
function lr_key(?string $text): string
{
    $t = trim((string) $text);
    if ($t === '') {
        return 'unknown';
    }
    if (isset(LR_REASONS[$t])) {
        return $t; // already a key (the parent account's)
    }
    $t = trim((string) preg_replace('/^(Lapsed|Lapsing|Not renewing)\s*(—|-)?\s*/iu', '', $t));
    if ($t === '' || strcasecmp($t, 'Other') === 0 || stripos($t, 'paid lapse') !== false) {
        return 'unknown'; // "Other" with nothing typed, or moved into Paid Lapse, says nothing about why
    }
    if (preg_match('/^Other\s*—\s*(.+)$/u', $t, $m)) {
        $k = lr_key($m[1]); // "Other — started swimming": what they typed may fit a reason
        return $k === 'unknown' ? 'other' : $k;
    }
    foreach (LR_REASONS as $k => $label) {
        if ($t !== '' && (strcasecmp($t, $label) === 0 || stripos($t, $label . ' —') === 0)) {
            return $k;
        }
    }
    $l = mb_strtolower($t);
    $rules = [
        'mistake' => ['by mistake'], 'trial' => ['failed trial', 'trial'], '6b' => ['6b'],
        'unknown' => ["didn't say", 'no reason', 'not given', 'unknown', 'no reply', 'no response', 'not answering', 'ignor', 'face of the earth', 'no contact', 'ghost'],
        'moving' => ['moving', 'move away', 'moved away', 'relocat', 'too far', 'distance', 'travel'], 'cost' => ['cost', 'price', 'afford', 'expensive', 'money'],
        'time' => ['day or time', 'time', 'day ', 'clash', 'schedule'], 'club' => ['club'],
        'activity' => ['another activity', 'other activit', 'sport', 'swim', 'rugby', 'dance', 'gymnast', 'cricket', 'martial'],
        'enjoy' => ['enjoy', 'not interested', 'lost interest', "doesn't want", 'does not want'], 'challenge' => ['challenge', 'advanced', 'level'],
        'friends' => ['friend'], 'injury' => ['injur', 'illness', ' ill', 'medical', 'operation', 'broken', 'broke his', 'broke her', 'fracture'],
        'break' => ['break', 'pause'],
    ];
    foreach ($rules as $k => $words) {
        foreach ($words as $w) {
            if (str_contains($l, $w)) {
                return $k === '6b' ? 'unknown' : $k;
            }
        }
    }
    return $t === 'Lapsing' || $t === '' ? 'unknown' : 'other';
}

function lr_label(string $key): string
{
    return LR_REASONS[$key] ?? LR_REASONS['other'];
}

/** "How they told us" from the form (told=…); unknown if missing. */
function lr_told_input(): string
{
    $t = (string) input('told', '');
    return isset(LR_TOLD[$t]) ? $t : 'unknown';
}

/** The detail after "Reason — " in stored text, if any. */
function lr_detail(?string $text): string
{
    $t = trim((string) preg_replace('/^(Lapsed|Lapsing|Not renewing)\s*(—|-)\s*/iu', '', trim((string) $text)));
    if ($t === '' || stripos($t, '6B') !== false || in_array($t, LR_REASONS, true) || in_array($t, ['Lapsing', 'Lapsed', 'Not renewing'], true)) {
        return '';
    }
    $p = mb_strpos($t, ' — ');
    return $p !== false ? trim(mb_substr($t, $p + 3)) : $t; // free text: keep their words
}

/** Saves one leaver. $r: family_id, child_id?, enrolment_id?, programme_id?, reason (text or key), told, source, source_id?, effective_on? */
function lr_record(array $r): int
{
    try {
        lr_table();
        $reason = (string) ($r['reason'] ?? '');
        $req = (int) ($r['request_id'] ?? input('req', 0));
        $msg = (int) ($r['email_msg_id'] ?? input('msg', 0));
        $told = (string) ($r['told'] ?? lr_told_input());
        if ($told === 'unknown' && $req) {
            $told = 'portal';
        } elseif ($told === 'unknown' && $msg) {
            $told = 'email';
        }
        return (int) Db::insert('leave_reasons', [
            'family_id' => (int) $r['family_id'], 'child_id' => !empty($r['child_id']) ? (int) $r['child_id'] : null,
            'enrolment_id' => !empty($r['enrolment_id']) ? (int) $r['enrolment_id'] : null, 'programme_id' => !empty($r['programme_id']) ? (int) $r['programme_id'] : null,
            'reason_key' => lr_key($reason), 'reason_text' => $reason !== '' ? mb_substr(isset(LR_REASONS[$reason]) ? lr_label($reason) : $reason, 0, 255) : null,
            'told' => isset(LR_TOLD[$told]) ? $told : 'unknown', 'source' => (string) ($r['source'] ?? 'manual'),
            'source_id' => !empty($r['source_id']) ? (int) $r['source_id'] : null, 'request_id' => $req ?: null, 'email_msg_id' => $msg ?: null,
            'effective_on' => !empty($r['effective_on']) ? (string) $r['effective_on'] : null, 'user_id' => Auth::id(),
        ]);
    } catch (Throwable $e) {
        // Never stop the lapse or class change itself
        error_log('leave reason not saved: ' . $e->getMessage());
        return 0;
    }
}

/** A lapse, not-renewing mark or class leave that's undone takes its reason with it. */
function lr_cancel(string $where, array $params, string $why): void
{
    try {
        lr_table();
        Db::run("UPDATE leave_reasons SET cancelled_at = NOW(), cancelled_why = ? WHERE cancelled_at IS NULL AND ($where)", array_merge([mb_substr($why, 0, 120)], $params));
    } catch (Throwable $e) {
        error_log('leave reason not cancelled: ' . $e->getMessage());
    }
}

/* ---------------------------------------------------------------- hooks from the lapse and class pages */

/** After a whole-account lapse is booked: one row per child leaving (or the family, if no child has a place). */
function lr_after_lapse(int $fid, int $lapseId, array $places, string $reason, string $on): void
{
    $kids = [];
    foreach ($places as $p) {
        $cid = (int) $p['child_id'];
        // The live class is the one they're leaving; next term's place is only kept if there's nothing live
        if (!isset($kids[$cid]) || ($p['programme_status'] === 'live' && $kids[$cid]['programme_status'] !== 'live')) {
            $kids[$cid] = $p;
        }
    }
    foreach ($kids as $cid => $p) {
        lr_record(['family_id' => $fid, 'child_id' => $cid, 'enrolment_id' => (int) $p['id'], 'programme_id' => (int) $p['programme_id'],
            'reason' => $reason, 'source' => 'lapse', 'source_id' => $lapseId, 'effective_on' => $on]);
    }
    if (!$kids) {
        lr_record(['family_id' => $fid, 'reason' => $reason, 'source' => 'lapse', 'source_id' => $lapseId, 'effective_on' => $on]);
    }
}

/** After some classes are lapsed (the account stays). */
function lr_after_partial_lapse(int $fid, array $chosen, string $reason, string $on): void
{
    foreach ($chosen as $p) {
        lr_record(['family_id' => $fid, 'child_id' => (int) $p['child_id'], 'enrolment_id' => (int) $p['id'], 'programme_id' => (int) $p['programme_id'],
            'reason' => $reason, 'source' => 'class_lapse', 'source_id' => (int) $p['id'], 'effective_on' => $on]);
    }
}

/** After "Not renewing" on a child's class place. */
function lr_after_not_renewing(array $e, ?string $reason, ?string $until): void
{
    $fid = (int) ($e['family_id'] ?: $e['child_family'] ?: Db::value('SELECT family_id FROM children WHERE id = ?', [(int) $e['child_id']]));
    lr_record(['family_id' => $fid, 'child_id' => (int) $e['child_id'], 'enrolment_id' => (int) $e['id'], 'programme_id' => (int) $e['programme_id'],
        'reason' => (string) $reason, 'source' => 'not_renewing', 'source_id' => (int) $e['id'], 'effective_on' => $until]);
}

/** After "Remove from class". */
function lr_after_left_class(array $e, ?string $reason, string $date): void
{
    $fid = (int) ($e['family_id'] ?: $e['child_family'] ?: Db::value('SELECT family_id FROM children WHERE id = ?', [(int) $e['child_id']]));
    lr_record(['family_id' => $fid, 'child_id' => (int) $e['child_id'], 'enrolment_id' => (int) $e['id'], 'programme_id' => (int) $e['programme_id'],
        'reason' => (string) $reason, 'source' => 'left_class', 'source_id' => (int) $e['id'], 'effective_on' => $date]);
}

/** What the lapse form starts with when it's opened from a parent request (?req=) or an email (?msg=). */
function lr_lapse_prefill(int $fid): array
{
    $out = ['reason' => '', 'detail' => '', 'told' => '', 'req' => 0, 'msg' => 0, 'from' => ''];
    $req = (int) input('req', 0);
    if ($req && ($r = Db::one('SELECT * FROM parent_requests WHERE id = ? AND family_id = ?', [$req, $fid]))) {
        $out['req'] = $req;
        $out['told'] = 'portal';
        $k = isset(LR_REASONS[(string) $r['reason']]) ? (string) $r['reason'] : 'other';
        $out['reason'] = $k === 'other' ? 'Other' : lr_label($k);
        $out['detail'] = mb_substr(trim((string) $r['note']), 0, 200);
        $out['from'] = 'From parent request #' . $req . ' (' . fdate((string) $r['created_at'], 'j M') . '): "'
            . (defined('PREQ_REASONS') ? (PREQ_REASONS[$r['reason']] ?? $r['reason']) : $r['reason']) . '".';
    }
    $msg = (int) input('msg', 0);
    if ($msg && ($m = Db::one('SELECT id, subject, msg_date FROM mail_msgs WHERE id = ?', [$msg]))) {
        $out['msg'] = $msg;
        $out['told'] = $out['told'] ?: 'email';
        $out['from'] = trim($out['from'] . ' From the email "' . mb_substr((string) $m['subject'], 0, 80) . '" (' . fdate((string) $m['msg_date'], 'j M') . ').');
    }
    $t = (string) input('told', '');
    if ($t !== '' && isset(LR_TOLD[$t])) {
        $out['told'] = $t;
    }
    return $out;
}

/** The "Why?" and "How did they tell us?" boxes, shared by the lapse form and the child's class place forms. */
function lr_fields(array $reasons, string $selected = '', string $told = '', string $detail = '', bool $required = true, bool $toldRequired = true): string
{
    $h = '<label>Why?<select name="reason"' . ($required ? ' required' : '') . '><option value="">Choose…</option>';
    foreach ($reasons as $r) {
        $h .= '<option' . ($r === $selected ? ' selected' : '') . '>' . e($r) . '</option>';
    }
    $h .= '</select></label><label>How did they tell us?<select name="told"' . ($required && $toldRequired ? ' required' : '') . '><option value="">Choose…</option>';
    foreach (LR_TOLD_PICK as $k) {
        $h .= '<option value="' . e($k) . '"' . ($k === $told ? ' selected' : '') . '>' . e(LR_TOLD[$k]) . '</option>';
    }
    return $h . '</select></label><label class="grow">Details (optional)<input name="reason_other" maxlength="200" value="' . e($detail) . '"></label>';
}

/* ---------------------------------------------------------------- the report */

/** Day, time, coach and age group from a class name like "M4. 4.30 Monday (Sep-Dec 2026) Calum P5 NINO". */
function lr_class_parts(string $name): array
{
    $out = ['slot' => '', 'day' => '', 'coach' => '', 'group' => ''];
    if (preg_match('/\b(\d{1,2}[.:]\d{2})\s*(am|pm)?\s+(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\b/i', $name, $m)) {
        $out['day'] = ucfirst(strtolower($m[3]));
        $out['slot'] = $out['day'] . ' ' . str_replace(':', '.', $m[1]);
    } elseif (preg_match('/\b(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\b/i', $name, $m)) {
        $out['day'] = $out['slot'] = ucfirst(strtolower($m[1]));
    }
    if (preg_match('/\)\s*(.+?)\s+P\d{1,3}\b/u', $name, $m)) {
        $out['coach'] = trim($m[1]);
    }
    $groups = ['MAESTRO' => 'Maestros', 'MINI' => 'Mini Maestros', 'SUPER' => 'Super Niños', 'NINO' => 'Niños', 'TOTS' => 'Tots'];
    $found = [];
    if (preg_match('/\bP\d{1,3}\s+(.+)$/u', $name, $m)) {
        foreach (preg_split('/[\/,&+ ]+/', strtoupper($m[1])) as $w) {
            foreach ($groups as $code => $label) {
                if ($w !== '' && str_starts_with(str_replace(['Ñ'], ['N'], $w), $code)) {
                    $found[$label] = true;
                    break;
                }
            }
        }
    }
    $out['group'] = $found ? implode(' / ', array_keys($found)) : '';
    return $out;
}

/** The terms Ops has real classes for, newest first: [start => [start, end, label]]. */
function lr_terms(): array
{
    $terms = [];
    foreach (Db::all("SELECT name, starts_on FROM programmes WHERE type = 'class' AND archived = 0 AND starts_on IS NOT NULL") as $p) {
        if (function_exists('retg_is_real') && !retg_is_real((string) $p['name'])) {
            continue;
        }
        $t = function_exists('class_term_range') ? class_term_range((string) $p['starts_on'], (string) $p['name']) : term_range((string) $p['starts_on']);
        $terms[$t[0]] = $t;
    }
    krsort($terms);
    return $terms;
}

/** Class ids of one term (any status, so finished terms count too). */
function lr_term_class_ids(array $term): array
{
    $ids = [];
    foreach (Db::all("SELECT id, name, starts_on FROM programmes WHERE type = 'class' AND archived = 0 AND starts_on BETWEEN ? - INTERVAL 62 DAY AND ? + INTERVAL 31 DAY",
        [$term[0], $term[1]]) as $p) {
        if (function_exists('retg_is_real') && !retg_is_real((string) $p['name'])) {
            continue;
        }
        $t = function_exists('class_term_range') ? class_term_range((string) $p['starts_on'], (string) $p['name']) : term_range((string) $p['starts_on']);
        if ($t[0] === $term[0]) {
            $ids[] = (int) $p['id'];
        }
    }
    return $ids;
}

/**
 * Everyone who had a (non-trial) place in a term's classes and isn't coming back: not in next term's classes, or,
 * before next term's classes exist, every place in this term left or marked not renewing. One row per child with
 * the class, when, the reason, how they told us and where the reason came from.
 */
function lr_leavers(array $term, bool $withNotCounted = false): array
{
    lr_table();
    if (function_exists('nr_ready')) {
        nr_ready(); // the not_renewing_until / _to columns
    }
    $ids = lr_term_class_ids($term);
    if (!$ids) {
        return ['rows' => [], 'next_exists' => false];
    }
    $next = term_range(date('Y-m-d', strtotime($term[1] . ' +1 day')));
    $nids = lr_term_class_ids($next);
    $back = [];
    if ($nids) {
        foreach (Db::all('SELECT DISTINCT child_id FROM enrolments WHERE status = \'active\' AND trial = 0 AND programme_id IN (' . implode(',', $nids) . ')') as $r) {
            $back[(int) $r['child_id']] = true;
        }
    }
    $byChild = [];
    foreach (Db::all(
        'SELECT e.id, e.child_id, e.status, e.not_renewing, e.not_renewing_reason, e.not_renewing_on, e.not_renewing_until, e.left_on, e.left_reason, e.moved_to,
                p.id AS programme_id, p.name AS programme, p.ends_on, c.first_name, c.last_name, c.family_id, f.name AS family, f.legacy_id, f.membership_status
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
         WHERE e.programme_id IN (' . implode(',', $ids) . ") AND e.trial = 0 AND e.status IN ('active', 'left')"
    ) as $r) {
        if (!isset($back[(int) $r['child_id']])) {
            $byChild[(int) $r['child_id']][] = $r;
        }
    }
    $rows = [];
    foreach ($byChild as $cid => $places) {
        $active = array_values(array_filter($places, fn ($p) => $p['status'] === 'active'));
        if (!$nids && array_filter($active, fn ($p) => !(int) $p['not_renewing'])) {
            continue; // next term isn't set up yet, and they still have a place they haven't said they're leaving
        }
        // The place that tells the story: one still running (not renewing), else the last one left
        usort($places, fn ($a, $b) => [$b['status'] === 'active', (string) $b['left_on']] <=> [$a['status'] === 'active', (string) $a['left_on']]);
        $p = $places[0];
        $text = $p['status'] === 'active' ? (string) $p['not_renewing_reason'] : (string) $p['left_reason'];
        $when = $p['status'] === 'active' ? (string) ($p['not_renewing_until'] ?: $p['ends_on']) : (string) $p['left_on'];
        $rows[$cid] = [
            'child_id' => $cid, 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'first_name' => $p['first_name'], 'family_id' => (int) $p['family_id'],
            'family' => $p['family'], 'cs' => $p['legacy_id'], 'status' => $p['membership_status'], 'programme_id' => (int) $p['programme_id'],
            'programme' => $p['programme'], 'enrolment_id' => (int) $p['id'], 'when' => $when, 'still_in' => $p['status'] === 'active' && $when >= date('Y-m-d'),
            'text' => $text, 'key' => '', 'detail' => '', 'told' => '', 'from' => '', 'request_id' => null, 'email_msg_id' => null, 'lr_id' => null,
        ] + lr_class_parts((string) $p['programme']);
    }
    if (!$rows) {
        return ['rows' => [], 'next_exists' => (bool) $nids, 'next' => $next];
    }
    // Reasons recorded in Ops (latest wins), then parent account requests, then the text on the class place
    $from = date('Y-m-d', strtotime($term[0] . ' -45 days'));
    $to = date('Y-m-d', strtotime($next[1] . ' +1 day'));
    $cids = implode(',', array_keys($rows));
    $fids = implode(',', array_unique(array_filter(array_map(fn ($r) => (int) $r['family_id'], $rows)))) ?: '0';
    $recorded = Db::all("SELECT * FROM leave_reasons WHERE cancelled_at IS NULL AND created_at BETWEEN ? AND ? AND (child_id IN ($cids) OR (child_id IS NULL AND family_id IN ($fids)))
                         ORDER BY created_at, id", [$from, $to]);
    $requests = [];
    try {
        $requests = Db::all("SELECT * FROM parent_requests WHERE kind = 'leave' AND outcome NOT IN ('stayed', 'kept', 'swapped') AND created_at BETWEEN ? AND ?
                             AND (child_id IN ($cids) OR (child_id IS NULL AND family_id IN ($fids))) ORDER BY created_at", [$from, $to]);
    } catch (Throwable $e) {
        // no parent requests yet
    }
    foreach ($rows as $cid => &$r) {
        foreach ($recorded as $x) {
            if ((int) $x['child_id'] === $cid || (!$x['child_id'] && (int) $x['family_id'] === $r['family_id'])) {
                $r['key'] = (string) $x['reason_key'];
                $r['detail'] = lr_detail((string) $x['reason_text']);
                $r['told'] = (string) $x['told'];
                $r['from'] = 'recorded';
                $r['lr_id'] = (int) $x['id'];
                $r['request_id'] = $x['request_id'] ? (int) $x['request_id'] : $r['request_id'];
                $r['email_msg_id'] = $x['email_msg_id'] ? (int) $x['email_msg_id'] : null;
            }
        }
        foreach ($requests as $q) {
            if ((int) $q['child_id'] === $cid || (!$q['child_id'] && (int) $q['family_id'] === $r['family_id'])) {
                $r['request_id'] = (int) $q['id'];
                if ($r['from'] === '' || $r['key'] === 'unknown') {
                    $r['key'] = isset(LR_REASONS[(string) $q['reason']]) ? (string) $q['reason'] : 'other';
                    $r['detail'] = trim((string) $q['note']);
                    $r['told'] = 'portal';
                    $r['from'] = 'request';
                }
            }
        }
        if ($r['from'] === '') {
            $t = trim($r['text']);
            $r['key'] = lr_key($t);
            $r['detail'] = lr_detail($t);
            $r['told'] = stripos($t, '6b') !== false ? '6b' : ($t === '' || in_array($t, ['Lapsing', 'Lapsed', 'Not renewing'], true) ? 'none' : 'unknown');
            $r['from'] = $t !== '' ? 'class' : 'none';
        }
    }
    unset($r);
    $rows = array_filter($rows, fn ($r) => $withNotCounted || !in_array($r['key'], LR_NOT_COUNTED, true));
    uasort($rows, fn ($a, $b) => [(string) $b['when'], (string) $a['family']] <=> [(string) $a['when'], (string) $b['family']]);
    return ['rows' => array_values($rows), 'next_exists' => (bool) $nids, 'next' => $next];
}

/** Counts by a field: [value => n], biggest first. */
function lr_count(array $rows, string $field, bool $families = false): array
{
    $c = [];
    foreach ($rows as $r) {
        $v = (string) ($r[$field] ?? '');
        $v = $v !== '' ? $v : '—';
        if ($families) {
            $c[$v][$r['family_id'] ?: -$r['child_id']] = true;
        } else {
            $c[$v] = ($c[$v] ?? 0) + 1;
        }
    }
    if ($families) {
        $c = array_map('count', $c);
    }
    arsort($c);
    return $c;
}

/** "Before you go": what parents did in the parent account around this term. */
function lr_offer_stats(array $term): array
{
    $next = term_range(date('Y-m-d', strtotime($term[1] . ' +1 day')));
    $out = ['started' => 0, 'offer' => 0, 'offer_kept' => 0, 'leave' => 0, 'leave_kept' => 0, 'open' => 0, 'by_choice' => []];
    try {
        foreach (Db::all("SELECT kind, choice, status, outcome FROM parent_requests WHERE kind IN ('leave', 'offer') AND created_at BETWEEN ? AND ?",
            [date('Y-m-d', strtotime($term[0] . ' -45 days')), $next[1]]) as $q) {
            $out['started']++;
            $kept = in_array($q['outcome'], ['stayed', 'kept', 'swapped'], true);
            $out['open'] += $q['status'] === 'new' ? 1 : 0;
            if ($q['kind'] === 'offer') {
                $out['offer']++;
                $out['offer_kept'] += $kept ? 1 : 0;
                $c = (string) $q['choice'];
                $out['by_choice'][$c] ??= ['n' => 0, 'kept' => 0];
                $out['by_choice'][$c]['n']++;
                $out['by_choice'][$c]['kept'] += $kept ? 1 : 0;
            } else {
                $out['leave']++;
                $out['leave_kept'] += $kept ? 1 : 0;
            }
        }
    } catch (Throwable $e) {
        // no parent requests yet
    }
    return $out;
}

/** GET /reports/leavers */
function report_leavers(): void
{
    Auth::require();
    lr_table();
    $terms = lr_terms();
    $pick = (string) input('term', '');
    if (!isset($terms[$pick])) {
        // Default: the latest term that has its next term set up (the one people are leaving after now), else the latest
        $pick = '';
        foreach ($terms as $start => $t) {
            if (lr_term_class_ids(term_range(date('Y-m-d', strtotime($t[1] . ' +1 day'))))) {
                $pick = $start;
                break;
            }
        }
        $pick = $pick ?: (string) array_key_first($terms);
    }
    $term = $terms[$pick] ?? term_range(date('Y-m-d'));
    $all = input('all') === '1';
    $data = lr_leavers($term, $all);
    $rows = $data['rows'];
    // The same breakdown for the terms before, for the trend
    $trend = [];
    foreach (array_slice($terms, 0, 4, true) as $start => $t) {
        if ($start > $term[0]) {
            continue;
        }
        $d = $start === $term[0] ? $data : lr_leavers($t, false);
        if ($d['rows']) {
            $trend[$t[2]] = ['n' => count($d['rows']), 'reasons' => lr_count($d['rows'], 'key')];
        }
    }
    $trend = array_reverse($trend, true);
    render('reports/leavers', [
        'title' => 'Why families leave', 'terms' => $terms, 'term' => $term, 'all' => $all, 'rows' => $rows, 'nextExists' => $data['next_exists'],
        'next' => $data['next'] ?? null, 'trend' => $trend, 'offers' => lr_offer_stats($term),
        'byReason' => lr_count($rows, 'key'), 'byTold' => lr_count($rows, 'told'), 'byGroup' => lr_count($rows, 'group'),
        'byCoach' => lr_count($rows, 'coach'), 'bySlot' => lr_count($rows, 'slot'), 'families' => count(lr_count($rows, 'family_id')),
        'classSize' => lr_term_sizes($term),
    ]);
}

/** How many children each class, coach, group and slot had in the term (to show leavers as a share). */
function lr_term_sizes(array $term): array
{
    $ids = lr_term_class_ids($term);
    $out = ['coach' => [], 'group' => [], 'slot' => [], 'all' => 0];
    if (!$ids) {
        return $out;
    }
    $seen = [];
    foreach (Db::all('SELECT e.child_id, p.name FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                      WHERE e.programme_id IN (' . implode(',', $ids) . ") AND e.trial = 0 AND e.status IN ('active', 'left') AND (e.moved_to IS NULL OR e.status = 'active')") as $r) {
        $cid = (int) $r['child_id'];
        if (isset($seen[$cid])) {
            continue;
        }
        $seen[$cid] = true;
        $out['all']++;
        $parts = lr_class_parts((string) $r['name']);
        foreach (['coach', 'group', 'slot'] as $k) {
            $v = $parts[$k] !== '' ? $parts[$k] : '—';
            $out[$k][$v] = ($out[$k][$v] ?? 0) + 1;
        }
    }
    return $out;
}

/** POST /reports/leavers/reason: add or change one leaver's reason (e.g. after they emailed). */
function report_leavers_reason(): void
{
    Auth::require();
    lr_table();
    $cid = (int) input('child_id', 0);
    $c = Db::one('SELECT id, family_id, first_name FROM children WHERE id = ?', [$cid]) ?? not_found();
    $label = (string) input('reason', '');
    if (!in_array($label, LR_REASONS, true)) {
        flash('Pick a reason.', 'bad');
        redirect('/reports/leavers?term=' . urlencode((string) input('term', '')) . '#child-' . $cid);
    }
    $other = mb_substr(trim((string) input('reason_other', '')), 0, 200);
    $text = $label === 'Other' && $other !== '' ? $other : $label . ($other !== '' ? ' — ' . $other : '');
    $id = lr_record(['family_id' => (int) $c['family_id'], 'child_id' => $cid, 'enrolment_id' => (int) input('enrolment_id', 0) ?: null,
        'programme_id' => (int) input('programme_id', 0) ?: null, 'reason' => $text, 'source' => 'manual', 'request_id' => (int) input('req', 0) ?: null, 'email_msg_id' => 0]);
    if ($id) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $c['family_id'], 'user_id' => Auth::id(),
            'body' => 'Leaving reason for ' . $c['first_name'] . ': ' . $text . ' (told us: ' . (LR_TOLD[lr_told_input()] ?? 'not recorded') . ').']);
        audit('leave_reason', 'family', (int) $c['family_id'], ['child' => $cid, 'reason' => lr_key($text), 'told' => lr_told_input()]);
        flash('Reason saved for ' . $c['first_name'] . '.');
    } else {
        flash('The reason couldn\'t be saved.', 'bad');
    }
    redirect('/reports/leavers?term=' . urlencode((string) input('term', '')) . '#child-' . $cid);
}

/** GET /reports/leavers/csv?term= */
function report_leavers_csv(): void
{
    Auth::require();
    $terms = lr_terms();
    $term = $terms[(string) input('term', '')] ?? (reset($terms) ?: term_range(date('Y-m-d')));
    $rows = lr_leavers($term, input('all') === '1')['rows'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leavers-' . $term[0] . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Child', 'Family', 'CS number', 'Class', 'Age group', 'Coach', 'Day and time', 'Last session or left', 'Reason', 'Details', 'How they told us', 'Where the reason came from']);
    $fromLabel = ['recorded' => 'Recorded in Ops', 'request' => 'Parent account request', 'class' => 'Text on their class place', 'none' => 'Nothing recorded'];
    foreach ($rows as $r) {
        fputcsv($out, [$r['name'], (string) $r['family'], $r['cs'] ? 'CS' . (int) $r['cs'] : '', $r['programme'], $r['group'], $r['coach'], $r['slot'], $r['when'],
            lr_label($r['key']), $r['detail'], LR_TOLD[$r['told']] ?? $r['told'], $fromLabel[$r['from']] ?? $r['from']]);
    }
    fclose($out);
    exit;
}
